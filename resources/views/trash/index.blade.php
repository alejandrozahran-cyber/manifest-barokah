@extends('layouts.app')
@section('title', 'Sampah')
@section('content')
<span class="eyebrow">Admin</span>
<h1>Sampah</h1>
<p class="muted">Trip dan peserta yang dihapus masuk sini dulu (soft-delete) dan bisa dipulihkan.
Hapus permanen tidak bisa dibatalkan.</p>

<div class="card">
    <h2 style="margin-top:0">Trip Terhapus</h2>
    @forelse ($trips as $trip)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('d F Y') }}
                    • {{ $trip->participants_count }} peserta
                    • Dihapus {{ $trip->deleted_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
            <div class="row">
                <form method="POST" action="{{ route('trash.trips.restore', $trip->id) }}">
                    @csrf
                    <button class="btn small" type="submit">Pulihkan</button>
                </form>
                <form method="POST" action="{{ route('trash.trips.forceDelete', $trip->id) }}"
                      data-confirm="Hapus PERMANEN trip {{ $trip->name }} beserta seluruh manifestnya? Tidak bisa dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Permanen</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Tidak ada trip di Sampah.</p>
    @endforelse
    {{ $trips->links() }}
</div>

<div class="card">
    <h2 style="margin-top:0">Peserta Terhapus</h2>
    @forelse ($participants as $p)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $p->name }}</strong>
                <div class="muted">{{ $p->pax }} orang • {{ $p->trip?->name ?? 'Trip terhapus' }}
                    • Dihapus {{ $p->deleted_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
            <div class="row">
                <form method="POST" action="{{ route('trash.participants.restore', $p->id) }}">
                    @csrf
                    <button class="btn small" type="submit">Pulihkan</button>
                </form>
                <form method="POST" action="{{ route('trash.participants.forceDelete', $p->id) }}"
                      data-confirm="Hapus PERMANEN peserta {{ $p->name }} beserta riwayat pembayarannya? Tidak bisa dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Permanen</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Tidak ada peserta di Sampah.</p>
    @endforelse
    {{ $participants->links() }}
</div>

<script>
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        if (!confirm(form.dataset.confirm)) e.preventDefault();
    });
});
</script>
@endsection
