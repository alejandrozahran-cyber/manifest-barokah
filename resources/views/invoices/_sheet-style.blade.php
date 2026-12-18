{{-- CSS lembar invoice contoh asli; dipakai halaman invoice + preview live edit. --}}
<script>
// Gambar TTD/logo kadang gagal muat: coba sekali lagi (cache-bust),
// lalu sembunyikan + tampilkan ruang kosong supaya tidak ada ikon broken.
window.__sigRetry = function (img) {
  if (!img || !img.getAttribute('src')) { if (img) img.style.display = 'none'; return; }
  if (!img.dataset.sigRetried && !/^data:/.test(img.src)) {
    img.dataset.sigRetried = '1';
    img.src = img.src + (img.src.indexOf('?') >= 0 ? '&' : '?') + 'retry=' + Date.now();
    return;
  }
  img.style.display = 'none';
  var box = img.closest('.sign') || img.parentElement;
  var empty = box ? box.querySelector('[data-pv-empty="signature"]') : null;
  if (empty) { empty.style.display = ''; empty.style.height = '84px'; }
  if (img.dataset.fallbackText && box && !box.querySelector('.sig-fallback')) {
    var span = document.createElement('span');
    span.className = 'sig-fallback muted';
    span.textContent = img.dataset.fallbackText;
    img.insertAdjacentElement('afterend', span);
  }
};
</script>
<style>
  .sheet,.sheet *{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .sheet table.items thead{display:table-header-group}
  .sheet table.items tr{break-inside:avoid;page-break-inside:avoid}
  .sheet{background:#fff;max-width:820px;margin:18px auto;padding:42px 46px 30px;min-height:1060px;position:relative;box-shadow:0 2px 14px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif;color:#111;font-size:15px}
  .sheet .green{color:#0a8a5f}
  .sheet h1{color:#0a8a5f;text-align:center;font-size:32px;margin:0 0 18px;letter-spacing:.5px}
  .sheet .top{display:flex;justify-content:space-between;gap:20px;align-items:flex-start}
  .sheet .company{font-size:14.5px;line-height:1.45;max-width:520px}
  .sheet .company b{color:#0a8a5f;font-size:17px}
  .sheet .logo{width:205px}
  .sheet hr.line{border:0;border-top:1.5px solid #0a8a5f;margin:20px 0 16px}
  .sheet .billrow{display:flex;justify-content:space-between;gap:20px}
  .sheet .billto b{color:#0a8a5f;font-size:16px}
  .sheet .invmeta{text-align:right;min-width:300px}
  .sheet .invmeta .no{color:#0a8a5f;font-weight:700;font-size:19px}
  .sheet .invmeta .nolabel{color:#0a8a5f;font-weight:700;font-size:16px;margin-right:64px}
  .sheet table.items{width:100%;border-collapse:collapse;margin:24px 0 8px}
  .sheet table.items th{background:#0a8a5f;color:#fff;text-align:left;padding:7px 9px;font-size:14.5px}
  .sheet table.items th.num,.sheet table.items td.num{text-align:right}
  .sheet table.items td{padding:10px 9px;vertical-align:top;border-bottom:1px solid #e3f2ec}
  .sheet .mid{display:flex;justify-content:space-between;gap:30px;margin-top:18px}
  .sheet .pay{font-size:14.5px;line-height:1.5}
  .sheet .pay b{color:#0a8a5f;font-size:16px}
  .sheet .pay .send{color:#666;margin-top:8px}
  .sheet table.totals{min-width:340px;border-collapse:collapse}
  .sheet table.totals td{padding:6px 0;text-align:right}
  .sheet table.totals td.lbl{font-weight:700;padding-right:70px}
  .sheet table.totals tr.rule td{border-top:1.5px solid #0a8a5f}
  .sheet table.totals .balance{color:#0a8a5f;font-weight:700}
  .sheet .bottom{display:flex;justify-content:space-between;gap:30px;margin-top:30px}
  .sheet .terms{font-size:14px;line-height:1.55}
  .sheet .terms b{color:#0a8a5f;font-size:16px}
  .sheet .sign{text-align:center;min-width:180px}
  .sheet .sign img{width:150px}
  .sheet .sign .name{font-weight:700;margin-top:2px}
  .sheet .page{position:absolute;right:46px;bottom:26px;font-size:13px}
  .sheet img{max-width:100%;height:auto}
  .sheet .logo{display:block;flex:0 1 auto}
  /* Layar sempit / modal preview (~500px): lembar menumpuk, tidak ada
     min-width yang memotong kanan (mis. stamp "BELUM TERBIT").
     Hanya screen — cetak/PDF A4 tidak berubah. */
  /* Watermark draft/belum terbit: jelas di layar & cetak. */
  .sheet .draft-watermark{position:absolute;inset:0;display:grid;place-items:center;
    pointer-events:none;z-index:2;overflow:hidden}
  .sheet .draft-watermark span{transform:rotate(-24deg);font-size:clamp(34px,7vw,64px);
    font-weight:800;letter-spacing:.08em;color:rgba(198,47,77,.16);white-space:nowrap;
    border:5px solid rgba(198,47,77,.16);border-radius:16px;padding:6px 26px}
  .sheet .draft-banner{position:relative;z-index:3;background:#FDE8ED;border:1.5px solid #F3B8C6;
    color:#8C1D34;font-weight:800;border-radius:12px;padding:10px 14px;margin-bottom:16px;text-align:center}
  /* 681-1300px (termasuk form+preview berdampingan): min-width bawaan
     kop/meta/totals tidak boleh memotong kanan lembar. */
  @media screen and (max-width:1300px){
    .sheet{padding:32px 30px 44px;min-height:auto}
    .sheet .company{max-width:none;min-width:0;overflow-wrap:anywhere}
    .sheet .top,.sheet .billrow,.sheet .mid,.sheet .bottom{flex-wrap:wrap}
    .sheet .invmeta{min-width:0;overflow-wrap:anywhere}
    .sheet .invmeta .nolabel{margin-right:12px}
    .sheet table.totals{min-width:min(340px,100%)}
    .sheet table.totals td.lbl{padding-right:24px}
    .sheet table.items th,.sheet table.items td{overflow-wrap:anywhere}
    .sheet .sign{min-width:0}
    .sheet .terms{min-width:0;overflow-wrap:anywhere}
  }
  @media screen and (max-width:680px){
    .sheet{padding:24px 18px 56px;min-height:auto;margin:12px auto;font-size:14px}
    .sheet h1{font-size:26px;margin-bottom:14px}
    .sheet .top{flex-direction:column;gap:12px}
    .sheet .company{max-width:none;overflow-wrap:anywhere}
    .sheet .logo{width:min(190px,62vw)}
    .sheet .billrow{flex-direction:column;gap:14px}
    .sheet .billto{overflow-wrap:anywhere}
    .sheet .invmeta{text-align:left;min-width:0;overflow-wrap:anywhere}
    .sheet .invmeta .nolabel{margin-right:8px}
    .sheet .invmeta .no{font-size:17px;overflow-wrap:anywhere}
    .sheet table.items{font-size:13px}
    .sheet table.items th,.sheet table.items td{padding:8px 6px;overflow-wrap:anywhere}
    .sheet .mid,.sheet .bottom{flex-direction:column;gap:18px}
    .sheet table.totals{min-width:0;width:100%}
    .sheet table.totals td.lbl{padding-right:16px}
    .sheet .sign{min-width:0;text-align:left}
    .sheet .page{right:18px;bottom:18px}
  }
</style>
