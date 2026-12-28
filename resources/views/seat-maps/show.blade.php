@php
    $pick = $pickParticipant ?? null;
    $pickSeats = $pick ? $pick->seatAssignments->pluck('seat_number')->map(fn ($n) => (int) $n)->all() : [];
    $map = $seatMap->assignmentMap();
    $rows = $seatMap->rows();
    $half = (int) ceil($seatMap->total_seats / 2);
    // Judul trip + tanggal: custom admin per denah, kosong = nama/tanggal trip.
    $titleLine1 = $seatMap->tripTitleLine1();
    $titleLine2 = $seatMap->tripTitleLine2();
    $dateText = $seatMap->tripDateText();
    $occupiedSeats = collect($map)->filter(fn ($a) => $a && $a->isOccupied())
        ->map(fn ($a) => ['seat' => (int) $a->seat_number, 'name' => $a->displayName()])
        ->values()->all();
    $quota = (int) ($trip->seat_quota ?? 0);
    $occupiedCount = $seatMap->occupiedCount();
    $quotaMismatch = $quota >= 1 && $quota <= 100 && (int) $seatMap->total_seats !== $quota;
    $quotaOutOfRange = $quota < 1 || $quota > 100;
    // Denah baru masih kosong: default layout mengikuti kuota trip,
    // bukan preset 50. Bila sudah ada penghuni, nilai tampil tetap
    // denah tersimpan + peringatan (mengecilkan wajib konfirmasi).
    $layoutDefaultTotal = ($quotaMismatch && $occupiedCount === 0) ? $quota : (int) $seatMap->total_seats;
    $layoutDefaultPreset = $layoutDefaultTotal !== (int) $seatMap->total_seats ? 'custom' : $seatMap->preset;
    $seatOld = array_intersect_key(session()->getOldInput() ?? [], array_flip(['participant_id', 'occupant_name']));
    $seatJson = [];
    foreach (range(1, $seatMap->total_seats) as $n) {
        $a = $map[$n] ?? null;
        $seatJson[$n] = [
            'participant_id' => $a?->participant_id,
            'occupant_name' => $a?->occupant_name,
            'label' => $a?->label,
            'color' => $a?->color,
            'display_name' => $a?->displayName(),
        ];
    }
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#DDF2FF">
@if ($public ?? false)<meta name="robots" content="noindex, nofollow">@endif
<title>Denah Duduk {{ $seatMap->tripTitleText() }} — Barokah Tour Indonesia</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  *{box-sizing:border-box}
  body{margin:0;background:radial-gradient(820px 460px at 92% -12%,rgba(0,170,255,.22),transparent 60%),linear-gradient(165deg,#F7FCFF,#E8F6FF 48%,#DDF1FE);overflow-x:hidden;font-family:'Poppins',Arial,sans-serif;color:#12303f;font-size:15px}
  .toolbar{max-width:980px;margin:14px auto 0;padding:0 14px;display:flex;gap:8px;flex-wrap:wrap;align-items:center}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:10px 16px;border-radius:10px;background:#00AAFF;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  .btn.ghost{background:#fff;color:#0088CC;border:1.5px solid #00AAFF}
  .btn.danger{background:#fff;color:#d64545;border:1.5px solid #f0c4c4}
  .btn.small{padding:7px 12px;font-size:13px;border-radius:8px}
  .flash{max-width:980px;margin:12px auto 0;padding:0 14px}
  .flash div{background:#e2f6ec;border:1px solid #b6e6cc;color:#06663a;border-radius:10px;padding:10px 14px;font-weight:500}
  .flash .err{background:#fde8e8;border-color:#f0c4c4;color:#8c2626}

  /* ===== Lembar denah: disamakan dengan contoh foto Barokah ===== */
  .sheet{position:relative;overflow:hidden;background:#fff;max-width:980px;margin:14px auto;padding:26px 34px 30px;box-shadow:0 2px 14px rgba(0,60,100,.18)}
  .deco{position:absolute;pointer-events:none;z-index:0}
  .deco.tr{top:-110px;right:-60px;width:380px;height:190px;opacity:.75;background:linear-gradient(135deg,#bfe6fa,#5db9ec);clip-path:polygon(38% 0,100% 0,100% 55%,72% 100%,45% 62%,20% 100%,0 45%)}
  .deco.tr2{top:-120px;right:-20px;width:240px;height:170px;background:#0b4a7d;opacity:.55;clip-path:polygon(55% 0,100% 0,78% 100%,30% 70%,0 100%)}
  .deco.bl{bottom:-60px;left:-50px;width:340px;height:210px;background:linear-gradient(45deg,#072f52,#0e6db3);clip-path:polygon(0 35%,45% 0,72% 55%,100% 100%,0 100%)}
  .deco.bl2{bottom:-30px;left:90px;width:200px;height:150px;background:#7ec8ee;opacity:.85;clip-path:polygon(0 100%,55% 15%,100% 70%,70% 100%)}
  .sheet-inner{position:relative;z-index:1}
  .head{display:flex;align-items:flex-start;gap:18px}
  .head .logo{width:170px;height:auto;object-fit:contain;flex:0 0 auto;margin-top:2px}
  .title{flex:1;display:flex;align-items:center;justify-content:center;gap:14px;margin-top:14px}
  .title h1{margin:0;color:#00a3e0;font-size:40px;font-weight:800;letter-spacing:.5px;white-space:nowrap}
  .title .divider{width:2px;align-self:stretch;background:#9fd8f5}
  .title .trip{line-height:1.15;font-weight:700}
  .title .trip .l1{color:#f28c13;font-size:19px}
  .title .trip .l2{color:#3d9b35;font-size:19px}
  .title .trip .date{color:#5b7a8a;font-size:12px;font-weight:500}
  .main{display:flex;gap:26px;margin-top:22px;align-items:flex-start}
  .main.below{flex-direction:column}
  .main.below .bus{flex:none;width:56%;margin:0 auto}
  .main.below .names{width:100%}
  .bus{flex:0 0 42%;border:1.5px solid #7fb8d8;padding:10px 12px 14px;background:rgba(255,255,255,.92)}
  .dashboard{border:1.5px solid #7fb8d8;text-align:center;font-weight:600;font-size:13px;letter-spacing:2px;padding:3px 0;margin-bottom:10px}
  .crew{display:flex;gap:10px;margin-bottom:12px}
  .crew div{border:1.5px solid #7fb8d8;text-align:center;font-weight:600;font-size:13px;padding:10px 2px}
  .crew .co{flex:1.25}.crew .tl{flex:.8}.crew .drv{flex:1.25}
  .srow{display:flex;align-items:stretch;margin-bottom:9px}
  .srow .block{display:flex;flex:1}
  .srow .aisle{flex:0 0 15%}
  .seat{flex:1;border:1.5px solid #5b7a8a;background:#fff;text-align:center;font-weight:700;font-size:14px;padding:6px 0;font-family:inherit;color:#0F172A}
  button.seat{cursor:pointer}
  button.seat:hover{outline:2.5px solid #00AAFF;outline-offset:-1px}
  .seat.selected{outline:3px solid #f28c13;outline-offset:-1px}
  .seat.pick-selected{outline:3.5px solid #f28c13;outline-offset:-1px;background:#FFBC11 !important;font-weight:800}
  .seat.occupied-other{opacity:.42;cursor:not-allowed}
  .pick-card{max-width:980px;margin:14px auto 0;padding:0 14px}
  .pick-card .inner{background:#fff;border:2px solid #FFBC11;border-radius:16px;padding:16px 18px;box-shadow:0 4px 18px rgba(0,60,100,.14)}
  .pick-card h2{margin:0 0 4px;font-size:19px}
  .pick-warn{background:#fff4d6;border:1px solid #FFBC11;color:#7a5600;border-radius:10px;padding:9px 12px;font-weight:600;margin-top:10px}
  .srow.back{margin-top:16px}
  .names{flex:1;border-collapse:collapse;font-size:13.5px;background:rgba(255,255,255,.95)}
  .names th{background:#00a3e0;color:#fff;padding:5px 8px;text-align:left;font-weight:700}
  .names th.no,.names td.no{text-align:center}
  .names td{border:1px solid #7fb8d8;padding:2.5px 8px;height:23px;color:#0F172A;font-weight:500}
  .names td.seat-cell{cursor:pointer}
  .names td.seat-cell:hover{outline:2.5px solid #00AAFF;outline-offset:-2.5px}
  .names td.seat-cell:focus-visible{outline:3px solid #00AAFF;outline-offset:-3px}
  .names td.seat-cell.selected{outline:3px solid #f28c13;outline-offset:-3px;font-weight:700}
  .names td.seat-cell.pick-selected{outline:3.5px solid #f28c13;outline-offset:-3.5px;background:#FFBC11 !important;font-weight:800}
  .names td.seat-cell.occupied-other{opacity:.45;cursor:not-allowed}
  .bottom{display:flex;align-items:flex-end;gap:20px;margin-top:8px}
  .facilities{flex:0 0 42%;padding-left:22%}
  .facilities b{font-size:14px;letter-spacing:.4px}
  .facilities ul{margin:6px 0 0;padding-left:18px;line-height:1.45;font-size:14px}

  /* ===== Panel editor admin ===== */
  .panel{max-width:980px;margin:0 auto 16px;padding:0 14px}
  .card{background:#fff;border:1px solid #d9edf7;border-radius:14px;padding:16px;margin:12px 0}
  .card h2{margin:0 0 4px;font-size:17px}
  .muted{color:#5b7a8a;font-size:13px}
  label{display:block;font-weight:600;font-size:13px;margin:12px 0 4px}
  input,select,textarea{width:100%;min-width:0;font-family:inherit;font-size:15px;padding:10px 12px;border:1.5px solid #d9edf7;border-radius:10px;background:#fff;color:#12303f}
  .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:12px}
  .grid>*{min-width:0}
  .label-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
  .row{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:12px}
  .seat-modal-backdrop{position:fixed;inset:0;z-index:60;background:rgba(7,47,82,.45);
    display:flex;align-items:center;justify-content:center;padding:16px}
  .seat-modal-backdrop[hidden],.swap-banner[hidden],#pengaturan-denah[hidden]{display:none !important}
  .seat-modal{position:relative;background:#fff;border-radius:16px;padding:20px;width:min(440px,100%);
    max-height:calc(100dvh - 32px);overflow-y:auto;box-shadow:0 12px 40px rgba(0,60,100,.35)}
  .seat-modal h2{margin:0 36px 2px 0;font-size:20px}
  .seat-modal .hint{color:#5b7a8a;font-size:13px;margin:2px 0 0}
  .seat-modal input,.seat-modal select{min-height:48px;font-size:16px}
  .seat-modal .btn{min-height:48px;flex:1 1 auto;text-align:center}
  .seat-modal-close{position:absolute;top:10px;right:10px;width:44px;height:44px;border:0;border-radius:10px;
    background:#E8F6FF;color:#0088CC;font-size:22px;line-height:1;cursor:pointer;font-family:inherit}
  .swap-banner{position:sticky;top:10px;z-index:40;max-width:980px;margin:12px auto 0;
    background:#fff4d6;border:1.5px solid #FFBC11;color:#7a5600;border-radius:12px;
    padding:10px 14px;font-weight:600;display:flex;gap:10px;align-items:center;flex-wrap:wrap}
  .swap-banner span{flex:1;min-width:200px}
  @media (max-width:640px){
    .seat-modal-backdrop{align-items:flex-end;padding:10px}
    .seat-modal{padding:18px 16px}
    .swap-banner{margin-left:10px;margin-right:10px}
  }
  @media (max-width:760px){
    .sheet{padding:18px 14px 22px}
    .title h1{font-size:26px}.head .logo{width:110px}
    .main{flex-direction:column}.bus{flex:none;width:100%}
    .facilities{padding-left:0}
  }
  /* ~500px: panel Atur Kursi / Layout bertumpuk satu kolom lega —
     placeholder & combobox peserta tidak terpotong/truncated. */
  @media screen and (max-width:640px){
    .toolbar,.panel,.pick-card{padding-left:10px;padding-right:10px}
    .card{padding:16px 14px}
    .panel .grid{grid-template-columns:minmax(0,1fr)}
    .label-grid{grid-template-columns:minmax(0,1fr)}
    .head{flex-direction:column;gap:8px}
    .title{flex-wrap:wrap;justify-content:flex-start;margin-top:4px}
    .title h1{white-space:normal;font-size:24px}
    .title .divider{display:none}
    .names{font-size:12.5px;width:100%}
    .names th,.names td{padding:3px 5px;overflow-wrap:anywhere}
    .names th.no,.names td.no{width:30px}
    .bottom{flex-direction:column;align-items:stretch}
    .facilities{flex:none}
    .row .btn{flex:1 1 auto;text-align:center}
    .row form{flex:1 1 auto}
    .row form .btn{width:100%}
  }
  @media print{
    body{background:#fff}
    .no-print{display:none !important}
    .names td.seat-cell{cursor:default;outline:none !important}
    .sheet{box-shadow:none;margin:0;max-width:none;padding:18px 22px}
    @page{size:A4 portrait;margin:8mm}
  }
  /* Tap target kursi interaktif >=44px (cetak kembali ringkas). */
  button.seat{min-height:44px}
  .names td.seat-cell{height:44px}
  /* Overflow 641-900px & tabel-di-bawah: tidak ada yang melebar
     keluar lembar; tabel nama fixed + kata panjang membungkus. */
  .sheet{max-width:min(980px,calc(100% - 16px))}
  .main,.bus,.names{min-width:0}
  .names{width:100%;table-layout:fixed}
  .names th,.names td{overflow-wrap:anywhere;word-break:break-word}
  .main.below .bus{width:min(560px,100%);margin:0 auto}
  .main.below .names{width:100%}
  .head{flex-wrap:wrap;min-width:0}
  .title{min-width:0}
  .title .trip{min-width:0;overflow-wrap:anywhere}
  .crew div{overflow-wrap:anywhere;min-width:0}
  .quota-warn{background:#fff4d6;border:1.5px solid #FFBC11;color:#7a5600;border-radius:12px;
    padding:12px 14px;font-weight:600;margin:12px auto 0;max-width:980px}
  @media (max-width:900px){
    .main{flex-direction:column}
    .bus{flex:none;width:min(560px,100%);margin:0 auto}
    .names{flex:none;width:100%}
    .title{flex-wrap:wrap;justify-content:flex-start}
    .title h1{white-space:normal;font-size:30px}
    .facilities{flex:none;width:100%;padding-left:0}
    .bottom{flex-direction:column;align-items:stretch}
  }
  @media print{
    /* Cetak = foto 1: denah kiri, nama kanan, satu halaman A4 portrait.
       Aturan layar sempit (max-width) ikut terbaca saat cetak, jadi
       arah baris dipaksa kembali di sini. */
    *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
    button.seat,.seat{min-height:0;padding:9px 0;font-size:15px}
    .names td.seat-cell,.names td{height:31px;padding:4px 8px}
    .names{font-size:14px;flex:1;width:auto}
    .sheet{max-width:none;width:100%;padding:16px 20px;margin:0}
    .main{flex-direction:row !important;gap:22px;margin-top:18px}
    .main.below{flex-direction:row !important}
    .bus{flex:0 0 42% !important;width:auto !important;margin:0 !important;padding:12px 14px 16px}
    .head{flex-wrap:nowrap}
    .head .logo{width:150px}
    .title h1{font-size:34px;white-space:nowrap}
    .title .trip .l1,.title .trip .l2{font-size:18px}
    .crew div{padding:11px 2px;font-size:13px}
    .dashboard{font-size:13px;margin-bottom:10px;padding:6px 0}
    .srow{margin-bottom:10px}
    .srow.back{margin-top:16px}
    .bottom{flex-direction:row;margin-top:4px}
    .deco.bl,.deco.bl2{display:none}
    .facilities{flex:0 0 40%;width:auto;padding-left:18%}
    @page{size:A4 portrait;margin:7mm}
  }
</style>
@include('partials.frontend-guard')
</head>
<body>

@if (! $public)
<div class="toolbar no-print">
  <a class="btn ghost small" href="{{ route('trips.show', $trip) }}">← Manifest {{ $trip->name }}</a>
  <button class="btn small" onclick="window.print()">Cetak / Simpan PDF</button>
  <a class="btn wa small" target="_blank" rel="noopener" href="{{ $seatMap->shareWaLink() }}">Bagikan via WA</a>
  @if (! $pick)<button class="btn ghost small" type="button" id="settings-toggle" aria-expanded="false" aria-controls="pengaturan-denah">Pengaturan</button>@endif
  <span class="muted">{{ $seatMap->occupiedCount() }}/{{ $seatMap->total_seats }} kursi terisi • {{ $pick ? 'klik kursi kosong untuk '.$pick->name : 'klik kursi untuk mengatur penghuninya' }}</span>
</div>
@if (session('success') || $errors->any())
<div class="flash no-print">
  @if (session('success'))<div role="status">{{ session('success') }}</div>@endif
  @foreach ($errors->all() as $error)<div class="err" role="alert">{{ $error }}</div>@endforeach
</div>
@endif
@else
<div class="toolbar no-print">
  <button class="btn small" onclick="window.print()">Cetak / Simpan PDF</button>
  <span class="muted">Denah duduk {{ $seatMap->tripTitleText() }} • {{ $dateText }}</span>
</div>
@endif

@if (! $public && $quotaOutOfRange)
<div class="quota-warn no-print" role="alert">
  ⚠ Kuota trip saat ini <b>{{ $quota }} kursi</b>, di luar rentang denah 1–100 kursi, jadi jumlah kursi denah
  ({{ $seatMap->total_seats }}) tidak bisa mengikuti kuota. Perbaiki kuota di Edit Trip (1–100) atau atur
  jumlah kursi denah manual lewat tombol Pengaturan.
</div>
@endif

@if (! $public && $quotaMismatch)
<div class="quota-warn no-print" role="alert">
  ⚠ Jumlah kursi denah ({{ $seatMap->total_seats }}) tidak sama dengan kuota trip ({{ $quota }} kursi).
  @if ($occupiedCount === 0)
    Denah masih kosong, jadi form Layout di Pengaturan sudah diisi default <b>{{ $quota }} kursi mengikuti kuota</b> — buka <b>Pengaturan</b> lalu klik <b>Simpan Layout</b> untuk menerapkannya.
  @else
    Sudah ada {{ $occupiedCount }} kursi terisi, jadi denah tidak diubah otomatis. Buka <b>Pengaturan</b>, pakai tombol <b>Pakai Kuota {{ $quota }} Kursi</b> di form Layout lalu Simpan Layout (mengecilkan denah akan meminta konfirmasi).
  @endif
</div>
@endif

@if ($pick)
<div class="pick-card no-print">
  <div class="inner">
    <h2>Pilih Kursi untuk {{ $pick->name }}</h2>
    <div class="muted">{{ $pick->pax }} orang • Status: <b>{{ $pick->status() }}</b> • Kursi terpilih: <b id="pick-summary">{{ $pick->seatNumbers() ?: 'belum ada' }}</b> (<span id="pick-count">{{ count($pickSeats) }}</span>/{{ $pick->pax }})</div>
    <div class="muted" style="margin-top:4px">Klik kursi kosong di denah untuk memilih (maksimal {{ $pick->pax }} kursi), klik lagi untuk melepas. Kursi yang sudah dipilih peserta lain tidak bisa dipilih.</div>
    @if ($pick->status() === 'Belum DP')
      <div class="pick-warn">⚠ {{ $pick->name }} belum DP — alurnya deposit dulu, baru kursi dikunci. Pilihan tetap bisa disimpan, tapi ingatkan peserta untuk DP.</div>
    @endif
    <form method="POST" id="pick-form" action="{{ route('participants.seats.store', $pick) }}">
      @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
      <span id="pick-inputs"></span>
      <div class="row" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
        <button class="btn yellow" type="submit">Simpan Kursi {{ $pick->name }}</button>
        <button class="btn danger" type="button" id="pick-clear" data-participant-name="{{ $pick->name }}">Lepas Semua Kursi</button>
        <a class="btn ghost" href="{{ route('trips.show', $trip) }}">Kembali ke Manifest</a>
      </div>
    </form>
  </div>
</div>
@endif

@if (! $public && ! $pick)
<div class="swap-banner no-print" id="swap-banner" role="status" hidden>
  <span id="swap-banner-text"></span>
  <button class="btn ghost small" type="button" id="swap-cancel">Batal</button>
</div>
<form method="POST" id="swap-form" action="{{ route('seat-maps.swap', $trip) }}" hidden>
  @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
  <input type="hidden" name="seat_a" id="swap-seat-a" value="">
  <input type="hidden" name="seat_b" id="swap-seat-b" value="">
</form>

@endif

<div class="sheet">
  <div class="deco tr"></div><div class="deco tr2"></div>
  <div class="deco bl"></div><div class="deco bl2"></div>
  <div class="sheet-inner">
    <div class="head">
      <img class="logo" src="{{ asset('images/logo-barokah-invoice.jpg') }}" alt="Barokah tour and travel" width="280" loading="eager" decoding="async" onerror="this.style.display='none'">
      <div class="title">
        <h1>{{ $seatMap->custom_title ?: 'DENAH DUDUK' }}</h1>
        <div class="divider"></div>
        <div class="trip">
          <div class="l1">{{ $titleLine1 }}</div>
          <div class="l2">{{ $titleLine2 }}</div>
          @if ($dateText && ! str_contains($dateText, $titleLine2))<div class="date">{{ $dateText }}</div>@endif
        </div>
      </div>
    </div>

    <div class="main{{ $seatMap->table_position === 'below' ? ' below' : '' }}">
      <div class="bus">
        <div class="dashboard">{{ $seatMap->dashboard_label ?: 'DASHBOARD' }}</div>
        <div class="crew">
          <div class="co">{{ $seatMap->co_driver_label }}</div>
          <div class="tl">{{ $seatMap->tl_label }}</div>
          <div class="drv">{{ $seatMap->driver_label }}</div>
        </div>
        @foreach ($rows as $row)
          <div class="srow {{ $row['back'] ? 'back' : '' }}">
            <div class="block">
              @foreach ($row['left'] as $n)
                @php $a = $map[$n] ?? null; @endphp
                @if ($public)
                  <div class="seat" @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayLabel() ?? $n }}</div>
                @else
                  <button type="button" class="seat{{ $pick && in_array($n, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" data-seat="{{ $n }}" data-occupied-other="{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" aria-pressed="{{ $pick && in_array($n, $pickSeats) ? 'true' : 'false' }}" aria-label="Kursi {{ $n }}{{ $a && $a->isOccupied() ? ', terisi '.$a->displayName() : ', kosong' }}" title="{{ $a?->displayName() ?? 'Kursi kosong' }}" @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayLabel() ?? $n }}</button>
                @endif
              @endforeach
            </div>
            @unless ($row['back'])
              <div class="aisle"></div>
              <div class="block">
                @foreach ($row['right'] as $n)
                  @php $a = $map[$n] ?? null; @endphp
                  @if ($public)
                    <div class="seat" @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayLabel() ?? $n }}</div>
                  @else
                    <button type="button" class="seat{{ $pick && in_array($n, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" data-seat="{{ $n }}" data-occupied-other="{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" aria-pressed="{{ $pick && in_array($n, $pickSeats) ? 'true' : 'false' }}" aria-label="Kursi {{ $n }}{{ $a && $a->isOccupied() ? ', terisi '.$a->displayName() : ', kosong' }}" title="{{ $a?->displayName() ?? 'Kursi kosong' }}" @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayLabel() ?? $n }}</button>
                  @endif
                @endforeach
              </div>
            @endunless
          </div>
        @endforeach
      </div>

      <table class="names">
        <colgroup><col style="width:11%"><col style="width:39%"><col style="width:11%"><col style="width:39%"></colgroup>
        <tr><th class="no">NO</th><th>NAMA</th><th class="no">NO</th><th>NAMA</th></tr>
        @for ($i = 1; $i <= $half; $i++)
          @php $a = $map[$i] ?? null; $j = $i + $half; $b = $j <= $seatMap->total_seats ? ($map[$j] ?? null) : null; @endphp
          <tr>
            <td class="no{{ $public ? '' : ' seat-cell' }}{{ $pick && in_array($i, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" @unless ($public) data-seat="{{ $i }}" data-occupied-other="{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" role="button" aria-pressed="false" title="Klik untuk {{ $pick ? 'memilih' : 'mengatur' }} kursi {{ $i }}" @endunless @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayLabel() ?? $i }}</td>
            <td class="{{ $public ? '' : 'seat-cell' }}{{ $pick && in_array($i, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" @unless ($public) data-seat="{{ $i }}" data-occupied-other="{{ $pick && $a && $a->isOccupied() && (int) $a->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" role="button" aria-pressed="false" title="Klik untuk {{ $pick ? 'memilih' : 'mengatur' }} kursi {{ $i }}" @endunless @if ($a?->color) style="background:{{ $a->color }}" @endif>{{ $a?->displayName() }}</td>
            <td class="no{{ ! $public && $j <= $seatMap->total_seats ? ' seat-cell' : '' }}{{ $pick && $j <= $seatMap->total_seats && in_array($j, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $b && $b->isOccupied() && (int) $b->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" @if (! $public && $j <= $seatMap->total_seats) data-seat="{{ $j }}" data-occupied-other="{{ $pick && $b && $b->isOccupied() && (int) $b->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" role="button" aria-pressed="false" title="Klik untuk {{ $pick ? 'memilih' : 'mengatur' }} kursi {{ $j }}" @endif @if ($b?->color) style="background:{{ $b->color }}" @endif>{{ $j <= $seatMap->total_seats ? ($b?->displayLabel() ?? $j) : '' }}</td>
            <td class="{{ ! $public && $j <= $seatMap->total_seats ? 'seat-cell' : '' }}{{ $pick && $j <= $seatMap->total_seats && in_array($j, $pickSeats) ? ' pick-selected' : '' }}{{ $pick && $b && $b->isOccupied() && (int) $b->participant_id !== (int) $pick->id ? ' occupied-other' : '' }}" @if (! $public && $j <= $seatMap->total_seats) data-seat="{{ $j }}" data-occupied-other="{{ $pick && $b && $b->isOccupied() && (int) $b->participant_id !== (int) $pick->id ? '1' : '' }}" tabindex="-1" role="button" aria-pressed="false" title="Klik untuk {{ $pick ? 'memilih' : 'mengatur' }} kursi {{ $j }}" @endif @if ($b?->color) style="background:{{ $b->color }}" @endif>{{ $b?->displayName() }}</td>
          </tr>
        @endfor
      </table>
    </div>

    <div class="bottom">
      <div class="facilities">
        @if ($seatMap->show_facilities && $seatMap->facilityList())
          <b>FASILITAS BUS :</b>
          <ul>
            @foreach ($seatMap->facilityList() as $facility)<li>{{ $facility }}</li>@endforeach
          </ul>
        @endif
      </div>
    </div>
  </div>
</div>

@if (! $public && ! $pick)
<div class="seat-modal-backdrop no-print" id="seat-modal" hidden>
  <div class="seat-modal" role="dialog" aria-modal="true" aria-labelledby="seat-title">
    <button class="seat-modal-close" type="button" id="seat-modal-close" aria-label="Tutup">&times;</button>
    <h2 id="seat-title">Kursi 1</h2>
    <p class="hint" id="seat-subtitle"></p>
    <form method="POST" id="seat-form" action="{{ route('seat-maps.assign', [$trip, 1]) }}">
      @csrf @method('PUT')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
      <input type="hidden" name="confirm_overwrite" id="f-confirm-overwrite" value="">
      <label for="f-participant">Yang bayar</label>
      <select name="participant_id" id="f-participant">
        <option value="">— manual / belum ada yang bayar —</option>
        @foreach ($participants as $p)
          <option value="{{ $p->id }}" @selected((string) old('participant_id') === (string) $p->id)>{{ $p->name }} ({{ $p->pax }} org{{ $p->seatNumbers() ? ', kursi '.$p->seatNumbers() : '' }})</option>
        @endforeach
      </select>
      <label for="f-name">Nama yang duduk <span class="muted">(boleh kosong)</span></label>
      <input name="occupant_name" id="f-name" value="{{ old('occupant_name') }}" placeholder="cth. Putri" autocomplete="off">
      <p class="hint">Kosong = tampil nama yang bayar. Diisi Putri = tampil Putri (nama yang bayar).</p>
      <div class="row">
        <button class="btn" type="submit">Simpan</button>
        <button class="btn danger" type="submit" form="clear-form">Kosongkan</button>
        <button class="btn ghost" type="button" id="swap-start">Pindah / Tukar</button>
      </div>
    </form>
    <form method="POST" id="clear-form" action="{{ route('seat-maps.clear', [$trip, 1]) }}" data-confirm="Kosongkan kursi ini?">
      @csrf @method('DELETE')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    </form>
  </div>
</div>

<div class="panel no-print" id="pengaturan-denah" @if (! ($errors->any() && old('preset'))) hidden @endif>
  <div class="card">
    <h2>Pengaturan Denah</h2>
    @if ($unseated->isNotEmpty())
      <p class="muted"><b>Belum kebagian kursi:</b>
        {{ $unseated->map(fn ($p) => $p->name.' ('.$p->pax.' org)')->implode(', ') }}</p>
    @endif
    <div class="row">
      <form method="POST" action="{{ route('seat-maps.autoFill', $trip) }}" data-confirm="Isi otomatis kursi dari manifest? Penempatan yang sudah ada bisa berubah.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        <button class="btn yellow" type="submit">Isi Otomatis dari Manifest</button></form>
      <form method="POST" action="{{ route('seat-maps.clearAll', $trip) }}"
        data-confirm="Kosongkan semua penempatan kursi? Layout dan nomor custom tetap.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        <button class="btn danger" type="submit">Kosongkan Semua Kursi</button></form>
    </div>
  </div>

  <div class="card">
    <h2>Layout Kendaraan</h2>
    <p class="muted">Preset bus besar / medium / Hiace / Elf, atau khusus bebas 1–100 kursi: jumlah kursi, kiri–kanan lorong, baris belakang menyambung, judul denah, judul trip &amp; tanggal teks bebas, posisi tabel nama, fasilitas bebas diedit + tampil/sembunyi, label dashboard dan kru.</p>
    <form method="POST" id="layout-form" action="{{ route('seat-maps.update', $trip) }}" >
      @csrf @method('PUT')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
      <input type="hidden" name="confirm_shrink" id="f-confirm-shrink" value="">
      <div class="grid">
        <div><label>Preset kendaraan</label>
          <select name="preset" id="preset">
            @foreach ($presets as $key => $preset)
              <option value="{{ $key }}" @selected(old('preset', $layoutDefaultPreset) === $key)
                data-total="{{ $preset['total_seats'] }}" data-left="{{ $preset['seats_left'] }}"
                data-right="{{ $preset['seats_right'] }}" data-back="{{ $preset['back_row_seats'] }}">{{ $preset['label'] }}</option>
            @endforeach
          </select></div>
        <div><label>Jumlah kursi (1–100)</label><input type="number" name="total_seats" id="in-total" min="1" max="100" step="1" value="{{ old('total_seats', $layoutDefaultTotal) }}"></div>
        <div><label>Kursi kiri lorong</label><input type="number" name="seats_left" id="in-left" min="0" max="6" step="1" value="{{ old('seats_left', $seatMap->seats_left) }}"></div>
        <div><label>Kursi kanan lorong</label><input type="number" name="seats_right" id="in-right" min="0" max="6" step="1" value="{{ old('seats_right', $seatMap->seats_right) }}"></div>
        <div><label>Baris belakang menyambung</label><input type="number" name="back_row_seats" id="in-back" min="0" max="12" step="1" value="{{ old('back_row_seats', $seatMap->back_row_seats) }}"></div>
        <div><label>Judul denah (kosong = DENAH DUDUK)</label><input name="custom_title" value="{{ old('custom_title', $seatMap->custom_title) }}" placeholder="DENAH DUDUK"></div>
        <div><label>Judul trip baris oranye (kosong = nama trip)</label><input name="custom_trip_title" value="{{ old('custom_trip_title', $seatMap->custom_trip_title) }}" placeholder="{{ $seatMap->tripTitleLine1() }}"></div>
        <div><label>Judul trip baris hijau (kosong = sisa nama trip)</label><input name="custom_trip_subtitle" value="{{ old('custom_trip_subtitle', $seatMap->custom_trip_subtitle) }}" placeholder="{{ $seatMap->tripTitleLine2() }}"></div>
        <div><label>Tanggal / kapan (teks bebas, kosong = tanggal trip)</label><input name="custom_date_text" value="{{ old('custom_date_text', $seatMap->custom_date_text) }}" placeholder="{{ $seatMap->tripDateText() }}"></div>
        <div><label>Posisi tabel nama</label>
          <select name="table_position">
            <option value="right" @selected(old('table_position', $seatMap->table_position) !== 'below')>Di kanan grid kursi (seperti contoh)</option>
            <option value="below" @selected(old('table_position', $seatMap->table_position) === 'below')>Di bawah grid kursi</option>
          </select></div>
        <div><label>Label dashboard / depan kiri / tengah / kanan</label>
          <div class="label-grid">
            <input name="dashboard_label" aria-label="Label dashboard" value="{{ old('dashboard_label', $seatMap->dashboard_label) }}">
            <input name="co_driver_label" aria-label="Label depan kiri" value="{{ old('co_driver_label', $seatMap->co_driver_label) }}">
            <input name="tl_label" aria-label="Label tengah (TL)" value="{{ old('tl_label', $seatMap->tl_label) }}">
            <input name="driver_label" aria-label="Label driver" value="{{ old('driver_label', $seatMap->driver_label) }}">
          </div></div>
      </div>
      <label style="font-weight:500"><input type="hidden" name="show_facilities" value="0"><input type="checkbox" name="show_facilities" value="1" style="width:auto" @checked((string) old('show_facilities', $seatMap->show_facilities ? '1' : '0') === '1')> Tampilkan fasilitas bus di denah</label>
      <label>Fasilitas bus (bebas diedit: satu fasilitas per baris, tambah/hapus baris sesuka hati)</label>
      <textarea name="facilities" rows="6" placeholder="Satu fasilitas per baris">{{ old('facilities', $seatMap->facilities) }}</textarea>
      <p class="muted">Judul trip, tanggal, dan fasilitas di atas hanya mengubah tampilan denah ini — nama &amp; tanggal trip di manifest tidak ikut berubah. Kosongkan untuk kembali ke otomatis dari trip.</p>
      @if ($quotaMismatch)
      <p class="muted">Kuota trip: <b>{{ $quota }} kursi</b> • denah tersimpan: <b>{{ $seatMap->total_seats }} kursi</b>@if ($occupiedCount === 0) • form ini default mengikuti kuota, belum tersimpan sampai Simpan Layout diklik.@endif</p>
      @endif
      <div class="row">
        <button class="btn" type="submit">Simpan Layout</button>
        @if ($quotaMismatch)<button class="btn ghost" type="button" id="use-quota">Pakai Kuota {{ $quota }} Kursi</button>@endif
      </div>
    </form>
  </div>

  <div class="card">
    <h2>Bagikan Denah ke Peserta</h2>
    <p class="muted">Link publik read-only (peserta bisa buka &amp; cetak tanpa login) atau kirim teksnya via WhatsApp.</p>
    <label for="share-link">Link denah</label>
    <input id="share-link" readonly value="{{ $seatMap->shareUrl() }}" onclick="this.select()">
    <div class="row">
      <a class="btn wa" target="_blank" rel="noopener" href="{{ $seatMap->shareWaLink() }}">Bagikan via WA</a>
      <form method="POST" action="{{ route('seat-maps.resetShare', $trip) }}"
        data-confirm="Ganti link denah? Link lama tidak bisa dibuka lagi.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        <button class="btn ghost" type="submit">Ganti Link Baru</button></form>
    </div>
  </div>
</div>
@endif

@if (! $public)
<script>
  // Roving tabindex: denah 100 kursi = 1 tab-stop, panah untuk pindah.
  function setRoving(activeSeat) {
    let done = false;
    document.querySelectorAll('button.seat').forEach(b => {
      const on = !done && +b.dataset.seat === activeSeat;
      b.tabIndex = on ? 0 : -1;
      if (on) done = true;
    });
    if (!done) {
      const first = document.querySelector('button.seat');
      if (first) first.tabIndex = 0;
    }
  }
  document.querySelectorAll('button.seat').forEach(b => {
    b.addEventListener('focus', () => setRoving(+b.dataset.seat));
    b.addEventListener('keydown', e => {
      const seatsBtn = [...document.querySelectorAll('button.seat')];
      const i = seatsBtn.indexOf(b);
      let j = null;
      if (e.key === 'ArrowRight' || e.key === 'ArrowDown') j = Math.min(i + 1, seatsBtn.length - 1);
      else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') j = Math.max(i - 1, 0);
      else if (e.key === 'Home') j = 0;
      else if (e.key === 'End') j = seatsBtn.length - 1;
      if (j !== null) { e.preventDefault(); seatsBtn[j].focus(); }
    });
  });
  setRoving(1);
  const pickMode = @json((bool) $pick);
  if (pickMode) {
    const maks = {{ $pick->pax ?? 0 }};
    const pickStorageKey = 'pick-seats-{{ $pick->id ?? 0 }}';
    const hasErrors = @json($errors->any());
    const oldSeats = @json(old('seats', []));
    let initialSeats = @json($pickSeats);
    if (hasErrors) {
      // Setelah error validasi pilihan tidak reset ke kursi tersimpan:
      // pakai isian yang baru dikirim (old), cadangan sessionStorage.
      if (Array.isArray(oldSeats) && oldSeats.length) initialSeats = oldSeats.map(Number);
      else {
        try { initialSeats = JSON.parse(sessionStorage.getItem(pickStorageKey) || '[]'); } catch (e) {}
      }
    }
    const terpilih = new Set(initialSeats);
    const inputs = document.getElementById('pick-inputs');
    function gambarPilihan() {
      document.querySelectorAll('button.seat, td.seat-cell').forEach(b => {
        b.classList.toggle('pick-selected', terpilih.has(+b.dataset.seat));
        b.setAttribute('aria-pressed', terpilih.has(+b.dataset.seat) ? 'true' : 'false');
      });
      inputs.innerHTML = [...terpilih].sort((a,b)=>a-b)
        .map(n => '<input type="hidden" name="seats[]" value="'+n+'">').join('');
      document.getElementById('pick-count').textContent = terpilih.size;
      document.getElementById('pick-summary').textContent =
        terpilih.size ? [...terpilih].sort((a,b)=>a-b).join(', ') : 'belum ada';
      try { sessionStorage.setItem(pickStorageKey, JSON.stringify([...terpilih])); } catch (e) {}
    }
    document.querySelectorAll('button.seat, td.seat-cell').forEach(b =>
      b.addEventListener('click', () => {
        const n = +b.dataset.seat;
        if (b.dataset.occupiedOther) { alert('Kursi ' + n + ' sudah dipilih peserta lain.'); return; }
        if (terpilih.has(n)) terpilih.delete(n);
        else if (terpilih.size >= maks) { alert('Maksimal ' + maks + ' kursi untuk peserta ini. Lepas kursi lain dulu.'); return; }
        else terpilih.add(n);
        gambarPilihan();
      }));
    document.getElementById('pick-clear').addEventListener('click', () => {
      if (!terpilih.size) { alert('Belum ada kursi terpilih untuk dilepas.'); return; }
      if (!confirm('Lepas semua kursi ' + (document.getElementById('pick-clear').dataset.participantName || 'peserta ini') + ' (' + [...terpilih].sort((a,b)=>a-b).join(', ') + ')? Kursi jadi kosong dan bisa dipilih peserta lain.')) return;
      terpilih.clear(); gambarPilihan();
      document.getElementById('pick-form').requestSubmit();
    });
    gambarPilihan();
  } else {
  const seats = @json($seatJson);
  const assignBase = @json(url('/trips/'.$trip->id.'/denah-duduk/kursi'));
  let selected = null;
  let swapFrom = null;
  let lastSeatEl = null;
  const modal = document.getElementById('seat-modal');
  const seatStorageKey = 'seat-selected-{{ $trip->id }}';
  const preserveSeatFields = @json(! empty($seatOld));
  function pickSeat(n, preserveFields) {
    selected = n;
    try { sessionStorage.setItem(seatStorageKey, String(n)); } catch (e) {}
    document.querySelectorAll('button.seat, td.seat-cell').forEach(b => {
      b.classList.toggle('selected', +b.dataset.seat === n);
      b.setAttribute('aria-pressed', +b.dataset.seat === n ? 'true' : 'false');
    });
    setRoving(n);
    const s = seats[n] || {};
    document.getElementById('seat-title').textContent = 'Kursi ' + n;
    document.getElementById('seat-subtitle').textContent =
      s.display_name ? 'Sekarang: ' + s.display_name : 'Masih kosong.';
    document.getElementById('seat-form').action = assignBase + '/' + n;
    document.getElementById('clear-form').action = assignBase + '/' + n;
    document.getElementById('clear-form').dataset.confirm =
      'Kosongkan kursi ' + n + (s.display_name ? ' (' + s.display_name + ')' : '') + '?';
    if (!preserveFields) {
      document.getElementById('f-participant').value = s.participant_id || '';
      document.getElementById('f-name').value = s.occupant_name || '';
    }
  }
  function openModal() {
    modal.hidden = false;
    document.getElementById('f-participant').focus();
  }
  function closeModal() {
    modal.hidden = true;
    if (lastSeatEl) lastSeatEl.focus();
  }
  function cancelSwap() {
    swapFrom = null;
    document.getElementById('swap-banner').hidden = true;
  }
  document.querySelectorAll('button.seat, td.seat-cell').forEach(b =>
    b.addEventListener('click', () => {
      const n = +b.dataset.seat;
      if (swapFrom !== null) {
        if (n === swapFrom) {
          alert('Kursi tujuan sama dengan kursi asal — klik kursi lain, atau Batal.');
          return;
        }
        document.getElementById('swap-seat-a').value = swapFrom;
        document.getElementById('swap-seat-b').value = n;
        document.getElementById('swap-form').requestSubmit();
        return;
      }
      lastSeatEl = b;
      pickSeat(n);
      openModal();
    }));
  document.getElementById('seat-modal-close').addEventListener('click', closeModal);
  modal.addEventListener('click', e => { if (e.target === modal) closeModal(); });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if (!modal.hidden) closeModal();
    else if (swapFrom !== null) cancelSwap();
  });
  document.getElementById('swap-start').addEventListener('click', () => {
    swapFrom = selected;
    modal.hidden = true;
    document.getElementById('swap-banner-text').textContent =
      'Klik kursi tujuan untuk menukar dengan kursi ' + swapFrom + '.';
    document.getElementById('swap-banner').hidden = false;
    document.getElementById('swap-cancel').focus();
    window.scrollTo({top: 0, behavior: 'smooth'});
  });
  document.getElementById('swap-cancel').addEventListener('click', cancelSwap);
  const settingsToggle = document.getElementById('settings-toggle');
  const settingsPanel = document.getElementById('pengaturan-denah');
  function syncSettingsToggle() {
    settingsToggle.setAttribute('aria-expanded', settingsPanel.hidden ? 'false' : 'true');
  }
  settingsToggle.addEventListener('click', () => {
    settingsPanel.hidden = !settingsPanel.hidden;
    syncSettingsToggle();
    if (!settingsPanel.hidden) {
      settingsPanel.scrollIntoView({behavior: 'smooth', block: 'start'});
    }
  });
  syncSettingsToggle();
  const preset = document.getElementById('preset');
  preset.addEventListener('change', () => {
    const o = preset.selectedOptions[0];
    if (preset.value !== 'custom') {
      document.getElementById('in-total').value = o.dataset.total;
      document.getElementById('in-left').value = o.dataset.left;
      document.getElementById('in-right').value = o.dataset.right;
      document.getElementById('in-back').value = o.dataset.back;
    }
  });
  ['in-total','in-left','in-right','in-back'].forEach(id =>
    document.getElementById(id).addEventListener('input', () => preset.value = 'custom'));
  // Setelah error/reload panel kembali ke kursi terakhir dipilih,
  // bukan reset ke kursi 1; isian yang gagal validasi dipertahankan.
  let storedSeat = 1;
  try {
    const parsed = parseInt(sessionStorage.getItem(seatStorageKey), 10);
    if (parsed >= 1 && parsed <= {{ $seatMap->total_seats }}) storedSeat = parsed;
  } catch (e) {}
  pickSeat(storedSeat, preserveSeatFields);
  if (preserveSeatFields && @json($errors->any())) openModal();
  const useQuota = document.getElementById('use-quota');
  if (useQuota) useQuota.addEventListener('click', () => {
    document.getElementById('in-total').value = {{ $quota }};
    document.getElementById('preset').value = 'custom';
    document.getElementById('in-total').focus();
  });
  // Menimpa kursi orang lain wajib konfirmasi eksplisit.
  document.getElementById('seat-form').addEventListener('submit', function (e) {
    const s = seats[selected] || {};
    const newParticipant = document.getElementById('f-participant').value;
    const newName = document.getElementById('f-name').value.trim();
    if (!newParticipant && newName === ''
        && !confirm('Peserta dan nama manual kosong — kursi ' + selected + ' akan dikosongkan. Lanjutkan?')) {
      e.preventDefault();
      return;
    }
    const occupied = !!(s.participant_id || s.occupant_name);
    const same = newParticipant
      ? String(s.participant_id || '') === String(newParticipant)
      : (!s.participant_id && newName !== '' && s.occupant_name === newName);
    if (occupied && !same) {
      if (!confirm('Kursi ' + selected + ' sudah ditempati ' + (s.display_name || 'peserta lain') + '. Timpa kursi ini?')) {
        e.preventDefault();
        return;
      }
      document.getElementById('f-confirm-overwrite').value = '1';
    }
  });
  // Mengecilkan layout yang mengosongkan kursi terisi wajib konfirmasi.
  const occupiedSeats = @json($occupiedSeats);
  document.getElementById('layout-form').addEventListener('submit', function (e) {
    const total = parseInt(document.getElementById('in-total').value, 10) || 0;
    const left = parseInt(document.getElementById('in-left').value, 10) || 0;
    const right = parseInt(document.getElementById('in-right').value, 10) || 0;
    const back = parseInt(document.getElementById('in-back').value, 10) || 0;
    if (total < 1 || total > 100) { e.preventDefault(); alert('Jumlah kursi harus 1–100.'); return; }
    if (left < 0 || left > 6 || right < 0 || right > 6 || left + right < 1) {
      e.preventDefault(); alert('Kursi kiri/kanan lorong masing-masing 0–6 dan totalnya minimal 1.'); return;
    }
    if (back < 0 || back > total) { e.preventDefault(); alert('Baris belakang tidak boleh melebihi jumlah kursi.'); return; }
    const affected = occupiedSeats.filter(o => o.seat > total);
    if (affected.length) {
      const list = affected.map(o => o.seat + ' (' + o.name + ')').join(', ');
      if (!confirm('Mengecilkan denah ke ' + total + ' kursi akan mengosongkan kursi terisi: ' + list + '. Lanjutkan?')) {
        e.preventDefault();
        return;
      }
      document.getElementById('f-confirm-shrink').value = '1';
    }
  });
  }
  document.querySelectorAll('td.seat-cell').forEach(td =>
    td.addEventListener('keydown', e => {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); td.click(); }
    }));
</script>
@endif
</body>
</html>
