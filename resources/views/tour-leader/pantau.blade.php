@extends('layouts.app')
@section('title','Pantau Lapangan')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Pantau Lapangan</span>
<h1>Pantau Tour Leader</h1>
<p class="muted">Peta 2D berbagi lokasi langsung, SOS, dan laporan mandiri tour leader.
Owner, Teh Syifa (Admin), dan Zahran (Digital Marketing) sama-sama memantau;
mengelola akun permanen + menangani SOS hanya Owner dan Admin.
Tour leader membuat laporan sendiri tanpa menunggu penugasan.</p>

@include('tour-leader._sos-banner', [
    'activeSos' => $activeSos,
    'mapId' => 'pantau-map',
    'me' => $me,
    'sosResolve' => true,
])

@include('tour-leader._sharelock-map', [
    'statuses' => $statuses,
    'mapId' => 'pantau-map',
    'listId' => 'sharelock-status-list',
])

<div class="card" style="margin:12px 0">
    <strong>Bagikan Lokasi Langsung Saya ({{ $me->name }})</strong>
    @php $myLoc = $locations->firstWhere('user_id', $me->id); @endphp
    @include('tour-leader._sharelock-toggle', [
        'shareId' => 'sharelock-pantau-'.$me->id,
        'startUrl' => route('pantau.location'),
        'stopUrl' => route('pantau.location.stop'),
        'extendUrl' => route('pantau.location.extend'),
        'shareActive' => $myLoc && $myLoc->isSharingActive(),
        'shareAgo' => $myLoc?->recorded_at?->diffForHumans(),
        'shareExpiresAt' => $myLoc?->sharing_until?->toIso8601String(),
        'shareRemainingLabel' => $myLoc?->remainingLabel(),
        'shareSosActive' => $activeSos->contains(fn ($sos) => $sos->user_id === $me->id && $sos->status === 'aktif'),
        'reportOptions' => $reportOptions,
    ])
</div>

<div class="card" style="margin:12px 0">
    <div class="row between" style="gap:10px;flex-wrap:wrap">
        <strong>Laporan Trip Tour Leader</strong>
        <a class="btn ghost small" href="{{ route('tour-leader-reports.index') }}">Semua Laporan + Filter</a>
    </div>
    @forelse ($recentReports as $report)
    <div class="row between" style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25);gap:10px;flex-wrap:wrap">
        <div>
            <strong>{{ $report->trip_name }}</strong>
            <div class="muted">{{ $report->report_date->translatedFormat('d F Y') }}
                • oleh {{ $report->user->name }} • {{ $report->expenses_count }} item</div>
        </div>
        <div style="text-align:right">
            <strong>{{ Rupiah::format((int) $report->total) }}</strong>
            <div><a class="btn ghost small" href="{{ route('tour-leader-reports.show', $report) }}">Detail</a></div>
        </div>
    </div>
    @empty
    <p class="muted">Belum ada laporan mandiri dari tour leader.</p>
    @endforelse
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



@if ($me->canManageField())
<div class="card" style="margin:12px 0">
    <strong>Akun Permanen</strong>
    <p class="muted">Empat akun terkunci persis: <strong>OwnerBarokah</strong> (Owner),
    <strong>Risman</strong>, <strong>Asep</strong>, <strong>Sahrul</strong> (Tour Leader).
    Login username case-insensitive + password, tanpa email.
    Akun lama <em>pakrizal</em>/huruf kecil adalah akun yang sama dan tidak dibuat dobel —
    rapikan username-nya dari sini.</p>
    <p style="background:#FFF3D6;border:1px solid #F0D48A;border-radius:14px;padding:11px 14px">
        ⚠️ <strong>Password awal wajib diganti pemiliknya pada login pertama.</strong>
        Sampaikan password awal langsung ke orangnya, jangan lewat grup.
    </p>
    @foreach ($permanentAccounts as $account)
    <div style="padding:12px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <div class="row between" style="gap:10px;flex-wrap:wrap">
            <div>
                <strong>{{ $account['name'] }}</strong>
                <span class="muted">• username {{ $account['username'] }} •
                {{ $account['role'] === 'owner' ? 'Owner' : 'Tour Leader' }}</span>
                @if ($account['user'] && $account['needs_rename'])
                <div class="muted">Akun lama sudah ada sebagai {{ $account['user']->username }}.</div>
                @endif
            </div>
            @if ($account['user'])
                <span class="badge lunas">Akun sudah ada</span>
            @else
                <span class="badge belum">Belum dibuat</span>
            @endif
        </div>
        @if (! $account['user'])
        <form method="POST" action="{{ route('pantau.accounts.store') }}" style="margin-top:10px">
            @csrf
            <input type="hidden" name="username" value="{{ $account['username'] }}">
            <input type="hidden" name="use_initial_password" value="1">
            <button class="btn" type="submit" style="width:100%;padding:14px">
                Buat Akun {{ $account['username'] }} dengan Password Awal Resmi
            </button>
            <p class="muted">Password awal resmi pemilik berlaku khusus akun ini dan
            wajib diganti pada login pertama.</p>
        </form>
        <details>
            <summary style="cursor:pointer">Atau buat dengan password awal lain (min. 8 karakter)</summary>
            <form method="POST" action="{{ route('pantau.accounts.store') }}">
                @csrf
                <input type="hidden" name="username" value="{{ $account['username'] }}">
                <label for="acc-{{ $account['username'] }}-password">Password awal {{ $account['name'] }}</label>
                <input id="acc-{{ $account['username'] }}-password" name="password" type="password"
                       required autocomplete="new-password">
                <label for="acc-{{ $account['username'] }}-password-confirm">Ulangi password awal</label>
                <input id="acc-{{ $account['username'] }}-password-confirm" name="password_confirmation"
                       type="password" required autocomplete="new-password">
                <button class="btn ghost" type="submit" style="margin-top:10px">Buat Akun {{ $account['username'] }}</button>
            </form>
        </details>
        @else
            @if ($account['needs_rename'])
            <form method="POST" action="{{ route('pantau.accounts.rename', $account['user']) }}"
                  style="margin-top:10px"
                  onsubmit="return confirm('Rapikan username {{ $account['user']->username }} menjadi {{ $account['username'] }}? Sesi dan token akun itu dicabut.')">
                @csrf
                <button class="btn" type="submit" style="width:100%;padding:13px">
                    Rapikan Username jadi {{ $account['username'] }}
                </button>
            </form>
            @endif
            @if ($account['user']->id !== $me->id)
            <details style="margin-top:8px">
                <summary style="cursor:pointer">Reset password awal {{ $account['username'] }}</summary>
                <form method="POST" action="{{ route('pantau.accounts.reset-password', $account['user']) }}"
                      onsubmit="return confirm('Reset password {{ $account['username'] }}? Sesi dan tokennya dicabut.')">
                    @csrf
                    <label for="reset-{{ $account['username'] }}-password">Password awal baru (min. 8 karakter, tidak boleh sama username)</label>
                    <input id="reset-{{ $account['username'] }}-password" name="password" type="password"
                           required minlength="8" autocomplete="new-password">
                    <label for="reset-{{ $account['username'] }}-password-confirm">Ulangi password awal baru</label>
                    <input id="reset-{{ $account['username'] }}-password-confirm" name="password_confirmation"
                           type="password" required minlength="8" autocomplete="new-password">
                    <button class="btn ghost" type="submit" style="margin-top:10px">Reset Password {{ $account['username'] }}</button>
                </form>
            </details>
            @endif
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
            <input id="acc-username" name="username" required maxlength="50" placeholder="cth. Aufa">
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


<details class="card" style="margin:12px 0">
    <summary style="cursor:pointer;font-weight:700">Lanjutan: penugasan lama + biaya lama</summary>
    <p class="muted">Penugasan admin tidak lagi syarat laporan, sharelock, atau SOS.
    Data penugasan lama tetap disimpan di sini bila masih diperlukan.</p>
<div class="card" style="margin:12px 0">
    <strong>Biaya Lama per Trip Penugasan</strong>
    <p class="muted">Data lama sebelum laporan mandiri.</p>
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
                    <span class="muted">{{ $e->expense_date->format('d/m') }} {{ $e->description }} ({{ $e->user->name }})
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


@endif
</details>


<script>
// Polling Pantau adaptif: terlihat 15 detik, SOS aktif
// 5 detik, tersembunyi 120 detik. Peta 2D memperbarui
// pin/daftar tanpa mereset kamera.
(function () {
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
                if (window.SosBanner) window.SosBanner.update(d.sos || []);
                if (window.SharelockMap && window.SharelockMap['pantau-map']) {
                    window.SharelockMap['pantau-map'].update(d.statuses || []);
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
