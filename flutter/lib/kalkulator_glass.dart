import 'dart:ui';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';

// Kalkulator glass gaya iPhone untuk nominal pengeluaran:
// tombol bulat, blur kaca, angka besar, + − × ÷ % ± AC.
// Logika murni KalkulatorMurni (tanpa eval) — desimal dan
// pembagian nol aman. "Pakai hasil" mengembalikan rupiah
// bulat ke kolom nominal.

class KalkulatorMurni {
  double _nilai = 0;
  double? _tersimpan;
  String? _operator;
  bool _menunggu = false;
  bool _desimal = false;
  int _tempatDesimal = 0;
  bool _error = false;
  String _ekspresi = '';

  String get layar => _error ? 'Error' : _format(_nilai);
  String get ekspresi => _ekspresi;
  String? get operatorAktif => _operator;
  bool get error => _error;

  /// Hasil akhir rupiah bulat (tidak negatif); 0 saat error.
  int get hasilRupiah =>
      _error ? 0 : (_nilai < 0 ? 0 : _nilai.round());

  void reset() {
    _nilai = 0;
    _tersimpan = null;
    _operator = null;
    _menunggu = false;
    _desimal = false;
    _tempatDesimal = 0;
    _error = false;
    _ekspresi = '';
  }

  void tekanAngka(int digit) {
    if (_error) reset();
    if (_menunggu) {
      _nilai = digit.toDouble();
      _menunggu = false;
      _desimal = false;
      _tempatDesimal = 0;
    } else if (_desimal) {
      _tempatDesimal++;
      var pembagi = 1.0;
      for (var i = 0; i < _tempatDesimal; i++) {
        pembagi *= 10;
      }
      _nilai = _rapikan(_nilai + digit / pembagi);
    } else {
      final gabung = '${_nilai.truncate().abs()}$digit';
      if (gabung.length <= 15) {
        _nilai = (double.tryParse(gabung) ?? _nilai) *
            (_nilai < 0 ? -1 : 1);
      }
    }
  }

  void tekanDesimal() {
    if (_error) reset();
    if (_menunggu) {
      _nilai = 0;
      _menunggu = false;
    }
    _desimal = true;
  }

  void tekanOperator(String op) {
    if (_error) return;
    if (_operator != null && !_menunggu) {
      final hasil = _terapkan(_tersimpan!, _operator!, _nilai);
      if (hasil == null) {
        _gagal();
        return;
      }
      _nilai = hasil;
    }
    _tersimpan = _nilai;
    _operator = op;
    _menunggu = true;
    _desimal = false;
    _tempatDesimal = 0;
    _ekspresi = '${_format(_tersimpan!)} ${_simbol(op)}';
  }

  void tekanSamaDengan() {
    if (_error || _operator == null) return;
    final hasil = _terapkan(_tersimpan!, _operator!, _nilai);
    if (hasil == null) {
      _gagal();
      return;
    }
    _ekspresi =
        '${_format(_tersimpan!)} ${_simbol(_operator!)} ${_format(_nilai)} =';
    _nilai = hasil;
    _tersimpan = null;
    _operator = null;
    _menunggu = true;
    _desimal = false;
    _tempatDesimal = 0;
  }

  void tekanPersen() {
    if (_error) return;
    _nilai = _rapikan(_nilai / 100);
  }

  void tekanPlusMinus() {
    if (!_error) _nilai = -_nilai;
  }

  void _gagal() {
    _error = true;
    _ekspresi = 'Tidak bisa dibagi nol';
  }

  double? _terapkan(double a, String op, double b) {
    final hasil = switch (op) {
      '+' => a + b,
      '-' => a - b,
      '*' => a * b,
      '/' => b == 0 ? null : a / b,
      _ => b,
    };
    if (hasil == null || !hasil.isFinite) return null;
    return _rapikan(hasil);
  }

  double _rapikan(double n) => (n * 1e10).round() / 1e10;

  String _simbol(String op) =>
      const {'+': '+', '-': '−', '*': '×', '/': '÷'}[op] ?? op;

  String _format(double n) {
    final negatif = n < 0;
    final bagian = n.abs().toString().split('.');
    final utuh = bagian[0].replaceAllMapped(
      RegExp(r'\B(?=(\d{3})+(?!\d))'),
      (m) => '.',
    );
    final pecahan =
        bagian.length > 1 && bagian[1] != '0' ? ',${bagian[1]}' : '';
    return '${negatif ? '−' : ''}$utuh$pecahan';
  }
}

/// Lembar kalkulator glass. Mengembalikan hasil rupiah
/// bulat bila "Pakai hasil" ditekan, null bila ditutup.
Future<int?> bukaKalkulatorGlass(BuildContext context,
    {int? nilaiAwal}) {
  return showModalBottomSheet<int>(
    context: context,
    isScrollControlled: true,
    backgroundColor: Colors.transparent,
    builder: (_) => _KalkulatorGlassSheet(nilaiAwal: nilaiAwal),
  );
}

class _KalkulatorGlassSheet extends StatefulWidget {
  final int? nilaiAwal;
  const _KalkulatorGlassSheet({this.nilaiAwal});

  @override
  State<_KalkulatorGlassSheet> createState() =>
      _KalkulatorGlassSheetState();
}

class _KalkulatorGlassSheetState extends State<_KalkulatorGlassSheet> {
  final _kalkulator = KalkulatorMurni();

  @override
  void initState() {
    super.initState();
    final awal = widget.nilaiAwal;
    if (awal != null && awal > 0) {
      for (final d in awal.toString().split('')) {
        _kalkulator.tekanAngka(int.parse(d));
      }
    }
  }

  void _tekan(void Function() aksi) => setState(aksi);

  Widget _tombol(
    String label,
    VoidCallback onTap, {
    Color? latar,
    Color warnaTeks = const Color(0xFF12242E),
    bool lebar = false,
    bool aktif = false,
  }) {
    return GestureDetector(
      onTap: onTap,
      child: Container(
        height: 68,
        alignment: lebar ? Alignment.centerLeft : Alignment.center,
        padding: lebar ? const EdgeInsets.only(left: 28) : null,
        decoration: BoxDecoration(
          color: aktif ? Colors.white : (latar ?? Colors.white70),
          borderRadius: BorderRadius.circular(999),
          border: aktif
              ? Border.all(color: const Color(0xFFFFBC11), width: 2)
              : Border.all(color: Colors.white),
          boxShadow: const [
            BoxShadow(
                color: Color(0x1F06283D),
                blurRadius: 14,
                offset: Offset(0, 6)),
          ],
        ),
        child: Text(label,
            style: TextStyle(
                fontSize: 25,
                fontWeight: FontWeight.w600,
                color: aktif ? const Color(0xFFFFBC11) : warnaTeks)),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    const fungsi = Color(0xBFA5CDE6);
    const operator = Color(0xFFFFBC11);
    Widget op(String label, String kode) => _tombol(
          label,
          () => _tekan(() => _kalkulator.tekanOperator(kode)),
          latar: operator,
          warnaTeks: Colors.white,
          aktif: _kalkulator.operatorAktif == kode,
        );
    Widget angka(int d) =>
        _tombol('$d', () => _tekan(() => _kalkulator.tekanAngka(d)));
    return Padding(
      padding: const EdgeInsets.all(12),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(34),
        child: BackdropFilter(
          filter: ImageFilter.blur(sigmaX: 26, sigmaY: 26),
          child: Container(
            padding: const EdgeInsets.fromLTRB(20, 18, 20, 22),
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topLeft,
                end: Alignment.bottomRight,
                colors: [
                  Colors.white.withValues(alpha: 0.82),
                  Colors.white.withValues(alpha: 0.55),
                ],
              ),
              borderRadius: BorderRadius.circular(34),
              border: Border.all(color: Colors.white),
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                SizedBox(
                  height: 92,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.end,
                    mainAxisAlignment: MainAxisAlignment.end,
                    children: [
                      Text(_kalkulator.ekspresi,
                          style: const TextStyle(
                              fontSize: 15, color: Color(0xFF5B7180))),
                      FittedBox(
                        fit: BoxFit.scaleDown,
                        alignment: Alignment.centerRight,
                        child: Text(_kalkulator.layar,
                            style: const TextStyle(
                                fontSize: 48,
                                fontWeight: FontWeight.w700,
                                color: Color(0xFF12242E))),
                      ),
                    ],
                  ),
                ),
                const SizedBox(height: 12),
                GridView.count(
                  crossAxisCount: 4,
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  mainAxisSpacing: 11,
                  crossAxisSpacing: 11,
                  childAspectRatio: 1.05,
                  children: [
                    _tombol('AC', () => _tekan(_kalkulator.reset),
                        latar: fungsi),
                    _tombol('±', () => _tekan(_kalkulator.tekanPlusMinus),
                        latar: fungsi),
                    _tombol('%', () => _tekan(_kalkulator.tekanPersen),
                        latar: fungsi),
                    op('÷', '/'),
                    angka(7), angka(8), angka(9), op('×', '*'),
                    angka(4), angka(5), angka(6), op('−', '-'),
                    angka(1), angka(2), angka(3), op('+', '+'),
                  ],
                ),
                const SizedBox(height: 11),
                Row(children: [
                  Expanded(
                    flex: 2,
                    child: _tombol(
                        '0', () => _tekan(() => _kalkulator.tekanAngka(0)),
                        lebar: true),
                  ),
                  const SizedBox(width: 11),
                  Expanded(
                    child: _tombol(
                        ',', () => _tekan(_kalkulator.tekanDesimal)),
                  ),
                  const SizedBox(width: 11),
                  Expanded(
                    child: _tombol(
                      '=',
                      () => _tekan(_kalkulator.tekanSamaDengan),
                      latar: operator,
                      warnaTeks: Colors.white,
                    ),
                  ),
                ]),
                const SizedBox(height: 15),
                SizedBox(
                  height: 56,
                  child: CupertinoButton(
                    color: const Color(0xFF00AAFF),
                    borderRadius: BorderRadius.circular(999),
                    onPressed: () {
                      _kalkulator.tekanSamaDengan();
                      Navigator.pop(context, _kalkulator.hasilRupiah);
                    },
                    child: const Text('Pakai hasil',
                        style: TextStyle(
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                            color: Colors.white)),
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
