@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Sharelock live, SOS, dan laporan biaya semua trip. Halaman ini untuk Pak Rizal dan Teh Syifa, data lokasi diperbarui otomatis.</p>

@if ($activeSos->isNotEmpty())
<div class="card" style="margin:12px 0;border:2px solid #e11d48" id="sos-banner">
    <strong style="color:#e11d48">🆘 SOS AKTIF ({{ $activeSos->count() }})</strong>
    @foreach ($activeSos as $sos)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(225,29,72,.35)">
        <div>
            <strong>{{ $sos->user->name }}</strong> • {{ $sos->trip?->name ?? 'Tanpa trip' }}
            <span class="badge belum">{{ $sos->status === 'aktif' ? 'Belum ditangani' : 'Sedang ditangani' }}</span>
            @if ($sos->message)<div>{{ $sos->message }}</div>@endif
            <div class="muted">{{ $sos->created_at->diffForHumans() }}
                @if ($sos->mapsUrl()) • <a href="{{ $sos->mapsUrl() }}" target="_blank" rel="noopener">Lihat lokasi di peta</a>@endif
            </div>
        </div>
        <div class="row">
            @if ($sos->status === 'aktif')
            <form method="POST" action="{{ route('pantau.sos.ack', $sos) }}">@csrf
                <button class="btn small" type="submit">Tangani</button></form>
            @endif
            <form method="POST" action="{{ route('pantau.sos.resolve', $sos) }}"
                  onsubmit="return confirm('SOS ini sudah selesai?')">@csrf
                <button class="btn ghost small" type="submit">Selesai</button></form>
        </div>
    </div>
    @endforeach
</div>
@endif

<div class="card" style="margin:12px 0">
    <strong>Sharelock Live Tour Leader</strong>
    <div id="live-locations">
    @forelse ($locations as $loc)
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div>
                    <strong>{{ $loc->user->name }}</strong> • {{ $loc->trip?->name }}
                    @if ($loc->isStale())<span class="badge belum">Basi, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                    @else<span class="badge lunas">Live, {{ $loc->recorded_at?->diffForHumans() }}</span>@endif
                </div>
                <a class="btn ghost small" href="{{ $loc->mapsUrl() }}" target="_blank" rel="noopener">Buka Peta</a>
            </div>
            <iframe title="Peta {{ $loc->user->name }}" loading="lazy"
                src="https://www.google.com/maps?q={{ $loc->latitude }},{{ $loc->longitude }}&z=15&output=embed"
                style="width:100%;height:280px;border:0;border-radius:14px;margin-top:8px"></iframe>
        </div>
    @empty
        <p class="muted">Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.</p>
    @endforelse
    </div>
</div>

<div class="card" style="margin:12px 0">
    <strong>Laporan Biaya per Trip</strong>
    @forelse ($trips as $trip)
        @php $cats = $byCategory[$trip->id] ?? []; @endphp
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div><strong>{{ $trip->name }}</strong>
                    <span class="muted">• {{ $trip->departure_date->translatedFormat('d F Y') }}
                    • Tour leader: {{ $trip->tourLeaders->pluck('name')->join(', ') ?: 'belum ditugaskan' }}</span></div>
                <strong>{{ Rupiah::format($trip->expenses->sum('amount')) }}</strong>
            </div>
            @foreach ($cats as $cat => $sum)
                <div class="row between" style="padding:4px 0 4px 14px">
                    <span class="muted">{{ $cat }}</span><span>{{ Rupiah::format($sum) }}</span>
                </div>
            @endforeach
            @foreach ($trip->expenses as $e)
                <div class="row between" style="padding:4px 0 4px 14px">
                    <span class="muted">{{ $e->expense_date->format('d/m') }} {{ $e->category }} — {{ $e->description }} ({{ $e->user->name }})
                        @if ($e->receiptUrl()) • <a href="{{ $e->receiptUrl() }}" target="_blank" rel="noopener">foto struk</a>
                        @else • <span class="badge belum">tanpa struk</span>@endif
                    </span>
                    <span>{{ Rupiah::format($e->amount) }}</span>
                </div>
            @endforeach
            @foreach ($trip->tourLeaders as $leader)
                <form method="POST" action="{{ route('pantau.unassign', [$trip, $leader]) }}" style="display:inline"
                      onsubmit="return confirm('Lepas penugasan {{ $leader->name }} dari trip ini?')">
                    @csrf @method('DELETE')
                    <button class="btn ghost small" type="submit">Lepas {{ $leader->name }}</button>
                </form>
            @endforeach
        </div>
    @empty
        <p class="muted">Belum ada trip.</p>
    @endforelse
</div>

<div class="card" style="margin:12px 0">
    <strong>Tugaskan Tour Leader ke Trip</strong>
    <form method="POST" action="{{ route('pantau.assign') }}">
        @csrf
        <label for="assign-user">Tour leader</label>
        <select id="assign-user" name="user_id" required>
            @forelse ($tourLeaders as $leader)
                <option value="{{ $leader->id }}">{{ $leader->name }} ({{ $leader->username }})</option>
            @empty
                <option value="">Belum ada akun tour leader, buat dulu di bawah</option>
            @endforelse
        </select>
        <label for="assign-trip">Trip</label>
        <select id="assign-trip" name="trip_id" required>
            @foreach ($allTrips as $trip)
                <option value="{{ $trip->id }}">{{ $trip->name }} — {{ $trip->departure_date->translatedFormat('d F Y') }}</option>
            @endforeach
        </select>
        <button class="btn" type="submit" style="margin-top:10px">Tugaskan</button>
    </form>
</div>

<div class="card" style="margin:12px 0">
    <strong>Buat Akun Tour Leader / Owner</strong>
    <p class="muted">Password kamu tentukan sendiri di sini, lalu sampaikan langsung ke orangnya. Tidak ada password bawaan.</p>
    <form method="POST" action="{{ route('pantau.accounts.store') }}">
        @csrf
        <label for="acc-name">Nama</label>
        <input id="acc-name" name="name" required maxlength="255" placeholder="cth. Kang Asep">
        <label for="acc-username">Username login</label>
        <input id="acc-username" name="username" required maxlength="50" placeholder="cth. kangasep">
        <label for="acc-role">Role</label>
        <select id="acc-role" name="role" required>
            <option value="tour_leader">Tour Leader</option>
            <option value="owner">Owner (Pak Rizal, pantau semua)</option>
        </select>
        <label for="acc-password">Password (min. 8 karakter)</label>
        <input id="acc-password" name="password" type="password" required minlength="8" autocomplete="new-password">
        <label for="acc-password-confirm">Ulangi password</label>
        <input id="acc-password-confirm" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
        <button class="btn" type="submit" style="margin-top:10px">Buat Akun</button>
    </form>
</div>

<script>
// Perbarui daftar lokasi + banner SOS tiap 30 detik tanpa reload.
setInterval(function () {
    fetch(@json(route('pantau.data')), {headers: {'Accept': 'application/json'}})
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.sos.length && !document.getElementById('sos-banner')) location.reload();
        }).catch(function () {});
}, 30000);
</script>
@endsection
