import 'package:flutter_test/flutter_test.dart';
import 'package:barokah_manifest/sharelock_baterai.dart';

// Tes logika murni hemat baterai adaptif Sharelock: diam vs
// bergerak vs SOS vs pengaturan Akurat. Tanpa GPS/jaringan —
// keputusan interval saja yang diuji di sini.

ModeKirimSharelock mode({
  PengaturanBateraiSharelock pengaturan =
      PengaturanBateraiSharelock.seimbang,
  bool sos = false,
  double? kecepatan = 0,
  double perpindahan = 0,
  Duration durasiDiam = Duration.zero,
}) =>
    tentukanModeKirim(
      pengaturan: pengaturan,
      sosAktifSendiri: sos,
      kecepatanMps: kecepatan,
      perpindahanDariJangkarMeter: perpindahan,
      durasiDiam: durasiDiam,
    );

bool boleh({
  PengaturanBateraiSharelock pengaturan =
      PengaturanBateraiSharelock.seimbang,
  bool sos = false,
  ModeKirimSharelock modeKirim = ModeKirimSharelock.live,
  Duration? jeda = const Duration(seconds: 10),
  double? jarak = 0,
  double? selisihAkurasi = 0,
  double? kecepatan = 0,
  bool paksa = false,
  bool gagal = false,
}) =>
    bolehKirimPosisi(
      pengaturan: pengaturan,
      sosAktifSendiri: sos,
      mode: modeKirim,
      jedaSejakPercobaanTerakhir: jeda,
      jarakDariTerkirimMeter: jarak,
      selisihAkurasiMeter: selisihAkurasi,
      kecepatanMps: kecepatan,
      paksa: paksa,
      percobaanTerakhirGagal: gagal,
    );

void main() {
  test('timestamp Sharelock adalah epoch milidetik, bukan ISO-8601', () {
    final sekarang = DateTime.utc(2027, 1, 1, 12, 0, 0, 123);
    final segar = sekarang.subtract(const Duration(seconds: 5));
    final basi = sekarang.subtract(const Duration(seconds: 30));
    expect(sharelockClientTimestampMs(segar, sekarang),
        segar.millisecondsSinceEpoch);
    expect(sharelockClientTimestampMs(basi, sekarang),
        sekarang.millisecondsSinceEpoch);
  });

  group('tentukanModeKirim', () {
    test('bergerak (kecepatan >=1 m/s) selalu live', () {
      expect(mode(kecepatan: 1, durasiDiam: const Duration(minutes: 10)),
          ModeKirimSharelock.live);
      expect(mode(kecepatan: 8), ModeKirimSharelock.live);
    });

    test('perpindahan >=20 m dari jangkar = bergerak, live', () {
      expect(
          mode(perpindahan: 20, durasiDiam: const Duration(minutes: 10)),
          ModeKirimSharelock.live);
      expect(mode(perpindahan: 150), ModeKirimSharelock.live);
    });

    test('diam terbukti 2,5 menit + <10 m + kecepatan rendah = hemat',
        () {
      expect(
          mode(
              kecepatan: 0.2,
              perpindahan: 6,
              durasiDiam: const Duration(seconds: 150)),
          ModeKirimSharelock.hemat);
      expect(
          mode(durasiDiam: const Duration(minutes: 30)),
          ModeKirimSharelock.hemat);
    });

    test('belum 2,5 menit diam tetap live (membuktikan diam)', () {
      expect(mode(durasiDiam: const Duration(seconds: 149)),
          ModeKirimSharelock.live);
      expect(mode(durasiDiam: const Duration(seconds: 30)),
          ModeKirimSharelock.live);
    });

    test('perpindahan 10–19 m atau kecepatan 0,5–0,9 belum hemat', () {
      expect(
          mode(perpindahan: 10, durasiDiam: const Duration(minutes: 10)),
          ModeKirimSharelock.live);
      expect(
          mode(
              kecepatan: 0.7,
              perpindahan: 3,
              durasiDiam: const Duration(minutes: 10)),
          ModeKirimSharelock.live);
    });

    test('kecepatan tidak valid (null) dijaga perpindahan jangkar', () {
      expect(mode(kecepatan: null, durasiDiam: durasiBuktiDiam),
          ModeKirimSharelock.hemat);
      expect(mode(kecepatan: null, perpindahan: 25),
          ModeKirimSharelock.live);
    });

    test('pengaturan Akurat tidak pernah hemat', () {
      expect(
          mode(
              pengaturan: PengaturanBateraiSharelock.akurat,
              durasiDiam: const Duration(hours: 2)),
          ModeKirimSharelock.live);
    });

    test('SOS sendiri mengabaikan hemat dan Akurat/Seimbang', () {
      expect(mode(sos: true, durasiDiam: const Duration(hours: 2)),
          ModeKirimSharelock.live);
      expect(
          mode(
              sos: true,
              pengaturan: PengaturanBateraiSharelock.akurat,
              durasiDiam: const Duration(hours: 2)),
          ModeKirimSharelock.live);
    });
  });

  group('konfigurasiGps', () {
    test('live bergerak: 5 m / 5 detik / akurasi maksimum', () {
      final k = konfigurasiGps(
          pengaturan: PengaturanBateraiSharelock.seimbang,
          sosAktifSendiri: false,
          mode: ModeKirimSharelock.live);
      expect(k.distanceFilterMeter, 5);
      expect(k.intervalDetik, 5);
      expect(k.akurasiMaksimum, isTrue);
    });

    test('hemat: 20 m / 30 detik / tanpa akurasi maksimum', () {
      final k = konfigurasiGps(
          pengaturan: PengaturanBateraiSharelock.seimbang,
          sosAktifSendiri: false,
          mode: ModeKirimSharelock.hemat);
      expect(k.distanceFilterMeter, 20);
      expect(k.intervalDetik, 30);
      expect(k.akurasiMaksimum, isFalse);
    });

    test('Akurat selalu maksimum walau mode hemat terlanjur', () {
      final k = konfigurasiGps(
          pengaturan: PengaturanBateraiSharelock.akurat,
          sosAktifSendiri: false,
          mode: ModeKirimSharelock.hemat);
      expect(k.intervalDetik, 5);
      expect(k.akurasiMaksimum, isTrue);
    });

    test('SOS: 3 m / 3 detik / akurasi maksimum', () {
      final k = konfigurasiGps(
          pengaturan: PengaturanBateraiSharelock.seimbang,
          sosAktifSendiri: true,
          mode: ModeKirimSharelock.hemat);
      expect(k.distanceFilterMeter, 3);
      expect(k.intervalDetik, 3);
      expect(k.akurasiMaksimum, isTrue);
    });
  });

  group('bolehKirimPosisi', () {
    test('kirim pertama / paksa selalu boleh', () {
      expect(boleh(jeda: null), isTrue);
      expect(boleh(jeda: const Duration(seconds: 1), paksa: true), isTrue);
    });

    test('bergerak live: kirim 5–10 detik, tidak lebih rapat', () {
      expect(
          boleh(
              jeda: const Duration(seconds: 4),
              jarak: 30,
              kecepatan: 3),
          isFalse);
      expect(
          boleh(
              jeda: const Duration(seconds: 5),
              jarak: 30,
              kecepatan: 3),
          isTrue);
      expect(
          boleh(
              jeda: const Duration(seconds: 10),
              jarak: 8,
              kecepatan: 0.8),
          isTrue);
    });

    test('posisi + akurasi praktis sama ditahan sampai heartbeat live',
        () {
      expect(boleh(jeda: const Duration(seconds: 10), jarak: 2), isFalse);
      expect(boleh(jeda: const Duration(seconds: 29), jarak: 2), isFalse);
      expect(boleh(jeda: const Duration(seconds: 30), jarak: 2), isTrue);
      // Akurasi berubah banyak = informasi baru, boleh lebih cepat.
      expect(
          boleh(
              jeda: const Duration(seconds: 10),
              jarak: 2,
              selisihAkurasi: 40),
          isTrue);
    });

    test('hemat: heartbeat 90 detik, posisi sama tidak dikirim', () {
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 89)),
          isFalse);
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 90)),
          isTrue);
    });

    test('hemat tapi gerakan terdeteksi: kirim segera', () {
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 10),
              jarak: 20),
          isTrue);
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 10),
              kecepatan: 1.2),
          isTrue);
    });

    test('SOS: kirim tiap 5 detik walau diam, gerak besar 3 detik', () {
      expect(boleh(sos: true, jeda: const Duration(seconds: 4)), isFalse);
      expect(boleh(sos: true, jeda: const Duration(seconds: 5)), isTrue);
      expect(
          boleh(sos: true, jeda: const Duration(seconds: 3), jarak: 12),
          isTrue);
    });

    test('Akurat: kirim tiap 5 detik walau posisi sama', () {
      expect(
          boleh(
              pengaturan: PengaturanBateraiSharelock.akurat,
              jeda: const Duration(seconds: 5)),
          isTrue);
      expect(
          boleh(
              pengaturan: PengaturanBateraiSharelock.akurat,
              jeda: const Duration(seconds: 4)),
          isFalse);
    });

    test('gagal kirim: coba lagi dipercepat, tidak membanjiri', () {
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 29),
              gagal: true),
          isFalse);
      expect(
          boleh(
              modeKirim: ModeKirimSharelock.hemat,
              jeda: const Duration(seconds: 30),
              gagal: true),
          isTrue);
      expect(boleh(jeda: const Duration(seconds: 10), gagal: true), isTrue);
      expect(
          boleh(sos: true, jeda: const Duration(seconds: 5), gagal: true),
          isTrue);
    });
  });

  group('pengaturan + payload', () {
    test('default Seimbang, nilai tersimpan dibaca apa adanya', () {
      expect(pengaturanBateraiDariTeks(null),
          PengaturanBateraiSharelock.seimbang);
      expect(pengaturanBateraiDariTeks(''),
          PengaturanBateraiSharelock.seimbang);
      expect(pengaturanBateraiDariTeks('aneh'),
          PengaturanBateraiSharelock.seimbang);
      expect(pengaturanBateraiDariTeks('akurat'),
          PengaturanBateraiSharelock.akurat);
      expect(teksPengaturanBaterai(PengaturanBateraiSharelock.seimbang),
          'seimbang');
      expect(teksPengaturanBaterai(PengaturanBateraiSharelock.akurat),
          'akurat');
    });

    test('client_mode live/hemat sesuai kontrak server', () {
      expect(ModeKirimSharelock.live.clientMode, 'live');
      expect(ModeKirimSharelock.hemat.clientMode, 'hemat');
    });

    test('koordinat dibulatkan 7 desimal', () {
      expect(bulatkanKoordinat(-6.927712345678), -6.9277123);
      expect(bulatkanKoordinat(106.93000004), 106.93);
    });

    test('heartbeat per keadaan', () {
      expect(
          intervalHeartbeat(
              pengaturan: PengaturanBateraiSharelock.seimbang,
              sosAktifSendiri: false,
              mode: ModeKirimSharelock.hemat),
          const Duration(seconds: 90));
      expect(
          intervalHeartbeat(
              pengaturan: PengaturanBateraiSharelock.seimbang,
              sosAktifSendiri: true,
              mode: ModeKirimSharelock.hemat),
          const Duration(seconds: 5));
    });
  });
}
