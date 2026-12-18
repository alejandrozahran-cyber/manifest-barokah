@extends('layouts.app')
@section('title', 'Inventory')
@section('content')
@php use App\Support\Rupiah; @endphp
<span class="eyebrow">Keuangan • Advance • Inventory</span>
<h1 style="margin-bottom:4px">Inventory / Stok</h1>
<p class="muted" style="margin-top:0">Stok barang ala InvoiceTemple: stok masuk, stok keluar, penyesuaian, dan peringatan stok menipis.</p>
<div class="row" style="flex-wrap:wrap;gap:8px;margin-bottom:14px">
    <span class="badge scheduled">{{ $summary['total_items'] }} item</span>
    <span class="badge overdue">Stok menipis {{ $summary['low_stock_count'] }} item</span>
    <span class="muted">Total stok {{ $summary['total_stock'] }} • nilai stok <strong>{{ Rupiah::format($summary['stock_value']) }}</strong></span>
</div>

<form method="GET" class="card"><div class="grid">
    <div><label style="margin-top:0">Cari nama / SKU</label><input name="q" value="{{ $search }}"></div>
    <div><label style="margin-top:0">Filter</label>
        <select name="low">
            <option value="">Semua item</option>
            <option value="1" @selected($low)>Stok menipis saja</option>
        </select></div>
</div><div class="row" style="margin-top:14px"><button class="btn small" type="submit">Tampilkan</button></div></form>

<form method="POST" action="{{ route('invoices.advance.inventory.store') }}" class="card">
    @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
    <strong>＋ Tambah Item Inventory</strong>
    <div class="grid">
        <div><label>Nama item *</label><input name="name" required maxlength="150" value="{{ old('name') }}"></div>
        <div><label>SKU</label><input name="sku" maxlength="50" value="{{ old('sku') }}"></div>
        <div><label>Satuan</label><input name="unit" maxlength="30" value="{{ old('unit', 'pcs') }}"></div>
        <div><label>Stok awal</label><input name="stock" type="number" step="0.01" min="0" value="{{ old('stock', 0) }}"></div>
        <div><label>Stok minimum</label><input name="min_stock" type="number" step="0.01" min="0" value="{{ old('min_stock', 0) }}"></div>
        <div><label>Harga beli (Rp)</label><input name="purchase_price" type="number" min="0" step="1" value="{{ old('purchase_price', 0) }}"></div>
        <div><label>Harga jual (Rp)</label><input name="selling_price" type="number" min="0" step="1" value="{{ old('selling_price', 0) }}"></div>
    </div>
    <div class="row" style="margin-top:14px"><button class="btn yellow" type="submit">Tambah Item</button></div>
</form>

<div class="card">
@forelse ($items as $item)
    <div class="participant">
        <div class="row between">
            <div>
                <strong style="font-size:18px">{{ $item->name }}</strong>
                @if ($item->lowStock())<span class="badge overdue">Stok Menipis</span>@endif
                <div class="muted">@if ($item->sku)SKU {{ $item->sku }} • @endif
                    harga beli {{ Rupiah::format($item->purchase_price) }} • harga jual {{ Rupiah::format($item->selling_price) }}
                    • minimum {{ $item->minStockValue() }} {{ $item->unit }}</div>
                @if ($item->movements->isNotEmpty())
                <div class="muted">Terakhir: {{ $item->movements->first()->typeLabel() }}
                    {{ $item->movements->first()->qty }} → stok {{ $item->movements->first()->stock_after }}
                    @if ($item->movements->first()->note)({{ $item->movements->first()->note }})@endif</div>
                @endif
            </div>
            <div style="text-align:right">
                <div class="muted">Stok</div>
                <div style="font-size:24px;font-weight:800;color:{{ $item->lowStock() ? '#B4233F' : 'inherit' }}">{{ $item->stockValue() }} {{ $item->unit }}</div>
            </div>
        </div>
        <form method="POST" action="{{ route('invoices.advance.inventory.movement', $item) }}" class="row" style="margin-top:10px;flex-wrap:wrap;gap:8px" data-financial data-confirm-stock data-item-name="{{ $item->name }}" data-unit="{{ $item->unit }}">
            @csrf <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
            <select name="type" aria-label="Jenis mutasi stok {{ $item->name }}" style="max-width:190px">
                <option value="in">Stok Masuk</option>
                <option value="out">Stok Keluar</option>
                <option value="adjust">Penyesuaian (stok jadi)</option>
            </select>
            <input name="qty" type="number" step="0.01" min="0.01" required placeholder="Qty" aria-label="Qty mutasi stok {{ $item->name }}" style="max-width:130px">
            <input name="note" maxlength="500" placeholder="Catatan" aria-label="Catatan mutasi stok {{ $item->name }}" style="max-width:240px">
            <button class="btn small" type="submit">Catat Stok</button>
        </form>
        <details style="margin-top:10px">
            <summary style="cursor:pointer;font-weight:700">Edit item &amp; riwayat stok</summary>
            <form method="POST" action="{{ route('invoices.advance.inventory.update', $item) }}" style="margin-top:10px" data-financial data-confirm-if-changed="purchase_price,selling_price" data-change-warning="Harga baru dipakai untuk nilai stok berikutnya.">
                @csrf @method('PUT') <input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}">
                <div class="grid">
                    <div><label style="margin-top:0">Nama</label><input name="name" required maxlength="150" value="{{ $item->name }}"></div>
                    <div><label style="margin-top:0">SKU</label><input name="sku" maxlength="50" value="{{ $item->sku }}"></div>
                    <div><label style="margin-top:0">Satuan</label><input name="unit" maxlength="30" value="{{ $item->unit }}"></div>
                    <div><label style="margin-top:0">Stok minimum</label><input name="min_stock" type="number" step="0.01" min="0" value="{{ $item->minStockValue() }}"></div>
                    <div><label style="margin-top:0">Harga beli</label><input name="purchase_price" type="number" min="0" step="1" value="{{ $item->purchase_price }}" data-original-value="{{ $item->purchase_price }}" data-change-label="harga beli (Rp)"></div>
                    <div><label style="margin-top:0">Harga jual</label><input name="selling_price" type="number" min="0" step="1" value="{{ $item->selling_price }}" data-original-value="{{ $item->selling_price }}" data-change-label="harga jual (Rp)"></div>
                </div>
                <div class="row" style="margin-top:12px">
                    <button class="btn ghost small" type="submit">Simpan Edit</button>
                </div>
            </form>
            <form method="POST" action="{{ route('invoices.advance.inventory.destroy', $item) }}"
                  data-confirm="Hapus item {{ $item->name }} (stok {{ $item->stockValue() }} {{ $item->unit }}, harga beli {{ Rupiah::format($item->purchase_price) }})? Item masuk Sampah." style="margin-top:8px">
                @csrf @method('DELETE')
                <button class="btn danger small" type="submit">Hapus Item</button>
            </form>
            @if (($item->movements_count ?? 0) > 10)<div class="muted">Menampilkan 10 mutasi terakhir dari {{ $item->movements_count }} mutasi.</div>@endif
            @foreach ($item->movements->take(10) as $movement)
                <div class="muted">{{ $movement->created_at?->translatedFormat('d F Y H:i') }} •
                    {{ $movement->typeLabel() }} {{ $movement->qty }} → stok {{ $movement->stock_after }}
                    @if ($movement->note)• {{ $movement->note }}@endif
                    @if ($movement->created_by)• {{ $movement->created_by }}@endif</div>
            @endforeach
        </details>
    </div>
@empty
    <div class="empty" style="padding:34px 20px"><strong>Belum ada item inventory</strong>
    <p class="muted">Tambahkan stok snack, air mineral, merchandise, atau perlengkapan trip.</p></div>
@endforelse
</div>

@if ($items->hasPages())
<div class="row between">
    @if ($items->previousPageUrl())<a class="btn ghost small" href="{{ $items->previousPageUrl() }}">← Sebelumnya</a>@else<span></span>@endif
    <span class="muted">Halaman {{ $items->currentPage() }} dari {{ $items->lastPage() }} • {{ $items->total() }} data</span>
    @if ($items->nextPageUrl())<a class="btn ghost small" href="{{ $items->nextPageUrl() }}">Berikutnya →</a>@else<span></span>@endif
</div>
@endif
@endsection
