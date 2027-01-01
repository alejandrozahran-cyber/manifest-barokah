import 'package:barokah_manifest/import_preview.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Excel server preview keeps exact line and leading zero', () {
    final result = parseParticipantImportPreview({
      'data': {
        'trip_id': 4,
        'valid': 1,
        'invalid': 1,
        'rows': [
          {
            'line': 3,
            'name': 'Peserta Uji',
            'whatsapp': '085900000019',
            'pax': 2,
            'meeting_point': null,
            'lead_source': 'Lainnya',
            'errors': [],
            'amount': 1000000,
          },
          {
            'line': 8,
            'name': 'Bermasalah',
            'errors': ['nomor WhatsApp tidak valid'],
          },
        ],
      },
    }, expectedTripId: 4);
    expect(result?.nomorBaris, [3]);
    expect(result?.rows.single['whatsapp'], '085900000019');
    expect(result?.rows.single.containsKey('amount'), false);
    expect(result?.galatBaris, ['Baris 8: nomor WhatsApp tidak valid']);
  });

  test('malformed response is rejected, not silently considered valid', () {
    expect(parseParticipantImportPreview(null), isNull);
    expect(parseParticipantImportPreview({'data': {}}), isNull);
    expect(
      parseParticipantImportPreview({
        'data': {'trip_id': 3, 'rows': []},
      }, expectedTripId: 4),
      isNull,
    );
    expect(
      parseParticipantImportPreview({
        'data': {'rows': [], 'valid': 1},
      }),
      isNull,
    );
    expect(
      parseParticipantImportPreview({
        'data': {
          'rows': [
            {'line': 7, 'errors': []},
          ],
        },
      }),
      isNull,
    );
    expect(
      parseParticipantImportPreview({
        'data': {
          'rows': [
            {
              'line': 7,
              'errors': ['invalid'],
            },
            {
              'line': 7,
              'errors': ['invalid'],
            },
          ],
        },
      }),
      isNull,
    );
  });
}
