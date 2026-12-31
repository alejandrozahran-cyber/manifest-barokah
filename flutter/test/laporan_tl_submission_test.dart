import 'dart:typed_data';

import 'package:barokah_manifest/laporan_tl_page.dart';
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('nominal canonical Rupiah only, no arbitrary character stripping', () {
    for (final value in ['50000', '050000', 'Rp 50.000', 'Rp.50.000,00']) {
      expect(parseNominalTl(value), 50000, reason: value);
    }
    expect(parseNominalTl('1.000.000.000'), 1000000000);
    for (final value in [
      'Rp -50.000', '+50000', '50,000', '50.00', '1.2.3',
      'abc50000', '50 000', '5e4', '50.000,01', '0',
      '1000000001', '99999999999999999999999',
    ]) {
      expect(parseNominalTl(value), isNull, reason: value);
    }
  });

  testWidgets('restart reconciles exact expense key, equal expense remains valid',
      (tester) async {
    final journal = JurnalKirimTl.memori();
    await journal.simpan('expense.7', 'tl-earlier');
    var status = 'pending';
    final checks = <Uri>[];
    final posts = <Map<String, dynamic>>[];
    final report = <String, dynamic>{
      'id': 7,
      'trip_name': 'AUDIT-TEST',
      'report_date': '2026-12-30',
      'total': 1000,
      'can_edit': true,
      'expenses_count': 1,
      'expenses': [
        {'id': 11, 'description': 'Parkir', 'amount': 1000,
          'expense_date': '2026-12-30'}
      ],
    };
    await tester.pumpWidget(MaterialApp(
      home: LaporanTlPage(
        jurnal: journal,
        get: (path) async {
          if (path.contains('submission-status')) {
            checks.add(Uri.parse(path));
            return {'data': {'status': status, 'resource_id': 11}};
          }
          return path.endsWith('/7') ? {'data': report}
              : {'data': [report], 'can_create': true};
        },
        post: (path, body) async {
          posts.add(Map<String, dynamic>.from(body));
          return {};
        },
        put: (path, body) async => {},
        delete: (path) async => {},
        upload: (path, {required fields, required fileField,
            required fileBytes, required filename}) async => {},
        unduhFoto: (path) async => Uint8List(0),
      ),
    ));
    await tester.pumpAndSettle();
    await tester.tap(find.text('AUDIT-TEST'));
    await tester.pumpAndSettle();
    final add = find.text('＋ Tambah Pengeluaran');
    await tester.tap(add);
    await tester.pumpAndSettle();
    expect(find.text('Periksa kiriman sebelumnya'), findsOneWidget);
    expect(find.text('Saya sudah periksa, mulai baru'), findsNothing);
    expect(posts, isEmpty);
    expect(await journal.baca('expense.7'), 'tl-earlier');
    await tester.tap(find.text('Kembali dan periksa'));
    await tester.pumpAndSettle();

    status = 'completed';
    await tester.tap(add);
    await tester.pumpAndSettle();
    expect(await journal.baca('expense.7'), isNull);
    expect(checks.map((uri) => uri.queryParameters), everyElement({
      'key': 'tl-earlier', 'operation': 'expense', 'report_id': '7',
    }));
    expect(posts, isEmpty);

    await tester.tap(add);
    await tester.pumpAndSettle();
    final amount = find.byWidgetPredicate((w) =>
        w is CupertinoTextField && w.placeholder == 'cth. 50000');
    final description = find.byWidgetPredicate((w) =>
        w is CupertinoTextField && w.placeholder == 'cth. parkir bus / tol / BBM');
    await tester.enterText(amount, '1000');
    await tester.enterText(description, 'Parkir');
    await tester.ensureVisible(add.last);
    await tester.tap(add.last);
    await tester.pumpAndSettle();
    expect(posts, hasLength(1));
    expect(posts.single['amount'], 1000);
    expect(posts.single['idempotency_key'], isNot('tl-earlier'));
    expect(await journal.baca('expense.7'), isNull);
  });
}
