import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/fcm_sos_payload.dart';
import 'package:barokah_manifest/sos_darurat.dart';

void main() {
  test(
    'SOS FCM resolve requires positive bounded integer ID; preserves version',
    () {
      final event = parseFcmSosPayload({
        'type': 'sos_resolved',
        'sos_id': '17',
        'event_version': '2',
      });
      expect(event?.sosId, 17);
      expect(event?.eventVersion, 2);
      expect(event?.isResolved, true);
      for (final bad in [null, 0, -1, 1.5, 'x', 2147483648]) {
        expect(
          parseFcmSosPayload({'type': 'sos_resolved', 'sos_id': bad}),
          isNull,
        );
      }
      expect(
        parseFcmSosPayload({
          'type': 'sos',
          'sos_id': '17',
          'event_version': 'x',
        }),
        isNull,
      );
    },
  );

  test('only valid authoritative snapshots can remove remaining incidents', () {
    expect(parseSosSnapshot(null), isNull);
    expect(parseSosSnapshot({'unexpected': []}), isNull);
    expect(
      parseSosSnapshot({
        'sos': [
          {'id': 7, 'status': 'aktif'},
          'invalid',
        ],
      }),
      isNull,
    );
    expect(
      parseSosSnapshot({
        'sos': [
          {'id': 7, 'status': 'aktif'},
          {'id': 7, 'status': 'aktif'},
        ],
      }),
      isNull,
    );
    expect(
      parseSosSnapshot({
        'sos': [
          {'id': 7, 'status': 'bad'},
        ],
      }),
      isNull,
    );
    expect(
      parseSosSnapshot({
        'sos': [
          {'id': 8, 'status': 'aktif', 'event_version': 0},
        ],
      }),
      isNull,
    );
    final active = parseSosSnapshot({
      'sos': [
        {'id': 7, 'status': 'ditangani', 'event_version': 2},
        {'id': 8, 'status': 'aktif', 'event_version': 1},
      ],
    });
    expect(active?.map((s) => s.id), [8]);
    expect(active?.single.eventVersion, 1);
    expect(parseSosSnapshot({'sos': []}), isEmpty);
  });

  test('fallback and unknown coordinates never claim live location', () {
    final old = SosDarurat.dariJson({
      'id': 1,
      'status': 'aktif',
      'lat': -6.9,
      'lng': 107.5,
      'location_source': 'last_known',
      'location_age_seconds': 345600,
    });
    expect(old.locationStatus, contains('Posisi terakhir'));
    expect(old.locationStatus, contains('4 hari lalu'));
    expect(old.locationStatus, contains('Konfirmasi'));
    final legacy = SosDarurat.dariJson({
      'id': 2,
      'status': 'aktif',
      'lat': -6.9,
      'lng': 107.5,
    });
    expect(legacy.locationStatus, contains('usia tidak diketahui'));
    expect(
      SosDarurat.dariJson({'id': 3, 'status': 'aktif'}).locationStatus,
      contains('Lokasi tidak tersedia'),
    );
  });
}
