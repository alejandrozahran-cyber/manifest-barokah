(() => {
  'use strict';
  const root = document.getElementById('team-chat');
  if (!root) return;
  const $ = id => document.getElementById(id), base = root.dataset.base, me = Number(root.dataset.me);
  const csrf = document.querySelector('meta[name=csrf-token]')?.content || root.dataset.csrf;
  const uuid = () => crypto.randomUUID();
  let group = null, groups = [], messages = new Map(), busy = null, pageMore = false, generation = 0, stream = null, snapBlob = null, snapUrl = null, viewUrl = null, viewTimer = null, editing = false, textKey = null, snapKey = null, groupKey = null, groupRenderKey = null, messageRenderKey = null, groupsLoaded = false, refreshBusy = false, listStatusKind = 'network', connectionMessage = null;
  function shortTime(value){if(!value)return '';const d=new Date(value);return Number.isNaN(d.getTime())?'':new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Jakarta'}).format(d);}
  function listStatus(msg, retry=false, kind='network') {
    const node=$('chat-list-status');
    if(node.textContent!==(msg||''))node.textContent=msg||'';
    listStatusKind=kind;
    $('chat-retry').hidden=!retry;
  }
  function status(msg) {
    connectionMessage=null;
    const node=$('chat-status');
    if(node.textContent!==(msg||''))node.textContent=msg||'';
    if(!group)listStatus(msg,Boolean(msg),'action');
  }
  function connectionStatus(msg) {
    // Jangan menimpa pesan kegagalan kirim yang memerlukan aksi pengguna.
    const node=$('chat-status');
    if(group&&(!node.textContent||node.textContent===connectionMessage)){
      if(node.textContent!==msg)node.textContent=msg;
      connectionMessage=msg;
    }
    if(listStatusKind!=='action'||!$('chat-list-status').textContent)listStatus(msg,true);
  }
  const el = (tag, cls, text) => { const node = document.createElement(tag); if (cls) node.className = cls; if (text != null) node.textContent = text; return node; };
  async function request(path, method='GET', body, raw=false) {
    const headers = {'Accept': raw ? 'image/*, application/json' : 'application/json', 'X-CSRF-TOKEN':csrf, 'X-Requested-With':'XMLHttpRequest'};
    if (body && !(body instanceof FormData)) { headers['Content-Type']='application/json'; body=JSON.stringify(body); }
    let response;
    try { response = await fetch(base+path,{method,headers,body,credentials:'same-origin',cache:'no-store',redirect:'error'}); }
    catch(e) { throw new Error('Tidak dapat terhubung. Periksa internet atau muat ulang jika sesi berakhir.'); }
    if(!response.ok) {
      if(response.status===401||response.status===419)throw new Error('Sesi berakhir. Muat ulang halaman dan masuk kembali.');
      if(response.status===429)throw new Error('Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.');
      if(response.status>=500)throw new Error('Server belum dapat melayani. Coba lagi sebentar.');
      const e=await response.json().catch(()=>({}));
      throw new Error(e.message||'Permintaan belum berhasil. Coba lagi.');
    }
    if(raw) { if(!['image/jpeg','image/png','image/webp'].includes(response.headers.get('content-type'))) throw new Error('Format Snap tidak valid.'); return response.blob(); }
    return response.json();
  }
  function renderGroups(){
    if(!groupsLoaded)return;
    const wrap=$('chat-groups'), q=$('chat-search').value.trim().toLowerCase();
    const key=JSON.stringify([q,group?.id,groups.map(g=>[g.id,g.name,g.preview,g.last_message_at,g.unread])]);
    if(key===groupRenderKey)return;
    groupRenderKey=key;
    const focused=wrap.contains(document.activeElement)?document.activeElement.dataset.chatGroup:null;
    wrap.replaceChildren();
    $('chat-unread').textContent=groups.reduce((n,g)=>n+Number(g.unread||0),0)||'';
    for(const g of groups.filter(g=>g.name.toLowerCase().includes(q))){const b=el('button','chat-group'+(g.id===group?.id?' active':''));b.type='button';b.dataset.chatGroup=String(g.id);const info=el('span','chat-group-info');info.append(el('span','chat-group-label',g.name),el('span','chat-group-preview',g.preview||'Belum ada pesan'));const side=el('span','chat-group-side');side.append(el('span','chat-group-time',shortTime(g.last_message_at)));if(g.unread)side.append(el('span','chat-badge',g.unread));b.append(el('span','chat-avatar',g.name.split(/\s+/).map(s=>s[0]).join('').slice(0,2).toUpperCase()),info,side);b.onclick=()=>openGroup(g);wrap.append(b);}
    if(!wrap.children.length)wrap.append(el('div','chat-empty',q?'Grup tidak ditemukan.':'Belum ada grup. Pilih Buat grup untuk mulai.'));
    if(focused)[...wrap.querySelectorAll('[data-chat-group]')].find(b=>b.dataset.chatGroup===focused)?.focus({preventScroll:true});
  }
  $('chat-search').oninput=renderGroups;
  function leaveGroup(){group=null;generation++;messages.clear();root.classList.remove('chat-open');$('chat-name').textContent='Pilih grup';$('chat-form').hidden=true;$('chat-members').hidden=true;render();renderGroups();}
  $('chat-back').onclick=leaveGroup;
  async function loadGroups() {
    const r=await request('/groups');groups=r.data||[];groupsLoaded=true;renderGroups();if(listStatusKind==='network')listStatus('');
    if(group && !groups.some(g=>g.id===group.id)){leaveGroup();status('Akses grup sudah berakhir.');}
  }
  function render(scroll=false,older=false){
    const wrap=$('chat-messages'), top=wrap.scrollTop, height=wrap.scrollHeight;
    const nearBottom=height-top-wrap.clientHeight<90;
    const list=[...messages.values()].sort((a,b)=>a.id-b.id);
    const key=JSON.stringify([group?.id,list.map(m=>[m.id,m.kind,m.body,m.sender_name,m.mine,m.created_at,m.can_open,m.opened,m.expired,m.expires_at&&Date.parse(m.expires_at)<=Date.now()])]);
    $('chat-older').hidden=!pageMore;
    if(key===messageRenderKey){if(scroll)wrap.scrollTop=wrap.scrollHeight;return;}
    messageRenderKey=key;
    const focused=wrap.contains(document.activeElement)?document.activeElement.dataset.snapId:null;
    wrap.replaceChildren();let day='';for(const m of list){
      const date=m.created_at?new Intl.DateTimeFormat('id-ID',{day:'numeric',month:'long',timeZone:'Asia/Jakarta'}).format(new Date(m.created_at)):'';if(date&&date!==day){wrap.append(el('div','chat-day',date));day=date;}const box=el('div','chat-message'+(m.mine?' mine':''));box.append(el('span','chat-sender',m.mine?'Anda':m.sender_name));
      if(m.kind==='text')box.append(el('div','chat-bubble',m.body));else{const label=m.kind==='once'?'Snap sekali lihat':'Snap 24 jam';const expired=m.expired||Boolean(m.expires_at&&Date.parse(m.expires_at)<=Date.now());const b=el('button','chat-snap '+(m.kind==='once'?'once':'day'));const caption=el('span','snap-caption');caption.append(el('strong','',label),el('small','',expired?'Kedaluwarsa':m.opened?'Sudah dibuka':m.mine&&m.kind==='once'?'Terkirim':'Ketuk untuk melihat'));b.append(caption);if(!expired&&!m.opened&&!(m.mine&&m.kind==='once')){const icon=document.createElementNS('http://www.w3.org/2000/svg','svg');icon.setAttribute('viewBox','0 0 24 24');icon.setAttribute('width','18');icon.setAttribute('height','18');icon.setAttribute('fill','none');icon.setAttribute('stroke','currentColor');icon.setAttribute('stroke-width','1.8');const path=document.createElementNS('http://www.w3.org/2000/svg','path');path.setAttribute('d','M4 7h4l2-3h4l2 3h4a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Z');const circle=document.createElementNS('http://www.w3.org/2000/svg','circle');circle.setAttribute('cx','12');circle.setAttribute('cy','13');circle.setAttribute('r','3.5');icon.append(path,circle);const tile=el('span','snap-icon');tile.append(icon);b.prepend(tile);}b.type='button';b.dataset.snapId=String(m.id);b.disabled=!m.can_open||expired;b.onclick=()=>openSnap(m);box.append(b);}
      box.append(el('span','chat-time',m.created_at ? new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Jakarta'}).format(new Date(m.created_at))+' WIB' : ''));wrap.append(box);
    }if(!messages.size)wrap.append(el('div','chat-empty',group?'Belum ada pesan. Sapa tim Anda!':'Pilih grup untuk mengobrol.'));
    if(older)wrap.scrollTop=top+Math.max(0,wrap.scrollHeight-height);
    else if(scroll||nearBottom)wrap.scrollTop=wrap.scrollHeight;
    else wrap.scrollTop=top;
    if(focused)[...wrap.querySelectorAll('[data-snap-id]')].find(b=>b.dataset.snapId===focused&&!b.disabled)?.focus({preventScroll:true});
  }
  async function openGroup(g){generation++;const gen=generation;group=g;root.classList.add('chat-open');$('chat-group-avatar').textContent=g.name.split(/\s+/).map(s=>s[0]).join('').slice(0,2).toUpperCase();messages.clear();pageMore=false;$('chat-name').textContent=g.name;$('chat-meta').textContent='Memuat anggota…';$('chat-form').hidden=false;$('chat-members').hidden=false;status('');textKey=null;$('chat-text').value='';render();try{const d=await request(`/groups/${g.id}`);if(gen!==generation)return;group={...g,...d};$('chat-meta').textContent=`${d.members.length} anggota • hanya anggota grup`;await loadMessages(true);await loadGroups();}catch(e){if(gen===generation)status(e.message);}}
  async function loadMessages(initial=false,older=false){if(!group)return true;if(busy===generation)return null;const id=group.id,gen=generation;busy=gen;try{const keys=[...messages.keys()];const query=older&&keys.length?`?before=${Math.min(...keys)}`:!initial&&keys.length?`?after=${Math.max(...keys)}`:'';const result=await request(`/groups/${id}/messages${query}`);if(gen!==generation)return;for(const m of result.data)messages.set(m.id,m);if(initial||older)pageMore=result.more;render(initial,older);if(result.data.length&&!older)await request(`/groups/${id}/read`,'POST',{last_id:Math.max(...messages.keys())});return true;}catch(e){if(gen===generation)connectionStatus(e.message);return false;}finally{if(busy===gen)busy=null;}}
  $('chat-older').onclick=()=>loadMessages(false,true);
  $('chat-form').onsubmit=async e=>{e.preventDefault();if(!group||$('chat-send').disabled)return;const text=$('chat-text').value.trim();if(!text)return;const id=group.id,gen=generation,key=textKey&&textKey.text===text?textKey.id:uuid();textKey={text,id:key};$('chat-send').disabled=true;try{await request(`/groups/${id}/messages`,'POST',{kind:'text',body:text,client_id:key});if(gen===generation){$('chat-text').value='';textKey=null;status('');await loadMessages();}}catch(e){status(e.message+' (coba lagi dengan pesan yang sama)');}finally{$('chat-send').disabled=false;}};
  async function groupDialog(existing){editing=!!existing;groupKey=uuid();$('chat-group-error').textContent='';$('chat-dialog-title').textContent=editing?'Kelola anggota':'Buat grup';$('chat-group-name-label').hidden=editing;$('chat-group-name').required=!editing;$('chat-group-name').value=existing?.name||'';const dialog=$('chat-group-dialog'), wrap=$('chat-people');wrap.replaceChildren();try{const data=await request('/people');const current=new Set(existing?.members?.map(x=>x.id)||[]);for(const p of data.data){if(p.id===me)continue;const label=el('label'),input=el('input');input.type='checkbox';input.value=p.id;input.checked=current.has(p.id);label.append(input,el('span','',p.name));wrap.append(label);}dialog.showModal();}catch(e){status(e.message);}}
  $('chat-create').onclick=()=>groupDialog(null);$('chat-members').onclick=async()=>{if(!group)return;try{const data=await request(`/groups/${group.id}`);if(data.can_manage)groupDialog(data);else{const wrap=$('chat-people');wrap.replaceChildren();for(const p of data.members)wrap.append(el('div','chat-message',p.name));editing=false;$('chat-dialog-title').textContent='Anggota grup';$('chat-group-name-label').hidden=true;$('chat-group-name').required=false;$('chat-group-form').querySelector('[type=submit]').hidden=true;$('chat-group-dialog').showModal();}}catch(e){status(e.message);}};
  $('chat-group-dialog').addEventListener('close',()=>{$('chat-group-form').querySelector('[type=submit]').hidden=false;});
  $('chat-group-form').onsubmit=async e=>{e.preventDefault();const button=e.submitter;if(button?.disabled)return;const members=[...$('chat-people').querySelectorAll('input:checked')].map(x=>Number(x.value));if(!members.length){$('chat-group-error').textContent='Pilih anggota grup.';return;}button.disabled=true;try{const d=editing?await request(`/groups/${group.id}/members`,'PUT',{members}):await request('/groups','POST',{name:$('chat-group-name').value,client_id:groupKey,members});$('chat-group-dialog').close();await loadGroups();const g=groups.find(x=>x.id===d.id);if(g)await openGroup(g);}catch(e){$('chat-group-error').textContent=e.message;}finally{button.disabled=false;}};
  function stopCamera(){stream?.getTracks().forEach(t=>t.stop());stream=null;$('chat-video').srcObject=null;}
  function clearSnap(){stopCamera();snapBlob=null;snapKey=null;if(snapUrl)URL.revokeObjectURL(snapUrl);snapUrl=null;$('chat-preview').removeAttribute('src');$('chat-canvas').width=1;$('chat-canvas').height=1;}
  async function camera(){clearSnap();$('chat-preview').hidden=true;$('chat-video').hidden=false;$('chat-retake').hidden=true;$('chat-snap-send').hidden=true;$('chat-take').hidden=false;$('chat-take').disabled=true;$('chat-camera-status').textContent='Membuka kamera…';try{if(!navigator.mediaDevices?.getUserMedia)throw new Error();const s=await navigator.mediaDevices.getUserMedia({audio:false,video:{facingMode:{ideal:'environment'},width:{ideal:1280},height:{ideal:1280}}});if(!$('chat-snap-dialog').open){s.getTracks().forEach(t=>t.stop());return;}stream=s;$('chat-video').srcObject=s;await $('chat-video').play();$('chat-take').disabled=false;$('chat-camera-status').textContent='Foto hanya dikirim setelah Anda memilih Kirim Snap.';}catch(e){$('chat-camera-status').textContent='Kamera tidak tersedia. Izinkan kamera atau coba gunakan HTTPS.';}}
  $('chat-camera').onclick=()=>{$('chat-snap-dialog').showModal();camera();};$('chat-retake').onclick=camera;$('chat-snap-dialog').addEventListener('close',clearSnap);
  $('chat-take').onclick=()=>{const v=$('chat-video'),c=$('chat-canvas');if(!v.videoWidth)return;const ratio=Math.min(1,1280/Math.max(v.videoWidth,v.videoHeight));c.width=Math.round(v.videoWidth*ratio);c.height=Math.round(v.videoHeight*ratio);c.getContext('2d').drawImage(v,0,0,c.width,c.height);c.toBlob(blob=>{if(!blob||!$('chat-snap-dialog').open)return;snapBlob=blob;snapKey=uuid();snapUrl=URL.createObjectURL(blob);$('chat-preview').src=snapUrl;$('chat-preview').hidden=false;$('chat-video').hidden=true;stopCamera();$('chat-take').hidden=true;$('chat-snap-send').hidden=false;$('chat-retake').hidden=false;},'image/jpeg',0.85);};
  $('chat-snap-send').onclick=async()=>{if(!group||!snapBlob)return;const b=$('chat-snap-send'),gen=generation;const data=new FormData();data.append('kind',root.querySelector('[name=snap-mode]:checked').value);data.append('client_id',snapKey);data.append('photo',snapBlob,'snap.jpg');b.disabled=true;try{await request(`/groups/${group.id}/messages`,'POST',data);$('chat-snap-dialog').close();if(gen===generation)await loadMessages();}catch(e){$('chat-camera-status').textContent=e.message+' Coba kirim kembali.';}finally{b.disabled=false;}};
  function clearView(){clearTimeout(viewTimer);if(viewUrl)URL.revokeObjectURL(viewUrl);viewUrl=null;$('chat-view').removeAttribute('src');}$('chat-view-dialog').addEventListener('close',clearView);
  async function openSnap(m){if(!group||!m.can_open)return;if(m.kind==='once'&&!confirm('Buka Snap sekali lihat? Setelah dibuka tidak bisa dilihat ulang.'))return;const gen=generation,id=group.id;m.can_open=false;render();try{const blob=await request(`/groups/${id}/snaps/${m.id}`,'POST',{},true);if(gen!==generation)return;clearView();viewUrl=URL.createObjectURL(blob);$('chat-view').src=viewUrl;$('snap-view-title').textContent=m.kind==='once'?'Snap sekali lihat':'Snap 24 jam';$('snap-view-note').textContent=m.kind==='once'?'Foto ditutup otomatis setelah 10 detik. Tangkapan layar tidak dapat dicegah di web.':'Foto tersedia sampai 24 jam sejak dikirim.';$('chat-view-dialog').showModal();if(m.kind==='once'){m.opened=true;viewTimer=setTimeout(()=>{if($('chat-view-dialog').open)$('chat-view-dialog').close();},10000);}else m.can_open=true;render();}catch(e){status(e.message);await loadMessages(true);}}
  for(const b of root.querySelectorAll('[data-close]'))b.onclick=()=>$(b.dataset.close).close();
  document.addEventListener('visibilitychange',()=>{if(document.hidden){if($('chat-view-dialog').open)$('chat-view-dialog').close();if($('chat-snap-dialog').open)$('chat-snap-dialog').close();}});
  window.addEventListener('pagehide',()=>{clearSnap();clearView();});
  async function refreshChat(){
    if(refreshBusy)return;
    refreshBusy=true;
    try{
      await loadGroups();
      const loaded=await loadMessages();
      if(loaded===true&&connectionMessage&&$('chat-status').textContent===connectionMessage)status('');
    }
    catch(e){connectionStatus(e.message);}
    finally{refreshBusy=false;}
  }
  $('chat-retry').onclick=()=>{listStatus('Menghubungkan kembali…');refreshChat();};
  window.addEventListener('offline',()=>connectionStatus('Internet terputus. Pesan baru mungkin belum masuk.'));
  window.addEventListener('online',refreshChat);
  refreshChat();setInterval(()=>{if(!document.hidden)refreshChat();},5000);
})();
