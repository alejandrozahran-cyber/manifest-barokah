<?php

namespace App\Http\Controllers;

use App\Models\TripExpense;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExpenseReceiptController extends Controller
{
    public function show(Request $request, TripExpense $expense): BinaryFileResponse
    {
        $user = $request->user();
        $ownsExpense = $user?->isTourLeader()
            && (int) $expense->user_id === (int) $user->id
            && ($expense->report_id === null
                || (int) $expense->report?->user_id === (int) $user->id);
        abort_unless($user && ($user->canMonitor() || $ownsExpense), 403);

        $path = TripExpense::receiptFileFor($expense->receipt_path);
        abort_if($path === null, 404);
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => null,
        };
        abort_if($type === null, 404);

        return response()->file($path, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
