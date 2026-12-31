@extends('layouts.app')
@section('title', $report ? 'Ubah Laporan' : 'Buat Laporan')
@section('content')
<span class="eyebrow">Laporan Trip</span>
<h1>{{ $report ? 'Ubah Laporan' : 'Buat Laporan' }}</h1>
<p class="muted">Isi tanggal + nama trip saja. Pengeluaran dan foto struk ditambahkan sesudahnya.</p>
<form method="POST" class="card" style="margin:12px 0"
      action="{{ $report ? route('tour-leader-reports.update', $report) : route('tour-leader-reports.store') }}">
    @csrf
    @if ($report)
        @method('PUT')
    @else
        <input type="hidden" name="_idem" value="{{ old('_idem', \Illuminate\Support\Str::random(32)) }}">
    @endif
    <label for="report_date">Tanggal trip</label>
    <input id="report_date" name="report_date" type="date" required
           value="{{ old('report_date', $report?->report_date->format('Y-m-d') ?? $prefill['report_date'] ?? now()->format('Y-m-d')) }}">
    <label for="trip_name">Trip apa</label>
    <input id="trip_name" name="trip_name" required maxlength="255" list="trip-suggestions"
           value="{{ old('trip_name', $report?->trip_name ?? $prefill['trip_name'] ?? '') }}"
           placeholder="cth. Pangalengan — SDN Suryakencana">
    <datalist id="trip-suggestions">
        @foreach ($tripSuggestions as $suggestion)
        <option value="{{ $suggestion['name'] }}">{{ $suggestion['destination'] }} • {{ $suggestion['departure_date'] }}</option>
        @endforeach
    </datalist>
    <p class="muted">Bebas ketik; saran muncul dari trip yang sudah ada bila cocok.</p>
    <input type="hidden" name="trip_id" id="trip_id" value="{{ old('trip_id', $report?->trip_id) }}">
    <button class="btn" type="submit" style="margin-top:14px;width:100%;padding:15px;font-size:16px">
        {{ $report ? 'Simpan Laporan' : 'Buat Laporan, Lanjut Tambah Pengeluaran' }}
    </button>
    <a class="btn ghost" href="{{ $report ? route('tour-leader-reports.show', $report) : route('tour-leader-reports.index') }}"
       style="margin-top:8px">Batal</a>
</form>
<script>
// Nama trip yang persis sama dengan saran existing ikut
// mengaitkan trip_id; ketikan bebas tetap laporan mandiri.
(function () {
    var suggestions = @json($tripSuggestions);
    var input = document.getElementById('trip_name');
    var hidden = document.getElementById('trip_id');
    if (!input || !hidden) return;
    input.addEventListener('input', function () {
        var match = suggestions.find(function (s) {
            return s.name.toLowerCase() === input.value.trim().toLowerCase();
        });
        hidden.value = match ? match.id : '';
    });
})();
</script>
@endsection
