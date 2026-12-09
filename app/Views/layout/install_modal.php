<?php
/**
 * Istruzioni per installare l'app, quando il browser non offre il prompt
 * (incognito, Safari, Firefox).
 *
 * Erano un fumetto agganciato al pulsante dell'utente: testo lungo in poco
 * spazio, chiuso da qualunque clic altrove, e per chi usa la tastiera o un
 * lettore di schermo non si capiva dove fosse comparso. Una modale ha un
 * titolo, prende il focus e si chiude con Esc o «Chiudi». Il testo lo sceglie
 * lo script di layout/pwa_head.php secondo il browser.
 */
?>
<div class="modal fade" id="ip-install-modal" tabindex="-1"
     aria-labelledby="ip-install-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ip-install-modal-title"><?= esc(trans('pwa_install_title', '', 'Installa Invoice+ come app')) ?></h5>
            </div>
            <div class="modal-body">
                <p class="mb-0" id="ip-install-modal-body"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= esc(trans('close', '', 'Chiudi')) ?></button>
            </div>
        </div>
    </div>
</div>
