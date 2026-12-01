<?php

namespace App\Libraries;

/**
 * Distinta di bonifici SEPA nel tracciato ISO 20022 pain.001.001.03.
 *
 * Come per la RiBa, le banche italiane adottano spesso una variante CBI: il
 * primo flusso va fatto verificare. Puro, senza database.
 */
class SepaCreditTransfer
{
    private const NS = 'urn:iso:std:iso:20022:tech:xsd:pain.001.001.03';

    private \DOMDocument $dom;

    /**
     * @param array{name: string, iban: string, bic?: string|null} $debtor
     * @param list<array{id: int, name: string, iban: string, amount: float, reference: string}> $payments
     */
    public function build(array $debtor, array $payments, string $executionDate, string $messageId, ?string $created = null): string
    {
        if ($payments === []) {
            throw new \InvalidArgumentException('Nessun bonifico da disporre');
        }

        $this->dom               = new \DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;

        $root = $this->dom->createElementNS(self::NS, 'Document');
        $this->dom->appendChild($root);
        $initiation = $this->add($root, 'CstmrCdtTrfInitn');

        $cents = array_sum(array_map(static fn(array $p): int => (int) round($p['amount'] * 100), $payments));
        $total = number_format($cents / 100, 2, '.', '');
        $count = (string) count($payments);

        $header = $this->add($initiation, 'GrpHdr');
        $this->add($header, 'MsgId', $messageId);
        $this->add($header, 'CreDtTm', $created ?? date('Y-m-d\TH:i:s'));
        $this->add($header, 'NbOfTxs', $count);
        $this->add($header, 'CtrlSum', $total);
        $this->add($this->add($header, 'InitgPty'), 'Nm', self::latin($debtor['name'], 70));

        $info = $this->add($initiation, 'PmtInf');
        $this->add($info, 'PmtInfId', $messageId);
        $this->add($info, 'PmtMtd', 'TRF');
        $this->add($info, 'NbOfTxs', $count);
        $this->add($info, 'CtrlSum', $total);
        $this->add($this->add($this->add($info, 'PmtTpInf'), 'SvcLvl'), 'Cd', 'SEPA');
        $this->add($info, 'ReqdExctnDt', $executionDate);
        $this->add($this->add($info, 'Dbtr'), 'Nm', self::latin($debtor['name'], 70));
        $this->add($this->add($this->add($info, 'DbtrAcct'), 'Id'), 'IBAN', $debtor['iban']);

        $institution = $this->add($this->add($info, 'DbtrAgt'), 'FinInstnId');

        if (!empty($debtor['bic'])) {
            $this->add($institution, 'BIC', $debtor['bic']);
        } else {
            $this->add($this->add($institution, 'Othr'), 'Id', 'NOTPROVIDED');
        }

        $this->add($info, 'ChrgBr', 'SLEV');

        foreach ($payments as $payment) {
            $transfer = $this->add($info, 'CdtTrfTxInf');
            $this->add($this->add($transfer, 'PmtId'), 'EndToEndId', $messageId . '-' . $payment['id']);

            $amount = $this->add($this->add($transfer, 'Amt'), 'InstdAmt', number_format($payment['amount'], 2, '.', ''));
            $amount->setAttribute('Ccy', 'EUR');

            $this->add($this->add($transfer, 'Cdtr'), 'Nm', self::latin($payment['name'], 70));
            $this->add($this->add($this->add($transfer, 'CdtrAcct'), 'Id'), 'IBAN', $payment['iban']);
            $this->add($this->add($transfer, 'RmtInf'), 'Ustrd', self::latin($payment['reference'], 140));
        }

        return (string) $this->dom->saveXML();
    }

    /** Controllo mod 97 dell'IBAN, già privo di spazi. */
    public static function validIban(string $iban): bool
    {
        if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban)) {
            return false;
        }

        $remainder = 0;

        foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $char) {
            $value     = ctype_digit($char) ? (int) $char : ord($char) - 55;
            $remainder = ($remainder * ($value > 9 ? 100 : 10) + $value) % 97;
        }

        return $remainder === 1;
    }

    /** Solo i caratteri ammessi da SEPA; le lettere accentate perdono l'accento. */
    public static function latin(string $value, int $max): string
    {
        $value = strtr($value, [
            'à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i', 'ò' => 'o', 'ó' => 'o',
            'ù' => 'u', 'ú' => 'u', 'À' => 'A', 'È' => 'E', 'É' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U',
            'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', '&' => '+', '°' => ' ',
        ]);
        $value = preg_replace('#[^A-Za-z0-9/\-?:().,\'+ ]#u', ' ', $value) ?? '';
        $value = trim(preg_replace('/\s+/', ' ', $value) ?? '');

        return substr($value, 0, $max);
    }

    private function add(\DOMElement $parent, string $name, ?string $value = null): \DOMElement
    {
        $node = $this->dom->createElementNS(self::NS, $name);

        if ($value !== null) {
            $node->appendChild($this->dom->createTextNode($value));
        }

        $parent->appendChild($node);

        return $node;
    }
}
