<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Student;
use App\Models\StudentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Courbes jour par jour (dépôts reçus, dossiers validés) et listes dans
 * l'ordre d'arrivée : on traite d'abord ce qui attend depuis le plus
 * longtemps.
 */
class TableauDeBordJourParJourTest extends TestCase
{
    use RefreshDatabase;

    private AnneeAcademique $annee;

    private function dossier(string $nom, string $statut, string $soumis, ?string $valide = null): StudentRequest
    {
        $this->annee ??= AnneeAcademique::create(['libelle' => '2026-2027', 'date_debut' => '2026-09-01',
            'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);

        $u = User::create(['numero_identifiant' => $nom, 'email' => strtolower($nom) . '@t.l',
            'password' => Hash::make('x1234567'), 'role' => 'etudiant', 'type_etudiant' => 'ancien', 'is_active' => true]);
        $st = Student::create(['user_id' => $u->id, 'nom' => $nom, 'prenom' => 'P', 'sexe' => 'F',
            'date_naissance' => '2003-01-01', 'lieu_naissance' => 'Kara']);

        return StudentRequest::create(['student_id' => $st->id, 'category' => 'depot',
            'parcours_id' => $this->parcours($nom)->id, 'annee_academique_id' => $this->annee->id,
            'status' => $statut, 'version' => 1, 'submitted_at' => $soumis, 'validated_at' => $valide]);
    }

    public function test_les_courbes_comptent_par_jour_les_depots_et_les_validations(): void
    {
        $this->socle();
        $this->travelTo(\Carbon\Carbon::parse('2026-11-10 12:00'));

        $this->dossier('A', 'validé', '2026-11-05 09:00', '2026-11-07 10:00');
        $this->dossier('B', 'soumis', '2026-11-05 15:00');
        $this->dossier('C', 'soumis', '2026-11-08 08:00');

        $serie = $this->actingAs($this->superAdmin())->get('/admin/dashboard')
            ->assertOk()->viewData('chartData')['par_jour'];

        // Du premier jour d'activité à aujourd'hui, sans trou
        $this->assertSame(['2026-11-05', '2026-11-06', '2026-11-07', '2026-11-08',
                           '2026-11-09', '2026-11-10'], $serie['jours']);
        $this->assertSame([2, 0, 0, 1, 0, 0], $serie['depots'], 'Deux dépôts le 5, un le 8, zéro les autres jours.');
        $this->assertSame([0, 0, 1, 0, 0, 0], $serie['validations'], 'Une validation, le 7.');
    }

    public function test_une_annee_sans_activite_donne_une_courbe_vide(): void
    {
        $this->socle();

        $serie = $this->actingAs($this->superAdmin())->get('/admin/dashboard')
            ->assertOk()->viewData('chartData')['par_jour'];

        $this->assertSame([], $serie['jours']);
    }

    public function test_la_liste_des_demandes_commence_par_les_plus_anciennes(): void
    {
        $this->socle();
        $recent  = $this->dossier('RECENT', 'soumis', '2026-11-20 09:00');
        $ancien  = $this->dossier('ANCIEN', 'soumis', '2026-10-02 09:00');
        $milieu  = $this->dossier('MILIEU', 'soumis', '2026-11-01 09:00');
        $valide  = $this->dossier('VALIDE', 'validé', '2026-09-15 09:00', '2026-09-20 09:00');

        $ordre = $this->actingAs($this->superAdmin())
            ->get('/admin/requests/depot?annee_id=all')->assertOk()
            ->viewData('requests')->pluck('id')->all();

        // Les demandes en attente d'abord, de la plus ancienne à la plus
        // récente ; une demande déjà validée vient après, même plus ancienne.
        $this->assertSame([$ancien->id, $milieu->id, $recent->id, $valide->id], $ordre);
    }
}
