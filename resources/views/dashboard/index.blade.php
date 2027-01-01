@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
@php
    use App\Support\Rupiah;
    // Kartu dashboard mengikuti menu user ini (MenuCatalog yang sama
    // dengan sidebar/dock + Settings), bukan daftar hardcoded:
    // menu utama pilihan user tampil dulu, sisanya di bawah.
    $dashUser = auth()->user();
    $dashItems = \App\Support\MenuCatalog::allowedFor($dashUser);
    $dashMainKeys = array_values(array_filter(
        \App\Support\MenuCatalog::mainKeysFor($dashUser),
        fn ($key) => $key !== 'dashboard' && isset($dashItems[$key])
    ));
    $dashMoreKeys = array_values(array_filter(
        \App\Support\MenuCatalog::moreKeysFor($dashUser),
        fn ($key) => $key !== 'dashboard' && isset($dashItems[$key])
    ));
    $dashDescriptions = [
        'trips' => 'Peserta, kursi & pembayaran · '.$tripCount.' trip',
        'guidebooks' => 'Panduan peserta siap cetak · '.$guidebookCount.' buku',
        'pantau' => 'Lihat lokasi tim, SOS & biaya lapangan',
        'packages' => 'Susun paket & hitung harga · '.$packageCount.' paket',
        'keuangan' => 'Uang masuk & belum lunas',
        'notifications' => $unreadNotifications > 0 ? $unreadNotifications.' belum dibaca' : 'Tidak ada yang baru',
        'invoice' => 'Invoice peserta & lanjutan',
        'invoice-advance' => 'Invoice bebas untuk klien & vendor',
        'penawaran' => 'Estimasi harga untuk calon peserta',
        'trash' => 'Pulihkan data yang terhapus',
        'settings' => 'Audit, cadangan, sesi, pengingat, kata sandi',
        'marketing' => 'Konten & jadwal posting',
        'ideas' => 'Kumpulan ide konten',
        'strategy' => 'Strategi mingguan',
        'report' => 'Laporan marketing',
    ];
    $dashLabels = ['packages' => 'Buat Paket · Elena', 'invoice' => 'Invoice'];
@endphp

<div class="page-head">
    <div class="page-head-text">
        <span class="eyebrow">Barokah Tour Indonesia</span>
        <h1>Halo, {{ auth()->user()->name }}</h1>
        {{-- Angka di bawah adalah total keseluruhan, bukan hanya hari ini. --}}
        <p class="muted">Ringkasan Admin keseluruhan (semua trip). Mulai dari tindakan di bawah untuk pekerjaan hari ini.</p>
    </div>
    <a class="btn" href="{{ route('trips.create') }}">+ Trip Baru</a>
</div>

<section class="ops-quick" aria-labelledby="ops-quick-title">
    <h2 id="ops-quick-title">Mulai kerja hari ini</h2>
    <div class="ops-quick-grid">
        @if (isset($dashItems['trips']))
            <a class="btn ghost" href="{{ route('trips.index', ['period' => 'upcoming']) }}"><strong>Kelola trip &amp; peserta</strong><small>Cari perjalanan, tambah peserta, pilih kursi</small></a>
        @endif
        @if (isset($dashItems['invoice']))
            <a class="btn ghost" href="{{ route('invoices.dashboard') }}"><strong>Catat pembayaran</strong><small>Cari nama peserta &amp; sisa tagihan</small></a>
        @endif
        @if (isset($dashItems['invoice-advance']))
            <a class="btn ghost" href="{{ route('invoices.advance.create') }}"><strong>Buat invoice klien</strong><small>Untuk sewa bus, event, dan jasa lain</small></a>
        @endif
        @if (isset($dashItems['pantau']))
            <a class="btn ghost" href="{{ route($dashItems['pantau']['route']) }}"><strong>Pantau lapangan</strong><small>Lokasi tim dan pemberitahuan darurat</small></a>
        @endif
    </div>
</section>

<section class="card ops-today" aria-labelledby="ops-today-title">
    <div class="row between">
        <h2 id="ops-today-title" style="margin:0">Keberangkatan Terdekat</h2>
        <a class="btn ghost small" href="{{ route('trips.index', ['period' => 'upcoming']) }}">Lihat semua</a>
    </div>
    @forelse ($upcomingTrips as $trip)
        <div class="ops-upcoming-row">
            <div>
                <strong>{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('D, d M Y') }} · {{ $trip->seatsTaken() }}/{{ $trip->seat_quota }} kursi terisi · sisa {{ $trip->seatsLeft() }}</div>
            </div>
            <a class="btn ghost small" href="{{ route('trips.show', $trip) }}">Buka Manifest</a>
        </div>
    @empty
        <p class="muted">Belum ada keberangkatan terdekat. Tidak ada trip dengan tanggal keberangkatan mulai hari ini.</p>
    @endforelse
</section>

<h2>Ringkasan keseluruhan</h2>
<div class="grid dash-stats dashboard-metrics" aria-label="Ringkasan Admin keseluruhan">
    <div class="stat dashboard-metric">
        <span class="metric-icon metric-green" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="12" rx="2"/><path d="M3 10h18M7 14h4"/></svg></span>
        <div class="label">Total uang masuk</div><div class="value">{{ Rupiah::format($totalMoneyIn) }}</div>
        <p class="metric-note">Pembayaran yang diterima</p>
    </div>
    <div class="stat dashboard-metric">
        <span class="metric-icon metric-amber" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
        <div class="label">Total belum lunas</div><div class="value">{{ Rupiah::format($totalOutstanding) }}</div>
        <p class="metric-note">Sisa tagihan peserta</p>
    </div>
    <div class="stat dashboard-metric">
        <span class="metric-icon metric-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="17" rx="3"/><path d="M5 11h14M8 20v1m8-1v1M8 15h1m6 0h1"/></svg></span>
        <div class="label">Jumlah trip (total)</div><div class="value">{{ $tripCount }}</div>
        <p class="metric-note">Seluruh trip tercatat</p>
    </div>
    <div class="stat dashboard-metric">
        <span class="metric-icon metric-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>
        <div class="label">Notifikasi belum dibaca</div><div class="value">{{ $unreadNotifications }}</div>
        <p class="metric-note">Pemberitahuan baru</p>
    </div>
</div>

@php
    // Grafik keuangan beranda: angka dari FinanceDashboard::beranda()
    // (query yang sama dengan halaman Keuangan, data pembayaran
    // peserta trip aktif apa adanya — tidak ada angka karangan).
    $finBulanan = $finance['bulanan'];
    $finPeserta = $finance['peserta'];
    $finMasuk = $totalMoneyIn;
    $finBelum = $totalOutstanding;
    $finTotalTagihan = max(0, $finMasuk) + max(0, $finBelum);
    $finPersenTerkumpul = $finTotalTagihan > 0
        ? (int) round(max(0, $finMasuk) / $finTotalTagihan * 100) : 0;
    $finMaksPos = max(0, collect($finBulanan)->max('uang_masuk') ?? 0);
    $finMaksNeg = max(0, -1 * (collect($finBulanan)->min('uang_masuk') ?? 0));
    $finRentang = max(1, $finMaksPos + $finMaksNeg);
    // Garis nol (% dari bawah): naik hanya bila ada bulan negatif
    // (refund lebih besar dari pembayaran bulan itu).
    $finGarisNol = round($finMaksNeg / $finRentang * 100, 2);
    $finPuncak = collect($finBulanan)->sortByDesc('uang_masuk')->first();
    $finBulanIni = $finBulanan[11] ?? null;
    $finRingkas = function (int $nilai): string {
        $abs = abs($nilai);
        $tanda = $nilai < 0 ? '-' : '';
        if ($abs >= 1000000) {
            return $tanda.number_format($abs / 1000000, 1, ',', '.').' jt';
        }
        if ($abs >= 1000) {
            return $tanda.number_format($abs / 1000, 0, ',', '.').' rb';
        }

        return $tanda.$abs;
    };
    $finStatusMaks = max(1, $finPeserta['belum_dp']['nama'], $finPeserta['sudah_dp']['nama'], $finPeserta['lunas']['nama']);
    $finStatus = [
        ['label' => 'Belum DP', 'data' => $finPeserta['belum_dp'], 'kelas' => 'amber'],
        ['label' => 'Sudah DP', 'data' => $finPeserta['sudah_dp'], 'kelas' => 'azure'],
        ['label' => 'Lunas', 'data' => $finPeserta['lunas'], 'kelas' => 'green'],
    ];
@endphp

<style>
    /* Grafik keuangan beranda (DASH-FIN v1): tren bulanan + donut
       terkumpul vs belum lunas + status peserta. Warna teks memakai
       variabel tema agar terbaca di terang & gelap lembut. */
    .dashboard-metrics .dashboard-metric{padding:18px;display:flex;flex-direction:column;gap:5px;min-width:0}
    .dashboard-metrics .metric-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:12px;margin-bottom:7px}
    .dashboard-metrics .metric-icon svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
    .dashboard-metrics .metric-green{background:#E4F6ED;color:#0B7650}
    .dashboard-metrics .metric-amber{background:#FFF2D5;color:#855C00}
    .dashboard-metrics .metric-blue{background:#E2F3FC;color:#00629E}
    .dashboard-metrics .stat .label::before{display:none}
    .dashboard-metrics .stat .value{margin:0;overflow-wrap:anywhere}
    .dashboard-metrics .metric-note{font-size:11.5px;color:var(--muted);margin:0;line-height:1.4}
    html[data-theme="dark"] .dashboard-metrics .metric-green{background:#174D3F;color:#A9EACF}
    html[data-theme="dark"] .dashboard-metrics .metric-amber{background:#57430D;color:#FFDA80}
    html[data-theme="dark"] .dashboard-metrics .metric-blue{background:#205272;color:#C6ECFF}
    @media(max-width:700px){
        .dashboard-metrics .dashboard-metric{padding:13px;gap:5px}
        .dashboard-metrics .metric-icon{width:35px;height:35px;margin-bottom:3px}
        .dashboard-metrics .metric-note{font-size:10px}
    }
    .dash-fin{padding:22px}
    .dash-fin-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap}
    .dash-fin-head .muted{margin:4px 0 0}
    .dash-fin-grid{display:grid;grid-template-columns:minmax(0,1fr) 250px;gap:26px;margin-top:18px;align-items:start}
    .dash-fin-chart{position:relative;padding-left:48px}
    .dash-fin-plot{position:relative;height:208px}
    .dash-fin-gridline{position:absolute;left:0;right:0;border-top:1px dashed rgba(0,105,170,.20)}
    .dash-fin-gridline.zero{border-top:1.5px solid rgba(0,105,170,.42)}
    .dash-fin-y{position:absolute;left:-48px;width:40px;text-align:right;transform:translateY(-50%);
        font-size:10.5px;font-weight:600;color:var(--muted);font-variant-numeric:tabular-nums;white-space:nowrap}
    .dash-fin-cols{position:absolute;inset:0;display:flex;gap:4px}
    .dash-fin-col{position:relative;flex:1;min-width:0}
    .dash-fin-bar{position:absolute;left:50%;transform:translateX(-50%);width:min(34px,72%);
        bottom:var(--base);height:var(--h);min-height:3px;border-radius:8px 8px 3px 3px;
        background:linear-gradient(180deg,#33BEFF,#0077CC);
        box-shadow:0 6px 16px rgba(0,140,220,.30),inset 0 1px 0 rgba(255,255,255,.55);
        transition:filter .2s var(--ease)}
    .dash-fin-col:hover .dash-fin-bar,.dash-fin-col:focus-visible .dash-fin-bar{filter:brightness(1.12) saturate(1.1)}
    .dash-fin-bar.neg{bottom:calc(var(--base) - var(--h));border-radius:3px 3px 8px 8px;
        background:linear-gradient(180deg,#FFBC11,#E09A00);box-shadow:0 6px 16px rgba(224,154,0,.30)}
    .dash-fin-bar.current{background:linear-gradient(180deg,#006BA5,#004D73);
        box-shadow:0 4px 12px #006BA526}
    .dash-fin-val{position:absolute;left:50%;transform:translateX(-50%);white-space:nowrap;
        font-size:10.5px;font-weight:800;color:var(--navy);font-variant-numeric:tabular-nums;
        opacity:0;transition:opacity .18s var(--ease);pointer-events:none}
    .dash-fin-col:hover .dash-fin-val,.dash-fin-col:focus-visible .dash-fin-val,
    .dash-fin-val.always{opacity:1}
    .dash-fin-months{display:flex;gap:4px;margin-top:8px}
    .dash-fin-months span{flex:1;min-width:0;text-align:center;font-size:10.5px;font-weight:600;
        color:var(--muted);white-space:nowrap;overflow:hidden}
    .dash-fin-months span.current{color:var(--navy);font-weight:800}
    .dash-fin-legend{display:flex;flex-wrap:wrap;gap:6px 16px;margin-top:12px;font-size:12px;color:var(--muted)}
    .dash-fin-swatch{display:inline-block;width:12px;height:12px;border-radius:3px;margin-right:6px;vertical-align:-1px}
    .dash-fin-side{display:flex;flex-direction:column;gap:16px}
    .dash-fin-donut-wrap{display:flex;align-items:center;gap:16px}
    .dash-fin-donut{position:relative;flex:0 0 auto;width:118px;height:118px;border-radius:50%;
        background:conic-gradient(#00AAFF 0 var(--pct),#FFBC11 var(--pct) 100%);
        box-shadow:0 14px 30px rgba(0,105,170,.22),inset 0 1px 0 rgba(255,255,255,.5)}
    .dash-fin-donut.is-empty{background:#D5E2EB;box-shadow:none}
    html[data-theme="dark"] .dash-fin-donut.is-empty{background:#365D74}
    .dash-fin-donut::after{content:"";position:absolute;inset:15px;border-radius:50%;background:#EFF8FF;
        box-shadow:inset 0 2px 10px rgba(0,105,170,.16)}
    html[data-theme="dark"] .dash-fin-donut::after{background:#4A7599}
    .dash-fin-donut-center{position:absolute;inset:0;z-index:1;display:flex;flex-direction:column;
        align-items:center;justify-content:center;text-align:center}
    .dash-fin-donut-center b{font-size:24px;font-weight:800;letter-spacing:-.03em;color:var(--navy);
        font-variant-numeric:tabular-nums;line-height:1}
    .dash-fin-donut-center small{font-size:10px;font-weight:700;letter-spacing:.1em;
        text-transform:uppercase;color:var(--muted);margin-top:3px}
    .dash-fin-amounts{display:flex;flex-direction:column;gap:9px;min-width:0}
    .dash-fin-amounts .row-amount{display:flex;align-items:baseline;gap:7px;flex-wrap:wrap}
    .dash-fin-amounts b{font-size:15.5px;color:var(--navy);font-variant-numeric:tabular-nums;white-space:nowrap}
    .dash-fin-amounts small{font-size:11.5px;color:var(--muted)}
    .dash-fin-status{display:flex;flex-direction:column;gap:9px}
    .dash-fin-status-row{display:grid;grid-template-columns:74px 1fr auto;align-items:center;gap:10px;
        font-size:12.5px;color:var(--muted)}
    .dash-fin-status-row b{color:var(--navy);font-variant-numeric:tabular-nums;white-space:nowrap}
    .dash-fin-track{height:9px;border-radius:99px;background:rgba(0,105,170,.13);overflow:hidden}
    html[data-theme="dark"] .dash-fin-track{background:rgba(255,255,255,.20)}
    .dash-fin-fill{height:100%;border-radius:99px}
    .dash-fin-fill.amber{background:linear-gradient(90deg,#FFBC11,#F59E0B)}
    .dash-fin-fill.azure{background:linear-gradient(90deg,#33BEFF,#0077CC)}
    .dash-fin-fill.green{background:linear-gradient(90deg,#34D399,#059669)}
    .dash-fin-note{margin:14px 0 0;font-size:12px;color:var(--muted)}
    @media (max-width:900px){
        .dash-fin-grid{grid-template-columns:1fr;gap:20px}
        .dash-fin-side{flex-direction:row;flex-wrap:wrap;align-items:center}
        .dash-fin-status{flex:1 1 240px}
    }
    /* AUDIT v13 grafik: tiap batang tab-stop bernama (aria-label),
       tap di HP menampilkan nominal persis, batang mode gelap
       terang bertepi agar terlihat di kartu slate pekat. */
    .dash-fin-col{cursor:pointer;border-radius:10px}
    .dash-fin-col:focus-visible{outline:3px solid #005E94;outline-offset:2px}
    html[data-theme="dark"] .dash-fin-col:focus-visible{outline-color:#FFBC11}
    .dash-fin-col.tapped .dash-fin-val{opacity:1;background:#06283F;color:#fff;
        padding:3px 8px;border-radius:999px;z-index:2;box-shadow:0 6px 16px rgba(6,40,63,.35)}
    .dash-fin-col.tapped .dash-fin-bar{filter:brightness(1.15) saturate(1.12)}
    html[data-theme="dark"] .dash-fin-bar{
        background:linear-gradient(180deg,#7FD4FF,#00AAFF 55%,#0077CC);
        border:1px solid rgba(255,255,255,.55);
        box-shadow:0 6px 16px rgba(0,170,255,.45),inset 0 1px 0 rgba(255,255,255,.7)}
    html[data-theme="dark"] .dash-fin-bar.current{
        background:linear-gradient(180deg,#BDE9FF,#63CFFF 55%,#008ACD)}
    html[data-theme="dark"] .dash-fin-bar.neg{
        background:linear-gradient(180deg,#FFE29A,#FFBC11);border-color:rgba(255,255,255,.55)}
    html[data-theme="dark"] .dash-fin-gridline{border-top-color:rgba(190,228,250,.38)}
    html[data-theme="dark"] .dash-fin-gridline.zero{border-top-color:rgba(255,255,255,.65)}
    html[data-theme="dark"] .dash-fin-y,html[data-theme="dark"] .dash-fin-months span,
    html[data-theme="dark"] .dash-fin-legend,html[data-theme="dark"] .dash-fin-note,
    html[data-theme="dark"] .dash-fin-status-row{color:#D9EAF4}
    html[data-theme="dark"] .dash-fin-months span.current,
    html[data-theme="dark"] .dash-fin-val,html[data-theme="dark"] .dash-fin-amounts b,
    html[data-theme="dark"] .dash-fin-status-row b,
    html[data-theme="dark"] .dash-fin-donut-center b{color:#FFFFFF}
    html[data-theme="dark"] .dash-fin-donut::after{background:#1E4462}
    html[data-theme="dark"] .dash-fin-donut-center small{color:#D9EAF4}
    html[data-theme="dark"] .dash-fin-track{background:rgba(255,255,255,.24)}
    @media (max-width:560px){
        .dash-fin{padding:18px 14px}
        .dash-fin-chart{padding-left:40px}
        .dash-fin-y{left:-40px;width:33px;font-size:9.5px}
        .dash-fin-plot{height:176px}
        .dash-fin-cols,.dash-fin-months{gap:2px}
        .dash-fin-months span{font-size:9.5px}
        .dash-fin-val{font-size:9.5px}
        .dash-fin-donut{width:104px;height:104px}
    }
</style>

<section class="card dash-fin" aria-labelledby="dash-fin-title">
    <div class="dash-fin-head">
        <div>
            <div class="card-title" id="dash-fin-title">Grafik Keuangan</div>
            <p class="muted">Uang masuk bersih 12 bulan terakhir dan sisa belum lunas, dari pembayaran peserta trip aktif.</p>
        </div>
        <a class="btn small ghost" href="{{ route('keuangan.index') }}">Lihat Keuangan</a>
    </div>

    <div class="dash-fin-grid">
        <div>
            <div class="dash-fin-chart" role="group"
                 aria-label="Grafik batang uang masuk bersih per bulan, 12 bulan terakhir. Bulan ini {{ $finBulanIni ? Rupiah::format($finBulanIni['uang_masuk']) : Rupiah::format(0) }}. Tertinggi {{ $finPuncak ? $finPuncak['label'].' '.Rupiah::format($finPuncak['uang_masuk']) : '-' }}. Total uang masuk {{ Rupiah::format($finMasuk) }}, belum lunas {{ Rupiah::format($finBelum) }}. Tab atau sentuh tiap batang untuk nominalnya.">
                <div class="dash-fin-plot" style="--base:{{ $finGarisNol }}%">
                    <div class="dash-fin-gridline" style="bottom:100%"><span class="dash-fin-y">{{ $finRingkas($finMaksPos) }}</span></div>
                    <div class="dash-fin-gridline" style="bottom:{{ round($finGarisNol + (100 - $finGarisNol) / 2, 2) }}%"><span class="dash-fin-y">{{ $finRingkas((int) round($finMaksPos / 2)) }}</span></div>
                    <div class="dash-fin-gridline zero" style="bottom:{{ $finGarisNol }}%"><span class="dash-fin-y">0</span></div>
                    <div class="dash-fin-cols">
                        @foreach ($finBulanan as $i => $b)
                            @php
                                $tinggi = round(abs($b['uang_masuk']) / $finRentang * 100, 2);
                                $negatif = $b['uang_masuk'] < 0;
                                $terkini = $i === 11;
                                $puncak = $finPuncak && $b['bulan'] === $finPuncak['bulan'] && $b['uang_masuk'] > 0;
                                $labelBawah = $negatif
                                    ? 'top:calc('.(100 - $finGarisNol).'% + '.$tinggi.'% + 4px)'
                                    : 'bottom:calc('.$finGarisNol.'% + '.$tinggi.'% + 4px)';
                            @endphp
                            <div class="dash-fin-col" tabindex="0" role="button" aria-pressed="false"
                                 aria-label="{{ $b['label'] }}: uang masuk bersih {{ Rupiah::format($b['uang_masuk']) }}{{ $b['refund'] > 0 ? ', pembayaran '.Rupiah::format($b['pembayaran']).', refund '.Rupiah::format($b['refund']) : '' }}{{ $terkini ? ', bulan ini' : '' }}"
                                 data-exact="{{ Rupiah::format($b['uang_masuk']) }}"
                                 data-short="{{ $finRingkas($b['uang_masuk']) }}"
                                 title="{{ $b['label'] }}: {{ Rupiah::format($b['uang_masuk']) }}{{ $b['refund'] > 0 ? ' (pembayaran '.Rupiah::format($b['pembayaran']).', refund '.Rupiah::format($b['refund']).')' : '' }}">
                                <span class="dash-fin-val{{ $terkini || $puncak ? ' always' : '' }}" aria-hidden="true" style="{{ $labelBawah }}">{{ $finRingkas($b['uang_masuk']) }}</span>
                                <div aria-hidden="true" class="dash-fin-bar{{ $negatif ? ' neg' : '' }}{{ $terkini && ! $negatif ? ' current' : '' }}"
                                     style="--h:{{ max(1.2, $tinggi) }}%"></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="dash-fin-months" aria-hidden="true">
                    @foreach ($finBulanan as $i => $b)
                        <span class="{{ $i === 11 ? 'current' : '' }}">{{ $b['label_pendek'] }}</span>
                    @endforeach
                </div>
            </div>
            <div class="dash-fin-legend">
                <span><span class="dash-fin-swatch" style="background:linear-gradient(180deg,#33BEFF,#0077CC)"></span>Uang masuk bersih</span>
                <span><span class="dash-fin-swatch" style="background:#006BA5"></span>Bulan ini</span>
                @if ($finMaksNeg > 0)
                    <span><span class="dash-fin-swatch" style="background:linear-gradient(180deg,#FFBC11,#E09A00)"></span>Kuning ke bawah = refund melebihi pembayaran bulan itu</span>
                @endif
            </div>
            {{-- Data yang sama dalam tabel untuk pembaca layar. --}}
            <div class="sr-only">
                <table>
                    <caption>Uang masuk bersih per bulan, 12 bulan terakhir</caption>
                    <thead><tr><th scope="col">Bulan</th><th scope="col">Uang masuk bersih</th></tr></thead>
                    <tbody>
                        @foreach ($finBulanan as $b)
                            <tr><th scope="row">{{ $b['label'] }}</th><td>{{ Rupiah::format($b['uang_masuk']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="dash-fin-side">
            <div class="dash-fin-donut-wrap">
                <div class="dash-fin-donut{{ $finTotalTagihan === 0 ? ' is-empty' : '' }}" style="--pct:{{ $finPersenTerkumpul }}%" role="img"
                     aria-label="{{ $finPersenTerkumpul }} persen terkumpul dari total tagihan peserta. Uang masuk {{ Rupiah::format($finMasuk) }}, belum lunas {{ Rupiah::format($finBelum) }}.">
                    <div class="dash-fin-donut-center"><b>{{ $finPersenTerkumpul }}%</b><small>Terkumpul</small></div>
                </div>
                <div class="dash-fin-amounts">
                    <div class="row-amount"><span class="dash-fin-swatch" style="background:#00AAFF"></span><b>{{ Rupiah::format($finMasuk) }}</b><small>uang masuk</small></div>
                    <div class="row-amount"><span class="dash-fin-swatch" style="background:#FFBC11"></span><b>{{ Rupiah::format($finBelum) }}</b><small>belum lunas</small></div>
                </div>
            </div>
            <div class="dash-fin-status" aria-label="Status pembayaran peserta">
                @foreach ($finStatus as $s)
                    <div class="dash-fin-status-row">
                        <span>{{ $s['label'] }}</span>
                        <span class="dash-fin-track"><span class="dash-fin-fill {{ $s['kelas'] }}" style="display:block;width:{{ $s['data']['nama'] > 0 ? max(2, round($s['data']['nama'] / $finStatusMaks * 100)) : 0 }}%"></span></span>
                        <b>{{ $s['data']['nama'] }} nama · {{ $s['data']['orang'] }} org</b>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <p class="dash-fin-note">Bersih setelah refund pada bulan yang sama. Arahkan kursor atau sentuh batang untuk nominal persisnya; rincian per trip dan metode bayar ada di halaman Keuangan.</p>
</section>

<script>
// Tap/klik/Enter pada batang grafik: nominal persis tampil
// (hover tidak ada di HP). Satu batang aktif dalam satu waktu.
(function () {
    var cols = document.querySelectorAll('.dash-fin-col');
    function toggle(col) {
        var was = col.classList.contains('tapped');
        cols.forEach(function (c) {
            c.classList.remove('tapped');
            c.setAttribute('aria-pressed', 'false');
            var v = c.querySelector('.dash-fin-val');
            if (v) v.textContent = c.dataset.short;
        });
        if (!was) {
            col.classList.add('tapped');
            col.setAttribute('aria-pressed', 'true');
            var val = col.querySelector('.dash-fin-val');
            if (val) val.textContent = col.dataset.exact;
        }
    }
    cols.forEach(function (col) {
        col.addEventListener('click', function () { toggle(col); });
        col.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault(); toggle(col);
            }
        });
    });
})();
</script>

<h2>Menu Utama</h2>
@if ($dashMainKeys === [] && $dashMoreKeys === [])
    <div class="card empty">
        <strong>Belum ada menu untuk akun ini</strong>
        <p class="muted">Menu belum diatur untuk role akunmu. Hubungi admin bila ini tidak seharusnya.</p>
    </div>
@else
    @if ($dashMainKeys !== [])
    <div class="menu-grid">
        @foreach ($dashMainKeys as $key)
            @php $item = $dashItems[$key]; @endphp
            <a class="menu-card flex items-center" href="{{ route($item['route']) }}">
                <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                <span class="menu-text"><strong>{{ $dashLabels[$key] ?? $item['label'] }}</strong><small>{{ $dashDescriptions[$key] ?? $item['label'] }}</small></span>
                @if ($key === 'notifications' && $unreadNotifications > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                <span class="menu-arrow" aria-hidden="true">›</span>
            </a>
        @endforeach
    </div>
    @endif

    @if ($dashMoreKeys !== [])
    <h2>Menu Lainnya</h2>
    <div class="menu-grid">
        @foreach ($dashMoreKeys as $key)
            @php $item = $dashItems[$key]; @endphp
            <a class="menu-card flex items-center" href="{{ route($item['route']) }}">
                <span class="menu-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $item['icon'] !!}</svg></span>
                <span class="menu-text"><strong>{{ $dashLabels[$key] ?? $item['label'] }}</strong><small>{{ $dashDescriptions[$key] ?? $item['label'] }}</small></span>
                @if ($key === 'notifications' && $unreadNotifications > 0)<span class="nav-badge">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>@endif
                <span class="menu-arrow" aria-hidden="true">›</span>
            </a>
        @endforeach
    </div>
    @endif
    <p class="muted">Menu utama bisa diganti di <a href="{{ route('settings.index') }}">Settings</a> (maksimal 4 menu + Lainnya di HP; sidebar desktop menampilkan semua menu).</p>
@endif


@endsection
