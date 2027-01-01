{{-- Banner SOS darurat: menyala terus, TIDAK bisa ditutup
     penerima (tidak ada tombol X), berkedip + bunyi alarm +
     getar selama ada SOS status aktif, berhenti saat SOS
     ditangani/dibatalkan. Bunyi WebAudio hanya sesudah
     pengguna pernah berinteraksi dengan halaman (batas
     autoplay browser); sebelum itu ada tombol "Aktifkan
     bunyi SOS". Param: $activeSos (koleksi SosAlert),
     $mapId, $me, $sosResolve (bool, tombol Selesai Pantau).
     Halaman pemilik polling memanggil
     window.SosBanner.update(daftarSos). --}}
@php
    $sosMapId = $mapId ?? 'sharelock-map';
    $sosAckTemplate = ($me ?? null)?->canManageField()
        ? route('pantau.sos.ack', '__ID__') : null;
    $sosResolveTemplate = (($me ?? null)?->canManageField() && ($sosResolve ?? false))
        ? route('pantau.sos.resolve', '__ID__') : null;
    $initialSos = collect($activeSos ?? [])->map(fn ($sos) => [
        'id' => $sos->id,
        'user_id' => $sos->user_id,
        'name' => $sos->user->name,
        'username' => $sos->user->username,
        'role' => $sos->user->roleLabel(),
        'trip' => $sos->trip?->name,
        'message' => $sos->message,
        'lat' => $sos->latitude !== null ? (float) $sos->latitude : null,
        'lng' => $sos->longitude !== null ? (float) $sos->longitude : null,
        'accuracy' => $sos->accuracy,
        'maps' => $sos->mapsUrl(),
        'status' => $sos->status,
        'ago' => $sos->created_at?->diffForHumans(),
    ] + $sos->locationMetadata())->values();
@endphp
<style>
    .sos-banner{margin:12px 0;border:3px solid #e11d48;border-radius:16px;
        padding:14px 16px;background:rgba(225,29,72,.10);
        font-family:Poppins,system-ui,sans-serif}
    .sos-banner.is-aktif{animation:sos-blink 1s steps(2,start) infinite}
    @keyframes sos-blink{
        0%{background:rgba(225,29,72,.28);box-shadow:0 0 0 4px rgba(225,29,72,.45)}
        50%{background:rgba(225,29,72,.08);box-shadow:0 0 0 0 rgba(225,29,72,0)}
        100%{background:rgba(225,29,72,.28);box-shadow:0 0 0 4px rgba(225,29,72,.45)}}
    @media (prefers-reduced-motion:reduce){
        .sos-banner.is-aktif{animation:none;background:rgba(225,29,72,.22);
            box-shadow:0 0 0 4px rgba(225,29,72,.45)}}
    .sos-banner-head{display:flex;justify-content:space-between;align-items:center;
        gap:10px;flex-wrap:wrap}
    .sos-banner-title{color:#e11d48;font-size:19px;font-weight:800}
    .sos-sound-btn{border:2px solid #e11d48;background:#e11d48;color:#fff;
        border-radius:999px;padding:8px 14px;font-family:Poppins,system-ui,sans-serif;
        font-weight:700;cursor:pointer}
    .sos-row{padding:10px 0;border-top:1px solid rgba(225,29,72,.35)}
    .sos-row-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
    .sos-row-actions form{display:inline}
</style>
<div id="sos-banner" class="sos-banner" role="alert" aria-live="assertive"
     @if ($initialSos->isEmpty()) hidden @endif>
    <div class="sos-banner-head">
        <span class="sos-banner-title">🆘 SOS AKTIF</span>
        <button type="button" id="sos-sound-btn" class="sos-sound-btn" hidden>
            🔊 Aktifkan bunyi SOS
        </button>
    </div>
    <div id="sos-banner-rows">
        @foreach ($initialSos as $sos)
            <div class="sos-row">
                <strong>{{ $sos['name'] }}</strong> ({{ $sos['role'] }})
                • {{ $sos['trip'] ?? 'Tanpa trip' }} • {{ $sos['ago'] }}
                <div class="muted">{{ $sos['location_label'] }}</div>
                @if ($sos['message'])<div>{{ $sos['message'] }}</div>@endif
            </div>
        @endforeach
    </div>
    <p class="muted" style="margin:8px 0 0">Banner ini tidak bisa ditutup
    sampai SOS ditangani atau dibatalkan. Jika darurat, konfirmasikan melalui telepon atau WhatsApp; notifikasi dapat terganggu oleh koneksi dan izin perangkat.</p>
</div>
<script>
(function () {
    var mapId = @json($sosMapId);
    var ackTemplate = @json($sosAckTemplate);
    var resolveTemplate = @json($sosResolveTemplate);
    var banner = document.getElementById('sos-banner');
    var rowsBox = document.getElementById('sos-banner-rows');
    var soundBtn = document.getElementById('sos-sound-btn');
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    var current = @json($initialSos);
    var audioCtx = null, audioUnlocked = false;
    var alarmTimer = null, vibrateTimer = null;

    function el(tag, text, className) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function hasAktif() {
        return current.some(function (sos) { return sos.status === 'aktif'; });
    }
    function beep(freq, startOffset, duration) {
        var osc = audioCtx.createOscillator();
        var gain = audioCtx.createGain();
        var start = audioCtx.currentTime + startOffset;
        osc.type = 'square';
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.16, start + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
        osc.connect(gain).connect(audioCtx.destination);
        osc.start(start);
        osc.stop(start + duration + 0.05);
    }
    function alarmCycle() {
        if (!audioCtx || audioCtx.state !== 'running') return;
        beep(880, 0, 0.32);
        beep(659, 0.38, 0.32);
        beep(880, 0.76, 0.32);
    }
    function startAlarm() {
        if (alarmTimer || !audioUnlocked) return;
        alarmCycle();
        alarmTimer = setInterval(alarmCycle, 1600);
    }
    function stopAlarm() {
        if (alarmTimer) clearInterval(alarmTimer);
        alarmTimer = null;
    }
    function startVibrate() {
        if (vibrateTimer || !navigator.vibrate) return;
        var pattern = [500, 200, 500, 200, 800];
        navigator.vibrate(pattern);
        vibrateTimer = setInterval(function () {
            navigator.vibrate(pattern);
        }, 2400);
    }
    function stopVibrate() {
        if (vibrateTimer) clearInterval(vibrateTimer);
        vibrateTimer = null;
        if (navigator.vibrate) navigator.vibrate(0);
    }
    // Browser melarang bunyi sebelum interaksi pengguna:
    // interaksi pertama di halaman membuka kunci audio.
    function unlockAudio() {
        if (audioUnlocked) return;
        try {
            var Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            audioCtx = audioCtx || new Ctx();
            audioCtx.resume();
            audioUnlocked = true;
            refreshAlert();
        } catch (e) { /* bunyi tidak tersedia, banner tetap menyala */ }
    }
    document.addEventListener('pointerdown', unlockAudio);
    document.addEventListener('keydown', unlockAudio);
    if (soundBtn) soundBtn.addEventListener('click', unlockAudio);

    function refreshAlert() {
        var aktif = hasAktif();
        banner.classList.toggle('is-aktif', aktif);
        if (soundBtn) soundBtn.hidden = !(aktif && !audioUnlocked);
        if (aktif) {
            startAlarm();
            startVibrate();
        } else {
            stopAlarm();
            stopVibrate();
        }
    }
    function actionForm(template, sos, label, confirmText) {
        var form = document.createElement('form');
        form.method = 'POST';
        form.action = template.replace('__ID__', sos.id);
        if (confirmText) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(confirmText)) event.preventDefault();
            });
        }
        var token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = csrf;
        form.appendChild(token);
        var button = el('button', label);
        button.type = 'submit';
        button.className = 'btn small';
        form.appendChild(button);
        return form;
    }
    function render() {
        banner.hidden = current.length === 0;
        banner.querySelector('.sos-banner-title').textContent =
            '🆘 SOS AKTIF (' + current.length + ')';
        rowsBox.replaceChildren();
        current.forEach(function (sos) {
            var row = el('div', null, 'sos-row');
            var head = el('div');
            head.appendChild(el('strong', sos.name));
            var meta = ' (' + sos.role + ') • ' + (sos.trip || 'Tanpa trip')
                + ' • ' + (sos.ago || '')
                + (typeof sos.accuracy === 'number'
                    ? ' • akurasi ±' + Math.round(sos.accuracy) + ' m' : '');
            head.appendChild(document.createTextNode(meta));
            var badge = el('span', sos.status === 'aktif'
                ? ' Belum ditangani' : ' Sedang ditangani');
            badge.className = 'badge belum';
            head.appendChild(badge);
            row.appendChild(head);
            var age = typeof sos.location_age_seconds === 'number'
                ? ' • usia lokasi ' + (sos.location_age_seconds < 60 ? sos.location_age_seconds + ' detik'
                    : (sos.location_age_seconds < 3600 ? Math.floor(sos.location_age_seconds/60) + ' menit'
                    : Math.floor(sos.location_age_seconds/3600) + ' jam')) : '';
            var note = el('div', (sos.location_label || 'Waktu lokasi tidak diketahui') + age, 'muted');
            row.appendChild(note);
            if (sos.message) row.appendChild(el('div', sos.message));
            var actions = el('div', null, 'sos-row-actions');
            if (typeof sos.lat === 'number' && typeof sos.lng === 'number') {
                var pinBtn = el('button', 'Lihat Pin');
                pinBtn.type = 'button';
                pinBtn.className = 'btn ghost small';
                pinBtn.addEventListener('click', function () {
                    var mapApi = window.SharelockMap
                        && window.SharelockMap[mapId];
                    if (mapApi && mapApi.flyToCoords) {
                        mapApi.flyToCoords(sos.lat, sos.lng);
                    } else if (mapApi) {
                        mapApi.flyToUser(sos.user_id);
                    }
                });
                actions.appendChild(pinBtn);
            }
            if (sos.maps) {
                var link = el('a', 'Buka Peta');
                link.className = 'btn ghost small';
                link.href = sos.maps;
                link.target = '_blank';
                link.rel = 'noopener';
                actions.appendChild(link);
            }
            if (ackTemplate && sos.status === 'aktif') {
                actions.appendChild(actionForm(ackTemplate, sos, 'Tangani'));
            }
            if (resolveTemplate) {
                actions.appendChild(actionForm(resolveTemplate, sos,
                    'Selesai', 'SOS ini sudah selesai?'));
            }
            row.appendChild(actions);
            rowsBox.appendChild(row);
        });
        refreshAlert();
    }
    function update(list) {
        current = Array.isArray(list) ? list : [];
        render();
    }
    window.SosBanner = {update: update};
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', render);
    } else {
        render();
    }
})();
</script>
