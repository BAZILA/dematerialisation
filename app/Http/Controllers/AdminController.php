<?php

namespace App\Http\Controllers;

use App\Models\AnneeAcademique;
use App\Models\RequestType;
use App\Models\StudentRequest;
use App\Models\Student;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    /** Change l'année académique de contexte (consultation). */
    public function switchAnnee(Request $request)
    {
        $request->validate(['annee_id' => 'required|exists:annees_academiques,id']);
        session(['annee_contexte_id' => (int) $request->annee_id]);

        return back();
    }

    /**
     * Deux séries journalières sur la MÊME suite de jours, sans trou :
     * du premier jour d'activité jusqu'à aujourd'hui. Un jour sans dépôt
     * vaut zéro — sans cela la courbe relierait deux jours éloignés par
     * une diagonale qui ferait croire à une activité continue.
     *
     * @param  array<string,int>  $depots
     * @param  array<string,int>  $validations
     * @return array{jours: array<int,string>, depots: array<int,int>, validations: array<int,int>}
     */
    private function serieParJour(array $depots, array $validations): array
    {
        $tous = array_merge(array_keys($depots), array_keys($validations));
        if (!$tous) {
            return ['jours' => [], 'depots' => [], 'validations' => []];
        }

        $debut = \Carbon\Carbon::parse(min($tous))->startOfDay();
        $fin   = \Carbon\Carbon::parse(max(max($tous), today()->toDateString()))->startOfDay();

        // Garde-fou : une date aberrante en base ne doit pas produire des
        // milliers de points. On s'en tient aux 400 derniers jours.
        if ($debut->diffInDays($fin) > 400) {
            $debut = $fin->copy()->subDays(400);
        }

        $serie = ['jours' => [], 'depots' => [], 'validations' => []];
        for ($j = $debut->copy(); $j->lte($fin); $j->addDay()) {
            $cle = $j->toDateString();
            $serie['jours'][]       = $cle;
            $serie['depots'][]      = (int) ($depots[$cle] ?? 0);
            $serie['validations'][] = (int) ($validations[$cle] ?? 0);
        }

        return $serie;
    }

    public function dashboard()
    {
        $user = auth()->user();

        // Un agent ne voit que les catégories qu'il peut traiter ;
        // un superviseur (contrôle / consultation des dossiers) voit tout.
        $toutes = array_keys(RequestType::categories());
        $traitables = $user->treatableCategories();
        $cats = $traitables
            ? array_values(array_intersect($toutes, $traitables))
            : ($user->canAny(['demandes.controler', 'dossiers.consulter']) ? $toutes : []);

        // Les candidatures ne sont PAS des demandes étudiantes : elles ont
        // leur propre table et leur propre écran. On les sort des onglets
        // « demandes » et on leur consacre un bloc à part.
        $cats = array_values(array_diff($cats, ['candidature']));

        // ── Tout le tableau de bord est borné à l'ANNÉE DE CONTEXTE
        //    ET au PÉRIMÈTRE de l'agent connecté ──
        $annee = AnneeAcademique::context();
        $base = function () use ($annee, $user, $cats) {
            $q = StudentRequest::query()
                ->when($annee, fn ($qq) => $qq->where('annee_academique_id', $annee->id))
                ->whereIn('category', $cats ?: ['__aucune__']);
            $user->applyPerimeterFilter($q);

            return $q;
        };

        /* ── Stats ── toutes les clés utilisées par la vue ─── */
        $stats = [
            'total' => $base()->count(),
            'students' => Student::count(),
            'validated_today' => $base()->where('status', 'validé')
                ->whereDate('validated_at', today())->count(),
            'in_correction' => $base()->where('status', 'en_correction')->count(),

            // Clés attendues par admin/dashboard.blade.php
            'depot_pending' => $base()->where('category', 'depot')
                ->where('status', 'soumis')->count(),
            'requests_pending' => $base()->where('category', '!=', 'depot')
                ->where('status', 'soumis')->count(),
        ];

        // Badge par catégorie dans les onglets : pending_depot, pending_attestation …
        $pendings = $base()->where('status', 'soumis')
            ->selectRaw('category, COUNT(*) as n')->groupBy('category')->pluck('n', 'category');
        foreach ($cats as $cat) {
            $stats["pending_{$cat}"] = (int) ($pendings[$cat] ?? 0);
        }

        /* ── Données graphiques ─────────────────────────────── */
        $parCategorie = $base()->selectRaw('category, COUNT(*) as n')->groupBy('category')->pluck('n', 'category');
        $parStatut = $base()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');

        $chartData = [
            'by_category' => collect($cats)->map(fn ($c) => [
                'key' => $c,
                'label' => RequestType::categories()[$c],
                'total' => (int) ($parCategorie[$c] ?? 0),
            ])->values()->toArray(),

            'by_status' => [
                ['label' => 'Brouillon', 'count' => (int) ($parStatut['brouillon'] ?? 0)],
                ['label' => 'En attente', 'count' => (int) ($parStatut['soumis'] ?? 0)],
                ['label' => 'En correction', 'count' => (int) ($parStatut['en_correction'] ?? 0)],
                ['label' => 'Validé', 'count' => (int) ($parStatut['validé'] ?? 0)],
                ['label' => 'Rejeté', 'count' => (int) ($parStatut['rejeté'] ?? 0)],
            ],

            // Courbes PAR JOUR : dépôts reçus et dossiers validés
            'par_jour' => $this->serieParJour(
                $base()->whereNotNull('submitted_at')
                    ->selectRaw(\App\Support\SqlPortable::jour('submitted_at') . ' as jour, COUNT(*) as n')
                    ->groupBy('jour')->pluck('n', 'jour')->toArray(),
                $base()->where('status', 'validé')->whereNotNull('validated_at')
                    ->selectRaw(\App\Support\SqlPortable::jour('validated_at') . ' as jour, COUNT(*) as n')
                    ->groupBy('jour')->pluck('n', 'jour')->toArray()
            ),
        ];

        /* ── Listes récentes pour les onglets du dashboard ──── */
        $ordreStatuts = "CASE status
                WHEN 'soumis'        THEN 0
                WHEN 'en_correction' THEN 1
                WHEN 'brouillon'     THEN 2
                WHEN 'validé'        THEN 3
                WHEN 'rejeté'        THEN 4
                ELSE 5 END";

        /* Dans chaque statut, le plus ANCIEN d'abord : on traite les
           dossiers dans l'ordre où ils sont arrivés. Un brouillon, jamais
           soumis, se range à sa date de création. */
        $ordreArrivee = 'COALESCE(submitted_at, created_at) ASC';

        $recentDeposits = $base()->with('student.user', 'files.requestType', 'verificateur')
            ->where('category', 'depot')
            ->orderByRaw($ordreStatuts)
            ->orderByRaw($ordreArrivee)
            ->orderBy('id')
            ->take(10)->get();

        $recentRequests = [];
        foreach ($cats as $cat) {
            if ($cat === 'depot')
                continue;
            $recentRequests[$cat] = $base()->with('student.user', 'files.requestType', 'verificateur')
                ->where('category', $cat)
                ->orderByRaw($ordreStatuts)
                ->orderByRaw($ordreArrivee)
                ->orderBy('id')
                ->take(10)->get();
        }

        // Candidatures récentes, bornées au périmètre (par parcours)
        $recentCandidatures = collect();
        $nbCandidatures = 0;
        if ($user->canAny(['candidature.traiter', 'dossiers.consulter'])) {
            $qc = \App\Models\Candidature::with('choix.parcours')
                ->when($annee, fn ($q) => $q->where('annee_academique_id', $annee->id));
            $user->applyCandidaturePerimeter($qc);

            $nbCandidatures = (clone $qc)->whereIn('status', ['soumise', 'en_instruction'])->count();
            // À traiter d'abord, et dans l'ordre d'arrivée
            $recentCandidatures = $qc
                ->orderByRaw("CASE status WHEN 'soumise' THEN 0 WHEN 'en_instruction' THEN 1 WHEN 'en_correction' THEN 2 ELSE 3 END")
                ->orderBy('created_at')->orderBy('id')
                ->limit(10)->get();
        }

        return view('admin.dashboard', compact(
            'stats',
            'chartData',
            'recentDeposits',
            'recentRequests',
            'recentCandidatures',
            'nbCandidatures',
            'annee'
        ));
    }
}
