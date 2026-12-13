<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php
$this->setVar('pageTitle', trans('companies', '', 'Aziende'));
$actions = '<a class="btn btn-sm btn-primary" href="' . site_url('companies/form') . '"><i class="fa fa-solid fa-plus" aria-hidden="true"></i> ' . trans('new_company', '', 'Nuova azienda') . '</a>';
$active = active_company_id();
$companyForms = \App\Services\FinanceService::companyForms();
$deleteModals = [];
?>
<?= $this->include('layout/headerbar', ['title' => trans('companies', '', 'Aziende'), 'actions' => $actions]) ?>

<div id="content">
    <?php /* Una scheda per azienda invece di una riga di tabella: le aziende
             sono due o tre e si scelgono guardando i dati fiscali, che in una
             tabella a quattro colonne finivano su una riga sola. Le azioni
             stanno nel piè della scheda, quindi restano raggiungibili anche
             sul telefono, dove prima la colonna «Opzioni» spariva e da lì non
             si poteva più né cambiare azienda né modificarla. */ ?>
    <p class="ip-companies-count"><?= esc(sprintf(trans('companies_count', '', '%d aziende'), count($companies))) ?></p>

    <div class="ip-companies">
        <?php foreach ($companies as $c): ?>
            <?php
            $isActive = (int) $c['company_id'] === $active;
            $isDefault = db_bool($c['company_is_default']);
            $isEnabled = db_bool($c['company_is_active']);
            $formLabel = $companyForms[$c['company_form']]['label'] ?? ($c['company_form'] ?: '');
            $sede = trim(implode(' ', array_filter([
                (string) ($c['company_city'] ?? ''),
                trim((string) ($c['company_state'] ?? '') . ' ' . (string) ($c['company_zip'] ?? '')),
            ])));
            ?>
            <article class="card ip-company<?= $isActive ? ' is-active' : '' ?>">
                <div class="card-header ip-company__head">
                    <div class="ip-company__id">
                        <h2 class="ip-company__name"><?= esc($c['company_name']) ?></h2>
                        <?php if ($formLabel): ?>
                            <p class="ip-company__regime"><?= esc($formLabel) ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($isActive || $isDefault || !$isEnabled): ?>
                        <div class="ip-company__badges">
                            <?php if ($isActive): ?>
                                <span class="badge ip-status text-bg-success"><?= trans('active_company', '', 'In uso') ?></span>
                            <?php endif; ?>
                            <?php if ($isDefault): ?>
                                <span class="badge ip-status text-bg-info"><?= trans('company_default', '', 'Predefinita') ?></span>
                            <?php endif; ?>
                            <?php if (!$isEnabled): ?>
                                <span class="badge ip-status text-bg-warning"><?= trans('suspended', '', 'Sospesa') ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card-body ip-company__body">
                    <dl class="ip-company__data">
                        <dt><?= trans('vat_id', '', 'Partita IVA') ?></dt>
                        <dd class="ip-num"><?= esc($c['company_vat_id'] ?: '—') ?></dd>
                        <?php if (!empty($c['company_tax_code']) && $c['company_tax_code'] !== $c['company_vat_id']): ?>
                            <dt><?= trans('tax_code', '', 'Codice fiscale') ?></dt>
                            <dd class="ip-num"><?= esc($c['company_tax_code']) ?></dd>
                        <?php endif; ?>
                        <?php if ($sede !== ''): ?>
                            <dt><?= trans('address', '', 'Indirizzo') ?></dt>
                            <dd><?= esc($sede) ?></dd>
                        <?php endif; ?>
                        <?php if (!empty($c['company_email'])): ?>
                            <dt><?= trans('email', '', 'Email') ?></dt>
                            <dd class="ip-company__email"><?= esc($c['company_email']) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>

                <div class="card-footer ip-company__actions">
                    <?php if (!$isActive): ?>
                        <form method="POST" action="<?= site_url('companies/switch') ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="company_id" value="<?= (int) $c['company_id'] ?>">
                            <input type="hidden" name="back" value="<?= esc(current_url(true), 'attr') ?>">
                            <button type="submit" class="btn btn-sm btn-secondary">
                                <i class="fa fa-solid fa-right-left" aria-hidden="true"></i> <?= trans('switch_to', '', 'Passa a questa') ?>
                            </button>
                        </form>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-secondary" href="<?= site_url('companies/form/' . (int) $c['company_id']) ?>">
                        <i class="fa fa-regular fa-edit" aria-hidden="true"></i> <?= trans('edit', '', 'Modifica') ?>
                    </a>
                    <?php if (!$isActive): ?>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-secondary ip-icon-menu tip" type="button"
                                    data-bs-toggle="dropdown" aria-expanded="false"
                                    title="<?= esc(trans('more_actions', '', 'Altre azioni'), 'attr') ?>"
                                    aria-label="<?= esc(trans('more_actions', '', 'Altre azioni'), 'attr') ?>">
                                <i class="fa fa-solid fa-ellipsis-h" aria-hidden="true"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li>
                                    <form method="POST" action="<?= site_url('companies/toggle/' . (int) $c['company_id']) ?>">
                                        <?= csrf_field() ?>
                                        <button type="submit" class="dropdown-item dropdown-button <?= $isEnabled ? 'text-warning' : 'text-success' ?>">
                                            <i class="fa <?= $isEnabled ? 'fa-solid fa-pause' : 'fa-solid fa-play' ?>" aria-hidden="true"></i>
                                            <?= $isEnabled ? trans('suspend', '', 'Sospendi') : trans('activate', '', 'Attiva') ?>
                                        </button>
                                    </form>
                                </li>
                                <?php if (!$isDefault): ?>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button type="button" class="dropdown-item text-danger"
                                                data-bs-toggle="modal" data-bs-target="#deleteCompany<?= (int) $c['company_id'] ?>">
                                            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                                        </button>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                        <?php if (!$isDefault): $deleteModals[] = $c; endif; ?>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php foreach ($deleteModals as $c): ?>
    <div class="modal fade" id="deleteCompany<?= (int) $c['company_id'] ?>" tabindex="-1"
         aria-labelledby="deleteCompanyLabel<?= (int) $c['company_id'] ?>" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteCompanyLabel<?= (int) $c['company_id'] ?>">
                        <?= trans('confirm_delete', '', 'Conferma eliminazione') ?>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" data-bs-toggle="tooltip" title="<?= esc(trans('close', '', 'Chiudi'), 'attr') ?>" aria-label="<?= esc(trans('close', '', 'Chiudi'), 'attr') ?>"></button>
                </div>
                <div class="modal-body">
                    <?= trans('confirm_delete_company', '', 'Vuoi davvero eliminare questa azienda? L\'operazione è irreversibile. Viene rifiutata se l\'azienda ha ancora clienti, documenti o impostazioni collegate: in quel caso disattivala.') ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= trans('cancel', '', 'Annulla') ?></button>
                    <form method="POST" action="<?= site_url('companies/delete/' . (int) $c['company_id']) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-danger">
                            <i class="fa fa-solid fa-trash-can" aria-hidden="true"></i> <?= trans('delete', '', 'Elimina') ?>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>
<?= $this->endSection() ?>
