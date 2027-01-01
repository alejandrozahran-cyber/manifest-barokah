{{-- Buku Panduan ditiru persis PDF contoh 8 halaman A4 (BP Peserta
     SD Surken CBM Pangalengan): latar cover/halaman putih asli PDF di
     css/guidebook-bg.css (logo ASITA/Wonderful Indonesia, bingkai
     hexagon, pita kuning, ornamen sudut), halaman tetap About/doa/
     tata tertib/back cover gambar persis PDF di images/guidebook-fixed.
     Hanya bagian trip yang bisa diganti admin, posisinya mengikuti
     koordinat teks/foto PDF (font Tahoma seperti aslinya). --}}
@php
    $nativePrint = $nativePrint ?? false;
@endphp
<div class="gb-book" id="gb-preview">
  {{-- 1 COVER --}}
  <section class="gb-page gb-cover">
    <div class="gb-hex gb-hex1"><img id="gb-cover-photo-1" src="{{ $nativePrint ? $nativeAssets->image($guidebook->field('cover_photo_1')) : ($guidebook->coverPhoto(1) ?? '') }}" alt="" @unless($guidebook->coverPhoto(1)) style="display:none" @endunless></div>
    <div class="gb-hex gb-hex2"><img id="gb-cover-photo-2" src="{{ $nativePrint ? $nativeAssets->image($guidebook->field('cover_photo_2')) : ($guidebook->coverPhoto(2) ?? '') }}" alt="" @unless($guidebook->coverPhoto(2)) style="display:none" @endunless></div>
    <h1 class="gb-cover-title" data-bind="cover_title">{{ $guidebook->field('cover_title') }}</h1>
    <div class="gb-cover-sub" data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</div>
    <svg class="gb-plane-img" viewBox="0 0 240 160" aria-hidden="true"><path d="M8 138 C60 130 95 105 118 72" fill="none" stroke="#fff" stroke-width="4" stroke-linecap="round" stroke-dasharray="0.1 13"/><path fill="#fff" transform="translate(118 18) rotate(38 55 55)" d="M55 0 L66 42 L110 78 L110 92 L66 72 L66 104 L82 118 L82 128 L55 120 L28 128 L28 118 L44 104 L44 72 L0 92 L0 78 L44 42 Z"/></svg>
    <div class="gb-dest" data-bind="destination">{{ $guidebook->field('destination') }}</div>
    <div class="gb-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
    <div class="gb-yellow-band">BUKU PANDUAN<br>PESERTA</div>
  </section>

  {{-- 2 ABOUT / SERVICE (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ $nativePrint ? $nativeAssets->image('images/guidebook-fixed/about.jpg') : asset('images/guidebook-fixed/about.jpg') }}" alt="About Us dan Our Service"></section>
  {{-- 3 DOA (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ $nativePrint ? $nativeAssets->image('images/guidebook-fixed/doa1.jpg') : asset('images/guidebook-fixed/doa1.jpg') }}" alt="Doa bepergian jauh dan tata cara shalat jamak"></section>
  {{-- 4 DOA QASHAR (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ $nativePrint ? $nativeAssets->image('images/guidebook-fixed/doa2.jpg') : asset('images/guidebook-fixed/doa2.jpg') }}" alt="Tata cara shalat jamak takdim dan takhir dengan qashar"></section>

  {{-- 5 TATA TERTIB (tetap) + CREW (bisa diganti), satu halaman A4 --}}
  <section class="gb-page gb-tatib">
    <img class="gb-tatib-img" src="{{ $nativePrint ? $nativeAssets->image('images/guidebook-fixed/tatib.jpg') : asset('images/guidebook-fixed/tatib.jpg') }}" alt="Tata tertib">
    <h2 class="gb-crew-h">CREW ON DUTY</h2>
    <div class="gb-crew gb-crew-count-{{ max(1, min(6, count($guidebook->crewRows()))) }}" id="gb-crew">
      @foreach($guidebook->crewRows() as $i => $c)
      <div class="gb-crew-card">
        @if($guidebook->crewPhoto($i))<img class="gb-crew-img" src="{{ $nativePrint ? $nativeAssets->image($guidebook->content['crew_photos'][$i] ?? '') : $guidebook->crewPhoto($i) }}" alt="{{ $c[0] }}">@else<div class="gb-crew-photo">👤</div>@endif
        <div class="gb-crew-name">{{ $c[0] }}</div><div class="gb-crew-phone">{{ $c[1] }}</div><div class="gb-crew-role">{{ $c[2] }}</div>
      </div>
      @endforeach
    </div>
  </section>

  {{-- 6 ITINERARY --}}
  <section class="gb-page gb-white gb-itin-page">
    <div class="gb-itin-head"><span class="gb-itin-dest" data-bind="destination">{{ $guidebook->field('destination') }}</span>
      <span class="gb-itin-sub"><b data-bind="itinerary_title">{{ $guidebook->field('itinerary_title') }}</b><br><span class="gb-green" data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</span></span></div>
    <div class="gb-itin-body">
      <div class="gb-ribbon">I T I N E R A R Y</div>
      <div class="gb-itin-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
      <div class="gb-itin-route" data-bind="itinerary_route">{{ $guidebook->field('itinerary_route') }}</div>
      <table class="gb-table" id="gb-itinerary">
        <colgroup><col style="width:17%"><col style="width:26%"><col style="width:57%"></colgroup>
        <thead><tr><th>WAKTU</th><th>AGENDA</th><th>KETERANGAN</th></tr></thead>
        <tbody>
        @foreach($guidebook->itineraryRows() as $r)
        <tr><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td></tr>
        @endforeach
        </tbody>
      </table>
      <div class="gb-note" data-bind="itinerary_note">{{ $guidebook->field('itinerary_note') }}</div>
    </div>
  </section>

  {{-- 7 DENAH DUDUK --}}
  <section class="gb-page gb-white gb-seat-page">
    <div class="gb-itin-head gb-seat-head"><span class="gb-itin-dest">DENAH DUDUK</span>
      <span class="gb-itin-sub"><b>Privat Trip</b><br><span class="gb-green" data-bind="destination">{{ $guidebook->field('destination') }}</span></span></div>
    <div class="gb-seat-wrap">
      <div class="gb-bus-box" id="gb-bus">
        @if($nativePrint)
          @php
            // Sama dengan renderSeats JS di form web; HTML statis
            // diperlukan oleh WebView cetak Android tanpa JavaScript.
            $seatTotal = $guidebook->totalSeats();
            $seatCfg = $guidebook->seatConfig();
            $seatNames = $guidebook->participantNames();
            $back = $seatCfg['back'] > 0 && $seatTotal > $seatCfg['back'] ? $seatCfg['back'] : 0;
            $mainTotal = $seatTotal - $back;
            $n = 1;
            $rows = [];
            while ($n <= $mainTotal) {
                $left = [];
                $right = [];
                for ($i = 0; $i < $seatCfg['left'] && $n <= $mainTotal; $i++) {
                    $left[] = $n++;
                }
                for ($i = 0; $i < $seatCfg['right'] && $n <= $mainTotal; $i++) {
                    $right[] = $n++;
                }
                if (!$left && !$right) {
                    break;
                }
                $rows[] = [array_reverse($right), array_reverse($left)];
            }
          @endphp
          <div class="dash">DASHBOARD</div><div class="crewrow"><div>CO DRIVER</div><div>TL</div><div>DRIVER</div></div>
          @foreach($rows as [$printedRight, $printedLeft])
            <div class="srow"><div class="blk">@foreach($printedRight as $pos)<div class="seat">{{ $guidebook->seatNumber($pos) }}</div>@endforeach</div><div class="aisle"></div><div class="blk">@foreach($printedLeft as $pos)<div class="seat">{{ $guidebook->seatNumber($pos) }}</div>@endforeach</div></div>
          @endforeach
          @if($back)
            <div class="srow">@foreach(range($seatTotal, $seatTotal - $back + 1) as $pos)<div class="seat">{{ $guidebook->seatNumber($pos) }}</div>@endforeach</div>
          @endif
        @endif
      </div>
      <table class="gb-table gb-names" id="gb-names">
        <colgroup><col style="width:12%"><col style="width:41%"><col style="width:12%"><col style="width:35%"></colgroup>
        <thead><tr><th>NO</th><th>NAMA</th><th>NO</th><th>NAMA</th></tr></thead>
        <tbody>
          @if($nativePrint)
            @php
                $half = (int) ceil($seatTotal / 2);
            @endphp
            @for($pos = 1; $pos <= $half; $pos++)
              @php
                    $other = $pos + $half;
                @endphp
              <tr><td>{{ $guidebook->seatNumber($pos) }}</td><td>{{ $seatNames[$pos - 1] ?? '' }}</td><td>{{ $other <= $seatTotal ? $guidebook->seatNumber($other) : '' }}</td><td>{{ $other <= $seatTotal ? ($seatNames[$other - 1] ?? '') : '' }}</td></tr>
            @endfor
          @endif
        </tbody>
      </table>
    </div>
    <div class="gb-bus-foot">
      <div class="gb-fac-wrap"><b>FASILITAS BUS :</b>
        <div class="gb-fac" data-bind="bus_facilities">@foreach(preg_split('/\r\n|\r|\n/', $guidebook->field('bus_facilities')) as $line)@if(trim($line) !== '')<div>•&nbsp;&nbsp;{{ trim($line) }}</div>@endif @endforeach</div>
      </div>
      <div class="gb-bus-right">
        <img id="gb-bus-photo" class="gb-bus-photo" src="{{ $nativePrint ? $nativeAssets->image($guidebook->field('bus_photo')) : ($guidebook->busPhoto() ?? '') }}" alt="Foto bus" @unless($guidebook->busPhoto()) style="display:none" @endunless>
        <div class="gb-bus-name" data-bind="bus_name">{{ $guidebook->field('bus_name') }}</div>
      </div>
    </div>
  </section>

  {{-- DENAH KAMAR (opsional, tampil bila diisi) --}}
  <section class="gb-page gb-white gb-itin-page" id="gb-rooms-page" @unless($guidebook->roomRows() || $guidebook->field('hotel_name') !== '' || $guidebook->hotelPhoto()) style="display:none" @endunless>
    <div class="gb-itin-head"><span class="gb-itin-dest">DENAH KAMAR</span>
      <span class="gb-itin-sub"><b data-bind="hotel_name">{{ $guidebook->field('hotel_name') }}</b><br><span class="gb-green" data-bind="destination">{{ $guidebook->field('destination') }}</span></span></div>
    <div class="gb-itin-body">
      <div class="gb-ribbon">K A M A R</div>
      <div class="gb-itin-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
      <img id="gb-hotel-photo" class="gb-hotel-photo" src="{{ $nativePrint ? $nativeAssets->image($guidebook->field('hotel_photo')) : ($guidebook->hotelPhoto() ?? '') }}" alt="Foto hotel" @unless($guidebook->hotelPhoto()) style="display:none" @endunless>
      <table class="gb-table gb-rooms" id="gb-rooms">
        <colgroup><col style="width:28%"><col style="width:72%"></colgroup>
        <thead><tr><th>KAMAR</th><th>PENGHUNI</th></tr></thead>
        <tbody>
        @foreach($guidebook->roomRows() as $r)
        <tr><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td></tr>
        @endforeach
        </tbody>
      </table>
      <div class="gb-note">NB : Pembagian kamar dapat berubah menyesuaikan kondisi di lapangan</div>
    </div>
  </section>

  {{-- 8 BACK COVER (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ $nativePrint ? $nativeAssets->image('images/guidebook-fixed/back.jpg') : asset('images/guidebook-fixed/back.jpg') }}" alt="Contact us"></section>
</div>
<style>
.gb-book{font-family:Tahoma,Verdana,Arial,sans-serif;container-type:inline-size;width:100%}
.gb-page{position:relative;overflow:hidden;border-radius:6px;margin:0 auto 22px;width:100%;aspect-ratio:210/297;box-sizing:border-box;page-break-after:always;background:#0D2A4A}
/* Halaman isi minimal setinggi A4 tetapi tumbuh mengikuti isi panjang
   dan pecah halaman saat dicetak, tidak memotong diam-diam. */
.gb-page.gb-white{overflow:visible;aspect-ratio:auto;min-height:141.42cqw}
.gb-table thead{display:table-header-group}
.gb-table tr{break-inside:avoid;page-break-inside:avoid}
.gb-bus-foot,.gb-crew-card{break-inside:avoid;page-break-inside:avoid}
.gb-fixed img{width:100%;height:100%;object-fit:cover;display:block}
/* COVER: latar persis PDF (guidebook-bg.css), teks di koordinat PDF */
.gb-cover{background-size:100% 100%;background-repeat:no-repeat;color:#fff}
.gb-cover-title{position:absolute;left:3%;top:11%;z-index:2;color:#F1B800;font-size:8.8cqw;font-weight:700;line-height:1.04;white-space:pre-line;margin:0;text-transform:uppercase;max-width:60%;text-shadow:2px 3px 4px rgba(0,0,0,.35)}
.gb-cover-sub{position:absolute;left:3.6%;top:24.6%;z-index:2;font-size:3.6cqw;font-weight:700;text-transform:uppercase;max-width:62%;text-shadow:1px 2px 3px rgba(0,0,0,.4)}
.gb-hex{position:absolute;z-index:1}
.gb-hex img{width:100%;height:100%;object-fit:cover;object-position:center;display:block}
.gb-hex1{left:49.9%;top:23.7%;width:50.1%;height:45.5%;clip-path:polygon(28% 0,100% 0,100% 100%,23% 100%,0 50%)}
.gb-hex2{left:53%;top:73.5%;width:38.5%;height:21%;clip-path:polygon(23% 0,77% 0,100% 50%,77% 100%,23% 100%,0 50%)}
.gb-plane-img{position:absolute;left:2%;top:44%;width:19%;z-index:2}
.gb-dest{position:absolute;left:3.6%;top:66.6%;z-index:2;font-size:4.2cqw;font-weight:700;text-transform:uppercase}
.gb-date{position:absolute;left:3.6%;top:70%;z-index:2;color:#FFC000;font-size:4cqw;font-weight:700}
.gb-yellow-band{position:absolute;left:4.5%;top:77.4%;z-index:2;color:#fff;font-size:5cqw;font-weight:700;line-height:1.18;text-shadow:1px 2px 3px rgba(0,0,0,.25)}
/* TATA TERTIB + CREW satu halaman A4 seperti PDF */
.gb-tatib{background:linear-gradient(160deg,#0F2B50,#0A2E52)}
.gb-tatib-img{width:100%;height:61.2%;display:block;object-fit:cover;object-position:top}
.gb-crew-h{position:absolute;left:0;right:0;top:62.3%;color:#FFC000;font-size:5.6cqw;font-weight:700;text-align:center;margin:0}
.gb-crew{position:absolute;left:5%;right:5%;top:68.5%;bottom:1.5%;display:grid;gap:2% 4%;justify-content:center;align-content:start}
.gb-crew-card{text-align:center;color:#fff;min-width:0}
.gb-crew-count-1{grid-template-columns:34%}
.gb-crew-count-2{grid-template-columns:34% 34%}
.gb-crew-count-3{grid-template-columns:repeat(3,29%)}
.gb-crew-count-4{grid-template-columns:repeat(4,21.5%)}
.gb-crew-count-5,.gb-crew-count-6{grid-template-columns:repeat(3,27%)}
.gb-crew-img{height:21cqw;width:100%;object-fit:contain;object-position:bottom center;display:block}
.gb-crew-count-4 .gb-crew-img{height:15cqw}
.gb-crew-count-5 .gb-crew-img,.gb-crew-count-6 .gb-crew-img{height:11cqw}
.gb-crew-photo{font-size:11cqw;line-height:1.1}
.gb-crew-name{background:#FFC000;color:#fff;font-weight:700;font-size:2.7cqw;padding:.7cqw 1.5cqw;margin-top:-1.2cqw;position:relative;clip-path:polygon(4% 0,96% 0,100% 50%,96% 100%,4% 100%,0 50%)}
.gb-crew-count-4 .gb-crew-name,.gb-crew-count-5 .gb-crew-name,.gb-crew-count-6 .gb-crew-name{font-size:2.1cqw}
.gb-crew-phone{color:#FFC000;font-weight:700;font-size:2.3cqw;margin-top:.5cqw}
.gb-crew-role{color:#FFC000;font-weight:700;font-size:2.3cqw}
.gb-crew-count-4 .gb-crew-phone,.gb-crew-count-4 .gb-crew-role,.gb-crew-count-5 .gb-crew-phone,.gb-crew-count-5 .gb-crew-role,.gb-crew-count-6 .gb-crew-phone,.gb-crew-count-6 .gb-crew-role{font-size:1.8cqw}
/* HALAMAN PUTIH: latar persis PDF (logo + ornamen sudut) */
.gb-white{background-color:#F4FAF8;background-size:100% 141.42cqw;background-repeat:no-repeat;color:#0F172A}
.gb-itin-head{display:flex;align-items:center;gap:2cqw;margin:0 8.3% 0 24%;padding-top:15cqw}
.gb-seat-head{margin:0 8.3% 0 21.4%;padding-top:8cqw}
.gb-itin-dest{color:#00AFEF;font-size:4.4cqw;font-weight:700;text-transform:uppercase;text-shadow:1px 2px 2px rgba(0,0,0,.15);white-space:nowrap}
.gb-itin-sub{border-left:3px solid #00AFEF;padding-left:1.5cqw;color:#EC7C30;font-size:2.35cqw;font-weight:700;line-height:1.25}
.gb-green{color:#008000}
.gb-itin-body{margin:0 8.3%}
.gb-ribbon{display:inline-block;background:#00AFEF;color:#fff;font-weight:700;letter-spacing:.55cqw;font-size:2.3cqw;padding:.8cqw 4.5cqw .8cqw 1.6cqw;margin-top:5cqw;clip-path:polygon(0 0,100% 0,92% 100%,0 100%)}
.gb-itin-date{color:#00ACEC;font-weight:700;font-size:2.7cqw;margin-top:3.2cqw}
.gb-itin-route{color:#00ACEC;font-weight:700;font-size:1.9cqw;margin:.6cqw 0 2.2cqw}
.gb-table{width:100%;border-collapse:collapse;font-size:1.9cqw;table-layout:fixed}
.gb-table th{background:#00AFEF;color:#fff;padding:.75cqw 1cqw;text-align:center;font-size:1.9cqw}
.gb-table td{border:1px solid #00AFEF;padding:.82cqw 1cqw;color:#0F172A;background:rgba(255,255,255,.65);white-space:normal;overflow-wrap:break-word;vertical-align:top;line-height:1.25}
.gb-note{white-space:pre-line;font-weight:700;margin-top:3cqw;font-size:1.7cqw}
.gb-seat-wrap{display:flex;gap:2.5%;align-items:flex-start;margin:2.5cqw 7.5% 0 8.5%}
.gb-bus-box{flex:0 0 43%;border:1.5px solid #00AFEF;padding:1.2cqw;background:rgba(255,255,255,.65);box-sizing:border-box}
.gb-bus-box .dash{text-align:center;font-weight:700;border:1.5px solid #00AFEF;padding:.6cqw;margin-bottom:1.6cqw;font-size:1.7cqw}
.gb-bus-box .crewrow{display:flex;gap:1cqw;margin-bottom:1.8cqw}
.gb-bus-box .crewrow div{flex:1;border:1.5px solid #00AFEF;text-align:center;font-weight:700;padding:1.6cqw .2cqw;font-size:1.55cqw}
.gb-bus-box .srow{display:flex;gap:1cqw;margin-bottom:1.05cqw}
.gb-bus-box .blk{flex:1;display:flex;gap:.6cqw}.gb-bus-box .aisle{width:3cqw}
.gb-bus-box .seat{flex:1;border:1.5px solid #00AFEF;text-align:center;font-weight:700;padding:.72cqw 0;font-size:1.7cqw}
.gb-names{flex:1}.gb-names th{font-size:1.8cqw;padding:.6cqw}.gb-names td{padding:.3cqw .8cqw;font-size:1.6cqw;line-height:1.2}
.gb-bus-foot{position:relative;min-height:24cqw;margin-top:2cqw}
.gb-fac-wrap{position:absolute;left:31%;bottom:4cqw;font-size:1.9cqw}
.gb-fac{margin-left:2.2cqw;font-weight:400;line-height:1.45}
.gb-bus-right{position:absolute;right:0;bottom:2.5cqw;width:52%;text-align:center}
.gb-bus-photo{width:100%;height:19cqw;object-fit:contain;object-position:bottom center;display:block}
.gb-bus-name{background:#FFC000;color:#fff;font-weight:700;font-size:3.3cqw;padding:1cqw 3cqw;margin:-2.2cqw 6% 0;position:relative;clip-path:polygon(4% 0,96% 0,100% 50%,96% 100%,4% 100%,0 50%)}
.gb-hotel-photo{width:100%;height:32cqw;object-fit:cover;object-position:center;display:block;margin:2cqw 0}
.gb-rooms td{padding:1.1cqw 1.5cqw;font-size:2cqw}
@media print{.gb-page{border-radius:0;margin:0;width:210mm;height:296mm;aspect-ratio:auto}.gb-page.gb-white{height:auto;min-height:296mm;overflow:visible}@page{size:A4 portrait;margin:0}body{margin:0}*{print-color-adjust:exact;-webkit-print-color-adjust:exact}}
</style>
@if($nativePrint)
<style>{!! $nativeAssets->css() !!}</style>
@else
<link rel="stylesheet" href="{{ asset('css/guidebook-bg.css') }}">
<script>
(function(){
  var total = {{ $guidebook->totalSeats() }};
  var names = @json($guidebook->participantNames());
  var cfg = @json($guidebook->seatConfig());
  function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
  function num(pos){ return cfg.start + pos - 1; }
  function renderSeats(){
    var bus=document.getElementById('gb-bus'); if(!bus) return;
    var html='<div class="dash">DASHBOARD</div><div class="crewrow"><div>CO DRIVER</div><div>TL</div><div>DRIVER</div></div>';
    var rows=[]; var n=1;
    // Nomor kursi bisa disesuaikan per bus: nomor awal, kursi
    // kiri/kanan lorong, baris belakang menyatu (PDF contoh
    // 51 50 49 48 47, baris di atasnya sisa di sisi kanan).
    var back = (cfg.back>0 && total>cfg.back) ? cfg.back : 0;
    var mainTotal = total - back;
    while(n<=mainTotal){ var left=[],right=[];
      for(var i=0;i<cfg.left&&n<=mainTotal;i++) left.push(n++);
      for(var j=0;j<cfg.right&&n<=mainTotal;j++) right.push(n++);
      if(!left.length && !right.length) break;
      rows.push([left,right]); }
    if(back){ var b=[]; for(var k=total;k>total-back;k--) b.push(k); rows.push([b,[]]); }
    rows.forEach(function(r,idx){
      if(idx===rows.length-1 && back){
        html+='<div class="srow">'+r[0].map(function(s){return '<div class="seat">'+num(s)+'</div>'}).join('')+'</div>';
      } else {
        html+='<div class="srow"><div class="blk">'+r[1].slice().reverse().map(function(s){return '<div class="seat">'+num(s)+'</div>'}).join('')+'</div><div class="aisle"></div><div class="blk">'+r[0].slice().reverse().map(function(s){return '<div class="seat">'+num(s)+'</div>'}).join('')+'</div></div>';
      }
    });
    bus.innerHTML=html;
    var tb=document.querySelector('#gb-names tbody'); var half=Math.ceil(total/2); var out='';
    for(var i=1;i<=half;i++){ var j=i+half;
      out+='<tr><td>'+num(i)+'</td><td>'+esc(names[i-1]||'')+'</td><td>'+(j<=total?num(j):'')+'</td><td>'+esc(names[j-1]||'')+'</td></tr>'; }
    tb.innerHTML=out;
  }
  window.gbRenderSeats=function(t,nm,c){ total=t||total; names=nm||names; if(c) cfg=c; renderSeats(); };
  renderSeats();
})();
</script>

@endif
