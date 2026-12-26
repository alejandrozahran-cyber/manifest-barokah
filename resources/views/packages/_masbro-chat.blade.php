{{-- Panel chat Elena Travel ✈️: tampil mencolok di daftar, baru, edit, dan detail paket.
     Variabel: $chatUrl (endpoint POST), $aiConfigured, $chatMessages (opsional),
     $chatHint (opsional). Harga tetap hanya dari Harga Vendor; hitungan server. --}}
<section class="card elena-chat" id="elena-chat" aria-label="Chat Elena Travel ✈️"
    style="border:2px solid var(--azure);background:linear-gradient(150deg,#EAF7FF,#FFFFFF 55%,#FFF7E0)">
    <div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap">
        <div class="elena-avatar-wrap" aria-hidden="true">
            <img class="elena-avatar" src="{{ asset('images/elena-travel.svg') }}" alt="" width="384" height="384" loading="lazy" decoding="async">
            <span class="elena-online"></span>
        </div>
        <div style="flex:1 1 220px;min-width:0">
            <h2 style="margin:0">Chat Elena Travel ✈️</h2>
            <p class="muted" style="margin:4px 0 0">{{ $chatHint ?? 'Minta Elena menyusun paket baru atau merevisi paket ini. Contoh: “Buatkan paket Pahawang 3H1M 38 orang dari Jakarta”. Harga hanya dari Harga Vendor, hitungan dihitung server.' }}
            @if(empty($aiConfigured))<br><strong>AI belum dikonfigurasi:</strong> isi GEMINI_API_KEYS, GROQ_API_KEYS, atau OPENROUTER_API_KEYS di .env server.@endif</p>
        </div>
    </div>

    <div id="chat-log" style="display:flex;flex-direction:column;gap:8px;margin:14px 0;max-height:420px;overflow-y:auto">
        @forelse($chatMessages ?? [] as $m)
            <div style="max-width:88%;padding:10px 14px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere;
                {{ ($m['role'] ?? '') === 'assistant'
                    ? 'align-self:flex-start;background:#fff;border:1px solid var(--line)'
                    : 'align-self:flex-end;background:var(--azure);color:#fff' }}">
                <strong>{{ ($m['role'] ?? '') === 'assistant' ? 'Elena Travel ✈️' : 'Kamu' }}:</strong> {{ $m['content'] ?? '' }}
            </div>
        @empty
            <div style="align-self:flex-start;max-width:88%;padding:10px 14px;border-radius:16px;background:#fff;border:1px solid var(--line)">
                <strong>Elena Travel ✈️:</strong> Halo! Ceritakan paket yang mau dibuat: destinasi, durasi, jumlah peserta, kota berangkat. Nanti aku susun itinerary, include/exclude, dan rincian biayanya.
            </div>
        @endforelse
    </div>

    <p class="row" style="margin:0 0 10px">
        @foreach(['Buatkan paket Pahawang 3H1M 38 orang dari Jakarta','Susun itinerary lengkap paket ini','Cek jadwal yang tidak realistis dan perbaiki','Kasih saran hemat tanpa turun kualitas','Buat variasi hemat, standar, premium'] as $q)
            <button type="button" class="btn ghost small elena-quick">{{ $q }}</button>
        @endforeach
    </p>

    <label for="chat-input">Pesan untuk Elena Travel ✈️</label>
    <div class="elena-chat-row" style="display:flex;gap:10px;align-items:flex-end">
        <textarea id="chat-input" rows="3" style="flex:1 1 auto;min-width:0"
            placeholder="Contoh: Buatkan paket Pahawang 3H1M 38 orang dari Jakarta, hotelnya yang lebih murah"></textarea>
        <button type="button" class="btn elena-send" id="chat-send" style="flex:0 0 auto">Kirim ke Elena Travel ✈️</button>
    </div>
    <p class="muted" style="margin:8px 0 0">Enter untuk kirim, Shift+Enter untuk baris baru. Hasil chat tersimpan otomatis sebagai paket dan bisa diedit manual di kolom form.</p>
</section>
<style>
    /* Avatar Elena Travel ✈️: animasi ringan (transform/opacity saja) untuk HP RAM 4GB. */
    .elena-avatar-wrap{position:relative;flex:0 0 auto;width:76px;height:76px}
    .elena-avatar{width:76px;height:76px;border-radius:50%;object-fit:cover;display:block;
        border:3px solid #fff;box-shadow:0 8px 20px rgba(0,110,180,.28);
        animation:elena-float 3.6s ease-in-out infinite;transform-origin:50% 60%}
    .elena-online{position:absolute;right:3px;bottom:5px;width:15px;height:15px;border-radius:50%;
        background:#22c55e;border:3px solid #fff;animation:elena-pulse 2.2s ease-in-out infinite}
    @keyframes elena-float{0%,100%{transform:translateY(0) rotate(-1.2deg)}50%{transform:translateY(-5px) rotate(1.2deg)}}
    @keyframes elena-pulse{0%,100%{opacity:1}50%{opacity:.45}}
    @media (prefers-reduced-motion:reduce){.elena-avatar,.elena-online{animation:none}}
    @media (max-width:640px){
        .elena-avatar-wrap,.elena-avatar{width:64px;height:64px}
        #elena-chat{padding:16px}
        #elena-chat .elena-chat-row{flex-direction:column;align-items:stretch}
        #elena-chat .elena-send{width:100%}
        #elena-chat #chat-log>div{max-width:96%}
    }
</style>
<script>
(function(){
    var log=document.getElementById('chat-log'),input=document.getElementById('chat-input'),
        sendBtn=document.getElementById('chat-send');
    if(!log||!input||!sendBtn)return;
    log.scrollTop=log.scrollHeight;
    function add(who,text,mine){
        var d=document.createElement('div');
        d.style.cssText='max-width:88%;padding:10px 14px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere;'
            +(mine?'align-self:flex-end;background:var(--azure);color:#fff'
                  :'align-self:flex-start;background:#fff;border:1px solid var(--line)');
        var s=document.createElement('strong');s.textContent=who+': ';
        d.appendChild(s);d.appendChild(document.createTextNode(text));
        log.appendChild(d);log.scrollTop=log.scrollHeight;
        return d;
    }
    function formContext(){
        var ctx={},names=['title','destination','departure_city','duration_text','participants','days','nights'];
        names.forEach(function(n){
            var el=document.querySelector('form [name="'+n+'"]');
            if(el&&el.value)ctx[n]=el.value;
        });
        return ctx;
    }
    function send(){
        var msg=input.value.trim();if(!msg||sendBtn.disabled)return;
        input.value='';add('Kamu',msg,true);
        var waiting=add('Elena Travel ✈️','lagi mikir...',false);
        sendBtn.disabled=true;sendBtn.textContent='Elena lagi mikir...';
        fetch(@json($chatUrl),{method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
            body:JSON.stringify({message:msg,context:formContext()})})
        .then(function(r){return r.json().catch(function(){return{error:'Jawaban server tidak terbaca, coba lagi.'};});})
        .then(function(d){
            waiting.remove();
            if(d.error){add('Elena Travel ✈️',d.error,false);return;}
            var text=d.reply||'Siap.';
            if(d.provider)text+=' (via '+d.provider+')';
            if(d.calc&&d.calc.price_per_pax!==undefined)
                text+='\nHarga/pax sekarang Rp'+Number(d.calc.price_per_pax).toLocaleString('id-ID')+'.';
            add('Elena Travel ✈️',text,false);
            if(d.blocking&&d.blocking.length)
                add('Elena Travel ✈️','Perlu dicek ke vendor: '+d.blocking.join('; '),false);
            if(d.redirect_url){
                add('Elena Travel ✈️','Paket tersimpan, membuka paketnya...',false);
                setTimeout(function(){location.href=d.redirect_url;},1600);
            }else{
                setTimeout(function(){location.reload();},1800);
            }
        })
        .catch(function(){waiting.remove();add('Elena Travel ✈️','Koneksi gagal, coba lagi.',false);})
        .finally(function(){sendBtn.disabled=false;sendBtn.textContent='Kirim ke Elena Travel ✈️';input.focus();});
    }
    document.querySelectorAll('.elena-quick').forEach(function(b){
        b.addEventListener('click',function(){input.value=b.textContent.trim();send();});
    });
    sendBtn.addEventListener('click',send);
    input.addEventListener('keydown',function(e){
        if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();send();}
    });
})();
</script>
