{{-- Sharelock satu tombol besar: Nyalakan / Matikan.
     Tanpa pilihan durasi; pengaman server 3 hari sejak
     kiriman terakhir. Hemat baterai adaptif (Seimbang,
     bawaan): bergerak kirim tiap ±8 detik, diam terdeteksi
     2,5 menit turun heartbeat 90 detik (status tetap nyala,
     ambang basi server 5 menit), bergerak lagi langsung
     naik. Mode Akurat selalu frekuensi tinggi (5 detik).
     SOS aktif pengirim mengabaikan hemat. Param: $shareId,
     $startUrl, $stopUrl, $shareActive, $shareAgo,
     $shareSosActive (bool, opsional). --}}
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
<div class="row" style="gap:8px;flex-wrap:wrap;align-items:center;margin:8px 0">
    <span class="muted">Mode GPS:</span>
    <span role="group" aria-label="Mode GPS sharelock"
          style="display:inline-flex;gap:4px;padding:4px;border-radius:999px;background:rgba(0,170,255,.12)">
        <button type="button" id="{{ $shareId }}-pref-seimbang"
                style="border:0;border-radius:999px;padding:7px 13px;font-weight:700;cursor:pointer;font-family:Poppins,sans-serif">Seimbang</button>
        <button type="button" id="{{ $shareId }}-pref-akurat"
                style="border:0;border-radius:999px;padding:7px 13px;font-weight:700;cursor:pointer;font-family:Poppins,sans-serif">Akurat</button>
    </span>
    <span id="{{ $shareId }}-mode" class="badge" hidden></span>
</div>
<button type="button" id="{{ $shareId }}-toggle"
        style="width:100%;padding:18px;border:0;border-radius:16px;font-size:20px;font-weight:800;cursor:pointer;color:#fff;background:{{ $shareActive ? '#e11d48' : '#16a34a' }}">
    {{ $shareActive ? 'Matikan Sharelock' : 'Nyalakan Sharelock' }}
</button>
<p class="muted">Hemat baterai: mode Seimbang mengirim tiap ±8 detik saat
bergerak, lalu heartbeat 90 detik saat diam terdeteksi (pin tetap nyala);
begitu bergerak lagi otomatis rapat lagi. Mode Akurat selalu tiap 5 detik.
Saat SOS kamu aktif, hemat diabaikan dan kiriman maksimum. Browser HP hanya
mengirim GPS selama halaman ini terbuka — tab ditutup/layar mati lama
menghentikan kiriman dan status tampil "basi" sesudah 5 menit. Akurasi
tergantung GPS HP: nyalakan lokasi presisi dan berada di area terbuka.</p>
<script>
(function () {
    var prefix = @json($shareId);
    var startUrl = @json($startUrl);
    var stopUrl = @json($stopUrl);
    var active = @json((bool) $shareActive);
    var sosActive = @json((bool) ($shareSosActive ?? false));
    var button = document.getElementById(prefix + '-toggle');
    var status = document.getElementById(prefix + '-status');
    var modeBadge = document.getElementById(prefix + '-mode');
    var prefButtons = {
        seimbang: document.getElementById(prefix + '-pref-seimbang'),
        akurat: document.getElementById(prefix + '-pref-akurat')
    };
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    var watchId = null, wakeLock = null, expiryTimer = null;
    var lastSentAt = 0, lastSentPos = null, lastSentText = '';
    var stillSince = null, currentMode = 'live', forceNext = false;
    var storageKey = 'sharelock-' + prefix;
    var preference = 'seimbang';
    try {
        if (localStorage.getItem('sharelock-preference') === 'akurat') {
            preference = 'akurat';
        }
    } catch (e) {}

    // [sharelock-decision:start] Logika murni keputusan
    // interval/mode (tanpa DOM, bisa dites node terpisah).
    function sharelockDistanceM(a, b) {
        var rad = Math.PI / 180;
        var dLat = (b.latitude - a.latitude) * rad;
        var dLng = (b.longitude - a.longitude) * rad;
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2)
            + Math.cos(a.latitude * rad) * Math.cos(b.latitude * rad)
            * Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 6371008.8 * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    }
    // state: {lastSentAt, lastSentPos, stillSince}
    // sample: {latitude, longitude, accuracy, speed}
    // opts: {preference: 'seimbang'|'akurat', sosActive, isStart}
    // hasil: {send, mode: 'live'|'hemat', intervalMs, stillSince, reason}
    function sharelockDecision(state, sample, now, opts) {
        var moved = state.lastSentPos
            ? sharelockDistanceM(state.lastSentPos, sample) : Infinity;
        var elapsed = state.lastSentAt ? now - state.lastSentAt : Infinity;
        var improved = !!(state.lastSentPos
            && typeof sample.accuracy === 'number'
            && typeof state.lastSentPos.accuracy === 'number'
            && sample.accuracy <= state.lastSentPos.accuracy * 0.5
            && (state.lastSentPos.accuracy - sample.accuracy) >= 20);
        if (opts.isStart || !state.lastSentPos) {
            return {send: true, mode: 'live', intervalMs: 8000,
                stillSince: null, reason: 'start'};
        }
        // SOS / mode Akurat: frekuensi maksimum, abaikan hemat.
        if (opts.sosActive || opts.preference === 'akurat') {
            return {send: elapsed >= 5000 || moved >= 25 || improved,
                mode: 'live', intervalMs: 5000, stillSince: null,
                reason: opts.sosActive ? 'sos' : 'akurat'};
        }
        var speed = (typeof sample.speed === 'number'
            && isFinite(sample.speed)) ? sample.speed : null;
        // Bergerak: kecepatan >=1 m/detik atau pindah >=20 m
        // dari kiriman terakhir -> live tiap 8 detik, kirim
        // segera bila sudah pindah >=50 m.
        if ((speed !== null && speed >= 1) || moved >= 20) {
            return {send: elapsed >= 8000 || moved >= 50 || improved,
                mode: 'live', intervalMs: 8000, stillSince: null,
                reason: 'bergerak'};
        }
        // Diam: pindah <10 m + kecepatan rendah. Sesudah
        // 2,5 menit diam -> hemat, heartbeat 90 detik.
        if (moved < 10 && (speed === null || speed < 1)) {
            var still = state.stillSince || now;
            if (now - still >= 150000) {
                return {send: elapsed >= 90000 || improved,
                    mode: 'hemat', intervalMs: 90000,
                    stillSince: still, reason: 'diam-hemat'};
            }
            var practicallySame = moved < 5
                && (typeof sample.accuracy !== 'number'
                    || typeof state.lastSentPos.accuracy !== 'number'
                    || Math.abs(sample.accuracy
                        - state.lastSentPos.accuracy) < 5);
            return {send: improved
                    || (!practicallySame && elapsed >= 12000),
                mode: 'live', intervalMs: 12000,
                stillSince: still, reason: 'diam-transisi'};
        }
        // Pindah 10-20 m kecepatan rendah: tetap live 10 detik.
        return {send: elapsed >= 10000 || improved,
            mode: 'live', intervalMs: 10000, stillSince: null,
            reason: 'bergerak-pelan'};
    }
    // [sharelock-decision:end]

    function paint() {
        button.textContent = active ? 'Matikan Sharelock' : 'Nyalakan Sharelock';
        button.style.background = active ? '#e11d48' : '#16a34a';
        Object.keys(prefButtons).forEach(function (key) {
            if (!prefButtons[key]) return;
            var selected = preference === key;
            prefButtons[key].style.background = selected ? '#00AAFF' : 'transparent';
            prefButtons[key].style.color = selected ? '#fff' : 'inherit';
            prefButtons[key].setAttribute('aria-pressed', selected ? 'true' : 'false');
        });
        if (modeBadge) {
            modeBadge.hidden = !active;
            modeBadge.textContent = sosActive
                ? '🆘 SOS aktif, kiriman maksimum'
                : (currentMode === 'hemat'
                    ? '🔋 Hemat baterai, diam'
                    : '📍 Live akurat');
            modeBadge.className = 'badge '
                + (currentMode === 'hemat' && !sosActive ? 'belum' : 'lunas');
        }
    }
    Object.keys(prefButtons).forEach(function (key) {
        if (!prefButtons[key]) return;
        prefButtons[key].addEventListener('click', function () {
            preference = key;
            try { localStorage.setItem('sharelock-preference', key); } catch (e) {}
            forceNext = true;
            paint();
        });
    });
    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
            body: JSON.stringify(body || {})
        });
    }
    // Wake Lock hanya saat sharelock jalan + halaman terlihat;
    // lepas saat mati/hidden supaya tidak boros baterai.
    function keepAwake() {
        if (!navigator.wakeLock || wakeLock || watchId === null
            || document.visibilityState !== 'visible') return;
        navigator.wakeLock.request('screen').then(function (lock) {
            wakeLock = lock;
            lock.addEventListener('release', function () { wakeLock = null; });
        }).catch(function () {});
    }
    function releaseAwake() {
        if (wakeLock) { wakeLock.release().catch(function () {}); wakeLock = null; }
    }
    function stopLocal(message) {
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        watchId = null;
        if (expiryTimer) clearTimeout(expiryTimer);
        expiryTimer = null;
        releaseAwake();
        try { localStorage.removeItem(storageKey); } catch (e) {}
        lastSentAt = 0; lastSentPos = null; lastSentText = '';
        stillSince = null; currentMode = 'live';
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
    function accuracyNote(accuracy) {
        if (typeof accuracy !== 'number' || !isFinite(accuracy)) return '';
        var note = ' Akurasi GPS ±' + Math.round(accuracy) + ' m.';
        if (accuracy > 500) {
            note += ' GPS sangat tidak akurat, pin tampil kuning:'
                + ' pindah ke area terbuka/nyalakan lokasi presisi.';
        } else if (accuracy > 100) {
            note += ' GPS kurang akurat, pindah ke area'
                + ' terbuka/nyalakan lokasi presisi.';
        }
        return note;
    }
    function modeNote() {
        if (sosActive) return ' Mode SOS: kiriman maksimum tiap 5 detik.';
        return currentMode === 'hemat'
            ? ' Mode hemat baterai (diam): heartbeat 90 detik, pin tetap nyala.'
            : ' Mode live akurat.';
    }
    // Posisi tampil = GPS terakhir yang valid, tanpa smoothing
    // yang mengarang posisi di antaranya.
    function showStatus(pos) {
        status.textContent = 'Sharelock nyala.'
            + accuracyNote(pos.coords.accuracy)
            + modeNote()
            + (lastSentText ? ' Terakhir terkirim ' + lastSentText + '.' : '')
            + ' Biarkan halaman ini terbuka selama di lapangan.';
        paint();
    }
    function round(value, decimals) {
        var factor = Math.pow(10, decimals);
        return Math.round(value * factor) / factor;
    }
    function send(pos, isStart) {
        var sosLat = document.getElementById('sos-lat');
        var sosLng = document.getElementById('sos-lng');
        if (sosLat && sosLng) {
            sosLat.value = pos.coords.latitude;
            sosLng.value = pos.coords.longitude;
            var sosAccuracy = document.getElementById('sos-accuracy');
            if (sosAccuracy) sosAccuracy.value = pos.coords.accuracy;
        }
        var now = Date.now();
        var sample = {
            latitude: pos.coords.latitude,
            longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy,
            speed: pos.coords.speed
        };
        var decision = sharelockDecision(
            {lastSentAt: lastSentAt, lastSentPos: lastSentPos,
                stillSince: stillSince},
            sample, now,
            {preference: preference, sosActive: sosActive,
                isStart: !!isStart});
        stillSince = decision.stillSince;
        currentMode = decision.mode;
        if (!decision.send && !forceNext) {
            if (active) showStatus(pos);
            return;
        }
        forceNext = false;
        lastSentAt = now;
        lastSentPos = {
            latitude: sample.latitude,
            longitude: sample.longitude,
            accuracy: sample.accuracy
        };
        post(startUrl, {
            latitude: round(sample.latitude, 7),
            longitude: round(sample.longitude, 7),
            accuracy: (typeof sample.accuracy === 'number'
                && isFinite(sample.accuracy))
                ? round(sample.accuracy, 1) : null,
            heading: (typeof pos.coords.heading === 'number'
                && isFinite(pos.coords.heading))
                ? round(pos.coords.heading, 1) : null,
            speed: (typeof sample.speed === 'number'
                && isFinite(sample.speed)) ? round(sample.speed, 1) : null,
            client_timestamp: pos.timestamp || now,
            client_mode: decision.mode,
            start: !!isStart
        }).then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
          .then(function (res) {
              if (!res.ok) { stopLocal(res.d.message || 'Sharelock ditolak server.'); return; }
              active = true;
              if (typeof res.d.sos_active === 'boolean') {
                  sosActive = res.d.sos_active;
                  if (sosActive) forceNext = true;
              }
              paint();
              try { localStorage.setItem(storageKey, res.d.sharing_until || ''); } catch (e) {}
              armExpiry(res.d.sharing_until);
              lastSentText = new Date().toLocaleTimeString('id-ID');
              showStatus(pos);
          }).catch(function () {
              status.textContent = 'Sharelock nyala tapi kiriman terakhir gagal,'
                  + ' mencoba lagi otomatis.' + accuracyNote(sample.accuracy);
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
        }, {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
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
        if (document.visibilityState === 'hidden') {
            releaseAwake();
            return;
        }
        if (watchId !== null) {
            keepAwake();
            forceNext = true;
            navigator.geolocation.getCurrentPosition(function (pos) { send(pos, false); },
                function () {},
                {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
        }
    });
    paint();
})();
</script>
