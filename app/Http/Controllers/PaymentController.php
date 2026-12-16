<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Participant;
use App\Models\Payment;
use App\Support\Rupiah;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        DB::transaction(function () use ($participant, $data) {
            // Kunci baris peserta supaya pembayaran bersamaan dengan
            // refund/reschedule/pelunasan tidak saling menimpa.
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $payment = $locked->payments()->create($data);
            AuditLog::record('payment.created',
                'Pembayaran '.Rupiah::format($payment->amount).' untuk '.$locked->name.' tercatat.',
                $payment);
        });

        return back()->with('success', 'Pembayaran '.$participant->name.' tercatat.');
    }

    public function payOff(Participant $participant): RedirectResponse
    {
        $result = DB::transaction(function () use ($participant) {
            $locked = Participant::whereKey($participant->id)->lockForUpdate()->firstOrFail();
            $locked->load('trip', 'payments');
            $balance = $locked->balance();
            if ($balance <= 0) {
                return ['already' => true, 'name' => $locked->name];
            }
            $payment = $locked->payments()->create([
                'amount' => $balance,
                'paid_at' => now()->toDateString(),
                'note' => 'Pelunasan sekaligus',
            ]);
            AuditLog::record('payment.pay_off',
                'Pelunasan '.Rupiah::format($balance).' untuk '.$locked->name.' tercatat.',
                $payment);

            return ['already' => false, 'name' => $locked->name];
        });

        return back()->with('success', $result['already']
            ? $result['name'].' sudah lunas.'
            : $result['name'].' sekarang LUNAS.');
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        DB::transaction(function () use ($payment) {
            Participant::whereKey($payment->participant_id)->lockForUpdate()->first();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            AuditLog::record('payment.deleted',
                'Catatan pembayaran '.Rupiah::format($locked->amount).' (peserta #'.$locked->participant_id.') dihapus.',
                $locked);
            $locked->delete();
        });

        return back()->with('success', 'Catatan pembayaran dihapus.');
    }
}
