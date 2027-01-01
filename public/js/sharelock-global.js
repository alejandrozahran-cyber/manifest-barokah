(() => {
    'use strict';
    const ui=document.getElementById('sharelock-global');if(!ui)return;
    const key='manifest-sharelock-active:'+ui.dataset.user;
    const consent=()=>{try{return sessionStorage.getItem(key)==='1';}catch(_){return false;}};
    const clear=()=>{try{sessionStorage.removeItem(key);}catch(_){}};
    // Never start GPS from a different tab/device solely because server shows active.
    if(window.__manifestSharelockToggle||!consent()||!navigator.geolocation)return;
    const text=document.getElementById('sharelock-global-text');
    let watch=null,timer=null,expires=null,sos=false,lastSent=0,lastFix=null,busy=false,ended=false;
    const headers={'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':ui.dataset.csrf};
    function shutdown(){ended=true;if(watch!==null)navigator.geolocation.clearWatch(watch);watch=null;clearInterval(timer);timer=null;clear();ui.hidden=true;}
    async function send(pos){
        if(ended||busy||!consent())return;
        if(expires&&Date.parse(expires)<=Date.now()&&!sos){shutdown();return;}
        const now=Date.now();if(now-pos.timestamp>30000)return; // never present a cached fix as live
        const c=pos.coords;let distance=Infinity;if(lastFix){const dy=(c.latitude-lastFix.latitude)*111320,dx=(c.longitude-lastFix.longitude)*111320*Math.cos(c.latitude*Math.PI/180);distance=Math.hypot(dx,dy);}
        let fast=sos;try{fast=fast||localStorage.getItem('sharelock-preference')==='akurat';}catch(_){}
        const moved=distance>=20||(c.speed!==null&&c.speed>=1),interval=fast?5000:moved?8000:90000;
        if(now-lastSent<interval&&distance<50)return;
        busy=true;lastSent=now;
        try{const r=await fetch(ui.dataset.send,{method:'POST',credentials:'same-origin',cache:'no-store',redirect:'error',headers,body:JSON.stringify({latitude:Math.round(c.latitude*1e7)/1e7,longitude:Math.round(c.longitude*1e7)/1e7,accuracy:Math.round(c.accuracy*10)/10,client_timestamp:pos.timestamp,client_mode:fast||moved?'live':'hemat',start:false})});
            const d=await r.json();if(!r.ok||d.ok===false){if([401,403,419,422].includes(r.status))shutdown();else text.textContent='Sharelock: kiriman tertunda';return;}
            lastFix={latitude:c.latitude,longitude:c.longitude};expires=d.expires_at||d.sharing_until||expires;sos=d.sos_active===true;text.textContent='Sharelock aktif • lokasi terkirim';
        }catch(_){text.textContent='Sharelock: koneksi terganggu';}finally{busy=false;}
    }
    function start(){if(ended)return;ui.hidden=false;text.textContent='Sharelock aktif • tab harus tetap terbuka';watch=navigator.geolocation.watchPosition(send,()=>{text.textContent='Sharelock: izin GPS/peramban tertunda';},{enableHighAccuracy:true,maximumAge:0,timeout:20000});timer=setInterval(()=>{if(ended)return;if(expires&&Date.parse(expires)<=Date.now()&&!sos){shutdown();return;}if(document.visibilityState==='visible'&&Date.now()-lastSent>90000)navigator.geolocation.getCurrentPosition(send,()=>{},{enableHighAccuracy:true,maximumAge:0,timeout:20000});},15000);}
    async function restore(){try{const r=await fetch(ui.dataset.status,{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'}});if(!r.ok){shutdown();return;}const d=await r.json(),own=d.statuses?.find(s=>String(s.user_id)===ui.dataset.user);if(!own||own.state==='mati'){shutdown();return;}expires=own.expires_at;sos=own.sos===true;if(!consent())return;start();}catch(_){text.textContent='Sharelock: status tidak dapat dimuat';ui.hidden=false;}}
    document.getElementById('sharelock-global-stop').addEventListener('click',async()=>{shutdown();try{await fetch(ui.dataset.stop,{method:'POST',credentials:'same-origin',headers,body:'{}',redirect:'error'});}catch(_){} });
    // Leaving/closing the page does not send stop. Server expiration and
    // stale-fix logic remain authoritative. New same-tab pages resume via marker.
    document.addEventListener('visibilitychange',()=>{if(!ended&&document.visibilityState==='visible'&&watch!==null)navigator.geolocation.getCurrentPosition(send,()=>{},{enableHighAccuracy:true,maximumAge:0,timeout:20000});});
    document.addEventListener('submit',e=>{const target=e.target;if(target instanceof HTMLFormElement&&new URL(target.action,location.origin).pathname==='/logout'){const field=document.createElement('input');field.type='hidden';field.name='stop_sharelock';field.value='1';target.appendChild(field);shutdown();}});
    restore();
})();
