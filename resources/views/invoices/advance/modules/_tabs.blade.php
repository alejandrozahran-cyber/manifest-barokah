{{-- Tab modul Invoice Advance ala InvoiceTemple --}}
@php $activeTab = $activeTab ?? 'invoices'; @endphp
<div class="row no-print" style="flex-wrap:wrap;gap:8px;margin:14px 0">
    <a class="btn {{ $activeTab === 'invoices' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.index') }}">Invoices</a>
    <a class="btn {{ $activeTab === 'estimates' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.estimates.index') }}">Estimates</a>
    <a class="btn {{ $activeTab === 'purchase-orders' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.purchase-orders.index') }}">Purchase Orders</a>
    <a class="btn {{ $activeTab === 'inventory' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.inventory.index') }}">Inventory</a>
    <a class="btn {{ $activeTab === 'receipts' ? 'yellow' : 'ghost' }} small" href="{{ route('invoices.advance.receipts.index') }}">Receipts</a>
</div>
