@extends('layouts.app')
@section('title','Memori Elena Travel ✈️')
@section('content')
<span class="eyebrow">Operasional</span>
<div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
<img src="{{ asset('images/elena-travel.svg') }}" alt="Elena Travel ✈️" width="72" height="72" loading="lazy" decoding="async" style="width:72px;height:72px;border-radius:50%;object-fit:cover;border:3px solid #fff;box-shadow:0 8px 20px rgba(0,110,180,.25)">
<h1 style="margin:0">Memori Elena Travel ✈️</h1>
</div>
<p class="muted">Elena Travel ✈️ mengingat preferensi paket, destinasi favorit, gaya penawaran Barokah, koreksi kamu, dan riwayat paket yang deal. Memori aktif dipakai saat menyusun paket. <strong>Jangan simpan data peserta, nomor WA, pembayaran, password, atau API key di sini</strong> — sistem menolaknya.</p>
<p class="row"><a class="btn ghost" href="{{ route('packages.index') }}">← Buat Paket</a></p>

<div class="card">
<h2>Tambah Memori</h2>
<form method="post" action="{{ route('ai-memories.store') }}">
@csrf
<div class="row">
<select name="category" required>
<option value="preference">Preferensi paket</option>
<option value="destination">Destinasi favorit</option>
<option value="style">Gaya penawaran Barokah</option>
<option value="correction">Koreksi user</option>
<option value="deal_history">Riwayat paket deal</option>
</select>
<select name="scope" required>
<option value="organization">Organisasi (semua operasional)</option>
<option value="user">Saya saja</option>
</select>
</div>
<p><textarea name="content" required maxlength="1000" rows="3" style="width:100%" placeholder="Contoh: Rombongan sekolah selalu minta bus seat 2-2 dan makan 3x sehari."></textarea></p>
<button class="btn" type="submit">Simpan Memori</button>
</form>
</div>

<div class="card">
@forelse($memories as $m)
<div class="list-row"><div class="row between"><div>
<strong>{{ $m->categoryLabel() }}</strong>
<span class="badge draft">{{ $m->scope === 'organization' ? 'organisasi' : 'saya' }}</span>
@if($m->is_active)<span class="badge lunas">aktif</span>@else<span class="badge belum">nonaktif</span>@endif
<span class="muted">sumber: {{ $m->source }}</span>
<div>{{ $m->content }}</div>
</div><div class="row">
<form method="post" action="{{ route('ai-memories.toggle',$m) }}">@csrf<button class="btn ghost small" type="submit">{{ $m->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
<form method="post" action="{{ route('ai-memories.destroy',$m) }}" onsubmit="return confirm('Hapus memori ini?')">@csrf @method('DELETE')<button class="btn ghost small" type="submit">Hapus</button></form>
</div></div></div>
@empty<div class="empty" style="padding:34px 20px"><strong>Belum ada memori</strong><p class="muted">Tambah memori pertama, atau biarkan Elena Travel ✈️ belajar dari chat dan paket yang deal.</p></div>@endforelse
</div>
@endsection
