import 'dart:typed_data' show Uint8List;
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/main.dart';
import 'package:barokah_manifest/sharelock_page.dart';
import 'package:barokah_manifest/sos_darurat.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('kursiDariApi toleran daftar, teks label, dan kosong', () {
    // Server baru: daftar integer nomor asli.
    expect(kursiDariApi([3, 4]), [3, 4]);
    expect(kursiDariApi(['3', 4]), [3, 4]);
    // Server lama: teks label "3, 4" (dulu crash cast ke List dan
    // login operasional gagal total begitu ada peserta).
    expect(kursiDariApi('3, 4'), [3, 4]);
    expect(kursiDariApi('5'), [5]);
    expect(kursiDariApi('3A'), [3]);
    expect(kursiDariApi(''), isEmpty);
    expect(kursiDariApi(null), isEmpty);
    expect(kursiDariApi('VIP'), isEmpty);
    expect(kursiDariApi([3, 3, 0, -1]), [3]);
    // Elemen list label "3A" ditangani; di luar 1-100 dibuang
    // (bukan di-clamp jadi kursi 100).
    expect(kursiDariApi(['3A', '4B', 100, 101, 0]), [3, 4, 100]);
    expect(kursiDariApi('3A, 4B'), [3, 4]);
    expect(kursiDariApi(101), isEmpty);
    expect(kursiDariApi(100), [100]);
  });

  test('teks widget layar utama menghormati role', () {
    final hariIni = DateTime(2026, 12, 18); // Jumat
    final trips = [
      Trip('Dufan Ancol', '20 Des 2026', 'Sukabumi', 335000, 50, 30, 0,
          id: 1, berangkat: DateTime(2026, 12, 20)),
      Trip('Bromo Jogja', '29 Jan 2027', 'Sukabumi', 1555000, 50, 0, 0,
          id: 2, berangkat: DateTime(2027, 1, 29)),
    ];
    final peserta = [
      Peserta('A', '08', 'Sukabumi', 'Instagram', 1, 100000, 335000),
      Peserta('B', '08', 'Sukabumi', 'Instagram', 1, 335000, 335000),
    ];
    final operasional = teksWidgetDariData(
      peran: 'operasional', trips: trips, peserta: peserta,
      reminder: [ReminderItem(peserta.first, 2)],
      konten: const [], ide: const [], hariIni: hariIni,
    );
    expect(operasional.baris1, contains('Dufan Ancol'));
    expect(operasional.baris1, contains('H-2'));
    expect(operasional.baris2, contains('1 peserta belum lunas'));
    expect(operasional.baris2, contains('Rp235.000'));
    expect(operasional.baris3, contains('Reminder H-5: 1 peserta'));

    // Marketing: hanya konten, data operasional tidak boleh muncul
    // walau daftarnya kebetulan terisi.
    final marketing = teksWidgetDariData(
      peran: 'marketing', trips: trips, peserta: peserta,
      reminder: [ReminderItem(peserta.first, 2)],
      konten: [
        KontenLive('Carousel', 'Instagram', 'Carousel', 'Terjadwal', null,
            scheduledAt: DateTime(2026, 12, 19)),
        KontenLive('Reels', 'TikTok', 'Reels', 'Terposting', null,
            postedAt: DateTime(2026, 12, 17)),
      ],
      ide: [IdeLive('Hook', 'Hook', 'Umum', 'isi')],
      hariIni: hariIni,
    );
    expect(marketing.baris1, contains('terjadwal minggu ini: 1'));
    expect(marketing.baris2, contains('posting minggu ini: 1'));
    expect(marketing.baris3, contains('Ide belum dipakai: 1'));
    expect(marketing.baris1, isNot(contains('Dufan')));
    expect(marketing.baris2, isNot(contains('lunas')));

    final belumLogin = teksWidgetDariData(
      peran: null, trips: trips, peserta: peserta,
      reminder: const [], konten: const [], ide: const [],
      hariIni: hariIni,
    );
    expect(belumLogin.baris1, 'Ketuk untuk login');
    expect(belumLogin.baris2, isEmpty);
  });

  test('jadwal notifikasi lokal menghormati role', () {
    final sekarang = DateTime.utc(2026, 12, 18, 0, 30); // 07.30 WIB
    final peserta = Peserta('Sinta', '08', 'Sukabumi', 'Instagram', 1, 0, 335000);
    final operasional = jadwalNotifDariData(
      peran: 'operasional',
      reminder: [ReminderItem(peserta, 2)],
      konten: [KontenLive('Konten', 'Instagram', 'Reels', 'Terjadwal', null,
          scheduledAt: DateTime(2026, 12, 18, 19))],
      sekarangUtc: sekarang,
    );
    expect(operasional, hasLength(3));
    expect(operasional.first.judul, contains('Reminder H-5'));
    // Notifikasi terjadwal tanpa nama peserta: jumlah + sisa saja.
    expect(operasional.first.isi, isNot(contains('Sinta')));
    expect(operasional.first.isi, contains('1 peserta belum lunas'));
    expect(operasional.first.isi, contains('Rp335.000'));
    // 08.00 WIB = 01.00 UTC hari yang sama.
    expect(DateTime.fromMillisecondsSinceEpoch(operasional.first.epochMillis,
        isUtc: true), DateTime.utc(2026, 12, 18, 1));

    final marketing = jadwalNotifDariData(
      peran: 'marketing',
      reminder: [ReminderItem(peserta, 2)],
      konten: [KontenLive('Reels Dufan', 'Instagram', 'Reels', 'Terjadwal',
          null, scheduledAt: DateTime(2026, 12, 18, 19))],
      sekarangUtc: sekarang,
    );
    expect(marketing.any((j) => j.isi.contains('Reels Dufan')), isTrue);
    expect(marketing.any((j) => j.isi.contains('Sinta')), isFalse);
    // Ingat 1 jam sebelum 19.00 WIB = 11.00 UTC.
    expect(marketing.first.epochMillis,
        DateTime.utc(2026, 12, 18, 11).millisecondsSinceEpoch);

    expect(jadwalNotifDariData(peran: null, reminder: const [],
        konten: const [], sekarangUtc: sekarang), isEmpty);

    // Pengingat posting hanya 7 hari ke depan (umur maks batch
    // Kotlin): konten 6 hari lagi ikut, 8 hari lagi tidak —
    // akan dijadwalkan saat app dibuka lagi. Reminder operasional
    // 3 pagi ke depan tetap utuh meski batch berumur >24 jam
    // saat pagi ke-2/ke-3 bunyi.
    final postingJauh = jadwalNotifDariData(
      peran: 'marketing',
      reminder: const [],
      konten: [
        KontenLive('Dalam 6 hari', 'Instagram', 'Reels', 'Terjadwal',
            null, scheduledAt: DateTime(2026, 12, 24, 19)),
        KontenLive('Dalam 8 hari', 'Instagram', 'Reels', 'Terjadwal',
            null, scheduledAt: DateTime(2026, 12, 26, 19)),
      ],
      sekarangUtc: sekarang,
    );
    expect(postingJauh.any((j) => j.isi.contains('Dalam 6 hari')), isTrue);
    expect(postingJauh.any((j) => j.isi.contains('Dalam 8 hari')), isFalse);
    expect(operasional, hasLength(3));
    expect(
        DateTime.fromMillisecondsSinceEpoch(operasional.last.epochMillis,
            isUtc: true),
        DateTime.utc(2026, 12, 20, 1));
  });

  test('pencarian global APK menghormati role', () {
    final trips = [Trip('Open Trip Dufan', '20 Des 2026', 'Sukabumi',
        335000, 50, 0, 0, berangkat: DateTime(2026, 12, 20))];
    final peserta = [Peserta('Sinta Dufan', '0812999', 'Sukabumi',
        'Instagram', 1, 0, 335000, invoiceNumber: '12345678901')];
    final konten = [KontenLive('Konten Dufan', 'Instagram', 'Reels',
        'Terjadwal', null)];
    final operasional = hasilPencarianGlobal(peran: 'operasional',
        q: 'dufan', trips: trips, peserta: peserta, konten: konten,
        ide: const []);
    expect(operasional.map((h) => h.grup), containsAll(['Trip', 'Peserta']));
    expect(operasional.any((h) => h.judul.contains('Konten')), isFalse);
    final invoice = hasilPencarianGlobal(peran: 'operasional',
        q: '12345678901', trips: trips, peserta: peserta, konten: konten,
        ide: const []);
    expect(invoice.single.grup, 'Invoice');

    final marketing = hasilPencarianGlobal(peran: 'marketing',
        q: 'dufan', trips: trips, peserta: peserta, konten: konten,
        ide: const []);
    expect(marketing.single.grup, 'Konten');
    expect(hasilPencarianGlobal(peran: null, q: 'dufan', trips: trips,
        peserta: peserta, konten: konten, ide: const []), isEmpty);
  });

  testWidgets('Login My Team Barokah tampil', (tester) async {
    await tester.pumpWidget(const BarokahManifestApp());
    expect(find.text('My Team Barokah'), findsOneWidget);
    expect(find.text('Masuk ke akun'), findsOneWidget);
    expect(find.text('Masuk'), findsOneWidget);
    expect(find.text('Gunakan akun kerja Barokah Tour Indonesia Anda.'), findsOneWidget);
    // Login memakai logo resmi dan form nyata; tidak ada maskot yang
    // mengambil ruang form atau interaksi dekoratif yang wajib.
    expect(find.byKey(const Key('login-official-logo')), findsOneWidget);
    expect(find.byKey(const Key('login-username')), findsOneWidget);
    expect(find.byKey(const Key('login-password')), findsOneWidget);
    expect(find.byKey(const Key('login-submit')), findsOneWidget);
    expect(find.textContaining('manifest.barokahevent.com'), findsOneWidget);
    // Klik kosong tidak pernah menghubungi API; ada pesan tindakan di form.
    await tester.ensureVisible(find.byKey(const Key('login-submit')));
    await tester.tap(find.byKey(const Key('login-submit')));
    await tester.pump();
    expect(find.text('Isi nama pengguna dan kata sandi terlebih dahulu.'),
        findsOneWidget);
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
    liveStrategi = {
      'week_label': '15 – 21 Des 2026',
      'this_week': {'scheduled': 3, 'posted': 1, 'due_today': 1,
        'overdue': 0, 'kpi_posted': 4, 'kpi_target_min': 20,
        'kpi_target_max': 25, 'kpi_remaining': 16, 'ideas_new': 2},
      'data_basis': 'Patokan umum berlabel.',
      'generated_at': '2026-12-18T13:00:00+07:00',
      'recommendations': [
        {'priority': 'tinggi', 'title': 'Posting hari ini', 'detail': 'Jam 19.00.'}],
      'best_times': [
        {'platform': 'Instagram', 'windows': ['19.00–21.00'],
         'basis': 'patokan umum'}],
      'formats': [
        {'format': 'Reels', 'posts': 0, 'basis': 'patokan umum',
         'verdict': 'Andalan FYP.'}],
      'hooks': [
        {'hook': 'Kerja terus, liburan kapan?', 'format': 'Carousel',
         'source': 'Tren libur akhir tahun', 'angle': 'Relatable pekerja.'}],
    };
    await tester.tap(find.text('Strategi'));
    await tester.pump();
    expect(find.textContaining('Strategi Mingguan'), findsWidgets);
    await tester.scrollUntilVisible(
        find.textContaining('Jam Posting Terbaik'), 300,
        scrollable: find.descendant(of: find.byType(ListView).first,
            matching: find.byType(Scrollable)).first);
    expect(find.textContaining('Instagram: 19.00–21.00'), findsOneWidget);
    liveStrategi = {};
    await tester.scrollUntilVisible(find.text('Bank Ide'), -300,
        scrollable: find.descendant(of: find.byType(ListView).first,
            matching: find.byType(Scrollable)).first);
    await tester.tap(find.text('Bank Ide'));
    await tester.pump();
    expect(find.text('Data terbaru'), findsOneWidget);
    await tester.tap(find.text('Laporan'));
    await tester.pump();
    expect(find.text('Laporan Bulan Ini'), findsOneWidget);
    expect(find.text('Uang masuk dari digital'), findsOneWidget);
  });
  testWidgets('Manifest tanpa login tidak menampilkan data dummy', (tester) async {
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: ManifestPage())));
    expect(find.text('Manifest Peserta'), findsOneWidget);
    expect(find.text('Data terbaru'), findsOneWidget);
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
    // Menu Laporan/operasional hanya untuk role operasional.
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = null);
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: LainnyaPage())));
    expect(find.text('Laporan'), findsOneWidget);
    expect(find.text('Keuangan'), findsOneWidget);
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
    expect(find.text('Pilih File Excel / CSV dari HP'), findsOneWidget);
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
    // Mutation buttons belong to an authenticated Admin, never an unknown role.
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = null);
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
    expect(find.text('Invoice Lanjutan'), findsOneWidget);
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

  testWidgets('Import: WA keluarga valid, hanya nama+WA sama ditandai duplikat',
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
        'Sari Lagi,085900000009,1,Cisaat,TikTok\n'
        'Sari,085900000009,2,Cisaat,instagram');
    await tester.pump();
    expect(find.textContaining('Preview Import (3 baris)'), findsOneWidget);
    expect(find.text('siap'), findsNWidgets(2));
    expect(find.textContaining('peserta sama di file'), findsOneWidget);
    expect(find.text('Unduh template Excel (.xlsx)'), findsOneWidget);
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

  testWidgets('Invoice Lanjutan: daftar, kategori, cari, chip status',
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
    expect(find.text('Invoice Lanjutan'), findsOneWidget);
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

  testWidgets('Form Buat Invoice Lanjutan: item, discount/tax, preview live',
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

  testWidgets('Form Edit Invoice Lanjutan: kategori bebas terisi Lainnya',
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
    expect(find.text('Edit Invoice Lanjutan'), findsOneWidget);
    expect(find.text('Jenis layanan bebas'), findsOneWidget);
    expect(find.text('Catering'), findsWidgets);
    expect(find.text('-Rp125.000'), findsOneWidget); // 5% dari 2.500.000
  });

  test('Parse Estimate/PO/Inventory/Receipt sesuai kontrak API', () {
    final est = parseDaftarEstimate({
      'data': {
        'summary': {
          'total_count': 1, 'open_count': 1, 'closed_count': 0,
          'open_amount': 1298700, 'total_amount': 1298700,
        },
        'estimates': [
          {
            'id': 3, 'estimate_no': 'EST-003', 'client_name': 'PT Contoh Bus',
            'client_whatsapp': '085900000007', 'category': 'Sewa Bus',
            'estimate_date': '2026-12-17', 'expiry_date': '2026-12-31',
            'items': [
              {'description': 'Sewa bus 50 seat', 'qty': 2, 'rate': 500000},
              {'description': 'BBM & tol', 'qty': 1, 'rate': 300000},
            ],
            'subtotal': 1300000, 'discount_percent': 10,
            'discount_amount': 130000, 'tax_percent': 11,
            'tax_amount': 128700, 'total': 1298700,
            'status': 'open', 'status_label': 'Open',
            'converted_invoice_id': null,
          },
        ],
      },
    });
    expect(est.ringkasan['open_count'], 1);
    expect(est.daftar.single.items.first.amount, 1000000);
    expect(est.daftar.single.total, 1298700);
    expect(est.daftar.single.sudahJadiInvoice, isFalse);

    final po = parseDaftarPurchaseOrder({
      'data': {
        'summary': {
          'total_count': 1, 'open_count': 1, 'received_count': 0,
          'total_amount': 1000000, 'outstanding': 600000,
        },
        'purchase_orders': [
          {
            'id': 4, 'po_no': 'PO-004', 'vendor_name': 'Vendor Contoh',
            'category': 'Sewa Bus', 'order_date': '2026-12-17',
            'expected_date': '2026-12-20',
            'items': [
              {'description': 'Sewa bus', 'qty': 1, 'rate': 1000000},
            ],
            'subtotal': 1000000, 'total': 1000000, 'paid': 400000,
            'balance_due': 600000, 'status': 'sent',
            'status_label': 'Sent', 'converted_at': null,
          },
        ],
      },
    });
    expect(po.daftar.single.sisa, 600000); // sisa = total - paid
    expect(po.daftar.single.sudahDikonversi, isFalse);

    final inv = parseDaftarInventory({
      'data': {
        'summary': {
          'total_items': 1, 'low_stock_count': 1, 'total_stock': 5,
          'stock_value': 15000,
        },
        'items': [
          {
            'id': 5, 'name': 'Air mineral 600ml', 'sku': 'AM-600',
            'unit': 'pcs', 'stock': 5, 'min_stock': 10,
            'purchase_price': 3000, 'selling_price': 5000,
            'low_stock': true,
            'movements': [
              {
                'id': 1, 'type': 'out', 'qty': 20, 'stock_after': 5,
                'note': 'Open Trip Dufan', 'created_by': 'Admin',
                'created_at': '2026-12-16',
              },
            ],
          },
        ],
      },
    });
    expect(inv.daftar.single.lowStock, isTrue);
    expect(inv.daftar.single.nilaiStok, 15000);
    expect(inv.daftar.single.movements.single.label, 'Stok Keluar');

    final rc = parseDaftarReceipt({
      'data': {
        'summary': {'total_count': 1, 'total_amount': 798700},
        'receipts': [
          {
            'id': 6, 'receipt_no': 'RCP-006',
            'client_name': 'PT Contoh Bus', 'manual_invoice_id': 7,
            'invoice_no': 'INV-007', 'amount': 798700,
            'method': 'Transfer Bank', 'receipt_date': '2026-12-17',
          },
        ],
      },
    });
    expect(rc.daftar.single.amount, 798700);
    expect(rc.daftar.single.invoiceNo, 'INV-007');
  });

  testWidgets('Hub InvoiceTemple: tab Invoice/Estimates/PO/Inventory/Receipts',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(
      home: InvoiceTempleHubPage(
        ringkasanInvoiceAwal: const {
          'total_count': 1, 'lunas_count': 0, 'belum_count': 1,
          'overdue_count': 0, 'money_in': 500000, 'outstanding': 798700,
        },
        dataInvoiceAwal: [
          ManualInvoice.dariJson({
            'id': 7, 'invoice_no': 'INV-007',
            'client_name': 'PT Contoh Bus', 'category': 'Sewa Bus',
            'invoice_date': '2026-12-17',
            'items': [
              {'description': 'Sewa bus', 'qty': 2, 'rate': 500000},
            ],
            'subtotal': 1000000, 'total': 1298700, 'paid': 500000,
            'balance_due': 798700, 'status': 'belum',
            'status_label': 'Belum Lunas',
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Invoice Lanjutan'), findsOneWidget);
    expect(find.text('Estimates'), findsOneWidget);
    expect(find.text('Purchase Orders'), findsOneWidget);
    expect(find.text('Inventory'), findsOneWidget);
    expect(find.text('Receipts'), findsOneWidget);
    // Tab Invoice = halaman Advance lama, termasuk tombol Receipt.
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('Receipt'), findsOneWidget);
    // Tab lain dimuat malas; tanpa server tampil error jujur + tombol buat.
    await tester.tap(find.byKey(const ValueKey('tab-Estimates')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.text('Buat Estimate'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsNothing);
    await tester.tap(find.byKey(const ValueKey('tab-Purchase Orders')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.text('Buat Purchase Order'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('tab-Inventory')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.text('Tambah Barang'), findsOneWidget);
    await tester.tap(find.byKey(const ValueKey('tab-Receipts')));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 100));
    expect(find.text('Buat Receipt'), findsOneWidget);
    // Kembali ke Invoice: state Advance dipertahankan.
    await tester.tap(find.byKey(const ValueKey('tab-Invoice')));
    await tester.pump();
    expect(find.text('PT Contoh Bus'), findsOneWidget);
  });

  testWidgets('Estimates: daftar, ringkasan, cari, chip, convert konfirmasi',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    Estimate buat(Map<String, dynamic> j) => Estimate.dariJson(j);
    await tester.pumpWidget(MaterialApp(
      home: EstimatesPage(
        ringkasanAwal: const {
          'total_count': 2, 'open_count': 1, 'closed_count': 1,
          'open_amount': 1298700, 'total_amount': 2298700,
        },
        dataAwal: [
          buat({
            'id': 3, 'estimate_no': 'EST-003',
            'client_name': 'PT Contoh Bus', 'category': 'Sewa Bus',
            'estimate_date': '2026-12-17', 'expiry_date': '2026-12-31',
            'items': [
              {'description': 'Sewa bus', 'qty': 2, 'rate': 500000},
            ],
            'subtotal': 1300000, 'total': 1298700,
            'status': 'open', 'status_label': 'Open',
          }),
          buat({
            'id': 4, 'estimate_no': 'EST-004', 'client_name': 'Kantor Camat',
            'category': 'Gathering', 'estimate_date': '2026-12-10',
            'items': [
              {'description': 'Paket gathering', 'qty': 1, 'rate': 1000000},
            ],
            'subtotal': 1000000, 'total': 1000000,
            'status': 'closed', 'status_label': 'Closed',
            'converted_invoice_id': 8,
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Estimates'), findsOneWidget);
    expect(find.text('Buat Estimate'), findsOneWidget);
    expect(find.textContaining('Total 2 estimate'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('Sudah jadi invoice'), findsOneWidget);
    expect(find.text('Convert ke Invoice'), findsOneWidget);
    // Cari lokal berdasarkan jenis layanan.
    await tester.enterText(find.byType(CupertinoTextField).first, 'sewa');
    await tester.pump();
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('Kantor Camat'), findsNothing);
    await tester.enterText(find.byType(CupertinoTextField).first, '');
    await tester.pump();
    // Chip Closed adalah teks 'Closed' pertama (sebelum kartu).
    await tester.tap(find.text('Closed').first);
    await tester.pump();
    expect(find.text('Kantor Camat'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsNothing);
    await tester.tap(find.text('Semua'));
    await tester.pump();
    // Convert wajib konfirmasi dulu.
    await tester.ensureVisible(find.text('Convert ke Invoice'));
    await tester.tap(find.text('Convert ke Invoice'));
    await tester.pumpAndSettle();
    expect(find.text('Ubah jadi Invoice?'), findsOneWidget);
    await tester.tap(find.text('Batal'));
    await tester.pumpAndSettle();
    expect(find.text('Ubah jadi Invoice?'), findsNothing);
  });

  testWidgets('Purchase Orders: daftar, sisa, chip status, badge convert',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    PurchaseOrder buat(Map<String, dynamic> j) => PurchaseOrder.dariJson(j);
    await tester.pumpWidget(MaterialApp(
      home: PurchaseOrdersPage(
        ringkasanAwal: const {
          'total_count': 2, 'open_count': 1, 'received_count': 1,
          'total_amount': 2000000, 'outstanding': 600000,
        },
        dataAwal: [
          buat({
            'id': 4, 'po_no': 'PO-004', 'vendor_name': 'Vendor Bus Contoh',
            'category': 'Sewa Bus', 'order_date': '2026-12-17',
            'expected_date': '2026-12-20',
            'items': [
              {'description': 'Sewa bus', 'qty': 1, 'rate': 1000000},
            ],
            'subtotal': 1000000, 'total': 1000000, 'paid': 400000,
            'balance_due': 600000, 'status': 'sent', 'status_label': 'Sent',
          }),
          buat({
            'id': 5, 'po_no': 'PO-005', 'vendor_name': 'Catering Contoh',
            'category': 'Gathering', 'order_date': '2026-12-10',
            'items': [
              {'description': 'Nasi box', 'qty': 100, 'rate': 10000},
            ],
            'subtotal': 1000000, 'total': 1000000, 'paid': 1000000,
            'balance_due': 0, 'status': 'received',
            'status_label': 'Received',
            'converted_at': '2026-12-12 10:00:00',
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Purchase Orders'), findsOneWidget);
    expect(find.text('Buat Purchase Order'), findsOneWidget);
    expect(find.textContaining('Total 2 purchase order'), findsOneWidget);
    expect(find.text('Sisa Rp600.000'), findsOneWidget);
    expect(find.text('Sudah jadi catatan pembelian'), findsOneWidget);
    expect(find.text('Convert ke Pembelian'), findsOneWidget);
    await tester.tap(find.text('Received').first);
    await tester.pump();
    expect(find.text('Catering Contoh'), findsOneWidget);
    expect(find.text('Vendor Bus Contoh'), findsNothing);
  });

  testWidgets('Inventory: badge menipis, filter, lembar stok masuk',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    InventoryItem buat(Map<String, dynamic> j) => InventoryItem.dariJson(j);
    await tester.pumpWidget(MaterialApp(
      home: InventoryPage(
        ringkasanAwal: const {
          'total_items': 2, 'low_stock_count': 1, 'total_stock': 55,
          'stock_value': 115000,
        },
        dataAwal: [
          buat({
            'id': 5, 'name': 'Air mineral 600ml', 'sku': 'AM-600',
            'unit': 'pcs', 'stock': 5, 'min_stock': 10,
            'purchase_price': 3000, 'selling_price': 5000,
            'low_stock': true,
            'movements': [
              {
                'id': 1, 'type': 'out', 'qty': 20, 'stock_after': 5,
                'note': 'Open Trip Dufan', 'created_at': '2026-12-16',
              },
            ],
          }),
          buat({
            'id': 6, 'name': 'Snack box', 'sku': 'SN-01', 'unit': 'box',
            'stock': 50, 'min_stock': 10, 'purchase_price': 2000,
            'selling_price': 4000, 'low_stock': false,
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Inventory'), findsOneWidget);
    expect(find.text('Tambah Barang'), findsOneWidget);
    expect(find.textContaining('Stok menipis 1 barang'), findsOneWidget);
    expect(find.text('Stok Menipis'), findsWidgets); // chip + badge
    expect(find.text('Stok Aman'), findsOneWidget);
    // Filter stok menipis (chip adalah teks pertama).
    await tester.tap(find.text('Stok Menipis').first);
    await tester.pump();
    expect(find.text('Air mineral 600ml'), findsOneWidget);
    expect(find.text('Snack box'), findsNothing);
    await tester.tap(find.text('Semua Barang'));
    await tester.pump();
    // Lembar stok masuk tampil, lalu batal.
    await tester.ensureVisible(find.text('Stok Masuk').first);
    await tester.tap(find.text('Stok Masuk').first);
    await tester.pumpAndSettle();
    expect(find.textContaining('Ubah Stok — Air mineral 600ml'),
        findsOneWidget);
    expect(find.byKey(const ValueKey('inventory-movement-qty')),
        findsOneWidget);
    await tester.tap(find.text('Batal'));
    await tester.pumpAndSettle();
    await tester.pump(const Duration(milliseconds: 600));
  });

  testWidgets('Receipts: daftar, ringkasan, cari', (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    Receipt buat(Map<String, dynamic> j) => Receipt.dariJson(j);
    await tester.pumpWidget(MaterialApp(
      home: ReceiptsPage(
        ringkasanAwal: const {'total_count': 2, 'total_amount': 1798700},
        dataAwal: [
          buat({
            'id': 6, 'receipt_no': 'RCP-006',
            'client_name': 'PT Contoh Bus', 'manual_invoice_id': 7,
            'invoice_no': 'INV-007', 'amount': 798700,
            'method': 'Transfer Bank', 'receipt_date': '2026-12-17',
          }),
          buat({
            'id': 7, 'receipt_no': 'RCP-007', 'client_name': 'Kantor Camat',
            'amount': 1000000, 'method': 'Tunai',
            'receipt_date': '2026-12-16',
          }),
        ],
      ),
    ));
    await tester.pump();
    expect(find.text('Receipts'), findsOneWidget);
    expect(find.text('Buat Receipt'), findsOneWidget);
    expect(find.textContaining('Total 2 receipt'), findsOneWidget);
    expect(find.text('Invoice INV-007'), findsOneWidget);
    expect(find.text('Rp798.700'), findsOneWidget);
    await tester.enterText(find.byType(CupertinoTextField).first, 'camat');
    await tester.pump();
    expect(find.text('Kantor Camat'), findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsNothing);
  });

  testWidgets('Form Estimate: item dinamis + discount/tax live',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: EstimateFormPage()));
    await tester.pump();
    expect(find.text('Buat Estimate'), findsWidgets);
    expect(find.text('Nama klien'), findsOneWidget);
    expect(find.text('Berlaku sampai'), findsOneWidget);
    await tester.enterText(
        find.byKey(const ValueKey('temple-pihak')), 'PT Contoh Bus');
    await tester.ensureVisible(find.text('Sewa Bus'));
    await tester.tap(find.text('Sewa Bus'));
    await tester.pump();
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-deskripsi-0')),
        'Sewa bus 50 seat');
    await tester.enterText(find.byKey(const ValueKey('temple-item-qty-0')), '2');
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-rate-0')), '500000');
    await tester.pump();
    expect(find.text('Rp1.000.000'), findsWidgets); // amount = 2 x 500000
    await tester.ensureVisible(find.text('Tambah Item'));
    await tester.tap(find.text('Tambah Item'));
    await tester.pump();
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-deskripsi-1')), 'BBM & tol');
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-rate-1')), '300000');
    await tester.ensureVisible(find.byKey(const ValueKey('temple-discount')));
    await tester.enterText(find.byKey(const ValueKey('temple-discount')), '10');
    await tester.enterText(find.byKey(const ValueKey('temple-tax')), '11');
    await tester.pump();
    // 1.300.000 - 130.000 + 128.700 = 1.298.700.
    expect(find.text('-Rp130.000'), findsOneWidget);
    expect(find.text('Rp128.700'), findsOneWidget);
    expect(find.text('Rp1.298.700'), findsOneWidget);
    await tester.ensureVisible(find.byKey(const ValueKey('temple-hapus-item-1')));
    await tester.tap(find.byKey(const ValueKey('temple-hapus-item-1')));
    await tester.pump();
    expect(find.byKey(const ValueKey('temple-item-deskripsi-1')), findsNothing);
  });

  testWidgets('Form Purchase Order: vendor, status, sisa live',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: PurchaseOrderFormPage()));
    await tester.pump();
    expect(find.text('Buat Purchase Order'), findsWidgets);
    expect(find.text('Nama vendor'), findsOneWidget);
    expect(find.text('Draft'), findsOneWidget);
    expect(find.text('Sent'), findsOneWidget);
    expect(find.text('Received'), findsOneWidget);
    await tester.enterText(
        find.byKey(const ValueKey('temple-pihak')), 'Vendor Bus Contoh');
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-deskripsi-0')), 'Sewa bus');
    await tester.enterText(
        find.byKey(const ValueKey('temple-item-rate-0')), '1000000');
    await tester.ensureVisible(find.byKey(const ValueKey('temple-dibayar')));
    await tester.enterText(
        find.byKey(const ValueKey('temple-dibayar')), '400000');
    await tester.pump();
    expect(find.text('Rp600.000'), findsOneWidget); // sisa = total - paid
  });

  testWidgets('Form Inventory & Receipt dari invoice Lanjutan',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(const MaterialApp(home: InventoryFormPage()));
    await tester.pump();
    expect(find.text('Tambah Barang'), findsWidgets);
    expect(find.text('Nama barang'), findsOneWidget);
    expect(find.text('Stok minimum (peringatan menipis)'), findsOneWidget);

    final inv = ManualInvoice.dariJson({
      'id': 7, 'invoice_no': 'INV-007', 'client_name': 'PT Contoh Bus',
      'client_whatsapp': '085900000007', 'category': 'Sewa Bus',
      'invoice_date': '2026-12-17',
      'items': [
        {'description': 'Sewa bus', 'qty': 2, 'rate': 500000},
      ],
      'subtotal': 1000000, 'total': 1298700, 'paid': 500000,
      'balance_due': 798700, 'status': 'belum',
      'status_label': 'Belum Lunas',
    });
    // Dari invoice: klien + nominal sisa terisi otomatis.
    await tester.pumpWidget(MaterialApp(home: ReceiptFormPage(invoiceAwal: inv)));
    await tester.pump();
    expect(find.text('Buat Receipt'), findsWidgets);
    expect(find.textContaining('Dari Invoice Lanjutan INV-007'),
        findsOneWidget);
    expect(find.text('PT Contoh Bus'), findsOneWidget);
    expect(find.text('798700'), findsOneWidget);
    expect(find.text('Transfer Bank'), findsOneWidget);
    // Bebas: pilih invoice dari daftar, nominal terisi sisa.
    await tester.pumpWidget(
        MaterialApp(home: ReceiptFormPage(daftarInvoiceAwal: [inv])));
    await tester.pump();
    await tester.tap(find.text('Pilih Invoice Lanjutan'));
    await tester.pumpAndSettle();
    expect(find.text('Sisa Rp798.700'), findsOneWidget);
    await tester.tap(find.text('Sisa Rp798.700'));
    await tester.pumpAndSettle();
    expect(find.text('798700'), findsOneWidget);
    expect(find.textContaining('Dari Invoice Lanjutan INV-007'),
        findsOneWidget);
  });

  // ---- Regresi audit APK (desimal, nominal, cache, allowlist, PDF) ----

  test('Qty/stok desimal tidak terpotong: 2,5 bukan 25', () {
    expect(desimalDari('2,5'), 2.5);
    expect(desimalDari('2.5'), 2.5);
    expect(desimalDari(2.5), 2.5);
    expect(desimalDari('1.000,5'), 1000.5);
    expect(desimalDari('1.000'), 1000);
    expect(desimalDariTeks(''), isNull);
    expect(desimalDariTeks('0'), 0); // adjust ke 0 eksplisit
    expect(desimalDariTeks('abc'), isNull);
    expect(formatDesimal(2.5), '2,5');
    expect(formatDesimal(10), '10');
    expect(angkaKirimDesimal(2.5), 2.5);
    expect(angkaKirimDesimal(10), 10);
    final item = ManualInvoiceItem.dariJson(
        {'description': 'Sewa 2,5 hari', 'qty': '2.50', 'rate': 400000});
    expect(item.qty, 2.5);
    expect(item.amount, 1000000);
    expect(item.keJson()['qty'], 2.5);
    final barang = InventoryItem.dariJson({
      'id': 1, 'name': 'Snack', 'stock': '2.50', 'min_stock': '0.50',
      'purchase_price': 10000,
      'movements': [
        {'id': 1, 'type': 'adjust', 'qty': '2.50', 'stock_after': '2.50'},
      ],
    });
    expect(barang.stock, 2.5);
    expect(barang.nilaiStok, 25000);
    expect(barang.movements.single.qty, 2.5);
  });

  test('Discount/tax nominal Rp: persen null, total & PDF benar', () {
    // Subtotal 1.000.000, discount nominal 50.000, tax nominal 25.000.
    final h = hitungInvoiceManual(
        subtotal: 1000000, discountAmount: 50000, taxAmount: 25000,
        paid: 100000);
    expect(h.discountAmount, 50000);
    expect(h.taxAmount, 25000);
    expect(h.total, 975000);
    expect(h.sisa, 875000);
    // Persen terisi tetap menang atas nominal (semantik server).
    final hp = hitungInvoiceManual(
        subtotal: 1000000, discountPercent: 10, discountAmount: 50000);
    expect(hp.discountAmount, 100000);
    final inv = ManualInvoice.dariJson({
      'id': 11, 'invoice_no': 'INV-011', 'client_name': 'Klien Nominal',
      'items': [
        {'description': 'Paket', 'qty': 2.5, 'rate': 400000},
      ],
      'subtotal': 1000000,
      'discount_percent': null, 'discount_amount': 50000,
      'tax_percent': null, 'tax_amount': 25000,
      'total': 975000, 'paid': 0, 'balance_due': 975000,
      'status': 'belum', 'status_label': 'Belum Lunas',
    });
    expect(inv.discountPercent, isNull);
    expect(inv.taxPercent, isNull);
    expect(inv.total, 975000);
    final baris = barisInvoiceManualPdf(inv).join('\n');
    expect(baris, contains('x2,5'));
    expect(baris, contains('Discount: -Rp50.000'));
    expect(baris, contains('Tax: Rp25.000'));
    expect(baris, isNot(contains('(0%)')));
  });

  testWidgets('Form edit invoice nominal: mode Rp terisi, total benar',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final inv = ManualInvoice.dariJson({
      'id': 11, 'invoice_no': 'INV-011', 'client_name': 'Klien Nominal',
      'category': 'Sewa Bus', 'invoice_date': '2026-12-17',
      'items': [
        {'description': 'Paket', 'qty': 1, 'rate': 1000000},
      ],
      'subtotal': 1000000,
      'discount_percent': null, 'discount_amount': 50000,
      'tax_percent': null, 'tax_amount': 25000,
      'total': 975000, 'paid': 0, 'balance_due': 975000,
      'status': 'belum', 'status_label': 'Belum Lunas',
    });
    await tester.pumpWidget(MaterialApp(
      home: InvoiceAdvanceFormPage(invoice: inv, signersAwal: const []),
    ));
    await tester.pump();
    // Mode nominal aktif: kolom Rp terisi nominal lama, bukan 0%.
    expect(find.byKey(const ValueKey('advance-discount-nominal')),
        findsOneWidget);
    expect(find.text('50000'), findsOneWidget);
    expect(find.text('25000'), findsOneWidget);
    expect(find.text('-Rp50.000'), findsWidgets);
    expect(find.text('Rp975.000'), findsWidgets);
    expect(find.textContaining('Discount (0%)'), findsNothing);
  });

  test('Item PO ter-link Inventory terbaca & terkirim', () {
    final po = PurchaseOrder.dariJson({
      'id': 4, 'po_no': 'PO-004', 'vendor_name': 'Vendor',
      'items': [
        {
          'description': 'Air mineral', 'qty': 2.5, 'rate': 3000,
          'inventory_item_id': 5, 'inventory_item_name': 'Air mineral 600ml',
        },
        {'description': 'Jasa antar', 'qty': 1, 'rate': 100000},
      ],
      'subtotal': 107500, 'total': 107500, 'paid': 0,
      'balance_due': 107500, 'status': 'draft', 'status_label': 'Draft',
    });
    expect(po.items.first.inventoryItemId, 5);
    expect(po.items.first.inventoryItemName, 'Air mineral 600ml');
    expect(po.items.first.keJson()['inventory_item_id'], 5);
    expect(po.items.last.keJson().containsKey('inventory_item_id'), isFalse);
    final baris = barisPurchaseOrderPdf(po).join('\n');
    expect(baris, contains('Inventory: Air mineral 600ml'));
    expect(baris, contains('x2,5'));
  });

  testWidgets('Form PO: pilih Inventory untuk item', (tester) async {
    tester.view.physicalSize = const Size(1080, 3600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(MaterialApp(
      home: PurchaseOrderFormPage(inventoryAwal: [
        InventoryItem.dariJson({
          'id': 5, 'name': 'Air mineral 600ml', 'sku': 'AM-600',
          'unit': 'dus', 'stock': 2.5, 'purchase_price': 30000,
        }),
      ]),
    ));
    await tester.pump();
    expect(find.textContaining('Belum terhubung ke Inventory'),
        findsOneWidget);
    await tester.ensureVisible(
        find.byKey(const ValueKey('temple-item-inventory-0')));
    await tester.tap(find.byKey(const ValueKey('temple-item-inventory-0')));
    await tester.pumpAndSettle();
    expect(find.text('Pilih Barang Stok'), findsOneWidget);
    expect(find.textContaining('stok 2,5 dus'), findsOneWidget);
    await tester.tap(find.text('Air mineral 600ml'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Inventory: Air mineral 600ml'),
        findsOneWidget);
  });

  test('Cache offline: token, sidik, dan kedaluwarsa divalidasi', () {
    final kini = DateTime(2026, 12, 17, 12);
    Map<String, dynamic> cache(DateTime disimpan, String token,
            {String? role = 'operasional'}) =>
        {
          '_cache_disimpan_pada': disimpan.millisecondsSinceEpoch,
          '_cache_token_sidiki': sidikToken(token),
          if (role != null) 'role': role,
        };
    expect(cacheOfflineValid(cache(kini, 'token-a'), 'token-a',
        sekarang: kini), isTrue);
    expect(cacheOfflineValid(cache(kini, 'token-a'), 'token-b',
        sekarang: kini), isFalse); // milik sesi lain
    expect(cacheOfflineValid(cache(kini, 'token-a'), '',
        sekarang: kini), isFalse); // tanpa token
    expect(
        cacheOfflineValid(
            cache(kini.subtract(const Duration(days: 4)), 'token-a'),
            'token-a',
            sekarang: kini),
        isFalse); // kedaluwarsa > 3 hari
    expect(cacheOfflineValid({'waktu': 'lama'}, 'token-a',
        sekarang: kini), isFalse); // cache lama tanpa metadata
    // Sidik kosong/hilang ditolak walau role + umur segar:
    // snapshot memori/cache tak terikat token tidak pernah lolos.
    expect(
        cacheOfflineValid(
            {
              '_cache_disimpan_pada': kini.millisecondsSinceEpoch,
              '_cache_token_sidiki': '',
              'role': 'operasional',
            },
            'token-a',
            sekarang: kini),
        isFalse);
    expect(
        cacheOfflineValid(
            {
              '_cache_disimpan_pada': kini.millisecondsSinceEpoch,
              'role': 'operasional',
            },
            'token-a',
            sekarang: kini),
        isFalse);
    expect(cacheOfflineValid(null, 'token-a', sekarang: kini), isFalse);
    // Cache TANPA role / role tidak dikenal tidak boleh fail-open
    // jadi operasional; role marketing yang sah tetap valid.
    expect(cacheOfflineValid(cache(kini, 'token-a', role: null), 'token-a',
        sekarang: kini), isFalse);
    expect(cacheOfflineValid(cache(kini, 'token-a', role: ''), 'token-a',
        sekarang: kini), isFalse);
    expect(cacheOfflineValid(cache(kini, 'token-a', role: 'admin'), 'token-a',
        sekarang: kini), isFalse);
    expect(
        cacheOfflineValid(cache(kini, 'token-a', role: ' Marketing '),
            'token-a',
            sekarang: kini),
        isTrue);
  });

  test('Allowlist link eksternal & gambar TTD/foto', () {
    expect(linkEksternalDiizinkan('https://wa.me/6285900000007?text=halo'),
        isTrue);
    expect(linkEksternalDiizinkan(
        'https://manifest.barokahevent.com/invoice/1'), isTrue);
    expect(linkEksternalDiizinkan('http://wa.me/6285900000007'), isFalse);
    expect(linkEksternalDiizinkan('https://jahat.example/wa.me'), isFalse);
    expect(linkEksternalDiizinkan('intent://scan'), isFalse);
    expect(linkEksternalDiizinkan('https://wa.me@jahat.example/'), isFalse);
    expect(urlGambarDiizinkan(
        'https://manifest.barokahevent.com/storage/ttd.png?signature=x'),
        isTrue);
    expect(urlGambarDiizinkan('https://jahat.example/ttd.png'), isFalse);
    expect(urlGambarDiizinkan('http://manifest.barokahevent.com/ttd.png'),
        isFalse);
    expect(urlGambarDiizinkan(''), isFalse);
  });

  test('Kunci idempotency form: retry sama, isi berubah kunci baru', () {
    final kunci = KunciIdempotencyForm();
    final a = kunci.untuk('receipt', {'amount': 1000});
    expect(kunci.untuk('receipt', {'amount': 1000}), a);
    expect(kunci.untuk('receipt', {'amount': 2000}), isNot(a));
  });

  test('PDF Estimate/PO/Receipt terbentuk dengan total benar', () {
    final est = Estimate.dariJson({
      'id': 3, 'estimate_no': 'EST-003', 'client_name': 'PT Contoh',
      'items': [
        {'description': 'Sewa bus', 'qty': 1, 'rate': 1000000},
      ],
      'subtotal': 1000000, 'discount_percent': null,
      'discount_amount': 50000, 'tax_percent': 11, 'tax_amount': 104500,
      'total': 1054500, 'status': 'open', 'status_label': 'Open',
    });
    final barisEst = barisEstimatePdf(est).join('\n');
    expect(barisEst, contains('Estimate No: EST-003'));
    expect(barisEst, contains('Discount: -Rp50.000'));
    expect(barisEst, contains('Tax (11%): Rp104.500'));
    expect(barisEst, contains('Total: Rp1.054.500'));
    final rc = Receipt.dariJson({
      'id': 6, 'receipt_no': 'RCP-006', 'client_name': 'PT Contoh',
      'invoice_no': 'INV-007', 'amount': 798700,
      'method': 'Transfer Bank', 'receipt_date': '2026-12-17',
    });
    final barisRc = barisReceiptPdf(rc).join('\n');
    expect(barisRc, contains('Receipt No: RCP-006'));
    expect(barisRc, contains('Nominal diterima: Rp798.700'));
    expect(buatPdfTeks('ESTIMATE', barisEstimatePdf(est)).length,
        greaterThan(100));
  });

  testWidgets('Receipt dari invoice lunas: nominal kosong + peringatan',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 3200);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    final inv = ManualInvoice.dariJson({
      'id': 8, 'invoice_no': 'INV-008', 'client_name': 'Kantor Camat',
      'items': [
        {'description': 'Paket', 'qty': 1, 'rate': 1000000},
      ],
      'subtotal': 1000000, 'total': 1000000, 'paid': 1000000,
      'balance_due': 0, 'status': 'lunas', 'status_label': 'Lunas',
    });
    await tester.pumpWidget(
        MaterialApp(home: ReceiptFormPage(invoiceAwal: inv)));
    await tester.pump();
    expect(find.textContaining('sudah LUNAS'), findsWidgets);
    // Nominal tidak terisi total invoice lunas.
    expect(find.text('1000000'), findsNothing);
  });

  // Audit viewport sempit: layar 320px tidak boleh overflow, kategori
  // form Advance semua terlihat (Wrap), menu modul InvoiceTemple ada di
  // Lainnya, tab hub semua terlihat, denah & laporan marketing aman.
  testWidgets('Layar sempit 320: menu, form Lanjutan, hub, denah, marketing',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    // Menu modul InvoiceTemple di Lainnya hanya role operasional.
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = null);

    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: LainnyaPage())));
    await tester.pump();
    expect(tester.takeException(), isNull);
    for (final menu in [
      'Denah Duduk',
      'Invoice Lanjutan',
      'Estimates',
      'Purchase Orders',
      'Inventory',
      'Receipts',
      'Pengaturan Invoice',
    ]) {
      await tester.scrollUntilVisible(find.text(menu), 200);
      expect(find.text(menu), findsOneWidget, reason: menu);
    }
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(
      home: InvoiceAdvanceFormPage(signersAwal: [
        {'id': 1, 'name': 'Penanda Uji', 'is_default': true,
         'signature_url': ''},
      ]),
    ));
    await tester.pump();
    expect(tester.takeException(), isNull);
    // Semua kategori terlihat tanpa geser horizontal.
    for (final k in kategoriInvoiceAdvance) {
      expect(find.text(k), findsWidgets, reason: k);
    }
    await tester.scrollUntilVisible(
        find.byKey(const ValueKey('item-rate-0')), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    await tester.enterText(find.byKey(const ValueKey('item-qty-0')), '2');
    await tester.enterText(
        find.byKey(const ValueKey('item-rate-0')), '2500000');
    await tester.pump();
    expect(find.text('Rp5.000.000'), findsWidgets);
    expect(tester.takeException(), isNull);
    // Preview lembar sempit: total & balance due tetap tampil utuh.
    await tester.scrollUntilVisible(
        find.textContaining('Balance Due'), 300,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    expect(find.textContaining('Balance Due  Rp 5.000.000,00'),
        findsOneWidget);
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(
      home: InvoiceTempleHubPage(
        dataInvoiceAwal: [],
        ringkasanInvoiceAwal: {},
      ),
    ));
    await tester.pump();
    for (final tab in [
      'Estimates',
      'Purchase Orders',
      'Inventory',
      'Receipts',
    ]) {
      expect(find.byKey(ValueKey('tab-$tab')), findsOneWidget, reason: tab);
    }
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(home: DenahPage()));
    await tester.pump();
    expect(tester.takeException(), isNull);
    await tester.scrollUntilVisible(find.text('Custom'), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    await tester.ensureVisible(find.text('Custom'));
    await tester.pump();
    await tester.tap(find.text('Custom'));
    await tester.pump();
    await tester.scrollUntilVisible(find.text('Kanan lorong'), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    expect(find.text('Kanan lorong'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(home: MarketingPage()));
    await tester.pump();
    expect(tester.takeException(), isNull);
    await tester.scrollUntilVisible(find.text('Laporan'), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    await tester.ensureVisible(find.text('Laporan'));
    await tester.pump();
    await tester.tap(find.text('Laporan'));
    await tester.pump();
    await tester.scrollUntilVisible(
        find.text('Uang masuk dari digital'), 200,
        scrollable: find
            .descendant(
                of: find.byType(ListView).first,
                matching: find.byType(Scrollable))
            .first);
    expect(find.text('Uang masuk dari digital'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  // ---- Audit lanjutan: pagination, desimal, Sampah/Token, PDF ----
  test('Pagination daftar Advance/Temple terbaca dari meta server', () {
    final r = {
      'data': {
        'summary': {},
        'invoices': [
          {'id': 1, 'client_name': 'PT Uji', 'total': 1000},
        ],
        'pagination': {
          'current_page': 2,
          'per_page': 50,
          'total': 123,
          'last_page': 3,
        },
      },
      'meta': {'current_page': 2, 'last_page': 3, 'total': 123},
    };
    final hasil = parseDaftarInvoiceManual(r);
    expect(hasil.daftar.single.clientName, 'PT Uji');
    expect(hasil.halaman, 2);
    expect(hasil.halamanTerakhir, 3);
    expect(hasil.totalServer, 123);
    // Server lama tanpa meta: tidak mengarang halaman berikutnya.
    final lama = parseDaftarEstimate({
      'data': {'summary': {}, 'estimates': []}
    });
    expect(lama.halamanTerakhir, 1);
  });

  test('Desimal >2 & persen invalid ditolak, bukan dibulatkan/0', () {
    expect(pesanDesimalTidakValid('Qty', '2,555'), isNotNull);
    expect(pesanDesimalTidakValid('Qty', '2,55'), isNull);
    expect(pesanDesimalTidakValid('Qty', '2.5'), isNull);
    expect(pesanDesimalTidakValid('Discount persen', 'abc'), isNotNull);
    expect(pesanDesimalTidakValid('Discount persen', '10,125'), isNotNull);
    expect(pesanDesimalTidakValid('Discount persen', ''), isNull);
    expect(persenDariTeks('abc'), isNull);
    expect(persenDariTeks('10,5'), 10.5);
    expect(jumlahDesimalTeks('1.000,5'), 1);
    expect(jumlahDesimalTeks('1.000'), 0);
  });

  test('Parse Sampah semua jenis + pagination per jenis', () {
    final hasil = parseSampah({
      'data': {
        'trips': [
          {'id': 1, 'name': 'Trip Lama', 'departure_date': '2026-12-20',
           'deleted_at': '2026-12-18T10:00:00+07:00'},
        ],
        'participants': [
          {'id': 2, 'name': 'Peserta Lama', 'trip_name': 'Trip Lama',
           'pax': 2, 'deleted_at': '2026-12-18T10:00:00+07:00'},
        ],
        'manual_invoices': [
          {'id': 3, 'invoice_no': 'INV-1', 'client_name': 'PT Uji',
           'total': 500000, 'paid': 100000,
           'deleted_at': '2026-12-18T10:00:00+07:00'},
        ],
        'estimates': [],
        'purchase_orders': [],
        'inventory_items': [
          {'id': 4, 'name': 'Air mineral', 'sku': 'AM-600',
           'stock': '2.50', 'unit': 'dus',
           'deleted_at': '2026-12-18T10:00:00+07:00'},
        ],
        'receipts': [],
      },
      'meta': {
        'trips_total': 1,
        'participants_total': 1,
        'manual_invoices_total': 1,
        'estimates_total': 0,
        'purchase_orders_total': 0,
        'inventory_items_total': 60,
        'receipts_total': 0,
        'pagination': {
          'inventory_items': {'current_page': 1, 'last_page': 2, 'total': 60},
        },
      },
    });
    expect(hasil.daftar.length, 4);
    expect(hasil.adaHalamanBerikut, isTrue);
    expect(hasil.total, 63);
    final invoice = hasil.daftar.firstWhere((e) => e.jenis == 'manual-invoices');
    expect(invoice.pathRestore, '/api/trash/manual-invoices/3/restore');
    expect(invoice.pathPermanen, '/api/trash/manual-invoices/3');
  });

  test('Parse Token API: HP ini & kedaluwarsa terbaca', () {
    final daftar = parseDaftarTokenApi({
      'data': [
        {'id': 1, 'name': 'HP Admin', 'is_current': true,
         'is_expired': false, 'created_at': '2026-12-01T08:00:00+07:00',
         'last_used_at': '2026-12-18T08:00:00+07:00',
         'expires_at': '2027-01-01T08:00:00+07:00'},
        {'id': 2, 'name': 'HP Lama', 'is_current': false,
         'is_expired': true},
      ],
    });
    expect(daftar.length, 2);
    expect(daftar.first.saatIni, isTrue);
    expect(daftar.last.sudahKedaluwarsa, isTrue);
  });

  test('PDF WinAnsi mempertahankan aksen & tanda baca', () {
    expect(encodePdfWinAnsi('Café — Sukabumi • Rp1.000'),
        contains(r'Caf\351'));
    expect(encodePdfWinAnsi('Café — Sukabumi • Rp1.000'),
        contains(r'\227'));
    expect(encodePdfWinAnsi('a (b) \\ c'), r'a \(b\) \\ c');
    final pdf = buatPdfTeks('INVOICE Café', ['Baris — uji • selesai ✓']);
    final teks = String.fromCharCodes(pdf);
    expect(teks.startsWith('%PDF-1.4'), isTrue);
    expect(teks, contains(r'Caf\351'));
    expect(teks, contains('/WinAnsiEncoding'));
  });

  test('PDF dengan logo & tanda tangan tertanam sebagai XObject', () {
    final gambar = GambarPdf(
        // 1x1 RGB merah terkompresi zlib (data uji).
        Uint8List.fromList([120, 156, 251, 207, 192, 0, 0, 3, 0, 1, 0]),
        1, 1, 'FlateDecode');
    final pdf = buatPdfTeks('INVOICE', ['Isi invoice'],
        logo: gambar, tandaTangan: gambar);
    final teks = String.fromCharCodes(pdf);
    expect(teks, contains('/Subtype /Image'));
    expect(teks, contains('/Logo'));
    expect(teks, contains('/Ttd'));
  });

  test('Tanggal invoice peserta asli, bukan hari ini', () {
    final p = Peserta('Uji', '6281200000000', 'Titik', 'Instagram', 1,
        100, 300,
        invoiceNumber: 'INV-9', invoiceIssuedAt: '2026-11-02');
    expect(barisInvoicePdf(p).join('\n'),
        contains('Invoice Date: 2 Nov 2026'));
    final tanpaTanggal = Peserta(
        'Uji', '6281200000000', 'Titik', 'Instagram', 1, 100, 300,
        invoiceNumber: 'INV-10');
    expect(barisInvoicePdf(tanpaTanggal).join('\n'),
        isNot(contains('Invoice Date:')));
  });

  testWidgets('Layar sempit 320: Dashboard, Manifest, Invoice, Sampah, Token, dialog',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveTrips
      ..clear()
      ..add(Trip('Open Trip Dufan Ancol Keberangkatan Spesial', '20 Des 2026',
          'Bundaran Sukaraja', 345000, 50, 23, 5000000,
          id: 1, totalTagihan: 8000000, belumTerbayar: 3000000));
    livePeserta
      ..clear()
      ..add(Peserta('Peserta Dengan Nama Sangat Panjang Sekali',
          '6281200000000', 'Bundaran Sukaraja', 'Instagram', 2, 200000,
          690000,
          id: 1, tripId: 1, tripNama: 'Open Trip Dufan Ancol',
          tripTanggal: '20 Des 2026', statusServer: 'Sudah DP'));
    addTearDown(() {
      liveTrips.clear();
      livePeserta.clear();
    });

    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: DashboardPage())));
    await tester.pump();
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: ManifestPage())));
    await tester.pump();
    expect(find.text('Manifest Peserta'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(MaterialApp(
      home: InvoiceAdvancePage(
        dataAwal: [
          ManualInvoice(
            id: 1,
            invoiceNo: 'INV-2026-001',
            clientName: 'PT Klien Dengan Nama Perusahaan Panjang',
            category: 'Sewa Bus',
            invoiceDate: '2026-12-01',
            dueDate: '2026-12-15',
            total: 5000000,
            paid: 2000000,
            balanceDue: 3000000,
            status: 'belum',
            statusLabel: 'Belum Lunas',
          ),
        ],
        ringkasanAwal: const {},
      ),
    ));
    await tester.pump();
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(
      home: SampahPage(dataAwal: [
        ItemSampah('trips', 'Trip', 1, 'Trip Lama Sekali',
            'Berangkat 20 Des 2026', '18 Des 2026'),
      ]),
    ));
    await tester.pump();
    expect(find.text('Pulihkan'), findsOneWidget);
    expect(find.text('Hapus Permanen'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await tester.pumpWidget(const MaterialApp(
      home: TokenApiPage(dataAwal: [
        TokenApi(1, 'HP Admin Barokah', '18 Des 2026', '1 Jan 2027',
            '1 Des 2026', true, false),
      ]),
    ));
    await tester.pump();
    expect(find.text('HP ini'), findsOneWidget);
    expect(tester.takeException(), isNull);

    // Dialog konfirmasi di 320px tidak overflow.
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: Builder(
          builder: (context) => CupertinoButton(
            onPressed: () => konfirmasi(context, 'Hapus permanen?',
                'Data ini akan dihapus PERMANEN dari server dan tidak '
                    'bisa dipulihkan lagi.',
                labelYa: 'Hapus Permanen'),
            child: const Text('Buka Dialog'),
          ),
        ),
      ),
    ));
    await tester.tap(find.text('Buka Dialog'));
    await tester.pumpAndSettle();
    expect(find.text('Hapus permanen?'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Tap target chip & tombol aksi minimal 44px', (tester) async {
    await tester.pumpWidget(MaterialApp(
      home: Scaffold(
        body: Column(children: [
          chipTemple('Semua', true, () {}),
          Row(children: [aksiTemple(CupertinoIcons.eye_fill, 'Detail', () {})]),
        ]),
      ),
    ));
    await tester.pump();
    expect(tester.getSize(find.text('Semua')).height, lessThan(44));
    final chip = find.ancestor(
        of: find.text('Semua'), matching: find.byType(GestureDetector));
    expect(tester.getSize(chip.first).height, greaterThanOrEqualTo(44));
    expect(tester.getSize(find.byType(CupertinoButton).first).height,
        greaterThanOrEqualTo(44));
  });

  test('Audit 42: NaN/Infinity/eksponen ditolak, angkaDari jujur', () {
    expect(desimalDariTeks('NaN'), isNull);
    expect(desimalDariTeks('Infinity'), isNull);
    expect(desimalDariTeks('-Infinity'), isNull);
    expect(desimalDariTeks('1e999'), isNull);
    expect(desimalDariTeks('1e3'), isNull);
    expect(desimalDariTeks('2,5'), 2.5);
    // Preview tidak crash untuk persen non-finite.
    final hitung = hitungInvoiceManual(
        subtotal: 100000,
        discountPercent: double.infinity,
        taxPercent: double.nan,
        paid: 0);
    expect(hitung.discountAmount, 0);
    expect(hitung.taxAmount, 0);
    expect(hitung.total, 100000);
    expect(bulatAman(double.infinity), 0);
    expect(bulatAman(double.nan), 0);
    // -5000 tidak jadi +5000; 1.5 tidak jadi 15.
    expect(angkaDari('-5000'), -5000);
    expect(angkaDari('1.5'), 0);
    expect(angkaDari('1,5'), 0);
    expect(angkaDari('1.500.000'), 1500000);
    expect(angkaDari('5000,00'), 5000);
    expect(angkaDari('50,000'), 0);
    expect(pesanAngkaTidakValid('Nominal', '50,000'), isNotNull);
    expect(angkaDari('Rp 345.000'), 345000);
    expect(pesanAngkaTidakValid('Nominal', '1,5'), isNotNull);
    expect(pesanAngkaTidakValid('Nominal', '-5000'), isNotNull);
    expect(pesanAngkaTidakValid('Nominal', '150.000'), isNull);
    expect(pesanAngkaTidakValid('Nominal', ''), isNull);
  });

  test('Audit 43: layout denah di-clamp, tidak ada kursi negatif', () {
    final aman = layoutDenahAman(total: 5, kiri: 0, kanan: 0, belakang: 12);
    expect(aman.total, 5);
    expect(aman.kiri + aman.kanan, greaterThanOrEqualTo(1));
    expect(aman.belakang, lessThanOrEqualTo(5));
    final rusak =
        layoutDenahAman(total: -10, kiri: -3, kanan: 99, belakang: -1);
    expect(rusak.total, 1);
    expect(rusak.kiri, greaterThanOrEqualTo(0));
    expect(rusak.kanan, lessThanOrEqualTo(6));
    expect(rusak.belakang, 0);
    final besar =
        layoutDenahAman(total: 500, kiri: 2, kanan: 2, belakang: 6);
    expect(besar.total, 100);
  });

  test('Audit 49: wrap PDF muat halaman & TTD tidak distorsi', () {
    final barisPanjang = 'W' * 120;
    for (final b in bungkusBarisPdf(barisPanjang)) {
      expect(lebarTeksPdf(b), lessThanOrEqualTo(492));
    }
    final kalimat = List.filled(30, 'Manifest').join(' ');
    for (final b in bungkusBarisPdf(kalimat)) {
      expect(lebarTeksPdf(b), lessThanOrEqualTo(492));
    }
    // TTD tinggi: rasio dipertahankan, tidak dipaksa 150x64.
    final ttdTinggi = GambarPdf(Uint8List(0), 100, 400, 'FlateDecode');
    final ukuran = ukuranGambarPdfAman(ttdTinggi, 150, 64);
    expect(ukuran.tinggi, closeTo(64, 0.01));
    expect(ukuran.lebar, closeTo(16, 0.01));
    // PDF banyak baris + TTD tetap terbentuk.
    final pdf = buatPdfTeks('INVOICE',
        [for (var i = 0; i < 60; i++) 'Baris $i ${'panjang ' * 8}'],
        tandaTangan: ttdTinggi);
    expect(String.fromCharCodes(pdf).startsWith('%PDF-1.4'), isTrue);
  });

  test('Audit 48/53: state sesi bersih, banner unik, sisa kursi, WIB', () {
    liveMarketingReport = {'digital_pax': 9};
    liveInvoiceSettings = {'company_name': 'Lama'};
    invoiceSettingsDimuat = true;
    tambahPeringatan('Pesan sama');
    tambahPeringatan('Pesan sama');
    expect(livePeringatan.where((e) => e == 'Pesan sama').length, 1);
    bersihkanStateSesi();
    expect(liveMarketingReport, isEmpty);
    expect(liveInvoiceSettings, isEmpty);
    expect(invoiceSettingsDimuat, isFalse);
    expect(livePeringatan, isEmpty);
    // Sisa kursi tidak negatif walau terisi melebihi kuota.
    expect(const Trip('T', '', '', 0, 50, 55, 0).sisa, 0);
    // 17:30 UTC = 00:30 WIB hari berikutnya.
    expect(waktuIdWib('2026-12-18T17:30:00Z'), '19 Des 2026 00.30 WIB');
    expect(waktuIdWib('2026-12-18'), '18 Des 2026');
    // Token bernama sama dibedakan id + waktu login WIB.
    final tokens = parseDaftarTokenApi({
      'data': [
        {
          'id': 7,
          'name': 'Barokah Manifest Android',
          'created_at': '2026-12-18T03:00:00Z',
          'is_current': true,
        },
        {
          'id': 8,
          'name': 'Barokah Manifest Android',
          'created_at': '2026-12-18T04:00:00Z',
          'is_current': false,
        },
      ]
    });
    expect(tokens.map((t) => t.id), [7, 8]);
    expect(tokens.first.dibuat, '18 Des 2026 10.00 WIB');
    expect(tokens.last.dibuat, '18 Des 2026 11.00 WIB');
  });

  test('Log error lokal menyertakan stack trace tersanitasi', () {
    logErrorMemori.clear();
    catatErrorLokal('uji', Exception('gagal Bearer rahasia123'),
        StackTrace.fromString('#0 fungsiUji (main.dart:1)'));
    expect(logErrorMemori.first, contains('fungsiUji'));
    expect(logErrorMemori.first, isNot(contains('rahasia123')));
    expect(logErrorMemori.first, contains('WIB'));
  });

  testWidgets('Audit 41: preview invoice tanggal asli, bukan hari ini',
      (tester) async {
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveTrips.clear();
    livePeserta
      ..clear()
      ..add(Peserta('Peserta Uji', '6281200000000', 'Titik', 'Instagram',
          1, 100000, 300000,
          id: 1,
          tripId: 1,
          tripNama: 'Open Trip Uji',
          tripTanggal: '20 Des 2026',
          statusServer: 'Sudah DP',
          invoiceNumber: 'INV-9',
          invoiceIssuedAt: '2026-11-02'));
    addTearDown(livePeserta.clear);
    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: ManifestPage())));
    await tester.pump();
    // ManifestPage punya 2 Scrollable (daftar vertikal + bar horizontal);
    // tanpa scrollable eksplisit scrollUntilVisible ambigu (too many elements).
    await tester.scrollUntilVisible(find.text('Preview Invoice'), 200,
        scrollable: find.byType(Scrollable).first);
    await tester.tap(find.text('Preview Invoice'));
    await tester.pumpAndSettle();
    expect(find.textContaining('Invoice Date : 2 Nov 2026'), findsOneWidget);
  });

  testWidgets('Audit 44: denah Custom ditandai belum tersimpan',
      (tester) async {
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    livePeserta.clear();
    await tester.pumpWidget(const MaterialApp(home: DenahPage()));
    await tester.pump();
    await tester.tap(find.text('Custom'));
    await tester.pump();
    expect(find.textContaining('BELUM tersimpan ke server'), findsOneWidget);
  });

  testWidgets('Audit 53: state tab Shell dipertahankan', (tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = null);
    liveTrips.clear();
    livePeserta.clear();
    await tester.pumpWidget(const MaterialApp(home: Shell()));
    await tester.pump();
    await tester.tap(find.text('Peserta').last);
    await tester.pump();
    await tester.enterText(
        find.byType(CupertinoSearchTextField), 'kata-cari-uji');
    await tester.pump();
    await tester.tap(find.text('Beranda'));
    await tester.pump();
    await tester.tap(find.text('Peserta').last);
    await tester.pump();
    expect(find.text('kata-cari-uji'), findsOneWidget);
    // Bottom nav tap target >= 44.
    final nav = find.ancestor(
        of: find.text('Beranda'), matching: find.byType(GestureDetector));
    expect(tester.getSize(nav.first).height, greaterThanOrEqualTo(44));
  });

  testWidgets('Layar 320 font besar: dashboard, manifest, denah aman',
      (tester) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    liveTrips
      ..clear()
      ..add(Trip('Open Trip Dengan Nama Sangat Panjang Sekali', '20 Des 2026',
          'Bundaran Sukaraja', 345000, 50, 55, 123456789,
          id: 1));
    livePeserta
      ..clear()
      ..add(Peserta('Peserta Nama Sangat Panjang Sekali', '6281200000000',
          'Bundaran Sukaraja', 'Instagram', 2, 200000, 690000,
          id: 1, tripId: 1, tripNama: 'Open Trip Panjang',
          tripTanggal: '20 Des 2026', statusServer: 'Sudah DP'));
    addTearDown(() {
      liveTrips.clear();
      livePeserta.clear();
    });
    Widget bungkus(Widget anak) => MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context)
                .copyWith(textScaler: const TextScaler.linear(1.6)),
            child: child!,
          ),
          home: anak,
        );
    await tester.pumpWidget(bungkus(const Scaffold(body: DashboardPage())));
    await tester.pump();
    await tester.scrollUntilVisible(
        find.textContaining('Sisa 0 kursi (melebihi kuota 5)'), 200);
    expect(find.textContaining('Sisa 0 kursi (melebihi kuota 5)'),
        findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(bungkus(const Scaffold(body: ManifestPage())));
    await tester.pump();
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(bungkus(const DenahPage()));
    await tester.pump();
    expect(tester.takeException(), isNull);
    // Shell 320px (font normal): bottom nav tidak overflow.
    peranPengguna = 'operasional';
    addTearDown(() => peranPengguna = null);
    await tester.pumpWidget(const MaterialApp(home: Shell()));
    await tester.pump();
    expect(find.text('Reminder'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Role marketing: tab & menu hanya Digital Marketing',
      (tester) async {
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    peranPengguna = 'marketing';
    addTearDown(() => peranPengguna = null);
    await tester.pumpWidget(const MaterialApp(home: Shell()));
    await tester.pump();
    expect(find.text('Marketing'), findsWidgets);
    expect(find.text('Beranda'), findsNothing);
    expect(find.text('Trip'), findsNothing);
    expect(find.text('Peserta'), findsNothing);
    expect(find.text('Reminder'), findsNothing);
    await tester.tap(find.text('Lainnya'));
    await tester.pump();
    expect(find.text('Digital Marketing'), findsOneWidget);
    expect(find.text('Invoice'), findsNothing);
    expect(find.text('Backup'), findsNothing);
    expect(find.text('Ganti Password'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Role operasional: menu Lainnya tanpa Digital Marketing',
      (tester) async {
    tester.view.physicalSize = const Size(1080, 2600);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    peranPengguna = 'operasional';
    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: LainnyaPage())));
    await tester.scrollUntilVisible(find.text('Logout'), 300);
    expect(find.text('Digital Marketing'), findsNothing);
    expect(find.text('Invoice'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  test('Role parsing fail-safe: tidak dikenal me-reset, bukan operasional',
      () {
    addTearDown(() => peranPengguna = null);
    expect(parsePeran('marketing'), 'marketing');
    expect(parsePeran(' Operasional '), 'operasional');
    expect(parsePeran('owner'), 'owner');
    expect(parsePeran(' Tour_Leader '), 'tour_leader');
    expect(parsePeran(''), isNull);
    expect(parsePeran(null), isNull);
    expect(parsePeran('admin'), isNull);

    peranPengguna = 'operasional';
    expect(terapkanPeran({'role': 'aneh'}), isFalse);
    expect(peranPengguna, isNull); // sisa peran lama tidak dipakai
    expect(hanyaOperasional, isFalse);
    expect(terapkanPeran({'role': ' Marketing '}), isTrue);
    expect(peranPengguna, 'marketing');
    expect(terapkanPeran({}), isFalse);
    expect(peranPengguna, isNull);
    expect(terapkanPeran(null), isFalse);

    // Owner/Tour Leader sah (tab Sharelock), getter-nya tepat.
    expect(terapkanPeran({'role': 'owner'}), isTrue);
    expect(hanyaOwner, isTrue);
    expect(hanyaTourLeader, isFalse);
    expect(peranValid, isTrue);
    expect(terapkanPeran({'role': 'tour_leader'}), isTrue);
    expect(hanyaTourLeader, isTrue);
    expect(hanyaOperasional, isFalse);

    // Label tampil: operasional = Admin (Teh Syifa), bukan
    // "Operasional"; label server yang sudah jadi tetap utuh.
    expect(labelPeranTampil('operasional'), 'Admin');
    expect(labelPeranTampil('marketing'), 'Digital Marketing');
    expect(labelPeranTampil('owner'), 'Owner');
    expect(labelPeranTampil('tour_leader'), 'Tour Leader');
    expect(labelRoleSharelock('operasional'), 'Admin');
    expect(labelRoleSharelock('Admin'), 'Admin');
    expect(labelRoleSharelock('Tour Leader'), 'Tour Leader');
  });

  testWidgets('Role owner: Lainnya ada Sharelock, tanpa menu Admin',
      (tester) async {
    // Entire expanded Owner read-only menu fits this test viewport, so
    // positive and negative assertions examine all items, not offscreen ones.
    tester.view.physicalSize = const Size(1080, 6500);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    peranPengguna = 'owner';
    addTearDown(() => peranPengguna = null);
    await tester.pumpWidget(
        const MaterialApp(home: Scaffold(body: LainnyaPage())));
    expect(find.text('Sharelock Lapangan'), findsOneWidget);
    expect(find.text('Sharelock & pengaturan akun'), findsOneWidget);
    // Owner now has web-equivalent read-only search and reporting.
    expect(find.text('Pencarian Global'), findsOneWidget);
    expect(find.text('Daftar Trip & Peserta'), findsOneWidget);
    expect(find.text('Invoice Lanjutan'), findsOneWidget);
    expect(find.text('Digital Marketing'), findsOneWidget);
    expect(find.text('Lihat kalender konten'), findsOneWidget);
    // Admin write workflows remain unavailable.
    expect(find.text('Invoice'), findsNothing);
    expect(find.text('Import Peserta'), findsNothing);
    expect(find.text('Penanda Tangan Invoice'), findsNothing);
    expect(find.text('Refund & Reschedule'), findsNothing);
    await tester.scrollUntilVisible(find.text('Logout'), 300);
    expect(find.text('Ganti Password'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  test('Muat marketing gagal: data lama dipertahankan, cache tidak ditimpa',
      () {
    final lama = <String, dynamic>{
      'role': 'marketing',
      'konten': {'data': [{'id': 1, 'title': 'Konten Lama'}]},
      'ide': {'data': [{'id': 2, 'title': 'Ide Lama'}]},
      'report': {'digital_pax': 9},
    };
    final gagalSemua =
        gabungHasilMarketing([null, null, null], lama, 'marketing', 'kini');
    expect(gagalSemua.adaGagal, isTrue); // pemanggil tidak simpan cache
    expect(gagalSemua.snap['konten'], lama['konten']);
    expect(gagalSemua.snap['ide'], lama['ide']);
    expect(gagalSemua.snap['report'], lama['report']);

    final sebagian = gabungHasilMarketing(
        [{'data': []}, null, {'digital_pax': 10}], lama, 'marketing', 'kini');
    expect(sebagian.adaGagal, isTrue);
    expect(sebagian.snap['ide'], lama['ide']);
    expect((sebagian.snap['report'] as Map)['digital_pax'], 10);

    final bersih = gabungHasilMarketing(
        [{'data': []}, {'data': []}, {}], lama, 'marketing', 'kini');
    expect(bersih.adaGagal, isFalse);

    // Strategi gagal sendiri: non-kritis, cache data inti tetap disimpan
    // dan strategi lama dipertahankan.
    final lamaStrategi = {...lama, 'strategi': {'week_label': 'lama'}};
    final strategiGagal = gabungHasilMarketing(
        [{'data': []}, {'data': []}, {}, null], lamaStrategi,
        'marketing', 'kini');
    expect(strategiGagal.adaGagal, isFalse);
    expect(strategiGagal.snap['strategi'], {'week_label': 'lama'});
  });

  test('Shell idx clamp + log error dibersihkan saat sesi dibersihkan',
      () async {
    expect(idxShellAman(4, 2), 1);
    expect(idxShellAman(4, 1), 0);
    expect(idxShellAman(-1, 5), 0);
    expect(idxShellAman(2, 5), 2);
    expect(idxShellAman(0, 0), 0);

    // SharedPreferences asli menggantung di test() polos tanpa mock
    // platform channel (timeout 30 dtk di CI).
    TestWidgetsFlutterBinding.ensureInitialized();
    SharedPreferences.setMockInitialValues({});
    logErrorMemori.add('catatan sesi lama');
    bersihkanStateSesi();
    expect(logErrorMemori, isEmpty);
    expect(peranPengguna, isNull);
    await hapusLogErrorLokal();
    expect(await bacaLogErrorLokal(), isEmpty);
  });

  testWidgets('Role tidak valid: Shell error jelas, bukan tab operasional',
      (tester) async {
    tester.view.physicalSize = const Size(800, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.reset);
    peranPengguna = null;
    livePeringatan.clear();
    await tester.pumpWidget(const MaterialApp(home: Shell()));
    await tester.pump();
    expect(find.text('Role Akun Tidak Valid'), findsOneWidget);
    expect(find.textContaining('tidak valid atau belum diatur'),
        findsOneWidget);
    expect(find.text('Keluar / Login Ulang'), findsOneWidget);
    expect(find.text('Beranda'), findsNothing);
    expect(find.text('Marketing'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  test('Audit 19 Des M7: angkaDariApi desimal & ribuan aman', () {
    expect(angkaDariApi(345000), 345000);
    expect(angkaDariApi(345000.0), 345000);
    expect(angkaDariApi('345000'), 345000);
    expect(angkaDariApi('345000.00'), 345000); // desimal server
    expect(angkaDariApi('345000,00'), 345000);
    expect(angkaDariApi('345.000'), 345000); // ribuan Indonesia
    expect(angkaDariApi('1.500.000'), 1500000);
    expect(angkaDariApi('1.500.000,00'), 1500000);
    expect(angkaDariApi('Rp 345.000'), 345000);
    expect(angkaDariApi('-5000'), -5000);
    expect(angkaDariApi('1e3'), 0); // eksponen tidak ditebak
    expect(angkaDariApi('abc'), 0);
    expect(angkaDariApi(null), 0);
    expect(angkaDariApi(''), 0);
    expect(angkaDariApi(double.nan), 0);
    expect(angkaDariApi(double.infinity), 0);
  });

  test('Audit 19 Des M7: boolDariApi terima true/1/"1"', () {
    expect(boolDariApi(true), isTrue);
    expect(boolDariApi(1), isTrue);
    expect(boolDariApi('1'), isTrue);
    expect(boolDariApi('true'), isTrue);
    expect(boolDariApi(false), isFalse);
    expect(boolDariApi(0), isFalse);
    expect(boolDariApi('0'), isFalse);
    expect(boolDariApi(null), isFalse);
    expect(boolDariApi('ya'), isFalse);
  });

  test('Audit 19 Des H1: muat operasional gagal tidak bolong', () {
    final lama = <String, dynamic>{
      'role': 'operasional',
      'peserta': {
        '1': {'data': [{'id': 11, 'name': 'Lama Satu'}]},
        '2': {'data': [{'id': 22, 'name': 'Lama Dua'}]},
      },
      'notif': {'data': []},
      'reminder': {'data': []},
      'invoice': {'data': {'company': 'Barokah'}},
    };
    // Peserta trip 2 gagal, notif gagal: data lama dipertahankan
    // dan adaGagalInti=true (pemanggil tidak menimpa cache bagus).
    final sebagian = gabungHasilOperasional(
      tripsJson: {'data': []},
      tripIds: [1, 2],
      pesertaHasil: [{'data': []}, null],
      notif: null,
      reminder: {'data': []},
      invoice: {'data': {}},
      snapLama: lama,
      peran: 'operasional',
      waktu: 'kini',
    );
    expect(sebagian.adaGagalInti, isTrue);
    expect((sebagian.snap['peserta'] as Map)['2'],
        (lama['peserta'] as Map)['2']);
    expect(sebagian.snap['notif'], lama['notif']);

    final bersih = gabungHasilOperasional(
      tripsJson: {'data': []},
      tripIds: [1],
      pesertaHasil: [{'data': []}],
      notif: {'data': []},
      reminder: {'data': []},
      invoice: {'data': {}},
      snapLama: lama,
      peran: 'operasional',
      waktu: 'kini',
    );
    expect(bersih.adaGagalInti, isFalse);
    // Trip 2 yang sudah tidak ada tidak dibawa lagi.
    expect((bersih.snap['peserta'] as Map).containsKey('2'), isFalse);

    // Snapshot lama role lain tidak dipakai sebagai bahan gabungan.
    final bedaRole = gabungHasilOperasional(
      tripsJson: {'data': []},
      tripIds: [1],
      pesertaHasil: [null],
      notif: null,
      reminder: null,
      invoice: null,
      snapLama: {'role': 'marketing', 'peserta': {'1': {'data': [1]}}},
      peran: 'operasional',
      waktu: 'kini',
    );
    expect(bedaRole.adaGagalInti, isTrue);
    expect((bedaRole.snap['peserta'] as Map), isEmpty);
  });

  test('Audit 19 Des M5: cache role harus sama dengan role /api/me', () {
    final kini = DateTime(2026, 12, 19, 9);
    final cache = <String, dynamic>{
      '_cache_disimpan_pada': kini.millisecondsSinceEpoch,
      '_cache_token_sidiki': sidikToken('token-a'),
      'role': 'marketing',
    };
    expect(
        cacheOfflineValid(cache, 'token-a',
            sekarang: kini, peranDiharapkan: 'operasional'),
        isFalse);
    expect(
        cacheOfflineValid(cache, 'token-a',
            sekarang: kini, peranDiharapkan: 'marketing'),
        isTrue);
    // Peran belum diketahui (server tak terjangkau): role cache sah.
    expect(cacheOfflineValid(cache, 'token-a', sekarang: kini), isTrue);
  });

  test('Audit 19 Des M3: pencarian saring template, WA 0/62, total', () {
    final trips = [
      Trip('Open Trip Dufan', '20 Des 2026', 'Sukabumi', 335000, 50, 0, 0,
          id: 1),
      Trip('Template Dufan', '20 Des 2026', 'Sukabumi', 335000, 50, 0, 0,
          id: 2, isTemplate: true),
    ];
    final peserta = [
      Peserta('Sinta', '0859-3000-5544', 'Sukabumi', 'Instagram', 1, 0,
          335000, id: 7, tripId: 1),
    ];
    final dufan = hasilPencarianGlobalLengkap(
        peran: 'operasional', q: 'dufan', trips: trips,
        peserta: peserta, konten: const [], ide: const []);
    expect(dufan.hasil.map((h) => h.judul), ['Open Trip Dufan']);
    // WA dicari dengan awalan 62 / tanpa awalan tetap ketemu.
    for (final q in ['628593000', '08593000', '8593000', '0859-3000']) {
      final wa = hasilPencarianGlobalLengkap(
          peran: 'operasional', q: q, trips: trips,
          peserta: peserta, konten: const [], ide: const []);
      expect(wa.hasil.single.judul, 'Sinta', reason: q);
      expect(wa.hasil.single.pesertaId, 7);
    }
    // Total sebelum potong 60 dilaporkan untuk label UI.
    final banyak = [
      for (var i = 0; i < 65; i++)
        Peserta('Peserta $i', '08$i', 'Sukabumi', 'Instagram', 1, 0, 1),
    ];
    final terpotong = hasilPencarianGlobalLengkap(
        peran: 'operasional', q: 'peserta', trips: const [],
        peserta: banyak, konten: const [], ide: const []);
    expect(terpotong.hasil, hasLength(60));
    expect(terpotong.total, 65);
  });

  test('Audit 19 Des M1/M7: KPI server menang, strategi kosong', () {
    final kpi = ringkasanKpiMarketing(
      {
        'contents_posted': 7,
        'kpi': {'posted': 7, 'target_min': 20, 'target_max': 25,
            'remaining_to_min': 13},
        'views': 12345,
        'engagement': 678,
        'new_followers': 90,
      },
      terpostingLokal: 3,
      viewsLokal: 10,
      engagementLokal: 1,
      followerLokal: 0,
    );
    expect(kpi.terposting, 7); // bukan hitungan lokal 3
    expect(kpi.targetMin, 20);
    expect(kpi.targetMaks, 25);
    expect(kpi.kurang, 13);
    expect(kpi.views, 12345);
    expect(kpi.dariServer, isTrue);

    final cadangan = ringkasanKpiMarketing({},
        terpostingLokal: 3, viewsLokal: 10,
        engagementLokal: 1, followerLokal: 0);
    expect(cadangan.terposting, 3);
    expect(cadangan.targetMin, 20);
    expect(cadangan.kurang, 17);

    expect(strategiAdaIsi({}), isFalse);
    expect(strategiAdaIsi({'aneh': 1}), isFalse);
    expect(strategiAdaIsi({'this_week': {}}), isFalse);
    expect(strategiAdaIsi({'this_week': {'posted': 1}}), isTrue);
    expect(strategiAdaIsi({'hooks': [{'hook': 'x'}]}), isTrue);
  });

  testWidgets('Badge live sembunyi saat offline / ada kegagalan muat',
      (tester) async {
    addTearDown(() {
      dataDariCacheOffline = false;
      livePeringatan.clear();
    });
    dataDariCacheOffline = false;
    livePeringatan.clear();
    await tester.pumpWidget(
        MaterialApp(home: Scaffold(body: liveBadge())));
    expect(find.text('Data terbaru'), findsOneWidget);

    dataDariCacheOffline = true;
    await tester.pumpWidget(
        MaterialApp(home: Scaffold(body: liveBadge())));
    expect(find.text('Data terbaru'), findsNothing);

    dataDariCacheOffline = false;
    livePeringatan.add('Konten marketing gagal dimuat: server sibuk');
    await tester.pumpWidget(
        MaterialApp(home: Scaffold(body: liveBadge())));
    expect(find.text('Data terbaru'), findsNothing);
  });

  test('SOS: parsing aktif, label Admin, hak tangani/batalkan', () {
    final daftar = parseSosAktif({
      'sos': [
        {
          'id': 7,
          'name': 'Kang Asep',
          'username': 'asep',
          'role': 'tour_leader',
          'trip': 'Pangalengan',
          'message': 'Ban pecah',
          'lat': -7.1,
          'lng': '107,5',
          'accuracy': 12.4,
          'ago': 125,
          'created_at': '2026-12-29T10:00:00+07:00',
          'status': 'active',
          'whatsapp': '0812-3456-7890',
        },
        // Sudah ditangani/dibatalkan tidak boleh menyalakan alarm.
        {'id': 8, 'name': 'Selesai', 'username': 'risman',
         'status': 'acknowledged'},
        {'id': 9, 'name': 'Batal', 'username': 'sahrul',
         'status': 'cancelled'},
        'bukan map',
        {'id': 0, 'name': 'Tanpa id', 'status': 'active'},
      ],
    });
    expect(daftar, hasLength(1));
    final sos = daftar.single;
    expect(sos.name, 'Kang Asep');
    expect(sos.roleLabel, 'Tour Leader');
    expect(sos.lng, 107.5);
    expect(sos.agoTeks, '2 mnt lalu');
    expect(sos.milikSendiri('ASEP'), isTrue);
    expect(sos.bolehDibatalkanOleh('asep'), isTrue);
    expect(sos.bolehDibatalkanOleh('risman'), isFalse);
    expect(sos.bolehDibatalkanOleh(null), isFalse);
    expect(uriWaSos(sos).toString(), contains('wa.me/6281234567890'));
    expect(uriTeleponSos(sos).toString(), 'tel:+6281234567890');

    // Label tampil: operasional selalu Admin.
    expect(labelRoleSos('operasional'), 'Admin');
    expect(labelRoleSos('Admin'), 'Admin');
    expect(labelRoleSos('owner'), 'Owner');

    // Tangani (ack) hanya Owner/Admin; marketing/TL tidak bisa
    // mematikan alarm.
    expect(sosBolehTangani('owner'), isTrue);
    expect(sosBolehTangani('operasional'), isTrue);
    expect(sosBolehTangani('marketing'), isFalse);
    expect(sosBolehTangani('tour_leader'), isFalse);
    expect(sosBolehTangani(null), isFalse);

    expect(parseSosAktif({'sos': []}), isEmpty);
    expect(parseSosAktif(null), isEmpty);
    expect(parseSosAktif({'lain': 1}), isEmpty);
  });

  testWidgets('SOS: layar merah penerima tanpa tombol tutup/matikan',
      (tester) async {
    tester.view.physicalSize = const Size(900, 1700);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    addTearDown(() {
      SosDaruratManager.aktif.value = const [];
      SosDaruratManager.izin.value = null;
    });
    SosDaruratManager.aktif.value = [
      const SosDarurat(
        id: 7, name: 'Kang Asep', username: 'asep',
        roleMentah: 'tour_leader', trip: 'Pangalengan',
        message: 'Ban pecah', lat: -7.1, lng: 107.5,
        accuracy: 12, agoTeks: '2 mnt lalu', createdAt: '',
        status: 'active', whatsapp: '081234567890',
      ),
    ];
    Widget layar(String peran, String username) => MaterialApp(
          home: LayarSosDarurat(
            peran: () => peran,
            username: () => username,
            onTangani: (_) async {},
            onBatalkan: (_) async {},
            onLihatPeta: (_, __) {},
          ),
        );

    // Marketing penerima: tidak ada Tangani, tidak ada
    // Tutup/Batalkan; hanya peta/telepon/WA + menunggu.
    await tester.pumpWidget(layar('marketing', 'adminzahran'));
    expect(find.text('SOS DARURAT'), findsOneWidget);
    expect(find.text('Kang Asep'), findsOneWidget);
    expect(find.textContaining('tidak bisa'), findsWidgets);
    expect(find.textContaining('Sudah Ditangani'), findsNothing);
    expect(find.text('Batalkan SOS Saya'), findsNothing);
    expect(find.text('Tutup'), findsNothing);
    expect(find.text('Lihat Peta'), findsOneWidget);
    expect(find.text('Telepon'), findsOneWidget);
    expect(find.text('WhatsApp'), findsOneWidget);

    // Admin penerima: tombol Tangani tampil.
    await tester.pumpWidget(layar('operasional', 'adminsyifa'));
    expect(find.textContaining('Sudah Ditangani'), findsOneWidget);
    expect(find.text('Batalkan SOS Saya'), findsNothing);

    // Pengirim sendiri: tombol Batalkan, bukan Tangani.
    await tester.pumpWidget(layar('tour_leader', 'asep'));
    expect(find.text('Batalkan SOS Saya'), findsOneWidget);
    expect(find.textContaining('Sudah Ditangani'), findsNothing);
  });
}
