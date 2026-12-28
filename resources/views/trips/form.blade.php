@extends('layouts.app')
@section('title', $trip->exists ? 'Edit Trip' : 'Trip Baru')
@section('content')
@php use App\Support\Rupiah; @endphp
<h1>{{ $trip->exists ? 'Edit Trip' : 'Trip Baru' }}</h1>
@if (! $trip->exists && ($trip->name || $trip->price_per_person))
<div class="card highlight" role="alert" style="margin:14px 0">
    <strong>⚠ Form terisi dari template</strong>
    <div class="muted">Nama <b>{{ $trip->name }}</b> dan harga <b>{{ Rupiah::format($trip->price_per_person) }}/orang</b> di bawah ini bawaan template — periksa dan ubah dulu bila trip/harganya beda, jangan langsung disimpan.</div>
</div>
@endif
<div class="card">
    <form method="POST" enctype="multipart/form-data" data-financial @if ($trip->exists) data-confirm-if-changed="price_per_person,seat_quota" data-change-warning="Harga baru mengubah tagihan semua peserta trip ini; kuota baru mengubah sisa kursi." @endif action="{{ $trip->exists ? route('trips.update', $trip) : route('trips.store') }}">
        @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        @if ($trip->exists) @method('PUT') @endif

        <label for="name">Nama trip</label>
        <input id="name" name="name" value="{{ old('name', $trip->name) }}" required placeholder="cth. Open Trip Dufan Ancol">

        <label for="destination">Tujuan</label>
        <input id="destination" name="destination" value="{{ old('destination', $trip->destination) }}" placeholder="cth. Pangalengan, Bandung">

        <label for="departure_date">Tanggal berangkat</label>
        <input id="departure_date" type="date" name="departure_date" value="{{ old('departure_date', $trip->departure_date?->format('Y-m-d')) }}" required>

        <label for="price_per_person">Harga per orang (Rp)</label>
        <input id="price_per_person" type="number" name="price_per_person" min="0" step="1" value="{{ old('price_per_person', $trip->price_per_person) }}" data-original-value="{{ $trip->price_per_person }}" data-change-label="harga per orang (Rp)" placeholder="cth. 345000" required>

        <label for="seat_quota">Kuota kursi</label>
        <small class="muted">Satu denah memuat maksimal {{ \App\Models\SeatMap::MAX_SEATS }} kursi. Catat pembagian kendaraan secara terpisah bila kuota lebih besar.</small>
        <input id="seat_quota" type="number" name="seat_quota" min="0" max="1000" step="1" value="{{ old('seat_quota', $trip->seat_quota) }}" data-original-value="{{ $trip->seat_quota }}" data-change-label="kuota kursi" placeholder="cth. 50" required>
        <p class="muted">Isi sesuai jumlah kursi bus sebenarnya. Denah duduk mendukung 1–100 kursi;
        kuota 0 atau di atas 100 membuat denah tidak bisa mengikuti kuota.</p>

        <label for="meeting_points">Meeting points (satu per baris)</label>
        <textarea id="meeting_points" name="meeting_points" rows="4">{{ old('meeting_points', $trip->meeting_points) }}</textarea>

        <label for="photo">Foto event / trip</label>
        @if ($trip->photoUrl())
            <img class="photo-preview" src="{{ $trip->photoUrl() }}" alt="Foto {{ $trip->name }}" onerror="this.style.display='none'">
            <label style="display:flex;align-items:center;gap:9px;font-weight:500">
                <input type="checkbox" name="remove_photo" value="1" style="width:auto"> Hapus foto ini
            </label>
            <p class="muted">Upload foto baru di bawah untuk mengganti foto di atas.</p>
        @endif
        <input id="photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
        <p class="muted">JPG, PNG, atau WebP, maksimal 5 MB. Foto tampil di kartu trip dan halaman manifest.</p>

        <label for="notes">Catatan</label>
        <textarea id="notes" name="notes" rows="2">{{ old('notes', $trip->notes) }}</textarea>

        <div class="row" style="margin-top:18px">
            <button class="btn yellow" type="submit">{{ $trip->exists ? 'Simpan Perubahan' : 'Buat Trip' }}</button>
            <a class="btn ghost" href="{{ $trip->exists ? route('trips.show', $trip) : route('trips.index') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
