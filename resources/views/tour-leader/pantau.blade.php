@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Sharelock live, SOS, dan laporan biaya semua trip. Pak Rizal (Owner), Teh Syifa (Operasional), dan Zahran (Marketing) sama-sama bisa melihat posisi tour leader di halaman ini; lokasi diperbarui otomatis tanpa reload. Mengelola lapangan (tugaskan, tanggapi SOS, akun permanen) hanya Pak Rizal dan Teh Syifa. Semua akun yang login juga bisa melihat peta dan status sharelock semua orang di halaman Status Sharelock.</p>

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
        @if ($me->canManageField())
        <div class="row">
            @if ($sos->status === 'aktif')
            <form method="POST" action="{{ route('pantau.sos.ack', $sos) }}">@csrf
                <button class="btn small" type="submit">Tangani</button></form>
            @endif
            <form method="POST" action="{{ route('pantau.sos.resolve', $sos) }}"
                  onsubmit="return confirm('SOS ini sudah selesai?')">@csrf
                <button class="btn ghost small" type="submit">Selesai</button></form>
        </div>
        @endif
    </div>
    @endforeach
</div>
@endif

<div class="card" style="margin:12px 0">
    <strong>Siapa yang Sharelock?</strong>
    <p class="muted">Hijau nyala, kuning basi, abu mati. Semua akun Manifest yang login melihat daftar yang sama.</p>
    @include('tour-leader._status-list', ['statuses' => $statuses])
</div>

<div class="card" style="margin:12px 0">
    <strong>Peta Sharelock Tour Leader</strong>
    <p class="muted" style="margin:4px 0 0">Posisi tour leader yang sharelock-nya nyala, terlihat oleh Pak Rizal (Owner), Teh Syifa (Operasional), dan Zahran (Marketing).</p>
    <div id="monitor-locations" class="row" style="gap:8px;flex-wrap:wrap;margin-top:8px">
        @forelse ($monitorLocations as $mon)
            <span class="badge {{ $mon->isStale() ? 'belum' : 'lunas' }}">📍 {{ $mon->user->name }} ({{ $mon->user->roleLabel() }}) {{ $mon->isStale() ? 'basi' : 'live' }}, {{ $mon->recorded_at?->diffForHumans() }}</span>
        @empty
            <span class="muted">Pemantau belum berbagi posisi; aktifkan Sharelock Saya di bawah supaya posisi pemantau ikut tampil.</span>
        @endforelse
    </div>
    <div id="live-locations">
    @forelse ($leaderLocations as $loc)
        <div style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
            <div class="row between">
                <div>
                    <strong>{{ $loc->user->name }}</strong> • {{ $loc->trip?->name }}
                    @if ($loc->isStale())<span class="badge belum">Basi, terakhir {{ $loc->recorded_at?->diffForHumans() }}</span>
                    @else<span class="badge lunas">Live, {{ $loc->recorded_at?->diffForHumans() }}</span>@endif
                    @if ($loc->sharingUntilLabel())<span class="muted">sharelock {{ $loc->sharingUntilLabel() }}</span>@endif
                </div>
                <a class="btn ghost small" href="{{ $loc->mapsUrl() }}" target="_blank" rel="noopener">Buka Peta</a>
            </div>
            @php $monitor = $monitorLocations->firstWhere('user_id', $me->id) ?? $monitorLocations->first(); @endphp
            @if ($monitor)
                <div class="muted" style="margin-top:6px">📍 {{ $monitor->user->name }} ({{ $monitor->user->roleLabel() }}) → 🏁 {{ $loc->user->name }} (Tour Leader)</div>
                <iframe title="Peta {{ $monitor->user->name }} ke {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?saddr={{ $monitor->latitude }},{{ $monitor->longitude }}&daddr={{ $loc->latitude }},{{ $loc->longitude }}&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @else
                <div class="muted" style="margin-top:6px">Belum ada pemantau yang berbagi posisi, peta menampilkan tour leader saja.</div>
                <iframe title="Peta {{ $loc->user->name }}" loading="lazy"
                    src="https://www.google.com/maps?q={{ $loc->latitude }},{{ $loc->longitude }}&z=15&output=embed"
                    style="width:100%;height:320px;border:0;border-radius:14px;margin-top:8px"></iframe>
            @endif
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
// Perbarui posisi tour leader + pemantau tiap 15 detik tanpa
// reload, supaya Pak Rizal dan Teh Syifa melihat TL bergerak.
// Render ulang hanya bila posisi/status benar-benar berubah,
// agar iframe peta tidak berkedip. Semua teks lewat textContent.
(function () {
    var meId = @json($me->id);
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
            return [l.user_id, l.lat, l.lng, l.stale];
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
                    + (m.stale ? 'basi' : 'live') + ', ' + (m.ago || ''));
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
        var mine = monitors.filter(function (m) { return m.user_id === meId; })[0]
            || monitors[0] || null;
        leaders.forEach(function (loc) {
            var wrap = el('div', null, 'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            var head = el('div', null, null); head.className = 'row between';
            var title = el('div');
            title.appendChild(el('strong', loc.name));
            title.appendChild(document.createTextNode(' • ' + (loc.trip || '')));
            var badge = el('span', (loc.stale ? 'Basi, terakhir ' : 'Live, ') + (loc.ago || '')
                + (loc.sharing_until_label ? ' • sharelock ' + loc.sharing_until_label : ''));
            badge.className = 'badge ' + (loc.stale ? 'belum' : 'lunas');
            title.appendChild(document.createTextNode(' '));
            title.appendChild(badge);
            head.appendChild(title);
            if (loc.maps) {
                var link = el('a', 'Buka Peta'); link.className = 'btn ghost small';
                link.href = loc.maps; link.target = '_blank'; link.rel = 'noopener';
                head.appendChild(link);
            }
            wrap.appendChild(head);
            var note = el('div', mine
                ? '📍 ' + mine.name + ' (' + mine.role + ') → 🏁 ' + loc.name + ' (Tour Leader)'
                : 'Belum ada pemantau yang berbagi posisi, peta menampilkan tour leader saja.');
            note.className = 'muted'; note.setAttribute('style', 'margin-top:6px');
            wrap.appendChild(note);
            var frame = document.createElement('iframe');
            frame.title = 'Peta ' + loc.name;
            frame.loading = 'lazy';
            frame.setAttribute('style', 'width:100%;height:320px;border:0;border-radius:14px;margin-top:8px');
            frame.src = mine
                ? 'https://www.google.com/maps?saddr=' + mine.lat + ',' + mine.lng
                    + '&daddr=' + loc.lat + ',' + loc.lng + '&output=embed'
                : 'https://www.google.com/maps?q=' + loc.lat + ',' + loc.lng + '&z=15&output=embed';
            wrap.appendChild(frame);
            box.appendChild(wrap);
        });
    }
    function renderStatuses(rows) {
        var box = document.getElementById('sharelock-status-list');
        if (!box) return;
        box.replaceChildren();
        rows.forEach(function (row) {
            var wrap = el('div', null, 'padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)');
            wrap.className = 'row between';
            var left = el('div');
            left.appendChild(el('span', null, 'display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:8px;background:'
                + (row.sos ? '#e11d48' : (row.state === 'nyala' ? '#16a34a' : (row.state === 'basi' ? '#f59e0b' : '#9ca3af')))));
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
            badge.className = 'badge' + (row.state === 'nyala' ? ' lunas' : (row.state === 'basi' ? ' belum' : ''));
            right.appendChild(badge);
            if (row.ago) {
                var ago = el('div', 'terakhir update ' + row.ago);
                ago.className = 'muted';
                right.appendChild(ago);
            }
            wrap.appendChild(left);
            wrap.appendChild(right);
            box.appendChild(wrap);
        });
    }
    function poll() {
        fetch(@json(route('pantau.data')), {headers: {'Accept': 'application/json'}})
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.sos.length && !document.getElementById('sos-banner')) { location.reload(); return; }
                render(d);
                renderStatuses(d.statuses || []);
            }).catch(function () {});
    }
    setInterval(poll, 15000);
})();
</script>
@endsection
