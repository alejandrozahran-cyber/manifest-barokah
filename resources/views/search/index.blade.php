@extends('layouts.app')
@section('title', 'Pencarian Global')
@section('content')

<div class="row between">
    <div>
        <span class="eyebrow">Pencarian</span>
        <h1>Pencarian Global</h1>
        <p class="muted">
            @if ($isOperasional)
                Cari trip, peserta, atau invoice dalam satu kolom.
            @else
                Cari konten atau ide dalam satu kolom.
            @endif
        </p>
    </div>
</div>

<form method="GET" action="{{ route('search.index') }}" class="card" role="search">
    <label for="q">Kata kunci</label>
    <div class="row" style="gap:8px">
        <input id="q" name="q" type="search" value="{{ $q }}" autofocus
               placeholder="{{ $isOperasional ? 'Nama peserta, nomor WA, trip, nomor invoice…' : 'Judul konten, platform, ide…' }}"
               style="flex:1">
        <button class="btn" type="submit">Cari</button>
    </div>
    @if ($q !== '' && mb_strlen($q) < 2)
        <p class="muted">Ketik minimal 2 huruf ya.</p>
    @endif
</form>

@if (mb_strlen($q) >= 2)
    @php $total = collect($hasil)->sum(fn ($g) => $g->count()); @endphp
    @if ($total === 0)
        <div class="card"><p class="muted">Tidak ada hasil untuk “{{ $q }}”.</p></div>
    @endif

    @if ($hasil['trips']->isNotEmpty())
        <div class="card">
            <h2>Trip</h2>
            @foreach ($hasil['trips'] as $trip)
                <p><a href="{{ route('trips.show', $trip) }}">{{ $trip->name }}</a>
                   <span class="muted">• {{ $trip->departure_date->translatedFormat('d F Y') }}</span></p>
            @endforeach
        </div>
    @endif

    @if ($hasil['participants']->isNotEmpty())
        <div class="card">
            <h2>Peserta</h2>
            @foreach ($hasil['participants'] as $p)
                <p>
                    @if ($p->trip)
                        <a href="{{ route('trips.show', [$p->trip, 'peserta' => $p->id]).'#peserta-'.$p->id }}">{{ $p->name }}</a>
                        <span class="muted">• {{ $p->trip->name }} • {{ $p->whatsapp }} • {{ $p->status() }}</span>
                    @else
                        {{ $p->name }} <span class="muted">• {{ $p->whatsapp }}</span>
                    @endif
                    @if ($p->invoice_no)
                        • <a href="{{ route('participants.invoice', $p) }}">Invoice {{ $p->invoice_no }}</a>
                    @endif
                </p>
            @endforeach
        </div>
    @endif

    @if ($hasil['invoices']->isNotEmpty())
        <div class="card">
            <h2>Invoice Lanjutan</h2>
            @foreach ($hasil['invoices'] as $inv)
                <p><a href="{{ route('invoices.advance.show', $inv) }}">{{ $inv->invoice_no }}</a>
                   <span class="muted">• {{ $inv->client_name }} • {{ $inv->category }}</span></p>
            @endforeach
        </div>
    @endif

    @if ($hasil['contents']->isNotEmpty())
        <div class="card">
            <h2>Konten</h2>
            @foreach ($hasil['contents'] as $c)
                <p><a href="{{ route('marketing.contents.edit', $c) }}">{{ $c->title }}</a>
                   <span class="muted">• {{ $c->platform }} • {{ $c->format }} • {{ $c->status }}</span></p>
            @endforeach
        </div>
    @endif

    @if ($hasil['ideas']->isNotEmpty())
        <div class="card">
            <h2>Bank Ide</h2>
            @foreach ($hasil['ideas'] as $idea)
                {{-- status=semua: default Bank Ide cuma status "baru",
                     ide yang sudah dipakai harus tetap ketemu anchor-nya. --}}
                <p><a href="{{ route('marketing.ideas.index', ['status' => 'semua']) }}#ide-{{ $idea->id }}">{{ $idea->title }}</a>
                   <span class="muted">• {{ $idea->category }}</span></p>
            @endforeach
        </div>
    @endif
@endif

@endsection
