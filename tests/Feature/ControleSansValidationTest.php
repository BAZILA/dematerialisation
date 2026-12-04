<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\AuditLog;
use App\Models\Bachelier;
use App\Models\RequestFile;
use App\Models\RequestType;
use App\Models\Student;
use App\Models\StudentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * « Enregistrer le contrôle » : l'agent constate que tout est correct et
 * l'enregistre SANS valider. Le dossier reste en attente, mais la liste
 * l'affiche « Contrôlé ».
 */
class ControleSansValidationTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
    }

    private function agentDepot(string $id = 'AGENT001'): User
    {
        return $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter',
            'demandes.valider', 'demandes.rejeter'], $id);
    }

    /** Un dépôt soumis avec deux pièces. @return array{StudentRequest, RequestFile, RequestFile, User} */
    private function dossierSoumis(string $nom = 'ADJO'): array
    {
        $this->n++;
        $parcours = \App\Models\Parcours::first() ?? $this->parcours();
        $b = Bachelier::create(['nom' => $nom, 'prenom' => 'Kodjo', 'sexe' => 'M', 'date_naissance' => '2006-01-10',
            'lieu_naissance' => 'Lomé', 'annee_bac' => '2026', 'is_registered' => true]);
        $user = User::create(['numero_identifiant' => 'ETU' . $this->n, 'email' => "e{$this->n}@test.local",
            'password' => Hash::make('secret1234'), 'role' => 'etudiant', 'type_etudiant' => 'nouveau', 'is_active' => true]);
        $user->assignRole('etudiant');
        $student = Student::create(['user_id' => $user->id, 'bachelier_id' => $b->id, 'nom' => $nom, 'prenom' => 'Kodjo',
            'sexe' => 'M', 'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé']);
        $annee = AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);

        $sr = StudentRequest::create(['student_id' => $student->id, 'category' => 'depot', 'parcours_id' => $parcours->id,
            'annee_academique_id' => $annee->id, 'status' => 'soumis', 'submitted_at' => now(), 'version' => 2]);

        $fichiers = [];
        foreach (['Acte de naissance', 'Photo'] as $libelle) {
            $type = RequestType::firstOrCreate(['label' => $libelle, 'category' => 'depot'],
                ['grade' => 'licence', 'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true]);
            Storage::disk('local')->put("requests/{$sr->id}/{$type->id}.pdf", '%PDF-1.4');
            $fichiers[] = RequestFile::create(['student_request_id' => $sr->id, 'request_type_id' => $type->id,
                'file_path' => "requests/{$sr->id}/{$type->id}.pdf", 'stored_filename' => "{$type->id}.pdf",
                'original_filename' => "{$type->id}.pdf", 'mime_type' => 'application/pdf', 'file_size' => 8]);
        }

        return [$sr->fresh(), $fichiers[0], $fichiers[1], $user];
    }

    private function controler(User $agent, StudentRequest $sr, array $corrects, array $commentaires = [], ?string $retour = null)
    {
        return $this->actingAs($agent)->post("/admin/requests/{$sr->id}/controle", array_filter([
            'file_valid' => array_fill_keys($corrects, '1'),
            'file_comments' => $commentaires,
            'retour' => $retour,
        ], fn ($v) => $v !== null));
    }

    public function test_tout_correct_s_enregistre_sans_valider(): void
    {
        [$sr, $a, $b] = $this->dossierSoumis();
        $agent = $this->agentDepot();

        // Retour à la liste des dossiers de la procédure, la ligne mise en évidence
        $this->controler($agent, $sr, [$a->id, $b->id])
            ->assertRedirect(route('admin.requests.index', ['category' => 'depot']))
            ->assertSessionHas('dossier_controle', $sr->id);

        $sr = $sr->fresh();
        $this->assertSame('soumis', $sr->status, 'Le dossier reste en attente.');
        $this->assertNull($sr->validated_at);
        $this->assertNotNull($sr->verifie_at);
        $this->assertSame($agent->id, $sr->verifie_par);
        $this->assertTrue($sr->estControle());
        $this->assertTrue($a->fresh()->is_valid);
        $this->assertFalse((bool) $a->fresh()->is_locked, 'Rien n\'est verrouillé avant la décision.');
        $this->assertTrue(AuditLog::where('action', 'demande.controle')->exists());
    }

    public function test_un_controle_partiel_laisse_un_signe_partiel(): void
    {
        [$sr, $a, $b] = $this->dossierSoumis();

        $this->controler($this->agentDepot(), $sr, [$a->id], [$b->id => 'Photo floue, à revoir']);

        $sr = $sr->fresh();
        $this->assertNotNull($sr->verifie_at, 'Un contrôle partiel laisse aussi son signe.');
        $this->assertFalse($sr->estControle());
        $this->assertTrue($sr->estControlePartiel());
        $this->assertSame(['corrects' => 1, 'total' => 2], $sr->bilanControle());
        $this->assertSame(['Photo'], $sr->piecesARevoir());
        $this->assertTrue($a->fresh()->is_valid);
        $this->assertNull($b->fresh()->is_valid, 'Non coché = pas encore constaté, jamais « refusé ».');
        $this->assertSame('Photo floue, à revoir', $b->fresh()->admin_comment);

        // La page de traitement les restitue
        $this->actingAs($this->agentDepot('AGENT002'))->get("/admin/requests/detail/{$sr->id}")
            ->assertOk()->assertSee('Photo floue, à revoir')->assertSee('Enregistrer le contrôle')
            ->assertSee('Contrôle partiel : 1/2');

        // Et la liste le signale en orange, avec le compte
        $this->actingAs(User::where('numero_identifiant', 'AGENT002')->first())->get('/admin/requests/depot')
            ->assertOk()->assertSee('Contrôle partiel 1/2');
    }

    public function test_le_retour_garde_les_filtres_de_la_liste_et_refuse_l_exterieur(): void
    {
        [$sr, $a, $b] = $this->dossierSoumis();
        $agent = $this->agentDepot();

        // La liste d'où venait l'agent, avec ses filtres et sa page
        $liste = url('/admin/requests/depot') . '?status=soumis&page=2';
        $this->controler($agent, $sr, [$a->id], [], $liste)->assertRedirect($liste);

        // Le tableau de bord aussi
        $this->controler($agent, $sr, [$a->id], [], url('/admin/dashboard'))->assertRedirect(url('/admin/dashboard'));

        // Jamais ailleurs : autre site, fiche, téléchargement de pièce
        $parDefaut = route('admin.requests.index', ['category' => 'depot']);
        foreach (['https://exemple-malveillant.test/admin/requests/depot', '//exemple-malveillant.test/x',
                     url("/admin/requests/detail/{$sr->id}"), url("/admin/requests/file/{$a->id}/download"),
                     url('/logout'), 'javascript:alert(1)'] as $piege) {
            $this->controler($agent, $sr, [$a->id], [], $piege)->assertRedirect($parDefaut);
        }
    }

    public function test_la_liste_d_attente_signale_les_dossiers_controles(): void
    {
        [$controle, $a, $b] = $this->dossierSoumis('AKAKPO');
        [$autre] = $this->dossierSoumis('BAKO');
        $agent = $this->agentDepot();
        $this->controler($agent, $controle, [$a->id, $b->id]);

        $html = $this->actingAs($agent)->get('/admin/requests/depot')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'fa-clipboard-check'), 'Un seul dossier porte le signe.');
        $this->assertStringNotContainsString('Contrôle partiel', $html, 'Aucun contrôle partiel ici.');
        $this->assertStringContainsString('Contrôlé', $html);

        $this->actingAs($agent)->get('/admin/dashboard')->assertOk()->assertSee('fa-clipboard-check', false);
    }

    public function test_les_notes_de_controle_restent_internes_tant_que_le_dossier_attend(): void
    {
        [$sr, $a, $b, $etudiant] = $this->dossierSoumis();
        $this->controler($this->agentDepot(), $sr, [$a->id], [$b->id => 'Note interne de contrôle']);

        $this->actingAs($etudiant)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertDontSee('Note interne de contrôle');
    }

    public function test_le_signe_tombe_quand_le_dossier_change(): void
    {
        [$sr, $a, $b, $etudiant] = $this->dossierSoumis();
        $agent = $this->agentDepot();
        $this->controler($agent, $sr, [$a->id, $b->id]);

        // Renvoi en correction : le contrôle ne vaut plus
        $this->actingAs($agent)->post("/admin/requests/{$sr->id}/reject", ['file_valid' => [$a->id => '1']]);
        $this->assertNull($sr->fresh()->verifie_at);

        // Re-contrôlé après resoumission : la soumission efface aussi le signe
        $sr->update(['status' => 'soumis', 'verifie_at' => now(), 'verifie_par' => $agent->id]);
        $sr->update(['status' => 'en_correction']);
        \App\Models\Periode::updateOrCreate(['annee_academique_id' => $sr->annee_academique_id, 'operation' => 'depot',
            'grade' => null, 'parcours_id' => null], ['is_open' => true]);
        AnneeAcademique::flushMemo();
        // L'étudiant remplace la pièce renvoyée (sinon la resoumission est refusée)
        $b->fresh()->update(['is_valid' => null]);
        $this->actingAs($etudiant)->post('/student/requests/submit',
            ['student_request_id' => $sr->id, 'engagement' => 1, 'charte' => 1]);
        $this->assertSame('soumis', $sr->fresh()->status);
        $this->assertNull($sr->fresh()->verifie_at, 'Pièces peut-être changées : à recontrôler.');
    }

    public function test_un_dossier_controle_se_valide_comme_avant(): void
    {
        [$sr, $a, $b] = $this->dossierSoumis();
        $agent = $this->agentDepot();
        $this->controler($agent, $sr, [$a->id, $b->id]);

        $this->actingAs($agent)->post("/admin/requests/{$sr->id}/validate", ['admin_comment' => 'OK']);

        $this->assertSame('validé', $sr->fresh()->status);
    }

    public function test_garde_fous(): void
    {
        [$sr, $a] = $this->dossierSoumis();

        // Un agent d'une autre procédure
        $autre = $this->agent(['acceder-backoffice', 'demandes.voir', 'releve.traiter'], 'AGENT009');
        $this->controler($autre, $sr, [$a->id])->assertForbidden();

        // Un dossier qui n'est plus en attente
        $sr->update(['status' => 'validé', 'validated_at' => now()]);
        $this->controler($this->agentDepot(), $sr, [$a->id])->assertSessionHasErrors();
        $this->assertNull($sr->fresh()->verifie_at);
    }
}
