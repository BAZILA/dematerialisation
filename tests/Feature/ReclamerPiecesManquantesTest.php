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
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Le certificat de nationalité, devenu obligatoire après coup, manque dans
 * des dossiers déjà validés : on le leur réclame comme un engagement.
 */
class ReclamerPiecesManquantesTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;
    private RequestType $acte;
    private RequestType $nationalite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
        $grade = $this->parcours()->grade;
        $this->acte = RequestType::create(['label' => 'Acte de naissance', 'category' => 'depot', 'grade' => $grade,
            'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true]);
        $this->nationalite = RequestType::create(['label' => 'Certificat de nationalité', 'category' => 'depot',
            'grade' => $grade, 'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true]);
    }

    /** @return array{StudentRequest, User} */
    private function dossier(string $statut, array $pieces): array
    {
        $this->n++;
        $b = Bachelier::create(['nom' => 'ETU' . $this->n, 'prenom' => 'Kodjo', 'sexe' => 'M', 'date_naissance' => '2006-01-10',
            'lieu_naissance' => 'Lomé', 'annee_bac' => '2026', 'is_registered' => true]);
        $u = User::create(['numero_identifiant' => 'ETU' . $this->n, 'email' => "e{$this->n}@test.local",
            'password' => Hash::make('secret1234'), 'role' => 'etudiant', 'type_etudiant' => 'nouveau', 'is_active' => true]);
        $u->assignRole('etudiant');
        $st = Student::create(['user_id' => $u->id, 'bachelier_id' => $b->id, 'nom' => 'ETU' . $this->n, 'prenom' => 'Kodjo',
            'sexe' => 'M', 'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé']);
        $annee = \App\Models\AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);
        $sr = StudentRequest::create(['student_id' => $st->id, 'category' => 'depot', 'parcours_id' => \App\Models\Parcours::first()->id,
            'annee_academique_id' => $annee->id, 'status' => $statut, 'version' => 2, 'submitted_at' => now(),
            'validated_at' => $statut === 'validé' ? now() : null]);
        foreach ($pieces as $type) {
            RequestFile::create(['student_request_id' => $sr->id, 'request_type_id' => $type->id,
                'file_path' => "requests/{$sr->id}/{$type->id}.pdf", 'stored_filename' => "{$type->id}.pdf",
                'original_filename' => "{$type->id}.pdf", 'mime_type' => 'application/pdf', 'file_size' => 8,
                'is_valid' => true, 'is_locked' => true]);
        }

        return [$sr, $u];
    }

    public function test_par_defaut_rien_n_est_ecrit(): void
    {
        $this->dossier('validé', [$this->acte]);

        $this->artisan('uk:reclamer-pieces-manquantes')
            ->expectsOutputToContain('1 pièce(s) à réclamer dans 1 dossier(s).')
            ->expectsOutputToContain('Simulation')
            ->assertSuccessful();

        $this->assertSame(0, Derogation::count());
    }

    public function test_appliquer_reclame_la_piece_comme_un_engagement(): void
    {
        [$sansNat, $etu] = $this->dossier('validé', [$this->acte]);
        [$complet] = $this->dossier('validé', [$this->acte, $this->nationalite]);
        [$enAttente] = $this->dossier('soumis', [$this->acte]);

        $this->artisan('uk:reclamer-pieces-manquantes', ['--appliquer' => true])->assertSuccessful();

        $d = Derogation::where('student_request_id', $sansNat->id)->first();
        $this->assertNotNull($d);
        $this->assertSame('engagee', $d->statut);
        $this->assertSame($this->nationalite->id, $d->request_type_id);
        $this->assertSame(0, Derogation::where('student_request_id', $complet->id)->count(), 'Dossier complet : rien.');
        $this->assertSame(0, Derogation::where('student_request_id', $enAttente->id)->count(), 'Par défaut, les validés seulement.');
        $this->assertSame('validé', $sansNat->fresh()->status, 'Le dossier reste validé.');
        $this->assertTrue(AuditLog::where('action', 'depot.piece_reclamee')->exists());

        // L'étudiant peut la déposer depuis son espace
        $this->actingAs($etu)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('Pièces à compléter')->assertSee(route('student.derogations.deposer', $d), false);
        $this->actingAs($etu)->postJson("/student/derogations/{$d->id}/deposer", [
            'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('nationalite.pdf', "%PDF-1.4\n"),
        ])->assertOk();
        $this->assertSame('deposee', $d->fresh()->statut);
    }

    public function test_relancer_ne_double_rien_et_ne_rouvre_pas_une_piece_recue(): void
    {
        [$a] = $this->dossier('validé', [$this->acte]);
        [$recu] = $this->dossier('validé', [$this->acte]);
        // Pièce remise au guichet : l'agent avait déjà levé la mention
        Derogation::create(['student_request_id' => $recu->id, 'request_type_id' => $this->nationalite->id,
            'statut' => 'levee', 'engagee_at' => now()->subMonth(), 'levee_at' => now()->subWeek()]);

        $this->artisan('uk:reclamer-pieces-manquantes', ['--appliquer' => true])->assertSuccessful();
        $this->artisan('uk:reclamer-pieces-manquantes', ['--appliquer' => true])
            ->expectsOutputToContain('Aucune pièce à réclamer')->assertSuccessful();

        $this->assertSame(1, Derogation::where('student_request_id', $a->id)->count());
        $this->assertSame('levee', Derogation::where('student_request_id', $recu->id)->first()->statut);
    }

    public function test_filtre_par_piece_et_par_statut(): void
    {
        $photo = RequestType::create(['label' => 'Photo', 'category' => 'depot', 'grade' => $this->acte->grade,
            'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true]);
        [$valide] = $this->dossier('validé', [$this->acte]);
        [$soumis] = $this->dossier('soumis', [$this->acte]);

        $this->artisan('uk:reclamer-pieces-manquantes',
            ['--appliquer' => true, '--piece' => 'nationalit', '--statut' => 'validé,soumis'])->assertSuccessful();

        $this->assertSame([$this->nationalite->id], Derogation::where('student_request_id', $valide->id)->pluck('request_type_id')->all());
        $this->assertSame(1, Derogation::where('student_request_id', $soumis->id)->count());
        $this->assertSame(0, Derogation::where('request_type_id', $photo->id)->count(), 'Filtrée : la photo n\'est pas réclamée.');

        $this->artisan('uk:reclamer-pieces-manquantes', ['--statut' => 'rejeté'])->assertFailed();
    }
}
