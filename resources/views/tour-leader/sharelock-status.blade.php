@extends('layouts.app')
@section('title','Status Sharelock')
@section('content')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<span class="eyebrow">Sharelock</span>
<h1>Siapa yang Sharelock?</h1>
<p class="muted">Semua akun Manifest yang login bisa melihat peta ini:
pin hijau berarti sharelock nyala, pin kuning basi (berbagi tapi lama
tanpa kabar), yang mati tidak tampil di peta dan ada di daftar bawah.
Klik pin untuk nama, terakhir update, dan tripnya. Peta dan daftar
diperbarui otomatis tiap 15 detik tanpa menggeser tampilanmu.</p>

<div class="card" style="margin:12px 0;padding:10px">
    <div style="position:relative">
        <div id="sharelock-map" role="application" aria-label="Peta sharelock semua orang"
             style="width:100%;height:clamp(380px,62vh,560px);border-radius:14px;z-index:0;background:#dbeafe"></div>
        <div id="sharelock-map-empty" class="muted"
             style="position:absolute;left:12px;right:12px;bottom:12px;z-index:500;background:rgba(255,255,255,.92);color:#334155;border-radius:12px;padding:10px 12px;text-align:center">
            Belum ada yang sharelock nyala. Pin akan muncul di peta ini begitu ada yang menekan Nyalakan Sharelock.
        </div>
    </div>
    <div class="row" style="gap:14px;flex-wrap:wrap;margin-top:10px">
        <span><span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#16a34a;margin-right:6px"></span>Nyala</span>
        <span><span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#f59e0b;margin-right:6px"></span>Basi</span>
        <span><span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#9ca3af;margin-right:6px"></span>Mati (di daftar)</span>
        <span><span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:#e11d48;margin-right:6px"></span>SOS</span>
    </div>
</div>

<div class="card" style="margin:12px 0">
    <strong>Daftar Semua Orang</strong>
    @include('tour-leader._status-list', ['statuses' => $statuses])
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
@php
    $initialStatuses = $statuses->map(fn ($row) => [
        'user_id' => $row['user']->id,
        'name' => $row['user']->name,
        'username' => $row['user']->username,
        'role' => $row['user']->roleLabel(),
        'state' => $row['state'],
        'lat' => $row['lat'],
        'lng' => $row['lng'],
        'trip' => $row['trip'],
        'ago' => $row['recorded_at']?->diffForHumans(),
        'sos' => $row['sos'],
    ])->values();
@endphp
<script>
(function () {
    var box = document.getElementById('sharelock-status-list');
    var emptyNote = document.getElementById('sharelock-map-empty');
    var markers = {};
    var map = null;
    var fitted = false;
    var userMoved = false;

    function el(tag, text, style) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (style) node.setAttribute('style', style);
        return node;
    }
    function color(row) {
        return row.sos ? '#e11d48'
            : (row.state === 'nyala' ? '#16a34a'
            : (row.state === 'basi' ? '#f59e0b' : '#9ca3af'));
    }
    function pinIcon(row) {
        var initial = (row.name || '?').trim().charAt(0).toUpperCase()
            .replace(/[^A-Z0-9]/g, '?');
        return L.divIcon({
            className: '',
            html: '<div style="width:34px;height:34px;border-radius:50% 50% 50% 4px;'
                + 'transform:rotate(-45deg);background:' + color(row)
                + ';border:3px solid #fff;box-shadow:0 2px 8px rgba(0,0,0,.35);'
                + 'display:flex;align-items:center;justify-content:center">'
                + '<span style="transform:rotate(45deg);color:#fff;font-weight:700;'
                + 'font-size:15px;font-family:Poppins,sans-serif">' + initial + '</span></div>',
            iconSize: [34, 34],
            iconAnchor: [17, 32],
            popupAnchor: [0, -30]
        });
    }
    function popupNode(row) {
        var wrap = el('div', null, 'font-family:Poppins,sans-serif;min-width:160px');
        wrap.appendChild(el('strong', row.name + (row.sos ? ' 🆘 SOS' : '')));
        wrap.appendChild(el('div', row.role
            + (row.state === 'nyala' ? ' • Sharelock nyala' : ' • Basi')));
        if (row.trip) wrap.appendChild(el('div', 'Trip: ' + row.trip));
        if (row.ago) wrap.appendChild(el('div', 'Terakhir update ' + row.ago));
        return wrap;
    }
    function renderMap(rows) {
        var pinned = rows.filter(function (row) {
            return row.state !== 'mati'
                && typeof row.lat === 'number' && typeof row.lng === 'number';
        });
        emptyNote.style.display = pinned.length ? 'none' : 'block';
        if (!map) return;
        var seen = {};
        pinned.forEach(function (row) {
            seen[row.user_id] = true;
            var marker = markers[row.user_id];
            if (!marker) {
                marker = L.marker([row.lat, row.lng], {icon: pinIcon(row)}).addTo(map);
                marker.bindTooltip(row.name, {permanent: true, direction: 'top', offset: [0, -32]});
                markers[row.user_id] = marker;
            } else {
                marker.setLatLng([row.lat, row.lng]);
                marker.setIcon(pinIcon(row));
                marker.setTooltipContent(row.name);
            }
            marker.bindPopup(popupNode(row));
        });
        Object.keys(markers).forEach(function (id) {
            if (!seen[id]) {
                map.removeLayer(markers[id]);
                delete markers[id];
            }
        });
        // Pas-kan tampilan hanya sekali saat pin pertama muncul;
        // polling berikutnya tidak menggeser zoom/posisi pengguna.
        if (!fitted && !userMoved && pinned.length) {
            var bounds = L.latLngBounds(pinned.map(function (row) {
                return [row.lat, row.lng];
            }));
            map.fitBounds(bounds.pad(0.25), {maxZoom: 15});
            fitted = true;
        }
    }
    function renderList(rows) {
        box.replaceChildren();
        rows.forEach(function (row) {
            var wrap = el('div', null, 'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            wrap.className = 'row between';
            var left = el('div');
            left.appendChild(el('span', null,
                'display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:8px;background:' + color(row)));
            left.appendChild(el('strong', row.name));
            var meta = el('span', ' • ' + row.role + (row.trip ? ' • ' + row.trip : ''));
            meta.className = 'muted';
            left.appendChild(meta);
            if (row.sos) {
                var sos = el('span', ' 🆘 SOS');
                sos.className = 'badge belum';
                left.appendChild(sos);
            }
            var right = el('div', null, 'text-align:right');
            var badge = el('span', row.state === 'nyala' ? 'Sharelock nyala'
                : (row.state === 'basi' ? 'Basi' : 'Sharelock mati'));
            badge.className = 'badge' + (row.state === 'nyala' ? ' lunas'
                : (row.state === 'basi' ? ' belum' : ''));
            right.appendChild(badge);
            if (row.ago && row.state !== 'mati') {
                var ago = el('div', 'terakhir update ' + row.ago);
                ago.className = 'muted';
                right.appendChild(ago);
            }
            wrap.appendChild(left);
            wrap.appendChild(right);
            if (map && markers[row.user_id]) {
                wrap.style.cursor = 'pointer';
                wrap.title = 'Lihat pin ' + row.name + ' di peta';
                wrap.addEventListener('click', function () {
                    var marker = markers[row.user_id];
                    map.panTo(marker.getLatLng());
                    marker.openPopup();
                    document.getElementById('sharelock-map')
                        .scrollIntoView({behavior: 'smooth', block: 'center'});
                });
            }
            box.appendChild(wrap);
        });
    }
    function render(rows) {
        renderMap(rows);
        renderList(rows);
    }

    if (window.L) {
        // Pusat awal Sukabumi sampai pin pertama muncul.
        map = L.map('sharelock-map').setView([-6.9217, 106.9343], 11);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
        }).addTo(map);
        map.on('dragstart zoomstart', function () { userMoved = true; });
    } else {
        emptyNote.textContent = 'Peta gagal dimuat, daftar status di bawah tetap diperbarui.';
        emptyNote.style.display = 'block';
    }
    render(@json($initialStatuses));
    setInterval(function () {
        fetch(@json(route('sharelock.data')), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) { render(d.statuses); })
            .catch(function () {});
    }, 15000);
})();
</script>
@endsection
