<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Bachelier;
use App\Models\Derogation;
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
 * La pièce promise (certificat de nationalité…) se dépose depuis l'espace
 * de l'étudiant, même après soumission ou validation et période close ;
 * l'agent la vérifie, puis la déclare reçue ou la refuse avec un motif.
 */
class PieceDueDeposeeTest extends TestCase
{
    use RefreshDatabase;

    private ?\App\Models\Parcours $parcoursTest = null;
    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
    }

    private function etudiant(): User
    {
        $this->n++;
        $b = Bachelier::create(['nom' => 'ADJO' . $this->n, 'prenom' => 'Kodjo', 'sexe' => 'M',
            'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé', 'annee_bac' => '2026', 'is_registered' => true]);
        $user = User::create(['numero_identifiant' => 'KADJO' . $this->n, 'email' => "k{$this->n}@test.local",
            'password' => Hash::make('secret1234'), 'role' => 'etudiant', 'type_etudiant' => 'nouveau', 'is_active' => true]);
        $user->assignRole('etudiant');
        Student::create(['user_id' => $user->id, 'bachelier_id' => $b->id, 'nom' => 'ADJO', 'prenom' => 'Kodjo',
            'sexe' => 'M', 'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé']);

        return $user->fresh();
    }

    private function parcoursTest(): \App\Models\Parcours
    {
        return $this->parcoursTest ??= $this->parcours();
    }

    private function typeDepot(string $libelle, bool $derogeable = false, bool $cachet = false): RequestType
    {
        return RequestType::create(['label' => $libelle, 'category' => 'depot', 'grade' => $this->parcoursTest()->grade,
            'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true,
            'derogation_possible' => $derogeable, 'has_stamp' => $cachet]);
    }

    private function periode(bool $ouverte): void
    {
        $annee = \App\Models\AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);
        \App\Models\Periode::updateOrCreate(['annee_academique_id' => $annee->id, 'operation' => 'depot',
            'grade' => null, 'parcours_id' => null], ['is_open' => $ouverte]);
        \App\Models\AnneeAcademique::flushMemo();
    }

    /**
     * Dossier soumis avec le certificat de nationalité promis.
     *
     * @return array{StudentRequest, Derogation, User, RequestType}
     */
    private function dossierSousDerogation(): array
    {
        $this->periode(true);
        $user = $this->etudiant();
        $acte = RequestType::where('label', 'Acte de naissance')->first() ?? $this->typeDepot('Acte de naissance');
        $nat = RequestType::where('label', 'Certificat de nationalité')->first()
            ?? $this->typeDepot('Certificat de nationalité', true);

        $sr = StudentRequest::create(['student_id' => $user->student->id, 'category' => 'depot',
            'parcours_id' => $this->parcoursTest()->id,
            'annee_academique_id' => \App\Models\AnneeAcademique::first()->id, 'status' => 'brouillon', 'version' => 1]);
        $this->actingAs($user)->postJson('/student/requests/file/upload', ['student_request_id' => $sr->id,
            'request_type_id' => $acte->id, 'file' => $this->pdf('acte.pdf')])->assertOk();
        $this->actingAs($user)->post('/student/requests/submit', ['student_request_id' => $sr->id,
            'engagement' => 1, 'charte' => 1, 'derogations' => [$nat->id]])->assertSessionHasNoErrors();

        return [$sr->fresh(), Derogation::where('student_request_id', $sr->id)->firstOrFail(), $user, $nat];
    }

    private function pdf(string $nom = 'nationalite.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n%piece\n");
    }

    private function deposer(User $u, Derogation $d, ?UploadedFile $f = null)
    {
        return $this->actingAs($u)->postJson("/student/derogations/{$d->id}/deposer", ['file' => $f ?? $this->pdf()]);
    }

    private function agentDepot(): User
    {
        return User::where('numero_identifiant', 'AGENT001')->first()
            ?? $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter',
                'demandes.valider', 'demandes.rejeter']);
    }

    /* ── Le dépôt par l'étudiant ────────────────────── */

    public function test_l_etudiant_depose_la_piece_promise_depuis_son_espace(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $this->assertSame('soumis', $sr->status);

        // Son espace lui propose de la déposer
        $this->actingAs($u)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('Pièces à compléter')
            ->assertSee(route('student.derogations.deposer', $d), false);

        $this->deposer($u, $d)->assertOk()
            ->assertJsonFragment(['message' => "« Certificat de nationalité » déposée. L'administration va la vérifier."]);

        $d = $d->fresh();
        $this->assertSame('deposee', $d->statut);
        $this->assertNotNull($d->deposee_at);
        $this->assertSame('nationalite.pdf', $d->fichier->original_filename);
        $this->assertSame($sr->id, $d->fichier->student_request_id);
        $this->assertTrue($sr->fresh()->sousDerogation(), "Tant que l'agent n'a pas vérifié, la pièce reste due.");
        $this->assertSame('soumis', $sr->fresh()->status, 'Le dossier ne change pas de statut.');
        $this->assertTrue(AuditLog::where('action', 'depot.piece_due_deposee')->exists());

        // L'agent le voit dans la liste et sur la fiche
        $agent = $this->agentDepot();
        $this->actingAs($agent)->get('/admin/requests/depot')->assertOk()->assertSee('1 à vérifier');
        $this->actingAs($agent)->get("/admin/requests/detail/{$sr->id}")->assertOk()
            ->assertSee('Déposée par l')->assertSee('nationalite.pdf')
            ->assertSee(route('admin.derogations.refuser', $d), false);
    }

    public function test_le_depot_reste_possible_apres_validation_et_periode_close(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $sr->update(['status' => 'validé', 'validated_at' => now()]);
        $this->periode(false);

        $this->actingAs($u)->get('/student/dashboard?tab=depot')->assertOk()->assertSee('Pièces à compléter');
        $this->deposer($u, $d)->assertOk();
        $this->assertSame('deposee', $d->fresh()->statut);
    }

    public function test_un_nouveau_depot_remplace_le_precedent(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $this->deposer($u, $d, $this->pdf('premier.pdf'))->assertOk();
        $premier = $d->fresh()->fichier;

        $this->deposer($u, $d, $this->pdf('second.pdf'))->assertOk();

        $this->assertNull(RequestFile::find($premier->id));
        Storage::disk('local')->assertMissing($premier->file_path);
        $this->assertSame('second.pdf', $d->fresh()->fichier->original_filename);
        $this->assertSame(1, $sr->files()->where('request_type_id', $d->request_type_id)->count());
    }

    /* ── La vérification par l'agent ────────────────── */

    public function test_l_agent_declare_la_piece_recue(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $this->deposer($u, $d)->assertOk();

        $this->actingAs($this->agentDepot())->post("/admin/derogations/{$d->id}/lever")->assertSessionHasNoErrors();

        $d = $d->fresh();
        $this->assertSame('levee', $d->statut);
        $this->assertTrue($d->fichier->is_valid);
        $this->assertTrue($d->fichier->is_locked, 'Reçue, la pièce ne se remplace plus.');
        $this->assertFalse($sr->fresh()->sousDerogation());

        // Plus rien à compléter côté étudiant, et plus de dépôt possible
        $this->actingAs($u)->get('/student/dashboard?tab=depot')->assertOk()->assertDontSee('Pièces à compléter');
        $this->deposer($u, $d)->assertStatus(422);
    }

    public function test_sur_un_dossier_deja_valide_la_piece_recue_est_tamponnee(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $d->requestType->update(['has_stamp' => true]);
        $sr->update(['status' => 'validé', 'validated_at' => now()]);

        // Un vrai PDF (une page), pour que le cachet puisse s'y poser
        $pdf = new \TCPDF();
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $pdf->Write(0, 'Certificat de nationalite');
        $chemin = tempnam(sys_get_temp_dir(), 'nat');
        file_put_contents($chemin, $pdf->Output('', 'S'));

        try {
            $this->deposer($u, $d->fresh(), new UploadedFile($chemin, 'nationalite.pdf', 'application/pdf', null, true))->assertOk();
            $this->actingAs($this->agentDepot())->post("/admin/derogations/{$d->id}/lever")
                ->assertSessionHasNoErrors()->assertSessionHas('success');

            $fichier = $d->fresh()->fichier;
            $this->assertTrue($fichier->is_stamped, 'Déjà validé : la pièce reçoit son cachet à la réception.');
            Storage::disk('local')->assertExists($fichier->stamped_file_path);
        } finally {
            @unlink($chemin);
        }
    }

    public function test_l_agent_refuse_avec_un_motif_que_l_etudiant_voit(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();
        $this->deposer($u, $d)->assertOk();
        $fichier = $d->fresh()->fichier;
        $agent = $this->agentDepot();

        // Le motif est exigé
        $this->actingAs($agent)->post("/admin/derogations/{$d->id}/refuser", ['motif' => ''])->assertSessionHasErrors('motif');
        $this->assertSame('deposee', $d->fresh()->statut);

        $this->actingAs($agent)->post("/admin/derogations/{$d->id}/refuser", ['motif' => 'Document illisible'])
            ->assertSessionHasNoErrors();

        $d = $d->fresh();
        $this->assertSame('engagee', $d->statut, 'La pièce redevient attendue.');
        $this->assertSame('Document illisible', $d->motif);
        $this->assertNull(RequestFile::find($fichier->id), "Le document refusé ne doit pas partir dans les archives.");
        Storage::disk('local')->assertMissing($fichier->file_path);
        $this->assertTrue(AuditLog::where('action', 'depot.piece_due_refusee')->exists());

        $this->actingAs($u)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('Votre dépôt a été refusé')->assertSee('Document illisible');

        // Il en dépose une autre : le motif s'efface
        $this->deposer($u, $d, $this->pdf('nationalite-nette.pdf'))->assertOk();
        $this->assertSame('deposee', $d->fresh()->statut);
        $this->assertNull($d->fresh()->motif);
    }

    /* ── Garde-fous ─────────────────────────────────── */

    public function test_garde_fous(): void
    {
        [$sr, $d, $u] = $this->dossierSousDerogation();

        // Un autre étudiant
        [, , $autre] = $this->dossierSousDerogation();
        $this->deposer($autre, $d)->assertForbidden();

        // Un fichier qui n'est ni PDF ni image
        $this->deposer($u, $d, UploadedFile::fake()->create('virus.exe', 10))->assertStatus(422);

        // Une pièce qui recevra le cachet : PDF exigé
        $d->requestType->update(['has_stamp' => true]);
        $this->deposer($u, $d->fresh(), UploadedFile::fake()->image('photo.jpg'))->assertStatus(422);

        // Un dossier rejeté n'accepte plus rien
        $sr->update(['status' => 'rejeté']);
        $this->deposer($u, $d->fresh())->assertStatus(422);
        $this->assertSame('engagee', $d->fresh()->statut);

        // Un agent d'une autre procédure ne vérifie pas
        $sr->update(['status' => 'soumis']);
        $this->deposer($u, $d->fresh())->assertOk();
        $autreAgent = $this->agent(['acceder-backoffice', 'demandes.voir', 'releve.traiter'], 'AGENT009');
        $this->actingAs($autreAgent)->post("/admin/derogations/{$d->id}/refuser", ['motif' => 'x'])->assertForbidden();
        $this->actingAs($autreAgent)->post("/admin/derogations/{$d->id}/lever")->assertForbidden();
        $this->assertSame('deposee', $d->fresh()->statut);
    }

    public function test_pendant_une_correction_le_chargement_habituel_la_marque_deposee(): void
    {
        [$sr, $d, $u, $nat] = $this->dossierSousDerogation();
        $sr->update(['status' => 'en_correction']);

        $this->actingAs($u)->postJson('/student/requests/file/upload', ['student_request_id' => $sr->id,
            'request_type_id' => $nat->id, 'file' => $this->pdf()])->assertOk();
        $this->assertSame('deposee', $d->fresh()->statut);

        // Et s'il retire ce fichier, la pièce redevient attendue
        $this->actingAs($u)->deleteJson('/student/requests/file/' . $d->fresh()->request_file_id)->assertOk();
        $this->assertSame('engagee', $d->fresh()->statut);
        $this->assertNull($d->fresh()->request_file_id);
    }
}
