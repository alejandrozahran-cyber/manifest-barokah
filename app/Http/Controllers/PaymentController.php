<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use App\Models\Payment;
use App\Support\Idempotency;
use App\Support\ManifestRules;
use App\Support\ParticipantActions;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function store(Request $request, Participant $participant): RedirectResponse
    {
        if ($request->has('amount')) {
            $request->merge(['amount' => Rupiah::canonicalInput($request->input('amount'))]);
        }
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'paid_at' => ['required', 'date_format:Y-m-d', ManifestRules::strictDate(), 'before_or_equal:today'],
            'method' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'paid_at.before_or_equal' => 'Tanggal bayar tidak boleh di masa depan.',
        ]);
        if (Idempotency::webDuplicate($request, 'payment.store')) {
            return back()->with('success', 'Pembayaran sudah tercatat (kiriman dobel diabaikan).');
        }
        try {
            ParticipantActions::recordPayment($participant, $data);
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, 'payment.store');
            throw $e;
        }

        return back()->with('success', 'Pembayaran '.$participant->name.' tercatat.');
    }

    public function payOff(Request $request, Participant $participant): RedirectResponse
    {
        if (Idempotency::webDuplicate($request, 'payment.payOff')) {
            return back()->with('success', $participant->name.' sudah lunas (kiriman dobel diabaikan).');
        }
        try {
            $result = ParticipantActions::payOff($participant);
        } catch (\Throwable $e) {
            Idempotency::webRelease($request, 'payment.payOff');
            throw $e;
        }

        return back()->with('success', $result['already']
            ? $participant->name.' sudah lunas.'
            : $participant->name.' sekarang LUNAS.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        ParticipantActions::deletePayment($payment);

        return back()->with('success', 'Catatan pembayaran dihapus.');
    }
}
