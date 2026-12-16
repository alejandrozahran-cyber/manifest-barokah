@extends('layouts.app')
@section('title', 'Pengaturan Invoice')
@section('content')
<h1>Pengaturan Invoice</h1>
<p class="muted">Semua yang di sini bisa di-custom admin dan tersimpan — dipakai di semua invoice berikutnya.
Kosongkan kolom yang tidak mau ditampilkan (mis. website atau telephone).</p>

<form method="POST" action="{{ route('invoice-settings.update') }}">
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
        <input name="bank_name" value="{{ old('bank_name', $setting->bank_name) }}" placeholder="BANK MANDIRI">
        <label>Nomor rekening</label>
        <input name="bank_account_number" value="{{ old('bank_account_number', $setting->bank_account_number) }}">
        <label>Atas nama</label>
        <input name="bank_account_name" value="{{ old('bank_account_name', $setting->bank_account_name) }}">
    </div>

    <div class="card">
        <h2 style="margin-top:0">Terms &amp; Penanda Tangan Default</h2>
        <label>Terms (satu baris per poin)</label>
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
    <div class="card">
        <div class="row between">
            <div>
                <b>{{ $signer->name }}</b>
                @if ($signer->is_default) <span class="badge lunas">Default</span> @endif
            </div>
            @if ($signer->signatureUrl())
                <img src="{{ $signer->signatureUrl() }}" alt="Tanda tangan {{ $signer->name }}"
                     style="height:56px;max-width:190px;object-fit:contain;background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px">
            @else
                <span class="muted">(belum ada gambar TTD)</span>
            @endif
        </div>
        <form method="POST" action="{{ route('invoice-signers.update', $signer) }}" enctype="multipart/form-data">
            @csrf @method('PUT')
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
                <form method="POST" action="{{ route('invoice-signers.default', $signer) }}">
                    @csrf
                    <button class="btn ghost small" type="submit">Jadikan Default</button>
                </form>
            @endunless
            <form method="POST" action="{{ route('invoice-signers.destroy', $signer) }}"
                  onsubmit="return confirm('Hapus profil penanda tangan {{ $signer->name }}?')">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Hapus Profil</button>
            </form>
        </div>
    </div>
@endforeach

<div class="card">
    <h2 style="margin-top:0">Tambah Profil Penanda Tangan</h2>
    <form method="POST" action="{{ route('invoice-signers.store') }}" enctype="multipart/form-data">
        @csrf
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
@endsection
