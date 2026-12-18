@php
    $inv = [
        'company_name' => $setting->company_name,
        'brand_name' => $setting->brand_name,
        'address' => $setting->address,
        'mobile' => $setting->mobile,
        'telephone' => $setting->telephone,
        'email' => $setting->email,
        'website' => $setting->website,
        'bill_to' => $participant->trip->name.' ('.$participant->pax.' pax) an '.$participant->name,
        'invoice_no' => $participant->invoice_no ?: 'BELUM TERBIT',
        'invoice_date' => $participant->invoiceDate(),
        'description' => $participant->trip->name.' ('.$participant->trip->departure_date->translatedFormat('d F Y').')',
        'qty' => $participant->pax,
        'rate' => $participant->pricePerPerson(),
        'total' => $participant->totalDue(),
        'paid' => $participant->totalPaid(),
        'paid_date' => $participant->lastPaymentDate(),
        'balance' => $participant->balance(),
        'bank_name' => $setting->bank_name,
        'bank_account_number' => $setting->bank_account_number,
        'bank_account_name' => $setting->bank_account_name,
        'terms' => $setting->termLines(),
        'signer_name' => $participant->invoiceSigner(),
        'signature_url' => $participant->invoiceSignatureUrl(),
        'issued_by' => $participant->invoice_issued_by,
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Invoice {{ $participant->invoice_no ?: 'Belum Terbit' }} — {{ $setting->brand_name ?? $setting->company_name }}</title>
@include('invoices._sheet-style')
<style>
  *{box-sizing:border-box}
  body{margin:0;background:#e8e8e8;font-family:Arial,Helvetica,sans-serif;color:#111;font-size:15px}
  .actions{max-width:820px;margin:0 auto 26px;display:flex;gap:10px;flex-wrap:wrap}
  .btn{display:inline-block;border:0;cursor:pointer;font-family:inherit;font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;background:#00AAFF;color:#fff;text-decoration:none}
  .btn.wa{background:#25D366;color:#06351a}.btn.yellow{background:#FFBC11;color:#4a3500}
  /* Edit custom invoice: form kiri, preview invoice LIVE kanan. */
  .editwrap{max-width:1380px;margin:0 auto;padding:18px;display:grid;grid-template-columns:minmax(300px,400px) minmax(0,1fr);gap:22px;align-items:start}
  .editwrap .sheet{margin:0;max-width:none}
  .editpanel{position:sticky;top:18px;background:#fff;border-radius:14px;padding:18px;box-shadow:0 2px 10px rgba(0,0,0,.08)}
  .editpanel label{display:block;font-size:13px;font-weight:700;margin-top:12px}
  .editpanel input,.editpanel select{width:100%;margin-top:5px;padding:9px 11px;border:1.5px solid #d9edf7;border-radius:10px;font-family:inherit}
  .editpanel .btn{width:100%;margin-top:16px;text-align:center}
  .topactions{max-width:1380px;margin:18px auto 0;padding:0 18px;display:flex;gap:10px;flex-wrap:wrap}
  @media (max-width:900px){.editwrap{grid-template-columns:minmax(0,1fr);padding:12px}.editpanel{position:static;min-width:0}.topactions{padding:0 12px}}
  @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;min-height:auto}
    .actions,.topactions,.editpanel{display:none}.editwrap{display:block;padding:0;max-width:none}}
  body.embed{background:transparent}
  body.embed .sheet{margin:0;max-width:none;box-shadow:none}
  body.embed .actions,body.embed .topactions,body.embed .editpanel{display:none}
  body.embed .editwrap{display:block;padding:0;max-width:none}
</style>
@include('partials.frontend-guard')
</head>
<body class="{{ ($embed ?? false) ? 'embed' : '' }}">
@unless ($embed ?? false)
<div class="topactions">
  @if (! $participant->invoice_no)
  <form method="POST" action="{{ route('participants.invoice.issue', $participant) }}" style="display:inline">
    @csrf<button class="btn yellow" type="submit">Terbitkan Invoice</button>
  </form>
  @endif
  <a class="btn wa" target="_blank" rel="noopener" href="{{ $participant->invoiceLink() }}">Kirim Invoice via WA</a>
  <button class="btn yellow" onclick="window.print()">Cetak / Simpan PDF</button>
  <a class="btn" href="{{ route('trips.show', $participant->trip) }}">Kembali ke Manifest</a>
  <a class="btn" href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>
</div>
@endunless
<div class="editwrap">
  @unless ($embed ?? false)
  <aside class="editpanel">
    @if (session('success'))<div style="background:#e2f6ec;border-radius:10px;padding:10px 14px;margin-bottom:12px">{{ session('success') }}</div>@endif
    <b>Edit / Custom invoice ini</b>
    <div style="color:#5b7a8a;font-size:13px;margin:4px 0 4px">
      Preview invoice berubah langsung mengikuti editan, sebelum disimpan (di layar lebar di samping form, di layar sempit di bawah form).
      Admin pembuat tercatat otomatis dari admin yang login saat invoice pertama
      diterbitkan; ganti di sini bila admin lain yang membuat, dan pilih profil
      penanda tangan (nama + gambar TTD).
      Upload profil baru di <a href="{{ route('invoice-settings.edit') }}">Pengaturan Invoice</a>.
    </div>
    <form method="POST" action="{{ route('participants.invoice.update', $participant) }}">
      @csrf @method('PUT')
      <label>Dibuat oleh (admin)
        <input name="invoice_issued_by" value="{{ old('invoice_issued_by', $participant->invoice_issued_by) }}">
      </label>
      <label>Profil penanda tangan
        <select name="invoice_signer_id">
          @foreach ($signers as $signer)
            <option value="{{ $signer->id }}" data-name="{{ $signer->name }}"
                    data-signature="{{ $signer->signatureUrl() ?? '' }}"
                    @selected((string) old('invoice_signer_id', $participant->invoice_signer_id) === (string) $signer->id)>
              {{ $signer->name }}{{ $signer->is_default ? ' (default)' : '' }}
            </option>
          @endforeach
        </select>
      </label>
      <label>Atau nama manual
        <input name="invoice_signer_name" value="{{ old('invoice_signer_name', $participant->invoice_signer_id ? '' : $participant->invoice_signer_name) }}"
               placeholder="Kosongkan bila pakai profil">
      </label>
      <button class="btn" type="submit">Simpan Custom Invoice</button>
    </form>
  </aside>
  @endunless
  <div>
    @include('invoices._sheet', ['inv' => $inv])
  </div>
</div>
@unless ($embed ?? false)
@include('invoices._live-preview-js')
@endunless
</body>
</html>
