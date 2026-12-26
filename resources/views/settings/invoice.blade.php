@extends('layouts.app')
@section('title', 'Pengaturan Invoice')
@section('content')
<h1>Pengaturan Invoice</h1>
<p class="muted">Semua yang di sini bisa di-custom admin dan tersimpan — dipakai di semua invoice berikutnya.
Kosongkan kolom yang tidak mau ditampilkan (mis. website atau telephone).
<b>Pratinjau invoice berubah langsung mengikuti editan</b>, sebelum disimpan (di layar lebar tampil di samping form, di layar sempit tampil di bawah form).</p>
@include('invoices._sheet-style')
<style>
  .invoice-edit-grid{display:grid;grid-template-columns:minmax(320px,1fr) minmax(340px,560px);gap:22px;align-items:start}
  .invoice-edit-grid>*{min-width:0}
  .invoice-preview{position:sticky;top:18px;min-width:0}
  .invoice-preview .sheet{margin:0;max-width:none;min-height:auto;zoom:.66;border-radius:6px}
  @media (max-width:1000px){.invoice-edit-grid{grid-template-columns:minmax(0,1fr)}.invoice-preview{position:static}}
  @media (max-width:640px){.invoice-preview .sheet{zoom:1}}
</style>
<div class="invoice-edit-grid">
<div>

<form method="POST" action="{{ route('invoice-settings.update') }}"
      data-confirm-if-changed="bank_name,bank_account_number,bank_account_name"
      data-change-warning="Rekening baru tampil di semua invoice berikutnya — pastikan nomor dan nama pemilik benar sebelum disimpan.">
    @csrf @method('PUT')
    <div class="card">
        <h2 style="margin-top:0">Kop Perusahaan</h2>
        <label>Nama perusahaan</label>
        <input name="company_name" value="{{ old('company_name', $setting->company_name) }}" required>
        <label>Nama brand (baris kedua kop)</label>
        <input name="brand_name" value="{{ old('brand_name', $setting->brand_name) }}">
        <label>Alamat</label>
        <input name="address" value="{{ old('address', $setting->address) }}" required>
        <label>Mobile / WhatsApp</label>
        <input name="mobile" value="{{ old('mobile', $setting->mobile) }}">
        <label>Telephone</label>
        <input name="telephone" value="{{ old('telephone', $setting->telephone) }}">
        <label>Email</label>
        <input name="email" type="email" value="{{ old('email', $setting->email) }}">
        <label>Website</label>
        <input name="website" value="{{ old('website', $setting->website) }}">
    </div>

    <div class="card">
        <h2 style="margin-top:0">Payment Instructions (Rekening)</h2>
        <label>Bank</label>
        <input name="bank_name" value="{{ old('bank_name', $setting->bank_name) }}" data-original-value="{{ $setting->bank_name }}" data-change-label="bank" placeholder="BANK MANDIRI">
        <label>Nomor rekening</label>
        <input name="bank_account_number" value="{{ old('bank_account_number', $setting->bank_account_number) }}" data-original-value="{{ $setting->bank_account_number }}" data-change-label="nomor rekening" inputmode="numeric" autocomplete="off">
        <label>Atas nama</label>
        <input name="bank_account_name" value="{{ old('bank_account_name', $setting->bank_account_name) }}" data-original-value="{{ $setting->bank_account_name }}" data-change-label="atas nama rekening">
    </div>

    <div class="card">
        <h2 style="margin-top:0">Syarat dan Ketentuan &amp; Penanda Tangan Utama</h2>
        <label>Syarat dan ketentuan (satu baris per poin)</label>
        <textarea name="terms" rows="6">{{ old('terms', $setting->terms) }}</textarea>
        <label>Nama penanda tangan default</label>
        <input name="signer_name" value="{{ old('signer_name', $setting->signer_name) }}">
        <p class="muted">Nama + gambar tanda tangan per orang diatur di profil penanda tangan di bawah;
        profil default yang dipakai invoice baru.</p>
    </div>

    <button class="btn block" type="submit">Simpan Pengaturan Invoice</button>
</form>

<h2>Profil Penanda Tangan (Nama + Tanda Tangan)</h2>
<p class="muted">Seperti aplikasi Invoice Template: upload gambar tanda tangan sendiri
(<b>PNG transparan</b> paling rapi, maks 2 MB), simpan sebagai profil, lalu pilih profilnya
di halaman invoice peserta. Profil <b>default</b> otomatis dipakai invoice baru.</p>

@foreach ($signers as $signer)
    <div class="card" data-signer-profile="{{ $signer->is_default ? 'default' : 'profile' }}">
        <div class="row between">
            <div>
                <b>{{ $signer->name }}</b>
                @if ($signer->is_default) <span class="badge lunas">Default</span> @endif
            </div>
            @if ($signer->signatureUrl())
                <img src="{{ $signer->signatureUrl() }}" alt="Tanda tangan {{ $signer->name }}" data-signature-img
                     data-fallback-text="(gambar TTD gagal dimuat)" loading="eager" decoding="async"
                     onerror="window.__sigRetry&&window.__sigRetry(this)"
                     style="height:56px;max-width:190px;object-fit:contain;background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px">
            @else
                <span class="muted">(belum ada gambar TTD)</span>
            @endif
        </div>
        <form method="POST" action="{{ route('invoice-signers.update', $signer) }}" enctype="multipart/form-data">
            @csrf @method('PUT')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
            <label>Nama penanda tangan</label>
            <input name="name" value="{{ $signer->name }}" required>
            <label>Ganti gambar tanda tangan (PNG transparan)</label>
            <input name="signature" type="file" accept="image/png,image/jpeg,image/webp">
            <div class="row" style="margin-top:12px">
                <button class="btn small" type="submit">Simpan Profil</button>
            </div>
        </form>
        <div class="row" style="margin-top:8px">
            @unless ($signer->is_default)
                <form method="POST" action="{{ route('invoice-signers.default', $signer) }}"
                      data-confirm="Jadikan {{ $signer->name }} penanda tangan default untuk invoice baru?">
                    @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                    <button class="btn ghost small" type="submit">Jadikan Default</button>
                </form>
            @endunless
            <form method="POST" action="{{ route('invoice-signers.destroy', $signer) }}"
                  data-confirm="Hapus profil penanda tangan {{ $signer->name }}?">
                @csrf @method('DELETE')<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                <button class="btn danger small" type="submit">Hapus Profil</button>
            </form>
        </div>
    </div>
@endforeach

<div class="card" data-signer-profile="new">
    <h2 style="margin-top:0">Tambah Profil Penanda Tangan</h2>
    <form method="POST" action="{{ route('invoice-signers.store') }}" enctype="multipart/form-data">
        @csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
        <label>Nama penanda tangan</label>
        <input name="name" placeholder="Mis. nama admin lain" required>
        <label>Gambar tanda tangan (PNG transparan, maks 2 MB)</label>
        <input name="signature" type="file" accept="image/png,image/jpeg,image/webp">
        <label style="font-weight:500">
            <input type="checkbox" name="is_default" value="1" style="width:auto"> Jadikan default untuk invoice baru
        </label>
        <button class="btn block" type="submit" style="margin-top:12px">Simpan Profil Penanda Tangan</button>
    </form>
</div>
</div>
<aside class="invoice-preview">
    <div class="card" style="padding:12px">
        <b>Pratinjau Invoice (langsung)</b>
        <span class="muted">— contoh peserta, berubah langsung saat kamu edit form-nya.</span>
    </div>
    @php $previewInv = array_merge($previewInv, ['draft' => true, 'draft_label' => 'CONTOH PRATINJAU — BUKAN INVOICE ASLI']); @endphp
    @include('invoices._sheet', ['inv' => $previewInv])
</aside>
</div>
@include('invoices._live-preview-js')
@endsection
