{{-- Guard frontend bersama (layout utama + halaman mandiri invoice/denah):
     pagination manual, tap target >=44px, print bersih, konfirmasi aksi
     finansial, disable tombol saat submit, error validasi per-field,
     pemulihan isian form (old) ke form yang benar, label for/id,
     pattern WhatsApp. Tidak mengubah matematika/validasi server. --}}
<script>try{if(localStorage.getItem("manifest-theme-v2")==="dark"){document.documentElement.dataset.theme="dark";var m=document.querySelector('meta[name="theme-color"]');if(m)m.content="#173A57"}}catch(e){}</script>
<style>
  *,*::before,*::after{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .btn,button,input,select,textarea,summary{min-height:44px}
  .btn{display:inline-flex;align-items:center;justify-content:center}
  .btn.small{min-height:44px;padding-top:10px;padding-bottom:10px}
  input[type="checkbox"],input[type="radio"]{min-height:0;width:22px;height:22px;flex:0 0 auto}
  label.checkline,.checkline{min-height:44px}
  summary{display:flex;align-items:center;padding:6px 0}
  nav.mainnav a,nav.mainnav .nav-toggle,.nav-sub a{min-height:44px}
  /* Submenu Invoice/Lainnya: wrap, bukan scroll horizontal.
     JANGAN overflow:visible !important di sini: panel Lainnya HP
     (fixed di atas dock) jadi meluber keluar layar dan tidak bisa
     scroll. Panel dibatasi tingginya + overflow-y:auto di layout;
     guard hanya memastikan tidak ada scroll horizontal. */
  .nav-sub{flex-wrap:wrap;overflow-x:hidden}
  .bell{width:44px!important;height:44px!important}
  .logout{min-height:44px}
  table.cal .chip{min-height:44px;display:flex;align-items:center}
  table.cal td>a:not(.chip){display:inline-flex;align-items:center;min-height:44px;padding:0 6px}
  button[disabled],.btn[disabled],input[disabled]{opacity:.55;cursor:not-allowed!important;pointer-events:none}
  .field-error{color:#B4233F;font-size:13px;font-weight:600;margin-top:5px;line-height:1.4}
  input[aria-invalid="true"],select[aria-invalid="true"],textarea[aria-invalid="true"]{
    border-color:#C62F4D!important;box-shadow:0 0 0 3px rgba(198,47,77,.16)!important}
  /* Alur kerja: aksi harian, disclosure ringkas dan kontras status dalam tema gelap. */
  @media screen {
    body.app-shell .ops-filter{padding:14px 16px;border-bottom:1px solid var(--workspace-line);margin-bottom:16px}
    body.app-shell .ops-filter label{margin:0 0 5px}
    body.app-shell details.ops-disclosure{scroll-margin-top:16px}
    body.app-shell details.ops-disclosure>summary{cursor:pointer;font-weight:700;gap:8px}
    body.app-shell details.ops-disclosure>summary::after{content:'+';margin-left:auto;font-size:19px;color:var(--workspace-selected-ink)}
    body.app-shell details.ops-disclosure[open]>summary::after{content:'−'}
    body.app-shell details.participant-actions.ops-disclosure[open]>summary::after{content:'−'}
    body.app-shell details.participant-more{border-top:1px solid var(--workspace-line);margin-top:10px}
    body.app-shell .ops-risk-zone{border-top:1px solid var(--workspace-line);padding-top:10px;margin-top:18px}
    body.app-shell .ops-quick h2{margin:0 0 10px}
    body.app-shell .ops-quick-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:10px;margin-bottom:16px}
    body.app-shell .ops-quick-grid .btn.ghost,body.app-shell .ops-today .btn.ghost{background:var(--workspace-surface);color:var(--workspace-selected-ink);border:1px solid var(--workspace-line);box-shadow:none}
    body.app-shell .ops-quick-grid .btn.ghost:hover,body.app-shell .ops-today .btn.ghost:hover{background:var(--workspace-selected);transform:none}
    body.app-shell .ops-quick-grid .btn{display:flex;flex-direction:column;align-items:flex-start;text-align:left;padding:14px;gap:4px;line-height:1.4}
    body.app-shell .ops-quick-grid small{font-size:12px;font-weight:500;color:var(--workspace-muted)}
    body.app-shell .ops-today {margin:0 0 20px}
    body.app-shell .ops-upcoming-row{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 0;border-top:1px solid var(--workspace-line)}
    body.app-shell .ops-upcoming-row:first-of-type{margin-top:8px}
    body.app-shell .ops-upcoming-row>div{min-width:0}
    body.app-shell .ops-upcoming-row>.btn{flex-shrink:0}
    html[data-theme="dark"] .field-error{color:#FFB9C9}
    html[data-theme="dark"] body.app-shell .ops-invoice-overdue{color:#FFB9C9}
    html[data-theme="dark"] body.app-shell .ops-invoice-unpaid{color:#FFD77C}
    html[data-theme="dark"] body.app-shell .ops-invoice-paid{color:#A7F3D0}
    body.app-shell .ops-invoice-overdue{color:#B4233F}
    body.app-shell .ops-invoice-unpaid{color:#7A5600}
    body.app-shell .ops-invoice-paid{color:#06663A}
    @media(max-width:520px){
      body.app-shell .ops-quick-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
      body.app-shell .ops-quick-grid .btn{padding:12px;font-size:13px}
      body.app-shell .ops-upcoming-row{flex-wrap:wrap}
    }
  }
  /* Pagination links() Laravel tanpa Tailwind: styling manual.
     Blok mobile (div pertama) & desktop (div kedua) bergantian. */
  nav[aria-label="Pagination Navigation"]{display:flex;flex-wrap:wrap;gap:10px;align-items:center;
    justify-content:space-between;margin:18px 0;font-size:14px}
  nav[aria-label="Pagination Navigation"]>div{display:flex;flex-wrap:wrap;gap:8px;align-items:center;min-width:0}
  nav[aria-label="Pagination Navigation"] p{margin:0;color:#4E6B7A}
  nav[aria-label="Pagination Navigation"] a,nav[aria-label="Pagination Navigation"] span[aria-current],
  nav[aria-label="Pagination Navigation"] span[aria-disabled]{
    display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;
    padding:8px 13px;border:1px solid rgba(0,119,204,.35);border-radius:12px;background:#fff;
    color:#0077CC;text-decoration:none;font-weight:600;box-sizing:border-box}
  nav[aria-label="Pagination Navigation"] a:hover{background:#EAF7FF}
  nav[aria-label="Pagination Navigation"] span[aria-current]{background:#00629E;color:#fff;border-color:#00629E}
  nav[aria-label="Pagination Navigation"] span[aria-disabled]{opacity:.45;color:#4E6B7A}
  nav[aria-label="Pagination Navigation"] svg{width:18px;height:18px}
  @media (max-width:640px){
    nav[aria-label="Pagination Navigation"]>div:last-child{display:none}
    nav[aria-label="Pagination Navigation"]>div:first-child{flex:1 1 100%;justify-content:space-between}
  }
  @media (min-width:641px){
    nav[aria-label="Pagination Navigation"]>div:first-child{display:none}
  }
  .pagination{display:flex;flex-wrap:wrap;gap:8px;list-style:none;padding:0;margin:18px 0}
  .pagination .page-link{display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;
    padding:8px 13px;border:1px solid rgba(0,119,204,.35);border-radius:12px;background:#fff;color:#0077CC;text-decoration:none}
  .pagination .active .page-link{background:#00629E;color:#fff}

  /* --- Rapih umum: kata panjang, fokus, tap target, badge status --- */
  .card,.stat,.participant,.notif,.muted,.money,.list-row{overflow-wrap:anywhere}
  img,table{max-width:100%}
  a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible,
  textarea:focus-visible,summary:focus-visible,[tabindex]:focus-visible{
    outline:3px solid #005E94;outline-offset:2px}
  html[data-theme="dark"] a:focus-visible,html[data-theme="dark"] button:focus-visible,
  html[data-theme="dark"] input:focus-visible,html[data-theme="dark"] select:focus-visible,
  html[data-theme="dark"] textarea:focus-visible,html[data-theme="dark"] summary:focus-visible,
  html[data-theme="dark"] [tabindex]:focus-visible{outline:3px solid #FFBC11;outline-offset:2px}
  .seat:focus-visible{outline:3px solid #0077CC;outline-offset:-3px}
  button.swatch{min-width:44px;min-height:44px}
  label:has(>input[type="checkbox"]),label:has(>input[type="radio"]){
    display:flex;align-items:center;gap:9px;min-height:44px;cursor:pointer}
  .participant a:not(.btn),.notif a:not(.btn),p.muted>a{
    display:inline-flex;align-items:center;min-height:44px}
  .badge.open,.badge.sent{background:#E1F3FF;color:#00629E;border-color:#A8DCFA}
  .badge.closed,.badge.received{background:#E2F6EC;color:#06663A;border-color:#A9DFC2}
  .badge.expired{background:#FDE8ED;color:#A61E3C;border-color:#F3B8C6}
  .badge.deleted{background:#EEF2F5;color:#4E6B7A;border-color:rgba(11,60,90,.2)}
  .btn[aria-disabled="true"],.btn.disabled{opacity:.55;cursor:not-allowed;pointer-events:none}
  /* Kepala halaman: judul + tombol aksi tidak saling menabrak kartu
     statistik di bawahnya (tombol tidak menyusut/menimpa border). */
  .page-head{display:flex;flex-wrap:wrap;gap:12px 16px;align-items:flex-start;
    justify-content:space-between;margin-bottom:18px}
  .page-head>*{min-width:0}
  .page-head>.page-head-text{flex:1 1 260px}
  .page-head>.btn,.page-head>.row{flex:0 0 auto;margin-top:8px}
  .row.between{row-gap:12px}
  .row.between>*{min-width:0}
  /* Banner status dokumen (draft/closed/expired) + watermark cetak. */
  .status-banner{border-radius:14px;padding:12px 16px;margin:12px 0;font-weight:700;
    background:#FFF3D6;border:1.5px solid #F0D48A;color:#7A5600}
  .status-banner.bad{background:#FDE8ED;border-color:#F3B8C6;color:#8C1D34}
  .status-banner.ok{background:#E2F6EC;border-color:#A9DFC2;color:#06663A}
  .doc-kop{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;
    flex-wrap:wrap;border-bottom:2px solid rgba(0,170,255,.35);padding-bottom:14px;margin-bottom:14px}
  .doc-kop img{width:min(190px,55vw);height:auto}
  .doc-kop .doc-title{font-size:22px;font-weight:800;letter-spacing:.04em;color:#0B2B40;text-align:right}
  .doc-sign{margin-top:28px;text-align:right}
  .doc-sign img{width:150px;max-width:60vw;height:auto}
  .doc-sign .sign-space{height:72px}
  .doc-sign .sign-name{font-weight:700}
  .print-only{display:none}
  input[readonly].auto-amount{background:#EEF4F8;color:#4E6B7A}
  @media (max-width:1099px){
    /* Panel Lainnya di atas dock: selalu bisa scroll sendiri,
       tidak meluber ke atas layar (HP maupun tablet). */
    .nav-sub{max-height:min(64dvh,calc(100dvh - 148px));overflow-y:auto!important;
      overscroll-behavior:contain;-webkit-overflow-scrolling:touch}
  }
  @media (max-width:640px){
    .page-head>.btn{margin-top:0}
  }

  /* --- Shell halaman invoice mandiri: bar atas (brand + cari +
     tema) dan mode gelap untuk chrome di sekeliling lembar.
     Lembar invoice (.sheet) sendiri tetap putih seperti kertas,
     termasuk saat dicetak. --- */
  .invoice-shell-bar{max-width:1420px;margin:14px auto 0;padding:10px 14px;
    width:calc(100% - 36px);gap:10px;box-sizing:border-box;
    background:rgba(255,255,255,.88);border:1px solid rgba(11,60,90,.14);
    border-radius:26px;box-shadow:0 10px 26px rgba(11,60,90,.10);
    font-family:'Poppins',Arial,sans-serif;box-sizing:border-box}
  .invoice-shell-bar .shell-brand{flex:1 1 auto;min-width:0;font-weight:800;
    color:#0B2B40;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .invoice-shell-bar .shell-brand small{display:block;font-weight:500;font-size:11px;
    letter-spacing:.12em;text-transform:uppercase;color:#47687C}
  .invoice-shell-bar .shell-action{flex:0 0 auto;display:inline-grid;place-items:center;
    width:44px;height:44px;border-radius:999px;cursor:pointer;color:#0B2B40;
    background:rgba(255,255,255,.9);border:1px solid rgba(11,60,90,.18);
    text-decoration:none;font-family:inherit;padding:0}
  .invoice-shell-bar .shell-action svg{width:20px;height:20px}
  .invoice-shell-bar .icon-sun{display:none}
  html[data-theme="dark"] .invoice-shell-bar .icon-sun{display:block}
  html[data-theme="dark"] .invoice-shell-bar .icon-moon{display:none}
  body.embed .invoice-shell-bar{display:none}
  input::placeholder,textarea::placeholder{opacity:1}
  html[data-theme="dark"] body.invoice-standalone{
    background:linear-gradient(165deg,#315E83,#1E4767 55%,#173A57);color:#F2F8FC}
  html[data-theme="dark"] body.invoice-standalone .invoice-shell-bar,
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone{
    background:rgba(38,72,98,.92);border-color:rgba(190,228,250,.36)}
  html[data-theme="dark"] body.invoice-standalone .shell-brand{color:#fff}
  html[data-theme="dark"] body.invoice-standalone .shell-brand small{color:#C9DEEA}
  html[data-theme="dark"] body.invoice-standalone .shell-action{
    background:rgba(255,255,255,.16);color:#fff;border-color:rgba(190,228,250,.4)}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a{color:#EFF7FC}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a:hover{
    background:rgba(255,255,255,.16);color:#fff}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a.active{
    background:linear-gradient(145deg,#0077CC,#00629E);color:#fff}
  html[data-theme="dark"] body.invoice-standalone .editpanel{
    background:rgba(38,72,98,.94);color:#F2F8FC;box-shadow:0 12px 32px rgba(4,26,42,.35)}
  html[data-theme="dark"] body.invoice-standalone .editpanel input,
  html[data-theme="dark"] body.invoice-standalone .editpanel select,
  html[data-theme="dark"] body.invoice-standalone .editpanel textarea{
    background:rgba(16,44,66,.85);border-color:rgba(190,228,250,.36);color:#fff}
  html[data-theme="dark"] body.invoice-standalone .editpanel input::placeholder,
  html[data-theme="dark"] body.invoice-standalone .editpanel textarea::placeholder{
    color:#E3F1F9;opacity:1}
  html[data-theme="dark"] body.invoice-standalone .editpanel a{color:#BDE9FF}
  html[data-theme="dark"] body.invoice-standalone .hint,
  html[data-theme="dark"] body.invoice-standalone .topactions h1{color:#EFF7FC}
  html[data-theme="dark"] body.invoice-standalone .totals-box{
    background:rgba(16,44,66,.72);border-color:rgba(190,228,250,.32)}
  html[data-theme="dark"] body.invoice-standalone .btn.ghost{
    background:rgba(255,255,255,.16);color:#fff;border-color:rgba(190,228,250,.42)}
  @media (max-width:640px){
    .invoice-shell-bar{width:calc(100% - 24px);padding:9px 12px;border-radius:22px}
    .invoice-shell-bar .shell-brand{font-size:14.5px}
  }
  /* AUDIT v13 invoice shell selaras: bar, nav, aksi & editor
     berbagi tepi kiri/kanan yang sama (lebar calc(100%-36px),
     max-width per halaman); mode gelap slate pekat pola dock
     v12, lembar .sheet tetap putih seperti kertas. */
  @media screen {
    body.invoice-standalone{background:#F1F5F9;color:#102C40}
    body.invoice-standalone :where(.invoice-shell-bar,.mainnav-standalone,.editpanel){
      background:#FFFFFF;border:1px solid #D5E2EB;border-radius:18px;
      box-shadow:0 2px 3px #112F4310,0 8px 24px #112F4307}
    body.invoice-standalone .shell-action{background:#F7FAFC;border:1px solid #D5E2EB;border-radius:11px;box-shadow:none}
    body.invoice-standalone .mainnav-standalone a{border-radius:10px}
    body.invoice-standalone .mainnav-standalone a.active{background:#E5F4FC;color:#005A8C;font-weight:700}
    body.invoice-standalone .topactions h1{font-weight:700;letter-spacing:-.035em}
    body.invoice-standalone .editpanel :where(input,select,textarea){border-color:#D5E2EB;border-radius:11px}
    body.invoice-standalone .editpanel .item-row{border-color:#D5E2EB;background:#F7FAFC}
    body.invoice-standalone .editpanel .totals-box{background:#E5F4FC;border-color:#B9DCEB}
    body.invoice-standalone :where(.btn){min-height:44px;border-radius:11px}
  }
  body.invoice-standalone .topactions{width:calc(100% - 36px);box-sizing:border-box;
    padding-left:0;padding-right:0}
  body.invoice-standalone .editwrap{width:calc(100% - 36px);box-sizing:border-box;
    padding-left:0;padding-right:0}
  body.invoice-standalone .actions{width:calc(100% - 36px);box-sizing:border-box}
  @media (max-width:640px){
    body.invoice-standalone .topactions,body.invoice-standalone .editwrap,
    body.invoice-standalone .actions{width:calc(100% - 24px)}
  }
  @media screen {
  html[data-theme="dark"] body.invoice-standalone{
    background:#0E2130;color:#F2F8FC}
  html[data-theme="dark"] body.invoice-standalone .invoice-shell-bar,
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone,
  html[data-theme="dark"] body.invoice-standalone .editpanel{
    background:#17374D;border-color:#365D74;color:#F2F8FC;box-shadow:0 2px 3px #07192535,0 8px 22px #07192525}
  html[data-theme="dark"] body.invoice-standalone .shell-brand{color:#fff}
  html[data-theme="dark"] body.invoice-standalone .shell-brand small{color:#D9EAF4}
  html[data-theme="dark"] body.invoice-standalone .shell-action{
    background:#102C40;color:#F2F8FC;border-color:#365D74}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a{color:#EFF7FC}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a:hover{
    background:rgba(255,255,255,.16);color:#fff}
  html[data-theme="dark"] body.invoice-standalone .mainnav-standalone a.active{
    background:#22506B;color:#D2EEFF}
  html[data-theme="dark"] body.invoice-standalone .editpanel input,
  html[data-theme="dark"] body.invoice-standalone .editpanel select,
  html[data-theme="dark"] body.invoice-standalone .editpanel textarea{
    background:#102C40;border-color:#365D74;color:#F2F8FC}
  html[data-theme="dark"] body.invoice-standalone .editpanel .item-row{background:#102C40;border-color:#365D74}
  html[data-theme="dark"] body.invoice-standalone .editpanel a{color:#BDE9FF}
  html[data-theme="dark"] body.invoice-standalone .hint,
  html[data-theme="dark"] body.invoice-standalone .topactions h1{color:#EFF7FC}
  html[data-theme="dark"] body.invoice-standalone .totals-box{
    background:#102C40;border-color:#365D74;color:#F2F8FC}
  html[data-theme="dark"] body.invoice-standalone .btn.ghost{
    background:rgba(255,255,255,.14);color:#fff;border-color:rgba(190,228,250,.48)}
  html[data-theme="dark"] body.invoice-standalone .flash{
    background:rgba(6,80,52,.72)!important;border-color:rgba(74,222,158,.55);color:#A7F3D0}
  html[data-theme="dark"] body.invoice-standalone .errors{
    background:rgba(120,20,45,.72);border-color:rgba(255,143,168,.55);color:#FFC9D4}
  }
  @media print{.invoice-shell-bar{display:none!important}}
  @page{margin:10mm;@bottom-right{content:"Page " counter(page) " of " counter(pages);
    font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#555}}
  @media print{
    /* KRITIS denah: kursi admin adalah <button class="seat"> — jangan
       ikut disembunyikan. Tombol UI lain + field edit form tidak
       ikut tercetak (Ctrl+P di form tidak mencetak field edit). */
    .no-print,nav.mainnav,.nav-sub,button:not(.seat),.btn,input,select,textarea,
    summary,label,.field-error,.flash,.errors,
    nav[aria-label="Pagination Navigation"],.pagination{display:none!important}
    button.seat{display:block!important}
    .print-only{display:block!important}
    details:not([open]){display:none!important}
    a{color:inherit;text-decoration:none}
    .sheet{box-shadow:none!important}
    table.items thead{display:table-header-group}
    table.items tr{break-inside:avoid;page-break-inside:avoid}
    .sheet .mid,.sheet .bottom,.sheet table.totals{break-inside:avoid;page-break-inside:avoid}
    /* Nomor halaman statis "Page 1 of 1" salah untuk multi-halaman:
       diganti counter @page di atas. */
    .sheet .page{display:none!important}
  }
</style>
<script>
(function () {
  var fieldErrors = @json($errors->toArray() ?? []);
  var oldInput = @json(session()->getOldInput() ?? []);
  var WA_PATTERN = '(\\+62|0062|62|0)[0-9\\s\\(\\)\\-]{7,18}';
  var WA_TITLE = 'Format 08xxxxxxxxxx (9-15 digit), boleh +62, spasi, atau strip';

  function isFinancial(form) {
    if (form.hasAttribute('data-financial')) return true;
    if (form.querySelector('input[name="_idem"]')) return true;
    var action = (form.getAttribute('action') || '').toLowerCase();
    return /payment|pembayaran|invoice|receipt|kwitansi|purchase|estimate|inventory|stok|refund|reschedule|participant|peserta|trip|seat|kursi/.test(action)
      || !!form.querySelector('[name="amount"],[name="paid"],[name="refund_amount"],[name="price_per_person"],[name="pax"],[name^="discount_"],[name^="tax_"]');
  }

  function flattenOld(obj, prefix, out) {
    Object.keys(obj || {}).forEach(function (key) {
      var name = prefix ? prefix + '[' + key + ']' : key;
      var value = obj[key];
      if (value !== null && typeof value === 'object') flattenOld(value, name, out);
      else out[name] = value;
    });
    return out;
  }

  function errorFieldName(key) {
    // items.0.qty -> items[0][qty]
    var parts = String(key).split('.');
    return parts[0] + parts.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
  }

  function findField(scope, name) {
    if (!scope) return null;
    var fields = scope.querySelectorAll('input,select,textarea');
    for (var i = 0; i < fields.length; i++) if (fields[i].name === name) return fields[i];
    return null;
  }

  function storedForm() {
    try { return JSON.parse(sessionStorage.getItem('manifest:last-form') || 'null'); }
    catch (e) { return null; }
  }

  function matchStoredForm() {
    var stored = storedForm();
    if (!stored) return null;
    if (stored.id) {
      var byId = document.getElementById(stored.id);
      if (byId && byId.tagName === 'FORM') return byId;
    }
    var allForms = document.querySelectorAll('form');
    if (typeof stored.index === 'number' && allForms[stored.index]
        && allForms[stored.index].action === stored.action) return allForms[stored.index];
    var candidates = Array.prototype.filter.call(allForms, function (form) {
      return form.action === stored.action;
    });
    if (candidates.length === 1) return candidates[0];
    // Beberapa form action sama: pilih yang field-nya paling cocok.
    var best = null, bestScore = -1;
    candidates.forEach(function (form) {
      var names = Array.prototype.map.call(form.querySelectorAll('input,select,textarea'), function (el) { return el.name; });
      var score = (stored.fields || []).filter(function (n) { return names.indexOf(n) >= 0; }).length;
      if (score > bestScore) { bestScore = score; best = form; }
    });
    return best;
  }

  function restoreOldAndErrors() {
    var hasErrors = Object.keys(fieldErrors).length > 0;
    var form = hasErrors ? matchStoredForm() : null;
    if (!hasErrors) {
      try { sessionStorage.removeItem('manifest:last-form'); } catch (e) {}
      return;
    }
    if (form) {
      var flat = flattenOld(oldInput, '', {});
      Object.keys(flat).forEach(function (name) {
        if (['_token', '_method', '_idem'].indexOf(name) >= 0) return;
        if (/password/i.test(name)) return;
        var el = findField(form, name);
        if (!el || el.type === 'file' || el.type === 'hidden') return;
        if (el.type === 'checkbox' || el.type === 'radio') {
          el.checked = String(el.value) === String(flat[name]);
        } else {
          el.value = flat[name] === null ? '' : flat[name];
        }
      });
      var details = form.closest('details');
      if (details) details.open = true;
      form.dispatchEvent(new Event('input', {bubbles: true}));
      form.dispatchEvent(new Event('change', {bubbles: true}));
    }
    var firstInvalid = null;
    Object.keys(fieldErrors).forEach(function (key) {
      var name = errorFieldName(key);
      var el = findField(form, name);
      if (!el && !form) {
        // Tanpa form tersimpan: hanya tempel bila field itu ada di
        // tepat satu form di halaman (tidak salah form).
        var owners = [];
        document.querySelectorAll('form').forEach(function (f) {
          if (findField(f, name)) owners.push(f);
        });
        if (owners.length === 1) el = findField(owners[0], name);
      }
      if (!el) return;
      el.setAttribute('aria-invalid', 'true');
      var messages = fieldErrors[key] || [];
      messages.forEach(function (message, i) {
        var id = (el.id || name.replace(/[^a-zA-Z0-9_-]/g, '-')) + '-error' + (i ? '-' + i : '');
        if (document.getElementById(id)) return;
        var div = document.createElement('div');
        div.className = 'field-error';
        div.id = id;
        div.setAttribute('role', 'alert');
        div.textContent = message;
        var anchor = el.closest('label') || el;
        anchor.insertAdjacentElement('afterend', div);
        var describedBy = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (describedBy.indexOf(id) < 0) describedBy.push(id);
        el.setAttribute('aria-describedby', describedBy.join(' '));
      });
      if (!firstInvalid) firstInvalid = el;
    });
    try { sessionStorage.removeItem('manifest:last-form'); } catch (e) {}
    if (firstInvalid) {
      var box = firstInvalid.closest('details');
      while (box) {
        box.open = true;
        box = box.parentElement && box.parentElement.closest('details');
      }
      setTimeout(function () {
        firstInvalid.scrollIntoView({behavior: 'smooth', block: 'center'});
        firstInvalid.focus({preventScroll: true});
      }, 60);
    } else if (form) {
      setTimeout(function () { form.scrollIntoView({behavior: 'smooth', block: 'center'}); }, 60);
    }
  }

  function associateLabels() {
    var counter = 0;
    document.querySelectorAll('label').forEach(function (label) {
      var control = label.querySelector('input,select,textarea');
      if (!control && label.nextElementSibling
          && /^(INPUT|SELECT|TEXTAREA)$/.test(label.nextElementSibling.tagName)) {
        control = label.nextElementSibling;
      }
      if (!control) {
        // Label tanpa kontrol di dalamnya: cari kontrol berikutnya
        // di wadah yang sama (pola <div><label>..</label><input></div>).
        var scope = label.parentElement;
        if (scope) {
          var controls = scope.querySelectorAll(':scope > input,:scope > select,:scope > textarea');
          if (controls.length === 1) control = controls[0];
        }
      }
      if (!control || control.type === 'hidden') return;
      if (!control.id) {
        do { counter++; control.id = 'field-' + counter; } while (document.getElementById(control.id) !== control);
      }
      if (!label.getAttribute('for')) label.setAttribute('for', control.id);
    });
  }

  function waPatterns() {
    document.querySelectorAll('input[name="whatsapp"],input[name$="_whatsapp"],input[name="mobile"]').forEach(function (input) {
      if (!input.getAttribute('pattern')) input.setAttribute('pattern', WA_PATTERN);
      if (!input.getAttribute('title')) input.setAttribute('title', WA_TITLE);
      if (!input.getAttribute('type') || input.getAttribute('type') === 'text') input.setAttribute('type', 'tel');
      input.setAttribute('inputmode', 'tel');
      input.setAttribute('autocomplete', 'tel');
      if (!input.dataset.waBound) {
        input.dataset.waBound = '1';
        input.addEventListener('input', function () {
          var raw = input.value.trim();
          if (raw === '') { input.setCustomValidity(''); return; }
          var digits = raw.replace(/[\s\-()]/g, '');
          if (digits.indexOf('+62') === 0) digits = '0' + digits.slice(3);
          else if (digits.indexOf('62') === 0 && digits.length > 10) digits = '0' + digits.slice(2);
          input.setCustomValidity(/^0\d{8,14}$/.test(digits) ? '' : WA_TITLE);
        });
      }
    });
  }

  function rpText(v) {
    var n = parseInt(String(v).replace(/[^0-9-]/g, ''), 10);
    return isNaN(n) ? String(v) : 'Rp' + n.toLocaleString('id-ID');
  }
  function fieldLabel(form, el) {
    if (el.getAttribute('aria-label')) return el.getAttribute('aria-label');
    var lab = el.closest('label');
    if (!lab && el.id) lab = form.querySelector('label[for="' + el.id + '"]');
    if (lab) return lab.textContent.replace(/\s+/g, ' ').trim().replace(/\*$/, '').trim();
    return el.name;
  }
  function confirmMessage(form) {
    if (form.dataset.confirm) return form.dataset.confirm;
    if (form.dataset.confirmSummary) {
      var lines = [form.dataset.confirmSummary];
      form.querySelectorAll('input').forEach(function (el) {
        if (el.type === 'hidden' || !isMoneyName(el.name)) return;
        var v = normalizeMoney(el.value);
        if (v !== '' && v !== '0') lines.push(fieldLabel(form, el) + ': ' + rpText(v));
      });
      var totalSel = form.dataset.confirmTotalSelector;
      if (totalSel) {
        var t = document.querySelector(totalSel);
        if (t && t.textContent.trim()) lines.push('Total: ' + t.textContent.trim());
      }
      if (form.dataset.confirmExtra) lines.push(form.dataset.confirmExtra);
      lines.push('Lanjutkan?');
      return lines.join('\n');
    }
    if (form.hasAttribute('data-confirm-stock')) {
      var type = form.querySelector('[name="type"]');
      var qty = form.querySelector('[name="qty"]');
      var typeText = type && type.options[type.selectedIndex] ? type.options[type.selectedIndex].text : 'Mutasi stok';
      return typeText + ' ' + (qty ? qty.value : '') + ' ' + (form.dataset.unit || '')
        + ' untuk "' + (form.dataset.itemName || 'item ini') + '"? Stok akan berubah.';
    }
    if (form.hasAttribute('data-confirm-reschedule')) {
      var select = form.querySelector('[name="to_trip_id"]');
      var dest = select && select.options[select.selectedIndex] ? select.options[select.selectedIndex].text : 'trip tujuan';
      return 'Reschedule ' + (form.dataset.participantName || 'peserta ini') + ' ke ' + dest + '?';
    }
    var changed = form.getAttribute('data-confirm-if-changed');
    if (changed) {
      var parts = [];
      changed.split(',').forEach(function (name) {
        name = name.trim();
        var el = findField(form, name);
        if (!el) return;
        var original = el.getAttribute('data-original-value');
        if (original === null) original = form.getAttribute('data-original-' + name.replace(/_/g, '-'));
        if (original !== null && String(el.value) !== String(original)) {
          parts.push((el.getAttribute('data-change-label') || name) + ' ' + original + ' → ' + el.value);
        }
      });
      if (parts.length) {
        return 'Ubah ' + parts.join(', ') + '? '
          + (form.dataset.changeWarning || 'Tagihan/sisa peserta ikut berubah mengikuti nilai baru.');
      }
    }
    return null;
  }

  function guardForms() {
    document.querySelectorAll('form').forEach(function (form) {
      if (form.dataset.guardBound) return;
      form.dataset.guardBound = '1';
      form.addEventListener('submit', function (e) {
        if (e.defaultPrevented) return;
        if (form.dataset.submitting === '1') { e.preventDefault(); return; }
        var message = confirmMessage(form);
        if (message && !confirm(message)) { e.preventDefault(); return; }
        var method = (form.getAttribute('method') || 'get').toLowerCase();
        if (method === 'get') return;
        try {
          sessionStorage.setItem('manifest:last-form', JSON.stringify({
            id: form.id || '',
            index: Array.prototype.indexOf.call(document.querySelectorAll('form'), form),
            action: form.action,
            fields: Array.prototype.map.call(
              form.querySelectorAll('input,select,textarea'), function (el) { return el.name; })
          }));
        } catch (err) {}
        // Semua form POST (termasuk semua form finansial): cegah
        // submit dobel + disable tombol setelah submit berjalan.
        form.dataset.submitting = '1';
        form.dataset.dirty = '';
        form.setAttribute('aria-busy', 'true');
        var buttons = form.querySelectorAll('button[type="submit"],button:not([type]),input[type="submit"]');
        setTimeout(function () {
          buttons.forEach(function (btn) { btn.disabled = true; btn.dataset.guardDisabled = '1'; });
          // Tombol submit di luar form (form="...") ikut dinonaktifkan.
          if (form.id) document.querySelectorAll('button[form="' + form.id + '"]')
            .forEach(function (btn) { btn.disabled = true; btn.dataset.guardDisabled = '1'; });
        }, 0);
      });
    });
    window.addEventListener('pageshow', function () {
      // bfcache: semua tombol yang dinonaktifkan guard (termasuk
      // tombol submit eksternal form="...") aktif lagi.
      document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
        form.dataset.submitting = '';
        form.removeAttribute('aria-busy');
      });
      document.querySelectorAll('[data-guard-disabled="1"]').forEach(function (btn) {
        delete btn.dataset.guardDisabled;
        if (!btn.hasAttribute('data-stay-disabled')) btn.disabled = false;
      });
    });
  }


  /* Nominal Rupiah: "345.000" harus terbaca 345000, bukan 345.
     Titik = pemisah ribuan, koma = desimal (",00" dibuang).
     Qty/persen: koma desimal dinormalisasi jadi titik. */
  var MONEY_NAMES = ['amount', 'paid', 'refund_amount', 'price_per_person',
    'rate', 'discount_amount', 'tax_amount', 'purchase_price', 'selling_price'];
  function isMoneyName(name) {
    if (!name) return false;
    if (MONEY_NAMES.indexOf(name) >= 0) return true;
    if (/\[rate\]$/.test(name)) return true;
    return /_(amount|price)$/.test(name) && !/percent/.test(name);
  }
  function normalizeMoney(value) {
    var text = String(value == null ? '' : value).trim().replace(/^rp\.?\s*/i, '');
    if (text === '') return '';
    var m = /^(\d{1,3}(?:\.\d{3})+|\d+)(?:,0{1,2})?$/.exec(text);
    if (!m) return text;
    return m[1].replace(/\./g, '').replace(/^0+(?=\d)/, '');
  }
  function moneyInputs() {
    return Array.prototype.filter.call(
      document.querySelectorAll('input'), function (el) {
        return el.type !== 'hidden' && isMoneyName(el.name);
      });
  }
  function validateMoney(el) {
    var v = normalizeMoney(el.value);
    if (v === '') { el.setCustomValidity(''); return; }
    if (!/^-?\d+$/.test(v)) {
      el.setCustomValidity('Nominal harus angka bulat rupiah, cth. 345000 atau 345.000');
      return;
    }
    var n = parseInt(v, 10);
    var min = el.getAttribute('min'), max = el.getAttribute('max');
    if (min !== null && min !== '' && n < parseFloat(min)) {
      el.setCustomValidity('Nominal minimal ' + rpText(min)); return;
    }
    if (max !== null && max !== '' && n > parseFloat(max)) {
      el.setCustomValidity('Nominal maksimal ' + rpText(max)); return;
    }
    el.setCustomValidity('');
  }
  function setupMoneyInputs() {
    moneyInputs().forEach(function (el) {
      // type=text supaya "345.000"/"345.000,00" bisa diketik dan
      // dinormalisasi; min/max tetap dicek manual di validateMoney.
      if (el.type === 'number') el.type = 'text';
      el.setAttribute('inputmode', 'numeric');
      el.setAttribute('autocomplete', 'off');
      el.dataset.money = '1';
      if (el.value) el.value = normalizeMoney(el.value);
      validateMoney(el);
    });
    document.querySelectorAll('input[type="number"]').forEach(function (el) {
      if (el.step && el.step !== '1') {
        // Qty/persen/stok desimal: type=text + inputmode decimal
        // supaya koma desimal ("1,5") tidak dihapus browser;
        // dinormalisasi jadi titik sebelum preview/submit.
        el.type = 'text';
        el.setAttribute('inputmode', 'decimal');
        el.dataset.decimal = '1';
        if (el.value) el.value = el.value.replace('.', ',');
      } else if (!el.getAttribute('inputmode')) {
        el.setAttribute('inputmode', 'numeric');
      }
    });
    // Capture phase: normalisasi SEBELUM handler preview halaman
    // membaca nilai pada event input yang sama.
    document.addEventListener('input', function (e) {
      var el = e.target;
      if (!el || el.tagName !== 'INPUT') return;
      if (el.dataset.money === '1') {
        // JANGAN menulis ulang teks saat mengetik: "345.000,0"
        // yang dinormalisasi jadi "345000" membuat ketikan "0"
        // berikutnya menempel jadi 3450000 (10x lipat). Teks
        // dipertahankan apa adanya; normalisasi hanya saat
        // focusout/submit, preview membaca format Indonesia.
        validateMoney(el);
      } else if (el.type === 'number' && el.step && el.step !== '1'
          && el.value.indexOf(',') >= 0) {
        el.value = el.value.replace(',', '.');
      }
    }, true);
    document.addEventListener('focusout', function (e) {
      var el = e.target;
      if (el && el.dataset && el.dataset.money === '1') {
        el.value = normalizeMoney(el.value);
        validateMoney(el);
      }
    });
    document.addEventListener('submit', function (e) {
      e.target.querySelectorAll('input[data-money="1"]').forEach(function (el) {
        el.value = normalizeMoney(el.value);
        validateMoney(el);
      });
      e.target.querySelectorAll('input[data-decimal="1"]').forEach(function (el) {
        el.value = el.value.trim().replace(',', '.');
      });
    }, true);
    document.addEventListener('input', function (e) {
      var el = e.target;
      if (!el || !el.dataset || el.dataset.decimal !== '1') return;
      var v = el.value.trim();
      if (v === '') { el.setCustomValidity(''); return; }
      if (!/^\d+([.,]\d{1,2})?$/.test(v)) {
        el.setCustomValidity('Isi angka, desimal pakai koma. Cth. 1,5');
        return;
      }
      var n = parseFloat(v.replace(',', '.'));
      var min = el.getAttribute('min'), max = el.getAttribute('max');
      if (min !== null && min !== '' && n < parseFloat(min)) {
        el.setCustomValidity('Minimal ' + min.replace('.', ',')); return;
      }
      if (max !== null && max !== '' && n > parseFloat(max)) {
        el.setCustomValidity('Maksimal ' + max.replace('.', ',')); return;
      }
      el.setCustomValidity('');
    });
  }

  /* Konfirmasi link/aksi non-form (Kirim WA / Cetak dokumen draft). */
  function setupConfirmLinks() {
    document.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-confirm-link]') : null;
      if (el && el.dataset.confirmLink && !confirm(el.dataset.confirmLink)) {
        e.preventDefault();
        e.stopPropagation();
      }
    }, true);
  }

  /* Peringatan perubahan belum disimpan. */
  function formSnapshot(form) {
    var parts = [];
    form.querySelectorAll('input,select,textarea').forEach(function (el) {
      if (['_token', '_idem', '_method'].indexOf(el.name) >= 0) return;
      if (el.type === 'file') parts.push(el.name + '=' + (el.files && el.files[0] ? el.files[0].name : ''));
      else if (el.type === 'checkbox' || el.type === 'radio') parts.push(el.name + '=' + (el.checked ? el.value : ''));
      else parts.push(el.name + '=' + el.value);
    });
    return parts.join('&');
  }
  function setupDirtyWarning() {
    var forms = Array.prototype.filter.call(document.querySelectorAll('form'), function (form) {
      var method = (form.getAttribute('method') || 'get').toLowerCase();
      return method !== 'get' && form.id !== 'login-form'
        && !form.hasAttribute('data-no-dirty')
        && form.querySelector('input:not([type="hidden"]),select,textarea');
    });
    forms.forEach(function (form) {
      form.dataset.snapshot = formSnapshot(form);
      var check = function () {
        form.dataset.dirty = formSnapshot(form) !== form.dataset.snapshot ? '1' : '';
      };
      form.addEventListener('input', check);
      form.addEventListener('change', check);
    });
    window.addEventListener('beforeunload', function (e) {
      // Bandingkan langsung: perubahan programatik (pilih kursi,
      // autofill nominal) juga terdeteksi.
      var dirty = forms.some(function (form) {
        return form.dataset.submitting !== '1'
          && formSnapshot(form) !== form.dataset.snapshot;
      });
      if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });
  }

  /* Password baru: konfirmasi harus sama (minlength di HTML). */
  function setupPasswordMatch() {
    var pw = document.querySelector('input[name="password"]');
    var confirmPw = document.querySelector('input[name="password_confirmation"]');
    if (!pw || !confirmPw) return;
    var check = function () {
      confirmPw.setCustomValidity(
        confirmPw.value && confirmPw.value !== pw.value
          ? 'Ulangi password baru tidak sama.' : '');
    };
    pw.addEventListener('input', check);
    confirmPw.addEventListener('input', check);
  }

  function syncThemeUi() {
    var dark = document.documentElement.dataset.theme === 'dark';
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });
    var meta = document.querySelector('meta[name="theme-color"]');
    if (meta) meta.content = dark ? '#173A57' : '#DDF2FF';
  }
  function setupThemeToggles() {
    syncThemeUi();
    // Halaman layout utama sudah mengikat tombolnya sendiri
    // (data-theme-bound); halaman invoice mandiri diikat di sini
    // supaya tidak terjadi toggle ganda yang saling meniadakan.
    document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
      if (btn.dataset.themeBound) return;
      btn.dataset.themeBound = '1';
      btn.addEventListener('click', function () {
        var dark = document.documentElement.dataset.theme === 'dark';
        if (dark) { delete document.documentElement.dataset.theme; }
        else { document.documentElement.dataset.theme = 'dark'; }
        try { localStorage.setItem('manifest-theme-v2', dark ? 'light' : 'dark'); } catch (e) {}
        syncThemeUi();
      });
    });
  }

  function init() {
    setupThemeToggles();
    setupMoneyInputs();
    associateLabels();
    waPatterns();
    restoreOldAndErrors();
    guardForms();
    setupConfirmLinks();
    setupDirtyWarning();
    setupPasswordMatch();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
</script>
