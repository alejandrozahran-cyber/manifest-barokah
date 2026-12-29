{{-- Peta sharelock satelit 3D bersama (Status Sharelock + Pantau).
     MapLibre GL JS 4.7.1 via cdnjs, tanpa API key:
     satelit Esri World Imagery + label Esri
     World_Boundaries_and_Places, peta biasa OpenStreetMap,
     terrain raster-dem terrarium AWS (exaggeration 1.2) +
     hillshade. Pin foto/inisial + label nama permanen +
     lingkaran akurasi GPS. Param: $statuses (baris
     sharelockStatuses), $mapId (id unik, default
     sharelock-map), $listId (id daftar status yang ikut
     diperbarui + bisa diklik, default sharelock-status-list).
     Halaman pemilik polling memanggil
     window.SharelockMap3D[mapId].update(statuses) tiap
     15 detik; kamera tidak pernah direset polling. --}}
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
        'trip' => $row['trip'],
        'ago' => $row['recorded_at']?->diffForHumans(),
        'sos' => $row['sos'],
    ])->values();
@endphp
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.min.css">
<style>
    .sl3d-wrap{position:relative;border-radius:18px;overflow:hidden;
        border:1px solid rgba(0,170,255,.35);
        box-shadow:0 18px 44px rgba(2,32,71,.28)}
    .sl3d-map{width:100%;height:clamp(400px,64vh,580px);
        background:linear-gradient(160deg,#073763,#00AAFF 130%);
        font-family:Poppins,system-ui,sans-serif}
    .sl3d-toolbar{position:absolute;top:12px;left:12px;z-index:6;
        display:flex;gap:6px;flex-wrap:wrap;max-width:calc(100% - 76px);
        padding:6px;border-radius:999px;
        background:rgba(4,32,64,.62);backdrop-filter:blur(12px);
        -webkit-backdrop-filter:blur(12px);
        border:1px solid rgba(255,255,255,.28);
        box-shadow:0 8px 24px rgba(2,32,71,.35)}
    .sl3d-toolbar button{border:0;cursor:pointer;border-radius:999px;
        padding:8px 14px;font-family:Poppins,system-ui,sans-serif;
        font-size:13px;font-weight:700;color:#eaf6ff;background:transparent;
        transition:background .18s,color .18s}
    .sl3d-toolbar button:hover{background:rgba(255,255,255,.16)}
    .sl3d-toolbar button.active{background:#00AAFF;color:#fff;
        box-shadow:inset 0 -3px 0 #FFBC11}
    .sl3d-toolbar button:focus-visible{outline:3px solid #FFBC11;outline-offset:2px}
    .sl3d-empty,.sl3d-fallback{position:absolute;left:12px;right:12px;bottom:34px;z-index:6;
        background:rgba(4,32,64,.72);backdrop-filter:blur(10px);
        -webkit-backdrop-filter:blur(10px);color:#eaf6ff;
        border:1px solid rgba(255,255,255,.25);border-radius:14px;
        padding:11px 14px;text-align:center;font-size:14px}
    .sl3d-pin{--pin:#16a34a;position:relative;width:46px;height:58px;cursor:pointer}
    .sl3d-pin-label{position:absolute;bottom:56px;left:50%;transform:translateX(-50%);
        max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;
        background:rgba(4,32,64,.82);color:#fff;font-family:Poppins,system-ui,sans-serif;
        font-size:11px;font-weight:700;line-height:1.5;padding:2px 9px;border-radius:999px;
        border:1px solid rgba(255,255,255,.35);box-shadow:0 4px 14px rgba(2,32,71,.4);
        pointer-events:none}
    .sl3d-pin-avatar{position:absolute;z-index:1;left:2px;top:6px;width:42px;height:42px;
        border-radius:50%;border:3px solid var(--pin);background:#fff;
        box-shadow:0 6px 18px rgba(2,32,71,.45);overflow:hidden;
        display:flex;align-items:center;justify-content:center}
    .sl3d-pin-avatar img{width:100%;height:100%;object-fit:cover;display:block}
    .sl3d-pin-initial{width:100%;height:100%;display:flex;align-items:center;
        justify-content:center;color:#fff;font-family:Poppins,system-ui,sans-serif;
        font-weight:800;font-size:18px;
        background:linear-gradient(145deg,#00AAFF,#075985)}
    .sl3d-pin::after{content:"";position:absolute;left:50%;bottom:2px;width:14px;height:14px;
        transform:translateX(-50%) rotate(45deg);background:var(--pin);
        border-right:3px solid #fff;border-bottom:3px solid #fff;
        border-bottom-right-radius:4px;box-shadow:3px 3px 8px rgba(2,32,71,.35)}
    .sl3d-pin.is-live::before{content:"";position:absolute;z-index:0;
        left:-4px;top:0;width:54px;height:54px;
        border-radius:50%;border:2px solid var(--pin);opacity:.55;
        animation:sl3d-pulse 1.8s ease-out infinite}
    @keyframes sl3d-pulse{0%{transform:scale(.72);opacity:.65}100%{transform:scale(1.18);opacity:0}}
    @media (prefers-reduced-motion:reduce){.sl3d-pin.is-live::before{animation:none}}
    .sl3d-popup{font-family:Poppins,system-ui,sans-serif;min-width:190px;color:#0f2b4c}
    .sl3d-popup strong{font-size:15px}
    .sl3d-popup .sl3d-popup-role{color:#0369a1;font-weight:700;font-size:12px;
        text-transform:uppercase;letter-spacing:.04em}
    .sl3d-popup div{margin-top:3px;font-size:13px}
    .sl3d-popup .sl3d-popup-warn{color:#b45309;font-weight:700}
    .maplibregl-popup-content{border-radius:14px;padding:13px 15px;
        box-shadow:0 14px 36px rgba(2,32,71,.35)}
    .maplibregl-ctrl-attrib{font-size:10px}
    .sl3d-legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:10px;font-size:14px}
    .sl3d-dot{display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:6px}
    .sl3d-credit{margin-top:6px;font-size:12px}
</style>
<div class="sl3d-wrap">
    <div id="{{ $mapId }}" class="sl3d-map" role="application"
         aria-label="Peta satelit 3D sharelock semua orang"></div>
    <div class="sl3d-toolbar" role="group" aria-label="Mode peta sharelock">
        <button type="button" data-sl3d-mode="satellite" class="active"
                aria-pressed="true">Satelit 3D</button>
        <button type="button" data-sl3d-mode="street"
                aria-pressed="false">Peta biasa</button>
        <button type="button" data-sl3d-reset
                title="Reset arah dan kemiringan kamera">Reset arah</button>
    </div>
    <div id="{{ $mapId }}-empty" class="sl3d-empty">
        Belum ada yang sharelock nyala. Pin akan muncul di peta ini begitu ada yang menekan Nyalakan Sharelock.
    </div>
    <div id="{{ $mapId }}-fallback" class="sl3d-fallback" hidden>
        Peta 3D gagal dimuat di browser ini. Daftar status di bawah tetap diperbarui; coba browser lain untuk peta satelitnya.
    </div>
</div>
<div class="sl3d-legend" aria-label="Keterangan warna pin">
    <span><span class="sl3d-dot" style="background:#16a34a"></span>Nyala</span>
    <span><span class="sl3d-dot" style="background:#f59e0b"></span>Basi / GPS tidak akurat</span>
    <span><span class="sl3d-dot" style="background:#9ca3af"></span>Mati (di daftar)</span>
    <span><span class="sl3d-dot" style="background:#e11d48"></span>SOS</span>
</div>
<p class="muted sl3d-credit">Satelit: Esri, Maxar, Earthstar Geographics •
Peta: © OpenStreetMap contributors • Terrain: AWS/Mapzen.
Lingkaran di sekitar pin adalah perkiraan akurasi GPS.
Akurasi tergantung GPS HP dan lokasi presisi; browser hanya
mengirim selama halaman sharelock terbuka.</p>
<script src="https://cdnjs.cloudflare.com/ajax/libs/maplibre-gl/4.7.1/maplibre-gl.min.js"></script>
<script>
(function () {
    var mapId = @json($mapId);
    var listId = @json($listId);
    var rows = @json($initialStatuses);
    var map = null, mapReady = false, fitted = false, userMoved = false;
    var markers = {}, popups = {}, rowsById = {}, satelliteMode = true;

    function el(tag, text, className) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (className) node.className = className;
        return node;
    }
    function color(row) {
        return row.sos ? '#e11d48'
            : (row.state === 'nyala' ? '#16a34a'
            : (row.state === 'basi' ? '#f59e0b' : '#9ca3af'));
    }
    function pinned(row) {
        return row.state !== 'mati'
            && typeof row.lat === 'number' && typeof row.lng === 'number';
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
        if (row.state === 'mati') return 'Sharelock mati';
        if (row.inaccurate) return 'GPS tidak akurat ' + (accuracyText(row) || '');
        return row.state === 'nyala' ? 'Sharelock nyala' : 'Basi';
    }
    function popupNode(row) {
        var wrap = el('div', null, 'sl3d-popup');
        wrap.appendChild(el('strong', row.name + (row.sos ? ' 🆘 SOS' : '')));
        wrap.appendChild(el('div', row.role, 'sl3d-popup-role'));
        var state = el('div', stateText(row),
            row.inaccurate ? 'sl3d-popup-warn' : null);
        wrap.appendChild(state);
        if (modeText(row)) wrap.appendChild(el('div', modeText(row)));
        if (row.trip) wrap.appendChild(el('div', 'Trip: ' + row.trip));
        if (row.ago) wrap.appendChild(el('div', 'Terakhir update ' + row.ago));
        if (accuracyText(row) && !row.inaccurate) {
            wrap.appendChild(el('div', 'Akurasi GPS ' + accuracyText(row)));
        }
        if (typeof row.speed === 'number' && row.speed > 0.5) {
            wrap.appendChild(el('div', 'Kecepatan ±'
                + Math.round(row.speed * 3.6) + ' km/jam'));
        }
        if (typeof row.heading === 'number') {
            wrap.appendChild(el('div', 'Arah gerak '
                + Math.round(row.heading) + '°'));
        }
        return wrap;
    }
    function renderList() {
        var box = document.getElementById(listId);
        if (!box) return;
        box.replaceChildren();
        if (!rows.length) {
            var empty = el('p', 'Belum ada akun lapangan/kantor.');
            empty.className = 'muted';
            box.appendChild(empty);
            return;
        }
        rows.forEach(function (row) {
            var wrap = el('div');
            wrap.className = 'row between';
            wrap.setAttribute('style',
                'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            var left = el('div');
            var dot = el('span');
            dot.setAttribute('aria-hidden', 'true');
            dot.setAttribute('style', 'display:inline-block;width:12px;height:12px;'
                + 'border-radius:50%;margin-right:8px;background:' + color(row));
            left.appendChild(dot);
            left.appendChild(el('strong', row.name));
            var metaText = ' • ' + row.role
                + (modeText(row) ? ' • ' + modeText(row) : '')
                + (row.trip && pinned(row) ? ' • ' + row.trip : '')
                + (pinned(row) && accuracyText(row)
                    ? ' • akurasi ' + accuracyText(row) : '');
            var meta = el('span', metaText);
            meta.className = 'muted';
            left.appendChild(meta);
            if (row.sos) {
                var sos = el('span', ' 🆘 SOS');
                sos.className = 'badge belum';
                left.appendChild(sos);
            }
            var right = el('div');
            right.setAttribute('style', 'text-align:right');
            var badge = el('span', stateText(row));
            badge.className = 'badge' + (row.state === 'nyala' ? ' lunas'
                : (row.state === 'basi' ? ' belum' : ''));
            right.appendChild(badge);
            if (row.ago && pinned(row)) {
                var ago = el('div', 'terakhir update ' + row.ago);
                ago.className = 'muted';
                right.appendChild(ago);
            }
            wrap.appendChild(left);
            wrap.appendChild(right);
            if (pinned(row)) {
                wrap.style.cursor = 'pointer';
                wrap.title = 'Lihat pin ' + row.name + ' di peta';
                wrap.addEventListener('click', function () { flyToUser(row.user_id); });
            }
            box.appendChild(wrap);
        });
    }
    // Lingkaran akurasi: poligon GeoJSON berjari-jari accuracy
    // meter mengelilingi pin (rumus titik tujuan bola bumi).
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
        return {
            type: 'Feature',
            properties: {color: color(row)},
            geometry: {type: 'Polygon', coordinates: [points]}
        };
    }
    function pinElement(row) {
        var pin = el('div', null, 'sl3d-pin');
        pin.appendChild(el('span', row.name, 'sl3d-pin-label'));
        var avatar = el('span', null, 'sl3d-pin-avatar');
        pin.appendChild(avatar);
        paintPin(pin, row);
        return pin;
    }
    function paintPin(pin, row) {
        pin.style.setProperty('--pin', color(row));
        pin.classList.toggle('is-live', row.state === 'nyala' && !row.sos);
        pin.querySelector('.sl3d-pin-label').textContent = row.name;
        var avatar = pin.querySelector('.sl3d-pin-avatar');
        var photoKey = row.photo || '';
        if (avatar.dataset.photo !== photoKey) {
            avatar.dataset.photo = photoKey;
            avatar.replaceChildren();
            if (row.photo) {
                var img = document.createElement('img');
                img.src = row.photo;
                img.alt = '';
                avatar.appendChild(img);
            } else {
                var initial = (row.name || '?').trim().charAt(0).toUpperCase();
                avatar.appendChild(el('span', initial || '?', 'sl3d-pin-initial'));
            }
        }
    }
    function renderMap() {
        var live = rows.filter(pinned);
        var emptyNote = document.getElementById(mapId + '-empty');
        if (emptyNote && document.getElementById(mapId + '-fallback').hidden) {
            emptyNote.style.display = live.length ? 'none' : 'block';
        }
        if (!map || !mapReady) return;
        var seen = {};
        live.forEach(function (row) {
            seen[row.user_id] = true;
            var marker = markers[row.user_id];
            if (!marker) {
                var popup = new maplibregl.Popup({
                    offset: 58, closeButton: true, maxWidth: '280px'
                });
                marker = new maplibregl.Marker({
                    element: pinElement(row), anchor: 'bottom',
                    // Pin orang tidak boleh memudar di balik
                    // terrain 3D; posisi tim harus selalu jelas.
                    opacityWhenCovered: '1'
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
            source.setData({
                type: 'FeatureCollection',
                features: live.filter(function (row) {
                    return typeof row.accuracy === 'number' && row.accuracy > 0;
                }).map(circleFeature)
            });
        }
        // Pas-kan kamera hanya sekali saat pin pertama muncul
        // dan pengguna belum menggeser; polling tidak mereset.
        if (!fitted && !userMoved && live.length) {
            fitted = true;
            if (live.length === 1) {
                map.flyTo({
                    center: [live[0].lng, live[0].lat],
                    zoom: Math.max(map.getZoom(), 14.5),
                    pitch: 55, bearing: -20, duration: 1400
                });
            } else {
                var bounds = new maplibregl.LngLatBounds();
                live.forEach(function (row) { bounds.extend([row.lng, row.lat]); });
                map.fitBounds(bounds, {
                    padding: 80, maxZoom: 15, pitch: 55, bearing: -20,
                    duration: 1400
                });
            }
        }
    }
    function cameraTo(options) {
        if (!map) return;
        var reduced = window.matchMedia
            && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (document.hidden || reduced) {
            map.jumpTo(options);
        } else {
            map.flyTo(options);
        }
    }
    function flyToUser(userId) {
        var row = rowsById[userId];
        if (!row || !pinned(row)) return;
        document.getElementById(mapId)
            .scrollIntoView({behavior: 'smooth', block: 'center'});
        if (!map || !markers[userId]) return;
        userMoved = true;
        cameraTo({
            center: [row.lng, row.lat],
            zoom: Math.max(map.getZoom(), 15),
            pitch: 55, bearing: -20, duration: 1200
        });
        var popup = popups[userId];
        if (popup && !popup.isOpen()) markers[userId].togglePopup();
    }
    function flyToCoords(lat, lng) {
        document.getElementById(mapId)
            .scrollIntoView({behavior: 'smooth', block: 'center'});
        if (!map) return;
        userMoved = true;
        cameraTo({
            center: [lng, lat],
            zoom: Math.max(map.getZoom(), 15),
            pitch: 55, bearing: -20, duration: 1200
        });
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
                pitch: 55,
                bearing: -20,
                maxPitch: 75,
                attributionControl: false,
                style: {
                    version: 8,
                    sources: {
                        osm: {
                            type: 'raster',
                            tiles: [
                                'https://a.tile.openstreetmap.org/{z}/{x}/{y}.png',
                                'https://b.tile.openstreetmap.org/{z}/{x}/{y}.png',
                                'https://c.tile.openstreetmap.org/{z}/{x}/{y}.png'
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
                        },
                        dem: {
                            type: 'raster-dem',
                            tiles: ['https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png'],
                            encoding: 'terrarium',
                            tileSize: 256, maxzoom: 15,
                            attribution: 'Terrain: AWS/Mapzen'
                        }
                    },
                    layers: [
                        {id: 'background', type: 'background',
                            paint: {'background-color': '#073763'}},
                        {id: 'osm', type: 'raster', source: 'osm'},
                        {id: 'satellite', type: 'raster', source: 'satellite'},
                        {id: 'hillshade', type: 'hillshade', source: 'dem',
                            paint: {'hillshade-exaggeration': 0.35,
                                'hillshade-shadow-color': '#06263f',
                                'hillshade-highlight-color': '#ffffff',
                                'hillshade-accent-color': '#00AAFF'}},
                        {id: 'labels', type: 'raster', source: 'labels'}
                    ],
                    terrain: {source: 'dem', exaggeration: 1.2}
                }
            });
        } catch (e) {
            // WebGL tidak tersedia / gagal: daftar tetap jalan.
            map = null;
            showFallback();
            return;
        }
        map.addControl(new maplibregl.NavigationControl({
            visualizePitch: true, showCompass: true, showZoom: true
        }), 'top-right');
        map.addControl(new maplibregl.FullscreenControl(), 'top-right');
        map.addControl(new maplibregl.ScaleControl({
            maxWidth: 120, unit: 'metric'
        }), 'bottom-left');
        map.addControl(new maplibregl.AttributionControl({
            compact: true
        }), 'bottom-right');
        // Hemat baterai: jeda animasi/render peta 3D saat tab
        // tersembunyi, gambar ulang sekali saat terlihat lagi.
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
        // 'load' bisa tertahan tile terrain/satelit yang lambat;
        // pin harus tetap muncul begitu style siap.
        function onMapReady() {
            if (mapReady) return;
            map.addSource('accuracy-circles', {
                type: 'geojson',
                data: {type: 'FeatureCollection', features: []}
            });
            map.addLayer({
                id: 'accuracy-fill', type: 'fill',
                source: 'accuracy-circles',
                paint: {'fill-color': ['get', 'color'],
                    'fill-opacity': 0.14}
            });
            map.addLayer({
                id: 'accuracy-line', type: 'line',
                source: 'accuracy-circles',
                paint: {'line-color': ['get', 'color'],
                    'line-width': 2, 'line-opacity': 0.85,
                    'line-dasharray': [2, 2]}
            });
            mapReady = true;
            applyMode();
            renderMap();
        }
        map.on('load', onMapReady);
        map.on('style.load', onMapReady);
        // Toolbar mode + reset arah (terrain tetap di dua mode).
        var wrap = container.parentElement;
        wrap.querySelectorAll('[data-sl3d-mode]').forEach(function (button) {
            button.addEventListener('click', function () {
                satelliteMode = button.dataset.sl3dMode === 'satellite';
                applyMode();
                wrap.querySelectorAll('[data-sl3d-mode]').forEach(function (b) {
                    var active = b === button;
                    b.classList.toggle('active', active);
                    b.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            });
        });
        var reset = wrap.querySelector('[data-sl3d-reset]');
        if (reset) {
            reset.addEventListener('click', function () {
                map.easeTo({pitch: 55, bearing: -20, duration: 800});
            });
        }
    }
    window.SharelockMap3D = window.SharelockMap3D || {};
    window.SharelockMap3D[mapId] = {update: update, flyToUser: flyToUser, flyToCoords: flyToCoords};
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
