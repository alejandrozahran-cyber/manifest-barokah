@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Sharelock live, SOS, dan laporan biaya semua trip. Halaman ini untuk Pak Rizal dan Teh Syifa, data lokasi diperbarui otomatis.</p>

@if ($activeSos->isNotEmpty())
<div class="card" style="margin:12px 0;border:2px solid #e11d48" id="sos-banner">
    <strong style="color:#e11d48">🆘 SOS AKTIF ({{ $activeSos->count() }})</strong>
    @foreach ($activeSos as $sos)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(225,29,72,.35)">
        <div>
            <strong>{{ $sos->user->name }}</strong> • {{ $sos->trip?->name ?? 'Tanpa trip' }}
            <span class="badge belum">{{ $sos->status === 'aktif' ? 'Belum ditangani' : 'Sedang ditangani' }}</span>
            @if ($sos->message)<div>{{ $sos->message }}</div>@endif
            <div class="muted">{{ $sos->created_at->diffForHumans() }}
                @if ($sos->mapsUrl()) • <a href="{{ $sos->mapsUrl() }}" target="_blank" rel="noopener">Lihat lokasi di peta</a>@endif
            </div>
        </div>
        <div class="row">
            @if ($sos->status === 'aktif')
            <form method="POST" action="{{ route('pantau.sos.ack', $sos) }}">@csrf
                <button class="btn small" type="submit">Tangani</button></form>
            @endif
            <form method="POST" action="{{ route('pantau.sos.resolve', $sos) }}"
                  onsubmit="return confirm('SOS ini sudah selesai?')">@csrf
                <button class="btn ghost small" type="submit">Selesai</button></form>
        </div>
    </div>
    @endforeach
</div>
@endif

<div class="card" style="margin:12px 0">
    <strong>Profil Tour Leader</strong>
    @forelse ($tourLeaders as $leader)
    <div style="padding:12px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <div class="row" style="gap:14px;align-items:flex-start">
            @if ($leader->profilePhotoUrl())
                <img src="{{ $leader->profilePhotoUrl() }}" alt="Foto {{ $leader->name }}"
                     style="width:72px;height:72px;border-radius:50%;object-fit:cover">
            @else
                <span aria-hidden="true" style="width:72px;height:72px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#00AAFF;color:#fff;font-size:28px;font-weight:700">{{ mb_strtoupper(mb_substr($leader->name, 0, 1)) }}</span>
            @endif
            <div style="flex:1;min-width:200px">
                <strong style="font-size:18px">{{ $leader->name }}</strong>
                <span class="muted">• {{ $leader->username }}</span>
                <div>
                    @if ($leader->whatsapp)
                        WA: <a href="{{ $leader->whatsappUrl() }}" target="_blank" rel="noopener">{{ $leader->whatsapp }}</a>
                    @else <span class="muted">WA belum diisi</span> @endif
                </div>
                <div>
                    @if ($leader->displayEmail())
                        Email: <a href="mailto:{{ $leader->displayEmail() }}">{{ $leader->displayEmail() }}</a>
                    @else <span class="muted">Email belum diisi</span> @endif
                </div>
                @if ($leader->experience)
                    <div class="muted">Pengalaman: {{ $leader->experience }}</div>
                @else
                    <div class="muted">Pengalaman belum diisi</div>
                @endif
            </div>
        </div>
        <details style="margin-top:8px">
            <summary style="cursor:pointer">Ubah profil {{ $leader->name }}</summary>
            @include('tour-leader._profile-form', [
                'profileUser' => $leader,
                'action' => route('pantau.profile.update', $leader),
            ])
        </details>
    </div>
    @empty
        <p class="muted">Belum ada akun tour leader, buat dulu di bawah.</p>
    @endforelse
</div>

<div class="card" style="margin:12px 0">
    <strong>Sharelock Saya ({{ $me->name }})</strong>
    <p class="muted">Aktifkan supaya posisi Pak Rizal / Teh Syifa tampil di peta bersama posisi tour leader. Lokasi hanya terkirim selama halaman ini terbuka.</p>
    @php $myLoc = $monitorLocations->firstWhere('user_id', $me->id); @endphp
    @if ($myLoc)
        <span class="badge {{ $myLoc->isStale() ? 'belum' : 'lunas' }}">{{ $myLoc->isStale() ? 'Basi' : 'Live' }}, terakhir {{ $myLoc->recorded_at?->diffForHumans() }}</span>
    @endif
    <div class="row" style="gap:8px;margin-top:8px">
        <button class="btn" type="button" id="my-sharelock-start">Aktifkan Sharelock Saya</button>
        <button class="btn ghost" type="button" id="my-sharelock-stop">Berhenti Berbagi</button>
    </div>
    <p class="muted" id="my-sharelock-status"></p>
</div>

<div class="card" style="margin:12px 0">
    <strong>Peta Sharelock: Pak Rizal &amp; Tour Leader</strong>
    <div id="live-locations">
    @forelse ($leaderLocations as $loc)
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div>
                    <strong>{{ $loc->user->name }}</strong> • {{ $loc->trip?->name }}
                    @if ($loc->isStale())<span class="badge belum">Basi, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                    @else<span class="badge lunas">Live, {{ $loc->recorded_at?->diffForHumans() }}</span>@endif
                </div>
                <a class="btn ghost small" href="{{ $loc->mapsUrl() }}" target="_blank" rel="noopener">Buka Peta</a>
            </div>
            @php $monitor = $monitorLocations->first(); @endphp
            @if ($monitor)
                <div class="muted" style="margin-top:6px">📍 {{ $monitor->user->name }} ({{ $monitor->user->roleLabel() }}) → 🏁 {{ $loc->user->name }} (Tour Leader)</div>
                <iframe title="Peta {{ $monitor->user->name }} ke {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?saddr={{ $monitor->latitude }},{{ $monitor->longitude }}&daddr={{ $loc->latitude }},{{ $loc->longitude }}&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @else
                <div class="muted" style="margin-top:6px">Posisi Pak Rizal belum dibagikan, peta menampilkan tour leader saja. Aktifkan Sharelock Saya di atas.</div>
                <iframe title="Peta {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?q={{ $loc->latitude }},{{ $loc->longitude }}&z=15&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @endif
        </div>
    @empty
        <p class="muted">Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.</p>
    @endforelse
    @if ($leaderLocations->isEmpty() && $monitorLocations->isNotEmpty())
        @foreach ($monitorLocations as $loc)
            <div class="muted" style="margin-top:6px">📍 {{ $loc->user->name }} ({{ $loc->user->roleLabel() }}) sedang berbagi lokasi.</div>
            <iframe title="Peta {{ $loc->user->name }}" loading="lazy"
                src="https://www.google.com/maps?q={{ $loc->latitude }},{{ $loc->longitude }}&z=15&output=embed"
                style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
        @endforeach
    @endif
</div>

<div class="card" style="margin:12px 0">
    <strong>Laporan Biaya per Trip</strong>
    @forelse ($trips as $trip)
        @php $cats = $byCategory[$trip->id] ?? []; @endphp
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div><strong>{{ $trip->name }}</strong>
                    <span class="muted">• {{ $trip->departure_date->translatedFormat('d F Y') }}
                    • Tour leader: {{ $trip->tourLeaders->pluck('name')->join(', ') ?: 'belum ditugaskan' }}</span></div>
                <strong>{{ Rupiah::format($trip->expenses->sum('amount')) }}</strong>
            </div>
            @foreach ($cats as $cat => $sum)
                <div class="row between" style="padding:4px 0 4px 14px">
                    <span class="muted">{{ $cat }}</span><span>{{ Rupiah::format($sum) }}</span>
                </div>
            @endforeach
            @foreach ($trip->expenses as $e)
                <div class="row between" style="padding:4px 0 4px 14px">
                    <span class="muted">{{ $e->expense_date->format('d/m') }} {{ $e->category }} — {{ $e->description }} ({{ $e->user->name }})
                        @if ($e->receiptUrl()) • <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">foto struk</a>
                        @else • <span class="badge belum">tanpa struk</span>@endif
                    </span>
                    <span>{{ Rupiah::format($e->amount) }}</span>
                </div>
            @endforeach
            @foreach ($trip->tourLeaders as $leader)
                <form method="POST" action="{{ route('pantau.unassign', [$trip, $leader]) }}" style="display:inline"
                      onsubmit="return confirm('Lepas penugasan {{ $leader->name }} dari trip ini?')">
                    @csrf @method('DELETE')
                    <button class="btn ghost small" type="submit">Lepas {{ $leader->name }}</button>
                </form>
            @endforeach
        </div>
    @empty
        <p class="muted">Belum ada trip.</p>
    @endforelse
</div>

<div class="card" style="margin:12px 0">
    <strong>Tugaskan Tour Leader ke Trip</strong>
    <form method="POST" action="{{ route('pantau.assign') }}">
        @csrf
        <label for="assign-user">Tour leader</label>
        <select id="assign-user" name="user_id" required>
            @forelse ($tourLeaders as $leader)
                <option value="{{ $leader->id }}">{{ $leader->name }} ({{ $leader->username }})</option>
            @empty
                <option value="">Belum ada akun tour leader, buat dulu di bawah</option>
            @endforelse
        </select>
        <label for="assign-trip">Trip</label>
        <select id="assign-trip" name="trip_id" required>
            @foreach ($allTrips as $trip)
                <option value="{{ $trip->id }}">{{ $trip->name }} — {{ $trip->departure_date->translatedFormat('d F Y') }}</option>
            @endforeach
        </select>
        <button class="btn" type="submit" style="margin-top:10px">Tugaskan</button>
    </form>
</div>

<div class="card" style="margin:12px 0">
    <strong>Buat Akun Tour Leader / Owner</strong>
    <p class="muted">Password kamu tentukan sendiri di sini, lalu sampaikan langsung ke orangnya. Tidak ada password bawaan. Isi email asli supaya tour leader bisa lupa sandi sendiri dan mengatur profilnya.</p>
    <form method="POST" action="{{ route('pantau.accounts.store') }}" enctype="multipart/form-data">
        @csrf
        <label for="acc-name">Nama</label>
        <input id="acc-name" name="name" required maxlength="255" placeholder="cth. Asep">
        <label for="acc-username">Username login</label>
        <input id="acc-username" name="username" required maxlength="50" placeholder="cth. asep">
        <label for="acc-role">Role</label>
        <select id="acc-role" name="role" required>
            <option value="tour_leader">Tour Leader</option>
            <option value="owner">Owner (Pak Rizal, pantau semua)</option>
        </select>
        <label for="acc-email">Email (profil + lupa sandi)</label>
        <input id="acc-email" name="email" type="email" maxlength="255" placeholder="cth. nama@email.com">
        <label for="acc-whatsapp">Nomor WhatsApp (profil)</label>
        <input id="acc-whatsapp" name="whatsapp" maxlength="20" inputmode="tel" placeholder="cth. 081234567890">
        <label for="acc-experience">Pengalaman (profil tour leader)</label>
        <textarea id="acc-experience" name="experience" rows="2" maxlength="2000" placeholder="cth. 5 tahun tour leader Pangalengan, Lembang"></textarea>
        <label for="acc-photo">Foto profil</label>
        <input id="acc-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
        <label for="acc-password">Password (min. 8 karakter)</label>
        <input id="acc-password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <label for="acc-password-confirm">Ulangi password</label>
        <input id="acc-password-confirm" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
        <button class="btn" type="submit" style="margin-top:10px">Buat Akun</button>
    </form>
</div>

<script>
// Sharelock saya (Pak Rizal / Teh Syifa): kirim posisi GPS
// berkala selama halaman Pantau terbuka.
(function () {
    var watchId = null;
    var status = document.getElementById('my-sharelock-status');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    function send(pos) {
        fetch(@json(route('pantau.location')), {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify({latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy})
        }).then(function () { status.textContent = 'Sharelock aktif, posisi terkirim ' + new Date().toLocaleTimeString('id-ID') + '.'; })
          .catch(function () { status.textContent = 'Gagal mengirim posisi, cek koneksi.'; });
    }
    document.getElementById('my-sharelock-start')?.addEventListener('click', function () {
        if (!navigator.geolocation) { status.textContent = 'HP/browser ini tidak mendukung GPS.'; return; }
        status.textContent = 'Meminta izin lokasi…';
        watchId = navigator.geolocation.watchPosition(send, function () {
            status.textContent = 'Izin lokasi ditolak atau GPS mati.';
        }, {enableHighAccuracy: true, maximumAge: 10000});
    });
    document.getElementById('my-sharelock-stop')?.addEventListener('click', function () {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        fetch(@json(route('pantau.location.stop')), {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}
        }).then(function () { status.textContent = 'Berhenti berbagi lokasi.'; });
    });
})();
// Perbarui daftar lokasi + banner SOS tiap 30 detik tanpa reload.
setInterval(function () {
    fetch(@json(route('pantau.data')), {headers: {'Accept': 'application/json'}})
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.sos.length && !document.getElementById('sos-banner')) location.reload();
        }).catch(function () {});
}, 30000);
</script>
@endsection
