@extends('layouts.app')
@section('title', 'Keuangan')
@section('content')
@php
    use App\Support\Rupiah;
    $ringkasan = $data['ringkasan'];
    $peserta = $data['peserta'];
    $maksBulan = max(1, collect($data['bulanan'])->max(fn ($b) => abs($b['uang_masuk'])));
    $maksMetode = max(1, collect($data['metode'])->max('total') ?? 1);
@endphp

<style>
    .fin-chart{display:flex;align-items:flex-end;gap:6px;height:170px;padding-top:8px}
    .fin-col{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;min-width:0}
    .fin-bar{width:100%;max-width:44px;border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,#00AAFF,#0077C8);min-height:3px}
    .fin-bar.neg{background:linear-gradient(180deg,#FFBC11,#E09A00)}
    .fin-val{font-size:10.5px;font-weight:700;color:var(--navy);white-space:nowrap;margin-bottom:4px}
    .fin-lbl{font-size:11px;color:var(--muted);margin-top:6px;white-space:nowrap}
    .fin-row{display:flex;align-items:center;gap:12px;padding:10px 0;border-bottom:1px solid rgba(0,119,200,.10)}
    .fin-row:last-child{border-bottom:0}
    .fin-track{flex:1;height:10px;border-radius:99px;background:rgba(0,170,255,.12);overflow:hidden;min-width:60px}
    .fin-fill{height:100%;border-radius:99px;background:linear-gradient(90deg,#00AAFF,#0077C8)}
    .fin-legend{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:10px;font-size:12px;color:var(--muted)}
    .fin-swatch{display:inline-block;width:12px;height:12px;border-radius:3px;margin-right:6px;vertical-align:-1px}
    @media (max-width:640px){
        .fin-chart{height:150px;gap:3px}
        /* Nilai bulan tetap tampil di mobile, teks kecil & boleh
           membungkus (mis. "12,5" / "jt") biar muat 320-360px. */
        .fin-val{font-size:8px;line-height:1.15;white-space:normal;text-align:center;word-break:break-word}
        .fin-lbl{font-size:9px}
    }
    @media (max-width:480px){
        /* Baris metode bayar jadi dua baris: nama + nominal di atas,
           track bar full-width di bawah. */
        .fin-method{flex-wrap:wrap;row-gap:6px}
        .fin-method-name{flex:1 1 auto;width:auto !important;order:1}
        .fin-method-total{order:2;margin-left:auto}
        .fin-method .fin-track{order:3;flex:1 1 100%}
    }
</style>

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Operasional</span>
        <h1>Keuangan</h1>
        <p class="muted">Uang pembayaran peserta trip: masuk per bulan, sisa belum lunas per trip, dan rekap metode bayar. Dihitung dari data asli di server.</p>
    </div>
</div>

<div class="grid">
    <div class="stat"><div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($ringkasan['uang_masuk']) }}</div></div>
    <div class="stat"><div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($ringkasan['belum_lunas']) }}</div></div>
    <div class="stat"><div class="label">Peserta sudah DP</div><div class="value">{{ $peserta['sudah_dp']['nama'] }}<small>nama · {{ $peserta['sudah_dp']['orang'] }} org</small></div></div>
    <div class="stat"><div class="label">Peserta lunas</div><div class="value">{{ $peserta['lunas']['nama'] }}<small>nama · {{ $peserta['lunas']['orang'] }} org</small></div></div>
    <div class="stat"><div class="label">Peserta belum DP</div><div class="value">{{ $peserta['belum_dp']['nama'] }}<small>nama · {{ $peserta['belum_dp']['orang'] }} org</small></div></div>
    <div class="stat"><div class="label">Jumlah trip</div><div class="value">{{ $ringkasan['jumlah_trip'] }}</div></div>
</div>

<div class="card">
    <div class="card-title">Uang Masuk per Bulan</div>
    <p class="muted">12 bulan terakhir, bersih setelah refund yang dicatat pada bulan yang sama.</p>
    <div class="fin-chart" role="img" aria-label="Grafik uang masuk per bulan">
        @foreach ($data['bulanan'] as $b)
            <div class="fin-col" title="{{ $b['label'] }}: {{ Rupiah::format($b['uang_masuk']) }}">
                <div class="fin-val">{{ $b['uang_masuk'] === 0 ? '0' : number_format($b['uang_masuk'] / 1000000, 1, ',', '.').' jt' }}</div>
                <div class="fin-bar {{ $b['uang_masuk'] < 0 ? 'neg' : '' }}" style="height:{{ max(2, round(abs($b['uang_masuk']) / $maksBulan * 100)) }}%"></div>
                <div class="fin-lbl">{{ $b['label_pendek'] }}</div>
            </div>
        @endforeach
    </div>
    <div class="fin-legend">
        <span><span class="fin-swatch" style="background:linear-gradient(180deg,#00AAFF,#0077C8)"></span>Uang masuk bersih</span>
        <span><span class="fin-swatch" style="background:linear-gradient(180deg,#FFBC11,#E09A00)"></span>Kuning = refund lebih besar dari pembayaran bulan itu (bersihnya negatif)</span>
    </div>
</div>

<div class="card">
    <div class="card-title">Belum Lunas per Trip</div>
    @forelse ($data['per_trip'] as $t)
        <div class="fin-row">
            <div style="flex:2;min-width:0">
                <strong>{{ $t['nama'] }}</strong>
                <div class="muted">{{ $t['tanggal_label'] }} · Belum DP {{ $t['belum_dp'] }} · Sudah DP {{ $t['sudah_dp'] }} · Lunas {{ $t['lunas'] }}</div>
            </div>
            <strong style="white-space:nowrap">{{ Rupiah::format($t['belum_lunas']) }}</strong>
            <a class="btn ghost small" href="{{ route('trips.show', $t['trip_id']) }}">Buka</a>
        </div>
    @empty
        <p class="muted">Tidak ada sisa belum lunas. Semua peserta trip aktif sudah lunas.</p>
    @endforelse
</div>

<div class="card">
    <div class="card-title">Rekap per Metode Bayar</div>
    <p class="muted">Dari metode yang tercatat pada tiap pembayaran peserta. Refund tidak masuk rekap ini karena metode refund tidak tercatat.</p>
    @forelse ($data['metode'] as $m)
        <div class="fin-row fin-method">
            <div class="fin-method-name" style="width:130px;min-width:0"><strong>{{ $m['metode'] }}</strong><div class="muted">{{ $m['transaksi'] }} transaksi</div></div>
            <div class="fin-track"><div class="fin-fill" style="width:{{ max(2, round($m['total'] / $maksMetode * 100)) }}%"></div></div>
            <strong class="fin-method-total" style="white-space:nowrap">{{ Rupiah::format($m['total']) }}</strong>
        </div>
    @empty
        <p class="muted">Belum ada pembayaran peserta yang tercatat.</p>
    @endforelse
</div>
@endsection
