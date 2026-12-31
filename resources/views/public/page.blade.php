@extends('layouts.app')
@section('title', $publicPage['title'])
@section('content')
<article class="glass-surface public-document">
    <h1>{{ $publicPage['title'] }}</h1>
    @switch($publicPath)
        @case('/tentang')
            <p>{{ \App\Support\PublicSite::SUMMARY }}</p>
            <p>Manifest, kursi, dan invoice dalam satu tempat. Masuk sebagai admin untuk mengelola peserta Barokah Tour Indonesia.</p>
            @break
        @case('/kontak')
            <p>Barokah Tour Indonesia</p>
            <p>WhatsApp/telepon: <a href="tel:+6285930005544">0859-3000-5544</a><br>
            Email: <a href="mailto:admbarokahtour@gmail.com">admbarokahtour@gmail.com</a></p>
            <p>{{ \App\Support\PublicSite::info()['address'] }}</p>
            @break
        @case('/ketentuan')
            <p>Halaman publik menyediakan informasi tentang Barokah Manifest dan kontak Barokah Tour Indonesia. Akses fungsi admin memerlukan login dan hak akses yang sesuai.</p>
            <p>Gunakan informasi publik sebagai referensi. Untuk memastikan informasi perjalanan atau dokumen transaksi tertentu, hubungi Barokah Tour Indonesia. Halaman ini bukan penawaran harga atau pengganti ketentuan dalam dokumen transaksi.</p>
            <p>Jangan mencoba mengakses akun, data peserta, atau dokumen yang bukan hak akses Anda.</p>
            @break
        @case('/privasi')
            <p>Manifest peserta, pembayaran, dan dokumen admin tidak tersedia melalui halaman informasi publik atau alat informasi publik untuk agen AI. Fungsi admin memerlukan autentikasi dan pembatasan hak akses.</p>
            <p>Aplikasi menggunakan sesi dan cookie untuk fungsi login. Jangan mengirim password atau informasi sensitif melalui alat informasi publik.</p>
            <p>Untuk pertanyaan tentang privasi atau data yang Anda berikan kepada Barokah Tour Indonesia, gunakan halaman Kontak. Halaman ini memberikan informasi umum, bukan pernyataan sertifikasi atau jaminan hukum.</p>
            @break
    @endswitch
</article>
@include('partials.public-site')
@endsection
