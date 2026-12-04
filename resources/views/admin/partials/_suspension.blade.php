{{-- Fenêtre « Suspendre un compte », partagée par l'écran Utilisateurs
     (personnel) et l'écran des identités (étudiants). Un seul formulaire,
     dont l'adresse est posée au clic : jamais imbriqué dans un autre. --}}
<div class="modal fade" id="modalSuspension" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="formSuspension">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title"><i class="fas fa-user-slash"></i> Suspendre le compte</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">Suspendre <strong id="suspNom"></strong> (<code id="suspIdent"></code>) ?</p>
                    <ul class="small mb-3" style="color:var(--t2);">
                        <li>Il ne peut plus se connecter, ni par mot de passe ni par code.</li>
                        <li>S'il est connecté, sa session est coupée à son prochain clic.</li>
                        <li><strong>Rien n'est effacé</strong> : compte, dossiers et pièces restent. Vous pourrez le réactiver.</li>
                    </ul>
                    <label class="form-label small mb-1" for="suspMotif">Motif <small class="text-muted">(facultatif, visible des gestionnaires)</small></label>
                    <input type="text" class="form-control" name="motif" id="suspMotif" maxlength="255"
                        placeholder="Ex. : départ de l'agent, usurpation signalée…">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-warning btn-sm" data-loading-text="Suspension…">
                        <i class="fas fa-user-slash"></i> Suspendre
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    function ukOuvrirSuspension(btn) {
        var f = document.getElementById('formSuspension');
        f.action = btn.dataset.url;
        document.getElementById('suspNom').textContent = btn.dataset.nom || '';
        document.getElementById('suspIdent').textContent = btn.dataset.ident || '';
        document.getElementById('suspMotif').value = '';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('modalSuspension')).show();
    }
</script>
