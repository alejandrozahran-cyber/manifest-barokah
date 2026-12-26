{{-- Desain ditiru dari PDF contoh buku panduan peserta (8 halaman A4).
     Halaman tetap (About/doa/tata tertib/back cover) memakai gambar persis
     PDF contoh di images/guidebook-fixed, tidak bisa diganti admin. --}}
<div class="gb-book" id="gb-preview">
  {{-- 1 COVER --}}
  <section class="gb-page gb-cover">
    <img class="gb-logo-img" src="{{ asset('images/guidebook-fixed/logo-barokah.png') }}" alt="Barokah tour and travel" onerror="this.style.display='none'">
    <div class="gb-pt">PT. BINA BAROKAH SEJAHTERA</div>
    <div class="gb-waves">〰〰〰〰<br>〰〰〰〰</div>
    <h1 class="gb-cover-title" data-bind="cover_title">{{ $guidebook->field('cover_title') }}</h1>
    <div class="gb-cover-sub" data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</div>
    <div class="gb-hex gb-hex1"><img id="gb-cover-photo-1" src="{{ $guidebook->coverPhoto(1) ?? '' }}" alt="" @unless($guidebook->coverPhoto(1)) style="display:none" @endunless></div>
    <div class="gb-plane">✈</div>
    <div class="gb-dest" data-bind="destination">{{ $guidebook->field('destination') }}</div>
    <div class="gb-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
    <div class="gb-yellow-band">BUKU PANDUAN<br>PESERTA</div>
    <div class="gb-hex gb-hex2"><img id="gb-cover-photo-2" src="{{ $guidebook->coverPhoto(2) ?? '' }}" alt="" @unless($guidebook->coverPhoto(2)) style="display:none" @endunless></div>
    <div class="gb-waves bottom">〰〰〰<br>〰〰〰</div>
  </section>

  {{-- 2 ABOUT / SERVICE (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ asset('images/guidebook-fixed/about.jpg') }}" alt="About Us dan Our Service"></section>
  {{-- 3 DOA (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ asset('images/guidebook-fixed/doa1.jpg') }}" alt="Doa bepergian jauh dan tata cara shalat jamak"></section>
  {{-- 4 DOA QASHAR (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ asset('images/guidebook-fixed/doa2.jpg') }}" alt="Tata cara shalat jamak takdim dan takhir dengan qashar"></section>

  {{-- 5 TATA TERTIB (tetap) + CREW (bisa diganti) --}}
  <section class="gb-page gb-tatib">
    <img class="gb-tatib-img" src="{{ asset('images/guidebook-fixed/tatib.jpg') }}" alt="Tata tertib">
    <h2 class="gb-crew-h">CREW ON DUTY</h2>
    <div class="gb-crew gb-crew-count-{{ max(1, min(6, count($guidebook->crewRows()))) }}" id="gb-crew">
      @foreach($guidebook->crewRows() as $i => $c)
      <div class="gb-crew-card">
        @if($guidebook->crewPhoto($i))<img class="gb-crew-img" src="{{ $guidebook->crewPhoto($i) }}" alt="{{ $c[0] }}">@else<div class="gb-crew-photo">👤</div>@endif
        <div class="gb-crew-name">{{ $c[0] }}</div><div class="gb-crew-phone">{{ $c[1] }}</div><div class="gb-crew-role">{{ $c[2] }}</div>
      </div>
      @endforeach
    </div>
  </section>

  {{-- 6 ITINERARY --}}
  <section class="gb-page gb-white">
    <img class="gb-logo-img small" src="{{ asset('images/guidebook-fixed/logo-barokah.png') }}" alt="Barokah tour and travel" onerror="this.style.display='none'">
    <div class="gb-itin-head"><span class="gb-itin-dest" data-bind="destination">{{ $guidebook->field('destination') }}</span>
      <span class="gb-itin-sub"><b data-bind="itinerary_title">{{ $guidebook->field('itinerary_title') }}</b><br><span class="gb-green" data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</span></span></div>
    <div class="gb-ribbon">I T I N E R A R Y</div>
    <div class="gb-itin-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
    <div class="gb-itin-route" data-bind="itinerary_route">{{ $guidebook->field('itinerary_route') }}</div>
    <table class="gb-table" id="gb-itinerary">
      <thead><tr><th>WAKTU</th><th>AGENDA</th><th>KETERANGAN</th></tr></thead>
      <tbody>
      @foreach($guidebook->itineraryRows() as $r)
      <tr><td>{{ $r[0] }}</td><td>{{ $r[1] }}</td><td>{{ $r[2] }}</td></tr>
      @endforeach
      </tbody>
    </table>
    <div class="gb-note" data-bind="itinerary_note">{{ $guidebook->field('itinerary_note') }}</div>
  </section>

  {{-- 7 DENAH DUDUK --}}
  <section class="gb-page gb-white">
    <img class="gb-logo-img small" src="{{ asset('images/guidebook-fixed/logo-barokah.png') }}" alt="Barokah tour and travel" onerror="this.style.display='none'">
    <div class="gb-itin-head"><span class="gb-itin-dest">DENAH DUDUK</span>
      <span class="gb-itin-sub"><b>Privat Trip</b><br><span class="gb-green" data-bind="destination">{{ $guidebook->field('destination') }}</span></span></div>
    <div class="gb-seat-wrap">
      <div class="gb-bus-box" id="gb-bus"></div>
      <table class="gb-table gb-names" id="gb-names">
        <colgroup><col style="width:11%"><col style="width:39%"><col style="width:11%"><col style="width:39%"></colgroup>
        <thead><tr><th>NO</th><th>NAMA</th><th>NO</th><th>NAMA</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
    <div class="gb-bus-foot">
      <div><b>FASILITAS BUS :</b><div class="gb-fac" data-bind="bus_facilities">{{ $guidebook->field('bus_facilities') }}</div></div>
      <div class="gb-bus-right">
        <img id="gb-bus-photo" class="gb-bus-photo" src="{{ $guidebook->busPhoto() ?? '' }}" alt="Foto bus" @unless($guidebook->busPhoto()) style="display:none" @endunless>
        <div class="gb-bus-name" data-bind="bus_name">{{ $guidebook->field('bus_name') }}</div>
      </div>
    </div>
  </section>

  {{-- DENAH KAMAR (opsional, tampil bila diisi) --}}
  <section class="gb-page gb-white" id="gb-rooms-page" @unless($guidebook->roomRows() || $guidebook->field('hotel_name') !== '' || $guidebook->hotelPhoto()) style="display:none" @endunless>
    <img class="gb-logo-img small" src="{{ asset('images/guidebook-fixed/logo-barokah.png') }}" alt="Barokah tour and travel">
    <div class="gb-itin-head"><span class="gb-itin-dest">DENAH KAMAR</span>
      <span class="gb-itin-sub"><b data-bind="hotel_name">{{ $guidebook->field('hotel_name') }}</b><br><span class="gb-green" data-bind="destination">{{ $guidebook->field('destination') }}</span></span></div>
    <div class="gb-ribbon">K A M A R</div>
    <div class="gb-itin-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
    <img id="gb-hotel-photo" class="gb-hotel-photo" src="{{ $guidebook->hotelPhoto() ?? '' }}" alt="Foto hotel" @unless($guidebook->hotelPhoto()) style="display:none" @endunless>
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
  </section>

  {{-- 8 BACK COVER (tetap) --}}
  <section class="gb-page gb-fixed"><img src="{{ asset('images/guidebook-fixed/back.jpg') }}" alt="Contact us"></section>
</div>
<style>
.gb-book{font-family:Poppins,Arial,sans-serif;container-type:inline-size;width:100%}
.gb-page{position:relative;overflow:hidden;border-radius:6px;margin:0 auto 22px;width:100%;aspect-ratio:210/297;box-sizing:border-box;page-break-after:always;background:#0D2A4A}
/* Halaman isi (itinerary/denah duduk/denah kamar/tata tertib+crew)
   minimal setinggi A4 tetapi TUMBUH mengikuti isi panjang (80 kursi,
   itinerary panjang, 6 crew) dan pecah halaman saat dicetak, tidak
   memotong diam-diam. Cover & halaman gambar tetap terkunci A4. */
.gb-page.gb-white,.gb-page.gb-tatib{overflow:visible;aspect-ratio:auto;min-height:141.4cqw}
.gb-table thead{display:table-header-group}
.gb-table tr{break-inside:avoid;page-break-inside:avoid}
.gb-bus-foot,.gb-crew-card{break-inside:avoid;page-break-inside:avoid}
.gb-fixed img{width:100%;height:100%;object-fit:cover;display:block}
.gb-cover{background:linear-gradient(100deg,#0B2C4E 0%,#103665 45%,#195579 100%);color:#fff;padding:4% 5%}
.gb-logo-img{width:32%;height:auto;object-fit:contain}
.gb-logo-img.small{width:28%}
.gb-pt{font-size:1.7cqw;font-weight:700;letter-spacing:.4px;margin-top:2px}
.gb-waves{position:absolute;top:10%;right:4%;color:#F2B800;font-size:2.6cqw;line-height:1.1;letter-spacing:3px}
.gb-waves.bottom{top:auto;bottom:2%;right:auto;left:3%;color:#2E7FB8;font-size:2.2cqw}
.gb-cover-title{color:#F2B800;font-size:9.5cqw;font-weight:800;line-height:.98;white-space:pre-line;margin:6% 0 1%;text-transform:uppercase;max-width:62%;text-shadow:2px 3px 4px rgba(0,0,0,.35)}
.gb-cover-sub{font-size:3.6cqw;font-weight:800;text-transform:uppercase;max-width:58%;text-shadow:1px 2px 3px rgba(0,0,0,.4)}
.gb-hex{position:absolute;right:-4%;background:#fff;padding:1.6cqw;clip-path:polygon(25% 0,75% 0,100% 50%,75% 100%,25% 100%,0 50%)}
.gb-hex img{width:100%;height:100%;object-fit:cover;object-position:center;display:block;clip-path:polygon(25% 0,75% 0,100% 50%,75% 100%,25% 100%,0 50%);image-rendering:auto}
.gb-hex1{top:23%;width:62%;height:42%}
.gb-hex2{bottom:3%;width:50%;height:26%}
.gb-plane{font-size:6cqw;margin:14% 0 10% 12%;transform:rotate(18deg)}
.gb-dest{font-size:4.2cqw;font-weight:800;text-transform:uppercase}
.gb-date{color:#F2B800;font-size:3.3cqw;margin-bottom:3%}
.gb-yellow-band{position:absolute;left:0;bottom:8%;background:linear-gradient(90deg,#F7BE00,#FFCC21);color:#fff;font-size:4.8cqw;font-weight:800;line-height:1.18;padding:3% 5%;width:52%;text-shadow:1px 2px 3px rgba(0,0,0,.25)}
.gb-tatib{background:linear-gradient(160deg,#0B2C4E,#072F52);padding:0;display:flex;flex-direction:column}
.gb-tatib-img{width:100%;display:block;object-fit:cover}
.gb-crew-h{color:#FFD23F;font-size:6.5cqw;font-weight:800;text-align:center;margin:1% 0}
.gb-crew{display:grid;gap:3% 4%;justify-content:center;padding:0 6% 3%;flex:1;align-items:start;align-content:start}
.gb-crew-card{text-align:center;color:#fff;min-width:0}
.gb-crew-count-1{grid-template-columns:38%}
.gb-crew-count-2{grid-template-columns:38% 38%}
.gb-crew-count-3{grid-template-columns:repeat(3,29%)}
.gb-crew-count-4{grid-template-columns:repeat(4,21.5%)}
.gb-crew-count-5,.gb-crew-count-6{grid-template-columns:repeat(3,27%)}
.gb-crew-count-4 .gb-crew-img{height:19cqw}
.gb-crew-count-5 .gb-crew-img,.gb-crew-count-6 .gb-crew-img{height:16cqw}
.gb-crew-count-4 .gb-crew-name{font-size:2.2cqw}
.gb-crew-count-5 .gb-crew-name,.gb-crew-count-6 .gb-crew-name{font-size:2.3cqw}
.gb-crew-count-4 .gb-crew-phone,.gb-crew-count-4 .gb-crew-role{font-size:1.9cqw}
.gb-crew-img{height:26cqw;width:100%;object-fit:cover;object-position:top center;filter:drop-shadow(0 0 18px rgba(0,170,255,.55))}
.gb-crew-photo{font-size:14cqw;line-height:1.1}
.gb-crew-name{background:#F7BE00;color:#fff;font-weight:800;font-size:3cqw;padding:1cqw 2cqw;clip-path:polygon(4% 0,96% 0,100% 50%,96% 100%,4% 100%,0 50%)}
.gb-crew-phone{color:#F2B800;font-weight:800;font-size:2.4cqw;margin-top:6px}
.gb-crew-role{color:#F2B800;font-weight:800;font-size:2.3cqw}
.gb-white{background:#F4FAF8;color:#0F172A;padding:3.5% 6%}
.gb-itin-head{display:flex;align-items:center;gap:2cqw;margin:5% 0 3%}
.gb-itin-dest{color:#00ADED;font-size:5.8cqw;font-weight:800;text-transform:uppercase;text-shadow:1px 2px 2px rgba(0,0,0,.15)}
.gb-itin-sub{border-left:3px solid #00ADED;padding-left:1.5cqw;color:#E67E22;font-size:2.4cqw;font-weight:700;line-height:1.25}
.gb-green{color:#0B8A2A}
.gb-ribbon{display:inline-block;background:#00ADED;color:#fff;font-weight:800;letter-spacing:.9cqw;font-size:2.5cqw;padding:1cqw 5cqw 1cqw 2cqw;clip-path:polygon(0 0,100% 0,90% 100%,0 100%)}
.gb-itin-date{color:#00ADED;font-weight:800;font-size:2.6cqw;margin-top:3%}
.gb-itin-route{color:#00ADED;font-weight:700;font-size:2.1cqw;margin-bottom:2.5%}
.gb-table{width:100%;border-collapse:collapse;font-size:2cqw;table-layout:fixed}
.gb-table th{background:#00ADED;color:#fff;padding:1.2cqw;text-align:center}
.gb-table td{border:1px solid #00ADED;padding:1.1cqw 1.5cqw;color:#0F172A;background:#fff;white-space:normal;overflow-wrap:break-word;vertical-align:top}
.gb-note{white-space:pre-line;font-weight:800;margin-top:3%;font-size:1.9cqw}
.gb-seat-wrap{display:flex;gap:3%;align-items:flex-start}
.gb-bus-box{flex:0 0 44%;border:1.5px solid #00ADED;padding:1.2cqw;background:#fff;box-sizing:border-box}
.gb-bus-box .dash{text-align:center;font-weight:700;border:1.5px solid #00ADED;padding:.6cqw;margin-bottom:1.4cqw;font-size:1.8cqw}
.gb-bus-box .crewrow{display:flex;gap:1cqw;margin-bottom:1.4cqw}
.gb-bus-box .crewrow div{flex:1;border:1.5px solid #00ADED;text-align:center;font-weight:700;padding:1.4cqw .2cqw;font-size:1.6cqw}
.gb-bus-box .srow{display:flex;gap:1cqw;margin-bottom:1.1cqw}
.gb-bus-box .blk{flex:1;display:flex;gap:.6cqw}.gb-bus-box .aisle{width:3cqw}
.gb-bus-box .seat{flex:1;border:1.5px solid #00ADED;text-align:center;font-weight:700;padding:.9cqw 0;font-size:1.8cqw}
.gb-names{flex:1}.gb-names td{padding:.55cqw 1cqw;font-size:1.75cqw}
.gb-bus-foot{display:flex;justify-content:space-between;align-items:flex-end;margin-top:4%}
.gb-fac{white-space:pre-line;margin-left:2cqw;font-weight:600;font-size:2cqw}
.gb-hotel-photo{width:100%;height:26cqw;object-fit:cover;display:block;margin:2cqw 0}.gb-bus-right{text-align:center;flex:0 0 46%}.gb-bus-photo{width:100%;height:17cqw;object-fit:cover;display:block;margin-bottom:1cqw}.gb-rooms td{white-space:normal;padding:1.4cqw 1.8cqw;font-size:2.2cqw}.gb-bus-name{background:#F7BE00;color:#fff;font-weight:800;font-size:3.3cqw;padding:1.2cqw 4cqw;clip-path:polygon(4% 0,96% 0,100% 50%,96% 100%,4% 100%,0 50%)}
@media print{.gb-page{border-radius:0;margin:0;width:210mm;height:296mm;aspect-ratio:auto}.gb-page.gb-white,.gb-page.gb-tatib{height:auto;min-height:296mm;overflow:visible}@page{size:A4 portrait;margin:0}body{margin:0}*{print-color-adjust:exact;-webkit-print-color-adjust:exact}}
</style>
<script>
(function(){
  var total = {{ (int) $guidebook->field('total_seats') ?: 51 }};
  var names = @json($guidebook->participantNames());
  function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]})}
  function renderSeats(){
    var bus=document.getElementById('gb-bus'); if(!bus) return;
    var html='<div class="dash">DASHBOARD</div><div class="crewrow"><div>CO DRIVER</div><div>TL</div><div>DRIVER</div></div>';
    var rows=[]; var n=1;
    while(n<=total){ var left=[],right=[];
      for(var i=0;i<2&&n<=total;i++) left.push(n++);
      for(var j=0;j<2&&n<=total;j++) right.push(n++);
      rows.push([left,right]); }
    rows.forEach(function(r,idx){
      if(idx===rows.length-1 && r[0].length+r[1].length>=4){
        html+='<div class="srow">'+r[0].concat(r[1]).map(function(s){return '<div class="seat">'+s+'</div>'}).join('')+'</div>';
      } else {
        html+='<div class="srow"><div class="blk">'+r[1].slice().reverse().map(function(s){return '<div class="seat">'+s+'</div>'}).join('')+'</div><div class="aisle"></div><div class="blk">'+r[0].slice().reverse().map(function(s){return '<div class="seat">'+s+'</div>'}).join('')+'</div></div>';
      }
    });
    bus.innerHTML=html;
    var tb=document.querySelector('#gb-names tbody'); var half=Math.ceil(total/2); var out='';
    for(var i=1;i<=half;i++){ var j=i+half;
      out+='<tr><td>'+i+'</td><td>'+esc(names[i-1]||'')+'</td><td>'+(j<=total?j:'')+'</td><td>'+esc(names[j-1]||'')+'</td></tr>'; }
    tb.innerHTML=out;
  }
  window.gbRenderSeats=function(t,nm){ total=t||total; names=nm||names; renderSeats(); };
  renderSeats();
})();
</script>
