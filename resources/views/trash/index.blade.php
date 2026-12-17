@extends('layouts.app')
@section('title', 'Sampah')
@section('content')
<span class="eyebrow">Admin</span>
<h1>Sampah</h1>
<p class="muted">Trip, peserta, invoice Advance, estimate, purchase order, inventory, dan kwitansi
yang dihapus masuk sini dulu (soft-delete) dan bisa dipulihkan.
Memulihkan purchase order received menambahkan stok lagi; memulihkan kwitansi memasukkan
nominalnya lagi ke pembayaran invoice. Hapus permanen tidak bisa dibatalkan.</p>
@php use App\Support\Rupiah; @endphp

<div class="card">
    <h2 style="margin-top:0">Trip Terhapus</h2>
    @forelse ($trips as $trip)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $trip->name }}</strong>
                <div class="muted">{{ $trip->departure_date->translatedFormat('d F Y') }}
                    • {{ $trip->participants_count }} peserta
                    • Dihapus {{ $trip->deleted_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
            <div class="row">
                <form method="POST" action="{{ route('trash.trips.restore', $trip->id) }}">
                    @csrf
                    <button class="btn small" type="submit">Pulihkan</button>
                </form>
                <form method="POST" action="{{ route('trash.trips.forceDelete', $trip->id) }}"
                      data-confirm="Hapus PERMANEN trip {{ $trip->name }} beserta seluruh manifestnya? Tidak bisa dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Permanen</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Tidak ada trip di Sampah.</p>
    @endforelse
    {{ $trips->links() }}
</div>

<div class="card">
    <h2 style="margin-top:0">Peserta Terhapus</h2>
    @forelse ($participants as $p)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $p->name }}</strong>
                <div class="muted">{{ $p->pax }} orang • {{ $p->trip?->name ?? 'Trip terhapus' }}
                    • Dihapus {{ $p->deleted_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
            <div class="row">
                <form method="POST" action="{{ route('trash.participants.restore', $p->id) }}">
                    @csrf
                    <button class="btn small" type="submit">Pulihkan</button>
                </form>
                <form method="POST" action="{{ route('trash.participants.forceDelete', $p->id) }}"
                      data-confirm="Hapus PERMANEN peserta {{ $p->name }} beserta riwayat pembayarannya? Tidak bisa dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Permanen</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Tidak ada peserta di Sampah.</p>
    @endforelse
    {{ $participants->links() }}
</div>

@php
    $templeSections = [
        ['title' => 'Invoice Advance Terhapus', 'rows' => $manualInvoices,
         'label' => fn ($r) => 'No. '.$r->invoice_no.' • '.$r->client_name,
         'meta' => fn ($r) => 'Total '.Rupiah::format($r->total).' • dibayar '.Rupiah::format($r->paid_amount),
         'restore' => 'trash.manual-invoices.restore', 'force' => 'trash.manual-invoices.forceDelete'],
        ['title' => 'Estimate Terhapus', 'rows' => $estimates,
         'label' => fn ($r) => $r->estimate_no.' • '.$r->client_name,
         'meta' => fn ($r) => 'Total '.Rupiah::format($r->total).' • '.$r->statusLabel(),
         'restore' => 'trash.estimates.restore', 'force' => 'trash.estimates.forceDelete'],
        ['title' => 'Purchase Order Terhapus', 'rows' => $purchaseOrders,
         'label' => fn ($r) => $r->po_no.' • '.$r->vendor_name,
         'meta' => fn ($r) => 'Total '.Rupiah::format($r->total).' • '.$r->statusLabel(),
         'restore' => 'trash.purchase-orders.restore', 'force' => 'trash.purchase-orders.forceDelete'],
        ['title' => 'Inventory Terhapus', 'rows' => $inventoryItems,
         'label' => fn ($r) => $r->name.($r->sku ? ' ('.$r->sku.')' : ''),
         'meta' => fn ($r) => 'Stok '.$r->stockValue().' '.$r->unit,
         'restore' => 'trash.inventory-items.restore', 'force' => 'trash.inventory-items.forceDelete'],
        ['title' => 'Kwitansi Terhapus', 'rows' => $receipts,
         'label' => fn ($r) => $r->receipt_no.' • '.$r->client_name,
         'meta' => fn ($r) => Rupiah::format($r->amount).' • '.$r->method,
         'restore' => 'trash.receipts.restore', 'force' => 'trash.receipts.forceDelete'],
    ];
@endphp
@foreach ($templeSections as $section)
<div class="card">
    <h2 style="margin-top:0">{{ $section['title'] }}</h2>
    @forelse ($section['rows'] as $row)
        <div class="row between" style="padding:10px 0;border-top:1px solid var(--line-soft)">
            <div>
                <strong>{{ $section['label']($row) }}</strong>
                <div class="muted">{{ $section['meta']($row) }}
                    • Dihapus {{ $row->deleted_at->translatedFormat('d F Y, H:i') }}</div>
            </div>
            <div class="row">
                <form method="POST" action="{{ route($section['restore'], $row->id) }}">
                    @csrf
                    <button class="btn small" type="submit">Pulihkan</button>
                </form>
                <form method="POST" action="{{ route($section['force'], $row->id) }}"
                      data-confirm="Hapus PERMANEN {{ $section['label']($row) }}? Tidak bisa dibatalkan.">
                    @csrf @method('DELETE')
                    <button class="btn danger small" type="submit">Hapus Permanen</button>
                </form>
            </div>
        </div>
    @empty
        <p class="muted">Tidak ada data di Sampah.</p>
    @endforelse
    {{ $section['rows']->links() }}
</div>
@endforeach

<script>
document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
        if (!confirm(form.dataset.confirm)) e.preventDefault();
    });
});
</script>
@endsection
