<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function store(Request $request, Participant $participant): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1'],
            'paid_at' => ['required', 'date'],
            'method' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $participant->payments()->create($data);
        return back()->with('success', 'Pembayaran '.$participant->name.' tercatat.');
    }

    public function payOff(Participant $participant): RedirectResponse
    {
        $participant->load('trip', 'payments');
        $balance = $participant->balance();
        if ($balance <= 0) {
            return back()->with('success', $participant->name.' sudah lunas.');
        }
        $participant->payments()->create([
            'amount' => $balance,
            'paid_at' => now()->toDateString(),
            'note' => 'Pelunasan sekaligus',
        ]);
        return back()->with('success', $participant->name.' sekarang LUNAS.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        $payment->delete();
        return back()->with('success', 'Catatan pembayaran dihapus.');
    }
}
