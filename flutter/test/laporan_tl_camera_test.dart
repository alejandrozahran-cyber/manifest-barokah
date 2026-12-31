import 'dart:convert';
import 'dart:typed_data';

import 'package:barokah_manifest/laporan_tl_page.dart';
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image_picker/image_picker.dart';

void main() {
  testWidgets('struk membuka kamera saja, batal dan hapus tetap opsional',
      (tester) async {
    final png = base64Decode(
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+r9ZkAAAAASUVORK5CYII=',
    );
    final sumber = <ImageSource>[];
    final jalurUnduh = <String>[];
    final kirimanPengeluaran = <Map<String, dynamic>>[];
    final laporan = <String, dynamic>{
      'id': 7,
      'trip_name': 'AUDIT-TEST',
      'report_date': '2026-12-30',
      'total': 1000,
      'can_edit': true,
      'expenses_count': 1,
      'expenses': [
        {
          'id': 11,
          'description': 'Parkir',
          'amount': 1000,
          'expense_date': '2026-12-30',
          // Server-provided URL intentionally not trusted as request target.
          'receipt_url': 'https://example.invalid/should-not-request',
        }
      ],
    };

    await tester.pumpWidget(MaterialApp(
      home: LaporanTlPage(
        get: (path) async => path.endsWith('/7')
            ? {'data': laporan}
            : {
                'data': [laporan],
                'can_create': true,
              },
        post: (path, body) async {
          kirimanPengeluaran.add(Map<String, dynamic>.from(body));
          if (kirimanPengeluaran.length == 1) {
            throw StateError('koneksi putus setelah server menerima');
          }
          return <String, dynamic>{};
        },
        put: (path, body) async => <String, dynamic>{},
        delete: (path) async => <String, dynamic>{},
        upload: (path,
                {required fields,
                required fileField,
                required fileBytes,
                required filename}) async =>
            <String, dynamic>{},
        unduhFoto: (path) async {
          jalurUnduh.add(path);
          return Uint8List.fromList(png);
        },
        ambilFoto: (source) async {
          sumber.add(source);
          if (sumber.length == 1) return null; // pengguna batal
          if (sumber.length == 2) {
            return XFile.fromData(Uint8List.fromList(png), name: 'struk.png');
          }
          throw StateError('kamera ditolak');
        },
      ),
    ));
    await tester.pumpAndSettle();
    await tester.tap(find.text('AUDIT-TEST'));
    await tester.pumpAndSettle();
    expect(jalurUnduh, ['/api/expenses/11/receipt']);

    await tester.tap(find.text('＋ Tambah Pengeluaran'));
    await tester.pumpAndSettle();
    final kamera = find.text('📷 Ambil Foto Struk');
    await tester.ensureVisible(kamera);
    expect(find.textContaining('Galeri'), findsNothing);
    await tester.tap(kamera);
    await tester.pumpAndSettle();
    expect(sumber, [ImageSource.camera]);
    expect(kamera, findsOneWidget);

    await tester.tap(kamera);
    await tester.pumpAndSettle();
    expect(sumber, [ImageSource.camera, ImageSource.camera]);
    final ulang = find.text('📷 Foto Ulang');
    expect(ulang, findsOneWidget);
    await tester.ensureVisible(ulang);
    await tester.tap(ulang);
    await tester.pumpAndSettle();
    expect(sumber.last, ImageSource.camera);
    expect(find.textContaining('Kamera tidak bisa dibuka'), findsOneWidget);
    // Foto sebelumnya tetap ada setelah kamera gagal.
    final hapus = find.text('Hapus foto');
    await tester.ensureVisible(hapus);
    await tester.tap(hapus);
    await tester.pumpAndSettle();
    expect(find.textContaining('Bisa simpan tanpa foto'), findsOneWidget);
    expect(find.text('📷 Ambil Foto Struk'), findsOneWidget);
    // Rebuild form tidak memicu ulang unduhan foto privat di halaman detail.
    expect(jalurUnduh, ['/api/expenses/11/receipt']);

    final nominal = find.byWidgetPredicate((w) =>
        w is CupertinoTextField && w.placeholder == 'cth. 50000');
    final keterangan = find.byWidgetPredicate((w) =>
        w is CupertinoTextField &&
        w.placeholder == 'cth. parkir bus / tol / BBM');
    await tester.ensureVisible(nominal);
    await tester.enterText(nominal, '10000');
    await tester.ensureVisible(keterangan);
    await tester.enterText(keterangan, 'AUDIT-TEST parkir');
    final simpan = find.text('＋ Tambah Pengeluaran').last;
    await tester.ensureVisible(simpan);
    await tester.tap(simpan);
    await tester.pumpAndSettle();
    expect(find.textContaining('Gagal menyimpan pengeluaran'), findsOneWidget);
    await tester.ensureVisible(simpan);
    await tester.tap(simpan);
    await tester.pumpAndSettle();
    expect(kirimanPengeluaran, hasLength(2));
    final pertama = kirimanPengeluaran.first['idempotency_key'];
    expect(pertama, isA<String>());
    expect((pertama as String).isNotEmpty, isTrue);
    expect(kirimanPengeluaran.last, kirimanPengeluaran.first);
  });
}
