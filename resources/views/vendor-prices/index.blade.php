@extends('layouts.app')
@section('title','Harga Vendor')
@section('content')
<span class="eyebrow">Buat Paket</span>
<h1>Harga Vendor</h1>
<p class="muted">Satu-satunya sumber harga Elena Travel ✈️ dan kalkulator paket. Setiap harga wajib ada nama vendor dan tanggal verifikasi. Harga &gt;30 hari ditandai basi dan memblokir export PDF.</p>
<form method="GET" class="card"><div class="grid">
<div><label>Cari</label><input name="q" value="{{ request('q') }}" placeholder="Pahawang, hotel, bus..."></div>
<div><label>Kategori</label><select name="category"><option value="">Semua</option>
@foreach(\App\Models\VendorPrice::CATEGORIES as $c)<option value="{{ $c }}" @selected(request('category')===$c)>{{ ucfirst($c) }}</option>@endforeach</select></div>
</div><p><button class="btn small">Filter</button></p></form>

<div class="card"><h2 style="margin-top:0">Tambah Harga Vendor</h2>
<form method="POST" action="{{ route('vendor-prices.store') }}">@csrf
<div class="grid">
<div><label>Kategori</label><select name="category" required>@foreach(\App\Models\VendorPrice::CATEGORIES as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select></div>
<div><label>Nama item</label><input name="name" required placeholder="Tiket Pulau Pahawang"></div>
<div><label>Destinasi</label><input name="destination" placeholder="Lampung"></div>
<div><label>Nama vendor (sumber)</label><input name="vendor_name" required placeholder="Andreas Resort"></div>
<div><label>Satuan</label><select name="unit" required>
<option value="per_pax">per peserta</option><option value="per_group">per grup</option>
<option value="per_room_night">per kamar / malam</option><option value="per_vehicle_day">per kendaraan / hari</option>
<option value="per_unit">per unit</option></select></div>
<div><label>Harga (Rp)</label><input name="price" type="number" min="1" required></div>
<div><label>Tanggal verifikasi</label><input name="verified_at" type="date" required value="{{ now()->format('Y-m-d') }}"></div>
<div><label>Catatan sumber</label><input name="source_note" placeholder="WA vendor 27 Des, PIC ..."></div>
</div><p><button class="btn">Simpan Harga</button></p></form></div>

<div class="card">
@forelse($prices as $v)
<div class="list-row"><div class="row between"><div>
<strong>{{ $v->name }}</strong>
@if($v->isVerified())<span class="badge lunas">terverifikasi</span>@else<span class="badge belum">basi / belum terverifikasi</span>@endif
<div class="muted">{{ ucfirst($v->category) }} • {{ $v->destination }} • {{ \App\Support\Rupiah::format($v->price) }} / {{ str_replace('_',' ',$v->unit) }}<br>
Sumber: {{ $v->vendor_name }}, verifikasi {{ $v->verified_at?->format('d M Y') }}@if($v->updater) oleh {{ $v->updater->name }}@endif
@if($v->source_note)<br>{{ $v->source_note }}@endif</div></div>
<form method="POST" action="{{ route('vendor-prices.destroy',$v) }}" data-confirm="Hapus harga vendor ini?">@csrf @method('DELETE')<button class="btn danger small">Hapus</button></form>
</div>
<details><summary class="muted">Update harga</summary>
<form method="POST" action="{{ route('vendor-prices.update',$v) }}">@csrf @method('PUT')
<input type="hidden" name="category" value="{{ $v->category }}"><input type="hidden" name="name" value="{{ $v->name }}">
<input type="hidden" name="destination" value="{{ $v->destination }}"><input type="hidden" name="unit" value="{{ $v->unit }}">
<div class="grid">
<div><label>Vendor</label><input name="vendor_name" value="{{ $v->vendor_name }}" required></div>
<div><label>Harga baru (Rp)</label><input name="price" type="number" min="1" value="{{ $v->price }}" required></div>
<div><label>Tanggal verifikasi</label><input name="verified_at" type="date" value="{{ now()->format('Y-m-d') }}" required></div>
<div><label>Catatan sumber</label><input name="source_note" value="{{ $v->source_note }}"></div>
</div><p><button class="btn small">Update</button></p></form></details>
</div>
@empty<div class="empty" style="padding:34px 20px"><strong>Belum ada harga vendor</strong><p class="muted">Isi harga tiket, hotel, bus, kapal, makan dari vendor dulu. Elena Travel ✈️ tidak akan mengarang harga.</p></div>@endforelse
</div>
@endsection
