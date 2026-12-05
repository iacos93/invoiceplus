<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * days_since_sql() deve restituire giorni, non una differenza fra numeri.
 *
 * Il caso che lo ha motivato: `CURRENT_DATE - colonna` dà i giorni su
 * PostgreSQL, ma su MariaDB sottrae le date come interi AAAAMMGG. Fra due mesi
 * diversi il risultato salta (dal 28 gennaio al 3 febbraio: 75 invece di 6) e
 * le fasce 1-30 / 31-60 del report di anzianità dei crediti si spostano.
 *
 * Il test gira sul database della suite: verifica il ramo di quel motore con
 * date a cavallo di un cambio di mese, che è proprio dove la vecchia
 * espressione sbagliava.
 *
 * Le date di prova si contano a partire dall'"oggi" che usa days_since_sql(),
 * cioè quello del motore, e non da date() di PHP: i due possono cadere in
 * giorni diversi. L'applicazione gira in UTC, il ramo SQLite arrotonda il
 * giorno nel fuso del sistema — fra le 00:00 e le 01:00 italiane sono due date
 * — e un test che partiva da date() falliva a seconda dell'ora. Lo scarto si
 * applica poi in UTC, dove nessun cambio di ora legale può spostare la data, e
 * una volta sola per caso: rileggere "oggi" a ogni data aprirebbe la porta a un
 * cambio di giorno a metà ciclo.
 *
 * @internal
 */
final class DaysSinceSqlTest extends CIUnitTestCase
{
    public function testCountsCalendarDaysAcrossAMonthBoundary(): void
    {
        helper('ip_helpers');

        $today = $this->dbToday();

        foreach ([0, 6, 45, 400] as $days) {
            $date = $today->modify("-{$days} days")->format('Y-m-d');
            $row  = db_connect()
                ->query('SELECT ' . days_since_sql($this->dateLiteral($date)) . ' AS d')
                ->getRowArray();

            $this->assertSame($days, (int) $row['d'], "Giorni trascorsi dal {$date}");
        }
    }

    /**
     * Una data futura dà giorni negativi, e di quanto: è il caso che tiene
     * fermo anche l'arrotondamento del giorno. Con un giorno non arrotondato a
     * mezzanotte il troncamento verso lo zero dà -9 invece di -10, mentre
     * sulle date passate lo stesso errore non si vedrebbe.
     */
    public function testAFutureDateIsNegative(): void
    {
        helper('ip_helpers');

        $date = $this->dbToday()->modify('+10 days')->format('Y-m-d');
        $row  = db_connect()
            ->query('SELECT ' . days_since_sql($this->dateLiteral($date)) . ' AS d')
            ->getRowArray();

        $this->assertSame(-10, (int) $row['d']);
    }

    /**
     * L'"oggi" con cui days_since_sql() conta i giorni, chiesto al motore.
     *
     * Ogni ramo dell'helper parte dal giorno del proprio motore: DATEDIFF e
     * `CURRENT_DATE - colonna` usano CURRENT_DATE, il ramo SQLite julianday
     * con 'localtime'. Qui si chiede la stessa cosa con la stessa espressione,
     * perché è l'unico modo perché la data di prova e il conteggio traggano
     * dal medesimo giorno.
     */
    private function dbToday(): DateTimeImmutable
    {
        $expression = match (db_connect()->DBDriver) {
            'SQLite3' => "date('now', 'localtime')",
            default   => 'CURRENT_DATE',
        };

        $row = db_connect()->query('SELECT ' . $expression . ' AS d')->getRowArray();

        return new DateTimeImmutable((string) $row['d'], new DateTimeZone('UTC'));
    }

    /** Una data letterale che ogni motore tratta come colonna DATE. */
    private function dateLiteral(string $date): string
    {
        return db_connect()->DBDriver === 'SQLite3'
            ? "'{$date}'"
            : "CAST('{$date}' AS DATE)";
    }
}
