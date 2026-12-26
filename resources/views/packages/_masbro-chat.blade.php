{{-- Panel chat Masbro AI: tampil mencolok di daftar, baru, edit, dan detail paket.
     Variabel: $chatUrl (endpoint POST), $aiConfigured, $chatMessages (opsional),
     $chatHint (opsional). Harga tetap hanya dari Harga Vendor; hitungan server. --}}
<section class="card masbro-chat" id="masbro-chat" aria-label="Chat Masbro AI"
    style="border:2px solid var(--azure);background:linear-gradient(150deg,#EAF7FF,#FFFFFF 55%,#FFF7E0)">
    <div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap">
        <div aria-hidden="true" style="flex:0 0 auto;width:46px;height:46px;border-radius:50%;
            background:linear-gradient(145deg,var(--azure),var(--azure-deep));color:#fff;
            display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800">M</div>
        <div style="flex:1 1 220px;min-width:0">
            <h2 style="margin:0">Chat Masbro AI</h2>
            <p class="muted" style="margin:4px 0 0">{{ $chatHint ?? 'Minta Masbro menyusun paket baru atau merevisi paket ini. Contoh: “Buatkan paket Pahawang 3H1M 38 orang dari Jakarta”. Harga hanya dari Harga Vendor, hitungan dihitung server.' }}
            @if(empty($aiConfigured))<br><strong>AI belum dikonfigurasi:</strong> isi GEMINI_API_KEYS, GROQ_API_KEYS, atau OPENROUTER_API_KEYS di .env server.@endif</p>
        </div>
    </div>

    <div id="chat-log" style="display:flex;flex-direction:column;gap:8px;margin:14px 0;max-height:420px;overflow-y:auto">
        @forelse($chatMessages ?? [] as $m)
            <div style="max-width:88%;padding:10px 14px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere;
                {{ ($m['role'] ?? '') === 'assistant'
                    ? 'align-self:flex-start;background:#fff;border:1px solid var(--line)'
                    : 'align-self:flex-end;background:var(--azure);color:#fff' }}">
                <strong>{{ ($m['role'] ?? '') === 'assistant' ? 'Masbro AI' : 'Kamu' }}:</strong> {{ $m['content'] ?? '' }}
            </div>
        @empty
            <div style="align-self:flex-start;max-width:88%;padding:10px 14px;border-radius:16px;background:#fff;border:1px solid var(--line)">
                <strong>Masbro AI:</strong> Halo! Ceritakan paket yang mau dibuat: destinasi, durasi, jumlah peserta, kota berangkat. Nanti aku susun itinerary, include/exclude, dan rincian biayanya.
            </div>
        @endforelse
    </div>

    <p class="row" style="margin:0 0 10px">
        @foreach(['Buatkan paket Pahawang 3H1M 38 orang dari Jakarta','Susun itinerary lengkap paket ini','Cek jadwal yang tidak realistis dan perbaiki','Kasih saran hemat tanpa turun kualitas','Buat variasi hemat, standar, premium'] as $q)
            <button type="button" class="btn ghost small masbro-quick">{{ $q }}</button>
        @endforeach
    </p>

    <label for="chat-input">Pesan untuk Masbro AI</label>
    <div class="masbro-chat-row" style="display:flex;gap:10px;align-items:flex-end">
        <textarea id="chat-input" rows="3" style="flex:1 1 auto;min-width:0"
            placeholder="Contoh: Buatkan paket Pahawang 3H1M 38 orang dari Jakarta, hotelnya yang lebih murah"></textarea>
        <button type="button" class="btn masbro-send" id="chat-send" style="flex:0 0 auto">Kirim ke Masbro AI</button>
    </div>
    <p class="muted" style="margin:8px 0 0">Enter untuk kirim, Shift+Enter untuk baris baru. Hasil chat tersimpan otomatis sebagai paket dan bisa diedit manual di kolom form.</p>
</section>
<style>
    @media (max-width:640px){
        #masbro-chat{padding:16px}
        #masbro-chat .masbro-chat-row{flex-direction:column;align-items:stretch}
        #masbro-chat .masbro-send{width:100%}
        #masbro-chat #chat-log>div{max-width:96%}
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
        var waiting=add('Masbro AI','lagi mikir...',false);
        sendBtn.disabled=true;sendBtn.textContent='Masbro lagi mikir...';
        fetch(@json($chatUrl),{method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
            body:JSON.stringify({message:msg,context:formContext()})})
        .then(function(r){return r.json().catch(function(){return{error:'Jawaban server tidak terbaca, coba lagi.'};});})
        .then(function(d){
            waiting.remove();
            if(d.error){add('Masbro AI',d.error,false);return;}
            var text=d.reply||'Siap.';
            if(d.provider)text+=' (via '+d.provider+')';
            if(d.calc&&d.calc.price_per_pax!==undefined)
                text+='\nHarga/pax sekarang Rp'+Number(d.calc.price_per_pax).toLocaleString('id-ID')+'.';
            add('Masbro AI',text,false);
            if(d.blocking&&d.blocking.length)
                add('Masbro AI','Perlu dicek ke vendor: '+d.blocking.join('; '),false);
            if(d.redirect_url){
                add('Masbro AI','Paket tersimpan, membuka paketnya...',false);
                setTimeout(function(){location.href=d.redirect_url;},1600);
            }else{
                setTimeout(function(){location.reload();},1800);
            }
        })
        .catch(function(){waiting.remove();add('Masbro AI','Koneksi gagal, coba lagi.',false);})
        .finally(function(){sendBtn.disabled=false;sendBtn.textContent='Kirim ke Masbro AI';input.focus();});
    }
    document.querySelectorAll('.masbro-quick').forEach(function(b){
        b.addEventListener('click',function(){input.value=b.textContent.trim();send();});
    });
    sendBtn.addEventListener('click',send);
    input.addEventListener('keydown',function(e){
        if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();send();}
    });
})();
</script>
