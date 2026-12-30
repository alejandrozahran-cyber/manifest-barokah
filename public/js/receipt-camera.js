/* Kamera bukti struk saja: tidak membuka pemilih file/galeri.
 * Foto tetap opsional dan upload mengikuti validasi server yang sudah ada. */
(() => {
    'use strict';
    const MAX_DIMENSION = 1800;
    const MAX_BYTES = 10 * 1024 * 1024;

    function init(root) {
        if (root.dataset.cameraReady) return;
        root.dataset.cameraReady = '1';
        const input = root.querySelector('input[name="receipt"]');
        const video = root.querySelector('[data-camera-video]');
        const live = root.querySelector('[data-camera-live]');
        const preview = root.querySelector('[data-camera-preview]');
        const open = root.querySelector('[data-camera-open]');
        const shot = root.querySelector('[data-camera-shot]');
        const cancel = root.querySelector('[data-camera-cancel]');
        const remove = root.querySelector('[data-camera-remove]');
        const status = root.querySelector('[data-camera-status]');
        let stream = null;
        let generation = 0;
        let previewUrl = '';
        let encoding = false;

        function message(text) { status.textContent = text; }
        function stopTracks(media) {
            if (media) media.getTracks().forEach(track => track.stop());
        }
        function closeCamera() {
            generation++;
            stopTracks(stream);
            stream = null;
            video.srcObject = null;
            video.pause();
            live.hidden = true;
            open.disabled = false;
            shot.disabled = true;
            encoding = false;
        }
        function clearPhoto() {
            closeCamera();
            input.value = '';
            if (previewUrl) URL.revokeObjectURL(previewUrl);
            previewUrl = '';
            preview.removeAttribute('src');
            preview.hidden = true;
            remove.hidden = true;
            open.textContent = '📷 Ambil Foto Struk';
            message('Foto bukti opsional. Kamu bisa menyimpan tanpa foto.');
        }
        function explainCameraError(error) {
            if (error && (error.name === 'NotAllowedError' || error.name === 'SecurityError')) {
                return 'Izin kamera belum diberikan. Izinkan kamera di pengaturan browser, lalu coba lagi atau simpan tanpa foto.';
            }
            if (error && (error.name === 'NotFoundError' || error.name === 'NotReadableError' || error.name === 'OverconstrainedError')) {
                return 'Kamera tidak tersedia atau sedang dipakai. Coba lagi atau simpan tanpa foto.';
            }
            return 'Kamera tidak bisa dibuka. Coba lewat browser HP terbaru atau simpan tanpa foto.';
        }

        open.addEventListener('click', async () => {
            if (!window.isSecureContext || !navigator.mediaDevices ||
                typeof navigator.mediaDevices.getUserMedia !== 'function' ||
                typeof DataTransfer !== 'function' || typeof File !== 'function') {
                message('Kamera memerlukan browser yang mendukungnya dan koneksi HTTPS. Kamu bisa menyimpan tanpa foto.');
                return;
            }
            closeCamera();
            const request = generation;
            open.disabled = true;
            shot.disabled = true;
            live.hidden = false;
            message('Membuka kamera. Izinkan akses jika diminta.');
            try {
                const media = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } },
                });
                // Permintaan izin bisa selesai setelah tombol batal ditekan.
                if (request !== generation) {
                    stopTracks(media);
                    return;
                }
                stream = media;
                video.srcObject = media;
                await video.play();
                if (request !== generation) return;
                if (!video.videoWidth || !video.videoHeight) {
                    closeCamera();
                    message('Pratinjau belum siap. Buka kamera lagi atau simpan tanpa foto.');
                    return;
                }
                shot.disabled = false;
                message('Arahkan kamera ke struk, lalu tekan Ambil Foto.');
            } catch (error) {
                if (request !== generation) return;
                closeCamera();
                message(explainCameraError(error));
            }
        });

        shot.addEventListener('click', () => {
            if (!stream || encoding || !video.videoWidth || !video.videoHeight) return;
            const request = generation;
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, MAX_DIMENSION / Math.max(video.videoWidth, video.videoHeight));
            canvas.width = Math.max(1, Math.round(video.videoWidth * scale));
            canvas.height = Math.max(1, Math.round(video.videoHeight * scale));
            const ctx = canvas.getContext('2d');
            if (!ctx || typeof canvas.toBlob !== 'function') {
                closeCamera();
                message('Foto tidak bisa disiapkan di browser ini. Coba lewat HP atau simpan tanpa foto.');
                return;
            }
            encoding = true;
            shot.disabled = true;
            message('Menyiapkan foto struk…');
            try {
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                canvas.toBlob(blob => {
                    if (request !== generation) return;
                    closeCamera();
                    if (!blob || !blob.size || blob.type !== 'image/jpeg' || blob.size > MAX_BYTES) {
                        message('Foto belum berhasil disiapkan. Coba ambil ulang atau simpan tanpa foto.');
                        return;
                    }
                    try {
                        const file = new File([blob], 'struk-' + Date.now() + '.jpg', {type: 'image/jpeg'});
                        const transfer = new DataTransfer();
                        transfer.items.add(file);
                        input.files = transfer.files;
                        if (!input.files.length) throw new Error('File kamera tidak terpasang');
                        const nextUrl = URL.createObjectURL(file);
                        if (previewUrl) URL.revokeObjectURL(previewUrl);
                        previewUrl = nextUrl;
                        preview.src = previewUrl;
                        preview.hidden = false;
                        remove.hidden = false;
                        open.textContent = '📷 Foto Ulang';
                        message('Foto siap dilampirkan saat pengeluaran disimpan.');
                    } catch (_) {
                        message('Foto tidak dapat dilampirkan di browser ini. Coba lagi atau simpan tanpa foto.');
                    }
                }, 'image/jpeg', 0.86);
            } catch (_) {
                closeCamera();
                message('Foto belum berhasil diambil. Coba lagi atau simpan tanpa foto.');
            }
        });

        cancel.addEventListener('click', () => {
            closeCamera();
            message(input.files.length
                ? 'Pengambilan dibatalkan. Foto sebelumnya tetap dilampirkan.'
                : 'Kamera dibatalkan. Foto tetap opsional.');
        });
        remove.addEventListener('click', clearPhoto);
        if (input.form) {
            input.form.addEventListener('submit', event => {
                if (encoding) {
                    event.preventDefault();
                    message('Tunggu foto selesai disiapkan sebelum menyimpan.');
                } else {
                    closeCamera();
                }
            });
            input.form.addEventListener('reset', clearPhoto);
        }
        window.addEventListener('pagehide', clearPhoto);
    }
    document.querySelectorAll('[data-receipt-camera]').forEach(init);
})();
