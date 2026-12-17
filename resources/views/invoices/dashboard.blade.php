@extends('layouts.app')
@section('title', 'Dashboard Invoice')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan</span>
<h1>Dashboard Invoice</h1>
<p class="muted">Semua invoice peserta dalam satu tempat, ala InvoiceTemple: yang sudah lunas, yang baru DP, yang belum DP, dan yang overdue lewat jatuh tempo pelunasan H-5 keberangkatan.
@if ($tripId) Ringkasan di bawah untuk trip terpilih. @else Ringkasan di bawah untuk semua trip. @endif</p>

<div class="grid">
    <div class="stat"><div class="label">Total Invoice</div><div class="value">{{ $summary['total_count'] }} <small>invoice</small></div><div class="muted">Total tagihan {{ Rupiah::format($summary['total_bill']) }}</div></div>
    <div class="stat"><div class="label">Sudah Lunas</div><div class="value">{{ $summary['lunas_count'] }} <small>invoice</small></div><div class="muted">{{ Rupiah::format($summary['lunas_amount']) }} terbayar penuh</div></div>
    <div class="stat"><div class="label">Belum Lunas (DP Sebagian)</div><div class="value">{{ $summary['dp_count'] }} <small>invoice</small></div><div class="muted">Masuk {{ Rupiah::format($summary['dp_paid']) }} • sisa {{ Rupiah::format($summary['dp_balance']) }}</div></div>
    <div class="stat"><div class="label">Belum DP</div><div class="value">{{ $summary['belum_count'] }} <small>invoice</small></div><div class="muted">Sisa tagihan {{ Rupiah::format($summary['belum_balance']) }}</div></div>
    <div class="stat"><div class="label">Overdue (Lewat H-5)</div><div class="value">{{ $summary['overdue_count'] }} <small>invoice</small></div><div class="muted">Sisa tagihan {{ Rupiah::format($summary['overdue_balance']) }}</div></div>
    <div class="stat"><div class="label">Uang Masuk</div><div class="value">{{ Rupiah::format($summary['money_in']) }}</div><div class="muted">Sisa belum terbayar {{ Rupiah::format($summary['outstanding']) }} dari {{ $summary['unpaid_count'] }} invoice</div></div>
</div>

@if ($summary['total_bill'] > 0)
<div class="card">
    <div class="row between"><strong>Progres pelunasan</strong><span class="muted">{{ Rupiah::format($summary['money_in']) }} dari {{ Rupiah::format($summary['total_bill']) }} ({{ round($summary['money_in'] / $summary['total_bill'] * 100) }}%)</span></div>
    <div class="progress" style="margin-top:10px"><div style="width:{{ min(100, round($summary['money_in'] / $summary['total_bill'] * 100)) }}%"></div></div>
</div>
@endif

<form method="GET" action="{{ route('invoices.dashboard') }}" class="card">
    <div class="grid">
        <div><label style="margin-top:0">Status invoice</label>
            <select name="status">
                <option value="">Semua status</option>
                <option value="lunas" @selected($status === 'lunas')>Lunas</option>
                <option value="dp" @selected($status === 'dp')>Sudah DP (belum lunas)</option>
                <option value="belum" @selected($status === 'belum')>Belum DP</option>
                <option value="overdue" @selected($status === 'overdue')>Overdue (lewat H-5)</option>
            </select></div>
        <div><label style="margin-top:0">Trip</label>
            <select name="trip_id">
                <option value="">Semua trip</option>
                @foreach ($trips as $trip)
                    <option value="{{ $trip->id }}" @selected($tripId === $trip->id)>{{ $trip->name }} — {{ $trip->departure_date->translatedFormat('d M Y') }}</option>
                @endforeach
            </select></div>
        <div><label style="margin-top:0">Cari nama / no. invoice / WA</label>
            <input name="q" value="{{ $search }}" placeholder="cth. Zahran atau 01100502028"></div>
    </div>
    <div class="row" style="margin-top:14px">
        <button class="btn small" type="submit">Tampilkan</button>
        @if ($status || $tripId || $search)<a class="btn ghost small" href="{{ route('invoices.dashboard') }}">Reset filter</a>@endif
        <span class="muted">{{ $rows->total() }} invoice tampil</span>
    </div>
</form>

<div class="card">
@forelse ($rows as $row)
    @php $p = $row['participant']; @endphp
    <div class="participant">
        <div class="row between">
            <div>
                <strong>{{ $p->name }}</strong>
                <span class="badge {{ $row['status'] }}">{{ $row['label'] }}</span>
                <div class="muted">
                    Invoice {{ $p->invoice_no ? 'No. '.$p->invoice_no : 'belum diterbitkan' }} •
                    {{ $p->trip->name }} • {{ $p->trip->departure_date->translatedFormat('d F Y') }} • {{ $p->pax }} orang
                </div>
                <div class="muted">
                    Jatuh tempo pelunasan {{ $row['due_date']->translatedFormat('d F Y') }} (H-5)
                    @if ($row['status'] === 'overdue') • <strong style="color:#B4233F">sudah lewat jatuh tempo</strong>
                    @elseif ($row['balance'] > 0 && $row['days_left'] >= 0) • keberangkatan H-{{ $row['days_left'] }}
                    @endif
                </div>
            </div>
            <div style="text-align:right">
                <div class="muted">Total {{ Rupiah::format($row['total']) }}</div>
                <div class="muted">Dibayar {{ Rupiah::format($row['paid']) }}</div>
                <strong>{{ $row['balance'] > 0 ? 'Sisa '.Rupiah::format($row['balance']) : 'LUNAS' }}</strong>
            </div>
        </div>
        <div class="row" style="margin-top:10px">
            <a class="btn ghost small" href="{{ route('participants.invoice', $p) }}">Lihat Invoice</a>
            <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->invoiceLink() }}">Kirim Invoice WA</a>
            @if ($row['balance'] > 0)
                <a class="btn wa small" target="_blank" rel="noopener" href="{{ $p->billingLink($row['days_left'] >= 0 ? $row['days_left'] : null) }}">Tagih via WA</a>
            @endif
        </div>
        @if ($row['balance'] > 0)
        <details>
            <summary>Catat pembayaran</summary>
            <form method="POST" action="{{ route('payments.payOff', $p) }}" style="margin:10px 0">
                @csrf
                <button class="btn yellow small" type="submit">Bayar Lunas Sekaligus {{ Rupiah::format($row['balance']) }}</button>
            </form>
            <form method="POST" action="{{ route('payments.store', $p) }}">
                @csrf
                <div class="grid">
                    <div><label>Nominal (Rp)</label><input type="number" name="amount" min="1" step="1000" required placeholder="cth. 500000"></div>
                    <div><label>Tanggal bayar</label><input type="date" name="paid_at" value="{{ now()->format('Y-m-d') }}" required></div>
                    <div><label>Metode</label><input name="method" placeholder="Transfer / tunai"></div>
                    <div><label>Catatan</label><input name="note" placeholder="DP / cicilan / pelunasan"></div>
                </div>
                <div style="margin-top:10px"><button class="btn small" type="submit">Simpan Pembayaran</button></div>
            </form>
        </details>
        @endif
    </div>
@empty
    <div class="empty" style="padding:34px 20px">
        <strong>Tidak ada invoice</strong>
        <p class="muted">Belum ada invoice yang cocok dengan filter ini. Peserta yang ditambahkan ke manifest otomatis punya invoice di sini.</p>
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
