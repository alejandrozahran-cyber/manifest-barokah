@extends('layouts.app')
@section('title',$package->title)
@section('content')
<span class="eyebrow">Buat Paket</span>
<h1>{{ $package->title }}</h1>
<p class="muted">{{ $package->duration_text }} • {{ $package->destination }} • berangkat {{ $package->departure_city }} • min. {{ $package->participants }} pax, FOC {{ $package->foc }}, crew {{ $package->crew }}
@if($package->canExport())<span class="badge lunas">siap export</span>@else<span class="badge belum">belum terverifikasi — export PDF diblokir</span>@endif</p>
<p class="row">
<a class="btn ghost small" href="{{ route('packages.edit',$package) }}">Ubah Manual</a>
<a class="btn small" href="{{ route('packages.print',$package) }}" target="_blank" rel="noopener">Export PDF</a>
<a class="btn wa small" href="{{ route('packages.whatsapp',$package) }}" target="_blank" rel="noopener">Teks WhatsApp</a>
<form method="POST" action="{{ route('packages.duplicate',$package) }}">@csrf<button class="btn ghost small">Duplikat</button></form>
<form method="POST" action="{{ route('packages.destroy',$package) }}" data-confirm="Hapus paket ini?">@csrf @method('DELETE')<button class="btn danger small">Hapus</button></form>
</p>

@include('packages._masbro-chat', ['chatUrl' => route('packages.ai-chat', $package), 'aiConfigured' => $aiConfigured ?? false,
    'chatMessages' => $package->ai_messages ?? [],
    'chatHint' => 'Chat untuk merevisi paket ini: itinerary, jadwal tidak realistis, saran hemat, variasi hemat/standar/premium. Harga tetap hanya dari Harga Vendor; hitungan server.'])

<div class="grid">
<div class="stat"><div class="label">Harga / pax</div><div class="value">{{ \App\Support\Rupiah::format($calc['price_per_pax']) }}</div></div>
<div class="stat"><div class="label">Modal / pax</div><div class="value">{{ \App\Support\Rupiah::format($calc['cost_per_pax']) }}</div></div>
<div class="stat"><div class="label">Total modal</div><div class="value">{{ \App\Support\Rupiah::format($calc['total_cost']) }}</div></div>
<div class="stat"><div class="label">Omzet</div><div class="value">{{ \App\Support\Rupiah::format($calc['revenue']) }}</div></div>
<div class="stat"><div class="label">Fee koordinator</div><div class="value">{{ \App\Support\Rupiah::format($calc['fee_total']) }}</div></div>
<div class="stat"><div class="label">Profit bersih</div><div class="value">{{ \App\Support\Rupiah::format($calc['profit']) }}</div></div>
<div class="stat"><div class="label">BEP</div><div class="value">{{ $calc['bep'] ?? '>500' }}<small>pax</small></div></div>
<div class="stat"><div class="label">DP / pax</div><div class="value">{{ \App\Support\Rupiah::format($calc['dp_per_pax']) }}</div></div>
<div class="stat"><div class="label">Harga anak</div><div class="value">{{ \App\Support\Rupiah::format($calc['child_price']) }}</div></div>
<div class="stat"><div class="label">Single supplement</div><div class="value">{{ \App\Support\Rupiah::format($calc['single_supplement']) }}</div></div>
</div>

<div class="card"><h2 style="margin-top:0">Skenario Peserta & Variasi</h2>
<p class="muted">Harga/pax bila peserta berubah:
@foreach($calc['scenarios'] as $n => $price)<strong>{{ $n }} pax</strong> {{ \App\Support\Rupiah::format($price) }}@if(!$loop->last) • @endif@endforeach</p>
<p class="muted">Variasi margin:
@foreach($advisor['variants'] as $name => $v)<strong>{{ ucfirst($name) }}</strong> (margin {{ $v['margin'] }}%) {{ \App\Support\Rupiah::format($v['price_per_pax']) }}/pax, profit {{ \App\Support\Rupiah::format($v['profit']) }}@if(!$loop->last) • @endif@endforeach</p>
</div>

@if($advisor['warnings'] || $advisor['schedule'] || $advisor['savings'])
<div class="card highlight"><h2 style="margin-top:0">Peringatan & Saran Elena Travel ✈️</h2>
@foreach($advisor['warnings'] as $w)<p>⚠ {{ $w }}</p>@endforeach
@foreach($advisor['schedule'] as $w)<p>🕐 {{ $w }}</p>@endforeach
@foreach($advisor['savings'] as $w)<p>💡 {{ $w }}</p>@endforeach
</div>
@endif

<div class="card"><h2 style="margin-top:0">Rincian Biaya & Sumber Harga</h2>
@forelse($package->items as $i => $item)
<div class="list-row"><div class="row between"><div>
<strong>{{ $item->name }}</strong> <span class="muted">({{ ucfirst($item->category) }}, {{ str_replace('_',' ',$item->unit) }}{{ $item->multiplier > 1 ? ' ×'.$item->multiplier : '' }})</span>
@if($item->problem())<span class="badge belum">{{ $item->problem() }}</span>@else<span class="badge lunas">terverifikasi</span>@endif
<div class="muted">{{ \App\Support\Rupiah::format($item->unit_price) }} • sumber: {{ $item->source_vendor ?? 'belum jelas' }}{{ $item->source_date ? ', '.$item->source_date->format('d M Y') : '' }}</div>
</div><strong>{{ \App\Support\Rupiah::format($calc['item_costs'][$i] ?? 0) }}</strong></div></div>
@empty<p class="muted">Belum ada item biaya. Tambah lewat Ubah Manual atau minta Elena Travel ✈️ menyusun.</p>@endforelse
</div>

<div class="card"><h2 style="margin-top:0">Itinerary</h2><p style="white-space:pre-line">{{ $package->itinerary }}</p>
<div class="grid"><div><h3>Include</h3><p style="white-space:pre-line">{{ $package->includes }}</p></div>
<div><h3>Exclude</h3><p style="white-space:pre-line">{{ $package->excludes }}</p></div></div>
@if($package->notes)<h3>Catatan</h3><p style="white-space:pre-line">{{ $package->notes }}</p>@endif
</div>

<div class="card"><h2 style="margin-top:0">Media Promosi Elena Travel ✈️</h2>
<p class="muted">Gambar promosi digenerate Gemini (stacking key), tanpa harga/fasilitas karangan. Video: prompt siap pakai untuk Google Flow/Veo; generate video otomatis belum aktif karena provider video gratis via API belum terbukti tersedia.</p>
@if($errors->has('media'))<p class="badge belum">{{ $errors->first('media') }}</p>@endif
<p class="row">
<form method="POST" action="{{ route('packages.ai-image',$package) }}">@csrf<button class="btn small">Generate Gambar Promosi</button></form>
<form method="POST" action="{{ route('packages.ai-video-prompt',$package) }}">@csrf<button class="btn ghost small">Buat Prompt Video</button></form>
</p>
@if($package->promo_image_path)<p><img src="{{ asset('storage/'.$package->promo_image_path) }}" alt="Gambar promosi {{ $package->title }}" style="max-width:100%;border-radius:12px"></p>
<p><a class="btn small" href="{{ route('packages.promo-image',$package) }}">Unduh Gambar</a></p>@endif
@if($package->promo_video_prompt)<label>Prompt video (salin ke Google Flow/Veo)</label><textarea rows="7" readonly onclick="this.select()">{{ $package->promo_video_prompt }}</textarea>@endif
</div>
@endsection
