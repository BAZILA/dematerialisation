@extends('layouts.app')

@section('title', 'Connexion')

@section('css')
    <style>
        .auth-card { width: 100%; max-width: 960px; border-radius: 0 !important; overflow: hidden; box-shadow: var(--shadow-lg) !important; }
        .auth-aside {
            background: linear-gradient(150deg, #1A56A8 0%, #1E7B67 55%, #2F9E33 100%);
            color: #fff; padding: 44px 40px; position: relative; overflow: hidden;
        }
        .auth-aside::after { content: ''; position: absolute; right: -60px; bottom: -60px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255, 255, 255, .10); }
        .auth-aside::before { content: ''; position: absolute; left: -40px; top: -40px; width: 150px; height: 150px; border-radius: 50%; background: rgba(255, 255, 255, .08); }
        /* Les encadrés de la page (carte, message étudiant, démonstration)
           sont en angles droits, comme la carte. Champs et boutons gardent
           leurs arrondis. */
        .auth-card .alert { border-radius: 0 !important; }
        .auth-feat { display: flex; align-items: center; gap: 12px; margin-top: 16px; font-size: 13.5px; color: rgba(255, 255, 255, .92); position: relative; z-index: 1; }
        .auth-feat i { width: 30px; height: 30px; border-radius: 0; background: rgba(255, 255, 255, .15); display: flex; align-items: center; justify-content: center; font-size: 12px; }
        .auth-form { padding: 40px 42px; }
        .auth-form-logo { height: 54px; width: auto; margin-bottom: 22px; }
        @media (max-width: 767px) { .auth-form { padding: 30px 24px; } .auth-form-logo { height: 46px; } }

        /* ── Calendrier des procédures ──
           Angles droits sur tout le calendrier : encadré, onglets,
           pastilles d'état et jauges. */
        .cal { position: relative; z-index: 1; display: grid; gap: 2px; }
        .cal-tete { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; margin-bottom: 6px; }
        .cal-tete strong { font-size: 11.5px; letter-spacing: .1em; text-transform: uppercase; }
        .cal-tete span { font-size: 12px; }
        .cal-onglets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
        .cal-onglet {
            border: 1px solid transparent; background: none; cursor: pointer;
            font: 600 12px/1 var(--font-body); padding: 6px 11px; border-radius: 0;
        }
        .cal-ligne { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 10px; padding: 8px 0; }
        .cal-nom { font-weight: 600; font-size: 13.5px; }
        .cal-etat { font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 0; align-self: center; white-space: nowrap; }
        .cal-dates { grid-column: 1 / -1; font-size: 12px; font-variant-numeric: tabular-nums; }
        .cal-jauge { grid-column: 1 / -1; height: 3px; border-radius: 0; overflow: hidden; margin-top: 4px; }
        .cal-jauge i { display: block; height: 100%; }
        .cal-note { font-size: 12px; margin: 8px 0 0; }

        /* Sur le fond coloré (grand écran) */
        .cal-panneau { background: rgba(8, 24, 52, .22); border: 1px solid rgba(255, 255, 255, .16); border-radius: 0; padding: 14px 16px; }
        .cal-panneau .cal-tete span, .cal-panneau .cal-dates, .cal-panneau .cal-note { color: rgba(255, 255, 255, .78); }
        .cal-panneau .cal-ligne + .cal-ligne { border-top: 1px solid rgba(255, 255, 255, .12); }
        .cal-panneau .cal-onglet { color: rgba(255, 255, 255, .85); border-color: rgba(255, 255, 255, .25); }
        .cal-panneau .cal-onglet[aria-selected="true"] { background: #fff; color: #14468A; border-color: #fff; }
        /* Une procédure ouverte doit sauter aux yeux : pastille rouge. */
        .cal-panneau .cal-ouverte { background: #D62D3A; color: #fff; }
        .cal-panneau .cal-bientot { background: #FFE9C2; color: #7A4700; }
        .cal-panneau .cal-fermee, .cal-panneau .cal-aucune { background: rgba(255, 255, 255, .16); color: rgba(255, 255, 255, .88); }
        .cal-panneau .cal-jauge { background: rgba(255, 255, 255, .16); }
        .cal-panneau .cal-jauge i { background: #9BE7A2; }

        /* Sous le formulaire (téléphone) */
        .cal-clair { background: var(--surface-2, #F6F8FB); border: 1px solid var(--line); border-radius: 0; padding: 14px 16px; color: var(--t1); }
        .cal-clair .cal-tete strong { color: var(--brand); }
        .cal-clair .cal-tete span, .cal-clair .cal-dates, .cal-clair .cal-note { color: var(--t2); }
        .cal-clair .cal-ligne + .cal-ligne { border-top: 1px solid var(--line); }
        .cal-clair .cal-onglet { color: var(--t2); border-color: var(--line-mid, #D4DBE6); }
        .cal-clair .cal-onglet[aria-selected="true"] { background: var(--brand); color: #fff; border-color: var(--brand); }
        .cal-clair .cal-ouverte { background: #D62D3A; color: #fff; }
        .cal-clair .cal-bientot { background: #FFF2DC; color: #8A4F00; }
        .cal-clair .cal-fermee, .cal-clair .cal-aucune { background: #EDEFF3; color: #5D6679; }
        .cal-clair .cal-jauge { background: #E6F4EC; }
        .cal-clair .cal-jauge i { background: #1E8A47; }
    </style>
@endsection

@section('content')
    <div class="card auth-card">
        <div class="row g-0">

            {{-- Panneau marque --}}
            <div class="col-md-6 auth-aside d-none d-md-flex flex-column">
                <h1 style="font-family:var(--font-head);font-size:24px;font-weight:800;letter-spacing:-.02em;position:relative;z-index:1;">
                    Portail de Dématérialisation
                </h1>
                <p style="font-size:14px;color:rgba(255,255,255,.88);margin-top:6px;position:relative;z-index:1;">
                    Déposez vos dossiers et suivez vos demandes à l'Université de Kara, en ligne.
                </p>
                <div style="margin-top:22px;">
                    @if ($calendrier['grades'])
                        @include('auth._calendrier', ['cal' => $calendrier, 'variante' => 'panneau'])
                    @else
                        <div class="auth-feat"><i class="fas fa-folder-open"></i> Déposez vos dossiers sans vous déplacer</div>
                        <div class="auth-feat"><i class="fas fa-file-shield"></i> Documents officiels vérifiables</div>
                        <div class="auth-feat"><i class="fas fa-clock-rotate-left"></i> Suivi en temps réel de vos demandes</div>
                    @endif
                </div>
                <div style="margin-top:auto;padding-top:26px;font-size:11.5px;color:rgba(255,255,255,.72);position:relative;z-index:1;">
                    © {{ date('Y') }} Université de Kara
                </div>
            </div>

            {{-- Formulaire --}}
            <div class="col-md-6 auth-form">
                <img src="{{ asset('assets/uk/logo-sigle-bg.png') }}" alt="Université de Kara" class="auth-form-logo">
                <h2 style="font-family:var(--font-head);font-size:22px;font-weight:700;color:var(--t1);">Bienvenue</h2>
                <p style="font-size:13.5px;color:var(--t2);margin-top:2px;margin-bottom:24px;">Connectez-vous à votre espace.</p>

                <form method="POST" action="{{ route('login.post') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label" for="idLogin"><i class="fas fa-id-card"></i> Identifiant</label>
                        <input type="text" class="form-control @error('numero_identifiant') is-invalid @enderror"
                            name="numero_identifiant" id="idLogin" value="{{ old('numero_identifiant') }}" autofocus required>
                        @error('numero_identifiant')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="pwdLogin"><i class="fas fa-key"></i> Mot de passe</label>
                        <div class="input-group">
                            <input type="password" class="form-control @error('password') is-invalid @enderror" id="pwdLogin" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePwd('pwdLogin',this)"><i class="fas fa-eye"></i></button>
                        </div>
                        @error('password')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                    </div>

                    <button type="submit" class="btn btn-primary w-100" style="height:46px;font-size:15px;" data-loading-text="Connexion…">
                        <i class="fas fa-right-to-bracket"></i> Se connecter
                    </button>
                </form>

                @if (app(\App\Services\AccesParCode::class)->actif())
                    {{-- Mode code actif : les usagers n'ont plus de mot de passe,
                         on les oriente avant qu'ils ne cherchent le leur. --}}
                    <div class="alert alert-info mt-3 mb-0" style="font-size:13px;">
                        <strong><i class="fas fa-key"></i> Étudiant ou candidat ?</strong>
                        <div class="mt-1">Vous n'avez pas de mot de passe : accédez à votre espace
                            en vérifiant simplement votre identité.</div>
                        <a href="{{ route('acces.identite') }}" class="btn btn-primary btn-sm w-100 mt-2">
                            <i class="fas fa-arrow-right"></i> Accéder à mon espace
                        </a>
                    </div>
                @endif

                <hr style="margin:22px 0;">
                <p class="text-center mb-0" style="font-size:13.5px;color:var(--t2);">
                    Pas encore de compte ?
                    <a href="{{ route('register') }}" style="color:var(--brand);font-weight:600;text-decoration:none;"><i class="fas fa-user-plus"></i> S'inscrire</a>
                </p>

                <div class="d-flex gap-2 mt-3">
                    <a href="{{ route('candidature.create') }}" class="btn btn-outline-primary flex-grow-1">
                        <i class="fas fa-file-signature"></i> Candidature en ligne
                    </a>
                    <a href="{{ route('candidature.suivi') }}" class="btn btn-outline-success flex-grow-1"
                        title="Suivre l'état d'une candidature déjà soumise">
                        <i class="fas fa-magnifying-glass-chart"></i> Suivre mon dossier
                    </a>
                </div>

                {{-- Sur téléphone, le panneau coloré est masqué : les dates
                     importantes viennent sous le formulaire. --}}
                @if ($calendrier['grades'])
                    <div class="d-md-none mt-4">
                        @include('auth._calendrier', ['cal' => $calendrier, 'variante' => 'clair'])
                    </div>
                @endif

                {{-- Identifiants de démonstration : JAMAIS en production.
                     Affichés sur une page publique, ils donnent le compte
                     super-administrateur à quiconque lit l'écran. --}}
                @unless (app()->environment('production'))
                    <div class="alert alert-warning mt-4 mb-0" style="font-size:12px;">
                        <strong><i class="fas fa-flask"></i> Environnement de démonstration</strong>
                        <div class="mt-1">Administrateur : <code>ADMIN001</code> / <code>admin123456</code></div>
                        <div class="mt-1" style="color:var(--t2);">Ce bloc disparaît automatiquement en production.</div>
                    </div>
                @endunless

                <div class="alert alert-info mt-4 mb-0" style="font-size:12px;">
                    <div style="color:var(--t2);">Les étudiants créent leur compte via « S'inscrire ».</div>
                </div>
            </div>

        </div>
    </div>
@endsection

@section('js')
    <script>
        /* Onglets de grade : le choix vaut pour les deux calendriers
           (panneau et téléphone) et reste mémorisé d'une visite à l'autre. */
        (function () {
            const montrer = grade => {
                let trouve = false;
                document.querySelectorAll('[data-calendrier]').forEach(cal => {
                    const onglet = cal.querySelector('.cal-onglet[data-grade="' + grade + '"]');
                    if (!onglet) return;
                    trouve = true;
                    cal.querySelectorAll('.cal-onglet').forEach(o => o.setAttribute('aria-selected', String(o === onglet)));
                    cal.querySelectorAll('.cal-liste').forEach(p => { p.hidden = p.dataset.grade !== grade; });
                });
                if (trouve) { try { localStorage.setItem('accueilGrade', grade); } catch (e) {} }
            };
            document.querySelectorAll('.cal-onglet').forEach(o => o.addEventListener('click', () => montrer(o.dataset.grade)));
            try { const g = localStorage.getItem('accueilGrade'); if (g) montrer(g); } catch (e) {}
        })();

        function togglePwd(id, btn) {
            const i = document.getElementById(id), ic = btn.querySelector('i');
            i.type = i.type === 'password' ? 'text' : 'password';
            ic.classList.toggle('fa-eye'); ic.classList.toggle('fa-eye-slash');
        }
    </script>
@endsection
