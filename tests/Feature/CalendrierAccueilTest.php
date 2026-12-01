<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Parcours;
use App\Models\Periode;
use App\Support\CalendrierProcedures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Le calendrier de la page d'accueil, par grade.
 *
 * Il doit annoncer exactement ce que l'application appliquera : une
 * période propre à un grade l'emporte sur la période générale, comme au
 * moment du dépôt.
 */
class CalendrierAccueilTest extends TestCase
{
    use RefreshDatabase;

    private AnneeAcademique $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Cache::forget('procedures.labels');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 10:00'));

        $this->annee = AnneeAcademique::create(['libelle' => '2026-2027', 'date_debut' => '2026-09-01',
            'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);

        // Deux grades enseignés
        $this->parcours('Informatique');                          // licence
        $m = $this->parcours('Agrobusiness');
        $m->update(['grade' => 'master']);
    }

    private function periode(string $operation, ?string $debut, ?string $fin, ?string $grade = null, bool $ouverte = true): void
    {
        Periode::create(['annee_academique_id' => $this->annee->id, 'operation' => $operation,
            'grade' => $grade, 'date_debut' => $debut, 'date_fin' => $fin, 'is_open' => $ouverte]);
    }

    private function ligne(array $cal, string $grade, string $code): array
    {
        return collect($cal['grades'][$grade]['lignes'])->firstWhere('code', $code);
    }

    public function test_les_etats_et_les_jours_restants(): void
    {
        $this->periode('depot', '2026-10-15', '2026-12-20');
        $this->periode('releve', '2027-01-05', '2027-02-28');
        $this->periode('duplicat', '2026-09-01', '2026-10-31');
        $this->periode('diplome', '2026-11-01', '2027-01-31', null, false);   // interrupteur coupé

        $cal = CalendrierProcedures::construire(AnneeAcademique::active()->fresh());

        $depot = $this->ligne($cal, 'licence', 'depot');
        $this->assertSame('ouverte', $depot['etat']);
        $this->assertSame(19, $depot['reste'], 'Du 1er au 20 décembre : 19 jours.');

        $releve = $this->ligne($cal, 'licence', 'releve');
        $this->assertSame('bientot', $releve['etat']);
        $this->assertSame(35, $releve['dans']);

        $this->assertSame('fermee', $this->ligne($cal, 'licence', 'duplicat')['etat']);
        $this->assertSame('fermee', $this->ligne($cal, 'licence', 'diplome')['etat'],
            "Une période dont l'interrupteur est coupé est fermée, même dans ses dates.");
        $this->assertSame('aucune', $this->ligne($cal, 'licence', 'homologation')['etat']);

        // Les ouvertes viennent en tête
        $this->assertSame('ouverte', $cal['grades']['licence']['lignes'][0]['etat']);
    }

    public function test_une_periode_propre_au_grade_l_emporte_sur_la_generale(): void
    {
        $this->periode('depot', '2026-10-15', '2026-12-20');                // toute l'université
        $this->periode('depot', '2027-01-10', '2027-02-15', 'master');      // sauf les masters

        $cal = CalendrierProcedures::construire(AnneeAcademique::active()->fresh());

        $this->assertSame('ouverte', $this->ligne($cal, 'licence', 'depot')['etat']);
        $this->assertSame('bientot', $this->ligne($cal, 'master', 'depot')['etat'],
            'Pour les masters, c\'est la période propre au master qui s\'applique.');
        $this->assertSame('2027-01-10', $this->ligne($cal, 'master', 'depot')['debut']);
        $this->assertFalse($cal['identiques'], 'Les grades diffèrent : il faut des onglets.');

        // Et l'accueil dit la même chose que le dépôt lui-même
        $this->assertTrue(AnneeAcademique::active()->fresh()->operationOpen('depot', Parcours::where('grade', 'licence')->first()));
        $this->assertFalse(AnneeAcademique::active()->fresh()->operationOpen('depot', Parcours::where('grade', 'master')->first()));
    }

    public function test_sans_dates_propres_aux_grades_un_seul_tableau_suffit(): void
    {
        $this->periode('depot', '2026-10-15', '2026-12-20');

        $cal = CalendrierProcedures::construire(AnneeAcademique::active()->fresh());

        $this->assertTrue($cal['identiques']);
        $this->assertSame(['licence', 'master'], array_keys($cal['grades']), 'Seuls les grades enseignés.');
    }

    public function test_la_page_de_connexion_affiche_le_calendrier_par_grade(): void
    {
        $this->periode('depot', '2026-10-15', '2026-12-20');
        $this->periode('depot', '2027-01-10', '2027-02-15', 'master');

        $page = $this->get('/login')->assertOk();

        $page->assertSee('Calendrier 2026-2027');
        $page->assertSee('role="tab"', false);
        $page->assertSee('Licence');
        $page->assertSee('Master');
        $page->assertSee('Du 15 oct. au 20 déc. 2026');
        $page->assertSee('Ouverte · 19 j');
        // Deux exemplaires : panneau (grand écran) et sous le formulaire (téléphone)
        $this->assertSame(2, substr_count($page->getContent(), 'class="cal cal-'));
    }

    public function test_les_dates_propres_a_une_filiere_sont_signalees(): void
    {
        $this->periode('depot', '2026-10-15', '2026-12-20');
        Periode::create(['annee_academique_id' => $this->annee->id, 'operation' => 'depot',
            'parcours_id' => Parcours::first()->id, 'date_debut' => '2026-11-01', 'date_fin' => '2026-11-30', 'is_open' => true]);

        $this->get('/login')->assertOk()->assertSee('Certaines filières ont leurs propres dates');
    }

    public function test_sans_annee_active_la_connexion_reste_possible(): void
    {
        $this->annee->update(['is_active' => false]);
        AnneeAcademique::flushMemo();

        $page = $this->get('/login')->assertOk();
        $page->assertDontSee('class="cal cal-', false);
        $page->assertSee('Se connecter');
    }
}
