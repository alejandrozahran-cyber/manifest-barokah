<?php

namespace App\Http\Controllers;

use App\Support\FinanceDashboard;
use Illuminate\View\View;

/** Dashboard keuangan operasional (halaman sendiri, bukan Daftar Trip). */
class FinanceController extends Controller
{
    public function index(): View
    {
        return view('keuangan.index', ['data' => FinanceDashboard::data()]);
    }
}
