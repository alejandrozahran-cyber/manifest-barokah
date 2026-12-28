@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Sharelock live, SOS, dan laporan biaya semua trip. Pak Rizal (Owner), Teh Syifa (Operasional), dan Zahran (Marketing) sama-sama bisa melihat posisi tour leader di halaman ini; lokasi diperbarui otomatis tanpa reload. Mengelola lapangan (tugaskan, tanggapi SOS, undangan) hanya Pak Rizal dan Teh Syifa.</p>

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
        @if ($me->canManageField())
        <div class="row">
            @if ($sos->status === 'aktif')
            <form method="POST" action="{{ route('pantau.sos.ack', $sos) }}">@csrf
                <button class="btn small" type="submit">Tangani</button></form>
            @endif
            <form method="POST" action="{{ route('pantau.sos.resolve', $sos) }}"
                  onsubmit="return confirm('SOS ini sudah selesai?')">@csrf
                <button class="btn ghost small" type="submit">Selesai</button></form>
        </div>
        @endif
    </div>
    @endforeach
</div>
@endif

<div class="card" style="margin:12px 0">
    <strong>Peta Sharelock Tour Leader</strong>
    <p class="muted" style="margin:4px 0 0">Posisi tour leader yang sesi sharelock-nya masih berlaku (pilihan durasi 1 jam sampai 3 hari), terlihat oleh Pak Rizal (Owner), Teh Syifa (Operasional), dan Zahran (Marketing).</p>
    <div id="monitor-locations" class="row" style="gap:8px;flex-wrap:wrap;margin-top:8px">
        @forelse ($monitorLocations as $mon)
            <span class="badge {{ $mon->isStale() ? 'belum' : 'lunas' }}">📍 {{ $mon->user->name }} ({{ $mon->user->roleLabel() }}) {{ $mon->isStale() ? 'basi' : 'live' }}, {{ $mon->recorded_at?->diffForHumans() }}</span>
        @empty
            <span class="muted">Pemantau belum berbagi posisi; aktifkan Sharelock Saya di bawah supaya posisi pemantau ikut tampil.</span>
        @endforelse
    </div>
    <div id="live-locations">
    @forelse ($leaderLocations as $loc)
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div>
                    <strong>{{ $loc->user->name }}</strong> • {{ $loc->trip?->name }}
                    @if ($loc->isStale())<span class="badge belum">Basi, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                    @else<span class="badge lunas">Live, {{ $loc->recorded_at?->diffForHumans() }}</span>@endif
                    @if ($loc->sharingUntilLabel())<span class="muted">sharelock {{ $loc->sharingUntilLabel() }}</span>@endif
                </div>
                <a class="btn ghost small" href="{{ $loc->mapsUrl() }}" target="_blank" rel="noopener">Buka Peta</a>
            </div>
            @php $monitor = $monitorLocations->firstWhere('user_id', $me->id) ?? $monitorLocations->first(); @endphp
            @if ($monitor)
                <div class="muted" style="margin-top:6px">📍 {{ $monitor->user->name }} ({{ $monitor->user->roleLabel() }}) → 🏁 {{ $loc->user->name }} (Tour Leader)</div>
                <iframe title="Peta {{ $monitor->user->name }} ke {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?saddr={{ $monitor->latitude }},{{ $monitor->longitude }}&daddr={{ $loc->latitude }},{{ $loc->longitude }}&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @else
                <div class="muted" style="margin-top:6px">Belum ada pemantau yang berbagi posisi, peta menampilkan tour leader saja.</div>
                <iframe title="Peta {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?q={{ $loc->latitude }},{{ $loc->longitude }}&z=15&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @endif
        </div>
    @empty
        <p class="muted">Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.</p>
    @endforelse
    </div>
</div>

<div class="card" style="margin:12px 0">
    <strong>Sharelock Saya ({{ $me->name }})</strong>
    <p class="muted">Aktifkan supaya posisimu tampil di peta bersama posisi tour leader. Pilih durasi 1 jam sampai 3 hari; otomatis berhenti saat durasi habis. Browser HP hanya mengirim GPS selama halaman ini terbuka — tab ditutup/layar mati lama menghentikan kiriman, posisi terakhir tampil "basi" sampai durasi habis, dan membuka lagi halaman ini otomatis melanjutkan selama belum kedaluwarsa.</p>
    @php $myLoc = $monitorLocations->firstWhere('user_id', $me->id); @endphp
    @if ($myLoc)
        <span class="badge {{ $myLoc->isStale() ? 'belum' : 'lunas' }}">{{ $myLoc->isStale() ? 'Basi' : 'Live' }}, terakhir {{ $myLoc->recorded_at?->diffForHumans() }}</span>
    @endif
    <label for="my-share-duration">Durasi sharelock saya</label>
    <select id="my-share-duration">
        <option value="1">1 jam</option>
        <option value="3">3 jam</option>
        <option value="6">6 jam</option>
        <option value="12" selected>12 jam</option>
        <option value="24">1 hari (24 jam)</option>
        <option value="48">2 hari (48 jam)</option>
        <option value="72">3 hari (72 jam)</option>
    </select>
    <div class="row" style="gap:8px;margin-top:8px">
        <button class="btn" type="button" id="my-sharelock-start">Aktifkan Sharelock Saya</button>
        <button class="btn ghost" type="button" id="my-sharelock-stop">Berhenti Berbagi</button>
    </div>
    <p class="muted" id="my-sharelock-status"></p>
</div>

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
        @if ($me->canManageField())
        <details style="margin-top:8px">
            <summary style="cursor:pointer">Ubah profil {{ $leader->name }}</summary>
            @include('tour-leader._profile-form', [
                'profileUser' => $leader,
                'action' => route('pantau.profile.update', $leader),
            ])
        </details>
        @endif
    </div>
    @empty
        <p class="muted">Belum ada akun tour leader, buat dulu di bawah.</p>
    @endforelse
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
            @if ($me->canManageField())
            @foreach ($trip->tourLeaders as $leader)
                <form method="POST" action="{{ route('pantau.unassign', [$trip, $leader]) }}" style="display:inline"
                      onsubmit="return confirm('Lepas penugasan {{ $leader->name }} dari trip ini?')">
                    @csrf @method('DELETE')
                    <button class="btn ghost small" type="submit">Lepas {{ $leader->name }}</button>
                </form>
            @endforeach
            @endif
        </div>
    @empty
        <p class="muted">Belum ada trip.</p>
    @endforelse
</div>

@if ($me->canManageField())
<div class="card" style="margin:12px 0">
    <strong>Tugaskan Tour Leader ke Trip</strong>
    <form method="POST" action="{{ route('pantau.assign') }}">
        @csrf
        <label for="assign-user">Tour leader</label>
        <select id="assign-user" name="user_id" required>
            @forelse ($tourLeaders as $leader)
                <option value="{{ $leader->id }}">{{ $leader->name }} ({{ $leader->username }})</option>
            @empty
                <option value="">Belum ada akun tour leader, beri kode undangan di bawah</option>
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
    <strong>Kode Undangan Tour Leader</strong>
    <p class="muted">Tiap tour leader punya akun sendiri-sendiri: buat satu kode untuk satu orang, sampaikan langsung ke dia, lalu dia daftar sendiri (nama + username + password pilihannya, tanpa email) di halaman Daftar Tour Leader. Admin tidak membuatkan akun tour leader dari akun lain. Kode sekali pakai, berlaku 7 hari, hanya tampil sekali saat dibuat.</p>
    <form method="POST" action="{{ route('pantau.invites.store') }}">
        @csrf
        <button class="btn" type="submit">Buat Kode Undangan</button>
    </form>
    @forelse ($invites as $invite)
        <div class="row between" style="padding:8px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <span class="muted">Dibuat {{ $invite->created_at->diffForHumans() }}
                oleh {{ $invite->creator?->name ?? 'admin' }} •
                @if ($invite->used_at)
                    dipakai {{ $invite->usedBy?->name }} ({{ $invite->usedBy?->username }})
                @elseif ($invite->expires_at->isPast())
                    kedaluwarsa
                @else
                    berlaku sampai {{ $invite->expires_at->translatedFormat('d M Y H.i') }}
                @endif
            </span>
            @if (! $invite->used_at && $invite->expires_at->isFuture())
            <form method="POST" action="{{ route('pantau.invites.destroy', $invite) }}"
                  onsubmit="return confirm('Cabut kode undangan ini?')">
                @csrf @method('DELETE')
                <button class="btn ghost small" type="submit">Cabut</button>
            </form>
            @endif
        </div>
    @empty
        <p class="muted">Belum ada kode undangan dibuat.</p>
    @endforelse
</div>

<div class="card" style="margin:12px 0">
    <strong>Buat Akun Owner (Pak Rizal)</strong>
    <p class="muted">Khusus akun Owner. Password kamu tentukan sendiri di sini, lalu sampaikan langsung ke Pak Rizal. Tidak ada password bawaan. Akun tour leader tidak dibuat di sini — pakai kode undangan di atas.</p>
    <form method="POST" action="{{ route('pantau.accounts.store') }}">
        @csrf
        <input type="hidden" name="role" value="owner">
        <label for="acc-name">Nama</label>
        <input id="acc-name" name="name" required maxlength="255" placeholder="cth. Rizal">
        <label for="acc-username">Username login</label>
        <input id="acc-username" name="username" required maxlength="50" placeholder="cth. pakrizal">
        <label for="acc-email">Email (opsional, untuk lupa sandi)</label>
        <input id="acc-email" name="email" type="email" maxlength="255" placeholder="cth. nama@email.com">
        <label for="acc-password">Password (min. 8 karakter)</label>
        <input id="acc-password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <label for="acc-password-confirm">Ulangi password</label>
        <input id="acc-password-confirm" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
        <button class="btn" type="submit" style="margin-top:10px">Buat Akun Owner</button>
    </form>
</div>
@endif

<script>
// Sharelock saya (pemantau): durasi 1 jam s.d. 3 hari,
// kirim posisi GPS berkala selama halaman Pantau terbuka,
// otomatis lanjut bila halaman dibuka lagi sebelum
// kedaluwarsa. Browser tidak bisa GPS latar belakang sejati.
(function () {
    var watchId = null, wakeLock = null, expiryTimer = null, lastSent = 0;
    var storageKey = 'sharelock-pantau-{{ $me->id }}';
    var status = document.getElementById('my-sharelock-status');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    function keepAwake() {
        if (navigator.wakeLock && !wakeLock) {
            navigator.wakeLock.request('screen').then(function (lock) {
                wakeLock = lock;
                lock.addEventListener('release', function () { wakeLock = null; });
            }).catch(function () {});
        }
    }
    function stopLocal(message) {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        if (expiryTimer) clearTimeout(expiryTimer);
        expiryTimer = null;
        if (wakeLock) { wakeLock.release().catch(function () {}); wakeLock = null; }
        try { localStorage.removeItem(storageKey); } catch (e) {}
        if (message && status) status.textContent = message;
    }
    function armExpiry(untilIso) {
        if (expiryTimer) clearTimeout(expiryTimer);
        if (!untilIso) return;
        var ms = new Date(untilIso).getTime() - Date.now();
        if (ms <= 0) { stopLocal('Sharelock kedaluwarsa. Pilih durasi lalu aktifkan lagi.'); return; }
        expiryTimer = setTimeout(function () {
            stopLocal('Durasi sharelock habis, berbagi lokasi berhenti otomatis.');
        }, Math.min(ms, 2147483647));
    }
    function send(pos, isStart) {
        var now = Date.now();
        if (!isStart && now - lastSent < 15000) return;
        lastSent = now;
        var body = {latitude: pos.coords.latitude, longitude: pos.coords.longitude, accuracy: pos.coords.accuracy};
        if (isStart) {
            body.start = true;
            body.duration_hours = parseInt(document.getElementById('my-share-duration').value, 10);
        }
        fetch(@json(route('pantau.location')), {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(body)
        }).then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
          .then(function (res) {
              if (!res.ok) { stopLocal(res.d.message || 'Sharelock ditolak server.'); return; }
              try { localStorage.setItem(storageKey, res.d.sharing_until || ''); } catch (e) {}
              armExpiry(res.d.sharing_until);
              status.textContent = 'Sharelock aktif ' + (res.d.sharing_until_label || '')
                  + ', posisi terkirim ' + new Date().toLocaleTimeString('id-ID') + '.';
          }).catch(function () { status.textContent = 'Gagal mengirim posisi, cek koneksi.'; });
    }
    function begin(isStart) {
        if (!navigator.geolocation) { status.textContent = 'HP/browser ini tidak mendukung GPS.'; return; }
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        var first = true;
        watchId = navigator.geolocation.watchPosition(function (pos) {
            send(pos, isStart && first);
            first = false;
        }, function () {
            status.textContent = 'Izin lokasi ditolak atau GPS mati.';
        }, {enableHighAccuracy: true, maximumAge: 10000});
        keepAwake();
    }
    document.getElementById('my-sharelock-start')?.addEventListener('click', function () {
        status.textContent = 'Meminta izin lokasi…';
        begin(true);
    });
    document.getElementById('my-sharelock-stop')?.addEventListener('click', function () {
        stopLocal('Berhenti berbagi lokasi.');
        fetch(@json(route('pantau.location.stop')), {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf}
        });
    });
    try {
        var savedUntil = localStorage.getItem(storageKey);
        if (savedUntil && new Date(savedUntil).getTime() > Date.now()) {
            status.textContent = 'Melanjutkan sharelock yang masih berlaku…';
            begin(false);
            armExpiry(savedUntil);
        }
    } catch (e) {}
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && watchId !== null) {
            keepAwake();
            lastSent = 0;
            navigator.geolocation.getCurrentPosition(function (pos) { send(pos, false); },
                function () {}, {maximumAge: 0});
        }
    });
})();
// Perbarui posisi tour leader + pemantau tiap 15 detik tanpa
// reload, supaya Pak Rizal dan Teh Syifa melihat TL bergerak.
// Render ulang hanya bila posisi/status benar-benar berubah,
// agar iframe peta tidak berkedip. Semua teks lewat textContent.
(function () {
    var meId = @json($me->id);
    var lastSignature = null;
    function el(tag, text, style) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (style) node.setAttribute('style', style);
        return node;
    }
    function render(d) {
        var leaders = d.locations.filter(function (l) { return l.is_tour_leader; });
        var monitors = d.locations.filter(function (l) { return l.is_monitor; });
        var signature = JSON.stringify(d.locations.map(function (l) {
            return [l.user_id, l.lat, l.lng, l.stale];
        }));
        if (signature === lastSignature) return;
        lastSignature = signature;

        var monBox = document.getElementById('monitor-locations');
        if (monBox) {
            monBox.replaceChildren();
            if (!monitors.length) {
                monBox.appendChild(el('span',
                    'Pemantau belum berbagi posisi; aktifkan Sharelock Saya di bawah supaya posisi pemantau ikut tampil.'));
                monBox.firstChild.className = 'muted';
            }
            monitors.forEach(function (m) {
                var chip = el('span', '📍 ' + m.name + ' (' + m.role + ') '
                    + (m.stale ? 'basi' : 'live') + ', ' + (m.ago || ''));
                chip.className = 'badge ' + (m.stale ? 'belum' : 'lunas');
                monBox.appendChild(chip);
            });
        }

        var box = document.getElementById('live-locations');
        if (!box) return;
        box.replaceChildren();
        if (!leaders.length) {
            var empty = el('p', 'Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.');
            empty.className = 'muted';
            box.appendChild(empty);
            return;
        }
        var mine = monitors.filter(function (m) { return m.user_id === meId; })[0]
            || monitors[0] || null;
        leaders.forEach(function (loc) {
            var wrap = el('div', null, 'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            var head = el('div', null, null); head.className = 'row between';
            var title = el('div');
            title.appendChild(el('strong', loc.name));
            title.appendChild(document.createTextNode(' • ' + (loc.trip || '')));
            var badge = el('span', (loc.stale ? 'Basi, terakhir ' : 'Live, ') + (loc.ago || '')
                + (loc.sharing_until_label ? ' • sharelock ' + loc.sharing_until_label : ''));
            badge.className = 'badge ' + (loc.stale ? 'belum' : 'lunas');
            title.appendChild(document.createTextNode(' '));
            title.appendChild(badge);
            head.appendChild(title);
            if (loc.maps) {
                var link = el('a', 'Buka Peta'); link.className = 'btn ghost small';
                link.href = loc.maps; link.target = '_blank'; link.rel = 'noopener';
                head.appendChild(link);
            }
            wrap.appendChild(head);
            var note = el('div', mine
                ? '📍 ' + mine.name + ' (' + mine.role + ') → 🏁 ' + loc.name + ' (Tour Leader)'
                : 'Belum ada pemantau yang berbagi posisi, peta menampilkan tour leader saja.');
            note.className = 'muted'; note.setAttribute('style', 'margin-top:6px');
            wrap.appendChild(note);
            var frame = document.createElement('iframe');
            frame.title = 'Peta ' + loc.name;
            frame.loading = 'lazy';
            frame.setAttribute('style', 'width:100%;height:320px;border:0;border-radius:14px;margin-top:8px');
            frame.src = mine
                ? 'https://www.google.com/maps?saddr=' + mine.lat + ',' + mine.lng
                    + '&daddr=' + loc.lat + ',' + loc.lng + '&output=embed'
                : 'https://www.google.com/maps?q=' + loc.lat + ',' + loc.lng + '&z=15&output=embed';
            wrap.appendChild(frame);
            box.appendChild(wrap);
        });
    }
    function poll() {
        fetch(@json(route('pantau.data')), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.sos.length && !document.getElementById('sos-banner')) { location.reload(); return; }
                render(d);
            }).catch(function () {});
    }
    setInterval(poll, 15000);
})();
</script>
@endsection
