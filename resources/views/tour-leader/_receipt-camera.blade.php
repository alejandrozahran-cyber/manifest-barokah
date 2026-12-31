<div data-receipt-camera>
    <style>
        [data-receipt-camera] [hidden]{display:none!important}
        [data-receipt-camera] video,[data-receipt-camera] img{display:block;max-width:100%;width:100%;max-height:320px;object-fit:contain;background:#12242e;border-radius:12px;margin:8px 0}
    </style>
    <p style="font-weight:700;margin:12px 0 6px">Foto struk (opsional)</p>
    {{-- File dikirim lewat form biasa, tetapi hanya diisi oleh hasil kamera.
        Input disembunyikan supaya browser tidak menampilkan pemilih galeri. --}}
    <input name="receipt" id="receipt" type="file" accept="image/jpeg,image/png,image/webp"
           capture="environment" hidden tabindex="-1">
    <div class="row" style="gap:8px;flex-wrap:wrap">
        <button class="btn ghost" type="button" data-camera-open>📷 Ambil Foto Struk</button>
        <button class="btn ghost" type="button" data-camera-remove hidden>Hapus foto</button>
    </div>
    <div data-camera-live hidden>
        <video data-camera-video autoplay muted playsinline aria-label="Pratinjau kamera struk"></video>
        <div class="row" style="gap:8px;flex-wrap:wrap">
            <button class="btn" type="button" data-camera-shot disabled>Ambil Foto</button>
            <button class="btn ghost" type="button" data-camera-cancel>Batalkan kamera</button>
        </div>
    </div>
    <img data-camera-preview alt="Foto struk yang baru diambil" hidden>
    <p class="muted" data-camera-status role="status" aria-live="polite">Gunakan kamera untuk mengambil foto struk. Kamu bisa tetap mencatat pengeluaran tanpa foto.</p>
    <noscript><p class="muted">Aktifkan JavaScript untuk membuka kamera. Foto tetap opsional.</p></noscript>
</div>
<script src="{{ asset('js/receipt-camera.js') }}" defer></script>
