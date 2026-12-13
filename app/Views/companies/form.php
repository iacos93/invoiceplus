<?= $this->extend('layout/base') ?>
<?= $this->section('content') ?>
<?php $this->setVar('pageTitle', trans('company', '', 'Azienda')); ?>

<form method="post" action="<?= site_url('companies/form/' . ($company_id ?? '')) ?>" class="ip-doc-form" enctype="multipart/form-data"
      data-dirty-guard
      data-leave-title="<?= esc(trans('unsaved_changes_title', '', 'Uscire senza salvare?'), 'attr') ?>"
      data-leave-body="<?= esc(trans('unsaved_changes_body_company', '', 'Le modifiche alla scheda azienda andranno perse.'), 'attr') ?>"
      data-leave-ok="<?= esc(trans('leave_without_saving', '', 'Esci senza salvare'), 'attr') ?>"
      data-leave-cancel="<?= esc(trans('keep_editing', '', 'Continua a modificare'), 'attr') ?>">
    <?= csrf_field() ?>
    <?= $this->include('layout/headerbar', ['title' => trans('company', '', 'Azienda'), 'actions' => header_actions()]) ?>

    <div id="content">
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">1</span>
                <h2 class="ip-doc-section__title"><?= trans('fiscal_identity', '', 'Identità fiscale') ?></h2>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid ip-doc-grid--three">
                    <?php
                    $fields = [
                        'company_name'      => trans('company_name', '', 'Ragione sociale'),
                        'company_vat_id'    => trans('vat_id', '', 'P. IVA'),
                        'company_tax_code'  => trans('tax_code', '', 'Codice fiscale'),
                        // Il codice destinatario con cui l'azienda riceve le
                        // fatture elettroniche: prima si poteva scrivere solo
                        // per i clienti, e il proprio si finiva per cercarlo
                        // ogni volta nel cassetto fiscale.
                        'company_sdi_code'  => trans('sdi_code', '', 'Codice destinatario SdI'),
                        // La via prende due colonne (sotto, .ip-doc-field--wide)
                        // e CAP, città e provincia tornano nell'ordine in cui si
                        // legge un indirizzo: prima il CAP stava dopo la
                        // provincia e la via spezzava la riga a metà.
                        'company_address_1' => trans('address', '', 'Indirizzo'),
                        'company_zip'       => trans('zip', '', 'CAP'),
                        'company_city'      => trans('city', '', 'Città'),
                        'company_state'     => trans('state', '', 'Provincia'),
                        'company_country'   => trans('country', '', 'Paese'),
                        'company_phone'     => trans('phone', '', 'Telefono'),
                        'company_email'     => trans('email', '', 'Email'),
                    ];
                    ?>
                    <?php foreach ($fields as $name => $label): ?>
                        <div class="ip-doc-field<?= $name === 'company_address_1' ? ' ip-doc-field--wide' : '' ?>">
                            <label class="ip-doc-label" for="<?= $name ?>"><?= esc($label) ?></label>
                            <?php if ($name === 'company_country'): ?>
                                <?php $selected_country = $model->formValue('company_country') ?: get_setting('default_country'); ?>
                                <select name="company_country" id="company_country" class="form-control simple-select"
                                        data-placeholder="<?= esc(trans('country', '', 'Paese'), 'attr') ?>" data-allow-clear>
                                    <option value=""><?= trans('none', '', 'Nessuno') ?></option>
                                    <?php foreach ($countries as $cldr => $country): ?>
                                        <option value="<?= esc($cldr) ?>" <?= check_select($selected_country, $cldr) ?>>
                                            <?= esc($country) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                            <input type="text" name="<?= $name ?>" id="<?= $name ?>" class="form-control"
                                   value="<?= esc(old($name, $model->formValue($name))) ?>">
                            <?php endif; ?>
                            <?php if (!empty($errors[$name])): ?>
                                <span class="ip-field-error"><?= esc($errors[$name]) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php /* Le caselle che riguardano l'azienda intera (predefinita,
                         attiva, configurazione iniziale) stavano in fondo alla
                         sezione «Regime e imposte», sotto la tabella delle voci
                         contributive: senza un titolo e senza un distacco
                         sembravano le ultime due righe di quell'elenco, e
                         parlavano di imposte mentre parlano dello stato del
                         soggetto. Qui chiudono l'identità, che è la sezione di
                         cui sono pertinenti. */ ?>
                <div class="ip-company-flags">
                    <div class="form-check">
                        <input type="hidden" name="company_is_default" value="0">
                        <input type="checkbox" class="form-check-input" name="company_is_default" id="company_is_default" value="1"
                               <?= db_bool($model->formValue('company_is_default')) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="company_is_default"><?= trans('is_default_company', '', 'Azienda predefinita all\'accesso') ?></label>
                    </div>
                    <div class="form-check">
                        <input type="hidden" name="company_is_active" value="0">
                        <input type="checkbox" class="form-check-input" name="company_is_active" id="company_is_active" value="1"
                               <?= ($company_id === null || db_bool($model->formValue('company_is_active'))) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="company_is_active"><?= trans('is_active_company', '', 'Attiva (selezionabile)') ?></label>
                    </div>

                    <?php if ($company_id === null): ?>
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" name="copy_setup" id="copy_setup" value="1" checked>
                            <label class="form-check-label" for="copy_setup">
                                <?= trans('copy_setup', '', 'Crea la configurazione iniziale (serie fatture, serie bozze, categorie di spesa)') ?>
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">2</span>
                <h2 class="ip-doc-section__title"><?= trans('tax_settings', '', 'Regime e imposte') ?></h2>
                <span class="ip-doc-section__hint"><?= trans('used_by_finance', '', 'Usati dal report Utile e imposte') ?></span>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <?php
                    // Il regime cambia il resto della sezione: una select
                    // nasconderebbe dietro un clic proprio le differenze che
                    // servono per scegliere, e ogni opzione porta con sé una
                    // riga di spiegazione. Stesso schema della tipologia
                    // cliente (.ip-type-choice).
                    $companyForm = $model->formValue('company_form');
                    // Vuoto = quello che il report usa come ripiego
                    // (FinanceReport::forYear): la scheda non deve mostrarne
                    // uno diverso da quello con cui la stima viene calcolata.
                    $companyForm = in_array($companyForm, ['forfettario', 'semplificato', 'societa_capitali'], true)
                        ? $companyForm
                        : 'semplificato';

                    $companyForms = [
                        'forfettario' => [
                            'fa-solid fa-seedling',
                            trans('form_forfettario', '', 'Ditta individuale — forfettario'),
                            trans('regime_note_forfettario', '', 'Imposta sostitutiva su una quota forfettaria dei ricavi. I costi effettivi non si deducono.'),
                        ],
                        'semplificato' => [
                            'fa-solid fa-user-tie',
                            trans('form_semplificato', '', 'Ditta individuale o professionista — ordinario'),
                            trans('regime_note_semplificato', '', 'IRPEF a scaglioni sull\'utile, più addizionali e contributi previdenziali.'),
                        ],
                        'societa_capitali' => [
                            'fa-solid fa-building',
                            trans('form_societa', '', 'Società di capitali (SRL, SPA)'),
                            trans('regime_note_societa', '', 'IRES sull\'utile e IRAP sul valore della produzione: gli altri campi qui sotto non si applicano.'),
                        ],
                    ];
                    ?>
                    <div class="ip-doc-field ip-doc-field--full">
                        <span class="ip-doc-label" id="ip-company-form-label"><?= trans('company_form', '', 'Forma aziendale') ?></span>
                        <div class="ip-type-choice" id="ip-company-form"
                             role="radiogroup" aria-labelledby="ip-company-form-label">
                            <?php foreach ($companyForms as $key => [$icon, $label, $hint]): ?>
                                <label class="ip-type-choice__option <?= $companyForm === $key ? 'is-active' : '' ?>">
                                    <input type="radio" name="company_form" value="<?= $key ?>"
                                        data-regime-auto="<?= esc(\App\Libraries\RegimeFiscale::automaticForForm($key), 'attr') ?>"
                                        <?= $companyForm === $key ? 'checked' : '' ?>>
                                    <i class="fa <?= $icon ?>" aria-hidden="true"></i>
                                    <span class="ip-type-choice__label"><?= esc($label) ?></span>
                                    <span class="ip-type-choice__hint"><?= esc($hint) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php /* I due campi che finiscono nell'XML stanno sotto
                             un'intestazione propria, e fuori dal gruppo delle
                             forme aziendali: erano annidati lì dentro, dove il
                             radiogroup li leggeva come sue opzioni (e li
                             impilava con la griglia delle tre scelte). */ ?>
                    <div class="ip-doc-subgroup">
                        <?= trans('electronic_invoice', '', 'Fattura elettronica') ?>
                    </div>

                    <?php /* I due codici stanno sulla stessa riga (sotto,
                             .ip-doc-codes): il regime ha largo bisogno di
                             spazio per non troncare le voci lunghe, il codice
                             esercente è corto. Prima ognuno prendeva una riga
                             intera e il codice lasciava vuoti i due terzi del
                             riquadro. */ ?>
                    <div class="ip-doc-field--full ip-doc-codes">
                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="company_regime_fiscale">
                                <?= trans('regime_fiscale', '', 'Regime fiscale in fattura elettronica') ?>
                            </label>
                            <?php
                            // Il regime segue la forma: RF19 vale solo per il
                            // forfettario; l'ordinario e le società hanno RF01
                            // e i regimi speciali IVA. Un codice rimasto da una
                            // forma precedente non si mostra selezionato,
                            // altrimenti sembrerebbe che uscirà nel file
                            // (resolve() lo scarta comunque). «auto» e non
                            // vuoto: con il valore vuoto IPSelect legge la voce
                            // come segnaposto e non la lascia più scegliere,
                            // quindi non si potrebbe tornare all'automatico
                            // dopo aver scelto un codice.
                            $regimeScelto = strtoupper(trim((string) old('company_regime_fiscale', $model->formValue('company_regime_fiscale'))));
                            if ($regimeScelto === '' || ! \App\Libraries\RegimeFiscale::fitsForm($regimeScelto, $companyForm)) {
                                $regimeScelto = 'auto';
                            }

                            // Senza una forma scelta la tendina mostra il
                            // ripiego dell'ordinario, lo stesso che usano il
                            // calcolo e l'automatico: non resta vuota.
                            $formeAmmesse = \App\Libraries\RegimeFiscale::forForm($companyForm);

                            // La voce dell'automatico dice il codice che uscirà
                            // davvero: «RF01» su una società, «RF19» sul
                            // forfettario. Il modello resta in data-auto-label
                            // per il cambio di forma lato script.
                            $autoLabel = trans('regime_fiscale_auto', '', 'Automatico (%s)');
                            $autoCode  = \App\Libraries\RegimeFiscale::automaticForForm($companyForm);
                            ?>
                            <select name="company_regime_fiscale" id="company_regime_fiscale" class="form-control simple-select"
                                    data-minimum-results-for-search="Infinity"
                                    data-auto-label="<?= esc($autoLabel, 'attr') ?>">
                                <option value="auto"<?= $regimeScelto === 'auto' ? ' selected' : '' ?>>
                                    <?= esc(sprintf($autoLabel, $autoCode)) ?>
                                </option>
                                <?php foreach (\App\Libraries\RegimeFiscale::all() as $codice => $descrizione): ?>
                                    <?php
                                    $forme = \App\Libraries\RegimeFiscale::formsFor($codice);

                                    // Un codice che nessuna forma ammette non è
                                    // una scelta da nascondere: RF02, RF16 e
                                    // RF21 non entrano proprio nell'elenco.
                                    if ($forme === []) {
                                        continue;
                                    }
                                    ?>
                                    <option value="<?= esc($codice, 'attr') ?>"
                                            data-forms="<?= esc(implode(',', $forme), 'attr') ?>"
                                            <?= isset($formeAmmesse[$codice]) ? '' : 'hidden' ?>
                                            <?= $regimeScelto === $codice ? 'selected' : '' ?>>
                                        <?= esc($codice . ' — ' . $descrizione) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="ip-number-help">
                                <?= esc(trans('regime_fiscale_help', '', 'Il codice che esce in <RegimeFiscale>, secondo le specifiche tecniche 1.10 dell\'Agenzia. Il forfettario ha il solo RF19, che non convive con i regimi speciali IVA. L\'ordinario e le società hanno RF01 e i regimi speciali (RF04–RF15, RF17, RF18, RF20), che dipendono dall\'attività. RF02, RF16 e RF21 non compaiono: i contribuenti minimi non sono più accessibili, l\'IVA per cassa della P.A. è una regola delle fatture alla pubblica amministrazione e il forfetario di APS e ODV è ammesso dall\'11 gennaio 2027.')) ?>
                            </p>
                            <?php if (!empty($errors['company_regime_fiscale'])): ?>
                                <span class="ip-field-error"><?= esc($errors['company_regime_fiscale']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="company_carta_docente_code">
                                <?= trans('carta_docente_code', '', 'Codice esercente Carta del Docente') ?>
                            </label>
                            <input type="text" name="company_carta_docente_code" id="company_carta_docente_code"
                                   class="form-control ip-input-short"
                                   value="<?= esc(old('company_carta_docente_code', $model->formValue('company_carta_docente_code'))) ?>">
                            <p class="ip-number-help">
                                <?= trans('carta_docente_code_help', '', 'Codice (case-sensitive) assegnato dalla piattaforma Carta del Docente all\'iscrizione: l\'app lo inserisce nelle fatture elettroniche dei buoni come riferimento amministrazione.') ?>
                            </p>
                            <?php if (!empty($errors['company_carta_docente_code'])): ?>
                                <span class="ip-field-error"><?= esc($errors['company_carta_docente_code']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="ip-doc-subgroup" data-regime-heading="forfettario">
                        <?= trans('regime_group_forfettario', '', 'Solo forfettario') ?>
                    </div>
                    <div class="ip-doc-field ip-regime-field" data-forms="forfettario">
                        <label class="ip-doc-label" for="company_coefficient"><?= trans('coefficient', '', 'Coefficiente di redditività') ?></label>
                        <div class="ip-input-suffix">
                            <input type="number" step="1" min="0" max="100" name="company_coefficient" id="company_coefficient"
                                   class="form-control" value="<?= esc($model->formValue('company_coefficient') ?: 78) ?>">
                            <span class="ip-input-suffix__mark">%</span>
                        </div>
                        <p class="ip-number-help"><?= trans('coefficient_help', '', 'Dipende dal codice ATECO: lo trovi nella tabella dei coefficienti del regime forfettario.') ?></p>
                    </div>
                    <div class="ip-doc-field ip-regime-field" data-forms="forfettario">
                        <label class="ip-doc-label" for="company_forfettario_startup"><?= trans('forfettario_startup', '', 'Forfettario agevolato') ?></label>
                        <?php // db_bool e non (int): su PostgreSQL il flag arriva come
                              // stringa "t"/"f" e (int) "t" vale 0, quindi il regime
                              // agevolato risultava sempre spento.
                              $startup = db_bool($model->formValue('company_forfettario_startup')) ? 1 : 0; ?>
                        <select name="company_forfettario_startup" id="company_forfettario_startup" class="form-control simple-select">
                            <option value="0" <?= $startup === 0 ? 'selected' : '' ?>>
                                <?= trans('forfettario_ordinary', '', 'No — aliquota ordinaria 15%') ?>
                            </option>
                            <option value="1" <?= $startup === 1 ? 'selected' : '' ?>>
                                <?= trans('forfettario_reduced', '', 'Sì — aliquota startup 5%') ?>
                            </option>
                        </select>
                        <p class="ip-number-help"><?= trans('forfettario_startup_help', '', 'L\'aliquota ridotta vale per i primi cinque anni di attività, se ne ricorrono i requisiti.') ?></p>
                    </div>

                    <div class="ip-doc-subgroup" data-regime-heading="forfettario,semplificato">
                        <?= trans('regime_group_contributi', '', 'Contributi previdenziali') ?>
                        <span class="ip-doc-subgroup__hint"><?= trans('regime_group_contributi_hint', '', 'Non si applicano alle società di capitali') ?></span>
                    </div>
                    <?php /* Prima lo schema, poi le due cifre. Nell'ordine
                             inverso l'aliquota restava sola accanto allo
                             schema e i versamenti finivano sotto, soli, con
                             mezza riga vuota; così invece la scelta sta su una
                             riga intera (la tendina ha voci lunghe e merita la
                             larghezza) e le due cifre — percentuale e importo
                             versato — si affiancano. */ ?>
                    <div class="ip-doc-field ip-regime-field ip-doc-field--full" data-forms="forfettario,semplificato">
                        <label class="ip-doc-label" for="company_inps_scheme"><?= trans('inps_scheme', '', 'Schema contributivo INPS') ?></label>
                        <?php
                        // Vuoto = non ancora scelto. Il calcolo ripiega sulla
                        // gestione separata (FinanceService), ma la scheda non
                        // deve presentare come scelta una riga che nessuno ha
                        // toccato: una ditta individuale che esercita impresa
                        // versa agli artigiani, un professionista senza cassa
                        // alla gestione separata, e dalla forma aziendale —
                        // che unisce i due casi — non si distingue.
                        $scheme = (string) $model->formValue('company_inps_scheme');
                        ?>
                        <select name="company_inps_scheme" id="company_inps_scheme" class="form-control simple-select">
                            <option value="" <?= $scheme === '' ? 'selected' : '' ?>>
                                <?= trans('inps_scheme_none', '', 'Da scegliere — intanto la stima usa la gestione separata') ?>
                            </option>
                            <option value="separata" <?= $scheme === 'separata' ? 'selected' : '' ?>>
                                <?= trans('inps_separata', '', 'Gestione separata — percentuale sul reddito') ?>
                            </option>
                            <option value="artigiani" <?= $scheme === 'artigiani' ? 'selected' : '' ?>>
                                <?= trans('inps_artigiani', '', 'Artigiani e commercianti — fisso + eccedenza') ?>
                            </option>
                        </select>
                        <?php /* Un aiuto per schema: quello unico parlava di
                                 contributo fisso anche con la gestione
                                 separata, che non ce l'ha. Lo script in coda
                                 alla pagina mostra quello della scelta; senza
                                 JavaScript ne resta uno solo, già scelto qui. */ ?>
                        <p class="ip-number-help ip-inps-help" data-scheme="separata" <?= $scheme === 'separata' ? '' : 'hidden' ?>>
                            <?= trans('inps_help_separata', '', 'Aliquota piena sul reddito, senza contributo fisso: è la cassa dei professionisti senza cassa propria, dei collaboratori e degli amministratori.') ?>
                        </p>
                        <p class="ip-number-help ip-inps-help" data-scheme="artigiani" <?= $scheme === 'artigiani' ? '' : 'hidden' ?>>
                            <?= trans('inps_help_artigiani', '', 'Contributo fisso fino al minimale e quota sull\'eccedenza fino al massimale. L\'aliquota del campo «Aliquota contributi» vale sull\'eccedenza; il contributo fisso resta.') ?>
                        </p>
                    </div>
                    <div class="ip-doc-field ip-regime-field" data-forms="forfettario,semplificato">
                        <label class="ip-doc-label" for="company_contributions"><?= trans('contributions', '', 'Aliquota contributi') ?></label>
                        <div class="ip-input-suffix">
                            <input type="number" step="0.01" min="0" name="company_contributions" id="company_contributions"
                                   class="form-control" placeholder="<?= esc(trans('rate_of_year', '', 'aliquota dell\'anno'), 'attr') ?>"
                                   value="<?= esc($model->formValue('company_contributions')) ?>">
                            <span class="ip-input-suffix__mark">%</span>
                        </div>
                        <p class="ip-number-help"><?= trans('contributions_help', '', 'Lascia vuoto per usare l\'aliquota dello schema scelto dai parametri fiscali dell\'anno.') ?></p>
                    </div>

                    <?php /* Un versamento dell'anno, non una percentuale: sta fuori
                             dalle "voci contributive aggiuntive", che si calcolano
                             su una base. Il tetto di 5.164,57 € e il divieto nel
                             forfettario sono leggi (D.Lgs. 252/2005), non
                             impostazioni: il numero sta in FinanceService, qui
                             si spiega soltanto. L'anno in etichetta non è un
                             dettaglio: lo stesso campo mostra un valore diverso
                             per ogni anno, e senza dirlo sembrerebbe che il
                             versato sparisca cambiando periodo. */ ?>
                    <div class="ip-doc-field ip-regime-field" data-forms="forfettario,semplificato">
                        <label class="ip-doc-label" for="company_previdenza_complementare">
                            <?= trans('previdenza_complementare', '', 'Versamenti a previdenza complementare') ?> <?= (int) $previdenza_year ?>
                        </label>
                        <div class="ip-input-suffix">
                            <input type="number" step="0.01" min="0" name="company_previdenza_complementare" id="company_previdenza_complementare"
                                   class="form-control" placeholder="0,00"
                                   value="<?= esc($previdenza ?? '') ?>">
                            <span class="ip-input-suffix__mark">€</span>
                        </div>
                        <p class="ip-number-help"><?= trans('previdenza_complementare_help', '', 'Quanto versato nell\'anno a un fondo pensione. Nel regime ordinario si deduce dal reddito fino a 5.164,57 €; nel forfettario non è deducibile, e la stima non ne tiene conto.') ?></p>
                        <?php if (!empty($errors['company_previdenza_complementare'])): ?>
                            <span class="ip-field-error"><?= esc($errors['company_previdenza_complementare']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php /* Le addizionali dei parametri per anno sono medie
                             nazionali: qui si mette la propria, se la si
                             conosce. Vuoto = usa la media. Si applicano solo
                             all'IRPEF del regime ordinario (FinanceService). */ ?>
                    <div class="ip-doc-subgroup" data-regime-heading="semplificato">
                        <?= trans('regime_group_addizionali', '', 'Solo regime ordinario') ?>
                        <span class="ip-doc-subgroup__hint"><?= trans('regime_group_addizionali_hint', '', 'Addizionali IRPEF') ?></span>
                    </div>
                    <div class="ip-doc-field ip-regime-field" data-forms="semplificato">
                        <label class="ip-doc-label" for="company_add_regionale"><?= trans('add_regionale', '', 'Addizionale regionale') ?></label>
                        <div class="ip-input-suffix">
                            <input type="number" step="0.01" min="0" name="company_add_regionale" id="company_add_regionale"
                                   class="form-control" placeholder="<?= esc(trans('national_average', '', 'media nazionale'), 'attr') ?>"
                                   value="<?= esc($model->formValue('company_add_regionale')) ?>">
                            <span class="ip-input-suffix__mark">%</span>
                        </div>
                    </div>
                    <div class="ip-doc-field ip-regime-field" data-forms="semplificato">
                        <label class="ip-doc-label" for="company_add_comunale"><?= trans('add_comunale', '', 'Addizionale comunale') ?></label>
                        <div class="ip-input-suffix">
                            <input type="number" step="0.01" min="0" name="company_add_comunale" id="company_add_comunale"
                                   class="form-control" placeholder="<?= esc(trans('national_average', '', 'media nazionale'), 'attr') ?>"
                                   value="<?= esc($model->formValue('company_add_comunale')) ?>">
                            <span class="ip-input-suffix__mark">%</span>
                        </div>
                    </div>
                    <?php /* L'aiuto vale per tutte e due e sta sotto la coppia,
                             a tutta riga: appeso alla sola regionale lasciava
                             la comunale senza spiegazione e le due colonne
                             finivano a quote diverse. */ ?>
                    <p class="ip-number-help ip-regime-field ip-doc-field--full" data-forms="semplificato">
                        <?= trans('company_surcharge_help', '', 'Lascia vuoto per usare la media dei parametri fiscali dell\'anno.') ?>
                    </p>

                    <div class="ip-doc-subgroup">
                        <?= trans('regime_group_comune', '', 'Comune a tutti i regimi') ?>
                    </div>
                    <?php
                    // Voci contributive aggiuntive: dal DB arrivano come JSON
                    // (dopo un errore di validazione il controller ne salva la
                    // serializzazione in formValues, quindi qui il formato è
                    // sempre lo stesso).
                    $taxExtras = [];
                    $_extrasRaw = $model->formValue('company_tax_extras');
                    if (is_string($_extrasRaw) && $_extrasRaw !== '') {
                        $_decoded = json_decode($_extrasRaw, true);
                        $taxExtras = is_array($_decoded) ? $_decoded : [];
                    }
                    ?>
                    <div class="ip-doc-field ip-doc-field--full">
                        <span class="ip-doc-label"><?= trans('tax_extras', '', 'Voci contributive aggiuntive') ?></span>
                        <p class="ip-number-help ip-tax-extras-help">
                            <?= trans('tax_extras_help', '', 'Percentuali calcolate su imponibile, utile lordo o ricavi. Se deducibili riducono la base su cui si calcolano imposta sostitutiva e IRPEF.') ?>
                        </p>
                        <div class="ip-tax-extras-card">
                            <div class="ip-tax-extra-row ip-tax-extra-row--head" aria-hidden="true">
                                <span><?= trans('tax_extra_name_col', '', 'Nome') ?></span>
                                <span><?= trans('tax_extra_rate_col', '', 'Aliquota') ?></span>
                                <span><?= trans('tax_extra_base_col', '', 'Base') ?></span>
                                <span><?= trans('tax_extra_deductible_col', '', 'Deducibile') ?></span>
                                <span></span>
                            </div>
                            <?php /* Ogni riga porta il proprio indice nel nome dei campi.
                                      Con i nomi aperti (tax_extra_name[]) le caselle
                                      "Deducibile" non allineano: quelle non spuntate non
                                      vengono inviate, quindi la prima spunta finiva
                                      all'indice 0 e la deducibilità si spostava di riga. */ ?>
                            <div id="tax-extras-rows">
                                <?php foreach (array_values($taxExtras) as $i => $extra): ?>
                                    <div class="ip-tax-extra-row ip-field-row">
                                        <input type="text" name="tax_extra_name[<?= $i ?>]" class="form-control" aria-label="<?= esc(trans('tax_extra_name', '', 'Nome della voce'), 'attr') ?>"
                                               placeholder="<?= esc(trans('tax_extra_name_placeholder', '', 'INAIL, fondo pensione…'), 'attr') ?>"
                                               value="<?= esc($extra['name'] ?? '') ?>">
                                        <div class="ip-input-suffix">
                                            <input type="number" step="0.01" min="0" name="tax_extra_rate[<?= $i ?>]" class="form-control" aria-label="<?= esc(trans('tax_extra_rate', '', 'Aliquota della voce'), 'attr') ?>"
                                                   value="<?= esc($extra['rate'] ?? '') ?>">
                                            <span class="ip-input-suffix__mark">%</span>
                                        </div>
                                        <select name="tax_extra_base[<?= $i ?>]" class="form-control simple-select"
                                                aria-label="<?= esc(trans('tax_extra_base', '', 'Base di calcolo')) ?>">
                                            <?php $_extraBase = $extra['base'] ?? 'taxable'; ?>
                                            <option value="taxable" <?= $_extraBase === 'taxable' ? 'selected' : '' ?>>
                                                <?= trans('tax_extra_base_taxable', '', 'Imponibile') ?>
                                            </option>
                                            <option value="profit" <?= $_extraBase === 'profit' ? 'selected' : '' ?>>
                                                <?= trans('tax_extra_base_profit', '', 'Utile lordo') ?>
                                            </option>
                                            <option value="revenue" <?= $_extraBase === 'revenue' ? 'selected' : '' ?>>
                                                <?= trans('tax_extra_base_revenue', '', 'Ricavi') ?>
                                            </option>
                                        </select>
                                        <label class="form-check ip-tax-extra-check">
                                            <input type="checkbox" class="form-check-input" name="tax_extra_deductible[<?= $i ?>]" value="1"
                                                   <?= !empty($extra['deductible']) ? 'checked' : '' ?>>
                                            <span class="form-check-label"><?= trans('tax_extra_deductible', '', 'Deducibile') ?></span>
                                        </label>
                                        <button type="button" class="btn btn-outline-danger btn-sm tax-extra-remove ip-field-icon"
                                                data-bs-toggle="tooltip" title="<?= esc(trans('tax_extra_remove', '', 'Rimuovi voce'), 'attr') ?>" aria-label="<?= esc(trans('tax_extra_remove', '', 'Rimuovi voce'), 'attr') ?>">
                                            <i class="fa fa-solid fa-times" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" id="tax-extra-add" class="btn btn-sm btn-outline-primary ip-tax-extra-add">
                                <i class="fa fa-solid fa-plus" aria-hidden="true"></i>
                                <?= trans('tax_extra_add', '', 'Aggiungi voce') ?>
                            </button>
                        </div>
                    </div>
                    <template id="tax-extra-row-template">
                        <div class="ip-tax-extra-row ip-field-row">
                            <input type="text" name="tax_extra_name[__i__]" class="form-control" aria-label="<?= esc(trans('tax_extra_name', '', 'Nome della voce'), 'attr') ?>"
                                   placeholder="<?= esc(trans('tax_extra_name_placeholder', '', 'INAIL, fondo pensione…'), 'attr') ?>">
                            <div class="ip-input-suffix">
                                <input type="number" step="0.01" min="0" name="tax_extra_rate[__i__]" class="form-control" aria-label="<?= esc(trans('tax_extra_rate', '', 'Aliquota della voce'), 'attr') ?>">
                                <span class="ip-input-suffix__mark">%</span>
                            </div>
                            <select name="tax_extra_base[__i__]" class="form-control simple-select"
                                            aria-label="<?= esc(trans('tax_extra_base', '', 'Base di calcolo')) ?>">
                                <option value="taxable" selected><?= trans('tax_extra_base_taxable', '', 'Imponibile') ?></option>
                                <option value="profit"><?= trans('tax_extra_base_profit', '', 'Utile lordo') ?></option>
                                <option value="revenue"><?= trans('tax_extra_base_revenue', '', 'Ricavi') ?></option>
                            </select>
                            <label class="form-check ip-tax-extra-check">
                                <input type="checkbox" class="form-check-input" name="tax_extra_deductible[__i__]" value="1">
                                <span class="form-check-label"><?= trans('tax_extra_deductible', '', 'Deducibile') ?></span>
                            </label>
                            <button type="button" class="btn btn-outline-danger btn-sm tax-extra-remove ip-field-icon"
                                    data-bs-toggle="tooltip" title="<?= esc(trans('tax_extra_remove', '', 'Rimuovi voce'), 'attr') ?>" aria-label="<?= esc(trans('tax_extra_remove', '', 'Rimuovi voce'), 'attr') ?>">
                                <i class="fa fa-solid fa-times" aria-hidden="true"></i>
                            </button>
                        </div>
                    </template>
                </div>
            </div>
        </section>

        <?php if (!empty($invoice_groups)): ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step">3</span>
                <h2 class="ip-doc-section__title"><?= trans('numbering', '', 'Numerazione predefinita') ?></h2>
                <span class="ip-doc-section__hint"><?= trans('numbering_company_hint', '', 'Serie proposte ai nuovi documenti di questa azienda') ?></span>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <?php foreach ([
                        'default_invoice_group' => trans('default_invoice_group', '', 'Serie fatture'),
                        'draft_invoice_group'   => trans('draft_invoice_group', '', 'Serie bozze fatture'),
                        'default_quote_group'   => trans('default_quote_group', '', 'Serie preventivi'),
                        'draft_quote_group'     => trans('draft_quote_group', '', 'Serie bozze preventivi'),
                    ] as $name => $label): ?>
                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="<?= $name ?>"><?= esc($label) ?></label>
                            <select name="<?= $name ?>" id="<?= $name ?>" class="form-control simple-select">
                                <option value=""><?= trans('none', '', 'Nessuna') ?></option>
                                <?php foreach ($invoice_groups as $group): ?>
                                    <option value="<?= (int) $group['invoice_group_id'] ?>"
                                        <?= (int) $model->formValue($name) === (int) $group['invoice_group_id'] ? 'selected' : '' ?>>
                                        <?= esc($group['invoice_group_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="ip-number-help">
                    <?= trans('draft_group_help', '', 'Le bozze ricevono subito un numero provvisorio dalla serie bozze (es. T-1), sostituito da quello definitivo quando il documento esce dalla bozza: il progressivo ufficiale non viene consumato in anticipo.') ?>
                </p>
            </div>
        </section>
        <?php endif; ?>

        <?php /* Loghi dei documenti di QUESTA azienda. Stanno qui e non nelle
                 Impostazioni perché sono un dato dell'azienda come la ragione
                 sociale: con due soggetti giuridici un logo globale finiva
                 sulle fatture di entrambi. Se un campo resta vuoto vale il
                 logo delle Impostazioni (vedi document_logo()). */ ?>
        <section class="ip-doc-section">
            <div class="ip-doc-section__head">
                <span class="ip-doc-step"><?= !empty($invoice_groups) ? 4 : 3 ?></span>
                <h2 class="ip-doc-section__title"><?= trans('company_logos', '', 'Logo e piè di pagina dei documenti') ?></h2>
                <span class="ip-doc-section__hint"><?= trans('company_logos_hint', '', 'Stampati su fatture, preventivi e DDT di questa azienda') ?></span>
            </div>
            <div class="ip-doc-section__body">
                <div class="ip-doc-grid">
                    <?php foreach ([
                        'invoice_logo' => [
                            trans('company_logo_header', '', 'Logo esteso (intestazione)'),
                            trans('company_logo_header_help', '', 'La versione completa, con il nome: va in testa al documento. GIF, JPEG, PNG o SVG, consigliato 300x100px.'),
                        ],
                        'invoice_logo_footer' => [
                            trans('company_logo_footer', '', 'Solo logo (piè di pagina)'),
                            trans('company_logo_footer_help', '', 'Il solo segno, senza nome: va in fondo a ogni pagina. Se manca, il piè di pagina resta senza logo.'),
                        ],
                    ] as $name => [$label, $help]): ?>
                        <?php $current = logo_data_uri((string) $model->formValue($name)); ?>
                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="<?= $name ?>"><?= esc($label) ?></label>
                            <?php if ($current !== ''): ?>
                                <div class="ip-company-logo">
                                    <img src="<?= $current ?>" alt="<?= esc($label, 'attr') ?>" class="ip-company-logo__img">
                                    <span class="form-check">
                                        <input type="checkbox" class="form-check-input" name="remove_<?= $name ?>" id="remove_<?= $name ?>" value="1">
                                        <label class="form-check-label" for="remove_<?= $name ?>"><?= trans('remove', '', 'Rimuovi') ?></label>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <input type="file" name="<?= $name ?>" id="<?= $name ?>" class="ip-file-input"
                                   accept="image/gif,image/jpeg,image/png,image/svg+xml"
                                   data-help="<?= esc($help, 'attr') ?>">
                            <?php if (!empty($errors[$name])): ?>
                                <span class="ip-field-error"><?= esc($errors[$name]) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php /* La nota sul ripiego sta sotto i loghi a cui si
                         riferisce, non in fondo alla sezione: la seconda nota
                         («Contatti e diciture…») parla del piè di pagina, e
                         letta di fila sembrava la continuazione della prima. */ ?>
                <p class="ip-number-help ip-doc-note">
                    <?= trans('company_logos_fallback', '', 'Senza un logo proprio questa azienda usa quello caricato in Impostazioni → Fatture, comune a tutte le aziende.') ?>
                </p>
                <?php /* Il testo del piè di pagina sta accanto ai loghi perché
                         è l'altra metà del fondo pagina: contatti e diciture
                         di legge di questa azienda (per una S.r.l. sede,
                         Registro delle imprese, capitale sociale). */ ?>
                <div class="ip-doc-grid mt-3">
                    <?php foreach ([
                        'pdf_invoice_footer' => trans('company_footer_invoices', '', 'Testo a piè di pagina — fatture e DDT'),
                        'pdf_quote_footer'   => trans('company_footer_quotes', '', 'Testo a piè di pagina — preventivi'),
                    ] as $name => $label): ?>
                        <div class="ip-doc-field">
                            <label class="ip-doc-label" for="<?= $name ?>"><?= esc($label) ?></label>
                            <textarea name="<?= $name ?>" id="<?= $name ?>" class="form-control" rows="3" maxlength="5000"><?= esc(old($name, $model->formValue($name))) ?></textarea>
                            <?php if (!empty($errors[$name])): ?>
                                <span class="ip-field-error"><?= esc($errors[$name]) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="ip-number-help ip-doc-note">
                    <?= trans('company_footer_help', '', 'Contatti e diciture di legge dell\'azienda, stampati in fondo a ogni pagina (è ammesso l\'HTML). Lasciato vuoto, vale il testo di Impostazioni.') ?>
                </p>
            </div>
        </section>
    </div>
</form>
<script>
    (function () {
        // Mostra solo i campi del regime scelto. I valori nascosti restano
        // nel DOM e vengono inviati (il calcolo lato server ignora quelli che
        // non c'entrano), ma tenerli a vista farebbe pensare che si applichino
        // tutti insieme.
        var group   = document.getElementById('ip-company-form');
        var fields  = document.querySelectorAll('.ip-regime-field');
        var heads   = document.querySelectorAll('.ip-doc-subgroup[data-regime-heading]');
        var regime  = document.getElementById('company_regime_fiscale');

        if (!group) { return; }

        function currentForm() {
            var checked = group.querySelector('input[name="company_form"]:checked');
            return checked ? checked.value : '';
        }

        function toggle(el, current) {
            var forms = (el.dataset.forms || el.dataset.regimeHeading || '').split(',');
            el.hidden = forms.indexOf(current) === -1;
        }

        function applyRegime() {
            var current = currentForm();

            group.querySelectorAll('.ip-type-choice__option').forEach(function (opt) {
                var input = opt.querySelector('input[type="radio"]');
                opt.classList.toggle('is-active', !!input && input.value === current);
            });

            fields.forEach(function (field) { toggle(field, current); });
            heads.forEach(function (head) { toggle(head, current); });

            // Anche i codici del regime seguono la forma: RF19 sparisce
            // quando si sceglie l'ordinario o la società, e il forfettario
            // lascia il solo RF19. Senza una forma scelta resta l'elenco
            // dell'ordinario già reso dalla pagina. Se il codice scelto non
            // vale più, si torna all'automatico invece di lasciarlo
            // selezionato e non visibile nell'elenco.
            if (!regime) { return; }

            var scelto = regime.options[regime.selectedIndex];

            Array.prototype.forEach.call(regime.options, function (option) {
                // L'automatico non ha data-forms: resta sempre la prima voce.
                if (!option.dataset.forms) { return; }
                option.hidden = current !== '' && option.dataset.forms.split(',').indexOf(current) === -1;
            });

            // La voce dell'automatico dice il codice che uscirà per la forma
            // scelta. Il pannello del selettore copia i testi alla prima
            // apertura, quindi se è già costruito va aggiornato anche lì.
            var checked = group.querySelector('input[name="company_form"]:checked');
            var auto    = regime.querySelector('option[value="auto"]');

            if (checked && auto && checked.dataset.regimeAuto) {
                var label   = (regime.dataset.autoLabel || 'Automatico (%s)').replace('%s', checked.dataset.regimeAuto);
                var wrapEl  = regime.closest('.ip-select');
                var control = wrapEl ? wrapEl.querySelector('.ip-select__control') : null;
                var panel   = control && control.getAttribute('aria-controls')
                    ? document.getElementById(control.getAttribute('aria-controls'))
                    : null;
                var item    = panel ? panel.querySelector('.ip-select-option[data-value="auto"]') : null;

                auto.textContent = label;
                if (item) { item.textContent = label; }

                // Il setter di IPSelect chiama render(): riscrivere lo stesso
                // valore basta a far comparire subito la nuova etichetta.
                if (regime.value === 'auto') { regime.value = 'auto'; }
            }

            if (current !== '' && scelto && scelto.dataset.forms && scelto.dataset.forms.split(',').indexOf(current) === -1) {
                regime.value = 'auto';
            }
        }

        group.addEventListener('change', applyRegime);
        applyRegime();
    })();

    (function () {
        // L'aiuto dello schema INPS dice cose diverse per i due schemi: si
        // mostra quello della scelta, con la scelta vuota nessuno (lo dice
        // l'opzione stessa).
        var select = document.getElementById('company_inps_scheme');

        if (!select) { return; }

        var helps = document.querySelectorAll('.ip-inps-help');

        function applyScheme() {
            helps.forEach(function (help) {
                help.hidden = help.dataset.scheme !== select.value;
            });
        }

        select.addEventListener('change', applyScheme);
        applyScheme();
    })();

    (function () {
        var wrap   = document.getElementById('tax-extras-rows');
        var tpl    = document.getElementById('tax-extra-row-template');
        var addBtn = document.getElementById('tax-extra-add');

        if (!wrap || !tpl || !addBtn) { return; }

        // Indice progressivo delle righe: i nomi dei campi lo portano esplicito
        // perche' le caselle non spuntate non vengono inviate e senza indice
        // la deducibilita' finirebbe sulla riga sbagliata.
        var nextIndex = wrap.querySelectorAll('.ip-tax-extra-row').length;

        function addRow() {
            var row  = tpl.content.cloneNode(true);
            var i    = nextIndex++;

            row.querySelectorAll('[name]').forEach(function (el) {
                el.name = el.name.replace('__i__', i);
            });

            wrap.appendChild(row);

            // Il pulsante di rimozione sta nel <template>: clonato qui, va
            // acceso qui (stessa configurazione di ip-layout.js).
            var removeBtn = row.querySelector('.tax-extra-remove');
            if (removeBtn && window.bootstrap && window.bootstrap.Tooltip
                    && !window.bootstrap.Tooltip.getInstance(removeBtn)) {
                new window.bootstrap.Tooltip(removeBtn, { container: 'body', delay: { show: 300, hide: 0 } });
            }
        }

        addBtn.addEventListener('click', addRow);

        // Delega: funziona anche per le righe aggiunte dopo il load.
        wrap.addEventListener('click', function (e) {
            var btn = e.target.closest('.tax-extra-remove');
            if (btn && btn.closest('.ip-tax-extra-row')) {
                btn.closest('.ip-tax-extra-row').remove();
            }
        });

        // Una riga vuota pronta da compilare: salvata cosi' com'e' viene
        // scartata dalla normalizzazione, quindi e' innocua.
        if (wrap.children.length === 0) {
            addRow();
        }
    })();
</script>
<?= $this->endSection() ?>
