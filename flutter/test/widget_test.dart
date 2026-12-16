import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/main.dart';

void main() {
  testWidgets('Login Barokah Manifest tampil', (tester) async {
    await tester.pumpWidget(const BarokahManifestApp());
    expect(find.text('Barokah Manifest'), findsOneWidget);
    expect(find.text('Masuk sebagai Admin'), findsOneWidget);
  });

  testWidgets('Denah Duduk tampil seperti contoh dan preset Hiace jalan', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: DenahPage()));
    expect(find.text('DENAH DUDUK'), findsOneWidget);
    expect(find.text('DASHBOARD'), findsOneWidget);
    expect(find.text('CO DRIVER'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('FASILITAS BUS :'), 300);
    expect(find.text('FASILITAS BUS :'), findsOneWidget);
    expect(find.text('PANDAWA'), findsNothing);
    await tester.scrollUntilVisible(find.text('Hiace 15'), -300);
    await tester.tap(find.text('Hiace 15'));
    await tester.pump();
    expect(find.text('15'), findsWidgets);
  });

  testWidgets('Digital Marketing: KPI, pengingat, bank ide, laporan tampil', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: MarketingPage()));
    expect(find.text('Digital Marketing'), findsOneWidget);
    expect(find.text('KPI Konten Bulan Ini'), findsOneWidget);
    expect(find.textContaining('/ 20–25'), findsOneWidget);
    expect(find.textContaining('Pengingat Posting'), findsOneWidget);
    expect(find.text('Terlewat'), findsOneWidget);
    await tester.tap(find.text('Bank Ide'));
    await tester.pump();
    expect(find.text('Contoh Hook Pembuka'), findsOneWidget);
    await tester.tap(find.text('Laporan'));
    await tester.pump();
    expect(find.text('Laporan Bulan Ini'), findsOneWidget);
    expect(find.text('Uang masuk dari digital'), findsOneWidget);
  });
  testWidgets('Edit Invoice: preview live berubah mengikuti editan', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: InvoiceSettingsPage()));
    expect(find.text('Edit Invoice'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Preview Invoice (live)'), 300);
    expect(find.text('INVOICE'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Nama perusahaan'), -300);
    await tester.enterText(
        find.byType(CupertinoTextField).first, 'PT CONTOH BARU');
    await tester.pump();
    await tester.scrollUntilVisible(find.textContaining('PT CONTOH BARU'), 300);
    expect(find.textContaining('PT CONTOH BARU'), findsWidgets);
  });
}
