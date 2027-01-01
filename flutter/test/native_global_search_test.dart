import 'dart:async';
import 'package:barokah_manifest/main.dart';
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Map<String, dynamic> response(String q, String title, String kind) => {
  'q': q,
  'groups': [
    {'label': 'Trip', 'items': [
      {'kind': kind, 'id': 123, 'title': title, 'subtitle': 'Uji'},
    ]},
  ],
};

void main() {
  test('native search only accepts known kind for current role and exact query', () {
    final r = response('uji', 'Trip Uji', 'trip');
    expect(parseHasilCariServer(r, 'operasional', 'uji').single.id, 123);
    expect(parseHasilCariServer(r, 'owner', 'uji').single.kind, 'trip');
    expect(parseHasilCariServer(r, 'marketing', 'uji'), isEmpty);
    expect(parseHasilCariServer(r, 'tour_leader', 'uji'), isEmpty);
    expect(() => parseHasilCariServer(r, 'owner', 'beda'), throwsA(isA<ApiException>()));
  });
  testWidgets('debounced search drops a late response and never requests 1 character', (tester) async {
    final saved = peranPengguna;
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = saved);
    final first = Completer<dynamic>();
    final second = Completer<dynamic>();
    final paths = <String>[];
    await tester.pumpWidget(MaterialApp(home: PencarianGlobalPage(
      cariServer: (path) {
        paths.add(path);
        return paths.length == 1 ? first.future : second.future;
      },
    )));
    final field = find.byType(CupertinoSearchTextField);
    await tester.enterText(field, 'a');
    await tester.pump(const Duration(milliseconds: 400));
    expect(paths, isEmpty);
    await tester.enterText(field, 'awal');
    await tester.pump(const Duration(milliseconds: 350));
    expect(paths, ['/api/search?q=awal']);
    await tester.enterText(field, 'akhir');
    await tester.pump(const Duration(milliseconds: 350));
    expect(paths, ['/api/search?q=awal', '/api/search?q=akhir']);
    second.complete(response('akhir', 'Hasil terbaru uji', 'trip'));
    await tester.pump();
    expect(find.text('Hasil terbaru uji'), findsOneWidget);
    first.complete(response('awal', 'Hasil basi uji', 'trip'));
    await tester.pump();
    expect(find.text('Hasil basi uji'), findsNothing);
    expect(find.text('Hasil terbaru uji'), findsOneWidget);
  });
}
