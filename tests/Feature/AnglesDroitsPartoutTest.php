<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Angles droits sur toutes les interfaces : personnel, étudiant,
 * connexion, inscription, candidature publique, pages d'erreur.
 */
class AnglesDroitsPartoutTest extends TestCase
{
    use RefreshDatabase;

    private const MARQUEUR = 'html:root *';

    private function etudiant(): User
    {
        $user = User::create([
            'numero_identifiant' => 'ETU01', 'email' => 'etu@test.local', 'password' => Hash::make('x1234567'),
            'role' => 'etudiant', 'type_etudiant' => 'ancien', 'is_active' => true,
        ]);
        $user->assignRole('etudiant');
        Student::create([
            'user_id' => $user->id, 'nom' => 'X', 'prenom' => 'Y', 'sexe' => 'F',
            'date_naissance' => '2002-01-01', 'lieu_naissance' => 'Kara',
        ]);

        return $user;
    }

    public function test_l_espace_du_personnel_est_en_angles_droits(): void
    {
        $this->socle();
        $this->actingAs($this->superAdmin())->get('/admin/dashboard')->assertOk()->assertSee(self::MARQUEUR, false);
    }

    public function test_l_espace_etudiant_est_en_angles_droits(): void
    {
        $this->socle();
        $this->actingAs($this->etudiant())->get('/student/dashboard')->assertOk()->assertSee(self::MARQUEUR, false);
    }

    public function test_les_pages_publiques_sont_en_angles_droits(): void
    {
        $this->socle();

        foreach (['/login', '/register', '/candidature', '/candidature/suivi'] as $url) {
            $this->get($url)->assertOk()->assertSee(self::MARQUEUR, false);
        }
    }

    public function test_les_pages_d_erreur_sont_en_angles_droits(): void
    {
        $this->socle();
        $this->get('/une-page-qui-n-existe-pas')->assertNotFound()->assertSee(self::MARQUEUR, false);
    }

    /** Un arrondi écrit dans la balise avec !important l'emporterait sur toute feuille de style. */
    public function test_aucun_arrondi_impose_dans_les_balises(): void
    {
        $fautifs = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if ($f->isFile() && str_ends_with($f->getFilename(), '.blade.php')
                && preg_match('/style="[^"]*border-radius:[^";]*!important/i', file_get_contents($f->getPathname()))) {
                $fautifs[] = $f->getFilename();
            }
        }

        $this->assertSame([], $fautifs);
    }
}
