<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Les angles droits valent pour l'espace d'administration, et pour lui
 * seul. La connexion, l'espace étudiant et la candidature publique
 * gardent leurs arrondis.
 */
class AnglesDroitsAdminTest extends TestCase
{
    use RefreshDatabase;

    private const MARQUEUR = 'html:root *';

    public function test_l_espace_d_administration_est_en_angles_droits(): void
    {
        $this->socle();

        $this->actingAs($this->superAdmin())->get('/admin/dashboard')
            ->assertOk()->assertSee(self::MARQUEUR, false);
    }

    public function test_la_connexion_garde_ses_arrondis(): void
    {
        $this->socle();

        $this->get('/login')->assertOk()->assertDontSee(self::MARQUEUR, false);
    }

    public function test_l_espace_etudiant_garde_ses_arrondis(): void
    {
        $this->socle();
        $user = User::create([
            'numero_identifiant' => 'ETU01', 'email' => 'etu@test.local', 'password' => Hash::make('x1234567'),
            'role' => 'etudiant', 'type_etudiant' => 'ancien', 'is_active' => true,
        ]);
        $user->assignRole('etudiant');
        Student::create([
            'user_id' => $user->id, 'nom' => 'X', 'prenom' => 'Y', 'sexe' => 'F',
            'date_naissance' => '2002-01-01', 'lieu_naissance' => 'Kara',
        ]);

        $this->actingAs($user)->get('/student/dashboard')
            ->assertOk()->assertDontSee(self::MARQUEUR, false);
    }

    public function test_la_candidature_publique_garde_ses_arrondis(): void
    {
        $this->socle();

        $this->get('/candidature')->assertOk()->assertDontSee(self::MARQUEUR, false);
    }
}
