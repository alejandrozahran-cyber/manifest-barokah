import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/main.dart';

void main() {
  testWidgets('Login Barokah Manifest tampil', (tester) async {
    await tester.pumpWidget(const BarokahManifestApp());
    expect(find.text('Barokah Manifest'), findsOneWidget);
    expect(find.text('Masuk sebagai Admin'), findsOneWidget);
    // Bumi hologram grillz tampil tanpa doodle, tanpa logo di dekat maskot.
    expect(find.byType(CustomPaint), findsWidgets);
    expect(find.textContaining('bumi hologram'), findsOneWidget);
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
  testWidgets('Catatan peserta tampil di manifest dengan penanda penting', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: ManifestPage())));
    expect(find.text('Manifest Peserta'), findsOneWidget);
    await tester.scrollUntilVisible(find.textContaining('Alergi udang'), 300);
    expect(find.textContaining('★ Penting'), findsWidgets);
    expect(find.text('Tambah Catatan'), findsWidgets);
  });

  testWidgets('Notifikasi admin tampil dan bisa ditandai dibaca', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: NotifikasiPage()));
    expect(find.text('Notifikasi'), findsOneWidget);
    expect(find.textContaining('Belum lunas H-5'), findsOneWidget);
    expect(find.textContaining('Pembayaran masuk'), findsOneWidget);
    expect(find.textContaining('Peserta baru'), findsOneWidget);
    await tester.tap(find.text('Tandai Semua Sudah Dibaca'));
    await tester.pump();
    expect(find.text('Semua sudah dibaca'), findsOneWidget);
  });

  testWidgets('Edit Invoice: preview live berubah mengikuti editan', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: InvoiceSettingsPage()));
    expect(find.text('Edit Invoice'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Preview Invoice (live)'), 300,
        scrollable: find.descendant(of: find.byType(ListView).first, matching: find.byType(Scrollable)).first);
    expect(find.text('INVOICE'), findsOneWidget);
    await tester.scrollUntilVisible(find.text('Nama perusahaan'), -300,
        scrollable: find.descendant(of: find.byType(ListView).first, matching: find.byType(Scrollable)).first);
    await tester.enterText(
        find.byType(CupertinoTextField).first, 'PT CONTOH BARU');
    await tester.pump();
    for (var i = 0; i < 12 && find.textContaining('PT CONTOH BARU').evaluate().length < 2; i++) {
      await tester.drag(find.byType(ListView).first, const Offset(0, -350));
      await tester.pump();
    }
    expect(find.textContaining('PT CONTOH BARU'), findsWidgets);
  });
}
