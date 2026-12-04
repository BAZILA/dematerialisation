<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Derogation;
use App\Models\StudentRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Réclame après coup les pièces obligatoires absentes de dossiers déjà
 * traités.
 *
 * Une pièce rendue obligatoire APRÈS la soumission (le certificat de
 * nationalité, par exemple) manque dans des dossiers déjà validés : ils
 * étaient complets à l'époque, et un dossier validé est fermé. Pour chacun,
 * on enregistre un engagement — comme si l'étudiant l'avait pris en
 * soumettant. Il voit alors « Pièces à compléter » dans son espace, dépose
 * la pièce, et l'agent la confirme ou la refuse.
 *
 * Par défaut la commande N'ÉCRIT RIEN : elle montre ce qu'elle ferait.
 * --appliquer pour enregistrer. Relançable sans risque : une pièce qui a
 * déjà un engagement (attendue, déposée ou reçue) n'est jamais touchée.
 */
class ReclamerPiecesManquantesCommand extends Command
{
    protected $signature = 'uk:reclamer-pieces-manquantes
        {--piece= : Seulement les pièces dont le libellé contient ce texte (ex. : nationalit)}
        {--statut=validé : Statut(s) des dossiers visés, séparés par des virgules (validé, soumis)}
        {--appliquer : Enregistrer les engagements (sans cette option, rien n\'est écrit)}';

    protected $description = 'Réclame aux dossiers déjà traités les pièces obligatoires manquantes (engagement à compléter)';

    public function handle(): int
    {
        $statuts = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('statut')))));
        $permis = ['validé', 'soumis'];
        if (!$statuts || array_diff($statuts, $permis)) {
            $this->error('Statut(s) admis : ' . implode(', ', $permis) . '.');

            return self::INVALID;
        }
        $filtre = mb_strtolower(trim((string) $this->option('piece')));
        $appliquer = (bool) $this->option('appliquer');

        $aCreer = [];
        $dejaEngagees = 0;

        $dossiers = StudentRequest::where('category', 'depot')->whereIn('status', $statuts)
            ->with('files', 'parcours', 'student.user', 'derogations')->orderBy('id')->get();

        foreach ($dossiers as $sr) {
            foreach ($sr->typesAttendus()->where('is_required', true) as $type) {
                if ($sr->fileForType($type)) {
                    continue;
                }
                if ($filtre !== '' && !str_contains(mb_strtolower($type->label), $filtre)) {
                    continue;
                }
                // Déjà un engagement (attendu, déposé ou reçu au guichet) : on n'y touche pas
                if ($sr->derogations->contains('request_type_id', $type->id)) {
                    $dejaEngagees++;
                    continue;
                }
                $aCreer[] = [$sr, $type];
            }
        }

        if (!$aCreer) {
            $this->info('Aucune pièce à réclamer.' . ($dejaEngagees ? " ({$dejaEngagees} déjà engagée(s) ou reçue(s), inchangée(s).)" : ''));

            return self::SUCCESS;
        }

        $this->table(['Dossier', 'Statut', 'Identifiant', 'Étudiant', 'Pièce à fournir'], array_map(fn ($l) => [
            '#' . $l[0]->id,
            $l[0]->status,
            $l[0]->student?->user?->numero_identifiant ?? '—',
            $l[0]->student?->full_name ?? '—',
            $l[1]->label,
        ], $aCreer));

        $nbDossiers = count(array_unique(array_map(fn ($l) => $l[0]->id, $aCreer)));
        $this->line(count($aCreer) . " pièce(s) à réclamer dans {$nbDossiers} dossier(s)."
            . ($dejaEngagees ? " {$dejaEngagees} autre(s) déjà engagée(s) ou reçue(s), inchangée(s)." : ''));

        if (!$appliquer) {
            $this->newLine();
            $this->warn('Simulation : rien n\'a été écrit. Relancez avec --appliquer pour enregistrer.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($aCreer) {
            foreach ($aCreer as [$sr, $type]) {
                // firstOrCreate : deux lancements simultanés ne créent pas de doublon
                $d = Derogation::firstOrCreate(
                    ['student_request_id' => $sr->id, 'request_type_id' => $type->id],
                    ['statut' => 'engagee', 'engagee_at' => now()]
                );
                if ($d->wasRecentlyCreated) {
                    AuditLog::record('depot.piece_reclamee', $sr,
                        "Pièce réclamée après coup : « {$type->label} » (absente, devenue obligatoire) — "
                            . ($sr->student?->full_name ?? '—') . " (demande #{$sr->id})",
                        ['request_type_id' => $type->id]);
                }
            }
        });

        $this->info('Engagements enregistrés. Les étudiants voient « Pièces à compléter » dans leur espace ; '
            . 'les agents vérifient chaque dépôt depuis la fiche du dossier.');

        return self::SUCCESS;
    }
}
