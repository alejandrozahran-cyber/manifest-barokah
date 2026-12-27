@extends('layouts.app')
@section('title','Buat Paket')
@section('content')
<span class="eyebrow">Operasional</span>
<h1>Buat Paket</h1>
<p class="muted">Susun paket wisata bareng <strong>Elena Travel ✈️</strong>, harga selalu dari database Harga Vendor dan dihitung server. Paket dengan harga belum terverifikasi tidak bisa diexport PDF.</p>
<p class="row"><a class="btn" href="{{ route('packages.create') }}">＋ Buat Paket</a>
<a class="btn ghost" href="{{ route('vendor-prices.index') }}">Harga Vendor</a>
<a class="btn ghost" href="{{ route('ai-memories.index') }}">Memori Elena Travel ✈️</a></p>
@php
    $chatData = [
        'chatUrl' => route('packages.ai-chat-draft'),
        'aiConfigured' => $aiConfigured ?? false,
        'chatHint' => 'Langsung chat di sini untuk membuat paket baru, tanpa isi form dulu. Contoh: “Buatkan paket Pahawang 3H1M 38 orang dari Jakarta”. Hasilnya tersimpan sebagai draft dan bisa diedit manual.',
    ];
@endphp
@include('packages._masbro-chat', $chatData)
<div class="card">
@forelse($packages as $p)
@php($calc = \App\Support\PackageCalculator::forPackage($p))
<div class="list-row"><div class="row between"><div>
<strong>{{ $p->title }}</strong> <span class="badge draft">{{ $p->status }}</span>
@if(!$p->canExport())<span class="badge belum">belum terverifikasi</span>@else<span class="badge lunas">siap export</span>@endif
<div class="muted">{{ $p->duration_text }} • {{ $p->destination }} • min. {{ $p->participants }} pax • {{ \App\Support\Rupiah::format($calc['price_per_pax']) }}/pax</div>
</div><div class="row">
<a class="btn ghost small" href="{{ route('packages.show',$p) }}">Buka</a>
<a class="btn ghost small" href="{{ route('packages.edit',$p) }}">Ubah</a>
</div></div></div>
@empty<div class="empty" style="padding:34px 20px"><strong>Belum ada paket</strong><p class="muted">Buat paket pertama, atau mulai dari template destinasi.</p></div>@endforelse
</div>
@endsection
