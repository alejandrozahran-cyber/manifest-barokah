{{-- Panel chat Elena Travel ✈️: ringkas di daftar, baru, edit, dan detail paket.
     Variabel: $chatUrl (endpoint POST), $aiConfigured, $chatMessages (opsional),
     $chatHint (opsional). Harga tetap hanya dari Harga Vendor; hitungan server. --}}
<section class="card elena-chat" id="elena-chat" aria-label="Chat Elena Travel ✈️">
    <div style="display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap">
        <div class="elena-avatar-wrap" aria-hidden="true">
            <img class="elena-avatar" src="{{ asset('images/elena-travel.svg') }}" alt="" width="384" height="384" loading="lazy" decoding="async">
        </div>
        <div style="flex:1 1 220px;min-width:0">
            <h2 style="margin:0;font-size:18px">Chat Elena Travel ✈️</h2>
            {{-- Status jujur dari konfigurasi server, bukan titik
                 hijau "online" yang selalu menyala. Nama variabel
                 lingkungan tidak ditampilkan ke pengguna. --}}
            <p class="muted" style="margin:2px 0 0;font-weight:600">{{ !empty($aiConfigured) ? 'Siap membantu menyusun paket.' : 'AI belum aktif di server.' }}</p>
            <p class="muted" style="margin:4px 0 0">{{ $chatHint ?? 'Minta Elena menyusun paket baru atau merevisi paket ini. Contoh: “Buatkan paket Pahawang 3H1M 38 orang dari Jakarta”. Harga hanya dari Harga Vendor, hitungan dihitung server.' }}
            @if(empty($aiConfigured))<br><strong>Chat AI belum bisa dipakai.</strong> Hubungi admin untuk mengaktifkannya; form manual di halaman ini tetap bisa dipakai seperti biasa.@endif</p>
        </div>
    </div>

    <div id="chat-log" role="log" aria-live="polite" aria-atomic="false" aria-label="Riwayat chat Elena" style="display:flex;flex-direction:column;gap:8px;margin:14px 0;max-height:320px;overflow-y:auto;overscroll-behavior:contain">
        @forelse($chatMessages ?? [] as $m)
            @php($bubbleStyle = ($m['role'] ?? '') === 'assistant' ? 'align-self:flex-start;background:var(--field);border:1px solid rgba(0,105,170,.22)' : 'align-self:flex-end;background:linear-gradient(145deg,#0077CC,#006BA8);color:#fff')
            <div style="max-width:88%;padding:10px 14px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere;{{ $bubbleStyle }}">
                <strong>{{ ($m['role'] ?? '') === 'assistant' ? 'Elena Travel ✈️' : 'Kamu' }}:</strong> {{ $m['content'] ?? '' }}
            </div>
        @empty
            <div style="align-self:flex-start;max-width:88%;padding:10px 14px;border-radius:16px;background:var(--field);border:1px solid rgba(0,105,170,.22)">
                <strong>Elena Travel ✈️:</strong> Halo! Ceritakan paket yang mau dibuat: destinasi, durasi, jumlah peserta, kota berangkat. Nanti aku susun itinerary, include/exclude, dan rincian biayanya.
            </div>
        @endforelse
    </div>

    <div class="elena-quick-row" role="group" aria-label="Prompt cepat Elena">
        @foreach(['Buatkan paket Pahawang 3H1M 38 orang dari Jakarta','Susun itinerary lengkap paket ini','Cek jadwal yang tidak realistis dan perbaiki','Kasih saran hemat tanpa turun kualitas','Buat variasi hemat, standar, premium'] as $q)
            <button type="button" class="btn ghost small elena-quick" aria-label="Kirim prompt: {{ $q }}" @disabled(empty($aiConfigured))>{{ $q }}</button>
        @endforeach
    </div>

    <label for="chat-input">Pesan untuk Elena Travel ✈️</label>
    <div class="elena-chat-row" style="display:flex;gap:10px;align-items:flex-end">
        <textarea id="chat-input" rows="3" style="flex:1 1 auto;min-width:0" @disabled(empty($aiConfigured))
            placeholder="Contoh: Buatkan paket Pahawang 3H1M 38 orang dari Jakarta, hotelnya yang lebih murah"></textarea>
        <button type="button" class="btn elena-send" id="chat-send" style="flex:0 0 auto" @disabled(empty($aiConfigured))>Kirim ke Elena Travel ✈️</button>
    </div>
    <p class="muted" style="margin:8px 0 0">Enter untuk kirim, Shift+Enter untuk baris baru. Hasil chat tersimpan otomatis sebagai paket dan bisa diedit manual di kolom form.</p>
    <p class="sr-only" id="chat-status" role="status" aria-live="polite"></p>
</section>
<style>
    /* Avatar Elena Travel ✈️: animasi ringan (transform/opacity saja) untuk HP RAM 4GB. */
    #elena-chat{padding:20px}
    .elena-avatar-wrap{position:relative;flex:0 0 auto;width:54px;height:54px}
    .elena-avatar{width:54px;height:54px;border-radius:50%;object-fit:cover;display:block;
        border:2px solid #fff;box-shadow:0 6px 16px rgba(0,110,180,.24);
        animation:elena-float 3.6s ease-in-out infinite;transform-origin:50% 60%}
    @keyframes elena-float{0%,100%{transform:translateY(0) rotate(-1.2deg)}50%{transform:translateY(-5px) rotate(1.2deg)}}
    .elena-quick-row{display:flex;gap:8px;flex-wrap:nowrap;overflow-x:auto;overflow-y:hidden;
        margin:0 0 10px;padding-bottom:4px;scrollbar-width:thin;-webkit-overflow-scrolling:touch}
    .elena-quick{flex:0 0 auto;white-space:nowrap}
    @media (prefers-reduced-motion:reduce){.elena-avatar{animation:none}}
    @media (max-width:640px){
        .elena-avatar-wrap,.elena-avatar{width:48px;height:48px}
        #elena-chat{padding:16px}
        #elena-chat .elena-chat-row{flex-direction:column;align-items:stretch}
        #elena-chat .elena-send{width:100%}
        #elena-chat #chat-log>div{max-width:96%}
    }
</style>
<script>
(function(){
    var log=document.getElementById('chat-log'),input=document.getElementById('chat-input'),
        sendBtn=document.getElementById('chat-send'),
        status=document.getElementById('chat-status');
    if(!log||!input||!sendBtn)return;
    function announce(text){ if(status) status.textContent=text; }
    log.scrollTop=log.scrollHeight;
    function add(who,text,mine){
        var d=document.createElement('div');
        d.style.cssText='max-width:88%;padding:10px 14px;border-radius:16px;white-space:pre-line;overflow-wrap:anywhere;'
            +(mine?'align-self:flex-end;background:linear-gradient(145deg,#0077CC,#006BA8);color:#fff'
                  :'align-self:flex-start;background:var(--field);border:1px solid rgba(0,105,170,.22)');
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
        var waiting=add('Elena Travel ✈️','lagi mikir...',false);announce('Elena lagi mikir.');
        sendBtn.disabled=true;sendBtn.textContent='Elena lagi mikir...';
        fetch(@json($chatUrl),{method:'POST',
            headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}','Accept':'application/json'},
            body:JSON.stringify({message:msg,context:formContext()})})
        .then(function(r){
            return r.json().catch(function(){return{};}).then(function(d){
                return {ok:r.ok,status:r.status,data:d||{}};
            });
        })
        .then(function(res){
            var d=res.data;
            waiting.remove();
            // Error validasi 422 (mis. peserta) & error server lain
            // WAJIB tampil apa adanya, bukan dianggap berhasil.
            var pesanError=(typeof d.error==='string'&&d.error)?d.error:null;
            if(!pesanError&&d.errors&&typeof d.errors==='object'){
                var pertama=Object.keys(d.errors)[0];
                var daftar=pertama?d.errors[pertama]:null;
                pesanError=Array.isArray(daftar)?daftar[0]:daftar;
                if(typeof pesanError!=='string'||!pesanError)pesanError=null;
            }
            if(!pesanError&&!res.ok){
                pesanError=(typeof d.message==='string'&&d.message)?d.message:('Permintaan gagal ('+res.status+'). Coba lagi ya.');
            }
            if(pesanError){
                add('Elena Travel ✈️',pesanError,false);
                announce('Elena: '+pesanError);
                // Pulihkan pesan pengguna supaya bisa diperbaiki/dikirim
                // ulang. Variabelnya msg (bukan text balasan Elena yang
                // belum ada di jalur error — itu sumber box "undefined").
                input.value=msg;
                return;
            }
            var text=(typeof d.reply==='string'&&d.reply.trim())?d.reply:'Siap.';
            if(typeof d.provider==='string'&&d.provider)text+=' (via '+d.provider+')';
            if(d.calc&&Number.isFinite(Number(d.calc.price_per_pax)))
                text+='\nHarga/pax sekarang Rp'+Number(d.calc.price_per_pax).toLocaleString('id-ID')+'.';
            add('Elena Travel ✈️',text,false);announce('Elena membalas.');
            var blocking=Array.isArray(d.blocking)?d.blocking.filter(function(b){return typeof b==='string'&&b;}):[];
            if(blocking.length)
                add('Elena Travel ✈️','Perlu dicek ke vendor: '+blocking.join('; '),false);
            if(typeof d.redirect_url==='string'&&d.redirect_url){
                add('Elena Travel ✈️','Paket tersimpan, membuka paketnya...',false);
                setTimeout(function(){location.href=d.redirect_url;},1600);
            }else{
                setTimeout(function(){location.reload();},1800);
            }
        })
        .catch(function(){waiting.remove();add('Elena Travel ✈️','Koneksi gagal, coba lagi.',false);announce('Koneksi gagal, coba lagi.');input.value=msg;})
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
