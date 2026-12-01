<?php

namespace App\Support;

use App\Models\AnneeAcademique;
use App\Models\Parcours;
use App\Models\Periode;
use App\Models\Procedure;
use Carbon\Carbon;

/**
 * Le calendrier des procédures tel que l'affiche la page d'accueil :
 * pour chaque grade, l'état de chaque procédure et ses dates.
 *
 * Il ne décide de rien lui-même. Pour un grade, la règle retenue est
 * celle que l'application appliquera au dépôt (AnneeAcademique::
 * periodeApplicable) : une période propre au grade l'emporte sur la
 * période générale. L'accueil ne peut donc pas annoncer « ouvert » là où
 * le dépôt refuserait.
 *
 * Les périodes propres à UN parcours ne sont pas détaillées ici — il y
 * en aurait trop — mais signalées, pour que l'usager sache que les dates
 * de sa filière peuvent différer.
 */
class CalendrierProcedures
{
    /**
     * @return array{
     *   annee: ?string,
     *   grades: array<string, array{label: string, lignes: array<int, array<string, mixed>>}>,
     *   identiques: bool,
     *   dates_par_filiere: bool
     * }
     */
    public static function construire(?AnneeAcademique $annee = null): array
    {
        $vide = ['annee' => null, 'grades' => [], 'identiques' => true, 'dates_par_filiere' => false];

        $annee ??= AnneeAcademique::active();
        $procedures = Procedure::labels();
        if (!$annee || !$procedures) {
            return $vide;
        }

        $annee->loadMissing('periodes');
        $aujourdhui = now()->startOfDay();
        $anneeOuverte = $annee->statut === 'ouverte';

        $grades = [];
        foreach (self::gradesProposes() as $grade => $label) {
            // Un parcours fictif du grade : la règle retenue est celle
            // qu'appliquerait n'importe quel parcours de ce grade sans
            // dates qui lui soient propres.
            $parcours = new Parcours(['grade' => $grade]);

            $lignes = [];
            foreach ($procedures as $code => $nom) {
                $regle = $annee->periodeApplicable($code, $parcours);
                $lignes[] = self::ligne($code, $nom, $regle, $anneeOuverte, $aujourdhui);
            }
            usort($lignes, [self::class, 'comparer']);

            $grades[$grade] = ['label' => $label, 'lignes' => $lignes];
        }

        // Si aucun grade n'a de dates propres, un seul tableau suffit :
        // des onglets identiques ne feraient que du bruit.
        $empreintes = array_unique(array_map(fn ($g) => serialize($g['lignes']), $grades));

        return [
            'annee'             => $annee->libelle,
            'grades'            => $grades,
            'identiques'        => count($empreintes) <= 1,
            'dates_par_filiere' => $annee->periodes->contains(fn (Periode $p) => $p->parcours_id !== null),
        ];
    }

    /**
     * Grades réellement enseignés : ceux qui ont au moins un parcours
     * actif, dans l'ordre du référentiel. À défaut, la licence seule.
     *
     * @return array<string, string>
     */
    private static function gradesProposes(): array
    {
        $enseignes = Parcours::where('is_active', true)->distinct()->pluck('grade')->filter()->all();

        $grades = [];
        foreach (Parcours::$grades as $code => $g) {
            if (in_array($code, $enseignes, true)) {
                $grades[$code] = $g['label'];
            }
        }

        return $grades ?: ['licence' => Parcours::$grades['licence']['label']];
    }

    /** @return array<string, mixed> */
    private static function ligne(string $code, string $nom, ?Periode $regle, bool $anneeOuverte, Carbon $aujourdhui): array
    {
        $debut = $regle?->date_debut;
        $fin   = $regle?->date_fin;

        $etat = match (true) {
            $regle === null                                      => 'aucune',
            !$anneeOuverte || !$regle->is_open                   => 'fermee',
            $regle->ouverteAujourdhui()                          => 'ouverte',
            $debut !== null && $aujourdhui->lt($debut)           => 'bientot',
            default                                              => 'fermee',
        };

        return [
            'code'   => $code,
            'nom'    => $nom,
            'etat'   => $etat,
            'debut'  => $debut?->toDateString(),
            'fin'    => $fin?->toDateString(),
            // Jours restants avant la clôture, ou avant l'ouverture
            'reste'  => $etat === 'ouverte' && $fin ? (int) $aujourdhui->diffInDays($fin, false) : null,
            'dans'   => $etat === 'bientot' ? (int) $aujourdhui->diffInDays($debut, false) : null,
            // Part de la période déjà écoulée, pour la petite jauge
            'ecoule' => $etat === 'ouverte' && $debut && $fin && $fin->gt($debut)
                ? round(min(1, max(0, $debut->diffInDays($aujourdhui) / $debut->diffInDays($fin))), 2)
                : null,
            'propre' => $regle !== null && $regle->grade !== null,
        ];
    }

    /** Ouvertes (la plus proche de sa clôture d'abord), puis à venir, fermées, sans dates. */
    private static function comparer(array $a, array $b): int
    {
        $rang = ['ouverte' => 0, 'bientot' => 1, 'fermee' => 2, 'aucune' => 3];

        return [$rang[$a['etat']], $a['etat'] === 'bientot' ? $a['debut'] : ($a['fin'] ?? '9999')]
            <=> [$rang[$b['etat']], $b['etat'] === 'bientot' ? $b['debut'] : ($b['fin'] ?? '9999')];
    }
}
