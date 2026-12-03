<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\AuditLog;
use App\Models\Bachelier;
use App\Models\Periode;
use App\Models\RequestType;
use App\Models\Student;
use App\Models\StudentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * La charte de bonne conduite, acceptée en ligne.
 *
 * L'étudiant la lit, coche « J'accepte la charte » à côté de l'engagement,
 * et ne peut soumettre son dépôt qu'avec les deux. Une fois le dossier
 * validé, il reçoit sa charte remplie à son nom, avec un cachet
 * « Lu et approuvé » : la signature manuscrite n'est plus nécessaire.
 */
class CharteBonneConduiteTest extends TestCase
{
    use RefreshDatabase;

    private ?\App\Models\Parcours $parcoursTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
    }

    private function parcoursTest(): \App\Models\Parcours
    {
        return $this->parcoursTest ??= $this->parcours();
    }

    private function etudiant(string $id = 'KADJO', string $nom = 'ADJO'): User
    {
        $bachelier = Bachelier::create([
            'nom' => $nom, 'prenom' => 'Kodjo', 'sexe' => 'M',
            'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé',
            'annee_bac' => '2026', 'is_registered' => true,
        ]);
        $user = User::create([
            'numero_identifiant' => $id, 'email' => strtolower($id) . '@test.local',
            'password' => Hash::make('secret1234'), 'role' => 'etudiant',
            'type_etudiant' => 'nouveau', 'is_active' => true,
        ]);
        $user->assignRole('etudiant');
        Student::create([
            'user_id' => $user->id, 'bachelier_id' => $bachelier->id,
            'nom' => $nom, 'prenom' => 'Kodjo', 'sexe' => 'M',
            'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé',
        ]);

        return $user->fresh();
    }

    private function depot(User $user): StudentRequest
    {
        $annee = AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);
        Periode::updateOrCreate(['annee_academique_id' => $annee->id, 'operation' => 'depot',
            'grade' => null, 'parcours_id' => null], ['is_open' => true]);
        AnneeAcademique::flushMemo();

        return StudentRequest::create([
            'student_id' => $user->student->id, 'category' => 'depot',
            'parcours_id' => $this->parcoursTest()->id,
            'annee_academique_id' => $annee->id, 'status' => 'brouillon', 'version' => 1,
        ]);
    }

    private function soumettre(User $user, StudentRequest $sr, array $cases)
    {
        return $this->actingAs($user)->post('/student/requests/submit',
            ['student_request_id' => $sr->id] + $cases);
    }

    private function valider(StudentRequest $sr): StudentRequest
    {
        $sr->update(['status' => 'validé', 'validated_at' => now()]);

        return $sr->fresh();
    }

    /* ── Soumission ─────────────────────────────────── */

    public function test_sans_la_charte_le_depot_ne_part_pas(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->soumettre($user, $sr, ['engagement' => 1])->assertSessionHasErrors();

        $this->assertSame('brouillon', $sr->fresh()->status);
        $this->assertNull($sr->fresh()->charte_acceptee_at);
    }

    public function test_avec_l_engagement_et_la_charte_le_depot_part(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);

        $sr = $sr->fresh();
        $this->assertSame('soumis', $sr->status);
        $this->assertNotNull($sr->charte_acceptee_at, "La date d'acceptation doit être conservée.");
        $this->assertTrue(AuditLog::where('action', 'depot.charte_acceptee')->exists(),
            "L'acceptation est tracée dans le journal.");
    }

    public function test_une_resoumission_ne_deplace_pas_la_date_d_acceptation(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);
        $premiere = $sr->fresh()->charte_acceptee_at;

        $sr->update(['status' => 'en_correction']);
        $this->travel(3)->days();
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);

        $this->assertSame('soumis', $sr->fresh()->status);
        $this->assertEquals($premiere, $sr->fresh()->charte_acceptee_at, 'La première acceptation fait foi.');
    }

    /* ── Lecture et remise de la charte ─────────────── */

    public function test_l_etudiant_peut_lire_la_charte(): void
    {
        $res = $this->actingAs($this->etudiant())->get('/student/charte')->assertOk();

        $this->assertStringContainsString('application/pdf', $res->headers->get('Content-Type'));
    }

    public function test_la_charte_signee_n_est_remise_qu_apres_validation(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);

        $this->actingAs($user)->get("/student/requests/{$sr->id}/charte")->assertNotFound();

        $this->valider($sr->fresh());
        $res = $this->actingAs($user)->get("/student/requests/{$sr->id}/charte")->assertOk();

        $this->assertStringContainsString('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertStringContainsString('Charte-bonne-conduite-kodjo-adjo.pdf', $res->headers->get('Content-Disposition'));
    }

    public function test_sans_acceptation_en_ligne_pas_de_charte_signee(): void
    {
        // Dossier validé avant la mise en service : la charte papier fait foi
        $user = $this->etudiant();
        $sr = $this->valider($this->depot($user));

        $this->actingAs($user)->get("/student/requests/{$sr->id}/charte")->assertNotFound();
    }

    public function test_un_autre_etudiant_ne_peut_pas_obtenir_la_charte(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);
        $this->valider($sr->fresh());

        $intrus = $this->etudiant('KOFFI', 'KOFFI');
        $this->actingAs($intrus)->get("/student/requests/{$sr->id}/charte")->assertForbidden();
    }

    public function test_l_agent_du_depot_consulte_la_charte_signee(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);
        $sr = $this->valider($sr->fresh());

        $agent = $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter']);
        $this->actingAs($agent)->get("/admin/requests/{$sr->id}/charte")->assertOk();
        $this->actingAs($agent)->get("/admin/requests/detail/{$sr->id}")
            ->assertOk()->assertSee('Charte signée de l');

        $autre = $this->agent(['acceder-backoffice', 'demandes.voir', 'releve.traiter'], 'AGENT002');
        $this->actingAs($autre)->get("/admin/requests/{$sr->id}/charte")->assertForbidden();
    }

    /* ── Dossiers soumis avant la case à cocher ─────── */

    public function test_les_depots_deja_soumis_sont_reputes_avoir_accepte_la_charte(): void
    {
        $soumisLe = now()->subDays(10)->startOfSecond();

        $valide = $this->depot($this->etudiant('A1', 'AKAKPO'));
        $valide->update(['status' => 'validé', 'submitted_at' => $soumisLe, 'validated_at' => now()]);
        $enAttente = $this->depot($this->etudiant('A2', 'BAKO'));
        $enAttente->update(['status' => 'soumis', 'submitted_at' => $soumisLe]);
        $brouillon = $this->depot($this->etudiant('A3', 'DOGBE'));
        $dejaAccepte = $this->depot($this->etudiant('A4', 'ESSO'));
        $dejaAccepte->update(['status' => 'soumis', 'submitted_at' => $soumisLe,
            'charte_acceptee_at' => now()->subDay()->startOfSecond()]);
        $avant = $dejaAccepte->fresh()->charte_acceptee_at;

        (require database_path('migrations/2026_12_03_093000_charte_reputee_acceptee_des_dossiers_deja_soumis.php'))->up();

        $this->assertEquals($soumisLe, $valide->fresh()->charte_acceptee_at, 'Date retenue : la soumission.');
        $this->assertEquals($soumisLe, $enAttente->fresh()->charte_acceptee_at);
        $this->assertNull($brouillon->fresh()->charte_acceptee_at, 'Un brouillon cochera la case lui-même.');
        $this->assertEquals($avant, $dejaAccepte->fresh()->charte_acceptee_at, 'Une acceptation réelle n\'est pas écrasée.');

        // Et le dossier validé reçoit sa charte signée
        $this->actingAs($valide->student->user)->get("/student/requests/{$valide->id}/charte")->assertOk();
    }

    public function test_la_piece_charte_renvoie_a_la_charte_a_lire(): void
    {
        RequestType::create([
            'label' => "Charte de bonne conduite de l'étudiant", 'category' => 'depot',
            'grade' => $this->parcoursTest()->grade, 'type_etudiant' => 'both',
            'is_required' => true, 'is_active' => true,
        ]);
        $user = $this->etudiant();
        $this->depot($user);

        $this->actingAs($user)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('Cette pièce est liée à la charte de bonne conduite');
    }

    /* ── Écran ──────────────────────────────────────── */

    public function test_l_ecran_de_depot_propose_la_charte_et_l_avancement(): void
    {
        RequestType::create([
            'label' => 'Acte de naissance', 'category' => 'depot',
            'grade' => $this->parcoursTest()->grade, 'type_etudiant' => 'both',
            'is_required' => true, 'is_active' => true,
        ]);
        $user = $this->etudiant();
        $this->depot($user);

        $page = $this->actingAs($user)->get('/student/dashboard?tab=depot')->assertOk();

        $page->assertSee('Pièces obligatoires chargées');
        $page->assertSee('0 / 1', false);
        $page->assertSee('Bienvenue dans votre espace. Déposez vos dossiers');
        $page->assertDontSee('Bienvenue dans votre espace —');
    }

    public function test_la_case_charte_accompagne_l_engagement(): void
    {
        $user = $this->etudiant();
        $sr = $this->depot($user);   // aucune pièce exigée : le formulaire de soumission s'affiche

        $page = $this->actingAs($user)->get('/student/dashboard?tab=depot')->assertOk();

        $page->assertSee('name="engagement"', false);
        $page->assertSee('name="charte"', false);
        $page->assertSee('Lire la charte (PDF)');
        $page->assertSee(route('student.charte'), false);

        // Validé : le bouton de téléchargement remplace le formulaire
        $this->soumettre($user, $sr, ['engagement' => 1, 'charte' => 1]);
        $this->valider($sr->fresh());
        $this->actingAs($user)->get('/student/dashboard?tab=depot')
            ->assertSee('Ma charte signée')
            ->assertSee(route('student.requests.charte', $sr), false);
    }
}
