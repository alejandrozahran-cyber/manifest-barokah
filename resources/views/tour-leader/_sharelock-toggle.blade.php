{{-- Sharelock ala WhatsApp live location: Bagikan Lokasi
     Langsung -> lembar pilihan durasi 15 menit / 1 jam /
     8 jam / Sampai saya matikan (maksimal 3 hari) +
     pratinjau peta kecil posisi sendiri + pilihan laporan
     trip hari itu -> Bagikan. Selama aktif kartu status
     "Berbagi lokasi langsung • sisa waktu" + hitung mundur
     + Berhenti Berbagi + Perpanjang/Ubah Durasi tanpa mati
     dulu; berhenti otomatis saat durasi habis (expiry
     server). Hemat baterai adaptif tetap: Seimbang bergerak
     ±8 detik, diam 2,5 menit heartbeat 90 detik; Akurat
     5 detik; SOS aktif mengabaikan hemat + durasi.
     Param: $shareId, $startUrl, $stopUrl, $extendUrl,
     $shareActive, $shareAgo, $shareSosActive,
     $shareExpiresAt (ISO/null), $reportOptions (opsional). --}}
@php
    $reportOptions = $reportOptions ?? collect();
@endphp
<style>
.sl-sheet-backdrop{position:fixed;inset:0;z-index:80;background:rgba(6,24,40,.45);
    display:none;align-items:flex-end;justify-content:center}
.sl-sheet-backdrop.open{display:flex}
.sl-sheet{background:#fff;color:#12242E;width:100%;max-width:560px;max-height:92vh;overflow:auto;
    border-radius:26px 26px 0 0;padding:14px 18px 22px;font-family:Poppins,system-ui,sans-serif;
    box-shadow:0 -18px 50px rgba(2,32,71,.35)}
@media(min-width:700px){.sl-sheet-backdrop{align-items:center;padding:20px}
    .sl-sheet{border-radius:26px}}
.sl-sheet-handle{width:44px;height:5px;border-radius:99px;background:#D6E2EC;margin:2px auto 12px}
.sl-preview{position:relative;height:150px;border-radius:18px;overflow:hidden;
    background:linear-gradient(150deg,#DFF3E4,#E8F6FF 55%,#FFF3D6)}
.sl-preview img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.sl-preview-pin{position:absolute;left:50%;top:50%;transform:translate(-50%,-100%);
    width:34px;height:34px;border-radius:50% 50% 50% 4px;rotate:-45deg;background:#00AAFF;
    border:3px solid #fff;box-shadow:0 8px 20px rgba(2,32,71,.35)}
.sl-preview-pin::after{content:"";position:absolute;inset:8px;border-radius:50%;background:#fff}
.sl-preview-note{position:absolute;left:10px;bottom:10px;background:rgba(255,255,255,.94);
    border-radius:99px;padding:5px 11px;font-size:12px;font-weight:700}
.sl-duration{display:flex;align-items:center;gap:12px;width:100%;text-align:left;cursor:pointer;
    border:1.5px solid #DCE7EF;background:#fff;border-radius:16px;padding:14px 16px;margin-top:9px;
    font-family:Poppins,system-ui,sans-serif;font-size:15px;color:#12242E}
.sl-duration.active{border-color:#00AAFF;background:#EAF7FF;box-shadow:inset 0 0 0 1px #00AAFF}
.sl-duration .sl-radio{width:21px;height:21px;border-radius:50%;border:2px solid #9FB6C6;flex:none;
    display:inline-flex;align-items:center;justify-content:center}
.sl-duration.active .sl-radio{border-color:#00AAFF}
.sl-duration.active .sl-radio::after{content:"";width:11px;height:11px;border-radius:50%;background:#00AAFF}
.sl-live-card{border:1.5px solid rgba(0,170,255,.45);background:rgba(0,170,255,.08);
    border-radius:18px;padding:14px 16px;margin:10px 0}

html[data-theme="dark"] .sl-sheet{background:#17374D;color:#F2F8FC;border:1px solid #365D74}
html[data-theme="dark"] .sl-sheet .muted{color:#C0D7E5}
html[data-theme="dark"] .sl-sheet .sl-sheet-handle{background:#7396AD}
html[data-theme="dark"] .sl-sheet .sl-preview-note{background:#FFF;color:#12242E}
html[data-theme="dark"] .sl-sheet .sl-duration{background:#102C40;color:#F2F8FC;border-color:#52748C}
html[data-theme="dark"] .sl-sheet .sl-duration.active{background:#244B66;color:#F2F8FC;border-color:#00AAFF}
html[data-theme="dark"] .sl-sheet .sl-duration .sl-radio{border-color:#9AB9CC}
html[data-theme="dark"] .sl-sheet .sl-duration.active .sl-radio{border-color:#00AAFF}
html[data-theme="dark"] .sl-sheet button[id$="-share"]{background:#006CA6!important;color:#FFF}
</style>
<div id="{{ $shareId }}-live-card" class="sl-live-card" @unless ($shareActive) hidden @endunless>
    <div style="display:flex;gap:10px;align-items:center">
        <span aria-hidden="true" style="width:13px;height:13px;border-radius:50%;background:#16a34a;flex:none"></span>
        <strong>Berbagi lokasi langsung</strong>
        <span class="muted" id="{{ $shareId }}-remaining">{{ $shareRemainingLabel ?? '' }}</span>
    </div>
    <p class="muted" id="{{ $shareId }}-status" style="margin:8px 0 0">
        @if ($shareActive)
            Tim bisa melihat posisimu di peta. Berhenti otomatis saat durasi habis,
            atau tekan Berhenti Berbagi kapan saja.
            @if ($shareAgo) Terakhir update {{ $shareAgo }}.@endif
        @endif
    </p>
    <div class="row" style="gap:8px;flex-wrap:wrap;margin-top:12px">
        <button type="button" id="{{ $shareId }}-stop"
                style="flex:1;min-width:170px;padding:14px;border:0;border-radius:14px;font-size:16px;font-weight:800;cursor:pointer;color:#fff;background:#e11d48;font-family:Poppins,sans-serif">
            Berhenti Berbagi
        </button>
        <button type="button" id="{{ $shareId }}-extend-open" class="btn ghost"
                style="flex:1;min-width:170px;padding:14px">
            Perpanjang / Ubah Durasi
        </button>
    </div>
</div>
<p class="muted" id="{{ $shareId }}-idle-status" @if ($shareActive) hidden @endif>
    Bagikan lokasi langsung seperti WhatsApp: pilih berapa lama, tim melihat
    posisimu bergerak di peta, lalu berhenti otomatis saat durasi habis.
</p>
<button type="button" id="{{ $shareId }}-stop-retry" class="btn ghost" hidden>Coba hentikan di server lagi</button>
<button type="button" id="{{ $shareId }}-open"
        style="width:100%;padding:18px;border:0;border-radius:16px;font-size:19px;font-weight:800;cursor:pointer;color:#fff;background:#00AAFF;font-family:Poppins,sans-serif"
        @if ($shareActive) hidden @endif>
    📍 Bagikan Lokasi Langsung
</button>
<div class="row" style="gap:8px;flex-wrap:wrap;align-items:center;margin:10px 0">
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
<p class="muted">Hemat baterai: Seimbang mengirim ±8 detik saat bergerak, heartbeat
90 detik saat diam; Akurat tiap 5 detik; SOS aktif selalu maksimum dan mengabaikan
durasi. Browser membutuhkan tab tetap berjalan; tutup tab atau kunci layar dapat menghentikan kiriman. Untuk latar belakang gunakan aplikasi, selama izin GPS dan layanan masih berjalan. Akurasi tergantung GPS HP dan izin lokasi presisi.</p>

<div class="sl-sheet-backdrop" id="{{ $shareId }}-sheet" role="dialog" aria-modal="true"
     aria-label="Bagikan lokasi langsung">
    <div class="sl-sheet">
        <div class="sl-sheet-handle" aria-hidden="true"></div>
        <strong id="{{ $shareId }}-sheet-title" style="font-size:19px">Bagikan lokasi langsung</strong>
        <p class="muted" style="margin:6px 0 12px">Tim Barokah yang login bisa melihat
        posisimu bergerak di peta selama durasi yang dipilih.</p>
        <div class="sl-preview" aria-label="Pratinjau peta posisi saya">
            <img id="{{ $shareId }}-preview-img" alt="" hidden>
            <span class="sl-preview-pin" aria-hidden="true"></span>
            <span class="sl-preview-note" id="{{ $shareId }}-preview-note">Mencari posisi GPS…</span>
        </div>
        <div id="{{ $shareId }}-durations" role="radiogroup" aria-label="Durasi berbagi">
            @foreach ([15 => '15 menit', 60 => '1 jam', 480 => '8 jam', 4320 => 'Sampai saya matikan'] as $minutes => $label)
            <button type="button" class="sl-duration" data-minutes="{{ $minutes }}"
                    role="radio" aria-checked="false">
                <span class="sl-radio" aria-hidden="true"></span>
                <span><strong>{{ $label }}</strong>
                @if ($minutes === 480)<span class="muted"> • pas satu trip</span>@endif
                @if ($minutes === 4320)<span class="muted"> • maksimal 3 hari</span>@endif
                </span>
            </button>
            @endforeach
        </div>
        @if ($reportOptions->isNotEmpty())
        <label for="{{ $shareId }}-report">Kaitkan ke laporan trip (opsional)</label>
        <select id="{{ $shareId }}-report">
            <option value="">Tanpa laporan</option>
            @foreach ($reportOptions as $option)
            <option value="{{ $option->id }}">
                {{ $option->report_date->translatedFormat('d M Y') }} — {{ $option->trip_name }}
            </option>
            @endforeach
        </select>
        @endif
        <button type="button" id="{{ $shareId }}-share"
                style="width:100%;padding:16px;border:0;border-radius:16px;font-size:17px;font-weight:800;cursor:pointer;color:#fff;background:#00AAFF;margin-top:16px;font-family:Poppins,sans-serif">
            Bagikan
        </button>
        <button type="button" id="{{ $shareId }}-extend-add" class="btn ghost"
                style="width:100%;padding:13px;margin-top:8px" hidden>
            Perpanjang sisa waktu (+ durasi pilihan)
        </button>
        <button type="button" id="{{ $shareId }}-sheet-close" class="btn ghost"
                style="width:100%;padding:12px;margin-top:8px">Batal</button>
    </div>
</div>
<script>
(function () {
    var prefix = @json($shareId);
    var startUrl = @json($startUrl);
    var stopUrl = @json($stopUrl);
    var extendUrl = @json($extendUrl ?? null);
    window.__manifestSharelockToggle = true;
    var consentKey = 'manifest-sharelock-active:' + @json((string) auth()->id());
    var sessionKey = consentKey + ':session';
    var pendingStopKey = consentKey + ':pending-stop';
    function sessionValue(key) { try { return sessionStorage.getItem(key); } catch (_) { return null; } }
    function saveSessionValue(key, value) { try { sessionStorage.setItem(key, value); } catch (_) {} }
    function removeSessionValue(key) { try { sessionStorage.removeItem(key); } catch (_) {} }
    function pendingStop() { try { return JSON.parse(sessionValue(pendingStopKey)); } catch (_) { return null; } }
    var sessionId = sessionValue(sessionKey);
    var stopPending = pendingStop();
    var stopInFlight = false, sending = false, needsStart = false, generation = 0;
    var active = @json((bool) $shareActive);
    var sosActive = @json((bool) ($shareSosActive ?? false));
    var expiresAt = @json($shareExpiresAt ?? null);
    var openButton = document.getElementById(prefix + '-open');
    var stopButton = document.getElementById(prefix + '-stop');
    var retryStopButton = document.getElementById(prefix + '-stop-retry');
    var extendOpen = document.getElementById(prefix + '-extend-open');
    var liveCard = document.getElementById(prefix + '-live-card');
    var idleStatus = document.getElementById(prefix + '-idle-status');
    var status = document.getElementById(prefix + '-status');
    var remaining = document.getElementById(prefix + '-remaining');
    var modeBadge = document.getElementById(prefix + '-mode');
    var sheet = document.getElementById(prefix + '-sheet');
    // Escape the card's backdrop-filter stacking context so the modal
    // covers the map, navigation and page consistently in both themes.
    document.body.appendChild(sheet);
    var sheetTitle = document.getElementById(prefix + '-sheet-title');
    var shareButton = document.getElementById(prefix + '-share');
    var extendAddButton = document.getElementById(prefix + '-extend-add');
    var previewImg = document.getElementById(prefix + '-preview-img');
    var previewNote = document.getElementById(prefix + '-preview-note');
    var reportSelect = document.getElementById(prefix + '-report');
    var durationButtons = Array.prototype.slice.call(
        sheet.querySelectorAll('.sl-duration'));
    var prefButtons = {
        seimbang: document.getElementById(prefix + '-pref-seimbang'),
        akurat: document.getElementById(prefix + '-pref-akurat')
    };
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value;
    var watchId = null, wakeLock = null, countdownTimer = null;
    var lastSentAt = 0, lastSentPos = null, lastSentText = '';
    var stillSince = null, currentMode = 'live', forceNext = false;
    var selectedMinutes = 480, sheetMode = 'start', previewPos = null;
    var storageKey = 'sharelock-' + prefix;
    var preference = 'seimbang';
    try {
        if (localStorage.getItem('sharelock-preference') === 'akurat') {
            preference = 'akurat';
        }
        var saved = JSON.parse(localStorage.getItem(storageKey) || 'null');
        if (saved && saved.until && new Date(saved.until).getTime() > Date.now()) {
            expiresAt = expiresAt || saved.until;
            if (saved.minutes) selectedMinutes = saved.minutes;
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

    function remainingText() {
        if (!expiresAt) return '';
        var seconds = Math.max(0,
            Math.round((new Date(expiresAt).getTime() - Date.now()) / 1000));
        if (seconds >= 86400) {
            return '• sisa ' + Math.floor(seconds / 86400) + ' hari '
                + Math.floor(seconds % 86400 / 3600) + ' jam';
        }
        if (seconds >= 3600) {
            return '• sisa ' + Math.floor(seconds / 3600) + ' jam '
                + Math.floor(seconds % 3600 / 60) + ' menit';
        }
        if (seconds >= 60) return '• sisa ' + Math.floor(seconds / 60) + ' menit';
        return '• sisa ' + seconds + ' detik';
    }
    function paint() {
        liveCard.hidden = !active;
        openButton.hidden = active || !!stopPending;
        retryStopButton.hidden = !stopPending;
        idleStatus.hidden = active;
        if (remaining) remaining.textContent = active ? remainingText() : '';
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
                    ? '🔋 Hemat baterai, diam' : '📍 GPS aktif');
            modeBadge.className = 'badge '
                + (currentMode === 'hemat' && !sosActive ? 'belum' : 'lunas');
        }
        durationButtons.forEach(function (button) {
            var selected = Number(button.dataset.minutes) === selectedMinutes;
            button.classList.toggle('active', selected);
            button.setAttribute('aria-checked', selected ? 'true' : 'false');
        });
    }
    function armCountdown() {
        if (countdownTimer) clearInterval(countdownTimer);
        countdownTimer = setInterval(function () {
            if (!active) return;
            if (expiresAt && new Date(expiresAt).getTime() <= Date.now()
                && !sosActive) {
                stopLocal('Berbagi lokasi berhenti otomatis, durasi habis. '
                    + 'Bagikan lagi bila masih di lapangan.');
                return;
            }
            paint();
        }, 1000);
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
    durationButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            selectedMinutes = Number(button.dataset.minutes);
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
        releaseAwake();
        try { localStorage.removeItem(storageKey); sessionStorage.removeItem(consentKey); } catch (e) {}
        lastSentAt = 0; lastSentPos = null; lastSentText = '';
        stillSince = null; currentMode = 'live'; expiresAt = null;
        active = false;
        paint();
        if (message) idleStatus.textContent = message;
    }
    function accuracyNote(accuracy) {
        if (typeof accuracy !== 'number' || !isFinite(accuracy)) return '';
        var note = ' Akurasi GPS ±' + Math.round(accuracy) + ' m.';
        if (accuracy > 500) note += ' GPS sangat tidak akurat, pin tampil kuning.';
        else if (accuracy > 100) note += ' GPS kurang akurat, cari area terbuka.';
        return note;
    }
    function showStatus(pos) {
        status.textContent = 'Tim bisa melihat posisimu di peta.'
            + accuracyNote(pos.coords.accuracy)
            + (sosActive ? ' SOS aktif: kiriman maksimum, durasi diabaikan.'
                : (currentMode === 'hemat'
                    ? ' Hemat baterai (diam), heartbeat 90 detik.'
                    : ' GPS aktif.'))
            + (lastSentText ? ' Terakhir terkirim ' + lastSentText + '.' : '');
        paint();
    }
    function round(value, decimals) {
        var factor = Math.pow(10, decimals);
        return Math.round(value * factor) / factor;
    }
    function applySession(d) {
        active = true;
        if (d.session_id) { sessionId = d.session_id; saveSessionValue(sessionKey, sessionId); }
        expiresAt = d.expires_at || d.sharing_until || expiresAt;
        if (d.duration_minutes) selectedMinutes = d.duration_minutes;
        if (typeof d.sos_active === 'boolean') sosActive = d.sos_active;
        try {
            localStorage.setItem(storageKey, JSON.stringify({
                until: expiresAt, minutes: selectedMinutes
            }));
        } catch (e) {}
        if (watchId !== null) { try { sessionStorage.setItem(consentKey, '1'); } catch (e) {} }
        armCountdown();
        paint();
    }
    function send(pos, isStart) {
        if (stopPending || sending) return;
        var gen = generation;
        isStart = needsStart || isStart;
        if (Date.now() - pos.timestamp > 30000) {
            (active ? status : idleStatus).textContent = 'Menunggu posisi GPS terbaru…';
            return;
        }
        previewPos = pos;
        var sosLat = document.getElementById('sos-lat');
        var sosLng = document.getElementById('sos-lng');
        if (sosLat && sosLng) {
            sosLat.value = pos.coords.latitude;
            sosLng.value = pos.coords.longitude;
            var sosAccuracy = document.getElementById('sos-accuracy');
            if (sosAccuracy) sosAccuracy.value = pos.coords.accuracy;
            var sosTimestamp = document.getElementById('sos-timestamp');
            if (sosTimestamp) sosTimestamp.value = pos.timestamp;
        }
        var now = Date.now();
        var sample = {
            latitude: pos.coords.latitude, longitude: pos.coords.longitude,
            accuracy: pos.coords.accuracy, speed: pos.coords.speed
        };
        var decision = sharelockDecision(
            {lastSentAt: lastSentAt, lastSentPos: lastSentPos, stillSince: stillSince},
            sample, now,
            {preference: preference, sosActive: sosActive, isStart: !!isStart});
        stillSince = decision.stillSince;
        currentMode = decision.mode;
        if (!decision.send && !forceNext) {
            if (active) showStatus(pos);
            return;
        }
        forceNext = false;
        lastSentAt = now;
        lastSentPos = {latitude: sample.latitude, longitude: sample.longitude,
            accuracy: sample.accuracy};
        var body = {
            latitude: round(sample.latitude, 7),
            longitude: round(sample.longitude, 7),
            accuracy: (typeof sample.accuracy === 'number' && isFinite(sample.accuracy))
                ? round(sample.accuracy, 1) : null,
            heading: (typeof pos.coords.heading === 'number' && isFinite(pos.coords.heading))
                ? round(pos.coords.heading, 1) : null,
            speed: (typeof sample.speed === 'number' && isFinite(sample.speed))
                ? round(sample.speed, 1) : null,
            client_timestamp: pos.timestamp || now,
            client_mode: decision.mode,
            start: !!isStart
        };
        if (sessionId) body.session_id = sessionId;
        if (isStart) {
            body.duration_minutes = selectedMinutes;
            if (reportSelect && reportSelect.value) {
                body.report_id = Number(reportSelect.value);
            }
        }
        sending = true;
        post(startUrl, body)
            .then(function (r) { return r.json().then(function (d) { return {ok: r.ok, d: d}; }); })
            .then(function (res) {
                if (gen !== generation || stopPending) return;
                if (!res.ok) { stopLocal(res.d.message || 'Berbagi lokasi ditolak server.'); removeSessionValue(sessionKey); sessionId = null; return; }
                applySession(res.d);
                needsStart = false;
                if (res.d.position_accepted === false) { status.textContent = res.d.message || 'Menunggu GPS terbaru…'; return; }
                lastSentText = new Date().toLocaleTimeString('id-ID');
                showStatus(pos);
            }).catch(function () {
                if (gen !== generation || stopPending) return;
                (active ? status : idleStatus).textContent = 'Posisi belum terkirim. Periksa koneksi; mencoba lagi otomatis.'
                    + accuracyNote(sample.accuracy);
            }).finally(function () { sending = false; });
    }
    function begin(isStart) {
        if (stopPending) return;
        generation++;
        if (isStart) {
            needsStart = true;
            sessionId = typeof crypto !== 'undefined' && crypto.randomUUID ? crypto.randomUUID() : null;
            if (sessionId) saveSessionValue(sessionKey, sessionId);
        }
        if (!navigator.geolocation) {
            idleStatus.textContent = 'HP/browser ini tidak mendukung lokasi.';
            return;
        }
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        var first = true;
        watchId = navigator.geolocation.watchPosition(function (pos) {
            send(pos, isStart && first);
            first = false;
        }, function (err) {
            idleStatus.textContent = 'Lokasi tidak bisa diakses: ' + err.message
                + '. Izinkan akses lokasi lalu coba lagi.';
            if (!active) stopLocal();
        }, {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
        keepAwake();
    }
    function tileUrl(lat, lng, zoom) {
        var n = Math.pow(2, zoom);
        var x = Math.floor((lng + 180) / 360 * n);
        var latRad = lat * Math.PI / 180;
        var y = Math.floor((1 - Math.log(Math.tan(latRad)
            + 1 / Math.cos(latRad)) / Math.PI) / 2 * n);
        return 'https://tile.openstreetmap.org/' + zoom + '/' + x + '/' + y + '.png';
    }
    function openSheet(mode) {
        sheetMode = mode;
        sheetTitle.textContent = mode === 'extend'
            ? 'Perpanjang / ubah durasi' : 'Bagikan lokasi langsung';
        shareButton.textContent = mode === 'extend'
            ? 'Terapkan Durasi Baru' : 'Bagikan';
        extendAddButton.hidden = mode !== 'extend';
        sheet.classList.add('open');
        paint();
        if (previewPos) {
            previewNote.textContent = 'Posisi saya'
                + accuracyNote(previewPos.coords.accuracy);
        }
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(function (pos) {
                previewPos = pos;
                previewImg.src = tileUrl(
                    pos.coords.latitude, pos.coords.longitude, 15);
                previewImg.hidden = false;
                previewNote.textContent = 'Posisi saya'
                    + accuracyNote(pos.coords.accuracy);
            }, function () {
                previewNote.textContent = 'Posisi belum terbaca, izinkan lokasi.';
            }, {enableHighAccuracy: true, maximumAge: 10000, timeout: 15000});
        }
    }
    function closeSheet() { sheet.classList.remove('open'); }
    openButton.addEventListener('click', function () { openSheet('start'); });
    extendOpen.addEventListener('click', function () { openSheet('extend'); });
    document.getElementById(prefix + '-sheet-close')
        .addEventListener('click', closeSheet);
    sheet.addEventListener('click', function (event) {
        if (event.target === sheet) closeSheet();
    });
    shareButton.addEventListener('click', function () {
        closeSheet();
        if (sheetMode === 'extend' && extendUrl) {
            post(extendUrl, {duration_minutes: selectedMinutes, extend_mode: 'set', session_id: sessionId})
                .then(function (r) { return r.json(); })
                .then(function (d) { if (d.ok && !stopPending) applySession(d); else status.textContent = d.message || 'Durasi belum berubah.'; })
                .catch(function () { status.textContent = 'Durasi belum dikonfirmasi server.'; });
            return;
        }
        idleStatus.textContent = 'Meminta izin lokasi…';
        begin(true);
    });
    extendAddButton.addEventListener('click', function () {
        closeSheet();
        if (!extendUrl) return;
        post(extendUrl, {duration_minutes: selectedMinutes, extend_mode: 'add', session_id: sessionId})
            .then(function (r) { return r.json(); })
            .then(function (d) { if (d.ok && !stopPending) applySession(d); else status.textContent = d.message || 'Durasi belum berubah.'; })
            .catch(function () { status.textContent = 'Durasi belum dikonfirmasi server.'; });
    });
    function retryStop() {
        if (!stopPending || stopInFlight) return;
        stopInFlight = true;
        retryStopButton.disabled = true;
        idleStatus.textContent = 'GPS berhenti di tab ini; menunggu konfirmasi server…';
        post(stopUrl, stopPending.session_id ? {session_id: stopPending.session_id} : {})
            .then(function (r) { return r.json().then(function (d) { return {ok:r.ok, code:r.status, d:d}; }); })
            .then(function (res) {
                if (res.ok && res.d.ok === true && res.d.sharing === false) {
                    stopPending = null; removeSessionValue(pendingStopKey); removeSessionValue(sessionKey); sessionId = null;
                    stopLocal('Berbagi lokasi telah berhenti di server.');
                } else if (res.code === 409) {
                    stopPending = null; removeSessionValue(pendingStopKey); removeSessionValue(sessionKey); sessionId = null;
                    stopLocal('Sesi berbeda masih aktif di perangkat lain. Muat ulang untuk memeriksa.');
                } else {
                    idleStatus.textContent = 'GPS berhenti di tab ini, tetapi server belum mengonfirmasi. Coba hentikan lagi.';
                }
            }).catch(function () {
                idleStatus.textContent = 'GPS berhenti di tab ini, tetapi server belum mengonfirmasi. Periksa koneksi dan coba lagi.';
            }).finally(function () { stopInFlight = false; retryStopButton.disabled = false; paint(); });
    }
    stopButton.addEventListener('click', function () {
        generation++; needsStart = false;
        stopPending = {session_id: sessionId};
        saveSessionValue(pendingStopKey, JSON.stringify(stopPending));
        stopLocal('GPS berhenti di tab ini; menunggu konfirmasi server…');
        retryStop();
    });
    retryStopButton.addEventListener('click', retryStop);
    window.addEventListener('online', function () { if (stopPending && stopPending.session_id) retryStop(); });
    if (stopPending) {
        stopLocal('GPS berhenti di tab ini; server belum mengonfirmasi penghentian.');
        if (stopPending.session_id) retryStop();
    }
    // Resume only after this browser tab explicitly started/continued sharing.
    var consented = false;
    try { consented = sessionStorage.getItem(consentKey) === '1'; } catch (e) {}
    if (active && (!expiresAt || new Date(expiresAt).getTime() > Date.now())) {
        armCountdown();
        if (consented && !stopPending) {
            begin(false);
        } else {
            var resume = document.createElement('button');
            resume.type = 'button'; resume.className = 'btn ghost';
            resume.textContent = 'Lanjutkan GPS di tab ini';
            resume.addEventListener('click', function () { resume.remove(); begin(false); });
            liveCard.appendChild(resume);
            status.textContent = 'Sesi server masih aktif. GPS tab ini belum berjalan. Lanjutkan GPS bila ingin berbagi dari tab ini.';
        }
    }
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
            releaseAwake();
            return;
        }
        if (watchId !== null) {
            keepAwake();
            forceNext = true;
            navigator.geolocation.getCurrentPosition(
                function (pos) { send(pos, false); }, function () {},
                {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
        }
    });
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!(form instanceof HTMLFormElement) || new URL(form.action, location.origin).pathname !== '/logout') return;
        try { if (sessionStorage.getItem(consentKey) !== '1') return; } catch (e) { return; }
        var field = document.createElement('input');field.type='hidden';field.name='stop_sharelock';field.value='1';form.appendChild(field);
        if (sessionId) { var sid=document.createElement('input'); sid.type='hidden'; sid.name='sharelock_session_id'; sid.value=sessionId; form.appendChild(sid); }
        stopLocal();
    });
    paint();
})();
</script>
