@extends('layouts.app')
@section('title', 'Sesi Perangkat')
@section('content')
<span class="eyebrow">Admin</span>
<h1>Sesi Perangkat</h1>
<p class="muted">Sesi login aplikasi di perangkat milik akunmu. Cabut sesi perangkat yang hilang/tidak dipakai —
perangkat itu harus login ulang. Data sesi tidak pernah ditampilkan lagi di sini.</p>

<div class="card">
    @forelse ($tokens as $token)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $token->name }}</strong>
                @if ($token->isExpired())
                    <span class="badge refund">Kedaluwarsa</span>
                @elseif (! $token->isActive())
                    <span class="badge refund">Nonaktif</span>
                @else
                    <span class="badge lunas">Aktif</span>
                @endif
                <div class="muted">
                    Dibuat {{ $token->created_at->translatedFormat('d F Y, H:i') }}
                    • Terakhir dipakai {{ $token->last_used_at ? $token->last_used_at->translatedFormat('d F Y, H:i') : 'belum pernah' }}
                    • Berlaku sampai {{ $token->expires_at ? $token->expires_at->translatedFormat('d F Y') : '-' }}
                </div>
            </div>
            <form method="POST" action="{{ route('api-tokens.destroy', $token->id) }}"
                  data-confirm="Cabut sesi {{ $token->name }}? Perangkat itu harus login ulang.">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Cabut Sesi</button>
            </form>
        </div>
    @empty
        <p class="muted">Belum ada sesi perangkat. Login dari aplikasi untuk membuat sesi.</p>
    @endforelse

    @if ($tokens->isNotEmpty())
    <form method="POST" action="{{ route('api-tokens.revokeAll') }}" style="margin-top:16px"
          data-confirm="Cabut SEMUA sesi perangkat akunmu? Semua perangkat harus login ulang.">
        @csrf
        <button class="btn danger small" type="submit">Cabut Semua Sesi</button>
    </form>
    @endif
</div>

@endsection
