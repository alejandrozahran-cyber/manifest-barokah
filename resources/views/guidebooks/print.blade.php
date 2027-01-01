<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>{{ $guidebook->title }}</title>
@unless($nativePrint ?? false)<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">@endunless
<style>body{margin:0;background:#fff}.no-print{padding:14px;text-align:center;font-family:Poppins,sans-serif}
@media print{.no-print{display:none}}</style></head><body>
@unless($nativePrint ?? false)<div class="no-print"><button onclick="window.print()" style="background:#00AAFF;color:#fff;border:0;border-radius:8px;padding:11px 22px;font-weight:700;cursor:pointer">Cetak / Simpan PDF</button></div>@endunless
@include('guidebooks._sheet')
@unless($nativePrint ?? false)<script>window.addEventListener('load',function(){setTimeout(function(){window.print()},400)});</script>@endunless
@unless ($nativePrint ?? false)
@include('tour-leader._sharelock-global')
@endunless
</body></html>
