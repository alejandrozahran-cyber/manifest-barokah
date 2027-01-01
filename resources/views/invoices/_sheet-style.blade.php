{{-- CSS lembar invoice contoh asli; dipakai halaman invoice + preview live edit. --}}
@unless ($nativePrint ?? false)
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
@endunless
<style>
  /* Lembar invoice premium Barokah: pita navy–vivid azure, aksen emas,
     kartu meta, tabel tegas, Balance Due menonjol. Satu sumber tampilan
     invoice peserta, Invoice Lanjutan, preview Pengaturan Invoice. */
  .sheet,.sheet *{-webkit-print-color-adjust:exact;print-color-adjust:exact;box-sizing:border-box}
  .sheet table.items thead{display:table-header-group}
  .sheet table.items tr{break-inside:avoid;page-break-inside:avoid}
  .sheet{--inv-navy:#06283d;--inv-azure:#00aaff;--inv-deep:#0077b6;--inv-gold:#ffbc11;
    --inv-green:#0a7a55;--inv-ink:#12242e;--inv-muted:#5b7180;--inv-line:#dbe7ef;--inv-soft:#f2f8fc;
    background:#fff;max-width:840px;margin:18px auto;padding:0;min-height:1080px;position:relative;
    display:flex;flex-direction:column;border:1px solid #d7e5ef;border-radius:18px;overflow:hidden;
    box-shadow:0 24px 60px rgba(6,40,61,.18),0 4px 14px rgba(6,40,61,.08);
    font-family:'Poppins',Arial,Helvetica,sans-serif;color:var(--inv-ink);font-size:14.5px;line-height:1.5}
  .sheet .hero{position:relative;display:flex;justify-content:space-between;align-items:center;gap:28px;
    padding:34px 44px 30px;color:#fff;overflow:hidden;
    background:linear-gradient(115deg,#041c2c 0%,var(--inv-navy) 38%,#075a86 72%,var(--inv-deep) 100%)}
  .sheet .hero::before{content:"";position:absolute;right:-90px;top:-130px;width:340px;height:340px;border-radius:50%;
    background:radial-gradient(circle,rgba(0,170,255,.5),rgba(0,170,255,0) 68%)}
  .sheet .hero::after{content:"";position:absolute;left:0;right:0;bottom:0;height:5px;
    background:linear-gradient(90deg,var(--inv-gold),#ffd65c 45%,var(--inv-azure))}
  .sheet .hero-text{position:relative;z-index:1;min-width:0}
  .sheet .hero-eyebrow{font-size:11.5px;font-weight:700;letter-spacing:.32em;text-transform:uppercase;color:#9fdcff}
  .sheet h1{color:#fff;font-size:44px;font-weight:800;margin:4px 0 2px;letter-spacing:.16em;line-height:1.05}
  .sheet .hero-sub{font-size:13px;color:#d8f1ff;font-weight:500}
  .sheet .logo-card{position:relative;z-index:1;background:#fff;border-radius:14px;padding:14px 18px;flex:0 1 auto;
    box-shadow:0 12px 28px rgba(0,0,0,.28)}
  .sheet .logo{width:212px;display:block;border-radius:6px}
  .sheet .sheet-body{display:flex;flex-direction:column;flex:1;padding:28px 44px 26px}
  .sheet .top{display:flex;justify-content:space-between;gap:24px;align-items:flex-start}
  .sheet .company{font-size:13.5px;line-height:1.6;max-width:560px;color:#3d5563}
  .sheet .company b{color:var(--inv-navy);font-size:17px;letter-spacing:.02em}
  .sheet .billrow{display:flex;justify-content:space-between;gap:24px;align-items:stretch;margin-top:24px}
  .sheet .billto{flex:1;min-width:0;overflow-wrap:anywhere;background:var(--inv-soft);
    border:1px solid var(--inv-line);border-left:5px solid var(--inv-azure);border-radius:14px;padding:16px 18px;font-size:15px}
  .sheet .billto b{display:block;color:var(--inv-deep);font-size:11.5px;text-transform:uppercase;letter-spacing:.22em;margin-bottom:6px}
  .sheet .invmeta{background:linear-gradient(160deg,#f7fcff,#eaf5fc);border:1px solid var(--inv-line);
    border-radius:14px;padding:14px 18px;min-width:312px;align-self:stretch;
    box-shadow:inset 0 1px 0 #fff}
  .sheet .meta-row{display:grid;grid-template-columns:104px minmax(0,1fr);gap:12px;align-items:center;padding:3px 0}
  .sheet .meta-row .meta-label{color:var(--inv-muted);font-size:12px;font-weight:600;letter-spacing:.04em;white-space:nowrap}
  .sheet .meta-row .meta-value{text-align:right;font-weight:600;overflow-wrap:anywhere}
  .sheet .invmeta .no{color:var(--inv-navy);font-weight:800;font-size:17px;letter-spacing:.03em}
  .sheet table.items{width:100%;border-collapse:separate;border-spacing:0;margin:26px 0 6px;
    font-variant-numeric:tabular-nums;border:1px solid var(--inv-line);border-radius:14px;overflow:hidden}
  .sheet table.items th{background:linear-gradient(90deg,var(--inv-navy),#0a4a6e);color:#fff;text-align:left;
    padding:13px 14px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.14em;white-space:nowrap}
  .sheet table.items th.num,.sheet table.items td.num{text-align:right;white-space:nowrap}
  .sheet table.items td{padding:14px;vertical-align:top;border-bottom:1px solid var(--inv-line);font-size:14.5px}
  .sheet table.items td:first-child{overflow-wrap:anywhere;font-weight:500}
  .sheet table.items td.num:last-child{font-weight:700;color:var(--inv-navy)}
  .sheet table.items tbody tr:nth-child(even) td{background:#f7fbfe}
  .sheet table.items tbody tr:last-child td{border-bottom:0}
  .sheet .mid{display:flex;justify-content:space-between;gap:28px;margin-top:22px;align-items:flex-start}
  .sheet .pay{flex:1;font-size:13.5px;line-height:1.65;background:var(--inv-soft);border:1px solid var(--inv-line);
    border-radius:14px;padding:16px 18px;min-width:0;overflow-wrap:anywhere}
  .sheet .pay b{color:var(--inv-deep);font-size:11.5px;text-transform:uppercase;letter-spacing:.22em}
  .sheet .pay .send{color:var(--inv-muted);margin-top:8px;font-size:12.5px}
  .sheet .pay [data-pv="bank_line"]{font-size:16px;font-weight:800;color:var(--inv-navy);letter-spacing:.02em}
  .sheet table.totals{width:min(352px,100%);flex:0 1 352px;min-width:min(352px,100%);border-collapse:separate;border-spacing:0;font-variant-numeric:tabular-nums}
  .sheet table.totals td{padding:8px 12px;text-align:right;white-space:nowrap}
  .sheet table.totals td:first-child{text-align:left;color:#3d5563;padding-right:30px}
  .sheet table.totals td.lbl{font-weight:700;color:var(--inv-ink)}
  .sheet table.totals tr.total-row td{background:#eaf5fc;border-top:2px solid var(--inv-azure);
    border-bottom:1px solid var(--inv-line);font-weight:800;font-size:15.5px}
  .sheet table.totals tr.total-row td:first-child{border-radius:0 0 0 10px}
  .sheet table.totals tr.total-row td:last-child{border-radius:0 0 10px 0}
  .sheet table.totals tr.balance-row td{padding-top:14px}
  .sheet table.totals tr.balance-row td:first-child{font-size:13px;text-transform:uppercase;letter-spacing:.14em}
  .sheet table.totals tr.balance-row td:last-child{background:linear-gradient(115deg,var(--inv-navy),var(--inv-deep));
    color:#fff;border-radius:12px;padding:12px 16px;box-shadow:0 10px 22px rgba(6,40,61,.25)}
  .sheet table.totals .balance{font-weight:800;font-size:17px}
  .sheet table.totals tr.balance-row td:last-child.balance{color:#fff}
  .sheet table.totals tr.balance-row td:first-child.balance{color:var(--inv-navy)}
  .sheet .terbilang{margin-top:20px;background:linear-gradient(90deg,#fff8e6,#fffdf4);
    border:1px solid #f3dfae;border-left:5px solid var(--inv-gold);border-radius:14px;
    padding:12px 18px;display:flex;gap:16px;align-items:baseline;flex-wrap:wrap}
  .sheet .terbilang span{color:#9a6b00;font-size:11.5px;font-weight:800;text-transform:uppercase;letter-spacing:.22em}
  .sheet .terbilang em{font-style:italic;font-weight:600;color:#4a3a08}
  .sheet .bottom{display:flex;justify-content:space-between;gap:36px;margin-top:36px;align-items:flex-start}
  .sheet .terms{font-size:13px;line-height:1.7;color:#3d5563;min-width:0;overflow-wrap:anywhere;max-width:58%}
  .sheet .terms b{color:var(--inv-deep);font-size:11.5px;text-transform:uppercase;letter-spacing:.22em}
  .sheet .sign{text-align:center;min-width:210px;flex:0 0 auto}
  .sheet .sign img{width:150px;max-height:96px;object-fit:contain}
  .sheet .sign .name{font-weight:700;color:var(--inv-navy);margin-top:6px;padding-top:9px;border-top:2px solid var(--inv-navy)}
  .sheet .status-pill{display:inline-block;padding:4px 14px;border-radius:999px;font-size:11.5px;font-weight:800;letter-spacing:.1em;border:1.5px solid}
  .sheet .status-pill.lunas{background:#e2f6ec;color:#06663a;border-color:#7fc9a4}
  .sheet .status-pill.belum{background:#fff4d6;color:#8a6100;border-color:#ecc95c}
  .sheet .status-pill.refund{background:#eceff3;color:#44586a;border-color:#b9c6d2}
  .sheet .status-pill.overdue{background:#fde8ed;color:#a61e3c;border-color:#f0a3b5}
  .sheet .pay-ref{color:var(--inv-muted);font-size:12.5px;margin:6px 0}
  .sheet [data-pv="notes"],.sheet [data-pv="address"],.sheet [data-pv="bill_to"],
  .sheet table.items td:first-child{white-space:pre-line}
  .sheet table.totals td.reconciliation-note{white-space:normal;text-align:left;
    font-size:12px;line-height:1.55;color:var(--inv-muted);padding:10px 12px 0}
  .sheet .sheet-footer{margin-top:auto;padding-top:20px;border-top:1px solid var(--inv-line);
    display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:12.5px;color:var(--inv-muted)}
  .sheet .sheet-footer span:last-child{font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--inv-deep);font-size:11.5px}
  .sheet .mid,.sheet .bottom,.sheet .terbilang{break-inside:avoid;page-break-inside:avoid}
  .sheet img{max-width:100%;height:auto}
  .sheet .draft-watermark{position:absolute;inset:0;display:grid;place-items:center;
    pointer-events:none;z-index:2;overflow:hidden}
  .sheet .draft-watermark span{transform:rotate(-24deg);font-size:clamp(34px,7vw,64px);
    font-weight:800;letter-spacing:.08em;color:rgba(198,47,77,.16);white-space:nowrap;
    border:5px solid rgba(198,47,77,.16);border-radius:16px;padding:6px 26px}
  .sheet .draft-banner{position:relative;z-index:3;background:#FDE8ED;border:1.5px solid #F3B8C6;
    color:#8C1D34;font-weight:800;padding:10px 14px;text-align:center}
  @media screen and (max-width:1300px){
    .sheet{min-height:auto}
    .sheet .hero{padding:28px 30px 26px}
    .sheet .sheet-body{padding:24px 30px 22px}
    .sheet .company{max-width:none;min-width:0;overflow-wrap:anywhere}
    .sheet .billrow,.sheet .mid,.sheet .bottom{flex-wrap:wrap}
    .sheet .invmeta{min-width:min(312px,100%)}
    .sheet table.totals{min-width:min(352px,100%)}
    .sheet .terms{max-width:100%}
  }
  @media screen and (max-width:680px){
    .sheet{margin:12px auto;font-size:13.5px;border-radius:14px;min-height:auto}
    .sheet .hero{flex-direction:column;align-items:flex-start;gap:18px;padding:24px 20px 22px}
    .sheet h1{font-size:34px}
    .sheet .logo-card{padding:10px 14px}
    .sheet .logo{width:min(186px,62vw)}
    .sheet .sheet-body{padding:20px 16px 18px}
    .sheet .company{max-width:none;overflow-wrap:anywhere}
    .sheet .billrow{flex-direction:column;gap:14px;margin-top:18px}
    .sheet .invmeta{min-width:0;width:100%}
    .sheet .meta-row{grid-template-columns:96px minmax(0,1fr)}
    .sheet table.items{font-size:12px;margin-top:20px;table-layout:fixed}
    .sheet table.items th{padding:9px 4px;font-size:10.5px;letter-spacing:.03em}
    .sheet table.items td{padding:10px 4px}
    .sheet table.items th:nth-child(1){width:34%}
    .sheet table.items th:nth-child(2){width:13%}
    .sheet table.items th:nth-child(3){width:25%}
    .sheet table.items th:nth-child(4){width:28%}
    .sheet table.items td.num{font-size:11.5px}
    .sheet .mid,.sheet .bottom{flex-direction:column;gap:16px}
    .sheet .pay{width:100%}
    .sheet table.totals{min-width:0;width:100%}
    .sheet table.totals td{padding:7px 6px}
    .sheet table.totals td:first-child{padding-right:14px;white-space:normal}
    .sheet .terms{max-width:100%}
    .sheet .sign{min-width:0;width:min(220px,100%);align-self:flex-end}
  }
  @media print{
    @page{size:A4;margin:10mm}
    .sheet{box-shadow:none;border:0;border-radius:0;margin:0;max-width:none;min-height:auto;display:block;overflow:visible}
    .sheet .sheet-body{display:block}
    .sheet .sheet-footer{margin-top:14px;padding-top:12px;break-inside:avoid;page-break-inside:avoid}
    .sheet .hero{padding:22px 30px 20px}
    .sheet .sheet-body{padding:20px 30px 16px}
    /* Lebar cetak A4 lebih sempit dari layar: blok fleksibel harus
       menyusut/membungkus, bukan meluber jadi halaman mendatar. */
    .sheet .billrow,.sheet .mid,.sheet .bottom{flex-wrap:wrap}
    .sheet .invmeta{min-width:min(300px,100%)}
    .sheet .pay{flex:1 1 240px}
    .sheet table.totals{min-width:0;width:min(352px,100%);flex:1 1 300px}
    .sheet table.totals td:first-child{white-space:normal}
    .sheet .terms{max-width:100%}
    .sheet .bottom{margin-top:20px}
    /* Invoice satu item harus muat satu halaman A4. */
    .sheet h1{font-size:34px}
    .sheet .logo{width:160px}
    .sheet .logo-card{padding:10px 14px}
    .sheet .billrow{margin-top:16px}
    .sheet table.items{margin-top:18px}
    .sheet table.items td{padding:10px 12px}
    .sheet .mid{margin-top:16px}
    .sheet .terbilang{margin-top:14px;padding:10px 16px}
    .sheet .sign img{max-height:72px}
    .sheet .sign [data-pv-empty="signature"]{height:56px!important}
    .sheet{font-size:13px}
    .sheet .hero{padding:16px 30px 14px}
    .sheet .sheet-body{padding:16px 30px 10px}
    .sheet .company{line-height:1.45}
    .sheet .billto,.sheet .invmeta,.sheet .pay{padding:12px 14px}
    .sheet table.totals td{padding:6px 10px}
    .sheet .terms{line-height:1.55}
  }
</style>
