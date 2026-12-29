@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Sharelock live, SOS, dan laporan biaya semua trip. Pak Rizal (Owner), Teh Syifa (Admin), dan Zahran (Marketing) sama-sama bisa melihat posisi tour leader di peta satelit 3D halaman ini; lokasi diperbarui otomatis tanpa reload. Mengelola lapangan (tugaskan, tanggapi SOS, akun permanen) hanya Pak Rizal dan Teh Syifa. Semua akun yang login juga bisa melihat peta dan status sharelock semua orang di halaman Status Sharelock.</p>

@include('tour-leader._sos-banner', [
    'activeSos' => $activeSos,
    'mapId' => 'pantau-map',
    'me' => $me,
    'sosResolve' => true,
])

<div class="card" style="margin:12px 0">
    <strong>Siapa yang Sharelock?</strong>
    <p class="muted">Hijau nyala, kuning basi, abu mati. Semua akun Manifest yang login melihat daftar yang sama.</p>
    @include('tour-leader._status-list', ['statuses' => $statuses])
</div>

<div class="card" style="margin:12px 0">
    <strong>Peta Sharelock Tour Leader</strong>
    <p class="muted" style="margin:4px 0 0">Peta satelit 3D posisi semua yang sharelock-nya nyala, terlihat oleh Pak Rizal (Owner), Teh Syifa (Admin), dan Zahran (Marketing). Klik pin atau baris nama di daftar untuk detail akurasi GPS-nya.</p>
    <div id="monitor-locations" class="row" style="gap:8px;flex-wrap:wrap;margin:10px 0">
        @forelse ($monitorLocations as $mon)
            <span class="badge {{ $mon->isStale() || $mon->isInaccurate() ? 'belum' : 'lunas' }}">📍 {{ $mon->user->name }} ({{ $mon->user->roleLabel() }}) {{ $mon->isInaccurate() ? 'GPS tidak akurat ±'.(int) round($mon->accuracy).' m' : ($mon->isStale() ? 'basi' : 'live') }}, {{ $mon->recorded_at?->diffForHumans() }}</span>
        @empty
            <span class="muted">Pemantau belum berbagi posisi; aktifkan Sharelock Saya di bawah supaya posisi pemantau ikut tampil.</span>
        @endforelse
    </div>
    @include('tour-leader._sharelock-map3d', [
        'statuses' => $statuses,
        'mapId' => 'pantau-map',
        'listId' => 'sharelock-status-list',
    ])
    <div id="live-locations" style="margin-top:6px">
    @forelse ($leaderLocations as $loc)
        <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div>
                <strong>{{ $loc->user->name }}</strong> • {{ $loc->trip?->name }}
                @if ($loc->isInaccurate())<span class="badge belum">GPS tidak akurat ±{{ (int) round($loc->accuracy) }} m, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                @elseif ($loc->isStale())<span class="badge belum">Basi, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                @else<span class="badge lunas">Live, {{ $loc->recorded_at?->diffForHumans() }}</span>@endif
                <span class="muted">{{ $loc->client_mode === 'hemat' ? '🔋 Hemat baterai, diam' : '📍 Live akurat' }}</span>
                @if ($loc->accuracy !== null && ! $loc->isInaccurate())<span class="muted">akurasi ±{{ (int) round($loc->accuracy) }} m</span>@endif
                @if ($loc->sharingUntilLabel())<span class="muted">sharelock {{ $loc->sharingUntilLabel() }}</span>@endif
            </div>
            <a class="btn ghost small" href="{{ $loc->mapsUrl() }}" target="_blank" rel="noopener">Buka Peta</a>
        </div>
    @empty
        <p class="muted">Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.</p>
    @endforelse
    </div>
</div>

<div class="card" style="margin:12px 0">
    <strong>Sharelock Saya ({{ $me->name }})</strong>
    @php $myLoc = $monitorLocations->firstWhere('user_id', $me->id); @endphp
    @include('tour-leader._sharelock-toggle', [
        'shareId' => 'sharelock-pantau-'.$me->id,
        'startUrl' => route('pantau.location'),
        'stopUrl' => route('pantau.location.stop'),
        'shareActive' => $myLoc && $myLoc->isSharingActive(),
        'shareAgo' => $myLoc?->recorded_at?->diffForHumans(),
        'shareSosActive' => $activeSos->contains(fn ($sos) => $sos->user_id === $me->id && $sos->status === 'aktif'),
    ])
</div>

<div class="card" style="margin:12px 0">
    <strong>Profil Tour Leader</strong>
    @forelse ($tourLeaders as $leader)
    <div style="padding:12px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <div class="row" style="gap:14px;align-items:flex-start">
            @if ($leader->profilePhotoUrl())
                <img src="{{ $leader->profilePhotoUrl() }}" alt="Foto {{ $leader->name }}"
                     style="width:72px;height:72px;border-radius:50%;object-fit:cover">
            @else
                <span aria-hidden="true" style="width:72px;height:72px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;background:#00AAFF;color:#fff;font-size:28px;font-weight:700">{{ mb_strtoupper(mb_substr($leader->name, 0, 1)) }}</span>
            @endif
            <div style="flex:1;min-width:200px">
                <strong style="font-size:18px">{{ $leader->name }}</strong>
                <span class="muted">• {{ $leader->username }}</span>
                <div>
                    @if ($leader->whatsapp)
                        WA: <a href="{{ $leader->whatsappUrl() }}" target="_blank" rel="noopener">{{ $leader->whatsapp }}</a>
                    @else <span class="muted">WA belum diisi</span> @endif
                </div>
                @if ($leader->experience)
                    <div class="muted">Pengalaman: {{ $leader->experience }}</div>
                @else
                    <div class="muted">Pengalaman belum diisi</div>
                @endif
            </div>
        </div>
        @if ($me->canManageField())
        <details style="margin-top:8px">
            <summary style="cursor:pointer">Ubah profil {{ $leader->name }}</summary>
            @include('tour-leader._profile-form', [
                'profileUser' => $leader,
                'action' => route('pantau.profile.update', $leader),
            ])
        </details>
        @endif
    </div>
    @empty
        <p class="muted">Belum ada akun tour leader, buat akun permanennya di bawah.</p>
    @endforelse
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
            @if ($me->canManageField())
            @foreach ($trip->tourLeaders as $leader)
                <form method="POST" action="{{ route('pantau.unassign', [$trip, $leader]) }}" style="display:inline"
                      onsubmit="return confirm('Lepas penugasan {{ $leader->name }} dari trip ini?')">
                    @csrf @method('DELETE')
                    <button class="btn ghost small" type="submit">Lepas {{ $leader->name }}</button>
                </form>
            @endforeach
            @endif
        </div>
    @empty
        <p class="muted">Belum ada trip.</p>
    @endforelse
</div>

@if ($me->canManageField())
<div class="card" style="margin:12px 0">
    <strong>Tugaskan Tour Leader ke Trip</strong>
    <form method="POST" action="{{ route('pantau.assign') }}">
        @csrf
        <label for="assign-user">Tour leader</label>
        <select id="assign-user" name="user_id" required>
            @forelse ($tourLeaders as $leader)
                <option value="{{ $leader->id }}">{{ $leader->name }} ({{ $leader->username }})</option>
            @empty
                <option value="">Belum ada akun tour leader, buat akun permanen di bawah</option>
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
    <strong>Akun Permanen</strong>
    <p class="muted">Akun owner + tour leader permanen, login username + password
    tanpa email, sama seperti adminsyifa/adminzahran. Password awal kamu tentukan
    di sini dan sampaikan langsung ke orangnya; dia wajib menggantinya pada
    login pertama. Tidak ada password bawaan dan tidak ada kode undangan lagi.</p>
    @foreach ($permanentAccounts as $account)
    <div style="padding:12px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <div class="row between">
            <div>
                <strong>{{ $account['name'] }}</strong>
                <span class="muted">• username {{ $account['username'] }} •
                {{ $account['role'] === 'owner' ? 'Owner' : 'Tour Leader' }}</span>
            </div>
            @if ($account['user'])
                <span class="badge lunas">Akun sudah ada</span>
            @else
                <span class="badge belum">Belum dibuat</span>
            @endif
        </div>
        @if (! $account['user'])
        <form method="POST" action="{{ route('pantau.accounts.store') }}">
            @csrf
            <input type="hidden" name="username" value="{{ $account['username'] }}">
            <label for="acc-{{ $account['username'] }}-password">Password awal {{ $account['name'] }} (min. 8 karakter)</label>
            <input id="acc-{{ $account['username'] }}-password" name="password" type="password"
                   required minlength="8" autocomplete="new-password">
            <label for="acc-{{ $account['username'] }}-password-confirm">Ulangi password awal</label>
            <input id="acc-{{ $account['username'] }}-password-confirm" name="password_confirmation"
                   type="password" required minlength="8" autocomplete="new-password">
            <button class="btn" type="submit" style="margin-top:10px">Buat Akun {{ $account['username'] }}</button>
        </form>
        @elseif ($account['user']->id !== $me->id)
        <details style="margin-top:8px">
            <summary style="cursor:pointer">Reset password awal {{ $account['username'] }}</summary>
            <form method="POST" action="{{ route('pantau.accounts.reset-password', $account['user']) }}"
                  onsubmit="return confirm('Reset password {{ $account['username'] }}? Sesi dan tokennya dicabut.')">
                @csrf
                <label for="reset-{{ $account['username'] }}-password">Password awal baru (min. 8 karakter)</label>
                <input id="reset-{{ $account['username'] }}-password" name="password" type="password"
                       required minlength="8" autocomplete="new-password">
                <label for="reset-{{ $account['username'] }}-password-confirm">Ulangi password awal baru</label>
                <input id="reset-{{ $account['username'] }}-password-confirm" name="password_confirmation"
                       type="password" required minlength="8" autocomplete="new-password">
                <button class="btn ghost" type="submit" style="margin-top:10px">Reset Password {{ $account['username'] }}</button>
            </form>
        </details>
        @endif
    </div>
    @endforeach
    <details style="margin-top:12px">
        <summary style="cursor:pointer">Buat akun tour leader permanen lain</summary>
        <form method="POST" action="{{ route('pantau.accounts.store') }}">
            @csrf
            <input type="hidden" name="role" value="tour_leader">
            <label for="acc-name">Nama</label>
            <input id="acc-name" name="name" required maxlength="255" placeholder="cth. Aufa">
            <label for="acc-username">Username login</label>
            <input id="acc-username" name="username" required maxlength="50" placeholder="cth. aufa">
            <label for="acc-password">Password awal (min. 8 karakter)</label>
            <input id="acc-password" name="password" type="password" required minlength="8" autocomplete="new-password">
            <label for="acc-password-confirm">Ulangi password awal</label>
            <input id="acc-password-confirm" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
            <button class="btn" type="submit" style="margin-top:10px">Buat Akun Tour Leader</button>
        </form>
    </details>
    @foreach ($tourLeaders as $leader)
        @unless (collect($permanentAccounts)->contains(fn ($a) => $a['user'] && $a['user']->id === $leader->id))
        <details style="margin-top:8px">
            <summary style="cursor:pointer">Reset password awal {{ $leader->username }} ({{ $leader->name }})</summary>
            <form method="POST" action="{{ route('pantau.accounts.reset-password', $leader) }}"
                  onsubmit="return confirm('Reset password {{ $leader->username }}? Sesi dan tokennya dicabut.')">
                @csrf
                <label for="reset-{{ $leader->id }}-password">Password awal baru (min. 8 karakter)</label>
                <input id="reset-{{ $leader->id }}-password" name="password" type="password"
                       required minlength="8" autocomplete="new-password">
                <label for="reset-{{ $leader->id }}-password-confirm">Ulangi password awal baru</label>
                <input id="reset-{{ $leader->id }}-password-confirm" name="password_confirmation"
                       type="password" required minlength="8" autocomplete="new-password">
                <button class="btn ghost" type="submit" style="margin-top:10px">Reset Password {{ $leader->username }}</button>
            </form>
        </details>
        @endunless
    @endforeach
</div>
@endif

<script>
// Perbarui posisi tour leader + pemantau berkala adaptif tanpa
// reload, supaya Pak Rizal dan Teh Syifa melihat TL bergerak
// di peta satelit 3D bersama (pin + lingkaran akurasi +
// daftar status diurus partial _sharelock-map3d, kamera
// tidak direset). Di sini hanya badge pemantau + daftar
// live tour leader ringkas. Semua teks lewat textContent.
(function () {
    var lastSignature = null;
    function el(tag, text, style) {
        var node = document.createElement(tag);
        if (text) node.textContent = text;
        if (style) node.setAttribute('style', style);
        return node;
    }
    function render(d) {
        var leaders = d.locations.filter(function (l) { return l.is_tour_leader; });
        var monitors = d.locations.filter(function (l) { return l.is_monitor; });
        var signature = JSON.stringify(d.locations.map(function (l) {
            return [l.user_id, l.lat, l.lng, l.stale, l.accuracy, l.inaccurate, l.client_mode];
        }));
        if (signature === lastSignature) return;
        lastSignature = signature;

        var monBox = document.getElementById('monitor-locations');
        if (monBox) {
            monBox.replaceChildren();
            if (!monitors.length) {
                monBox.appendChild(el('span',
                    'Pemantau belum berbagi posisi; aktifkan Sharelock Saya di bawah supaya posisi pemantau ikut tampil.'));
                monBox.firstChild.className = 'muted';
            }
            monitors.forEach(function (m) {
                var chip = el('span', '📍 ' + m.name + ' (' + m.role + ') '
                    + (m.inaccurate
                        ? 'GPS tidak akurat ±' + Math.round(m.accuracy || 0) + ' m'
                        : (m.stale ? 'basi' : 'live'))
                    + ', ' + (m.ago || ''));
                chip.className = 'badge ' + (m.stale ? 'belum' : 'lunas');
                monBox.appendChild(chip);
            });
        }

        var box = document.getElementById('live-locations');
        if (!box) return;
        box.replaceChildren();
        if (!leaders.length) {
            var empty = el('p', 'Belum ada tour leader yang berbagi lokasi. Tour leader mengaktifkannya dari halaman Trip Saya.');
            empty.className = 'muted';
            box.appendChild(empty);
            return;
        }
        leaders.forEach(function (loc) {
            var wrap = el('div', null, 'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            wrap.className = 'row between';
            var title = el('div');
            title.appendChild(el('strong', loc.name));
            title.appendChild(document.createTextNode(' • ' + (loc.trip || '')));
            var badgeText = loc.inaccurate
                ? 'GPS tidak akurat ±' + Math.round(loc.accuracy || 0)
                    + ' m, terakhir ' + (loc.ago || '')
                : (loc.stale ? 'Basi, terakhir ' : 'Live, ') + (loc.ago || '');
            var badge = el('span', badgeText);
            badge.className = 'badge ' + (loc.stale ? 'belum' : 'lunas');
            title.appendChild(document.createTextNode(' '));
            title.appendChild(badge);
            var mode = el('span', loc.client_mode === 'hemat'
                ? ' 🔋 Hemat baterai, diam' : ' 📍 Live akurat');
            mode.className = 'muted';
            title.appendChild(mode);
            if (!loc.inaccurate && typeof loc.accuracy === 'number') {
                var acc = el('span', ' akurasi ±' + Math.round(loc.accuracy) + ' m');
                acc.className = 'muted';
                title.appendChild(acc);
            }
            if (loc.sharing_until_label) {
                var until = el('span', ' sharelock ' + loc.sharing_until_label);
                until.className = 'muted';
                title.appendChild(until);
            }
            wrap.appendChild(title);
            if (loc.maps) {
                var link = el('a', 'Buka Peta'); link.className = 'btn ghost small';
                link.href = loc.maps; link.target = '_blank'; link.rel = 'noopener';
                wrap.appendChild(link);
            }
            box.appendChild(wrap);
        });
    }
    // Polling adaptif hemat baterai: terlihat 15 detik,
    // SOS aktif terlihat 5 detik, tersembunyi 120 detik;
    // terlihat lagi langsung polling.
    var sosAktif = false, pollTimer = null;
    function schedulePoll() {
        if (pollTimer) clearTimeout(pollTimer);
        pollTimer = setTimeout(poll,
            document.hidden ? 120000 : (sosAktif ? 5000 : 15000));
    }
    function poll() {
        fetch(@json(route('pantau.data')), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                sosAktif = (d.sos || []).some(function (sos) {
                    return sos.status === 'aktif';
                });
                render(d);
                if (window.SosBanner) window.SosBanner.update(d.sos || []);
                if (window.SharelockMap3D && window.SharelockMap3D['pantau-map']) {
                    window.SharelockMap3D['pantau-map'].update(d.statuses || []);
                }
            }).catch(function () {})
            .then(schedulePoll);
    }
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) poll();
        else schedulePoll();
    });
    schedulePoll();
})();
</script>
@endsection
