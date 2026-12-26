<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Settings: rumah untuk menu yang jarang dibuka — Audit Log,
 * Cadangan Data, Sesi Perangkat, Reminder H-5, Ganti Password.
 * Item operasional hanya ditampilkan untuk role operasional;
 * rute tujuannya sendiri tetap dijaga middleware role.
 */
class SettingsController extends Controller
{
    public function index(): View
    {
        return view('settings.index');
    }
}
