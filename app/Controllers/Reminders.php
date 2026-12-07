<?php

namespace App\Controllers;

use App\Services\ReminderService;

/**
 * Anteprima dei solleciti automatici: cosa partirebbe, a chi e quando.
 *
 * Sola lettura. Esiste perché un invio automatico che si può solo accendere e
 * sperare è quello che nessuno accende: qui si vede in anticipo ogni fattura,
 * ogni cliente e la data, prima che parta una sola email.
 */
class Reminders extends BaseController
{
    protected $helpers = ['date', 'setting'];

    public function index()
    {
        $service = new ReminderService();

        return view('reminders/index', [
            'rows'    => $service->plan(),
            'enabled' => get_setting('auto_reminders_enabled', '0') === '1',
            'params'  => ReminderService::params(),
            'oggi'    => date('Y-m-d'),
        ]);
    }
}
