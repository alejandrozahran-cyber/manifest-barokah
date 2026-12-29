{{--
    Kalkulator glass gaya iPhone untuk nominal pengeluaran.
    Logika murni KalkulatorMurni (tanpa eval): + − × ÷ %,
    desimal, pembagian nol aman. "Pakai hasil" memasukkan
    hasil (dibulatkan rupiah) ke input target.
    Buka: window.bukaKalkulator('id-input-nominal')
--}}
<style>
.kalkulator-latar{position:fixed;inset:0;z-index:120;background:rgba(6,24,38,.42);
  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
  display:none;align-items:flex-end;justify-content:center;padding:14px}
.kalkulator-latar.terbuka{display:flex}
.kalkulator-kaca{width:min(380px,100%);border-radius:34px;padding:20px;
  background:linear-gradient(160deg,rgba(255,255,255,.82),rgba(255,255,255,.58));
  backdrop-filter:blur(26px) saturate(1.5);-webkit-backdrop-filter:blur(26px) saturate(1.5);
  border:1px solid rgba(255,255,255,.75);
  box-shadow:0 28px 70px rgba(6,40,61,.35),inset 0 1px 0 rgba(255,255,255,.9);
  font-family:Poppins,system-ui,sans-serif}
.kalkulator-layar{text-align:right;padding:8px 6px 14px;min-height:92px}
.kalkulator-ekspresi{font-size:15px;color:#5B7180;min-height:22px;word-break:break-all}
.kalkulator-hasil{font-size:46px;font-weight:700;color:#12242E;line-height:1.12;word-break:break-all}
.kalkulator-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:11px}
.kalkulator-tombol{border:0;cursor:pointer;border-radius:999px;aspect-ratio:1;
  font-family:inherit;font-size:24px;font-weight:600;color:#12242E;
  background:rgba(255,255,255,.72);box-shadow:0 6px 16px rgba(6,40,61,.12),inset 0 1px 0 #fff;
  transition:transform .08s ease,background .12s ease}
.kalkulator-tombol:active{transform:scale(.93)}
.kalkulator-tombol.fungsi{background:rgba(165,205,230,.75);color:#06283D}
.kalkulator-tombol.operator{background:#FFBC11;color:#fff}
.kalkulator-tombol.operator.aktif{background:#fff;color:#FFBC11;box-shadow:inset 0 0 0 2px #FFBC11}
.kalkulator-tombol.lebar{grid-column:span 2;aspect-ratio:auto;border-radius:999px;text-align:left;padding-left:28px}
.kalkulator-pakai{margin-top:14px;width:100%;border:0;cursor:pointer;border-radius:999px;
  padding:16px;font-family:inherit;font-size:16px;font-weight:800;color:#fff;background:#00AAFF;
  box-shadow:0 12px 28px rgba(0,170,255,.38)}
.kalkulator-pakai:active{transform:scale(.98)}
@media (min-width:720px){.kalkulator-latar{align-items:center}}
</style>

<button type="button" onclick="window.bukaKalkulator(document.getElementById('amount') ? 'amount' : null)" aria-label="Buka kalkulator"
    style="position:fixed;right:18px;bottom:96px;z-index:110;border:0;cursor:pointer;border-radius:999px;padding:14px 18px;font-family:Poppins,system-ui,sans-serif;font-size:15px;font-weight:800;color:#06283D;background:linear-gradient(160deg,rgba(255,255,255,.9),rgba(255,255,255,.62));backdrop-filter:blur(20px);-webkit-backdrop-filter:blur(20px);border:1px solid rgba(255,255,255,.8);box-shadow:0 14px 34px rgba(6,40,61,.28)">🧮 Kalkulator</button>
<div class="kalkulator-latar" id="kalkulator-latar" role="dialog" aria-label="Kalkulator" aria-hidden="true">
    <div class="kalkulator-kaca">
        <div class="kalkulator-layar">
            <div class="kalkulator-ekspresi" id="kalkulator-ekspresi"></div>
            <div class="kalkulator-hasil" id="kalkulator-hasil">0</div>
        </div>
        <div class="kalkulator-grid" id="kalkulator-grid"></div>
        <button type="button" class="kalkulator-pakai" id="kalkulator-pakai">Pakai hasil</button>
    </div>
</div>

<script>
(function () {
    'use strict';
    // Logika murni kalkulator — tanpa eval, teruji node.
    function buatKalkulator() {
        var state = { nilai: 0, tersimpan: null, operator: null,
            menunggu: false, desimal: false, error: false, ekspresi: '' };
        function terapkan(a, op, b) {
            if (op === '+') return a + b;
            if (op === '-') return a - b;
            if (op === '*') return a * b;
            if (op === '/') return b === 0 ? null : a / b;
            return b;
        }
        function rapikan(n) {
            if (n === null || !isFinite(n)) return null;
            return Math.round(n * 1e10) / 1e10;
        }
        return {
            tekanAngka: function (digit) {
                if (state.error) this.reset();
                if (state.menunggu) {
                    state.nilai = digit;
                    state.menunggu = false;
                    state.desimal = false;
                } else if (state.desimal) {
                    var teks = String(state.nilai);
                    if (!teks.includes('.')) teks += '.';
                    state.nilai = parseFloat(teks + digit);
                } else {
                    var gabung = String(Math.trunc(state.nilai)) + digit;
                    if (gabung.replace('-', '').length <= 15) {
                        state.nilai = parseFloat(gabung) *
                            (state.nilai < 0 ? -1 : 1);
                    }
                }
                return this.tampil();
            },
            tekanDesimal: function () {
                if (state.error) this.reset();
                if (state.menunggu) {
                    state.nilai = 0;
                    state.menunggu = false;
                }
                state.desimal = true;
                return this.tampil();
            },
            tekanOperator: function (op) {
                if (state.error) return this.tampil();
                if (state.operator !== null && !state.menunggu) {
                    var hasil = rapikan(terapkan(
                        state.tersimpan, state.operator, state.nilai));
                    if (hasil === null) return this.gagal();
                    state.nilai = hasil;
                }
                state.tersimpan = state.nilai;
                state.operator = op;
                state.menunggu = true;
                state.desimal = false;
                state.ekspresi = formatAngka(state.tersimpan) + ' ' +
                    simbol(op);
                return this.tampil();
            },
            tekanSamaDengan: function () {
                if (state.error || state.operator === null) {
                    return this.tampil();
                }
                var hasil = rapikan(terapkan(
                    state.tersimpan, state.operator, state.nilai));
                if (hasil === null) return this.gagal();
                state.ekspresi = formatAngka(state.tersimpan) + ' ' +
                    simbol(state.operator) + ' ' +
                    formatAngka(state.nilai) + ' =';
                state.nilai = hasil;
                state.tersimpan = null;
                state.operator = null;
                state.menunggu = true;
                state.desimal = false;
                return this.tampil();
            },
            tekanPersen: function () {
                if (state.error) return this.tampil();
                state.nilai = rapikan(state.nilai / 100) || 0;
                return this.tampil();
            },
            tekanPlusMinus: function () {
                if (!state.error) state.nilai = -state.nilai;
                return this.tampil();
            },
            hapusSatu: function () {
                if (state.error) { this.reset(); return this.tampil(); }
                var teks = String(state.nilai);
                teks = teks.slice(0, -1);
                state.nilai = teks === '' || teks === '-' || teks === '-0'
                    ? 0 : parseFloat(teks);
                if (!String(state.nilai).includes('.')) state.desimal = false;
                return this.tampil();
            },
            reset: function () {
                state = { nilai: 0, tersimpan: null, operator: null,
                    menunggu: false, desimal: false, error: false,
                    ekspresi: '' };
                return this.tampil();
            },
            gagal: function () {
                state.error = true;
                state.ekspresi = 'Tidak bisa dibagi nol';
                return this.tampil();
            },
            hasilRupiah: function () {
                if (state.error) return 0;
                return Math.max(0, Math.round(state.nilai));
            },
            tampil: function () {
                return {
                    layar: state.error ? 'Error' : formatAngka(state.nilai),
                    ekspresi: state.ekspresi,
                    operator: state.operator,
                    error: state.error,
                };
            },
        };
        function simbol(op) {
            return { '+': '+', '-': '−', '*': '×', '/': '÷' }[op] || op;
        }
        function formatAngka(n) {
            var negatif = n < 0;
            var teks = String(Math.abs(n));
            var bagian = teks.split('.');
            bagian[0] = bagian[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return (negatif ? '−' : '') + bagian.join(',');
        }
    }
    window.KalkulatorMurni = { buat: buatKalkulator };

    var latar = document.getElementById('kalkulator-latar');
    if (!latar) return;
    var kalkulator = buatKalkulator();
    var targetId = null;
    var tombolOperator = {};
    var definisi = [
        ['AC', 'fungsi', function () { return kalkulator.reset(); }],
        ['±', 'fungsi', function () { return kalkulator.tekanPlusMinus(); }],
        ['%', 'fungsi', function () { return kalkulator.tekanPersen(); }],
        ['÷', 'operator', function () { return kalkulator.tekanOperator('/'); }],
        ['7', '', angka(7)], ['8', '', angka(8)], ['9', '', angka(9)],
        ['×', 'operator', function () { return kalkulator.tekanOperator('*'); }],
        ['4', '', angka(4)], ['5', '', angka(5)], ['6', '', angka(6)],
        ['−', 'operator', function () { return kalkulator.tekanOperator('-'); }],
        ['1', '', angka(1)], ['2', '', angka(2)], ['3', '', angka(3)],
        ['+', 'operator', function () { return kalkulator.tekanOperator('+'); }],
        ['0', 'lebar', angka(0)],
        [',', '', function () { return kalkulator.tekanDesimal(); }],
        ['=', 'operator', function () { return kalkulator.tekanSamaDengan(); }],
    ];
    function angka(d) {
        return function () { return kalkulator.tekanAngka(d); };
    }
    function render(tampil) {
        document.getElementById('kalkulator-hasil').textContent = tampil.layar;
        document.getElementById('kalkulator-ekspresi').textContent =
            tampil.ekspresi;
        Object.keys(tombolOperator).forEach(function (op) {
            tombolOperator[op].classList.toggle('aktif',
                tampil.operator === op);
        });
    }
    var grid = document.getElementById('kalkulator-grid');
    definisi.forEach(function (item) {
        var tombol = document.createElement('button');
        tombol.type = 'button';
        tombol.className = 'kalkulator-tombol ' + item[1];
        tombol.textContent = item[0];
        tombol.addEventListener('click', function () { render(item[2]()); });
        if (item[1] === 'operator' && item[0] !== '=') {
            tombolOperator[{ '÷': '/', '×': '*', '−': '-', '+': '+' }[item[0]]] =
                tombol;
        }
        grid.appendChild(tombol);
    });
    window.bukaKalkulator = function (idInput) {
        targetId = idInput || null;
        kalkulator.reset();
        var input = targetId ? document.getElementById(targetId) : null;
        var awal = input
            ? parseInt(String(input.value).replace(/[^0-9]/g, ''), 10)
            : NaN;
        if (isFinite(awal) && awal > 0) {
            String(awal).split('').forEach(function (d) {
                kalkulator.tekanAngka(parseInt(d, 10));
            });
        }
        render(kalkulator.tampil());
        latar.classList.add('terbuka');
        latar.setAttribute('aria-hidden', 'false');
    };
    function tutup() {
        latar.classList.remove('terbuka');
        latar.setAttribute('aria-hidden', 'true');
    }
    latar.addEventListener('click', function (event) {
        if (event.target === latar) tutup();
    });
    document.getElementById('kalkulator-pakai')
        .addEventListener('click', function () {
            var hasil = kalkulator.tekanSamaDengan();
            render(hasil);
            var input = targetId ? document.getElementById(targetId) : null;
            if (input) {
                input.value = kalkulator.hasilRupiah();
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus();
            }
            tutup();
        });
})();
</script>
