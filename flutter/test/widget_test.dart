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
    // Fasilitas tidak dikarang: tanpa data server, bagian fasilitas sembunyi.
    expect(find.text('FASILITAS BUS :'), findsNothing);
    expect(find.textContaining('AC\nTV LCD'), findsNothing);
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
    expect(find.text('QR Code'), findsNothing);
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
    expect(find.text('Pilih File CSV dari HP'), findsOneWidget);
  });

  test('parseCsvPeserta: header, titik koma, petik, tanpa header', () {
    // Baris contoh template TIDAK ikut terimport.
    expect(parseCsvPeserta(templateImportCsv), isEmpty);
    final rows = parseCsvPeserta(
        'nama,whatsapp,jumlah,titik_kumpul,sumber_lead\n'
        'Sari,085900000009,2,Alun-alun Cisaat,instagram');
    expect(rows.length, 1);
    expect(rows.first['name'], 'Sari');
    expect(rows.first['pax'], 2);
    // Sumber lead tidak peka huruf + WA dinormalisasi ke 62.
    expect(rows.first['lead_source'], 'Instagram');
    expect(rows.first['whatsapp'], '6285900000009');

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
    expect(
        parseCsvPeserta('Budi,085900000004,1,Sukaraja,TIK TOK')
            .single['lead_source'],
        'TikTok');
    expect(
        parseCsvPeserta('Budi,085900000004,1,Sukaraja,wa')
            .single['lead_source'],
        'WhatsApp');
  });

  test('normalisasiWa ke format internasional 62', () {
    expect(normalisasiWa('0859-3000-5544'), '6285930005544');
    expect(normalisasiWa('+62 859-3000-5544'), '6285930005544');
    expect(normalisasiWa('85930005544'), '6285930005544');
    expect(normalisasiWa('006285930005544'), '6285930005544');
    expect(normalisasiLinkWa('https://wa.me/085930005544?text=Halo'),
        'https://wa.me/6285930005544?text=Halo');
  });

  test('guard double-tap & idempotency key unik', () async {
    var jalan = 0;
    final hasil = await Future.wait([
      jagaSekali('uji-guard', () async {
        jalan++;
        await Future<void>.delayed(const Duration(milliseconds: 30));
        return jalan;
      }),
      jagaSekali('uji-guard', () async {
        jalan++;
        return jalan;
      }),
    ]);
    expect(jalan, 1);
    expect(hasil.where((e) => e != null).length, 1);
    expect(buatIdempotencyKey('bayar-1'),
        isNot(buatIdempotencyKey('bayar-1')));
  });

  test('PDF lokal invoice/laporan terbentuk', () {
    final pdf = buatPdfTeks('INVOICE Uji', ['Total: Rp345.000', 'Lunas']);
    final teks = String.fromCharCodes(pdf);
    expect(teks.startsWith('%PDF-1.4'), isTrue);
    expect(teks.contains('INVOICE Uji'), isTrue);
    expect(teks.contains('%%EOF'), isTrue);
    expect(selCsv('a,b'), '"a,b"');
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

  testWidgets('Invoice per orang tampil (error jujur tanpa server)',
      (tester) async {
    liveTrips.clear();
    livePeserta.clear();
    await tester.pumpWidget(const MaterialApp(home: InvoiceDashboardPage()));
    await tester.pump();
    expect(find.text('Invoice'), findsOneWidget);
    expect(find.textContaining('Satu orang satu invoice'), findsOneWidget);
    expect(find.text('Advance'), findsOneWidget);
    expect(find.text('Pengaturan'), findsOneWidget);
  });

  testWidgets('Manifest: cari, filter trip, nama trip di kartu, aksi invoice',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveTrips
      ..clear()
      ..add(Trip('Open Trip Dufan', '20 Des 2026', 'Ancol', 345000, 50, 1,
          100000, id: 7));
    livePeserta
      ..clear()
      ..add(Peserta('Sari Dewi', '085900000009', 'Cisaat', 'Instagram', 2,
          100000, 690000,
          id: 11, tripId: 7, tripNama: 'Open Trip Dufan',
          tripTanggal: '20 Des 2026'));
    addTearDown(() { liveTrips.clear(); livePeserta.clear(); });
    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: ManifestPage())));
    expect(find.textContaining('Open Trip Dufan'), findsWidgets);
    expect(find.text('Sari Dewi'), findsOneWidget);
    expect(find.text('Custom Invoice'), findsOneWidget);
    expect(find.text('Cetak / PDF Invoice'), findsOneWidget);
    expect(find.text('QR Peserta'), findsNothing);
    await tester.enterText(
        find.byType(CupertinoSearchTextField), 'tidak-ada');
    await tester.pump();
    expect(find.text('Sari Dewi'), findsNothing);
    await tester.enterText(find.byType(CupertinoSearchTextField), 'sari');
    await tester.pump();
    expect(find.text('Sari Dewi'), findsOneWidget);
  });

  testWidgets('Denah: kosongkan semua, share link, label kru tampil',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(
        home: DenahPage(
            trip: Trip('Trip Uji', '20 Des 2026', 'Ancol', 1, 50, 0, 0,
                id: 3))));
    expect(find.text('Bagikan Link Denah'), findsOneWidget);
    expect(find.text('Kosongkan Semua Kursi'), findsOneWidget);
    expect(find.text('CO DRIVER'), findsOneWidget);
    expect(find.text('TL'), findsOneWidget);
    expect(find.text('DRIVER'), findsOneWidget);
  });

  testWidgets('Marketing: edit/hapus/caption & follower tampil',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveKonten
      ..clear()
      ..add(KontenLive('Konten Uji', 'Instagram', 'Reels', 'Draft',
          DateTime.now().add(const Duration(days: 1)),
          id: 5, caption: 'Caption uji Barokah'));
    addTearDown(liveKonten.clear);
    await tester.pumpWidget(const MaterialApp(home: MarketingPage()));
    expect(find.text('Konten Uji'), findsOneWidget);
    expect(find.text('Edit'), findsOneWidget);
    expect(find.text('Caption'), findsOneWidget);
    expect(find.text('Hapus'), findsOneWidget);
    await tester.tap(find.text('Laporan'));
    await tester.pump();
    expect(find.text('Catat Follower'), findsOneWidget);
    expect(find.text('Export CSV'), findsOneWidget);
    expect(find.text('Export PDF'), findsOneWidget);
  });

  testWidgets('Import: preview baris & status duplikat tampil',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveTrips
      ..clear()
      ..add(Trip('Trip Import', '20 Des 2026', 'Ancol', 1, 50, 0, 0, id: 9));
    addTearDown(liveTrips.clear);
    await tester.pumpWidget(const MaterialApp(home: ImportPesertaPage()));
    await tester.enterText(
        find.byType(CupertinoTextField).first,
        'nama,whatsapp,jumlah,titik_kumpul,sumber_lead\n'
        'Sari,085900000009,2,Cisaat,instagram\n'
        'Sari Lagi,085900000009,1,Cisaat,TikTok');
    await tester.pump();
    expect(find.textContaining('Preview Import (2 baris)'), findsOneWidget);
    expect(find.text('siap'), findsOneWidget);
    expect(find.textContaining('duplikat di file'), findsOneWidget);
  });

  testWidgets('Log Error Aplikasi tampil kosong jujur', (tester) async {
    logErrorMemori.clear();
    await tester.pumpWidget(const MaterialApp(home: LogErrorPage()));
    await tester.pump();
    expect(find.text('Log Error Aplikasi'), findsOneWidget);
  });

  test('Matematika InvoiceTemple: discount dari subtotal, tax dari sisa',
      () {
    // Contoh cek: 2x500000 + 1x300000 = 1.300.000; discount 10% = 130.000;
    // tax 11% dari 1.170.000 = 128.700; total 1.298.700;
    // paid 500.000 -> sisa 798.700.
    final h = hitungInvoiceManual(
        subtotal: 1300000, discountPercent: 10, taxPercent: 11, paid: 500000);
    expect(h.discountAmount, 130000);
    expect(h.taxAmount, 128700);
    expect(h.total, 1298700);
    expect(h.sisa, 798700);
    // Pembulatan rupiah utuh: 999 x 10% = 99,9 -> 100;
    // tax 11% dari 899 = 98,89 -> 99; total 999 - 100 + 99 = 998.
    final r = hitungInvoiceManual(
        subtotal: 999, discountPercent: 10, taxPercent: 11);
    expect(r.discountAmount, 100);
    expect(r.taxAmount, 99);
    expect(r.total, 998);
    expect(persenDari('10,5'), 10.5);
    expect(persenDari(11), 11);
    expect(formatPersenManual(10), '10');
    expect(formatPersenManual(10.5), '10,5');
  });

  test('Parse invoice Advance: kategori, discount/tax, PDF lines', () {
    final hasil = parseDaftarInvoiceManual({
      'data': {
        'summary': {'total_count': 1, 'lunas_count': 0, 'belum_count': 1},
        'invoices': [
          {
            'id': 7,
            'invoice_no': 'INV-2026-007',
            'client_name': 'PT Contoh Bus',
            'client_whatsapp': '085900000007',
            'category': 'Sewa Bus',
            'invoice_date': '2026-12-17',
            'due_date': '2026-12-24',
            'items': [
              {'description': 'Sewa bus 50 seat', 'qty': 2, 'rate': 500000},
              {'description': 'BBM & tol', 'qty': 1, 'rate': 300000},
            ],
            'subtotal': 1300000,
            'discount_percent': 10,
            'discount_amount': 130000,
            'tax_percent': 11,
            'tax_amount': 128700,
            'total': 1298700,
            'paid': 500000,
            'balance_due': 798700,
            'status': 'belum',
            'status_label': 'Belum Lunas',
            'signer_id': 1,
            'signer_name': 'Penanda Uji',
          },
        ],
      },
    });
    final inv = hasil.daftar.single;
    expect(inv.category, 'Sewa Bus');
    expect(inv.items.first.amount, 1000000); // amount = qty x rate
    expect(inv.discountAmount, 130000);
    expect(inv.taxAmount, 128700);
    expect(inv.sisa, 798700);
    final baris = barisInvoiceManualPdf(inv).join('\n');
    expect(baris, contains('Jenis layanan: Sewa Bus'));
    expect(baris, contains('Discount (10%): -Rp130.000'));
    expect(baris, contains('Tax (11%): Rp128.700'));
    expect(baris, contains('Total: Rp1.298.700'));
    expect(baris, contains('Balance Due: Rp798.700'));
  });

  testWidgets('Invoice Advance: daftar, kategori, cari, chip status',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    ManualInvoice buat(Map<String, dynamic> j) =>
        ManualInvoice.dariJson(j);
    await tester.pumpWidget(MaterialApp(
      home: InvoiceAdvancePage(
        ringkasanAwal: const {
          'total_count': 2, 'lunas_count': 1, 'belum_count': 1,
          'overdue_count': 0, 'money_in': 1500000, 'outstanding': 798700,
        },
        dataAwal: [
          buat({
            'id': 7, 'invoice_no': 'INV-007', 'client_name': 'PT Contoh Bus',
            'category': 'Sewa Bus', 'invoice_date': '2026-12-17',
            'items': [
              {'description': 'Sewa bus', 'qty': 2, 'rate': 500000},
            ],
            'subtotal': 1000000, 'total': 1298700, 'paid': 500000,
            'balance_due': 798700, 'status': 'belum',
            'status_label': 'Belum Lunas',
          }),
          buat({
            'id': 8, 'invoice_no': 'INV-008', 'client_name': 'Kantor Camat',
            'category': 'Gathering', 'invoice_date': '2026-12-10',
            'items': [
              {'description': 'Paket gathering', 'qty': 1, 'rate': 1000000},
            ],
            'subtotal': 1000000, 'total': 1000000, 'paid': 1000000,
            'balance_due': 0, 'status': 'lunas', 'status_label': 'Lunas',
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Invoice Advance'), findsOneWidget);
    expect(find.text('Buat Invoice'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('Sewa Bus'), findsOneWidget);
    expect(find.text('Gathering'), findsOneWidget);
    expect(find.textContaining('Total 2 invoice'), findsOneWidget);
    expect(find.text('Sisa Rp798.700'), findsOneWidget);
    // Cari berdasarkan jenis layanan (lokal, tanpa network di test).
    await tester.enterText(find.byType(CupertinoTextField).first, 'sewa');
    await tester.pump();
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('Kantor Camat'), findsNothing);
    await tester.enterText(find.byType(CupertinoTextField).first, '');
    await tester.pump();
    // Chip Lunas adalah teks 'Lunas' pertama (sebelum kartu).
    await tester.tap(find.text('Lunas').first);
    await tester.pump();
    expect(find.text('Kantor Camat'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsNothing);
  });

  testWidgets('Form Buat Invoice Advance: item, discount/tax, preview live',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(
      home: InvoiceAdvanceFormPage(signersAwal: [
        {'id': 1, 'name': 'Penanda Uji', 'is_default': true,
         'signature_url': ''},
      ]),
    ));
    await tester.pump();
    expect(find.text('Buat Invoice'), findsWidgets);
    expect(find.text('Jenis layanan'), findsOneWidget);
    expect(find.text('Penanda Uji'), findsWidgets); // default terpilih
    await tester.enterText(
        find.byKey(const ValueKey('advance-klien')), 'PT Contoh Bus');
    await tester.ensureVisible(find.text('Sewa Bus'));
    await tester.tap(find.text('Sewa Bus'));
    await tester.pump();
    await tester.enterText(
        find.byKey(const ValueKey('item-deskripsi-0')), 'Sewa bus 50 seat');
    await tester.enterText(find.byKey(const ValueKey('item-qty-0')), '2');
    await tester.enterText(
        find.byKey(const ValueKey('item-rate-0')), '500000');
    await tester.pump();
    expect(find.text('Rp1.000.000'), findsWidgets); // amount = 2 x 500000
    await tester.ensureVisible(find.text('Tambah Item'));
    await tester.tap(find.text('Tambah Item'));
    await tester.pump();
    await tester.enterText(
        find.byKey(const ValueKey('item-deskripsi-1')), 'BBM & tol');
    await tester.enterText(
        find.byKey(const ValueKey('item-rate-1')), '300000');
    await tester.ensureVisible(find.byKey(const ValueKey('advance-discount')));
    await tester.enterText(
        find.byKey(const ValueKey('advance-discount')), '10');
    await tester.enterText(find.byKey(const ValueKey('advance-tax')), '11');
    await tester.enterText(
        find.byKey(const ValueKey('advance-dibayar')), '500000');
    await tester.pump();
    // 1.300.000 - 130.000 + 128.700 = 1.298.700; sisa 798.700.
    expect(find.text('-Rp130.000'), findsOneWidget);
    expect(find.text('Rp128.700'), findsOneWidget);
    expect(find.text('Rp1.298.700'), findsOneWidget);
    expect(find.text('Rp798.700'), findsOneWidget);
    // Preview lembar live: klien, kategori, baris Discount/Tax.
    expect(find.textContaining('PT Contoh Bus'), findsWidgets);
    expect(find.textContaining('Discount (10%)'), findsWidgets);
    expect(find.textContaining('Tax (11%)'), findsWidgets);
    expect(find.textContaining('Total  Rp 1.298.700,00'), findsOneWidget);
    expect(find.textContaining('Balance Due  Rp 798.700,00'), findsOneWidget);
    // Hapus item kedua -> item tinggal satu.
    await tester.ensureVisible(find.byKey(const ValueKey('hapus-item-1')));
    await tester.tap(find.byKey(const ValueKey('hapus-item-1')));
    await tester.pump();
    expect(find.byKey(const ValueKey('item-deskripsi-1')), findsNothing);
  });

  testWidgets('Form Edit Invoice Advance: kategori bebas terisi Lainnya',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final inv = ManualInvoice.dariJson({
      'id': 9, 'invoice_no': 'INV-009', 'client_name': 'Klien Catering',
      'category': 'Catering', 'invoice_date': '2026-12-17',
      'items': [
        {'description': 'Nasi box', 'qty': 100, 'rate': 25000},
      ],
      'subtotal': 2500000, 'discount_percent': 5, 'tax_percent': 0,
      'total': 2375000, 'paid': 0, 'balance_due': 2375000,
      'status': 'belum', 'status_label': 'Belum Lunas',
    });
    await tester.pumpWidget(MaterialApp(
      home: InvoiceAdvanceFormPage(invoice: inv, signersAwal: const []),
    ));
    await tester.pump();
    expect(find.text('Edit Invoice Advance'), findsOneWidget);
    expect(find.text('Jenis layanan bebas'), findsOneWidget);
    expect(find.text('Catering'), findsWidgets);
    expect(find.text('-Rp125.000'), findsOneWidget); // 5% dari 2.500.000
  });
}
