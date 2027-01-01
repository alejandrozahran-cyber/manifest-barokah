import 'package:barokah_manifest/main.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Trip Saya requests assigned list only', (tester) async {
    final role = peranPengguna;
    peranPengguna = 'tour_leader';
    addTearDown(() => peranPengguna = role);
    final paths = <String>[];
    await tester.pumpWidget(MaterialApp(home: TripSayaPage(get:(path) async {
      paths.add(path);
      return {'data':[{'id':2,'name':'Trip ditugaskan','participants_count':5,
        'departure_date':'2027-01-21'}]};
    })));
    await tester.pumpAndSettle();
    expect(paths, ['/api/assigned-trips']);
    expect(find.text('Trip ditugaskan'), findsOneWidget);
    expect(find.text('Tambah Trip'), findsNothing);
    expect(tester.takeException(), isNull);
  });
  testWidgets('Owner trip browse is paginated read-only, no mutations', (tester) async {
    final role = peranPengguna;
    peranPengguna = 'owner';
    addTearDown(() => peranPengguna = role);
    final paths = <String>[];
    await tester.pumpWidget(MaterialApp(home: OwnerReadPage(get:(path) async {
      paths.add(path);
      return {'data':[{'id':3,'name':'Trip owner uji','participants_count':1,
        'departure_date':'2027-01-21'}], 'meta':{'last_page':1}};
    })));
    await tester.pumpAndSettle();
    expect(paths, ['/api/trips?page=1&per_page=50']);
    expect(find.text('Trip owner uji'), findsOneWidget);
    expect(find.text('Lihat detail'), findsOneWidget);
    expect(find.text('Lihat daftar peserta'), findsOneWidget);
    expect(find.text('Edit'), findsNothing);
    expect(find.text('Hapus'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
