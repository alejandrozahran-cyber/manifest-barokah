@extends('layouts.app')
@section('title', $trip->exists ? 'Edit Trip' : 'Trip Baru')
@section('content')
@php use App\Support\Rupiah; @endphp
<h1>{{ $trip->exists ? 'Edit Trip' : 'Trip Baru' }}</h1>
<div class="card">
    <form method="POST" action="{{ $trip->exists ? route('trips.update', $trip) : route('trips.store') }}">
        @csrf
        @if ($trip->exists) @method('PUT') @endif

        <label for="name">Nama trip</label>
        <input id="name" name="name" value="{{ old('name', $trip->name) }}" required placeholder="cth. Open Trip Dufan Ancol">

        <label for="departure_date">Tanggal berangkat</label>
        <input id="departure_date" type="date" name="departure_date" value="{{ old('departure_date', $trip->departure_date?->format('Y-m-d')) }}" required>

        <label for="price_per_person">Harga per orang (Rp)</label>
        <input id="price_per_person" type="number" name="price_per_person" min="0" step="1000" value="{{ old('price_per_person', $trip->price_per_person) }}" required>

        <label for="seat_quota">Kuota kursi</label>
        <input id="seat_quota" type="number" name="seat_quota" min="0" value="{{ old('seat_quota', $trip->seat_quota) }}" required>
        <p class="muted">Isi sesuai jumlah kursi bus sebenarnya.</p>

        <label for="meeting_points">Meeting points (satu per baris)</label>
        <textarea id="meeting_points" name="meeting_points" rows="4">{{ old('meeting_points', $trip->meeting_points) }}</textarea>

        <label for="notes">Catatan</label>
        <textarea id="notes" name="notes" rows="2">{{ old('notes', $trip->notes) }}</textarea>

        <div class="row" style="margin-top:18px">
            <button class="btn yellow" type="submit">{{ $trip->exists ? 'Simpan Perubahan' : 'Buat Trip' }}</button>
            <a class="btn ghost" href="{{ $trip->exists ? route('trips.show', $trip) : route('trips.index') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
