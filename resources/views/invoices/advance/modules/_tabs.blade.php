{{-- Tab modul invoice lanjutan --}}
@php $activeTab = $activeTab ?? 'invoices'; @endphp
<div class="row no-print" style="flex-wrap:wrap;gap:8px;margin:14px 0">
    <a class="btn {{ $activeTab === 'invoices' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.index') }}">Invoices</a>
    <a class="btn {{ $activeTab === 'estimates' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.estimates.index') }}">Penawaran</a>
    <a class="btn {{ $activeTab === 'purchase-orders' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.purchase-orders.index') }}">Pesanan Vendor</a>
    <a class="btn {{ $activeTab === 'inventory' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.inventory.index') }}">Stok Barang</a>
    <a class="btn {{ $activeTab === 'receipts' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.receipts.index') }}">Kwitansi</a>
</div>
