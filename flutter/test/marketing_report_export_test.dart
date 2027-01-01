import 'dart:convert';
import 'dart:typed_data';

import 'package:barokah_manifest/main.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('CSV native preserves server bytes and exact selected report month', () async {
    final csv = Uint8List.fromList(utf8.encode(
        '\uFEFF"Laporan Digital Marketing Barokah Tour Indonesia","Desember 2026"\n'));
    var shared = false;
    await exportCsvMarketing('2026-12',
      unduh: (path) async {
        expect(path, '/api/marketing/report.csv?month=2026-12');
        return csv;
      },
      bagikan: (bytes, filename, mime) async {
        shared = true;
        expect(bytes, csv);
        expect(filename, 'laporan-marketing-2026-12.csv');
        expect(mime, 'text/csv');
      });
    expect(shared, isTrue);
  });
  test('CSV rejects invalid month before request and HTML before sharing', () async {
    var downloads = 0;
    Future<Uint8List> download(String path) async {
      downloads++;
      return Uint8List.fromList(utf8.encode('<html>Login</html>'));
    }
    Future<void> share(Uint8List bytes, String filename, String mime) async {
      fail('Invalid data must not be shared');
    }
    await expectLater(exportCsvMarketing('../x', unduh: download, bagikan: share),
      throwsA(isA<ApiException>()));
    expect(downloads, 0);
    await expectLater(exportCsvMarketing('2026-12', unduh: download, bagikan: share),
      throwsA(isA<ApiException>()));
    expect(downloads, 1);
  });
}
