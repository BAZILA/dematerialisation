<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Bachelier;
use App\Models\Periode;
use App\Models\RequestFile;
use App\Models\RequestType;
use App\Models\Student;
use App\Models\StudentRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 1. Une pièce renvoyée « à corriger » doit être remplacée avant de
 *    pouvoir resoumettre (elle comptait comme fournie).
 * 2. Les dossiers validés, dans la liste comme dans l'archive, se rangent
 *    du plus récemment validé au plus ancien.
 */
class CorrectionEtOrdreDesDossiersTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;
    private ?AnneeAcademique $annee = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
        $this->annee = AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);
        Periode::updateOrCreate(['annee_academique_id' => $this->annee->id, 'operation' => 'depot',
            'grade' => null, 'parcours_id' => null], ['is_open' => true]);
        AnneeAcademique::flushMemo();
    }

    private function piece(string $libelle, bool $plusieurs = false): RequestType
    {
        $parcours = \App\Models\Parcours::first() ?? $this->parcours();

        return RequestType::firstOrCreate(['label' => $libelle, 'category' => 'depot'],
            ['grade' => $parcours->grade, 'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true,
             'plusieurs_fichiers' => $plusieurs]);
    }

    /** @return array{StudentRequest, User} */
    private function dossier(string $nom, string $statut = 'brouillon', array $extra = []): array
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

        $sr = StudentRequest::create(array_merge(['student_id' => $student->id, 'category' => 'depot',
            'parcours_id' => $parcours->id, 'annee_academique_id' => $this->annee->id, 'status' => $statut,
            'version' => 1], $extra));

        return [$sr, $user];
    }

    private function fichier(StudentRequest $sr, RequestType $type, ?bool $valide = null, string $nom = 'f.pdf'): RequestFile
    {
        $chemin = "requests/{$sr->id}/" . uniqid() . '.pdf';
        Storage::disk('local')->put($chemin, '%PDF-1.4');

        return RequestFile::create(['student_request_id' => $sr->id, 'request_type_id' => $type->id,
            'file_path' => $chemin, 'stored_filename' => basename($chemin), 'original_filename' => $nom,
            'mime_type' => 'application/pdf', 'file_size' => 8, 'is_valid' => $valide, 'is_locked' => $valide === true]);
    }

    private function soumettre(User $u, StudentRequest $sr)
    {
        return $this->actingAs($u)->post('/student/requests/submit',
            ['student_request_id' => $sr->id, 'engagement' => 1, 'charte' => 1]);
    }

    private function charger(User $u, StudentRequest $sr, RequestType $type, string $nom = 'corrige.pdf')
    {
        $cle = $type->plusieursFichiers() ? 'fichiers' : 'file';
        $f = UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n%corrige\n");

        return $this->actingAs($u)->postJson('/student/requests/file/upload', [
            'student_request_id' => $sr->id, 'request_type_id' => $type->id,
            $cle => $cle === 'fichiers' ? [$f] : $f,
        ]);
    }

    /* ── Correction ─────────────────────────────────── */

    public function test_la_premiere_soumission_exige_toutes_les_pieces_obligatoires(): void
    {
        $acte = $this->piece('Acte de naissance');
        $photo = $this->piece('Photo');
        [$sr, $u] = $this->dossier('ADJO');
        $this->fichier($sr, $acte);

        $this->soumettre($u, $sr)->assertSessionHasErrors();
        $this->assertSame('brouillon', $sr->fresh()->status);

        $this->fichier($sr, $photo);
        $this->soumettre($u, $sr)->assertSessionHasNoErrors();
        $this->assertSame('soumis', $sr->fresh()->status);
    }

    public function test_une_piece_a_corriger_non_remplacee_bloque_la_resoumission(): void
    {
        $acte = $this->piece('Acte de naissance');
        $photo = $this->piece('Photo');
        [$sr, $u] = $this->dossier('BAKO', 'en_correction');
        $this->fichier($sr, $acte, true);
        $this->fichier($sr, $photo, false);   // renvoyée à corriger

        // Sans toucher la pièce : refusé, avec son nom
        $this->soumettre($u, $sr)->assertSessionHasErrors();
        $this->assertStringContainsString('Photo', session('errors')->first());
        $this->assertSame('en_correction', $sr->fresh()->status);

        // La carte « Soumettre » le dit, et le bouton reste verrouillé
        $this->actingAs($u)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('À corriger avant de soumettre à nouveau')
            ->assertDontSee('id="formSoumission-' . $sr->id . '"', false);

        // Fichier corrigé chargé : la resoumission passe
        $this->charger($u, $sr, $photo)->assertOk();
        $this->soumettre($u, $sr)->assertSessionHasNoErrors();
        $this->assertSame('soumis', $sr->fresh()->status);
    }

    public function test_un_versement_refuse_se_retire_ou_se_remplace(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        [$sr, $u] = $this->dossier('KOFFI', 'en_correction');
        $this->fichier($sr, $paiement, true, 'tranche-1.pdf');
        $mauvais = $this->fichier($sr, $paiement, false, 'tranche-2-floue.pdf');

        // Ajouter un versement ne suffit pas : le refusé est toujours là
        $this->charger($u, $sr, $paiement, 'tranche-2-nette.pdf')->assertOk();
        $this->soumettre($u, $sr)->assertSessionHasErrors();

        // Le retirer débloque
        $this->actingAs($u)->deleteJson("/student/requests/file/{$mauvais->id}")->assertOk();
        $this->soumettre($u, $sr)->assertSessionHasNoErrors();
        $this->assertSame('soumis', $sr->fresh()->status);
    }

    /* ── Ordre ──────────────────────────────────────── */

    public function test_les_valides_vont_du_plus_recent_au_plus_ancien(): void
    {
        // Soumis dans l'ordre inverse de leur validation : l'ancien tri (par
        // date de soumission) donnerait ANCIEN, MILIEU, RECENT.
        $this->dossier('ANCIEN', 'validé', ['validated_at' => now()->subDays(5), 'submitted_at' => now()->subDays(9)]);
        $this->dossier('RECENT', 'validé', ['validated_at' => now()->subHour(), 'submitted_at' => now()->subDays(1)]);
        $this->dossier('MILIEU', 'validé', ['validated_at' => now()->subDays(2), 'submitted_at' => now()->subDays(3)]);

        $agent = $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter'], 'AGENT001');
        $liste = $this->actingAs($agent)->get('/admin/requests/depot?status=validé')->assertOk();
        $liste->assertSeeInOrder(['RECENT', 'MILIEU', 'ANCIEN']);

        $archiviste = $this->superAdmin();
        $this->actingAs($archiviste)->get('/admin/archives?annee_id=all')->assertOk()
            ->assertSeeInOrder(['RECENT', 'MILIEU', 'ANCIEN']);
    }

    public function test_les_dossiers_en_attente_restent_dans_l_ordre_d_arrivee(): void
    {
        $this->dossier('PREMIER', 'soumis', ['submitted_at' => now()->subDays(3)]);
        $this->dossier('SECOND', 'soumis', ['submitted_at' => now()->subDay()]);

        $agent = $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter'], 'AGENT001');
        $this->actingAs($agent)->get('/admin/requests/depot')->assertOk()->assertSeeInOrder(['PREMIER', 'SECOND']);
    }
}
