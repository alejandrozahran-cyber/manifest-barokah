@extends('layouts.app')
@section('title','Buku Panduan')
@section('content')
<span class="eyebrow">Operasional</span>
<h1>{{ $guidebook->exists ? 'Ubah Buku Panduan' : 'Buat Buku Panduan' }}</h1>
<p class="muted">Yang bisa diganti hanya nama trip, destinasi, tanggal, foto, itinerary, peserta, crew, dan bus. About Us, doa-doa, tata tertib, dan kontak terkunci persis contoh. Ketik di kiri, pratinjau di kanan langsung berubah.</p>
<div style="display:grid;grid-template-columns:minmax(300px,.85fr) 1.15fr;gap:22px;align-items:start">
<form method="POST" enctype="multipart/form-data" action="{{ $guidebook->exists ? route('guidebooks.update',$guidebook) : route('guidebooks.store') }}" id="gb-form">
@csrf @if($guidebook->exists) @method('PUT') @endif
<div class="card">
<label>Judul (nama file)<input name="title" value="{{ old('title',$guidebook->title) }}" required></label>
@php $fields=[
 'cover_title'=>'Judul Cover (baris baru = baris baru)','cover_subtitle'=>'Nama Rombongan',
 'destination'=>'Destinasi','date_text'=>'Tanggal',
 'crew'=>'Crew (satu baris: Nama | No HP | Jabatan)',
 'itinerary_title'=>'Label Itinerary','itinerary_route'=>'Rute Itinerary',
 'itinerary'=>'Itinerary (satu baris: Waktu | Agenda | Keterangan)','itinerary_note'=>'Catatan Itinerary',
 'participants'=>'Peserta (satu nama per baris, urut nomor kursi)','total_seats'=>'Total Kursi Bus',
 'bus_facilities'=>'Fasilitas Bus (satu per baris)','bus_name'=>'Nama Bus',
 'hotel_name'=>'Nama Hotel (opsional)','rooms'=>'Denah Kamar (opsional, satu baris: Kamar | Penghuni)'] @endphp
@foreach($fields as $key=>$label)
<label>{{ $label }}<textarea name="content[{{ $key }}]" rows="{{ in_array($key,['itinerary','participants','rooms']) ? 8 : 3 }}" data-preview="{{ $key }}">{{ old('content.'.$key,$guidebook->field($key)) }}</textarea></label>
@endforeach
<label>Foto Bus (tampil di halaman denah duduk)<input type="file" name="bus_photo" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-bus-photo"></label>
<label>Foto Cover 1 (hexagon besar)<input type="file" name="cover_photo_1" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-cover-photo-1"></label>
<label>Foto Cover 2 (hexagon kecil)<input type="file" name="cover_photo_2" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-cover-photo-2"></label>
@for($i=0;$i<4;$i++)
<label>Foto Crew {{ $i+1 }} (sesuai urutan baris crew)<input type="file" name="crew_photos[{{ $i }}]" accept="image/jpeg,image/png,image/webp"></label>
@endfor
<p><button class="btn" type="submit">Simpan</button>
@if($guidebook->exists)
<a class="btn yellow" href="{{ route('guidebooks.print',$guidebook) }}" target="_blank" rel="noopener">Unduh PDF</a>
<a class="btn ghost" href="{{ route('guidebooks.docx',$guidebook) }}">Unduh DOCX</a>
@endif
<a class="btn ghost" href="{{ route('guidebooks.index') }}">Kembali</a></p>
</div>
</form>
<div style="min-width:0;width:100%">@include('guidebooks._sheet')</div>
</div>
<script>
function esc(s){return s.replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
document.querySelectorAll('[data-preview]').forEach(function(el){
  el.addEventListener('input',function(){
    var key=el.getAttribute('data-preview');
    document.querySelectorAll('[data-bind="'+key+'"]').forEach(function(t){ t.textContent=el.value; });
    if(key==='itinerary'){
      var tb=document.querySelector('#gb-itinerary tbody'); var out='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        out+='<tr><td>'+esc(p[0]||'')+'</td><td>'+esc(p[1]||'')+'</td><td>'+esc(p[2]||'')+'</td></tr>'; });
      tb.innerHTML=out;
    }
    if(key==='crew'){
      var wrap=document.getElementById('gb-crew'); var old=wrap.querySelectorAll('.gb-crew-card'); var out='';
      el.value.split('\n').forEach(function(line,idx){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        var photo=old[idx]&&old[idx].querySelector('.gb-crew-img')?old[idx].querySelector('.gb-crew-img').outerHTML:'<div class="gb-crew-photo">👤</div>';
        out+='<div class="gb-crew-card">'+photo+'<div class="gb-crew-name">'+esc(p[0]||'')+'</div><div class="gb-crew-phone">'+esc(p[1]||'')+'</div><div class="gb-crew-role">'+esc(p[2]||'')+'</div></div>'; });
      wrap.innerHTML=out;
    }
    if(key==='rooms'){
      var page=document.getElementById('gb-rooms-page');
      var tb2=document.querySelector('#gb-rooms tbody'); var out2='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        out2+='<tr><td>'+esc(p[0]||'')+'</td><td>'+esc(p[1]||'')+'</td></tr>'; });
      tb2.innerHTML=out2; page.style.display=out2?'block':'none';
    }
    if(key==='participants'||key==='total_seats'){
      var names=document.querySelector('[data-preview="participants"]').value.split('\n').map(function(x){return x.trim()}).filter(Boolean);
      var total=parseInt(document.querySelector('[data-preview="total_seats"]').value)||51;
      if(window.gbRenderSeats) window.gbRenderSeats(total,names);
    }
  });
});
document.querySelectorAll('[data-photo-preview]').forEach(function(el){
  el.addEventListener('change',function(){
    if(!el.files||!el.files[0])return;
    var img=document.getElementById(el.getAttribute('data-photo-preview'));
    img.src=URL.createObjectURL(el.files[0]); img.style.display='block';
  });
});
</script>
@endsection
