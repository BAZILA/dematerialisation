{{-- Signe « Contrôlé » : pièces constatées correctes, dossier pas encore validé. --}}
@if ($req->estControle())
    <span class="badge mt-1 d-inline-block"
        style="background:#E6F4EC;color:#1E6B3A;border:1px solid #9FD3B0;"
        title="Toutes les pièces contrôlées correctes le {{ $req->verifie_at->format('d/m/Y à H:i') }}{{ $req->verificateur ? ' par ' . $req->verificateur->staff_name : '' }}">
        <i class="fas fa-clipboard-check"></i> Contrôlé
    </span>
@endif
