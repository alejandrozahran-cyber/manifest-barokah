@extends('layouts.app')
@section('title', $item->exists ? 'Edit Konten' : 'Konten Baru')
@section('content')

<h1>{{ $item->exists ? 'Edit Konten' : 'Konten Baru' }}</h1>
<p class="muted">Ide, script, caption, jadwal, dan performa insight dalam satu tempat.</p>

@php
    // Prefill dari Strategi Mingguan (?title=&idea=) — hanya form buat
    // baru, tidak pernah menimpa konten yang sedang diedit.
    $prefillTitle = ! $item->exists && is_string(request('title')) ? mb_substr(trim(request('title')), 0, 200) : null;
    $prefillIdea = ! $item->exists && is_string(request('idea')) ? mb_substr(trim(request('idea')), 0, 2000) : null;
@endphp
<form method="POST" action="{{ $item->exists ? route('marketing.contents.update', $item) : route('marketing.contents.store') }}" class="card">
    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    @if ($item->exists) @method('PUT') @endif

    <label>Judul konten *</label>
    <input name="title" required value="{{ old('title', $item->title ?: $prefillTitle) }}" placeholder="Mis. Kerja Terus biar bisa jalan-jalan">

    <div class="grid">
        <div>
            <label>Platform *</label>
            <select name="platform">
                @foreach (\App\Models\ContentItem::PLATFORMS as $p)
                    <option value="{{ $p }}" @selected(old('platform', $item->platform) === $p)>{{ $p }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>Format</label>
            <select name="format">
                <option value="">— pilih —</option>
                @foreach (\App\Models\ContentItem::FORMATS as $f)
                    <option value="{{ $f }}" @selected(old('format', $item->format) === $f)>{{ $f }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>Status *</label>
            <select name="status">
                @foreach (\App\Models\ContentItem::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected(old('status', $item->status) === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="muted" style="margin:6px 0 0">Draft = belum masuk KPI (walau ada tanggalnya). Terjadwal = masuk rencana KPI. Terposting = dihitung KPI terposting.</p>
        </div>
    </div>

    <div class="grid">
        <div>
            <label>Jadwal posting</label>
            <input type="datetime-local" name="scheduled_at"
                   value="{{ old('scheduled_at', $item->scheduled_at?->format('Y-m-d\TH:i')) }}">
        </div>
        <div>
            <label>Tanggal terposting</label>
            <input type="datetime-local" name="posted_at"
                   value="{{ old('posted_at', $item->posted_at?->format('Y-m-d\TH:i')) }}">
            <p class="muted">Kosongkan bila status Terposting = terisi waktu sekarang.</p>
        </div>
    </div>

    <label>Link postingan</label>
    <input name="post_url" type="url" value="{{ old('post_url', $item->post_url) }}" placeholder="https://www.instagram.com/p/...">

    <label>Ide / konsep</label>
    <textarea name="idea" rows="3">{{ old('idea', $item->idea ?: $prefillIdea) }}</textarea>

    <label>Script</label>
    <textarea name="script" rows="6">{{ old('script', $item->script) }}</textarea>

    <label>Caption (siap copas)</label>
    <textarea name="caption" rows="8">{{ old('caption', $item->caption) }}</textarea>

    <h2>Performa Insight (isi manual setelah terposting)</h2>
    <div class="grid">
        <div><label>Views</label><input type="number" min="0" name="views" value="{{ old('views', $item->views ?? 0) }}"></div>
        <div><label>Like</label><input type="number" min="0" name="likes" value="{{ old('likes', $item->likes ?? 0) }}"></div>
        <div><label>Komentar</label><input type="number" min="0" name="comments" value="{{ old('comments', $item->comments ?? 0) }}"></div>
        <div><label>Dibagikan</label><input type="number" min="0" name="shares" value="{{ old('shares', $item->shares ?? 0) }}"></div>
        <div><label>Disimpan</label><input type="number" min="0" name="saves" value="{{ old('saves', $item->saves ?? 0) }}"></div>
        <div><label>Follower baru dari konten ini</label><input type="number" min="0" name="new_followers" value="{{ old('new_followers', $item->new_followers ?? 0) }}"></div>
    </div>

    <label>Catatan</label>
    <textarea name="notes" rows="2">{{ old('notes', $item->notes) }}</textarea>

    <div class="row" style="margin-top:16px">
        <button class="btn" type="submit">{{ $item->exists ? 'Simpan Perubahan' : 'Tambah ke Kalender' }}</button>
        <a class="btn ghost" href="{{ route('marketing.index') }}">Batal</a>
    </div>
</form>

@if ($item->exists)
<form method="POST" action="{{ route('marketing.contents.destroy', $item) }}"
      data-confirm="Hapus konten ini dari kalender?">
    @csrf @method('DELETE')
    <button class="btn danger small" type="submit">Hapus Konten</button>
</form>
@endif
@endsection
