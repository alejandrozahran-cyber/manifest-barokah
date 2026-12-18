{{-- JS preview invoice LIVE saat edit: input form langsung mengubah
     lembar invoice di sampingnya sebelum disimpan.
     Pemetaan: input[name=X] -> [data-pv=X] (+ sembunyikan [data-pv-line=X]
     bila kosong). Khusus: bank_name+bank_account_number -> bank_line,
     terms -> baris-baris, signer select/manual -> signer_name + TTD,
     file signature -> gambar TTD. --}}
<script>
(function () {
  var sheet = document.querySelector('[data-invoice-sheet]');
  if (!sheet) return;
  function pv(name) { return sheet.querySelector('[data-pv="' + name + '"]'); }
  function line(name) { return sheet.querySelector('[data-pv-line="' + name + '"]'); }
  function setText(name, value) {
    var el = pv(name);
    if (el) {
      el.textContent = (el.dataset.pvPrefix || '') + value;
      if (el.dataset.pvPrefix) el.style.display = value.trim() ? '' : 'none';
    }
    var ln = line(name); if (ln) ln.style.display = value.trim() ? '' : 'none';
  }
  function setTerms(value) {
    var el = pv('terms'); if (!el) return;
    el.innerHTML = '';
    value.split(/\r\n|\r|\n/).map(function (s) { return s.trim(); })
      .filter(Boolean).forEach(function (s) {
        el.appendChild(document.createTextNode(s));
        el.appendChild(document.createElement('br'));
      });
  }
  function setSignature(url) {
    var img = sheet.querySelector('[data-pv-img="signature"]');
    var empty = sheet.querySelector('[data-pv-empty="signature"]');
    if (img) { delete img.dataset.sigRetried; if (url) img.src = url; img.style.display = url ? '' : 'none'; }
    if (empty) { empty.style.display = url ? 'none' : ''; empty.style.height = '84px'; }
  }
  var simple = ['company_name','brand_name','address','mobile','telephone',
    'email','website','bank_account_name','signer_name','issued_by'];
  simple.forEach(function (name) {
    document.querySelectorAll('input[name="' + name + '"]').forEach(function (input) {
      input.addEventListener('input', function () { setText(name, input.value); });
    });
  });
  // Bank + nomor rekening digabung satu baris seperti invoice asli.
  var bankName = document.querySelector('input[name="bank_name"]');
  var bankNo = document.querySelector('input[name="bank_account_number"]');
  function bankLine() {
    setText('bank_line', ((bankName ? bankName.value : '') + ' ' +
      (bankNo ? bankNo.value : '')).trim());
  }
  [bankName, bankNo].forEach(function (i) { if (i) i.addEventListener('input', bankLine); });
  var terms = document.querySelector('textarea[name="terms"]');
  if (terms) terms.addEventListener('input', function () { setTerms(terms.value); });

  // Custom per invoice: profil penanda tangan / nama manual / admin pembuat.
  var signerSelect = document.querySelector('select[name="invoice_signer_id"]');
  var manualName = document.querySelector('input[name="invoice_signer_name"]');
  function signerFromSelect() {
    if (!signerSelect) return;
    var opt = signerSelect.options[signerSelect.selectedIndex];
    if (!opt) return;
    if (!manualName || !manualName.value.trim()) setText('signer_name', opt.dataset.name || '');
    setSignature(opt.dataset.signature || '');
  }
  if (signerSelect) signerSelect.addEventListener('change', signerFromSelect);
  if (manualName) manualName.addEventListener('input', function () {
    if (manualName.value.trim()) { setText('signer_name', manualName.value); setSignature(''); }
    else signerFromSelect();
  });
  var issuedBy = document.querySelector('input[name="invoice_issued_by"]');
  if (issuedBy) issuedBy.addEventListener('input', function () {
    setText('issued_by', issuedBy.value);
  });

  // Profil penanda tangan di Pengaturan Invoice: nama + upload TTD live.
  document.querySelectorAll('[data-signer-profile]').forEach(function (box) {
    var isDefault = box.dataset.signerProfile === 'default';
    var nameInput = box.querySelector('input[name="name"]');
    if (nameInput && isDefault) nameInput.addEventListener('input', function () {
      setText('signer_name', nameInput.value);
    });
    var file = box.querySelector('input[name="signature"]');
    if (file) file.addEventListener('change', function () {
      if (file.files && file.files[0]) {
        var reader = new FileReader();
        reader.onload = function (e) { setSignature(e.target.result); };
        reader.readAsDataURL(file.files[0]);
        if (nameInput && nameInput.value.trim()) setText('signer_name', nameInput.value);
      }
    });
  });
})();
</script>
