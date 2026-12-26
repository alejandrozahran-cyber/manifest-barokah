@extends('layouts.app')
@section('title','Buku Panduan')
@section('content')
<span class="eyebrow">Operasional</span>
<h1>{{ $guidebook->exists ? 'Ubah Buku Panduan' : 'Buat Buku Panduan' }}</h1>
<p class="muted">Semua isi bisa diganti. Ketik di kiri, pratinjau di kanan langsung berubah seperti hasil cetaknya.</p>
<div style="display:grid;grid-template-columns:minmax(320px,1fr) 1.2fr;gap:22px;align-items:start">
<form method="POST" action="{{ $guidebook->exists ? route('guidebooks.update',$guidebook) : route('guidebooks.store') }}" id="gb-form">
@csrf @if($guidebook->exists) @method('PUT') @endif
<div class="card">
<label>Judul (nama file)<input name="title" value="{{ old('title',$guidebook->title) }}" data-preview="title" required></label>
@php $fields=[
 'cover_title'=>'Judul Cover (baris baru = baris baru)','cover_subtitle'=>'Subjudul Cover / Nama Rombongan',
 'destination'=>'Destinasi','date_text'=>'Tanggal','about'=>'About Us','service'=>'Our Service',
 'prayer'=>'Doa & Tata Cara Shalat','rules'=>'Tata Tertib',
 'crew'=>'Crew (satu baris: Nama | No HP | Jabatan)',
 'itinerary_title'=>'Label Itinerary','itinerary_route'=>'Rute Itinerary',
 'itinerary'=>'Itinerary (satu baris: Waktu | Agenda | Keterangan)','itinerary_note'=>'Catatan Itinerary',
 'participants'=>'Peserta (satu nama per baris, urut nomor kursi)','total_seats'=>'Total Kursi Bus',
 'bus_facilities'=>'Fasilitas Bus (satu per baris)','bus_name'=>'Nama Bus',
 'contacts'=>'Kontak Back Cover','closing'=>'Penutup'] @endphp
@foreach($fields as $key=>$label)
<label>{{ $label }}<textarea name="content[{{ $key }}]" rows="{{ in_array($key,['about','prayer','rules','itinerary','participants']) ? 8 : 3 }}" data-preview="{{ $key }}">{{ old('content.'.$key,$guidebook->field($key)) }}</textarea></label>
@endforeach
<div id="gb-section-fields">
@foreach($guidebook->sections() as $i=>$s)
<label>Bagian Tambahan {{ $i+1 }} — Judul<input name="sections[{{ $i }}][heading]" value="{{ $s['heading'] ?? '' }}"></label>
<label>Isi<textarea name="sections[{{ $i }}][body]" rows="4">{{ $s['body'] ?? '' }}</textarea></label>
@endforeach
</div>
<button class="btn ghost small" type="button" id="gb-add-section">＋ Tambah Bagian</button>
<p><button class="btn" type="submit">Simpan</button>
@if($guidebook->exists)
<a class="btn yellow" href="{{ route('guidebooks.print',$guidebook) }}" target="_blank" rel="noopener">Unduh PDF</a>
<a class="btn ghost" href="{{ route('guidebooks.docx',$guidebook) }}">Unduh DOCX</a>
@endif
<a class="btn ghost" href="{{ route('guidebooks.index') }}">Kembali</a></p>
</div>
</form>
<div>@include('guidebooks._sheet')</div>
</div>
<script>
document.querySelectorAll('[data-preview]').forEach(function(el){
  el.addEventListener('input',function(){
    var key=el.getAttribute('data-preview');
    document.querySelectorAll('[data-bind="'+key+'"]').forEach(function(t){ t.textContent=el.value; });
    if(key==='itinerary'){
      var tb=document.querySelector('#gb-itinerary tbody'); var out='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        out+='<tr><td>'+(p[0]||'')+'</td><td>'+(p[1]||'')+'</td><td>'+(p[2]||'')+'</td></tr>'; });
      tb.innerHTML=out;
    }
    if(key==='crew'){
      var wrap=document.getElementById('gb-crew'); var out='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        out+='<div class="gb-crew-card"><div class="gb-crew-photo">👤</div><div class="gb-crew-name">'+(p[0]||'')+'</div><div>'+(p[1]||'')+'</div><div class="gb-crew-role">'+(p[2]||'')+'</div></div>'; });
      wrap.innerHTML=out;
    }
    if(key==='participants'||key==='total_seats'){
      var names=document.querySelector('[data-preview="participants"]').value.split('\n').map(function(x){return x.trim()}).filter(Boolean);
      var total=parseInt(document.querySelector('[data-preview="total_seats"]').value)||51;
      if(window.gbRenderSeats) window.gbRenderSeats(total,names);
    }
  });
});
var secIdx={{ count($guidebook->sections()) }};
document.getElementById('gb-add-section').addEventListener('click',function(){
  var d=document.createElement('div');
  d.innerHTML='<label>Bagian Tambahan — Judul<input name="sections['+secIdx+'][heading]"></label><label>Isi<textarea name="sections['+secIdx+'][body]" rows="4"></textarea></label>';
  document.getElementById('gb-section-fields').appendChild(d); secIdx++;
});
</script>
@endsection
