@extends('layouts.app')
@section('title','Laporan Trip')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Tour Leader</span>
<h1>Laporan Trip</h1>
@if ($me->isTourLeader())
<p class="muted">Catat pengeluaran saat trip: tanggal berapa, trip apa, lalu baris pengeluaran + foto struk. Total otomatis, tanpa penugasan admin.</p>
<a class="btn" href="{{ route('tour-leader-reports.create') }}"
   style="display:block;text-align:center;padding:16px;font-size:17px;margin:12px 0">＋ Buat Laporan</a>
@elseif ($me->isMarketing())
<p class="muted">Daftar laporan trip semua tour leader (lihat saja). Filter tanggal atau cari nama trip/orangnya.</p>
@else
<p class="muted">Daftar laporan trip semua tour leader. Filter tanggal atau cari nama trip/orangnya, klik untuk detail item + struk + total.</p>
@endif

<form method="GET" action="{{ route('tour-leader-reports.index') }}" class="card" style="margin:12px 0">
    <div class="row" style="gap:10px;flex-wrap:wrap;align-items:end">
        <div style="flex:1;min-width:150px">
            <label for="date_from">Dari tanggal</label>
            <input id="date_from" name="date_from" type="date" value="{{ $filters['date_from'] }}">
        </div>
        <div style="flex:1;min-width:150px">
            <label for="date_to">Sampai tanggal</label>
            <input id="date_to" name="date_to" type="date" value="{{ $filters['date_to'] }}">
        </div>
        <div style="flex:2;min-width:180px">
            <label for="q">Cari trip / orang</label>
            <input id="q" name="q" value="{{ $filters['q'] }}" placeholder="cth. Pangalengan / Risman">
        </div>
        <button class="btn" type="submit">Filter</button>
        @if ($filters['date_from'] || $filters['date_to'] || $filters['q'])
        <a class="btn ghost" href="{{ route('tour-leader-reports.index') }}">Reset</a>
        @endif
    </div>
</form>


@if ($summary->isNotEmpty())
<div class="card" style="margin:12px 0">
    <strong>Total per Tanggal / Trip / Orang</strong>
    @foreach ($summary as $row)
    <div class="row between" style="padding:7px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <span>{{ $row['report_date']->translatedFormat('d M Y') }} • {{ $row['trip_name'] }}
            <span class="muted">• {{ $row['user_name'] }}</span></span>
        <strong>{{ Rupiah::format($row['total']) }}</strong>
    </div>
    @endforeach
</div>
@endif

@forelse ($reports as $report)
<div class="card" style="margin:12px 0">
    <div class="row between" style="gap:12px;flex-wrap:wrap">
        <div>
            <strong style="font-size:17px">{{ $report->trip_name }}</strong>
            <div class="muted">
                {{ $report->report_date->translatedFormat('d F Y') }}
                • oleh {{ $report->user->name }} ({{ $report->user->username }})
                • {{ $report->expenses_count }} pengeluaran
            </div>
        </div>
        <div style="text-align:right">
            <strong style="font-size:17px">{{ Rupiah::format((int) $report->total) }}</strong>
            <div><a class="btn ghost small" href="{{ route('tour-leader-reports.show', $report) }}">Lihat Detail</a></div>
        </div>
    </div>
</div>
@empty
<div class="card" style="margin:12px 0">
    <p class="muted">Belum ada laporan{{ $filters['q'] || $filters['date_from'] || $filters['date_to'] ? ' untuk filter ini' : '' }}.
    @if ($me->isTourLeader()) Tekan <strong>Buat Laporan</strong> untuk laporan pertamamu.@endif</p>
</div>
@endforelse
{{ $reports->links() }}

@if ($legacyExpenses->isNotEmpty())
<details class="card" style="margin:16px 0">
    <summary style="cursor:pointer;font-weight:700">Biaya lama dari trip penugasan ({{ $legacyExpenses->count() }})</summary>
    <p class="muted">Data lama sebelum laporan mandiri, tetap terbaca di sini.</p>
    @foreach ($legacyExpenses as $e)
    <div class="row between" style="padding:8px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <div>
            <strong>{{ Rupiah::format($e->amount) }}</strong>
            <div class="muted">{{ $e->description }} • {{ $e->expense_date->translatedFormat('d F Y') }}
                • {{ $e->trip?->name ?? 'Tanpa trip' }} • oleh {{ $e->user->name }}
                @if ($e->receiptUrl()) • <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">foto struk</a>
                @else • tanpa struk @endif
            </div>
        </div>
    </div>
    @endforeach
</details>
@endif
@endsection

@include('tour-leader._kalkulator')
