@extends('layouts.app')
@section('title','Buku Panduan')
@section('content')
<span class="eyebrow">Operasional</span>
<h1>Buku Panduan</h1>
<p class="muted">Buat dan ubah isi buku panduan perjalanan. Isinya bisa diganti keseluruhan, ada pratinjau langsung, dan bisa diunduh sebagai DOCX atau PDF.</p>
<p><a class="btn" href="{{ route('guidebooks.create') }}">＋ Buat Buku Panduan</a></p>
<div class="card">
@forelse($guidebooks as $g)
<div class="participant"><div class="row between"><div><strong>{{ $g->title }}</strong>
<div class="muted">{{ $g->field('date_text') }} • diubah {{ $g->updated_at?->format('d M Y H.i') }}</div></div>
<div class="row">
<a class="btn ghost small" href="{{ route('guidebooks.edit',$g) }}">Ubah</a>
<a class="btn ghost small" href="{{ route('guidebooks.print',$g) }}" target="_blank" rel="noopener">PDF</a>
<a class="btn ghost small" href="{{ route('guidebooks.docx',$g) }}">DOCX</a>
<form method="POST" action="{{ route('guidebooks.destroy',$g) }}" data-confirm="Hapus buku panduan ini?">@csrf @method('DELETE')<button class="btn ghost small" type="submit">Hapus</button></form>
</div></div></div>
@empty<div class="empty" style="padding:34px 20px"><strong>Belum ada buku panduan</strong><p class="muted">Buat yang pertama dengan tombol di atas.</p></div>@endforelse
</div>
@endsection
