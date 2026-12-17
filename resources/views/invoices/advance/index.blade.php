@extends('layouts.app')
@section('title', 'Invoice Advance')
@section('content')
@php use App\Support\Rupiah; @endphp
<div class="row between">
    <div>
        <span class="eyebrow">Keuangan • Advance</span>
        <h1 style="margin-bottom:4px">Invoice Advance</h1>
        <p class="muted" style="margin-top:0">Invoice buatan sendiri satu per satu, bebas untuk apa saja — open trip, sewa bus, gathering, study tour, event, jasa lain.</p>
    </div>
    <div class="row">
        <a class="btn yellow" href="{{ route('invoices.advance.create') }}">＋ Buat Invoice</a>
        <a class="btn ghost small" href="{{ route('invoices.dashboard') }}">Invoice Peserta</a>
        <a class="btn ghost small" href="{{ route('invoice-settings.edit') }}" title="Kop, bank, terms & penanda tangan">⚙ Pengaturan</a>
    </div>
</div>

@include('invoices.advance.modules._tabs', ['activeTab' => 'invoices'])
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge lunas">Lunas {{ $summary['lunas_count'] }} invoice</span>
    <span class="badge belum">Belum Lunas {{ $summary['belum_count'] }} invoice</span>
    <span class="badge overdue">Overdue {{ $summary['overdue_count'] }} invoice</span>
    <span class="muted">Total {{ $summary['total_count'] }} invoice • uang masuk <strong>{{ Rupiah::format($summary['money_in']) }}</strong> • sisa belum terbayar {{ Rupiah::format($summary['outstanding']) }} dari total {{ Rupiah::format($summary['total_bill']) }}</span>
</div>

<form method="GET" action="{{ route('invoices.advance.index') }}" class="card">
    <div class="grid">
        <div><label style="margin-top:0">Cari klien / nomor / kategori</label>
            <input name="q" value="{{ $search }}" placeholder="cth. PT Maju, sewa bus"></div>
        <div><label style="margin-top:0">Status</label>
            <select name="status">
                <option value="">Semua</option>
                <option value="lunas" @selected($status === 'lunas')>Lunas</option>
                <option value="belum" @selected($status === 'belum')>Belum Lunas</option>
                <option value="overdue" @selected($status === 'overdue')>Overdue</option>
            </select></div>
        <div><label style="margin-top:0">Kategori / jenis layanan</label>
            <select name="category">
                <option value="">Semua kategori</option>
                @foreach ($categories as $cat)
                    <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
                @endforeach
            </select></div>
    </div>
    <div class="row" style="margin-top:14px">
        <button class="btn small" type="submit">Tampilkan</button>
        @if ($status || $category || $search)<a class="btn ghost small" href="{{ route('invoices.advance.index') }}">Reset</a>@endif
        <span class="muted">{{ $invoices->total() }} invoice</span>
    </div>
</form>

<div class="card">
@forelse ($invoices as $invoice)
    <div class="participant">
        <div class="row between">
            <div>
                <a href="{{ route('invoices.advance.show', $invoice) }}" style="font-size:19px;font-weight:800;color:inherit;text-decoration:none">{{ $invoice->client_name }}</a>
                <span class="badge {{ $invoice->status() }}">{{ $invoice->statusLabel() }}</span>
                @if ($invoice->category)<span class="badge scheduled">{{ $invoice->category }}</span>@endif
                <div class="muted">Invoice No. {{ $invoice->invoice_no }} • {{ $invoice->invoice_date->translatedFormat('d F Y') }}@if ($invoice->due_date) • jatuh tempo {{ $invoice->due_date->translatedFormat('d F Y') }}@endif</div>
                <div class="muted">
                    @foreach ($invoice->items as $item){{ $item->description }} ({{ $item->qtyValue() }} × {{ Rupiah::format($item->rate) }})@if (! $loop->last) • @endif @endforeach
                </div>
                @if ($invoice->status() === 'overdue')<div style="color:#B4233F;font-weight:700">Overdue — lewat jatuh tempo {{ $invoice->due_date->translatedFormat('d F Y') }}</div>@endif
            </div>
            <div style="text-align:right">
                <div class="muted">Sudah bayar</div>
                <div style="font-size:22px;font-weight:800">{{ Rupiah::format($invoice->paid()) }}</div>
                <div class="muted">dari Total {{ Rupiah::format($invoice->total) }}</div>
                <strong style="color:{{ $invoice->balanceDue() > 0 ? '#9A6B00' : '#0A9D74' }}">{{ $invoice->balanceDue() > 0 ? 'Sisa '.Rupiah::format($invoice->balanceDue()) : 'LUNAS' }}</strong>
            </div>
        </div>
        <div class="row" style="margin-top:10px">
            <a class="btn ghost small" href="{{ route('invoices.advance.show', $invoice) }}">Lihat / Cetak Invoice</a>
            <a class="btn ghost small" href="{{ route('invoices.advance.edit', $invoice) }}">Edit</a>
            @if ($invoice->invoiceLink())
                <a class="btn wa small" target="_blank" rel="noopener" href="{{ $invoice->invoiceLink() }}">Kirim Invoice WA</a>
            @endif
            <form method="POST" action="{{ route('invoices.advance.destroy', $invoice) }}" style="display:inline"
                  data-confirm="Hapus Invoice Advance No. {{ $invoice->invoice_no }} untuk {{ $invoice->client_name }}?"
                  onsubmit="return confirm(this.dataset.confirm)">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Hapus</button>
            </form>
        </div>
    </div>
@empty
    <div class="empty" style="padding:34px 20px">
        <strong>Belum ada invoice Advance</strong>
        <p class="muted">Buat invoice sendiri untuk sewa bus, gathering, study tour, event, atau jasa lain — klien dan itemnya bebas.</p>
        <a class="btn yellow" href="{{ route('invoices.advance.create') }}">＋ Buat Invoice Pertama</a>
    </div>
@endforelse
</div>

@if ($invoices->hasPages())
<div class="row between">
    @if ($invoices->previousPageUrl())<a class="btn ghost small" href="{{ $invoices->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $invoices->currentPage() }} dari {{ $invoices->lastPage() }}</span>
    @if ($invoices->nextPageUrl())<a class="btn ghost small" href="{{ $invoices->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
