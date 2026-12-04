<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Suspendre un compte sans le supprimer (personnel et étudiants), et
 * retirer la signature d'un agent sans devoir la remplacer.
 */
class SuspensionCompteEtSignatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->socle();
        Storage::fake('local');
    }

    private function etudiant(string $id = 'ETU900'): User
    {
        $u = User::create(['numero_identifiant' => $id, 'email' => strtolower($id) . '@test.local',
            'password' => Hash::make('secret1234'), 'role' => 'etudiant', 'type_etudiant' => 'nouveau', 'is_active' => true]);
        $u->assignRole('etudiant');

        return $u->fresh();
    }

    private function gestionnaire(): User
    {
        return $this->agent(['acceder-backoffice', 'utilisateurs.voir', 'utilisateurs.editer', 'utilisateurs.gerer'], 'GEST01');
    }

    /* ── Suspension ─────────────────────────────────── */

    public function test_suspendre_un_agent_garde_la_trace_et_coupe_l_acces(): void
    {
        $gest = $this->gestionnaire();
        $cible = $this->agent(['acceder-backoffice'], 'AGENT050');

        $this->actingAs($gest)->post("/admin/utilisateurs/{$cible->id}/suspendre", ['motif' => 'Départ en congé'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $cible = $cible->fresh();
        $this->assertFalse($cible->is_active);
        $this->assertNotNull($cible->suspendu_at);
        $this->assertSame($gest->id, $cible->suspendu_par);
        $this->assertSame('Départ en congé', $cible->suspension_motif);
        $this->assertTrue(AuditLog::where('action', 'utilisateur.suspendu')->exists());

        // Il ne peut plus se connecter…
        auth()->logout();
        $this->post('/login', ['numero_identifiant' => 'AGENT050', 'password' => 'secret1234'])
            ->assertSessionHasErrors('numero_identifiant');
        $this->assertGuest();

        // …et une session déjà ouverte est coupée au clic suivant
        $this->actingAs($cible)->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();

        // La liste l'affiche suspendu, avec son motif
        $this->actingAs($gest)->get('/admin/utilisateurs')->assertOk()
            ->assertSee('Suspendu')->assertSee('Départ en congé')
            ->assertSee(route('admin.utilisateurs.reactiver', $cible), false);
    }

    public function test_reactiver_rend_l_acces_et_efface_la_trace_de_suspension(): void
    {
        $gest = $this->gestionnaire();
        $cible = $this->agent(['acceder-backoffice'], 'AGENT051');
        $this->actingAs($gest)->post("/admin/utilisateurs/{$cible->id}/suspendre");

        $this->actingAs($gest)->post("/admin/utilisateurs/{$cible->id}/reactiver")->assertSessionHasNoErrors();

        $cible = $cible->fresh();
        $this->assertTrue($cible->is_active);
        $this->assertNull($cible->suspendu_at);
        $this->assertNull($cible->suspension_motif);
        $this->assertTrue(AuditLog::where('action', 'utilisateur.reactive')->exists());

        auth()->logout();
        $this->post('/login', ['numero_identifiant' => 'AGENT051', 'password' => 'secret1234']);
        $this->assertAuthenticatedAs($cible);
    }

    public function test_un_compte_etudiant_se_suspend_sans_rien_perdre(): void
    {
        $gest = $this->gestionnaire();
        $etu = $this->etudiant();

        $this->actingAs($gest)->post("/admin/utilisateurs/{$etu->id}/suspendre", ['motif' => 'Usurpation signalée'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($etu->fresh()->is_active);
        $this->assertDatabaseHas('users', ['id' => $etu->id]); // le compte existe toujours

        auth()->logout();
        $this->post('/login', ['numero_identifiant' => 'ETU900', 'password' => 'secret1234'])
            ->assertSessionHasErrors('numero_identifiant');
        $this->assertGuest();
    }

    public function test_garde_fous_de_la_suspension(): void
    {
        $gest = $this->gestionnaire();

        // Pas soi-même
        $this->actingAs($gest)->post("/admin/utilisateurs/{$gest->id}/suspendre")->assertSessionHasErrors();
        $this->assertTrue($gest->fresh()->is_active);

        $super = $this->superAdmin();

        // Un agent sans la gestion des comptes ne suspend pas un étudiant
        $editeur = $this->agent(['acceder-backoffice', 'utilisateurs.editer'], 'EDIT01');
        $etu = $this->etudiant('ETU901');
        $this->actingAs($editeur)->post("/admin/utilisateurs/{$etu->id}/suspendre")->assertForbidden();
        $this->assertTrue($etu->fresh()->is_active);

        // Ni un super-administrateur, s'il n'en est pas un
        $this->actingAs($editeur)->post("/admin/utilisateurs/{$super->id}/suspendre")->assertForbidden();
        $this->assertTrue($super->fresh()->is_active);

        // Sans aucun droit sur les comptes : refusé par la route
        $simple = $this->agent(['acceder-backoffice'], 'SIMPLE01');
        $this->actingAs($simple)->post("/admin/utilisateurs/{$etu->id}/suspendre")->assertForbidden();
    }

    public function test_l_interrupteur_de_la_fenetre_laisse_la_meme_trace(): void
    {
        $super = $this->superAdmin();
        $cible = $this->agent(['acceder-backoffice'], 'AGENT052');

        $this->actingAs($super)->put("/admin/utilisateurs/{$cible->id}", [
            'nom' => 'AGENT', 'prenom' => 'Test', 'email' => 'agent052@test.local',
            'roles' => ['agent_candidature'],
            // is_active absent = case décochée
        ])->assertSessionHasNoErrors();

        $this->assertFalse($cible->fresh()->is_active);
        $this->assertSame($super->id, $cible->fresh()->suspendu_par);
    }

    public function test_les_ecrans_proposent_les_boutons(): void
    {
        $super = $this->superAdmin();
        $cible = $this->agent(['acceder-backoffice'], 'AGENT053');

        $this->actingAs($super)->get('/admin/utilisateurs')->assertOk()
            ->assertSee(route('admin.utilisateurs.suspendre', $cible), false)
            ->assertSee('modalSuspension', false);
    }

    /* ── Signature ──────────────────────────────────── */

    public function test_retirer_une_signature_sans_la_remplacer(): void
    {
        $super = $this->superAdmin();
        $cible = $this->agent(['acceder-backoffice'], 'AGENT060');
        $chemin = UploadedFile::fake()->image('sign.png', 200, 80)->store('signatures', 'local');
        $cible->forceFill(['signature_path' => $chemin])->save();

        $this->actingAs($super)->get('/admin/utilisateurs')->assertOk()
            ->assertSee(route('admin.utilisateurs.signature.retirer', $cible), false);

        $this->actingAs($super)->delete("/admin/utilisateurs/{$cible->id}/signature")->assertSessionHasNoErrors();

        $this->assertNull($cible->fresh()->signature_path);
        Storage::disk('local')->assertMissing($chemin);
        $this->assertTrue(AuditLog::where('action', 'utilisateur.signature_retiree')->exists());
        $this->assertTrue($cible->fresh()->is_active, 'Le compte, lui, ne bouge pas.');
    }

    public function test_garde_fous_du_retrait_de_signature(): void
    {
        $super = $this->superAdmin();
        $chemin = UploadedFile::fake()->image('sign.png')->store('signatures', 'local');
        $super->forceFill(['signature_path' => $chemin])->save();

        // Un agent ne touche pas à la signature d'un super-administrateur
        $editeur = $this->agent(['acceder-backoffice', 'utilisateurs.editer'], 'EDIT02');
        $this->actingAs($editeur)->delete("/admin/utilisateurs/{$super->id}/signature")->assertForbidden();
        Storage::disk('local')->assertExists($chemin);

        // Cet écran ne vise pas les comptes étudiants
        $etu = $this->etudiant('ETU902');
        $this->actingAs($super)->delete("/admin/utilisateurs/{$etu->id}/signature")->assertNotFound();
    }
}
