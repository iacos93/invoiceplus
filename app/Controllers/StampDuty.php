<?php

namespace App\Controllers;

use App\Libraries\StampDutyReport;

/**
 * Riepilogo trimestrale dell'imposta di bollo sulle fatture elettroniche.
 */
class StampDuty extends BaseController
{
    public function index()
    {
        $requested = (int) service('request')->getGet('year');
        $year      = $requested >= 2000 && $requested <= 2100
            ? $requested
            : (selected_year() ?: (int) date('Y'));

        return view('stamp_duty/index', [
            'year'     => $year,
            'quarters' => (new StampDutyReport())->forYear($year),
        ]);
    }
}
