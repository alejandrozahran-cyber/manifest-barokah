@extends('layouts.app')
@section('title', 'Laporan '.$trip->name)
@section('content')
<p class="muted" style="margin:0"><a href="{{ route('trips.show', $trip) }}">← Kembali ke manifest</a></p>
<h1>Laporan Trip</h1>
<p class="muted">{{ $trip->name }} • {{ $trip->departure_date->translatedFormat('l, d F Y') }}</p>

<pre class="report" id="report-text">{{ $reportText }}</pre>

<div class="row">
    <button class="btn" type="button" onclick="copyReport(this)">Salin Teks Laporan</button>
    <a class="btn wa" target="_blank" rel="noopener" href="https://wa.me/?text={{ urlencode($reportText) }}">Kirim via WhatsApp</a>
    <a class="btn ghost" href="{{ route('trips.csv', $trip) }}">Export CSV</a>
</div>

<script>
function copyReport(btn) {
    var text = document.getElementById('report-text').innerText;
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () {
            btn.textContent = 'Tersalin ✓';
            setTimeout(function () { btn.textContent = 'Salin Teks Laporan'; }, 2000);
        });
    } else {
        var ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        btn.textContent = 'Tersalin ✓';
        setTimeout(function () { btn.textContent = 'Salin Teks Laporan'; }, 2000);
    }
}
</script>
@endsection
