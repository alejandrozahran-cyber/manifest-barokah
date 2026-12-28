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
    <p class="muted">Tekan SOS, Pak Rizal dan Teh Syifa langsung dapat notifikasi beserta lokasimu.</p>
    <form method="POST" action="{{ route('tour-leader.sos', $trip) }}" id="sos-form"
          onsubmit="return confirm('Kirim SOS darurat sekarang?')">
        @csrf
        <input type="hidden" name="latitude" id="sos-lat">
        <input type="hidden" name="longitude" id="sos-lng">
        <label for="sos-message">Keterangan (opsional)</label>
        <input id="sos-message" name="message" maxlength="255" placeholder="cth. bus mogok, peserta sakit">
        <button type="submit" style="margin-top:12px;width:100%;padding:18px;border:0;border-radius:16px;background:#e11d48;color:#fff;font-size:22px;font-weight:800;cursor:pointer">🆘 SOS</button>
    </form>
</div>

<div class="card" style="margin:12px 0">
    <strong>Sharelock Live</strong>
    <p class="muted" id="share-status">
        @if ($location && $location->sharing)
            Sedang berbagi lokasi, terakhir {{ $location->recorded_at?->diffForHumans() }}. Pak Rizal dan Teh Syifa bisa melihat posisimu di peta.
        @else
            Belum berbagi lokasi. Aktifkan selama trip berjalan supaya kantor bisa memantau.
        @endif
    </p>
    <div class="row">
        <button class="btn" type="button" id="share-start">Aktifkan Sharelock</button>
        <button class="btn ghost" type="button" id="share-stop">Berhenti Berbagi</button>
    </div>
    <p class="muted">Lokasi hanya terkirim selama halaman ini terbuka dan sharelock aktif. Izinkan akses lokasi di browser HP.</p>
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
    <strong>Laporan Biaya Trip</strong>
    <p class="muted">Catat biaya yang keluar apa saja per kategori, lampirkan bukti foto struknya.</p>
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
        <label for="category">Kategori</label>
        <select id="category" name="category" required>
            @foreach ($categories as $cat)
                <option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
        <label for="description">Keterangan</label>
        <input id="description" name="description" required maxlength="255" value="{{ old('description') }}" placeholder="cth. bayar tol Jagorawi">
        <label for="amount">Nominal (Rp)</label>
        <input id="amount" name="amount" type="number" min="1" step="1" required value="{{ old('amount') }}" placeholder="cth. 150000">
        <label for="expense_date">Tanggal</label>
        <input id="expense_date" name="expense_date" type="date" required value="{{ old('expense_date', now()->format('Y-m-d')) }}">
        <label for="receipt">Bukti foto struk</label>
        <input id="receipt" name="receipt" type="file" accept="image/jpeg,image/png,image/webp" capture="environment">
        <p class="muted">Foto struk JPG/PNG/WebP maks 10 MB. Dianjurkan selalu dilampirkan.</p>
        <button class="btn" type="submit" style="margin-top:10px">Catat Biaya</button>
    </form>
    @forelse ($expenses as $e)
        <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div>
                <strong>{{ $e->category }}</strong> • {{ Rupiah::format($e->amount) }}
                <div class="muted">{{ $e->description }} • {{ $e->expense_date->translatedFormat('d F Y') }} • oleh {{ $e->user->name }}</div>
                @if ($e->receiptUrl())
                    <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">
                        <img src="{{ $e->receiptUrl() }}" alt="Struk {{ $e->category }}" style="max-width:160px;border-radius:10px;margin-top:6px">
                    </a>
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
        <p class="muted">Belum ada biaya tercatat.</p>
    @endforelse
</div>

<script>
(function () {
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    var status = document.getElementById('share-status');
    var watchId = null, lastSent = 0;
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
            body: JSON.stringify(body || {})
        });
    }
    function send(pos) {
        document.getElementById('sos-lat').value = pos.coords.latitude;
        document.getElementById('sos-lng').value = pos.coords.longitude;
        var now = Date.now();
        if (now - lastSent < 15000) return;
        lastSent = now;
        post(@json(route('tour-leader.location', $trip)), {
            latitude: pos.coords.latitude,
            longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy
        }).then(function () {
            status.textContent = 'Sharelock aktif, posisi terkirim ' + new Date().toLocaleTimeString('id-ID') + '. Biarkan halaman ini terbuka selama trip.';
        }).catch(function () {
            status.textContent = 'Sharelock aktif tapi kiriman terakhir gagal, mencoba lagi otomatis.';
        });
    }
    document.getElementById('share-start').addEventListener('click', function () {
        if (!navigator.geolocation) { status.textContent = 'HP/browser ini tidak mendukung lokasi.'; return; }
        status.textContent = 'Meminta izin lokasi…';
        watchId = navigator.geolocation.watchPosition(send, function (err) {
            status.textContent = 'Lokasi tidak bisa diakses: ' + err.message + '. Izinkan akses lokasi lalu coba lagi.';
        }, {enableHighAccuracy: true, maximumAge: 10000});
    });
    document.getElementById('share-stop').addEventListener('click', function () {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        post(@json(route('tour-leader.location.stop', $trip))).then(function () {
            status.textContent = 'Sharelock berhenti. Kantor tidak lagi melihat posisimu.';
        });
    });
    // Siapkan koordinat SOS sejak halaman dibuka.
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('sos-lat').value = pos.coords.latitude;
            document.getElementById('sos-lng').value = pos.coords.longitude;
        }, function () {}, {maximumAge: 60000});
    }
})();
</script>
@endsection
