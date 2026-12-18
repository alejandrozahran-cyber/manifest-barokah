<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\FinanceDashboard;
use Illuminate\Http\JsonResponse;

/** Dashboard keuangan untuk APK; route-nya khusus role operasional. */
class FinanceController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => FinanceDashboard::data()]);
    }
}
