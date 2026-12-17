import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/main.dart';

void main() {
  testWidgets('Login Barokah Manifest tampil', (tester) async {
    await tester.pumpWidget(const BarokahManifestApp());
    expect(find.text('Barokah Manifest'), findsOneWidget);
    expect(find.text('Masuk sebagai Admin'), findsOneWidget);
    // Login ringan tanpa bumi hologram/doodle, tanpa logo dekat maskot.
    expect(find.textContaining('maskotnya ngikutin kamu'), findsOneWidget);
    expect(find.textContaining('manifest.barokahevent.com'), findsOneWidget);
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

  testWidgets('Denah: ketuk kursi & sel tabel NO/NAMA membuka isi nama',
      (tester) async {
    livePeserta.clear();
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: DenahPage()));
    await tester.pump();
    // Ketuk kursi 1 -> lembar isi nama kursi itu.
    await tester.ensureVisible(find.byKey(const ValueKey('kursi-1')));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('kursi-1')));
    await tester.pumpAndSettle();
    expect(find.text('Kursi 1 (kosong)'), findsOneWidget);
    await tester.enterText(
        find.byType(CupertinoTextField).first, 'Peserta Uji');
    await tester.tap(find.text('Simpan Kursi'));
    await tester.pumpAndSettle();
    // Nama tampil di sel tabel NAMA kursi 1.
    expect(find.text('Peserta Uji'), findsOneWidget);
    // Ketuk sel NAMA kursi 2 -> lembar isi nama kursi 2.
    await tester.ensureVisible(find.byKey(const ValueKey('sel-nama-2')));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('sel-nama-2')));
    await tester.pumpAndSettle();
    expect(find.text('Kursi 2 (kosong)'), findsOneWidget);
    await tester.tap(find.text('Kosongkan'));
    await tester.pumpAndSettle();
    // Ketuk sel NO kursi 1 -> lembar kursi 1 yang sudah terisi.
    await tester.ensureVisible(find.byKey(const ValueKey('sel-no-1')));
    await tester.pump();
    await tester.tap(find.byKey(const ValueKey('sel-no-1')));
    await tester.pumpAndSettle();
    expect(find.text('Kursi 1 — Peserta Uji'), findsOneWidget);
    await tester.tap(find.text('Kosongkan'));
    await tester.pumpAndSettle();
    expect(find.text('Peserta Uji'), findsNothing);
  });

  testWidgets('Digital Marketing: KPI, pengingat, bank ide, laporan tampil', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: MarketingPage()));
    expect(find.text('Digital Marketing'), findsOneWidget);
    expect(find.text('KPI Konten Bulan Ini'), findsOneWidget);
    expect(find.textContaining('/ 20–25'), findsOneWidget);
    expect(find.textContaining('Pengingat Posting'), findsWidgets);
    await tester.tap(find.text('Bank Ide'));
    await tester.pump();
    expect(find.text('Data server live'), findsOneWidget);
    await tester.tap(find.text('Laporan'));
    await tester.pump();
    expect(find.text('Laporan Bulan Ini'), findsOneWidget);
    expect(find.text('Uang masuk dari digital'), findsOneWidget);
  });
  testWidgets('Manifest tanpa login tidak menampilkan data dummy', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: ManifestPage())));
    expect(find.text('Manifest Peserta'), findsOneWidget);
    expect(find.text('Data server live'), findsOneWidget);
    expect(find.textContaining('Contoh Peserta'), findsNothing);
  });

  testWidgets('Notifikasi kosong tanpa data dummy', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: NotifikasiPage()));
    expect(find.text('Notifikasi'), findsOneWidget);
    expect(find.text('Semua sudah dibaca'), findsOneWidget);
    expect(find.textContaining('Contoh Peserta'), findsNothing);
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

  testWidgets('Reminder: badge H-x dari daysLeft asli, refund/lunas/>5 hari sembunyi',
      (tester) async {
    Peserta buat(String nama, {bool refund = false, int dibayar = 100, int total = 300}) =>
        Peserta(nama, '6281200000000', 'Titik', 'Instagram', 1, dibayar, total,
            tripNama: 'Trip Uji', tripTanggal: '20 Des 2026', refund: refund,
            statusServer: refund ? 'Refund' : 'Sudah DP');
    liveReminder
      ..clear()
      ..addAll([
        ReminderItem(buat('Dua Hari'), 2),
        ReminderItem(buat('Refund Saja', refund: true), 1),
        ReminderItem(buat('Sudah Lunas', dibayar: 300), 1),
        ReminderItem(buat('Masih Lama'), 9),
      ]);
    addTearDown(liveReminder.clear);
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: ReminderPage())));
    expect(find.text('H-2'), findsOneWidget);
    expect(find.text('Dua Hari'), findsOneWidget);
    expect(find.text('Refund Saja'), findsNothing);
    expect(find.text('Sudah Lunas'), findsNothing);
    expect(find.text('Masih Lama'), findsNothing);
  });

  test('Base URL terkunci dan jenis error API jelas', () async {
    expect(ApiClient.defaultBaseUrl, 'https://manifest.barokahevent.com');
    expect(await ApiClient.baseUrl(), ApiClient.defaultBaseUrl);
    expect(const ApiException('x', statusCode: 401).unauthorized, isTrue);
    expect(const ApiException('x', jaringan: true).jaringan, isTrue);
    expect(const ApiException('x', statusCode: 500).unauthorized, isFalse);
  });

  testWidgets('Lainnya: semua menu native, tanpa label eksternal',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: LainnyaPage())));
    expect(find.text('Laporan'), findsOneWidget);
    expect(find.text('Check-in Hari H'), findsNothing);
    expect(find.text('Import Peserta'), findsOneWidget);
    expect(find.text('Refund & Reschedule'), findsOneWidget);
    expect(find.text('Backup'), findsOneWidget);
    expect(find.textContaining('Buka di'), findsNothing);
    await tester.scrollUntilVisible(find.text('Ganti Password'), 300);
    expect(find.text('Penanda Tangan Invoice'), findsOneWidget);
    expect(find.text('Audit Log'), findsOneWidget);
    expect(find.text('Ganti Password'), findsOneWidget);
  });

  testWidgets('Buat Trip & Tambah Peserta tampil sebagai form native',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: TripFormPage()));
    expect(find.text('Buat Trip Baru'), findsOneWidget);
    expect(find.text('Nama trip'), findsOneWidget);
    expect(find.text('Tanggal keberangkatan'), findsOneWidget);
    // Halaman form punya banyak Scrollable (ListView + kolom teks), jadi
    // scrollable harus dikunci ke ListView utama agar tidak "Too many elements".
    await tester.scrollUntilVisible(find.text('Buat Trip').first, 300,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    expect(find.text('Buat Trip'), findsOneWidget);

    await tester.pumpWidget(const MaterialApp(home: PesertaFormPage()));
    expect(find.text('Tambah Peserta'), findsWidgets);
    expect(find.text('Nama peserta'), findsOneWidget);
    expect(find.text('Sumber lead'), findsOneWidget);
  });

  testWidgets('Import Peserta: template CSV tampil dan bisa dipakai',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: ImportPesertaPage()));
    expect(find.text('Import Peserta'), findsOneWidget);
    expect(find.text('Template CSV'), findsOneWidget);
    expect(find.textContaining('nama,whatsapp,jumlah'), findsWidgets);
    // Kolom CSV multiline menambah Scrollable kedua; kunci ke ListView utama.
    await tester.scrollUntilVisible(find.text('Import Sekarang').first, 300,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    expect(find.text('Import Sekarang'), findsOneWidget);
  });

  test('parseCsvPeserta: header, titik koma, petik, tanpa header', () {
    final rows = parseCsvPeserta(templateImportCsv);
    expect(rows.length, 2);
    expect(rows.first['name'], 'Contoh Peserta');
    expect(rows.first['pax'], 2);
    expect(rows.first['lead_source'], 'Instagram');

    final titikKoma = parseCsvPeserta(
        'nama;whatsapp;jumlah;titik_kumpul;sumber_lead\n'
        '"Sari, Dewi";085900000003;3;"Alun-alun; Cisaat";TikTok');
    expect(titikKoma.single['name'], 'Sari, Dewi');
    expect(titikKoma.single['meeting_point'], 'Alun-alun; Cisaat');
    expect(titikKoma.single['pax'], 3);

    final tanpaHeader =
        parseCsvPeserta('Budi,085900000004,1,Sukaraja,Facebook');
    expect(tanpaHeader.single['name'], 'Budi');
    expect(tanpaHeader.single['lead_source'], 'Facebook');
    expect(parseCsvPeserta(''), isEmpty);
  });

  testWidgets('Laporan & Ganti Password tampil', (tester) async {
    liveTrips.clear();
    livePeserta.clear();
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: LaporanPage()));
    await tester.pump();
    expect(find.text('Laporan'), findsOneWidget);
    expect(find.text('Per Sumber Lead'), findsOneWidget);
    expect(find.text('Uang masuk bersih'), findsOneWidget);

    await tester.pumpWidget(const MaterialApp(home: GantiPasswordPage()));
    expect(find.text('Ganti Password'), findsWidgets);
    expect(find.text('Password saat ini'), findsOneWidget);
    expect(find.text('Password baru'), findsOneWidget);
  });

  testWidgets('Backup, Penanda Tangan, Audit Log tampil (error jujur tanpa server)',
      (tester) async {
    await tester.pumpWidget(const MaterialApp(home: BackupPage()));
    await tester.pump();
    expect(find.text('Backup'), findsOneWidget);
    expect(find.text('Buat Backup Sekarang'), findsOneWidget);

    await tester.pumpWidget(const MaterialApp(home: InvoiceSignersPage()));
    await tester.pump();
    expect(find.text('Penanda Tangan Invoice'), findsOneWidget);
    expect(find.text('Tambah Penanda Tangan'), findsOneWidget);

    await tester.pumpWidget(const MaterialApp(home: AuditLogPage()));
    await tester.pump();
    expect(find.text('Audit Log'), findsOneWidget);
  });

  testWidgets('Dashboard Invoice tampil (error jujur tanpa server)',
      (tester) async {
    liveTrips.clear();
    livePeserta.clear();
    await tester.pumpWidget(const MaterialApp(home: InvoiceDashboardPage()));
    await tester.pump();
    expect(find.text('Dashboard Invoice'), findsOneWidget);
    expect(find.textContaining('ala InvoiceTemple'), findsOneWidget);
  });
}
