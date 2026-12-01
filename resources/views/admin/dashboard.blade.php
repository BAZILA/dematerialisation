@extends('layouts.app')
@section('page-title', 'Tableau de bord')
@section('page-subtitle', "Vue d'ensemble — " . now()->translatedFormat('d M Y'))

@section('css')
    <style>
        /* La période affichée doit se voir : le bouton choisi est plein. */
        #periodeCourbe .btn.active {
            background: #1A56A8 !important; border-color: #1A56A8 !important; color: #fff !important;
        }
    </style>
@endsection

@section('content')
    @php
        // Les candidatures ont leur propre table et leur propre écran :
        // elles ne font pas partie des « demandes étudiantes ».
        $cats = collect(\App\Models\RequestType::categories())->except('candidature')->all();
        $catColors = [
            'depot' => 'primary',
            'attestation' => 'success',
            'diplome' => 'warning',
            'releve' => 'info',
            'duplicat' => 'danger',
        ];
        $catIcons = [
            'depot' => 'fa-folder-open',
            'attestation' => 'fa-certificate',
            'diplome' => 'fa-graduation-cap',
            'releve' => 'fa-list-alt',
            'duplicat' => 'fa-id-card',
        ];
        $sColors = [
            'brouillon' => 'secondary',
            'soumis' => 'warning',
            'en_correction' => 'info',
            'validé' => 'success',
            'rejeté' => 'danger',
        ];
        $sLabels = [
            'brouillon' => 'Brouillon',
            'soumis' => 'En attente',
            'en_correction' => 'En correction',
            'validé' => 'Validé',
            'rejeté' => 'Rejeté',
        ];
    @endphp

    {{-- ════ Stats ════ --}}
    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['Dépôts en attente', $stats['depot_pending'], 'warning', 'fa-hourglass-half'],
                ['Demandes en attente', $stats['requests_pending'], 'info', 'fa-clock'],
                ["Validés aujourd'hui", $stats['validated_today'], 'success', 'fa-check-circle'],
                ['En correction', $stats['in_correction'], 'primary', 'fa-rotate-left'],
                ['Total dossiers', $stats['total'], 'secondary', 'fa-folder'],
                ['Étudiants inscrits', $stats['students'], 'secondary', 'fa-users'],
            ];
        @endphp
        @foreach ($cards as [$label, $value, $color, $icon])
            <div class="col-6 col-md-4 col-lg-2">
                <div class="card text-center h-100">
                    <div class="card-body py-3 px-2">
                        <i class="fas {{ $icon }} text-{{ $color }} mb-2" style="font-size:1.4rem;"></i>
                        <div class="fw-bold" style="font-size:1.6rem;color:var(--t1);">{{ $value }}</div>
                        <div class="small mt-1" style="font-size:11px;line-height:1.3;color:var(--t2);">{{ $label }}
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ════ Graphiques ════ --}}
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="fas fa-chart-line"></i> Dépôts et validations, jour par jour</span>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <small style="color:var(--t3);">Année {{ $annee?->libelle ?? '—' }}</small>
                <div class="btn-group btn-group-sm" role="group" id="periodeCourbe" aria-label="Période affichée">
                    <button type="button" class="btn btn-outline-secondary" data-jours="30">30 jours</button>
                    <button type="button" class="btn btn-outline-secondary" data-jours="90">90 jours</button>
                    <button type="button" class="btn btn-outline-secondary" data-jours="0">Tout</button>
                </div>
            </div>
        </div>
        <div class="card-body">
            <div class="d-flex gap-4 mb-2 small" id="totauxCourbe" style="color:var(--t2);">
                <span><i class="fas fa-circle" style="color:#1A56A8;font-size:8px;"></i>
                    Dépôts reçus : <strong id="totalDepots">0</strong></span>
                <span><i class="fas fa-circle" style="color:#2F9E33;font-size:8px;"></i>
                    Dossiers validés : <strong id="totalValidations">0</strong></span>
            </div>
            <div style="position:relative;height:260px;"><canvas id="chartJours"></canvas></div>
            <p class="text-center small mb-0 mt-2" id="courbeVide" style="color:var(--t3);" hidden>
                Aucune activité sur cette année pour l'instant.
            </p>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-md-7">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-bar"></i> Demandes par catégorie</div>
                <div class="card-body">
                    <div style="position:relative;height:{{ max(160, 34 * count($chartData['by_category']) + 30) }}px;">
                        <canvas id="chartCat"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card h-100">
                <div class="card-header"><i class="fas fa-chart-pie"></i> Répartition par statut</div>
                <div class="card-body d-flex align-items-center justify-content-center">
                    <div style="position:relative;height:220px;width:220px;">
                        <canvas id="chartStatus"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- ════ Onglets ════ --}}
    <ul class="nav nav-tabs mb-0" id="adminTabs">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="tab" href="#td-depot" data-tab="depot">
                <i class="fas fa-folder-open"></i>
                <span class="d-none d-md-inline ms-1">Dépôts</span>
                @if ($stats['depot_pending'] > 0)
                    <span class="badge bg-warning ms-1">{{ $stats['depot_pending'] }}</span>
                @endif
            </a>
        </li>
        @foreach ($cats as $key => $label)
            @if ($key !== 'depot')
                <li class="nav-item">
                    <a class="nav-link" data-bs-toggle="tab" href="#td-{{ $key }}" data-tab="{{ $key }}">
                        <i class="fas {{ $catIcons[$key] ?? 'fa-file' }}"></i>
                        <span class="d-none d-md-inline ms-1">{{ $label }}</span>
                        @if (($stats["pending_{$key}"] ?? 0) > 0)
                            <span class="badge bg-warning ms-1">{{ $stats["pending_{$key}"] }}</span>
                        @endif
                    </a>
                </li>
            @endif
        @endforeach
        @if (auth()->user()->canAny(['candidature.traiter', 'dossiers.consulter']))
            <li class="nav-item">
                <a class="nav-link" data-bs-toggle="tab" href="#td-candidatures" data-tab="candidatures">
                    <i class="fas fa-file-signature"></i>
                    <span class="d-none d-md-inline ms-1">Candidatures</span>
                    @if ($nbCandidatures > 0)
                        <span class="badge bg-warning ms-1">{{ $nbCandidatures }}</span>
                    @endif
                </a>
            </li>
        @endif
    </ul>

    <div class="tab-content">
        {{-- Dépôts --}}
        <div class="tab-pane fade show active" id="td-depot">
            <div class="card" style="border-top-left-radius:0;border-top-right-radius:0;">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span style="color:var(--t1);font-weight:600;">Dépôts à traiter — les plus anciens d'abord</span>
                    <a href="{{ route('admin.requests.index', 'depot') }}" class="btn btn-sm btn-outline-secondary">
                        Voir tout <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
                @include('admin.partials._request_table', [
                    'items' => $recentDeposits,
                    'category' => 'depot',
                ])
            </div>
        </div>

        {{-- Candidatures : table et écran distincts des demandes étudiantes --}}
        @if (auth()->user()->canAny(['candidature.traiter', 'dossiers.consulter']))
            <div class="tab-pane fade" id="td-candidatures">
                <div class="card" style="border-top-left-radius:0;border-top-right-radius:0;">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span style="color:var(--t1);font-weight:600;">Candidatures à traiter — les plus anciennes d'abord</span>
                        <a href="{{ route('admin.candidatures.index') }}" class="btn btn-sm btn-outline-secondary">
                            Voir tout <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0 align-middle">
                            <thead>
                                <tr><th>Candidat</th><th>Référence</th><th>Parcours visés</th>
                                    <th>Soumise</th><th>Statut</th><th class="text-center">Action</th></tr>
                            </thead>
                            <tbody>
                                @forelse ($recentCandidatures as $c)
                                    <tr @if (in_array($c->status, ['soumise', 'en_instruction'], true)) style="background:rgba(245,158,11,.09);box-shadow:inset 3px 0 0 var(--amber,#f59e0b);" @endif>
                                        <td><strong style="color:var(--t1);">{{ $c->full_name }}</strong><br>
                                            <small class="text-muted">{{ $c->email }}</small></td>
                                        <td><code class="small">{{ $c->reference }}</code></td>
                                        <td class="small">
                                            {{ $c->choix->count() }} parcours
                                            @php $adm = $c->choix->where('statut', 'admis')->count(); @endphp
                                            @if ($adm)<span class="badge bg-success ms-1">{{ $adm }} admis</span>@endif
                                        </td>
                                        <td class="small">{{ $c->created_at->format('d/m/Y') }}</td>
                                        <td><span class="badge bg-{{ $c->status_badge }}">{{ $c->statut_label }}</span></td>
                                        <td class="text-center">
                                            <a href="{{ route('admin.candidatures.show', $c) }}" class="btn btn-sm btn-primary">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox d-block fs-3 mb-2"></i>Aucune candidature</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        @endif

        {{-- Autres catégories --}}
        @foreach ($cats as $key => $label)
            @if ($key !== 'depot')
                <div class="tab-pane fade" id="td-{{ $key }}">
                    <div class="card" style="border-top-left-radius:0;border-top-right-radius:0;">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <span style="color:var(--t1);font-weight:600;">{{ $label }} — les plus anciennes d'abord</span>
                            <a href="{{ route('admin.requests.index', $key) }}" class="btn btn-sm btn-outline-secondary">
                                Voir tout <i class="fas fa-arrow-right ms-1"></i>
                            </a>
                        </div>
                        @include('admin.partials._request_table', [
                            'items' => $recentRequests[$key] ?? collect(),
                            'category' => $key,
                        ])
                    </div>
                </div>
            @endif
        @endforeach
    </div>

@endsection

@section('js')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.js"></script>
    <script>
        const catData = @json($chartData['by_category']);
        const statusData = @json($chartData['by_status']);
        const parJour = @json($chartData['par_jour']);

        /* ── Courbe : dépôts reçus et dossiers validés, jour par jour ──
           Deux séries sur les mêmes jours. Un jour sans activité vaut
           zéro : la courbe redescend, elle ne relie pas deux dates
           éloignées par une diagonale trompeuse. */
        (function () {
            const el = document.getElementById('chartJours');
            if (!el) return;

            const MOIS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin',
                          'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
            const court = j => { const [, m, d] = j.split('-'); return parseInt(d, 10) + ' ' + MOIS[parseInt(m, 10) - 1]; };
            const long  = j => { const [y, m, d] = j.split('-'); return parseInt(d, 10) + ' ' + MOIS[parseInt(m, 10) - 1] + ' ' + y; };
            const somme = t => t.reduce((a, b) => a + b, 0);

            if (!parJour.jours.length) {
                el.parentElement.hidden = true;
                document.getElementById('courbeVide').hidden = false;
                document.getElementById('periodeCourbe').hidden = true;
                return;
            }

            const ctx = el.getContext('2d');
            const degrade = (r, g, b) => {
                const d = ctx.createLinearGradient(0, 0, 0, 260);
                d.addColorStop(0, `rgba(${r},${g},${b},.16)`);
                d.addColorStop(1, `rgba(${r},${g},${b},0)`);
                return d;
            };
            const serie = (label, couleur, fond) => ({
                label, data: [], borderColor: couleur, backgroundColor: fond, fill: true,
                // « monotone » : la courbe s'arrondit sans jamais dépasser les
                // vraies valeurs — pas de 1,05 dossier ni de creux sous zéro.
                cubicInterpolationMode: 'monotone', borderWidth: 2, pointRadius: 0, pointHoverRadius: 5,
                pointHoverBackgroundColor: '#fff', pointHoverBorderColor: couleur, pointHoverBorderWidth: 2
            });

            const graphe = new Chart(el, {
                type: 'line',
                data: { labels: [], datasets: [
                    serie('Dépôts reçus', '#1A56A8', degrade(26, 86, 168)),
                    serie('Dossiers validés', '#2F9E33', degrade(47, 158, 51))
                ] },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { title: items => long(items[0].label) } }
                    },
                    scales: {
                        y: { beginAtZero: true, ticks: { precision: 0, color: '#51607A' },
                             grid: { color: 'rgba(16,32,64,.06)' }, border: { display: false } },
                        x: { grid: { display: false },
                             ticks: { color: '#51607A', maxRotation: 0, autoSkip: true, maxTicksLimit: 10,
                                      callback: function (v) { return court(this.getLabelForValue(v)); } } }
                    }
                }
            });

            const boutons = document.querySelectorAll('#periodeCourbe [data-jours]');
            const afficher = jours => {
                const n = parJour.jours.length;
                const depuis = jours > 0 ? Math.max(0, n - jours) : 0;
                const depots = parJour.depots.slice(depuis);
                const valid  = parJour.validations.slice(depuis);

                graphe.data.labels = parJour.jours.slice(depuis);
                graphe.data.datasets[0].data = depots;
                graphe.data.datasets[1].data = valid;
                graphe.update();

                document.getElementById('totalDepots').textContent = somme(depots);
                document.getElementById('totalValidations').textContent = somme(valid);
                boutons.forEach(b => b.classList.toggle('active', +b.dataset.jours === jours));
                try { localStorage.setItem('dashPeriode', String(jours)); } catch (e) {}
            };
            boutons.forEach(b => b.addEventListener('click', () => afficher(+b.dataset.jours)));

            let choix = 30;
            try { const m = localStorage.getItem('dashPeriode'); if (m !== null) choix = +m; } catch (e) {}
            afficher(choix);
        })();

        /* ── Catégories : barres horizontales, sobres ──
           Une seule couleur, claire ; les libellés se lisent à plat au lieu
           d'être penchés sous l'axe, et le total s'écrit au bout de la
           barre plutôt que sur une graduation à deviner. */
        (function () {
            const el = document.getElementById('chartCat');
            if (!el) return;
            const lignes = [...catData].sort((a, b) => b.total - a.total);

            const valeurAuBout = {
                id: 'valeurAuBout',
                afterDatasetsDraw(chart) {
                    const { ctx } = chart;
                    ctx.save();
                    ctx.font = '600 12px system-ui, sans-serif';
                    ctx.fillStyle = '#1B2B44';
                    ctx.textBaseline = 'middle';
                    chart.getDatasetMeta(0).data.forEach((barre, i) => {
                        ctx.fillText(lignes[i].total, barre.x + 8, barre.y);
                    });
                    ctx.restore();
                }
            };

            new Chart(el, {
                type: 'bar',
                data: {
                    labels: lignes.map(d => d.label),
                    datasets: [{
                        data: lignes.map(d => d.total),
                        backgroundColor: lignes.map(d => d.total ? 'rgba(26,86,168,.22)' : 'rgba(16,32,64,.06)'),
                        borderColor: lignes.map(d => d.total ? 'rgba(26,86,168,.75)' : 'rgba(16,32,64,.12)'),
                        borderWidth: { left: 0, right: 2, top: 0, bottom: 0 },
                        borderSkipped: false,
                        barThickness: 14,
                        minBarLength: 3
                    }]
                },
                plugins: [valeurAuBout],
                options: {
                    indexAxis: 'y',
                    responsive: true, maintainAspectRatio: false,
                    layout: { padding: { right: 36 } },
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { beginAtZero: true, display: false, grace: '8%' },
                        y: { grid: { display: false }, border: { display: false },
                             ticks: { color: '#51607A', font: { size: 12.5 } } }
                    }
                }
            });
        })();

        new Chart(document.getElementById('chartStatus'), {
            type: 'doughnut',
            data: {
                labels: statusData.map(d => d.label),
                datasets: [{
                    data: statusData.map(d => d.count),
                    backgroundColor: ['#8A95A8', '#B6791C', '#2563EB', '#15885A', '#D23B4E'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '65%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            font: {
                                size: 11
                            },
                            color: '#51607A',
                            boxWidth: 12,
                            padding: 12
                        }
                    }
                }
            }
        });

        // Persistance onglet
        document.querySelectorAll('#adminTabs .nav-link').forEach(link => {
            link.addEventListener('shown.bs.tab', function() {
                const url = new URL(window.location);
                url.searchParams.set('tab', this.dataset.tab);
                history.replaceState(null, '', url);
            });
        });
        (function() {
            const tab = new URLSearchParams(window.location.search).get('tab');
            if (tab) {
                const link = document.querySelector(`#adminTabs [data-tab="${tab}"]`);
                if (link) bootstrap.Tab.getOrCreateInstance(link).show();
            }
        })();
    </script>
@endsection
