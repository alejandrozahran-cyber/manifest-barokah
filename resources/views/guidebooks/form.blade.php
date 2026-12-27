@extends('layouts.app')
@section('title','Buku Panduan')
@section('content')
<span class="eyebrow">Operasional</span>
<h1>{{ $guidebook->exists ? 'Ubah Buku Panduan' : 'Buat Buku Panduan' }}</h1>
<p class="muted">Yang bisa diganti hanya nama trip, destinasi, tanggal, foto, itinerary, peserta, crew, dan bus. About Us, doa-doa, tata tertib, dan kontak terkunci persis contoh. Ketik di kiri, pratinjau di kanan langsung berubah.</p>
<style>
/* Form + pratinjau: dua kolom di layar lebar, bertumpuk di HP.
   minmax(0,...) mencegah kolom 300px lama meluber di layar sempit. */
.gb-layout{display:grid;grid-template-columns:minmax(0,.85fr) minmax(0,1.15fr);gap:22px;align-items:start}
.gb-layout>*{min-width:0}
.gb-layout fieldset{min-width:0}
.gb-seat-editor{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px 14px}
.gb-seat-editor label{min-width:0}
.gb-seat-editor input{min-width:0}
.gb-preview{min-width:0;width:100%}
@media (max-width:900px){
  .gb-layout{grid-template-columns:minmax(0,1fr)}
  .gb-preview{order:2}
}
@media (max-width:560px){
  .gb-seat-editor{grid-template-columns:minmax(0,1fr)}
  .gb-layout .card{padding:18px 14px}
  .gb-layout fieldset{padding:12px 10px!important}
}
</style>
<div class="gb-layout">
<form method="POST" enctype="multipart/form-data" action="{{ $guidebook->exists ? route('guidebooks.update',$guidebook) : route('guidebooks.store') }}" id="gb-form">
@csrf @if($guidebook->exists) @method('PUT') @endif
<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
<div class="card">
<label>Judul (nama file)<input name="title" value="{{ old('title',$guidebook->title) }}" required></label>
@php $fields=[
 'cover_title'=>'Judul Cover (baris baru = baris baru)','cover_subtitle'=>'Nama Rombongan',
 'destination'=>'Destinasi','date_text'=>'Tanggal',
 'itinerary_title'=>'Label Itinerary','itinerary_route'=>'Rute Itinerary',
 'itinerary'=>'Itinerary (satu baris: Waktu | Agenda | Keterangan)','itinerary_note'=>'Catatan Itinerary',
 'total_seats'=>'Total Kursi Bus','seat_start'=>'Nomor Kursi Awal','seats_left'=>'Kursi Kiri Lorong','seats_right'=>'Kursi Kanan Lorong','back_row_seats'=>'Kursi Baris Belakang',
 'bus_facilities'=>'Fasilitas Bus (satu per baris)','bus_name'=>'Nama Bus',
 'hotel_name'=>'Nama Hotel (opsional)','rooms'=>'Denah Kamar (opsional, satu baris: Kamar | Penghuni)'] @endphp
@foreach($fields as $key=>$label)
@if(in_array($key,['total_seats','seat_start','seats_left','seats_right','back_row_seats']))
@php $seatRanges=['total_seats'=>[\App\Models\Guidebook::MIN_TOTAL_SEATS,\App\Models\Guidebook::MAX_TOTAL_SEATS,$guidebook->totalSeats()],'seat_start'=>[1,99,$guidebook->seatConfig()['start']],'seats_left'=>[0,4,$guidebook->seatConfig()['left']],'seats_right'=>[0,4,$guidebook->seatConfig()['right']],'back_row_seats'=>[0,8,$guidebook->seatConfig()['back']]]; @endphp
<label>{{ $label }} ({{ $seatRanges[$key][0] }}–{{ $seatRanges[$key][1] }})<input type="number" name="content[{{ $key }}]" value="{{ old('content.'.$key,$seatRanges[$key][2]) }}" min="{{ $seatRanges[$key][0] }}" max="{{ $seatRanges[$key][1] }}" step="1" data-preview="{{ $key }}"></label>
@else
<label>{{ $label }}<textarea name="content[{{ $key }}]" rows="{{ in_array($key,['itinerary','participants','rooms']) ? 8 : 3 }}" data-preview="{{ $key }}">{{ old('content.'.$key,$guidebook->field($key)) }}</textarea></label>
@endif
@endforeach
<fieldset style="border:1px solid #E2E8F0;border-radius:12px;padding:14px;margin:14px 0">
<legend><b>Nama Peserta per Kursi</b> <span class="muted">(kosongkan bila kursi kosong; mengubah total kursi sementara tidak menghapus nama yang sudah diketik)</span></legend>
<div id="seat-editor" class="gb-seat-editor"></div>
</fieldset>
@php
    $photoFields = [
        'hotel_photo' => ['Foto Hotel (tampil di halaman denah kamar)', $guidebook->hotelPhoto(), 'gb-hotel-photo'],
        'bus_photo' => ['Foto Bus (tampil di halaman denah duduk)', $guidebook->busPhoto(), 'gb-bus-photo'],
        'cover_photo_1' => ['Foto Cover 1 (hexagon besar)', $guidebook->coverPhoto(1), 'gb-cover-photo-1'],
        'cover_photo_2' => ['Foto Cover 2 (hexagon kecil)', $guidebook->coverPhoto(2), 'gb-cover-photo-2'],
    ];
@endphp
@foreach($photoFields as $photoKey => [$photoLabel, $photoUrl, $photoPreviewId])
<label>{{ $photoLabel }}<input type="file" name="{{ $photoKey }}" accept="image/jpeg,image/png,image/webp" data-photo-preview="{{ $photoPreviewId }}"></label>
@if($photoUrl)
<label style="display:flex;align-items:center;gap:8px;font-weight:400"><input type="checkbox" name="remove_photos[{{ $photoKey }}]" value="1" data-remove-preview="{{ $photoPreviewId }}" @checked(old('remove_photos.'.$photoKey)) style="width:auto"> Hapus foto ini <img src="{{ $photoUrl }}" alt="" style="height:36px;border-radius:6px"></label>
@endif
@endforeach
<fieldset style="border:1px solid #E2E8F0;border-radius:12px;padding:14px;margin:14px 0">
<legend><b>Crew On Duty</b> <span class="muted">(1–6 orang, kadang 4)</span></legend>
<div id="crew-list">
@php
  // Setelah error validasi, crew dibangun dari isian terakhir
  // (old input) termasuk jumlahnya, bukan versi tersimpan.
  $oldCrew = old('crew_members');
  if (is_array($oldCrew) && $oldCrew !== []) {
      $crewEntries = [];
      foreach (array_values($oldCrew) as $i => $m) {
          $ref = (int) old('crew_photo_refs.'.$i, -1);
          $crewEntries[] = [
              'name' => is_array($m) ? ($m['name'] ?? '') : '',
              'phone' => is_array($m) ? ($m['phone'] ?? '') : '',
              'role' => is_array($m) ? ($m['role'] ?? '') : '',
              'ref' => $ref,
              'photo' => $ref >= 0 ? $guidebook->crewPhoto($ref) : null,
              'remove_photo' => (bool) old('crew_photo_remove.'.$i),
          ];
      }
  } else {
      $crewEntries = [];
      foreach ($guidebook->crewRows() ?: [['','','']] as $i => $c) {
          $crewEntries[] = ['name' => $c[0], 'phone' => $c[1], 'role' => $c[2],
              'ref' => $guidebook->crewPhoto($i) ? $i : -1,
              'photo' => $guidebook->crewPhoto($i), 'remove_photo' => false];
      }
  }
@endphp
@foreach($crewEntries as $i => $c)
<div class="crew-entry" data-photo="{{ $c['photo'] ?? '' }}" style="border-top:1px solid #E2E8F0;padding:10px 0">
<b class="crew-title">Crew {{ $i+1 }}</b>
<button type="button" class="btn ghost crew-remove" style="float:right;padding:4px 10px">Hapus Crew</button>
<label>Nama Crew<input class="crew-name" name="crew_members[{{ $i }}][name]" value="{{ $c['name'] }}" required maxlength="100" placeholder="cth. Kang Asep"></label>
<label>No HP Crew<input class="crew-phone" name="crew_members[{{ $i }}][phone]" value="{{ $c['phone'] }}" maxlength="30" placeholder="08xx-xxxx-xxxx"></label>
<label>Jabatan Crew<input class="crew-role" name="crew_members[{{ $i }}][role]" value="{{ $c['role'] }}" maxlength="60" placeholder="TOUR GUIDE / DOKUMENTASI"></label>
<input type="hidden" class="crew-ref" name="crew_photo_refs[{{ $i }}]" value="{{ $c['ref'] }}">
<label>Foto Crew<input type="file" class="crew-photo" name="crew_photos[{{ $i }}]" accept="image/jpeg,image/png,image/webp"></label>
@if($c['photo'])
<label class="crew-photo-remove-wrap" style="display:flex;align-items:center;gap:8px;font-weight:400"><input type="checkbox" class="crew-photo-remove" name="crew_photo_remove[{{ $i }}]" value="1" @checked($c['remove_photo']) style="width:auto"> Hapus foto crew ini <img src="{{ $c['photo'] }}" alt="" style="height:36px;border-radius:6px"></label>
@endif
</div>
@endforeach
</div>
<button type="button" class="btn" id="crew-add">＋ Tambah Crew</button>
<span class="muted" id="crew-count-note"></span>
</fieldset>
<p><button class="btn" type="submit" id="gb-submit">Simpan</button>
@if($guidebook->exists)
<a class="btn yellow" href="{{ route('guidebooks.print',$guidebook) }}" target="_blank" rel="noopener">Unduh PDF</a>
<a class="btn ghost" href="{{ route('guidebooks.docx',$guidebook) }}">Unduh DOCX</a>
@endif
<a class="btn ghost" href="{{ route('guidebooks.index') }}">Kembali</a></p>
</div>
</form>
<div class="gb-preview">@include('guidebooks._sheet')</div>
</div>
<script>
function esc(s){return s.replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
// Halaman hotel di preview sinkron dengan hasil simpan: tampil
// hanya bila denah kamar terisi ATAU nama hotel terisi ATAU ada
// foto hotel yang tidak dihapus (upload baru menang atas centang
// hapus, sama seperti server). Mengosongkan nama/mencentang hapus
// harus menyembunyikan halaman kosong, bukan membiarkannya basi.
function syncHotelPage(){
  var page=document.getElementById('gb-rooms-page'); if(!page) return;
  var roomsEl=document.querySelector('[data-preview="rooms"]');
  var hotelEl=document.querySelector('[data-preview="hotel_name"]');
  var hasRooms=!!(roomsEl&&roomsEl.value.split('\n').some(function(line){return line.trim()!=='';}));
  var hasHotelName=!!(hotelEl&&hotelEl.value.trim()!=='');
  var fileEl=document.querySelector('input[type="file"][name="hotel_photo"]');
  var hasNewPhoto=!!(fileEl&&fileEl.files&&fileEl.files.length>0);
  var removeEl=document.querySelector('[data-remove-preview="gb-hotel-photo"]');
  var img=document.getElementById('gb-hotel-photo');
  var hasSavedPhoto=!!(img&&img.getAttribute('src')&&img.style.display!=='none'
    &&!(removeEl&&removeEl.checked));
  page.style.display=(hasRooms||hasHotelName||hasNewPhoto||hasSavedPhoto)?'block':'none';
}
document.querySelectorAll('[data-preview]').forEach(function(el){
  el.addEventListener('input',function(){
    var key=el.getAttribute('data-preview');
    document.querySelectorAll('[data-bind="'+key+'"]').forEach(function(t){ t.textContent=el.value; });
    if(key==='itinerary'){
      var tb=document.querySelector('#gb-itinerary tbody'); var out='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        // Hanya dua pemisah pertama: keterangan boleh berisi | utuh.
        var parts=line.split('|');
        var p=[(parts[0]||'').trim(),(parts[1]||'').trim(),parts.slice(2).join('|').trim()];
        out+='<tr><td>'+esc(p[0])+'</td><td>'+esc(p[1])+'</td><td>'+esc(p[2])+'</td></tr>'; });
      tb.innerHTML=out;
    }
    if(key==='rooms'){
      var tb2=document.querySelector('#gb-rooms tbody'); var out2='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        // Sama seperti roomRows() di server: hanya pemisah pertama.
        var parts2=line.split('|');
        var p2=[(parts2[0]||'').trim(),parts2.slice(1).join('|').trim()];
        out2+='<tr><td>'+esc(p2[0])+'</td><td>'+esc(p2[1])+'</td></tr>'; });
      tb2.innerHTML=out2;
    }
    if(key==='rooms'||key==='hotel_name') syncHotelPage();
  });
});

(function(){
  var editor=document.getElementById('seat-editor'); if(!editor) return;
  // Isian terakhir (old input) menang atas data tersimpan setelah
  // error validasi. Nama disimpan di array persisten: total kursi
  // yang mengecil sementara (51 -> 4 -> kosong) TIDAK menghapus
  // nama di atas total itu; nama muncul lagi saat total dinaikkan.
  var seatValues=@json(array_values(old('seat_names', $guidebook->participantNames())));
  var totalEl=document.querySelector('[data-preview="total_seats"]');
  function seatCfg(){
    function v(key,def,min,max){ var el=document.querySelector('[data-preview="'+key+'"]');
      var n=el?parseInt(el.value):NaN; if(isNaN(n)) n=def; return Math.max(min,Math.min(max,n)); }
    var cfg={start:v('seat_start',1,1,99),left:v('seats_left',2,0,4),right:v('seats_right',2,0,4),back:v('back_row_seats',5,0,8)};
    if(cfg.left+cfg.right<1){ cfg.left=2; cfg.right=2; }
    return cfg;
  }
  function capture(){
    Array.prototype.forEach.call(editor.querySelectorAll('.seat-name'),function(el,i){
      seatValues[i]=el.value;
    });
  }
  function preview(){ capture(); var total=Math.max(1,Math.min(80,parseInt(totalEl.value)||51));
    if(window.gbRenderSeats) window.gbRenderSeats(total,seatValues.map(function(v){return (v||'').trim();}),seatCfg()); }
  function build(){
    capture();
    var total=Math.max(1,Math.min(80,parseInt(totalEl.value)||51));
    editor.innerHTML='';
    for(var i=1;i<=total;i++){
      var label=document.createElement('label');
      label.style.cssText='display:flex;align-items:center;gap:8px;margin:0';
      label.innerHTML='<span style="flex:0 0 52px;font-weight:700">Kursi '+(seatCfg().start+i-1)+'</span>';
      var input=document.createElement('input');
      input.className='seat-name'; input.name='seat_names['+(i-1)+']'; input.maxLength=100;
      input.placeholder='Nama peserta kursi '+(seatCfg().start+i-1); input.value=seatValues[i-1]||'';
      input.addEventListener('input',preview);
      label.appendChild(input); editor.appendChild(label);
    }
    preview();
  }
  totalEl.addEventListener('input',build);
  ['seat_start','seats_left','seats_right','back_row_seats'].forEach(function(key){
    var el=document.querySelector('[data-preview="'+key+'"]');
    if(el) el.addEventListener('input',build);
  });
  build();
})();
(function(){
  var list=document.getElementById('crew-list'); if(!list) return;
  var addBtn=document.getElementById('crew-add');
  function entries(){return Array.prototype.slice.call(list.querySelectorAll('.crew-entry'));}
  function renderPreview(){
    var wrap=document.getElementById('gb-crew'); if(!wrap) return;
    var es=entries();
    wrap.className='gb-crew gb-crew-count-'+Math.min(6,es.length);
    wrap.innerHTML=es.map(function(e){
      var photo=e.getAttribute('data-photo');
      var img=photo?'<img class="gb-crew-img" src="'+esc(photo)+'" alt="">':'<div class="gb-crew-photo">👤</div>';
      return '<div class="gb-crew-card">'+img+'<div class="gb-crew-name">'+esc(e.querySelector('.crew-name').value)+'</div><div class="gb-crew-phone">'+esc(e.querySelector('.crew-phone').value)+'</div><div class="gb-crew-role">'+esc(e.querySelector('.crew-role').value)+'</div></div>';
    }).join('');
  }
  function renumber(){
    var es=entries();
    es.forEach(function(e,i){
      e.querySelector('.crew-title').textContent='Crew '+(i+1);
      e.querySelector('.crew-name').name='crew_members['+i+'][name]';
      e.querySelector('.crew-phone').name='crew_members['+i+'][phone]';
      e.querySelector('.crew-role').name='crew_members['+i+'][role]';
      e.querySelector('.crew-ref').name='crew_photo_refs['+i+']';
      e.querySelector('.crew-photo').name='crew_photos['+i+']';
      var removePhoto=e.querySelector('.crew-photo-remove');
      if(removePhoto) removePhoto.name='crew_photo_remove['+i+']';
      e.querySelector('.crew-remove').disabled = es.length<=1;
      e.querySelector('.crew-remove').style.opacity = es.length<=1 ? .4 : 1;
    });
    addBtn.disabled = es.length>=6;
    addBtn.style.opacity = es.length>=6 ? .4 : 1;
    document.getElementById('crew-count-note').textContent = es.length+' crew (maksimal 6)';
    renderPreview();
  }
  function bind(e){
    e.querySelectorAll('.crew-name,.crew-phone,.crew-role').forEach(function(el){ el.addEventListener('input',renderPreview); });
    e.querySelector('.crew-photo').addEventListener('change',function(ev){
      if(ev.target.files&&ev.target.files[0]){ e.setAttribute('data-photo',URL.createObjectURL(ev.target.files[0])); renderPreview(); }
    });
    var removePhoto=e.querySelector('.crew-photo-remove');
    if(removePhoto){
      if(removePhoto.checked){ e.setAttribute('data-orig-photo',e.getAttribute('data-photo')||''); e.setAttribute('data-photo',''); }
      removePhoto.addEventListener('change',function(){
        if(removePhoto.checked){
          e.setAttribute('data-orig-photo',e.getAttribute('data-photo')||'');
          e.setAttribute('data-photo','');
        } else {
          e.setAttribute('data-photo',e.getAttribute('data-orig-photo')||'');
        }
        renderPreview();
      });
    }
    e.querySelector('.crew-remove').addEventListener('click',function(){
      if(entries().length<=1) return;
      e.remove(); renumber();
    });
  }
  entries().forEach(bind);
  addBtn.addEventListener('click',function(){
    if(entries().length>=6) return;
    var e=entries()[0].cloneNode(true);
    e.setAttribute('data-photo','');
    e.querySelector('.crew-name').value=''; e.querySelector('.crew-phone').value=''; e.querySelector('.crew-role').value='';
    e.querySelector('.crew-ref').value='-1'; e.querySelector('.crew-photo').value='';
    var removeWrap=e.querySelector('.crew-photo-remove-wrap');
    if(removeWrap) removeWrap.remove();
    list.appendChild(e); bind(e); renumber();
    e.querySelector('.crew-name').focus();
  });
  renumber();
})();
document.querySelectorAll('[data-photo-preview]').forEach(function(el){
  el.addEventListener('change',function(){
    if(!el.files||!el.files[0])return;
    var img=document.getElementById(el.getAttribute('data-photo-preview'));
    img.src=URL.createObjectURL(el.files[0]); img.style.display='block';
    if(img.id==='gb-hotel-photo') syncHotelPage();
  });
});
document.querySelectorAll('[data-remove-preview]').forEach(function(el){
  var img=document.getElementById(el.getAttribute('data-remove-preview'));
  var isHotel=el.getAttribute('data-remove-preview')==='gb-hotel-photo';
  // Upload foto hotel baru menang atas centang hapus (server sama),
  // jadi jangan sembunyikan foto baru hanya karena centang lama.
  function hotelHasNewPhoto(){
    var fileEl=document.querySelector('input[type="file"][name="hotel_photo"]');
    return !!(fileEl&&fileEl.files&&fileEl.files.length>0);
  }
  if(img&&el.checked&&!(isHotel&&hotelHasNewPhoto())) img.style.display='none';
  el.addEventListener('change',function(){
    if(img) img.style.display=(el.checked&&!(isHotel&&hotelHasNewPhoto()))?'none':'block';
    if(isHotel) syncHotelPage();
  });
});
// Samakan halaman hotel dengan isian awal/old input (mis. centang
// hapus atau nama kosong setelah error validasi), bukan hanya
// tampilan tersimpan yang dirender server.
syncHotelPage();
// Cegah submit dobel: tombol dikunci setelah kiriman pertama
// (server juga menjaga lewat token _idem).
(function(){
  var form=document.getElementById('gb-form'); if(!form) return;
  var btn=document.getElementById('gb-submit');
  var btnLabel=btn?btn.textContent:'Simpan';
  var submitted=false;
  form.addEventListener('submit',function(ev){
    if(submitted){ ev.preventDefault(); return; }
    submitted=true;
    if(btn){ btn.disabled=true; btn.textContent='Menyimpan…'; }
  });
  // Kembali lewat tombol Back bisa memulihkan halaman dari
  // bfcache dengan flag/tombol masih terkunci; reset supaya
  // form bisa disimpan lagi tanpa muat ulang manual.
  window.addEventListener('pageshow',function(ev){
    if(!ev.persisted) return;
    submitted=false;
    if(btn){ btn.disabled=false; btn.textContent=btnLabel; }
  });
})();
</script>
@endsection
