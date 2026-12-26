{{-- Tampilan meniru PDF buku panduan peserta Barokah: cover navy-kuning,
     about/service, doa kuning, tata tertib+crew, itinerary, denah, back cover. --}}
<div class="gb-book" id="gb-preview">
  {{-- COVER --}}
  <section class="gb-page gb-cover">
    <div class="gb-logo">Barokah <span>tour and travel</span><small>PT. BINA BAROKAH SEJAHTERA</small></div>
    <div class="gb-waves">≋≋≋</div>
    <h1 class="gb-cover-title" data-bind="cover_title">{{ $guidebook->field('cover_title') }}</h1>
    <div class="gb-cover-sub" data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</div>
    <div class="gb-hex gb-hex1"></div>
    <div class="gb-plane">✈</div>
    <div class="gb-dest" data-bind="destination">{{ $guidebook->field('destination') }}</div>
    <div class="gb-date" data-bind="date_text">{{ $guidebook->field('date_text') }}</div>
    <div class="gb-yellow-band">BUKU PANDUAN<br>PESERTA</div>
    <div class="gb-hex gb-hex2"></div>
  </section>

  {{-- ABOUT / SERVICE --}}
  <section class="gb-page gb-navy">
    <h2 class="gb-yellow-h">ABOUT US</h2>
    <div class="gb-yellow-text" data-bind="about">{{ $guidebook->field('about') }}</div>
    <h2 class="gb-yellow-h">OUR SERVICE</h2>
    <div class="gb-yellow-text" data-bind="service">{{ $guidebook->field('service') }}</div>
  </section>

  {{-- DOA --}}
  <section class="gb-page gb-prayer-wrap">
    <div class="gb-logo dark">Barokah <span>tour and travel</span></div>
    <div class="gb-prayer" data-bind="prayer">{{ $guidebook->field('prayer') }}</div>
  </section>

  {{-- TATA TERTIB + CREW --}}
  <section class="gb-page gb-navy">
    <div class="gb-logo">Barokah <span>tour and travel</span></div>
    <h2 class="gb-yellow-h center">TATA TERTIB</h2>
    <div class="gb-yellow-text" data-bind="rules">{{ $guidebook->field('rules') }}</div>
    <h2 class="gb-yellow-h center">CREW ON DUTY</h2>
    <div class="gb-crew" id="gb-crew">
      @foreach($guidebook->crewRows() as $c)
      <div class="gb-crew-card"><div class="gb-crew-photo">👤</div><div class="gb-crew-name">{{ $c[0] }}</div><div>{{ $c[1] }}</div><div class="gb-crew-role">{{ $c[2] }}</div></div>
      @endforeach
    </div>
  </section>

  {{-- ITINERARY --}}
  <section class="gb-page gb-white">
    <div class="gb-logo dark">Barokah <span>tour and travel</span></div>
    <div class="gb-itin-head"><span class="gb-itin-dest" data-bind="destination">{{ $guidebook->field('destination') }}</span>
      <span class="gb-itin-sub"><b data-bind="itinerary_title">{{ $guidebook->field('itinerary_title') }}</b><br><span data-bind="cover_subtitle">{{ $guidebook->field('cover_subtitle') }}</span></span></div>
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

  {{-- DENAH DUDUK + PESERTA --}}
  <section class="gb-page gb-white">
    <div class="gb-logo dark">Barokah <span>tour and travel</span></div>
    <div class="gb-itin-head"><span class="gb-itin-dest">DENAH DUDUK</span>
      <span class="gb-itin-sub"><b>Privat Trip</b><br><span data-bind="destination">{{ $guidebook->field('destination') }}</span></span></div>
    <div class="gb-seat-wrap">
      <div class="gb-bus-box" id="gb-bus"></div>
      <table class="gb-table gb-names" id="gb-names">
        <thead><tr><th>NO</th><th>NAMA</th><th>NO</th><th>NAMA</th></tr></thead>
        <tbody></tbody>
      </table>
    </div>
    <div class="gb-bus-foot">
      <div><b>FASILITAS BUS :</b><div class="gb-fac" data-bind="bus_facilities">{{ $guidebook->field('bus_facilities') }}</div></div>
      <div class="gb-bus-name" data-bind="bus_name">{{ $guidebook->field('bus_name') }}</div>
    </div>
  </section>

  <div id="gb-sections">
  @foreach($guidebook->sections() as $s)
  <section class="gb-page gb-navy"><h2 class="gb-yellow-h">{{ $s['heading'] ?? '' }}</h2><div class="gb-yellow-text">{{ $s['body'] ?? '' }}</div></section>
  @endforeach
  </div>

  {{-- BACK COVER --}}
  <section class="gb-page gb-navy gb-back">
    <div class="gb-logo big">Barokah <span>tour and travel</span></div>
    <h2 class="gb-contact-h">CONTACT <span>US</span></h2>
    <div class="gb-contacts" data-bind="contacts">{{ $guidebook->field('contacts') }}</div>
    <div class="gb-thanks" data-bind="closing">{{ $guidebook->field('closing') }}</div>
  </section>
</div>
<style>
.gb-book{font-family:Poppins,Arial,sans-serif}
.gb-page{position:relative;overflow:hidden;border-radius:10px;padding:34px 38px;margin:0 auto 22px;max-width:760px;min-height:980px;box-sizing:border-box;page-break-after:always}
.gb-cover,.gb-navy{background:linear-gradient(160deg,#0B4A7D 0%,#072F52 55%,#052540 100%);color:#fff}
.gb-white{background:#F4FAFD;color:#0F172A}
.gb-logo{font-weight:800;font-style:italic;font-size:30px;color:#fff;line-height:1}
.gb-logo span{font-size:13px;color:#7ED957;font-style:normal}
.gb-logo small{display:block;font-size:10px;font-style:normal;letter-spacing:1px}
.gb-logo.dark{color:#0B4A7D}.gb-logo.big{font-size:52px;text-align:center;margin-top:120px}
.gb-waves{color:#FFBC11;font-size:28px;text-align:right;letter-spacing:2px}
.gb-cover-title{color:#FFBC11;font-size:64px;font-weight:800;line-height:1.02;white-space:pre-line;margin:34px 0 8px;text-transform:uppercase}
.gb-cover-sub{font-size:25px;font-weight:700;text-transform:uppercase}
.gb-hex{position:absolute;right:-30px;width:330px;height:300px;background:linear-gradient(135deg,#BFE6FA,#5DB9EC);border:10px solid #fff;clip-path:polygon(25% 0,75% 0,100% 50%,75% 100%,25% 100%,0 50%)}
.gb-hex1{top:210px}.gb-hex2{bottom:26px;width:270px;height:250px;background:linear-gradient(135deg,#FFE4E6,#FFBC11)}
.gb-plane{font-size:44px;margin:150px 0 90px 60px;transform:rotate(18deg)}
.gb-dest{font-size:30px;font-weight:700;text-transform:uppercase}
.gb-date{color:#FFBC11;font-size:24px;margin-bottom:18px}
.gb-yellow-band{background:#FFBC11;color:#fff;font-size:34px;font-weight:800;line-height:1.15;padding:22px 26px;margin:0 -38px;width:62%}
.gb-yellow-h{color:#FFD23F;font-size:42px;font-weight:800;margin:26px 0 14px}
.gb-yellow-h.center{text-align:center}
.gb-yellow-text{color:#FFE9A8;white-space:pre-line;line-height:1.65;font-size:16.5px}
.gb-prayer-wrap{background:#072F52}
.gb-prayer{background:linear-gradient(180deg,#FFC61A,#FFB300);color:#1A1A1A;border-radius:16px;padding:30px;white-space:pre-line;line-height:1.65;font-size:16.5px;margin-top:18px}
.gb-crew{display:flex;gap:30px;justify-content:center;margin-top:10px;flex-wrap:wrap}
.gb-crew-card{text-align:center;color:#fff}
.gb-crew-photo{font-size:110px;line-height:1.1}
.gb-crew-name{background:#FFBC11;color:#072F52;font-weight:800;font-size:21px;padding:7px 26px;clip-path:polygon(6% 0,94% 0,100% 50%,94% 100%,6% 100%,0 50%)}
.gb-crew-role{color:#FFD23F;font-weight:700}
.gb-itin-head{display:flex;align-items:center;gap:14px;margin:26px 0 10px}
.gb-itin-dest{color:#00AAFF;font-size:40px;font-weight:800;text-transform:uppercase}
.gb-itin-sub{border-left:3px solid #00AAFF;padding-left:12px;color:#E67E22;font-size:17px}
.gb-ribbon{display:inline-block;background:#00AAFF;color:#fff;font-weight:800;letter-spacing:6px;padding:7px 34px 7px 16px;clip-path:polygon(0 0,100% 0,92% 100%,0 100%)}
.gb-itin-date{color:#00AAFF;font-weight:700;font-size:19px;margin-top:14px}
.gb-itin-route{color:#00AAFF;font-weight:600;margin-bottom:12px}
.gb-table{width:100%;border-collapse:collapse;font-size:15px}
.gb-table th{background:#00AAFF;color:#fff;padding:9px;text-align:center}
.gb-table td{border:1px solid #7FB8D8;padding:7px 10px;color:#0F172A}
.gb-table tbody tr:nth-child(even){background:#E6F7FF}
.gb-note{white-space:pre-line;font-weight:700;margin-top:16px;font-size:14px}
.gb-seat-wrap{display:flex;gap:18px;align-items:flex-start}
.gb-bus-box{flex:0 0 42%;border:2px solid #7FB8D8;padding:12px;background:#fff}
.gb-bus-box .dash{text-align:center;font-weight:700;border:1.5px solid #5B7A8A;padding:6px;margin-bottom:10px}
.gb-bus-box .crewrow{display:flex;gap:8px;margin-bottom:10px}
.gb-bus-box .crewrow div{flex:1;border:1.5px solid #5B7A8A;text-align:center;font-weight:700;padding:10px 2px;font-size:13px}
.gb-bus-box .srow{display:flex;gap:8px;margin-bottom:8px}
.gb-bus-box .blk{flex:1;display:flex;gap:6px}.gb-bus-box .aisle{width:26px}
.gb-bus-box .seat{flex:1;border:1.5px solid #5B7A8A;text-align:center;font-weight:700;padding:7px 0}
.gb-names{flex:1}.gb-names td{padding:4.5px 8px;font-size:13.5px}
.gb-bus-foot{display:flex;justify-content:space-between;align-items:flex-end;margin-top:22px}
.gb-fac{white-space:pre-line;margin-left:16px}
.gb-bus-name{background:#FFBC11;color:#fff;font-weight:800;font-size:24px;padding:10px 30px;clip-path:polygon(6% 0,94% 0,100% 50%,94% 100%,6% 100%,0 50%)}
.gb-back{text-align:center}
.gb-contact-h{font-size:38px;margin-top:90px}.gb-contact-h span{color:#FFBC11}
.gb-contacts{white-space:pre-line;line-height:1.9;font-size:17px}
.gb-thanks{font-size:44px;font-style:italic;margin-top:80px}
@media print{.gb-page{border-radius:0;margin:0;max-width:none;min-height:auto;height:100vh}@page{size:A4 portrait;margin:0}body{margin:0}}
</style>
<script>
(function(){
  var total = {{ (int) $guidebook->field('total_seats') ?: 51 }};
  var names = @json($guidebook->participantNames());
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
      out+='<tr><td>'+i+'</td><td>'+(names[i-1]||'')+'</td><td>'+(j<=total?j:'')+'</td><td>'+(names[j-1]||'')+'</td></tr>'; }
    tb.innerHTML=out;
  }
  window.gbRenderSeats=function(t,nm){ total=t||total; names=nm||names; renderSeats(); };
  renderSeats();
})();
</script>
