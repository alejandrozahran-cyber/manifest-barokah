@extends('layouts.app')
@section('title', $package->exists ? 'Ubah Paket' : 'Buat Paket')
@section('content')
<span class="eyebrow">Buat Paket</span>
<h1>{{ $package->exists ? 'Ubah Paket' : 'Buat Paket Baru' }}</h1>
@if($package->exists)
@php
    $chatData = [
        'chatUrl' => route('packages.ai-chat', $package),
        'aiConfigured' => $aiConfigured ?? false,
        'chatMessages' => $package->ai_messages ?? [],
        'chatHint' => 'Chat untuk merevisi paket ini, misalnya ganti hotel lebih murah atau tambah hari. Hasil revisi langsung tersimpan, kolom form di bawah ikut berubah.',
    ];
@endphp
@include('packages._masbro-chat', $chatData)
@else
@php
    $chatData = [
        'chatUrl' => route('packages.ai-chat-draft'),
        'aiConfigured' => $aiConfigured ?? false,
        'chatHint' => 'Mulai dari chat saja: ceritakan destinasi, durasi, peserta, dan kota berangkat. Elena menyusun paketnya dan menyimpannya sebagai draft. Atau isi kolom form manual di bawah.',
    ];
@endphp
@include('packages._masbro-chat', $chatData)
@endif
@if(!empty($templates))
<div class="card"><strong>Template destinasi</strong> <span class="muted">(kerangka itinerary saja, tanpa harga)</span>
<p class="row">@foreach($templates as $key => $t)<a class="btn ghost small" href="{{ route('packages.create', ['template' => $key]) }}">{{ $t['label'] }}</a>@endforeach</p></div>
@endif
<form method="POST" action="{{ $package->exists ? route('packages.update',$package) : route('packages.store') }}">
@csrf @if($package->exists)@method('PUT')@endif
<div class="card"><h2 style="margin-top:0">Data Paket</h2><div class="grid">
<div><label>Judul paket</label><input name="title" required value="{{ old('title',$package->title) }}" placeholder="Pulau Pahawang"></div>
<div><label>Destinasi</label><input name="destination" value="{{ old('destination',$package->destination) }}"></div>
<div><label>Kota berangkat</label><input name="departure_city" value="{{ old('departure_city',$package->departure_city) }}" placeholder="Jakarta"></div>
<div><label>Nama pelanggan / rombongan</label><input name="customer_name" value="{{ old('customer_name',$package->customer_name) }}"></div>
<div><label>Durasi</label><input name="duration_text" value="{{ old('duration_text',$package->duration_text) }}" placeholder="3H1M"></div>
<div><label>Peserta bayar (min.)</label><input name="participants" type="number" min="1" required value="{{ old('participants',$package->participants) }}"></div>
<div><label>FOC (gratis)</label><input name="foc" type="number" min="0" value="{{ old('foc',$package->foc ?? 0) }}"></div>
<div><label>Crew / tour leader</label><input name="crew" type="number" min="0" value="{{ old('crew',$package->crew ?? 0) }}"></div>
<div><label>Hari</label><input name="days" type="number" min="1" required value="{{ old('days',$package->days) }}"></div>
<div><label>Malam</label><input name="nights" type="number" min="0" value="{{ old('nights',$package->nights ?? 0) }}"></div>
</div>
<label>Itinerary (per hari, pakai jam)</label>
<textarea name="itinerary" rows="8" placeholder="DAY 1: 19.00 Check in peserta | 20.00 Perjalanan...">{{ old('itinerary',$package->itinerary) }}</textarea>
<div class="grid">
<div><label>Include (satu baris per poin)</label><textarea name="includes" rows="6">{{ old('includes',$package->includes) }}</textarea></div>
<div><label>Exclude (satu baris per poin)</label><textarea name="excludes" rows="6">{{ old('excludes',$package->excludes) }}</textarea></div>
</div>
<label>Catatan</label><textarea name="notes" rows="3">{{ old('notes',$package->notes) }}</textarea>
</div>

<div class="card"><h2 style="margin-top:0">Rincian Biaya — dari Harga Vendor</h2>
<p class="muted">Pilih item dari database Harga Vendor agar harga dan sumbernya akurat. Item manual tanpa vendor tersimpan sebagai draft belum terverifikasi dan memblokir export PDF. Untuk harga per kamar per malam, isi jumlah malam. Hapus baris yang tidak dipakai.</p>
<div id="items">
@php($rows = $package->exists && $package->items->isNotEmpty() ? $package->items : collect([null,null,null]))
@foreach($rows as $i => $item)
<div class="item-row" style="border-top:1px solid var(--line-soft);padding:12px 0"><div class="grid">
<div><label>Harga Vendor</label><select name="items[{{ $i }}][vendor_price_id]" class="vendor-select">
<option value="">— manual / belum ada harga —</option>
@foreach($vendors as $v)<option value="{{ $v->id }}" data-name="{{ $v->name }}" data-category="{{ $v->category }}"
@selected(($item->vendor_price_id ?? null) === $v->id)>{{ ucfirst($v->category) }}: {{ $v->name }} — {{ \App\Support\Rupiah::format($v->price) }} ({{ $v->vendor_name }}, {{ $v->verified_at?->format('d-m-Y') }}){{ $v->isStale() ? ' ⚠ basi' : '' }}</option>@endforeach
</select></div>
<div><label>Nama item</label><input name="items[{{ $i }}][name]" class="item-name" value="{{ $item->name ?? '' }}"></div>
<div><label>Kategori</label><select name="items[{{ $i }}][category]">
@foreach(\App\Models\VendorPrice::CATEGORIES as $c)<option value="{{ $c }}" @selected(($item->category ?? '')===$c)>{{ ucfirst($c) }}</option>@endforeach</select></div>
<div><label>Satuan (manual)</label><select name="items[{{ $i }}][unit]">
@foreach(\App\Models\VendorPrice::UNITS as $u)<option value="{{ $u }}" @selected(($item->unit ?? '')===$u)>{{ str_replace('_',' ',$u) }}</option>@endforeach</select></div>
<div><label>Kapasitas kursi (kendaraan)</label><input name="items[{{ $i }}][capacity]" type="number" min="1" value="{{ $item->capacity ?? '' }}"></div>
<div><label>Isi kamar (hotel)</label><input name="items[{{ $i }}][occupancy]" type="number" min="1" value="{{ $item->occupancy ?? '' }}"></div>
<div><label>Qty (per unit)</label><input name="items[{{ $i }}][quantity]" type="number" step="0.01" min="0" value="{{ $item->quantity ?? 1 }}"></div>
<div><label>Pengali (mis. 5x makan)</label><input name="items[{{ $i }}][multiplier]" type="number" min="1" value="{{ $item->multiplier ?? 1 }}"></div>
</div>
<button type="button" class="btn ghost small" data-remove-item>Hapus baris</button>
@if($item)<div class="muted" data-source>Snapshot: {{ \App\Support\Rupiah::format($item->unit_price) }} • sumber {{ $item->source_vendor ?? 'belum jelas' }} {{ $item->source_date?->format('d-m-Y') }} @if($item->problem())<span class="badge belum">{{ $item->problem() }}</span>@endif</div>@endif
</div>
@endforeach
</div>
<p><button type="button" class="btn ghost small" id="add-item">＋ Tambah Item</button>
<a class="btn ghost small" href="{{ route('vendor-prices.index') }}">Kelola Harga Vendor</a></p>
</div>

<div class="card"><h2 style="margin-top:0">Margin, Fee, DP</h2><div class="grid">
<div><label>Margin</label><select name="margin_type">
<option value="percent_price" @selected($package->margin_type==='percent_price')>% dari harga jual</option>
<option value="percent_cost" @selected($package->margin_type==='percent_cost')>% dari modal (markup)</option>
<option value="per_pax" @selected($package->margin_type==='per_pax')>Rp per peserta</option>
<option value="total" @selected($package->margin_type==='total')>Rp total</option></select></div>
<div><label>Nilai margin</label><input name="margin_value" type="number" step="0.01" min="0" value="{{ old('margin_value',$package->margin_value) }}"></div>
<div><label>Fee koordinator</label><select name="fee_type">
<option value="none" @selected($package->fee_type==='none')>tidak ada</option>
<option value="percent_price" @selected($package->fee_type==='percent_price')>% dari harga jual</option>
<option value="per_pax" @selected($package->fee_type==='per_pax')>Rp per peserta</option>
<option value="total" @selected($package->fee_type==='total')>Rp total</option></select></div>
<div><label>Nilai fee</label><input name="fee_value" type="number" step="0.01" min="0" value="{{ old('fee_value',$package->fee_value) }}"></div>
<div><label>DP</label><select name="dp_type">
<option value="percent" @selected($package->dp_type==='percent')>% harga</option>
<option value="fixed" @selected($package->dp_type==='fixed')>Rp tetap</option></select></div>
<div><label>Nilai DP</label><input name="dp_value" type="number" step="0.01" min="0" value="{{ old('dp_value',$package->dp_value) }}"></div>
<div><label>Harga anak (% harga dewasa)</label><input name="child_percent" type="number" step="0.01" min="0" max="100" value="{{ old('child_percent',$package->child_percent) }}"></div>
<div><label>Single supplement (Rp, kosong = otomatis dari hotel)</label><input name="single_supplement" type="number" min="0" value="{{ old('single_supplement',$package->single_supplement) }}"></div>
<div><label>Pembulatan harga (Rp)</label><input name="rounding" type="number" min="1" value="{{ old('rounding',$package->rounding) }}"></div>
<div><label>Status</label><select name="status">
@foreach(['draft','sent','deal'] as $s)<option value="{{ $s }}" @selected($package->status===$s)>{{ $s }}</option>@endforeach</select></div>
</div></div>
<p><button class="btn">Simpan & Hitung</button></p>
</form>
<script>
var itemContainer = document.getElementById('items');
var blankItem = itemContainer.querySelector('.item-row').cloneNode(true);
blankItem.querySelector('[data-source]')?.remove();
blankItem.querySelectorAll('select').forEach(function (el) {
  el.querySelectorAll('option').forEach(function (o, i) { o.defaultSelected = i === 0; });
  el.selectedIndex = 0;
});
blankItem.querySelectorAll('input').forEach(function (el) {
  el.defaultValue = el.value = /\[(quantity|multiplier)\]$/.test(el.name) ? '1' : '';
});
function renumberItems() {
  itemContainer.querySelectorAll('.item-row').forEach(function (row, i) {
    row.querySelectorAll('[name]').forEach(function (el) {
      el.name = el.name.replace(/items\[\d+\]/, 'items[' + i + ']');
    });
  });
}
function addItem() {
  var row = blankItem.cloneNode(true);
  itemContainer.appendChild(row);
  renumberItems();
  bindVendor(row);
  row.querySelector('select').focus();
}
document.getElementById('add-item').addEventListener('click', addItem);
itemContainer.addEventListener('click', function (e) {
  var button = e.target.closest('[data-remove-item]');
  if (!button) return;
  button.closest('.item-row').remove();
  if (!itemContainer.querySelector('.item-row')) addItem();
  else renumberItems();
});
function bindVendor(scope){scope.querySelectorAll('.vendor-select').forEach(function(sel){
  sel.addEventListener('change',function(){var o=sel.selectedOptions[0];var row=sel.closest('.item-row');
    row.querySelector('[data-source]')?.remove();
    row.querySelector('.item-name').value = o?.dataset.name || '';
    if (o?.dataset.category) row.querySelector('select[name$="[category]"]').value = o.dataset.category;});
});}
bindVendor(document);
</script>
@endsection
