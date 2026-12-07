<p><?= esc(trans('portal_invite_greeting', '', 'Buongiorno')) ?> <?= esc($nome) ?>,</p>
<p><?= esc(sprintf(
    trans('portal_invite_intro', '', '%s ti ha dato accesso al portale clienti: lì trovi le fatture, i preventivi e i pagamenti che ti riguardano, e puoi scaricare i PDF.'),
    $azienda
)) ?></p>
<p><?= esc(trans('portal_invite_action', '', 'Per entrare scegli una password da questo link:')) ?></p>
<p><a href="<?= esc($link, 'attr') ?>"><?= esc($link) ?></a></p>
<p><?= esc(sprintf(trans('portal_invite_expires', '', 'Il link vale fino al %s. Se scade, chiedi un nuovo invito.'), $scade)) ?></p>
