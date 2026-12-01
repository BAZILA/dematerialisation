{{--
    Calendrier des procédures, par grade.
    $cal      : résultat de App\Support\CalendrierProcedures::construire()
    $variante : 'panneau' (sur le fond coloré, grand écran)
                ou 'clair' (sous le formulaire, téléphone)
--}}
@php
    $mois = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    $jour = function (?string $d, bool $annee = false) use ($mois) {
        if (!$d) return '';
        $c = \Carbon\Carbon::parse($d);
        return $c->day . ($c->day === 1 ? 'er' : '') . ' ' . $mois[$c->month - 1] . ($annee ? ' ' . $c->year : '');
    };
    $periode = fn ($l) => $l['debut'] && $l['fin']
        ? 'Du ' . $jour($l['debut']) . ' au ' . $jour($l['fin'], true)
        : ($l['debut'] ? 'À partir du ' . $jour($l['debut'], true)
        : ($l['fin'] ? "Jusqu'au " . $jour($l['fin'], true) : 'Dates non fixées'));
    $etiquette = fn ($l) => match ($l['etat']) {
        'ouverte' => $l['reste'] !== null ? 'Ouverte · ' . $l['reste'] . ' j' : 'Ouverte',
        'bientot' => 'Ouvre dans ' . $l['dans'] . ' j',
        'fermee'  => 'Fermée',
        default   => 'Non programmée',
    };
    $grades = $cal['identiques'] ? array_slice($cal['grades'], 0, 1, true) : $cal['grades'];
    $id = 'cal-' . $variante;
@endphp

@if ($cal['grades'])
    <div class="cal cal-{{ $variante }}" data-calendrier>
        <div class="cal-tete">
            <strong>Calendrier {{ $cal['annee'] }}</strong>
            <span>au {{ $jour(now()->toDateString()) }}</span>
        </div>

        @unless ($cal['identiques'])
            <div class="cal-onglets" role="tablist" aria-label="Grade">
                @foreach ($grades as $code => $g)
                    <button type="button" role="tab" class="cal-onglet" id="{{ $id }}-o-{{ $code }}"
                        aria-controls="{{ $id }}-p-{{ $code }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                        data-grade="{{ $code }}">{{ $g['label'] }}</button>
                @endforeach
            </div>
        @endunless

        @foreach ($grades as $code => $g)
            <div class="cal-liste" role="tabpanel" id="{{ $id }}-p-{{ $code }}" data-grade="{{ $code }}"
                @unless ($cal['identiques']) aria-labelledby="{{ $id }}-o-{{ $code }}" @endunless
                @unless ($loop->first) hidden @endunless>
                @foreach ($g['lignes'] as $l)
                    <div class="cal-ligne">
                        <span class="cal-nom">{{ $l['nom'] }}</span>
                        <span class="cal-etat cal-{{ $l['etat'] }}">{{ $etiquette($l) }}</span>
                        <span class="cal-dates">{{ $periode($l) }}</span>
                        @if ($l['ecoule'] !== null)
                            <span class="cal-jauge" aria-hidden="true"><i style="width: {{ (int) round($l['ecoule'] * 100) }}%"></i></span>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach

        @if ($cal['dates_par_filiere'])
            <p class="cal-note">Certaines filières ont leurs propres dates : elles s'affichent dans votre espace après connexion.</p>
        @endif
    </div>
@endif
