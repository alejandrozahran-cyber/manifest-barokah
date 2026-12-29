import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/kalkulator_glass.dart';
import 'package:barokah_manifest/fcm_sos_payload.dart';

// Tes logika murni kalkulator glass + payload FCM
// sharelock_started (notifikasi biasa, bukan alarm SOS).

KalkulatorMurni hitung(List<Object> tombol) {
  final k = KalkulatorMurni();
  for (final t in tombol) {
    if (t is int) {
      k.tekanAngka(t);
    } else if (t == '.') {
      k.tekanDesimal();
    } else if (t == '=') {
      k.tekanSamaDengan();
    } else if (t == '%') {
      k.tekanPersen();
    } else if (t == '±') {
      k.tekanPlusMinus();
    } else {
      k.tekanOperator(t as String);
    }
  }
  return k;
}

void main() {
  group('KalkulatorMurni', () {
    test('tambah parkir + tol', () {
      final k = hitung([5, 0, 0, 0, 0, '+', 7, 5, 0, 0, 0, '=']);
      expect(k.layar, '125.000');
      expect(k.hasilRupiah, 125000);
    });

    test('kurang, kali, bagi berantai', () {
      expect(hitung([1, 0, '-', 4, '=']).hasilRupiah, 6);
      expect(hitung([2, 5, '*', 4, '=']).hasilRupiah, 100);
      expect(hitung([1, 0, 0, '/', 4, '=']).hasilRupiah, 25);
      // Operator berantai tanpa '=': 10 + 5 × 2 = 30.
      expect(hitung([1, 0, '+', 5, '*', 2, '=']).hasilRupiah, 30);
    });

    test('desimal dan persen', () {
      final k = hitung([1, '.', 5, '*', 2, '=']);
      expect(k.layar, '3');
      expect(k.hasilRupiah, 3);
      expect(hitung([5, 0, '%']).layar, '0,5');
      expect(hitung([2, 0, 0, '+', 1, 0, '%', '=']).hasilRupiah, 200);
    });

    test('pembagian nol aman, tidak crash', () {
      final k = hitung([5, '/', 0, '=']);
      expect(k.error, isTrue);
      expect(k.layar, 'Error');
      expect(k.hasilRupiah, 0);
      // Sesudah error angka baru memulai lagi.
      k.tekanAngka(7);
      expect(k.layar, '7');
    });

    test('plus minus dan hasil rupiah tidak negatif', () {
      final k = hitung([5, '±']);
      expect(k.layar, '−5');
      expect(k.hasilRupiah, 0);
    });

    test('format ribuan Indonesia', () {
      expect(hitung([1, 2, 3, 4, 5, 6, 7]).layar, '1.234.567');
    });
  });

  group('FCM sharelock_started', () {
    test('terparse sebagai notifikasi biasa, bukan SOS', () {
      final p = parseFcmSosPayload({
        'type': 'sharelock_started',
        'user_id': '9',
        'sender_name': 'Risman',
        'trip': 'Pangalengan',
        'remaining_label': 'sisa 7 jam 59 menit',
        'lat': '-7.1',
        'lng': '107.6',
      });
      expect(p, isNotNull);
      expect(p!.isSharelockStarted, isTrue);
      expect(p.isSos, isFalse);
      expect(p.judulNotif, contains('berbagi lokasi langsung'));
      expect(p.isiNotif, contains('Pangalengan'));
      expect(p.isiNotif, isNot(contains('tidak bisa dimatikan')));
    });
  });
}
