@extends('layouts.app')
@section('title', 'Token API')
@section('content')
<span class="eyebrow">Admin</span>
<h1>Token API</h1>
<p class="muted">Token login aplikasi Flutter milik akunmu. Cabut token perangkat yang hilang/tidak dipakai —
perangkat itu harus login ulang. Token asli tidak pernah ditampilkan lagi di sini.</p>

<div class="card">
    @forelse ($tokens as $token)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $token->name }}</strong>
                @if ($token->expires_at && $token->expires_at->isPast())
                    <span class="badge refund">Kedaluwarsa</span>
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
                  data-confirm="Cabut token {{ $token->name }}? Perangkat itu harus login ulang.">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Cabut Token</button>
            </form>
        </div>
    @empty
        <p class="muted">Belum ada token API. Login dari aplikasi Flutter untuk membuat token.</p>
    @endforelse

    @if ($tokens->isNotEmpty())
    <form method="POST" action="{{ route('api-tokens.revokeAll') }}" style="margin-top:16px"
          data-confirm="Cabut SEMUA token API akunmu? Semua perangkat harus login ulang.">
        @csrf
        <button class="btn danger small" type="submit">Cabut Semua Token</button>
    </form>
    @endif
</div>

<script>
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        if (!confirm(form.dataset.confirm)) e.preventDefault();
    });
});
</script>
@endsection
