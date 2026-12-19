@extends('layouts.app')
@section('title', 'Strategi Mingguan — Digital Marketing')
@section('content')

<div class="row between">
    <div>
        <span class="eyebrow">Digital Marketing</span>
        <h1>🎯 Strategi Mingguan</h1>
        <p class="muted">Minggu {{ $s['week_label'] }} • rekomendasi konten, jam posting terbaik, format yang lagi jalan, ide hook tren wisata</p>
    </div>
    <a class="btn ghost" href="{{ route('marketing.index') }}">← Pusat Konten</a>
</div>

<div class="card">
    <div class="row between">
        <strong>Minggu ini</strong>
        <span class="badge scheduled">{{ $s['this_week']['scheduled'] }} rencana • {{ $s['this_week']['posted'] }} terposting</span>
    </div>
    <p class="muted" style="margin:8px 0 0">
        KPI bulan ini: <b>{{ $s['this_week']['kpi_posted'] }}/{{ $s['this_week']['kpi_target_min'] }}–{{ $s['this_week']['kpi_target_max'] }}</b>
        @if ($s['this_week']['kpi_remaining'] > 0)
            (kurang {{ $s['this_week']['kpi_remaining'] }} ke target minimal)
        @else
            (target minimal tercapai 🎉)
        @endif
        • Hari ini: {{ $s['this_week']['due_today'] }} • Terlewat: {{ $s['this_week']['overdue'] }}
        • Ide baru di Bank Ide: {{ $s['this_week']['ideas_new'] }}
    </p>
    <p class="muted" style="margin:6px 0 0;font-size:12.5px">{{ $s['data_basis'] }} Data per {{ \Illuminate\Support\Carbon::parse($s['generated_at'])->translatedFormat('l, d M Y H:i') }} WIB.</p>
</div>

<div class="card">
    <span class="card-title">📌 Rekomendasi Konten Minggu Ini</span>
    @forelse ($s['recommendations'] as $r)
        <div class="list-row" style="padding:10px 0">
            <span class="badge {{ $r['priority'] === 'tinggi' ? 'overdue' : ($r['priority'] === 'sedang' ? 'scheduled' : 'draft') }}">{{ ucfirst($r['priority']) }}</span>
            <strong>{{ $r['title'] }}</strong>
            <div class="muted" style="margin-top:3px">{{ $r['detail'] }}</div>
        </div>
    @empty
        <p class="muted" style="margin:8px 0 0">Belum ada rekomendasi minggu ini. Isi kalender konten dulu, nanti rekomendasinya muncul di sini.</p>
    @endforelse
</div>

<div class="card">
    <span class="card-title">⏰ Jam Posting Terbaik (WIB)</span>
    @forelse ($s['best_times'] as $j)
        <div class="row between list-row" style="padding:10px 0">
            <span><strong>{{ $j['platform'] }}</strong>
                <span class="muted">• {{ $j['basis'] }}</span></span>
            <span class="badge scheduled">{{ implode(' & ', $j['windows']) }}</span>
        </div>
    @empty
        <p class="muted" style="margin:8px 0 0">Belum ada data jam posting. Setelah ada konten terposting, jam terbaiknya dihitung dari performa aslinya.</p>
    @endforelse
</div>

<div class="card">
    <span class="card-title">📈 Format yang Lagi Jalan</span>
    @forelse ($s['formats'] as $f)
        <div class="list-row" style="padding:10px 0">
            <strong>{{ $f['format'] }}</strong>
            @if ($f['posts'] > 0)
                <span class="muted">• {{ $f['posts'] }} konten • rata-rata {{ number_format($f['avg_views'], 0, ',', '.') }} views • {{ number_format($f['avg_engagement'], 0, ',', '.') }} engagement</span>
            @else
                <span class="muted">• {{ $f['basis'] }}</span>
            @endif
            <div class="muted" style="margin-top:3px">{{ $f['verdict'] }}</div>
        </div>
    @empty
        <p class="muted" style="margin:8px 0 0">Belum ada data format. Posting beberapa konten dulu, format yang lagi jalan bakal kelihatan di sini.</p>
    @endforelse
</div>

<div class="card">
    <span class="card-title">🪝 Ide Hook Tren Wisata Minggu Ini</span>
    @forelse ($s['hooks'] as $h)
        <div class="list-row" style="padding:10px 0">
            <strong>“{{ $h['hook'] }}”</strong>
            <span class="badge scheduled">{{ $h['format'] }}</span>
            <span class="muted">{{ $h['source'] }}</span>
            <div class="muted" style="margin-top:3px">{{ $h['angle'] }}</div>
            <div style="margin-top:8px">
                <a class="btn small" href="{{ route('marketing.contents.create', ['title' => $h['hook'], 'idea' => 'Hook: '.$h['hook']."\n".'Angle: '.$h['angle'].' (format: '.$h['format'].')']) }}">Jadikan Konten</a>
            </div>
        </div>
    @empty
        <p class="muted" style="margin:8px 0 0">Belum ada ide hook minggu ini. Cek lagi minggu depan, atau simpan hook sendiri di Bank Ide.</p>
    @endforelse
    <div class="row" style="margin-top:12px">
        <a class="btn small" href="{{ route('marketing.contents.create') }}">+ Jadikan Konten</a>
        <a class="btn small yellow" href="{{ route('marketing.ideas.index') }}">Bank Ide &amp; Hook</a>
    </div>
</div>

@endsection
