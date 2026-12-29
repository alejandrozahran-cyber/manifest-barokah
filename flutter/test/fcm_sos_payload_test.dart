import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/fcm_sos_payload.dart';

// Tes murni parsing payload FCM SOS: tanpa Firebase, jaringan,
// atau plugin — hanya Map data message seperti yang dikirim
// server (semua nilai string).

void main() {
  group('parseFcmSosPayload type=sos', () {
    test('payload lengkap server terparse', () {
      final p = parseFcmSosPayload({
        'type': 'sos',
        'sos_id': '42',
        'sender_name': 'Kang Asep',
        'lat': '-6.927700',
        'lng': '107.641100',
        'accuracy': '8.5',
        'created_at': '2026-12-29T04:00:00+07:00',
      });
      expect(p, isNotNull);
      expect(p!.isSos, isTrue);
      expect(p.isResolved, isFalse);
      expect(p.sosId, 42);
      expect(p.senderName, 'Kang Asep');
      expect(p.lat, closeTo(-6.9277, 0.000001));
      expect(p.lng, closeTo(107.6411, 0.000001));
      expect(p.accuracy, 8.5);
      expect(p.createdAt, '2026-12-29T04:00:00+07:00');
      expect(p.judulNotif, contains('Kang Asep'));
      expect(p.isiNotif, contains('akurasi ±9 m'));
      expect(p.isiNotif, contains('tidak bisa dimatikan'));
    });

    test('koordinat kosong/koma desimal ditoleransi', () {
      final kosong = parseFcmSosPayload({
        'type': 'sos',
        'sos_id': '7',
        'sender_name': 'Kang Sahrul',
        'lat': '',
        'lng': '',
        'accuracy': '',
      });
      expect(kosong!.lat, isNull);
      expect(kosong.lng, isNull);
      expect(kosong.accuracy, isNull);

      final koma = parseFcmSosPayload({
        'type': 'sos',
        'sos_id': '7',
        'sender_name': 'Kang Sahrul',
        'lat': '-6,9',
        'lng': '107,6',
      });
      expect(koma!.lat, -6.9);
      expect(koma.lng, 107.6);
    });

    test('nama kosong jadi Tanpa nama, username opsional', () {
      final p = parseFcmSosPayload({
        'type': 'sos',
        'sos_id': '3',
        'sender_username': 'asep',
      });
      expect(p!.senderName, 'Tanpa nama');
      expect(p.milikSendiri('ASEP'), isTrue);
      expect(p.milikSendiri('risman'), isFalse);
      expect(p.milikSendiri(null), isFalse);
    });

    test('tanpa username pengirim tidak dianggap milik sendiri', () {
      final p = parseFcmSosPayload({
        'type': 'sos',
        'sos_id': '3',
        'sender_name': 'Kang Asep',
      });
      expect(p!.milikSendiri('asep'), isFalse);
    });
  });

  group('parseFcmSosPayload type=sos_resolved', () {
    test('resolved terparse untuk mematikan alarm', () {
      final p = parseFcmSosPayload({
        'type': 'sos_resolved',
        'sos_id': '42',
        'sender_name': 'Kang Asep',
      });
      expect(p, isNotNull);
      expect(p!.isResolved, isTrue);
      expect(p.isSos, isFalse);
      expect(p.sosId, 42);
    });
  });

  group('payload tak dikenal diabaikan', () {
    test('type lain/kosong -> null', () {
      expect(parseFcmSosPayload({'type': 'promo', 'sos_id': '1'}),
          isNull);
      expect(parseFcmSosPayload({'sos_id': '1'}), isNull);
      expect(parseFcmSosPayload({}), isNull);
    });

    test('sos_id hilang/nol/bukan angka -> null', () {
      expect(parseFcmSosPayload({'type': 'sos'}), isNull);
      expect(
          parseFcmSosPayload({'type': 'sos', 'sos_id': '0'}), isNull);
      expect(parseFcmSosPayload(
          {'type': 'sos_resolved', 'sos_id': 'abc'}), isNull);
    });
  });
}
