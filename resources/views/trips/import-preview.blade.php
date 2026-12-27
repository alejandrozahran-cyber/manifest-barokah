@extends('layouts.app')
@section('title','Pratinjau Impor Peserta')
@section('content')
<p class="muted"><a href="{{ route('trips.show',$trip) }}">← Kembali ke manifest</a></p>
<h1>Pratinjau Impor Peserta</h1>
<p class="muted">{{ $trip->name }} — baris bermasalah tidak akan diimpor.</p>
@if($importErrors)<div class="errors" role="alert">@foreach($importErrors as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<div class="card">
@forelse($rows as $r)
<div class="participant"><strong>Baris {{ $r['line'] }}: {{ $r['name'] ?: '(tanpa nama)' }}</strong>
<span class="badge {{ $r['errors'] ? 'belum':'lunas' }}">{{ $r['errors'] ? 'Bermasalah':'Siap impor' }}</span>
<div class="muted">{{ $r['whatsapp'] }} • {{ $r['pax'] }} orang • {{ $r['meeting_point'] ?? '-' }} • {{ $r['lead_source'] }}</div>
@if($r['errors'])<div class="muted" style="color:var(--bad)">{{ implode(', ',$r['errors']) }}</div>@endif</div>
@empty<p class="muted">Tidak ada baris terbaca.</p>@endforelse
</div>
@if(collect($rows)->where('errors',[])->isNotEmpty() || collect($rows)->filter(fn($r)=>empty($r['errors']))->isNotEmpty())
<form method="POST" action="{{ route('participants.import.store',$trip) }}"
      data-confirm="Impor {{ collect($rows)->filter(fn($r)=>empty($r['errors']))->count() }} peserta valid ke trip {{ $trip->name }}? Baris bermasalah tidak diimpor.">@csrf<input type="hidden" name="_idem" value="{{ \Illuminate\Support\Str::random(32) }}"><input type="hidden" name="preview_token" value="{{ $previewToken ?? '' }}">
<button class="btn yellow" type="submit">Impor {{ collect($rows)->filter(fn($r)=>empty($r['errors']))->count() }} Peserta Valid</button></form>
@endif
@endsection
