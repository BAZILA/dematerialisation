@extends('layouts.app')
@section('page-title', 'Dossier — ' . $studentRequest->student->full_name)
@section('page-subtitle', $studentRequest->category_label . ' · v#' . $studentRequest->version)

@section('content')

    @php
        $statusColors = [
            'brouillon' => 'secondary',
            'soumis' => 'warning',
            'en_correction' => 'info',
            'validé' => 'success',
            'rejeté' => 'danger',
        ];
        $statusLabels = [
            'brouillon' => 'Brouillon',
            'soumis' => 'En attente',
            'en_correction' => 'En correction',
            'validé' => 'Validé',
            'rejeté' => 'Rejeté',
        ];
        $isDepot = $studentRequest->category === 'depot';
    @endphp

    <div class="mb-3">
        <a href="{{ route('admin.requests.index', $studentRequest->category) }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left"></i> Retour
        </a>
    </div>

    <div class="row g-4">

        {{-- ══════════════ Colonne principale ══════════════ --}}
        <div class="col-lg-8">

            {{-- Infos étudiant --}}
            <div class="card mb-4">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="icon-box bg-primary text-white" style="width:55px;height:55px;font-size:1.3rem;">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <div class="flex-grow-1">
                            <h5 class="mb-0 fw-bold" style="color:var(--t1);">
                                {{ $studentRequest->student->full_name }}
                                @unless ($studentRequest->student->user->is_active)
                                    <span class="badge bg-danger align-middle" style="font-size:11px;"
                                        title="{{ $studentRequest->student->user->detailSuspension() }}">
                                        <i class="fas fa-user-slash"></i> Compte suspendu
                                    </span>
                                @endunless
                            </h5>
                            <small style="color:var(--t2);">
                                <code>{{ $studentRequest->student->user->numero_identifiant }}</code>
                                @if ($studentRequest->student->numero_suivi)
                                    &nbsp;·&nbsp; Suivi <code>{{ $studentRequest->student->numero_suivi }}</code>
                                @endif
                                &nbsp;·&nbsp;
                                {{ $studentRequest->student->user->type_etudiant === 'nouveau' ? 'Nouveau Bachelier' : 'Ancien Étudiant' }}
                                &nbsp;·&nbsp; Version : <strong
                                    style="color:var(--t1);">#{{ $studentRequest->version }}</strong>
                                @if ($studentRequest->submitted_at)
                                    &nbsp;·&nbsp; Soumis le : <strong
                                        style="color:var(--t1);">{{ $studentRequest->submitted_at->format('d/m/Y') }}</strong>
                                @endif
                            </small>
                            {{-- Contexte académique visible D'EMBLÉE (parcours / année / niveau) --}}
                            @if ($studentRequest->parcours || $studentRequest->anneeAcademique)
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    @if ($studentRequest->parcours)
                                        <span class="badge" style="background:var(--em-dim,#e8eefb);color:var(--brand,#1A56A8);">
                                            <i class="fas fa-graduation-cap"></i> {{ $studentRequest->parcours->nom }}
                                        </span>
                                        <span class="badge bg-secondary">{{ $studentRequest->parcours->departement->faculte->nom ?? '' }}</span>
                                    @endif
                                    @if ($studentRequest->anneeAcademique)
                                        <span class="badge bg-secondary"><i class="fas fa-calendar-days"></i> {{ $studentRequest->anneeAcademique->libelle }}</span>
                                    @endif
                                    @if ($studentRequest->semestre)
                                        @php $derog = \App\Models\Parcours::estDerogatoire($studentRequest->semestre, $studentRequest->parcours?->grade); @endphp
                                        <span class="badge" style="background:{{ $derog ? 'rgba(245,158,11,.15)' : 'var(--surface-2)' }};color:{{ $derog ? '#B45309' : 'var(--t2)' }};border:1px solid {{ $derog ? 'rgba(245,158,11,.35)' : 'var(--line)' }};">
                                            {{ \App\Models\Parcours::libelleNiveau($studentRequest->semestre, $studentRequest->parcours?->grade) }}
                                            @if ($derog) <i class="fas fa-triangle-exclamation ms-1"></i> @endif
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </div>
                        <span class="badge bg-{{ $statusColors[$studentRequest->status] ?? 'secondary' }} fs-6 px-3 py-2">
                            {{ $statusLabels[$studentRequest->status] ?? $studentRequest->status }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Pièces différées : le dossier a avancé, mais elles restent dues --}}
            @php
                $piecesDifferees = $studentRequest->derogations()
                    ->with('requestType', 'leveur', 'fichier')->orderBy('id')->get();
                $encoreDues = $piecesDifferees->whereIn('statut', \App\Models\Derogation::EN_COURS);
                $aVerifier = $piecesDifferees->where('statut', 'deposee');
            @endphp
            @if ($piecesDifferees->isNotEmpty())
                <div class="card mb-4" style="border-left:3px solid rgba(245,158,11,.9);">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span style="color:var(--t1);font-weight:600;">
                            <i class="fas fa-clock" style="color:#B45309;"></i> Pièces à fournir plus tard
                        </span>
                        <span>
                            @if ($aVerifier->isNotEmpty())
                                <span class="badge bg-info">
                                    <i class="fas fa-inbox"></i> {{ $aVerifier->count() }} déposée{{ $aVerifier->count() > 1 ? 's' : '' }}, à vérifier
                                </span>
                            @endif
                            @if ($encoreDues->isNotEmpty())
                                <span class="badge"
                                    style="background:rgba(245,158,11,.15);color:#B45309;border:1px solid rgba(245,158,11,.35);">
                                    {{ $encoreDues->count() }} encore due{{ $encoreDues->count() > 1 ? 's' : '' }}
                                </span>
                            @endif
                        </span>
                    </div>
                    <div class="card-body">
                        <p class="small" style="color:var(--t2);">
                            L'usager s'est engagé à déposer ces pièces dès leur obtention ; il les charge
                            lui-même depuis son espace, même après validation. Vérifiez chaque pièce
                            déposée : la confirmer la verrouille (et la tamponne si le dossier est
                            déjà validé) ; la refuser la lui renvoie avec votre motif.
                        </p>
                        <ul class="list-unstyled mb-0">
                            @foreach ($piecesDifferees as $differee)
                                <li class="d-flex align-items-center flex-wrap gap-2 py-2"
                                    style="border-top:1px solid var(--line);">
                                    <span class="badge bg-{{ $differee->statut_badge }}">
                                        {{ $differee->statut_label }}
                                    </span>
                                    <span style="color:var(--t1);">
                                        {{ $differee->requestType->label ?? 'Document' }}
                                    </span>
                                    <small style="color:var(--t2);">
                                        engagée le {{ $differee->engagee_at?->format('d/m/Y') }}
                                        @if ($differee->levee_at)
                                            · reçue le {{ $differee->levee_at->format('d/m/Y') }}
                                            @if ($differee->leveur)
                                                par {{ $differee->leveur->numero_identifiant }}
                                            @endif
                                        @endif
                                    </small>
                                    @if ($differee->estDeposee())
                                        <small class="w-100" style="color:var(--t2);">
                                            <i class="fas fa-inbox" style="color:#0d6efd;"></i>
                                            Déposée par l'étudiant le {{ $differee->deposee_at?->format('d/m/Y à H:i') }}
                                            @if ($differee->fichier)
                                                : <a href="{{ route('admin.requests.file.preview', $differee->fichier) }}"
                                                    target="_blank" rel="noopener">{{ $differee->fichier->original_filename }}
                                                    <i class="fas fa-arrow-up-right-from-square" style="font-size:10px;"></i></a>
                                            @endif
                                        </small>
                                    @elseif ($differee->estEnCours() && $differee->motif)
                                        <small class="w-100" style="color:#C0392B;">
                                            <i class="fas fa-rotate-left"></i> Dernier dépôt refusé : {{ $differee->motif }}
                                        </small>
                                    @endif
                                    @if ($differee->estEnCours())
                                        <div class="ms-auto d-flex gap-2 flex-wrap">
                                            {{-- Formulaires FRÈRES, jamais imbriqués --}}
                                            <form method="POST"
                                                action="{{ route('admin.derogations.lever', $differee) }}"
                                                onsubmit="return confirm('Confirmer que cette pièce a bien été reçue et qu\'elle est conforme ?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success">
                                                    <i class="fas fa-check"></i> Pièce reçue
                                                </button>
                                            </form>
                                            @if ($differee->estDeposee())
                                                <form method="POST" class="d-flex gap-1"
                                                    action="{{ route('admin.derogations.refuser', $differee) }}"
                                                    onsubmit="return confirm('Refuser cette pièce ? L\'étudiant verra le motif et devra en déposer une autre.');">
                                                    @csrf
                                                    <input type="text" name="motif" class="form-control form-control-sm" required
                                                        maxlength="500" placeholder="Motif du refus" style="min-width:180px;">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger text-nowrap">
                                                        <i class="fas fa-xmark"></i> Refuser
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif

            {{-- Documents --}}
            <div class="card mb-4">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span style="color:var(--t1);font-weight:600;">
                        <i class="fas fa-paperclip"></i> Documents soumis
                    </span>
                    @if ($studentRequest->isSubmitted())
                        <small style="color:var(--t2);">Annotez chaque fichier avant de décider</small>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($types as $type)
                        @php
                            /* Une ligne par fichier : une pièce en plusieurs versements
                               (paiement en tranches) se contrôle fichier par fichier,
                               chacun avec son « Correct » et son commentaire. */
                            $lesFichiers = $studentRequest->fichiersPour($type);
                            $nbFichiers = $lesFichiers->count();
                        @endphp
                        @foreach ($nbFichiers ? $lesFichiers : collect([null]) as $file)
                        <div class="list-group-item px-4 py-3"
                            style="{{ $file && $file->is_valid === false ? 'background:rgba(244,63,94,.07);' : ($file && $file->is_valid ? 'background:rgba(16,201,122,.06);' : '') }}">

                            <div class="d-flex align-items-start gap-3">

                                {{-- Icône statut --}}
                                <div class="mt-1">
                                    @if (!$file)
                                        <i class="fas fa-minus-circle fs-5" style="color:var(--t3);"></i>
                                    @elseif($file->is_valid === true)
                                        <i class="fas fa-check-circle text-success fs-5"></i>
                                    @elseif($file->is_valid === false)
                                        <i class="fas fa-times-circle text-danger fs-5"></i>
                                    @else
                                        <i class="fas fa-question-circle text-warning fs-5"></i>
                                    @endif
                                </div>

                                <div class="flex-grow-1">
                                    <div class="fw-semibold mb-1 d-flex align-items-center gap-2 flex-wrap"
                                        style="color:var(--t1);">
                                        {{ $type->label }}
                                        @if ($nbFichiers > 1)
                                            <span class="badge bg-light text-dark border small">
                                                Versement {{ $loop->iteration }} / {{ $nbFichiers }}
                                            </span>
                                        @endif
                                        @if ($type->is_required)
                                            <span class="badge bg-danger small">Obligatoire</span>
                                        @endif
                                        @if ($isDepot && $type->has_stamp)
                                            <span class="badge small"
                                                style="background:rgba(59,130,246,.15);color:#93c5fd;border:1px solid rgba(59,130,246,.3);">
                                                <i class="fas fa-stamp"></i> Sera tamponné
                                            </span>
                                        @endif
                                        @if ($file?->is_stamped)
                                            <span class="badge small"
                                                style="background:rgba(59,130,246,.2);color:#93c5fd;border:1px solid rgba(59,130,246,.35);">
                                                <i class="fas fa-stamp"></i> Tamponné ✓
                                            </span>
                                        @elseif ($file && $isDepot && $type->has_stamp && $studentRequest->status === 'validé' && $file->isPdf())
                                            {{-- Validé mais pas encore tamponné : le worker s'en occupe --}}
                                            <span class="badge bg-warning text-dark small">
                                                <i class="fas fa-hourglass-half"></i> Tamponnage en cours…
                                            </span>
                                        @endif
                                        @if ($file?->is_locked)
                                            <span class="badge bg-success small">
                                                <i class="fas fa-lock"></i> Verrouillé
                                            </span>
                                        @endif
                                    </div>

                                    @if (!$file)
                                        <span style="color:var(--t3);" class="small">
                                            <i class="fas fa-ban"></i> Aucun fichier fourni
                                        </span>
                                    @else
                                        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                                            <i
                                                class="fas {{ $file->isPdf() ? 'fa-file-pdf text-danger' : 'fa-file-image text-primary' }}"></i>
                                            <span class="small"
                                                style="color:var(--t1);">{{ $file->original_filename }}</span>
                                            <span class="small"
                                                style="color:var(--t2);">({{ $file->file_size_formatted }})</span>
                                        </div>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal" data-bs-target="#preview{{ $file->id }}">
                                                <i class="fas fa-eye"></i> Aperçu
                                            </button>
                                            <a href="{{ route('admin.requests.file.download', $file) }}"
                                                class="btn btn-sm btn-outline-secondary">
                                                <i class="fas fa-download"></i>
                                            </a>
                                        </div>
                                        @if ($file->admin_comment)
                                            <div class="mt-2 p-2 rounded small"
                                                style="background:var(--amber-dim);border:1px solid rgba(245,158,11,.25);color:var(--amber);">
                                                <i class="fas fa-comment-alt"></i> {{ $file->admin_comment }}
                                            </div>
                                        @endif
                                    @endif
                                </div>

                                {{-- Toggle correct (si soumis) --}}
                                @if ($studentRequest->isSubmitted() && $file)
                                    <div class="d-flex flex-column align-items-end gap-1 ms-2">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input file-valid-toggle" type="checkbox"
                                                data-file="{{ $file->id }}" id="v{{ $file->id }}"
                                                {{ $file->is_valid ? 'checked' : '' }}>
                                            <label class="form-check-label small" style="color:var(--t2);"
                                                for="v{{ $file->id }}">Correct</label>
                                        </div>
                                    </div>
                                @endif
                            </div>

                            {{-- Champ commentaire (si soumis) --}}
                            @if ($studentRequest->isSubmitted() && $file)
                                <div class="mt-2 ps-5">
                                    <input type="text" class="form-control form-control-sm file-comment-input"
                                        data-file="{{ $file->id }}"
                                        placeholder="Commentaire sur ce fichier (optionnel)…"
                                        value="{{ $file->admin_comment ?? '' }}">
                                </div>
                            @endif
                        </div>
                        @endforeach
                    @endforeach
                </div>
            </div>

            {{-- Contexte académique + études antérieures déclarées (dépôt) --}}
            @if ($isDepot)
                <div class="card mb-4">
                    <div class="card-header">
                        <span style="color:var(--t1);font-weight:600;">
                            <i class="fas fa-graduation-cap"></i> Contexte académique & études antérieures
                        </span>
                    </div>
                    <div class="card-body">
                        {{-- Contexte du dépôt --}}
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="small" style="color:var(--t3);">Parcours</div>
                                <div style="color:var(--t1);font-weight:600;">
                                    {{ $studentRequest->parcours?->nom ?? '—' }}
                                </div>
                                @if ($studentRequest->parcours?->departement?->faculte)
                                    <div class="small" style="color:var(--t2);">
                                        {{ $studentRequest->parcours->departement->faculte->nom }}
                                    </div>
                                @endif
                            </div>
                            <div class="col-md-3">
                                <div class="small" style="color:var(--t3);">Année</div>
                                <div style="color:var(--t1);font-weight:600;">
                                    {{ $studentRequest->anneeAcademique?->libelle ?? '—' }}
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="small" style="color:var(--t3);">Année d'études</div>
                                <div style="color:var(--t1);font-weight:600;">
                                    {{ \App\Models\Parcours::libelleNiveau($studentRequest->semestre, $studentRequest->parcours?->grade) ?? '—' }}
                                </div>
                            </div>
                        </div>

                        {{-- Tableau des études déclarées --}}
                        @if ($studentRequest->etudesAnterieures->isNotEmpty())
                            <div class="small mb-2" style="color:var(--t3);text-transform:uppercase;letter-spacing:.04em;font-weight:600;">
                                Études antérieures déclarées ({{ $studentRequest->etudesAnterieures->count() }})
                            </div>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead>
                                        <tr class="small" style="color:var(--t2);">
                                            <th>Période</th>
                                            <th>Université</th>
                                            <th>Domaine</th>
                                            <th>Établissement</th>
                                            <th>Parcours</th>
                                            <th class="text-end">Crédits</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($studentRequest->etudesAnterieures as $et)
                                            <tr class="small" style="color:var(--t1);">
                                                <td>{{ trim(($et->annee_debut ?? '') . ' – ' . ($et->annee_fin ?? ''), ' –') ?: '—' }}</td>
                                                <td>{{ $et->universite ?: '—' }}</td>
                                                <td>{{ $et->domaine ?: '—' }}</td>
                                                <td>{{ $et->etablissement ?: '—' }}</td>
                                                <td>{{ $et->parcours ?: '—' }}</td>
                                                <td class="text-end">{{ $et->credits ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <p class="small mb-0" style="color:var(--t3);">
                                <i class="fas fa-circle-info"></i> Aucune étude antérieure déclarée par l'étudiant.
                            </p>
                        @endif
                    </div>
                </div>
            @endif

        </div>{{-- /col principale --}}

        {{-- ══════════════ Colonne décision ══════════════ --}}
        <div class="col-lg-4">
            <div class="card sticky-top" style="top:80px;">

                @if ($studentRequest->isSubmitted())
                    {{-- ─── Actions de décision ─── --}}
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0"><i class="fas fa-tasks"></i> Décision</h6>
                    </div>
                    <div class="card-body">

                        {{-- Enregistrer le contrôle, sans décider. Formulaire FRÈRE des
                             autres (jamais imbriqué) : il ne fait qu'annoter les pièces. --}}
                        <form method="POST" action="{{ route('admin.requests.controle', $studentRequest) }}"
                            id="ctrlForm">
                            @csrf
                            <div id="hiddenCtrlData"></div>
                            {{-- Après l'enregistrement, l'agent revient à SA liste (filtres et page
                                 compris). Le serveur n'accepte qu'un chemin de liste de l'application. --}}
                            <input type="hidden" name="retour" value="{{ old('retour', url()->previous()) }}">
                            @if ($studentRequest->aUnControle())
                                @php ['corrects' => $nbOk, 'total' => $nbTot] = $studentRequest->bilanControle(); @endphp
                                @if ($studentRequest->estControle())
                                    <div class="small mb-2 p-2"
                                        style="background:#E6F4EC;border:1px solid #9FD3B0;color:#1E6B3A;">
                                        <i class="fas fa-clipboard-check"></i>
                                        <strong>Contrôlé : tout est correct</strong><br>
                                @else
                                    <div class="small mb-2 p-2"
                                        style="background:#FFF4E0;border:1px solid #F5C77E;color:#8A4B00;">
                                        <i class="fas fa-clipboard-list"></i>
                                        <strong>Contrôle partiel : {{ $nbOk }}/{{ $nbTot }} pièce(s) correcte(s)</strong><br>
                                        À revoir : {{ implode(', ', $studentRequest->piecesARevoir()) }}<br>
                                @endif
                                    le {{ $studentRequest->verifie_at->format('d/m/Y à H:i') }}
                                    @if ($studentRequest->verificateur)
                                        par {{ $studentRequest->verificateur->staff_name }}
                                    @endif
                                </div>
                            @endif
                            <button type="button" class="btn btn-outline-success w-100" id="btnCtrl">
                                <i class="fas fa-floppy-disk"></i> Enregistrer le contrôle
                            </button>
                            <small class="d-block mt-1" style="color:var(--t3);font-size:11.5px;">
                                Garde les « Correct » et commentaires des pièces, sans valider, puis revient à la liste.
                                Signe vert « Contrôlé » si tout est correct, orange « Contrôle partiel » sinon.
                            </small>
                        </form>

                        <hr>

                        {{-- Formulaire Valider --}}
                        <form method="POST" action="{{ route('admin.requests.validate', $studentRequest) }}"
                            id="valForm">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label small" style="color:var(--t2);">
                                    Commentaire global <span style="color:var(--t3);">(optionnel)</span>
                                </label>
                                <textarea class="form-control form-control-sm" name="admin_comment" rows="2" placeholder="Note pour l'étudiant…"></textarea>
                            </div>

                            @if (!$isDepot)
                                {{-- Rendez-vous : uniquement pour les demandes non-dépôt --}}
                                <div class="mb-3 p-3 rounded"
                                    style="background:rgba(16,201,122,.07);border:1px solid rgba(16,201,122,.2);">
                                    <label class="form-label small fw-semibold" style="color:var(--em);">
                                        <i class="fas fa-calendar-check"></i> Date de rendez-vous pour le retrait
                                        <span class="text-danger">*</span>
                                    </label>
                                    <input type="datetime-local" class="form-control form-control-sm"
                                        name="rendez_vous_at" required>
                                    <div class="mt-2">
                                        <label class="form-label small" style="color:var(--t2);">
                                            Instructions / lieu de retrait <span
                                                style="color:var(--t3);">(optionnel)</span>
                                        </label>
                                        <textarea class="form-control form-control-sm" name="rendez_vous_note" rows="2"
                                            placeholder="Ex : Bâtiment A, bureau 12, apportez votre carte étudiant…"></textarea>
                                    </div>
                                </div>
                            @endif

                            <button type="button" class="btn btn-success w-100 mb-3" id="btnVal">
                                <i class="fas fa-check-circle"></i>
                                {{ $isDepot ? 'Valider le dossier' : 'Valider & fixer le rendez-vous' }}
                            </button>
                        </form>

                        <hr>

                        {{-- Formulaire renvoyer en correction --}}
                        <form method="POST" action="{{ route('admin.requests.reject', $studentRequest) }}"
                            id="corrForm">
                            @csrf
                            <div id="hiddenFileData"></div>
                            <label class="form-label fw-semibold small" style="color:var(--amber);">
                                <i class="fas fa-rotate-left"></i> Renvoyer pour correction
                            </label>
                            <textarea class="form-control form-control-sm mb-2" name="rejection_message" rows="3"
                                placeholder="Facultatif — le détail peut se donner sur chaque pièce"></textarea>
                            <button type="button" class="btn btn-warning w-100 mb-3" id="btnCorr">
                                <i class="fas fa-rotate-left"></i> Renvoyer
                            </button>
                        </form>

                        <hr>

                        {{-- Rejet définitif --}}
                        <form method="POST" action="{{ route('admin.requests.reject-final', $studentRequest) }}"
                            id="rejForm">
                            @csrf
                            <label class="form-label fw-semibold small" style="color:var(--red);">
                                <i class="fas fa-ban"></i> Rejet définitif
                            </label>
                            <textarea class="form-control form-control-sm mb-2" name="rejection_message" rows="2"
                                placeholder="Motif du rejet…" minlength="10"></textarea>
                            <button type="button" class="btn btn-danger w-100" id="btnRej">
                                <i class="fas fa-ban"></i> Rejeter définitivement
                            </button>
                        </form>

                    </div>
                @elseif($studentRequest->isValidated())
                    <div class="card-body text-center py-4">
                        <i class="fas fa-check-circle text-success fs-1 mb-2"></i>
                        <h6 class="fw-bold" style="color:var(--em);">Demande validée</h6>
                        @if ($studentRequest->validated_at)
                            <small style="color:var(--t2);">
                                Le {{ $studentRequest->validated_at->format('d/m/Y à H:i') }}
                            </small>
                        @endif
                        @if (\App\Services\ChartePdfService::delivrable($studentRequest))
                            <div class="mt-3">
                                <a href="{{ route('admin.requests.charte', $studentRequest) }}" target="_blank" rel="noopener"
                                    class="btn btn-outline-success btn-sm">
                                    <i class="fas fa-file-signature"></i> Charte signée de l'étudiant
                                </a>
                                <div class="small mt-1" style="color:var(--t3);">
                                    Acceptée en ligne le {{ $studentRequest->charte_acceptee_at->format('d/m/Y à H:i') }}
                                </div>
                            </div>
                        @endif
                        @if (!$isDepot && $studentRequest->rendez_vous_at)
                            <div class="mt-3 p-3 rounded text-start"
                                style="background:rgba(16,201,122,.08);border:1px solid rgba(16,201,122,.2);">
                                <div class="fw-semibold small" style="color:var(--em);">
                                    <i class="fas fa-calendar-check"></i> Rendez-vous fixé :
                                </div>
                                <div style="color:var(--t1);">
                                    {{ $studentRequest->rendez_vous_at->format('d/m/Y à H:i') }}
                                </div>
                                @if ($studentRequest->rendez_vous_note)
                                    <div class="mt-1 small" style="color:var(--t2);">
                                        {{ $studentRequest->rendez_vous_note }}
                                    </div>
                                @endif
                            </div>
                        @endif
                        @if ($studentRequest->admin_comment)
                            <div class="alert alert-success mt-3 text-start small">
                                {{ $studentRequest->admin_comment }}
                            </div>
                        @endif

                        {{-- Annuler la validation — réservé aux superviseurs (permission dédiée) --}}
                        @can('demandes.rouvrir')
                            <div class="mt-3 pt-3 text-start" style="border-top:1px solid var(--line);">
                                <button type="button" class="btn btn-sm btn-outline-danger w-100"
                                    data-bs-toggle="collapse" data-bs-target="#reopenBox">
                                    <i class="fas fa-rotate-left"></i> Annuler la validation
                                </button>
                                <div class="collapse mt-2" id="reopenBox">
                                    <form method="POST" action="{{ route('admin.requests.reopen', $studentRequest) }}" id="reopenForm">
                                        @csrf
                                        <p class="small text-muted mb-2">
                                            <i class="fas fa-triangle-exclamation text-warning"></i>
                                            Les documents tamponnés seront <strong>supprimés</strong> et le dossier
                                            renvoyé à l'étudiant pour correction. Indiquez le motif.
                                        </p>
                                        <textarea class="form-control form-control-sm mb-2" name="reopen_message" rows="3"
                                            maxlength="1000" placeholder="Motif de l'annulation (facultatif, transmis à l'étudiant)"></textarea>
                                        <button type="submit" class="btn btn-sm btn-danger w-100">
                                            <i class="fas fa-rotate-left"></i> Confirmer l'annulation
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endcan
                    </div>
                @elseif($studentRequest->isInCorrection())
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <i class="fas fa-rotate-left text-warning fs-1"></i>
                            <h6 class="fw-bold mt-2" style="color:var(--amber);">En correction</h6>
                        </div>
                        <div class="alert alert-warning small">{{ $studentRequest->rejection_message }}</div>
                    </div>
                @elseif($studentRequest->isRejected())
                    <div class="card-body">
                        <div class="text-center mb-3">
                            <i class="fas fa-ban text-danger fs-1"></i>
                            <h6 class="fw-bold mt-2" style="color:var(--red);">Rejetée définitivement</h6>
                        </div>
                        <div class="alert alert-danger small">{{ $studentRequest->rejection_message }}</div>

                        {{-- Rouvrir un dossier rejeté — réservé aux superviseurs --}}
                        @can('demandes.rouvrir')
                            <div class="mt-2 pt-3 text-start" style="border-top:1px solid var(--line);">
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100"
                                    data-bs-toggle="collapse" data-bs-target="#reopenBox">
                                    <i class="fas fa-rotate-left"></i> Rouvrir pour correction
                                </button>
                                <div class="collapse mt-2" id="reopenBox">
                                    <form method="POST" action="{{ route('admin.requests.reopen', $studentRequest) }}" id="reopenForm">
                                        @csrf
                                        <textarea class="form-control form-control-sm mb-2" name="reopen_message" rows="3"
                                            maxlength="1000" placeholder="Motif de la réouverture (facultatif, transmis à l'étudiant)"></textarea>
                                        <button type="submit" class="btn btn-sm btn-warning w-100">
                                            <i class="fas fa-rotate-left"></i> Renvoyer à l'étudiant
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endcan
                    </div>
                @endif

            </div>
        </div>

    </div>{{-- /row --}}

    {{-- ══════════════ Modals aperçu fichiers ══════════════ --}}
    @foreach ($types as $type)
      @foreach ($studentRequest->fichiersPour($type) as $file)
        @if ($file)
            <div class="modal fade" id="preview{{ $file->id }}" tabindex="-1">
                <div class="modal-dialog modal-xl modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header py-2">
                            <h6 class="modal-title" style="color:var(--t1);">
                                {{ $type->label }} — {{ $file->original_filename }}
                            </h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body p-0" style="height:80vh;">
                            @if ($file->isPdf())
                                <iframe src="{{ route('admin.requests.file.preview', $file) }}"
                                    style="width:100%;height:100%;border:none;"></iframe>
                            @else
                                <div class="d-flex justify-content-center align-items-center h-100"
                                    style="background:var(--surface-2);">
                                    <img src="{{ route('admin.requests.file.preview', $file) }}"
                                        style="max-height:100%;max-width:100%;object-fit:contain;">
                                </div>
                            @endif
                        </div>
                        <div class="modal-footer py-2">
                            <a href="{{ route('admin.requests.file.download', $file) }}"
                                class="btn btn-sm btn-outline-primary">
                                <i class="fas fa-download"></i> Télécharger
                            </a>
                            <button type="button" class="btn btn-sm btn-secondary"
                                data-bs-dismiss="modal">Fermer</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
      @endforeach
    @endforeach

@endsection

@section('js')
    <script>
        (function() {
            function collectFiles(container) {
                container.innerHTML = '';
                document.querySelectorAll('.file-comment-input').forEach(inp => {
                    if (inp.value.trim()) {
                        const h = document.createElement('input');
                        h.type = 'hidden';
                        h.name = `file_comments[${inp.dataset.file}]`;
                        h.value = inp.value.trim();
                        container.appendChild(h);
                    }
                });
                document.querySelectorAll('.file-valid-toggle').forEach(chk => {
                    if (chk.checked) {
                        const h = document.createElement('input');
                        h.type = 'hidden';
                        h.name = `file_valid[${chk.dataset.file}]`;
                        h.value = '1';
                        container.appendChild(h);
                    }
                });
            }

            document.getElementById('btnVal')?.addEventListener('click', () => {
                const rdv = document.querySelector('[name="rendez_vous_at"]');
                if (rdv && !rdv.value) {
                    rdv.classList.add('is-invalid');
                    rdv.focus();
                    return;
                }
                if (confirm('Valider cette demande ?')) {
                    window.btnLoading(document.getElementById('btnVal'), 'Validation…');
                    document.getElementById('valForm').submit();
                }
            });

            document.getElementById('btnCtrl')?.addEventListener('click', () => {
                collectFiles(document.getElementById('hiddenCtrlData'));
                window.btnLoading(document.getElementById('btnCtrl'), 'Enregistrement…');
                document.getElementById('ctrlForm').submit();
            });

            document.getElementById('btnCorr')?.addEventListener('click', () => {
                // Plus de longueur minimale : le motif global est facultatif,
                // le detail se donne sur chaque piece.
                if (confirm('Renvoyer pour correction ?')) {
                    collectFiles(document.getElementById('hiddenFileData'));
                    window.btnLoading(document.getElementById('btnCorr'), 'Envoi…');
                    document.getElementById('corrForm').submit();
                }
            });

            document.getElementById('btnRej')?.addEventListener('click', () => {
                const msg = document.querySelector('#rejForm [name="rejection_message"]');
                if (!msg || msg.value.trim().length < 10) {
                    msg?.classList.add('is-invalid');
                    return;
                }
                if (confirm('Rejeter définitivement cette demande ?')) {
                    window.btnLoading(document.getElementById('btnRej'), 'Rejet…');
                    document.getElementById('rejForm').submit();
                }
            });

            document.querySelectorAll('.file-valid-toggle').forEach(chk => {
                chk.addEventListener('change', function() {
                    const row = this.closest('.list-group-item');
                    if (this.checked) {
                        row.style.background = 'rgba(16,201,122,.06)';
                    } else {
                        row.style.background = '';
                    }
                });
            });
        })();
    </script>
@endsection
