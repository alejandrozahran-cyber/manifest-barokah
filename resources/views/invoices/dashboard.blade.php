@extends('layouts.app')
@section('title', 'Invoice')
@section('content')
@php use App\Support\Rupiah; @endphp
<div class="row between">
    <div>
        <span class="eyebrow">Keuangan</span>
        <h1 style="margin-bottom:4px">Invoice</h1>
        <p class="muted" style="margin-top:0">Satu orang satu invoice. Klik nama peserta untuk melihat invoice-nya.</p>
    </div>
</div>

<div class="card highlight" style="margin-bottom:14px">
    <div class="row between">
        <div>
            <strong style="font-size:18px">Invoice Lanjutan</strong>
            <div class="muted">Invoice bebas untuk apa saja — open trip, sewa bus, gathering, study tour, event, jasa lain. Satu invoice satu klien, item bebas, bisa dicetak &amp; dikirim WA.</div>
        </div>
        <div class="row">
            <a class="btn yellow" href="{{ route('invoices.advance.create') }}">＋ Buat Invoice Lanjutan</a>
        </div>
    </div>
</div>

<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge lunas">Lunas {{ $summary['lunas_count'] }} orang</span>
    <span class="badge dp">Belum Lunas {{ $summary['dp_count'] + $summary['belum_count'] }} orang</span>
    <span class="badge overdue">Lewat jatuh tempo {{ $summary['overdue_count'] }} orang</span>
    <span class="muted">Uang masuk <strong>{{ Rupiah::format($summary['money_in']) }}</strong> • sisa belum terbayar {{ Rupiah::format($summary['outstanding']) }}</span>
</div>

<form method="GET" action="{{ route('invoices.dashboard') }}" class="card">
    <div class="grid">
        <div><label style="margin-top:0">Cari nama orangnya</label>
            <input name="q" value="{{ $search }}" placeholder="cth. Zahran"></div>
        <div><label style="margin-top:0">Status</label>
            <select name="status">
                <option value="">Semua</option>
                <option value="lunas" @selected($status === 'lunas')>Lunas</option>
                <option value="dp" @selected($status === 'dp')>Belum Lunas (sudah DP)</option>
                <option value="belum" @selected($status === 'belum')>Belum Lunas (belum DP)</option>
                <option value="overdue" @selected($status === 'overdue')>Lewat jatuh tempo</option>
            </select></div>
        <div><label style="margin-top:0">Trip</label>
            <select name="trip_id">
                <option value="">Semua trip</option>
                @foreach ($trips as $trip)
                    <option value="{{ $trip->id }}" @selected($tripId === $trip->id)>{{ $trip->name }} — {{ $trip->departure_date->translatedFormat('d M Y') }}</option>
                @endforeach
            </select></div>
    </div>
    <div class="row" style="margin-top:14px">
        <button class="btn small" type="submit">Tampilkan</button>
        @if ($status || $tripId || $search)<a class="btn ghost small" href="{{ route('invoices.dashboard') }}">Reset</a>@endif
        <span class="muted">{{ $rows->total() }} orang</span>
    </div>
</form>

<div class="card">
@forelse ($rows as $row)
    @php $p = $row['participant']; @endphp
    <div class="participant">
        <div class="row between">
            <div>
                <a href="{{ route('participants.invoice', $p) }}" style="font-size:19px;font-weight:800;color:inherit;text-decoration:none">{{ $p->name }}</a>
                <span class="badge {{ $row['status'] }}">{{ $row['status'] === 'overdue' ? 'Lewat jatuh tempo' : $row['label'] }}</span>
                <div class="muted">{{ $p->trip->name }} • {{ $p->trip->departure_date->translatedFormat('d F Y') }} • Invoice {{ $p->invoice_no ? 'No. '.$p->invoice_no : 'belum diterbitkan' }}</div>
                <div class="muted">{{ $row['qty'] }} orang × {{ Rupiah::format($row['rate']) }} = Total {{ Rupiah::format($row['total']) }} • Sisa = Total − Dibayar</div>
                @if ($row['status'] === 'overdue')<div class="ops-invoice-overdue" style="font-weight:700">Lewat jatuh tempo pelunasan {{ $row['due_date']->translatedFormat('d F Y') }} (H-5)</div>@endif
            </div>
            <div style="text-align:right">
                <div class="muted">Sudah bayar</div>
                <div style="font-size:22px;font-weight:800">{{ Rupiah::format($row['paid']) }}</div>
                <div class="muted">dari Total {{ Rupiah::format($row['total']) }}</div>
                <strong class="{{ $row['balance'] > 0 ? 'ops-invoice-unpaid' : 'ops-invoice-paid' }}">{{ $row['balance'] > 0 ? 'Sisa '.Rupiah::format($row['balance']) : 'LUNAS' }}</strong>
            </div>
        </div>
        <div class="row" style="margin-top:10px">
            <a class="btn ghost small" href="{{ route('participants.invoice', $p) }}">Lihat Invoice</a>
            <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->invoiceLink() }}"
               @unless ($p->invoice_no) data-confirm-link="Invoice {{ $p->name }} BELUM TERBIT (masih draft tanpa nomor). Tetap kirim via WA?" @endunless>Kirim Invoice WA{{ $p->invoice_no ? '' : ' (draft)' }}</a>
            @unless ($p->invoice_no)<span class="badge draft">BELUM TERBIT</span>@endunless
            @if ($row['balance'] > 0)
                <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->billingLink($row['days_left'] >= 0 ? $row['days_left'] : null) }}">Tagih via WA</a>
            @endif
        </div>
        @if ($row['balance'] > 0)
        <details>
            <summary>Catat pembayaran</summary>

            <form method="POST" action="{{ route('payments.store', $p) }}" data-financial data-confirm-summary="Catat pembayaran untuk {{ $p->name }}? Sisa saat ini {{ Rupiah::format($row['balance']) }}.">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                <div class="grid">
                    <div><label>Nominal (Rp)</label><input type="number" name="amount" min="1" step="1" required placeholder="cth. 500000"></div>
                    <div><label>Tanggal bayar</label><input type="date" name="paid_at" max="{{ now()->format('Y-m-d') }}" value="{{ now()->format('Y-m-d') }}" required></div>
                    <div><label>Metode</label><input name="method" placeholder="Transfer / tunai"></div>
                    <div><label>Catatan</label><input name="note" placeholder="DP / cicilan / pelunasan"></div>
                </div>
                <div style="margin-top:10px"><button class="btn small" type="submit">Simpan Pembayaran</button></div>
            </form>
            <p class="muted" style="margin:14px 0 0">Jika sisa pembayaran sudah diterima seluruhnya:</p>
            <form method="POST" action="{{ route('payments.payOff', $p) }}" style="margin:10px 0" data-financial data-confirm="Catat pelunasan penuh {{ Rupiah::format($row['balance']) }} untuk {{ $p->name }}? Pastikan dana sudah diterima.">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                <button class="btn ghost small" type="submit">Catat pelunasan penuh {{ Rupiah::format($row['balance']) }}</button>
            </form>
        </details>
        @endif
    </div>
@empty
    <div class="empty" style="padding:34px 20px">
        <strong>Tidak ada invoice</strong>
        <p class="muted">Belum ada orang yang cocok. Peserta yang ditambahkan ke manifest otomatis punya invoice di sini, satu orang satu invoice.</p>
    </div>
@endforelse
</div>

@if ($rows->hasPages())
<div class="row between">
    @if ($rows->previousPageUrl())<a class="btn ghost small" href="{{ $rows->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}</span>
    @if ($rows->nextPageUrl())<a class="btn ghost small" href="{{ $rows->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
