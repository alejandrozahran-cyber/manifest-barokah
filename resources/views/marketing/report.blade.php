@extends('layouts.app')
@section('title', 'Laporan Bulanan Digital Marketing')
@section('content')
@php use App\Support\Rupiah; @endphp

<div class="row between no-print">
    <div>
        <h1>📊 Laporan Bulanan</h1>
        <p class="muted">Digital marketing Barokah Tour Indonesia — siap kirim ke Pak Rizal.</p>
    </div>
    <a class="btn ghost" href="{{ route('marketing.index', ['month' => $report['month']]) }}">← Pusat Konten</a>
</div>

<div class="row no-print" style="margin:10px 0">
    <a class="btn small ghost" href="{{ route('marketing.report', ['month' => $prevMonth]) }}">← Bulan Lalu</a>
    <a class="btn small ghost" href="{{ route('marketing.report') }}">Bulan Ini</a>
    <a class="btn small ghost" href="{{ route('marketing.report', ['month' => $nextMonth]) }}">Bulan Depan →</a>
    <button class="btn small" onclick="window.print()">🖨️ Cetak / Simpan PDF</button>
    <a class="btn small yellow" href="{{ route('marketing.report.csv', ['month' => $report['month']]) }}">⬇ Export CSV</a>
</div>

<div class="card">
    <h2 style="margin-top:0">Laporan Digital Marketing — {{ $report['month_label'] }}</h2>
    <div class="grid">
        <div class="stat"><div class="label">Konten terposting</div>
            <div class="value">{{ $report['contents_posted'] }} <small>/ target {{ $report['kpi']['target_min'] }}–{{ $report['kpi']['target_max'] }}</small></div></div>
        <div class="stat"><div class="label">Total views</div>
            <div class="value">{{ number_format($report['views'], 0, ',', '.') }}</div></div>
        <div class="stat"><div class="label">Engagement</div>
            <div class="value">{{ number_format($report['engagement'], 0, ',', '.') }}</div></div>
        <div class="stat"><div class="label">Follower baru</div>
            <div class="value">{{ number_format($report['new_followers'], 0, ',', '.') }}</div></div>
        <div class="stat"><div class="label">Peserta dari digital</div>
            <div class="value">{{ $report['digital_participants'] }} <small>nama ({{ $report['digital_pax'] }} org)</small></div></div>
        <div class="stat"><div class="label">Uang masuk dari digital</div>
            <div class="value">{{ Rupiah::format($report['digital_money_in']) }}</div></div>
    </div>
    <p class="muted">
        Engagement = like {{ number_format($report['likes'], 0, ',', '.') }} +
        komentar {{ number_format($report['comments'], 0, ',', '.') }} +
        share {{ number_format($report['shares'], 0, ',', '.') }} +
        save {{ number_format($report['saves'], 0, ',', '.') }} (diisi manual dari insight per konten).
        Peserta &amp; uang masuk dihitung dari manifest sumber Instagram/TikTok/Facebook.
        @if ($report['total_followers']) Total follower akhir bulan: <b>{{ number_format($report['total_followers'], 0, ',', '.') }}</b>. @endif
    </p>
    @if ($report['best_content'])
        <p>🏆 Konten terbaik: <strong>"{{ $report['best_content']->title }}"</strong>
            ({{ $report['best_content']->platform }}, {{ number_format($report['best_content']->views, 0, ',', '.') }} views)
            @if ($report['best_content']->post_url) — <a href="{{ $report['best_content']->post_url }}" target="_blank" rel="noopener">lihat postingan</a> @endif
        </p>
    @endif
</div>

<div class="card">
    <strong>Per Platform</strong>
    @foreach ($report['per_platform'] as $row)
        <div class="row between" style="padding:8px 0;border-top:1px solid var(--line)">
            <span><strong>{{ $row['platform'] }}</strong></span>
            <span class="muted">{{ $row['contents'] }} konten • {{ number_format($row['views'], 0, ',', '.') }} views •
                engagement {{ number_format($row['engagement'], 0, ',', '.') }} • +{{ number_format($row['new_followers'], 0, ',', '.') }} follower</span>
        </div>
    @endforeach
</div>

<div class="card">
    <strong>Per Sumber Digital (dari manifest)</strong>
    @foreach ($report['per_source'] as $row)
        <div class="row between" style="padding:8px 0;border-top:1px solid var(--line)">
            <span><strong>{{ $row['source'] }}</strong></span>
            <span class="muted">{{ $row['participants'] }} nama ({{ $row['pax'] }} org) • uang masuk <b>{{ Rupiah::format($row['money_in']) }}</b></span>
        </div>
    @endforeach
    @if ($report['digital_refunds'] > 0)
        <p class="muted">Sudah dikurangi refund bulan ini {{ Rupiah::format($report['digital_refunds']) }}.</p>
    @endif
</div>

<div class="card no-print">
    <strong>Isi Follower Bulan Ini (manual)</strong>
    <p class="muted">Bila total follower baru diisi, laporan memakai angka ini. Bila kosong, dijumlah dari follower baru per konten (sekarang {{ number_format($report['new_followers_from_contents'], 0, ',', '.') }}).</p>
    <form method="POST" action="{{ route('marketing.report.stat') }}">
        @csrf @method('PUT')
        <input type="hidden" name="month" value="{{ $report['month'] }}">
        <div class="grid">
            <div><label>Total follower baru {{ $report['month_label'] }}</label>
                <input type="number" min="0" name="new_followers" value="{{ old('new_followers', $stat?->new_followers) }}"></div>
            <div><label>Total follower akhir bulan</label>
                <input type="number" min="0" name="total_followers" value="{{ old('total_followers', $stat?->total_followers) }}"></div>
        </div>
        <label>Catatan laporan</label>
        <textarea name="notes" rows="2">{{ old('notes', $stat?->notes) }}</textarea>
        <button class="btn small" type="submit" style="margin-top:12px">Simpan &amp; Perbarui Laporan</button>
    </form>
</div>

<div class="card">
    <strong>Teks Laporan (siap salin kirim ke Pak Rizal)</strong>
    <pre class="report" id="report-text">{{ $reportText }}</pre>
    <button class="btn small no-print" onclick="navigator.clipboard.writeText(document.getElementById('report-text').innerText);this.innerText='Tersalin ✓'">Salin Teks Laporan</button>
</div>

@if ($report['contents']->isNotEmpty())
<div class="card">
    <strong>Konten Terposting {{ $report['month_label'] }}</strong>
    @foreach ($report['contents'] as $c)
        <div class="row between" style="padding:8px 0;border-top:1px solid var(--line)">
            <span><strong>{{ $c->title }}</strong> <span class="muted">{{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }} • {{ $c->posted_at->translatedFormat('d M') }}</span></span>
            <span class="muted">{{ number_format($c->views, 0, ',', '.') }} views • engagement {{ number_format($c->engagement(), 0, ',', '.') }}</span>
        </div>
    @endforeach
</div>
@endif
@endsection
