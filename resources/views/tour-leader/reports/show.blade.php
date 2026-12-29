@extends('layouts.app')
@section('title', $report->trip_name)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Laporan Trip</span>
<h1>{{ $report->trip_name }}</h1>
<p class="muted">
    {{ $report->report_date->translatedFormat('d F Y') }}
    • oleh {{ $report->user->name }} ({{ $report->user->username }})
</p>

<div class="card" style="margin:12px 0">
    <div class="row between">
        <strong>Total laporan</strong>
        <strong style="font-size:20px">{{ Rupiah::format($total) }}</strong>
    </div>
    @foreach ($byCategory as $cat => $sum)
    <div class="row between" style="padding:6px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <span class="muted">{{ $cat }}</span><span>{{ Rupiah::format($sum) }}</span>
    </div>
    @endforeach
    @if ($canEdit)
    <div class="row" style="gap:8px;flex-wrap:wrap;margin-top:12px">
        <a class="btn ghost" href="{{ route('tour-leader-reports.edit', $report) }}">Ubah Laporan</a>
        <form method="POST" action="{{ route('tour-leader-reports.destroy', $report) }}"
              onsubmit="return confirm('Hapus laporan ini beserta semua pengeluarannya?')">
            @csrf @method('DELETE')
            <button class="btn ghost" type="submit">Hapus Laporan</button>
        </form>
    </div>
    @endif
</div>

@if ($canEdit)
<div class="card" style="margin:12px 0">
    <strong style="font-size:18px">Tambah Pengeluaran</strong>
    <form method="POST" enctype="multipart/form-data"
          action="{{ route('tour-leader-reports.expenses.store', $report) }}">
        @csrf
        <label for="description">Keterangan pengeluaran</label>
        <input id="description" name="description" required maxlength="255"
               value="{{ old('description') }}" placeholder="cth. parkir bus / tol / BBM">
        <label for="amount">Nominal (Rp)</label>
        <div style="display:flex;gap:8px;align-items:stretch">
            <input id="amount" name="amount" type="number" min="1" step="1" required
                   value="{{ old('amount') }}" placeholder="cth. 150000" inputmode="numeric" style="flex:1">
            <button type="button" class="btn" onclick="window.bukaKalkulator('amount')" aria-label="Buka kalkulator" style="white-space:nowrap">🧮 Kalkulator</button>
        </div>
        <label for="expense_date">Tanggal biaya</label>
        <input id="expense_date" name="expense_date" type="date"
               value="{{ old('expense_date', $report->report_date->format('Y-m-d')) }}">
        <label for="receipt">Bukti foto struk</label>
        <input id="receipt" name="receipt" type="file"
               accept="image/jpeg,image/png,image/webp" capture="environment">
        <p class="muted">Foto struk JPG/PNG/WebP maks 10 MB. Dianjurkan selalu dilampirkan.</p>
        <button class="btn" type="submit" style="margin-top:12px;width:100%;padding:18px;font-size:18px">＋ Tambah Pengeluaran</button>
    </form>
</div>
@endif

<div class="card" style="margin:12px 0">
    <strong>Pengeluaran ({{ $report->expenses->count() }})</strong>
    @forelse ($report->expenses as $e)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <div>
            <strong>{{ Rupiah::format($e->amount) }}</strong>
            <div class="muted">{{ $e->description }} • {{ $e->expense_date->translatedFormat('d F Y') }} • oleh {{ $e->user->name }}</div>
            @if ($e->receiptUrl())
            <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">
                <img src="{{ $e->receiptUrl() }}" alt="Foto bukti pengeluaran"
                     style="max-width:180px;border-radius:12px;margin-top:6px">
            </a>
            @else
            <span class="badge belum">Tanpa struk</span>
            @endif
        </div>
        @if ($canEdit)
        <form method="POST"
              action="{{ route('tour-leader-reports.expenses.destroy', [$report, $e]) }}"
              onsubmit="return confirm('Hapus pengeluaran ini?')">
            @csrf @method('DELETE')
            <button class="btn ghost small" type="submit">Hapus</button>
        </form>
        @endif
    </div>
    @empty
    <p class="muted">Belum ada pengeluaran. {{ $canEdit ? 'Tambahkan pengeluaran pertama di atas.' : '' }}</p>
    @endforelse
</div>
<a class="btn ghost" href="{{ route('tour-leader-reports.index') }}">← Semua Laporan</a>
@include('tour-leader._kalkulator')
@endsection
