{{-- Signe de contrôle, dossier pas encore décidé :
     vert « Contrôlé » = toutes les pièces correctes ;
     orange « Contrôle partiel n/N » = contrôlé, mais des pièces à revoir. --}}
@if ($req->aUnControle())
    @php
        $quand = $req->verifie_at->format('d/m/Y à H:i') . ($req->verificateur ? ' par ' . $req->verificateur->staff_name : '');
        ['corrects' => $nbOk, 'total' => $nbTot] = $req->bilanControle();
    @endphp
    @if ($req->estControle())
        <span class="badge mt-1 d-inline-block"
            style="background:#E6F4EC;color:#1E6B3A;border:1px solid #9FD3B0;"
            title="Toutes les pièces contrôlées correctes le {{ $quand }}">
            <i class="fas fa-clipboard-check"></i> Contrôlé
        </span>
    @else
        <span class="badge mt-1 d-inline-block"
            style="background:#FFF4E0;color:#8A4B00;border:1px solid #F5C77E;"
            title="Contrôle enregistré le {{ $quand }} — à revoir : {{ implode(', ', $req->piecesARevoir()) }}">
            <i class="fas fa-clipboard-list"></i> Contrôle partiel {{ $nbOk }}/{{ $nbTot }}
        </span>
    @endif
@endif
