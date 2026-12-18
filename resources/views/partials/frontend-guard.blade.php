{{-- Guard frontend bersama (layout utama + halaman mandiri invoice/denah):
     pagination manual, tap target >=44px, print bersih, konfirmasi aksi
     finansial, disable tombol saat submit, error validasi per-field,
     pemulihan isian form (old) ke form yang benar, label for/id,
     pattern WhatsApp. Tidak mengubah matematika/validasi server. --}}
<style>
  *,*::before,*::after{-webkit-print-color-adjust:exact;print-color-adjust:exact}
  .btn,button,input,select,textarea,summary{min-height:44px}
  .btn{display:inline-flex;align-items:center;justify-content:center}
  .btn.small{min-height:44px;padding-top:10px;padding-bottom:10px}
  input[type="checkbox"],input[type="radio"]{min-height:0;width:22px;height:22px;flex:0 0 auto}
  label.checkline,.checkline{min-height:44px}
  summary{display:flex;align-items:center;padding:6px 0}
  nav.mainnav a,nav.mainnav .nav-toggle,.nav-sub a{min-height:44px}
  /* Submenu Invoice/Lainnya: wrap, bukan scroll horizontal yang overflow. */
  .nav-sub{flex-wrap:wrap!important;overflow-x:visible!important;overflow-y:visible!important}
  .bell{width:44px!important;height:44px!important}
  .logout{min-height:44px}
  table.cal .chip{min-height:44px;display:flex;align-items:center}
  table.cal td>a:not(.chip){display:inline-flex;align-items:center;min-height:44px;padding:0 6px}
  button[disabled],.btn[disabled],input[disabled]{opacity:.55;cursor:not-allowed!important;pointer-events:none}
  .field-error{color:#B4233F;font-size:13px;font-weight:600;margin-top:5px;line-height:1.4}
  input[aria-invalid="true"],select[aria-invalid="true"],textarea[aria-invalid="true"]{
    border-color:#C62F4D!important;box-shadow:0 0 0 3px rgba(198,47,77,.16)!important}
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
  nav[aria-label="Pagination Navigation"] span[aria-current]{background:#00AAFF;color:#fff;border-color:#00AAFF}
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
  .pagination .active .page-link{background:#00AAFF;color:#fff}
  @page{margin:10mm;@bottom-right{content:"Page " counter(page) " of " counter(pages);
    font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#555}}
  @media print{
    .no-print,nav.mainnav,.nav-sub,button,.btn,input[type="file"]{display:none!important}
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
  var WA_PATTERN = '\\+?[0-9][0-9\\s\\(\\)\\.\\-]{8,19}';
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
    var candidates = Array.prototype.filter.call(document.querySelectorAll('form'), function (form) {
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
      if (!el) {
        var all = Array.prototype.filter.call(document.querySelectorAll('input,select,textarea'),
          function (field) { return field.name === name; });
        if (all.length === 1) el = all[0];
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
      if (box) box.open = true;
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
    });
  }

  function confirmMessage(form) {
    if (form.dataset.confirm) return form.dataset.confirm;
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
            action: form.action,
            fields: Array.prototype.map.call(
              form.querySelectorAll('input,select,textarea'), function (el) { return el.name; })
          }));
        } catch (err) {}
        // Semua form POST (termasuk semua form finansial): cegah
        // submit dobel + disable tombol setelah submit berjalan.
        form.dataset.submitting = '1';
        form.setAttribute('aria-busy', 'true');
        var buttons = form.querySelectorAll('button[type="submit"],button:not([type]),input[type="submit"]');
        setTimeout(function () {
          buttons.forEach(function (btn) { btn.disabled = true; });
          // Tombol submit di luar form (form="...") ikut dinonaktifkan.
          if (form.id) document.querySelectorAll('button[form="' + form.id + '"]')
            .forEach(function (btn) { btn.disabled = true; });
        }, 0);
      });
    });
    window.addEventListener('pageshow', function () {
      document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) {
        form.dataset.submitting = '';
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button[disabled],input[type="submit"][disabled]')
          .forEach(function (btn) { if (!btn.hasAttribute('data-stay-disabled')) btn.disabled = false; });
      });
    });
  }

  function init() {
    associateLabels();
    waPatterns();
    restoreOldAndErrors();
    guardForms();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
</script>
