@extends('layouts.app')
@section('title', $trip->name)
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Tour Leader</span>
<h1>{{ $trip->name }}</h1>
<p class="muted">{{ $trip->destination }} • Berangkat {{ $trip->departure_date->translatedFormat('d F Y') }}
@if ($trip->meeting_points) • Meeting point: {{ $trip->meeting_points }} @endif</p>

<div class="card" style="margin:12px 0;border:2px solid #e11d48">
    <strong style="color:#e11d48">Darurat?</strong>
    <p class="muted">Tahan tombol SOS 2 detik: Owner, Teh Syifa (Admin), dan Zahran
    mendapat SOS yang tercatat di server beserta lokasi bila tersedia.
    Pastikan tim menerimanya; hubungi juga lewat telepon atau WhatsApp. Tekan-tahan mencegah SOS terkirim karena salah tekan.</p>
    <form method="POST" action="{{ route('tour-leader.sos', $trip) }}" id="sos-form">
        @csrf
        <input type="hidden" name="latitude" id="sos-lat">
        <input type="hidden" name="longitude" id="sos-lng">
        <input type="hidden" name="accuracy" id="sos-accuracy">
        <input type="hidden" name="client_timestamp" id="sos-timestamp">
        <label for="sos-message">Keterangan (opsional)</label>
        <input id="sos-message" name="message" maxlength="255" placeholder="cth. bus mogok, peserta sakit">
        <button type="button" id="sos-hold-btn" aria-describedby="sos-hold-hint"
                style="position:relative;overflow:hidden;margin-top:12px;width:100%;padding:18px;border:0;border-radius:16px;background:#e11d48;color:#fff;font-size:22px;font-weight:800;cursor:pointer;touch-action:none;user-select:none;-webkit-user-select:none">
            <span id="sos-hold-fill" aria-hidden="true"
                  style="position:absolute;inset:0;width:0;background:rgba(255,255,255,.38)"></span>
            <span style="position:relative">🆘 SOS — tahan 2 detik</span>
        </button>
        <p class="muted" id="sos-hold-hint">Tekan dan tahan tombol sampai penuh
        untuk mengirim SOS. Lepas sebelum penuh = batal.</p>
    </form>
</div>

<div class="card" style="margin:12px 0">
    <strong>Bagikan Lokasi Langsung</strong>
    @include('tour-leader._sharelock-toggle', [
        'shareId' => 'sharelock-trip-'.$trip->id,
        'startUrl' => route('tour-leader.location', $trip),
        'stopUrl' => route('tour-leader.location.stop', $trip),
        'extendUrl' => route('tour-leader.location.own.extend'),
        'shareActive' => $location && $location->isSharingActive(),
        'shareAgo' => $location?->recorded_at?->diffForHumans(),
        'shareExpiresAt' => $location?->sharing_until?->toIso8601String(),
        'shareRemainingLabel' => $location?->remainingLabel(),
        'shareSosActive' => $mySosActive ?? false,
        'reportOptions' => $reportOptions,
    ])
</div>

<div class="card" style="margin:12px 0">
    <strong>Peserta ({{ $trip->participants->count() }})</strong>
    @forelse ($trip->participants as $p)
        <div class="row between" style="padding:8px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div>{{ $p->name }} <span class="muted">• {{ $p->pax }} orang{{ $p->meeting_point ? ' • '.$p->meeting_point : '' }}</span></div>
            @if ($p->whatsapp)
                <a class="btn ghost small" href="https://wa.me/{{ preg_replace('/\D/', '', $p->whatsapp) }}" target="_blank" rel="noopener">WA</a>
            @endif
        </div>
    @empty
        <p class="muted">Belum ada peserta.</p>
    @endforelse
</div>

<div class="card" style="margin:12px 0">
    <strong>Laporan Trip</strong>
    <p class="muted">Laporan baru dibuat mandiri olehmu, tidak terikat penugasan trip ini.</p>
    <a class="btn" href="{{ route('tour-leader-reports.create', ['trip' => $trip->name, 'tanggal' => $trip->departure_date->format('Y-m-d')]) }}"
       style="display:block;text-align:center;padding:15px;margin:10px 0">＋ Buat Laporan untuk Trip Ini</a>
    <details>
    <summary style="cursor:pointer;font-weight:700">Biaya lama trip penugasan ini</summary>
    @if ($byCategory)
        <div style="margin:10px 0">
        @foreach ($byCategory as $cat => $sum)
            <div class="row between" style="padding:6px 0;border-bottom:1px solid rgba(128,128,128,.25)">
                <span>{{ $cat }}</span><strong>{{ Rupiah::format($sum) }}</strong>
            </div>
        @endforeach
            <div class="row between" style="padding:8px 0">
                <strong>Total biaya</strong><strong>{{ Rupiah::format($total) }}</strong>
            </div>
        </div>
    @endif
    <form method="POST" enctype="multipart/form-data" action="{{ route('tour-leader.expenses.store', $trip) }}">
        @csrf
        <input type="hidden" name="_idem" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
        <label for="description">Keterangan</label>
        <input id="description" name="description" required maxlength="255" value="{{ old('description') }}" placeholder="cth. bayar tol Jagorawi">
        <label for="amount">Nominal (Rp)</label>
        <input id="amount" name="amount" type="number" min="1" step="1" required value="{{ old('amount') }}" placeholder="cth. 150000">
        <label for="expense_date">Tanggal</label>
        <input id="expense_date" name="expense_date" type="date" required value="{{ old('expense_date', now()->format('Y-m-d')) }}">
        @include('tour-leader._receipt-camera')
        <button class="btn" type="submit" style="margin-top:10px">Catat Biaya</button>
    </form>
    @forelse ($expenses as $e)
        <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div>
                <strong>{{ Rupiah::format($e->amount) }}</strong>
                <div class="muted">{{ $e->description }} • {{ $e->expense_date->translatedFormat('d F Y') }} • oleh {{ $e->user->name }}</div>
                @if ((int) $e->user_id === (int) auth()->id() && $e->receiptUrl())
                    <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">
                        <img src="{{ $e->receiptUrl() }}" alt="Foto bukti pengeluaran" style="max-width:160px;border-radius:10px;margin-top:6px">
                    </a>
                @elseif ($e->receipt_path && (int) $e->user_id !== (int) auth()->id())
                    <span class="muted">Bukti hanya dapat dilihat pemilik.</span>
                @else
                    <span class="badge belum">Tanpa struk</span>
                @endif
            </div>
            @if ($e->user_id === auth()->id())
            <form method="POST" action="{{ route('tour-leader.expenses.destroy', $e) }}"
                  onsubmit="return confirm('Hapus catatan biaya ini?')">
                @csrf @method('DELETE')
                <button class="btn ghost small" type="submit">Hapus</button>
            </form>
            @endif
        </div>
    @empty
        <p class="muted">Belum ada biaya lama tercatat.</p>
    @endforelse
    </details>
</div>

<script>
// Siapkan koordinat + akurasi SOS sejak halaman dibuka,
// dan tekan-tahan 2 detik sebagai anti salah tekan.
(function () {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('sos-lat').value = pos.coords.latitude;
            document.getElementById('sos-lng').value = pos.coords.longitude;
            document.getElementById('sos-accuracy').value = pos.coords.accuracy;
            document.getElementById('sos-timestamp').value = pos.timestamp;
        }, function () {},
        {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
    }
    var form = document.getElementById('sos-form');
    var button = document.getElementById('sos-hold-btn');
    var fill = document.getElementById('sos-hold-fill');
    if (!form || !button || !fill) return;
    var holdMs = 2000, startedAt = 0, frame = null, sent = false;
    function cancelHold() {
        if (frame) cancelAnimationFrame(frame);
        frame = null;
        startedAt = 0;
        fill.style.width = '0';
    }
    function tick() {
        var progress = Math.min((Date.now() - startedAt) / holdMs, 1);
        fill.style.width = (progress * 100) + '%';
        if (progress >= 1) {
            if (!sent) {
                sent = true;
                button.disabled = true;
                form.submit();
            }
            return;
        }
        frame = requestAnimationFrame(tick);
    }
    function startHold(event) {
        if (sent || startedAt) return;
        if (event) event.preventDefault();
        startedAt = Date.now();
        frame = requestAnimationFrame(tick);
    }
    button.addEventListener('pointerdown', startHold);
    button.addEventListener('pointerup', cancelHold);
    button.addEventListener('pointerleave', cancelHold);
    button.addEventListener('pointercancel', cancelHold);
    button.addEventListener('contextmenu', function (event) {
        event.preventDefault();
    });
    button.addEventListener('keydown', function (event) {
        if ((event.key === 'Enter' || event.key === ' ') && !event.repeat) {
            startHold(event);
        }
    });
    button.addEventListener('keyup', function (event) {
        if (event.key === 'Enter' || event.key === ' ') cancelHold();
    });
})();
</script>
@endsection
