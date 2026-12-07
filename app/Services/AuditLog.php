<?php

namespace App\Services;

use App\Models\AuditLogModel;

/**
 * Registro delle modifiche: compone le voci e le scrive.
 *
 * La parte che decide cosa registrare (differenze, valori da nascondere,
 * etichette) è statica e pura, così si prova senza database; `record()` è
 * l'unico punto che scrive.
 *
 * Un guasto del registro non deve mai impedire il salvataggio che stava
 * descrivendo: record() non lancia, scrive sul log applicativo e prosegue.
 */
final class AuditLog
{
    public const AZIONI = ['insert', 'update', 'delete'];

    /** Tabelle registrate, con il nome che compare nella pagina. */
    public const ENTITA = [
        'ip_invoices'       => 'Fattura',
        'ip_quotes'         => 'Preventivo',
        'ip_delivery_notes' => 'DDT',
        'ip_payments'       => 'Pagamento',
        'ip_expenses'       => 'Spesa',
        'ip_f24'            => 'F24',
        'ip_clients'        => 'Cliente',
        'ip_suppliers'      => 'Fornitore',
        'ip_products'       => 'Prodotto',
        'ip_tax_rates'      => 'Aliquota IVA',
        'ip_companies'      => 'Azienda',
        'ip_users'          => 'Utente',
        'ip_settings'       => 'Impostazione',
    ];

    /** Colonne che mutano a ogni scrittura senza che l'utente abbia cambiato nulla. */
    private const RUMORE = '/(_date_modified|_date_created|_updated_at|_modified_at|^updated_at$|_last_reminder_sent|_url_key)$/';

    /** Colonne che non si mostrano mai in chiaro: chi legge il registro non deve poterle recuperare. */
    private const SEGRETE = '/(password|passwd|token|secret|_key$|^key$|hash|totp|mfa_|cryptor|iban_pin)/i';

    private const LUNGHEZZA_MAX = 200;

    public const MASCHERA = '••••';

    /**
     * Differenze fra il record prima e dopo, solo per le colonne scritte.
     *
     * @param array<string, mixed> $prima
     * @param array<string, mixed> $scritti colonne passate all'update
     *
     * @return array<string, array{0: ?string, 1: ?string}> colonna => [prima, dopo]
     */
    public static function diff(array $prima, array $scritti): array
    {
        $out = [];

        foreach ($scritti as $colonna => $nuovo) {
            if (preg_match(self::RUMORE, (string) $colonna) === 1) {
                continue;
            }

            $vecchio = array_key_exists($colonna, $prima) ? $prima[$colonna] : null;

            if (self::normalizza($vecchio) === self::normalizza($nuovo)) {
                continue;
            }

            $out[$colonna] = [self::mostra((string) $colonna, $vecchio), self::mostra((string) $colonna, $nuovo)];
        }

        return $out;
    }

    /**
     * Valori di un record appena creato o eliminato, senza i vuoti.
     *
     * @param array<string, mixed> $riga
     *
     * @return array<string, array{0: ?string, 1: ?string}> colonna => [prima, dopo]; per insert prima è null, per delete dopo
     */
    public static function istantanea(array $riga, bool $eliminato): array
    {
        $out = [];

        foreach ($riga as $colonna => $valore) {
            if (preg_match(self::RUMORE, (string) $colonna) === 1 || self::normalizza($valore) === '') {
                continue;
            }

            $m = self::mostra((string) $colonna, $valore);
            $out[$colonna] = $eliminato ? [$m, null] : [null, $m];
        }

        return $out;
    }

    /**
     * Etichetta leggibile del record: numero documento, nome, descrizione.
     *
     * @param array<string, mixed> $riga
     */
    public static function etichetta(string $tabella, array $riga, ?int $id = null): string
    {
        foreach ([
            'invoice_number', 'quote_number', 'delivery_note_number', 'client_name', 'supplier_name',
            'product_name', 'tax_rate_name', 'company_name', 'user_name', 'setting_key',
            'expense_description', 'f24_description',
        ] as $campo) {
            $v = trim((string) ($riga[$campo] ?? ''));

            if ($v !== '') {
                return mb_substr($v, 0, 190);
            }
        }

        return $id !== null ? '#' . $id : '';
    }

    /**
     * Chi sta scrivendo e da dove.
     *
     * @return array{user_id: ?int, user_label: ?string, source: string}
     */
    public static function attore(): array
    {
        $source = 'web';

        try {
            if (is_cli() && (int) (session('user_id') ?? 0) === 0) {
                $source = 'cli';
            } else {
                $path = trim(service('request')->getUri()->getPath(), '/');

                if ($path === 'mcp' || str_starts_with($path, 'mcp/')) {
                    $source = 'mcp';
                } elseif (str_starts_with($path, 'cron/') || str_starts_with($path, 'sdi-')) {
                    $source = 'sistema';
                } elseif ((int) session('user_type') === 2) {
                    $source = 'portale';
                }
            }

            $id = (int) (session('user_id') ?? 0);
            $nome = trim((string) (session('user_name') ?? ''));
            $email = trim((string) (session('user_email') ?? ''));
            $label = $nome !== '' ? $nome : $email;

            return [
                'user_id'    => $id > 0 ? $id : null,
                'user_label' => $label !== '' ? mb_substr($label, 0, 190) : null,
                'source'     => $source,
            ];
        } catch (\Throwable) {
            return ['user_id' => null, 'user_label' => null, 'source' => $source];
        }
    }

    /**
     * Una voce sola per un'importazione in blocco: registrare ogni riga
     * riempirebbe il registro e nasconderebbe le modifiche vere, ma sapere che
     * «ieri sono stati importati 400 clienti» serve a chi cerca da dove vengono.
     */
    public static function recordImport(string $tabella, string $etichetta, int $importati, int $aggiornati): void
    {
        if ($importati + $aggiornati === 0) {
            return;
        }

        self::record('insert', $tabella, null, array_filter([
            'importati'  => $importati > 0 ? [null, (string) $importati] : null,
            'aggiornati' => $aggiornati > 0 ? [null, (string) $aggiornati] : null,
        ]), $etichetta);
    }

    /**
     * Scrive una voce. Non lancia: un registro che si rompe non ferma il lavoro.
     *
     * @param array<string, array{0: ?string, 1: ?string}> $modifiche
     * @param array{user_id: ?int, user_label: ?string, source: string}|null $attore
     */
    public static function record(string $azione, string $tabella, ?int $id, array $modifiche, ?string $etichetta = null, ?int $azienda = null, ?array $attore = null): void
    {
        if (! in_array($azione, self::AZIONI, true) || ! isset(self::ENTITA[$tabella])) {
            return;
        }

        if ($azione === 'update' && $modifiche === []) {
            return;
        }

        try {
            $attore ??= self::attore();

            if ($azienda === null) {
                $azienda = function_exists('active_company_id') && ! is_cli() ? active_company_id() : null;
            }

            (new AuditLogModel())->insert([
                'company_id'   => $azienda !== null && $azienda > 0 ? $azienda : null,
                'user_id'      => $attore['user_id'],
                'user_label'   => $attore['user_label'],
                'source'       => $attore['source'],
                'action'       => $azione,
                'entity_table' => $tabella,
                'entity_id'    => $id,
                'entity_label' => $etichetta !== null && $etichetta !== '' ? mb_substr($etichetta, 0, 190) : null,
                'changes'      => $modifiche === [] ? null : json_encode($modifiche, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at'   => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Registro modifiche: voce non scritta ({tabella} {id}): {msg}', [
                'tabella' => $tabella, 'id' => $id, 'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Nome leggibile di una colonna: `invoice_date_due` diventa «Date due».
     *
     * Toglie il prefisso della tabella (invoice_, client_, ...), che nella riga
     * è già detto dal tipo di record. Non è una traduzione: i nomi delle
     * colonne sono quelli del database, resi leggibili e non altro.
     */
    public static function nomeCampo(string $colonna): string
    {
        // «Riga «Consulenza»|item_price»: il nome della riga, poi il campo.
        if (str_contains($colonna, '|')) {
            [$riga, $campo] = explode('|', $colonna, 2);

            return $riga . ' · ' . self::nomeCampo($campo);
        }

        $pulito = preg_replace('/^(invoice|quote|client|supplier|expense|payment|product|tax_rate|company|user|delivery_note|f24|setting|item)_/', '', $colonna) ?? $colonna;
        // `family_id` non è «Id»: se togliendo il prefisso resta solo `id`, la
        // colonna è il riferimento a un altro record e il suo nome si tiene intero.
        $pulito = trim(str_replace('_', ' ', $pulito === 'id' ? $colonna : $pulito));

        return $pulito === '' ? $colonna : mb_strtoupper(mb_substr($pulito, 0, 1)) . mb_substr($pulito, 1);
    }

    private static function normalizza(mixed $v): string
    {
        if ($v === null) {
            return '';
        }

        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        // 12.50 e 12.5 sono lo stesso importo: senza questo ogni salvataggio di
        // un form con i decimali riformattati sembrerebbe una modifica.
        $t = trim((string) $v);

        // PostgreSQL restituisce i boolean come 't'/'f', il form scrive 1/0.
        if ($t === 't' || $t === 'f') {
            return $t === 't' ? '1' : '0';
        }

        if (is_numeric($t) && strlen($t) <= 15 && ! preg_match('/^0\d/', $t)) {
            return rtrim(rtrim(sprintf('%.6F', (float) $t), '0'), '.');
        }

        return $t;
    }

    private static function mostra(string $colonna, mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        if (preg_match(self::SEGRETE, $colonna) === 1) {
            return self::MASCHERA;
        }

        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        $s = trim((string) $v);

        if ($s === 't' || $s === 'f') {
            return $s === 't' ? '1' : '0';
        }

        // Gli importi arrivano dal database come «100.00000000»: si mostrano
        // come «100». Solo se c'è una parte decimale, così i codici (CAP,
        // partite IVA) non si toccano.
        if (str_contains($s, '.') && is_numeric($s) && ! preg_match('/^0\d/', $s)) {
            return rtrim(rtrim($s, '0'), '.');
        }

        return mb_strlen($s) > self::LUNGHEZZA_MAX ? mb_substr($s, 0, self::LUNGHEZZA_MAX) . '…' : $s;
    }
}
