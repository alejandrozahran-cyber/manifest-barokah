@extends('layouts.app')
@section('title', 'Bank Ide & Hook')
@section('content')

<div class="row between">
    <div>
        <span class="eyebrow">Digital Marketing</span>
        <h1>Bank Ide &amp; Hook</h1>
        <p class="muted">Ide konten, hook yang pernah jalan, audio trending — nggak hilang di chat lagi.</p>
    </div>
    <a class="btn ghost" href="{{ route('marketing.index') }}">← Pusat Konten</a>
</div>

<div class="grid">
    <div class="stat"><div class="label">Ide baru</div><div class="value">{{ $counts['ide'] }}</div></div>
    <div class="stat"><div class="label">Hook baru</div><div class="value">{{ $counts['hook'] }}</div></div>
    <div class="stat"><div class="label">Audio trending</div><div class="value">{{ $counts['audio'] }}</div></div>
</div>

<form method="POST" action="{{ route('marketing.ideas.store') }}" class="card">
    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    <strong>Tambah ke Bank</strong>
    <div class="grid">
        <div>
            <label>Jenis *</label>
            <select name="type">
                @foreach (\App\Models\ContentIdea::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected(old('type', $type ?: 'ide') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label>Kategori</label>
            <select name="category">
                <option value="">— pilih —</option>
                @foreach (\App\Models\ContentIdea::CATEGORIES as $cat)
                    <option value="{{ $cat }}" @selected(old('category') === $cat)>{{ $cat }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <label>Judul *</label>
    <input name="title" required value="{{ old('title') }}" placeholder="Mis. POV: gaji masuk langsung DP open trip">
    <label>Isi ide / teks hook</label>
    <textarea name="description" rows="3" placeholder="Hook: kalimat pembuka 2 detik pertama. Ide: konsep singkatnya.">{{ old('description') }}</textarea>
    <div class="grid">
        <div>
            <label>Nama audio (untuk audio trending)</label>
            <input name="audio_name" value="{{ old('audio_name') }}" placeholder="Mis. Boom Clap – Charli XCX (chorus)">
        </div>
        <div>
            <label>Link referensi / audio</label>
            <input name="source_url" type="url" value="{{ old('source_url') }}" placeholder="https://...">
        </div>
    </div>
    <button class="btn" type="submit" style="margin-top:14px">Simpan ke Bank Ide</button>
</form>

<form method="GET" class="card">
    <div class="row">
        <select name="type" style="width:auto">
            <option value="">Semua jenis</option>
            @foreach (\App\Models\ContentIdea::TYPES as $key => $label)
                <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <select name="category" style="width:auto">
            <option value="">Semua kategori</option>
            @foreach (\App\Models\ContentIdea::CATEGORIES as $cat)
                <option value="{{ $cat }}" @selected($category === $cat)>{{ $cat }}</option>
            @endforeach
        </select>
        <select name="status" style="width:auto">
            <option value="semua" @selected($status === 'semua')>Semua status</option>
            @foreach (\App\Models\ContentIdea::STATUSES as $key => $label)
                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn small" type="submit">Filter</button>
    </div>
</form>

@forelse ($ideas as $idea)
    <div class="card" id="ide-{{ $idea->id }}">
        <div class="row between">
            <div>
                <strong>{{ $idea->title }}</strong>
                <span class="badge scheduled">{{ $idea->typeLabel() }}</span>
                <span class="badge {{ $idea->status === 'baru' ? 'posted' : 'draft' }}">{{ $idea->statusLabel() }}</span>
                <div class="muted">
                    {{ $idea->category ?: 'Tanpa kategori' }}
                    @if ($idea->audio_name) • 🎵 {{ $idea->audio_name }} @endif
                    @if ($idea->source_url) • <a href="{{ $idea->source_url }}" target="_blank" rel="noopener">referensi</a> @endif
                </div>
            </div>
        </div>
        @if ($idea->description)
            <pre class="report">{{ $idea->description }}</pre>
        @endif
        <div class="row" style="margin-top:10px">
            <form method="POST" action="{{ route('marketing.ideas.convert', $idea) }}" class="row"
                  data-confirm="Jadikan ide ini konten kalender?">
                @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                <select name="platform" style="width:auto">
                    @foreach (\App\Models\ContentItem::PLATFORMS as $p)
                        <option value="{{ $p }}">{{ $p }}</option>
                    @endforeach
                </select>
                <input type="datetime-local" name="scheduled_at" style="width:auto" title="Jadwal posting (opsional)">
                <button class="btn small yellow" type="submit">Jadikan Konten →</button>
            </form>
            <details>
                <summary>Edit</summary>
                <form method="POST" action="{{ route('marketing.ideas.update', $idea) }}" style="margin-top:10px">
                    @csrf @method('PUT')
                    <input type="hidden" name="type" value="{{ $idea->type }}">
                    <label>Judul</label>
                    <input name="title" required value="{{ $idea->title }}">
                    <label>Kategori</label>
                    <input name="category" value="{{ $idea->category }}">
                    <label>Isi ide / teks hook</label>
                    <textarea name="description" rows="3">{{ $idea->description }}</textarea>
                    <label>Nama audio</label>
                    <input name="audio_name" value="{{ $idea->audio_name }}">
                    <label>Link referensi</label>
                    <input name="source_url" type="url" value="{{ $idea->source_url }}">
                    <label>Status</label>
                    <select name="status">
                        @foreach (\App\Models\ContentIdea::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected($idea->status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn small" type="submit" style="margin-top:10px">Simpan</button>
                </form>
            </details>
            <form method="POST" action="{{ route('marketing.ideas.destroy', $idea) }}"
                  data-confirm="Hapus ide ini dari bank ide?">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Hapus</button>
            </form>
        </div>
    </div>
@empty
    <div class="card empty">
        <div class="empty-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9.5 18h5M10.5 21h3"/><path d="M12 3a6 6 0 0 1 3.5 10.9c-.7.5-1 1.2-1 2.1h-5c0-.9-.3-1.6-1-2.1A6 6 0 0 1 12 3Z"/></svg></div>
        <strong>Bank ide masih kosong untuk filter ini</strong>
        <p class="muted">Simpan ide, hook, dan audio trending di form atas biar siap dipakai kapan pun.</p>
    </div>
@endforelse
@endsection
