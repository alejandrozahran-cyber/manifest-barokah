// Logika hemat baterai adaptif Sharelock — fungsi murni Dart,
// tanpa Flutter/geolocator, supaya keputusan interval bisa dites
// unit (test/sharelock_baterai_test.dart) dan tidak tersebar di
// widget. sharelock_page.dart yang menjalankan keputusannya:
// restart stream GPS saat mode berubah + throttle kirim.
//
// Prinsip (permintaan pemilik: "biar ga boros batre walau live
// juga", tanpa mengorbankan akurasi saat bergerak/SOS):
// - Bergerak: mode live, GPS maksimum, kirim tiap 5–10 detik.
// - Diam terbukti (perpindahan <10 m dari jangkar + kecepatan
//   rendah selama 2,5 menit): mode hemat, GPS jauh lebih jarang,
//   kirim heartbeat 90 detik saja; status tetap nyala di server
//   (client_mode 'hemat'), pin + akurasi terakhir tetap tampil.
// - Bergerak lagi: naik ke live dan kirim segera pada sampel
//   pertama yang menunjukkan gerakan.
// - Posisi + akurasi praktis sama tidak dikirim ulang sebelum
//   heartbeat mode-nya jatuh tempo.
// - SOS aktif milik sendiri mengabaikan hemat sepenuhnya: GPS
//   frekuensi + akurasi maksimum, kirim sering, sampai SOS
//   ditangani Owner/Admin atau dibatalkan pengirim.
// - Pengaturan Akurat = selalu live maksimum (pilihan pengguna);
//   Seimbang (default) = adaptif di atas.
//
// Catatan jujur: angka di sini interval/jarak yang DIKONFIGURASI
// ke GPS dan jaringan. Persen penghematan baterai nyata tidak
// diklaim — tergantung chipset GPS, sinyal, dan ROM HP; harus
// diukur di HP lapangan sebelum disebut angka.

/// Pengaturan pengguna: Akurat (selalu maksimum) atau Seimbang
/// (adaptif, default). Disimpan di SharedPreferences oleh halaman.
enum PengaturanBateraiSharelock { akurat, seimbang }

/// Mode kirim saat ini; nilai [clientMode] dikirim ke server
/// sebagai field `client_mode` pada POST /api/sharelock/location
/// agar server tahu pengirim sedang hemat (bukan mati/basi).
enum ModeKirimSharelock { live, hemat }

extension ModeKirimSharelockTeks on ModeKirimSharelock {
  String get clientMode => switch (this) {
        ModeKirimSharelock.live => 'live',
        ModeKirimSharelock.hemat => 'hemat',
      };
}

/// Parse nilai SharedPreferences; tidak dikenal/kosong = Seimbang
/// (default adaptif, bukan diam-diam Akurat yang boros).
PengaturanBateraiSharelock pengaturanBateraiDariTeks(String? mentah) =>
    switch ((mentah ?? '').trim().toLowerCase()) {
      'akurat' => PengaturanBateraiSharelock.akurat,
      _ => PengaturanBateraiSharelock.seimbang,
    };

String teksPengaturanBaterai(PengaturanBateraiSharelock p) => switch (p) {
      PengaturanBateraiSharelock.akurat => 'akurat',
      PengaturanBateraiSharelock.seimbang => 'seimbang',
    };

// ---- Ambang keputusan (satu tempat, dites) ----

/// Kecepatan >= ini (m/s, ~3,6 km/jam) = bergerak.
const double ambangKecepatanBergerakMps = 1.0;

/// Kecepatan di bawah ini = rendah/diam untuk pembuktian hemat.
const double ambangKecepatanDiamMps = 0.5;

/// Perpindahan dari jangkar >= ini (m) = bergerak, naik live.
const double ambangPerpindahanBergerakMeter = 20;

/// Perpindahan dari jangkar harus di bawah ini (m) untuk diam.
const double ambangPerpindahanDiamMeter = 10;

/// Diam terbukti sesudah durasi ini tanpa gerakan (2,5 menit).
const Duration durasiBuktiDiam = Duration(seconds: 150);

/// Heartbeat kirim saat hemat: status tetap nyala, pin terakhir
/// tampil, tanpa membanjiri jaringan/GPS.
const Duration heartbeatHemat = Duration(seconds: 90);

/// Heartbeat kirim saat live tapi posisi praktis sama (masa
/// pembuktian diam): lebih jarang dari kirim bergerak, lebih
/// sering dari hemat karena mode belum terbukti diam.
const Duration heartbeatLiveDiam = Duration(seconds: 30);

/// Jeda kirim minimum saat bergerak/Akurat/SOS (kirim 5–10 dtk).
const Duration jedaKirimMinimumLive = Duration(seconds: 5);

/// Konfigurasi stream GPS untuk satu keadaan. [akurasiMaksimum]
/// true = LocationAccuracy.bestForNavigation; false =
/// LocationAccuracy.high (tetap GPS presisi, tanpa sensor
/// navigasi yang menyala terus) — hanya dipakai saat hemat.
class KonfigurasiGpsSharelock {
  final int distanceFilterMeter;
  final int intervalDetik;
  final bool akurasiMaksimum;

  const KonfigurasiGpsSharelock({
    required this.distanceFilterMeter,
    required this.intervalDetik,
    required this.akurasiMaksimum,
  });

  @override
  bool operator ==(Object other) =>
      other is KonfigurasiGpsSharelock &&
      other.distanceFilterMeter == distanceFilterMeter &&
      other.intervalDetik == intervalDetik &&
      other.akurasiMaksimum == akurasiMaksimum;

  @override
  int get hashCode =>
      Object.hash(distanceFilterMeter, intervalDetik, akurasiMaksimum);
}

/// Tentukan mode kirim dari keadaan terakhir.
///
/// Urutan prioritas: SOS sendiri > pengaturan Akurat > gerakan
/// terdeteksi > diam terbukti > live (masih membuktikan diam).
/// [kecepatanMps] null = GPS tidak memberi kecepatan yang valid;
/// diperlakukan sebagai rendah, perpindahan jangkar yang menjaga.
/// [durasiDiam] = waktu sejak gerakan terakhir terdeteksi
/// (kecepatan >= [ambangKecepatanDiamMps] atau perpindahan
/// >= [ambangPerpindahanDiamMeter] dari jangkar).
ModeKirimSharelock tentukanModeKirim({
  required PengaturanBateraiSharelock pengaturan,
  required bool sosAktifSendiri,
  required double? kecepatanMps,
  required double perpindahanDariJangkarMeter,
  required Duration durasiDiam,
}) {
  if (sosAktifSendiri) return ModeKirimSharelock.live;
  if (pengaturan == PengaturanBateraiSharelock.akurat) {
    return ModeKirimSharelock.live;
  }
  final kecepatan = kecepatanMps ?? 0;
  if (kecepatan >= ambangKecepatanBergerakMps ||
      perpindahanDariJangkarMeter >= ambangPerpindahanBergerakMeter) {
    return ModeKirimSharelock.live;
  }
  if (durasiDiam >= durasiBuktiDiam &&
      perpindahanDariJangkarMeter < ambangPerpindahanDiamMeter &&
      kecepatan < ambangKecepatanDiamMps) {
    return ModeKirimSharelock.hemat;
  }
  return ModeKirimSharelock.live;
}

/// Konfigurasi GPS per keadaan. Halaman me-restart stream HANYA
/// bila konfigurasi ini berubah (transisi mode/SOS/pengaturan),
/// bukan per sampel — restart per sampel membuat foreground
/// service berkedip dan fix GPS hilang berulang.
KonfigurasiGpsSharelock konfigurasiGps({
  required PengaturanBateraiSharelock pengaturan,
  required bool sosAktifSendiri,
  required ModeKirimSharelock mode,
}) {
  if (sosAktifSendiri) {
    // Darurat: frekuensi + akurasi maksimum, hemat diabaikan.
    return const KonfigurasiGpsSharelock(
        distanceFilterMeter: 3, intervalDetik: 3, akurasiMaksimum: true);
  }
  if (pengaturan == PengaturanBateraiSharelock.akurat) {
    return const KonfigurasiGpsSharelock(
        distanceFilterMeter: 5, intervalDetik: 5, akurasiMaksimum: true);
  }
  return switch (mode) {
    ModeKirimSharelock.live => const KonfigurasiGpsSharelock(
        distanceFilterMeter: 5, intervalDetik: 5, akurasiMaksimum: true),
    // Diam: sampel jarang + distanceFilter besar. Gerakan >=20 m
    // memicu sampel (iOS: distanceFilter; Android: interval 30 dtk
    // + jarak 20 m) lalu halaman naik live + kirim segera.
    // Heartbeat 90 detik dikirim timer dari posisi terakhir,
    // tidak menunggu sampel GPS baru.
    ModeKirimSharelock.hemat => const KonfigurasiGpsSharelock(
        distanceFilterMeter: 20, intervalDetik: 30, akurasiMaksimum: false),
  };
}

/// Posisi + akurasi praktis sama dengan kiriman terakhir:
/// bergeser <5 m dan akurasi berubah <=10 m. Kiriman seperti ini
/// tidak memberi informasi baru ke peta.
bool praktisSamaPosisi({
  required double? jarakDariTerkirimMeter,
  required double? selisihAkurasiMeter,
}) {
  if (jarakDariTerkirimMeter == null) return false;
  return jarakDariTerkirimMeter < 5 &&
      (selisihAkurasiMeter ?? 0).abs() <= 10;
}

/// Boleh kirim posisi sekarang?
///
/// [jedaSejakPercobaanTerakhir] null = belum pernah kirim (start).
/// [paksa] = transisi mode/SOS/pengaturan/start: kirim segera
/// agar server + UI langsung tahu keadaan baru.
/// [percobaanTerakhirGagal] = kiriman terakhir gagal jaringan:
/// coba lagi lebih cepat dari heartbeat (SOS 5 dtk, live/Akurat
/// 10 dtk, hemat 30 dtk) tapi tidak membanjiri saat server mati.
bool bolehKirimPosisi({
  required PengaturanBateraiSharelock pengaturan,
  required bool sosAktifSendiri,
  required ModeKirimSharelock mode,
  required Duration? jedaSejakPercobaanTerakhir,
  required double? jarakDariTerkirimMeter,
  required double? selisihAkurasiMeter,
  required double? kecepatanMps,
  bool paksa = false,
  bool percobaanTerakhirGagal = false,
}) {
  if (paksa || jedaSejakPercobaanTerakhir == null) return true;
  final jeda = jedaSejakPercobaanTerakhir;
  final jarak = jarakDariTerkirimMeter ?? 0;
  final kecepatan = kecepatanMps ?? 0;

  if (percobaanTerakhirGagal) {
    final jedaCobaLagi = sosAktifSendiri
        ? const Duration(seconds: 5)
        : mode == ModeKirimSharelock.hemat &&
                pengaturan == PengaturanBateraiSharelock.seimbang
            ? const Duration(seconds: 30)
            : const Duration(seconds: 10);
    if (jeda >= jedaCobaLagi) return true;
    // Belum waktunya coba lagi; gerakan besar tetap boleh lewat
    // aturan normal di bawah.
  }

  if (sosAktifSendiri) {
    return jeda >= jedaKirimMinimumLive ||
        (jeda >= const Duration(seconds: 3) && jarak >= 10);
  }
  if (pengaturan == PengaturanBateraiSharelock.akurat) {
    return jeda >= jedaKirimMinimumLive ||
        (jeda >= const Duration(seconds: 3) && jarak >= 25);
  }
  if (mode == ModeKirimSharelock.hemat) {
    // Gerakan terdeteksi dari sampel hemat: kirim segera (mode
    // sekalian naik live di halaman). Selain itu heartbeat saja.
    if (kecepatan >= ambangKecepatanBergerakMps ||
        jarak >= ambangPerpindahanBergerakMeter) {
      return true;
    }
    return jeda >= heartbeatHemat;
  }
  // Live (bergerak / membuktikan diam).
  if (praktisSamaPosisi(
      jarakDariTerkirimMeter: jarakDariTerkirimMeter,
      selisihAkurasiMeter: selisihAkurasiMeter)) {
    return jeda >= heartbeatLiveDiam;
  }
  return jeda >= jedaKirimMinimumLive &&
      (jarak >= 15 ||
          kecepatan >= ambangKecepatanBergerakMps ||
          jeda >= const Duration(seconds: 10));
}

/// Interval heartbeat kirim untuk teks UI / timer halaman.
Duration intervalHeartbeat({
  required PengaturanBateraiSharelock pengaturan,
  required bool sosAktifSendiri,
  required ModeKirimSharelock mode,
}) {
  if (sosAktifSendiri ||
      pengaturan == PengaturanBateraiSharelock.akurat) {
    return jedaKirimMinimumLive;
  }
  return mode == ModeKirimSharelock.hemat
      ? heartbeatHemat
      : heartbeatLiveDiam;
}

/// Bulatkan koordinat ke 7 desimal (~1 cm) untuk payload kecil;
/// presisi GPS HP jauh di atas itu, digit ekstra hanya sampah.
double bulatkanKoordinat(double nilai) =>
    double.parse(nilai.toStringAsFixed(7));

/// Kontrak API Sharelock: waktu GPS adalah integer epoch milidetik.
/// Heartbeat menggunakan waktu pengiriman bila fix berumur >=30 detik.
int sharelockClientTimestampMs(DateTime fix, DateTime sekarang) =>
    (sekarang.difference(fix) < const Duration(seconds: 30)
            ? fix
            : sekarang)
        .millisecondsSinceEpoch;
