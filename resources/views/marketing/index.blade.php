@extends('layouts.app')
@section('title', 'Pusat Konten — Digital Marketing')
@section('content')

<div class="row between">
    <div>
        <span class="eyebrow">Digital Marketing</span>
        <h1>Pusat Konten</h1>
        <p class="muted">Kalender konten {{ $monthLabel }} • Instagram, TikTok, Facebook, YouTube</p>
    </div>
    <a class="btn" href="{{ route('marketing.contents.create') }}">+ Konten Baru</a>
</div>

<div class="row" style="margin:10px 0">
    <a class="btn small ghost" href="{{ route('marketing.index', ['month' => $prevMonth]) }}">← Bulan Lalu</a>
    <a class="btn small ghost" href="{{ route('marketing.index') }}">Bulan Ini</a>
    <a class="btn small ghost" href="{{ route('marketing.index', ['month' => $nextMonth]) }}">Bulan Depan →</a>
    <a class="btn small" href="{{ route('marketing.strategy') }}">🎯 Strategi Mingguan</a>
    <a class="btn small yellow" href="{{ route('marketing.ideas.index') }}">Bank Ide &amp; Hook ({{ $ideasCount }} baru)</a>
    <a class="btn small yellow" href="{{ route('marketing.report', ['month' => $month]) }}">Laporan Bulanan</a>
</div>

{{-- Progres KPI --}}
<div class="card">
    <div class="row between">
        <strong>KPI Konten {{ $monthLabel }}</strong>
        <span class="badge {{ $kpi['posted'] >= $kpi['target_min'] ? 'posted' : 'scheduled' }}">
            {{ $kpi['posted'] }} terposting dari target {{ $kpi['target_min'] }}–{{ $kpi['target_max'] }}
        </span>
    </div>
    <div class="progress" style="margin:10px 0"><div style="width:{{ $kpi['percent_of_min'] }}%"></div></div>
    <p class="muted" style="margin:0">
        Terjadwal + terposting bulan ini: <b>{{ $kpi['planned'] }} konten</b>.
        <b>Draft belum dihitung KPI</b> — walau draft sudah punya tanggal jadwal, ubah statusnya ke <b>Terjadwal</b> supaya masuk hitungan rencana KPI; yang dihitung terposting hanya status Terposting.
        @if ($kpi['remaining_to_min'] > 0)
            Kurang <b>{{ $kpi['remaining_to_min'] }} konten lagi</b> buat mencapai target minimal {{ $kpi['target_min'] }}.
        @else
            Target minimal tercapai — kejar {{ $kpi['target_max'] }} biar maksimal.
        @endif
    </p>
</div>

{{-- Pengingat posting --}}
@if ($overdue->isNotEmpty() || $dueToday->isNotEmpty())
<div class="card highlight">
    <span class="card-title"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>Pengingat Posting</span>
    @foreach ($overdue as $c)
        <div class="row between list-row">
            <span><span class="badge overdue">Terlewat</span> <strong>{{ $c->title }}</strong>
                <span class="muted">{{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }} • jadwal {{ $c->scheduled_at->translatedFormat('l, d M H:i') }}</span></span>
            <span class="row">
                <a class="btn small ghost" href="{{ route('marketing.contents.edit', $c) }}">Edit</a>
                <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
            </span>
        </div>
    @endforeach
    @foreach ($dueToday as $c)
        <div class="row between list-row">
            <span><span class="badge scheduled">Hari ini {{ $c->scheduled_at->format('H:i') }}</span> <strong>{{ $c->title }}</strong>
                <span class="muted">{{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }}</span></span>
            <span class="row">
                <a class="btn small ghost" href="{{ route('marketing.contents.edit', $c) }}">Edit</a>
                <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
            </span>
        </div>
    @endforeach
</div>
@endif

{{-- Kalender sebulan --}}
<details class="card" id="kalender-bulanan" open>
    <summary>Kalender {{ $monthLabel }}</summary>
    <div style="overflow-x:auto" tabindex="0" role="region" aria-label="Kalender bulanan">
    <table class="cal" style="margin-top:10px;min-width:640px">
        <tr><th>Sen</th><th>Sel</th><th>Rab</th><th>Kam</th><th>Jum</th><th>Sab</th><th>Min</th></tr>
        @php $day = 1; $cells = ($firstWeekday - 1) + $daysInMonth; $weeks = (int) ceil($cells / 7); @endphp
        @for ($w = 0; $w < $weeks; $w++)
            <tr>
            @for ($d = 1; $d <= 7; $d++)
                @php $cellDay = $w * 7 + $d - ($firstWeekday - 1); @endphp
                @if ($cellDay < 1 || $cellDay > $daysInMonth)
                    <td style="background:rgba(11,60,90,.04)"></td>
                @else
                    <td class="{{ $month === now()->format('Y-m') && $cellDay === (int) now()->format('j') ? 'today' : '' }}">
                        <span class="daynum">{{ $cellDay }}</span>
                        @foreach (($byDay[$cellDay] ?? collect()) as $c)
                            <a class="chip {{ $c->status === 'posted' ? 'posted' : ($c->isOverdue() ? 'overdue' : '') }}"
                               href="{{ route('marketing.contents.edit', $c) }}"
                               title="{{ $c->title }} — {{ $c->platform }} ({{ $c->statusLabel() }})">
                                {{ $c->calendarDate()?->format('H:i') }} {{ $c->title }}
                            </a>
                        @endforeach
                        <a href="{{ route('marketing.contents.create', ['date' => $month.'-'.str_pad($cellDay, 2, '0', STR_PAD_LEFT)]) }}"
                           style="font-size:13px;display:inline-flex;align-items:center;min-height:32px">+ konten</a>
                    </td>
                @endif
            @endfor
            </tr>
        @endfor
    </table>
    </div>
</details>
<script>
if (window.matchMedia('(max-width: 680px)').matches) {
    document.getElementById('kalender-bulanan').open = false;
}
</script>

{{-- Filter + daftar --}}
<form method="GET" class="card">
    <input type="hidden" name="month" value="{{ $month }}">
    <div class="row">
        <select name="platform" style="width:auto">
            <option value="">Semua platform</option>
            @foreach (\App\Models\ContentItem::PLATFORMS as $p)
                <option value="{{ $p }}" @selected($platform === $p)>{{ $p }}</option>
            @endforeach
        </select>
        <select name="status" style="width:auto">
            <option value="">Semua status</option>
            @foreach (\App\Models\ContentItem::STATUSES as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn small" type="submit">Filter</button>
    </div>
</form>

<h2>Agenda dan Daftar Konten {{ $monthLabel }}</h2>
@forelse ($contents->concat($unscheduled) as $c)
    <div class="card content-card">
        <div class="row between">
            <div>
                <strong>{{ $c->title }}</strong>
                <span class="badge {{ $c->status }}">{{ $c->status === 'draft' ? ($c->calendarDate() ? 'Draft — ada jadwal, belum masuk KPI' : 'Draft — belum terjadwal, belum masuk KPI') : $c->statusLabel() }}</span>
                @if ($c->isOverdue()) <span class="badge overdue">Terlewat</span> @endif
                <div class="muted">
                    {{ $c->platform }}{{ $c->format ? ' • '.$c->format : '' }}
                    @if ($c->scheduled_at) • jadwal {{ $c->scheduled_at->translatedFormat('l, d M Y H:i') }} @endif
                    @if ($c->posted_at) • terposting {{ $c->posted_at->translatedFormat('d M Y H:i') }} @endif
                    @if (! $c->calendarDate()) • belum dijadwalkan (tidak masuk KPI bulan ini) @endif
                </div>
            </div>
            <span class="row">
                @if ($c->post_url) <a class="btn small ghost" href="{{ $c->post_url }}" target="_blank" rel="noopener">Lihat Postingan</a> @endif
                <a class="btn small ghost" href="{{ route('marketing.contents.edit', $c) }}">Edit</a>
                @if ($c->status !== 'posted')
                    <form method="POST" action="{{ route('marketing.contents.markPosted', $c) }}">@csrf<button class="btn small" type="submit">Tandai Terposting</button></form>
                @endif
            </span>
        </div>
        @if ($c->status === 'posted')
            <div class="money">
                <span>Views <b>{{ number_format($c->views, 0, ',', '.') }}</b></span>
                <span>Engagement <b>{{ number_format($c->engagement(), 0, ',', '.') }}</b></span>
                <span>Follower baru <b>{{ number_format($c->new_followers, 0, ',', '.') }}</b></span>
            </div>
        @endif
        @if ($c->caption)
            <details><summary>Caption</summary><pre class="report">{{ $c->caption }}</pre></details>
        @endif
    </div>
@empty
    <div class="card empty">
        <div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3.5" y="5" width="17" height="16" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg></div>
        <strong>Belum ada konten bulan ini</strong>
        <p class="muted">Tambah konten baru, atau ambil dari Bank Ide &amp; Hook.</p>
        <a class="btn yellow" href="{{ route('marketing.contents.create') }}">Tambah Konten</a>
    </div>
@endforelse
@endsection
