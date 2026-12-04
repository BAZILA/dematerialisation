<?php

namespace Tests\Feature;

use App\Models\AnneeAcademique;
use App\Models\Bachelier;
use App\Models\Periode;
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
 * Les frais d'inscription se règlent souvent en plusieurs tranches.
 *
 * La fiche de paiement accepte donc un fichier par versement : chaque
 * envoi s'AJOUTE au lieu de remplacer le précédent, jusqu'à un plafond.
 * Les autres pièces gardent leur règle : un seul fichier, remplacé.
 */
class PaiementEnTranchesTest extends TestCase
{
    use RefreshDatabase;

    private ?\App\Models\Parcours $parcoursTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
    }

    private function parcoursTest(): \App\Models\Parcours
    {
        return $this->parcoursTest ??= $this->parcours();
    }

    private function piece(string $libelle, bool $plusieurs = false, string $categorie = 'depot'): RequestType
    {
        return RequestType::create([
            'label' => $libelle, 'category' => $categorie, 'grade' => $this->parcoursTest()->grade,
            'type_etudiant' => 'both', 'is_required' => true, 'is_active' => true,
            'plusieurs_fichiers' => $plusieurs,
        ]);
    }

    private function etudiant(): User
    {
        $b = Bachelier::create(['nom' => 'ADJO', 'prenom' => 'Kodjo', 'sexe' => 'M',
            'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé', 'annee_bac' => '2026', 'is_registered' => true]);
        $user = User::create(['numero_identifiant' => 'KADJO', 'email' => 'kadjo@test.local',
            'password' => Hash::make('secret1234'), 'role' => 'etudiant', 'type_etudiant' => 'nouveau', 'is_active' => true]);
        $user->assignRole('etudiant');
        Student::create(['user_id' => $user->id, 'bachelier_id' => $b->id, 'nom' => 'ADJO', 'prenom' => 'Kodjo',
            'sexe' => 'M', 'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé']);

        return $user->fresh();
    }

    private function depot(User $user): StudentRequest
    {
        $annee = AnneeAcademique::firstOrCreate(['libelle' => '2026-2027'],
            ['date_debut' => '2026-09-01', 'date_fin' => '2027-08-31', 'statut' => 'ouverte', 'is_active' => true]);
        Periode::updateOrCreate(['annee_academique_id' => $annee->id, 'operation' => 'depot',
            'grade' => null, 'parcours_id' => null], ['is_open' => true]);
        AnneeAcademique::flushMemo();

        return StudentRequest::create(['student_id' => $user->student->id, 'category' => 'depot',
            'parcours_id' => $this->parcoursTest()->id, 'annee_academique_id' => $annee->id,
            'status' => 'brouillon', 'version' => 1]);
    }

    private function envoyer(User $user, StudentRequest $sr, RequestType $type, string $nom = 'recu.pdf')
    {
        return $this->actingAs($user)->postJson('/student/requests/file/upload', [
            'student_request_id' => $sr->id, 'request_type_id' => $type->id,
            'file' => UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n%test\n"),
        ]);
    }

    public function test_chaque_versement_s_ajoute_sans_remplacer(): void
    {
        $paiement = $this->piece('Fiche de paiement des frais d\'inscription', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->envoyer($user, $sr, $paiement, 'tranche-1.pdf')->assertOk();
        $this->envoyer($user, $sr, $paiement, 'tranche-2.pdf')->assertOk()
            ->assertJsonFragment(['message' => "« Fiche de paiement des frais d'inscription » : versement 2 ajouté."]);

        $this->assertSame(2, $sr->files()->where('request_type_id', $paiement->id)->count());
    }

    /** Un vrai fichier sur disque : son type est lu dans le contenu, pas dans le nom. */
    private function vraiFichier(string $nom, string $contenu): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($chemin, $contenu);
        $this->temporaires[] = $chemin;

        return new UploadedFile($chemin, $nom, null, null, true);
    }

    /** @var string[] fichiers temporaires à effacer en fin de test */
    private array $temporaires = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaires as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function envoyerPlusieurs(User $user, StudentRequest $sr, RequestType $type, array $noms, array $contenus = [])
    {
        $fichiers = [];
        foreach ($noms as $i => $nom) {
            $fichiers[] = isset($contenus[$i])
                ? $this->vraiFichier($nom, $contenus[$i])
                : UploadedFile::fake()->createWithContent($nom, "%PDF-1.4\n%test\n");
        }

        return $this->actingAs($user)->postJson('/student/requests/file/upload', [
            'student_request_id' => $sr->id, 'request_type_id' => $type->id, 'fichiers' => $fichiers,
        ]);
    }

    public function test_plusieurs_pdf_se_chargent_d_un_coup(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->envoyerPlusieurs($user, $sr, $paiement, ['t1.pdf', 't2.pdf', 't3.pdf'])->assertOk()
            ->assertJsonFragment(['message' => '« Fiche de paiement » : 3 fichiers ajoutés (3 au total).']);

        $this->assertSame(['t1.pdf', 't2.pdf', 't3.pdf'],
            $sr->files()->orderBy('id')->pluck('original_filename')->all());

        // La fenêtre de chargement propose la sélection multiple
        $this->actingAs($user)->get('/student/dashboard?tab=depot')
            ->assertSee('name="fichiers[]" multiple', false);
    }

    public function test_sur_mobile_les_fichiers_s_ajoutent_un_par_un_avec_progression(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->envoyerPlusieurs($user, $sr, $paiement, ['t1.pdf', 't2.pdf'])->assertOk();

        $page = $this->actingAs($user)->get('/student/dashboard?tab=depot')->assertOk();

        // Liste à compléter fichier par fichier, et la place qui reste (6 - 2)
        $page->assertSee('data-upload="multi"', false)
            ->assertSee('data-restant="4"', false)
            ->assertSee('Ajouter un autre fichier')
            ->assertSee('Encore <strong>4</strong> possible(s)', false)
            ->assertDontSee('Maintenez Ctrl');
        // Barre de progression dans la fenêtre d'envoi
        $page->assertSee('data-progress-barre', false);

        // Le navigateur envoie ensuite chaque fichier seul : un par un, ils s'ajoutent
        $this->envoyerPlusieurs($user, $sr, $paiement, ['t3.pdf'])->assertOk()
            ->assertJsonFragment(['message' => '« Fiche de paiement » : versement 3 ajouté.']);
        $this->assertSame(3, $sr->files()->count());
    }

    public function test_une_selection_qui_deborde_du_plafond_est_refusee_en_entier(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->envoyerPlusieurs($user, $sr, $paiement, ['a.pdf', 'b.pdf', 'c.pdf', 'd.pdf'])->assertOk();

        $this->envoyerPlusieurs($user, $sr, $paiement, ['e.pdf', 'f.pdf', 'g.pdf'])->assertStatus(422)
            ->assertJsonFragment(['message' => '« Fiche de paiement » : encore 2 fichier(s) possible(s) sur 6, vous en avez choisi 3.']);

        $this->assertSame(4, $sr->files()->count(), 'Rien de la sélection refusée n\'est enregistré.');
    }

    public function test_un_fichier_douteux_fait_refuser_toute_la_selection(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->envoyerPlusieurs($user, $sr, $paiement, ['ok.pdf', 'faux.pdf'],
            [1 => '<?php echo 1;'])->assertStatus(422);

        $this->assertSame(0, $sr->files()->count());
    }

    public function test_une_piece_ordinaire_refuse_plusieurs_fichiers(): void
    {
        $acte = $this->piece('Acte de naissance');
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->envoyerPlusieurs($user, $sr, $acte, ['a.pdf', 'b.pdf'])->assertStatus(422);
        $this->assertSame(0, $sr->files()->count());
    }

    public function test_un_envoi_refuse_ne_fait_pas_perdre_la_piece_en_place(): void
    {
        $acte = $this->piece('Acte de naissance');
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->envoyer($user, $sr, $acte, 'bon.pdf')->assertOk();

        $this->actingAs($user)->postJson('/student/requests/file/upload', [
            'student_request_id' => $sr->id, 'request_type_id' => $acte->id,
            'file' => $this->vraiFichier('faux.pdf', '<?php echo 1;'),
        ])->assertStatus(422);

        $this->assertSame(['bon.pdf'], $sr->files()->pluck('original_filename')->all(),
            "L'ancien fichier n'est effacé qu'une fois le nouveau accepté.");
    }

    public function test_une_piece_ordinaire_garde_un_seul_fichier(): void
    {
        $acte = $this->piece('Acte de naissance');
        $user = $this->etudiant();
        $sr = $this->depot($user);

        $this->envoyer($user, $sr, $acte, 'v1.pdf')->assertOk();
        $this->envoyer($user, $sr, $acte, 'v2.pdf')->assertOk();

        $this->assertSame(1, $sr->files()->count());
        $this->assertSame('v2.pdf', $sr->files()->first()->original_filename, 'Le nouvel envoi remplace.');
    }

    public function test_le_nombre_de_versements_est_plafonne(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);

        for ($i = 1; $i <= RequestType::MAX_FICHIERS; $i++) {
            $this->envoyer($user, $sr, $paiement, "t{$i}.pdf")->assertOk();
        }
        $this->envoyer($user, $sr, $paiement, 'de-trop.pdf')->assertStatus(422);

        $this->assertSame(RequestType::MAX_FICHIERS, $sr->files()->count());
    }

    public function test_hors_depot_l_option_est_sans_effet(): void
    {
        $type = $this->piece('Reçu', true, 'releve');

        $this->assertFalse($type->plusieursFichiers(), 'Seul le dépôt affiche plusieurs fichiers par pièce.');
    }

    public function test_en_correction_un_versement_s_ajoute_et_le_mauvais_se_retire(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->envoyer($user, $sr, $paiement, 't1.pdf');
        $this->envoyer($user, $sr, $paiement, 't2.pdf');
        [$bon, $mauvais] = $sr->files()->orderBy('id')->get()->all();

        // L'agent valide la 1re tranche et refuse la 2e
        $sr->update(['status' => 'en_correction']);
        $bon->update(['is_valid' => true, 'is_locked' => true]);
        $mauvais->update(['is_valid' => false, 'is_locked' => false, 'admin_comment' => 'Reçu illisible']);

        $this->actingAs($user)->deleteJson("/student/requests/file/{$bon->id}")->assertStatus(422);
        $this->actingAs($user)->deleteJson("/student/requests/file/{$mauvais->id}")->assertOk();
        $this->envoyer($user, $sr, $paiement, 't2-lisible.pdf')->assertOk();

        $this->assertSame(['t1.pdf', 't2-lisible.pdf'],
            $sr->files()->orderBy('id')->pluck('original_filename')->all());
    }

    public function test_l_etudiant_et_l_agent_voient_chaque_versement(): void
    {
        $paiement = $this->piece('Fiche de paiement', true);
        $user = $this->etudiant();
        $sr = $this->depot($user);
        $this->envoyer($user, $sr, $paiement, 'tranche-1.pdf');
        $this->envoyer($user, $sr, $paiement, 'tranche-2.pdf');

        $this->actingAs($user)->get('/student/dashboard?tab=depot')->assertOk()
            ->assertSee('tranche-1.pdf')->assertSee('tranche-2.pdf')
            ->assertSee('Versement 2')
            ->assertSee('Joignez un fichier par versement');

        $sr->update(['status' => 'soumis', 'submitted_at' => now()]);
        $agent = $this->agent(['acceder-backoffice', 'demandes.voir', 'dossiers.consulter', 'depot.traiter']);
        $page = $this->actingAs($agent)->get("/admin/requests/detail/{$sr->id}")->assertOk();
        $page->assertSee('tranche-1.pdf')->assertSee('tranche-2.pdf')->assertSee('Versement 2 / 2');

        // Chaque versement a son propre interrupteur « Correct »
        foreach ($sr->files as $f) {
            $page->assertSee('data-file="' . $f->id . '"', false);
        }
    }

    public function test_l_option_se_regle_dans_le_parametrage(): void
    {
        $type = $this->piece('Fiche de paiement', false);

        $this->actingAs($this->superAdmin())->put("/admin/request-types/{$type->id}", [
            'label' => 'Fiche de paiement', 'category' => 'depot', 'grade' => 'licence',
            'type_etudiant' => 'both', 'is_required' => 1, 'is_active' => 1, 'plusieurs_fichiers' => 1,
        ]);

        $this->assertTrue($type->fresh()->plusieurs_fichiers);
    }

    public function test_la_migration_active_l_option_sur_les_pieces_de_paiement(): void
    {
        $paiement = $this->piece("Fiche de paiement des frais d'inscription");
        $acte = $this->piece('Acte de naissance');
        $releve = $this->piece('Preuve de paiement', false, 'releve');

        (require database_path('migrations/2026_12_03_094000_plusieurs_fichiers_par_piece.php'))->up();

        $this->assertTrue($paiement->fresh()->plusieurs_fichiers);
        $this->assertFalse($acte->fresh()->plusieurs_fichiers);
        $this->assertFalse($releve->fresh()->plusieurs_fichiers, 'Dépôt uniquement.');
    }
}
