<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8">
@if($nativePrint ?? false)<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">@endif
<title>Penawaran {{ $package->title }}</title>
<style>body{font-family:Poppins,Arial,sans-serif;color:#12303F;max-width:820px;margin:32px auto;padding:0 24px;line-height:1.6}
h1{color:#0B2B40}h2{color:#0077CC;border-bottom:3px solid #FFBC11;padding-bottom:4px}
.head{background:linear-gradient(135deg,#0077CC,#005E94);color:#fff;padding:24px;border-radius:16px}
.price{font-size:28px;font-weight:800;color:#0077CC}table{width:100%;border-collapse:collapse}
td,th{border:1px solid #d7e5ee;padding:8px;text-align:left}.no-print{margin-bottom:16px}
@media print{.no-print{display:none}}</style></head><body>
@unless($nativePrint ?? false)<div class="no-print"><button onclick="window.print()" style="background:#0077CC;color:#fff;border:0;border-radius:8px;padding:11px 22px;min-height:44px;font-weight:700;cursor:pointer">Cetak / Simpan PDF</button></div>@endunless
<div class="head"><div style="font-size:13px;letter-spacing:.15em">BAROKAH TOUR INDONESIA</div>
<h1 style="color:#fff;margin:6px 0">Penawaran Paket {{ $package->title }}</h1>
<div>{{ $package->duration_text }} • {{ $package->destination }} • berangkat {{ $package->departure_city }}
@if($package->customer_name)• untuk {{ $package->customer_name }}@endif</div></div>
<p>Assalamualaikum wr. wb. Dengan hormat, kami sampaikan penawaran paket wisata berikut. Harga dan fasilitas fleksibel menyesuaikan kebutuhan Bapak/Ibu.</p>
@if($package->promo_image_path)
    @if($nativePrint ?? false)
        @if($nativePromoUri ?? null)
            <p><img src="{{ $nativePromoUri }}" alt="Gambar promosi {{ $package->title }}" style="max-width:100%;max-height:460px;object-fit:contain;border-radius:12px"></p>
        @else
            <p><em>Gambar promosi tidak tersedia saat dokumen dibuat.</em></p>
        @endif
    @else
        <p><img src="{{ route('packages.promo-image', $package) }}" alt="Gambar promosi {{ $package->title }}" style="max-width:100%;border-radius:12px"></p>
    @endif
@endif
<h2>Itinerary</h2><p style="white-space:pre-line">{{ \App\Support\AiPackageAssistant::stripPriceClaims((string) $package->itinerary) }}</p>
<p><em>Agenda sewaktu-waktu dapat berubah menyesuaikan kondisi di lapangan.</em></p>
<h2>Harga Paket</h2>
<p class="price">{{ \App\Support\Rupiah::format($calc['price_per_pax']) }} / pax</p>
<p>Minimal {{ $package->participants }} pax • DP {{ \App\Support\Rupiah::format($calc['dp_per_pax']) }}/pax •
Harga anak {{ \App\Support\Rupiah::format($calc['child_price']) }} •
Single supplement {{ \App\Support\Rupiah::format($calc['single_supplement']) }}</p>
<h2>Include</h2><p style="white-space:pre-line">{{ \App\Support\AiPackageAssistant::stripPriceClaims((string) $package->includes) }}</p>
<h2>Exclude</h2><p style="white-space:pre-line">{{ \App\Support\AiPackageAssistant::stripPriceClaims((string) $package->excludes) }}</p>
<p>Harga terhitung dari wilayah {{ $package->departure_city ?: 'titik berangkat' }}, belum termasuk pajak, dan dapat berubah sesuai jumlah peserta, lokasi wisata, hotel, dan musim. Pembayaran hanya melalui rekening perusahaan PT Bina Barokah Sejahtera.</p>
<p>Hormat kami,<br><strong>Barokah Tour Indonesia</strong><br>WA 0859-3000-5544 • @barokahtour_indonesia</p>
@unless($nativePrint ?? false)<script>window.addEventListener('load',function(){setTimeout(function(){window.print()},400)});</script>@endunless
@unless ($nativePrint ?? false)
@include('tour-leader._sharelock-global')
@endunless
</body></html>
