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
  /* Lembar invoice Barokah: kertas putih, aksen hijau logo, angka rata
     kanan tabular. Dipakai invoice peserta, Invoice Lanjutan, dan
     preview live Pengaturan Invoice — satu sumber tampilan. */
  .sheet,.sheet *{-webkit-print-color-adjust:exact;print-color-adjust:exact;box-sizing:border-box}
  .sheet table.items thead{display:table-header-group}
  .sheet table.items tr{break-inside:avoid;page-break-inside:avoid}
  .sheet{--inv-green:#0a7a55;--inv-green-soft:#eef7f2;--inv-ink:#17252b;--inv-muted:#5c6f77;--inv-line:#dfe9e3;
    background:#fff;max-width:820px;margin:18px auto;padding:40px 46px 28px;min-height:1060px;position:relative;
    display:flex;flex-direction:column;border:1px solid #e3ebf2;border-radius:12px;
    box-shadow:0 10px 34px rgba(11,60,90,.13);font-family:'Poppins',Arial,Helvetica,sans-serif;
    color:var(--inv-ink);font-size:14.5px;line-height:1.5}
  .sheet .green{color:var(--inv-green)}
  .sheet h1{color:var(--inv-green);text-align:center;font-size:30px;font-weight:800;margin:0 0 20px;letter-spacing:.14em}
  .sheet .top{display:flex;justify-content:space-between;gap:24px;align-items:center}
  .sheet .company{font-size:13.5px;line-height:1.55;max-width:500px;color:#33454e}
  .sheet .company b{color:var(--inv-green);font-size:16.5px;letter-spacing:.01em}
  .sheet .logo{width:212px;display:block;flex:0 1 auto;border-radius:10px}
  .sheet hr.line{border:0;height:2px;border-radius:2px;background:linear-gradient(90deg,var(--inv-green),#0e9bb5);margin:20px 0 18px}
  .sheet .billrow{display:flex;justify-content:space-between;gap:24px;align-items:stretch}
  .sheet .billto{padding:2px 0;min-width:0;overflow-wrap:anywhere}
  .sheet .billto b{color:var(--inv-green);font-size:12px;text-transform:uppercase;letter-spacing:.12em}
  .sheet .invmeta{background:var(--inv-green-soft);border:1px solid var(--inv-line);border-radius:12px;
    padding:12px 16px;min-width:300px;align-self:flex-start}
  .sheet .meta-row{display:grid;grid-template-columns:104px minmax(0,1fr);gap:12px;align-items:baseline;padding:2px 0}
  .sheet .meta-row .meta-label{color:var(--inv-muted);font-size:12.5px;font-weight:600;white-space:nowrap}
  .sheet .meta-row .meta-value{text-align:right;font-weight:600;overflow-wrap:anywhere}
  .sheet .invmeta .no{color:var(--inv-green);font-weight:800;font-size:16.5px}
  .sheet table.items{width:100%;border-collapse:separate;border-spacing:0;margin:22px 0 6px;font-variant-numeric:tabular-nums}
  .sheet table.items th{background:linear-gradient(90deg,#0a7a55,#07684f);color:#fff;text-align:left;
    padding:10px 12px;font-size:12.5px;font-weight:700;text-transform:uppercase;letter-spacing:.07em;white-space:nowrap}
  .sheet table.items th:first-child{border-radius:10px 0 0 0}
  .sheet table.items th:last-child{border-radius:0 10px 0 0}
  .sheet table.items th.num,.sheet table.items td.num{text-align:right;white-space:nowrap}
  .sheet table.items td{padding:11px 12px;vertical-align:top;border-bottom:1px solid var(--inv-line)}
  .sheet table.items td:first-child{overflow-wrap:anywhere}
  .sheet table.items tbody tr:nth-child(even) td{background:#f7fbf9}
  .sheet .mid{display:flex;justify-content:space-between;gap:28px;margin-top:18px;align-items:flex-start}
  .sheet .pay{font-size:13.5px;line-height:1.6;background:#f7fbf9;border:1px solid var(--inv-line);
    border-radius:12px;padding:14px 16px;min-width:0;overflow-wrap:anywhere}
  .sheet .pay b{color:var(--inv-green);font-size:12px;text-transform:uppercase;letter-spacing:.12em}
  .sheet .pay .send{color:var(--inv-muted);margin-top:6px;font-size:12.5px}
  .sheet table.totals{min-width:340px;border-collapse:separate;border-spacing:0;font-variant-numeric:tabular-nums}
  .sheet table.totals td{padding:7px 10px;text-align:right;white-space:nowrap}
  .sheet table.totals td:first-child{text-align:left;color:#33454e;padding-right:28px}
  .sheet table.totals td.lbl{font-weight:700;color:var(--inv-ink)}
  .sheet table.totals tr.total-row td{background:var(--inv-green-soft);border-top:2px solid var(--inv-green);
    border-bottom:1px solid var(--inv-line);font-weight:800}
  .sheet table.totals tr.total-row td:first-child{border-radius:0 0 0 8px}
  .sheet table.totals tr.total-row td:last-child{border-radius:0 0 8px 0}
  .sheet table.totals tr.balance-row td{border-bottom:2px solid var(--inv-green);padding-bottom:10px}
  .sheet table.totals .balance{color:var(--inv-green);font-weight:800;font-size:15.5px}
  .sheet .bottom{display:flex;justify-content:space-between;gap:32px;margin-top:34px;align-items:flex-start}
  .sheet .terms{font-size:13px;line-height:1.65;color:#33454e;min-width:0;overflow-wrap:anywhere;max-width:58%}
  .sheet .terms b{color:var(--inv-green);font-size:12px;text-transform:uppercase;letter-spacing:.12em}
  .sheet .sign{text-align:center;min-width:200px;flex:0 0 auto}
  .sheet .sign img{width:150px;max-height:96px;object-fit:contain}
  .sheet .sign .name{font-weight:700;margin-top:6px;padding-top:8px;border-top:1.5px solid #b9cdc2}
  .sheet .status-pill{display:inline-block;padding:3px 12px;border-radius:999px;font-size:12px;font-weight:800;letter-spacing:.06em;border:1.5px solid}
  .sheet .status-pill.lunas{background:#e2f6ec;color:#06663a;border-color:#7fc9a4}
  .sheet .status-pill.belum{background:#fff4d6;color:#8a6100;border-color:#ecc95c}
  .sheet .status-pill.overdue{background:#fde8ed;color:#a61e3c;border-color:#f0a3b5}
  .sheet .pay-ref{color:var(--inv-muted);font-size:12.5px;margin:6px 0}
  .sheet .terbilang{margin-top:16px;background:var(--inv-green-soft);border:1px solid var(--inv-line);
    border-radius:12px;padding:10px 16px;display:flex;gap:14px;align-items:baseline;flex-wrap:wrap}
  .sheet .terbilang span{color:var(--inv-green);font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.12em}
  .sheet .terbilang em{font-style:italic;font-weight:600}
  .sheet .sheet-footer{margin-top:auto;padding-top:22px;border-top:1px solid var(--inv-line);
    display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:12.5px;color:var(--inv-muted)}
  .sheet .mid,.sheet .bottom,.sheet .terbilang{break-inside:avoid;page-break-inside:avoid}
  .sheet img{max-width:100%;height:auto}
  /* Watermark draft/belum terbit: jelas di layar & cetak. */
  .sheet .draft-watermark{position:absolute;inset:0;display:grid;place-items:center;
    pointer-events:none;z-index:2;overflow:hidden}
  .sheet .draft-watermark span{transform:rotate(-24deg);font-size:clamp(34px,7vw,64px);
    font-weight:800;letter-spacing:.08em;color:rgba(198,47,77,.16);white-space:nowrap;
    border:5px solid rgba(198,47,77,.16);border-radius:16px;padding:6px 26px}
  .sheet .draft-banner{position:relative;z-index:3;background:#FDE8ED;border:1.5px solid #F3B8C6;
    color:#8C1D34;font-weight:800;border-radius:12px;padding:10px 14px;margin-bottom:16px;text-align:center}
  /* Layar sedang (form+preview berdampingan): lembar tidak memotong kanan. */
  @media screen and (max-width:1300px){
    .sheet{padding:32px 30px 24px;min-height:auto}
    .sheet .company{max-width:none;min-width:0;overflow-wrap:anywhere}
    .sheet .top,.sheet .billrow,.sheet .mid,.sheet .bottom{flex-wrap:wrap}
    .sheet .invmeta{min-width:min(300px,100%)}
    .sheet table.totals{min-width:min(340px,100%)}
    .sheet .terms{max-width:100%}
  }
  /* HP: angka TIDAK boleh patah baris (345.000,00 utuh), header tabel
     utuh, keterangan yang menyesuaikan. */
  @media screen and (max-width:680px){
    .sheet{padding:22px 16px 20px;min-height:auto;margin:12px auto;font-size:13.5px;border-radius:10px}
    .sheet h1{font-size:24px;margin-bottom:14px}
    .sheet .top{flex-direction:column;align-items:flex-start;gap:12px}
    .sheet .company{max-width:none;overflow-wrap:anywhere}
    .sheet .logo{width:min(186px,60vw)}
    .sheet .billrow{flex-direction:column;gap:14px}
    .sheet .invmeta{min-width:0;width:100%}
    .sheet .meta-row{grid-template-columns:96px minmax(0,1fr)}
    .sheet table.items{font-size:12.5px;margin-top:18px}
    .sheet table.items th{padding:8px 7px;font-size:11.5px}
    .sheet table.items td{padding:9px 7px}
    .sheet .mid,.sheet .bottom{flex-direction:column;gap:16px}
    .sheet .pay{width:100%}
    .sheet table.totals{min-width:0;width:100%}
    .sheet table.totals td{padding:7px 6px}
    .sheet table.totals td:first-child{padding-right:14px;white-space:normal}
    .sheet .terms{max-width:100%}
    .sheet .sign{min-width:0;width:min(220px,100%);align-self:flex-end}
  }
  .sheet .status-pill.refund,.sheet .status-pill.invalid{background:#fff0ed;color:#912416;border-color:#c77261}
  @media screen and (max-width:520px){
    .sheet table.items,.sheet table.items tbody,.sheet table.items tr{display:block;width:100%}
    .sheet table.items thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
    .sheet table.items tbody tr{border:1px solid var(--inv-line);border-radius:10px;overflow:hidden;margin:10px 0}
    .sheet table.items td:first-child{display:block;background:#07684f;color:white;font-weight:700;padding:10px}
    .sheet table.items td.num{display:flex;justify-content:space-between;gap:8px;white-space:normal;overflow-wrap:anywhere;padding:9px 10px}
    .sheet table.items td:nth-child(2)::before{content:"Jumlah"}
    .sheet table.items td:nth-child(3)::before{content:"Harga"}
    .sheet table.items td:nth-child(4)::before{content:"Total";font-weight:700}
    .sheet table.totals td{white-space:normal;overflow-wrap:anywhere}
    .sheet .meta-row{grid-template-columns:minmax(0,2fr) minmax(0,3fr);gap:6px}
    .sheet .meta-row .meta-label{white-space:normal}
    .sheet .status-pill{padding:4px 7px;letter-spacing:0}
  }
  @media print{
    @page{size:A4;margin:12mm}
    .sheet{box-shadow:none;border:0;border-radius:0;margin:0;padding:0;max-width:none;min-height:auto}
  }
</style>
