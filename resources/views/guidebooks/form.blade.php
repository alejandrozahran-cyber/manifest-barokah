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
 'itinerary_title'=>'Label Itinerary','itinerary_route'=>'Rute Itinerary',
 'itinerary'=>'Itinerary (satu baris: Waktu | Agenda | Keterangan)','itinerary_note'=>'Catatan Itinerary',
 'total_seats'=>'Total Kursi Bus',
 'bus_facilities'=>'Fasilitas Bus (satu per baris)','bus_name'=>'Nama Bus',
 'hotel_name'=>'Nama Hotel (opsional)','rooms'=>'Denah Kamar (opsional, satu baris: Kamar | Penghuni)'] @endphp
@foreach($fields as $key=>$label)
<label>{{ $label }}<textarea name="content[{{ $key }}]" rows="{{ in_array($key,['itinerary','participants','rooms']) ? 8 : 3 }}" data-preview="{{ $key }}">{{ old('content.'.$key,$guidebook->field($key)) }}</textarea></label>
@endforeach
<fieldset style="border:1px solid #E2E8F0;border-radius:12px;padding:14px;margin:14px 0">
<legend><b>Nama Peserta per Kursi</b> <span class="muted">(kosongkan bila kursi kosong)</span></legend>
<div id="seat-editor" style="display:grid;grid-template-columns:1fr 1fr;gap:6px 14px"></div>
</fieldset>
<label>Foto Hotel (tampil di halaman denah kamar)<input type="file" name="hotel_photo" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-hotel-photo"></label>
<label>Foto Bus (tampil di halaman denah duduk)<input type="file" name="bus_photo" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-bus-photo"></label>
<label>Foto Cover 1 (hexagon besar)<input type="file" name="cover_photo_1" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-cover-photo-1"></label>
<label>Foto Cover 2 (hexagon kecil)<input type="file" name="cover_photo_2" accept="image/jpeg,image/png,image/webp" data-photo-preview="gb-cover-photo-2"></label>
<fieldset style="border:1px solid #E2E8F0;border-radius:12px;padding:14px;margin:14px 0">
<legend><b>Crew On Duty</b> <span class="muted">(1–6 orang, kadang 4)</span></legend>
<div id="crew-list">
@foreach($guidebook->crewRows() ?: [['','','']] as $i => $c)
<div class="crew-entry" data-photo="{{ $guidebook->crewPhoto($i) ?? '' }}" style="border-top:1px solid #E2E8F0;padding:10px 0">
<b class="crew-title">Crew {{ $i+1 }}</b>
<button type="button" class="btn ghost crew-remove" style="float:right;padding:4px 10px">Hapus Crew</button>
<label>Nama Crew<input class="crew-name" name="crew_members[{{ $i }}][name]" value="{{ old('crew_members.'.$i.'.name', $c[0]) }}" required maxlength="100" placeholder="cth. Kang Asep"></label>
<label>No HP Crew<input class="crew-phone" name="crew_members[{{ $i }}][phone]" value="{{ old('crew_members.'.$i.'.phone', $c[1]) }}" maxlength="30" placeholder="08xx-xxxx-xxxx"></label>
<label>Jabatan Crew<input class="crew-role" name="crew_members[{{ $i }}][role]" value="{{ old('crew_members.'.$i.'.role', $c[2]) }}" maxlength="60" placeholder="TOUR GUIDE / DOKUMENTASI"></label>
<input type="hidden" class="crew-ref" name="crew_photo_refs[{{ $i }}]" value="{{ $guidebook->crewPhoto($i) ? $i : -1 }}">
<label>Foto Crew<input type="file" class="crew-photo" name="crew_photos[{{ $i }}]" accept="image/jpeg,image/png,image/webp"></label>
</div>
@endforeach
</div>
<button type="button" class="btn" id="crew-add">＋ Tambah Crew</button>
<span class="muted" id="crew-count-note"></span>
</fieldset>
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
document.querySelector('[data-preview="hotel_name"]').addEventListener('input',function(){
  document.getElementById('gb-rooms-page').style.display='block';
});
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
    if(key==='rooms'){
      var page=document.getElementById('gb-rooms-page');
      var tb2=document.querySelector('#gb-rooms tbody'); var out2='';
      el.value.split('\n').forEach(function(line){ if(!line.trim())return;
        var p=line.split('|').map(function(x){return x.trim()});
        out2+='<tr><td>'+esc(p[0]||'')+'</td><td>'+esc(p[1]||'')+'</td></tr>'; });
      tb2.innerHTML=out2; page.style.display=(out2||document.querySelector('[data-preview="hotel_name"]').value.trim()||document.getElementById('gb-hotel-photo').style.display!=='none')?'block':'none';
    }

  });
});

(function(){
  var editor=document.getElementById('seat-editor'); if(!editor) return;
  var initial=@json($guidebook->participantNames());
  var totalEl=document.querySelector('[data-preview="total_seats"]');
  function names(){ return Array.prototype.map.call(editor.querySelectorAll('.seat-name'),function(el){return el.value.trim();}); }
  function preview(){ var total=parseInt(totalEl.value)||51; if(window.gbRenderSeats) window.gbRenderSeats(total,names()); }
  function build(){
    var total=Math.max(1,Math.min(80,parseInt(totalEl.value)||51));
    var cur=names().length?names():initial;
    editor.innerHTML='';
    for(var i=1;i<=total;i++){
      var label=document.createElement('label');
      label.style.cssText='display:flex;align-items:center;gap:8px;margin:0';
      label.innerHTML='<span style="flex:0 0 52px;font-weight:700">Kursi '+i+'</span>';
      var input=document.createElement('input');
      input.className='seat-name'; input.name='seat_names['+(i-1)+']'; input.maxLength=100;
      input.placeholder='Nama peserta kursi '+i; input.value=cur[i-1]||'';
      input.addEventListener('input',preview);
      label.appendChild(input); editor.appendChild(label);
    }
    preview();
  }
  totalEl.addEventListener('input',build);
  build();
})();
(function(){
  var list=document.getElementById('crew-list'); if(!list) return;
  var addBtn=document.getElementById('crew-add');
  function entries(){return Array.prototype.slice.call(list.querySelectorAll('.crew-entry'));}
  function renderPreview(){
    var wrap=document.getElementById('gb-crew'); if(!wrap) return;
    var es=entries();
    wrap.className='gb-crew gb-crew-count-'+es.length;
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
    list.appendChild(e); bind(e); renumber();
    e.querySelector('.crew-name').focus();
  });
  renumber();
})();
document.querySelectorAll('[data-photo-preview]').forEach(function(el){
  el.addEventListener('change',function(){
    if(!el.files||!el.files[0])return;
    var img=document.getElementById(el.getAttribute('data-photo-preview'));
    img.src=URL.createObjectURL(el.files[0]); img.style.display='block'; if(img.id==='gb-hotel-photo') document.getElementById('gb-rooms-page').style.display='block';
  });
});
</script>
@endsection
