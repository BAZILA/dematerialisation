<?php

namespace Tests\Feature;

use App\Models\Bachelier;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Suites du scan OWASP ZAP du 03/12/2026 sur dematerialisation.univkara.tg.
 *
 * - « SQL Injection » sur POST /acces : fausse alerte, mais on la rejoue
 *   ici pour qu'elle le reste. Les charges de ZAP doivent être traitées
 *   comme du texte ordinaire : aucune identification, aucune erreur.
 * - « PHP Version with Known Vulnerabilities » et alertes « Systemic » :
 *   les en-têtes de sécurité manquaient sur les adresses sans route (404).
 * - « Cookie No HttpOnly » : le cookie XSRF-TOKEN, inutile ici.
 * - « Cookie Without Secure Flag » : drapeau Secure par défaut en HTTPS.
 */
class ScanOwaspZapTest extends TestCase
{
    use RefreshDatabase;

    /** Les charges exactes du scan, et quelques variantes classiques. */
    private const CHARGES = [
        "1' OR '1'='1' -- ",
        "1' AND '1'='1' -- ",
        "' OR 1=1 #",
        "ADJO' OR '1'='1",
        "'; DROP TABLE bacheliers; -- ",
        '" OR ""="',
    ];

    private function bachelier(): Bachelier
    {
        $this->socle();
        Setting::set('acces.code_enabled', '1');

        return Bachelier::create([
            'nom' => 'ADJO', 'prenom' => 'Kodjo', 'sexe' => 'M',
            'date_naissance' => '2006-01-10', 'lieu_naissance' => 'Lomé',
            'annee_bac' => '2026', 'is_registered' => false,
        ]);
    }

    private function identite(array $remplace = []): array
    {
        return array_merge([
            'type_etudiant' => 'nouveau', 'nom' => 'ADJO', 'prenom' => 'Kodjo',
            'date_naissance' => '2006-01-10', 'sexe' => 'M', 'lieu_naissance' => 'Lomé',
        ], $remplace);
    }

    public function test_les_injections_sql_sur_acces_restent_du_texte(): void
    {
        $this->bachelier();
        // Sans cela, la limite de 8 essais/minute répond 429 dès le 9e envoi
        // (c'est ce qui a arrêté le scan) : on veut que chaque charge atteigne le code.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        foreach (['nom', 'prenom', 'lieu_naissance', 'date_naissance'] as $champ) {
            foreach (self::CHARGES as $charge) {
                $reponse = $this->from('/acces')->post('/acces', $this->identite([$champ => $charge]));

                $this->assertTrue($reponse->isRedirect('http://localhost/acces'),
                    "« {$champ} » = {$charge} : la vérification doit simplement échouer (statut "
                    . $reponse->getStatusCode() . ').');
                $this->assertNull(session('acces_user_id'), "« {$champ} » = {$charge} : personne ne doit être identifié.");
            }
        }

        $this->assertSame(0, User::count(), 'Aucun compte ne doit avoir été créé.');
        $this->assertSame(1, Bachelier::count(), 'La table est intacte.');

        // Témoin : la vraie identité, elle, passe.
        $this->post('/acces', $this->identite())->assertRedirect(route('acces.code'));
    }

    public function test_une_adresse_inconnue_porte_les_en_tetes_de_securite(): void
    {
        $reponse = $this->get('/sitemap.xml')->assertNotFound();

        foreach (['X-Frame-Options', 'X-Content-Type-Options', 'Content-Security-Policy', 'Referrer-Policy'] as $h) {
            $this->assertTrue($reponse->headers->has($h), "{$h} manque sur une page 404.");
        }
        $this->assertFalse($reponse->headers->has('X-Powered-By'), 'La version de PHP ne doit pas apparaître.');
    }

    public function test_plus_de_cookie_xsrf_lisible_par_javascript(): void
    {
        $reponse = $this->get('/login')->assertOk();

        $this->assertNull($reponse->getCookie('XSRF-TOKEN', false), 'Le cookie XSRF-TOKEN ne doit plus être posé.');
        $this->assertNotNull($reponse->getCookie(config('session.cookie'), false), 'La session, elle, fonctionne.');
        $reponse->assertSee('name="_token"', false);
    }

    public function test_le_cookie_de_session_est_securise_en_https(): void
    {
        $sauve = [$_SERVER['APP_URL'] ?? null, $_ENV['APP_URL'] ?? null,
                  $_SERVER['SESSION_SECURE_COOKIE'] ?? null, $_ENV['SESSION_SECURE_COOKIE'] ?? null];
        try {
            $_SERVER['APP_URL'] = $_ENV['APP_URL'] = 'https://dematerialisation.univkara.tg';
            unset($_SERVER['SESSION_SECURE_COOKIE'], $_ENV['SESSION_SECURE_COOKIE']);
            $this->assertTrue((require config_path('session.php'))['secure'], 'HTTPS : cookie Secure par défaut.');

            $_SERVER['APP_URL'] = $_ENV['APP_URL'] = 'http://localhost:8000';
            $this->assertFalse((require config_path('session.php'))['secure'], 'En local (HTTP), pas de Secure.');
        } finally {
            foreach ([['_SERVER', 'APP_URL', 0], ['_ENV', 'APP_URL', 1],
                      ['_SERVER', 'SESSION_SECURE_COOKIE', 2], ['_ENV', 'SESSION_SECURE_COOKIE', 3]] as [$g, $k, $i]) {
                if ($sauve[$i] === null) {
                    if ($g === '_SERVER') { unset($_SERVER[$k]); } else { unset($_ENV[$k]); }
                } elseif ($g === '_SERVER') {
                    $_SERVER[$k] = $sauve[$i];
                } else {
                    $_ENV[$k] = $sauve[$i];
                }
            }
        }
    }
}
