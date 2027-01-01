{{-- Peta sharelock 2D ringan tata letak mirip aplikasi
     peta modern (tanpa logo/aset Google): peta full-bleed,
     bilah atas melayang putih membulat (judul + cari
     orang), chip filter Semua/Nyala/Mati/SOS, tombol kanan
     vertikal (Satelit/Peta, lokasi saya, zoom +/-), pin
     bulat foto/inisial ring status + label nama, kartu
     bawah/bottom-sheet daftar orang yang bisa ditarik,
     popup rapi (nama, role, status, trip, akurasi,
     terakhir update, sisa waktu, WA). Default peta jalan
     terang OpenStreetMap bebas key; satelit Esri 2D
     pilihan. Datar 2D, ringan, tanpa ubin relief.
     Param: $statuses, $mapId, $listId. Polling pemilik
     halaman memanggil window.SharelockMap[mapId].update()
     tiap 15 detik; kamera tidak direset polling. --}}
@php
    $mapId = $mapId ?? 'sharelock-map';
    $listId = $listId ?? 'sharelock-status-list';
    $initialStatuses = $statuses->map(fn ($row) => [
        'user_id' => $row['user']->id,
        'name' => $row['user']->name,
        'username' => $row['user']->username,
        'role' => $row['user']->roleLabel(),
        'state' => $row['state'],
        'lat' => $row['state'] === 'mati' ? null : $row['lat'],
        'lng' => $row['state'] === 'mati' ? null : $row['lng'],
        'accuracy' => $row['state'] === 'mati' ? null : ($row['accuracy'] ?? null),
        'heading' => $row['state'] === 'mati' ? null : ($row['heading'] ?? null),
        'speed' => $row['state'] === 'mati' ? null : ($row['speed'] ?? null),
        'inaccurate' => $row['state'] !== 'mati' && ($row['inaccurate'] ?? false),
        'photo' => $row['state'] === 'mati' ? null : ($row['photo'] ?? null),
        'client_mode' => $row['state'] === 'mati' ? null : ($row['client_mode'] ?? null),
        'trip' => $row['state'] === 'mati' ? null : $row['trip'],
        'expires_at' => $row['state'] === 'mati' ? null
            : ($row['expires_at'] ?? null)?->toIso8601String(),
        'remaining_seconds' => $row['state'] === 'mati' ? null
            : ($row['remaining_seconds'] ?? null),
        'remaining_label' => $row['state'] === 'mati' ? null
            : ($row['remaining_label'] ?? null),
        'whatsapp_url' => $row['user']->whatsappUrl(),
        'ago' => $row['state'] === 'mati' ? null
            : $row['recorded_at']?->diffForHumans(),
        'sos' => $row['sos'],
    ])->values();
@endphp
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.min.css">
<style>
.slmap-wrap{position:relative;border-radius:24px;overflow:hidden;background:#EAF2F8;
    border:1px solid rgba(0,170,255,.28);box-shadow:0 16px 40px rgba(2,32,71,.18);
    font-family:Poppins,system-ui,sans-serif}
.slmap-map{width:100%;height:clamp(540px,76vh,780px);background:#EAF2F8}
.slmap-top{position:absolute;top:12px;left:12px;right:12px;z-index:7;max-width:620px}
.slmap-search{display:flex;align-items:center;gap:10px;background:#fff;border-radius:999px;
    padding:10px 16px;box-shadow:0 8px 26px rgba(2,32,71,.22)}
.slmap-search strong{white-space:nowrap;color:#12242E;font-size:15px}
.slmap-search input{flex:1;min-width:0;border:0;outline:0;font-family:Poppins,sans-serif;
    font-size:14px;color:#12242E;background:transparent}
.slmap-results{margin-top:8px;background:#fff;border-radius:18px;overflow:hidden;
    box-shadow:0 12px 32px rgba(2,32,71,.24)}
.slmap-results button{display:flex;width:100%;gap:10px;align-items:center;text-align:left;
    border:0;background:#fff;padding:11px 15px;cursor:pointer;font-family:Poppins,sans-serif}
.slmap-results button:hover{background:#EAF7FF}
.slmap-chips{display:flex;gap:7px;flex-wrap:wrap;margin-top:10px}
.slmap-chip{border:0;cursor:pointer;border-radius:999px;padding:8px 14px;background:#fff;
    color:#12242E;font-family:Poppins,sans-serif;font-size:13px;font-weight:700;
    box-shadow:0 5px 16px rgba(2,32,71,.18)}
.slmap-chip.active{background:#00AAFF;color:#fff}
.slmap-chip.sos-chip{color:#E11D48}
.slmap-chip.sos-chip.active{background:#E11D48;color:#fff}
.slmap-controls{position:absolute;right:12px;top:118px;z-index:7;display:flex;
    flex-direction:column;gap:9px;align-items:center}
.slmap-btn{width:46px;height:46px;border:0;border-radius:50%;background:#fff;color:#0369A1;
    cursor:pointer;font-size:19px;font-weight:800;box-shadow:0 7px 20px rgba(2,32,71,.24);
    display:flex;align-items:center;justify-content:center;font-family:Poppins,sans-serif}
.slmap-btn.layer{width:auto;height:auto;border-radius:999px;padding:10px 14px;font-size:13px}
.slmap-btn:focus-visible,.slmap-chip:focus-visible{outline:3px solid #FFBC11;outline-offset:2px}
.slmap-sheet{position:absolute;left:10px;right:10px;bottom:10px;z-index:7;background:#fff;
    border-radius:24px;box-shadow:0 16px 42px rgba(2,32,71,.28);overflow:hidden;
    transition:max-height .25s ease}
@media(min-width:820px){.slmap-sheet{right:auto;width:410px}}
.slmap-sheet-handle{padding:9px 16px 4px;cursor:grab;touch-action:none;text-align:center}
.slmap-sheet-handle::before{content:"";display:block;width:44px;height:5px;border-radius:99px;
    background:#D6E2EC;margin:0 auto 8px}
.slmap-sheet-title{display:flex;justify-content:space-between;align-items:center;text-align:left}
.slmap-list{overflow-y:auto;padding:4px 10px 12px;max-height:190px}
.slmap-sheet.expanded .slmap-list{max-height:46vh}
.slmap-row{display:flex;gap:11px;align-items:center;width:100%;text-align:left;border:0;
    background:#fff;border-radius:16px;padding:10px;cursor:pointer;font-family:Poppins,sans-serif}
.slmap-row:hover{background:#F2FAFF}
.slmap-row.sos-row{background:#FDECEA}
.slmap-avatar{width:44px;height:44px;border-radius:50%;flex:none;overflow:hidden;
    display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;
    background:linear-gradient(145deg,#00AAFF,#075985);border:3px solid #9CA3AF}
.slmap-avatar img{width:100%;height:100%;object-fit:cover;display:block}
.slmap-pin{--pin:#16A34A;position:relative;width:48px;height:62px;cursor:pointer}
.slmap-pin-avatar{position:absolute;left:3px;top:3px;width:42px;height:42px;border-radius:50%;
    border:3px solid var(--pin);background:#fff;overflow:hidden;display:flex;
    align-items:center;justify-content:center;box-shadow:0 7px 18px rgba(2,32,71,.35)}
.slmap-pin-avatar img{width:100%;height:100%;object-fit:cover;display:block}
.slmap-pin-initial{width:100%;height:100%;display:flex;align-items:center;justify-content:center;
    color:#fff;font-weight:800;font-size:17px;background:linear-gradient(145deg,#00AAFF,#075985)}
.slmap-pin::after{content:"";position:absolute;left:50%;bottom:8px;width:13px;height:13px;
    transform:translateX(-50%) rotate(45deg);background:var(--pin);
    border-right:3px solid #fff;border-bottom:3px solid #fff;border-bottom-right-radius:4px}
.slmap-pin-label{position:absolute;bottom:0;left:50%;transform:translateX(-50%);
    max-width:140px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;background:#fff;
    color:#12242E;font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;
    box-shadow:0 4px 12px rgba(2,32,71,.28);pointer-events:none}
.slmap-pin.is-sos{--pin:#E11D48}
.slmap-pin.is-sos::before{content:"";position:absolute;left:-5px;top:-5px;width:58px;height:58px;
    border-radius:50%;border:3px solid #E11D48;opacity:.6;animation:slmap-pulse 1.4s ease-out infinite}
@keyframes slmap-pulse{0%{transform:scale(.7);opacity:.7}100%{transform:scale(1.2);opacity:0}}
@media(prefers-reduced-motion:reduce){.slmap-pin.is-sos::before{animation:none}}
.slmap-popup{font-family:Poppins,system-ui,sans-serif;min-width:210px;color:#12242E}
.slmap-popup strong{font-size:16px}
.slmap-popup .role{color:#0369A1;font-weight:700;font-size:12px;text-transform:uppercase}
.slmap-popup div{margin-top:4px;font-size:13px}
.slmap-popup .warn{color:#B45309;font-weight:700}
.slmap-popup .sos-text{color:#E11D48;font-weight:800}
.slmap-popup a.wa{display:inline-block;margin-top:10px;background:#16A34A;color:#fff;
    text-decoration:none;font-weight:800;border-radius:999px;padding:8px 15px}
.maplibregl-popup-content{border-radius:18px;padding:14px 16px;box-shadow:0 14px 36px rgba(2,32,71,.3)}
.maplibregl-ctrl-attrib{font-size:10px}
.slmap-empty,.slmap-fallback{position:absolute;left:50%;transform:translateX(-50%);bottom:230px;
    z-index:6;background:rgba(255,255,255,.96);color:#12242E;border-radius:16px;
    padding:11px 16px;text-align:center;font-size:14px;box-shadow:0 10px 28px rgba(2,32,71,.22);
    max-width:calc(100% - 40px)}
.slmap-credit{margin-top:8px;font-size:12px}

/* Map tiles keep their original colours; every floating overlay follows the theme. */
html[data-theme="dark"] .slmap-wrap{
    --slmap-ink:#F2F8FC;--slmap-muted:#C0D7E5;--slmap-panel:#17374D;
    --slmap-surface:#102C40;--slmap-hover:#244B66;--slmap-line:#365D74;
    background:var(--slmap-surface)
}
html[data-theme="dark"] .slmap-wrap .slmap-map{background:var(--slmap-surface)}
html[data-theme="dark"] .slmap-wrap .slmap-search,
html[data-theme="dark"] .slmap-wrap .slmap-results,
html[data-theme="dark"] .slmap-wrap .slmap-sheet,
html[data-theme="dark"] .slmap-wrap .slmap-empty,
html[data-theme="dark"] .slmap-wrap .slmap-fallback{
    background:var(--slmap-panel);color:var(--slmap-ink);border:1px solid var(--slmap-line)
}
html[data-theme="dark"] .slmap-wrap .slmap-search strong,
html[data-theme="dark"] .slmap-wrap .slmap-sheet-title strong,
html[data-theme="dark"] .slmap-wrap .slmap-row strong,
html[data-theme="dark"] .slmap-wrap .slmap-results strong{color:var(--slmap-ink)}
html[data-theme="dark"] .slmap-wrap .slmap-search input{background:var(--slmap-surface);color:var(--slmap-ink);border:1px solid var(--slmap-line);padding:10px 12px;border-radius:24px}
html[data-theme="dark"] .slmap-wrap .slmap-search input::placeholder,
html[data-theme="dark"] .slmap-wrap .slmap-sheet .muted,
html[data-theme="dark"] .slmap-wrap .slmap-results .muted{color:var(--slmap-muted);opacity:1}
html[data-theme="dark"] .slmap-wrap .slmap-sheet-handle::before{background:#7396AD}
html[data-theme="dark"] .slmap-wrap .slmap-row,
html[data-theme="dark"] .slmap-wrap .slmap-results button{background:var(--slmap-panel);color:var(--slmap-ink)}
html[data-theme="dark"] .slmap-wrap .slmap-row:hover,
html[data-theme="dark"] .slmap-wrap .slmap-results button:hover{background:var(--slmap-hover)}
html[data-theme="dark"] .slmap-wrap .slmap-row.sos-row{background:#54263D;color:#FFE1EA}
html[data-theme="dark"] .slmap-wrap .slmap-row.sos-row:hover{background:#69324D}
html[data-theme="dark"] .slmap-wrap .slmap-chip,
html[data-theme="dark"] .slmap-wrap .slmap-btn{background:var(--slmap-panel);color:#CFEBFF;border:1px solid #52748C}
html[data-theme="dark"] .slmap-wrap .slmap-chip.active{background:#006CA6;color:#FFF;border-color:#5AAEE1}
html[data-theme="dark"] .slmap-wrap .slmap-chip.sos-chip{color:#FFB9C9}
html[data-theme="dark"] .slmap-wrap .slmap-chip.sos-chip.active{background:#A91E44;color:#FFF;border-color:#F283A1}
html[data-theme="dark"] .slmap-wrap .slmap-row .badge{background:#294A60;color:#D8EAF5;border-color:#52748C}
html[data-theme="dark"] .slmap-wrap .slmap-row .badge.lunas{background:#164D3C;color:#ACF1CE;border-color:#3DAF81}
html[data-theme="dark"] .slmap-wrap .slmap-row:not(.sos-row) .badge.belum{background:#58430F;color:#FFDA80;border-color:#C99B35}
html[data-theme="dark"] .slmap-wrap .slmap-row.sos-row .badge{background:#812A48;color:#FFE1EA;border-color:#E77B9A}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-content,
html[data-theme="dark"] .slmap-wrap .slmap-popup{background:var(--slmap-panel);color:var(--slmap-ink)}
html[data-theme="dark"] .slmap-wrap .slmap-popup .role{color:#9EDFFF}
html[data-theme="dark"] .slmap-wrap .slmap-popup .warn{color:#FFDA80}
html[data-theme="dark"] .slmap-wrap .slmap-popup .sos-text{color:#FFB9C9}
html[data-theme="dark"] .slmap-wrap .slmap-popup a.wa{background:#087547;color:#FFF}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-close-button{color:var(--slmap-ink)}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-top .maplibregl-popup-tip,
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-top-left .maplibregl-popup-tip,
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-top-right .maplibregl-popup-tip{border-bottom-color:var(--slmap-panel)}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-bottom .maplibregl-popup-tip,
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-bottom-left .maplibregl-popup-tip,
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-bottom-right .maplibregl-popup-tip{border-top-color:var(--slmap-panel)}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-left .maplibregl-popup-tip{border-right-color:var(--slmap-panel)}
html[data-theme="dark"] .slmap-wrap .maplibregl-popup-anchor-right .maplibregl-popup-tip{border-left-color:var(--slmap-panel)}
html[data-theme="dark"] .slmap-wrap .maplibregl-ctrl-attrib{background:#FFFE;color:#12242E}
html[data-theme="dark"] .slmap-wrap .maplibregl-ctrl-attrib a{color:#12242E}
</style>
<div class="slmap-wrap">
    <div id="{{ $mapId }}" class="slmap-map" role="application"
         aria-label="Peta 2D sharelock semua orang"></div>
    <div class="slmap-top">
        <div class="slmap-search">
            <strong>Sharelock</strong>
            <input id="{{ $mapId }}-search" type="search" autocomplete="off"
                   placeholder="Cari orang…" aria-label="Cari orang di peta">
        </div>
        <div id="{{ $mapId }}-results" class="slmap-results" hidden></div>
        <div class="slmap-chips" role="group" aria-label="Filter status">
            <button type="button" class="slmap-chip active" data-filter="semua">Semua</button>
            <button type="button" class="slmap-chip" data-filter="nyala">Nyala</button>
            <button type="button" class="slmap-chip" data-filter="mati">Mati</button>
            <button type="button" class="slmap-chip sos-chip" data-filter="sos">SOS</button>
        </div>
    </div>
    <div class="slmap-controls">
        <button type="button" class="slmap-btn layer" id="{{ $mapId }}-layer"
                aria-pressed="false" title="Ganti peta / satelit">Satelit</button>
        <button type="button" class="slmap-btn" id="{{ $mapId }}-locate"
                title="Lokasi saya" aria-label="Lokasi saya">◎</button>
        <button type="button" class="slmap-btn" id="{{ $mapId }}-zoom-in"
                title="Perbesar" aria-label="Perbesar peta">+</button>
        <button type="button" class="slmap-btn" id="{{ $mapId }}-zoom-out"
                title="Perkecil" aria-label="Perkecil peta">−</button>
    </div>
    <div id="{{ $mapId }}-empty" class="slmap-empty">
        Belum ada yang berbagi lokasi langsung. Pin muncul begitu ada yang menekan Bagikan Lokasi Langsung.
    </div>
    <div id="{{ $mapId }}-fallback" class="slmap-fallback" hidden>
        Peta gagal dimuat di browser ini. Daftar di bawah tetap diperbarui.
    </div>
    <div class="slmap-sheet" id="{{ $mapId }}-sheet">
        <div class="slmap-sheet-handle" id="{{ $mapId }}-sheet-handle"
             role="button" tabindex="0" aria-label="Tarik daftar orang">
            <div class="slmap-sheet-title">
                <strong id="{{ $mapId }}-sheet-count">Semua orang</strong>
                <span class="muted" style="font-size:12px">tarik untuk membuka</span>
            </div>
        </div>
        <div class="slmap-list" id="{{ $listId }}"></div>
    </div>
</div>
<p class="muted slmap-credit">Peta: © OpenStreetMap contributors • Satelit: Esri, Maxar,
Earthstar Geographics. Lingkaran di sekitar pin adalah perkiraan akurasi GPS.
Yang mati tidak tampil di peta dan tanpa koordinat.</p>
<script src="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.min.js"></script>
<script>
(function () {
    var mapId = @json($mapId);
    var listId = @json($listId);
    var rows = @json($initialStatuses);
    var map = null, mapReady = false, fitted = false, userMoved = false;
    var markers = {}, popups = {}, rowsById = {}, satelliteMode = false;
    var filter = 'semua', searchText = '';
    var wrap = document.getElementById(mapId).parentElement;

    function el(tag, text, className) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function color(row) {
        return row.sos ? '#E11D48'
            : (row.state === 'nyala' ? '#16A34A'
            : (row.state === 'basi' ? '#F59E0B' : '#9CA3AF'));
    }
    function pinned(row) {
        return row.state !== 'mati'
            && typeof row.lat === 'number' && typeof row.lng === 'number';
    }
    function visible(row) {
        if (searchText && (row.name + ' ' + row.username + ' ' + row.role)
            .toLowerCase().indexOf(searchText) === -1) return false;
        if (filter === 'nyala') return row.state !== 'mati';
        if (filter === 'mati') return row.state === 'mati';
        if (filter === 'sos') return !!row.sos;
        return true;
    }
    function accuracyText(row) {
        return (typeof row.accuracy === 'number')
            ? '±' + Math.round(row.accuracy) + ' m' : null;
    }
    function modeText(row) {
        if (!pinned(row)) return null;
        return row.client_mode === 'hemat'
            ? '🔋 Hemat baterai, diam' : '📍 Live akurat';
    }
    function stateText(row) {
        if (row.sos) return 'SOS aktif';
        if (row.state === 'mati') return 'Tidak berbagi';
        if (row.inaccurate) return 'GPS tidak akurat ' + (accuracyText(row) || '');
        return row.state === 'nyala' ? 'Berbagi lokasi langsung' : 'Basi';
    }
    function detailText(row) {
        var parts = [row.role, stateText(row)];
        if (row.remaining_label) parts.push(row.remaining_label);
        if (row.trip) parts.push(row.trip);
        if (modeText(row)) parts.push(modeText(row));
        if (accuracyText(row)) parts.push('akurasi ' + accuracyText(row));
        if (row.ago) parts.push('terakhir update ' + row.ago);
        return parts.join(' • ');
    }
    function avatarNode(row, className) {
        var avatar = el('span', null, className);
        avatar.style.borderColor = color(row);
        if (row.photo) {
            var img = document.createElement('img');
            img.src = row.photo;
            img.alt = '';
            avatar.appendChild(img);
        } else {
            var initial = (row.name || '?').trim().charAt(0).toUpperCase();
            if (className === 'slmap-pin-avatar') {
                avatar.appendChild(el('span', initial || '?', 'slmap-pin-initial'));
            } else {
                avatar.textContent = initial || '?';
            }
        }
        return avatar;
    }
    function popupNode(row) {
        var wrapNode = el('div', null, 'slmap-popup');
        wrapNode.appendChild(el('strong',
            row.name + (row.sos ? ' 🆘 SOS' : '')));
        wrapNode.appendChild(el('div', row.role, 'role'));
        wrapNode.appendChild(el('div', stateText(row)
            + (row.remaining_label ? ' • ' + row.remaining_label : ''),
            row.sos ? 'sos-text' : (row.inaccurate ? 'warn' : null)));
        if (row.trip) wrapNode.appendChild(el('div', 'Trip: ' + row.trip));
        if (modeText(row)) wrapNode.appendChild(el('div', modeText(row)));
        if (accuracyText(row)) {
            wrapNode.appendChild(el('div', 'Akurasi GPS ' + accuracyText(row)));
        }
        if (row.ago) wrapNode.appendChild(el('div', 'Terakhir update ' + row.ago));
        if (typeof row.speed === 'number' && row.speed > 0.5) {
            wrapNode.appendChild(el('div', 'Kecepatan ±'
                + Math.round(row.speed * 3.6) + ' km/jam'));
        }
        if (row.whatsapp_url) {
            var wa = el('a', 'Chat WhatsApp', 'wa');
            wa.href = row.whatsapp_url;
            wa.target = '_blank';
            wa.rel = 'noopener';
            wrapNode.appendChild(wa);
        }
        return wrapNode;
    }
    function renderList() {
        var box = document.getElementById(listId);
        if (!box) return;
        box.replaceChildren();
        var shown = rows.filter(visible);
        var live = rows.filter(function (r) { return r.state !== 'mati'; }).length;
        var count = document.getElementById(mapId + '-sheet-count');
        if (count) {
            count.textContent = live + ' berbagi • '
                + (rows.length - live) + ' tidak berbagi';
        }
        if (!shown.length) {
            var empty = el('p', rows.length
                ? 'Tidak ada yang cocok dengan filter/cari ini.'
                : 'Belum ada akun lapangan/kantor.');
            empty.className = 'muted';
            box.appendChild(empty);
            return;
        }
        shown.forEach(function (row) {
            var button = el('button', null,
                'slmap-row' + (row.sos ? ' sos-row' : ''));
            button.type = 'button';
            button.appendChild(avatarNode(row, 'slmap-avatar'));
            var text = el('span');
            text.style.flex = '1';
            text.style.minWidth = '0';
            var name = el('strong', row.name + (row.sos ? ' 🆘 SOS' : ''));
            name.style.display = 'block';
            text.appendChild(name);
            var detail = el('span', detailText(row));
            detail.className = 'muted';
            detail.style.fontSize = '12.5px';
            text.appendChild(detail);
            button.appendChild(text);
            var badge = el('span', row.state === 'mati' ? 'Mati'
                : (row.state === 'nyala' ? 'Nyala' : 'Basi'));
            badge.className = 'badge' + (row.state === 'nyala' ? ' lunas'
                : (row.state === 'basi' || row.sos ? ' belum' : ''));
            button.appendChild(badge);
            button.addEventListener('click', function () {
                flyToUser(row.user_id);
            });
            box.appendChild(button);
        });
    }
    function circleFeature(row) {
        var radius = Math.min(row.accuracy, 10000);
        var points = [];
        var latRad = row.lat * Math.PI / 180;
        var lngRad = row.lng * Math.PI / 180;
        var angular = radius / 6371008.8;
        for (var i = 0; i <= 48; i++) {
            var bearing = i / 48 * 2 * Math.PI;
            var lat2 = Math.asin(Math.sin(latRad) * Math.cos(angular)
                + Math.cos(latRad) * Math.sin(angular) * Math.cos(bearing));
            var lng2 = lngRad + Math.atan2(
                Math.sin(bearing) * Math.sin(angular) * Math.cos(latRad),
                Math.cos(angular) - Math.sin(latRad) * Math.sin(lat2));
            points.push([lng2 * 180 / Math.PI, lat2 * 180 / Math.PI]);
        }
        return {type: 'Feature', properties: {color: color(row)},
            geometry: {type: 'Polygon', coordinates: [points]}};
    }
    function pinElement(row) {
        var pin = el('div', null, 'slmap-pin');
        pin.appendChild(avatarNode(row, 'slmap-pin-avatar'));
        pin.appendChild(el('span', row.name, 'slmap-pin-label'));
        paintPin(pin, row);
        return pin;
    }
    function paintPin(pin, row) {
        pin.style.setProperty('--pin', color(row));
        pin.classList.toggle('is-sos', !!row.sos);
        var label = pin.querySelector('.slmap-pin-label');
        if (label) label.textContent = row.name;
        var avatar = pin.querySelector('.slmap-pin-avatar');
        var photoKey = row.photo || '';
        if (avatar && avatar.dataset.photo !== photoKey) {
            avatar.dataset.photo = photoKey;
            var fresh = avatarNode(row, 'slmap-pin-avatar');
            fresh.dataset.photo = photoKey;
            avatar.replaceWith(fresh);
        }
    }
    function renderMap() {
        var live = rows.filter(function (row) {
            return pinned(row) && visible(row);
        });
        var anyLive = rows.filter(pinned);
        var emptyNote = document.getElementById(mapId + '-empty');
        if (emptyNote && document.getElementById(mapId + '-fallback').hidden) {
            emptyNote.style.display = anyLive.length ? 'none' : 'block';
        }
        if (!map || !mapReady) return;
        var seen = {};
        live.forEach(function (row) {
            seen[row.user_id] = true;
            var marker = markers[row.user_id];
            if (!marker) {
                var popup = new maplibregl.Popup({
                    offset: 52, closeButton: true, maxWidth: '300px'
                });
                marker = new maplibregl.Marker({
                    element: pinElement(row), anchor: 'bottom'
                }).setLngLat([row.lng, row.lat]).setPopup(popup).addTo(map);
                markers[row.user_id] = marker;
                popups[row.user_id] = popup;
            } else {
                marker.setLngLat([row.lng, row.lat]);
                paintPin(marker.getElement(), row);
            }
            popups[row.user_id].setDOMContent(popupNode(row));
        });
        Object.keys(markers).forEach(function (id) {
            if (!seen[id]) {
                markers[id].remove();
                delete markers[id];
                delete popups[id];
            }
        });
        var source = map.getSource('accuracy-circles');
        if (source) {
            source.setData({type: 'FeatureCollection',
                features: live.filter(function (row) {
                    return typeof row.accuracy === 'number' && row.accuracy > 0;
                }).map(circleFeature)});
        }
        if (!fitted && !userMoved && anyLive.length) {
            fitted = true;
            if (anyLive.length === 1) {
                map.flyTo({center: [anyLive[0].lng, anyLive[0].lat],
                    zoom: Math.max(map.getZoom(), 14.5), duration: 1100});
            } else {
                var bounds = new maplibregl.LngLatBounds();
                anyLive.forEach(function (row) {
                    bounds.extend([row.lng, row.lat]);
                });
                map.fitBounds(bounds, {padding: 90, maxZoom: 15, duration: 1100});
            }
        }
    }
    function cameraTo(options) {
        if (!map) return;
        var reduced = window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (document.hidden || reduced) map.jumpTo(options);
        else map.flyTo(options);
    }
    function flyToUser(userId) {
        var row = rowsById[userId];
        if (!row) return;
        document.getElementById(mapId)
            .scrollIntoView({behavior: 'smooth', block: 'center'});
        if (!pinned(row) || !map || !markers[userId]) return;
        userMoved = true;
        cameraTo({center: [row.lng, row.lat],
            zoom: Math.max(map.getZoom(), 15), duration: 900});
        var popup = popups[userId];
        if (popup && !popup.isOpen()) markers[userId].togglePopup();
    }
    function flyToCoords(lat, lng) {
        document.getElementById(mapId)
            .scrollIntoView({behavior: 'smooth', block: 'center'});
        if (!map) return;
        userMoved = true;
        cameraTo({center: [lng, lat],
            zoom: Math.max(map.getZoom(), 15), duration: 900});
    }
    function update(nextRows) {
        rows = Array.isArray(nextRows) ? nextRows : [];
        rowsById = {};
        rows.forEach(function (row) { rowsById[row.user_id] = row; });
        renderList();
        renderMap();
    }
    function showFallback() {
        var fallback = document.getElementById(mapId + '-fallback');
        var emptyNote = document.getElementById(mapId + '-empty');
        if (fallback) fallback.hidden = false;
        if (emptyNote) emptyNote.style.display = 'none';
    }
    function applyMode() {
        if (!map || !mapReady) return;
        ['satellite', 'labels'].forEach(function (layer) {
            if (map.getLayer(layer)) {
                map.setLayoutProperty(layer, 'visibility',
                    satelliteMode ? 'visible' : 'none');
            }
        });
        var button = document.getElementById(mapId + '-layer');
        if (button) {
            button.textContent = satelliteMode ? 'Peta' : 'Satelit';
            button.setAttribute('aria-pressed',
                satelliteMode ? 'true' : 'false');
        }
    }
    function initMap() {
        var container = document.getElementById(mapId);
        if (!container) return;
        if (!window.maplibregl) { showFallback(); return; }
        try {
            map = new maplibregl.Map({
                container: container,
                center: [106.9343, -6.9217],
                zoom: 11.5,
                attributionControl: false,
                dragRotate: false,
                touchPitch: false,
                style: {
                    version: 8,
                    sources: {
                        osm: {
                            type: 'raster',
                            tiles: [
                                'https://tile.openstreetmap.org/{z}/{x}/{y}.png'
                            ],
                            tileSize: 256, maxzoom: 19,
                            attribution: '© OpenStreetMap contributors'
                        },
                        satellite: {
                            type: 'raster',
                            tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],
                            tileSize: 256, maxzoom: 18,
                            attribution: 'Esri, Maxar, Earthstar Geographics'
                        },
                        labels: {
                            type: 'raster',
                            tiles: ['https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}'],
                            tileSize: 256, maxzoom: 18,
                            attribution: 'Esri, HERE, Garmin, FAO, NOAA, USGS'
                        }
                    },
                    layers: [
                        {id: 'background', type: 'background',
                            paint: {'background-color': '#EAF2F8'}},
                        {id: 'osm', type: 'raster', source: 'osm'},
                        {id: 'satellite', type: 'raster', source: 'satellite',
                            layout: {visibility: 'none'}},
                        {id: 'labels', type: 'raster', source: 'labels',
                            layout: {visibility: 'none'}}
                    ]
                }
            });
        } catch (e) {
            map = null;
            showFallback();
            return;
        }
        map.touchZoomRotate.disableRotation();
        map.addControl(new maplibregl.AttributionControl({compact: true}),
            'bottom-right');
        document.addEventListener('visibilitychange', function () {
            if (!map) return;
            if (document.hidden) {
                if (map.stop) map.stop();
            } else {
                map.resize();
                if (map.triggerRepaint) map.triggerRepaint();
            }
        });
        map.on('dragstart', function () { userMoved = true; });
        map.on('wheel', function () { userMoved = true; });
        function onMapReady() {
            if (mapReady) return;
            map.addSource('accuracy-circles', {
                type: 'geojson',
                data: {type: 'FeatureCollection', features: []}
            });
            map.addLayer({id: 'accuracy-fill', type: 'fill',
                source: 'accuracy-circles',
                paint: {'fill-color': ['get', 'color'], 'fill-opacity': 0.13}});
            map.addLayer({id: 'accuracy-line', type: 'line',
                source: 'accuracy-circles',
                paint: {'line-color': ['get', 'color'], 'line-width': 2,
                    'line-opacity': 0.8, 'line-dasharray': [2, 2]}});
            mapReady = true;
            applyMode();
            renderMap();
        }
        map.on('load', onMapReady);
        map.on('style.load', onMapReady);
    }
    // Kontrol kanan + chip + cari + bottom-sheet.
    document.getElementById(mapId + '-layer').addEventListener('click', function () {
        satelliteMode = !satelliteMode;
        applyMode();
    });
    document.getElementById(mapId + '-zoom-in').addEventListener('click', function () {
        if (map) map.zoomIn();
    });
    document.getElementById(mapId + '-zoom-out').addEventListener('click', function () {
        if (map) map.zoomOut();
    });
    document.getElementById(mapId + '-locate').addEventListener('click', function () {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition(function (pos) {
            flyToCoords(pos.coords.latitude, pos.coords.longitude);
        }, function () {}, {enableHighAccuracy: true, timeout: 15000});
    });
    wrap.querySelectorAll('.slmap-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            filter = chip.dataset.filter;
            wrap.querySelectorAll('.slmap-chip').forEach(function (c) {
                c.classList.toggle('active', c === chip);
            });
            renderList();
            renderMap();
        });
    });
    var search = document.getElementById(mapId + '-search');
    var results = document.getElementById(mapId + '-results');
    search.addEventListener('input', function () {
        searchText = search.value.trim().toLowerCase();
        results.replaceChildren();
        if (searchText) {
            rows.filter(visible).slice(0, 6).forEach(function (row) {
                var button = el('button');
                button.type = 'button';
                button.appendChild(avatarNode(row, 'slmap-avatar'));
                var text = el('span', row.name + ' • ' + detailText(row));
                button.appendChild(text);
                button.addEventListener('click', function () {
                    results.hidden = true;
                    flyToUser(row.user_id);
                });
                results.appendChild(button);
            });
            results.hidden = !results.children.length;
        } else {
            results.hidden = true;
        }
        renderList();
        renderMap();
    });
    var sheet = document.getElementById(mapId + '-sheet');
    var handle = document.getElementById(mapId + '-sheet-handle');
    var dragStartY = null;
    handle.addEventListener('pointerdown', function (event) {
        dragStartY = event.clientY;
        handle.setPointerCapture(event.pointerId);
    });
    handle.addEventListener('pointermove', function (event) {
        if (dragStartY === null) return;
        if (dragStartY - event.clientY > 36) sheet.classList.add('expanded');
        if (event.clientY - dragStartY > 36) sheet.classList.remove('expanded');
    });
    handle.addEventListener('pointerup', function () { dragStartY = null; });
    handle.addEventListener('click', function () {
        sheet.classList.toggle('expanded');
    });
    handle.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            sheet.classList.toggle('expanded');
        }
    });
    window.SharelockMap = window.SharelockMap || {};
    window.SharelockMap[mapId] = {
        update: update, flyToUser: flyToUser, flyToCoords: flyToCoords
    };
    function boot() {
        update(rows);
        initMap();
        renderMap();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
</script>
