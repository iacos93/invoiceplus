<?php
// Parametri passati con $this->include(): in CI4 finiscono in renderVars, non
// tra le variabili della view.
$_opt     = (array) ($this->renderVars['options'] ?? []);
$sender   = (array) ($_opt['sender'] ?? []);
$selected = (int) ($_opt['selected'] ?? 0);

// Nome e indirizzo sono dati dell'utente: le parentesi vanno messe come
// caratteri veri prima di esc(). Scriverci &lt;/&gt; farebbe vedere le entità
// nella tendina invece delle parentesi angolari attorno all'indirizzo.
$label = (string) $sender['sender_name']
    . ' <' . (string) $sender['sender_email'] . '>'
    . (!empty($sender['sender_smtp_host']) ? ' — ' . $sender['sender_smtp_host'] : '');
?>
<option value="<?= (int) $sender['sender_id'] ?>" <?= $selected === (int) $sender['sender_id'] ? 'selected' : '' ?>>
    <?= esc($label) ?>
</option>
