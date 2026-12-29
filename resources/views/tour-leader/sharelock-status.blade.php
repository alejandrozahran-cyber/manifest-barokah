@extends('layouts.app')
@section('title','Status Sharelock')
@section('content')
<span class="eyebrow">Sharelock</span>
<h1>Siapa yang Sharelock?</h1>
<p class="muted">Semua akun Manifest yang login bisa melihat peta satelit 3D ini:
pin hijau berarti sharelock nyala, pin kuning basi atau GPS tidak akurat,
yang mati tidak tampil di peta dan ada di daftar bawah. Lingkaran di
sekitar pin menunjukkan perkiraan akurasi GPS-nya. Klik pin atau baris
nama untuk detailnya. Peta dan daftar diperbarui otomatis tiap 15 detik
tanpa menggeser tampilanmu.</p>

@include('tour-leader._sos-banner', [
    'activeSos' => $activeSos,
    'mapId' => 'sharelock-map',
    'me' => $me,
])

<div class="card" style="margin:12px 0;padding:10px">
    @include('tour-leader._sharelock-map3d', [
        'statuses' => $statuses,
        'mapId' => 'sharelock-map',
        'listId' => 'sharelock-status-list',
    ])
</div>

<div class="card" style="margin:12px 0">
    <strong>Daftar Semua Orang</strong>
    <p class="muted">Klik nama yang pinnya tampil untuk terbang ke posisinya di peta.</p>
    @include('tour-leader._status-list', ['statuses' => $statuses])
</div>

<script>
// Polling adaptif hemat baterai: halaman terlihat 15 detik,
// SOS aktif terlihat 5 detik, tab tersembunyi 120 detik
// (bunyi SOS memang tidak bisa menyala saat tersembunyi
// tanpa interaksi; begitu terlihat lagi langsung polling).
// Peta 3D memperbarui pin/lingkaran akurasi/daftar tanpa
// mereset kamera.
(function () {
    var sosAktif = false, timer = null;
    function nextDelay() {
        if (document.hidden) return 120000;
        return sosAktif ? 5000 : 15000;
    }
    function schedule() {
        if (timer) clearTimeout(timer);
        timer = setTimeout(poll, nextDelay());
    }
    function poll() {
        fetch(@json(route('sharelock.data')), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                sosAktif = (d.sos || []).some(function (sos) {
                    return sos.status === 'aktif';
                });
                if (window.SharelockMap3D && window.SharelockMap3D['sharelock-map']) {
                    window.SharelockMap3D['sharelock-map'].update(d.statuses);
                }
                if (window.SosBanner) window.SosBanner.update(d.sos || []);
            })
            .catch(function () {})
            .then(schedule);
    }
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) poll();
        else schedule();
    });
    schedule();
})();
</script>
@endsection
