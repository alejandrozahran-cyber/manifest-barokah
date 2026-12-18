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
    var el = document.getElementById('report-text');
    var text = el.innerText;
    function done(ok) {
        btn.textContent = ok ? 'Tersalin \u2713' : 'Gagal menyalin \u2014 teks terpilih, tekan Ctrl+C';
        setTimeout(function () { btn.textContent = 'Salin Teks Laporan'; }, 3000);
    }
    function fallback() {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(ta);
        if (!ok && window.getSelection) {
            var range = document.createRange();
            range.selectNodeContents(el);
            var sel = window.getSelection();
            sel.removeAllRanges(); sel.addRange(range);
        }
        done(ok);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
    } else {
        fallback();
    }
}
</script>
@endsection
