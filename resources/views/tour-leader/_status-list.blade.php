{{-- Daftar status sharelock semua orang: hijau nyala,
     kuning basi/GPS tidak akurat, abu mati, SOS merah
     menonjol. Pendamping peta 2D; JS peta merender ulang
     daftar ini tiap polling dan baris yang berpin bisa
     diklik untuk terbang ke pinnya. Param: $statuses,
     $listId (default sharelock-status-list). --}}
<div id="{{ $listId ?? 'sharelock-status-list' }}">
@forelse ($statuses as $row)
    <div class="row between" data-user-id="{{ $row['user']->id }}"
         style="padding:10px 0;border-bottom:1px solid rgba(128,128,128,.25)">
        <div>
            <span aria-hidden="true" style="display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:8px;background:{{ $row['sos'] ? '#e11d48' : ($row['state'] === 'nyala' ? '#16a34a' : ($row['state'] === 'basi' ? '#f59e0b' : '#9ca3af')) }}"></span>
            <strong>{{ $row['user']->name }}</strong>
            <span class="muted">• {{ $row['user']->roleLabel() }}@if ($row['state'] !== 'mati') • {{ ($row['client_mode'] ?? null) === 'hemat' ? '🔋 Hemat baterai, diam' : '📍 Berbagi lokasi' }}@endif @if ($row['trip'] && $row['state'] !== 'mati') • {{ $row['trip'] }}@endif @if ($row['state'] !== 'mati' && ($row['accuracy'] ?? null) !== null) • akurasi ±{{ (int) round($row['accuracy']) }} m @endif</span>
            @if ($row['sos'])<span class="badge belum">🆘 SOS</span>@endif
        </div>
        <div style="text-align:right">
            @if ($row['state'] === 'nyala')
                <span class="badge lunas">Sharelock nyala</span>
            @elseif (($row['inaccurate'] ?? false) && $row['state'] !== 'mati')
                <span class="badge belum">GPS tidak akurat ±{{ (int) round($row['accuracy'] ?? 0) }} m</span>
            @elseif ($row['state'] === 'basi')
                <span class="badge belum">Basi</span>
            @else
                <span class="badge">Sharelock mati</span>
            @endif
            @if ($row['recorded_at'])
                <div class="muted">{{ ($row['location_source'] ?? null) === 'server_received' ? 'Terakhir diterima server (usia GPS tidak diketahui)' : 'Lokasi GPS' }} {{ $row['recorded_at']->diffForHumans() }}</div>
            @endif
        </div>
    </div>
@empty
    <p class="muted">Belum ada akun lapangan/kantor.</p>
@endforelse
</div>
