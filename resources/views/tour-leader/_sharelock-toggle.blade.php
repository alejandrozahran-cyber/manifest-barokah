{{-- Sharelock satu tombol besar: Nyalakan / Matikan.
     Tanpa pilihan durasi; pengaman server 3 hari sejak
     kiriman terakhir. Param: $shareId, $startUrl, $stopUrl,
     $shareActive (bool), $shareAgo (string|null). --}}
<p class="muted" id="{{ $shareId }}-status">
    @if ($shareActive)
        Sharelock <strong>nyala</strong>@if ($shareAgo), terakhir update {{ $shareAgo }}@endif.
        Semua akun Manifest bisa melihat statusmu nyala; peta posisimu
        dilihat Pak Rizal, Teh Syifa, dan Zahran di Pantau.
    @else
        Sharelock <strong>mati</strong>. Tekan tombol di bawah untuk menyalakan,
        tekan lagi untuk mematikan. Tidak perlu pilih durasi.
    @endif
</p>
<button type="button" id="{{ $shareId }}-toggle"
        style="width:100%;padding:18px;border:0;border-radius:16px;font-size:20px;font-weight:800;cursor:pointer;color:#fff;background:{{ $shareActive ? '#e11d48' : '#16a34a' }}">
    {{ $shareActive ? 'Matikan Sharelock' : 'Nyalakan Sharelock' }}
</button>
<p class="muted">Browser HP hanya mengirim GPS selama halaman ini terbuka —
tab ditutup atau layar mati lama menghentikan kiriman dan statusmu tampil
"basi". Buka lagi halaman ini, sharelock lanjut sendiri selama belum
kedaluwarsa (pengaman server 3 hari sejak kiriman terakhir).
Selama nyala, layar diusahakan tetap menyala.</p>
<script>
(function () {
    var prefix = @json($shareId);
    var startUrl = @json($startUrl);
    var stopUrl = @json($stopUrl);
    var active = @json((bool) $shareActive);
    var button = document.getElementById(prefix + '-toggle');
    var status = document.getElementById(prefix + '-status');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    var watchId = null, wakeLock = null, expiryTimer = null, lastSent = 0;
    var storageKey = 'sharelock-' + prefix;
    function paint() {
        button.textContent = active ? 'Matikan Sharelock' : 'Nyalakan Sharelock';
        button.style.background = active ? '#e11d48' : '#16a34a';
    }
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(body || {})
        });
    }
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
        active = false;
        paint();
        if (message) status.textContent = message;
    }
    function armExpiry(untilIso) {
        if (expiryTimer) clearTimeout(expiryTimer);
        if (!untilIso) return;
        var ms = new Date(untilIso).getTime() - Date.now();
        if (ms <= 0) { stopLocal('Sharelock kedaluwarsa. Tekan Nyalakan Sharelock lagi bila masih di lapangan.'); return; }
        expiryTimer = setTimeout(function () {
            stopLocal('Sharelock berhenti otomatis (pengaman 3 hari). Tekan Nyalakan Sharelock lagi bila perlu.');
        }, Math.min(ms, 2147483647));
    }
    function send(pos, isStart) {
        var sosLat = document.getElementById('sos-lat');
        var sosLng = document.getElementById('sos-lng');
        if (sosLat && sosLng) {
            sosLat.value = pos.coords.latitude;
            sosLng.value = pos.coords.longitude;
        }
        var now = Date.now();
        if (!isStart && now - lastSent < 15000) return;
        lastSent = now;
        post(startUrl, {
            latitude: pos.coords.latitude,
            longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy,
            start: !!isStart
        }).then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
          .then(function (res) {
              if (!res.ok) { stopLocal(res.d.message || 'Sharelock ditolak server.'); return; }
              active = true;
              paint();
              try { localStorage.setItem(storageKey, res.d.sharing_until || ''); } catch (e) {}
              armExpiry(res.d.sharing_until);
              status.textContent = 'Sharelock nyala, posisi terkirim '
                  + new Date().toLocaleTimeString('id-ID')
                  + '. Biarkan halaman ini terbuka selama di lapangan.';
          }).catch(function () {
              status.textContent = 'Sharelock nyala tapi kiriman terakhir gagal, mencoba lagi otomatis.';
          });
    }
    function begin(isStart) {
        if (!navigator.geolocation) { status.textContent = 'HP/browser ini tidak mendukung lokasi.'; return; }
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        var first = true;
        watchId = navigator.geolocation.watchPosition(function (pos) {
            send(pos, isStart && first);
            first = false;
        }, function (err) {
            status.textContent = 'Lokasi tidak bisa diakses: ' + err.message + '. Izinkan akses lokasi lalu coba lagi.';
        }, {enableHighAccuracy: true, maximumAge: 10000});
        keepAwake();
    }
    button.addEventListener('click', function () {
        if (active) {
            stopLocal('Sharelock mati. Statusmu sekarang mati untuk semua orang.');
            post(stopUrl);
        } else {
            status.textContent = 'Meminta izin lokasi…';
            begin(true);
        }
    });
    // Buka lagi halaman: lanjut sendiri selama sesi server
    // masih berlaku.
    try {
        var savedUntil = localStorage.getItem(storageKey);
        if (active && savedUntil && new Date(savedUntil).getTime() > Date.now()) {
            status.textContent = 'Melanjutkan sharelock yang masih nyala…';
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
    paint();
})();
</script>
