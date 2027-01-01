import 'dart:async';
import 'dart:convert';
import 'dart:io' show Directory, File, SocketException, ZLibCodec, gzip;
import 'dart:typed_data' show BytesBuilder, Uint8List;
import 'dart:math' as math;
import 'dart:ui' show PlatformDispatcher;
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:image_picker/image_picker.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:share_plus/share_plus.dart';
import 'package:url_launcher/url_launcher.dart';
import 'fcm_sos.dart';
import 'import_preview.dart';
import 'laporan_tl_page.dart';
import 'login_view.dart';
import 'parity_pages.dart';
import 'personal_settings.dart';
import 'sharelock_page.dart';
import 'sharelock_session.dart';
import 'sos_darurat.dart';
import 'team_chat_page.dart';


// Barokah Manifest — Flutter, tema terang premium (latar putih/abu sangat
// muda, kartu putih, aksen Vivid Azure #00AAFF secukupnya; Zahran: jangan
// terlalu biru). Tanpa blur berat, ringan untuk HP RAM 4GB.
// Role: Admin saja. Bahasa Indonesia.
const azure = Color(0xFF00AAFF);
const azureDeep = Color(0xFF0077CC);
const navy = Color(0xFF06283D); // teks lembar denah/invoice & tombol gold
const gold = Color(0xFFFFBC11);
const ink = Color(0xFF12242E); // teks utama gelap di latar terang
const inkSoft = Color(0xFF5B7180); // teks pendukung
const paper = Color(0xFFF4F7FA); // latar layar
const lineSoft = Color(0xFFDCE7EF); // garis/border kartu & kolom
const goldText = Color(0xFF9A6B00); // gold yang terbaca sebagai teks/ikon
// Kombinasi warna artistik (aurora art) hanya untuk banner pengganti foto.
const artPink = Color(0xFFFF6EC7);
const artViolet = Color(0xFF7C5DFA);
const artCoral = Color(0xFFFF8A65);
const artTeal = Color(0xFF0A9D74);
const artCyan = Color(0xFF00E5FF);
const auroraGradient = LinearGradient(
  begin: Alignment.topLeft, end: Alignment.bottomRight,
  colors: [Color(0xFFE8F6FF), Color(0xFFFFF6DB), Color(0xFFEAF7F1), Color(0xFFF3EEFF)]);

/// Crash reporting LOKAL (tanpa layanan eksternal berbayar): error Flutter,
/// error async tak tertangkap, dan error platform dicatat ke log lokal
/// terbatas (maks 20, tanpa token/password) yang bisa dilihat/dibagikan
/// dari menu Lainnya -> Log Error Aplikasi untuk dikirim manual ke developer.
final logErrorMemori = <String>[];
int _generasiLogError = 0;
String _bersihkanLog(String t) => t
    .replaceAll(RegExp(r'Bearer\s+\S+'), 'Bearer [disembunyikan]')
    .replaceAll(
        RegExp(r'(password|token|secret)[^\s,;]*', caseSensitive: false),
        r'$1=[disembunyikan]');
void catatErrorLokal(String sumber, Object error, [StackTrace? stack]) {
  // Stack trace (beberapa baris teratas) ikut dicatat agar error bisa
  // ditelusuri, bukan hanya pesan; tetap disanitasi dari token/password.
  final jejak = stack == null
      ? ''
      : '\n${_bersihkanLog(stack.toString().split('\n').take(8).join('\n'))}';
  final baris = '${waktuWibTeks(DateTime.now())} [$sumber] '
      '${_bersihkanLog(error.toString())}$jejak';
  logErrorMemori.insert(0, baris.length > 1600 ? baris.substring(0, 1600) : baris);
  if (logErrorMemori.length > 20) logErrorMemori.removeRange(20, logErrorMemori.length);
  final generasi = _generasiLogError;
  unawaited(() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      // Log sudah dibersihkan (logout/ganti akun) selagi menulis:
      // baris sesi lama tidak boleh hidup lagi di akun berikutnya.
      if (generasi != _generasiLogError) return;
      final lama = prefs.getStringList('log_error_lokal') ?? const <String>[];
      if (generasi != _generasiLogError) return;
      await prefs.setStringList(
          'log_error_lokal', [baris.length > 1600 ? baris.substring(0, 1600) : baris, ...lama].take(20).toList());
    } catch (_) {}
  }());
}
/// Hapus log error lokal (memori + tersimpan): wajib saat logout /
/// ganti akun supaya catatan sesi sebelumnya tidak terbaca akun lain.
Future<void> hapusLogErrorLokal() async {
  _generasiLogError++;
  logErrorMemori.clear();
  try {
    await (await SharedPreferences.getInstance()).remove('log_error_lokal');
  } catch (_) {}
}
Future<List<String>> bacaLogErrorLokal() async {
  try {
    final prefs = await SharedPreferences.getInstance();
    final tersimpan = prefs.getStringList('log_error_lokal') ?? const <String>[];
    return {...logErrorMemori, ...tersimpan}.take(20).toList();
  } catch (_) {
    return List.of(logErrorMemori);
  }
}
void pasangPenangkapError() {
  FlutterError.onError = (detail) {
    catatErrorLokal('flutter', detail.exception, detail.stack);
    FlutterError.presentError(detail);
  };
  PlatformDispatcher.instance.onError = (error, stack) {
    catatErrorLokal('platform', error, stack);
    return true;
  };
}
void main() {
  WidgetsFlutterBinding.ensureInitialized();
  pasangPenangkapError();
  // FCM SOS: init Firebase + background handler sedini mungkin.
  // Aman gagal tanpa google-services.json (status "FCM belum
  // aktif", SOS lewat polling); tidak ditunggu agar layar login
  // tidak tertahan jaringan/Play Services.
  unawaited(FcmSos.inisialisasiAwal());
  runZonedGuarded(
    () => runApp(const BarokahManifestApp()),
    (error, stack) => catatErrorLokal('async', error, stack),
  );
}

/// Guard double-tap: aksi mutasi dengan kunci sama tidak jalan dua kali
/// bersamaan (ketukan kedua diabaikan sampai aksi pertama selesai).
final _aksiBerjalan = <String>{};
bool aksiSedangBerjalan(String kunci) => _aksiBerjalan.contains(kunci);
Future<T?> jagaSekali<T>(String kunci, Future<T> Function() aksi) async {
  if (!_aksiBerjalan.add(kunci)) return null;
  try {
    return await aksi();
  } finally {
    _aksiBerjalan.remove(kunci);
  }
}
String buatIdempotencyKey(String awalan) =>
    '$awalan-${DateTime.now().microsecondsSinceEpoch}-'
    '${math.Random.secure().nextInt(0x7fffffff).toRadixString(16)}';

/// Kunci idempotency stabil untuk satu form/dialog: retry dengan isi
/// yang SAMA memakai kunci yang sama (server bisa menolak dobel),
/// tetapi bila isi diubah setelah gagal, kunci baru dibuat (kunci lama
/// tidak boleh dipakai ulang untuk isi berbeda).
class KunciIdempotencyForm {
  String? _kunci;
  String? _sidikIsi;
  String untuk(String awalan, Map<String, dynamic> body) {
    final sidik = jsonEncode(body);
    if (_kunci == null || _sidikIsi != sidik) {
      _kunci = buatIdempotencyKey(awalan);
      _sidikIsi = sidik;
    }
    return _kunci!;
  }
}

/// Registry kunci idempotency yang bertahan melewati tutup-buka dialog:
/// retry aksi yang sama dengan ISI PENUH yang sama (mis. refund/pelunasan/
/// backup/hapus setelah respons hilang) memakai kunci yang sama sehingga
/// server bisa menolak dobel; isi berbeda mendapat kunci berbeda. Kunci
/// dilupakan setelah sukses, jadi aksi identik yang memang disengaja
/// berikutnya (mis. backup kedua) tetap jalan dengan kunci baru.
final _kunciIdemStabil = <String, String>{};
String _sidikIdem(String lingkup, Object? isi) =>
    '$lingkup|${jsonEncode(isi)}';
String kunciIdempotencyStabil(String lingkup, Object? isi) =>
    _kunciIdemStabil.putIfAbsent(
        _sidikIdem(lingkup, isi), () => buatIdempotencyKey(lingkup));
void lupakanKunciIdempotency(String lingkup, Object? isi) =>
    _kunciIdemStabil.remove(_sidikIdem(lingkup, isi));

/// Hapus (DELETE) dengan Idempotency-Key stabil per path: ketuk ulang
/// setelah respons hilang tidak menghapus dua kali di server yang
/// mendukungnya; kunci dilupakan setelah sukses.
Future<dynamic> hapusDenganIdempotency(String path) async {
  final kunci = kunciIdempotencyStabil('hapus', path);
  final r = await ApiClient.delete(path, idempotencyKey: kunci);
  lupakanKunciIdempotency('hapus', path);
  return r;
}

/// Sidik ringkas bytes (mis. gambar TTD) untuk kunci idempotency
/// tanpa menyalin seluruh base64 ke sidik isi.
String sidikBytes(List<int> bytes) {
  var h = 0xcbf29ce484222325;
  for (final b in bytes) {
    h ^= b;
    h = (h * 0x100000001b3) & 0xFFFFFFFFFFFFFFFF;
  }
  return '${bytes.length}-${h.toRadixString(16)}';
}

/// Normalisasi nomor WA ke format internasional 62 (wa.me menolak 08...).
String normalisasiWa(String mentah) {
  var d = mentah.replaceAll(RegExp(r'\D'), '');
  if (d.startsWith('00')) d = d.substring(2);
  if (d.startsWith('0')) {
    d = '62${d.substring(1)}';
  } else if (d.startsWith('8')) {
    d = '62$d';
  }
  return d;
}
Future<bool> bukaWa(String nomor, [String? teks]) async {
  final n = normalisasiWa(nomor);
  if (n.length < 9) return false;
  final uri = Uri.parse('https://wa.me/$n'
      '${teks == null || teks.isEmpty ? '' : '?text=${Uri.encodeComponent(teks)}'}');
  try {
    return await launchUrl(uri, mode: LaunchMode.externalApplication);
  } catch (_) {
    return false; // pemanggil wajib menampilkan pesan gagal ke admin
  }
}
/// Link wa.me dari server yang masih memakai 08... dinormalisasi ke 62...
String normalisasiLinkWa(String link) {
  final uri = Uri.tryParse(link);
  if (uri == null || uri.host != 'wa.me') return link;
  final nomor = normalisasiWa(uri.path.replaceAll('/', ''));
  if (nomor.isEmpty) return link;
  return uri.replace(path: '/$nomor').toString();
}
/// Allowlist link eksternal dari server: hanya https ke WhatsApp atau
/// server Barokah Manifest sendiri. Link/skema lain (http, intent,
/// host asing) ditolak, tidak dibuka diam-diam.
bool linkEksternalDiizinkan(String link) {
  final uri = Uri.tryParse(normalisasiLinkWa(link.trim()));
  if (uri == null || uri.scheme != 'https') return false;
  if (uri.userInfo.isNotEmpty) return false;
  if (uri.hasPort && uri.port != 443) return false;
  return const {
    'wa.me',
    'api.whatsapp.com',
    'manifest.barokahevent.com',
  }.contains(uri.host.toLowerCase());
}

Future<bool> bukaLinkEksternal(String link) async {
  if (link.trim().isEmpty || !linkEksternalDiizinkan(link)) return false;
  final uri = Uri.tryParse(normalisasiLinkWa(link.trim()));
  if (uri == null) return false;
  try {
    return await launchUrl(uri, mode: LaunchMode.externalApplication);
  } catch (_) {
    return false;
  }
}

/// Buka link WA dari server; bila link tidak valid/gagal dibuka,
/// FALLBACK ke nomor WA peserta/klien + teks (audit 46) — admin tidak
/// mentok hanya karena billing_link server rusak/host tidak diizinkan.
Future<bool> bukaWaDenganFallback({
  required String link,
  required String nomor,
  String? teks,
}) async {
  if (link.trim().isNotEmpty && await bukaLinkEksternal(link)) return true;
  if (nomor.trim().isNotEmpty) return bukaWa(nomor, teks);
  return false;
}

/// Allowlist gambar dari server (foto trip & tanda tangan): hanya https
/// dari host Barokah Manifest sendiri (signed URL TTD/foto memang dari
/// sana). URL lain tidak dimuat (mencegah pelacakan/SSRF dari data).
bool urlGambarDiizinkan(String? url) {
  if (url == null || url.trim().isEmpty) return false;
  final uri = Uri.tryParse(url.trim());
  if (uri == null || uri.scheme != 'https') return false;
  if (uri.userInfo.isNotEmpty) return false;
  if (uri.hasPort && uri.port != 443) return false;
  return uri.host.toLowerCase() == 'manifest.barokahevent.com';
}

/// Image.network yang hanya memuat URL allowlist; selain itu [cadangan].
Widget gambarServer(
  String? url, {
  double? height,
  double? width,
  int? cacheWidth,
  BoxFit? fit,
  required Widget cadangan,
}) {
  if (!urlGambarDiizinkan(url)) return cadangan;
  return Image.network(
    url!.trim(),
    height: height,
    width: width,
    cacheWidth: cacheWidth,
    fit: fit,
    errorBuilder: (_, __, ___) => cadangan,
  );
}

/// Fallback tanda tangan bila gambar TTD tidak ada/gagal dimuat:
/// garis tanda tangan + nama, bukan kotak kosong.
Widget fallbackTandaTangan(String nama) => SizedBox(
      height: 52,
      child: Column(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          if (nama.trim().isNotEmpty)
            Text(nama.trim(),
                style: const TextStyle(
                    fontSize: 15,
                    fontStyle: FontStyle.italic,
                    fontWeight: FontWeight.w600,
                    color: ink)),
          const SizedBox(height: 2),
          Container(width: 150, height: 1, color: inkSoft),
        ],
      ),
    );

class BarokahManifestApp extends StatelessWidget {
  const BarokahManifestApp({super.key});
  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'My Team Barokah',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        fontFamily: 'Poppins',
        colorScheme: ColorScheme.fromSeed(seedColor: azure, brightness: Brightness.light),
        scaffoldBackgroundColor: paper,
      ),
      navigatorKey: navigatorKey,
      home: const LoginScreen(),
    );
  }
}

/// Kunci navigasi global: dipakai untuk memaksa kembali ke login
/// saat server menjawab 401 (token kedaluwarsa/dicabut) dari layar mana pun.
final navigatorKey = GlobalKey<NavigatorState>();

/// Role akun yang login (dari server, login + GET /api/me):
/// 'marketing' = HANYA Digital Marketing (adminzahran);
/// 'operasional' = Admin (adminsyifa/Teh Syifa — label tampil
/// "Admin", bukan "Operasional");
/// 'owner' = OwnerBarokah, pantau Sharelock + laporan
/// pengeluaran TL di aplikasi;
/// 'tour_leader' = kru lapangan, Sharelock + laporan
/// pengeluaran mandiri di aplikasi.
/// Server tetap menegakkan role di API; ini hanya tampilan/muat data.
///
/// Fail-safe: belum login / role kosong / role tidak dikenal =
/// null, TIDAK PERNAH dianggap Admin. Layar hanya dibuka
/// setelah role valid dari server atau cache ber-role valid.
String? peranPengguna;

/// Username akun yang login (dari respons login / GET /api/me).
/// Dipakai SOS darurat untuk membedakan SOS sendiri (status
/// terkirim + tombol batalkan) dari SOS orang lain (alarm
/// menyala terus). Kosong pada login cache offline; manager SOS
/// meresolusinya sekali dari /api/me.
String? usernamePengguna;
int? _idAkunLaporanTl;
bool get hanyaMarketing => peranPengguna == 'marketing';
bool get hanyaOperasional => peranPengguna == 'operasional';
bool get hanyaOwner => peranPengguna == 'owner';
bool get hanyaTourLeader => peranPengguna == 'tour_leader';
bool get peranValid =>
    hanyaMarketing || hanyaOperasional || hanyaOwner || hanyaTourLeader;

/// Parse role mentah (trim + huruf kecil); di luar empat role sah
/// hasilnya null (tidak valid), bukan default Admin.
String? parsePeran(dynamic mentah) {
  final r = '${mentah ?? ''}'.trim().toLowerCase();
  return const {'marketing', 'operasional', 'owner', 'tour_leader'}
          .contains(r)
      ? r
      : null;
}

/// Label tampil role untuk semua teks UI. Nilai internal server
/// tetap 'operasional', yang tampil "Admin" (Teh Syifa itu Admin).
String labelPeranTampil(dynamic mentah) =>
    switch (parsePeran(mentah) ?? '${mentah ?? ''}'.trim().toLowerCase()) {
      'operasional' => 'Admin',
      'marketing' => 'Digital Marketing',
      'owner' => 'Owner',
      'tour_leader' => 'Tour Leader',
      _ => '—',
    };

/// Halaman Sharelock dengan akses API lewat ApiClient yang sama
/// (token Bearer + host terkunci); sharelock_page.dart tidak
/// mengimpor main.dart agar tidak circular.
Widget halamanSharelock(
        {bool dariTab = false, double? fokusLat, double? fokusLng}) =>
    SharelockPage(
      get: ApiClient.get,
      post: (path, body) => ApiClient.post(path, body),
      peranLabel: labelPeranTampil(peranPengguna),
      peran: peranPengguna,
      username: usernamePengguna,
      dariTab: dariTab,
      fokusLat: fokusLat,
      fokusLng: fokusLng,
    );

/// Layar laporan pengeluaran trip TL (callback ApiClient
/// yang sama, tanpa circular import).
Widget halamanLaporanTl({bool dariTab = false, String? tripAwal, String? tanggalAwal, int? reportIdAwal}) => LaporanTlPage(
      tripAwal: tripAwal, tanggalAwal: tanggalAwal, reportIdAwal: reportIdAwal,
      get: ApiClient.get,
      unduhFoto: ApiClient.downloadBytes,
      jurnal: JurnalKirimTl(_idAkunLaporanTl),
      penolakanPasti: (e) => e is ApiException &&
          const [401, 403, 404, 405, 422, 429].contains(e.statusCode),
      post: (path, body) => ApiClient.post(path, body),
      put: (path, body) => ApiClient.put(path, body),
      delete: (path) => ApiClient.delete(path),
      upload: (path,
              {required fields,
              required fileField,
              required fileBytes,
              required filename}) =>
          ApiClient.uploadMultipart(path,
              fields: fields,
              fileField: fileField,
              fileBytes: fileBytes,
              filename: filename),
      dariTab: dariTab,
    );

/// Layar paritas web (Paket/Elena, Harga Vendor, Buku Panduan,
/// Pantau kelola) di parity_pages.dart, callback ApiClient yang
/// sama + allowlist link eksternal yang sama. Role diteruskan
/// untuk tampilan; server menegakkan akses di API.
ParitasApi apiParitas() => ParitasApi(
      get: ApiClient.get,
      post: (path, body) => ApiClient.post(path, body,
          timeout: RegExp(r'^/api/packages/\d+/ai-image$').hasMatch(path)
              ? const Duration(seconds: 100) : null),
      put: (path, body) => ApiClient.put(path, body),
      delete: (path) => ApiClient.delete(path),
      bukaLink: bukaLinkEksternal,
      simpanPanduan: ApiClient.simpanPanduan,
      cetak: cetakDokumenParitas,
      unduh: ApiClient.downloadParitas,
      bagikanBerkas: bagikanBerkasParitas,
      peran: peranPengguna,
    );

/// Native Android print preview: only a successfully authenticated, bounded
/// HTML response is passed to Android. No token/browser URL is transferred.
Future<void> cetakDokumenParitas(String path, String namaDokumen) async {
  final token = await TokenStore.read();
  final role = peranPengguna;
  if (token.isEmpty) throw const ApiException('Belum login.');
  final bytes = await ApiClient.downloadParitas(path);
  if (await TokenStore.read() != token || peranPengguna != role) {
    throw const ApiException('Akun berubah. Cetak dibatalkan.');
  }
  final html = utf8.decode(bytes);
  final trimmed = html.trimLeft();
  final awal = trimmed.substring(0, math.min(trimmed.length, 20)).toLowerCase();
  if (!awal.startsWith('<!doctype html') && !awal.startsWith('<html')) {
    throw const ApiException('Dokumen cetak dari server tidak valid.');
  }
  await const MethodChannel('id.barokahtour.barokah_manifest/print')
      .invokeMethod<void>('html', {'html': html, 'name': namaDokumen});
}

/// Shares bytes selected by staff through the native system share dialog.
Future<void> bagikanBerkasParitas(
    Uint8List bytes, String namaFile, String mimeType) async {
  if (bytes.isEmpty) throw const ApiException('Berkas dari server kosong.');
  final result = await SharePlus.instance.share(ShareParams(files: [
    XFile.fromData(bytes, name: namaFile, mimeType: mimeType),
  ], fileNameOverrides: [namaFile]));
  if (result.status == ShareResultStatus.unavailable) {
    throw const ApiException('Menu berbagi tidak tersedia di perangkat ini.');
  }
}

/// Terapkan role dari payload user server. Role hilang/tidak
/// dikenal ME-RESET peran lama (bukan memakai sisa akun sebelumnya)
/// dan mengembalikan false supaya pemanggil menampilkan error
/// jelas, bukan masuk Shell dengan peran tebakan.
bool terapkanPeran(dynamic user) {
  peranPengguna = user is Map ? parsePeran(user['role']) : null;
  final u = user is Map ? '${user['username'] ?? ''}'.trim() : '';
  usernamePengguna = u.isEmpty ? null : u;
  _idAkunLaporanTl = user is Map ? int.tryParse("${user['id']}") : null;
  return peranValid;
}

const pesanPeranTidakValid =
    'Role akun ini tidak valid atau belum diatur di server, jadi '
    'akses ditolak. Hubungi admin untuk memperbaiki role akun, '
    'lalu login ulang.';

/// Data yang sedang tampil berasal dari cache offline (bukan server
/// live): badge "Data terbaru" wajib disembunyikan.
bool dataDariCacheOffline = false;

/// Peringatan degradasi: endpoint non-kritis yang gagal dimuat.
/// Ditampilkan sebagai banner jujur, bukan menggagalkan seluruh aplikasi.
final livePeringatan = <String>[];
/// Tambah peringatan degradasi tanpa duplikat (banner tidak berulang
/// berisi pesan yang sama dari reload bersamaan/berurutan).
void tambahPeringatan(String pesan) {
  if (!livePeringatan.contains(pesan)) livePeringatan.add(pesan);
}

/// Pengaturan invoice asli dari GET /api/invoice-settings.
/// Kosong + [invoiceSettingsDimuat] false = belum termuat (placeholder jujur,
/// bukan nilai karangan/hardcoded).
Map<String, String> liveInvoiceSettings = {};
bool invoiceSettingsDimuat = false;

/// Error API dengan jenis yang jelas agar pesan ke admin jujur:
/// 401 (kredensial/token), jaringan/timeout (server tak terjangkau),
/// atau error server lain dengan statusnya.
class ApiException implements Exception {
  final int? statusCode;
  final String message;
  final bool jaringan; // socket/timeout: server mati atau tak ada internet
  // Error per field dari respons 422 Laravel ({errors: {field: [pesan]}}),
  // dipertahankan agar pemanggil bisa membedakan konflik yang butuh
  // konfirmasi (confirm_shrink/confirm_overwrite) dari validasi biasa.
  final Map<String, List<String>> errors;
  const ApiException(this.message,
      {this.statusCode, this.jaringan = false, this.errors = const {}});
  bool get unauthorized => statusCode == 401;

  bool _mintaKonfirmasi(String field, String flag) =>
      statusCode == 422 &&
      ((errors[field]?.any((m) => m.contains(flag)) ?? false) ||
          message.contains('($flag)'));

  /// Backend menolak mengecilkan denah yang mengosongkan kursi terisi;
  /// kirim ulang PUT seat-map yang sama + confirm_shrink: true.
  bool get perluKonfirmasiShrink =>
      _mintaKonfirmasi('total_seats', 'confirm_shrink');

  /// Backend menolak menimpa kursi penghuni lain; kirim ulang
  /// PUT seat-map/seats/{no} yang sama + confirm_overwrite: true.
  bool get perluKonfirmasiOverwrite =>
      _mintaKonfirmasi('seat', 'confirm_overwrite');

  /// Pesan konflik spesifik untuk dialog konfirmasi, tanpa penanda
  /// flag teknis backend seperti "(confirm_shrink)".
  String pesanKonfirmasi(String field, String flag) {
    final spesifik =
        errors[field]?.where((m) => m.contains(flag)).firstOrNull ?? message;
    return spesifik
        .replaceAll(' ($flag)', '')
        .replaceAll('($flag)', '')
        .trim();
  }

  @override
  String toString() => message;
}

/// Penyimpanan token Bearer di secure storage (Android Keystore),
/// BUKAN SharedPreferences plaintext. Token lama di SharedPreferences
/// dimigrasikan sekali lalu dihapus dari plaintext.
class TokenStore {
  static const _key = 'barokah_manifest_token';
  static const _storage = FlutterSecureStorage(
    aOptions: AndroidOptions(encryptedSharedPreferences: true),
  );
  static String? _cache;
  static Future<String> read() async {
    if (_cache != null) return _cache!;
    try {
      var token = await _storage.read(key: _key) ?? '';
      final prefs = await SharedPreferences.getInstance();
      final lama = prefs.getString('token') ?? '';
      if (token.isEmpty && lama.isNotEmpty) {
        token = lama;
        await _storage.write(key: _key, value: token);
      }
      // Plaintext lama selalu dibersihkan, juga base_url bebas lama.
      if (prefs.containsKey('token')) await prefs.remove('token');
      if (prefs.containsKey('base_url')) await prefs.remove('base_url');
      _cache = token;
      return token;
    } catch (_) {
      // Secure storage tak tersedia (mis. unit test): anggap belum login.
      _cache = '';
      return '';
    }
  }
  static Future<void> write(String token) async {
    _cache = token;
    await _storage.write(key: _key, value: token);
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('token');
    await prefs.remove('base_url');
  }
  static Future<void> clear() async {
    _cache = '';
    try { await _storage.delete(key: _key); } catch (_) {}
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.remove('token');
      await prefs.remove('base_url');
    } catch (_) {}
  }
}

bool _sedangKeLogin = false;
/// Bersihkan SEMUA state global sesi (termasuk laporan marketing,
/// banner, dan registry idempotency) agar tidak terbawa antar-sesi/
/// antar-akun. Dipakai logout, 401 global, dan ganti password.
void bersihkanStateSesi() {
  unawaited(SharelockSession.instance.clear());
  peranPengguna = null;
  usernamePengguna = null;
  _idAkunLaporanTl = null;
  // Polling SOS berhenti + alarm/layar SOS lokal dibersihkan
  // (SOS di server tidak ikut dibatalkan).
  SosDaruratManager.berhenti();
  // Listener FCM sesi ini berhenti (token refresh/pesan tidak
  // memakai akun lama); pendaftaran token server dihapus di
  // ApiClient.logout sebelum token login dicabut.
  FcmSos.berhentiSesi();
  dataDariCacheOffline = false;
  _snapTerakhir = null;
  unawaited(hapusLogErrorLokal());
  liveTrips.clear(); livePeserta.clear(); liveReminder.clear();
  liveNotifikasi.clear(); liveKonten.clear(); liveIde.clear();
  liveMarketingReport = {}; liveStrategi = {};
  livePeringatan.clear();
  liveInvoiceSettings = {}; invoiceSettingsDimuat = false;
  _kunciIdemStabil.clear();
  // Widget layar utama ikut dibersihkan: sesudah logout/401 widget
  // hanya menampilkan ajakan login, bukan sisa data akun sebelumnya.
  // Jadwal notifikasi lokal akun lama juga dibatalkan.
  unawaited(perbaruiWidgetLayarUtama());
  unawaited(jadwalkanNotifikasiLokal());
  // Baseline notifikasi pembayaran akun lama ikut dibersihkan agar
  // akun berikutnya tidak mewarisi penanda "sudah ditampilkan".
  unawaited(hapusBaselineNotif());
}

/// Teks ringkasan widget layar utama Android, murni dari data yang
/// diberikan (mudah dites). Role menentukan isi secara ketat:
/// marketing HANYA ringkasan konten (data operasional tidak dibaca
/// sama sekali), operasional trip terdekat + belum lunas + H-5,
/// belum login/role tidak valid hanya ajakan login.
({String judul, String baris1, String baris2, String baris3}) teksWidgetDariData({
  required String? peran,
  required List<Trip> trips,
  required List<Peserta> peserta,
  required List<ReminderItem> reminder,
  required List<KontenLive> konten,
  required List<IdeLive> ide,
  required DateTime hariIni,
}) {
  const judul = 'My Team Barokah';
  if (peran == 'marketing') {
    final senin = DateTime(hariIni.year, hariIni.month, hariIni.day)
        .subtract(Duration(days: hariIni.weekday - 1));
    final mingguDepan = senin.add(const Duration(days: 7));
    bool mingguIni(DateTime? d) =>
        d != null && !d.isBefore(senin) && d.isBefore(mingguDepan);
    final terjadwal = konten
        .where((k) => k.status != 'Terposting' &&
            mingguIni(k.scheduledAt ?? k.jadwal))
        .length;
    final terposting = konten
        .where((k) => mingguIni(k.postedAt) ||
            (k.status == 'Terposting' && mingguIni(k.jadwal)))
        .length;
    final ideBelum = ide.where((i) => !i.dipakai).length;
    return (
      judul: judul,
      baris1: '🎯 Konten terjadwal minggu ini: $terjadwal',
      baris2: '✅ Sudah posting minggu ini: $terposting',
      baris3: '💡 Ide belum dipakai: $ideBelum',
    );
  }
  if (peran == 'owner' || peran == 'tour_leader') {
    return (
      judul: judul,
      baris1: '📍 Pantau Sharelock Lapangan',
      baris2: 'Ketuk untuk membuka peta posisi tim',
      baris3: '',
    );
  }
  if (peran == 'operasional') {
    final hari = DateTime(hariIni.year, hariIni.month, hariIni.day);
    Trip? terdekat;
    for (final t in trips) {
      final b = t.berangkat;
      if (b == null || t.isTemplate) continue;
      final tanggal = DateTime(b.year, b.month, b.day);
      if (tanggal.isBefore(hari)) continue;
      if (terdekat == null ||
          tanggal.isBefore(DateTime(terdekat.berangkat!.year,
              terdekat.berangkat!.month, terdekat.berangkat!.day))) {
        terdekat = t;
      }
    }
    final String baris1;
    if (terdekat == null) {
      baris1 = '✈ Belum ada trip terjadwal';
    } else {
      final b = terdekat.berangkat!;
      final selisih = DateTime(b.year, b.month, b.day).difference(hari).inDays;
      final h = selisih == 0 ? 'hari ini' : 'H-$selisih';
      baris1 = '✈ ${terdekat.nama} • ${terdekat.tanggal} ($h)';
    }
    final belumLunas = peserta.where((p) => !p.refund && p.sisaBayar > 0);
    final jumlahBelum = belumLunas.length;
    final totalSisa = belumLunas.fold<int>(0, (a, p) => a + p.sisaBayar);
    return (
      judul: judul,
      baris1: baris1,
      baris2: jumlahBelum == 0
          ? '✅ Semua peserta lunas'
          : '💰 $jumlahBelum peserta belum lunas • sisa ${rp(totalSisa)}',
      baris3: reminder.isEmpty
          ? '⏰ Tidak ada reminder H-5'
          : '⏰ Reminder H-5: ${reminder.length} peserta',
    );
  }
  return (
    judul: judul,
    baris1: 'Ketuk untuk login',
    baris2: '',
    baris3: '',
  );
}

const _kanalWidget =
    MethodChannel('id.barokahtour.barokah_manifest/widget');
const _kanalNotif =
    MethodChannel('id.barokahtour.barokah_manifest/notif');

/// Satu notifikasi lokal terjadwal (epoch milidetik UTC).
typedef JadwalNotif = ({int id, String judul, String isi, int epochMillis});

/// Jadwal notifikasi lokal dari data yang dimuat app, ketat per
/// role. Operasional: ringkasan reminder H-5 tiap 08.00 WIB selama
/// 3 pagi ke depan (diperbarui tiap app dibuka/data dimuat).
/// Marketing: pengingat 1 jam sebelum konten terjadwal (maks 20,
/// hanya 7 hari ke depan — sejalan umur maks batch di Kotlin)
/// + ringkasan konten hari ini tiap 08.00 WIB 3 pagi ke depan.
/// Tanpa Firebase/server push: jadwal dibuat dari data terakhir
/// yang dimuat, jadi pembayaran yang masuk saat app tertutup lama
/// baru ketahuan saat app dibuka lagi.
List<JadwalNotif> jadwalNotifDariData({
  required String? peran,
  required List<ReminderItem> reminder,
  required List<KontenLive> konten,
  required DateTime sekarangUtc,
}) {
  final hasil = <JadwalNotif>[];
  // 08.00 WIB = 01.00 UTC.
  DateTime pagiBerikutnya(int tambahHari) {
    var d = DateTime.utc(sekarangUtc.year, sekarangUtc.month,
        sekarangUtc.day, 1).add(Duration(days: tambahHari));
    if (!d.isAfter(sekarangUtc)) d = d.add(const Duration(days: 1));
    return d;
  }
  if (peran == 'operasional' && reminder.isNotEmpty) {
    // Tanpa nama peserta di notifikasi terjadwal (bisa terbaca di
    // lock screen / sudah basi saat bunyi): cukup jumlah + sisa.
    final totalSisa =
        reminder.fold<int>(0, (a, r) => a + r.peserta.sisaBayar);
    for (var i = 0; i < 3; i++) {
      hasil.add((
        id: 1000 + i,
        judul: '⏰ Reminder H-5 Manifest',
        isi: '${reminder.length} peserta belum lunas menjelang '
            'keberangkatan • total sisa ${rp(totalSisa)}. '
            'Ketuk untuk menagih via WA.',
        epochMillis: pagiBerikutnya(i).millisecondsSinceEpoch,
      ));
    }
  } else if (peran == 'marketing') {
    final terjadwal = konten
        .where((k) => k.status != 'Terposting' &&
            (k.scheduledAt ?? k.jadwal) != null)
        .toList()
      ..sort((a, b) => (a.scheduledAt ?? a.jadwal)!
          .compareTo(b.scheduledAt ?? b.jadwal!));
    var n = 0;
    for (final k in terjadwal) {
      if (n >= 20) break;
      // scheduledAt server dianggap WIB; ubah ke UTC untuk alarm.
      final waktuWib = k.scheduledAt ?? k.jadwal!;
      final ingatUtc = DateTime.utc(waktuWib.year, waktuWib.month,
              waktuWib.day, waktuWib.hour, waktuWib.minute)
          .subtract(const Duration(hours: 8)); // -7 WIB, -1 jam ingat
      if (!ingatUtc.isAfter(sekarangUtc)) continue;
      // Batas 7 hari ke depan (kurang toleransi 1 jam Kotlin):
      // batch jadwal kedaluwarsa bila dibuat >7 hari lalu, jadi
      // pengingat lebih jauh dari itu tidak akan pernah bunyi —
      // jangan dijadwalkan; akan ikut saat app dibuka lagi dan
      // jadwal dibuat ulang. Konten urut naik, sisanya lebih jauh.
      if (ingatUtc.isAfter(sekarangUtc
          .add(const Duration(days: 7))
          .subtract(const Duration(hours: 1)))) {
        break;
      }
      hasil.add((
        id: 2000 + n,
        judul: '🎯 Waktunya posting sebentar lagi',
        isi: '${k.judul} (${k.platform} • ${k.format}) terjadwal '
            '1 jam lagi. Siapkan caption-nya ya!',
        epochMillis: ingatUtc.millisecondsSinceEpoch,
      ));
      n++;
    }
    final hariIniWib = hariIniWibDari(sekarangUtc);
    final hariIni = terjadwal.where((k) {
      final d = k.scheduledAt ?? k.jadwal!;
      return d.year == hariIniWib.year && d.month == hariIniWib.month &&
          d.day == hariIniWib.day;
    }).length;
    if (hariIni > 0) {
      for (var i = 0; i < 3; i++) {
        hasil.add((
          id: 2100 + i,
          judul: '🎯 Konten hari ini',
          isi: i == 0
              ? 'Ada $hariIni konten terjadwal hari ini. '
                  'Jangan lupa posting ya!'
              : 'Cek Pusat Konten: ada konten yang menunggu diposting.',
          epochMillis: pagiBerikutnya(i).millisecondsSinceEpoch,
        ));
      }
    }
  }
  return hasil;
}

/// Tanggal hari ini menurut WIB dari instant UTC [sekarangUtc].
DateTime hariIniWibDari(DateTime sekarangUtc) {
  final w = sekarangUtc.toUtc().add(const Duration(hours: 7));
  return DateTime(w.year, w.month, w.day);
}

/// Antrian serial update widget + notifikasi (audit 19 Des H3):
/// reload/logout/login beruntun tidak saling menimpa di tengah jalan;
/// tiap tugas membaca state saat gilirannya tiba, jadi hasil akhir
/// selalu state paling baru.
Future<void> _antrianWidgetNotif = Future<void>.value();
Future<void> _antreWidgetNotif(Future<void> Function() tugas) {
  final hasil = _antrianWidgetNotif.then((_) => tugas());
  _antrianWidgetNotif = hasil.then((_) {}, onError: (_) {});
  return hasil;
}

const _awalanBaselineNotif = 'notif_terakhir_ditampilkan';

/// Hapus semua baseline notifikasi pembayaran (semua akun) + kunci
/// lama tanpa ikatan akun. Dipanggil saat logout/401/ganti akun.
Future<void> hapusBaselineNotif() => _antreWidgetNotif(() async {
      try {
        final prefs = await SharedPreferences.getInstance();
        for (final kunci in prefs.getKeys()) {
          if (kunci.startsWith(_awalanBaselineNotif)) {
            await prefs.remove(kunci);
          }
        }
      } catch (_) {}
    });

bool _izinNotifDimintaSesiIni = false;

/// Jadwalkan ulang semua notifikasi lokal + tampilkan notifikasi
/// pembayaran/peserta baru yang belum pernah ditampilkan di HP ini
/// (dari notifikasi admin server yang baru dimuat). Kegagalan
/// notifikasi tidak pernah menggagalkan aplikasi.
Future<void> jadwalkanNotifikasiLokal() =>
    _antreWidgetNotif(_jadwalkanNotifikasiLokalInternal);

Future<void> _jadwalkanNotifikasiLokalInternal() async {
  try {
    if (!peranValid) {
      await _kanalNotif.invokeMethod<void>('batalkanSemua');
      return;
    }
    // Izin notifikasi diminta SEKALI per instalasi (flag tersimpan),
    // bukan tiap reload: penolakan user tidak diganggu berulang.
    if (!_izinNotifDimintaSesiIni) {
      _izinNotifDimintaSesiIni = true;
      final prefsIzin = await SharedPreferences.getInstance();
      if (prefsIzin.getBool('izin_notif_diminta_v1') != true) {
        await prefsIzin.setBool('izin_notif_diminta_v1', true);
        await _kanalNotif.invokeMethod<void>('mintaIzin');
      }
    }
    final jadwal = jadwalNotifDariData(
      peran: peranPengguna,
      reminder: liveReminder,
      konten: liveKonten,
      sekarangUtc: DateTime.now().toUtc(),
    );
    await _kanalNotif.invokeMethod<void>('jadwalkan', [
      for (final j in jadwal)
        {'id': j.id, 'judul': j.judul, 'isi': j.isi,
         'epochMillis': j.epochMillis},
    ]);
    // Pembayaran/peserta baru (operasional saja): bandingkan id
    // notifikasi server terakhir yang sudah ditampilkan di HP ini.
    if (hanyaOperasional && liveNotifikasi.isNotEmpty) {
      final token = await TokenStore.read();
      if (token.isEmpty) return;
      final prefs = await SharedPreferences.getInstance();
      // Baseline terikat akun/token ini (audit 19 Des M4): akun lain
      // di HP yang sama mulai dari baseline sendiri, bukan warisan.
      // Kunci lama tanpa ikatan akun dibuang.
      await prefs.remove(_awalanBaselineNotif);
      final kunciBaseline = '${_awalanBaselineNotif}_${sidikToken(token)}';
      final terakhir = prefs.getInt(kunciBaseline) ?? -1;
      final maks = liveNotifikasi.map((n) => n.id).fold(0, math.max);
      if (terakhir >= 0 && maks > terakhir) {
        for (final n in liveNotifikasi
            .where((n) => n.id > terakhir && !n.dibaca)
            .take(3)) {
          await _kanalNotif.invokeMethod<void>('sekarang', {
            'id': 3000 + (n.id % 1000),
            'judul': n.jenis == 'pembayaran'
                ? '💰 Pembayaran baru masuk'
                : '🔔 ${n.judul}',
            'isi': n.isi,
          });
        }
      }
      // Pertama kali untuk akun ini: baseline saja, jangan spam lama.
      await prefs.setInt(kunciBaseline, maks);
    }
  } catch (_) {
    // Notifikasi opsional (mis. unit test / izin ditolak).
  }
}

/// Tulis ringkasan widget ke SharedPreferences (dibaca
/// ManifestWidgetProvider native) lalu minta widget menggambar
/// ulang. Kegagalan widget tidak pernah menggagalkan aplikasi.
Future<void> perbaruiWidgetLayarUtama() =>
    _antreWidgetNotif(_perbaruiWidgetLayarUtamaInternal);

Future<void> _perbaruiWidgetLayarUtamaInternal() async {
  try {
    final teks = teksWidgetDariData(
      peran: peranPengguna,
      trips: liveTrips,
      peserta: livePeserta,
      reminder: liveReminder,
      konten: liveKonten,
      ide: liveIde,
      hariIni: hariIniWib(),
    );
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('widget_judul', teks.judul);
    await prefs.setString('widget_baris1', teks.baris1);
    await prefs.setString('widget_baris2', teks.baris2);
    await prefs.setString('widget_baris3', teks.baris3);
    await prefs.setString('widget_kaki',
        'Diperbarui ${waktuIdWib(DateTime.now().toUtc().toIso8601String())}');
    // Timestamp epoch untuk native: widget >24 jam tanpa update
    // menampilkan ajakan buka aplikasi, bukan angka basi (H3).
    await prefs.setInt(
        'widget_diperbarui_pada', DateTime.now().millisecondsSinceEpoch);
    await _kanalWidget.invokeMethod<void>('refresh');
  } catch (_) {
    // Widget opsional (mis. unit test / platform tanpa widget).
  }
}
/// 401 global: hapus token lokal dan kembali ke layar login.
Future<void> paksaKeLogin() async {
  await SharelockSession.instance.clear();
  await TokenStore.clear();
  await hapusCache();
  bersihkanStateSesi();
  if (_sedangKeLogin) return;
  _sedangKeLogin = true;
  navigatorKey.currentState?.pushAndRemoveUntil(
      CupertinoPageRoute(builder: (_) => const LoginScreen()), (_) => false);
  Future<void>.delayed(const Duration(seconds: 2), () => _sedangKeLogin = false);
}

/// Klien API Barokah Manifest. Base URL DIKUNCI ke server produksi;
/// tidak ada field ganti URL bebas (mencegah token terkirim ke host lain).
/// Semua request divalidasi hanya ke host tersebut.
/// Endpoint (token Bearer, role Admin): POST /api/login, GET /api/me,
/// POST /api/logout, POST /api/change-password,
/// GET/POST /api/trips, PUT/DELETE /api/trips/{id},
/// GET/POST /api/trips/{id}/participants, PUT/DELETE /api/participants/{id},
/// POST /api/participants/{id}/payments, DELETE /api/payments/{id},
/// POST /api/participants/{id}/pay-off, /refund, /reschedule,
/// GET /api/participants/{id}/invoice,
/// POST /api/participants/{id}/invoice/issue,
/// GET/PUT /api/invoice-settings, GET/POST /api/invoice-signers,
/// GET/POST /api/manual-invoices, GET/PUT/DELETE /api/manual-invoices/{id},
/// GET/POST /api/estimates, PUT/DELETE /api/estimates/{id},
/// POST /api/estimates/{id}/convert,
/// GET/POST /api/purchase-orders, PUT/DELETE /api/purchase-orders/{id},
/// POST /api/purchase-orders/{id}/convert,
/// GET/POST /api/inventory-items, PUT/DELETE /api/inventory-items/{id},
/// POST /api/inventory-items/{id}/movements,
/// GET/POST /api/receipts, DELETE /api/receipts/{id},
/// PUT/DELETE /api/invoice-signers/{id}, POST /api/invoice-signers/{id}/default,
/// GET/PUT /api/trips/{id}/seat-map, PUT/DELETE .../seat-map/seats/{no},
/// POST .../seat-map/swap, POST .../seat-map/auto-fill,
/// POST /api/participants/{id}/seats, GET /api/reminders,
/// GET /api/reports/lead-sources, GET /api/trips/{id}/report,
/// POST /api/import, GET /api/backups, POST /api/backup,
/// GET /api/backups/{name}/download, GET /api/audit-log,
/// GET/POST/PUT/DELETE /api/marketing/*, GET/POST /api/participants/{id}/notes,
/// PUT/DELETE /api/notes/{id}, GET /api/notifications,
/// POST /api/notifications/{id}/read, POST /api/notifications/read-all.
class ApiClient {
  static const defaultBaseUrl = 'https://manifest.barokahevent.com';
  static const _host = 'manifest.barokahevent.com';
  static const _timeout = Duration(seconds: 20);

  /// URL terkunci; dipertahankan sebagai Future agar pemanggil lama jalan.
  static Future<String> baseUrl() async => defaultBaseUrl;

  static Uri _uri(String path) {
    final uri = Uri.parse('$defaultBaseUrl$path');
    if (uri.scheme != 'https' || uri.host != _host) {
      throw const ApiException('Alamat server tidak valid. Request dibatalkan demi keamanan token.');
    }
    return uri;
  }
  static Future<Map<String, String>> _headers() async {
    final token = await TokenStore.read();
    return {
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (token.isNotEmpty) 'Authorization': 'Bearer $token',
    };
  }
  /// Error per field dari body 422 Laravel: {errors: {field: [pesan]}}.
  static Map<String, List<String>> _errorFields(http.Response r) {
    try {
      final body = jsonDecode(r.body);
      if (body is Map && body['errors'] is Map) {
        final hasil = <String, List<String>>{};
        for (final entri in (body['errors'] as Map).entries) {
          final nilai = entri.value;
          final pesan = <String>[
            if (nilai is List)
              for (final m in nilai)
                if (m.toString().trim().isNotEmpty) m.toString().trim(),
            if (nilai is String && nilai.trim().isNotEmpty) nilai.trim(),
          ];
          if (pesan.isNotEmpty) hasil[entri.key.toString()] = pesan;
        }
        return hasil;
      }
    } catch (_) {}
    return const {};
  }

  static String _pesanError(http.Response r) {
    // Error field spesifik (422 errors map) DIDAHULUKAN: message
    // generik Laravel ("The given data was invalid.") tidak boleh
    // menutupi penyebab sebenarnya, mis. kursi sudah ditempati siapa
    // atau field mana yang salah format.
    final fields = _errorFields(r);
    if (fields.isNotEmpty) {
      final pesan = <String>[];
      for (final daftar in fields.values) {
        for (final m in daftar) {
          if (!pesan.contains(m)) pesan.add(m);
        }
      }
      if (pesan.isNotEmpty) {
        const maksTampil = 6;
        if (pesan.length <= maksTampil) return pesan.join('\n');
        return '${pesan.take(maksTampil).join('\n')}\n'
            '…dan ${pesan.length - maksTampil} error lain. '
            'Perbaiki yang di atas dulu, lalu coba lagi.';
      }
    }
    try {
      final body = jsonDecode(r.body);
      if (body is Map && body['message'] != null) {
        final pesan = body['message'].toString().trim();
        if (pesan.isNotEmpty) return pesan;
      }
    } catch (_) {}
    return 'Server menjawab ${r.statusCode}. Coba lagi nanti.';
  }
  static Future<dynamic> _kirim(String method, String path,
      [Map<String, dynamic>? body, String? idempotencyKey,
      Duration? timeout]) async {
    http.Response r;
    try {
      final headers = await _headers();
      if (idempotencyKey != null && idempotencyKey.isNotEmpty) {
        headers['Idempotency-Key'] = idempotencyKey;
      }
      final uri = _uri(path);
      r = await switch (method) {
        'PUT' => http.put(uri, headers: headers, body: jsonEncode(body ?? {})),
        // DELETE boleh membawa body JSON (mis. DELETE
        // /api/device-token {token}); tanpa body tetap seperti lama.
        'DELETE' => body == null
            ? http.delete(uri, headers: headers)
            : http.delete(uri, headers: headers, body: jsonEncode(body)),
        'POST' => http.post(uri, headers: headers, body: jsonEncode(body ?? {})),
        _ => http.get(uri, headers: headers),
      }.timeout(timeout ?? _timeout);
    } on TimeoutException {
      throw const ApiException(
          'Server tidak menjawab (timeout). Periksa koneksi internet, lalu coba lagi.',
          jaringan: true);
    } on SocketException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    } on http.ClientException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    }
    if (r.statusCode >= 400) {
      final pesan = r.statusCode == 401 && path == '/api/login'
          ? 'Username atau password salah.'
          : _pesanError(r);
      final e = ApiException(pesan,
          statusCode: r.statusCode, errors: _errorFields(r));
      // Token ditolak server di endpoint mana pun (selain login):
      // sesi berakhir -> bersihkan token dan kembali ke login.
      if (e.unauthorized && path != '/api/login') {
        unawaited(paksaKeLogin());
      }
      throw e;
    }
    if (r.body.trim().isEmpty) return <String, dynamic>{};
    try {
      return jsonDecode(r.body);
    } catch (_) {
      throw ApiException('Jawaban server tidak terbaca (bukan JSON).',
          statusCode: r.statusCode);
    }
  }
  static Future<dynamic> get(String path, {Duration? timeout}) =>
      _kirim('GET', path, null, null, timeout);
  static Future<dynamic> put(String path, Map<String, dynamic> body,
          {String? idempotencyKey}) =>
      _kirim('PUT', path, body, idempotencyKey);
  static Future<dynamic> post(String path, Map<String, dynamic> body,
          {String? idempotencyKey, Duration? timeout}) =>
      _kirim('POST', path, body, idempotencyKey, timeout);
  static Future<dynamic> delete(String path,
          {String? idempotencyKey, Map<String, dynamic>? body}) =>
      _kirim('DELETE', path, body, idempotencyKey);

  static Future<dynamic> postSharelockBound(String path, Map<String,dynamic> body, String boundToken) async {
    if (boundToken.isEmpty || await TokenStore.read()!=boundToken ||
      !const {'/api/sharelock/location','/api/sharelock/stop','/api/sharelock/extend'}.contains(path)) {
      throw const ApiException('Sesi Sharelock sudah berubah.',statusCode:401);
    }
    final client = http.Client();
    try {
      final req = http.Request('POST', _uri(path))..followRedirects=false
        ..headers.addAll({'Accept':'application/json','Content-Type':'application/json','Authorization':'Bearer $boundToken'})
        ..body=jsonEncode(body);
      final response = await http.Response.fromStream(await client.send(req).timeout(const Duration(seconds:12))).timeout(const Duration(seconds:12));
      if(await TokenStore.read()!=boundToken)throw const ApiException('Sesi Sharelock berubah.',statusCode:401);
      if(response.statusCode!=200){final e=ApiException(_pesanError(response),statusCode:response.statusCode);if(e.unauthorized)unawaited(paksaKeLogin());throw e;}
      return jsonDecode(response.body);
    } finally {client.close();}
  }

  /// View-once Snap must use POST and never pass through a cache/retry layer.
  static Future<Uint8List> openTeamSnap(String path) async {
    final token = await TokenStore.read();
    final client = http.Client();
    try {
      final req = http.Request('POST', _uri(path))..followRedirects = false
        ..headers.addAll(await _headers());
      final response = await client.send(req).timeout(const Duration(seconds: 30));
      final limit = 8 * 1024 * 1024;
      if ((response.contentLength ?? 0) > limit) throw const ApiException('Snap terlalu besar.');
      final buffer = BytesBuilder(copy: false);
      await for(final chunk in response.stream.timeout(const Duration(seconds: 30))) {
        if(buffer.length + chunk.length > limit) throw const ApiException('Snap terlalu besar.');
        buffer.add(chunk);
      }
      final bytes=buffer.takeBytes();
      if(response.statusCode != 200) {
        final e=ApiException(_pesanError(http.Response.bytes(bytes,response.statusCode,headers:response.headers)),statusCode:response.statusCode);
        if(e.unauthorized) unawaited(paksaKeLogin());
        throw e;
      }
      final mime=response.headers['content-type']?.split(';').first;
      if (!const {'image/jpeg','image/png','image/webp'}.contains(mime) || bytes.isEmpty || await TokenStore.read()!=token) {
        throw const ApiException('Snap tidak valid atau akun berubah.');
      }
      return bytes;
    } finally { client.close(); }
  }

  /// Unduh file biner (backup) dengan token Bearer yang sama.
  /// Host tetap terkunci lewat [_uri]; 401 memaksa kembali ke login.
  static Future<Uint8List> downloadBytes(String path) async {
    http.Response r;
    try {
      r = await http
          .get(_uri(path), headers: await _headers())
          .timeout(const Duration(seconds: 60));
    } on TimeoutException {
      throw const ApiException(
          'Unduhan timeout. Periksa koneksi internet, lalu coba lagi.',
          jaringan: true);
    } on SocketException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    } on http.ClientException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    }
    if (r.statusCode >= 400) {
      final e = ApiException(_pesanError(r),
          statusCode: r.statusCode, errors: _errorFields(r));
      if (e.unauthorized) unawaited(paksaKeLogin());
      throw e;
    }
    return r.bodyBytes;
  }

  /// Native exports: reject redirects and cap streaming bytes. The Bearer
  /// credential stays on the locked API host, never in document HTML/URL.
  static Future<Uint8List> downloadParitas(String path) async {
    if (!path.startsWith('/api/')) {
      throw const ApiException('Alamat unduhan bukan API Manifest.');
    }
    const maks = 24 * 1024 * 1024;
    final client = http.Client();
    try {
      final req = http.Request('GET', _uri(path))
        ..followRedirects = false
        ..headers.addAll(await _headers());
      final response = await client.send(req).timeout(const Duration(seconds: 60));
      if (response.statusCode >= 300 && response.statusCode < 400) {
        throw const ApiException('Pengalihan unduhan tidak diizinkan.');
      }
      if ((response.contentLength ?? 0) > maks) {
        throw const ApiException('Berkas terlalu besar (maksimal 24 MB).');
      }
      final buffer = BytesBuilder(copy: false);
      await for (final chunk in response.stream.timeout(const Duration(seconds: 60))) {
        if (buffer.length + chunk.length > maks) {
          throw const ApiException('Berkas terlalu besar (maksimal 24 MB).');
        }
        buffer.add(chunk);
      }
      final data = buffer.takeBytes();
      if (response.statusCode >= 400) {
        final r = http.Response.bytes(data, response.statusCode, headers: response.headers);
        final e = ApiException(_pesanError(r), statusCode: r.statusCode,
            errors: _errorFields(r));
        if (e.unauthorized) unawaited(paksaKeLogin());
        throw e;
      }
      if (data.isEmpty) throw const ApiException('Berkas dari server kosong.');
      return data;
    } on TimeoutException {
      throw const ApiException('Unduhan timeout. Coba lagi saat koneksi stabil.', jaringan: true);
    } on SocketException {
      throw const ApiException('Tidak bisa terhubung ke server.', jaringan: true);
    } on http.ClientException {
      throw const ApiException('Tidak bisa mengunduh dari server.', jaringan: true);
    } finally {
      client.close();
    }
  }

  /// Unduh file besar (backup) secara STREAMING ke file lokal: isi
  /// tidak dimuat penuh ke RAM HP 4GB. Host terkunci lewat [_uri].
  static Future<int> downloadKeFile(String path, File tujuan) async {
    final client = http.Client();
    try {
      final req = http.Request('GET', _uri(path))
        ..headers.addAll(await _headers());
      final streamed =
          await client.send(req).timeout(const Duration(seconds: 120));
      if (streamed.statusCode >= 400) {
        final potonganError = <int>[];
        try {
          await for (final potongan in streamed.stream) {
            potonganError.addAll(potongan);
            if (potonganError.length >= 64 * 1024) break;
          }
        } catch (_) {}
        final body = utf8.decode(
            potonganError.take(64 * 1024).toList(),
            allowMalformed: true);
        final responsError = http.Response(body, streamed.statusCode);
        final e = ApiException(_pesanError(responsError),
            statusCode: streamed.statusCode,
            errors: _errorFields(responsError));
        if (e.unauthorized) unawaited(paksaKeLogin());
        throw e;
      }
      var total = 0;
      final sink = tujuan.openWrite();
      try {
        await for (final potongan in streamed.stream
            .timeout(const Duration(seconds: 120))) {
          total += potongan.length;
          sink.add(potongan);
        }
        await sink.flush();
      } finally {
        await sink.close();
      }
      return total;
    } on TimeoutException {
      throw const ApiException(
          'Unduhan timeout. Periksa koneksi internet, lalu coba lagi.',
          jaringan: true);
    } on SocketException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    } on http.ClientException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    } finally {
      client.close();
    }
  }

  /// Simpan Buku Panduan: nested JSON jika tanpa foto, atau multipart
  /// POST + _method=PUT untuk PHP bila ada foto. Seluruh foto satu
  /// kiriman; kunci idempotency stabil pada retry payload yang sama.
  static Future<dynamic> simpanPanduan(
    String path,
    bool edit,
    Map<String, dynamic> body,
    List<GuidebookUpload> files,
  ) async {
    if (!RegExp(r'^/api/guidebooks(?:/[1-9][0-9]*)?$').hasMatch(path) ||
        edit != (path != '/api/guidebooks')) {
      throw const ApiException('Alamat buku panduan tidak valid.');
    }
    final validField = RegExp(r'^(?:cover_photo_[12]|bus_photo|hotel_photo|crew_photos\[[0-5]\])$');
    if (files.length > 10 ||
        files.map((f) => f.field).toSet().length != files.length ||
        files.any((f) => !validField.hasMatch(f.field) || f.bytes.isEmpty ||
            f.bytes.length > 5 * 1024 * 1024) ||
        files.fold<int>(0, (n, f) => n + f.bytes.length) > 16 * 1024 * 1024) {
      throw const ApiException('Foto buku panduan melampaui batas atau tidak valid.');
    }
    void pastikanTersimpan(dynamic hasil) {
      final id = int.tryParse('${isiParitas(hasil)['id'] ?? ''}') ?? 0;
      if (id <= 0 || (edit && path != '/api/guidebooks/$id')) {
        throw const ApiException('Simpan belum terkonfirmasi. Periksa daftar panduan sebelum mencoba lagi.');
      }
    }
    // Campurkan sidik foto, bukan byte foto, ke registry kunci retry.
    final identitas = {
      'path': path,
      'edit': edit,
      'body': body,
      'files': [
        for (final f in files)
          [f.field, f.filename, sidikBytes(f.bytes)],
      ],
    };
    final kunci = kunciIdempotencyStabil('guidebook', identitas);
    if (files.isEmpty) {
      final hasil = edit
          ? await put(path, body, idempotencyKey: kunci)
          : await post(path, body, idempotencyKey: kunci);
      pastikanTersimpan(hasil);
      lupakanKunciIdempotency('guidebook', identitas);
      return hasil;
    }
    http.Response r;
    try {
      final token = await TokenStore.read();
      final req = http.MultipartRequest('POST', _uri(path))
        ..headers['Accept'] = 'application/json'
        ..headers['Idempotency-Key'] = kunci
        ..followRedirects = false
        ..fields.addAll(guidebookMultipartFields(body, edit: edit));
      if (token.isNotEmpty) {
        req.headers['Authorization'] = 'Bearer $token';
      }
      for (final file in files) {
        req.files.add(http.MultipartFile.fromBytes(
          file.field, file.bytes, filename: file.filename,
        ));
      }
      final streamed = await req.send().timeout(const Duration(seconds: 90));
      r = await http.Response.fromStream(streamed)
          .timeout(const Duration(seconds: 90));
    } on TimeoutException {
      throw const ApiException('Upload timeout. Periksa koneksi, lalu coba lagi.',
          jaringan: true);
    } on SocketException {
      throw const ApiException('Tidak bisa terhubung ke server.', jaringan: true);
    } on http.ClientException {
      throw const ApiException('Tidak bisa terhubung ke server.', jaringan: true);
    }
    if (r.statusCode < 200 || r.statusCode >= 300) {
      final e = ApiException(_pesanError(r),
          statusCode: r.statusCode, errors: _errorFields(r));
      if (e.unauthorized) unawaited(paksaKeLogin());
      throw e;
    }
    try {
      final hasil = jsonDecode(r.body);
      pastikanTersimpan(hasil);
      lupakanKunciIdempotency('guidebook', identitas);
      return hasil;
    } on ApiException {
      rethrow;
    } catch (_) {
      throw ApiException('Jawaban simpan tidak terbaca. Periksa daftar panduan.',
          statusCode: r.statusCode);
    }
  }

  /// Upload multipart (gambar TTD penanda tangan). Host terkunci lewat
  /// [_uri], token Bearer sama; edit signer dikirim POST + _method=PUT
  /// karena PHP tidak mem-parsing multipart pada PUT murni.
  static Future<dynamic> uploadMultipart(
    String path, {
    required Map<String, String> fields,
    required String fileField,
    required Uint8List fileBytes,
    required String filename,
    String? idempotencyKey,
    bool rejectRedirects = false,
  }) async {
    http.Response r;
    try {
      final token = await TokenStore.read();
      final req = http.MultipartRequest('POST', _uri(path))
        ..followRedirects = !rejectRedirects
        ..headers['Accept'] = 'application/json'
        ..fields.addAll(fields)
        ..files.add(http.MultipartFile.fromBytes(fileField, fileBytes,
            filename: filename));
      if (token.isNotEmpty) {
        req.headers['Authorization'] = 'Bearer $token';
      }
      if (idempotencyKey != null && idempotencyKey.isNotEmpty) {
        req.headers['Idempotency-Key'] = idempotencyKey;
      }
      final streamed = await req.send().timeout(const Duration(seconds: 60));
      r = await http.Response.fromStream(streamed).timeout(const Duration(seconds: 60));
    } on TimeoutException {
      throw const ApiException(
          'Upload timeout. Periksa koneksi internet, lalu coba lagi.',
          jaringan: true);
    } on SocketException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    } on http.ClientException {
      throw const ApiException(
          'Tidak bisa terhubung ke server. Periksa koneksi internet atau server sedang mati.',
          jaringan: true);
    }
    if (r.statusCode >= 400 || (rejectRedirects && r.statusCode >= 300)) {
      final e = ApiException(_pesanError(r),
          statusCode: r.statusCode, errors: _errorFields(r));
      if (e.unauthorized) unawaited(paksaKeLogin());
      throw e;
    }
    if (r.body.trim().isEmpty) return <String, dynamic>{};
    try {
      return jsonDecode(r.body);
    } catch (_) {
      throw ApiException('Jawaban server tidak terbaca (bukan JSON).',
          statusCode: r.statusCode);
    }
  }

  /// Logout: revoke token di server, lalu hapus token lokal.
  /// Mengembalikan true bila server mengonfirmasi token dicabut; false
  /// bila offline/server gagal — token lokal tetap dihapus, tetapi token
  /// di server MUNGKIN masih hidup sampai kedaluwarsa/dicabut, dan
  /// pemanggil wajib menyampaikan itu jujur ke admin.
  static Future<bool> logout() async {
    // Explicit logout stops GPS before forgetting the account/token.
    try { await SharelockSession.instance.stop(); } catch (_) {}
    await SharelockSession.instance.clear();
    // Hapus pendaftaran token FCM perangkat ini DULU, selagi
    // token login masih berlaku untuk DELETE /api/device-token.
    // Gagal/offline tidak memblokir logout (ditangani di FcmSos).
    await FcmSos.hapusTokenDariServer(
        (path, body) => delete(path, body: body));
    var tercabutDiServer = false;
    try {
      await post('/api/logout', {});
      tercabutDiServer = true;
    } catch (_) {
      tercabutDiServer = false;
    }
    await TokenStore.clear();
    return tercabutDiServer;
  }
}

// ---------- Model data asli dari API server live ----------
class Trip {
  final int id;
  final String nama, tanggal, tujuan;
  final int harga, kuota, terisi, uangMasuk;
  final String? photoUrl; // foto event/trip dari server (photo_url API)
  final DateTime? berangkat; // departure_date asli, untuk hitung H-x
  final String meetingPoints, notes; // nilai mentah server untuk form edit
  final int totalTagihan, belumTerbayar;
  final String destination; // tujuan asli server (bukan titik kumpul)
  final bool isTemplate;
  const Trip(this.nama, this.tanggal, this.tujuan, this.harga, this.kuota, this.terisi, this.uangMasuk,
      {this.id = 0, this.photoUrl, this.berangkat,
       this.meetingPoints = '', this.notes = '',
       this.totalTagihan = 0, this.belumTerbayar = 0,
       this.destination = '', this.isTemplate = false});
  int get sisa => kuota - terisi < 0 ? 0 : kuota - terisi;
}
/// Satu pembayaran peserta (payments[] dari API), untuk riwayat + hapus.
class Pembayaran {
  final int id, jumlah;
  final String tanggal, metode, catatan;
  const Pembayaran(this.id, this.jumlah, this.tanggal, this.metode, this.catatan);
}
/// Catatan bebas per peserta: permintaan khusus, alergi, janji pelunasan.
/// Tersambung ke API /api/participants/{id}/notes di server live.
class CatatanPeserta {
  int id;
  String isi;
  bool penting;
  CatatanPeserta(this.isi, {this.id = 0, this.penting = false});
}
/// Notifikasi admin di dalam aplikasi. Push HP saat aplikasi tertutup
/// butuh server online + FCM/APNs, belum termasuk.
String? tujuanNotifikasiNative({required String? role, required String type,
    required int tripId, required int participantId, bool tripDeleted = false,
    bool participantDeleted = false}) {
  if (!const {'operasional', 'owner', 'marketing'}.contains(role) || tripDeleted) return null;
  if (type == 'sos') return 'pantau';
  if (type == 'sharelock_started') return 'sharelock';
  if (role == 'marketing') return null;
  if (type == 'reminder_h5') return 'reminder';
  if (const {'peserta_baru', 'pembayaran'}.contains(type)) {
    if (participantId > 0 && !participantDeleted) return 'participant';
    if (tripId > 0) return 'trip';
  }
  return null;
}

class NotifikasiAdmin {
  final int id;
  final String jenis, judul, isi, waktu; // peserta_baru | pembayaran | reminder_h5
  bool dibaca;
  final int participantId, tripId; // tujuan ketukan notifikasi
  final String url;
  final bool tripDeleted, participantDeleted;
  NotifikasiAdmin(this.jenis, this.judul, this.isi, this.waktu,
      {this.id = 0, this.dibaca = false, this.participantId = 0,
       this.tripId = 0, this.url = '', this.tripDeleted = false,
       this.participantDeleted = false});
  String get label => switch (jenis) {
    'peserta_baru' => 'Peserta Baru', 'pembayaran' => 'Pembayaran Masuk',
    'reminder_h5' => 'Reminder H-5', 'sos' => 'SOS',
    'sharelock_started' => 'Sharelock', _ => 'Notifikasi',
  };
  IconData get ikon => jenis == 'peserta_baru'
      ? CupertinoIcons.person_add_solid
      : (jenis == 'pembayaran'
          ? CupertinoIcons.money_dollar_circle_fill
          : CupertinoIcons.bell_fill);
  Color get warna => jenis == 'peserta_baru'
      ? artTeal
      : (jenis == 'pembayaran' ? goldText : const Color(0xFFD63A55));
}
final liveNotifikasi = <NotifikasiAdmin>[];
int get notifikasiBelumDibaca => liveNotifikasi.where((n) => !n.dibaca).length;
class Peserta {
  final int id, tripId;
  final String nama, wa, titik, sumber, tripNama, tripTanggal;
  // dibayar = terbayar BERSIH (net_paid server: pembayaran dikurangi
  // refund kumulatif/historis), BUKAN total_paid kotor. Sisa, batas
  // refund, invoice, dan laporan uang masuk semua memakai angka ini.
  final int jumlah, dibayar, total;
  final String invoiceText, billingLink;
  final String statusServer; // status API: Belum DP|Sudah DP|Lunas|Refund
  final bool refund;
  final String invoiceNumber, invoiceIssuedBy, invoiceSignerName, invoiceSignatureUrl;
  final String invoiceIssuedAt; // tanggal invoice diterbitkan (server)
  final DateTime? berangkat;
  List<int> kursi = [];
  List<CatatanPeserta> catatan;
  final List<Pembayaran> pembayaran;
  final int refundAmount;
  final String refundNote, refundAt, riwayatReschedule;
  final String invoiceCustomDescription, invoiceCustomTerms, invoiceDueDate;
  Peserta(this.nama, this.wa, this.titik, this.sumber, this.jumlah, this.dibayar, this.total,
      {this.id = 0, this.tripId = 0, this.tripNama = '', this.tripTanggal = '',
       this.invoiceText = '', this.billingLink = '',
       this.statusServer = '', this.refund = false,
       this.invoiceNumber = '', this.invoiceIssuedBy = '',
       this.invoiceSignerName = '', this.invoiceSignatureUrl = '',
       this.invoiceIssuedAt = '',
       this.berangkat, this.refundAmount = 0,
       this.refundNote = '', this.refundAt = '', this.riwayatReschedule = '',
       this.invoiceCustomDescription = '', this.invoiceCustomTerms = '',
       this.invoiceDueDate = '',
       List<int>? kursi, List<CatatanPeserta>? catatan,
       List<Pembayaran>? pembayaran})
      : kursi = kursi ?? [], catatan = catatan ?? [],
        pembayaran = pembayaran ?? [];
  int get catatanPenting => catatan.where((c) => c.penting).length;
  String get status => refund
      ? 'Refund'
      : (statusServer.isNotEmpty
          ? statusServer
          : (dibayar <= 0 ? 'Belum DP' : (dibayar >= total ? 'Lunas' : 'Sudah DP')));
  Color get statusColor => status == 'Lunas'
      ? artTeal
      : (status == 'Sudah DP'
          ? goldText
          : (status == 'Refund' ? const Color(0xFF607D8B) : const Color(0xFFD63A55)));
  int get sisaBayar => refund ? 0 : (total - dibayar < 0 ? 0 : total - dibayar);
  /// Hari menuju keberangkatan dari tanggal asli (negatif = sudah lewat).
  int? get hariKeBerangkat {
    final d = berangkat;
    if (d == null) return null;
    final now = hariIniWib();
    return DateTime(d.year, d.month, d.day)
        .difference(DateTime(now.year, now.month, now.day)).inDays;
  }
}
final liveTrips = <Trip>[];
final livePeserta = <Peserta>[];
/// Satu baris reminder H-5: peserta + sisa hari ASLI dari server/tanggal.
class ReminderItem {
  final Peserta peserta;
  final int daysLeft;
  final String billingLink;
  const ReminderItem(this.peserta, this.daysLeft, {this.billingLink = ''});
  String get bucket => 'H-$daysLeft';
}
final liveReminder = <ReminderItem>[];
Map<String, dynamic> liveMarketingReport = {};
Map<String, dynamic> liveStrategi = {};

/// Angka utuh dari respons API, toleran bentuk server yang beda-beda
/// (audit 19 Des M7): num, string polos "345000", desimal server
/// "345000.00" / "345000,00", dan ribuan Indonesia "345.000" /
/// "1.500.000" semua jadi 345000/1500000. Desimal bukan-nol dipotong
/// ke bawah (sama seperti num.toInt). Eksponen/teks sampah = 0,
/// tidak pernah ditebak jadi angka lain.
int _angka(dynamic v) {
  if (v is bool) return v ? 1 : 0;
  if (v is num) {
    if (!v.isFinite) return 0;
    return v.clamp(-9007199254740991, 9007199254740991).toInt();
  }
  if (v is! String) return 0;
  var t = v.trim().replaceAll(' ', '');
  if (t.toLowerCase().startsWith('rp')) t = t.substring(2);
  if (t.isEmpty) return 0;
  final negatif = t.startsWith('-');
  if (negatif || t.startsWith('+')) t = t.substring(1);
  int? hasil;
  if (RegExp(r'^\d+$').hasMatch(t)) {
    hasil = int.tryParse(t);
  } else if (RegExp(r'^\d{1,3}(\.\d{3})+([,]\d+)?$').hasMatch(t)) {
    // Ribuan Indonesia: 345.000 / 1.500.000,50 -> bagian utuhnya.
    hasil = int.tryParse(t.split(',').first.replaceAll('.', ''));
  } else if (RegExp(r'^\d+[.,]\d+$').hasMatch(t)) {
    // Desimal server: 345000.00 / 345000,50 -> 345000.
    hasil = int.tryParse(RegExp(r'^(\d+)[.,]').firstMatch(t)!.group(1)!);
  }
  if (hasil == null) return 0;
  final dibatasi = hasil.clamp(0, 9007199254740991);
  return negatif ? -dibatasi : dibatasi;
}

/// Versi publik [_angka] agar bisa dites unit (nama privat tidak
/// bisa diakses dari test).
int angkaDariApi(dynamic v) => _angka(v);

/// Bool dari respons API: true, 1, "1", dan "true" dianggap benar;
/// sisanya (false, 0, "0", null, teks lain) salah. Server/MySQL
/// kadang mengirim tinyint 1/0, bukan bool JSON.
bool boolDariApi(dynamic v) {
  if (v is bool) return v;
  if (v is num) return v == 1;
  if (v is String) {
    final t = v.trim().toLowerCase();
    return t == '1' || t == 'true';
  }
  return false;
}
String _teks(dynamic v) => (v ?? '').toString();
const _bulanId = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
/// Konversi ke WIB (UTC+7) bila teks punya zona waktu eksplisit
/// (Z / +07:00 / -05:00 dst). Tanggal polos / datetime naive server
/// dianggap sudah WIB dan tidak digeser. HP di zona lain tetap
/// menampilkan tanggal WIB yang benar (audit 53).
DateTime? _keWib(dynamic v) {
  final teks = _teks(v).trim();
  if (teks.isEmpty) return null;
  final d = DateTime.tryParse(teks);
  if (d == null) return null;
  final punyaZona = RegExp(r'(Z|[+-]\d{2}:?\d{2})$', caseSensitive: false)
      .hasMatch(teks);
  if (!punyaZona) return d;
  return d.toUtc().add(const Duration(hours: 7));
}
String _tanggalId(dynamic v) {
  final d = _keWib(v);
  if (d == null) return _teks(v);
  return '${d.day} ${_bulanId[d.month - 1]} ${d.year}';
}
/// Tanggal + jam WIB, mis. "18 Des 2026 10.06 WIB" (token/log).
String waktuIdWib(dynamic v) {
  final teks = _teks(v).trim();
  final d = _keWib(v);
  if (d == null) return teks;
  final tanggal = '${d.day} ${_bulanId[d.month - 1]} ${d.year}';
  if (!teks.contains('T') && !teks.contains(' ')) return tanggal;
  return '$tanggal ${d.hour.toString().padLeft(2, '0')}.'
      '${d.minute.toString().padLeft(2, '0')} WIB';
}
/// Cap waktu WIB dari instant [d] (untuk log error lokal).
String waktuWibTeks(DateTime d) {
  final w = d.toUtc().add(const Duration(hours: 7));
  return '${w.year}-${w.month.toString().padLeft(2, '0')}-'
      '${w.day.toString().padLeft(2, '0')} '
      '${w.hour.toString().padLeft(2, '0')}:'
      '${w.minute.toString().padLeft(2, '0')}:'
      '${w.second.toString().padLeft(2, '0')} WIB';
}
/// Hari ini menurut WIB (bukan zona HP) untuk tanggal default form.
DateTime hariIniWib() {
  final w = DateTime.now().toUtc().add(const Duration(hours: 7));
  return DateTime(w.year, w.month, w.day);
}
/// Nomor kursi peserta dari respons API, toleran dua bentuk:
/// daftar integer `seat_number_list` [3, 4] (server baru, nomor
/// ASLI) atau teks label `seat_numbers` "3, 4" / "3A" (server
/// lama). Dulu APK memaksa cast teks itu ke List sehingga login
/// operasional gagal total begitu ada peserta (18 Des 2026).
/// Label custom tanpa angka di depan dilewati, bukan crash.
List<int> kursiDariApi(dynamic v) {
  final hasil = <int>[];
  void tambah(int? n) {
    // Denah hanya 1-100: di luar itu dibuang, BUKAN di-clamp jadi
    // kursi 100 (itu mengarang kursi orang lain).
    if (n != null && n >= 1 && n <= 100 && !hasil.contains(n)) {
      hasil.add(n);
    }
  }
  void tambahTeks(String teks) {
    for (final bagian in teks.split(RegExp(r'[,;]'))) {
      // Label "3A" -> 3; int.tryParse agar label aneh tidak crash.
      final cocok = RegExp(r'^\s*(\d+)').firstMatch(bagian);
      if (cocok != null) tambah(int.tryParse(cocok.group(1)!));
    }
  }
  if (v is List) {
    for (final k in v) {
      if (k is num) {
        if (k.isFinite) tambah(k.toInt());
      } else if (k is String) {
        tambahTeks(k);
      }
    }
  } else if (v is num) {
    if (v.isFinite) tambah(v.toInt());
  } else if (v is String) {
    tambahTeks(v);
  }
  return hasil;
}

/// Terbayar bersih peserta dari payload API: utamakan `net_paid`
/// server. Payload lama/cache tanpa `net_paid` dihitung dari
/// `total_paid` kotor dikurangi `refund_amount` kumulatif (refund
/// historis tetap mengurangi saldo walau peserta aktif lagi setelah
/// reschedule), tidak pernah negatif. Tanpa ini peserta
/// reschedule-refund tampil sisa Rp0 padahal masih ada sisa, form
/// refund menawarkan refund sebesar kotor yang ditolak server, dan
/// laporan uang masuk kelebihan sebesar refund historis.
int netPaidDariApi(Map<String, dynamic> j) {
  final bersih = j['net_paid'] != null
      ? _angka(j['net_paid'])
      : _angka(j['total_paid']) - _angka(j['refund_amount']);
  return bersih < 0 ? 0 : bersih;
}

Peserta _pesertaDariApi(Map<String, dynamic> j,
    {String tripNama = '', String tripTanggal = '', DateTime? berangkat}) {
  final catatan = <CatatanPeserta>[
    for (final n in _daftar(j['notes']))
      if (n is Map) CatatanPeserta(_teks(n['body']), id: _angka(n['id']), penting: boolDariApi(n['is_important'])),
  ]..sort((a, b) => (b.penting ? 1 : 0).compareTo(a.penting ? 1 : 0));
  final statusServer = _teks(j['status']);
  return Peserta(
    _teks(j['name']), _teks(j['whatsapp']), _teks(j['meeting_point']),
    _teks(j['lead_source']).isEmpty ? 'Lainnya' : _teks(j['lead_source']),
    _angka(j['pax']), netPaidDariApi(j), _angka(j['total_due']),
    id: _angka(j['id']), tripId: _angka(j['trip_id']),
    tripNama: tripNama, tripTanggal: tripTanggal, berangkat: berangkat,
    invoiceText: _teks(j['invoice_text']), billingLink: _teks(j['billing_link']),
    statusServer: statusServer,
    refund: statusServer == 'Refund' || _teks(j['booking_status']) == 'refund',
    invoiceNumber: _teks(j['invoice_number']),
    invoiceIssuedBy: _teks(j['invoice_issued_by']),
    invoiceSignerName: _teks(j['invoice_signer_name']),
    invoiceSignatureUrl: _teks(j['invoice_signature_url']),
    invoiceIssuedAt: _teks(j['invoice_issued_at'] ?? j['invoice_date']),
    kursi: kursiDariApi(j['seat_number_list'] ?? j['seat_numbers']),
    catatan: catatan,
    refundAmount: _angka(j['refund_amount']),
    refundNote: _teks(j['refund_note'] ?? j['refund_reason']),
    refundAt: _tanggalId(j['refunded_at'] ?? j['refund_at']),
    riwayatReschedule: _teks(j['reschedule_history'] ??
        (j['rescheduled_from_trip_name'] == null
            ? ''
            : 'Pindah dari ${_teks(j['rescheduled_from_trip_name'])}'
                '${j['rescheduled_at'] == null ? '' : ' pada ${_tanggalId(j['rescheduled_at'])}'}')),
    invoiceCustomDescription: _teks(j['invoice_custom_description'] ??
        _peta(j['invoice_custom'])['description']),
    invoiceCustomTerms: _teks(j['invoice_custom_terms'] ??
        _peta(j['invoice_custom'])['terms']),
    invoiceDueDate: _teks(j['invoice_due_date'] ??
        _peta(j['invoice_custom'])['due_date']),
    pembayaran: [
      for (final b in _daftar(j['payments']))
        if (b is Map)
          Pembayaran(_angka(b['id']), _angka(b['amount']),
              _tanggalId(b['paid_at']), _teks(b['method']), _teks(b['note'])),
    ],
  );
}

Map<String, dynamic> _peta(dynamic v) =>
    v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};
List<dynamic> _daftar(dynamic v) => v is List ? v : const [];

/// Meta pagination server daftar Advance/Temple:
/// {data:{..., pagination:{current_page,last_page,total}}, meta:{...}}.
/// Server lama tanpa meta: halaman terakhir = halaman ini (tidak
/// mengarang halaman berikutnya).
({int halaman, int halamanTerakhir, int total}) paginationDari(dynamic r) {
  final root = _peta(r);
  final data = _peta(root['data']);
  var pag = _peta(data['pagination']);
  if (pag.isEmpty) pag = _peta(root['meta']);
  final halaman = _angka(pag['current_page']) > 0
      ? _angka(pag['current_page'])
      : 1;
  final terakhir = _angka(pag['last_page']) > 0
      ? _angka(pag['last_page'])
      : halaman;
  return (
    halaman: halaman,
    halamanTerakhir: terakhir < halaman ? halaman : terakhir,
    total: _angka(pag['total']),
  );
}

/// Terapkan snapshot JSON (dari server atau cache terakhir) ke state live.
/// Snapshot tanpa role valid DITOLAK seluruhnya: peran di-reset dan
/// data dikosongkan, tidak pernah fail-open jadi operasional dengan
/// data snapshot itu (cache lama sebelum ada role wajib login online).
void _terapkanSnapshot(Map<String, dynamic> snap) {
  final peranSnap = parsePeran(snap['role']);
  if (peranSnap == null) {
    peranPengguna = null;
    liveTrips.clear(); livePeserta.clear(); liveReminder.clear();
    liveNotifikasi.clear(); liveKonten.clear(); liveIde.clear();
    liveMarketingReport = {}; liveStrategi = {};
    liveInvoiceSettings = {}; invoiceSettingsDimuat = false;
    unawaited(perbaruiWidgetLayarUtama());
    return;
  }
  peranPengguna = peranSnap;
  final trips = <Trip>[];
  final peserta = <Peserta>[];
  final pesertaPerTrip = _peta(snap['peserta']);
  for (final raw in _daftar(_peta(snap['trips'])['data'])) {
    if (raw is! Map) continue;
    final j = Map<String, dynamic>.from(raw);
    final berangkat = DateTime.tryParse(_teks(j['departure_date']));
    final trip = Trip(
      _teks(j['name']), _tanggalId(j['departure_date']),
      _teks(j['meeting_points']).isEmpty ? 'Barokah Tour Indonesia' : _teks(j['meeting_points']),
      _angka(j['price_per_person']), _angka(j['seat_quota']),
      _angka(j['seats_taken']), _angka(j['money_in']),
      id: _angka(j['id']),
      photoUrl: _teks(j['photo_url']).isEmpty ? null : _teks(j['photo_url']),
      berangkat: berangkat,
      meetingPoints: _teks(j['meeting_points']),
      notes: _teks(j['notes']),
      totalTagihan: _angka(j['total_bill']),
      belumTerbayar: _angka(j['money_outstanding']),
      destination: _teks(j['destination'] ?? j['tujuan']),
      isTemplate: boolDariApi(j['is_template']) || _teks(j['status']) == 'template',
    );
    trips.add(trip);
    for (final pr in _daftar(_peta(pesertaPerTrip['${trip.id}'])['data'])) {
      if (pr is Map) {
        peserta.add(_pesertaDariApi(Map<String, dynamic>.from(pr),
            tripNama: trip.nama, tripTanggal: trip.tanggal, berangkat: berangkat));
      }
    }
  }
  final notifikasi = <NotifikasiAdmin>[
    for (final raw in _daftar(_peta(snap['notif'])['data']))
      if (raw is Map) NotifikasiAdmin(
        _teks(raw['type']), _teks(raw['title']), _teks(raw['body']),
        _tanggalId(raw['created_at']), id: _angka(raw['id']),
        dibaca: raw.containsKey('is_unread')
            ? !boolDariApi(raw['is_unread'])
            : boolDariApi(raw['is_read'] ?? true),
        participantId: _angka(raw['participant_id'] ??
            _peta(raw['data'])['participant_id']),
        tripId: _angka(raw['trip_id'] ?? _peta(raw['data'])['trip_id']),
        url: _teks(raw['url'] ?? _peta(raw['data'])['url']),
        tripDeleted: raw['trip_deleted'] == true,
        participantDeleted: raw['participant_deleted'] == true,
      ),
  ];
  // Reminder: days_left/bucket ASLI dari server; saring ulang di klien
  // (refund/lunas/>5 hari/sudah lewat tidak ditampilkan).
  var reminder = <ReminderItem>[
    for (final raw in _daftar(_peta(snap['reminder'])['data']))
      if (raw is Map && raw['participant'] is Map)
        ReminderItem(
          _pesertaDariApi(Map<String, dynamic>.from(raw['participant'] as Map),
              tripNama: _teks(_peta(raw['trip'])['name']),
              tripTanggal: _tanggalId(_peta(raw['trip'])['departure_date']),
              berangkat: DateTime.tryParse(_teks(_peta(raw['trip'])['departure_date']))),
          _angka(raw['days_left']),
          billingLink: _teks(raw['billing_link']),
        ),
  ].where((r) =>
      !r.peserta.refund && r.peserta.sisaBayar > 0 &&
      r.daysLeft >= 0 && r.daysLeft <= 5).toList()
    ..sort((a, b) => a.daysLeft.compareTo(b.daysLeft));
  if (snap['reminder'] == null) {
    // Endpoint reminder gagal: hitung lokal dari tanggal keberangkatan asli.
    reminder = [
      for (final ps in peserta)
        if (!ps.refund && ps.sisaBayar > 0 &&
            ps.hariKeBerangkat != null &&
            ps.hariKeBerangkat! >= 0 && ps.hariKeBerangkat! <= 5)
          ReminderItem(ps, ps.hariKeBerangkat!, billingLink: ps.billingLink),
    ]..sort((a, b) => a.daysLeft.compareTo(b.daysLeft));
  }
  final konten = <KontenLive>[
    for (final raw in _daftar(_peta(snap['konten'])['data']))
      if (raw is Map) KontenLive.dariApi(_peta(raw)),
  ];
  final ide = <IdeLive>[
    for (final raw in _daftar(_peta(snap['ide'])['data']))
      if (raw is Map) IdeLive.dariApi(_peta(raw)),
  ];
  // Ketat per role (audit 19 Des M5): bagian di luar role snapshot
  // TIDAK pernah diterapkan walau snapshot/cache kebetulan berisi
  // data role lain (cache lama, snapshot gabungan, dsb).
  final operasionalSnap = peranSnap == 'operasional';
  final marketingSnap = peranSnap == 'marketing';
  final inv = operasionalSnap ? _peta(_peta(snap['invoice'])['data']) : <String, dynamic>{};
  if (!operasionalSnap) {
    liveInvoiceSettings = {};
    invoiceSettingsDimuat = false;
  } else if (inv.isNotEmpty) {
    liveInvoiceSettings = {
      for (final e in inv.entries) e.key: _teks(e.value),
    };
    invoiceSettingsDimuat = true;
  } else if (snap.containsKey('invoice')) {
    // Snapshot ini memang membawa hasil pengaturan invoice dan hasilnya
    // kosong/gagal: pengaturan sesi sebelumnya TIDAK boleh tampil
    // seolah masih berlaku (audit 48).
    liveInvoiceSettings = {};
    invoiceSettingsDimuat = false;
  }
  liveTrips..clear()..addAll(operasionalSnap ? trips : const <Trip>[]);
  livePeserta..clear()..addAll(operasionalSnap ? peserta : const <Peserta>[]);
  liveReminder..clear()..addAll(operasionalSnap ? reminder : const <ReminderItem>[]);
  liveNotifikasi..clear()
    ..addAll(operasionalSnap ? notifikasi : const <NotifikasiAdmin>[]);
  liveKonten..clear()..addAll(marketingSnap ? konten : const <KontenLive>[]);
  liveIde..clear()..addAll(marketingSnap ? ide : const <IdeLive>[]);
  liveMarketingReport = marketingSnap ? _peta(snap['report']) : {};
  liveStrategi = marketingSnap ? _peta(snap['strategi']) : {};
  // Snapshot baru = ringkasan widget layar utama ikut segar,
  // selalu sesuai role snapshot ini. Notifikasi lokal dijadwalkan
  // ulang dari data segar ini juga.
  unawaited(perbaruiWidgetLayarUtama());
  unawaited(jadwalkanNotifikasiLokal());
}

/// Cache snapshot data terakhir TERENKRIPSI di flutter_secure_storage
/// (Android Keystore, encryptedSharedPreferences) + dikompres gzip agar
/// ringan; BUKAN SharedPreferences plaintext lagi. Cache plaintext lama
/// dimigrasikan sekali lalu dihapus. Tanpa token/password di snapshot.
const _cacheKey = 'cache_data_v1'; // plaintext lama, hanya untuk migrasi/hapus
const _cacheKeyV2 = 'cache_data_v2_enc';
Map<String, dynamic>? _snapTerakhir;

/// Cache peserta offline hanya boleh dibuka bila: (1) masih ada token,
/// (2) cache terikat token yang sama (sidik jari token saat disimpan),
/// dan (3) umurnya belum lewat batas ini. Cache lama tanpa metadata
/// dianggap tidak valid untuk dibuka offline (wajib validasi online
/// sekali), supaya token kedaluwarsa/dicabut tidak membuka data
/// peserta tanpa batas waktu.
const umurMaksCacheOffline = Duration(days: 3);

/// Sidik jari token untuk mengikat cache ke sesi (bukan rahasia baru:
/// tokennya sendiri ada di secure storage yang sama).
String sidikToken(String token) {
  var h = 0xcbf29ce484222325;
  for (final b in utf8.encode('barokah-manifest-cache:$token')) {
    h ^= b;
    h = (h * 0x100000001b3) & 0xFFFFFFFFFFFFFFFF;
  }
  return h.toRadixString(16);
}

bool cacheOfflineValid(Map<String, dynamic>? cache, String token,
    {DateTime? sekarang, String? peranDiharapkan}) {
  if (cache == null || token.isEmpty) return false;
  // Role valid WAJIB ada di snapshot: cache tanpa role / role tidak
  // dikenal tidak boleh dibuka offline (dulu fail-open operasional).
  if (parsePeran(cache['role']) == null) return false;
  // Bila role akun sudah diketahui dari /api/me atau respons login,
  // role cache WAJIB sama persis (audit 19 Des M5): cache role lain
  // (mis. role akun diganti admin di server) tidak boleh dibuka.
  final diharapkan = parsePeran(peranDiharapkan);
  if (diharapkan != null && parsePeran(cache['role']) != diharapkan) {
    return false;
  }
  // Sidik kosong/hilang DITOLAK eksplisit: snapshot tanpa ikatan
  // token (cache migrasi lama, snapshot memori tak terikat) tidak
  // pernah lolos hanya karena sidiknya kosong.
  final sidik = '${cache['_cache_token_sidiki'] ?? ''}';
  if (sidik.isEmpty || sidik != sidikToken(token)) {
    return false;
  }
  final disimpan = cache['_cache_disimpan_pada'];
  if (disimpan is! num) return false;
  final umur = (sekarang ?? DateTime.now())
      .difference(DateTime.fromMillisecondsSinceEpoch(disimpan.toInt()));
  return !umur.isNegative && umur <= umurMaksCacheOffline;
}
/// Gabungkan hasil muat marketing dengan snapshot bagus terakhir:
/// bagian yang gagal (null) memakai data lama, bukan dikosongkan.
/// adaGagal=true berarti pemanggil tidak boleh menimpa cache bagus.
({Map<String, dynamic> snap, bool adaGagal}) gabungHasilMarketing(
    List<dynamic> hasil, Map<String, dynamic>? snapLama,
    String? peran, String waktu) {
  return (
    snap: <String, dynamic>{
      'waktu': waktu,
      'role': peran,
      'trips': null, 'peserta': <String, dynamic>{},
      'notif': null, 'reminder': null,
      'konten': hasil[0] ?? snapLama?['konten'],
      'ide': hasil[1] ?? snapLama?['ide'],
      'report': hasil[2] ?? snapLama?['report'],
      'strategi': (hasil.length > 3 ? hasil[3] : null) ?? snapLama?['strategi'],
      'invoice': null,
    },
    // Strategi non-kritis: gagalnya tidak memblokir cache data inti.
    adaGagal: hasil.take(3).any((h) => h == null),
  );
}

/// Gabungkan hasil muat penuh operasional dengan snapshot bagus
/// terakhir (audit 19 Des H1, pola sama seperti marketing): peserta
/// trip yang gagal dimuat memakai data lama trip itu, bukan bolong.
/// adaGagalInti=true berarti pemanggil TIDAK boleh menimpa cache
/// bagus dengan snapshot ini. Trip yang sudah tidak ada di server
/// tidak dibawa lagi (hanya tripIds saat ini yang diiterasi).
({Map<String, dynamic> snap, bool adaGagalInti}) gabungHasilOperasional({
  required dynamic tripsJson,
  required List<int> tripIds,
  required List<dynamic> pesertaHasil,
  required dynamic notif,
  required dynamic reminder,
  required dynamic invoice,
  required Map<String, dynamic>? snapLama,
  required String? peran,
  required String waktu,
}) {
  final lamaOperasional =
      snapLama != null && parsePeran(snapLama['role']) == 'operasional'
          ? snapLama
          : null;
  final pesertaLama = _peta(lamaOperasional?['peserta']);
  var adaGagalInti = notif == null || reminder == null || invoice == null;
  final peserta = <String, dynamic>{};
  for (var i = 0; i < tripIds.length; i++) {
    final hasilTrip = i < pesertaHasil.length ? pesertaHasil[i] : null;
    if (hasilTrip == null) adaGagalInti = true;
    final dipakai = hasilTrip ?? pesertaLama['${tripIds[i]}'];
    if (dipakai != null) peserta['${tripIds[i]}'] = dipakai;
  }
  return (
    snap: <String, dynamic>{
      'waktu': waktu,
      'role': peran,
      'trips': tripsJson,
      'peserta': peserta,
      'notif': notif ?? lamaOperasional?['notif'],
      'reminder': reminder ?? lamaOperasional?['reminder'],
      'konten': null,
      'ide': null,
      'report': null,
      'strategi': null,
      'invoice': invoice ?? lamaOperasional?['invoice'],
    },
    adaGagalInti: adaGagalInti,
  );
}

/// Promosikan [snap] jadi snapshot memori HANYA bila lolos
/// validasi yang sama persis dengan cache offline (role sah,
/// sidik token sama & tidak kosong, umur <= batas). Snapshot
/// yang belum/tidak lolos tidak pernah masuk [_snapTerakhir],
/// jadi tidak bisa hidup lagi lewat jalur memori.
Map<String, dynamic>? _snapTervalidasi(
    Map<String, dynamic>? snap, String token,
    {String? peranDiharapkan}) {
  if (!cacheOfflineValid(snap, token, peranDiharapkan: peranDiharapkan)) {
    return null;
  }
  _snapTerakhir = snap;
  return snap;
}

/// Snapshot bagus terakhir untuk [peran] (memori dulu, lalu cache
/// valid terikat token ini). Snapshot memori divalidasi sidik +
/// umur + role sama seperti cache: sidik kosong/beda, kedaluwarsa,
/// atau role lain tidak dipakai sebagai bahan gabungan.
Future<Map<String, dynamic>?> _snapLamaUntuk(
    String peran, String token) async {
  final memori = _snapTerakhir;
  if (memori != null) {
    if (cacheOfflineValid(memori, token, peranDiharapkan: peran)) {
      return memori;
    }
    // Valid untuk token ini tapi role lain: bukan bahan gabungan
    // role ini, dan cache tersimpan isinya snapshot yang sama.
    if (cacheOfflineValid(memori, token)) return null;
    // Basi / sidik kosong / milik token lain: buang dari memori
    // agar tidak menutupi cache tersimpan yang mungkin valid.
    _snapTerakhir = null;
  }
  final dariCache = await _bacaCache();
  return _snapTervalidasi(dariCache, token, peranDiharapkan: peran);
}

Future<void> hapusCache() async {
  _snapTerakhir = null;
  try { await TokenStore._storage.delete(key: _cacheKeyV2); } catch (_) {}
  try {
    await (await SharedPreferences.getInstance()).remove(_cacheKey);
  } catch (_) {}
}
Future<void> _simpanCache(Map<String, dynamic> snap,
    {bool segar = true}) async {
  // Cache migrasi plaintext lama (segar=false) sengaja diberi umur
  // kedaluwarsa + tanpa sidik token: tidak boleh dibuka offline
  // sebelum ada data live baru yang tervalidasi.
  snap['_cache_disimpan_pada'] =
      segar ? DateTime.now().millisecondsSinceEpoch : 0;
  if (segar) {
    final token = await TokenStore.read();
    if (token.isNotEmpty) {
      snap['_cache_token_sidiki'] = sidikToken(token);
    } else {
      // Tanpa token tidak ada ikatan sesi: sidik lama (dari basis
      // reload parsial) tidak boleh terbawa seolah masih terikat.
      snap.remove('_cache_token_sidiki');
    }
    // Masuk memori hanya bila lolos validasi cache yang sama
    // (role sah + sidik terikat token ini + umur segar).
    _snapTerakhir = cacheOfflineValid(snap, token) ? snap : null;
  } else {
    snap.remove('_cache_token_sidiki');
    // Cache migrasi kedaluwarsa TIDAK masuk memori: belum
    // tervalidasi, tidak boleh hidup lagi lewat jalur memori.
  }
  try {
    final padat = base64Encode(gzip.encode(utf8.encode(jsonEncode(snap))));
    await TokenStore._storage.write(key: _cacheKeyV2, value: 'gz:$padat');
    // Pastikan tidak ada sisa plaintext.
    await (await SharedPreferences.getInstance()).remove(_cacheKey);
  } catch (_) {
    // Secure storage tak tersedia: jangan jatuh ke plaintext.
  }
}
/// Baca snapshot mentah (memori / secure storage / migrasi lama)
/// TANPA mempromosikannya ke [_snapTerakhir]: pemanggil WAJIB
/// memvalidasi dengan [cacheOfflineValid] / [_snapTervalidasi]
/// terhadap token + role saat ini sebelum memakai isinya.
Future<Map<String, dynamic>?> _bacaCache() async {
  if (_snapTerakhir != null) return _snapTerakhir;
  try {
    final raw = await TokenStore._storage.read(key: _cacheKeyV2);
    if (raw != null && raw.startsWith('gz:')) {
      final decoded = jsonDecode(utf8.decode(gzip.decode(base64Decode(raw.substring(3)))));
      if (decoded is Map) {
        // Belum divalidasi: jangan set _snapTerakhir di sini.
        return Map<String, dynamic>.from(decoded);
      }
    }
  } catch (_) {}
  // Migrasi sekali dari cache plaintext lama, lalu hapus plaintext-nya.
  try {
    final prefs = await SharedPreferences.getInstance();
    final lama = prefs.getString(_cacheKey);
    if (lama != null && lama.isNotEmpty) {
      final decoded = jsonDecode(lama);
      await prefs.remove(_cacheKey);
      if (decoded is Map) {
        final snap = Map<String, dynamic>.from(decoded);
        await _simpanCache(snap, segar: false);
        return snap;
      }
    }
  } catch (_) {}
  return null;
}
/// Buka cache offline HANYA bila token masih ada, cache terikat token
/// itu, dan umurnya belum lewat [umurMaksCacheOffline]. Cache yang
/// tidak valid dihapus, bukan dibuka. Dipakai setelah validasi online
/// gagal karena jaringan/server (bukan 401).
Future<bool> bukaCacheOffline() async {
  final token = await TokenStore.read();
  final cacheMentah = await _bacaCache();
  // peranPengguna terisi bila /api/me atau login sudah menjawab:
  // cache role lain ditolak + dihapus. Bila peran belum diketahui
  // (server tak terjangkau sejak awal), role cache yang sah dipakai.
  // Promosi ke memori hanya sesudah validasi lolos.
  final cache = _snapTervalidasi(cacheMentah, token,
      peranDiharapkan: peranPengguna);
  if (cache == null) {
    if (cacheMentah != null) await hapusCache();
    return false;
  }
  _terapkanSnapshot(cache);
  if (!peranValid) {
    await hapusCache();
    return false;
  }
  dataDariCacheOffline = true;
  final disimpan = DateTime.fromMillisecondsSinceEpoch(
      (cache['_cache_disimpan_pada'] as num).toInt());
  livePeringatan
    ..clear()
    ..add('Mode offline: menampilkan data terakhir tersimpan '
        '(${_tanggalId(disimpan.toIso8601String())}). '
        'Tarik layar ke bawah untuk mencoba lagi.');
  return true;
}

/// Ambil semua halaman endpoint berpaginasi Laravel ({data, meta}):
/// halaman dibatasi [perHalaman] agar satu respons JSON tidak raksasa
/// di HP RAM 4GB, dan tidak ada data yang terpotong diam-diam di
/// halaman pertama (trip >50 / peserta >100 per trip). Batas halaman
/// pengaman: bila terlampaui, banner peringatan jujur ditampilkan.
Future<Map<String, dynamic>> _getSemuaHalaman(String path,
    {int perHalaman = 100, int maksHalaman = 50}) async {
  final semua = <dynamic>[];
  Map<String, dynamic> terakhir = {};
  for (var halaman = 1; halaman <= maksHalaman; halaman++) {
    final pemisah = path.contains('?') ? '&' : '?';
    final r = await ApiClient.get(
        '$path${pemisah}page=$halaman&per_page=$perHalaman');
    terakhir = _peta(r);
    semua.addAll(_daftar(terakhir['data']));
    final meta = _peta(terakhir['meta']);
    final lastPage = _angka(meta['last_page']);
    if (lastPage <= halaman) break;
    if (halaman == maksHalaman) {
      tambahPeringatan(
          'Data $path sangat banyak; hanya ${semua.length} baris pertama '
          'yang dimuat. Gunakan pencarian/filter untuk sisanya.');
    }
  }
  return {...terakhir, 'data': semua};
}

/// Peserta semua trip dengan konkurensi terbatas (4 trip sekaligus),
/// bukan Future.wait tak terbatas yang membebani RAM/jaringan.
Future<List<dynamic>> _muatPesertaSemuaTrip(List<int> tripIds,
    Future<dynamic> Function(String, Future<dynamic>) aman) async {
  final hasil = List<dynamic>.filled(tripIds.length, null);
  for (var i = 0; i < tripIds.length; i += 4) {
    final potongan = tripIds.skip(i).take(4).toList();
    final sebagian = await Future.wait<dynamic>([
      for (final id in potongan)
        aman('Peserta trip #$id',
            _getSemuaHalaman('/api/trips/$id/participants', perHalaman: 200)),
    ]);
    for (var j = 0; j < potongan.length; j++) {
      hasil[i + j] = sebagian[j];
    }
  }
  return hasil;
}

/// Memuat data utama dari server secara PARALEL. Endpoint non-kritis yang
/// gagal tidak menggagalkan login: data bagian itu kosong/dihitung lokal
/// dan banner peringatan ditampilkan. Trip adalah endpoint kritis; bila
/// gagal karena jaringan dan ada cache, cache terakhir dipakai + banner.
/// Antrian reload: reload bersamaan dijalankan BERURUTAN, bukan saling
/// menimpa snapshot (audit 48). Pemanggil berikutnya menunggu yang
/// sedang jalan, lalu mengambil data paling baru.
Future<void> _antrianMuat = Future<void>.value();
Future<void> muatDataLive({Set<String>? hanya}) {
  final tugas = _antrianMuat.then((_) => _muatDataLiveInternal(hanya: hanya));
  _antrianMuat = tugas.then((_) {}, onError: (_) {});
  return tugas;
}
Future<void> _muatDataLiveInternal({Set<String>? hanya}) async {
  final tokenAwal = await TokenStore.read();
  if (hanya != null && hanya.isNotEmpty) {
    await _muatSebagian(hanya, tokenAwal: tokenAwal);
    return;
  }
  livePeringatan.clear();
  if (!peranValid) {
    throw const ApiException(pesanPeranTidakValid, statusCode: 403);
  }
  if (hanyaOwner || hanyaTourLeader) {
    // Owner/Tour Leader di aplikasi hanya Sharelock (dimuat
    // SharelockPage sendiri). Endpoint Admin/marketing TIDAK
    // disentuh sama sekali (server 403 untuk role ini).
    return;
  }
  if (hanyaMarketing) {
    // Akun marketing: HANYA data Digital Marketing yang dimuat.
    // Endpoint operasional tidak disentuh sama sekali (server 403).
    Future<dynamic> amanM(String label, Future<dynamic> f) async {
      try {
        return await f;
      } on ApiException catch (e) {
        if (e.unauthorized) rethrow;
        tambahPeringatan('$label gagal dimuat: ${e.message}');
        return null;
      }
    }
    // Snapshot marketing terakhir yang bagus (memori/cache valid):
    // bagian yang gagal dimuat TIDAK mengosongkan data yang sedang
    // tampil dan TIDAK menimpa cache bagus dengan data kosong.
    final snapLama = await _snapLamaUntuk('marketing', tokenAwal);
    final hasilM = await Future.wait<dynamic>([
      amanM('Konten marketing', ApiClient.get('/api/marketing/contents')),
      amanM('Bank ide', ApiClient.get('/api/marketing/ideas')),
      amanM('Laporan marketing', ApiClient.get('/api/marketing/report')),
      amanM('Strategi mingguan', ApiClient.get('/api/marketing/strategy')),
    ]);
    if (await TokenStore.read() != tokenAwal) return;
    final gabungan = gabungHasilMarketing(hasilM, snapLama, peranPengguna,
        _tanggalId(DateTime.now().toIso8601String()));
    final adaGagal = gabungan.adaGagal;
    final snapM = gabungan.snap;
    _terapkanSnapshot(snapM);
    if (!adaGagal) {
      dataDariCacheOffline = false;
      await _simpanCache(snapM);
    }
    // Ada bagian gagal: cache lama dibiarkan utuh (termasuk umur
    // offline-nya); banner peringatan sudah menjelaskan kegagalan.
    return;
  }
  dynamic tripsJson;
  try {
    tripsJson = await _getSemuaHalaman('/api/trips');
  } on ApiException catch (e) {
    if (!e.unauthorized && await bukaCacheOffline()) return;
    rethrow;
  }
  final tripIds = <int>[
    for (final raw in _daftar(_peta(tripsJson)['data']))
      if (raw is Map) _angka(raw['id']),
  ];
  Future<dynamic> aman(String label, Future<dynamic> f) async {
    try {
      return await f;
    } on ApiException catch (e) {
      if (e.unauthorized) rethrow;
      tambahPeringatan('$label gagal dimuat: ${e.message}');
      return null;
    }
  }
  // Semua request lain jalan bersamaan, bukan sekuensial N+1.
  final hasil = await Future.wait<dynamic>([
    _muatPesertaSemuaTrip(tripIds, aman),
    aman('Notifikasi',
        _getSemuaHalaman('/api/notifications', maksHalaman: 3)),
    aman('Reminder', ApiClient.get('/api/reminders')),
    // Akun operasional TIDAK memuat Digital Marketing (server 403).
    Future<dynamic>.value(null),
    Future<dynamic>.value(null),
    Future<dynamic>.value(null),
    aman('Pengaturan invoice', ApiClient.get('/api/invoice-settings')),
  ]);
  final pesertaHasil = hasil[0] as List<dynamic>;
  // H1: peserta trip yang gagal dimuat digabung dari snapshot bagus
  // terakhir per trip; snapshot bolong TIDAK menimpa cache bagus.
  final snapLama = await _snapLamaUntuk('operasional', tokenAwal);
  final gabungan = gabungHasilOperasional(
    tripsJson: tripsJson,
    tripIds: tripIds,
    pesertaHasil: pesertaHasil,
    notif: hasil[1],
    reminder: hasil[2],
    invoice: hasil[6],
    snapLama: snapLama,
    peran: peranPengguna,
    waktu: _tanggalId(DateTime.now().toIso8601String()),
  );
  // Sesi berubah di tengah muat (logout/login lain): hasil sesi lama
  // dibuang, tidak menimpa state/cache sesi baru.
  if (await TokenStore.read() != tokenAwal) return;
  _terapkanSnapshot(gabungan.snap);
  if (!gabungan.adaGagalInti) {
    dataDariCacheOffline = false;
    await _simpanCache(gabungan.snap);
  }
  // Ada bagian inti gagal: data gabungan tampil + banner peringatan,
  // cache bagus dibiarkan utuh (umur offline-nya tidak diperpanjang).
}

/// Reload PARSIAL (RAM 4GB / hemat kuota): hanya bagian yang berubah yang
/// diambil ulang, bagian lain memakai snapshot terakhir di memori/cache.
/// bagian: 'peserta' (trip+peserta), 'notifikasi', 'reminder',
/// 'marketing', 'invoiceSettings'.
Future<void> _muatSebagian(Set<String> bagian, {String tokenAwal = ''}) async {
  // Bagian di luar role tidak pernah diminta ke server. Role tidak
  // valid: tidak ada bagian yang boleh dimuat sama sekali.
  if (!peranValid) {
    throw const ApiException(pesanPeranTidakValid, statusCode: 403);
  }
  // Owner/Tour Leader tidak punya bagian data Admin/marketing.
  if (hanyaOwner || hanyaTourLeader) return;
  bagian = hanyaMarketing
      ? bagian.intersection({'marketing'})
      : bagian.difference({'marketing'});
  if (bagian.isEmpty) return;
  // Basis reload parsial (memori MAUPUN cache) divalidasi sidik +
  // umur + role yang sama: snapshot memori tidak lagi melewati
  // validasi hanya karena sudah ada di memori. Basis tidak valid
  // (kedaluwarsa / sidik kosong / token atau role lain) tidak
  // dipakai; muat penuh dari server.
  final tokenBasis =
      tokenAwal.isNotEmpty ? tokenAwal : await TokenStore.read();
  var basis = _snapTervalidasi(_snapTerakhir, tokenBasis,
      peranDiharapkan: peranPengguna);
  if (basis == null) {
    if (_snapTerakhir != null &&
        !cacheOfflineValid(_snapTerakhir, tokenBasis)) {
      // Memori basi/tak terikat dibuang agar cache tersimpan
      // yang mungkin valid tidak tertutup snapshot memori itu.
      _snapTerakhir = null;
    }
    basis = _snapTervalidasi(await _bacaCache(), tokenBasis,
        peranDiharapkan: peranPengguna);
  }
  if (basis == null) {
    await _muatDataLiveInternal();
    return;
  }
  final snap = Map<String, dynamic>.from(basis);
  // Basis snapshot role lain tidak boleh jadi dasar reload parsial
  // role ini (bagian role lain bisa terbawa ke cache baru).
  if (snap.isEmpty || parsePeran(snap['role']) != peranPengguna) {
    await _muatDataLiveInternal();
    return;
  }
  Future<dynamic> aman(String label, Future<dynamic> f) async {
    try {
      return await f;
    } on ApiException catch (e) {
      if (e.unauthorized) rethrow;
      tambahPeringatan('$label gagal dimuat: ${e.message}');
      return null;
    }
  }
  var pesertaGagal = false;
  if (bagian.contains('peserta') || bagian.contains('trip')) {
    final tripsJson = await _getSemuaHalaman('/api/trips');
    final tripIds = <int>[
      for (final raw in _daftar(_peta(tripsJson)['data']))
        if (raw is Map) _angka(raw['id']),
    ];
    final pesertaHasil = await _muatPesertaSemuaTrip(tripIds, aman);
    pesertaGagal = pesertaHasil.any((h) => h == null);
    final pesertaLama = _peta(snap['peserta']);
    snap['trips'] = tripsJson;
    // Trip yang peserta-nya gagal: pakai data lama trip itu, bukan
    // bolong; cache tidak disimpan selama ada yang gagal (di bawah).
    snap['peserta'] = {
      for (var i = 0; i < tripIds.length; i++)
        if ((pesertaHasil[i] ?? pesertaLama['${tripIds[i]}']) != null)
          '${tripIds[i]}': pesertaHasil[i] ?? pesertaLama['${tripIds[i]}'],
    };
  }
  final tugas = <String, Future<dynamic>>{
    if (bagian.contains('notifikasi'))
      'notif': aman('Notifikasi',
          _getSemuaHalaman('/api/notifications', maksHalaman: 3)),
    if (bagian.contains('reminder'))
      'reminder': aman('Reminder', ApiClient.get('/api/reminders')),
    if (bagian.contains('marketing')) ...{
      'konten': aman('Konten marketing', ApiClient.get('/api/marketing/contents')),
      'ide': aman('Bank ide', ApiClient.get('/api/marketing/ideas')),
      'report': aman('Laporan marketing', ApiClient.get('/api/marketing/report')),
      'strategi': aman('Strategi mingguan', ApiClient.get('/api/marketing/strategy')),
    },
    if (bagian.contains('invoiceSettings'))
      'invoice': aman('Pengaturan invoice', ApiClient.get('/api/invoice-settings')),
  };
  final kunci = tugas.keys.toList();
  final hasil = await Future.wait<dynamic>(tugas.values);
  for (var i = 0; i < kunci.length; i++) {
    if (hasil[i] != null) snap[kunci[i]] = hasil[i];
  }
  snap['waktu'] = _tanggalId(DateTime.now().toIso8601String());
  snap['role'] = peranPengguna;
  if (tokenAwal.isNotEmpty && await TokenStore.read() != tokenAwal) return;
  _terapkanSnapshot(snap);
  // Deteksi gagal dari hasil langsung (peringatan ter-dedupe bisa
  // menyembunyikan kegagalan berulang); strategi non-kritis dikecualikan.
  final adaGagalInti = pesertaGagal ||
      [
        for (var i = 0; i < kunci.length; i++)
          if (kunci[i] != 'strategi' && hasil[i] == null) kunci[i],
      ].isNotEmpty;
  if (!adaGagalInti) {
    if (kunci.contains('strategi') &&
        hasil[kunci.indexOf('strategi')] != null) {
      livePeringatan
          .removeWhere((p) => p.startsWith('Strategi mingguan gagal'));
    }
    // Reload parsial bersih: data bukan lagi murni cache offline.
    dataDariCacheOffline = false;
    livePeringatan.removeWhere((p) => p.startsWith('Mode offline:'));
    await _simpanCache(snap);
  }
  // Ada bagian gagal: data lama dipertahankan di layar dan cache
  // bagus tidak ditimpa (umur offline-nya tidak diperpanjang).
}

/// Setelah simpan SUKSES, reload yang gagal TIDAK boleh dilaporkan sebagai
/// simpan gagal (admin bisa mengulang & data dobel). Pesan membedakan.
Future<bool> segarkanSetelahSimpan(BuildContext context,
    {Set<String>? hanya, String pesanSukses = 'Data tersimpan di server'}) async {
  try {
    await muatDataLive(hanya: hanya);
    return true;
  } catch (e) {
    if (context.mounted) {
      _info(context, '$pesanSukses, tapi layar gagal dimuat ulang ($e). '
          'JANGAN ulangi simpan agar tidak dobel — tarik layar untuk refresh.');
    }
    return false;
  }
}

String rp(int v) => 'Rp${v.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}.')}';

// ---------- Komponen tema terang (latar + kartu putih) ----------
class GlassBg extends StatelessWidget {
  final Widget child;
  const GlassBg({super.key, required this.child});
  @override
  Widget build(BuildContext context) => Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter,
              colors: [Color(0xFFFFFFFF), paper, Color(0xFFEDF4F9)]),
        ),
        child: Stack(children: [
          const Positioned(top: -110, right: -70, child: _Orb(230, Color(0x1400AAFF))),
          const Positioned(top: 300, left: -150, child: _Orb(260, Color(0x12FFBC11))),
          const Positioned(bottom: -90, right: -60, child: _Orb(220, Color(0x1000AAFF))),
          SafeArea(child: child),
        ]),
      );
}
class _Orb extends StatelessWidget {
  final double s; final Color c;
  const _Orb(this.s, this.c);
  @override
  Widget build(BuildContext context) => Container(width: s, height: s,
      decoration: BoxDecoration(shape: BoxShape.circle, color: c));
}
/// Kartu putih premium TANPA BackdropFilter blur: blur per kartu di
/// ListView berat untuk HP RAM 4GB. Kesan premium dari putih bersih,
/// border sangat muda, dan bayangan ringan.
class Glass extends StatelessWidget {
  final Widget child; final EdgeInsets padding; final double radius;
  const Glass({super.key, required this.child, this.padding = const EdgeInsets.all(20), this.radius = 28});
  @override
  Widget build(BuildContext context) => RepaintBoundary(
        child: Container(
          padding: padding,
          decoration: BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.circular(radius),
            border: Border.all(color: lineSoft, width: 1),
            boxShadow: [
              BoxShadow(color: ink.withValues(alpha: 0.05), blurRadius: 10, offset: const Offset(0, 4)),
            ],
          ),
          child: child,
        ),
      );
}

/// Banner peringatan degradasi (endpoint non-kritis gagal / data cache).
Widget bannerPeringatan() {
  if (livePeringatan.isEmpty) return const SizedBox.shrink();
  return Container(
    width: double.infinity,
    margin: const EdgeInsets.fromLTRB(18, 10, 18, 0),
    padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
    decoration: BoxDecoration(
      color: const Color(0xFFFFF3CD),
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: gold),
    ),
    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const Icon(CupertinoIcons.exclamationmark_triangle_fill, color: goldText, size: 18),
      const SizedBox(width: 10),
      Expanded(child: Text(livePeringatan.toSet().join('\n'),
          style: const TextStyle(color: ink, fontSize: 12.5, height: 1.4))),
    ]),
  );
}

/// Bungkus daftar dengan pull-to-refresh yang memuat ulang data server.
Widget refreshable(BuildContext context, Widget child, VoidCallback segarkan) =>
    RefreshIndicator(
      color: azure,
      onRefresh: () async {
        try {
          await muatDataLive();
        } catch (e) {
          if (context.mounted) _info(context, 'Gagal memuat ulang: $e');
        }
        segarkan();
      },
      child: child,
    );

const TextStyle h1 = TextStyle(fontSize: 32, fontWeight: FontWeight.w800, color: ink, letterSpacing: -0.9, height: 1.08);
const TextStyle sub = TextStyle(fontSize: 13.5, height: 1.45, color: inkSoft);
const TextStyle cardTitle = TextStyle(fontSize: 16.5, fontWeight: FontWeight.w700, color: ink, letterSpacing: -0.25);

/// Badge live; disembunyikan di layar sempit (<400) supaya tidak
/// menjepit kolom judul header sampai overflow vertikal, dan
/// disembunyikan saat data berasal dari cache offline / ada bagian
/// yang gagal dimuat (banner peringatan) — jangan mengklaim live.
Widget liveBadge() => Builder(
      builder: (context) => MediaQuery.sizeOf(context).width < 400 ||
              dataDariCacheOffline ||
              livePeringatan.isNotEmpty
          ? const SizedBox.shrink()
          : Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 5),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [Color(0xFFFFE29A), gold]),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: const Color(0xFFE0A800)),
        boxShadow: [BoxShadow(color: gold.withValues(alpha: 0.35), blurRadius: 16, offset: const Offset(0, 6))],
      ),
              child: const Text('Data terbaru', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: navy)),
            ),
    );


// ---------- Login ----------
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}
class _LoginScreenState extends State<LoginScreen> {
  final username = TextEditingController(), pass = TextEditingController();
  bool sibuk = false;
  bool _cekSesi = true;
  bool _loginBerhasil = false;
  String? _pesanLogin;
  // Generasi login: login manual membatalkan auto-login yang sedang
  // jalan (dan sebaliknya hasil auto-login lama tidak menavigasi
  // setelah admin menekan Masuk sendiri). Audit 45.
  int _generasiLogin = 0;
  @override
  void initState() {
    super.initState();
    _autoLogin();
  }
  /// Auto-login: token tersimpan divalidasi DULU ke GET /api/me
  /// (timeout pendek). Cache peserta hanya dibuka bila validasi gagal
  /// karena jaringan/server DAN cache masih segar + terikat token ini
  /// (lihat cacheOfflineValid). 401 -> token+cache dibersihkan handler
  /// global dan tetap di login; data peserta tidak dibuka.
  Future<void> _autoLogin() async {
    final generasi = _generasiLogin;
    bool masihBerlaku(String _) =>
        mounted && generasi == _generasiLogin;
    try {
      final token = await TokenStore.read();
      if (token.isEmpty || !masihBerlaku(token)) return;
      peranPengguna = null; // jangan pakai sisa peran sesi sebelumnya
      try {
        final me = await ApiClient.get('/api/me',
            timeout: const Duration(seconds: 8));
        if (!terapkanPeran(_peta(me)['data'])) {
          await TokenStore.clear();
          await hapusCache();
          bersihkanStateSesi();
          if (masihBerlaku(token)) {
            ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
                content: Text(pesanPeranTidakValid)));
          }
          return;
        }
      } on ApiException catch (e) {
        if (e.unauthorized || !masihBerlaku(token)) return;
        if (await TokenStore.read() != token) return;
        if (await bukaCacheOffline() && masihBerlaku(token)) {
          Navigator.pushReplacement(
              context, CupertinoPageRoute(builder: (_) => const Shell()));
        } else if (masihBerlaku(token)) {
          ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
              content: Text('Sesi tersimpan ada, tetapi server tidak '
                  'terjangkau dan tidak ada data offline yang valid. '
                  'Periksa koneksi, lalu masuk lagi.')));
        }
        return;
      }
      if (!masihBerlaku(token) || await TokenStore.read() != token) return;
      try {
        await muatDataLive();
      } catch (_) {
        // Token valid tapi data gagal dimuat: coba cache offline,
        // jangan bilang "login gagal" padahal sesi tersimpan.
        if (!masihBerlaku(token)) return;
        if (await bukaCacheOffline() && masihBerlaku(token)) {
          Navigator.pushReplacement(
              context, CupertinoPageRoute(builder: (_) => const Shell()));
        } else if (masihBerlaku(token)) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text('Sesi tersimpan valid, tetapi data gagal '
                  'dimuat. Periksa koneksi yang stabil lalu buka '
                  'ulang aplikasi, atau masuk manual.')));
        }
        return;
      }
      if (!masihBerlaku(token) || await TokenStore.read() != token) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (_) {
      // Server tak terjangkau & tak ada cache valid: form login.
    } finally {
      if (mounted && generasi == _generasiLogin) {
        setState(() => _cekSesi = false);
      }
    }
  }
  @override
  void dispose() {
    username.dispose();
    pass.dispose();
    super.dispose();
  }

  void _hapusPesanLogin() {
    if (_pesanLogin != null) setState(() => _pesanLogin = null);
  }

  Future<void> masuk() async {
    if (sibuk || _loginBerhasil) return;
    final namaPengguna = username.text.trim();
    final kataSandi = pass.text;
    if (namaPengguna.isEmpty || kataSandi.isEmpty) {
      setState(() => _pesanLogin = namaPengguna.isEmpty && kataSandi.isEmpty
          ? 'Isi nama pengguna dan kata sandi terlebih dahulu.'
          : namaPengguna.isEmpty
              ? 'Isi nama pengguna terlebih dahulu.'
              : 'Isi kata sandi terlebih dahulu.');
      return;
    }
    // Login manual mengambil alih: auto-login yang masih jalan batal.
    // Token + cache sesi lama DIHAPUS di awal (audit 19 Des M6),
    // konsisten dengan widget/notifikasi/state yang juga dibersihkan:
    // bila login ini gagal (password salah/offline), sesi lama tidak
    // hidup lagi diam-diam di restart berikutnya, dan request login
    // tidak lagi membawa token lama. Konsekuensinya disengaja:
    // salah ketik password = harus login benar, cache offline lama
    // tidak bisa dipakai lagi. Pilihan ini lebih aman daripada
    // menunda pembersihan sampai login sukses (risiko data akun
    // lama tampil untuk akun baru bila ada jalur yang terlewat).
    _generasiLogin++;
    setState(() {
      sibuk = true;
      _cekSesi = false;
      _pesanLogin = null;
    });
    var tokenTersimpan = false;
    String? pesanKhusus;
    try {
      await TokenStore.clear();
      await hapusCache();
      bersihkanStateSesi();
      if (!mounted) return;
      final r = await ApiClient.post('/api/login', {
        'username': namaPengguna,
        'password': kataSandi,
        'device_name': 'My Team Barokah Android',
      });
      final token = (r['token'] ?? '').toString();
      if (token.isEmpty) throw const ApiException('Server tidak memberi token login.');
      await TokenStore.write(token);
      tokenTersimpan = true;
      if (!terapkanPeran(r['user'])) {
        // Role tidak dikenal/hilang: sesi tidak diteruskan ke Shell
        // dengan peran tebakan; error jelas, token+cache dibersihkan.
        pesanKhusus = pesanPeranTidakValid;
        await TokenStore.clear();
        await hapusCache();
        bersihkanStateSesi();
        throw const ApiException(pesanPeranTidakValid, statusCode: 403);
      }
      // Cache milik token/sesi lain tidak boleh terbawa ke sesi ini.
      final cacheLama = await _bacaCache();
      if (cacheLama != null &&
          '${cacheLama['_cache_token_sidiki'] ?? ''}' != sidikToken(token)) {
        await hapusCache();
      }
      try {
        await muatDataLive();
      } catch (e) {
        // Login BERHASIL dan token sudah tersimpan; yang gagal hanya
        // memuat data. Coba cache offline, atau sampaikan apa adanya
        // (bukan "login gagal"). 401 di sini berarti token baru
        // ditolak server dan sudah dibersihkan handler global.
        if (e is ApiException && e.unauthorized) rethrow;
        if (!mounted) return;
        if (await bukaCacheOffline() && mounted) {
          Navigator.pushReplacement(
              context, CupertinoPageRoute(builder: (_) => const Shell()));
          return;
        }
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(SnackBar(
              content: Text('Login berhasil dan sesi tersimpan, tetapi '
                  'data gagal dimuat. Periksa koneksi lalu buka '
                  'ulang aplikasi — tidak perlu login lagi.')));
        }
        return;
      }
      if (!mounted) return;
      // Umpan balik ringkas yang tidak menghalangi form.
      setState(() => _loginBerhasil = true);
      await Future<void>.delayed(const Duration(milliseconds: 450));
      if (!mounted) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      if (!mounted) return;
      final pesan = pesanKhusus ??
          (tokenTersimpan
          ? 'Sesi login ditolak server saat memuat data. Silakan masuk lagi.'
          : (e is ApiException
              ? (e.jaringan
                  ? 'Tidak bisa terhubung. Periksa internet, lalu coba lagi.'
                  : (e.unauthorized
                      ? 'Nama pengguna atau kata sandi salah. Coba lagi.'
                      : e.statusCode == 429
                          ? 'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.'
                          : e.statusCode == 422
                              ? 'Periksa nama pengguna dan kata sandi Anda.'
                              : 'Server belum dapat memproses login. Coba lagi nanti.'))
              : 'Login gagal. Periksa koneksi, lalu coba lagi.'));
      setState(() => _pesanLogin = pesan);
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }
  @override
  Widget build(BuildContext context) => ManifestLoginView(
        username: username,
        password: pass,
        busy: sibuk,
        checkingSession: _cekSesi,
        signedIn: _loginBerhasil,
        errorMessage: _pesanLogin,
        onSubmit: masuk,
        onInputChanged: _hapusPesanLogin,
      );
}

// ---------- Kerangka + navigasi kaca melayang ala iOS ----------
/// Indeks tab aman terhadap jumlah halaman saat ini (role berubah
/// bisa menyusutkan pages dari 5 ke 2/1 selagi idx lama besar).
int idxShellAman(int idx, int jumlahHalaman) =>
    jumlahHalaman <= 0 ? 0 : idx.clamp(0, jumlahHalaman - 1);

/// Layar role tidak valid: error jelas + jalan keluar, bukan Shell
/// operasional tebakan dan bukan loop login.
class PeranTidakValidPage extends StatelessWidget {
  const PeranTidakValidPage({super.key});
  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.fromLTRB(22, 24, 22, 24),
        child: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            const Icon(CupertinoIcons.lock_shield_fill,
                size: 52, color: azureDeep),
            const SizedBox(height: 16),
            const Text('Role Akun Tidak Valid',
                textAlign: TextAlign.center, style: h1),
            const SizedBox(height: 10),
            const Text(pesanPeranTidakValid,
                textAlign: TextAlign.center, style: sub),
            const SizedBox(height: 22),
            CupertinoButton(
              color: azure,
              borderRadius: BorderRadius.circular(16),
              onPressed: () => paksaKeLogin(),
              child: const Text('Keluar / Login Ulang',
                  style: TextStyle(
                      fontWeight: FontWeight.w700, color: Colors.white)),
            ),
          ],
        ),
      );
}

Future<dynamic> simpanProfilPribadi(Map<String, String> fields,
    Uint8List? photo, String? filename) async {
  final role = peranPengguna;
  final username = usernamePengguna;
  if (!peranValid || (!hanyaTourLeader && (fields.isNotEmpty || photo == null))) {
    throw const ApiException('Akun ini hanya dapat mengubah foto profil sendiri.');
  }
  final path = hanyaTourLeader ? '/api/tour-leader/profile' : '/api/settings/profile/avatar';
  final response = photo == null
      ? await ApiClient.post(path, fields)
      : await ApiClient.uploadMultipart(path, fields: fields, fileField: 'photo',
          fileBytes: photo, filename: filename ?? 'profil.jpg', rejectRedirects: true);
  if (role != peranPengguna || username != usernamePengguna) {
    throw const ApiException('Akun sudah berubah.');
  }
  return response;
}

/// Scope hanya halaman root dock; halaman turunan di Navigator tetap punya tombol kembali.
Widget halamanTeamChat({bool dariTab = false}) => TeamChatPage(inDock:dariTab,api:TeamChatApi(
  get:ApiClient.get,post:(path,body)=>ApiClient.post(path,body),
  put:(path,body)=>ApiClient.put(path,body),
  upload:(path,fields,bytes)=>ApiClient.uploadMultipart(path,fields:fields,fileField:'photo',fileBytes:bytes,filename:'snap.jpg',rejectRedirects:true),
  openSnap:ApiClient.openTeamSnap,
  identity:()=>peranValid&&usernamePengguna!=null?'$peranPengguna:$usernamePengguna':'',
));

class _DockRoot extends InheritedWidget {
  const _DockRoot({required super.child});
  static bool of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<_DockRoot>() != null;
  @override
  bool updateShouldNotify(_DockRoot oldWidget) => false;
}
class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}
class _ShellState extends State<Shell> {
  int idx = 0;
  @override
  void initState() {
    super.initState();
    // SOS darurat: polling global selama aplikasi terbuka/login
    // untuk SEMUA role (Owner, Admin, Digital Marketing, tour
    // leader). Alarm penerima menyala terus sampai ditangani
    // Owner/Admin atau dibatalkan pengirim; berhenti saat
    // logout/401 (bersihkanStateSesi) atau Shell dispose.
    if (peranValid) {
      unawaited(_loadMenu());
      SosDaruratManager.mulai(
        get: ApiClient.get,
        post: (path, body) => ApiClient.post(path, body),
        peran: () => peranPengguna,
        username: () => usernamePengguna,
        navigatorKey: navigatorKey,
        halamanPeta: (sos) =>
            halamanSharelock(fokusLat: sos.lat, fokusLng: sos.lng),
      );
      unawaited(() async {
        String identity()=>peranValid&&usernamePengguna!=null?'$peranPengguna:$usernamePengguna':'';
        final actor=identity(),token=await TokenStore.read();
        if(!mounted||actor.isEmpty||identity()!=actor||token.isEmpty)return;
        SharelockSession.instance.bind(identity:identity,
          post:(path,body)=>ApiClient.postSharelockBound(path,body,token),
          terminal:(e)=>e is ApiException&&(e.statusCode==401||e.statusCode==403||e.statusCode==422),
          conflict:(e)=>e is ApiException&&e.statusCode==409,
          getStatus:()async{
            if(await TokenStore.read()!=token)throw const ApiException('Sesi Sharelock berubah.',statusCode:401);
            final response=await ApiClient.get('/api/sharelock/status',timeout:const Duration(seconds:12));
            if(await TokenStore.read()!=token)throw const ApiException('Sesi Sharelock berubah.',statusCode:401);
            return response;
          });
      }());
      // FCM SOS sesudah login: izin notifikasi + daftarkan token
      // perangkat ke server (POST /api/device-token lewat
      // ApiClient yang sama). Tanpa google-services.json ini
      // no-op dan polling di atas tetap jalan. Ketuk notifikasi
      // FCM membuka peta Sharelock terfokus ke pengirim; layar
      // merah SOS tampil dari polling.
      unawaited(FcmSos.aktifkanSetelahLogin(
        post: (path, body) => ApiClient.post(path, body),
        username: () => usernamePengguna,
        bukaSos: (payload) {
          navigatorKey.currentState?.push(CupertinoPageRoute(
              builder: (_) => halamanSharelock(
                  fokusLat: payload.lat, fokusLng: payload.lng)));
        },
      ));
    }
  }

  @override
  void dispose() {
    SosDaruratManager.berhenti(clearNative: false);
    super.dispose();
  }
  final _pernahDibuka = <int>{0};
  List<String> _customMenuKeys = [];
  int _menuGeneration = 0;
  List<String> get _dockKeys => nativeDockKeys(peranPengguna, _customMenuKeys);
  void _applyMenu(PersonalMenuSnapshot snapshot) {
    if (!mounted || snapshot.role != peranPengguna) return;
    ++_menuGeneration;
    final oldKey = _dockKeys[idxShellAman(idx, _dockKeys.length)];
    setState(() {
      _customMenuKeys = snapshot.customized ? snapshot.nativeSelected : [];
      final newKeys = _dockKeys;
      idx = newKeys.contains(oldKey) ? newKeys.indexOf(oldKey) : 0;
      _pernahDibuka..clear()..add(idx);
    });
  }
  Future<void> _loadMenu() async {
    final role = peranPengguna;
    final username = usernamePengguna;
    final generation = _menuGeneration;
    if (role == null) return;
    try {
      final raw = await ApiClient.get('/api/settings/menu');
      if (!mounted || generation != _menuGeneration ||
          role != peranPengguna || username != usernamePengguna) return;
      _applyMenu(PersonalMenuSnapshot.fromResponse(raw, role));
    } catch (_) {
      // Offline or previous server: default local dock remains available.
    }
  }
  Widget _dockPage(String key) => switch (key) {
    'dashboard' => hanyaOwner ? const OwnerReadPage(module:'dashboard') : const DashboardPage(),
    'trips' => hanyaOwner ? const OwnerReadPage() : const TripPage(),
    '_participants' => const ManifestPage(),
    '_reminder' => const ReminderPage(),
    'guidebooks' => BukuPanduanPage(api: apiParitas()),
    'packages' => PaketPage(api: apiParitas()),
    'keuangan' => const KeuanganPage(),
    'notifications' => hanyaOwner ? const OwnerDocumentsPage(module:'notifications') : const NotifikasiPage(),
    'invoice' => hanyaOwner ? const OwnerDocumentsPage(module:'invoice') : const InvoiceDashboardPage(),
    'invoice-advance' => hanyaOwner ? const OwnerReadPage(module: 'invoices') : const InvoiceTempleHubPage(),
    'penawaran' => hanyaOwner ? const OwnerDocumentsPage(module:'estimates') : const InvoiceTempleHubPage(tabAwal: 1),
    'trash' => hanyaOwner ? const OwnerDocumentsPage(module:'trash') : const SampahPage(),
    'laporan-trip' => halamanLaporanTl(dariTab: true),
    'pantau' => PantauPage(api: apiParitas()),
    'sharelock' => halamanSharelock(dariTab: true),
    'team-chat' => halamanTeamChat(dariTab:true),
    'marketing' => hanyaOwner ? const OwnerReadPage(module: 'contents') : const MarketingPage(dariTab: true),
    'ideas' => hanyaOwner ? const OwnerReadPage(module: 'ideas') : const MarketingPage(dariTab: true, tabAwal: 'Bank Ide'),
    'strategy' => hanyaOwner ? const OwnerReadPage(module:'strategy') : const MarketingPage(dariTab: true, tabAwal: 'Strategi'),
    'report' => hanyaOwner ? const OwnerReadPage(module: 'report') : const MarketingPage(dariTab: true, tabAwal: 'Laporan'),
    'tour-leader' => hanyaTourLeader ? const TripSayaPage() : const PeranTidakValidPage(),
    '_more' => LainnyaPage(onMenuChanged: _applyMenu, customDock: _customMenuKeys.isNotEmpty),
    _ => const PeranTidakValidPage(),
  };
  List<Widget> get pages => [for (final key in _dockKeys) _dockPage(key)];
  List<(IconData, String)> get items => [for (final key in _dockKeys) switch (key) {
    'dashboard' => (CupertinoIcons.square_grid_2x2_fill, 'Beranda'),
    'trips' => (CupertinoIcons.bus, 'Trip'),
    '_participants' => (CupertinoIcons.person_2_fill, 'Peserta'),
    '_reminder' => (CupertinoIcons.bell_fill, 'Reminder'),
    'guidebooks' => (CupertinoIcons.book_fill, 'Panduan'),
    'packages' => (CupertinoIcons.sparkles, 'Paket'),
    'keuangan' => (CupertinoIcons.money_dollar_circle_fill, 'Keuangan'),
    'notifications' => (CupertinoIcons.bell_fill, 'Notifikasi'),
    'invoice' => (CupertinoIcons.doc_text_fill, 'Invoice'),
    'invoice-advance' => (CupertinoIcons.bolt_fill, 'Invoice Plus'),
    'penawaran' => (CupertinoIcons.doc_on_doc_fill, 'Penawaran'),
    'trash' => (CupertinoIcons.trash_fill, 'Sampah'),
    'laporan-trip' => (CupertinoIcons.doc_text_fill, 'Laporan'),
    'pantau' => (CupertinoIcons.person_2_fill, 'Pantau'),
    'sharelock' => (CupertinoIcons.location_solid, 'Sharelock'),
    'team-chat' => (CupertinoIcons.chat_bubble_2_fill, 'Chat'),
    'marketing' => (CupertinoIcons.speaker_2_fill, 'Marketing'),
    'ideas' => (CupertinoIcons.lightbulb, 'Bank Ide'),
    'strategy' => (CupertinoIcons.list_bullet, 'Strategi'),
    'report' => (CupertinoIcons.chart_bar_fill, 'Laporan'),
    'tour-leader' => (CupertinoIcons.bus, 'Trip Saya'),
    '_more' => (CupertinoIcons.ellipsis_circle_fill, 'Lainnya'),
    _ => (CupertinoIcons.lock_shield_fill, 'Akses'),
  }];
  @override
  Widget build(BuildContext context) {
    final daftarPages = pages;
    final idxAman = idxShellAman(idx, daftarPages.length);
    _pernahDibuka.removeWhere((i) => i >= daftarPages.length);
    // Tab aktif hasil clamp wajib ikut dibangun walau belum pernah
    // dibuka pada jumlah halaman yang baru (layar tidak kosong).
    final dibuka = {..._pernahDibuka, idxAman};
    return Scaffold(
        body: GlassBg(child: Column(children: [
          bannerPeringatan(),
          ListenableBuilder(listenable: SharelockSession.instance, builder:(context,_) {
            final sl=SharelockSession.instance;
            if((!sl.sharing&&!sl.stopPending)||_dockKeys[idxAman]=='sharelock')return const SizedBox.shrink();
            return Padding(padding:const EdgeInsets.symmetric(horizontal:12,vertical:4),child:Row(children:[
              const Icon(CupertinoIcons.location_solid,color:azureDeep,size:16),const SizedBox(width:6),
              Expanded(child:Text(sl.stopPending?'Sharelock: berhenti belum dikonfirmasi':sl.needsStart||sl.lastSuccess==null?'Sharelock: menunggu konfirmasi GPS':sl.error!=null||DateTime.now().difference(sl.lastSuccess!)>const Duration(minutes:2)?'Sharelock: GPS/koneksi tertunda':'Sharelock sedang aktif',style:sub)),
              TextButton(onPressed:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>halamanSharelock())),child:const Text('Lihat')),
              TextButton(onPressed:sl.busy?null:()async{await sl.stop();},child:Text(sl.stopPending?'Coba lagi':'Matikan')),
            ]));
          }),
          // Tab yang pernah dibuka dipertahankan (Offstage) agar state
          // & posisi scroll tidak hilang saat pindah tab (audit 53);
          // tab yang belum dibuka tidak dibangun (hemat RAM 4GB).
          Expanded(
            child: Stack(
              children: [
                for (final i in dibuka)
                  Positioned.fill(
                    key: ValueKey(_dockKeys[i]),
                    child: Offstage(
                        offstage: idxAman != i, child: _DockRoot(child: daftarPages[i])),
                  ),
              ],
            ),
          ),
        ])),
        extendBody: true,
        // Navigasi ramping: item Expanded sama rata supaya tidak overflow
        // di layar sempit (320px) dan tidak makan banyak tempat vertikal.
        bottomNavigationBar: Padding(
          padding: const EdgeInsets.fromLTRB(12, 0, 12, 10),
          child: Glass(
            radius: 26, padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 6),
            child: Row(children: [
              for (var i = 0; i < items.length; i++)
                Expanded(child: GestureDetector(
                  onTap: () => setState(() {
                        idx = i;
                        _pernahDibuka.add(i);
                      }),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 320), curve: Curves.easeOutCubic,
                    constraints: const BoxConstraints(minHeight: 48),
                    padding: const EdgeInsets.symmetric(horizontal: 4, vertical: 7),
                    decoration: BoxDecoration(
                      color: idxAman == i
                          ? azure.withValues(alpha: 0.20)
                          : Colors.transparent,
                      borderRadius: BorderRadius.circular(22),
                      border: idxAman == i ? Border.all(color: Colors.white.withValues(alpha: 0.5)) : null,
                      boxShadow: idxAman == i
                          ? [BoxShadow(color: azure.withValues(alpha: 0.18), blurRadius: 12, offset: const Offset(0, 5))]
                          : null),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Icon(items[i].$1, size: 20, color: idxAman == i ? azureDeep : inkSoft),
                      Text(items[i].$2, maxLines: 1, overflow: TextOverflow.ellipsis,
                          style: TextStyle(fontSize: 10.5, color: idxAman == i ? ink : inkSoft, fontWeight: FontWeight.w700)),
                    ]),
                  ),
                )),
            ]),
          ),
        ),
      );
  }
}

Widget brandHeader(BuildContext context) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
      child: Row(children: [
        logoBarokah(height: 26),
        const Spacer(),
        if (hanyaOperasional) const _LoncengNotifikasi(),
      ]),
    );
/// Lonceng notifikasi admin + badge belum dibaca di header.
class _LoncengNotifikasi extends StatefulWidget {
  const _LoncengNotifikasi();
  @override
  State<_LoncengNotifikasi> createState() => _LoncengNotifikasiState();
}
class _LoncengNotifikasiState extends State<_LoncengNotifikasi> {
  @override
  Widget build(BuildContext context) {
    final belum = notifikasiBelumDibaca;
    return GestureDetector(
      onTap: () async {
        await Navigator.push(context,
            CupertinoPageRoute(builder: (_) => const NotifikasiPage()));
        if (mounted) setState(() {});
      },
      child: Stack(clipBehavior: Clip.none, children: [
        Container(
          width: 44, height: 44,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: Colors.white,
            border: Border.all(color: lineSoft)),
          child: const Icon(CupertinoIcons.bell_fill, color: ink, size: 19)),
        if (belum > 0)
          Positioned(
            top: -4, right: -4,
            child: Container(
              constraints: const BoxConstraints(minWidth: 20, minHeight: 20),
              padding: const EdgeInsets.symmetric(horizontal: 5),
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(99),
                gradient: const LinearGradient(colors: [Color(0xFFFFE29A), gold])),
              child: Center(child: Text(belum > 99 ? '99+' : '$belum',
                  style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: Color(0xFF4A3500)))))),
      ]),
    );
  }
}
Widget pageHeader(BuildContext context, String judul, String keterangan) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        brandHeader(context),
        Padding(
      padding: const EdgeInsets.fromLTRB(22, 10, 22, 8),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Container(width: 30, height: 3, margin: const EdgeInsets.only(bottom: 10),
              decoration: BoxDecoration(
                gradient: const LinearGradient(colors: [gold, Colors.transparent]),
                borderRadius: BorderRadius.circular(99))),
          Text(judul, style: h1),
          const SizedBox(height: 5),
          Text(keterangan, style: sub),
        ])),
        liveBadge(),
      ]),
        ),
      ],
    );

// ---------- Dashboard ----------
class DashboardPage extends StatefulWidget {
  const DashboardPage({super.key});
  @override
  State<DashboardPage> createState() => _DashboardPageState();
}
class _DashboardPageState extends State<DashboardPage> {
  @override
  Widget build(BuildContext context) {
    final peserta = liveTrips.fold(0, (a, t) => a + t.terisi);
    final uang = liveTrips.fold(0, (a, t) => a + t.uangMasuk);
    final sisa = liveTrips.fold(0, (a, t) => a + t.sisa);
    // ListView.builder: kartu trip (foto) hanya dibangun saat terlihat.
    return refreshable(context, ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        scrollCacheExtent: const ScrollCacheExtent.pixels(320),
        padding: const EdgeInsets.only(bottom: 120),
        itemCount: liveTrips.length + 2,
        itemBuilder: (context, idx) {
          if (idx == liveTrips.length + 1) return const SizedBox(height: 4);
          if (idx > 0) {
            return Padding(
              padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
              child: TripCard(liveTrips[idx - 1],
                  onChanged: () { if (mounted) setState(() {}); }));
          }
          return Column(children: [
      pageHeader(context, 'Halo, Admin', 'Ringkasan Barokah Tour Indonesia hari ini'),
      Padding(padding: const EdgeInsets.all(18), child: Glass(child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Uang masuk', style: sub),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(rp(uang), maxLines: 1,
                style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, color: ink)),
          ),
          const SizedBox(height: 6),
          Text('Dari ${liveTrips.length} keberangkatan aktif', style: sub),
        ]))),
      Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
        child: Row(children: [
          _stat('Trip aktif', '${liveTrips.length}', CupertinoIcons.bus),
          const SizedBox(width: 12),
          _stat('Peserta', '$peserta', CupertinoIcons.person_2_fill),
          const SizedBox(width: 12),
          _stat('Sisa kursi', '$sisa', CupertinoIcons.ticket_fill),
        ])),
      Padding(padding: const EdgeInsets.fromLTRB(22, 22, 22, 8),
          child: Text('Keberangkatan terdekat', style: cardTitle)),
      if (liveTrips.isEmpty)
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('Belum ada trip. Buat trip pertama langsung dari aplikasi ini.', style: sub),
            const SizedBox(height: 12),
            SizedBox(width: double.infinity, child: CupertinoButton(
              color: azure, borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 11),
              onPressed: () async {
                await Navigator.push(context,
                    CupertinoPageRoute(builder: (_) => const TripFormPage()));
                if (mounted) setState(() {});
              },
              child: const Text('Buat Trip Baru',
                  style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
          ]))),
          ]);
        }), () { if (mounted) setState(() {}); });
  }
  Widget _stat(String label, String nilai, IconData icon) => Expanded(
        child: Glass(padding: const EdgeInsets.all(14), child: Column(children: [
          Icon(icon, color: goldText, size: 22), const SizedBox(height: 6),
          FittedBox(
            fit: BoxFit.scaleDown,
            child: Text(nilai, maxLines: 1,
                style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: ink)),
          ),
          Text(label, style: sub, maxLines: 1, overflow: TextOverflow.ellipsis),
        ])));
}
class TripCard extends StatelessWidget {
  final Trip t;
  final VoidCallback? onChanged;
  const TripCard(this.t, {super.key, this.onChanged});
  @override
  Widget build(BuildContext context) => Glass(child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          // Foto event/trip; tanpa foto tampil banner aurora artistik.
          ClipRRect(
            borderRadius: BorderRadius.circular(18),
            child: gambarServer(t.photoUrl,
                height: 132,
                width: double.infinity,
                fit: BoxFit.cover,
                cacheWidth: 720,
                cadangan: const _ArtBanner()),
          ),
          const SizedBox(height: 14),
          Row(children: [
            Expanded(child: Text(t.nama, style: cardTitle,
                maxLines: 2, overflow: TextOverflow.ellipsis)),
            Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
              decoration: BoxDecoration(color: azure.withValues(alpha: 0.18), borderRadius: BorderRadius.circular(99)),
              child: Text(t.tanggal, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: ink))),
          ]),
          Text('${t.tujuan} • ${rp(t.harga)}/orang', style: sub),
          const SizedBox(height: 12),
          Container(height: 9, decoration: BoxDecoration(
              color: ink.withValues(alpha: 0.08), borderRadius: BorderRadius.circular(99),
              border: Border.all(color: azure.withValues(alpha: 0.10))),
            child: FractionallySizedBox(alignment: Alignment.centerLeft,
              widthFactor: t.kuota <= 0 ? 0 : (t.terisi / t.kuota).clamp(0, 1).toDouble(),
              child: Container(decoration: BoxDecoration(
                gradient: const LinearGradient(colors: [Color(0xFF0A9D74), azure, gold]),
                borderRadius: BorderRadius.circular(99))))),
          const SizedBox(height: 8),
          Wrap(spacing: 12, runSpacing: 2, children: [
            Text('Terisi ${t.terisi}/${t.kuota}', style: sub),
            Text(t.terisi > t.kuota
                    ? 'Sisa 0 kursi (melebihi kuota ${t.terisi - t.kuota})'
                    : 'Sisa ${t.sisa} kursi',
                style: const TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13)),
            Text(rp(t.uangMasuk), style: const TextStyle(color: Color(0xFF0A9D74), fontWeight: FontWeight.w700, fontSize: 13)),
          ]),
          const SizedBox(height: 10),
          Row(children: [
            Expanded(child: CupertinoButton(
              color: gold, borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed: () => Navigator.push(context,
                CupertinoPageRoute(builder: (_) => DenahPage(trip: t))),
              child: const Text('Denah Duduk', maxLines: 1, overflow: TextOverflow.ellipsis, style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
            const SizedBox(width: 8),
            _tombolKecil(CupertinoIcons.pencil, 'Edit', () async {
              await Navigator.push(context,
                  CupertinoPageRoute(builder: (_) => TripFormPage(trip: t)));
              onChanged?.call();
            }),
            const SizedBox(width: 8),
            _tombolKecil(CupertinoIcons.chart_bar_fill, 'Laporan', () =>
                Navigator.push(context, CupertinoPageRoute(
                    builder: (_) => LaporanPage(tripIdAwal: t.id)))),
            const SizedBox(width: 8),
            _tombolKecil(CupertinoIcons.trash_fill, 'Hapus',
                () => hapusTrip(context, t, onChanged), merah: true),
          ]),
          const SizedBox(height: 8),
          Row(children: [
            Expanded(child: CupertinoButton(
              color: azure.withValues(alpha: 0.10),
              borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed: () => duplikatTrip(context, t, onChanged),
              child: const Text('Duplikat / Template Trip',
                  style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 12.5)))),
            const SizedBox(width: 8),
            Expanded(child: CupertinoButton(
              color: azure.withValues(alpha: 0.10),
              borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed: () async {
                await Navigator.push(context,
                    CupertinoPageRoute(builder: (_) => TripFormPage(trip: t)));
                onChanged?.call();
              },
              child: const Text('Foto Trip: Upload/Ganti/Hapus',
                  style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 12.5)))),
          ]),
        ]));
  // Expanded + label ellipsis: di layar 320px font besar, lebar intrinsik
  // Edit/Laporan/Hapus membuat Row aksi overflow (202px).
  Widget _tombolKecil(IconData icon, String label, VoidCallback onTap,
          {bool merah = false}) =>
      Expanded(child: CupertinoButton(
        padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 13),
        color: merah
            ? const Color(0xFFD63A55).withValues(alpha: 0.85)
            : azure.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(14),
        onPressed: onTap,
        child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
          Icon(icon, size: 14, color: merah ? Colors.white : ink), const SizedBox(width: 4),
          Flexible(child: Text(label, maxLines: 1, overflow: TextOverflow.ellipsis,
              style: TextStyle(
              fontSize: 12, color: merah ? Colors.white : ink, fontWeight: FontWeight.w700))),
        ])));
}

/// Banner aurora artistik pengganti foto event yang belum di-upload.
class _ArtBanner extends StatelessWidget {
  const _ArtBanner();
  @override
  Widget build(BuildContext context) => Container(
        height: 132, width: double.infinity,
        decoration: const BoxDecoration(gradient: auroraGradient),
        child: Stack(children: [
          Positioned(top: -34, right: -20, child: _Orb(120, Colors.white.withValues(alpha: 0.28))),
          Positioned(bottom: -44, left: 30, child: _Orb(130, artPink.withValues(alpha: 0.4))),
          const Center(child: Icon(CupertinoIcons.photo_fill, color: azureDeep, size: 40)),
        ]),
      );
}

// ---------- Trip ----------
class TripPage extends StatefulWidget {
  const TripPage({super.key});
  @override
  State<TripPage> createState() => _TripPageState();
}
class _TripPageState extends State<TripPage> {
  @override
  Widget build(BuildContext context) => refreshable(
        context,
        ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.only(bottom: 120),
          itemCount: liveTrips.length + 2,
          itemBuilder: (context, i) {
            if (i == 0) {
              return Column(children: [
                pageHeader(context, 'Daftar Trip', 'Data trip asli dari server live'),
                const SizedBox(height: 10),
              ]);
            }
            if (i == liveTrips.length + 1) {
              return Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
                child: SizedBox(height: 52, child: CupertinoButton(
                  color: azure, borderRadius: BorderRadius.circular(18),
                  onPressed: () async {
                    await Navigator.push(context,
                        CupertinoPageRoute(builder: (_) => const TripFormPage()));
                    if (mounted) setState(() {});
                  },
                  child: const Text('Buat Trip Baru',
                      style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white)))));
            }
            return Padding(
                padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                child: TripCard(liveTrips[i - 1],
                    onChanged: () { if (mounted) setState(() {}); }));
          },
        ),
        () { if (mounted) setState(() {}); },
      );
}

// ---------- Manifest peserta ----------
class ManifestPage extends StatefulWidget {
  /// Awal pencarian/filter dari Pencarian Global (ketuk hasil).
  final String cariAwal;
  final int tripFilterIdAwal;
  const ManifestPage({super.key, this.cariAwal = '', this.tripFilterIdAwal = 0});
  @override
  State<ManifestPage> createState() => _ManifestPageState();
}
class _ManifestPageState extends State<ManifestPage> {
  String filter = 'Semua';
  String cari = '';
  int tripFilterId = 0; // 0 = semua trip
  late final TextEditingController _cariC =
      TextEditingController(text: widget.cariAwal);
  @override
  void initState() {
    super.initState();
    cari = widget.cariAwal;
    tripFilterId = widget.tripFilterIdAwal;
  }
  @override
  void dispose() {
    _cariC.dispose();
    super.dispose();
  }
  @override
  Widget build(BuildContext context) {
    // Refund tidak tampil sebagai peserta aktif; hanya di filter Refund.
    final q = cari.trim().toLowerCase();
    final list = livePeserta.where((p) =>
        (tripFilterId == 0 || p.tripId == tripFilterId) &&
        (q.isEmpty ||
            p.nama.toLowerCase().contains(q) ||
            p.wa.contains(q) ||
            // WA: "0859…" dan "62859…" sama-sama ketemu.
            (q.replaceAll(RegExp(r'\D'), '').length >= 3 &&
                normalisasiWa(p.wa).contains(normalisasiWa(q))) ||
            p.tripNama.toLowerCase().contains(q)) &&
        (filter == 'Refund'
            ? p.refund
            : (!p.refund && (filter == 'Semua' || p.status == filter)))).toList();
    return refreshable(context, ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      scrollCacheExtent: const ScrollCacheExtent.pixels(320),
      padding: const EdgeInsets.only(bottom: 120),
      itemCount: list.length + (list.isEmpty ? 2 : 1),
      itemBuilder: (context, idx) {
        if (list.isEmpty && idx == 1) {
          return Padding(
            padding: const EdgeInsets.fromLTRB(18, 4, 18, 12),
            child: Glass(child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Tidak ada peserta yang cocok', style: cardTitle),
                const SizedBox(height: 4),
                Text(livePeserta.isEmpty
                    ? 'Belum ada peserta di server. Tambah peserta atau '
                        'import CSV untuk memulai manifest.'
                    : 'Coba ubah kata pencarian, filter status, atau '
                        'pilihan trip di atas.',
                    style: sub),
              ],
            )),
          );
        }
        if (idx == 0) {
          return Column(children: [
      pageHeader(context, 'Manifest Peserta', 'Status DP & lunas terhitung otomatis'),
      Padding(padding: const EdgeInsets.fromLTRB(18, 10, 18, 12),
        child: Wrap(spacing: 0, runSpacing: 8, children: [
          for (final f in ['Semua', 'Belum DP', 'Sudah DP', 'Lunas', 'Refund'])
            Padding(padding: const EdgeInsets.only(right: 8),
              child: GestureDetector(
                onTap: () => setState(() => filter = f),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
                  decoration: BoxDecoration(
                    color: filter == f ? azure.withValues(alpha: 0.20) : azure.withValues(alpha: 0.08),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: lineSoft)),
                  child: Text(f, style: TextStyle(color: ink, fontSize: 12, fontWeight: FontWeight.w700))))),
        ])),
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 10),
        child: CupertinoSearchTextField(
          controller: _cariC,
          placeholder: 'Cari nama, nomor WA, atau nama trip',
          style: const TextStyle(color: ink),
          backgroundColor: azure.withValues(alpha: 0.10),
          onChanged: (v) => setState(() => cari = v),
        )),
      if (liveTrips.isNotEmpty)
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: pilihanChip(
            [('Semua Trip', tripFilterId == 0),
             for (final t in liveTrips) ('${t.nama} • ${t.tanggal}', t.id == tripFilterId)],
            (i) => setState(() => tripFilterId = i == 0 ? 0 : liveTrips[i - 1].id),
          )),
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: Row(children: [
          Expanded(child: CupertinoButton(
            color: azure, borderRadius: BorderRadius.circular(16),
            padding: const EdgeInsets.symmetric(vertical: 12),
            onPressed: () async {
              await Navigator.push(context, CupertinoPageRoute(
                  builder: (_) => const PesertaFormPage()));
              if (mounted) setState(() {});
            },
            child: const Text('Tambah Peserta',
                style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
          const SizedBox(width: 10),
          Expanded(child: CupertinoButton(
            color: gold, borderRadius: BorderRadius.circular(16),
            padding: const EdgeInsets.symmetric(vertical: 12),
            onPressed: () async {
              await Navigator.push(context, CupertinoPageRoute(
                  builder: (_) => const ImportPesertaPage()));
              if (mounted) setState(() {});
            },
            child: const Text('Import Peserta',
                style: TextStyle(color: navy, fontWeight: FontWeight.w800)))),
        ])),
          ]);
        }
        final p = list[idx - 1];
        return RepaintBoundary(child: Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              CircleAvatar(backgroundColor: azure.withValues(alpha: 0.22),
                  child: Text(p.nama.trim().isEmpty ? '?' : p.nama.trim().split(' ').last[0], style: const TextStyle(color: ink, fontWeight: FontWeight.w800))),
              const SizedBox(width: 12),
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(p.nama, style: cardTitle,
                    maxLines: 2, overflow: TextOverflow.ellipsis),
                Text('${p.tripNama.isEmpty ? 'Trip belum termuat' : p.tripNama}'
                    '${p.tripTanggal.isEmpty ? '' : ' • ${p.tripTanggal}'}',
                    style: const TextStyle(color: azureDeep, fontSize: 12.5, fontWeight: FontWeight.w700)),
                Text('${p.jumlah} orang • ${p.titik} • dari ${p.sumber}${p.kursi.isEmpty ? '' : ' • Kursi ${p.kursi.join(', ')}'}', style: sub),
              ])),
              if (p.catatanPenting > 0) ...[
                Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                  decoration: BoxDecoration(
                      gradient: const LinearGradient(colors: [Color(0xFFFFE29A), gold]),
                      borderRadius: BorderRadius.circular(99)),
                  child: Text('★ ${p.catatanPenting} penting',
                      style: const TextStyle(color: Color(0xFF4A3500), fontSize: 11, fontWeight: FontWeight.w800))),
                const SizedBox(width: 6),
              ],
              Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(color: p.statusColor.withValues(alpha: 0.22), borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: p.statusColor)),
                child: Text(p.status, style: TextStyle(color: p.statusColor, fontSize: 11, fontWeight: FontWeight.w800))),
            ]),
            const SizedBox(height: 10),
            Text('Dibayar ${rp(p.dibayar)} dari ${rp(p.total)}', style: sub),
            const SizedBox(height: 10),
            // Catatan peserta: permintaan khusus, alergi, janji pelunasan.
            Row(children: [
              const Expanded(child: Text('Catatan Peserta',
                  style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13))),
              GestureDetector(
                onTap: () => _editCatatan(p),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 13),
                  decoration: BoxDecoration(
                    color: azure.withValues(alpha: 0.10),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: lineSoft)),
                  child: const Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(CupertinoIcons.plus, size: 13, color: ink),
                    SizedBox(width: 4),
                    Text('Tambah Catatan', style: TextStyle(fontSize: 11.5, color: ink, fontWeight: FontWeight.w700)),
                  ]))),
            ]),
            if (p.catatan.isEmpty)
              Padding(padding: const EdgeInsets.only(top: 5),
                child: Text('Belum ada catatan. Contoh: alergi udang, minta kursi depan, janji pelunasan tanggal 10.', style: sub)),
            for (final c in p.catatan)
              GestureDetector(
                onTap: () => _editCatatan(p, c),
                child: Container(
                  width: double.infinity,
                  margin: const EdgeInsets.only(top: 8),
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(14),
                    color: c.penting
                        ? gold.withValues(alpha: 0.22)
                        : azure.withValues(alpha: 0.06),
                    border: Border.all(
                        color: c.penting ? gold : lineSoft)),
                  child: Text('${c.penting ? '★ Penting • ' : ''}${c.isi}',
                      style: const TextStyle(color: ink, fontSize: 12.5, height: 1.35)))),
            const SizedBox(height: 10),
            if (!p.refund) Row(children: [
              _aksi(CupertinoIcons.chat_bubble_fill, p.status == 'Lunas' ? 'Bukti Lunas' : 'Tagih WA',
                  () => _wa(p)),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.money_dollar_circle_fill, 'Catat Bayar',
                  () => _catatBayar(p)),
            ]),
            const SizedBox(height: 8),
            if (!p.refund) Row(children: [
              _aksi(CupertinoIcons.bus, p.kursi.isEmpty
                  ? 'Pilih Kursi${p.dibayar <= 0 ? ' ⚠ Belum DP' : ''}'
                  : 'Kursi ${p.kursi.join(', ')} • Ganti', () async {
                // Trip ASLI peserta (bukan dummy): kursi terisi terlihat.
                final tripAsli = liveTrips.where((t) => t.id == p.tripId).firstOrNull ??
                    Trip(p.tripNama, p.tripTanggal, p.titik, 0, 50, 0, 0,
                        id: p.tripId, berangkat: p.berangkat);
                await Navigator.push(context,
                    CupertinoPageRoute(builder: (_) =>
                        DenahPage(trip: tripAsli, pilihUntuk: p)));
                if (mounted) setState(() {});
              }),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.eye_fill, 'Preview Invoice', () => _previewInvoice(p)),
              if (p.dibayar > 0) ...[
                const SizedBox(width: 8),
                _aksi(CupertinoIcons.doc_text_fill, 'Kirim Invoice WA', () => _invoiceWa(p)),
              ],
            ]),
            const SizedBox(height: 8),
            Row(children: [
              _aksi(CupertinoIcons.pencil, 'Edit Peserta', () async {
                await Navigator.push(context, CupertinoPageRoute(
                    builder: (_) => PesertaFormPage(peserta: p)));
                if (mounted) setState(() {});
              }),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.trash_fill, 'Hapus Peserta',
                  () => hapusPeserta(context, p,
                      () { if (mounted) setState(() {}); })),
            ]),
            const SizedBox(height: 8),
            Row(children: [
              if (!p.refund && p.sisaBayar > 0) ...[
                _aksi(CupertinoIcons.checkmark_seal_fill,
                    'Lunasi ${rp(p.sisaBayar)}',
                    () => lunasiPeserta(context, p,
                        () { if (mounted) setState(() {}); })),
                const SizedBox(width: 8),
              ],
              _aksi(CupertinoIcons.list_bullet, 'Riwayat Bayar',
                  () => riwayatPembayaran(context, p,
                      () { if (mounted) setState(() {}); })),
            ]),
            const SizedBox(height: 8),
            Row(children: [
              _aksi(CupertinoIcons.doc_text_fill, 'Terbitkan Invoice',
                  () => terbitkanInvoice(context, p,
                      () { if (mounted) setState(() {}); })),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.arrow_2_circlepath, 'Reschedule',
                  () => reschedulePeserta(context, p,
                      () { if (mounted) setState(() {}); })),
              if (!p.refund) ...[
                const SizedBox(width: 8),
                _aksi(CupertinoIcons.arrow_uturn_left_circle_fill, 'Refund',
                    () => refundPeserta(context, p,
                        () { if (mounted) setState(() {}); })),
              ],
            ]),
            const SizedBox(height: 8),
            Row(children: [
              _aksi(CupertinoIcons.pencil_circle_fill, 'Custom Invoice',
                  () => customInvoiceDialog(context, p,
                      () { if (mounted) setState(() {}); })),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.printer_fill, 'Cetak / PDF Invoice',
                  () => bagikanInvoicePdf(p)),
            ]),
            if (p.refund && p.refundAmount > 0)
              Padding(padding: const EdgeInsets.only(top: 8),
                child: Text('Refund tercatat: ${rp(p.refundAmount)}'
                    '${p.refundAt.isEmpty ? '' : ' • ${p.refundAt}'}'
                    '${p.refundNote.isEmpty ? '' : '\nAlasan: ${p.refundNote}'}',
                    style: sub)),
            if (p.riwayatReschedule.isNotEmpty)
              Padding(padding: const EdgeInsets.only(top: 8),
                child: Text('Riwayat reschedule: ${p.riwayatReschedule}',
                    style: sub)),
          ]))));
      },
    ), () { if (mounted) setState(() {}); });
  }
  /// Tambah/edit/hapus catatan peserta. Tersambung ke
  /// POST/PUT/DELETE /api/participants/{id}/notes di server live.
  void _editCatatan(Peserta p, [CatatanPeserta? catatan]) {
    final controller = TextEditingController(text: catatan?.isi ?? '');
    var penting = catatan?.penting ?? false;
    showCupertinoModalPopup<void>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Container(
          padding: EdgeInsets.fromLTRB(20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
          child: SafeArea(
            top: false,
            child: Column(mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(catatan == null ? 'Tambah Catatan' : 'Edit Catatan',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: ink)),
              Text(p.nama, style: sub),
              const SizedBox(height: 14),
              CupertinoTextField(
                controller: controller, maxLines: 3, autofocus: true,
                placeholder: 'Permintaan khusus / alergi / janji pelunasan tanggal berapa',
                style: const TextStyle(color: ink),
                placeholderStyle: const TextStyle(color: inkSoft),
                decoration: BoxDecoration(
                  color: azure.withValues(alpha: 0.08),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: lineSoft))),
              const SizedBox(height: 12),
              Row(children: [
                const Expanded(child: Text('Tandai penting',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w700))),
                CupertinoSwitch(
                  value: penting,
                  activeTrackColor: gold,
                  onChanged: (v) => setSheet(() => penting = v)),
              ]),
              const SizedBox(height: 14),
              Row(children: [
                if (catatan != null) ...[
                  Expanded(child: CupertinoButton(
                    color: const Color(0xFFD63A55).withValues(alpha: 0.85),
                    borderRadius: BorderRadius.circular(16),
                    onPressed: () async {
                      final ok = await jalankanAksi(
                          context, 'Gagal menghapus catatan',
                          () => catatan.id > 0
                              ? hapusDenganIdempotency('/api/notes/${catatan.id}')
                              : Future.value(null),
                          kunci: 'catatan-hapus-${catatan.id}',
                          hanya: {'peserta'});
                      if (mounted) setState(() {});
                      if (ok && ctx.mounted) Navigator.pop(ctx);
                    },
                    child: const Text('Hapus', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
                  const SizedBox(width: 10),
                ],
                Expanded(child: CupertinoButton(
                  color: gold, borderRadius: BorderRadius.circular(16),
                  onPressed: () async {
                    final isi = controller.text.trim();
                    if (isi.isEmpty) return;
                    final body = {'body': isi, 'is_important': penting};
                    final lingkupIdem =
                        'catatan-${p.id}-${catatan?.id ?? 0}';
                    final kunciIdem =
                        kunciIdempotencyStabil(lingkupIdem, body);
                    final ok = await jalankanAksi(
                        context, 'Gagal menyimpan catatan',
                        () async {
                          final r = catatan == null
                              ? await ApiClient.post(
                                  '/api/participants/${p.id}/notes',
                                  {...body, 'idempotency_key': kunciIdem},
                                  idempotencyKey: kunciIdem)
                              : await ApiClient.put(
                                  '/api/notes/${catatan.id}',
                                  {...body, 'idempotency_key': kunciIdem},
                                  idempotencyKey: kunciIdem);
                          lupakanKunciIdempotency(lingkupIdem, body);
                          return r;
                        },
                        kunci: 'catatan-simpan-${p.id}-${catatan?.id ?? 0}',
                        hanya: {'peserta'});
                    if (mounted) setState(() {});
                    if (ok && ctx.mounted) Navigator.pop(ctx);
                  },
                  child: const Text('Simpan Catatan',
                      style: TextStyle(color: Color(0xFF4A3500), fontWeight: FontWeight.w800)))),
              ]),
            ]),
          ),
        ),
      ),
    );
  }
  Future<void> _catatBayar(Peserta p) async {
    await catatPembayaranDialog(context,
        participantId: p.id, nama: p.nama, sisa: p.sisaBayar);
    if (mounted) setState(() {});
  }
  Widget _aksi(IconData icon, String label, VoidCallback onTap) => Expanded(
        child: CupertinoButton(
          padding: const EdgeInsets.symmetric(vertical: 14),
          color: azure.withValues(alpha: 0.10), borderRadius: BorderRadius.circular(14),
          onPressed: onTap,
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, size: 15, color: ink), const SizedBox(width: 5),
            Flexible(child: Text(label, overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: ink, fontWeight: FontWeight.w700))),
          ])));
  /// Pratinjau invoice persis format contoh asli sebelum kirim WA/cetak.
  /// Nilai diambil langsung dari data peserta saat dibuka (update langsung).
  void _previewInvoice(Peserta p) {
    final sisa = p.total - p.dibayar;
    showCupertinoModalPopup<void>(
      context: context,
      builder: (ctx) => Container(
        height: MediaQuery.of(ctx).size.height * 0.92,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: SafeArea(
          top: false,
          child: Column(children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 18, 14, 10),
              child: Row(children: [
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('Preview Invoice',
                      style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
                  Text(p.nama, style: sub),
                ])),
                CupertinoButton(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                  color: azure.withValues(alpha: 0.10),
                  borderRadius: BorderRadius.circular(99),
                  onPressed: () => Navigator.pop(ctx),
                  child: const Text('Tutup', style: TextStyle(color: ink, fontWeight: FontWeight.w700)),
                ),
              ]),
            ),
            Expanded(child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: _InvoiceSheet.dariPengaturan(p: p, sisa: sisa < 0 ? 0 : sisa),
            )),
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
              child: Column(children: [
                Row(children: [
                  Expanded(child: CupertinoButton(
                    color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(16),
                    onPressed: () { Navigator.pop(ctx); _invoiceWa(p); },
                    child: const Text('Kirim Invoice via WA',
                        style: TextStyle(color: Color(0xFF04351B), fontWeight: FontWeight.w800)),
                  )),
                  const SizedBox(width: 8),
                  Expanded(child: CupertinoButton(
                    color: azure.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(16),
                    onPressed: () => bagikanInvoicePdf(p),
                    child: const Text('Cetak / Bagikan PDF',
                        style: TextStyle(color: ink, fontWeight: FontWeight.w800)),
                  )),
                ]),
                const SizedBox(height: 8),
                SizedBox(width: double.infinity, child: CupertinoButton(
                  color: gold, borderRadius: BorderRadius.circular(16),
                  onPressed: () {
                    Navigator.pop(ctx);
                    customInvoiceDialog(context, p,
                        () { if (mounted) setState(() {}); });
                  },
                  child: const Text('Custom Invoice Peserta Ini',
                      style: TextStyle(color: navy, fontWeight: FontWeight.w800)),
                )),
              ]),
            ),
          ]),
        ),
      ),
    );
  }
  Future<void> _invoiceWa(Peserta p) async {
    var teksServer = p.invoiceText;
    try {
      final r = await ApiClient.get('/api/participants/${p.id}/invoice');
      final data = r is Map ? (r['data'] ?? r) : null;
      if (data is Map && _teks(data['invoice_text']).isNotEmpty) {
        teksServer = _teks(data['invoice_text']);
      }
    } catch (_) {
      // Pakai invoice_text yang sudah dimuat dari manifest server.
    }
    if (teksServer.isEmpty) {
      if (mounted) _info(context, 'Teks invoice dari server belum tersedia.');
      return;
    }
    if (!await bukaWa(p.wa, teksServer) && mounted) {
      _info(context,
          'Tidak bisa membuka WhatsApp. Periksa aplikasi WhatsApp di HP ini, lalu coba lagi.');
    }
  }
  Future<void> _wa(Peserta p) async {
    final teks = p.status == 'Lunas'
        ? 'Halo ${p.nama}, pembayaran Anda sudah LUNAS. Terima kasih, sampai jumpa di titik kumpul ${p.titik}. — Barokah Tour Indonesia'
        : 'Halo ${p.nama}, mengingatkan pembayaran trip Anda: sudah dibayar ${rp(p.dibayar)} dari ${rp(p.total)}. Ditunggu pelunasannya ya. — Barokah Tour Indonesia';
    // Link server tidak valid/gagal -> fallback nomor WA peserta.
    final terbuka = await bukaWaDenganFallback(
        link: p.billingLink, nomor: p.wa, teks: teks);
    if (!terbuka && mounted) {
      _info(context,
          'Tidak bisa membuka WhatsApp. Nomor ${p.wa} mungkin tidak valid atau WhatsApp belum terpasang.');
    }
  }
}
/// Pesan info tanpa BuildContext lokal (kegagalan share sheet/WA dari
/// helper): tetap tampil ke admin, tidak diam di log saja.
void infoGlobal(String pesan) {
  final ctx = navigatorKey.currentContext;
  if (ctx != null) _info(ctx, pesan);
}

void _info(BuildContext c, String pesan) => showCupertinoDialog(
      context: c,
      builder: (_) => CupertinoAlertDialog(
        title: const Text('My Team Barokah'), content: Text(pesan),
        actions: [CupertinoDialogAction(child: const Text('Oke'), onPressed: () => Navigator.pop(c))]));

/// Lembar invoice pratinjau: kop/bank/terms/TTD dari pengaturan server
/// (GET /api/invoice-settings), trip/peserta dari data asli. Tidak ada
/// nilai hardcoded; bila pengaturan belum termuat tampil placeholder jujur.
class _InvoiceSheet extends StatelessWidget {
  final Peserta p; final int sisa;
  final String companyName, brandName, address, mobile, telephone, email,
      website, bankLine, bankAccountName, terms, signerName, issuedBy;
  final bool pengaturanTermuat;
  const _InvoiceSheet({required this.p, required this.sisa,
    this.companyName = '', this.brandName = '', this.address = '',
    this.mobile = '', this.telephone = '', this.email = '', this.website = '',
    this.bankLine = '', this.bankAccountName = '', this.terms = '',
    this.signerName = '', this.issuedBy = '', this.pengaturanTermuat = false});

  /// Dari pengaturan server live; [override] = editan form yang belum disimpan.
  factory _InvoiceSheet.dariPengaturan({required Peserta p, required int sisa,
      Map<String, String>? override}) {
    final st = override ?? liveInvoiceSettings;
    String v(String k) => (st[k] ?? '').trim();
    final bank = [v('bank_name'), v('bank_account_number')]
        .where((e) => e.isNotEmpty).join(' ');
    // Website hanya ditampilkan bila host resmi terkunci; website lama
    // bermasalah dari data server tidak ikut tercetak di invoice.
    final web = v('website');
    final webHost = Uri.tryParse(web.startsWith('http') ? web : 'https://$web')?.host ?? '';
    return _InvoiceSheet(
      p: p, sisa: sisa,
      pengaturanTermuat: override != null || invoiceSettingsDimuat,
      companyName: v('company_name'), brandName: v('brand_name'),
      address: v('address'), mobile: v('mobile'), telephone: v('telephone'),
      email: v('email'),
      website: webHost == 'manifest.barokahevent.com' ? web : '',
      bankLine: bank, bankAccountName: v('bank_account_name'),
      terms: v('terms'),
      signerName: p.invoiceSignerName.isNotEmpty ? p.invoiceSignerName : v('signer_name'),
      issuedBy: p.invoiceIssuedBy,
    );
  }
  static const green = Color(0xFF0A8A5F);
  String _fmt(int v) => '${rp(v).substring(2)},00';
  String get _tripLabel => p.tripNama.trim().isEmpty
      ? '(trip belum termuat dari server)'
      : '${p.tripNama}${p.tripTanggal.trim().isEmpty ? '' : ' (${p.tripTanggal})'}';
  @override
  Widget build(BuildContext context) {
    final kop = [
      if (companyName.isNotEmpty) companyName,
      if (brandName.isNotEmpty) brandName,
      if (address.isNotEmpty) address,
      if (mobile.isNotEmpty) 'Mobile: $mobile',
      if (telephone.isNotEmpty) 'Telephone: $telephone',
      if (email.isNotEmpty) 'Email: $email',
      if (website.isNotEmpty) website,
    ];
    // Tanggal invoice ASLI dari server, sama seperti PDF. Belum
    // diterbitkan = jujur belum ada tanggal, bukan tanggal hari ini.
    final tanggalInvoice = p.invoiceIssuedAt.isEmpty
        ? '— (belum diterbitkan)'
        : _tanggalId(p.invoiceIssuedAt);
    const teks = TextStyle(color: Color(0xFF111111), fontSize: 12.5);
    // Responsif layar sempit sama seperti lembar Advance: padding/logo
    // mengecil, blok Bill To, bank/total, terms/TTD ditumpuk vertikal.
    return LayoutBuilder(builder: (context, c) {
      final sempit = c.maxWidth < 360;
      final billTo = Text(
          'Bill To\n$_tripLabel (${p.jumlah} pax) an ${p.nama}',
          style: teks.copyWith(fontSize: 13, height: 1.45));
      final meta = Text(
          'Invoice No : ${p.invoiceNumber.isEmpty ? '—' : p.invoiceNumber}\n'
          'Invoice Date : $tanggalInvoice'
          '${p.invoiceDueDate.isEmpty ? '' : '\nDue Date : ${_tanggalId(p.invoiceDueDate)}'}',
          textAlign: sempit ? TextAlign.left : TextAlign.right,
          style: const TextStyle(
              color: green, fontSize: 13, fontWeight: FontWeight.w700, height: 1.5));
      final bankTeks = Text(
          bankLine.isEmpty
              ? 'Payment Instructions\n(rekening bank belum termuat dari server)'
              : 'Payment Instructions\nSend to bank\n$bankLine'
                  '${bankAccountName.isEmpty ? '' : '\na.n $bankAccountName'}',
          style: teks.copyWith(height: 1.5));
      final totalKolom = Column(
          crossAxisAlignment:
              sempit ? CrossAxisAlignment.start : CrossAxisAlignment.end,
          children: [
            Text('Subtotal  Rp ${_fmt(p.total)}',
                style: teks.copyWith(fontWeight: FontWeight.w700)),
            Text('Total  Rp ${_fmt(p.total)}',
                style: teks.copyWith(fontWeight: FontWeight.w700)),
            Text('Paid  Rp ${_fmt(p.dibayar)}', style: teks),
            Text('Balance Due  Rp ${_fmt(sisa)}',
                style: const TextStyle(
                    color: green, fontSize: 13, fontWeight: FontWeight.w800)),
          ]);
      final termsTeks = Text(
          p.invoiceCustomTerms.isNotEmpty
              ? 'Terms\n${p.invoiceCustomTerms}'
              : (terms.isEmpty ? 'Terms\n—' : 'Terms\n$terms'),
          style: teks.copyWith(fontSize: 12, height: 1.5));
      final ttdKolom = Column(children: [
        gambarServer(p.invoiceSignatureUrl,
            height: 52,
            cacheWidth: 360,
            cadangan: fallbackTandaTangan(signerName)),
        Text(signerName.isEmpty ? '—' : signerName,
            style: teks.copyWith(fontWeight: FontWeight.w700)),
        if (issuedBy.isNotEmpty)
          Text('Dibuat oleh: $issuedBy',
              style: const TextStyle(color: Color(0xFF555555), fontSize: 11)),
      ]);
      return Container(
        padding:
            EdgeInsets.fromLTRB(sempit ? 16 : 24, 26, sempit ? 16 : 24, 22),
        decoration: BoxDecoration(
            color: Colors.white, borderRadius: BorderRadius.circular(18)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Center(
              child: Text('INVOICE',
                  style: TextStyle(
                      color: green,
                      fontSize: 28,
                      fontWeight: FontWeight.w800,
                      letterSpacing: 0.5))),
          const SizedBox(height: 14),
          if (!pengaturanTermuat)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              margin: const EdgeInsets.only(bottom: 12),
              decoration: BoxDecoration(
                  color: const Color(0xFFFFF3CD),
                  borderRadius: BorderRadius.circular(10)),
              child: const Text(
                  'Pengaturan invoice belum termuat dari server. Kop, bank, dan '
                  'penanda tangan belum bisa ditampilkan — periksa koneksi lalu '
                  'tarik layar untuk refresh, atau buka Pengaturan Invoice.',
                  style: TextStyle(
                      color: Color(0xFF664D03), fontSize: 12.5, height: 1.4)),
            ),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(
                child: Text(
                    kop.isEmpty
                        ? '(kop perusahaan belum termuat)'
                        : kop.join('\n'),
                    style: teks.copyWith(height: 1.45))),
            const SizedBox(width: 10),
            logoBarokah(width: sempit ? 84 : 118),
          ]),
          const Divider(color: green, thickness: 1.5, height: 30),
          if (sempit) ...[
            billTo,
            const SizedBox(height: 8),
            meta,
          ] else
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: billTo),
              const SizedBox(width: 12),
              meta,
            ]),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
            color: green,
            child: Row(children: [
              const Expanded(
                  child: Text('Description',
                      style: TextStyle(
                          color: Colors.white,
                          fontWeight: FontWeight.w700,
                          fontSize: 12.5))),
              const Text('Qty',
                  style: TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 12.5)),
              SizedBox(width: sempit ? 16 : 34),
              const Text('Amount',
                  style: TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 12.5)),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
            child: Row(children: [
              Expanded(
                  child: Text(
                      p.invoiceCustomDescription.isEmpty
                          ? _tripLabel
                          : p.invoiceCustomDescription,
                      style: teks)),
              Text('${p.jumlah}', style: teks),
              SizedBox(width: sempit ? 16 : 34),
              Text(_fmt(p.total), style: teks),
            ]),
          ),
          const Divider(color: Color(0xFFE3F2EC)),
          if (sempit) ...[
            bankTeks,
            const SizedBox(height: 12),
            totalKolom,
          ] else
            Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Expanded(child: bankTeks),
              const SizedBox(width: 12),
              totalKolom,
            ]),
          const SizedBox(height: 18),
          if (sempit) ...[
            termsTeks,
            const SizedBox(height: 14),
            Align(alignment: Alignment.centerRight, child: ttdKolom),
          ] else
            Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Expanded(child: termsTeks),
              const SizedBox(width: 12),
              ttdKolom,
            ]),
          const SizedBox(height: 10),
          const Align(
              alignment: Alignment.centerRight,
              child: Text('Page 1 of 1',
                  style: TextStyle(color: Color(0xFF555555), fontSize: 11.5))),
        ]),
      );
    });
  }
}

// ---------- Edit Invoice + Preview Live ----------
// Form dimuat dari GET /api/invoice-settings dan disimpan sungguhan via
// PUT /api/invoice-settings. Preview mengikuti editan sebelum disimpan.
class InvoiceSettingsPage extends StatefulWidget {
  const InvoiceSettingsPage({super.key});
  @override
  State<InvoiceSettingsPage> createState() => _InvoiceSettingsPageState();
}
class _InvoiceSettingsPageState extends State<InvoiceSettingsPage> {
  static const _keys = [
    'company_name', 'brand_name', 'address', 'mobile', 'telephone', 'email',
    'website', 'bank_name', 'bank_account_number', 'bank_account_name',
    'terms', 'signer_name',
  ];
  final _c = <String, TextEditingController>{
    for (final k in _keys) k: TextEditingController(),
  };
  bool _memuat = true, _menyimpan = false, _diedit = false;
  String? _error;
  @override
  void initState() {
    super.initState();
    _muat();
  }
  Future<void> _muat() async {
    try {
      final r = await ApiClient.get('/api/invoice-settings');
      final data = r is Map && r['data'] is Map
          ? Map<String, dynamic>.from(r['data'] as Map)
          : <String, dynamic>{};
      liveInvoiceSettings = {for (final e in data.entries) e.key: _teks(e.value)};
      invoiceSettingsDimuat = true;
      if (!mounted || _diedit) return;
      setState(() {
        for (final k in _keys) {
          _c[k]!.text = _teks(data[k]);
        }
        _memuat = false;
        _error = null;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _error = 'Pengaturan invoice gagal dimuat dari server: $e '
            'Form kosong di bawah BUKAN pengaturan tersimpan.';
      });
    }
  }
  Future<void> _simpan() async {
    if (_menyimpan) return;
    if (_c['company_name']!.text.trim().isEmpty ||
        _c['address']!.text.trim().isEmpty) {
      _info(context, 'Nama perusahaan dan alamat wajib diisi.');
      return;
    }
    final email = _c['email']!.text.trim();
    if (email.isNotEmpty && !email.contains('@')) {
      _info(context, 'Format email tidak valid.');
      return;
    }
    setState(() => _menyimpan = true);
    try {
      final body = <String, dynamic>{
        for (final k in _keys)
          k: _c[k]!.text.trim().isEmpty ? null : _c[k]!.text.trim(),
      };
      final kunciIdem =
          kunciIdempotencyStabil('invoice-settings', body);
      final r = await ApiClient.put('/api/invoice-settings',
          {...body, 'idempotency_key': kunciIdem},
          idempotencyKey: kunciIdem);
      lupakanKunciIdempotency('invoice-settings', body);
      final data = r is Map && r['data'] is Map
          ? Map<String, dynamic>.from(r['data'] as Map)
          : <String, dynamic>{};
      if (data.isNotEmpty) {
        liveInvoiceSettings = {for (final e in data.entries) e.key: _teks(e.value)};
        invoiceSettingsDimuat = true;
      }
      if (!mounted) return;
      setState(() { _diedit = false; _error = null; });
      _info(context, 'Pengaturan invoice tersimpan di server.');
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyimpan pengaturan invoice: $e');
    } finally {
      if (mounted) setState(() => _menyimpan = false);
    }
  }
  @override
  void dispose() { for (final c in _c.values) { c.dispose(); } super.dispose(); }
  Widget _field(String key, String label, {int lines = 1}) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: const TextStyle(color: ink,
              fontSize: 12.5, fontWeight: FontWeight.w700)),
          const SizedBox(height: 5),
          CupertinoTextField(controller: _c[key], maxLines: lines,
              onChanged: (_) => setState(() => _diedit = true),
              style: const TextStyle(color: ink, fontSize: 14),
              decoration: BoxDecoration(
                  color: azure.withValues(alpha: 0.06),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: lineSoft))),
        ]));
  @override
  Widget build(BuildContext context) {
    final aktif = livePeserta.where((e) => !e.refund).toList();
    final contoh = aktif.isEmpty
        ? Peserta('Nama Peserta', '', '', '', 1, 0, 0)
        : aktif.first;
    final sisa = contoh.sisaBayar;
    return Scaffold(
      backgroundColor: paper,
      body: GlassBg(child: SafeArea(child: ListView(
        padding: const EdgeInsets.only(bottom: 40),
        children: [
          Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
            child: Row(children: [
              CupertinoButton(padding: const EdgeInsets.all(11),
                  onPressed: () => Navigator.pop(context),
                  child: const Icon(CupertinoIcons.chevron_back, color: ink)),
              const Expanded(child: Text('Edit Invoice',
                  style: TextStyle(color: ink, fontSize: 22,
                      fontWeight: FontWeight.w800))),
            ])),
          Padding(padding: const EdgeInsets.fromLTRB(18, 4, 18, 14),
            child: Text(_memuat
                ? 'Memuat pengaturan invoice dari server…'
                : 'Pengaturan dimuat dari server. Preview di bawah berubah '
                    'langsung mengikuti editan; tekan Simpan untuk menyimpan '
                    'ke server.', style: sub)),
          if (_error != null)
            Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 14),
              child: Container(
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                    color: const Color(0xFFFFF3CD),
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: gold)),
                child: Text(_error!,
                    style: const TextStyle(color: ink, fontSize: 12.5, height: 1.4)))),
          Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Glass(child: Column(children: [
              _field('company_name', 'Nama perusahaan'),
              _field('brand_name', 'Nama brand'),
              _field('address', 'Alamat'),
              _field('mobile', 'Mobile / WhatsApp'),
              _field('telephone', 'Telephone'),
              _field('email', 'Email'),
              _field('website', 'Website'),
              _field('bank_name', 'Bank'),
              _field('bank_account_number', 'Nomor rekening'),
              _field('bank_account_name', 'Atas nama'),
              _field('terms', 'Terms (satu baris per poin)', lines: 4),
              _field('signer_name', 'Nama penanda tangan'),
            ]))),
          Padding(padding: const EdgeInsets.fromLTRB(18, 18, 18, 10),
            child: Text('Preview Invoice (live)', style: cardTitle)),
          Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
            child: _InvoiceSheet.dariPengaturan(p: contoh, sisa: sisa,
              override: {for (final k in _keys) k: _c[k]!.text})),
          Padding(padding: const EdgeInsets.fromLTRB(18, 18, 18, 0),
            child: CupertinoButton(color: azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: (_memuat || _menyimpan) ? null : _simpan,
                child: Text(_menyimpan
                        ? 'Menyimpan ke server…'
                        : 'Simpan Pengaturan Invoice',
                    style: const TextStyle(color: ink, fontWeight: FontWeight.w800)))),
        ]))),
    );
  }
}

// ---------- Reminder H-5 ----------
// Badge H-x dan teks tagih dari days_left ASLI server (atau hitungan
// tanggal keberangkatan), bukan indeks daftar.
// ---------- Dashboard Invoice ala InvoiceTemple ----------
// Ringkasan lunas / belum lunas / overdue + daftar invoice semua peserta
// dari GET /api/invoices. Ringan RAM 4GB: ListView.builder, tanpa blur.
class InvoiceDashboardPage extends StatefulWidget {
  const InvoiceDashboardPage({super.key});
  @override
  State<InvoiceDashboardPage> createState() => _InvoiceDashboardPageState();
}
class _InvoiceDashboardPageState extends State<InvoiceDashboardPage> {
  Map<String, dynamic> _ringkasan = {};
  List<Map<String, dynamic>> _invoice = [];
  bool _memuat = true;
  String _error = '';
  String _status = ''; // '' | lunas | dp | belum | overdue
  int _tripId = 0;
  static const _perHalaman = 50;
  int _totalInvoice = 0; // total sesuai filter dari server (bukan yang tampil)
  bool _memuatLagi = false;
  int _urutanMuat = 0; // race cari/filter: respons lama dibuang
  bool get _adaLagi => _invoice.length < _totalInvoice;
  final _cari = TextEditingController();

  @override
  void initState() {
    super.initState();
    _muat();
  }
  @override
  void dispose() {
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool tambah = false}) async {
    if (tambah && (_memuatLagi || !_adaLagi)) return;
    final urutan = tambah ? _urutanMuat : ++_urutanMuat;
    if (mounted) {
      setState(() {
        if (tambah) { _memuatLagi = true; } else { _memuat = true; }
        _error = '';
      });
    }
    try {
      // Paginasi limit/offset sungguhan (bukan cap 500 diam-diam).
      final q = <String>[
        if (_status.isNotEmpty) 'status=$_status',
        if (_tripId > 0) 'trip_id=$_tripId',
        if (_cari.text.trim().isNotEmpty)
          'q=${Uri.encodeQueryComponent(_cari.text.trim())}',
        'limit=$_perHalaman',
        'offset=${tambah ? _invoice.length : 0}',
      ].join('&');
      final r = await ApiClient.get('/api/invoices?$q');
      final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
      final daftar = data['invoices'];
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        _ringkasan = _peta(data['summary']);
        final baru = daftar is List
            ? daftar.map((e) => _peta(e)).toList()
            : <Map<String, dynamic>>[];
        _invoice = tambah ? [..._invoice, ...baru] : baru;
        _totalInvoice = _angka(data['total'] ??
            _peta(data['pagination'])['total'] ??
            _ringkasan['total_count']);
        if (_totalInvoice < _invoice.length) _totalInvoice = _invoice.length;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      setState(() { _memuat = false; _memuatLagi = false; _error = '$e'; });
    }
  }

  Color _warnaStatus(String status) => switch (status) {
        'lunas' => artTeal,
        'dp' => goldText,
        _ => const Color(0xFFD63A55),
      };


  Widget _chip(String nilai, String label) {
    final aktif = _status == nilai;
    return GestureDetector(
      onTap: () { setState(() => _status = nilai); _muat(); },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        decoration: BoxDecoration(
          color: aktif ? azure.withValues(alpha: 0.20) : azure.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(99),
          border: Border.all(color: lineSoft),
        ),
        child: Text(label,
            style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700,
                color: ink)),
      ),
    );
  }

  Future<void> _bukaLink(String link, [Map<String, dynamic>? inv]) async {
    if (link.isEmpty) return;
    final peserta = inv == null ? null : _pesertaDari(inv);
    final terbuka = await bukaWaDenganFallback(
      link: link,
      nomor: peserta?.wa ?? _teks(inv?['whatsapp']),
      teks: peserta == null
          ? null
          : 'Halo ${peserta.nama}, berikut invoice trip '
              '${peserta.tripNama}: dibayar ${rp(peserta.dibayar)} dari '
              '${rp(peserta.total)}'
              '${peserta.sisaBayar > 0 ? ', sisa ${rp(peserta.sisaBayar)}' : ' (LUNAS)'}'
              '. — Barokah Tour Indonesia',
    );
    if (!terbuka && mounted) {
      _info(context, 'Tidak bisa membuka WhatsApp.');
    }
  }

  Peserta? _pesertaDari(Map<String, dynamic> inv) {
    final id = _angka(inv['participant_id']);
    for (final p in livePeserta) {
      if (p.id == id) return p;
    }
    return null;
  }

  void _lihatInvoice(Map<String, dynamic> inv) {
    final p = _pesertaDari(inv);
    if (p == null) {
      _info(context, 'Data peserta belum termuat. Tarik layar untuk refresh, lalu coba lagi.');
      return;
    }
    showCupertinoModalPopup<void>(
      context: context,
      builder: (ctx) => Container(
        height: MediaQuery.of(ctx).size.height * 0.86,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        child: SafeArea(
          top: false,
          child: Column(children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 18, 14, 6),
              child: Row(children: [
                const Expanded(child: Text('Preview Invoice',
                    style: TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: ink))),
                CupertinoButton(
                  padding: const EdgeInsets.all(10),
                  onPressed: () => Navigator.pop(ctx),
                  child: const Icon(CupertinoIcons.xmark_circle_fill, color: inkSoft, size: 26)),
              ]),
            ),
            Expanded(child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 16),
              child: _InvoiceSheet.dariPengaturan(p: p, sisa: p.sisaBayar),
            )),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              child: Column(children: [
                Row(children: [
                  Expanded(child: CupertinoButton(
                    color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(16),
                    onPressed: () { Navigator.pop(ctx); _bukaLink(_teks(inv['invoice_link']), inv); },
                    child: const Text('Kirim Invoice via WA',
                        style: TextStyle(color: Color(0xFF04351B), fontWeight: FontWeight.w800)))),
                  const SizedBox(width: 8),
                  Expanded(child: CupertinoButton(
                    color: azure.withValues(alpha: 0.12), borderRadius: BorderRadius.circular(16),
                    onPressed: () => bagikanInvoicePdf(p),
                    child: const Text('Cetak / PDF',
                        style: TextStyle(color: ink, fontWeight: FontWeight.w800)))),
                ]),
                const SizedBox(height: 8),
                SizedBox(width: double.infinity, child: CupertinoButton(
                  color: gold, borderRadius: BorderRadius.circular(16),
                  onPressed: () {
                    Navigator.pop(ctx);
                    customInvoiceDialog(context, p, () => _muat());
                  },
                  child: const Text('Custom Invoice Peserta Ini',
                      style: TextStyle(color: navy, fontWeight: FontWeight.w800)))),
              ]),
            ),
          ]),
        ),
      ),
    );
  }

  Future<void> _catatBayar(Map<String, dynamic> inv) async {
    final ok = await catatPembayaranDialog(context,
        participantId: _angka(inv['participant_id']),
        nama: _teks(inv['name']),
        sisa: _angka(inv['balance']));
    if (ok && mounted) {
      await _muat();
      if (mounted) {
        _info(context, 'Pembayaran untuk ${_teks(inv['name'])} tercatat.');
      }
    }
  }

  Future<void> _lunasi(Map<String, dynamic> inv) async {
    final p = _pesertaDari(inv);
    if (p == null) {
      _info(context, 'Data peserta belum termuat. Tarik layar untuk refresh, lalu coba lagi.');
      return;
    }
    await lunasiPeserta(context, p, () { _muat(); });
  }

  Widget _aksiKecil(IconData icon, String label, VoidCallback onTap) => Expanded(
        child: CupertinoButton(
          padding: const EdgeInsets.symmetric(vertical: 14),
          color: azure.withValues(alpha: 0.10),
          borderRadius: BorderRadius.circular(14),
          onPressed: onTap,
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, size: 15, color: ink), const SizedBox(width: 5),
            Flexible(child: Text(label, overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: ink, fontWeight: FontWeight.w700))),
          ]),
        ),
      );

  Widget _kartuInvoice(Map<String, dynamic> inv) {
    final status = _teks(inv['status']);
    final sisa = _angka(inv['balance']);
    final nomor = _teks(inv['invoice_number']);
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            GestureDetector(
              onTap: () => _lihatInvoice(inv),
              child: Text(_teks(inv['name']),
                  style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
            ),
            const SizedBox(height: 3),
            Text('${_teks(inv['trip_name'])} • ${_tanggalId(inv['departure_date'])} • ${nomor.isEmpty ? 'Invoice belum diterbitkan' : 'Invoice No. $nomor'}', style: sub),
            Text('${_angka(inv['qty'])} orang × ${rp(_angka(inv['rate']))} = Total ${rp(_angka(inv['total_due']))}', style: sub),
            if (status == 'overdue')
              Text('Overdue — lewat jatuh tempo ${_tanggalId(inv['due_date'])} (H-5)',
                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: Color(0xFFD63A55))),
          ])),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 5),
            decoration: BoxDecoration(
              color: _warnaStatus(status).withValues(alpha: 0.25),
              borderRadius: BorderRadius.circular(99),
              border: Border.all(color: _warnaStatus(status).withValues(alpha: 0.7)),
            ),
            child: Text(_teks(inv['status_label']),
                style: const TextStyle(fontSize: 11.5, fontWeight: FontWeight.w800, color: ink)),
          ),
        ]),
        const SizedBox(height: 10),
        const Text('Sudah bayar', style: sub),
        // Bersih, selaras sisa (balance) di bawahnya: utamakan
        // net_paid; paid/total_paid payload invoice server memang
        // sudah bersih (pembayaran - refund kumulatif).
        Text(rp(_angka(inv['net_paid'] ?? inv['paid'] ?? inv['total_paid'])),
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: ink)),
        Text('dari Total ${rp(_angka(inv['total_due']))} • Sisa = Total − Dibayar', style: sub),
        Text(sisa > 0 ? 'Sisa ${rp(sisa)}' : 'LUNAS',
            style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800,
                color: sisa > 0 ? goldText : artTeal)),
        const SizedBox(height: 12),
        Row(children: [
          _aksiKecil(CupertinoIcons.eye_fill, 'Invoice', () => _lihatInvoice(inv)),
          const SizedBox(width: 8),
          _aksiKecil(CupertinoIcons.doc_text_fill, 'Kirim WA',
              () => _bukaLink(_teks(inv['invoice_link']), inv)),
          if (sisa > 0) ...[
            const SizedBox(width: 8),
            _aksiKecil(CupertinoIcons.chat_bubble_fill, 'Tagih WA',
                () => _bukaLink(_teks(inv['billing_link']), inv)),
          ],
        ]),
        if (sisa > 0) ...[
          const SizedBox(height: 8),
          Row(children: [
            _aksiKecil(CupertinoIcons.money_dollar_circle_fill, 'Catat Bayar',
                () => _catatBayar(inv)),
            const SizedBox(width: 8),
            _aksiKecil(CupertinoIcons.checkmark_seal_fill, 'Lunasi ${rp(sisa)}',
                () => _lunasi(inv)),
          ]),
        ],
      ])),
    );
  }

  @override
  Widget build(BuildContext context) {
    final s = _ringkasan;
    return Scaffold(
      body: GlassBg(child: Column(children: [
        bannerPeringatan(),
        Expanded(child: RefreshIndicator(
          color: azure,
          onRefresh: () async { await muatDataLive(hanya: {'peserta'}); await _muat(); },
          child: ListView.builder(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.only(bottom: 40),
            itemCount: _invoice.length + 2,
            itemBuilder: (context, i) {
              if (i == _invoice.length + 1) {
                return Padding(
                  padding: const EdgeInsets.fromLTRB(18, 2, 18, 12),
                  child: Column(children: [
                    Text('Menampilkan ${_invoice.length} dari $_totalInvoice invoice sesuai filter.',
                        style: sub, textAlign: TextAlign.center),
                    if (_adaLagi) ...[
                      const SizedBox(height: 10),
                      tombolUtama(
                          _memuatLagi ? 'Memuat berikutnya…' : 'Muat Lebih Banyak',
                          _memuatLagi ? null : () => _muat(tambah: true),
                          warna: azure.withValues(alpha: 0.12), teks: ink),
                    ],
                  ]),
                );
              }
              if (i > 0) return _kartuInvoice(_invoice[i - 1]);
              return Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
                  // Layar sempit: label Pengaturan disembunyikan (ikon saja)
                  // supaya Kembali + Advance + Pengaturan tidak overflow.
                  child: LayoutBuilder(builder: (context, c) {
                    final sempit = c.maxWidth < 380;
                    return Row(children: [
                    if (!_DockRoot.of(context)) CupertinoButton(
                      padding: const EdgeInsets.all(10),
                      onPressed: () => Navigator.pop(context),
                      child: const Row(children: [
                        Icon(CupertinoIcons.chevron_back, color: ink, size: 20),
                        Text('Kembali', style: TextStyle(color: ink, fontWeight: FontWeight.w700)),
                      ]),
                    ),
                    const Spacer(),
                    CupertinoButton(
                      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                      color: gold,
                      borderRadius: BorderRadius.circular(99),
                      onPressed: () => Navigator.push(context,
                          CupertinoPageRoute(builder: (_) => const InvoiceTempleHubPage())),
                      child: const Row(mainAxisSize: MainAxisSize.min, children: [
                        Icon(CupertinoIcons.bolt_fill, color: navy, size: 15),
                        SizedBox(width: 4),
                        Text('Invoice Lanjutan', style: TextStyle(color: navy, fontSize: 13, fontWeight: FontWeight.w800)),
                      ]),
                    ),
                    const SizedBox(width: 4),
                    Semantics(
                      label: 'Pengaturan Invoice',
                      button: true,
                      child: CupertinoButton(
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                        onPressed: () => Navigator.push(context,
                            CupertinoPageRoute(builder: (_) => const InvoiceSettingsPage())),
                        child: Row(mainAxisSize: MainAxisSize.min, children: [
                          const Icon(CupertinoIcons.gear, color: inkSoft, size: 16),
                          if (!sempit) ...[
                            const SizedBox(width: 4),
                            const Text('Pengaturan', style: TextStyle(color: inkSoft, fontSize: 12.5, fontWeight: FontWeight.w700)),
                          ],
                        ]),
                      ),
                    ),
                    ]);
                  }),
                ),
                pageHeader(context, 'Invoice',
                    'Satu orang satu invoice ala InvoiceTemple. Ketuk nama orangnya untuk lihat invoice-nya.'),
                const SizedBox(height: 8),
                if (_memuat)
                  const Padding(padding: EdgeInsets.all(28),
                      child: Center(child: CupertinoActivityIndicator(color: azureDeep)))
                else if (_error.isNotEmpty)
                  Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                      child: Glass(child: Text('Gagal memuat invoice: $_error\nTarik layar untuk mencoba lagi.', style: sub)))
                else ...[
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    child: Text(
                      'Lunas ${_angka(s['lunas_count'])} orang • Belum Lunas ${_angka(s['dp_count']) + _angka(s['belum_count'])} orang • Overdue ${_angka(s['overdue_count'])} orang\nUang masuk ${rp(_angka(s['money_in']))} • sisa ${rp(_angka(s['outstanding']))}',
                      style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w700, color: ink)),
                  ),
                  const SizedBox(height: 14),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    child: CupertinoTextField(
                      controller: _cari,
                      placeholder: 'Cari nama orangnya',
                      placeholderStyle: TextStyle(color: ink.withValues(alpha: 0.55)),
                      style: const TextStyle(color: ink),
                      prefix: const Padding(padding: EdgeInsets.only(left: 12),
                          child: Icon(CupertinoIcons.search, color: inkSoft, size: 19)),
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
                      decoration: BoxDecoration(
                        color: azure.withValues(alpha: 0.06),
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: lineSoft)),
                      onSubmitted: (_) => _muat(),
                    ),
                  ),
                  const SizedBox(height: 12),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    child: Row(children: [
                      _chip('', 'Semua'), const SizedBox(width: 8),
                      _chip('lunas', 'Lunas'), const SizedBox(width: 8),
                      _chip('dp', 'Belum Lunas (DP)'), const SizedBox(width: 8),
                      _chip('belum', 'Belum Lunas (belum DP)'), const SizedBox(width: 8),
                      _chip('overdue', 'Overdue'),
                    ]),
                  ),
                  if (liveTrips.isNotEmpty) ...[
                    const SizedBox(height: 12),
                    SingleChildScrollView(
                      scrollDirection: Axis.horizontal,
                      padding: const EdgeInsets.symmetric(horizontal: 18),
                      child: Row(children: [
                        GestureDetector(
                          onTap: () { setState(() => _tripId = 0); _muat(); },
                          child: Container(
                            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                            decoration: BoxDecoration(
                              color: _tripId == 0 ? azure.withValues(alpha: 0.20) : azure.withValues(alpha: 0.08),
                              borderRadius: BorderRadius.circular(99),
                              border: Border.all(color: lineSoft)),
                            child: Text('Semua Trip',
                                style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ink)),
                          ),
                        ),
                        for (final t in liveTrips) ...[
                          const SizedBox(width: 8),
                          GestureDetector(
                            onTap: () { setState(() => _tripId = t.id); _muat(); },
                            child: Container(
                              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
                              decoration: BoxDecoration(
                                color: _tripId == t.id ? azure.withValues(alpha: 0.20) : azure.withValues(alpha: 0.08),
                                borderRadius: BorderRadius.circular(99),
                                border: Border.all(color: lineSoft)),
                              child: Text(t.nama,
                                  style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: ink)),
                            ),
                          ),
                        ],
                      ]),
                    ),
                  ],
                  const SizedBox(height: 16),
                  if (_invoice.isEmpty)
                    Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                        child: Glass(child: Text(
                            'Tidak ada invoice yang cocok dengan filter ini. Peserta yang ditambahkan ke manifest otomatis punya invoice di sini.',
                            style: sub))),
                ],
              ]);
            },
          ),
        )),
      ])),
    );
  }
}

// ---------- Invoice Advance (Buat Invoice satu-satu, bebas) ----------
// Invoice buatan sendiri ala InvoiceTemple untuk layanan apa saja
// (open trip, sewa bus, gathering, study tour, event, jasa lain),
// terpisah dari invoice peserta trip. API: GET/POST /api/manual-invoices,
// GET/PUT/DELETE /api/manual-invoices/{id}; penanda tangan dari
// GET /api/invoice-signers; kop/bank/terms dari liveInvoiceSettings.
const kategoriInvoiceAdvance = [
  'Open Trip',
  'Sewa Bus',
  'Gathering',
  'Study Tour',
  'Event',
  'Lainnya',
];

class ManualInvoiceItem {
  final String description;
  // qty boleh desimal (server decimal 12,2; mis. 2,5 hari/box).
  final double qty;
  final int rate, amount;
  // Link ke Inventory (khusus item Purchase Order): saat PO di-convert
  // server menambah stok barang ini. null = item bebas.
  final int? inventoryItemId;
  final String inventoryItemName;
  const ManualInvoiceItem(this.description, this.qty, this.rate, this.amount,
      {this.inventoryItemId, this.inventoryItemName = ''});
  factory ManualInvoiceItem.dariJson(Map<String, dynamic> j) {
    final qty = desimalDari(j['qty']);
    final rate = _angka(j['rate']);
    final invId = j['inventory_item_id'] == null
        ? null
        : _angka(j['inventory_item_id']);
    return ManualInvoiceItem(
      _teks(j['description']),
      qty,
      rate,
      j['amount'] == null ? bulatAman(qty * rate) : _angka(j['amount']),
      inventoryItemId: invId != null && invId > 0 ? invId : null,
      inventoryItemName: _teks(j['inventory_item_name'] ??
          _peta(j['inventory_item'])['name']),
    );
  }
  Map<String, dynamic> keJson() => {
    'description': description,
    'qty': angkaKirimDesimal(qty),
    'rate': rate,
    'amount': amount,
    if (inventoryItemId != null) 'inventory_item_id': inventoryItemId,
  };
}

/// Matematika InvoiceTemple, rupiah utuh (pembulatan .round()):
/// amount = qty x rate; subtotal = jumlah amount;
/// discount: persen terisi -> round(subtotal x discount%),
///           persen kosong (null) -> nominal Rp apa adanya;
/// tax: persen terisi -> round((subtotal - discount) x tax%),
///      persen kosong (null) -> nominal Rp apa adanya;
/// total = subtotal - discount_amount + tax_amount; sisa = total - paid.
/// Sama persis dengan server (ManualInvoices::computeTotals).
/// Pembulatan aman preview: NaN/Infinity/hasil raksasa tidak crash
/// (.round() pada Infinity melempar) dan tidak jadi angka karangan.
int bulatAman(double v) =>
    v.isFinite ? v.clamp(-9007199254740991, 9007199254740991).round() : 0;

({int discountAmount, int taxAmount, int total, int sisa})
hitungInvoiceManual({
  required int subtotal,
  double? discountPercent,
  int? discountAmount,
  double? taxPercent,
  int? taxAmount,
  int paid = 0,
}) {
  final discount = discountPercent != null
      ? bulatAman(subtotal * discountPercent / 100)
      : (discountAmount ?? 0);
  final tax = taxPercent != null
      ? bulatAman((subtotal - discount) * taxPercent / 100)
      : (taxAmount ?? 0);
  final discountAmountHasil = discount;
  final taxAmountHasil = tax;
  final total = subtotal - discountAmountHasil + taxAmountHasil;
  return (
    discountAmount: discountAmountHasil,
    taxAmount: taxAmountHasil,
    total: total,
    sisa: total - paid,
  );
}

/// Persen dari JSON/teks form: terima 10, 10.5, maupun "10,5".
/// Untuk teks form gunakan [persenDariTeks] agar persen invalid tidak
/// diam-diam menjadi 0%.
double persenDari(dynamic v) => v is num
    ? (v.isFinite ? v.toDouble() : 0)
    : desimalDariTeks('${v ?? ''}') ?? 0;

/// Persen dari teks form; null bila kosong ATAU tidak valid (bukan 0).
double? persenDariTeks(String teks) => desimalDariTeks(teks);

/// Jumlah angka di belakang pemisah desimal teks Indonesia:
/// "2,555" -> 3, "2.55" -> 2, "1.000" -> 0 (titik ribuan), "1.000,5" -> 1.
int jumlahDesimalTeks(String teks) {
  var t = teks.trim().replaceAll(' ', '').replaceAll('Rp', '');
  if (t.startsWith('-') || t.startsWith('+')) t = t.substring(1);
  if (t.contains(',')) return t.split(',').last.length;
  if (RegExp(r'^\d{1,3}(\.\d{3})+$').hasMatch(t)) return 0;
  if (t.contains('.')) return t.split('.').last.length;
  return 0;
}

/// Pesan validasi desimal form, samakan server (decimal:0,2): qty/persen/
/// stok >2 desimal DITOLAK (tidak dibulatkan diam-diam di preview/kirim),
/// teks invalid juga ditolak (persen invalid bukan 0%). Null = valid/kosong.
String? pesanDesimalTidakValid(String label, String teks) {
  final t = teks.trim();
  if (t.isEmpty) return null;
  if (desimalDariTeks(t) == null) {
    return '$label "$t" tidak valid. Isi angka saja, mis. 2,5.';
  }
  if (jumlahDesimalTeks(t) > 2) {
    return '$label "$t" punya lebih dari 2 angka desimal. Server hanya '
        'menerima maksimal 2 desimal (mis. 2,55) — perbaiki dulu, nilai '
        'tidak dibulatkan otomatis.';
  }
  return null;
}

/// Banner peringatan form (desimal invalid dll), tampil di preview agar
/// angka preview tidak dipercaya sebelum isian diperbaiki.
Widget bannerPeringatanForm(String? pesan) => pesan == null
    ? const SizedBox.shrink()
    : Container(
        width: double.infinity,
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.all(12),
        decoration: BoxDecoration(
          color: const Color(0xFFFFF3CD),
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: gold),
        ),
        child: Text(pesan,
            style: const TextStyle(color: ink, fontSize: 12.5, height: 1.4)),
      );

/// Persen nullable dari JSON: null/kosong tetap null (artinya nominal
/// Rp yang dipakai), BUKAN 0 (0% akan menimpa nominal di server).
double? persenNullableDari(dynamic v) =>
    v == null || '$v'.trim().isEmpty ? null : persenDari(v);

/// Angka desimal qty/stok dari JSON/teks: terima 2.5, "2,5", "2.5",
/// dan ribuan Indonesia "1.000,5" / "1.000". TIDAK memotong koma
/// desimal (2,5 tidak boleh jadi 25).
double desimalDari(dynamic v) => desimalDariTeks('${v ?? ''}') ?? 0;

/// Parse teks desimal; null bila kosong/tidak valid (untuk validasi
/// yang membedakan kosong vs 0 eksplisit, mis. adjust stok ke 0).
double? desimalDariTeks(String teks) {
  var t = teks.trim().replaceAll(' ', '').replaceAll('Rp', '');
  if (t.isEmpty) return null;
  // Hanya angka polos Indonesia: NaN, Infinity, 1e999/1e3, hex, dan
  // teks lain DITOLAK (null), bukan jadi Infinity/0 diam-diam.
  if (!RegExp(r'^[+-]?\d[\d.,]*$').hasMatch(t)) return null;
  final negatif = t.startsWith('-');
  if (negatif || t.startsWith('+')) t = t.substring(1);
  if (t.contains(',')) {
    // Koma = pemisah desimal; titik = pemisah ribuan.
    t = t.replaceAll('.', '').replaceAll(',', '.');
  } else if (RegExp(r'^\d{1,3}(\.\d{3})+$').hasMatch(t)) {
    t = t.replaceAll('.', ''); // ribuan tanpa desimal: 1.000 -> 1000
  }
  final nilai = double.tryParse(t);
  if (nilai == null || !nilai.isFinite) return null;
  return negatif ? -nilai : nilai;
}

/// 2.5 -> "2,5", 10 -> "10", 0.25 -> "0,25" (label qty/stok).
String formatDesimal(double v) {
  if (!v.isFinite) return '0';
  if (v == v.roundToDouble()) return '${bulatAman(v)}';
  return v
      .toStringAsFixed(2)
      .replaceAll(RegExp(r'0+$'), '')
      .replaceAll(RegExp(r'\.$'), '')
      .replaceAll('.', ',');
}

/// Nilai kirim JSON: bulat sebagai int, desimal 2 angka (kolom server
/// decimal 12,2). Isian form >2 desimal sudah ditolak validasi
/// [pesanDesimalTidakValid], jadi ini hanya membersihkan sisa float.
num angkaKirimDesimal(double v) => !v.isFinite
    ? 0
    : (v == v.roundToDouble() ? bulatAman(v) : bulatAman(v * 100) / 100);

/// Label discount/tax: persen hanya disebut bila memang persen yang
/// dipakai; nominal Rp tidak dilabeli "(0%)".
String labelDiskonPajak(String nama, double? persen) =>
    persen != null && persen > 0
        ? '$nama (${formatPersenManual(persen)}%)'
        : nama;

/// 10 -> "10", 10.5 -> "10,5" (label Discount/Tax di lembar invoice).
String formatPersenManual(double v) {
  if (!v.isFinite) return '0';
  final teks = v == v.roundToDouble()
      ? '${bulatAman(v)}'
      : v
            .toStringAsFixed(2)
            .replaceAll(RegExp(r'0+$'), '')
            .replaceAll(RegExp(r'\.$'), '');
  return teks.replaceAll('.', ',');
}

class ManualInvoice {
  final int id, subtotal, total, paid, balanceDue;
  final int discountAmount, taxAmount;
  // null = discount/tax nominal Rp (bukan persen).
  final double? discountPercent, taxPercent;
  final int? signerId;
  final String invoiceNo, clientName, clientWhatsapp, category;
  final String invoiceDate, dueDate, paidDate, status, statusLabel;
  final String notes, issuedBy, signerName, signatureUrl;
  final String invoiceText, invoiceLink;
  final List<ManualInvoiceItem> items;
  const ManualInvoice({
    this.id = 0,
    this.invoiceNo = '',
    required this.clientName,
    this.clientWhatsapp = '',
    this.category = '',
    this.invoiceDate = '',
    this.dueDate = '',
    this.paidDate = '',
    this.items = const [],
    this.subtotal = 0,
    this.discountPercent,
    this.discountAmount = 0,
    this.taxPercent,
    this.taxAmount = 0,
    this.total = 0,
    this.paid = 0,
    this.balanceDue = 0,
    this.status = 'belum',
    this.statusLabel = '',
    this.notes = '',
    this.issuedBy = '',
    this.signerId,
    this.signerName = '',
    this.signatureUrl = '',
    this.invoiceText = '',
    this.invoiceLink = '',
  });
  factory ManualInvoice.dariJson(Map<String, dynamic> j) {
    final items = <ManualInvoiceItem>[
      for (final e in _daftar(j['items']))
        if (e is Map) ManualInvoiceItem.dariJson(Map<String, dynamic>.from(e)),
    ];
    final subtotal = j['subtotal'] == null
        ? items.fold(0, (a, e) => a + e.amount)
        : _angka(j['subtotal']);
    final discountPercent = persenNullableDari(j['discount_percent']);
    final taxPercent = persenNullableDari(j['tax_percent']);
    final hitung = hitungInvoiceManual(
      subtotal: subtotal,
      discountPercent: discountPercent,
      discountAmount: j['discount_amount'] == null
          ? null
          : _angka(j['discount_amount']),
      taxPercent: taxPercent,
      taxAmount:
          j['tax_amount'] == null ? null : _angka(j['tax_amount']),
    );
    final discountAmount = j['discount_amount'] == null
        ? hitung.discountAmount
        : _angka(j['discount_amount']);
    final taxAmount =
        j['tax_amount'] == null ? hitung.taxAmount : _angka(j['tax_amount']);
    final total = j['total'] == null
        ? subtotal - discountAmount + taxAmount
        : _angka(j['total']);
    final paid = _angka(j['paid']);
    final sisa = j['balance_due'] == null
        ? (total - paid < 0 ? 0 : total - paid)
        : _angka(j['balance_due']);
    final status = _teks(j['status']).isEmpty
        ? (sisa <= 0 && total > 0 ? 'lunas' : 'belum')
        : _teks(j['status']);
    return ManualInvoice(
      id: _angka(j['id']),
      invoiceNo: _teks(j['invoice_no']),
      clientName: _teks(j['client_name']),
      clientWhatsapp: _teks(j['client_whatsapp']),
      category: _teks(j['category']),
      invoiceDate: _teks(j['invoice_date']),
      dueDate: _teks(j['due_date']),
      paidDate: _teks(j['paid_date']),
      items: items,
      subtotal: subtotal,
      discountPercent: discountPercent,
      discountAmount: discountAmount,
      taxPercent: taxPercent,
      taxAmount: taxAmount,
      total: total,
      paid: paid,
      balanceDue: sisa,
      status: status,
      statusLabel: _teks(j['status_label']).isEmpty
          ? switch (status) {
              'lunas' => 'Lunas',
              'overdue' => 'Overdue',
              _ => 'Belum Lunas',
            }
          : _teks(j['status_label']),
      notes: _teks(j['notes']),
      issuedBy: _teks(j['issued_by']),
      signerId: j['signer_id'] == null ? null : _angka(j['signer_id']),
      signerName: _teks(j['signer_name']),
      signatureUrl: _teks(j['signature_url']),
      invoiceText: _teks(j['invoice_text']),
      invoiceLink: _teks(j['invoice_link']),
    );
  }
  int get sisa => balanceDue < 0 ? 0 : balanceDue;
}

/// Respons GET /api/manual-invoices: {data:{summary, invoices:[...]}}.
({Map<String, dynamic> ringkasan, List<ManualInvoice> daftar, int halaman, int halamanTerakhir, int totalServer})
parseDaftarInvoiceManual(dynamic r) {
  final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
  return (
    ringkasan: _peta(data['summary']),
    daftar: <ManualInvoice>[
      for (final e in _daftar(data['invoices']))
        if (e is Map) ManualInvoice.dariJson(Map<String, dynamic>.from(e)),
    ],
    halaman: paginationDari(r).halaman,
    halamanTerakhir: paginationDari(r).halamanTerakhir,
    totalServer: paginationDari(r).total,
  );
}

/// Baris teks invoice Advance untuk PDF lokal (reuse bagikanPdf yang sama
/// dengan invoice peserta; kop/bank/terms dari pengaturan invoice).
List<String> barisInvoiceManualPdf(ManualInvoice inv) {
  final st = liveInvoiceSettings;
  String v(String k) => (st[k] ?? '').trim();
  return [
    if (v('company_name').isNotEmpty) v('company_name'),
    if (v('brand_name').isNotEmpty) v('brand_name'),
    if (v('address').isNotEmpty) v('address'),
    if (v('mobile').isNotEmpty) 'Mobile: ${v('mobile')}',
    if (v('email').isNotEmpty) 'Email: ${v('email')}',
    '',
    'Invoice No: ${inv.invoiceNo.isEmpty ? '-' : inv.invoiceNo}',
    if (inv.invoiceDate.isNotEmpty)
      'Invoice Date: ${_tanggalId(inv.invoiceDate)}',
    if (inv.dueDate.isNotEmpty) 'Due Date: ${_tanggalId(inv.dueDate)}',
    'Bill To: ${inv.clientName}',
    if (inv.category.isNotEmpty) 'Jenis layanan: ${inv.category}',
    '',
    for (final it in inv.items)
      '${it.description}  x${formatDesimal(it.qty)} @ ${rp(it.rate)} = ${rp(it.amount)}',
    '',
    'Subtotal: ${rp(inv.subtotal)}',
    if (inv.discountAmount > 0)
      '${labelDiskonPajak('Discount', inv.discountPercent)}: '
          '-${rp(inv.discountAmount)}',
    if (inv.taxAmount > 0)
      '${labelDiskonPajak('Tax', inv.taxPercent)}: ${rp(inv.taxAmount)}',
    'Total: ${rp(inv.total)}',
    'Paid: ${rp(inv.paid)}',
    'Balance Due: ${rp(inv.sisa)}',
    '',
    if (v('bank_name').isNotEmpty || v('bank_account_number').isNotEmpty)
      'Payment: ${v('bank_name')} ${v('bank_account_number')}'
          '${v('bank_account_name').isEmpty ? '' : ' a.n ${v('bank_account_name')}'}',
    if (inv.notes.isNotEmpty) 'Catatan: ${inv.notes}',
    if (v('terms').isNotEmpty) 'Terms: ${v('terms')}',
    '',
    '______________________',
    'Penanda tangan: '
        '${inv.signerName.isEmpty ? v('signer_name') : inv.signerName}',
    if (inv.issuedBy.isNotEmpty) 'Dibuat oleh: ${inv.issuedBy}',
  ];
}

Future<void> bagikanInvoiceManualPdf(ManualInvoice inv) => bagikanPdf(
  'invoice-${inv.invoiceNo.isEmpty ? inv.id : inv.invoiceNo}.pdf',
  'INVOICE ${inv.clientName}',
  barisInvoiceManualPdf(inv),
  signatureUrl: inv.signatureUrl,
  pakaiLogo: true,
);

/// Lembar invoice Advance: format Barokah yang sama dengan _InvoiceSheet
/// (kop/bank/terms/TTD dari liveInvoiceSettings), isi bebas per klien.
class _ManualInvoiceSheet extends StatelessWidget {
  final String clientName, clientWhatsapp, category, invoiceNo;
  final String invoiceDate, dueDate, notes, issuedBy, signerName;
  final String signatureUrl;
  final List<ManualInvoiceItem> items;
  final int paid;
  // Persen null + nominal terisi = discount/tax nominal Rp; total
  // lembar mengikuti nominal itu (tidak dihitung ulang dari 0%).
  final double? discountPercent, taxPercent;
  final int? discountAmount, taxAmount;
  const _ManualInvoiceSheet({
    required this.clientName,
    this.clientWhatsapp = '',
    this.category = '',
    this.invoiceNo = '',
    this.invoiceDate = '',
    this.dueDate = '',
    this.items = const [],
    this.paid = 0,
    this.discountPercent,
    this.discountAmount,
    this.taxPercent,
    this.taxAmount,
    this.notes = '',
    this.issuedBy = '',
    this.signerName = '',
    this.signatureUrl = '',
  });
  static const green = Color(0xFF0A8A5F);
  String _fmt(int v) => '${rp(v).substring(2)},00';
  int get _subtotal => items.fold(0, (a, e) => a + e.amount);
  ({int discountAmount, int taxAmount, int total, int sisa}) get _hitung =>
      hitungInvoiceManual(
        subtotal: _subtotal,
        discountPercent: discountPercent,
        discountAmount: discountAmount,
        taxPercent: taxPercent,
        taxAmount: taxAmount,
        paid: paid,
      );
  int get _sisa => _hitung.sisa < 0 ? 0 : _hitung.sisa;
  @override
  Widget build(BuildContext context) {
    final st = liveInvoiceSettings;
    String v(String k) => (st[k] ?? '').trim();
    final bank = [
      v('bank_name'),
      v('bank_account_number'),
    ].where((e) => e.isNotEmpty).join(' ');
    final web = v('website');
    final webHost =
        Uri.tryParse(web.startsWith('http') ? web : 'https://$web')?.host ?? '';
    final kop = [
      if (v('company_name').isNotEmpty) v('company_name'),
      if (v('brand_name').isNotEmpty) v('brand_name'),
      if (v('address').isNotEmpty) v('address'),
      if (v('mobile').isNotEmpty) 'Mobile: ${v('mobile')}',
      if (v('telephone').isNotEmpty) 'Telephone: ${v('telephone')}',
      if (v('email').isNotEmpty) 'Email: ${v('email')}',
      if (webHost == 'manifest.barokahevent.com') web,
    ];
    final ttd = signerName.isNotEmpty ? signerName : v('signer_name');
    const teks = TextStyle(color: Color(0xFF111111), fontSize: 12.5);
    // Responsif layar sempit: padding/logo/kolom tabel mengecil dan blok
    // Bill To, bank/total, terms/TTD ditumpuk vertikal supaya tidak
    // kepotong atau nempel di HP kecil.
    return LayoutBuilder(builder: (context, c) {
      final sempit = c.maxWidth < 360;
      final teksTabel =
          sempit ? teks.copyWith(fontSize: 11.5) : teks;
      final lebarQty = sempit ? 30.0 : 38.0;
      final lebarRate = sempit ? 66.0 : 78.0;
      final lebarAmount = sempit ? 74.0 : 86.0;
      final billTo = Text(
        'Bill To\n${clientName.isEmpty ? '(nama klien)' : clientName}'
        '${category.isEmpty ? '' : '\n$category'}'
        '${clientWhatsapp.isEmpty ? '' : '\nWA: $clientWhatsapp'}',
        style: teks.copyWith(fontSize: 13, height: 1.45),
      );
      final meta = Text(
        'Invoice No : ${invoiceNo.isEmpty ? '—' : invoiceNo}\n'
        'Invoice Date : '
        '${invoiceDate.isEmpty ? '—' : _tanggalId(invoiceDate)}'
        '${dueDate.isEmpty ? '' : '\nDue Date : ${_tanggalId(dueDate)}'}',
        textAlign: sempit ? TextAlign.left : TextAlign.right,
        style: const TextStyle(
          color: green,
          fontSize: 13,
          fontWeight: FontWeight.w700,
          height: 1.5,
        ),
      );
      final bankTeks = Text(
        bank.isEmpty
            ? 'Payment Instructions\n'
                  '(rekening bank belum termuat dari server)'
            : 'Payment Instructions\nSend to bank\n$bank'
                  '${v('bank_account_name').isEmpty ? '' : '\na.n ${v('bank_account_name')}'}',
        style: teks.copyWith(height: 1.5),
      );
      final totalKolom = Column(
        crossAxisAlignment:
            sempit ? CrossAxisAlignment.start : CrossAxisAlignment.end,
        children: [
          Text(
            'Subtotal  Rp ${_fmt(_subtotal)}',
            style: teks.copyWith(fontWeight: FontWeight.w700),
          ),
          if (_hitung.discountAmount > 0)
            Text(
              '${labelDiskonPajak('Discount', discountPercent)}  '
              '-Rp ${_fmt(_hitung.discountAmount)}',
              style: teks,
            ),
          if (_hitung.taxAmount > 0)
            Text(
              '${labelDiskonPajak('Tax', taxPercent)}  '
              'Rp ${_fmt(_hitung.taxAmount)}',
              style: teks,
            ),
          Text(
            'Total  Rp ${_fmt(_hitung.total)}',
            style: teks.copyWith(fontWeight: FontWeight.w700),
          ),
          Text('Paid  Rp ${_fmt(paid)}', style: teks),
          Text(
            'Balance Due  Rp ${_fmt(_sisa)}',
            style: const TextStyle(
              color: green,
              fontSize: 13,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      );
      final termsTeks = Text(
        [
          if (notes.isNotEmpty) 'Catatan\n$notes',
          'Terms\n${v('terms').isEmpty ? '—' : v('terms')}',
        ].join('\n\n'),
        style: teks.copyWith(fontSize: 12, height: 1.5),
      );
      final ttdKolom = Column(
        children: [
          gambarServer(signatureUrl,
              height: 52,
              cacheWidth: 360,
              cadangan: fallbackTandaTangan(ttd)),
          Text(
            ttd.isEmpty ? '—' : ttd,
            style: teks.copyWith(fontWeight: FontWeight.w700),
          ),
          if (issuedBy.isNotEmpty)
            Text(
              'Dibuat oleh: $issuedBy',
              style: const TextStyle(
                color: Color(0xFF555555),
                fontSize: 11,
              ),
            ),
        ],
      );
      return Container(
        padding: EdgeInsets.fromLTRB(
            sempit ? 16 : 24, 26, sempit ? 16 : 24, 22),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(18),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Center(
              child: Text(
                'INVOICE',
                style: TextStyle(
                  color: green,
                  fontSize: 28,
                  fontWeight: FontWeight.w800,
                  letterSpacing: 0.5,
                ),
              ),
            ),
            const SizedBox(height: 14),
            if (!invoiceSettingsDimuat)
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(12),
                margin: const EdgeInsets.only(bottom: 12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFFF3CD),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: const Text(
                  'Pengaturan invoice belum termuat dari server. Kop, bank, '
                  'dan penanda tangan belum bisa ditampilkan — periksa '
                  'koneksi lalu tarik layar untuk refresh, atau buka '
                  'Pengaturan Invoice.',
                  style: TextStyle(
                    color: Color(0xFF664D03),
                    fontSize: 12.5,
                    height: 1.4,
                  ),
                ),
              ),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    kop.isEmpty
                        ? '(kop perusahaan belum termuat)'
                        : kop.join('\n'),
                    style: teks.copyWith(height: 1.45),
                  ),
                ),
                const SizedBox(width: 10),
                logoBarokah(width: sempit ? 84 : 118),
              ],
            ),
            const Divider(color: green, thickness: 1.5, height: 30),
            if (sempit) ...[
              billTo,
              const SizedBox(height: 8),
              meta,
            ] else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(child: billTo),
                  const SizedBox(width: 12),
                  meta,
                ],
              ),
            const SizedBox(height: 16),
            Container(
              padding:
                  const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
              color: green,
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Description',
                      style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: sempit ? 11.5 : 12,
                      ),
                    ),
                  ),
                  SizedBox(
                    width: lebarQty,
                    child: Text(
                      'Qty',
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: sempit ? 11.5 : 12,
                      ),
                    ),
                  ),
                  SizedBox(
                    width: lebarRate,
                    child: Text(
                      'Rate',
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: sempit ? 11.5 : 12,
                      ),
                    ),
                  ),
                  SizedBox(
                    width: lebarAmount,
                    child: Text(
                      'Amount',
                      textAlign: TextAlign.right,
                      style: TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w700,
                        fontSize: sempit ? 11.5 : 12,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            if (items.isEmpty)
              const Padding(
                padding: EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                child: Text('(belum ada item)', style: teks),
              ),
            for (final it in items)
              Padding(
                padding:
                    const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        it.description.isEmpty
                            ? '(deskripsi item)'
                            : it.description,
                        style: teksTabel,
                      ),
                    ),
                    SizedBox(
                      width: lebarQty,
                      child: Text(
                        formatDesimal(it.qty),
                        textAlign: TextAlign.right,
                        style: teksTabel,
                      ),
                    ),
                    SizedBox(
                      width: lebarRate,
                      child: Text(
                        _fmt(it.rate),
                        textAlign: TextAlign.right,
                        style: teksTabel,
                      ),
                    ),
                    SizedBox(
                      width: lebarAmount,
                      child: Text(
                        _fmt(it.amount),
                        textAlign: TextAlign.right,
                        style: teksTabel,
                      ),
                    ),
                  ],
                ),
              ),
            const Divider(color: Color(0xFFE3F2EC)),
            if (sempit) ...[
              bankTeks,
              const SizedBox(height: 12),
              totalKolom,
            ] else
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(child: bankTeks),
                  const SizedBox(width: 12),
                  totalKolom,
                ],
              ),
            const SizedBox(height: 18),
            if (sempit) ...[
              termsTeks,
              const SizedBox(height: 14),
              Align(alignment: Alignment.centerRight, child: ttdKolom),
            ] else
              Row(
                crossAxisAlignment: CrossAxisAlignment.end,
                children: [
                  Expanded(child: termsTeks),
                  const SizedBox(width: 12),
                  ttdKolom,
                ],
              ),
            const SizedBox(height: 10),
            const Align(
              alignment: Alignment.centerRight,
              child: Text(
                'Page 1 of 1',
                style: TextStyle(color: Color(0xFF555555), fontSize: 11.5),
              ),
            ),
          ],
        ),
      );
    });
  }
}

Color _warnaStatusManual(String status) => switch (status) {
  'lunas' => artTeal,
  'overdue' => const Color(0xFFD63A55),
  _ => goldText,
};

/// Halaman Advance: daftar invoice buatan sendiri + Buat Invoice.
/// [dataAwal]/[ringkasanAwal] hanya untuk widget test (tanpa network).
/// [tertanam] true bila tampil sebagai tab Invoice di hub InvoiceTemple
/// (tanpa kerangka halaman sendiri).
class InvoiceAdvancePage extends StatefulWidget {
  final List<ManualInvoice>? dataAwal;
  final Map<String, dynamic>? ringkasanAwal;
  final bool tertanam;
  const InvoiceAdvancePage(
      {super.key, this.dataAwal, this.ringkasanAwal, this.tertanam = false});
  @override
  State<InvoiceAdvancePage> createState() => _InvoiceAdvancePageState();
}

class _InvoiceAdvancePageState extends State<InvoiceAdvancePage> {
  List<ManualInvoice> _daftar = [];
  Map<String, dynamic> _ringkasan = {};
  bool _memuat = true;
  String _error = '';
  String _status = ''; // '' | lunas | belum | overdue
  final _cari = TextEditingController();
  Timer? _tundaCari;
  // Race pencarian/filter: hanya respons permintaan TERAKHIR yang
  // boleh menulis daftar; respons lama yang datang belakangan dibuang.
  int _urutanMuat = 0;
  // Pagination render: bangun 30 kartu dulu (RAM 4GB).
  static const _perTampil = 30;
  int _tampilSebatas = _perTampil;
  // Pagination server (page/per_page): daftar tidak mentok 50 pertama.
  int _halaman = 1, _halamanTerakhir = 1, _totalServer = 0;
  bool _memuatLagi = false;
  bool get _modeAwal => widget.dataAwal != null;

  @override
  void initState() {
    super.initState();
    if (_modeAwal) {
      _daftar = widget.dataAwal!;
      _ringkasan = widget.ringkasanAwal ?? {};
      _memuat = false;
    } else {
      _muat();
    }
  }

  @override
  void dispose() {
    _tundaCari?.cancel();
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool lagi = false}) async {
    if (lagi && (_memuatLagi || _modeAwal || _halaman >= _halamanTerakhir)) {
      return;
    }
    _tundaCari?.cancel();
    final urutan = ++_urutanMuat;
    if (!lagi) _tampilSebatas = _perTampil;
    final halamanTujuan = lagi ? _halaman + 1 : 1;
    if (_modeAwal) {
      if (mounted) setState(() {});
      return;
    }
    if (mounted) {
      setState(() {
        if (lagi) {
          _memuatLagi = true;
        } else {
          _memuat = true;
        }
        _error = '';
      });
    }
    try {
      final q = Uri.encodeQueryComponent(_cari.text.trim());
      final r = await ApiClient.get(
        '/api/manual-invoices?q=$q&status=$_status&page=$halamanTujuan&per_page=50',
      );
      final hasil = parseDaftarInvoiceManual(r);
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => e.id).toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
          _tampilSebatas += _perTampil;
        } else {
          _daftar = hasil.daftar;
        }
        _ringkasan = hasil.ringkasan;
        _halaman = hasil.halaman;
        _halamanTerakhir = hasil.halamanTerakhir;
        _totalServer = hasil.totalServer;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      // Daftar lama tetap tampil; error jujur di banner, bukan layar kosong.
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  List<ManualInvoice> get _tampil {
    if (!_modeAwal) return _daftar;
    final q = _cari.text.trim().toLowerCase();
    return _daftar
        .where(
          (inv) =>
              (_status.isEmpty || inv.status == _status) &&
              (q.isEmpty ||
                  inv.clientName.toLowerCase().contains(q) ||
                  inv.invoiceNo.toLowerCase().contains(q) ||
                  inv.category.toLowerCase().contains(q)),
        )
        .toList();
  }

  int _angkaRingkasan(List<String> kunci, int Function() cadangan) {
    for (final k in kunci) {
      if (_ringkasan[k] != null) return _angka(_ringkasan[k]);
    }
    return cadangan();
  }

  String get _teksRingkasan {
    final total = _angkaRingkasan([
      'total_count',
      'count',
      'total_invoices',
      'invoice_count',
    ], () => _daftar.length);
    final lunas = _angkaRingkasan([
      'lunas_count',
    ], () => _daftar.where((e) => e.status == 'lunas').length);
    final belum = _angkaRingkasan([
      'belum_count',
    ], () => _daftar.where((e) => e.status == 'belum').length);
    final overdue = _angkaRingkasan([
      'overdue_count',
    ], () => _daftar.where((e) => e.status == 'overdue').length);
    final dibayar = _angkaRingkasan([
      'money_in',
      'net_paid',
      'total_paid',
      'paid_total',
      'paid',
    ], () => _daftar.fold(0, (a, e) => a + e.paid));
    final sisa = _angkaRingkasan([
      'outstanding',
      'balance_due',
      'total_outstanding',
      'unpaid',
    ], () => _daftar.fold(0, (a, e) => a + e.sisa));
    return 'Total $total invoice • Lunas $lunas • Belum lunas $belum • '
        'Overdue $overdue\nSudah dibayar ${rp(dibayar)} • Sisa ${rp(sisa)}';
  }

  Future<void> _bukaForm([ManualInvoice? inv]) async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(builder: (_) => InvoiceAdvanceFormPage(invoice: inv)),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Invoice Lanjutan tersimpan di server.');
    }
  }

  /// Buat receipt dari invoice ini (nominal otomatis sisa invoice).
  Future<void> _buatReceipt(ManualInvoice inv) async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => ReceiptFormPage(invoiceAwal: inv)),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Receipt tersimpan di server.');
    }
  }

  Future<void> _kirimWa(ManualInvoice inv) async {
    if (inv.invoiceLink.isNotEmpty ||
        (inv.clientWhatsapp.isNotEmpty && inv.invoiceText.isNotEmpty)) {
      if (!await bukaWaDenganFallback(
              link: inv.invoiceLink,
              nomor: inv.clientWhatsapp,
              teks: inv.invoiceText) &&
          mounted) {
        _info(context, 'Tidak bisa membuka WhatsApp.');
      }
      return;
    }
    _info(
      context,
      inv.clientWhatsapp.isEmpty
          ? 'Nomor WhatsApp klien belum diisi di invoice ini. '
                'Edit invoice untuk menambahkannya.'
          : 'Teks/link invoice dari server belum tersedia. '
                'Tarik layar untuk refresh, lalu coba lagi.',
    );
  }

  Future<void> _hapus(ManualInvoice inv) async {
    final yakin = await konfirmasi(
      context,
      'Hapus invoice ini?',
      'Invoice ${inv.invoiceNo.isEmpty ? '' : '${inv.invoiceNo} '}'
          'untuk ${inv.clientName} (${rp(inv.total)}) akan '
          'dipindah ke Sampah (soft-delete) dan bisa dipulihkan dari '
          'menu Lainnya → Sampah. Hapus permanen hanya dari Sampah.',
      labelYa: 'Hapus Invoice',
    );
    if (!yakin || !mounted) return;
    final hasil = await jagaSekali<bool>(
      'manual-invoice-hapus-${inv.id}',
      () async {
        try {
          await hapusDenganIdempotency('/api/manual-invoices/${inv.id}');
          return true;
        } catch (e) {
          if (mounted) _info(context, 'Gagal menghapus invoice: $e');
          return false;
        }
      },
    );
    if (hasil == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Invoice ${inv.clientName} dipindah ke Sampah.');
    }
  }

  void _detail(ManualInvoice inv) {
    showCupertinoModalPopup<void>(
      context: context,
      builder: (ctx) => Container(
        height: MediaQuery.of(ctx).size.height * 0.88,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: SafeArea(
          top: false,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 18, 14, 6),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            inv.clientName,
                            style: const TextStyle(
                              fontSize: 18,
                              fontWeight: FontWeight.w800,
                              color: ink,
                            ),
                          ),
                          Text(
                            '${inv.category.isEmpty ? 'Invoice Lanjutan' : inv.category}'
                            '${inv.invoiceNo.isEmpty ? '' : ' • ${inv.invoiceNo}'}'
                            ' • ${inv.statusLabel}',
                            style: sub,
                          ),
                        ],
                      ),
                    ),
                    CupertinoButton(
                      padding: const EdgeInsets.all(10),
                      onPressed: () => Navigator.pop(ctx),
                      child: const Icon(
                        CupertinoIcons.xmark_circle_fill,
                        color: inkSoft,
                        size: 26,
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 6, 16, 16),
                  child: _ManualInvoiceSheet(
                    clientName: inv.clientName,
                    clientWhatsapp: inv.clientWhatsapp,
                    category: inv.category,
                    invoiceNo: inv.invoiceNo,
                    invoiceDate: inv.invoiceDate,
                    dueDate: inv.dueDate,
                    items: inv.items,
                    paid: inv.paid,
                    discountPercent: inv.discountPercent,
                    discountAmount: inv.discountAmount,
                    taxPercent: inv.taxPercent,
                    taxAmount: inv.taxAmount,
                    notes: inv.notes,
                    issuedBy: inv.issuedBy,
                    signerName: inv.signerName,
                    signatureUrl: inv.signatureUrl,
                  ),
                ),
              ),
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: Column(
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: CupertinoButton(
                            color: const Color(0xFF25D366),
                            borderRadius: BorderRadius.circular(16),
                            onPressed: () {
                              Navigator.pop(ctx);
                              _kirimWa(inv);
                            },
                            child: const Text(
                              'Kirim Invoice via WA',
                              style: TextStyle(
                                color: Color(0xFF04351B),
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: CupertinoButton(
                            color: azure.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(16),
                            onPressed: () => bagikanInvoiceManualPdf(inv),
                            child: const Text(
                              'Cetak / PDF',
                              style: TextStyle(
                                color: ink,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: CupertinoButton(
                            color: gold,
                            borderRadius: BorderRadius.circular(16),
                            onPressed: () {
                              Navigator.pop(ctx);
                              _bukaForm(inv);
                            },
                            child: const Text(
                              'Edit Invoice',
                              style: TextStyle(
                                color: navy,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: CupertinoButton(
                            color: const Color(
                              0xFFD63A55,
                            ).withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(16),
                            onPressed: () {
                              Navigator.pop(ctx);
                              _hapus(inv);
                            },
                            child: const Text(
                              'Hapus Invoice',
                              style: TextStyle(
                                color: Color(0xFFD63A55),
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _chip(String nilai, String label) {
    final aktif = _status == nilai;
    return GestureDetector(
      onTap: () {
        setState(() => _status = nilai);
        if (!_modeAwal) _muat();
      },
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        decoration: BoxDecoration(
          color: aktif
              ? azure.withValues(alpha: 0.20)
              : azure.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(99),
          border: Border.all(color: lineSoft),
        ),
        child: Text(
          label,
          style: const TextStyle(
            fontSize: 12.5,
            fontWeight: FontWeight.w700,
            color: ink,
          ),
        ),
      ),
    );
  }

  Widget _aksiKecil(
    IconData icon,
    String label,
    VoidCallback onTap, {
    Color? warna,
  }) => Expanded(
    child: CupertinoButton(
      padding: const EdgeInsets.symmetric(vertical: 14),
      color: (warna ?? azure).withValues(alpha: 0.10),
      borderRadius: BorderRadius.circular(14),
      onPressed: onTap,
      child: Row(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(icon, size: 15, color: warna ?? ink),
          const SizedBox(width: 5),
          Flexible(
            child: Text(
              label,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                fontSize: 12,
                color: warna ?? ink,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    ),
  );

  Widget _kartu(ManualInvoice inv) {
    final warna = _warnaStatusManual(inv.status);
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      GestureDetector(
                        onTap: () => _detail(inv),
                        child: Text(
                          inv.clientName,
                          style: const TextStyle(
                            fontSize: 19,
                            fontWeight: FontWeight.w800,
                            color: ink,
                          ),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${inv.invoiceNo.isEmpty ? 'Invoice Lanjutan' : 'Invoice No. ${inv.invoiceNo}'}'
                        '${inv.invoiceDate.isEmpty ? '' : ' • ${_tanggalId(inv.invoiceDate)}'}'
                        '${inv.dueDate.isEmpty ? '' : ' • Jatuh tempo ${_tanggalId(inv.dueDate)}'}',
                        style: sub,
                      ),
                      if (inv.category.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 4,
                          ),
                          decoration: BoxDecoration(
                            color: gold.withValues(alpha: 0.25),
                            borderRadius: BorderRadius.circular(99),
                            border: Border.all(color: gold),
                          ),
                          child: Text(
                            inv.category,
                            style: const TextStyle(
                              fontSize: 11.5,
                              fontWeight: FontWeight.w800,
                              color: navy,
                            ),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(
                    horizontal: 11,
                    vertical: 5,
                  ),
                  decoration: BoxDecoration(
                    color: warna.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: warna.withValues(alpha: 0.7)),
                  ),
                  child: Text(
                    inv.statusLabel,
                    style: const TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w800,
                      color: ink,
                    ),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 10),
            const Text('Sudah bayar', style: sub),
            Text(
              rp(inv.paid),
              style: const TextStyle(
                fontSize: 22,
                fontWeight: FontWeight.w800,
                color: ink,
              ),
            ),
            Text(
              'dari Total ${rp(inv.total)} • Sisa = Total − Dibayar',
              style: sub,
            ),
            Text(
              inv.sisa > 0 ? 'Sisa ${rp(inv.sisa)}' : 'LUNAS',
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.w800,
                color: inv.sisa > 0 ? goldText : artTeal,
              ),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                _aksiKecil(
                  CupertinoIcons.eye_fill,
                  'Invoice',
                  () => _detail(inv),
                ),
                const SizedBox(width: 8),
                _aksiKecil(
                  CupertinoIcons.doc_text_fill,
                  'Kirim WA',
                  () => _kirimWa(inv),
                ),
                const SizedBox(width: 8),
                _aksiKecil(CupertinoIcons.pencil, 'Edit', () => _bukaForm(inv)),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                _aksiKecil(
                  CupertinoIcons.printer_fill,
                  'Cetak / PDF',
                  () => bagikanInvoiceManualPdf(inv),
                ),
                const SizedBox(width: 8),
                _aksiKecil(
                  Icons.receipt_long,
                  'Receipt',
                  () => _buatReceipt(inv),
                ),
                const SizedBox(width: 8),
                _aksiKecil(
                  CupertinoIcons.trash_fill,
                  'Hapus',
                  () => _hapus(inv),
                  warna: const Color(0xFFD63A55),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tampil = _tampil;
    final isi = RefreshIndicator(
        color: azure,
        onRefresh: _muat,
        child: ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          scrollCacheExtent: const ScrollCacheExtent.pixels(320),
          padding: const EdgeInsets.only(bottom: 40),
          itemCount: 1 +
              (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas) +
              ((tampil.length > _tampilSebatas ||
                      (!_modeAwal && _halaman < _halamanTerakhir))
                  ? 1
                  : 0),
          itemBuilder: (context, i) {
            if (i > (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas)) {
              return tombolMuatLagiTemple(
                  tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas,
                  _totalServer > tampil.length ? _totalServer : tampil.length,
                  () {
                    if (tampil.length > _tampilSebatas) {
                      setState(() => _tampilSebatas += _perTampil);
                    } else {
                      _muat(lagi: true); // halaman server berikutnya
                    }
                  },
                  memuat: _memuatLagi);
            }
            if (i > 0) return _kartu(tampil[i - 1]);
            return Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(18, 2, 18, 14),
                  child: SizedBox(
                    width: double.infinity,
                    child: CupertinoButton(
                      color: gold,
                      borderRadius: BorderRadius.circular(18),
                      padding: const EdgeInsets.symmetric(vertical: 16),
                      onPressed: () => _bukaForm(),
                      child: const Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          Icon(
                            CupertinoIcons.add_circled_solid,
                            color: navy,
                            size: 20,
                          ),
                          SizedBox(width: 8),
                          Text(
                            'Buat Invoice',
                            style: TextStyle(
                              color: navy,
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
                if (_memuat)
                  const Padding(
                    padding: EdgeInsets.all(28),
                    child: Center(
                      child: CupertinoActivityIndicator(color: azureDeep),
                    ),
                  )
                else ...[
                  if (_error.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                      child: Glass(
                        child: Text(
                          'Gagal memuat invoice lanjutan: $_error\n'
                          'Tarik layar untuk mencoba lagi.',
                          style: sub,
                        ),
                      ),
                    ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(18, 0, 18, 14),
                    child: Glass(
                      child: Text(
                        _teksRingkasan,
                        style: const TextStyle(
                          fontSize: 13.5,
                          fontWeight: FontWeight.w700,
                          color: ink,
                        ),
                      ),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    child: CupertinoTextField(
                      controller: _cari,
                      placeholder: 'Cari nama klien / nomor / jenis layanan',
                      placeholderStyle: TextStyle(
                        color: ink.withValues(alpha: 0.55),
                      ),
                      style: const TextStyle(color: ink),
                      prefix: const Padding(
                        padding: EdgeInsets.only(left: 12),
                        child: Icon(
                          CupertinoIcons.search,
                          color: inkSoft,
                          size: 19,
                        ),
                      ),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 13,
                      ),
                      decoration: BoxDecoration(
                        color: azure.withValues(alpha: 0.06),
                        borderRadius: BorderRadius.circular(16),
                        border: Border.all(color: lineSoft),
                      ),
                      onChanged: (_) {
                        if (_modeAwal) {
                          setState(() {});
                        } else {
                          _tundaCari?.cancel();
                          _tundaCari = Timer(
                            const Duration(milliseconds: 450),
                            _muat,
                          );
                        }
                      },
                      onSubmitted: (_) => _muat(),
                    ),
                  ),
                  const SizedBox(height: 12),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    padding: const EdgeInsets.symmetric(horizontal: 18),
                    child: Row(
                      children: [
                        _chip('', 'Semua'),
                        const SizedBox(width: 8),
                        _chip('lunas', 'Lunas'),
                        const SizedBox(width: 8),
                        _chip('belum', 'Belum Lunas'),
                        const SizedBox(width: 8),
                        _chip('overdue', 'Overdue'),
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  if (tampil.isEmpty)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                      child: Glass(
                        child: Text(
                          _daftar.isEmpty && _error.isEmpty
                              ? 'Belum ada invoice lanjutan. Ketuk Buat Invoice '
                                    'untuk membuat invoice pertama — bebas untuk '
                                    'sewa bus, gathering, study tour, event, '
                                    'atau jasa lain.'
                              : 'Tidak ada invoice lanjutan yang cocok dengan '
                                    'pencarian/filter ini.',
                          style: sub,
                        ),
                      ),
                    ),
                ],
              ],
            );
          },
        ),
    );
    if (widget.tertanam) return isi;
    return halamanTurunan(
      context,
      'Invoice Lanjutan',
      'Buat invoice satu per satu untuk layanan apa saja: open trip, '
          'sewa bus, gathering, study tour, event, dan jasa lain.',
      isi,
    );
  }
}

class _ItemFormManual {
  final deskripsi = TextEditingController();
  final qty = TextEditingController(text: '1');
  final rate = TextEditingController();
  // Link Inventory (item PO): dipertahankan saat edit, dikirim sebagai
  // inventory_item_id; null = item bebas tanpa efek stok.
  int? inventoryItemId;
  String inventoryItemName = '';
  _ItemFormManual([ManualInvoiceItem? item]) {
    if (item != null) {
      deskripsi.text = item.description;
      qty.text = formatDesimal(item.qty);
      rate.text = '${item.rate}';
      inventoryItemId = item.inventoryItemId;
      inventoryItemName = item.inventoryItemName;
    }
  }
  // Qty desimal: "2,5" = 2.5 (bukan 25). Kosong/invalid = 0 -> validasi.
  double get qtyAngka => desimalDari(qty.text);
  int get rateAngka => angkaDari(rate.text);
  int get amount => bulatAman(qtyAngka * rateAngka);
  ManualInvoiceItem get item => ManualInvoiceItem(
      deskripsi.text.trim(), qtyAngka, rateAngka, amount,
      inventoryItemId: inventoryItemId,
      inventoryItemName: inventoryItemName);
  void dispose() {
    deskripsi.dispose();
    qty.dispose();
    rate.dispose();
  }
}

/// Form Buat/Edit Invoice Advance satu per satu, item bebas dinamis,
/// preview lembar invoice live. [signersAwal] hanya untuk widget test.
class InvoiceAdvanceFormPage extends StatefulWidget {
  final ManualInvoice? invoice;
  final List<Map<String, dynamic>>? signersAwal;
  const InvoiceAdvanceFormPage({super.key, this.invoice, this.signersAwal});
  @override
  State<InvoiceAdvanceFormPage> createState() => _InvoiceAdvanceFormPageState();
}

class _InvoiceAdvanceFormPageState extends State<InvoiceAdvanceFormPage> {
  final _klien = TextEditingController();
  final _wa = TextEditingController();
  final _kategoriBebas = TextEditingController();
  final _dibayar = TextEditingController();
  final _discountPersen = TextEditingController();
  final _discountNominal = TextEditingController();
  final _taxPersen = TextEditingController();
  final _taxNominal = TextEditingController();
  bool _discountPakaiNominal = false;
  bool _taxPakaiNominal = false;
  final _kunciIdem = KunciIdempotencyForm();
  final _catatan = TextEditingController();
  final _admin = TextEditingController();
  final _items = <_ItemFormManual>[];
  String _kategori = 'Lainnya';
  late DateTime _tanggalInvoice;
  DateTime? _jatuhTempo;
  DateTime? _tanggalBayar;
  List<Map<String, dynamic>> _signers = [];
  int? _signerId;
  String _signerName = '';
  String _signatureUrl = '';
  bool _memuatSigner = true;
  String _errorSigner = '';
  bool _menyimpan = false;

  bool get _edit => widget.invoice != null && widget.invoice!.id > 0;
  int get _subtotal => _items.fold(0, (a, e) => a + e.amount);
  int get _paid => angkaDari(_dibayar.text);
  // Mode persen: nilai persen (kosong = null). Mode nominal: persen
  // null + nominal Rp, persis semantik server.
  double? get _discount => _discountPakaiNominal ||
          _discountPersen.text.trim().isEmpty
      ? null
      : persenDari(_discountPersen.text);
  double? get _tax =>
      _taxPakaiNominal || _taxPersen.text.trim().isEmpty
          ? null
          : persenDari(_taxPersen.text);
  int? get _discountRp =>
      _discountPakaiNominal ? angkaDari(_discountNominal.text) : null;
  int? get _taxRp => _taxPakaiNominal ? angkaDari(_taxNominal.text) : null;
  ({int discountAmount, int taxAmount, int total, int sisa}) get _hitung =>
      hitungInvoiceManual(
        subtotal: _subtotal,
        discountPercent: _discount,
        discountAmount: _discountRp,
        taxPercent: _tax,
        taxAmount: _taxRp,
        paid: _paid,
      );
  int get _total => _hitung.total;
  int get _sisa => _hitung.sisa;
  String? get _pesanDesimal {
    for (var i = 0; i < _items.length; i++) {
      final m = pesanDesimalTidakValid('Qty item ${i + 1}', _items[i].qty.text) ??
          pesanAngkaTidakValid('Harga item ${i + 1}', _items[i].rate.text);
      if (m != null) return m;
    }
    if (!_discountPakaiNominal) {
      final m = pesanDesimalTidakValid('Discount persen', _discountPersen.text);
      if (m != null) return m;
    } else {
      final m = pesanAngkaTidakValid('Discount nominal', _discountNominal.text);
      if (m != null) return m;
    }
    if (!_taxPakaiNominal) {
      final m = pesanDesimalTidakValid('Tax persen', _taxPersen.text);
      if (m != null) return m;
    } else {
      final m = pesanAngkaTidakValid('Tax nominal', _taxNominal.text);
      if (m != null) return m;
    }
    return pesanAngkaTidakValid('Sudah dibayar', _dibayar.text);
  }
  String get _kategoriKirim =>
      _kategori == 'Lainnya' ? _kategoriBebas.text.trim() : _kategori;

  @override
  void initState() {
    super.initState();
    final inv = widget.invoice;
    final kini = DateTime.now();
    _tanggalInvoice = DateTime.tryParse(inv?.invoiceDate ?? '') ?? kini;
    _jatuhTempo = inv == null
        ? kini.add(const Duration(days: 7))
        : DateTime.tryParse(inv.dueDate);
    _tanggalBayar = DateTime.tryParse(inv?.paidDate ?? '') ?? kini;
    if (inv != null) {
      _klien.text = inv.clientName;
      _wa.text = inv.clientWhatsapp;
      if (kategoriInvoiceAdvance.contains(inv.category)) {
        _kategori = inv.category;
      } else if (inv.category.isNotEmpty) {
        _kategori = 'Lainnya';
        _kategoriBebas.text = inv.category;
      }
      _dibayar.text = inv.paid > 0 ? '${inv.paid}' : '';
      // Discount/tax nominal Rp dari server dibuka dalam mode Rp,
      // tidak hilang jadi 0% saat diedit.
      _discountPakaiNominal =
          inv.discountPercent == null && inv.discountAmount > 0;
      _discountPersen.text =
          (inv.discountPercent ?? 0) > 0
              ? formatPersenManual(inv.discountPercent!)
              : '';
      _discountNominal.text =
          inv.discountAmount > 0 ? '${inv.discountAmount}' : '';
      _taxPakaiNominal = inv.taxPercent == null && inv.taxAmount > 0;
      _taxPersen.text = (inv.taxPercent ?? 0) > 0
          ? formatPersenManual(inv.taxPercent!)
          : '';
      _taxNominal.text = inv.taxAmount > 0 ? '${inv.taxAmount}' : '';
      _catatan.text = inv.notes;
      _admin.text = inv.issuedBy;
      _signerId = inv.signerId;
      _signerName = inv.signerName;
      _signatureUrl = inv.signatureUrl;
      _items.addAll(
        inv.items.isEmpty
            ? [_ItemFormManual()]
            : [for (final e in inv.items) _ItemFormManual(e)],
      );
    } else {
      _items.add(_ItemFormManual());
    }
    if (widget.signersAwal != null) {
      _signers = widget.signersAwal!;
      _memuatSigner = false;
      _pilihDefaultSigner();
    } else {
      _muatSigners();
    }
  }

  @override
  void dispose() {
    for (final c in [
      _klien, _wa, _kategoriBebas, _dibayar, _discountPersen,
      _discountNominal, _taxPersen, _taxNominal, _catatan, _admin,
    ]) {
      c.dispose();
    }
    for (final e in _items) {
      e.dispose();
    }
    super.dispose();
  }

  void _pilihDefaultSigner() {
    // Penanda tangan invoice yang diedit tidak ada di daftar: tetap tampil.
    if (_signerId != null &&
        !_signers.any((s) => _angka(s['id']) == _signerId)) {
      _signers = [
        {'id': _signerId, 'name': _signerName, 'signature_url': _signatureUrl},
        ..._signers,
      ];
    }
    if (_signerId == null && !_edit) {
      for (final s in _signers) {
        if (boolDariApi(s['is_default'])) {
          _signerId = _angka(s['id']);
          _signerName = _teks(s['name']);
          _signatureUrl = _teks(s['signature_url']);
          break;
        }
      }
    }
  }

  Future<void> _muatSigners() async {
    try {
      final r = await ApiClient.get('/api/invoice-signers');
      final daftar = r is List ? r : _daftar(_peta(r)['data']);
      if (!mounted) return;
      setState(() {
        _signers = [
          for (final s in daftar)
            if (s is Map) Map<String, dynamic>.from(s),
        ];
        _memuatSigner = false;
        _pilihDefaultSigner();
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuatSigner = false;
        _errorSigner =
            'Daftar penanda tangan gagal dimuat: $e '
            'Invoice tetap bisa disimpan tanpa memilih penanda tangan.';
      });
    }
  }

  Future<DateTime?> _pilihTanggal(String judul, DateTime awal) async {
    var sementara = awal;
    return showCupertinoModalPopup<DateTime>(
      context: context,
      builder: (ctx) => Container(
        height: 320,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: SafeArea(
          top: false,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 16, 14, 0),
                child: Row(
                  children: [
                    Expanded(
                      child: Text(
                        judul,
                        style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: ink,
                        ),
                      ),
                    ),
                    CupertinoButton(
                      onPressed: () => Navigator.pop(ctx, sementara),
                      child: const Text(
                        'Pilih',
                        style: TextStyle(
                          color: goldText,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: CupertinoTheme(
                  data: const CupertinoThemeData(
                    brightness: Brightness.light,
                    primaryColor: azureDeep,
                  ),
                  child: CupertinoDatePicker(
                    mode: CupertinoDatePickerMode.date,
                    initialDateTime: awal,
                    minimumYear: 2024,
                    maximumYear: 2035,
                    onDateTimeChanged: (d) => sementara = d,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _kolomTanggal(
    String label,
    DateTime? nilai,
    ValueChanged<DateTime?> onPilih, {
    bool bolehKosong = false,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
              color: ink,
              fontSize: 12.5,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 5),
          GestureDetector(
            onTap: () async {
              final dipilih = await _pilihTanggal(
                label,
                nilai ?? DateTime.now(),
              );
              if (dipilih != null && mounted) {
                setState(() => onPilih(dipilih));
              }
            },
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
              decoration: BoxDecoration(
                color: azure.withValues(alpha: 0.06),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: lineSoft),
              ),
              child: LayoutBuilder(builder: (context, c) {
                final sempit = c.maxWidth < 260;
                return Row(
                children: [
                  const Icon(
                    CupertinoIcons.calendar,
                    color: goldText,
                    size: 18,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      nilai == null
                          ? 'Belum dipilih'
                          : _tanggalId(tanggalIso(nilai)),
                      style: const TextStyle(
                        color: ink,
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                  if (bolehKosong && nilai != null)
                    GestureDetector(
                      onTap: () => setState(() => onPilih(null)),
                      child: const Icon(
                        CupertinoIcons.xmark_circle_fill,
                        color: inkSoft,
                        size: 18,
                      ),
                    )
                  else if (!sempit)
                    const Text(
                      'Ketuk untuk ganti',
                      style: TextStyle(color: inkSoft, fontSize: 12),
                    ),
                ],
                );
              }),
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _pilihSigner() async {
    if (_signers.isEmpty) {
      _info(
        context,
        _memuatSigner
            ? 'Daftar penanda tangan masih dimuat…'
            : 'Belum ada penanda tangan. Tambahkan dulu di menu '
                  'Lainnya → Penanda Tangan Invoice.',
      );
      return;
    }
    // Indeks 0 = tanpa penanda tangan khusus (pakai pengaturan invoice).
    var indeks = 0;
    for (var i = 0; i < _signers.length; i++) {
      if (_angka(_signers[i]['id']) == _signerId) indeks = i + 1;
    }
    var sementara = indeks;
    final dipilih = await showCupertinoModalPopup<int>(
      context: context,
      builder: (ctx) => Container(
        height: 320,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: SafeArea(
          top: false,
          child: Column(
            children: [
              Padding(
                padding: const EdgeInsets.fromLTRB(22, 16, 14, 0),
                child: Row(
                  children: [
                    const Expanded(
                      child: Text(
                        'Penanda Tangan',
                        style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: ink,
                        ),
                      ),
                    ),
                    CupertinoButton(
                      onPressed: () => Navigator.pop(ctx, sementara),
                      child: const Text(
                        'Pilih',
                        style: TextStyle(
                          color: goldText,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                    ),
                  ],
                ),
              ),
              Expanded(
                child: CupertinoPicker(
                  scrollController: FixedExtentScrollController(
                    initialItem: indeks,
                  ),
                  itemExtent: 40,
                  onSelectedItemChanged: (i) => sementara = i,
                  children: [
                    const Center(
                      child: Text(
                        'Tanpa penanda tangan khusus',
                        style: TextStyle(color: ink, fontSize: 15),
                      ),
                    ),
                    for (final s in _signers)
                      Center(
                        child: Text(
                          '${_teks(s['name'])}'
                          '${boolDariApi(s['is_default']) ? ' (default)' : ''}',
                          style: const TextStyle(color: ink, fontSize: 15),
                        ),
                      ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
    if (dipilih == null || !mounted) return;
    setState(() {
      if (dipilih == 0) {
        _signerId = null;
        _signerName = '';
        _signatureUrl = '';
      } else {
        final s = _signers[dipilih - 1];
        _signerId = _angka(s['id']);
        _signerName = _teks(s['name']);
        _signatureUrl = _teks(s['signature_url']);
      }
    });
  }

  Future<void> _simpan() async {
    if (_menyimpan) return;
    if (_klien.text.trim().isEmpty) {
      _info(context, 'Nama klien wajib diisi.');
      return;
    }
    if (_kategori == 'Lainnya' && _kategoriBebas.text.trim().isEmpty) {
      _info(
        context,
        'Isi jenis layanan bebasnya, atau pilih salah satu '
        'jenis layanan di atas.',
      );
      return;
    }
    final pesanDesimal = _pesanDesimal;
    if (pesanDesimal != null) {
      _info(context, pesanDesimal);
      return;
    }
    final items = [for (final e in _items) e.item];
    if (items.isEmpty ||
        items.any((e) => e.description.isEmpty || e.qty <= 0)) {
      _info(context,
          'Setiap item wajib ada deskripsi dan qty lebih dari 0 '
          '(boleh desimal, mis. 2,5).');
      return;
    }
    if (_subtotal <= 0) {
      _info(context, 'Total invoice masih Rp0. Isi harga (rate) item dulu.');
      return;
    }
    if ((_discount ?? 0) < 0 ||
        (_discount ?? 0) > 100 ||
        (_tax ?? 0) < 0 ||
        (_tax ?? 0) > 100) {
      _info(context, 'Discount dan tax harus antara 0 sampai 100 persen.');
      return;
    }
    if (_hitung.discountAmount > _subtotal) {
      _info(context,
          'Discount (${rp(_hitung.discountAmount)}) tidak boleh '
          'melebihi subtotal (${rp(_subtotal)}).');
      return;
    }
    if (_paid > _total) {
      _info(
        context,
        'Sudah dibayar (${rp(_paid)}) melebihi total '
        '(${rp(_total)}). Periksa lagi nominalnya.',
      );
      return;
    }
    if (_jatuhTempo != null &&
        _jatuhTempo!.isBefore(
          DateTime(
            _tanggalInvoice.year,
            _tanggalInvoice.month,
            _tanggalInvoice.day,
          ),
        )) {
      _info(context, 'Jatuh tempo tidak boleh sebelum tanggal invoice.');
      return;
    }
    final wa = _wa.text.trim();
    if (wa.isNotEmpty && normalisasiWa(wa).length < 9) {
      _info(context, 'Nomor WhatsApp klien sepertinya tidak valid.');
      return;
    }
    setState(() => _menyimpan = true);
    final body = <String, dynamic>{
      'client_name': _klien.text.trim(),
      'client_whatsapp': wa.isEmpty ? null : wa,
      'category': _kategoriKirim,
      'invoice_date': tanggalIso(_tanggalInvoice),
      'due_date': _jatuhTempo == null ? null : tanggalIso(_jatuhTempo!),
      'items': [for (final e in items) e.keJson()],
      'discount_percent': _discount,
      'discount_amount': _discountRp,
      'tax_percent': _tax,
      'tax_amount': _taxRp,
      'paid': _paid,
      // Edit: paid saat form dibuka, agar kwitansi yang masuk setelah
      // form dibuka tidak tertimpa form lama (semantik server/web).
      if (_edit) 'expected_paid': widget.invoice!.paid,
      'paid_date': _paid > 0 && _tanggalBayar != null
          ? tanggalIso(_tanggalBayar!)
          : null,
      'notes': _catatan.text.trim().isEmpty ? null : _catatan.text.trim(),
      'issued_by': _admin.text.trim().isEmpty ? null : _admin.text.trim(),
      'signer_id': _signerId,
      'signer_name': _signerName.isEmpty ? null : _signerName,
    };
    // Guard double-tap + idempotency: retry isi sama memakai kunci
    // sama, isi berubah memakai kunci baru.
    final kunciIdem = _kunciIdem.untuk('manual-invoice', body);
    body['idempotency_key'] = kunciIdem;
    final hasil = await jagaSekali<bool>(
      'manual-invoice-simpan-${widget.invoice?.id ?? 0}',
      () async {
        try {
          if (_edit) {
            await ApiClient.put(
              '/api/manual-invoices/${widget.invoice!.id}',
              body,
              idempotencyKey: kunciIdem,
            );
          } else {
            await ApiClient.post('/api/manual-invoices', body,
                idempotencyKey: kunciIdem);
          }
          return true;
        } catch (e) {
          if (mounted) {
            _info(
              context,
              _edit
                  ? 'Gagal menyimpan invoice: $e'
                  : 'Gagal membuat invoice: $e',
            );
          }
          return false;
        }
      },
    );
    if (!mounted) return;
    setState(() => _menyimpan = false);
    if (hasil == true) Navigator.pop(context, true);
  }

  Widget _kolomItem(int i) {
    final e = _items[i];
    Widget kolomKecil(
      String label,
      TextEditingController c,
      Key kunci, {
      TextInputType? keyboard,
      String placeholder = '',
    }) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          label,
          style: const TextStyle(
            color: ink,
            fontSize: 12,
            fontWeight: FontWeight.w700,
          ),
        ),
        const SizedBox(height: 4),
        CupertinoTextField(
          key: kunci,
          controller: c,
          keyboardType: keyboard,
          placeholder: placeholder,
          onChanged: (_) => setState(() {}),
          style: const TextStyle(color: ink, fontSize: 14),
          placeholderStyle: const TextStyle(color: inkSoft),
          decoration: BoxDecoration(
            color: azure.withValues(alpha: 0.06),
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: lineSoft),
          ),
        ),
      ],
    );
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: azure.withValues(alpha: 0.04),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: lineSoft),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Item ${i + 1}',
                  style: const TextStyle(
                    color: ink,
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              if (_items.length > 1)
                GestureDetector(
                  key: ValueKey('hapus-item-$i'),
                  onTap: () => setState(() {
                    _items.removeAt(i).dispose();
                  }),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(
                        CupertinoIcons.trash_fill,
                        color: Color(0xFFD63A55),
                        size: 16,
                      ),
                      SizedBox(width: 4),
                      Text(
                        'Hapus item',
                        style: TextStyle(
                          color: Color(0xFFD63A55),
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                ),
            ],
          ),
          const SizedBox(height: 10),
          kolomKecil(
            'Deskripsi item',
            e.deskripsi,
            ValueKey('item-deskripsi-$i'),
            placeholder: 'Contoh: Sewa bus 50 seat Sukabumi–Jakarta',
          ),
          const SizedBox(height: 10),
          // Layar sempit: Qty + Rate sebaris, Amount full-width di bawah
          // supaya Rate tidak kepotong dan Amount tidak membungkus.
          LayoutBuilder(builder: (context, c) {
            final qty = kolomKecil(
              'Qty',
              e.qty,
              ValueKey('item-qty-$i'),
              keyboard:
                  const TextInputType.numberWithOptions(decimal: true),
              placeholder: '2,5',
            );
            final rate = kolomKecil(
              'Harga (rate)',
              e.rate,
              ValueKey('item-rate-$i'),
              keyboard: TextInputType.number,
              placeholder: 'Contoh: 2500000',
            );
            final amount = Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Amount',
                  style: TextStyle(
                    color: ink,
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 4),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                    horizontal: 10,
                    vertical: 11,
                  ),
                  decoration: BoxDecoration(
                    color: gold.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: gold),
                  ),
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: Text(
                      rp(e.amount),
                      maxLines: 1,
                      style: const TextStyle(
                        color: ink,
                        fontSize: 13.5,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                ),
              ],
            );
            if (c.maxWidth < 330) {
              return Column(children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(flex: 2, child: qty),
                    const SizedBox(width: 10),
                    Expanded(flex: 5, child: rate),
                  ],
                ),
                const SizedBox(height: 10),
                amount,
              ]);
            }
            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(flex: 2, child: qty),
                const SizedBox(width: 10),
                Expanded(flex: 4, child: rate),
                const SizedBox(width: 10),
                Expanded(flex: 4, child: amount),
              ],
            );
          }),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      _edit ? 'Edit Invoice Lanjutan' : 'Buat Invoice',
      'Invoice satu per satu, bebas untuk layanan apa saja. '
      'Preview di bawah berubah langsung mengikuti isian.',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  'Nama klien',
                  _klien,
                  kunci: const ValueKey('advance-klien'),
                  placeholder: 'Contoh: PT Maju Bersama / Bapak Andi',
                  onChanged: (_) => setState(() {}),
                ),
                kolomForm(
                  'WhatsApp klien (opsional)',
                  _wa,
                  kunci: const ValueKey('advance-wa'),
                  placeholder: 'Contoh: 0859-3000-5544',
                  keyboard: TextInputType.phone,
                  onChanged: (_) => setState(() {}),
                ),
                const Text(
                  'Jenis layanan',
                  style: TextStyle(
                    color: ink,
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 7),
                pilihanChip(
                  [for (final k in kategoriInvoiceAdvance) (k, k == _kategori)],
                  (i) => setState(() => _kategori = kategoriInvoiceAdvance[i]),
                  bungkus: true,
                ),
                const SizedBox(height: 13),
                if (_kategori == 'Lainnya')
                  kolomForm(
                    'Jenis layanan bebas',
                    _kategoriBebas,
                    kunci: const ValueKey('advance-kategori-bebas'),
                    placeholder: 'Contoh: Catering / Dekorasi / Jasa EO',
                    onChanged: (_) => setState(() {}),
                  ),
                barisDuaKolom(
                  _kolomTanggal(
                    'Tanggal invoice',
                    _tanggalInvoice,
                    (d) => _tanggalInvoice = d!,
                  ),
                  _kolomTanggal(
                    'Jatuh tempo',
                    _jatuhTempo,
                    (d) => _jatuhTempo = d,
                    bolehKosong: true,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          const Padding(
            padding: EdgeInsets.only(left: 4, bottom: 10),
            child: Text('Item Invoice', style: cardTitle),
          ),
          for (var i = 0; i < _items.length; i++) _kolomItem(i),
          tombolUtama(
            'Tambah Item',
            () => setState(() => _items.add(_ItemFormManual())),
            warna: azure.withValues(alpha: 0.12),
            teks: ink,
          ),
          const SizedBox(height: 16),
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    const Expanded(child: Text('Subtotal', style: sub)),
                    Text(
                      rp(_subtotal),
                      style: const TextStyle(
                        color: ink,
                        fontSize: 15,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                barisDuaKolom(
                  kolomDiskonPajak(
                        label: 'Discount',
                        pakaiNominal: _discountPakaiNominal,
                        persen: _discountPersen,
                        nominal: _discountNominal,
                        kunciPersen: const ValueKey('advance-discount'),
                        kunciNominal:
                            const ValueKey('advance-discount-nominal'),
                        kunciModePersen:
                            const ValueKey('advance-discount-mode-persen'),
                        kunciModeNominal:
                            const ValueKey('advance-discount-mode-nominal'),
                        onMode: (v) =>
                            setState(() => _discountPakaiNominal = v),
                        onBerubah: () => setState(() {}),
                      ),
                  kolomDiskonPajak(
                        label: 'Tax / Pajak',
                        pakaiNominal: _taxPakaiNominal,
                        persen: _taxPersen,
                        nominal: _taxNominal,
                        kunciPersen: const ValueKey('advance-tax'),
                        kunciNominal: const ValueKey('advance-tax-nominal'),
                        kunciModePersen:
                            const ValueKey('advance-tax-mode-persen'),
                        kunciModeNominal:
                            const ValueKey('advance-tax-mode-nominal'),
                        onMode: (v) =>
                            setState(() => _taxPakaiNominal = v),
                        onBerubah: () => setState(() {}),
                      ),
                ),
                if (_hitung.discountAmount > 0) ...[
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${labelDiskonPajak('Discount', _discount)}'
                          '${_discountPakaiNominal ? ' (nominal)' : ' dari subtotal'}',
                          style: sub,
                        ),
                      ),
                      Text(
                        '-${rp(_hitung.discountAmount)}',
                        style: const TextStyle(
                          color: ink,
                          fontSize: 15,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                ],
                if (_hitung.taxAmount > 0) ...[
                  Row(
                    children: [
                      Expanded(
                        child: Text(
                          '${labelDiskonPajak('Tax', _tax)}'
                          '${_taxPakaiNominal ? ' (nominal)' : ' dari subtotal − discount'}',
                          style: sub,
                        ),
                      ),
                      Text(
                        rp(_hitung.taxAmount),
                        style: const TextStyle(
                          color: ink,
                          fontSize: 15,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ],
                  ),
                  const SizedBox(height: 6),
                ],
                Row(
                  children: [
                    const Expanded(child: Text('Total', style: sub)),
                    Text(
                      rp(_total),
                      style: const TextStyle(
                        color: ink,
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                kolomForm(
                  'Sudah dibayar (rupiah)',
                  _dibayar,
                  kunci: const ValueKey('advance-dibayar'),
                  placeholder: 'Kosong / 0 bila belum bayar',
                  keyboard: TextInputType.number,
                  onChanged: (_) => setState(() {}),
                ),
                if (_paid > 0)
                  _kolomTanggal(
                    'Tanggal pembayaran',
                    _tanggalBayar,
                    (d) => _tanggalBayar = d,
                    bolehKosong: true,
                  ),
                Row(
                  children: [
                    const Expanded(
                      child: Text('Sisa (Total − Dibayar)', style: sub),
                    ),
                    Text(
                      _sisa > 0 ? rp(_sisa) : 'LUNAS',
                      style: TextStyle(
                        fontSize: 17,
                        fontWeight: FontWeight.w800,
                        color: _sisa > 0 ? goldText : artTeal,
                      ),
                    ),
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  'Catatan',
                  _catatan,
                  placeholder: 'Catatan untuk klien (opsional)',
                  lines: 3,
                  onChanged: (_) => setState(() {}),
                ),
                kolomForm(
                  'Admin pembuat',
                  _admin,
                  placeholder: 'Nama admin yang membuat invoice ini',
                  onChanged: (_) => setState(() {}),
                ),
                const Text(
                  'Penanda tangan',
                  style: TextStyle(
                    color: ink,
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                const SizedBox(height: 5),
                GestureDetector(
                  onTap: _pilihSigner,
                  child: Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(
                      horizontal: 13,
                      vertical: 13,
                    ),
                    decoration: BoxDecoration(
                      color: azure.withValues(alpha: 0.06),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: lineSoft),
                    ),
                    child: Row(
                      children: [
                        const Icon(
                          CupertinoIcons.signature,
                          color: goldText,
                          size: 18,
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            _memuatSigner
                                ? 'Memuat penanda tangan…'
                                : (_signerName.isEmpty
                                      ? 'Pilih penanda tangan (opsional)'
                                      : _signerName),
                            style: const TextStyle(
                              color: ink,
                              fontSize: 14,
                              fontWeight: FontWeight.w700,
                            ),
                          ),
                        ),
                        const Icon(
                          CupertinoIcons.chevron_down,
                          color: inkSoft,
                          size: 16,
                        ),
                      ],
                    ),
                  ),
                ),
                if (_errorSigner.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Text(
                      _errorSigner,
                      style: const TextStyle(
                        color: goldText,
                        fontSize: 12,
                        height: 1.4,
                      ),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 18),
          bannerPeringatanForm(_pesanDesimal),
          const Padding(
            padding: EdgeInsets.only(left: 4, bottom: 10),
            child: Text('Preview Invoice (live)', style: cardTitle),
          ),
          _ManualInvoiceSheet(
            clientName: _klien.text.trim(),
            clientWhatsapp: _wa.text.trim(),
            category: _kategoriKirim,
            invoiceNo: widget.invoice?.invoiceNo ?? '',
            invoiceDate: tanggalIso(_tanggalInvoice),
            dueDate: _jatuhTempo == null ? '' : tanggalIso(_jatuhTempo!),
            items: [for (final e in _items) e.item],
            paid: _paid,
            discountPercent: _discount,
            discountAmount: _hitung.discountAmount,
            taxPercent: _tax,
            taxAmount: _hitung.taxAmount,
            notes: _catatan.text.trim(),
            issuedBy: _admin.text.trim(),
            signerName: _signerName,
            signatureUrl: _signatureUrl,
          ),
          if (!_edit)
            const Padding(
              padding: EdgeInsets.only(top: 10),
              child: Text(
                'Nomor invoice dibuat server saat invoice disimpan.',
                style: sub,
              ),
            ),
          const SizedBox(height: 18),
          tombolUtama(
            _menyimpan ? 'Menyimpan ke server…' : 'Simpan Invoice',
            _menyimpan ? null : _simpan,
            warna: gold,
            teks: navy,
          ),
          const SizedBox(height: 8),
          tombolUtama(
            'Batal',
            _menyimpan ? null : () => Navigator.pop(context, false),
            warna: azure.withValues(alpha: 0.10),
            teks: ink,
          ),
        ],
      ),
    );
  }
}

// ---------- InvoiceTemple: Estimates, Purchase Orders, Inventory, Receipts ----------
// Hub modul ala InvoiceTemple di dalam halaman Invoice Advance:
// tab Invoice (Advance lama) / Estimates / Purchase Orders / Inventory /
// Receipts. API: GET/POST /api/estimates, PUT/DELETE /api/estimates/{id},
// POST /api/estimates/{id}/convert; GET/POST /api/purchase-orders,
// PUT/DELETE /api/purchase-orders/{id}, POST .../{id}/convert;
// GET/POST /api/inventory-items, PUT/DELETE /api/inventory-items/{id},
// POST /api/inventory-items/{id}/movements; GET/POST /api/receipts,
// DELETE /api/receipts/{id}. Matematika sama dengan invoice Advance
// (hitungInvoiceManual): amount = qty x rate, discount dari subtotal,
// tax setelah discount, sisa = total - paid.

List<ManualInvoiceItem> _itemsTemple(dynamic v) => <ManualInvoiceItem>[
      for (final e in _daftar(v))
        if (e is Map) ManualInvoiceItem.dariJson(Map<String, dynamic>.from(e)),
    ];

/// Subtotal/discount/tax/total dari JSON server; bila field tidak dikirim
/// server, dihitung lokal dengan rumus yang sama (bukan karangan).
({int subtotal, int discountAmount, int taxAmount, int total}) _totalTemple(
    Map<String, dynamic> j, List<ManualInvoiceItem> items) {
  final subtotal = j['subtotal'] == null
      ? items.fold(0, (a, e) => a + e.amount)
      : _angka(j['subtotal']);
  final hitung = hitungInvoiceManual(
    subtotal: subtotal,
    discountPercent: persenNullableDari(j['discount_percent']),
    discountAmount: j['discount_amount'] == null
        ? null
        : _angka(j['discount_amount']),
    taxPercent: persenNullableDari(j['tax_percent']),
    taxAmount: j['tax_amount'] == null ? null : _angka(j['tax_amount']),
  );
  final discountAmount = j['discount_amount'] == null
      ? hitung.discountAmount
      : _angka(j['discount_amount']);
  final taxAmount =
      j['tax_amount'] == null ? hitung.taxAmount : _angka(j['tax_amount']);
  final total = j['total'] == null
      ? subtotal - discountAmount + taxAmount
      : _angka(j['total']);
  return (
    subtotal: subtotal,
    discountAmount: discountAmount,
    taxAmount: taxAmount,
    total: total,
  );
}

class Estimate {
  final int id, subtotal, discountAmount, taxAmount, total;
  final double? discountPercent, taxPercent;
  final int? convertedInvoiceId;
  final String estimateNo, clientName, clientWhatsapp, category;
  final String estimateDate, expiryDate, status, statusLabel;
  final String notes, issuedBy, estimateText, estimateLink;
  final List<ManualInvoiceItem> items;
  const Estimate({
    this.id = 0,
    this.estimateNo = '',
    required this.clientName,
    this.clientWhatsapp = '',
    this.category = '',
    this.estimateDate = '',
    this.expiryDate = '',
    this.items = const [],
    this.subtotal = 0,
    this.discountPercent,
    this.discountAmount = 0,
    this.taxPercent,
    this.taxAmount = 0,
    this.total = 0,
    this.status = 'open',
    this.statusLabel = '',
    this.notes = '',
    this.issuedBy = '',
    this.convertedInvoiceId,
    this.estimateText = '',
    this.estimateLink = '',
  });
  factory Estimate.dariJson(Map<String, dynamic> j) {
    final items = _itemsTemple(j['items']);
    final t = _totalTemple(j, items);
    final status = _teks(j['status']).isEmpty ? 'open' : _teks(j['status']);
    return Estimate(
      id: _angka(j['id']),
      estimateNo: _teks(j['estimate_no']),
      clientName: _teks(j['client_name']),
      clientWhatsapp: _teks(j['client_whatsapp']),
      category: _teks(j['category']),
      estimateDate: _teks(j['estimate_date']),
      expiryDate: _teks(j['expiry_date']),
      items: items,
      subtotal: t.subtotal,
      discountPercent: persenNullableDari(j['discount_percent']),
      discountAmount: t.discountAmount,
      taxPercent: persenNullableDari(j['tax_percent']),
      taxAmount: t.taxAmount,
      total: t.total,
      status: status,
      statusLabel: _teks(j['status_label']).isEmpty
          ? (status == 'closed' ? 'Closed' : 'Open')
          : _teks(j['status_label']),
      notes: _teks(j['notes']),
      issuedBy: _teks(j['issued_by']),
      convertedInvoiceId: j['converted_invoice_id'] == null
          ? null
          : _angka(j['converted_invoice_id']),
      estimateText: _teks(j['estimate_text']),
      estimateLink: _teks(j['estimate_link']),
    );
  }
  bool get sudahJadiInvoice =>
      convertedInvoiceId != null && convertedInvoiceId! > 0;
}

/// Respons GET /api/estimates: {data:{summary, estimates:[...]}}.
({Map<String, dynamic> ringkasan, List<Estimate> daftar, int halaman, int halamanTerakhir, int totalServer}) parseDaftarEstimate(
    dynamic r) {
  final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
  return (
    ringkasan: _peta(data['summary']),
    daftar: <Estimate>[
      for (final e in _daftar(data['estimates']))
        if (e is Map) Estimate.dariJson(Map<String, dynamic>.from(e)),
    ],
    halaman: paginationDari(r).halaman,
    halamanTerakhir: paginationDari(r).halamanTerakhir,
    totalServer: paginationDari(r).total,
  );
}

class PurchaseOrder {
  final int id, subtotal, discountAmount, taxAmount, total, paid, balanceDue;
  final double? discountPercent, taxPercent;
  final String poNo, vendorName, vendorWhatsapp, category;
  final String orderDate, expectedDate, status, statusLabel;
  final String notes, issuedBy, convertedAt, poText, poLink;
  final List<ManualInvoiceItem> items;
  const PurchaseOrder({
    this.id = 0,
    this.poNo = '',
    required this.vendorName,
    this.vendorWhatsapp = '',
    this.category = '',
    this.orderDate = '',
    this.expectedDate = '',
    this.items = const [],
    this.subtotal = 0,
    this.discountPercent,
    this.discountAmount = 0,
    this.taxPercent,
    this.taxAmount = 0,
    this.total = 0,
    this.paid = 0,
    this.balanceDue = 0,
    this.status = 'draft',
    this.statusLabel = '',
    this.notes = '',
    this.issuedBy = '',
    this.convertedAt = '',
    this.poText = '',
    this.poLink = '',
  });
  factory PurchaseOrder.dariJson(Map<String, dynamic> j) {
    final items = _itemsTemple(j['items']);
    final t = _totalTemple(j, items);
    final paid = _angka(j['paid']);
    final status = _teks(j['status']).isEmpty ? 'draft' : _teks(j['status']);
    return PurchaseOrder(
      id: _angka(j['id']),
      poNo: _teks(j['po_no']),
      vendorName: _teks(j['vendor_name']),
      vendorWhatsapp: _teks(j['vendor_whatsapp']),
      category: _teks(j['category']),
      orderDate: _teks(j['order_date']),
      expectedDate: _teks(j['expected_date']),
      items: items,
      subtotal: t.subtotal,
      discountPercent: persenNullableDari(j['discount_percent']),
      discountAmount: t.discountAmount,
      taxPercent: persenNullableDari(j['tax_percent']),
      taxAmount: t.taxAmount,
      total: t.total,
      paid: paid,
      balanceDue: j['balance_due'] == null
          ? (t.total - paid < 0 ? 0 : t.total - paid)
          : _angka(j['balance_due']),
      status: status,
      statusLabel: _teks(j['status_label']).isEmpty
          ? switch (status) {
              'sent' => 'Sent',
              'received' => 'Received',
              _ => 'Draft',
            }
          : _teks(j['status_label']),
      notes: _teks(j['notes']),
      issuedBy: _teks(j['issued_by']),
      convertedAt: _teks(j['converted_at']),
      poText: _teks(j['po_text']),
      poLink: _teks(j['po_link']),
    );
  }
  int get sisa => balanceDue < 0 ? 0 : balanceDue;
  bool get sudahDikonversi => convertedAt.isNotEmpty;
}

/// Respons GET /api/purchase-orders: {data:{summary, purchase_orders:[...]}}.
({Map<String, dynamic> ringkasan, List<PurchaseOrder> daftar, int halaman, int halamanTerakhir, int totalServer})
    parseDaftarPurchaseOrder(dynamic r) {
  final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
  return (
    ringkasan: _peta(data['summary']),
    daftar: <PurchaseOrder>[
      for (final e in _daftar(data['purchase_orders']))
        if (e is Map) PurchaseOrder.dariJson(Map<String, dynamic>.from(e)),
    ],
    halaman: paginationDari(r).halaman,
    halamanTerakhir: paginationDari(r).halamanTerakhir,
    totalServer: paginationDari(r).total,
  );
}

class InventoryMovement {
  final int id;
  final double qty, stockAfter;
  final String type, note, createdBy, createdAt;
  const InventoryMovement({
    this.id = 0,
    this.type = 'in',
    this.qty = 0,
    this.stockAfter = 0,
    this.note = '',
    this.createdBy = '',
    this.createdAt = '',
  });
  factory InventoryMovement.dariJson(Map<String, dynamic> j) =>
      InventoryMovement(
        id: _angka(j['id']),
        type: _teks(j['type']).isEmpty ? 'in' : _teks(j['type']),
        qty: desimalDari(j['qty']),
        stockAfter: desimalDari(j['stock_after']),
        note: _teks(j['note']),
        createdBy: _teks(j['created_by']),
        createdAt: _teks(j['created_at']),
      );
  String get label => switch (type) {
        'out' => 'Stok Keluar',
        'adjust' => 'Penyesuaian Stok',
        _ => 'Stok Masuk',
      };
}

class InventoryItem {
  final int id, purchasePrice, sellingPrice;
  final double stock, minStock;
  final String name, sku, unit, notes;
  final bool lowStock;
  final List<InventoryMovement> movements;
  const InventoryItem({
    this.id = 0,
    required this.name,
    this.sku = '',
    this.unit = '',
    this.stock = 0,
    this.minStock = 0,
    this.purchasePrice = 0,
    this.sellingPrice = 0,
    this.lowStock = false,
    this.notes = '',
    this.movements = const [],
  });
  factory InventoryItem.dariJson(Map<String, dynamic> j) {
    final stock = desimalDari(j['stock']);
    final minStock = desimalDari(j['min_stock']);
    return InventoryItem(
      id: _angka(j['id']),
      name: _teks(j['name']),
      sku: _teks(j['sku']),
      unit: _teks(j['unit']),
      stock: stock,
      minStock: minStock,
      purchasePrice: _angka(j['purchase_price']),
      sellingPrice: _angka(j['selling_price']),
      // low_stock dari server; bila tidak dikirim, stok <= batas minimum.
      lowStock: j['low_stock'] is bool
          ? j['low_stock'] as bool
          : (minStock > 0 && stock <= minStock),
      notes: _teks(j['notes']),
      movements: <InventoryMovement>[
        for (final e in _daftar(j['movements']))
          if (e is Map)
            InventoryMovement.dariJson(Map<String, dynamic>.from(e)),
      ],
    );
  }
  int get nilaiStok => bulatAman(stock * purchasePrice);
}

/// Respons GET /api/inventory-items: {data:{summary, items:[...]}}.
({Map<String, dynamic> ringkasan, List<InventoryItem> daftar, int halaman, int halamanTerakhir, int totalServer})
    parseDaftarInventory(dynamic r) {
  final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
  return (
    ringkasan: _peta(data['summary']),
    daftar: <InventoryItem>[
      for (final e in _daftar(data['items']))
        if (e is Map) InventoryItem.dariJson(Map<String, dynamic>.from(e)),
    ],
    halaman: paginationDari(r).halaman,
    halamanTerakhir: paginationDari(r).halamanTerakhir,
    totalServer: paginationDari(r).total,
  );
}

class Receipt {
  final int id, amount;
  final int? manualInvoiceId;
  final String receiptNo, clientName, clientWhatsapp, invoiceNo;
  final String method, receiptDate, notes, issuedBy;
  final String receiptText, receiptLink;
  const Receipt({
    this.id = 0,
    this.receiptNo = '',
    required this.clientName,
    this.clientWhatsapp = '',
    this.manualInvoiceId,
    this.invoiceNo = '',
    this.amount = 0,
    this.method = '',
    this.receiptDate = '',
    this.notes = '',
    this.issuedBy = '',
    this.receiptText = '',
    this.receiptLink = '',
  });
  factory Receipt.dariJson(Map<String, dynamic> j) => Receipt(
        id: _angka(j['id']),
        receiptNo: _teks(j['receipt_no']),
        clientName: _teks(j['client_name']),
        clientWhatsapp: _teks(j['client_whatsapp']),
        manualInvoiceId: j['manual_invoice_id'] == null
            ? null
            : _angka(j['manual_invoice_id']),
        invoiceNo: _teks(j['invoice_no']),
        amount: _angka(j['amount']),
        method: _teks(j['method']),
        receiptDate: _teks(j['receipt_date']),
        notes: _teks(j['notes']),
        issuedBy: _teks(j['issued_by']),
        receiptText: _teks(j['receipt_text']),
        receiptLink: _teks(j['receipt_link']),
      );
}

/// Respons GET /api/receipts: {data:{summary, receipts:[...]}}.
({Map<String, dynamic> ringkasan, List<Receipt> daftar, int halaman, int halamanTerakhir, int totalServer}) parseDaftarReceipt(
    dynamic r) {
  final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
  return (
    ringkasan: _peta(data['summary']),
    daftar: <Receipt>[
      for (final e in _daftar(data['receipts']))
        if (e is Map) Receipt.dariJson(Map<String, dynamic>.from(e)),
    ],
    halaman: paginationDari(r).halaman,
    halamanTerakhir: paginationDari(r).halamanTerakhir,
    totalServer: paginationDari(r).total,
  );
}

// ---------- PDF Estimate / Purchase Order / Receipt ----------
// PDF teks lokal yang sama dengan invoice (bagikanPdf), kop dari
// pengaturan invoice. Nominal discount/tax mengikuti data server
// (persen atau nominal Rp), qty desimal ditampilkan apa adanya.
List<String> _kopPdfTemple() {
  final st = liveInvoiceSettings;
  String v(String k) => (st[k] ?? '').trim();
  return [
    if (v('company_name').isNotEmpty) v('company_name'),
    if (v('brand_name').isNotEmpty) v('brand_name'),
    if (v('address').isNotEmpty) v('address'),
    if (v('mobile').isNotEmpty) 'Mobile: ${v('mobile')}',
    if (v('email').isNotEmpty) 'Email: ${v('email')}',
    '',
  ];
}

List<String> _barisItemPdfTemple(List<ManualInvoiceItem> items) => [
      for (final it in items)
        '${it.description}  x${formatDesimal(it.qty)} @ ${rp(it.rate)} '
            '= ${rp(it.amount)}'
            '${it.inventoryItemId == null ? '' : ' (Inventory: ${it.inventoryItemName.isEmpty ? '#${it.inventoryItemId}' : it.inventoryItemName})'}',
    ];

List<String> _barisTotalPdfTemple({
  required int subtotal,
  required double? discountPercent,
  required int discountAmount,
  required double? taxPercent,
  required int taxAmount,
  required int total,
  int? paid,
  int? sisa,
}) =>
    [
      'Subtotal: ${rp(subtotal)}',
      if (discountAmount > 0)
        '${labelDiskonPajak('Discount', discountPercent)}: '
            '-${rp(discountAmount)}',
      if (taxAmount > 0)
        '${labelDiskonPajak('Tax', taxPercent)}: ${rp(taxAmount)}',
      'Total: ${rp(total)}',
      if (paid != null) 'Paid: ${rp(paid)}',
      if (sisa != null) 'Balance Due: ${rp(sisa)}',
    ];

List<String> barisEstimatePdf(Estimate est) => [
      ..._kopPdfTemple(),
      'Estimate No: ${est.estimateNo.isEmpty ? '-' : est.estimateNo}',
      if (est.estimateDate.isNotEmpty)
        'Estimate Date: ${_tanggalId(est.estimateDate)}',
      if (est.expiryDate.isNotEmpty)
        'Berlaku sampai: ${_tanggalId(est.expiryDate)}',
      'Bill To: ${est.clientName}',
      if (est.category.isNotEmpty) 'Jenis layanan: ${est.category}',
      'Status: ${est.statusLabel.isEmpty ? est.status : est.statusLabel}',
      '',
      ..._barisItemPdfTemple(est.items),
      '',
      ..._barisTotalPdfTemple(
        subtotal: est.subtotal,
        discountPercent: est.discountPercent,
        discountAmount: est.discountAmount,
        taxPercent: est.taxPercent,
        taxAmount: est.taxAmount,
        total: est.total,
      ),
      if (est.notes.isNotEmpty) 'Catatan: ${est.notes}',
      if (est.issuedBy.isNotEmpty) 'Dibuat oleh: ${est.issuedBy}',
    ];

Future<void> bagikanEstimatePdf(Estimate est) => bagikanPdf(
      'estimate-${est.estimateNo.isEmpty ? est.id : est.estimateNo}.pdf',
      'ESTIMATE ${est.clientName}',
      barisEstimatePdf(est),
      pakaiLogo: true,
    );

List<String> barisPurchaseOrderPdf(PurchaseOrder po) => [
      ..._kopPdfTemple(),
      'PO No: ${po.poNo.isEmpty ? '-' : po.poNo}',
      if (po.orderDate.isNotEmpty)
        'Order Date: ${_tanggalId(po.orderDate)}',
      if (po.expectedDate.isNotEmpty)
        'Perkiraan diterima: ${_tanggalId(po.expectedDate)}',
      'Vendor: ${po.vendorName}',
      if (po.category.isNotEmpty) 'Jenis layanan: ${po.category}',
      'Status: ${po.statusLabel.isEmpty ? po.status : po.statusLabel}',
      '',
      ..._barisItemPdfTemple(po.items),
      '',
      ..._barisTotalPdfTemple(
        subtotal: po.subtotal,
        discountPercent: po.discountPercent,
        discountAmount: po.discountAmount,
        taxPercent: po.taxPercent,
        taxAmount: po.taxAmount,
        total: po.total,
        paid: po.paid,
        sisa: po.sisa,
      ),
      if (po.notes.isNotEmpty) 'Catatan: ${po.notes}',
      if (po.issuedBy.isNotEmpty) 'Dibuat oleh: ${po.issuedBy}',
    ];

Future<void> bagikanPurchaseOrderPdf(PurchaseOrder po) => bagikanPdf(
      'purchase-order-${po.poNo.isEmpty ? po.id : po.poNo}.pdf',
      'PURCHASE ORDER ${po.vendorName}',
      barisPurchaseOrderPdf(po),
      pakaiLogo: true,
    );

List<String> barisReceiptPdf(Receipt rc) => [
      ..._kopPdfTemple(),
      'Receipt No: ${rc.receiptNo.isEmpty ? '-' : rc.receiptNo}',
      if (rc.receiptDate.isNotEmpty)
        'Receipt Date: ${_tanggalId(rc.receiptDate)}',
      'Diterima dari: ${rc.clientName}',
      if (rc.invoiceNo.isNotEmpty) 'Untuk Invoice: ${rc.invoiceNo}',
      'Nominal diterima: ${rp(rc.amount)}',
      if (rc.method.isNotEmpty) 'Metode pembayaran: ${rc.method}',
      if (rc.notes.isNotEmpty) 'Catatan: ${rc.notes}',
      if (rc.issuedBy.isNotEmpty) 'Dibuat oleh: ${rc.issuedBy}',
    ];

Future<void> bagikanReceiptPdf(Receipt rc) => bagikanPdf(
      'receipt-${rc.receiptNo.isEmpty ? rc.id : rc.receiptNo}.pdf',
      'RECEIPT ${rc.clientName}',
      barisReceiptPdf(rc),
      pakaiLogo: true,
    );

/// Angka ringkasan dari server; [cadangan] dihitung dari daftar tampil
/// hanya bila server tidak mengirim kuncinya.
int angkaRingkasanTemple(
    Map<String, dynamic> ringkasan, List<String> kunci, int Function() cadangan) {
  for (final k in kunci) {
    if (ringkasan[k] != null) return _angka(ringkasan[k]);
  }
  return cadangan();
}

// ---------- Komponen UI bersama modul InvoiceTemple ----------

Widget chipTemple(String label, bool aktif, VoidCallback onTap) =>
    GestureDetector(
      onTap: onTap,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
        decoration: BoxDecoration(
          color: aktif
              ? azure.withValues(alpha: 0.20)
              : azure.withValues(alpha: 0.08),
          borderRadius: BorderRadius.circular(99),
          border: Border.all(color: aktif ? azure : lineSoft),
        ),
        child: Text(
          label,
          style: const TextStyle(
              fontSize: 12.5, fontWeight: FontWeight.w700, color: ink),
        ),
      ),
    );

Widget badgeTemple(String label, Color warna) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 5),
      decoration: BoxDecoration(
        color: warna.withValues(alpha: 0.16),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: warna.withValues(alpha: 0.7)),
      ),
      child: Text(
        label,
        style: const TextStyle(
            fontSize: 11.5, fontWeight: FontWeight.w800, color: ink),
      ),
    );

Widget badgeKategoriTemple(String kategori) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: gold.withValues(alpha: 0.25),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: gold),
      ),
      child: Text(
        kategori,
        style: const TextStyle(
            fontSize: 11.5, fontWeight: FontWeight.w800, color: navy),
      ),
    );

Widget aksiTemple(IconData icon, String label, VoidCallback onTap,
        {Color? warna}) =>
    Expanded(
      child: CupertinoButton(
        padding: const EdgeInsets.symmetric(vertical: 14),
        color: (warna ?? azure).withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(14),
        onPressed: onTap,
        child: Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            Icon(icon, size: 15, color: warna ?? ink),
            const SizedBox(width: 5),
            Flexible(
              child: Text(
                label,
                overflow: TextOverflow.ellipsis,
                style: TextStyle(
                    fontSize: 12,
                    color: warna ?? ink,
                    fontWeight: FontWeight.w700),
              ),
            ),
          ],
        ),
      ),
    );

/// Footer pagination render bertahap (RAM 4GB): daftar panjang hanya
/// dibangun 30 kartu dulu, sisanya lewat tombol ini.
Widget tombolMuatLagiTemple(int tampil, int total, VoidCallback onTap,
        {bool memuat = false}) =>
    Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 16),
      child: Column(children: [
        Text('Menampilkan $tampil dari $total',
            style: sub, textAlign: TextAlign.center),
        const SizedBox(height: 8),
        SizedBox(
          width: double.infinity,
          child: CupertinoButton(
            color: azure.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(16),
            onPressed: memuat ? null : onTap,
            child: Text(memuat ? 'Memuat…' : 'Muat Lebih Banyak',
                style:
                    const TextStyle(color: ink, fontWeight: FontWeight.w800)),
          ),
        ),
      ]),
    );

Widget cariTemple(
  TextEditingController controller,
  String placeholder, {
  required ValueChanged<String> onChanged,
  required VoidCallback onSubmitted,
}) =>
    Padding(
      padding: const EdgeInsets.symmetric(horizontal: 18),
      child: CupertinoTextField(
        controller: controller,
        placeholder: placeholder,
        placeholderStyle: TextStyle(color: ink.withValues(alpha: 0.55)),
        style: const TextStyle(color: ink),
        prefix: const Padding(
          padding: EdgeInsets.only(left: 12),
          child: Icon(CupertinoIcons.search, color: inkSoft, size: 19),
        ),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
        decoration: BoxDecoration(
          color: azure.withValues(alpha: 0.06),
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: lineSoft),
        ),
        onChanged: onChanged,
        onSubmitted: (_) => onSubmitted(),
      ),
    );

Widget ringkasanTemple(String teks) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 14),
      child: Glass(
        child: Text(
          teks,
          style: const TextStyle(
              fontSize: 13.5, fontWeight: FontWeight.w700, color: ink),
        ),
      ),
    );

Widget pesanTemple(String teks) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(child: Text(teks, style: sub)),
    );

Widget tombolBuatTemple(String label, VoidCallback onTap) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 2, 18, 14),
      child: SizedBox(
        width: double.infinity,
        child: CupertinoButton(
          color: gold,
          borderRadius: BorderRadius.circular(18),
          padding: const EdgeInsets.symmetric(vertical: 16),
          onPressed: onTap,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              const Icon(CupertinoIcons.add_circled_solid,
                  color: navy, size: 20),
              const SizedBox(width: 8),
              Text(
                label,
                style: const TextStyle(
                    color: navy, fontSize: 16, fontWeight: FontWeight.w800),
              ),
            ],
          ),
        ),
      ),
    );

/// Baris item dokumen (estimate/PO) di lembar detail.
Widget daftarItemTemple(List<ManualInvoiceItem> items) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (items.isEmpty)
          const Text('Belum ada item.', style: sub)
        else
          for (final it in items)
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(it.description,
                            style: const TextStyle(
                                color: ink,
                                fontSize: 13.5,
                                fontWeight: FontWeight.w700)),
                        Text(
                            '${formatDesimal(it.qty)} x ${rp(it.rate)}'
                            '${it.inventoryItemId == null ? '' : ' • Inventory: ${it.inventoryItemName.isEmpty ? '#${it.inventoryItemId}' : it.inventoryItemName}'}',
                            style: sub),
                      ],
                    ),
                  ),
                  Text(rp(it.amount),
                      style: const TextStyle(
                          color: ink,
                          fontSize: 13.5,
                          fontWeight: FontWeight.w800)),
                ],
              ),
            ),
      ],
    );

Widget barisTotalTemple(String label, String nilai,
        {bool tebal = false, Color warna = ink}) =>
    Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        children: [
          Expanded(child: Text(label, style: sub)),
          Text(
            nilai,
            style: TextStyle(
              color: warna,
              fontSize: tebal ? 16 : 13.5,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );

/// Rincian subtotal/discount/tax/total (+ dibayar/sisa untuk PO).
Widget totalDokumenTemple({
  required int subtotal,
  required double? discountPercent,
  required int discountAmount,
  required double? taxPercent,
  required int taxAmount,
  required int total,
  int? paid,
  int? sisa,
}) =>
    Column(
      children: [
        barisTotalTemple('Subtotal', rp(subtotal)),
        if (discountAmount > 0)
          barisTotalTemple(labelDiskonPajak('Discount', discountPercent),
              '-${rp(discountAmount)}'),
        if (taxAmount > 0)
          barisTotalTemple(
              labelDiskonPajak('Tax', taxPercent), rp(taxAmount)),
        barisTotalTemple('Total', rp(total), tebal: true),
        if (paid != null) barisTotalTemple('Sudah dibayar', rp(paid)),
        if (sisa != null)
          barisTotalTemple('Sisa (Total − Dibayar)', rp(sisa),
              tebal: true, warna: sisa > 0 ? goldText : artTeal),
      ],
    );

/// Kirim dokumen via WA: link server didahulukan, lalu nomor + teks server.
/// Tanpa keduanya, pesan jujur (tidak mengarang teks).
Future<void> kirimWaTemple(
  BuildContext context, {
  required String link,
  required String nomor,
  required String teks,
  required String namaDokumen,
}) async {
  if (link.isNotEmpty || (nomor.isNotEmpty && teks.isNotEmpty)) {
    // Link server tidak valid/gagal -> fallback nomor + teks server.
    if (!await bukaWaDenganFallback(link: link, nomor: nomor, teks: teks) &&
        context.mounted) {
      _info(context, 'Tidak bisa membuka WhatsApp.');
    }
    return;
  }
  if (context.mounted) {
    _info(
      context,
      nomor.isEmpty
          ? 'Nomor WhatsApp belum diisi di $namaDokumen ini. '
              'Edit untuk menambahkannya.'
          : 'Teks/link $namaDokumen dari server belum tersedia. '
              'Tarik layar untuk refresh, lalu coba lagi.',
    );
  }
}

/// Hapus dengan konfirmasi wajib + guard double-tap. true = terhapus.
Future<bool> hapusTemple(
  BuildContext context, {
  required String judul,
  required String isi,
  required String labelYa,
  required String kunci,
  required String path,
  required String labelGagal,
}) async {
  final yakin = await konfirmasi(context, judul, isi, labelYa: labelYa);
  if (!yakin || !context.mounted) return false;
  final hasil = await jagaSekali<bool>(kunci, () async {
    try {
      await hapusDenganIdempotency(path);
      return true;
    } catch (e) {
      if (context.mounted) _info(context, '$labelGagal: $e');
      return false;
    }
  });
  return hasil == true;
}

/// Lembar detail bawah (putih, sudut atas membulat) untuk modul Temple.
void lembarTemple(
  BuildContext context, {
  required String judul,
  required String subjudul,
  required Widget isi,
  required List<Widget> aksi,
}) {
  showCupertinoModalPopup<void>(
    context: context,
    builder: (ctx) => Container(
      height: MediaQuery.of(ctx).size.height * 0.88,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 18, 14, 6),
              child: Row(
                children: [
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          judul,
                          style: const TextStyle(
                              fontSize: 18,
                              fontWeight: FontWeight.w800,
                              color: ink),
                        ),
                        Text(subjudul, style: sub),
                      ],
                    ),
                  ),
                  CupertinoButton(
                    padding: const EdgeInsets.all(10),
                    onPressed: () => Navigator.pop(ctx),
                    child: const Icon(CupertinoIcons.xmark_circle_fill,
                        color: inkSoft, size: 26),
                  ),
                ],
              ),
            ),
            Expanded(
              child: SingleChildScrollView(
                padding: const EdgeInsets.fromLTRB(18, 6, 18, 16),
                child: isi,
              ),
            ),
            if (aksi.isNotEmpty)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                child: Column(
                  children: [
                    for (var i = 0; i < aksi.length; i++) ...[
                      if (i > 0) const SizedBox(height: 8),
                      aksi[i],
                    ],
                  ],
                ),
              ),
          ],
        ),
      ),
    ),
  );
}

/// Tombol aksi di lembar detail; [tutupDulu] menutup lembar sebelum aksi
/// (untuk aksi yang membuka halaman/dialog lain).
Widget tombolLembarTemple(
  BuildContext ctx,
  String label,
  VoidCallback aksi, {
  Color? warna,
  Color warnaTeks = ink,
  bool tutupDulu = true,
}) =>
    Expanded(
      child: CupertinoButton(
        color: warna ?? azure.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(16),
        onPressed: () {
          if (tutupDulu) Navigator.pop(ctx);
          aksi();
        },
        child: Text(
          label,
          style: TextStyle(color: warnaTeks, fontWeight: FontWeight.w800),
        ),
      ),
    );

/// Pemilih tanggal gaya Advance (CupertinoDatePicker di lembar bawah).
Future<DateTime?> pilihTanggalTemple(
    BuildContext context, String judul, DateTime awal) async {
  var sementara = awal;
  return showCupertinoModalPopup<DateTime>(
    context: context,
    builder: (ctx) => Container(
      height: 320,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 16, 14, 0),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      judul,
                      style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: ink),
                    ),
                  ),
                  CupertinoButton(
                    onPressed: () => Navigator.pop(ctx, sementara),
                    child: const Text(
                      'Pilih',
                      style: TextStyle(
                          color: goldText, fontWeight: FontWeight.w800),
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              child: CupertinoTheme(
                data: const CupertinoThemeData(
                  brightness: Brightness.light,
                  primaryColor: azureDeep,
                ),
                child: CupertinoDatePicker(
                  mode: CupertinoDatePickerMode.date,
                  initialDateTime: awal,
                  minimumYear: 2024,
                  maximumYear: 2035,
                  onDateTimeChanged: (d) => sementara = d,
                ),
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

/// Kolom tanggal ketuk-untuk-ganti (boleh dikosongkan bila [bolehKosong]).
Widget kolomTanggalTemple(
  BuildContext context, {
  required String label,
  required DateTime? nilai,
  required ValueChanged<DateTime?> onPilih,
  bool bolehKosong = false,
}) =>
    Padding(
      padding: const EdgeInsets.only(bottom: 13),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: const TextStyle(
                color: ink, fontSize: 12.5, fontWeight: FontWeight.w700),
          ),
          const SizedBox(height: 5),
          GestureDetector(
            onTap: () async {
              final dipilih = await pilihTanggalTemple(
                  context, label, nilai ?? DateTime.now());
              if (dipilih != null) onPilih(dipilih);
            },
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
              decoration: BoxDecoration(
                color: azure.withValues(alpha: 0.06),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: lineSoft),
              ),
              child: LayoutBuilder(builder: (context, c) {
                final sempit = c.maxWidth < 260;
                return Row(
                children: [
                  const Icon(CupertinoIcons.calendar,
                      color: goldText, size: 18),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      nilai == null
                          ? 'Belum dipilih'
                          : _tanggalId(tanggalIso(nilai)),
                      style: const TextStyle(
                          color: ink,
                          fontSize: 14,
                          fontWeight: FontWeight.w700),
                    ),
                  ),
                  if (bolehKosong && nilai != null)
                    GestureDetector(
                      onTap: () => onPilih(null),
                      child: const Icon(CupertinoIcons.xmark_circle_fill,
                          color: inkSoft, size: 18),
                    )
                  else if (!sempit)
                    const Text('Ketuk untuk ganti',
                        style: TextStyle(color: inkSoft, fontSize: 12)),
                ],
                );
              }),
            ),
          ),
        ],
      ),
    );

// ---------- Form dokumen bersama (Estimate & Purchase Order) ----------
// Item dinamis qty x rate dengan hitung live yang sama persis dengan
// form Invoice Advance. [onSimpan] menerima peta generik lalu wrapper
// (Estimate/Purchase Order) memetakannya ke field API masing-masing.

class _FormDokumenTemple extends StatefulWidget {
  final String judul;
  final String keterangan;
  final String labelPihak;
  final String placeholderPihak;
  final String labelWa;
  final String labelTanggal1;
  final String labelTanggal2;
  final bool pakaiPaid;
  final List<(String, String)> statusOpsi; // (nilai API, label)
  final String pihakAwal;
  final String waAwal;
  final String kategoriAwal;
  final DateTime tanggal1Awal;
  final DateTime? tanggal2Awal;
  final List<ManualInvoiceItem> itemsAwal;
  // Persen null + nominal >0 = mode nominal Rp.
  final double? discountAwal;
  final int discountNominalAwal;
  final double? taxAwal;
  final int taxNominalAwal;
  // PO: item bisa di-link ke Inventory (stok bertambah saat convert).
  final bool pakaiInventory;
  final List<InventoryItem>? inventoryAwal;
  final int paidAwal;
  final String statusAwal;
  final String catatanAwal;
  final String adminAwal;
  final String labelSimpan;
  final Future<bool> Function(Map<String, dynamic> generik) onSimpan;
  const _FormDokumenTemple({
    required this.judul,
    required this.keterangan,
    required this.labelPihak,
    required this.placeholderPihak,
    required this.labelWa,
    required this.labelTanggal1,
    required this.labelTanggal2,
    required this.pakaiPaid,
    required this.statusOpsi,
    required this.pihakAwal,
    required this.waAwal,
    required this.kategoriAwal,
    required this.tanggal1Awal,
    required this.tanggal2Awal,
    required this.itemsAwal,
    required this.discountAwal,
    this.discountNominalAwal = 0,
    required this.taxAwal,
    this.taxNominalAwal = 0,
    this.pakaiInventory = false,
    this.inventoryAwal,
    required this.paidAwal,
    required this.statusAwal,
    required this.catatanAwal,
    required this.adminAwal,
    required this.labelSimpan,
    required this.onSimpan,
  });
  @override
  State<_FormDokumenTemple> createState() => _FormDokumenTempleState();
}

class _FormDokumenTempleState extends State<_FormDokumenTemple> {
  final _pihak = TextEditingController();
  final _wa = TextEditingController();
  final _kategoriBebas = TextEditingController();
  final _dibayar = TextEditingController();
  final _discountPersen = TextEditingController();
  final _discountNominal = TextEditingController();
  final _taxPersen = TextEditingController();
  final _taxNominal = TextEditingController();
  bool _discountPakaiNominal = false;
  bool _taxPakaiNominal = false;
  List<InventoryItem> _inventory = [];
  int _inventoryHalaman = 1, _inventoryHalamanTerakhir = 1;
  int _inventoryTotal = 0;
  final _kunciIdem = KunciIdempotencyForm();
  bool _memuatInventory = false;
  String _errorInventory = '';
  final _catatan = TextEditingController();
  final _admin = TextEditingController();
  final _items = <_ItemFormManual>[];
  String _kategori = 'Lainnya';
  String _status = '';
  late DateTime _tanggal1;
  DateTime? _tanggal2;
  bool _menyimpan = false;

  int get _subtotal => _items.fold(0, (a, e) => a + e.amount);
  int get _paid => widget.pakaiPaid ? angkaDari(_dibayar.text) : 0;
  double? get _discount => _discountPakaiNominal ||
          _discountPersen.text.trim().isEmpty
      ? null
      : persenDari(_discountPersen.text);
  double? get _tax =>
      _taxPakaiNominal || _taxPersen.text.trim().isEmpty
          ? null
          : persenDari(_taxPersen.text);
  int? get _discountRp =>
      _discountPakaiNominal ? angkaDari(_discountNominal.text) : null;
  int? get _taxRp => _taxPakaiNominal ? angkaDari(_taxNominal.text) : null;
  ({int discountAmount, int taxAmount, int total, int sisa}) get _hitung =>
      hitungInvoiceManual(
        subtotal: _subtotal,
        discountPercent: _discount,
        discountAmount: _discountRp,
        taxPercent: _tax,
        taxAmount: _taxRp,
        paid: _paid,
      );
  String get _kategoriKirim =>
      _kategori == 'Lainnya' ? _kategoriBebas.text.trim() : _kategori;
  String? get _pesanDesimal {
    for (var i = 0; i < _items.length; i++) {
      final m = pesanDesimalTidakValid('Qty item ${i + 1}', _items[i].qty.text) ??
          pesanAngkaTidakValid('Harga item ${i + 1}', _items[i].rate.text);
      if (m != null) return m;
    }
    if (!_discountPakaiNominal) {
      final m = pesanDesimalTidakValid('Discount persen', _discountPersen.text);
      if (m != null) return m;
    } else {
      final m = pesanAngkaTidakValid('Discount nominal', _discountNominal.text);
      if (m != null) return m;
    }
    if (!_taxPakaiNominal) {
      final m = pesanDesimalTidakValid('Tax persen', _taxPersen.text);
      if (m != null) return m;
    } else {
      final m = pesanAngkaTidakValid('Tax nominal', _taxNominal.text);
      if (m != null) return m;
    }
    return pesanAngkaTidakValid('Sudah dibayar', _dibayar.text);
  }

  @override
  void initState() {
    super.initState();
    _pihak.text = widget.pihakAwal;
    _wa.text = widget.waAwal;
    if (kategoriInvoiceAdvance.contains(widget.kategoriAwal)) {
      _kategori = widget.kategoriAwal;
    } else if (widget.kategoriAwal.isNotEmpty) {
      _kategori = 'Lainnya';
      _kategoriBebas.text = widget.kategoriAwal;
    }
    _tanggal1 = widget.tanggal1Awal;
    _tanggal2 = widget.tanggal2Awal;
    _items.addAll(
      widget.itemsAwal.isEmpty
          ? [_ItemFormManual()]
          : [for (final e in widget.itemsAwal) _ItemFormManual(e)],
    );
    _discountPakaiNominal =
        widget.discountAwal == null && widget.discountNominalAwal > 0;
    _discountPersen.text = (widget.discountAwal ?? 0) > 0
        ? formatPersenManual(widget.discountAwal!)
        : '';
    _discountNominal.text = widget.discountNominalAwal > 0
        ? '${widget.discountNominalAwal}'
        : '';
    _taxPakaiNominal = widget.taxAwal == null && widget.taxNominalAwal > 0;
    _taxPersen.text = (widget.taxAwal ?? 0) > 0
        ? formatPersenManual(widget.taxAwal!)
        : '';
    _taxNominal.text =
        widget.taxNominalAwal > 0 ? '${widget.taxNominalAwal}' : '';
    if (widget.pakaiInventory) {
      if (widget.inventoryAwal != null) {
        _inventory = widget.inventoryAwal!;
      } else {
        _muatInventory();
      }
    }
    _dibayar.text = widget.paidAwal > 0 ? '${widget.paidAwal}' : '';
    _status = widget.statusOpsi.any((o) => o.$1 == widget.statusAwal)
        ? widget.statusAwal
        : widget.statusOpsi.first.$1;
    _catatan.text = widget.catatanAwal;
    _admin.text = widget.adminAwal;
  }

  @override
  void dispose() {
    for (final c in [
      _pihak, _wa, _kategoriBebas, _dibayar, _discountPersen,
      _discountNominal, _taxPersen, _taxNominal, _catatan, _admin,
    ]) {
      c.dispose();
    }
    for (final e in _items) {
      e.dispose();
    }
    super.dispose();
  }

  Future<void> _muatInventory({bool lagi = false, String q = ''}) async {
    if (lagi && _inventoryHalaman >= _inventoryHalamanTerakhir) return;
    setState(() => _memuatInventory = true);
    try {
      final tujuan = lagi ? _inventoryHalaman + 1 : 1;
      final r = await ApiClient.get(
          '/api/inventory-items?q=${Uri.encodeQueryComponent(q)}'
          '&page=$tujuan&per_page=50');
      if (!mounted) return;
      final hasil = parseDaftarInventory(r);
      setState(() {
        if (lagi) {
          final ada = _inventory.map((e) => e.id).toSet();
          _inventory = [
            ..._inventory,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
        } else {
          _inventory = hasil.daftar;
        }
        _inventoryHalaman = hasil.halaman;
        _inventoryHalamanTerakhir = hasil.halamanTerakhir;
        _inventoryTotal = hasil.totalServer;
        _memuatInventory = false;
        _errorInventory = '';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuatInventory = false;
        _errorInventory = '$e';
      });
    }
  }

  /// Pilih barang Inventory untuk item PO ini. Link dikirim sebagai
  /// inventory_item_id; saat PO di-convert stok barang bertambah qty.
  Future<void> _pilihInventory(int i) async {
    if (_memuatInventory) {
      _info(context, 'Daftar inventory masih dimuat…');
      return;
    }
    if (_errorInventory.isNotEmpty) {
      _info(context,
          'Daftar inventory gagal dimuat: $_errorInventory '
          'Item tetap bisa disimpan tanpa link inventory.');
      return;
    }
    // Picker berpaginasi server: pencarian q= ke server (bukan saring
    // 50 pertama lokal), Muat lagi mengambil halaman berikutnya.
    var cari = '';
    var daftarPicker = List<InventoryItem>.of(_inventory);
    var halamanPicker = _inventoryHalaman;
    var halamanTerakhirPicker = _inventoryHalamanTerakhir;
    var totalPicker = _inventoryTotal;
    var memuatPicker = false;
    var cariTertundaPicker = false;
    var errorPicker = '';
    Timer? tundaCariPicker;
    final cariC = TextEditingController();
    final dipilih = await showCupertinoModalPopup<InventoryItem?>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) {
          Future<void> muatPicker({bool lagi = false}) async {
            if (memuatPicker) {
              // Pencarian baru saat loading TIDAK dibuang guard:
              // dijalankan setelah muatan berjalan selesai.
              if (!lagi) cariTertundaPicker = true;
              return;
            }
            if (lagi && halamanPicker >= halamanTerakhirPicker) return;
            setSheet(() {
              memuatPicker = true;
              errorPicker = '';
            });
            try {
              final tujuan = lagi ? halamanPicker + 1 : 1;
              final r = await ApiClient.get(
                  '/api/inventory-items?q=${Uri.encodeQueryComponent(cari)}'
                  '&page=$tujuan&per_page=50');
              final hasil = parseDaftarInventory(r);
              if (!ctx.mounted) return;
              setSheet(() {
                if (lagi) {
                  final ada = daftarPicker.map((e) => e.id).toSet();
                  daftarPicker = [
                    ...daftarPicker,
                    ...hasil.daftar.where((e) => !ada.contains(e.id)),
                  ];
                } else {
                  daftarPicker = hasil.daftar;
                }
                halamanPicker = hasil.halaman;
                halamanTerakhirPicker = hasil.halamanTerakhir;
                totalPicker = hasil.totalServer;
                memuatPicker = false;
              });
            } catch (e) {
              if (!ctx.mounted) return;
              setSheet(() {
                memuatPicker = false;
                errorPicker = '$e';
              });
            }
            if (cariTertundaPicker && ctx.mounted) {
              cariTertundaPicker = false;
              await muatPicker();
            }
          }

          final tampil = daftarPicker;
          return Container(
            height: MediaQuery.of(ctx).size.height * 0.72,
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
            ),
            child: SafeArea(
              top: false,
              child: Column(
                children: [
                  const Padding(
                    padding: EdgeInsets.fromLTRB(22, 18, 22, 6),
                    child: Align(
                      alignment: Alignment.centerLeft,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text('Pilih Barang Stok',
                              style: TextStyle(
                                  fontSize: 17,
                                  fontWeight: FontWeight.w800,
                                  color: ink)),
                          Text(
                              'Saat PO di-convert, stok barang ini '
                              'bertambah sejumlah qty item.',
                              style: sub),
                        ],
                      ),
                    ),
                  ),
                  cariTemple(
                    cariC,
                    'Cari nama barang / SKU',
                    onChanged: (v) {
                      cari = v.trim();
                      tundaCariPicker?.cancel();
                      tundaCariPicker = Timer(
                          const Duration(milliseconds: 450),
                          () => muatPicker());
                    },
                    onSubmitted: () => muatPicker(),
                  ),
                  if (errorPicker.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.fromLTRB(18, 10, 18, 0),
                      child: Text('Gagal memuat inventory: $errorPicker',
                          style: sub),
                    ),
                  const SizedBox(height: 10),
                  Expanded(
                    child: ListView.builder(
                      padding: const EdgeInsets.fromLTRB(18, 0, 18, 24),
                      itemCount: tampil.length +
                          1 +
                          (halamanPicker < halamanTerakhirPicker ? 1 : 0),
                      itemBuilder: (ctx, j) {
                        if (j > tampil.length) {
                          return tombolMuatLagiTemple(
                              tampil.length,
                              totalPicker > tampil.length
                                  ? totalPicker
                                  : tampil.length,
                              () => muatPicker(lagi: true),
                              memuat: memuatPicker);
                        }
                        if (j == 0) {
                          return Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: GestureDetector(
                              onTap: () => Navigator.pop(ctx, null),
                              child: const Glass(
                                padding: EdgeInsets.all(16),
                                child: Text('Tanpa link inventory (item bebas)',
                                    style: TextStyle(
                                        color: ink,
                                        fontWeight: FontWeight.w700)),
                              ),
                            ),
                          );
                        }
                        final barang = tampil[j - 1];
                        return Padding(
                          padding: const EdgeInsets.only(bottom: 10),
                          child: GestureDetector(
                            onTap: () => Navigator.pop(ctx, barang),
                            child: Glass(
                              padding: const EdgeInsets.all(16),
                              child: Row(children: [
                                Expanded(
                                  child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.start,
                                    children: [
                                      Text(barang.name,
                                          style: const TextStyle(
                                              color: ink,
                                              fontSize: 15,
                                              fontWeight: FontWeight.w800)),
                                      Text(
                                          '${barang.sku.isEmpty ? 'Inventory' : 'SKU ${barang.sku}'}'
                                          ' • stok ${formatDesimal(barang.stock)}'
                                          '${barang.unit.isEmpty ? '' : ' ${barang.unit}'}'
                                          '${barang.purchasePrice > 0 ? ' • beli ${rp(barang.purchasePrice)}' : ''}',
                                          style: sub),
                                    ],
                                  ),
                                ),
                                const Icon(CupertinoIcons.chevron_right,
                                    color: inkSoft, size: 16),
                              ]),
                            ),
                          ),
                        );
                      },
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
    tundaCariPicker?.cancel();
    Future<void>.delayed(
        const Duration(milliseconds: 500), cariC.dispose);
    if (!mounted) return;
    setState(() {
      final e = _items[i];
      if (dipilih == null) {
        e.inventoryItemId = null;
        e.inventoryItemName = '';
      } else {
        e.inventoryItemId = dipilih.id;
        e.inventoryItemName = dipilih.name;
        if (e.deskripsi.text.trim().isEmpty) {
          e.deskripsi.text = dipilih.name;
        }
        if (angkaDari(e.rate.text) <= 0 && dipilih.purchasePrice > 0) {
          e.rate.text = '${dipilih.purchasePrice}';
        }
      }
    });
  }

  Future<void> _simpan() async {
    if (_menyimpan) return;
    if (_pihak.text.trim().isEmpty) {
      _info(context, '${widget.labelPihak} wajib diisi.');
      return;
    }
    if (_kategori == 'Lainnya' && _kategoriBebas.text.trim().isEmpty) {
      _info(
        context,
        'Isi jenis layanan bebasnya, atau pilih salah satu '
        'jenis layanan di atas.',
      );
      return;
    }
    final pesanDesimal = _pesanDesimal;
    if (pesanDesimal != null) {
      _info(context, pesanDesimal);
      return;
    }
    final items = [for (final e in _items) e.item];
    if (items.isEmpty ||
        items.any((e) => e.description.isEmpty || e.qty <= 0)) {
      _info(context,
          'Setiap item wajib ada deskripsi dan qty lebih dari 0 '
          '(boleh desimal, mis. 2,5).');
      return;
    }
    if (_subtotal <= 0) {
      _info(context, 'Total masih Rp0. Isi harga (rate) item dulu.');
      return;
    }
    if ((_discount ?? 0) < 0 ||
        (_discount ?? 0) > 100 ||
        (_tax ?? 0) < 0 ||
        (_tax ?? 0) > 100) {
      _info(context, 'Discount dan tax harus antara 0 sampai 100 persen.');
      return;
    }
    if (_hitung.discountAmount > _subtotal) {
      _info(context,
          'Discount (${rp(_hitung.discountAmount)}) tidak boleh '
          'melebihi subtotal (${rp(_subtotal)}).');
      return;
    }
    if (widget.pakaiPaid && _paid > _hitung.total) {
      _info(
        context,
        'Sudah dibayar (${rp(_paid)}) melebihi total '
        '(${rp(_hitung.total)}). Periksa lagi nominalnya.',
      );
      return;
    }
    if (_tanggal2 != null &&
        _tanggal2!.isBefore(
            DateTime(_tanggal1.year, _tanggal1.month, _tanggal1.day))) {
      _info(
          context, '${widget.labelTanggal2} tidak boleh sebelum '
          '${widget.labelTanggal1.toLowerCase()}.');
      return;
    }
    final wa = _wa.text.trim();
    if (wa.isNotEmpty && normalisasiWa(wa).length < 9) {
      _info(context, 'Nomor WhatsApp sepertinya tidak valid.');
      return;
    }
    setState(() => _menyimpan = true);
    final generik = <String, dynamic>{
      'pihak': _pihak.text.trim(),
      'whatsapp': wa.isEmpty ? null : wa,
      'category': _kategoriKirim,
      'tanggal1': tanggalIso(_tanggal1),
      'tanggal2': _tanggal2 == null ? null : tanggalIso(_tanggal2!),
      'items': [for (final e in items) e.keJson()],
      'discount_percent': _discount,
      'discount_amount': _discountRp,
      'tax_percent': _tax,
      'tax_amount': _taxRp,
      'paid': _paid,
      'status': _status,
      'notes': _catatan.text.trim().isEmpty ? null : _catatan.text.trim(),
      'issued_by': _admin.text.trim().isEmpty ? null : _admin.text.trim(),
    };
    generik['idempotency_key'] =
        _kunciIdem.untuk('dokumen-temple', generik);
    final berhasil = await widget.onSimpan(generik);
    if (mounted && !berhasil) setState(() => _menyimpan = false);
  }

  Widget _kolomItem(int i) {
    final e = _items[i];
    Widget kolomKecil(
      String label,
      TextEditingController c,
      Key kunci, {
      TextInputType? keyboard,
      String placeholder = '',
    }) =>
        Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              label,
              style: const TextStyle(
                  color: ink, fontSize: 12, fontWeight: FontWeight.w700),
            ),
            const SizedBox(height: 4),
            CupertinoTextField(
              key: kunci,
              controller: c,
              keyboardType: keyboard,
              placeholder: placeholder,
              onChanged: (_) => setState(() {}),
              style: const TextStyle(color: ink, fontSize: 14),
              placeholderStyle: const TextStyle(color: inkSoft),
              decoration: BoxDecoration(
                color: azure.withValues(alpha: 0.06),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: lineSoft),
              ),
            ),
          ],
        );
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: azure.withValues(alpha: 0.04),
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: lineSoft),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  'Item ${i + 1}',
                  style: const TextStyle(
                      color: ink, fontSize: 13, fontWeight: FontWeight.w800),
                ),
              ),
              if (_items.length > 1)
                GestureDetector(
                  key: ValueKey('temple-hapus-item-$i'),
                  onTap: () => setState(() {
                    _items.removeAt(i).dispose();
                  }),
                  child: const Row(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Icon(CupertinoIcons.trash_fill,
                          color: Color(0xFFD63A55), size: 16),
                      SizedBox(width: 4),
                      Text(
                        'Hapus item',
                        style: TextStyle(
                            color: Color(0xFFD63A55),
                            fontSize: 12,
                            fontWeight: FontWeight.w700),
                      ),
                    ],
                  ),
                ),
            ],
          ),
          const SizedBox(height: 10),
          kolomKecil(
            'Deskripsi item',
            e.deskripsi,
            ValueKey('temple-item-deskripsi-$i'),
            placeholder: 'Contoh: Sewa bus 50 seat Sukabumi–Jakarta',
          ),
          const SizedBox(height: 10),
          // Layar sempit: Qty + Rate sebaris, Amount full-width di bawah
          // supaya Rate tidak kepotong dan Amount tidak membungkus.
          LayoutBuilder(builder: (context, c) {
            final qty = kolomKecil(
              'Qty',
              e.qty,
              ValueKey('temple-item-qty-$i'),
              keyboard:
                  const TextInputType.numberWithOptions(decimal: true),
              placeholder: '2,5',
            );
            final rate = kolomKecil(
              'Harga (rate)',
              e.rate,
              ValueKey('temple-item-rate-$i'),
              keyboard: TextInputType.number,
              placeholder: 'Contoh: 2500000',
            );
            final amount = Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text(
                  'Amount',
                  style: TextStyle(
                      color: ink, fontSize: 12, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 4),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(
                      horizontal: 10, vertical: 11),
                  decoration: BoxDecoration(
                    color: gold.withValues(alpha: 0.18),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: gold),
                  ),
                  child: FittedBox(
                    fit: BoxFit.scaleDown,
                    alignment: Alignment.centerLeft,
                    child: Text(
                      rp(e.amount),
                      maxLines: 1,
                      style: const TextStyle(
                          color: ink,
                          fontSize: 13.5,
                          fontWeight: FontWeight.w800),
                    ),
                  ),
                ),
              ],
            );
            if (c.maxWidth < 330) {
              return Column(children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(flex: 2, child: qty),
                    const SizedBox(width: 10),
                    Expanded(flex: 5, child: rate),
                  ],
                ),
                const SizedBox(height: 10),
                amount,
              ]);
            }
            return Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(flex: 2, child: qty),
                const SizedBox(width: 10),
                Expanded(flex: 4, child: rate),
                const SizedBox(width: 10),
                Expanded(flex: 4, child: amount),
              ],
            );
          }),
          if (widget.pakaiInventory) ...[
            const SizedBox(height: 10),
            Row(children: [
              Expanded(
                child: Text(
                  e.inventoryItemId == null
                      ? 'Belum terhubung ke Inventory (stok tidak '
                          'bertambah saat convert).'
                      : 'Inventory: ${e.inventoryItemName.isEmpty ? '#${e.inventoryItemId}' : e.inventoryItemName} '
                          '(stok bertambah saat convert).',
                  style: sub,
                ),
              ),
              const SizedBox(width: 8),
              CupertinoButton(
                key: ValueKey('temple-item-inventory-$i'),
                padding:
                    const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                color: azure.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(12),
                onPressed: () => _pilihInventory(i),
                child: Text(
                  e.inventoryItemId == null
                      ? 'Pilih Inventory'
                      : 'Ganti',
                  style: const TextStyle(
                      color: ink,
                      fontSize: 12.5,
                      fontWeight: FontWeight.w800),
                ),
              ),
            ]),
            if (_errorInventory.isNotEmpty)
              Padding(
                padding: const EdgeInsets.only(top: 6),
                child: Text(
                    'Daftar inventory gagal dimuat: $_errorInventory',
                    style: const TextStyle(color: goldText, fontSize: 12)),
              ),
          ],
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final hitung = _hitung;
    return halamanTurunan(
      context,
      widget.judul,
      widget.keterangan,
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  widget.labelPihak,
                  _pihak,
                  kunci: const ValueKey('temple-pihak'),
                  placeholder: widget.placeholderPihak,
                  onChanged: (_) => setState(() {}),
                ),
                kolomForm(
                  widget.labelWa,
                  _wa,
                  kunci: const ValueKey('temple-wa'),
                  placeholder: 'Contoh: 0859-3000-5544',
                  keyboard: TextInputType.phone,
                ),
                const Text(
                  'Jenis layanan',
                  style: TextStyle(
                      color: ink, fontSize: 12.5, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 7),
                pilihanChip(
                  [for (final k in kategoriInvoiceAdvance) (k, k == _kategori)],
                  (i) => setState(() => _kategori = kategoriInvoiceAdvance[i]),
                  bungkus: true,
                ),
                const SizedBox(height: 13),
                if (_kategori == 'Lainnya')
                  kolomForm(
                    'Jenis layanan bebas',
                    _kategoriBebas,
                    kunci: const ValueKey('temple-kategori-bebas'),
                    placeholder: 'Contoh: Catering / Dekorasi / Jasa EO',
                  ),
                barisDuaKolom(
                  kolomTanggalTemple(
                    context,
                    label: widget.labelTanggal1,
                    nilai: _tanggal1,
                    onPilih: (d) => setState(() => _tanggal1 = d!),
                  ),
                  kolomTanggalTemple(
                    context,
                    label: widget.labelTanggal2,
                    nilai: _tanggal2,
                    onPilih: (d) => setState(() => _tanggal2 = d),
                    bolehKosong: true,
                  ),
                ),
                const Text(
                  'Status',
                  style: TextStyle(
                      color: ink, fontSize: 12.5, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 7),
                pilihanChip(
                  [for (final o in widget.statusOpsi) (o.$2, o.$1 == _status)],
                  (i) => setState(() => _status = widget.statusOpsi[i].$1),
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          const Padding(
            padding: EdgeInsets.only(left: 4, bottom: 10),
            child: Text('Item', style: cardTitle),
          ),
          for (var i = 0; i < _items.length; i++) _kolomItem(i),
          tombolUtama(
            'Tambah Item',
            () => setState(() => _items.add(_ItemFormManual())),
            warna: azure.withValues(alpha: 0.12),
            teks: ink,
          ),
          const SizedBox(height: 16),
          bannerPeringatanForm(_pesanDesimal),
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                barisTotalTemple('Subtotal', rp(_subtotal)),
                const SizedBox(height: 6),
                barisDuaKolom(
                  kolomDiskonPajak(
                        label: 'Discount',
                        pakaiNominal: _discountPakaiNominal,
                        persen: _discountPersen,
                        nominal: _discountNominal,
                        kunciPersen: const ValueKey('temple-discount'),
                        kunciNominal:
                            const ValueKey('temple-discount-nominal'),
                        kunciModePersen:
                            const ValueKey('temple-discount-mode-persen'),
                        kunciModeNominal:
                            const ValueKey('temple-discount-mode-nominal'),
                        onMode: (v) =>
                            setState(() => _discountPakaiNominal = v),
                        onBerubah: () => setState(() {}),
                      ),
                  kolomDiskonPajak(
                        label: 'Tax / Pajak',
                        pakaiNominal: _taxPakaiNominal,
                        persen: _taxPersen,
                        nominal: _taxNominal,
                        kunciPersen: const ValueKey('temple-tax'),
                        kunciNominal: const ValueKey('temple-tax-nominal'),
                        kunciModePersen:
                            const ValueKey('temple-tax-mode-persen'),
                        kunciModeNominal:
                            const ValueKey('temple-tax-mode-nominal'),
                        onMode: (v) =>
                            setState(() => _taxPakaiNominal = v),
                        onBerubah: () => setState(() {}),
                      ),
                ),
                if (hitung.discountAmount > 0)
                  barisTotalTemple(
                    '${labelDiskonPajak('Discount', _discount)}'
                    '${_discountPakaiNominal ? ' (nominal)' : ' dari subtotal'}',
                    '-${rp(hitung.discountAmount)}',
                  ),
                if (hitung.taxAmount > 0)
                  barisTotalTemple(
                    '${labelDiskonPajak('Tax', _tax)}'
                    '${_taxPakaiNominal ? ' (nominal)' : ' setelah discount'}',
                    rp(hitung.taxAmount),
                  ),
                barisTotalTemple('Total', rp(hitung.total), tebal: true),
                if (widget.pakaiPaid) ...[
                  const SizedBox(height: 6),
                  kolomForm(
                    'Sudah dibayar (Rp)',
                    _dibayar,
                    kunci: const ValueKey('temple-dibayar'),
                    placeholder: 'Contoh: 500000',
                    keyboard: TextInputType.number,
                    onChanged: (_) => setState(() {}),
                  ),
                  barisTotalTemple(
                    'Sisa (Total − Dibayar)',
                    rp(hitung.sisa < 0 ? 0 : hitung.sisa),
                    tebal: true,
                    warna: hitung.sisa > 0 ? goldText : artTeal,
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 16),
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  'Catatan (opsional)',
                  _catatan,
                  kunci: const ValueKey('temple-catatan'),
                  placeholder: 'Catatan untuk dokumen ini',
                  lines: 2,
                ),
                kolomForm(
                  'Dibuat oleh / admin (opsional)',
                  _admin,
                  kunci: const ValueKey('temple-admin'),
                  placeholder: 'Nama admin pembuat',
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          tombolUtama(
            _menyimpan ? 'Menyimpan…' : widget.labelSimpan,
            _menyimpan ? null : _simpan,
            warna: gold,
            teks: navy,
          ),
        ],
      ),
    );
  }
}

/// Form Buat/Edit Estimate. Simpan -> POST/PUT /api/estimates.
class EstimateFormPage extends StatelessWidget {
  final Estimate? estimate;
  const EstimateFormPage({super.key, this.estimate});
  bool get _edit => estimate != null && estimate!.id > 0;
  @override
  Widget build(BuildContext context) {
    final est = estimate;
    final kini = DateTime.now();
    return _FormDokumenTemple(
      judul: _edit ? 'Edit Estimate' : 'Buat Estimate',
      keterangan:
          'Penawaran harga untuk klien. Estimate yang disetujui bisa '
          'diubah jadi Invoice Lanjutan lewat tombol Convert.',
      labelPihak: 'Nama klien',
      placeholderPihak: 'Contoh: PT Maju Bersama / Bapak Andi',
      labelWa: 'WhatsApp klien (opsional)',
      labelTanggal1: 'Tanggal estimate',
      labelTanggal2: 'Berlaku sampai',
      pakaiPaid: false,
      statusOpsi: const [('open', 'Open'), ('closed', 'Closed')],
      pihakAwal: est?.clientName ?? '',
      waAwal: est?.clientWhatsapp ?? '',
      kategoriAwal: est?.category ?? '',
      tanggal1Awal: DateTime.tryParse(est?.estimateDate ?? '') ?? kini,
      tanggal2Awal: est == null
          ? kini.add(const Duration(days: 14))
          : DateTime.tryParse(est.expiryDate),
      itemsAwal: est?.items ?? const [],
      discountAwal: est?.discountPercent,
      discountNominalAwal: est?.discountAmount ?? 0,
      taxAwal: est?.taxPercent,
      taxNominalAwal: est?.taxAmount ?? 0,
      paidAwal: 0,
      statusAwal: est?.status ?? 'open',
      catatanAwal: est?.notes ?? '',
      adminAwal: est?.issuedBy ?? '',
      labelSimpan: _edit ? 'Simpan Estimate' : 'Buat Estimate',
      onSimpan: (g) async {
        final body = <String, dynamic>{
          'client_name': g['pihak'],
          'client_whatsapp': g['whatsapp'],
          'category': g['category'],
          'estimate_date': g['tanggal1'],
          'expiry_date': g['tanggal2'],
          'items': g['items'],
          'discount_percent': g['discount_percent'],
          'discount_amount': g['discount_amount'],
          'tax_percent': g['tax_percent'],
          'tax_amount': g['tax_amount'],
          'idempotency_key': g['idempotency_key'],
          'status': g['status'],
          'notes': g['notes'],
          'issued_by': g['issued_by'],
        };
        final hasil = await jagaSekali<bool>(
          'estimate-simpan-${est?.id ?? 0}',
          () async {
            try {
              if (_edit) {
                await ApiClient.put('/api/estimates/${est!.id}', body,
                    idempotencyKey: '${g['idempotency_key']}');
              } else {
                await ApiClient.post('/api/estimates', body,
                    idempotencyKey: '${g['idempotency_key']}');
              }
              return true;
            } catch (e) {
              if (context.mounted) {
                _info(
                  context,
                  _edit
                      ? 'Gagal menyimpan estimate: $e'
                      : 'Gagal membuat estimate: $e',
                );
              }
              return false;
            }
          },
        );
        if (hasil == true && context.mounted) Navigator.pop(context, true);
        return hasil == true;
      },
    );
  }
}

/// Form Buat/Edit Purchase Order. Simpan -> POST/PUT /api/purchase-orders.
class PurchaseOrderFormPage extends StatelessWidget {
  final PurchaseOrder? purchaseOrder;
  final List<InventoryItem>? inventoryAwal;
  const PurchaseOrderFormPage(
      {super.key, this.purchaseOrder, this.inventoryAwal});
  bool get _edit => purchaseOrder != null && purchaseOrder!.id > 0;
  @override
  Widget build(BuildContext context) {
    final po = purchaseOrder;
    final kini = DateTime.now();
    return _FormDokumenTemple(
      judul: _edit ? 'Edit Purchase Order' : 'Buat Purchase Order',
      keterangan:
          'Pesanan pembelian ke vendor (bus, hotel, catering, dll). '
          'Item bisa di-link ke Inventory; saat PO di-convert stok '
          'barang ter-link bertambah sejumlah qty.',
      labelPihak: 'Nama vendor',
      placeholderPihak: 'Contoh: PO Bus Contoh / Hotel Contoh',
      labelWa: 'WhatsApp vendor (opsional)',
      labelTanggal1: 'Tanggal order',
      labelTanggal2: 'Perkiraan diterima',
      pakaiPaid: true,
      statusOpsi: const [
        ('draft', 'Draft'),
        ('sent', 'Sent'),
        ('received', 'Received'),
      ],
      pihakAwal: po?.vendorName ?? '',
      waAwal: po?.vendorWhatsapp ?? '',
      kategoriAwal: po?.category ?? '',
      tanggal1Awal: DateTime.tryParse(po?.orderDate ?? '') ?? kini,
      tanggal2Awal: po == null
          ? kini.add(const Duration(days: 7))
          : DateTime.tryParse(po.expectedDate),
      itemsAwal: po?.items ?? const [],
      discountAwal: po?.discountPercent,
      discountNominalAwal: po?.discountAmount ?? 0,
      taxAwal: po?.taxPercent,
      taxNominalAwal: po?.taxAmount ?? 0,
      pakaiInventory: true,
      inventoryAwal: inventoryAwal,
      paidAwal: po?.paid ?? 0,
      statusAwal: po?.status ?? 'draft',
      catatanAwal: po?.notes ?? '',
      adminAwal: po?.issuedBy ?? '',
      labelSimpan: _edit ? 'Simpan Purchase Order' : 'Buat Purchase Order',
      onSimpan: (g) async {
        final body = <String, dynamic>{
          'vendor_name': g['pihak'],
          'vendor_whatsapp': g['whatsapp'],
          'category': g['category'],
          'order_date': g['tanggal1'],
          'expected_date': g['tanggal2'],
          'items': g['items'],
          'discount_percent': g['discount_percent'],
          'discount_amount': g['discount_amount'],
          'tax_percent': g['tax_percent'],
          'tax_amount': g['tax_amount'],
          'idempotency_key': g['idempotency_key'],
          'paid': g['paid'],
          // Edit PO: paid saat form dibuka, agar pembayaran yang masuk
          // setelah form dibuka tidak tertimpa form lama (audit 50;
          // server lama mengabaikan field ini).
          if (_edit) 'expected_paid': po!.paid,
          'status': g['status'],
          'notes': g['notes'],
          'issued_by': g['issued_by'],
        };
        final hasil = await jagaSekali<bool>(
          'purchase-order-simpan-${po?.id ?? 0}',
          () async {
            try {
              if (_edit) {
                await ApiClient.put('/api/purchase-orders/${po!.id}', body,
                    idempotencyKey: '${g['idempotency_key']}');
              } else {
                await ApiClient.post('/api/purchase-orders', body,
                    idempotencyKey: '${g['idempotency_key']}');
              }
              return true;
            } catch (e) {
              if (context.mounted) {
                _info(
                  context,
                  _edit
                      ? 'Gagal menyimpan purchase order: $e'
                      : 'Gagal membuat purchase order: $e',
                );
              }
              return false;
            }
          },
        );
        if (hasil == true && context.mounted) Navigator.pop(context, true);
        return hasil == true;
      },
    );
  }
}

// ---------- Estimates ----------

/// Daftar estimate + cari + filter status + ringkasan.
/// [dataAwal]/[ringkasanAwal] hanya untuk widget test (tanpa network).
/// [tertanam] true bila tampil sebagai tab di hub InvoiceTemple.
class EstimatesPage extends StatefulWidget {
  final List<Estimate>? dataAwal;
  final Map<String, dynamic>? ringkasanAwal;
  final bool tertanam;
  const EstimatesPage(
      {super.key, this.dataAwal, this.ringkasanAwal, this.tertanam = false});
  @override
  State<EstimatesPage> createState() => _EstimatesPageState();
}

class _EstimatesPageState extends State<EstimatesPage> {
  List<Estimate> _daftar = [];
  Map<String, dynamic> _ringkasan = {};
  bool _memuat = true;
  String _error = '';
  String _status = ''; // '' | open | closed
  final _kunciConvert = <int, String>{};
  final _cari = TextEditingController();
  Timer? _tundaCari;
  // Race pencarian/filter: hanya respons permintaan TERAKHIR yang
  // boleh menulis daftar; respons lama yang datang belakangan dibuang.
  int _urutanMuat = 0;
  // Pagination render: bangun 30 kartu dulu (RAM 4GB).
  static const _perTampil = 30;
  int _tampilSebatas = _perTampil;
  // Pagination server (page/per_page): daftar tidak mentok 50 pertama.
  int _halaman = 1, _halamanTerakhir = 1, _totalServer = 0;
  bool _memuatLagi = false;
  bool get _modeAwal => widget.dataAwal != null;

  @override
  void initState() {
    super.initState();
    if (_modeAwal) {
      _daftar = widget.dataAwal!;
      _ringkasan = widget.ringkasanAwal ?? {};
      _memuat = false;
    } else {
      _muat();
    }
  }

  @override
  void dispose() {
    _tundaCari?.cancel();
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool lagi = false}) async {
    if (lagi && (_memuatLagi || _modeAwal || _halaman >= _halamanTerakhir)) {
      return;
    }
    _tundaCari?.cancel();
    final urutan = ++_urutanMuat;
    if (!lagi) _tampilSebatas = _perTampil;
    final halamanTujuan = lagi ? _halaman + 1 : 1;
    if (_modeAwal) {
      if (mounted) setState(() {});
      return;
    }
    if (mounted) {
      setState(() {
        if (lagi) {
          _memuatLagi = true;
        } else {
          _memuat = true;
        }
        _error = '';
      });
    }
    try {
      final q = Uri.encodeQueryComponent(_cari.text.trim());
      final r = await ApiClient.get('/api/estimates?q=$q&status=$_status&page=$halamanTujuan&per_page=50');
      final hasil = parseDaftarEstimate(r);
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => e.id).toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
          _tampilSebatas += _perTampil;
        } else {
          _daftar = hasil.daftar;
        }
        _ringkasan = hasil.ringkasan;
        _halaman = hasil.halaman;
        _halamanTerakhir = hasil.halamanTerakhir;
        _totalServer = hasil.totalServer;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  List<Estimate> get _tampil {
    if (!_modeAwal) return _daftar;
    final q = _cari.text.trim().toLowerCase();
    return _daftar
        .where(
          (e) =>
              (_status.isEmpty || e.status == _status) &&
              (q.isEmpty ||
                  e.clientName.toLowerCase().contains(q) ||
                  e.estimateNo.toLowerCase().contains(q) ||
                  e.category.toLowerCase().contains(q)),
        )
        .toList();
  }

  String get _teksRingkasan {
    final total = angkaRingkasanTemple(
        _ringkasan, ['total_count'], () => _daftar.length);
    final open = angkaRingkasanTemple(_ringkasan, ['open_count'],
        () => _daftar.where((e) => e.status == 'open').length);
    final closed = angkaRingkasanTemple(_ringkasan, ['closed_count'],
        () => _daftar.where((e) => e.status == 'closed').length);
    final openAmount = angkaRingkasanTemple(
        _ringkasan,
        ['open_amount'],
        () => _daftar
            .where((e) => e.status == 'open')
            .fold(0, (a, e) => a + e.total));
    final totalAmount = angkaRingkasanTemple(_ringkasan, ['total_amount'],
        () => _daftar.fold(0, (a, e) => a + e.total));
    return 'Total $total estimate • Open $open • Closed $closed\n'
        'Nilai open ${rp(openAmount)} • Total nilai ${rp(totalAmount)}';
  }

  Future<void> _bukaForm([Estimate? est]) async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(builder: (_) => EstimateFormPage(estimate: est)),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Estimate tersimpan di server.');
    }
  }

  Future<void> _hapus(Estimate est) async {
    final terhapus = await hapusTemple(
      context,
      judul: 'Hapus estimate ini?',
      isi: 'Estimate ${est.estimateNo.isEmpty ? '' : '${est.estimateNo} '}'
          'untuk ${est.clientName} (${rp(est.total)}) akan '
          'dipindah ke Sampah (soft-delete) dan bisa dipulihkan dari '
          'menu Lainnya → Sampah. Hapus permanen hanya dari Sampah.',
      labelYa: 'Hapus Estimate',
      kunci: 'estimate-hapus-${est.id}',
      path: '/api/estimates/${est.id}',
      labelGagal: 'Gagal menghapus estimate',
    );
    if (terhapus && mounted) {
      await _muat();
      if (mounted) _info(context, 'Estimate ${est.clientName} dipindah ke Sampah.');
    }
  }

  /// Convert estimate -> Invoice Advance (POST .../convert).
  Future<void> _convert(Estimate est) async {
    final yakin = await konfirmasi(
      context,
      'Ubah jadi Invoice?',
      'Estimate ${est.estimateNo.isEmpty ? '' : '${est.estimateNo} '}'
          'untuk ${est.clientName} (${rp(est.total)}) akan diubah '
          'menjadi Invoice Lanjutan baru. Estimate tetap tersimpan '
          'sebagai riwayat penawaran.',
      labelYa: 'Ya, Buat Invoice',
      merusak: false,
    );
    if (!yakin || !mounted) return;
    final kunciIdem = _kunciConvert.putIfAbsent(
        est.id, () => buatIdempotencyKey('estimate-convert-${est.id}'));
    final hasil = await jagaSekali<String?>(
      'estimate-convert-${est.id}',
      () async {
        try {
          final r = await ApiClient.post(
              '/api/estimates/${est.id}/convert',
              {'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem);
          final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
          final inv = ManualInvoice.dariJson(data);
          return inv.invoiceNo;
        } catch (e) {
          if (mounted) _info(context, 'Gagal mengubah estimate: $e');
          return null;
        }
      },
    );
    if (hasil != null && mounted) {
      _kunciConvert.remove(est.id);
      await _muat();
      if (mounted) {
        _info(
          context,
          hasil.isEmpty
              ? 'Estimate berhasil diubah jadi Invoice Lanjutan. '
                  'Lihat di tab Invoice.'
              : 'Estimate berhasil diubah jadi Invoice Lanjutan $hasil. '
                  'Lihat di tab Invoice.',
        );
      }
    }
  }

  void _detail(Estimate est) {
    lembarTemple(
      context,
      judul: est.clientName,
      subjudul: '${est.category.isEmpty ? 'Estimate' : est.category}'
          '${est.estimateNo.isEmpty ? '' : ' • ${est.estimateNo}'}'
          ' • ${est.statusLabel}'
          '${est.sudahJadiInvoice ? ' • Sudah jadi invoice' : ''}',
      isi: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (est.estimateDate.isNotEmpty)
            Text('Tanggal estimate: ${_tanggalId(est.estimateDate)}',
                style: sub),
          if (est.expiryDate.isNotEmpty)
            Text('Berlaku sampai: ${_tanggalId(est.expiryDate)}', style: sub),
          if (est.clientWhatsapp.isNotEmpty)
            Text('WhatsApp: ${est.clientWhatsapp}', style: sub),
          const SizedBox(height: 14),
          const Text('Item', style: cardTitle),
          const SizedBox(height: 8),
          daftarItemTemple(est.items),
          const SizedBox(height: 10),
          totalDokumenTemple(
            subtotal: est.subtotal,
            discountPercent: est.discountPercent,
            discountAmount: est.discountAmount,
            taxPercent: est.taxPercent,
            taxAmount: est.taxAmount,
            total: est.total,
          ),
          if (est.notes.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Catatan: ${est.notes}', style: sub),
          ],
          if (est.issuedBy.isNotEmpty)
            Text('Dibuat oleh: ${est.issuedBy}', style: sub),
        ],
      ),
      aksi: [
        Builder(
          builder: (ctx) => Row(
            children: [
              tombolLembarTemple(
                ctx,
                'Kirim via WA',
                () => kirimWaTemple(
                  context,
                  link: est.estimateLink,
                  nomor: est.clientWhatsapp,
                  teks: est.estimateText,
                  namaDokumen: 'estimate',
                ),
                warna: const Color(0xFF25D366),
                warnaTeks: const Color(0xFF04351B),
              ),
              const SizedBox(width: 8),
              tombolLembarTemple(ctx, 'Edit Estimate', () => _bukaForm(est),
                  warna: gold, warnaTeks: navy),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(
            children: [
              if (!est.sudahJadiInvoice) ...[
                tombolLembarTemple(
                    ctx, 'Convert ke Invoice', () => _convert(est)),
                const SizedBox(width: 8),
              ],
              tombolLembarTemple(ctx, 'Hapus Estimate', () => _hapus(est),
                  warna: const Color(0xFFD63A55).withValues(alpha: 0.12),
                  warnaTeks: const Color(0xFFD63A55)),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(children: [
            tombolLembarTemple(
                ctx, 'Cetak / PDF Estimate', () => bagikanEstimatePdf(est),
                tutupDulu: false),
          ]),
        ),
      ],
    );
  }

  Widget _kartu(Estimate est) {
    final warna = est.status == 'closed' ? artTeal : goldText;
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      GestureDetector(
                        onTap: () => _detail(est),
                        child: Text(
                          est.clientName,
                          style: const TextStyle(
                              fontSize: 19,
                              fontWeight: FontWeight.w800,
                              color: ink),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${est.estimateNo.isEmpty ? 'Estimate' : 'Estimate No. ${est.estimateNo}'}'
                        '${est.estimateDate.isEmpty ? '' : ' • ${_tanggalId(est.estimateDate)}'}'
                        '${est.expiryDate.isEmpty ? '' : ' • Berlaku s.d. ${_tanggalId(est.expiryDate)}'}',
                        style: sub,
                      ),
                      if (est.category.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        badgeKategoriTemple(est.category),
                      ],
                      if (est.sudahJadiInvoice) ...[
                        const SizedBox(height: 6),
                        badgeTemple('Sudah jadi invoice', azureDeep),
                      ],
                    ],
                  ),
                ),
                badgeTemple(est.statusLabel, warna),
              ],
            ),
            const SizedBox(height: 10),
            const Text('Total penawaran', style: sub),
            Text(
              rp(est.total),
              style: const TextStyle(
                  fontSize: 22, fontWeight: FontWeight.w800, color: ink),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                aksiTemple(
                    CupertinoIcons.eye_fill, 'Detail', () => _detail(est)),
                const SizedBox(width: 8),
                aksiTemple(
                  CupertinoIcons.doc_text_fill,
                  'Kirim WA',
                  () => kirimWaTemple(
                    context,
                    link: est.estimateLink,
                    nomor: est.clientWhatsapp,
                    teks: est.estimateText,
                    namaDokumen: 'estimate',
                  ),
                ),
                const SizedBox(width: 8),
                aksiTemple(
                    CupertinoIcons.pencil, 'Edit', () => _bukaForm(est)),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                if (!est.sudahJadiInvoice) ...[
                  aksiTemple(CupertinoIcons.arrow_right_circle_fill,
                      'Convert ke Invoice', () => _convert(est)),
                  const SizedBox(width: 8),
                ],
                aksiTemple(CupertinoIcons.printer_fill, 'Cetak / PDF',
                    () => bagikanEstimatePdf(est)),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.trash_fill, 'Hapus',
                    () => _hapus(est),
                    warna: const Color(0xFFD63A55)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tampil = _tampil;
    final isi = RefreshIndicator(
      color: azure,
      onRefresh: _muat,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        scrollCacheExtent: const ScrollCacheExtent.pixels(320),
        padding: const EdgeInsets.only(bottom: 40),
        itemCount: 1 +
            (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas) +
            ((tampil.length > _tampilSebatas ||
                    (!_modeAwal && _halaman < _halamanTerakhir))
                ? 1
                : 0),
        itemBuilder: (context, i) {
          if (i > (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas)) {
            return tombolMuatLagiTemple(
                tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas,
                _totalServer > tampil.length ? _totalServer : tampil.length,
                () {
                  if (tampil.length > _tampilSebatas) {
                    setState(() => _tampilSebatas += _perTampil);
                  } else {
                    _muat(lagi: true); // halaman server berikutnya
                  }
                },
                memuat: _memuatLagi);
          }
          if (i > 0) return _kartu(tampil[i - 1]);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              tombolBuatTemple('Buat Estimate', () => _bukaForm()),
              if (_memuat)
                const Padding(
                  padding: EdgeInsets.all(28),
                  child: Center(
                      child: CupertinoActivityIndicator(color: azureDeep)),
                )
              else ...[
                if (_error.isNotEmpty)
                  pesanTemple('Gagal memuat estimate: $_error\n'
                      'Tarik layar untuk mencoba lagi.'),
                ringkasanTemple(_teksRingkasan),
                cariTemple(
                  _cari,
                  'Cari nama klien / nomor / jenis layanan',
                  onChanged: (_) {
                    if (_modeAwal) {
                      setState(() {});
                    } else {
                      _tundaCari?.cancel();
                      _tundaCari =
                          Timer(const Duration(milliseconds: 450), _muat);
                    }
                  },
                  onSubmitted: _muat,
                ),
                const SizedBox(height: 12),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  child: Row(
                    children: [
                      chipTemple('Semua', _status.isEmpty, () {
                        setState(() => _status = '');
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Open', _status == 'open', () {
                        setState(() => _status = 'open');
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Closed', _status == 'closed', () {
                        setState(() => _status = 'closed');
                        if (!_modeAwal) _muat();
                      }),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                if (tampil.isEmpty)
                  pesanTemple(
                    _daftar.isEmpty && _error.isEmpty
                        ? 'Belum ada estimate. Ketuk Buat Estimate untuk '
                            'membuat penawaran harga pertama.'
                        : 'Tidak ada estimate yang cocok dengan '
                            'pencarian/filter ini.',
                  ),
              ],
            ],
          );
        },
      ),
    );
    if (widget.tertanam) return isi;
    return halamanTurunan(
      context,
      'Estimates',
      'Penawaran harga untuk klien, bisa diubah jadi Invoice Lanjutan.',
      isi,
    );
  }
}

// ---------- Purchase Orders ----------

/// Daftar purchase order + cari + filter status + ringkasan.
/// [dataAwal]/[ringkasanAwal] hanya untuk widget test (tanpa network).
class PurchaseOrdersPage extends StatefulWidget {
  final List<PurchaseOrder>? dataAwal;
  final Map<String, dynamic>? ringkasanAwal;
  final bool tertanam;
  const PurchaseOrdersPage(
      {super.key, this.dataAwal, this.ringkasanAwal, this.tertanam = false});
  @override
  State<PurchaseOrdersPage> createState() => _PurchaseOrdersPageState();
}

class _PurchaseOrdersPageState extends State<PurchaseOrdersPage> {
  List<PurchaseOrder> _daftar = [];
  Map<String, dynamic> _ringkasan = {};
  bool _memuat = true;
  String _error = '';
  String _status = ''; // '' | draft | sent | received
  final _kunciConvert = <int, String>{};
  final _cari = TextEditingController();
  Timer? _tundaCari;
  // Race pencarian/filter: hanya respons permintaan TERAKHIR yang
  // boleh menulis daftar; respons lama yang datang belakangan dibuang.
  int _urutanMuat = 0;
  // Pagination render: bangun 30 kartu dulu (RAM 4GB).
  static const _perTampil = 30;
  int _tampilSebatas = _perTampil;
  // Pagination server (page/per_page): daftar tidak mentok 50 pertama.
  int _halaman = 1, _halamanTerakhir = 1, _totalServer = 0;
  bool _memuatLagi = false;
  bool get _modeAwal => widget.dataAwal != null;

  @override
  void initState() {
    super.initState();
    if (_modeAwal) {
      _daftar = widget.dataAwal!;
      _ringkasan = widget.ringkasanAwal ?? {};
      _memuat = false;
    } else {
      _muat();
    }
  }

  @override
  void dispose() {
    _tundaCari?.cancel();
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool lagi = false}) async {
    if (lagi && (_memuatLagi || _modeAwal || _halaman >= _halamanTerakhir)) {
      return;
    }
    _tundaCari?.cancel();
    final urutan = ++_urutanMuat;
    if (!lagi) _tampilSebatas = _perTampil;
    final halamanTujuan = lagi ? _halaman + 1 : 1;
    if (_modeAwal) {
      if (mounted) setState(() {});
      return;
    }
    if (mounted) {
      setState(() {
        if (lagi) {
          _memuatLagi = true;
        } else {
          _memuat = true;
        }
        _error = '';
      });
    }
    try {
      final q = Uri.encodeQueryComponent(_cari.text.trim());
      final r =
          await ApiClient.get('/api/purchase-orders?q=$q&status=$_status&page=$halamanTujuan&per_page=50');
      final hasil = parseDaftarPurchaseOrder(r);
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => e.id).toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
          _tampilSebatas += _perTampil;
        } else {
          _daftar = hasil.daftar;
        }
        _ringkasan = hasil.ringkasan;
        _halaman = hasil.halaman;
        _halamanTerakhir = hasil.halamanTerakhir;
        _totalServer = hasil.totalServer;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  List<PurchaseOrder> get _tampil {
    if (!_modeAwal) return _daftar;
    final q = _cari.text.trim().toLowerCase();
    return _daftar
        .where(
          (e) =>
              (_status.isEmpty || e.status == _status) &&
              (q.isEmpty ||
                  e.vendorName.toLowerCase().contains(q) ||
                  e.poNo.toLowerCase().contains(q) ||
                  e.category.toLowerCase().contains(q)),
        )
        .toList();
  }

  String get _teksRingkasan {
    final total = angkaRingkasanTemple(
        _ringkasan, ['total_count'], () => _daftar.length);
    final open = angkaRingkasanTemple(_ringkasan, ['open_count'],
        () => _daftar.where((e) => e.status != 'received').length);
    final received = angkaRingkasanTemple(_ringkasan, ['received_count'],
        () => _daftar.where((e) => e.status == 'received').length);
    final totalAmount = angkaRingkasanTemple(_ringkasan, ['total_amount'],
        () => _daftar.fold(0, (a, e) => a + e.total));
    final outstanding = angkaRingkasanTemple(_ringkasan, ['outstanding'],
        () => _daftar.fold(0, (a, e) => a + e.sisa));
    return 'Total $total purchase order • Belum diterima $open • '
        'Received $received\n'
        'Total nilai ${rp(totalAmount)} • Sisa belum dibayar '
        '${rp(outstanding)}';
  }

  Future<void> _bukaForm([PurchaseOrder? po]) async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(
          builder: (_) => PurchaseOrderFormPage(purchaseOrder: po)),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Purchase order tersimpan di server.');
    }
  }

  Future<void> _hapus(PurchaseOrder po) async {
    final terhapus = await hapusTemple(
      context,
      judul: 'Hapus purchase order ini?',
      isi: 'Purchase order ${po.poNo.isEmpty ? '' : '${po.poNo} '}'
          'ke ${po.vendorName} (${rp(po.total)}) akan '
          'dipindah ke Sampah (soft-delete) dan bisa dipulihkan dari '
          'menu Lainnya → Sampah. Hapus permanen hanya dari Sampah.',
      labelYa: 'Hapus Purchase Order',
      kunci: 'purchase-order-hapus-${po.id}',
      path: '/api/purchase-orders/${po.id}',
      labelGagal: 'Gagal menghapus purchase order',
    );
    if (terhapus && mounted) {
      await _muat();
      if (mounted) {
        _info(context, 'Purchase order ${po.vendorName} dipindah ke Sampah.');
      }
    }
  }

  /// Convert PO -> catatan pembelian (POST .../convert).
  Future<void> _convert(PurchaseOrder po) async {
    final yakin = await konfirmasi(
      context,
      'Ubah jadi Catatan Pembelian?',
      'Purchase order ${po.poNo.isEmpty ? '' : '${po.poNo} '}'
          'ke ${po.vendorName} (${rp(po.total)}) akan diubah '
          'menjadi catatan pembelian. Stok barang Inventory yang '
          'ter-link ke item PO bertambah sejumlah qty. PO tetap '
          'tersimpan sebagai riwayat pesanan.',
      labelYa: 'Ya, Buat Catatan Pembelian',
      merusak: false,
    );
    if (!yakin || !mounted) return;
    final kunciIdem = _kunciConvert.putIfAbsent(po.id,
        () => buatIdempotencyKey('purchase-order-convert-${po.id}'));
    final hasil = await jagaSekali<String?>(
      'purchase-order-convert-${po.id}',
      () async {
        try {
          final r = await ApiClient.post(
              '/api/purchase-orders/${po.id}/convert',
              {'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem);
          final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
          final nomor = _teks(data['purchase_no'] ?? data['no'] ?? '');
          return nomor;
        } catch (e) {
          if (mounted) {
            _info(context, 'Gagal mengubah purchase order: $e');
          }
          return null;
        }
      },
    );
    if (hasil != null && mounted) {
      _kunciConvert.remove(po.id);
      await _muat();
      if (mounted) {
        _info(
          context,
          hasil.isEmpty
              ? 'Purchase order berhasil diubah jadi catatan pembelian.'
              : 'Purchase order berhasil diubah jadi catatan '
                  'pembelian $hasil.',
        );
      }
    }
  }

  void _detail(PurchaseOrder po) {
    lembarTemple(
      context,
      judul: po.vendorName,
      subjudul: '${po.category.isEmpty ? 'Purchase Order' : po.category}'
          '${po.poNo.isEmpty ? '' : ' • ${po.poNo}'}'
          ' • ${po.statusLabel}'
          '${po.sudahDikonversi ? ' • Sudah jadi catatan pembelian' : ''}',
      isi: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (po.orderDate.isNotEmpty)
            Text('Tanggal order: ${_tanggalId(po.orderDate)}', style: sub),
          if (po.expectedDate.isNotEmpty)
            Text('Perkiraan diterima: ${_tanggalId(po.expectedDate)}',
                style: sub),
          if (po.vendorWhatsapp.isNotEmpty)
            Text('WhatsApp: ${po.vendorWhatsapp}', style: sub),
          const SizedBox(height: 14),
          const Text('Item', style: cardTitle),
          const SizedBox(height: 8),
          daftarItemTemple(po.items),
          const SizedBox(height: 10),
          totalDokumenTemple(
            subtotal: po.subtotal,
            discountPercent: po.discountPercent,
            discountAmount: po.discountAmount,
            taxPercent: po.taxPercent,
            taxAmount: po.taxAmount,
            total: po.total,
            paid: po.paid,
            sisa: po.sisa,
          ),
          if (po.notes.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Catatan: ${po.notes}', style: sub),
          ],
          if (po.issuedBy.isNotEmpty)
            Text('Dibuat oleh: ${po.issuedBy}', style: sub),
        ],
      ),
      aksi: [
        Builder(
          builder: (ctx) => Row(
            children: [
              tombolLembarTemple(
                ctx,
                'Kirim via WA',
                () => kirimWaTemple(
                  context,
                  link: po.poLink,
                  nomor: po.vendorWhatsapp,
                  teks: po.poText,
                  namaDokumen: 'purchase order',
                ),
                warna: const Color(0xFF25D366),
                warnaTeks: const Color(0xFF04351B),
              ),
              const SizedBox(width: 8),
              tombolLembarTemple(
                  ctx, 'Edit Purchase Order', () => _bukaForm(po),
                  warna: gold, warnaTeks: navy),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(
            children: [
              if (!po.sudahDikonversi) ...[
                tombolLembarTemple(
                    ctx, 'Convert ke Pembelian', () => _convert(po)),
                const SizedBox(width: 8),
              ],
              tombolLembarTemple(
                  ctx, 'Hapus Purchase Order', () => _hapus(po),
                  warna: const Color(0xFFD63A55).withValues(alpha: 0.12),
                  warnaTeks: const Color(0xFFD63A55)),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(children: [
            tombolLembarTemple(ctx, 'Cetak / PDF Purchase Order',
                () => bagikanPurchaseOrderPdf(po),
                tutupDulu: false),
          ]),
        ),
      ],
    );
  }

  Widget _kartu(PurchaseOrder po) {
    final warna = switch (po.status) {
      'received' => artTeal,
      'sent' => goldText,
      _ => inkSoft,
    };
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      GestureDetector(
                        onTap: () => _detail(po),
                        child: Text(
                          po.vendorName,
                          style: const TextStyle(
                              fontSize: 19,
                              fontWeight: FontWeight.w800,
                              color: ink),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${po.poNo.isEmpty ? 'Purchase Order' : 'PO No. ${po.poNo}'}'
                        '${po.orderDate.isEmpty ? '' : ' • ${_tanggalId(po.orderDate)}'}'
                        '${po.expectedDate.isEmpty ? '' : ' • Perkiraan ${_tanggalId(po.expectedDate)}'}',
                        style: sub,
                      ),
                      if (po.category.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        badgeKategoriTemple(po.category),
                      ],
                      if (po.sudahDikonversi) ...[
                        const SizedBox(height: 6),
                        badgeTemple('Sudah jadi catatan pembelian', azureDeep),
                      ],
                    ],
                  ),
                ),
                badgeTemple(po.statusLabel, warna),
              ],
            ),
            const SizedBox(height: 10),
            const Text('Sudah dibayar', style: sub),
            Text(
              rp(po.paid),
              style: const TextStyle(
                  fontSize: 22, fontWeight: FontWeight.w800, color: ink),
            ),
            Text('dari Total ${rp(po.total)} • Sisa = Total − Dibayar',
                style: sub),
            Text(
              po.sisa > 0 ? 'Sisa ${rp(po.sisa)}' : 'LUNAS',
              style: TextStyle(
                fontSize: 16,
                fontWeight: FontWeight.w800,
                color: po.sisa > 0 ? goldText : artTeal,
              ),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                aksiTemple(
                    CupertinoIcons.eye_fill, 'Detail', () => _detail(po)),
                const SizedBox(width: 8),
                aksiTemple(
                  CupertinoIcons.doc_text_fill,
                  'Kirim WA',
                  () => kirimWaTemple(
                    context,
                    link: po.poLink,
                    nomor: po.vendorWhatsapp,
                    teks: po.poText,
                    namaDokumen: 'purchase order',
                  ),
                ),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.pencil, 'Edit', () => _bukaForm(po)),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                if (!po.sudahDikonversi) ...[
                  aksiTemple(CupertinoIcons.arrow_right_circle_fill,
                      'Convert ke Pembelian', () => _convert(po)),
                  const SizedBox(width: 8),
                ],
                aksiTemple(CupertinoIcons.printer_fill, 'Cetak / PDF',
                    () => bagikanPurchaseOrderPdf(po)),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.trash_fill, 'Hapus',
                    () => _hapus(po),
                    warna: const Color(0xFFD63A55)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tampil = _tampil;
    final isi = RefreshIndicator(
      color: azure,
      onRefresh: _muat,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        scrollCacheExtent: const ScrollCacheExtent.pixels(320),
        padding: const EdgeInsets.only(bottom: 40),
        itemCount: 1 +
            (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas) +
            ((tampil.length > _tampilSebatas ||
                    (!_modeAwal && _halaman < _halamanTerakhir))
                ? 1
                : 0),
        itemBuilder: (context, i) {
          if (i > (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas)) {
            return tombolMuatLagiTemple(
                tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas,
                _totalServer > tampil.length ? _totalServer : tampil.length,
                () {
                  if (tampil.length > _tampilSebatas) {
                    setState(() => _tampilSebatas += _perTampil);
                  } else {
                    _muat(lagi: true); // halaman server berikutnya
                  }
                },
                memuat: _memuatLagi);
          }
          if (i > 0) return _kartu(tampil[i - 1]);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              tombolBuatTemple(
                  'Buat Purchase Order', () => _bukaForm()),
              if (_memuat)
                const Padding(
                  padding: EdgeInsets.all(28),
                  child: Center(
                      child: CupertinoActivityIndicator(color: azureDeep)),
                )
              else ...[
                if (_error.isNotEmpty)
                  pesanTemple('Gagal memuat purchase order: $_error\n'
                      'Tarik layar untuk mencoba lagi.'),
                ringkasanTemple(_teksRingkasan),
                cariTemple(
                  _cari,
                  'Cari nama vendor / nomor PO / jenis layanan',
                  onChanged: (_) {
                    if (_modeAwal) {
                      setState(() {});
                    } else {
                      _tundaCari?.cancel();
                      _tundaCari =
                          Timer(const Duration(milliseconds: 450), _muat);
                    }
                  },
                  onSubmitted: _muat,
                ),
                const SizedBox(height: 12),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  child: Row(
                    children: [
                      chipTemple('Semua', _status.isEmpty, () {
                        setState(() => _status = '');
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Draft', _status == 'draft', () {
                        setState(() => _status = 'draft');
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Sent', _status == 'sent', () {
                        setState(() => _status = 'sent');
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Received', _status == 'received', () {
                        setState(() => _status = 'received');
                        if (!_modeAwal) _muat();
                      }),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                if (tampil.isEmpty)
                  pesanTemple(
                    _daftar.isEmpty && _error.isEmpty
                        ? 'Belum ada purchase order. Ketuk Buat Purchase '
                            'Order untuk membuat pesanan ke vendor pertama.'
                        : 'Tidak ada purchase order yang cocok dengan '
                            'pencarian/filter ini.',
                  ),
              ],
            ],
          );
        },
      ),
    );
    if (widget.tertanam) return isi;
    return halamanTurunan(
      context,
      'Purchase Orders',
      'Pesanan pembelian ke vendor, bisa diubah jadi catatan pembelian.',
      isi,
    );
  }
}

// ---------- Inventory ----------

/// Form Buat/Edit barang inventory. Simpan -> POST/PUT /api/inventory-items.
/// Stok berjalan diubah lewat Stok Masuk/Keluar/Adjust (movements),
/// kolom stok di sini untuk stok awal / koreksi data barang.
class InventoryFormPage extends StatefulWidget {
  final InventoryItem? item;
  const InventoryFormPage({super.key, this.item});
  @override
  State<InventoryFormPage> createState() => _InventoryFormPageState();
}

class _InventoryFormPageState extends State<InventoryFormPage> {
  final _nama = TextEditingController();
  final _sku = TextEditingController();
  final _satuan = TextEditingController();
  final _stok = TextEditingController();
  final _stokMinimum = TextEditingController();
  final _hargaBeli = TextEditingController();
  final _hargaJual = TextEditingController();
  final _catatan = TextEditingController();
  final _kunciIdem = KunciIdempotencyForm();
  bool _menyimpan = false;
  bool get _edit => widget.item != null && widget.item!.id > 0;

  @override
  void initState() {
    super.initState();
    final it = widget.item;
    if (it != null) {
      _nama.text = it.name;
      _sku.text = it.sku;
      _satuan.text = it.unit;
      _stok.text = formatDesimal(it.stock);
      _stokMinimum.text =
          it.minStock > 0 ? formatDesimal(it.minStock) : '';
      _hargaBeli.text = it.purchasePrice > 0 ? '${it.purchasePrice}' : '';
      _hargaJual.text = it.sellingPrice > 0 ? '${it.sellingPrice}' : '';
      _catatan.text = it.notes;
    }
  }

  @override
  void dispose() {
    for (final c in [
      _nama, _sku, _satuan, _stok, _stokMinimum, _hargaBeli, _hargaJual,
      _catatan,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _simpan() async {
    if (_menyimpan) return;
    if (_nama.text.trim().isEmpty) {
      _info(context, 'Nama barang wajib diisi.');
      return;
    }
    final pesanDesimal = pesanDesimalTidakValid('Stok', _stok.text) ??
        pesanDesimalTidakValid('Stok minimum', _stokMinimum.text) ??
        pesanAngkaTidakValid('Harga beli', _hargaBeli.text) ??
        pesanAngkaTidakValid('Harga jual', _hargaJual.text);
    if (pesanDesimal != null) {
      _info(context, pesanDesimal);
      return;
    }
    // Stok desimal; kolom kosong saat EDIT tidak boleh diam-diam
    // mengosongkan stok (wajib angka eksplisit, 0 pun boleh).
    final stok = desimalDariTeks(_stok.text);
    if (_edit && stok == null) {
      _info(context,
          'Stok saat ini wajib diisi angka (boleh 0 atau desimal '
          'mis. 2,5). Kosongkan tidak mengosongkan stok.');
      return;
    }
    if (stok != null && stok < 0) {
      _info(context, 'Stok tidak boleh negatif.');
      return;
    }
    final stokMinimum = desimalDariTeks(_stokMinimum.text);
    if (stokMinimum != null && stokMinimum < 0) {
      _info(context, 'Stok minimum tidak boleh negatif.');
      return;
    }
    setState(() => _menyimpan = true);
    final body = <String, dynamic>{
      'name': _nama.text.trim(),
      'sku': _sku.text.trim().isEmpty ? null : _sku.text.trim(),
      'unit': _satuan.text.trim().isEmpty ? null : _satuan.text.trim(),
      'stock': angkaKirimDesimal(stok ?? 0),
      'min_stock': angkaKirimDesimal(stokMinimum ?? 0),
      'purchase_price': angkaDari(_hargaBeli.text),
      'selling_price': angkaDari(_hargaJual.text),
      'notes': _catatan.text.trim().isEmpty ? null : _catatan.text.trim(),
    };
    final kunciIdem = _kunciIdem.untuk('inventory-item', body);
    body['idempotency_key'] = kunciIdem;
    final hasil = await jagaSekali<bool>(
      'inventory-simpan-${widget.item?.id ?? 0}',
      () async {
        try {
          if (_edit) {
            await ApiClient.put(
                '/api/inventory-items/${widget.item!.id}', body,
                idempotencyKey: kunciIdem);
          } else {
            await ApiClient.post('/api/inventory-items', body,
                idempotencyKey: kunciIdem);
          }
          return true;
        } catch (e) {
          if (mounted) {
            _info(
              context,
              _edit
                  ? 'Gagal menyimpan barang: $e'
                  : 'Gagal membuat barang: $e',
            );
          }
          return false;
        }
      },
    );
    if (!mounted) return;
    setState(() => _menyimpan = false);
    if (hasil == true) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      _edit ? 'Edit Barang' : 'Tambah Barang',
      'Stok berjalan diubah lewat tombol Stok Masuk / Stok Keluar / '
          'Adjust di daftar inventory, supaya riwayatnya tercatat.',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  'Nama barang',
                  _nama,
                  kunci: const ValueKey('inventory-nama'),
                  placeholder: 'Contoh: Air mineral 600ml / Snack box',
                ),
                kolomForm(
                  'SKU / kode barang (opsional)',
                  _sku,
                  kunci: const ValueKey('inventory-sku'),
                  placeholder: 'Contoh: AM-600',
                ),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: kolomForm(
                        'Satuan',
                        _satuan,
                        kunci: const ValueKey('inventory-satuan'),
                        placeholder: 'pcs / box / dus',
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: kolomForm(
                        _edit ? 'Stok saat ini' : 'Stok awal',
                        _stok,
                        kunci: const ValueKey('inventory-stok'),
                        placeholder: 'Contoh: 50 / 2,5',
                        keyboard: const TextInputType.numberWithOptions(
                            decimal: true),
                      ),
                    ),
                  ],
                ),
                kolomForm(
                  'Stok minimum (peringatan menipis)',
                  _stokMinimum,
                  kunci: const ValueKey('inventory-stok-minimum'),
                  placeholder: 'Contoh: 10 — badge menipis bila stok '
                      'di bawah/sama dengan angka ini',
                  keyboard: const TextInputType.numberWithOptions(
                      decimal: true),
                ),
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: kolomForm(
                        'Harga beli (Rp)',
                        _hargaBeli,
                        kunci: const ValueKey('inventory-harga-beli'),
                        placeholder: 'Contoh: 3000',
                        keyboard: TextInputType.number,
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: kolomForm(
                        'Harga jual (Rp)',
                        _hargaJual,
                        kunci: const ValueKey('inventory-harga-jual'),
                        placeholder: 'Contoh: 5000',
                        keyboard: TextInputType.number,
                      ),
                    ),
                  ],
                ),
                kolomForm(
                  'Catatan (opsional)',
                  _catatan,
                  kunci: const ValueKey('inventory-catatan'),
                  placeholder: 'Catatan barang ini',
                  lines: 2,
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          tombolUtama(
            _menyimpan
                ? 'Menyimpan…'
                : (_edit ? 'Simpan Barang' : 'Tambah Barang'),
            _menyimpan ? null : _simpan,
            warna: gold,
            teks: navy,
          ),
        ],
      ),
    );
  }
}

/// Daftar inventory + cari + filter stok menipis + ringkasan.
/// [dataAwal]/[ringkasanAwal] hanya untuk widget test (tanpa network).
class InventoryPage extends StatefulWidget {
  final List<InventoryItem>? dataAwal;
  final Map<String, dynamic>? ringkasanAwal;
  final bool tertanam;
  const InventoryPage(
      {super.key, this.dataAwal, this.ringkasanAwal, this.tertanam = false});
  @override
  State<InventoryPage> createState() => _InventoryPageState();
}

class _InventoryPageState extends State<InventoryPage> {
  List<InventoryItem> _daftar = [];
  Map<String, dynamic> _ringkasan = {};
  bool _memuat = true;
  String _error = '';
  bool _hanyaMenipis = false;
  final _cari = TextEditingController();
  Timer? _tundaCari;
  // Race pencarian/filter: hanya respons permintaan TERAKHIR yang
  // boleh menulis daftar; respons lama yang datang belakangan dibuang.
  int _urutanMuat = 0;
  // Pagination render: bangun 30 kartu dulu (RAM 4GB).
  static const _perTampil = 30;
  int _tampilSebatas = _perTampil;
  // Pagination server (page/per_page): daftar tidak mentok 50 pertama.
  int _halaman = 1, _halamanTerakhir = 1, _totalServer = 0;
  bool _memuatLagi = false;
  bool get _modeAwal => widget.dataAwal != null;

  @override
  void initState() {
    super.initState();
    if (_modeAwal) {
      _daftar = widget.dataAwal!;
      _ringkasan = widget.ringkasanAwal ?? {};
      _memuat = false;
    } else {
      _muat();
    }
  }

  @override
  void dispose() {
    _tundaCari?.cancel();
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool lagi = false}) async {
    if (lagi && (_memuatLagi || _modeAwal || _halaman >= _halamanTerakhir)) {
      return;
    }
    _tundaCari?.cancel();
    final urutan = ++_urutanMuat;
    if (!lagi) _tampilSebatas = _perTampil;
    final halamanTujuan = lagi ? _halaman + 1 : 1;
    if (_modeAwal) {
      if (mounted) setState(() {});
      return;
    }
    if (mounted) {
      setState(() {
        if (lagi) {
          _memuatLagi = true;
        } else {
          _memuat = true;
        }
        _error = '';
      });
    }
    try {
      final q = Uri.encodeQueryComponent(_cari.text.trim());
      final r = await ApiClient.get(
          '/api/inventory-items?q=$q${_hanyaMenipis ? '&low=1' : ''}&page=$halamanTujuan&per_page=50');
      final hasil = parseDaftarInventory(r);
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => e.id).toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
          _tampilSebatas += _perTampil;
        } else {
          _daftar = hasil.daftar;
        }
        _ringkasan = hasil.ringkasan;
        _halaman = hasil.halaman;
        _halamanTerakhir = hasil.halamanTerakhir;
        _totalServer = hasil.totalServer;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  List<InventoryItem> get _tampil {
    if (!_modeAwal) return _daftar;
    final q = _cari.text.trim().toLowerCase();
    return _daftar
        .where(
          (e) =>
              (!_hanyaMenipis || e.lowStock) &&
              (q.isEmpty ||
                  e.name.toLowerCase().contains(q) ||
                  e.sku.toLowerCase().contains(q)),
        )
        .toList();
  }

  String get _teksRingkasan {
    final totalItems = angkaRingkasanTemple(
        _ringkasan, ['total_items'], () => _daftar.length);
    final low = angkaRingkasanTemple(_ringkasan, ['low_stock_count'],
        () => _daftar.where((e) => e.lowStock).length);
    final totalStock = _ringkasan['total_stock'] != null
        ? desimalDari(_ringkasan['total_stock'])
        : _daftar.fold<double>(0, (a, e) => a + e.stock);
    final stockValue = angkaRingkasanTemple(_ringkasan, ['stock_value'],
        () => _daftar.fold(0, (a, e) => a + e.nilaiStok));
    return 'Total $totalItems barang • Stok menipis $low barang\n'
        'Total stok ${formatDesimal(totalStock)} • Nilai stok ${rp(stockValue)}';
  }

  Future<void> _bukaForm([InventoryItem? item]) async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(builder: (_) => InventoryFormPage(item: item)),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Barang tersimpan di server.');
    }
  }

  Future<void> _hapus(InventoryItem item) async {
    final terhapus = await hapusTemple(
      context,
      judul: 'Hapus barang ini?',
      isi: 'Barang ${item.name} (stok ${formatDesimal(item.stock)}'
          '${item.unit.isEmpty ? '' : ' ${item.unit}'}) beserta '
          'riwayat stoknya akan dipindah ke Sampah (soft-delete) dan '
          'bisa dipulihkan dari menu Lainnya → Sampah.',
      labelYa: 'Hapus Barang',
      kunci: 'inventory-hapus-${item.id}',
      path: '/api/inventory-items/${item.id}',
      labelGagal: 'Gagal menghapus barang',
    );
    if (terhapus && mounted) {
      await _muat();
      if (mounted) _info(context, 'Barang ${item.name} dipindah ke Sampah.');
    }
  }

  /// Lembar stok masuk/keluar/adjust -> POST .../movements.
  /// Adjust ke 0 dikirim lewat PUT inventory-items {stock: 0} karena
  /// endpoint movements server mewajibkan qty > 0; PUT tetap tercatat
  /// sebagai penyesuaian stok di server. [typeAwal]: in|out|adjust.
  Future<void> _gerakStok(InventoryItem item, String typeAwal) async {
    var type = typeAwal;
    final qtyC = TextEditingController();
    final catatanC = TextEditingController();
    final kunciIdem = KunciIdempotencyForm();
    var menyimpan = false;
    final tersimpan = await showCupertinoModalPopup<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) {
          String labelQty() => switch (type) {
                'out' => 'Jumlah keluar',
                'adjust' => 'Stok akhir hasil hitung fisik',
                _ => 'Jumlah masuk',
              };
          return Container(
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
            ),
            child: SafeArea(
              top: false,
              child: Padding(
                padding: EdgeInsets.fromLTRB(
                    22, 18, 22, 18 + MediaQuery.of(ctx).viewInsets.bottom),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Ubah Stok — ${item.name}',
                      style: const TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: ink),
                    ),
                    Text(
                      'Stok sekarang ${formatDesimal(item.stock)}'
                      '${item.unit.isEmpty ? '' : ' ${item.unit}'}'
                      '${item.minStock > 0 ? ' • minimum ${formatDesimal(item.minStock)}' : ''}',
                      style: sub,
                    ),
                    const SizedBox(height: 14),
                    pilihanChip(
                      [
                        ('Stok Masuk', type == 'in'),
                        ('Stok Keluar', type == 'out'),
                        ('Adjust', type == 'adjust'),
                      ],
                      (i) => setSheet(
                          () => type = const ['in', 'out', 'adjust'][i]),
                    ),
                    const SizedBox(height: 14),
                    kolomForm(
                      labelQty(),
                      qtyC,
                      kunci: const ValueKey('inventory-movement-qty'),
                      placeholder: type == 'adjust'
                          ? 'Contoh: ${formatDesimal(item.stock)} (0 boleh)'
                          : 'Contoh: 10 / 2,5',
                      keyboard: const TextInputType.numberWithOptions(
                          decimal: true),
                    ),
                    kolomForm(
                      'Catatan (opsional)',
                      catatanC,
                      kunci: const ValueKey('inventory-movement-catatan'),
                      placeholder: 'Contoh: untuk Open Trip Dufan / '
                          'pembelian dari vendor',
                    ),
                    Row(
                      children: [
                        Expanded(
                          child: CupertinoButton(
                            color: azure.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(16),
                            onPressed: menyimpan
                                ? null
                                : () => Navigator.pop(ctx, false),
                            child: const Text('Batal',
                                style: TextStyle(
                                    color: ink, fontWeight: FontWeight.w800)),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: CupertinoButton(
                            color: gold,
                            borderRadius: BorderRadius.circular(16),
                            onPressed: menyimpan
                                ? null
                                : () async {
                                    final pesanDesimal =
                                        pesanDesimalTidakValid(
                                            'Jumlah stok', qtyC.text);
                                    if (pesanDesimal != null) {
                                      _info(ctx, pesanDesimal);
                                      return;
                                    }
                                    final qty = desimalDariTeks(qtyC.text);
                                    if (qty == null) {
                                      _info(ctx,
                                          'Isi jumlahnya dulu dengan angka '
                                          '(boleh desimal mis. 2,5'
                                          '${type == 'adjust' ? ', 0 untuk stok habis' : ''}).');
                                      return;
                                    }
                                    if (type != 'adjust' && qty <= 0) {
                                      _info(ctx,
                                          'Jumlah masuk/keluar harus '
                                          'lebih dari 0.');
                                      return;
                                    }
                                    if (type == 'adjust' && qty < 0) {
                                      _info(ctx,
                                          'Stok akhir tidak boleh negatif.');
                                      return;
                                    }
                                    if (type == 'out' && qty > item.stock) {
                                      _info(
                                        ctx,
                                        'Stok keluar (${formatDesimal(qty)}) '
                                        'melebihi stok sekarang '
                                        '(${formatDesimal(item.stock)}). '
                                        'Periksa lagi jumlahnya.',
                                      );
                                      return;
                                    }
                                    setSheet(() => menyimpan = true);
                                    final body = <String, dynamic>{
                                      if (type == 'adjust' && qty == 0)
                                        'stock': 0
                                      else ...{
                                        'type': type,
                                        'qty': angkaKirimDesimal(qty),
                                        'note':
                                            catatanC.text.trim().isEmpty
                                                ? null
                                                : catatanC.text.trim(),
                                      },
                                    };
                                    final kunci = kunciIdem.untuk(
                                        'inventory-movement-${item.id}',
                                        body);
                                    body['idempotency_key'] = kunci;
                                    final hasil = await jagaSekali<bool>(
                                      'inventory-movement-${item.id}',
                                      () async {
                                        try {
                                          if (type == 'adjust' &&
                                              qty == 0) {
                                            await ApiClient.put(
                                              '/api/inventory-items/${item.id}',
                                              body,
                                              idempotencyKey: kunci,
                                            );
                                          } else {
                                            await ApiClient.post(
                                              '/api/inventory-items/${item.id}/movements',
                                              body,
                                              idempotencyKey: kunci,
                                            );
                                          }
                                          return true;
                                        } catch (e) {
                                          if (ctx.mounted) {
                                            _info(ctx,
                                                'Gagal mengubah stok: $e');
                                          }
                                          return false;
                                        }
                                      },
                                    );
                                    if (ctx.mounted) {
                                      if (hasil == true) {
                                        Navigator.pop(ctx, true);
                                      } else {
                                        setSheet(() => menyimpan = false);
                                      }
                                    }
                                  },
                            child: Text(
                              menyimpan ? 'Menyimpan…' : 'Simpan Stok',
                              style: const TextStyle(
                                  color: navy, fontWeight: FontWeight.w800),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
    // Dispose setelah animasi tutup lembar selesai agar kolom teks
    // tidak mengakses controller yang sudah dibuang di tengah animasi.
    Future<void>.delayed(const Duration(milliseconds: 500), () {
      qtyC.dispose();
      catatanC.dispose();
    });
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Stok ${item.name} diperbarui.');
    }
  }

  void _detail(InventoryItem item) {
    lembarTemple(
      context,
      judul: item.name,
      subjudul: '${item.sku.isEmpty ? 'Inventory' : 'SKU ${item.sku}'}'
          ' • Stok ${formatDesimal(item.stock)}${item.unit.isEmpty ? '' : ' ${item.unit}'}'
          '${item.lowStock ? ' • Stok Menipis' : ''}',
      isi: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          barisTotalTemple('Stok sekarang',
              '${formatDesimal(item.stock)}${item.unit.isEmpty ? '' : ' ${item.unit}'}',
              tebal: true,
              warna: item.lowStock ? const Color(0xFFD63A55) : ink),
          if (item.minStock > 0)
            barisTotalTemple('Stok minimum', formatDesimal(item.minStock)),
          if (item.purchasePrice > 0)
            barisTotalTemple('Harga beli', rp(item.purchasePrice)),
          if (item.sellingPrice > 0)
            barisTotalTemple('Harga jual', rp(item.sellingPrice)),
          if (item.purchasePrice > 0)
            barisTotalTemple('Nilai stok (stok x harga beli)',
                rp(item.nilaiStok)),
          if (item.notes.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text('Catatan: ${item.notes}', style: sub),
          ],
          const SizedBox(height: 16),
          const Text('Riwayat Stok', style: cardTitle),
          const SizedBox(height: 8),
          if (item.movements.isEmpty)
            const Text('Belum ada riwayat stok masuk/keluar.', style: sub)
          else
            for (final m in item.movements)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(
                      m.type == 'out'
                          ? CupertinoIcons.arrow_up_circle_fill
                          : (m.type == 'adjust'
                              ? CupertinoIcons.slider_horizontal_3
                              : CupertinoIcons.arrow_down_circle_fill),
                      size: 18,
                      color: m.type == 'out'
                          ? const Color(0xFFD63A55)
                          : artTeal,
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            '${m.label} ${formatDesimal(m.qty)}'
                            '${item.unit.isEmpty ? '' : ' ${item.unit}'}'
                            ' • stok jadi ${formatDesimal(m.stockAfter)}',
                            style: const TextStyle(
                                color: ink,
                                fontSize: 13.5,
                                fontWeight: FontWeight.w700),
                          ),
                          Text(
                            [
                              if (m.createdAt.isNotEmpty)
                                _tanggalId(m.createdAt),
                              if (m.createdBy.isNotEmpty) m.createdBy,
                              if (m.note.isNotEmpty) m.note,
                            ].join(' • '),
                            style: sub,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
        ],
      ),
      aksi: [
        Builder(
          builder: (ctx) => Row(
            children: [
              tombolLembarTemple(
                  ctx, 'Stok Masuk', () => _gerakStok(item, 'in')),
              const SizedBox(width: 8),
              tombolLembarTemple(
                  ctx, 'Stok Keluar', () => _gerakStok(item, 'out')),
              const SizedBox(width: 8),
              tombolLembarTemple(
                  ctx, 'Adjust', () => _gerakStok(item, 'adjust')),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(
            children: [
              tombolLembarTemple(ctx, 'Edit Barang', () => _bukaForm(item),
                  warna: gold, warnaTeks: navy),
              const SizedBox(width: 8),
              tombolLembarTemple(ctx, 'Hapus Barang', () => _hapus(item),
                  warna: const Color(0xFFD63A55).withValues(alpha: 0.12),
                  warnaTeks: const Color(0xFFD63A55)),
            ],
          ),
        ),
      ],
    );
  }

  Widget _kartu(InventoryItem item) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      GestureDetector(
                        onTap: () => _detail(item),
                        child: Text(
                          item.name,
                          style: const TextStyle(
                              fontSize: 19,
                              fontWeight: FontWeight.w800,
                              color: ink),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${item.sku.isEmpty ? 'Inventory' : 'SKU ${item.sku}'}'
                        '${item.minStock > 0 ? ' • minimum ${formatDesimal(item.minStock)}' : ''}'
                        '${item.purchasePrice > 0 ? ' • beli ${rp(item.purchasePrice)}' : ''}'
                        '${item.sellingPrice > 0 ? ' • jual ${rp(item.sellingPrice)}' : ''}',
                        style: sub,
                      ),
                    ],
                  ),
                ),
                if (item.lowStock)
                  badgeTemple('Stok Menipis', const Color(0xFFD63A55))
                else
                  badgeTemple('Stok Aman', artTeal),
              ],
            ),
            const SizedBox(height: 10),
            const Text('Stok sekarang', style: sub),
            Text(
              '${formatDesimal(item.stock)}${item.unit.isEmpty ? '' : ' ${item.unit}'}',
              style: TextStyle(
                fontSize: 22,
                fontWeight: FontWeight.w800,
                color: item.lowStock ? const Color(0xFFD63A55) : ink,
              ),
            ),
            if (item.purchasePrice > 0)
              Text('Nilai stok ${rp(item.nilaiStok)}', style: sub),
            const SizedBox(height: 12),
            Row(
              children: [
                aksiTemple(CupertinoIcons.arrow_down_circle_fill,
                    'Stok Masuk', () => _gerakStok(item, 'in')),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.arrow_up_circle_fill, 'Stok Keluar',
                    () => _gerakStok(item, 'out')),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.slider_horizontal_3, 'Adjust',
                    () => _gerakStok(item, 'adjust')),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                aksiTemple(
                    CupertinoIcons.eye_fill, 'Detail', () => _detail(item)),
                const SizedBox(width: 8),
                aksiTemple(
                    CupertinoIcons.pencil, 'Edit', () => _bukaForm(item)),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.trash_fill, 'Hapus',
                    () => _hapus(item),
                    warna: const Color(0xFFD63A55)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tampil = _tampil;
    final isi = RefreshIndicator(
      color: azure,
      onRefresh: _muat,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        scrollCacheExtent: const ScrollCacheExtent.pixels(320),
        padding: const EdgeInsets.only(bottom: 40),
        itemCount: 1 +
            (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas) +
            ((tampil.length > _tampilSebatas ||
                    (!_modeAwal && _halaman < _halamanTerakhir))
                ? 1
                : 0),
        itemBuilder: (context, i) {
          if (i > (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas)) {
            return tombolMuatLagiTemple(
                tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas,
                _totalServer > tampil.length ? _totalServer : tampil.length,
                () {
                  if (tampil.length > _tampilSebatas) {
                    setState(() => _tampilSebatas += _perTampil);
                  } else {
                    _muat(lagi: true); // halaman server berikutnya
                  }
                },
                memuat: _memuatLagi);
          }
          if (i > 0) return _kartu(tampil[i - 1]);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              tombolBuatTemple('Tambah Barang', () => _bukaForm()),
              if (_memuat)
                const Padding(
                  padding: EdgeInsets.all(28),
                  child: Center(
                      child: CupertinoActivityIndicator(color: azureDeep)),
                )
              else ...[
                if (_error.isNotEmpty)
                  pesanTemple('Gagal memuat inventory: $_error\n'
                      'Tarik layar untuk mencoba lagi.'),
                ringkasanTemple(_teksRingkasan),
                cariTemple(
                  _cari,
                  'Cari nama barang / SKU',
                  onChanged: (_) {
                    if (_modeAwal) {
                      setState(() {});
                    } else {
                      _tundaCari?.cancel();
                      _tundaCari =
                          Timer(const Duration(milliseconds: 450), _muat);
                    }
                  },
                  onSubmitted: _muat,
                ),
                const SizedBox(height: 12),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: 18),
                  child: Row(
                    children: [
                      chipTemple('Semua Barang', !_hanyaMenipis, () {
                        setState(() => _hanyaMenipis = false);
                        if (!_modeAwal) _muat();
                      }),
                      const SizedBox(width: 8),
                      chipTemple('Stok Menipis', _hanyaMenipis, () {
                        setState(() => _hanyaMenipis = true);
                        if (!_modeAwal) _muat();
                      }),
                    ],
                  ),
                ),
                const SizedBox(height: 16),
                if (tampil.isEmpty)
                  pesanTemple(
                    _daftar.isEmpty && _error.isEmpty
                        ? 'Belum ada barang di inventory. Ketuk Tambah '
                            'Barang untuk mencatat stok pertama (snack, '
                            'air mineral, merchandise, dll).'
                        : 'Tidak ada barang yang cocok dengan '
                            'pencarian/filter ini.',
                  ),
              ],
            ],
          );
        },
      ),
    );
    if (widget.tertanam) return isi;
    return halamanTurunan(
      context,
      'Inventory',
      'Stok barang Barokah: masuk, keluar, dan peringatan stok menipis.',
      isi,
    );
  }
}

// ---------- Receipts ----------

const metodeReceipt = ['Tunai', 'Transfer Bank', 'QRIS', 'E-Wallet', 'Lainnya'];

/// Form Buat Receipt: dari Invoice Advance (pilih invoice, nominal
/// otomatis sisa) atau bebas. Simpan -> POST /api/receipts.
/// [invoiceAwal] preselect dari kartu Invoice Advance;
/// [daftarInvoiceAwal] hanya untuk widget test (tanpa network).
class ReceiptFormPage extends StatefulWidget {
  final ManualInvoice? invoiceAwal;
  final List<ManualInvoice>? daftarInvoiceAwal;
  const ReceiptFormPage({super.key, this.invoiceAwal, this.daftarInvoiceAwal});
  @override
  State<ReceiptFormPage> createState() => _ReceiptFormPageState();
}

class _ReceiptFormPageState extends State<ReceiptFormPage> {
  final _klien = TextEditingController();
  final _wa = TextEditingController();
  final _nominal = TextEditingController();
  final _metodeBebas = TextEditingController();
  final _catatan = TextEditingController();
  ManualInvoice? _invoiceTerpilih;
  final _kunciIdem = KunciIdempotencyForm();
  String _metode = 'Transfer Bank';
  late DateTime _tanggal;
  bool _menyimpan = false;

  @override
  void initState() {
    super.initState();
    _tanggal = hariIniWib();
    final inv = widget.invoiceAwal;
    if (inv != null) _terapkanInvoice(inv);
  }

  @override
  void dispose() {
    for (final c in [_klien, _wa, _nominal, _metodeBebas, _catatan]) {
      c.dispose();
    }
    super.dispose();
  }

  void _terapkanInvoice(ManualInvoice inv) {
    _invoiceTerpilih = inv;
    _klien.text = inv.clientName;
    _wa.text = inv.clientWhatsapp;
    // Invoice lunas (sisa 0): nominal TIDAK diisi total — receipt
    // untuk invoice itu pasti ditolak server (melebihi sisa 0).
    _nominal.text = inv.sisa > 0 ? '${inv.sisa}' : '';
  }

  /// Pilih Invoice Advance dari server (GET /api/manual-invoices),
  /// hanya yang masih ada sisa; nominal terisi sisa invoice itu.
  Future<void> _pilihInvoice() async {
    // Picker berpaginasi server (page/per_page) + pencarian q= server,
    // tidak mentok 50 invoice pertama. daftarInvoiceAwal hanya untuk tes.
    var daftar = widget.daftarInvoiceAwal ?? const <ManualInvoice>[];
    var halaman = 1, halamanTerakhir = 1, totalServer = daftar.length;
    String error = '';
    if (widget.daftarInvoiceAwal == null) {
      try {
        final r = await ApiClient.get(
            '/api/manual-invoices?q=&status=&page=1&per_page=50');
        final hasil = parseDaftarInvoiceManual(r);
        daftar = hasil.daftar;
        halaman = hasil.halaman;
        halamanTerakhir = hasil.halamanTerakhir;
        totalServer = hasil.totalServer;
      } catch (e) {
        error = '$e';
      }
    }
    if (!mounted) return;
    var cari = '';
    var memuatPicker = false;
    var cariTertundaPicker = false;
    Timer? tundaCariPicker;
    final cariC = TextEditingController();
    final dipilih = await showCupertinoModalPopup<ManualInvoice?>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) {
          Future<void> muatPicker({bool lagi = false}) async {
            if (memuatPicker) {
              if (!lagi) cariTertundaPicker = true;
              return;
            }
            if (widget.daftarInvoiceAwal != null) return;
            if (lagi && halaman >= halamanTerakhir) return;
            setSheet(() {
              memuatPicker = true;
              error = '';
            });
            try {
              final tujuan = lagi ? halaman + 1 : 1;
              final r = await ApiClient.get(
                  '/api/manual-invoices?q=${Uri.encodeQueryComponent(cari)}'
                  '&status=&page=$tujuan&per_page=50');
              final hasil = parseDaftarInvoiceManual(r);
              if (!ctx.mounted) return;
              setSheet(() {
                if (lagi) {
                  final ada = daftar.map((e) => e.id).toSet();
                  daftar = [
                    ...daftar,
                    ...hasil.daftar.where((e) => !ada.contains(e.id)),
                  ];
                } else {
                  daftar = hasil.daftar;
                }
                halaman = hasil.halaman;
                halamanTerakhir = hasil.halamanTerakhir;
                totalServer = hasil.totalServer;
                memuatPicker = false;
              });
            } catch (e) {
              if (!ctx.mounted) return;
              setSheet(() {
                memuatPicker = false;
                error = '$e';
              });
            }
            if (cariTertundaPicker && ctx.mounted) {
              cariTertundaPicker = false;
              await muatPicker();
            }
          }

          final belumLunas = daftar.where((e) => e.sisa > 0).toList();
          return Container(
            height: MediaQuery.of(ctx).size.height * 0.72,
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
            ),
            child: SafeArea(
              top: false,
              child: Column(
                children: [
                  Padding(
                    padding: const EdgeInsets.fromLTRB(22, 18, 14, 6),
                    child: Row(
                      children: [
                        const Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                'Pilih Invoice Lanjutan',
                                style: TextStyle(
                                    fontSize: 17,
                                    fontWeight: FontWeight.w800,
                                    color: ink),
                              ),
                              Text(
                                'Nominal receipt terisi sisa invoice yang dipilih.',
                                style: sub,
                              ),
                            ],
                          ),
                        ),
                        CupertinoButton(
                          padding: const EdgeInsets.all(10),
                          onPressed: () => Navigator.pop(ctx),
                          child: const Icon(CupertinoIcons.xmark_circle_fill,
                              color: inkSoft, size: 26),
                        ),
                      ],
                    ),
                  ),
                  cariTemple(
                    cariC,
                    'Cari nama klien / nomor invoice',
                    onChanged: (v) {
                      cari = v.trim();
                      tundaCariPicker?.cancel();
                      tundaCariPicker = Timer(
                          const Duration(milliseconds: 450),
                          () => muatPicker());
                    },
                    onSubmitted: () => muatPicker(),
                  ),
                  const SizedBox(height: 10),
                  Expanded(
                    child: ListView(
                      padding: const EdgeInsets.fromLTRB(18, 6, 18, 24),
                      children: [
                        if (error.isNotEmpty)
                          pesanTemple('Gagal memuat invoice lanjutan: $error'),
                        if (belumLunas.isEmpty && error.isEmpty)
                          pesanTemple(
                              'Tidak ada Invoice Lanjutan yang masih ada sisa '
                              'di halaman ini. Receipt tetap bisa dibuat '
                              'bebas tanpa invoice.'),
                        for (final inv in belumLunas)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 10),
                            child: GestureDetector(
                              onTap: () => Navigator.pop(ctx, inv),
                              child: Glass(
                                padding: const EdgeInsets.all(16),
                                child: Row(
                                  children: [
                                    Expanded(
                                      child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(
                                            inv.clientName,
                                            style: const TextStyle(
                                                color: ink,
                                                fontSize: 15,
                                                fontWeight: FontWeight.w800),
                                          ),
                                          Text(
                                            '${inv.invoiceNo.isEmpty ? 'Invoice Lanjutan' : inv.invoiceNo}'
                                            '${inv.category.isEmpty ? '' : ' • ${inv.category}'}'
                                            ' • Total ${rp(inv.total)}',
                                            style: sub,
                                          ),
                                        ],
                                      ),
                                    ),
                                    Text(
                                      'Sisa ${rp(inv.sisa)}',
                                      style: const TextStyle(
                                          color: goldText,
                                          fontSize: 14,
                                          fontWeight: FontWeight.w800),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ),
                        if (halaman < halamanTerakhir)
                          Padding(
                            padding: const EdgeInsets.fromLTRB(0, 0, 0, 16),
                            child: Column(children: [
                              Text(
                                'Menampilkan ${belumLunas.length} invoice '
                                'belum lunas dari ${daftar.length} invoice '
                                'termuat'
                                '${totalServer > daftar.length ? ' (total keseluruhan $totalServer, termasuk yang sudah lunas)' : ''}.',
                                style: sub,
                                textAlign: TextAlign.center,
                              ),
                              const SizedBox(height: 8),
                              SizedBox(
                                width: double.infinity,
                                child: CupertinoButton(
                                  color: azure.withValues(alpha: 0.12),
                                  borderRadius: BorderRadius.circular(16),
                                  onPressed: memuatPicker
                                      ? null
                                      : () => muatPicker(lagi: true),
                                  child: Text(
                                      memuatPicker
                                          ? 'Memuat…'
                                          : 'Muat Lebih Banyak',
                                      style: const TextStyle(
                                          color: ink,
                                          fontWeight: FontWeight.w800)),
                                ),
                              ),
                            ]),
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      ),
    );
    tundaCariPicker?.cancel();
    Future<void>.delayed(
        const Duration(milliseconds: 500), cariC.dispose);
    if (dipilih != null && mounted) {
      setState(() => _terapkanInvoice(dipilih));
    }
  }

  Future<void> _simpan() async {
    if (_menyimpan) return;
    if (_klien.text.trim().isEmpty) {
      _info(context, 'Nama klien wajib diisi.');
      return;
    }
    final invTerpilih = _invoiceTerpilih;
    if (invTerpilih != null && invTerpilih.sisa <= 0) {
      _info(context,
          'Invoice ${invTerpilih.invoiceNo} sudah LUNAS (sisa Rp0), '
          'receipt tidak bisa dibuat untuk invoice ini. Pilih '
          '"Tanpa Invoice (Bebas)" bila ini pembayaran lain.');
      return;
    }
    final pesanNominal =
        pesanAngkaTidakValid('Nominal receipt', _nominal.text);
    if (pesanNominal != null) {
      _info(context, pesanNominal);
      return;
    }
    final nominal = angkaDari(_nominal.text);
    if (nominal <= 0) {
      _info(context, 'Nominal receipt wajib lebih dari Rp0.');
      return;
    }
    if (invTerpilih != null && nominal > invTerpilih.sisa) {
      _info(context,
          'Nominal receipt (${rp(nominal)}) melebihi sisa invoice '
          '(${rp(invTerpilih.sisa)}). Periksa lagi nominalnya.');
      return;
    }
    final metode = _metode == 'Lainnya'
        ? _metodeBebas.text.trim()
        : _metode;
    if (metode.isEmpty) {
      _info(context, 'Isi metode pembayaran bebasnya, atau pilih '
          'salah satu metode di atas.');
      return;
    }
    final wa = _wa.text.trim();
    if (wa.isNotEmpty && normalisasiWa(wa).length < 9) {
      _info(context, 'Nomor WhatsApp klien sepertinya tidak valid.');
      return;
    }
    setState(() => _menyimpan = true);
    final body = <String, dynamic>{
      'client_name': _klien.text.trim(),
      'client_whatsapp': wa.isEmpty ? null : wa,
      'manual_invoice_id': _invoiceTerpilih?.id,
      'amount': nominal,
      'method': metode,
      'receipt_date': tanggalIso(_tanggal),
      'notes': _catatan.text.trim().isEmpty ? null : _catatan.text.trim(),
    };
    final kunciIdem = _kunciIdem.untuk('receipt', body);
    body['idempotency_key'] = kunciIdem;
    final hasil = await jagaSekali<bool>(
      'receipt-simpan-${_invoiceTerpilih?.id ?? 0}',
      () async {
        try {
          await ApiClient.post('/api/receipts', body,
              idempotencyKey: kunciIdem);
          return true;
        } catch (e) {
          if (mounted) _info(context, 'Gagal membuat receipt: $e');
          return false;
        }
      },
    );
    if (!mounted) return;
    setState(() => _menyimpan = false);
    if (hasil == true) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) {
    final inv = _invoiceTerpilih;
    return halamanTurunan(
      context,
      'Buat Receipt',
      'Bukti terima pembayaran: dari Invoice Lanjutan (nominal sisa) '
          'atau bebas untuk pembayaran lain.',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('Sumber pembayaran', style: cardTitle),
                const SizedBox(height: 8),
                if (inv != null) ...[
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(14),
                    decoration: BoxDecoration(
                      color: gold.withValues(alpha: 0.16),
                      borderRadius: BorderRadius.circular(16),
                      border: Border.all(color: gold),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Dari Invoice Lanjutan'
                          '${inv.invoiceNo.isEmpty ? '' : ' ${inv.invoiceNo}'}',
                          style: const TextStyle(
                              color: ink,
                              fontSize: 13.5,
                              fontWeight: FontWeight.w800),
                        ),
                        Text(
                          '${inv.clientName} • Total ${rp(inv.total)} • '
                          'Sudah dibayar ${rp(inv.paid)} • '
                          'Sisa ${rp(inv.sisa)}',
                          style: sub,
                        ),
                        if (inv.sisa <= 0)
                          const Padding(
                            padding: EdgeInsets.only(top: 6),
                            child: Text(
                              'Invoice ini sudah LUNAS. Receipt untuk '
                              'invoice ini tidak bisa dibuat; gunakan '
                              '"Tanpa Invoice (Bebas)" untuk pembayaran '
                              'lain.',
                              style: TextStyle(
                                  color: Color(0xFFD63A55),
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w700,
                                  height: 1.4),
                            ),
                          ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 10),
                ] else
                  const Text(
                    'Belum terhubung ke invoice (receipt bebas). '
                    'Pilih invoice supaya nominal terisi sisa dan '
                    'receipt tercatat untuk invoice itu.',
                    style: sub,
                  ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(
                      child: CupertinoButton(
                        color: azure.withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(14),
                        onPressed: _pilihInvoice,
                        child: const Text(
                          'Pilih Invoice Lanjutan',
                          style: TextStyle(
                              color: ink, fontWeight: FontWeight.w800),
                        ),
                      ),
                    ),
                    if (inv != null) ...[
                      const SizedBox(width: 8),
                      Expanded(
                        child: CupertinoButton(
                          color: azure.withValues(alpha: 0.06),
                          borderRadius: BorderRadius.circular(14),
                          onPressed: () =>
                              setState(() => _invoiceTerpilih = null),
                          child: const Text(
                            'Tanpa Invoice (Bebas)',
                            style: TextStyle(
                                color: ink, fontWeight: FontWeight.w700),
                          ),
                        ),
                      ),
                    ],
                  ],
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          Glass(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                kolomForm(
                  'Nama klien',
                  _klien,
                  kunci: const ValueKey('receipt-klien'),
                  placeholder: 'Contoh: PT Maju Bersama / Bapak Andi',
                ),
                kolomForm(
                  'WhatsApp klien (opsional)',
                  _wa,
                  kunci: const ValueKey('receipt-wa'),
                  placeholder: 'Contoh: 0859-3000-5544',
                  keyboard: TextInputType.phone,
                ),
                kolomForm(
                  'Nominal diterima (Rp)',
                  _nominal,
                  kunci: const ValueKey('receipt-nominal'),
                  placeholder: 'Contoh: 798700',
                  keyboard: TextInputType.number,
                ),
                const Text(
                  'Metode pembayaran',
                  style: TextStyle(
                      color: ink, fontSize: 12.5, fontWeight: FontWeight.w700),
                ),
                const SizedBox(height: 7),
                pilihanChip(
                  [for (final m in metodeReceipt) (m, m == _metode)],
                  (i) => setState(() => _metode = metodeReceipt[i]),
                ),
                const SizedBox(height: 13),
                if (_metode == 'Lainnya')
                  kolomForm(
                    'Metode bebas',
                    _metodeBebas,
                    kunci: const ValueKey('receipt-metode-bebas'),
                    placeholder: 'Contoh: Cek / Giro / Barter jasa',
                  ),
                kolomTanggalTemple(
                  context,
                  label: 'Tanggal receipt',
                  nilai: _tanggal,
                  onPilih: (d) => setState(() => _tanggal = d!),
                ),
                kolomForm(
                  'Catatan (opsional)',
                  _catatan,
                  kunci: const ValueKey('receipt-catatan'),
                  placeholder: 'Contoh: Pelunasan sewa bus 17 Des',
                  lines: 2,
                ),
              ],
            ),
          ),
          const SizedBox(height: 16),
          tombolUtama(
            _menyimpan ? 'Menyimpan…' : 'Buat Receipt',
            _menyimpan ? null : _simpan,
            warna: gold,
            teks: navy,
          ),
        ],
      ),
    );
  }
}

/// Daftar receipt + cari + ringkasan.
/// [dataAwal]/[ringkasanAwal] hanya untuk widget test (tanpa network).
class ReceiptsPage extends StatefulWidget {
  final List<Receipt>? dataAwal;
  final Map<String, dynamic>? ringkasanAwal;
  final bool tertanam;
  const ReceiptsPage(
      {super.key, this.dataAwal, this.ringkasanAwal, this.tertanam = false});
  @override
  State<ReceiptsPage> createState() => _ReceiptsPageState();
}

class _ReceiptsPageState extends State<ReceiptsPage> {
  List<Receipt> _daftar = [];
  Map<String, dynamic> _ringkasan = {};
  bool _memuat = true;
  String _error = '';
  final _cari = TextEditingController();
  Timer? _tundaCari;
  // Race pencarian/filter: hanya respons permintaan TERAKHIR yang
  // boleh menulis daftar; respons lama yang datang belakangan dibuang.
  int _urutanMuat = 0;
  // Pagination render: bangun 30 kartu dulu (RAM 4GB).
  static const _perTampil = 30;
  int _tampilSebatas = _perTampil;
  // Pagination server (page/per_page): daftar tidak mentok 50 pertama.
  int _halaman = 1, _halamanTerakhir = 1, _totalServer = 0;
  bool _memuatLagi = false;
  bool get _modeAwal => widget.dataAwal != null;

  @override
  void initState() {
    super.initState();
    if (_modeAwal) {
      _daftar = widget.dataAwal!;
      _ringkasan = widget.ringkasanAwal ?? {};
      _memuat = false;
    } else {
      _muat();
    }
  }

  @override
  void dispose() {
    _tundaCari?.cancel();
    _cari.dispose();
    super.dispose();
  }

  Future<void> _muat({bool lagi = false}) async {
    if (lagi && (_memuatLagi || _modeAwal || _halaman >= _halamanTerakhir)) {
      return;
    }
    _tundaCari?.cancel();
    final urutan = ++_urutanMuat;
    if (!lagi) _tampilSebatas = _perTampil;
    final halamanTujuan = lagi ? _halaman + 1 : 1;
    if (_modeAwal) {
      if (mounted) setState(() {});
      return;
    }
    if (mounted) {
      setState(() {
        if (lagi) {
          _memuatLagi = true;
        } else {
          _memuat = true;
        }
        _error = '';
      });
    }
    try {
      final q = Uri.encodeQueryComponent(_cari.text.trim());
      final r = await ApiClient.get('/api/receipts?q=$q&page=$halamanTujuan&per_page=50');
      final hasil = parseDaftarReceipt(r);
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => e.id).toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar.where((e) => !ada.contains(e.id)),
          ];
          _tampilSebatas += _perTampil;
        } else {
          _daftar = hasil.daftar;
        }
        _ringkasan = hasil.ringkasan;
        _halaman = hasil.halaman;
        _halamanTerakhir = hasil.halamanTerakhir;
        _totalServer = hasil.totalServer;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted || urutan != _urutanMuat) return;
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  List<Receipt> get _tampil {
    if (!_modeAwal) return _daftar;
    final q = _cari.text.trim().toLowerCase();
    return _daftar
        .where(
          (e) =>
              q.isEmpty ||
              e.clientName.toLowerCase().contains(q) ||
              e.receiptNo.toLowerCase().contains(q) ||
              e.invoiceNo.toLowerCase().contains(q),
        )
        .toList();
  }

  String get _teksRingkasan {
    final total = angkaRingkasanTemple(
        _ringkasan, ['total_count'], () => _daftar.length);
    final totalAmount = angkaRingkasanTemple(_ringkasan, ['total_amount'],
        () => _daftar.fold(0, (a, e) => a + e.amount));
    return 'Total $total receipt • Total diterima ${rp(totalAmount)}';
  }

  Future<void> _bukaForm() async {
    final tersimpan = await Navigator.push<bool>(
      context,
      CupertinoPageRoute(builder: (_) => const ReceiptFormPage()),
    );
    if (tersimpan == true && mounted) {
      await _muat();
      if (mounted) _info(context, 'Receipt tersimpan di server.');
    }
  }

  Future<void> _hapus(Receipt rc) async {
    final terhapus = await hapusTemple(
      context,
      judul: 'Hapus receipt ini?',
      isi: 'Receipt ${rc.receiptNo.isEmpty ? '' : '${rc.receiptNo} '}'
          'untuk ${rc.clientName} (${rp(rc.amount)}) akan '
          'dipindah ke Sampah (soft-delete) dan bisa dipulihkan dari '
          'menu Lainnya → Sampah. Hapus permanen hanya dari Sampah.',
      labelYa: 'Hapus Receipt',
      kunci: 'receipt-hapus-${rc.id}',
      path: '/api/receipts/${rc.id}',
      labelGagal: 'Gagal menghapus receipt',
    );
    if (terhapus && mounted) {
      await _muat();
      if (mounted) _info(context, 'Receipt ${rc.clientName} dipindah ke Sampah.');
    }
  }

  void _detail(Receipt rc) {
    lembarTemple(
      context,
      judul: rc.clientName,
      subjudul: '${rc.receiptNo.isEmpty ? 'Receipt' : rc.receiptNo}'
          '${rc.invoiceNo.isEmpty ? '' : ' • Invoice ${rc.invoiceNo}'}',
      isi: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          barisTotalTemple('Nominal diterima', rp(rc.amount), tebal: true),
          if (rc.method.isNotEmpty)
            barisTotalTemple('Metode pembayaran', rc.method),
          if (rc.receiptDate.isNotEmpty)
            barisTotalTemple(
                'Tanggal receipt', _tanggalId(rc.receiptDate)),
          if (rc.clientWhatsapp.isNotEmpty)
            barisTotalTemple('WhatsApp', rc.clientWhatsapp),
          if (rc.notes.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text('Catatan: ${rc.notes}', style: sub),
          ],
          if (rc.issuedBy.isNotEmpty)
            Text('Dibuat oleh: ${rc.issuedBy}', style: sub),
        ],
      ),
      aksi: [
        Builder(
          builder: (ctx) => Row(
            children: [
              tombolLembarTemple(
                ctx,
                'Kirim Receipt via WA',
                () => kirimWaTemple(
                  context,
                  link: rc.receiptLink,
                  nomor: rc.clientWhatsapp,
                  teks: rc.receiptText,
                  namaDokumen: 'receipt',
                ),
                warna: const Color(0xFF25D366),
                warnaTeks: const Color(0xFF04351B),
              ),
              const SizedBox(width: 8),
              tombolLembarTemple(ctx, 'Hapus Receipt', () => _hapus(rc),
                  warna: const Color(0xFFD63A55).withValues(alpha: 0.12),
                  warnaTeks: const Color(0xFFD63A55)),
            ],
          ),
        ),
        Builder(
          builder: (ctx) => Row(children: [
            tombolLembarTemple(
                ctx, 'Cetak / PDF Receipt', () => bagikanReceiptPdf(rc),
                tutupDulu: false),
          ]),
        ),
      ],
    );
  }

  Widget _kartu(Receipt rc) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      GestureDetector(
                        onTap: () => _detail(rc),
                        child: Text(
                          rc.clientName,
                          style: const TextStyle(
                              fontSize: 19,
                              fontWeight: FontWeight.w800,
                              color: ink),
                        ),
                      ),
                      const SizedBox(height: 3),
                      Text(
                        '${rc.receiptNo.isEmpty ? 'Receipt' : 'Receipt No. ${rc.receiptNo}'}'
                        '${rc.receiptDate.isEmpty ? '' : ' • ${_tanggalId(rc.receiptDate)}'}'
                        '${rc.method.isEmpty ? '' : ' • ${rc.method}'}',
                        style: sub,
                      ),
                      if (rc.invoiceNo.isNotEmpty) ...[
                        const SizedBox(height: 6),
                        badgeKategoriTemple('Invoice ${rc.invoiceNo}'),
                      ],
                    ],
                  ),
                ),
                badgeTemple('Diterima', artTeal),
              ],
            ),
            const SizedBox(height: 10),
            const Text('Nominal diterima', style: sub),
            Text(
              rp(rc.amount),
              style: const TextStyle(
                  fontSize: 22, fontWeight: FontWeight.w800, color: ink),
            ),
            const SizedBox(height: 12),
            Row(
              children: [
                aksiTemple(
                    CupertinoIcons.eye_fill, 'Detail', () => _detail(rc)),
                const SizedBox(width: 8),
                aksiTemple(
                  CupertinoIcons.doc_text_fill,
                  'Kirim WA',
                  () => kirimWaTemple(
                    context,
                    link: rc.receiptLink,
                    nomor: rc.clientWhatsapp,
                    teks: rc.receiptText,
                    namaDokumen: 'receipt',
                  ),
                ),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.printer_fill, 'Cetak / PDF',
                    () => bagikanReceiptPdf(rc)),
                const SizedBox(width: 8),
                aksiTemple(CupertinoIcons.trash_fill, 'Hapus',
                    () => _hapus(rc),
                    warna: const Color(0xFFD63A55)),
              ],
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final tampil = _tampil;
    final isi = RefreshIndicator(
      color: azure,
      onRefresh: _muat,
      child: ListView.builder(
        physics: const AlwaysScrollableScrollPhysics(),
        scrollCacheExtent: const ScrollCacheExtent.pixels(320),
        padding: const EdgeInsets.only(bottom: 40),
        itemCount: 1 +
            (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas) +
            ((tampil.length > _tampilSebatas ||
                    (!_modeAwal && _halaman < _halamanTerakhir))
                ? 1
                : 0),
        itemBuilder: (context, i) {
          if (i > (tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas)) {
            return tombolMuatLagiTemple(
                tampil.length < _tampilSebatas ? tampil.length : _tampilSebatas,
                _totalServer > tampil.length ? _totalServer : tampil.length,
                () {
                  if (tampil.length > _tampilSebatas) {
                    setState(() => _tampilSebatas += _perTampil);
                  } else {
                    _muat(lagi: true); // halaman server berikutnya
                  }
                },
                memuat: _memuatLagi);
          }
          if (i > 0) return _kartu(tampil[i - 1]);
          return Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              tombolBuatTemple('Buat Receipt', () => _bukaForm()),
              if (_memuat)
                const Padding(
                  padding: EdgeInsets.all(28),
                  child: Center(
                      child: CupertinoActivityIndicator(color: azureDeep)),
                )
              else ...[
                if (_error.isNotEmpty)
                  pesanTemple('Gagal memuat receipt: $_error\n'
                      'Tarik layar untuk mencoba lagi.'),
                ringkasanTemple(_teksRingkasan),
                cariTemple(
                  _cari,
                  'Cari nama klien / nomor receipt / nomor invoice',
                  onChanged: (_) {
                    if (_modeAwal) {
                      setState(() {});
                    } else {
                      _tundaCari?.cancel();
                      _tundaCari =
                          Timer(const Duration(milliseconds: 450), _muat);
                    }
                  },
                  onSubmitted: _muat,
                ),
                const SizedBox(height: 16),
                if (tampil.isEmpty)
                  pesanTemple(
                    _daftar.isEmpty && _error.isEmpty
                        ? 'Belum ada receipt. Ketuk Buat Receipt untuk '
                            'mencatat bukti terima pembayaran pertama — '
                            'dari Invoice Lanjutan atau bebas.'
                        : 'Tidak ada receipt yang cocok dengan '
                            'pencarian ini.',
                  ),
              ],
            ],
          );
        },
      ),
    );
    if (widget.tertanam) return isi;
    return halamanTurunan(
      context,
      'Receipts',
      'Bukti terima pembayaran dari klien, terhubung ke Invoice Lanjutan.',
      isi,
    );
  }
}

// ---------- Hub InvoiceTemple ----------

/// Hub Invoice Advance ala InvoiceTemple: tab Invoice (Advance lama),
/// Estimates, Purchase Orders, Inventory, Receipts. Tab dimuat malas
/// (baru dibangun saat pertama dibuka) dan state-nya dipertahankan,
/// ringan untuk HP RAM 4GB; tetapi tab yang dibuka KEMBALI dimuat
/// ulang dari server supaya tidak basi lintas modul (convert estimate
/// -> Invoice, receipt -> Invoice, convert PO -> Inventory).
/// [dataInvoiceAwal] hanya untuk widget test.
class InvoiceTempleHubPage extends StatefulWidget {
  final int tabAwal;
  final List<ManualInvoice>? dataInvoiceAwal;
  final Map<String, dynamic>? ringkasanInvoiceAwal;
  const InvoiceTempleHubPage({
    super.key,
    this.tabAwal = 0,
    this.dataInvoiceAwal,
    this.ringkasanInvoiceAwal,
  });
  @override
  State<InvoiceTempleHubPage> createState() => _InvoiceTempleHubPageState();
}

class _InvoiceTempleHubPageState extends State<InvoiceTempleHubPage> {
  static const _tab = <(String, IconData)>[
    ('Invoice', Icons.receipt_long),
    ('Estimates', Icons.request_quote),
    ('Purchase Orders', Icons.shopping_cart),
    ('Inventory', Icons.inventory_2),
    ('Receipts', Icons.payments),
  ];
  int _aktif = 0;
  final _pernahDibuka = <int>{};
  final _kunciInvoice = GlobalKey<_InvoiceAdvancePageState>();
  final _kunciEstimates = GlobalKey<_EstimatesPageState>();
  final _kunciPurchaseOrders = GlobalKey<_PurchaseOrdersPageState>();
  final _kunciInventory = GlobalKey<_InventoryPageState>();
  final _kunciReceipts = GlobalKey<_ReceiptsPageState>();

  void _segarkanTab(int i) {
    // State tab lama tetap hidup (Offstage); muat ulang isinya.
    switch (i) {
      case 1:
        _kunciEstimates.currentState?._muat();
      case 2:
        _kunciPurchaseOrders.currentState?._muat();
      case 3:
        _kunciInventory.currentState?._muat();
      case 4:
        _kunciReceipts.currentState?._muat();
      default:
        _kunciInvoice.currentState?._muat();
    }
  }

  @override
  void initState() {
    super.initState();
    _aktif = widget.tabAwal < 0
        ? 0
        : (widget.tabAwal >= _tab.length ? _tab.length - 1 : widget.tabAwal);
    _pernahDibuka.add(_aktif);
  }

  Widget _halamanTab(int i) => switch (i) {
        1 => EstimatesPage(key: _kunciEstimates, tertanam: true),
        2 => PurchaseOrdersPage(
            key: _kunciPurchaseOrders, tertanam: true),
        3 => InventoryPage(key: _kunciInventory, tertanam: true),
        4 => ReceiptsPage(key: _kunciReceipts, tertanam: true),
        _ => InvoiceAdvancePage(
            key: _kunciInvoice,
            dataAwal: widget.dataInvoiceAwal,
            ringkasanAwal: widget.ringkasanInvoiceAwal,
            tertanam: true,
          ),
      };

  Widget _tombolTab(int i) {
    final aktif = _aktif == i;
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: GestureDetector(
        key: ValueKey('tab-${_tab[i].$1}'),
        onTap: () {
          final sudahPernah = _pernahDibuka.contains(i);
          setState(() {
            _aktif = i;
            _pernahDibuka.add(i);
          });
          if (sudahPernah) {
            WidgetsBinding.instance
                .addPostFrameCallback((_) => _segarkanTab(i));
          }
        },
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
          decoration: BoxDecoration(
            color: aktif ? azure : Colors.white,
            borderRadius: BorderRadius.circular(99),
            border: Border.all(color: aktif ? azure : lineSoft),
            boxShadow: [
              BoxShadow(
                color: ink.withValues(alpha: 0.05),
                blurRadius: 8,
                offset: const Offset(0, 3),
              ),
            ],
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(_tab[i].$2,
                  size: 16, color: aktif ? Colors.white : azureDeep),
              const SizedBox(width: 6),
              Text(
                _tab[i].$1,
                style: TextStyle(
                  fontSize: 13,
                  fontWeight: FontWeight.w800,
                  color: aktif ? Colors.white : ink,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      'Invoice Lanjutan',
      'Invoice, estimate, purchase order, inventory, dan receipt '
          'dalam satu tempat ala InvoiceTemple.',
      Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Tab membungkus (bukan geser horizontal) supaya Estimates /
          // Purchase Orders / Inventory / Receipts langsung terlihat
          // di layar sempit.
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 2, 18, 12),
            child: Wrap(
              spacing: 0,
              runSpacing: 8,
              children: [for (var i = 0; i < _tab.length; i++) _tombolTab(i)],
            ),
          ),
          Expanded(
            child: Stack(
              children: [
                for (final i in _pernahDibuka)
                  Positioned.fill(
                    child: Offstage(
                      offstage: _aktif != i,
                      child: _halamanTab(i),
                    ),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class ReminderPage extends StatefulWidget {
  const ReminderPage({super.key});
  @override
  State<ReminderPage> createState() => _ReminderPageState();
}
class _ReminderPageState extends State<ReminderPage> {
  @override
  Widget build(BuildContext context) {
    final belum = liveReminder
        .where((r) => !r.peserta.refund && r.peserta.sisaBayar > 0 &&
            r.daysLeft >= 0 && r.daysLeft <= 5)
        .toList();
    return refreshable(context, ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      scrollCacheExtent: const ScrollCacheExtent.pixels(320),
      padding: const EdgeInsets.only(bottom: 120),
      itemCount: belum.length + 2,
      itemBuilder: (context, idx) {
        if (idx == 0) {
          return Column(children: [
            pageHeader(context, 'Reminder', 'Belum lunas H-5 keberangkatan'),
            const SizedBox(height: 10),
          ]);
        }
        if (idx == belum.length + 1) {
          return Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
            child: Text(belum.isEmpty
                ? 'Tidak ada peserta belum lunas pada keberangkatan H-5.'
                : 'Tagih berurutan dari yang paling dekat keberangkatannya.',
                style: sub));
        }
        final r = belum[idx - 1];
        final p = r.peserta;
        final dekat = r.daysLeft <= 2;
        return Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Row(children: [
            Container(width: 52, height: 52, alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle,
                  color: (dekat ? const Color(0xFFD63A55) : gold).withValues(alpha: 0.25),
                  border: Border.all(color: dekat ? const Color(0xFFD63A55) : goldText)),
              child: Text(r.bucket,
                  style: TextStyle(fontWeight: FontWeight.w800,
                      color: dekat ? const Color(0xFFD63A55) : gold))),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(p.nama, style: cardTitle),
              Text('${p.tripNama}${p.tripTanggal.isEmpty ? '' : ' • ${p.tripTanggal}'}\n'
                  'Sisa ${rp(p.sisaBayar)} • ${p.status}', style: sub),
            ])),
            CupertinoButton(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 13),
              color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                final terbuka = await bukaWaDenganFallback(
                    link: r.billingLink,
                    nomor: p.wa,
                    teks: 'Halo Kak ${p.nama}, kami dari Barokah Tour Indonesia. '
                    'Keberangkatan ${p.tripNama} tinggal ${r.daysLeft} hari lagi (${r.bucket})'
                    '${p.tripTanggal.isEmpty ? '' : ' pada ${p.tripTanggal}'}. '
                    'Mengingatkan sisa pembayaran ${rp(p.sisaBayar)}. '
                    'Mohon konfirmasi setelah transfer ya Kak. Terima kasih');
                if (!terbuka && context.mounted) {
                  _info(context, 'Tidak bisa membuka WhatsApp.');
                }
              },
              child: const Text('Tagih WA', style: TextStyle(color: Color(0xFF04351B), fontWeight: FontWeight.w800, fontSize: 13))),
          ])));
      },
    ), () { if (mounted) setState(() {}); });
  }
}

// ---------- Denah Duduk (sama seperti contoh denah Barokah) ----------
// Preset bus besar 50 / medium 33 / Hiace 15 / Elf 19 / custom 1-100,
// klik kursi untuk pilih peserta/nama manual/warna rombongan/label nomor,
// tukar kursi, isi otomatis, bagikan teks WA. Tersambung ke API seat-map
// di server live.
class KursiIsi {
  String nama; Color warna; String label; int participantId;
  KursiIsi(this.nama, this.warna, [this.label = '', this.participantId = 0]);
}
const paletKursi = [
  Color(0xFFFFE699), Color(0xFFC6EFCE), Color(0xFFF8BBD0), Color(0xFFD1C4E9),
  Color(0xFFBBDEFB), Color(0xFFFFCC80), Color(0xFFB2DFDB), Color(0xFFF0F4C3),
  Color(0xFFFFCDD2), Color(0xFFD7CCC8), Color(0xFFC5CAE9), Color(0xFFDCEDC8),
];
/// Layout denah yang aman dirender/dikirim: total 1-100, kiri/kanan
/// 0-6 dengan minimal satu sisi terisi, baris belakang 0-12 dan tidak
/// melebihi total. Layout server yang rusak (negatif/raksasa) di-clamp,
/// bukan menghasilkan kursi nomor negatif (audit 43).
({int total, int kiri, int kanan, int belakang}) layoutDenahAman({
  required int total,
  required int kiri,
  required int kanan,
  required int belakang,
}) {
  final t = total.clamp(1, 100);
  var l = kiri.clamp(0, 6);
  var r = kanan.clamp(0, 6);
  if (l + r < 1) l = 1;
  final b = belakang.clamp(0, t > 12 ? 12 : t);
  return (total: t, kiri: l, kanan: r, belakang: b);
}

class DenahPage extends StatefulWidget {
  final Trip trip;
  final Peserta? pilihUntuk;
  const DenahPage({super.key, this.pilihUntuk, this.trip = const Trip('Belum ada trip', '', 'Barokah Tour Indonesia', 0, 50, 0, 0)});
  @override
  State<DenahPage> createState() => _DenahPageState();
}
class _DenahPageState extends State<DenahPage> {
  int total = 50, kiri = 2, kanan = 2, belakang = 6;
  String preset = 'Bus Besar 50';
  int? tukarDari;
  final terpilih = <int>{};
  bool tabelKanan = false, tampilFasilitas = true;
  // Layout Custom/stepper yang belum tersimpan ke server ditandai
  // jujur di layar (audit 44), bukan tampil seolah sudah tersimpan.
  bool _layoutBelumTersimpan = false;
  // Snapshot tampilan/data SEBELUM pengecilan (shrink) Custom pertama
  // yang belum tersimpan. Stepper Custom langsung memotong isi kursi
  // di luar total baru; bila admin membatalkan konfirmasi shrink saat
  // Simpan Layout, snapshot ini dipulihkan utuh (bukan tampilan
  // terpotong yang tertinggal). Dibersihkan setelah layout tersimpan
  // / denah dimuat ulang dari server.
  ({
    String preset,
    int total,
    int kiri,
    int kanan,
    int belakang,
    bool belumTersimpan,
    Map<int, KursiIsi> isi,
    Set<int> terpilih,
  })? _sebelumShrinkCustom;
  String judul = 'DENAH DUDUK', labelDashboard = 'DASHBOARD';
  String labelCoDriver = 'CO DRIVER', labelTl = 'TL', labelDriver = 'DRIVER';
  static const _presetKey = <String, String>{
    'Bus Besar 50': 'bus_besar', 'Bus Medium 33': 'bus_medium',
    'Hiace 15': 'hiace', 'Elf 19': 'elf', 'Custom': 'custom',
  };
  // Judul trip + tanggal/kapan + fasilitas: teks bebas, bisa di-custom admin.
  late String judulTrip1, judulTrip2, teksTanggal;
  String fasilitas = ''; // hanya dari server, tidak dikarang
  final isi = <int, KursiIsi>{};
  static const presets = <String, (int, int, int, int)>{
    'Bus Besar 50': (50, 2, 2, 6),
    'Bus Medium 33': (33, 2, 2, 5),
    'Hiace 15': (15, 2, 1, 3),
    'Elf 19': (19, 2, 1, 4),
    'Custom': (50, 2, 2, 6),
  };
  @override
  void initState() {
    super.initState();
    // Default denah mengikuti kuota trip (bukan selalu Bus Besar 50);
    // data seat-map server, bila ada, menimpa nilai awal ini.
    final kuota = widget.trip.kuota;
    if (kuota > 0) {
      total = kuota > 100 ? 100 : kuota;
      final cocok = presets.entries
          .where((e) => e.key != 'Custom' && e.value.$1 == total)
          .firstOrNull;
      if (cocok != null) {
        preset = cocok.key;
        kiri = cocok.value.$2;
        kanan = cocok.value.$3;
        belakang = cocok.value.$4;
      } else {
        preset = 'Custom';
        kiri = 2;
        kanan = 2;
        belakang = total > 10 ? 6 : (total > 4 ? 2 : 0);
      }
    }
    final kata = widget.trip.nama.split(' ');
    judulTrip1 = kata.take(2).join(' ');
    judulTrip2 = kata.skip(2).join(' ');
    teksTanggal = widget.trip.tanggal;
    for (final peserta in livePeserta.where((e) => e.tripId == widget.trip.id && !e.refund)) {
      for (final no in peserta.kursi) {
        if (no < 1 || no > total) continue;
        isi[no] = KursiIsi(peserta.nama, paletKursi[peserta.id % paletKursi.length], '', peserta.id);
      }
    }
    if (widget.trip.id > 0) _muatDenahServer();
    final p = widget.pilihUntuk;
    if (p != null) {
      terpilih.addAll(p.kursi.where((no) => no >= 1 && no <= total));
      for (var i = 0; i < p.kursi.length; i++) {
        if (p.kursi[i] < 1 || p.kursi[i] > total) continue;
        isi[p.kursi[i]] = KursiIsi(i == 0 ? p.nama : '${p.nama} (${i + 1})', paletKursi[5]);
      }
    }
  }
  Future<void> _muatDenahServer() async {
    try {
      final r = await ApiClient.get('/api/trips/${widget.trip.id}/seat-map');
      final d = r is Map ? Map<String, dynamic>.from(r['data'] as Map? ?? const {}) : <String, dynamic>{};
      if (!mounted || d.isEmpty) return;
      setState(() {
        final aman = layoutDenahAman(
          total: _angka(d['total_seats']) > 0
              ? _angka(d['total_seats'])
              : total,
          kiri: _angka(d['seats_left']),
          kanan: _angka(d['seats_right']),
          belakang: _angka(d['back_row_seats']),
        );
        total = aman.total;
        kiri = aman.kiri;
        kanan = aman.kanan;
        belakang = aman.belakang;
        _layoutBelumTersimpan = false;
        _sebelumShrinkCustom = null;
        judul = _teks(d['custom_title']).isEmpty ? judul : _teks(d['custom_title']);
        if (_teks(d['trip_title_line1']).isNotEmpty) {
          judulTrip1 = _teks(d['trip_title_line1']);
        }
        if (_teks(d['trip_title_line2']).isNotEmpty) {
          judulTrip2 = _teks(d['trip_title_line2']);
        }
        if (_teks(d['trip_date_text']).isNotEmpty) {
          teksTanggal = _teks(d['trip_date_text']);
        }
        final f = d['facilities'];
        fasilitas = f is List
            ? f.map(_teks).where((e) => e.trim().isNotEmpty).join('\n')
            : _teks(f);
        tabelKanan = _teks(d['table_position']) == 'right';
        tampilFasilitas = d['show_facilities'] != false;
        labelDashboard = _teks(d['dashboard_label']).isEmpty ? labelDashboard : _teks(d['dashboard_label']);
        labelCoDriver = _teks(d['co_driver_label']).isEmpty ? labelCoDriver : _teks(d['co_driver_label']);
        labelTl = _teks(d['tl_label']).isEmpty ? labelTl : _teks(d['tl_label']);
        labelDriver = _teks(d['driver_label']).isEmpty ? labelDriver : _teks(d['driver_label']);
        final pk = _teks(d['preset']);
        for (final e in _presetKey.entries) {
          if (e.value == pk) preset = e.key;
        }
        isi.clear();
        for (final raw in _daftar(d['seats'])) {
          if (raw is! Map) continue;
          final hex = _teks(raw['color']).replaceAll('#', '');
          final warna = int.tryParse(hex, radix: 16);
          final pid = _angka(raw['participant_id']);
          if (pid > 0 && livePeserta.any((e) => e.id == pid && e.refund)) continue;
          final nomorKursi = _angka(raw['seat_number']);
          if (nomorKursi < 1 || nomorKursi > total) continue;
          isi[nomorKursi] = KursiIsi(
            _teks(raw['occupant_name']),
            warna == null ? paletKursi.first : Color(0xFF000000 | warna),
            _teks(raw['label']) == '${_angka(raw['seat_number'])}' ? '' : _teks(raw['label']),
            _angka(raw['participant_id']),
          );
        }
        final p = widget.pilihUntuk;
        if (p != null) {
          terpilih
            ..clear()
            ..addAll(p.kursi.where((no) => no >= 1 && no <= total));
        }
      });
    } catch (e) {
      if (mounted) _info(context, 'Denah server gagal dimuat: $e');
    }
  }
  String _hex(Color c) => '#${c.toARGB32().toRadixString(16).padLeft(8, '0').substring(2).toUpperCase()}';
  // Baris kursi kiri-ke-kanan; penomoran kanan ke kiri seperti contoh,
  // baris belakang menyambung penuh (45-50 tampil 50..45).
  List<(bool, List<int>, List<int>)> baris() {
    final aman = layoutDenahAman(
        total: total, kiri: kiri, kanan: kanan, belakang: belakang);
    final perBaris = aman.kiri + aman.kanan;
    final reguler = aman.total - aman.belakang;
    final hasil = <(bool, List<int>, List<int>)>[];
    for (var mulai = 1; mulai <= reguler; mulai += perBaris) {
      final akhir = mulai + perBaris - 1 > reguler ? reguler : mulai + perBaris - 1;
      final visual = [for (var n = akhir; n >= mulai; n--) n];
      hasil.add(
          (false, visual.take(aman.kiri).toList(), visual.skip(aman.kiri).toList()));
    }
    if (aman.belakang > 0) {
      hasil.add(
          (true, [for (var n = aman.total; n > reguler; n--) n], const []));
    }
    return hasil;
  }
  Map<int, KursiIsi> _salinIsiDenah() => {
        for (final e in isi.entries)
          e.key: KursiIsi(
              e.value.nama, e.value.warna, e.value.label, e.value.participantId),
      };

  /// Pulihkan tampilan/data persis sebelum shrink Custom.
  void _pulihkanSebelumShrinkCustom() {
    final s = _sebelumShrinkCustom;
    if (s == null) return;
    _sebelumShrinkCustom = null;
    setState(() {
      preset = s.preset;
      total = s.total;
      kiri = s.kiri;
      kanan = s.kanan;
      belakang = s.belakang;
      _layoutBelumTersimpan = s.belumTersimpan;
      isi
        ..clear()
        ..addAll(s.isi);
      terpilih
        ..clear()
        ..addAll(s.terpilih);
    });
  }

  void pakaiPreset(String nama) {
    final p = presets[nama]!;
    // Snapshot untuk rollback: bila server menolak/gagal, denah kembali
    // persis seperti sebelum preset dipilih (termasuk kursi terpotong).
    final presetLama = preset;
    final totalLama = total, kiriLama = kiri, kananLama = kanan;
    final belakangLama = belakang;
    final isiLama = Map<int, KursiIsi>.of(isi);
    setState(() {
      preset = nama;
      if (nama != 'Custom') { total = p.$1; kiri = p.$2; kanan = p.$3; belakang = p.$4; }
      if (nama == 'Custom') _layoutBelumTersimpan = true;
      isi.removeWhere((no, _) => no < 1 || no > total);
    });
    if (nama != 'Custom') {
      _simpanLayout(diam: true, rollback: () {
        setState(() {
          preset = presetLama;
          total = totalLama;
          kiri = kiriLama;
          kanan = kananLama;
          belakang = belakangLama;
          isi
            ..clear()
            ..addAll(isiLama);
        });
      });
    }
  }
  /// Simpan layout denah ke API (PUT /api/trips/{id}/seat-map), bukan
  /// lokal saja. Bila server gagal, [rollback] mengembalikan tampilan
  /// ke keadaan sebelum perubahan (preset/chip tidak berbohong).
  Future<void> _simpanLayout(
      {bool diam = false, void Function()? rollback}) async {
    if (aksiSedangBerjalan('denah-layout-${widget.trip.id}')) {
      rollback?.call();
      if (mounted) {
        _info(context,
            'Penyimpanan layout lain masih berjalan, perubahan ini '
            'dikembalikan seperti sebelumnya. Coba lagi sebentar.');
      }
      return;
    }
    // Clamp sebelum kirim: layout Custom tidak pernah mengirim
    // total/kiri/kanan/belakang di luar batas aman.
    final aman = layoutDenahAman(
        total: total, kiri: kiri, kanan: kanan, belakang: belakang);
    setState(() {
      total = aman.total;
      kiri = aman.kiri;
      kanan = aman.kanan;
      belakang = aman.belakang;
      isi.removeWhere((no, _) => no < 1 || no > total);
    });
    if (widget.trip.id <= 0) {
      setState(() => _layoutBelumTersimpan = true);
      if (!diam) {
        _info(context,
            'Denah ini belum terhubung ke trip, tampilan hanya '
            'lokal dan BELUM tersimpan. Buka denah dari kartu trip '
            'untuk menyimpan ke server.');
      }
      return;
    }
    _aksiBerjalan.add('denah-layout-${widget.trip.id}');
    final body = <String, dynamic>{
      'preset': _presetKey[preset] ?? 'custom',
      'total_seats': total,
      'seats_left': kiri,
      'seats_right': kanan,
      'back_row_seats': belakang,
      'custom_title': judul,
      'custom_trip_title': judulTrip1.isEmpty ? null : judulTrip1,
      'custom_trip_subtitle': judulTrip2.isEmpty ? null : judulTrip2,
      'custom_date_text': teksTanggal.isEmpty ? null : teksTanggal,
      'table_position': tabelKanan ? 'right' : 'below',
      'show_facilities': tampilFasilitas,
      'facilities': fasilitas,
      'dashboard_label': labelDashboard,
      'co_driver_label': labelCoDriver,
      'tl_label': labelTl,
      'driver_label': labelDriver,
    };
    final lingkupIdem = 'denah-layout-${widget.trip.id}';
    Future<void> kirimLayout(Map<String, dynamic> bodyKirim) async {
      // Body beda (mis. + confirm_shrink) = kunci idempotency beda;
      // klaim request 422 pertama juga dilepas server, jadi kirim
      // ulang terkonfirmasi tidak kena replay/konflik kunci.
      final kunciIdem = kunciIdempotencyStabil(lingkupIdem, bodyKirim);
      await ApiClient.put('/api/trips/${widget.trip.id}/seat-map',
          {...bodyKirim, 'idempotency_key': kunciIdem},
          idempotencyKey: kunciIdem);
      lupakanKunciIdempotency(lingkupIdem, bodyKirim);
    }

    void gagalSimpan(Object e) {
      if (!mounted) return;
      if (rollback != null) {
        rollback.call();
        _info(context,
            'Layout denah gagal disimpan ke server, tampilan '
            'dikembalikan seperti sebelumnya: $e');
      } else {
        // Tanpa snapshot rollback (mis. Simpan Layout manual):
        // tandai belum tersimpan, jangan klaim tersimpan.
        setState(() => _layoutBelumTersimpan = true);
        _info(context,
            'Layout denah BELUM tersimpan ke server: $e. '
            'Ketuk Simpan Layout untuk mencoba lagi.');
      }
    }

    void batalSimpan() {
      if (!mounted) return;
      if (rollback != null) {
        rollback.call();
        _info(context,
            'Layout denah tidak jadi dikecilkan, tampilan '
            'dikembalikan seperti sebelumnya.');
      } else if (_sebelumShrinkCustom != null) {
        // Simpan manual layout Custom hasil shrink: batal berarti
        // tampilan/data kembali persis sebelum shrink (total, sisi,
        // isi kursi terpotong, pilihan kursi), bukan tertinggal
        // terpotong dengan label belum tersimpan.
        _pulihkanSebelumShrinkCustom();
        _info(context,
            'Layout denah tidak jadi dikecilkan, tampilan '
            'dikembalikan seperti sebelum pengecilan.');
      } else {
        setState(() => _layoutBelumTersimpan = true);
        _info(context,
            'Layout denah BELUM tersimpan ke server: pengecilan '
            'denah dibatalkan. Ketuk Simpan Layout untuk mencoba lagi.');
      }
    }

    try {
      try {
        await kirimLayout(body);
      } on ApiException catch (e) {
        // Mengecilkan denah yang mengosongkan kursi terisi ditolak
        // 422 (errors.total_seats + confirm_shrink): tanya admin
        // dulu, lalu kirim ulang body yang sama + flag konfirmasi.
        if (!e.perluKonfirmasiShrink || !mounted) rethrow;
        final yakin = await konfirmasi(
          context,
          'Kecilkan denah?',
          e.pesanKonfirmasi('total_seats', 'confirm_shrink'),
          labelYa: 'Ya, Kecilkan',
        );
        if (!yakin) {
          batalSimpan();
          return;
        }
        await kirimLayout({...body, 'confirm_shrink': true});
        lupakanKunciIdempotency(lingkupIdem, body);
      }
      // Tersimpan (termasuk shrink yang dikonfirmasi): snapshot
      // sebelum shrink tidak lagi berlaku.
      _sebelumShrinkCustom = null;
      if (mounted) setState(() => _layoutBelumTersimpan = false);
      await _muatDenahServer();
      if (!diam && mounted) _info(context, 'Layout denah tersimpan di server.');
    } catch (e) {
      gagalSimpan(e);
    } finally {
      _aksiBerjalan.remove('denah-layout-${widget.trip.id}');
    }
  }
  Future<void> isiOtomatis() async {
    if (aksiSedangBerjalan('denah-autofill-${widget.trip.id}')) return;
    _aksiBerjalan.add('denah-autofill-${widget.trip.id}');
    try {
    if (widget.trip.id > 0) {
      try {
        final kunciIdem = kunciIdempotencyStabil(
            'denah-autofill-${widget.trip.id}', 'auto-fill');
        await ApiClient.post(
            '/api/trips/${widget.trip.id}/seat-map/auto-fill',
            {'idempotency_key': kunciIdem},
            idempotencyKey: kunciIdem);
        lupakanKunciIdempotency(
            'denah-autofill-${widget.trip.id}', 'auto-fill');
        await _muatDenahServer();
        await muatDataLive(hanya: {'peserta'});
      } catch (e) {
        if (mounted) _info(context, 'Isi otomatis gagal: $e');
      }
      return;
    }
    final kosong = [for (var n = 1; n <= total; n++) if (!isi.containsKey(n)) n];
    var terisi = 0;
    final kandidat = livePeserta.where((e) => !e.refund &&
        (widget.trip.id <= 0 || e.tripId == widget.trip.id)).toList();
    for (var i = 0; i < kandidat.length && kosong.isNotEmpty; i++) {
      final p = kandidat[i];
      for (var j = 0; j < p.jumlah && kosong.isNotEmpty; j++) {
        isi[kosong.removeAt(0)] = KursiIsi(j == 0 ? p.nama : '${p.nama} (${j + 1})',
            paletKursi[i % paletKursi.length]);
        terisi++;
      }
    }
    setState(() {});
    _info(context, terisi > 0 ? '$terisi kursi terisi otomatis dari data manifest.' : 'Tidak ada kursi kosong.');
    } finally {
      _aksiBerjalan.remove('denah-autofill-${widget.trip.id}');
    }
  }
  Widget _chipLayout(String label, VoidCallback onTap) => GestureDetector(onTap: onTap,
    child: Container(padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
      decoration: BoxDecoration(color: azure.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: lineSoft)),
      child: Text(label, style: const TextStyle(color: ink, fontSize: 12, fontWeight: FontWeight.w700))));
  Future<void> _editJudul() async {
    final cJudul = TextEditingController(text: judul);
    final cTrip1 = TextEditingController(text: judulTrip1);
    final cTrip2 = TextEditingController(text: judulTrip2);
    final cTanggal = TextEditingController(text: teksTanggal);
    final cFasilitas = TextEditingController(text: fasilitas);
    final cDash = TextEditingController(text: labelDashboard);
    final cCoDriver = TextEditingController(text: labelCoDriver);
    final cTl = TextEditingController(text: labelTl);
    final cDriver = TextEditingController(text: labelDriver);
    Widget isian(TextEditingController c, String placeholder, {int baris = 1}) => Padding(
      padding: const EdgeInsets.only(top: 8),
      child: CupertinoTextField(controller: c, placeholder: placeholder,
        maxLines: baris, minLines: baris));
    await showCupertinoDialog<void>(context: context, builder: (ctx) => CupertinoAlertDialog(
      title: const Text('Judul Trip & Fasilitas'),
      content: SingleChildScrollView(child: Column(children: [
        isian(cJudul, 'Judul denah (DENAH DUDUK)'),
        isian(cTrip1, 'Judul trip baris oranye, cth. Open Trip'),
        isian(cTrip2, 'Judul trip baris hijau, cth. Ancol – Dufan'),
        isian(cTanggal, 'Tanggal / kapan, teks bebas'),
        isian(cFasilitas, 'Fasilitas bus, satu per baris', baris: 5),
        isian(cDash, 'Label dashboard'),
        isian(cCoDriver, 'Label CO DRIVER'),
        isian(cTl, 'Label TL'),
        isian(cDriver, 'Label DRIVER'),
        const Padding(padding: EdgeInsets.only(top: 8),
          child: Text('Fasilitas: satu per baris, tambah/hapus baris sesuka hati.',
            style: TextStyle(fontSize: 11, color: Color(0xFF5B7A8A)))),
      ])),
      actions: [
        CupertinoDialogAction(child: const Text('Batal'), onPressed: () => Navigator.pop(ctx)),
          CupertinoDialogAction(isDefaultAction: true, child: const Text('Simpan'),
          onPressed: () {
            // Snapshot judul/fasilitas/label untuk rollback jujur
            // bila server menolak (audit 44).
            final lama = (
              judul, judulTrip1, judulTrip2, teksTanggal, fasilitas,
              labelDashboard, labelCoDriver, labelTl, labelDriver,
            );
            setState(() {
            judul = cJudul.text.trim().isEmpty ? 'DENAH DUDUK' : cJudul.text.trim();
            judulTrip1 = cTrip1.text.trim();
            judulTrip2 = cTrip2.text.trim();
            teksTanggal = cTanggal.text.trim();
            fasilitas = cFasilitas.text.split('\n')
                .map((b) => b.trim()).where((b) => b.isNotEmpty).join('\n');
            labelDashboard = cDash.text.trim().isEmpty ? 'DASHBOARD' : cDash.text.trim();
            labelCoDriver = cCoDriver.text.trim().isEmpty ? 'CO DRIVER' : cCoDriver.text.trim();
            labelTl = cTl.text.trim().isEmpty ? 'TL' : cTl.text.trim();
            labelDriver = cDriver.text.trim().isEmpty ? 'DRIVER' : cDriver.text.trim();
          });
            Navigator.pop(ctx);
            _simpanLayout(diam: true, rollback: () => setState(() {
                  judul = lama.$1;
                  judulTrip1 = lama.$2;
                  judulTrip2 = lama.$3;
                  teksTanggal = lama.$4;
                  fasilitas = lama.$5;
                  labelDashboard = lama.$6;
                  labelCoDriver = lama.$7;
                  labelTl = lama.$8;
                  labelDriver = lama.$9;
                }));
          }),
      ]));
  }
  Future<void> bagikanWa() async {
    final barisTeks = isi.entries.toList()..sort((a, b) => a.key.compareTo(b.key));
    final teks = Uri.encodeComponent('*$judul*\n$judulTrip1 $judulTrip2\n$teksTanggal\n\n'
        '${barisTeks.map((e) => 'Kursi ${e.value.label.isEmpty ? e.key : e.value.label}: ${e.value.nama}').join('\n')}'
        '\n\n— Barokah Tour Indonesia');
    var terbuka = false;
    try {
      terbuka = await launchUrl(Uri.parse('https://wa.me/?text=$teks'),
          mode: LaunchMode.externalApplication);
    } catch (_) {
      terbuka = false;
    }
    if (!terbuka && mounted) {
      _info(context,
          'Tidak bisa membuka WhatsApp untuk membagikan denah. '
          'Periksa aplikasi WhatsApp di HP ini, lalu coba lagi.');
    }
  }
  Future<void> bagikanLinkDenah() async {
    await jagaSekali('share-denah-${widget.trip.id}', () async {
      if (widget.trip.id <= 0) {
        if (mounted) _info(context, 'Denah belum terhubung ke trip.');
        return;
      }
      // Selalu tanyakan server: link yang lama dapat dicabut oleh
      // admin lain atau kedaluwarsa sejak layar dibuka.
      try {
        final r = await ApiClient.get(
            '/api/trips/${widget.trip.id}/seat-map/share-link');
        final d = _peta(r is Map ? (r['data'] ?? r) : null);
        final link = _teks(d['url'] ?? d['share_url']);
        if (!mounted) return;
        if (link.isEmpty || d['share_expired'] == true) {
          _info(context, 'Link denah publik tidak aktif. Ketuk Ganti Link Denah untuk membuat link baru.');
          return;
        }
        // Server menyediakan pesan yang sesuai data denah terkini.
        final teks = _teks(d['share_text']);
        await SharePlus.instance.share(ShareParams(
            text: teks.isEmpty ? link : teks));
      } catch (e) {
        if (mounted) _info(context, 'Link denah gagal dibagikan: $e');
      }
    });
  }

  Future<void> gantiLinkDenah() async {
    if (widget.trip.id <= 0) return;
    final yakin = await konfirmasi(context, 'Ganti link denah?',
        'Link lama langsung tidak berlaku. Bagikan link baru kepada peserta setelah diganti.',
        labelYa: 'Ganti Link');
    if (!yakin || !mounted) return;
    final scope = 'denah-reset-link-${widget.trip.id}';
    await jagaSekali(scope, () async {
      try {
        final kunci = kunciIdempotencyStabil(scope, 'reset-share');
        await ApiClient.post(
            '/api/trips/${widget.trip.id}/seat-map/reset-share',
            {'idempotency_key': kunci}, idempotencyKey: kunci);
        lupakanKunciIdempotency(scope, 'reset-share');
        await _muatDenahServer();
        if (mounted) _info(context, 'Link lama dicabut. Ketuk Bagikan Link Denah untuk membagikan yang baru.');
      } catch (e) {
        if (mounted) _info(context, 'Ganti link gagal: $e');
      }
    });
  }

  Future<void> kosongkanSemuaKursi() async {
    final jumlah = isi.values.where((k) =>
        k.participantId > 0 || k.nama.trim().isNotEmpty).length;
    final yakin = await konfirmasi(
      context,
      'Kosongkan semua kursi?',
      'Semua penempatan kursi trip "${widget.trip.nama}" akan dikosongkan '
          '(terakhir terlihat $jumlah terisi). Peserta dan label kursi tidak dihapus.',
      labelYa: 'Kosongkan Semua',
    );
    if (!yakin || !mounted) return;
    await jagaSekali('kosongkan-kursi-${widget.trip.id}', () async {
      try {
        if (widget.trip.id > 0) {
          final scope = 'denah-clear-all-${widget.trip.id}';
          final kunci = kunciIdempotencyStabil(scope, 'clear-all');
          // Satu transaksi server, bukan loop DELETE yang dapat gagal
          // di tengah dan meninggalkan separuh kursi terisi.
          await ApiClient.post(
              '/api/trips/${widget.trip.id}/seat-map/clear-all',
              {'idempotency_key': kunci}, idempotencyKey: kunci);
          lupakanKunciIdempotency(scope, 'clear-all');
          await _muatDenahServer();
          if (!mounted) return;
          await segarkanSetelahSimpan(context, hanya: {'peserta'},
              pesanSukses: 'Semua kursi dikosongkan di server');
        } else {
          setState(() {
            isi.removeWhere((_, k) => k.label.isEmpty);
            for (final k in isi.values) {
              k.nama = '';
              k.participantId = 0;
              k.warna = Colors.white;
            }
            terpilih.clear();
          });
        }
        if (mounted) _info(context, 'Semua penempatan kursi sudah dikosongkan.');
      } catch (e) {
        if (mounted) _info(context, 'Gagal mengosongkan kursi: $e');
        if (widget.trip.id > 0) await _muatDenahServer();
      }
    });
  }
  void ketukKursi(int no) {
    final p = widget.pilihUntuk;
    if (p != null) {
      final penghuni = isi[no];
      final milikSendiri = terpilih.contains(no);
      if (penghuni != null && !milikSendiri) {
        _info(context, 'Kursi $no sudah dipilih ${penghuni.nama}. Pilih kursi kosong lain.');
        return;
      }
      setState(() {
        if (milikSendiri) {
          terpilih.remove(no);
        } else if (terpilih.length >= p.jumlah) {
          _info(context, 'Maksimal ${p.jumlah} kursi untuk ${p.nama}. Lepas kursi lain dulu.');
        } else {
          terpilih.add(no);
        }
      });
      return;
    }
    if (tukarDari != null && tukarDari != no) {
      final dari = tukarDari!;
      // Snapshot dua kursi untuk rollback bila server gagal: tampilan
      // tidak boleh menunjukkan tukar yang tidak tersimpan.
      final isiLama = Map<int, KursiIsi>.of(isi);
      setState(() {
        final a = isi.remove(dari), b = isi.remove(no);
        if (b != null) isi[dari] = b;
        if (a != null) isi[no] = a;
        tukarDari = null;
      });
      if (widget.trip.id > 0) {
        () async {
          final bodySwap = {'seat_a': dari, 'seat_b': no};
          final lingkupIdem = 'denah-swap-${widget.trip.id}';
          final kunciIdem = kunciIdempotencyStabil(lingkupIdem, bodySwap);
          try {
            await ApiClient.post('/api/trips/${widget.trip.id}/seat-map/swap',
                {...bodySwap, 'idempotency_key': kunciIdem},
                idempotencyKey: kunciIdem);
            lupakanKunciIdempotency(lingkupIdem, bodySwap);
          } catch (e) {
            if (mounted) {
              setState(() {
                isi
                  ..clear()
                  ..addAll(isiLama);
                tukarDari = dari;
              });
              _info(context,
                  'Tukar kursi gagal disimpan, denah dikembalikan '
                  'seperti sebelumnya: $e');
            }
            return;
          }
          // Swap tersimpan: muat ulang denah dari server agar tampilan
          // sama dengan server. Gagal reload BUKAN gagal swap.
          await _muatDenahServer();
          try {
            await muatDataLive(hanya: {'peserta'});
          } catch (_) {
            if (mounted) {
              _info(context,
                  'Tukar kursi tersimpan di server, tetapi data peserta '
                  'gagal dimuat ulang. Tarik layar untuk refresh.');
            }
          }
        }();
      }
      return;
    }
    final sekarang = isi[no];
    final namaC = TextEditingController(text: sekarang?.nama ?? '');
    final labelC = TextEditingController(text: sekarang?.label ?? '');
    var warna = sekarang?.warna ?? paletKursi.first;
    var participantId = sekarang?.participantId ?? 0;
    showModalBottomSheet<void>(
      context: context, isScrollControlled: true, backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(builder: (ctx, setSheet) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(ctx).viewInsets.bottom),
        child: Glass(radius: 28, child: Column(mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Kursi $no${sekarang != null ? ' — ${sekarang.nama}' : ' (kosong)'}', style: cardTitle),
          const SizedBox(height: 10),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final p in livePeserta.where((e) => !e.refund &&
                (widget.trip.id <= 0 || e.tripId == widget.trip.id)))
              GestureDetector(onTap: () => setSheet(() { namaC.text = p.nama; participantId = p.id; }),
                child: Container(padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 13),
                  decoration: BoxDecoration(color: azure.withValues(alpha: 0.16), borderRadius: BorderRadius.circular(99),
                      border: Border.all(color: lineSoft)),
                  child: Text(p.nama, style: const TextStyle(color: ink, fontSize: 12, fontWeight: FontWeight.w700)))),
          ]),
          const SizedBox(height: 12),
          CupertinoTextField(controller: namaC, placeholder: 'Nama di denah (peserta / manual)',
            style: const TextStyle(color: ink),
            placeholderStyle: TextStyle(color: ink.withValues(alpha: 0.55)),
            padding: const EdgeInsets.all(13),
            decoration: BoxDecoration(color: azure.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: lineSoft))),
          const SizedBox(height: 10),
          CupertinoTextField(controller: labelC, placeholder: 'Nomor tampil khusus (kosong = $no)',
            style: const TextStyle(color: ink),
            placeholderStyle: TextStyle(color: ink.withValues(alpha: 0.55)),
            padding: const EdgeInsets.all(13),
            decoration: BoxDecoration(color: azure.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: lineSoft))),
          const SizedBox(height: 12),
          Text('Warna rombongan', style: sub),
          const SizedBox(height: 6),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final c in paletKursi)
              GestureDetector(onTap: () => setSheet(() => warna = c),
                child: Container(width: 44, height: 44,
                  decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: warna == c ? const Color(0xFFF28C13) : lineSoft,
                        width: warna == c ? 3 : 1.5)))),
          ]),
          const SizedBox(height: 16),
          Row(children: [
            Expanded(child: CupertinoButton(color: azure, borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                final konteks = context;
                await jagaSekali('kursi-simpan-${widget.trip.id}-$no', () async {
                  try {
                    if (widget.trip.id > 0) {
                      if (namaC.text.trim().isEmpty && labelC.text.trim().isEmpty) {
                        await hapusDenganIdempotency('/api/trips/${widget.trip.id}/seat-map/seats/$no');
                      } else {
                        final bodyKursi = <String, dynamic>{
                          'participant_id': participantId > 0 ? participantId : null,
                          'occupant_name': namaC.text.trim(),
                          'label': labelC.text.trim().isEmpty ? null : labelC.text.trim(),
                          'color': _hex(warna),
                        };
                        final lingkupIdem =
                            'denah-kursi-${widget.trip.id}-$no';
                        Future<void> kirimKursi(
                            Map<String, dynamic> bodyKirim) async {
                          // Body beda (+ confirm_overwrite) = kunci
                          // idempotency beda untuk kiriman terkonfirmasi.
                          final kunciIdem =
                              kunciIdempotencyStabil(lingkupIdem, bodyKirim);
                          await ApiClient.put(
                              '/api/trips/${widget.trip.id}/seat-map/seats/$no',
                              {...bodyKirim, 'idempotency_key': kunciIdem},
                              idempotencyKey: kunciIdem);
                          lupakanKunciIdempotency(lingkupIdem, bodyKirim);
                        }

                        try {
                          await kirimKursi(bodyKursi);
                        } on ApiException catch (e) {
                          // Kursi sudah ditempati orang lain: backend
                          // menolak 422 (errors.seat +
                          // confirm_overwrite). Tanya admin dulu,
                          // lalu kirim ulang body sama + flag-nya.
                          if (!e.perluKonfirmasiOverwrite ||
                              !konteks.mounted) {
                            rethrow;
                          }
                          final yakin = await konfirmasi(
                            konteks,
                            'Timpa kursi $no?',
                            e.pesanKonfirmasi(
                                'seat', 'confirm_overwrite'),
                            labelYa: 'Ya, Timpa',
                          );
                          if (!yakin) {
                            if (konteks.mounted) {
                              _info(konteks,
                                  'Kursi $no tidak jadi ditimpa, '
                                  'penghuni sebelumnya tetap di kursi ini.');
                            }
                            return;
                          }
                          await kirimKursi(
                              {...bodyKursi, 'confirm_overwrite': true});
                          lupakanKunciIdempotency(lingkupIdem, bodyKursi);
                        }
                      }
                    } else {
                      setState(() {
                        if (namaC.text.trim().isEmpty && labelC.text.trim().isEmpty) {
                          isi.remove(no);
                        } else {
                          isi[no] = KursiIsi(namaC.text.trim(), warna, labelC.text.trim(), participantId);
                        }
                      });
                    }
                  } catch (e) {
                    if (konteks.mounted) _info(konteks, 'Kursi gagal disimpan: $e');
                    return;
                  }
                  if (widget.trip.id > 0) {
                    await _muatDenahServer();
                    if (konteks.mounted) {
                      await segarkanSetelahSimpan(konteks,
                          hanya: {'peserta'},
                          pesanSukses: 'Kursi $no tersimpan di server');
                    }
                  }
                  if (ctx.mounted) Navigator.pop(ctx);
                });
              },
              child: const Text('Simpan Kursi', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)))),
            const SizedBox(width: 8),
            Expanded(child: CupertinoButton(color: azure.withValues(alpha: 0.10),
              borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                await jagaSekali('kursi-kosong-${widget.trip.id}-$no', () async {
                  try {
                    if (widget.trip.id > 0) {
                      await hapusDenganIdempotency('/api/trips/${widget.trip.id}/seat-map/seats/$no');
                    } else {
                      setState(() => isi.remove(no));
                    }
                  } catch (e) {
                    if (mounted) _info(context, 'Kursi gagal dikosongkan: $e');
                    return;
                  }
                  if (widget.trip.id > 0) {
                    await _muatDenahServer();
                    if (mounted) {
                      await segarkanSetelahSimpan(context,
                          hanya: {'peserta'},
                          pesanSukses: 'Kursi $no dikosongkan di server');
                    }
                  }
                  if (ctx.mounted) Navigator.pop(ctx);
                });
              },
              child: const Text('Kosongkan', style: TextStyle(color: ink, fontWeight: FontWeight.w700)))),
          ]),
          const SizedBox(height: 8),
          SizedBox(width: double.infinity, child: CupertinoButton(
            color: gold, borderRadius: BorderRadius.circular(14),
            onPressed: () { setState(() => tukarDari = no); Navigator.pop(ctx);
              _info(context, 'Kursi $no dipilih. Ketuk kursi tujuan untuk menukar / memindah.'); },
            child: const Text('Tukar / Pindah ke Kursi Lain',
              style: TextStyle(color: navy, fontWeight: FontWeight.w700)))),
        ])))));
  }
  Widget _stepper(String label, int nilai, ValueChanged<int> ubah, int min, int maks) => Expanded(
    child: Column(children: [
      Text(label, style: sub, textAlign: TextAlign.center),
      Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        CupertinoButton(padding: const EdgeInsets.all(11), onPressed: nilai > min ? () => ubah(nilai - 1) : null,
          child: const Icon(CupertinoIcons.minus_circle_fill, color: ink, size: 22)),
        Text('$nilai', style: const TextStyle(color: ink, fontWeight: FontWeight.w800, fontSize: 16)),
        CupertinoButton(padding: const EdgeInsets.all(11), onPressed: nilai < maks ? () => ubah(nilai + 1) : null,
          child: const Icon(CupertinoIcons.plus_circle_fill, color: goldText, size: 22)),
      ]),
    ]));
  @override
  Widget build(BuildContext context) {
    final setengah = (total / 2).ceil();
    // Tabel di kanan hanya layak di layar lebar; di HP denah + tabel
    // berdampingan membuat kursi & nama kepotong, jadi ditumpuk ke bawah
    // (pengaturan tersimpan tidak diubah).
    final tabelDiKanan =
        tabelKanan && MediaQuery.sizeOf(context).width >= 600;
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(18, 8, 18, 0),
          child: Row(children: [
            CupertinoButton(padding: const EdgeInsets.all(11), onPressed: () => Navigator.pop(context),
              child: const Icon(CupertinoIcons.chevron_left, color: ink, size: 26)),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Denah Duduk', style: h1),
              Text('${widget.trip.nama} • ketuk kursi / sel tabel untuk isi nama', style: sub),
            ])),
            liveBadge(),
          ])),
        if (widget.pilihUntuk != null)
          Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
            child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Pilih Kursi untuk ${widget.pilihUntuk!.nama}', style: cardTitle),
              const SizedBox(height: 4),
              Text('${widget.pilihUntuk!.jumlah} orang • Status: ${widget.pilihUntuk!.status} • '
                  'Terpilih: ${terpilih.isEmpty ? 'belum ada' : (terpilih.toList()..sort()).join(', ')} '
                  '(${terpilih.length}/${widget.pilihUntuk!.jumlah})\n'
                  'Ketuk kursi kosong untuk memilih, ketuk lagi untuk melepas. '
                  'Kursi peserta lain tidak bisa dipilih.',
                  style: sub),
              if (widget.pilihUntuk!.dibayar <= 0) ...[
                const SizedBox(height: 8),
                Text('⚠ ${widget.pilihUntuk!.nama} belum DP — alurnya deposit dulu, baru kursi dikunci.',
                    style: const TextStyle(color: goldText, fontWeight: FontWeight.w700, fontSize: 13)),
              ],
              const SizedBox(height: 12),
              Row(children: [
                Expanded(child: CupertinoButton(color: gold, borderRadius: BorderRadius.circular(14),
                  padding: const EdgeInsets.symmetric(vertical: 11),
                  onPressed: () async {
                    final p = widget.pilihUntuk!;
                    await jagaSekali('kursi-pilih-${p.id}', () async {
                      try {
                        final bodyPilih = <String, dynamic>{
                          'seat_numbers': terpilih.toList()..sort()
                        };
                        final lingkupIdem = 'peserta-kursi-${p.id}';
                        final kunciIdem =
                            kunciIdempotencyStabil(lingkupIdem, bodyPilih);
                        await ApiClient.post('/api/participants/${p.id}/seats',
                            {...bodyPilih, 'idempotency_key': kunciIdem},
                            idempotencyKey: kunciIdem);
                        lupakanKunciIdempotency(lingkupIdem, bodyPilih);
                      } catch (e) {
                        if (context.mounted) _info(context, 'Kursi gagal disimpan: $e');
                        return;
                      }
                      if (context.mounted) {
                        await segarkanSetelahSimpan(context,
                            hanya: {'peserta'},
                            pesanSukses: 'Kursi ${p.nama} tersimpan di server');
                      }
                      if (context.mounted) Navigator.pop(context);
                    });
                  },
                  child: Text('Simpan Kursi ${widget.pilihUntuk!.nama}',
                      style: const TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
                const SizedBox(width: 8),
                Expanded(child: CupertinoButton(color: azure.withValues(alpha: 0.10),
                  borderRadius: BorderRadius.circular(14),
                  padding: const EdgeInsets.symmetric(vertical: 11),
                  onPressed: () => setState(terpilih.clear),
                  child: const Text('Lepas Semua',
                      style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13)))),
              ]),
            ]))),
        Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final nama in presets.keys)
                GestureDetector(onTap: () => pakaiPreset(nama),
                  child: Container(padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
                    decoration: BoxDecoration(
                      color: preset == nama ? azure.withValues(alpha: 0.20) : azure.withValues(alpha: 0.08),
                      borderRadius: BorderRadius.circular(99),
                      border: Border.all(color: lineSoft)),
                    child: Text(nama, style: TextStyle(color: ink, fontSize: 12, fontWeight: FontWeight.w700)))),
            ]),
            if (preset == 'Custom') ...[
              const SizedBox(height: 8),
              LayoutBuilder(builder: (context, c) {
                void ubahCustom(void Function() ubah) {
                  // Keadaan sebelum perubahan dicatat dulu: stepper
                  // yang mengecilkan total langsung memotong isi
                  // kursi di luar total baru, jadi tanpa snapshot ini
                  // batal shrink tidak bisa memulihkan apa pun.
                  final sebelum = (
                    preset: preset,
                    total: total,
                    kiri: kiri,
                    kanan: kanan,
                    belakang: belakang,
                    belumTersimpan: _layoutBelumTersimpan,
                    isi: _salinIsiDenah(),
                    terpilih: {...terpilih},
                  );
                  setState(() {
                    ubah();
                    final aman = layoutDenahAman(
                        total: total,
                        kiri: kiri,
                        kanan: kanan,
                        belakang: belakang);
                    total = aman.total;
                    kiri = aman.kiri;
                    kanan = aman.kanan;
                    belakang = aman.belakang;
                    isi.removeWhere((no, _) => no < 1 || no > total);
                    _layoutBelumTersimpan = true;
                  });
                  // Hanya shrink pertama yang belum tersimpan yang
                  // jadi acuan pulih; shrink lanjutan tidak menimpa.
                  if (total < sebelum.total) {
                    _sebelumShrinkCustom ??= sebelum;
                  }
                }
                final steppers = [
                  _stepper('Kursi 1-100', total,
                      (v) => ubahCustom(() => total = v), 1, 100),
                  _stepper('Kiri lorong', kiri,
                      (v) => ubahCustom(() => kiri = v), 0, 6),
                  _stepper('Kanan lorong', kanan,
                      (v) => ubahCustom(() => kanan = v), 0, 6),
                  _stepper('Belakang', belakang,
                      (v) => ubahCustom(() => belakang = v),
                      0, total > 12 ? 12 : total),
                ];
                if (c.maxWidth < 340) {
                  return Column(children: [
                    Row(children: [steppers[0], steppers[1]]),
                    const SizedBox(height: 8),
                    Row(children: [steppers[2], steppers[3]]),
                  ]);
                }
                return Row(children: steppers);
              }),
            ],
            const SizedBox(height: 10),
            Wrap(spacing: 8, runSpacing: 8, children: [
              _chipLayout(tabelKanan ? 'Tabel: Kanan' : 'Tabel: Bawah', () { final lama = tabelKanan; setState(() => tabelKanan = !tabelKanan); _simpanLayout(diam: true, rollback: () => setState(() => tabelKanan = lama)); }),
              _chipLayout(tampilFasilitas ? 'Fasilitas: Tampil' : 'Fasilitas: Sembunyi', () { final lama = tampilFasilitas; setState(() => tampilFasilitas = !tampilFasilitas); _simpanLayout(diam: true, rollback: () => setState(() => tampilFasilitas = lama)); }),
              _chipLayout('Simpan Layout ke Server', () => _simpanLayout()),
              _chipLayout('Judul Trip & Fasilitas', _editJudul),
            ]),
            if (_layoutBelumTersimpan)
              Padding(
                padding: const EdgeInsets.only(top: 10),
                child: Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(11),
                  decoration: BoxDecoration(
                    color: const Color(0xFFFFF3CD),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: gold),
                  ),
                  child: const Text(
                    'Layout denah ini BELUM tersimpan ke server. '
                    'Ketuk "Simpan Layout ke Server" untuk menyimpannya.',
                    style: TextStyle(color: ink, fontSize: 12.5, height: 1.4),
                  ),
                ),
              ),
            const SizedBox(height: 12),
            Row(children: [
              Expanded(child: CupertinoButton(color: gold, borderRadius: BorderRadius.circular(14),
                padding: const EdgeInsets.symmetric(vertical: 11),
                onPressed: isiOtomatis,
                child: const Text('Isi Otomatis dari Manifest',
                  style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
              const SizedBox(width: 8),
              Expanded(child: CupertinoButton(color: const Color(0xFF25D366),
                borderRadius: BorderRadius.circular(14),
                padding: const EdgeInsets.symmetric(vertical: 11),
                onPressed: bagikanWa,
                child: const Text('Bagikan via WA',
                  style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)))),
            ]),
            const SizedBox(height: 8),
            Row(children: [
              Expanded(child: CupertinoButton(color: azure.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(14),
                padding: const EdgeInsets.symmetric(vertical: 11),
                onPressed: bagikanLinkDenah,
                child: const Text('Bagikan Link Denah',
                  style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13)))),
              const SizedBox(width: 8),
              Expanded(child: CupertinoButton(
                color: const Color(0xFFD63A55).withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(14),
                padding: const EdgeInsets.symmetric(vertical: 11),
                onPressed: kosongkanSemuaKursi,
                child: const Text('Kosongkan Semua Kursi',
                  style: TextStyle(color: Color(0xFFD63A55), fontWeight: FontWeight.w700, fontSize: 13)))),
            ]),
            if (widget.trip.id > 0) ...[
              const SizedBox(height: 8),
              SizedBox(
                width: double.infinity,
                child: CupertinoButton(
                  color: azure.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(14),
                  onPressed: gantiLinkDenah,
                  child: const Text('Ganti Link Denah',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13)),
                ),
              ),
            ],
            if (widget.trip.id <= 0)
              Padding(padding: const EdgeInsets.only(top: 10),
                child: Text('Denah ini belum terhubung ke trip. Buka denah dari '
                    'kartu trip / menu Lainnya dan pilih trip asli agar kursi '
                    'terisi terlihat dan tersimpan.', style: sub)),
            if (tukarDari != null) Padding(padding: const EdgeInsets.only(top: 10),
              child: Text('Menukar kursi $tukarDari — ketuk kursi tujuan.',
                style: const TextStyle(color: goldText, fontWeight: FontWeight.w700, fontSize: 13))),
          ]))),
        // Lembar denah putih seperti foto contoh.
        Padding(padding: const EdgeInsets.fromLTRB(14, 16, 14, 0),
          child: Container(
            padding: const EdgeInsets.fromLTRB(16, 18, 16, 20),
            decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(8),
              boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.25), blurRadius: 18, offset: const Offset(0, 8))]),
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Flexible(child: Text(judul, style: const TextStyle(color: Color(0xFF00A3E0),
                  fontSize: 25, fontWeight: FontWeight.w800))),
                const SizedBox(width: 10),
                Container(width: 2, height: 44, color: const Color(0xFF9FD8F5)),
                const SizedBox(width: 10),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  if (judulTrip1.isNotEmpty) Text(judulTrip1,
                    style: const TextStyle(color: Color(0xFFF28C13), fontWeight: FontWeight.w700, fontSize: 14)),
                  if (judulTrip2.isNotEmpty) Text(judulTrip2,
                    style: const TextStyle(color: Color(0xFF3D9B35), fontWeight: FontWeight.w700, fontSize: 14)),
                  if (teksTanggal.isNotEmpty) Text(teksTanggal,
                    style: const TextStyle(color: Color(0xFF5B7A8A), fontSize: 11)),
                ])),
              ]),
              const SizedBox(height: 14),
              if (tabelKanan && !tabelDiKanan)
                const Padding(
                  padding: EdgeInsets.only(bottom: 10),
                  child: Text(
                      'Di layar sempit tabel nama ditampilkan di bawah denah '
                      'agar terbaca. Pengaturan Tabel: Kanan tetap tersimpan '
                      'untuk layar lebar.',
                      style: TextStyle(
                          color: Color(0xFF5B7A8A), fontSize: 11.5, height: 1.4)),
                ),
              if (tabelDiKanan) Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(flex: 5, child: Container(
                padding: const EdgeInsets.fromLTRB(10, 10, 10, 12),
                decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
                child: Column(children: [
                  Container(width: double.infinity, padding: const EdgeInsets.symmetric(vertical: 3),
                    decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
                    child: Text(labelDashboard, textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, letterSpacing: 2, color: navy))),
                  const SizedBox(height: 10),
                  Row(children: [
                    _kotakDepan(labelCoDriver, 5), const SizedBox(width: 8),
                    _kotakDepan(labelTl, 3), const SizedBox(width: 8),
                    _kotakDepan(labelDriver, 5),
                  ]),
                  const SizedBox(height: 12),
                  for (final r in baris()) Padding(
                    padding: EdgeInsets.only(bottom: 8, top: r.$1 ? 8 : 0),
                    child: Row(children: [
                      Expanded(flex: r.$1 ? 1 : kiri, child: Row(children: [
                        for (final no in r.$2) _kursi(no),
                      ])),
                      if (!r.$1) ...[
                        const Spacer(flex: 1),
                        Expanded(flex: kanan, child: Row(children: [
                          for (final no in r.$3) _kursi(no),
                        ])),
                      ],
                    ])),
                ]))),
                const SizedBox(width: 12),
                Expanded(flex: 6, child: Table(border: TableBorder.all(color: const Color(0xFF7FB8D8)),
                columnWidths: const {0: FixedColumnWidth(36), 2: FixedColumnWidth(36)},
                children: [
                  TableRow(decoration: const BoxDecoration(color: Color(0xFF00A3E0)), children: [
                    for (final h in ['NO', 'NAMA', 'NO', 'NAMA'])
                      Padding(padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
                        child: Text(h, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
                  ]),
                  for (var i = 1; i <= setengah; i++) TableRow(children: [
                    _selNo(i), _selNama(i),
                    if (i + setengah <= total) _selNo(i + setengah) else const SizedBox(height: 26),
                    if (i + setengah <= total) _selNama(i + setengah) else const SizedBox(height: 26),
                  ]),
                ])),
              ]) else ...[
                Container(
                padding: const EdgeInsets.fromLTRB(10, 10, 10, 12),
                decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
                child: Column(children: [
                  Container(width: double.infinity, padding: const EdgeInsets.symmetric(vertical: 3),
                    decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
                    child: Text(labelDashboard, textAlign: TextAlign.center,
                      style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, letterSpacing: 2, color: navy))),
                  const SizedBox(height: 10),
                  Row(children: [
                    _kotakDepan(labelCoDriver, 5), const SizedBox(width: 8),
                    _kotakDepan(labelTl, 3), const SizedBox(width: 8),
                    _kotakDepan(labelDriver, 5),
                  ]),
                  const SizedBox(height: 12),
                  for (final r in baris()) Padding(
                    padding: EdgeInsets.only(bottom: 8, top: r.$1 ? 8 : 0),
                    child: Row(children: [
                      Expanded(flex: r.$1 ? 1 : kiri, child: Row(children: [
                        for (final no in r.$2) _kursi(no),
                      ])),
                      if (!r.$1) ...[
                        const Spacer(flex: 1),
                        Expanded(flex: kanan, child: Row(children: [
                          for (final no in r.$3) _kursi(no),
                        ])),
                      ],
                    ])),
                ])),
                const SizedBox(height: 16),
                Table(border: TableBorder.all(color: const Color(0xFF7FB8D8)),
                columnWidths: const {0: FixedColumnWidth(36), 2: FixedColumnWidth(36)},
                children: [
                  TableRow(decoration: const BoxDecoration(color: Color(0xFF00A3E0)), children: [
                    for (final h in ['NO', 'NAMA', 'NO', 'NAMA'])
                      Padding(padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 5),
                        child: Text(h, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
                  ]),
                  for (var i = 1; i <= setengah; i++) TableRow(children: [
                    _selNo(i), _selNama(i),
                    if (i + setengah <= total) _selNo(i + setengah) else const SizedBox(height: 26),
                    if (i + setengah <= total) _selNama(i + setengah) else const SizedBox(height: 26),
                  ]),
                ]),
              const SizedBox(height: 16),
              ],
              if (tampilFasilitas && fasilitas.isNotEmpty) ...[const SizedBox(height: 16),
                Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  const Text('FASILITAS BUS :', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13, color: navy)),
                  const SizedBox(height: 4),
                  Text(fasilitas.split('\n').map((b) => '• $b').join('\n'),
                    style: const TextStyle(fontSize: 13, height: 1.45, color: navy)),
                ])),
              ])],
            ]))),
      ])),
    );
  }
  Widget _kotakDepan(String label, int flex) => Expanded(flex: flex,
    child: Container(padding: const EdgeInsets.symmetric(horizontal: 2, vertical: 10),
      decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
      child: FittedBox(fit: BoxFit.scaleDown,
        child: Text(label, maxLines: 1, textAlign: TextAlign.center,
          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 12, color: navy)))));
  Widget _kursi(int no) {
    final k = isi[no];
    final dipilih = terpilih.contains(no);
    final ditukar = tukarDari == no;
    final label = k != null && k.label.isNotEmpty ? k.label : '$no';
    return Expanded(child: GestureDetector(
      key: ValueKey('kursi-$no'),
      behavior: HitTestBehavior.opaque,
      onTap: () => ketukKursi(no),
      child: Semantics(
        button: true,
        label: 'Kursi $no${k != null && k.nama.isNotEmpty ? ', ${k.nama}' : ', kosong'}'
            '${dipilih ? ', terpilih' : ''}${ditukar ? ', akan ditukar' : ''}',
        child: Container(
          constraints: const BoxConstraints(minHeight: 44),
          padding: const EdgeInsets.symmetric(vertical: 7),
          decoration: BoxDecoration(
            color: dipilih ? gold : (ditukar ? const Color(0xFFFFE0B2) : (k?.warna ?? Colors.white)),
            border: Border.all(
                color: (ditukar || dipilih)
                    ? const Color(0xFFF28C13) : const Color(0xFF5B7A8A),
                width: (ditukar || dipilih) ? 3 : 1.2),
            boxShadow: (ditukar || dipilih)
                ? const [BoxShadow(color: Color(0x66F28C13), blurRadius: 6, spreadRadius: 1)]
                : null),
          child: FittedBox(fit: BoxFit.scaleDown,
            child: Text('${dipilih ? '✓ ' : (ditukar ? '⇄ ' : '')}$label',
              maxLines: 1, textAlign: TextAlign.center,
              style: TextStyle(fontWeight: (dipilih || ditukar) ? FontWeight.w800 : FontWeight.w600,
                  fontSize: 13, color: navy)))))));
  }
  // Sel tabel NO/NAMA diketuk = mengatur kursi yang sama seperti ketuk kursi.
  Widget _selNo(int no) {
    final dipilih = terpilih.contains(no);
    final ditukar = tukarDari == no;
    return GestureDetector(
      key: ValueKey('sel-no-$no'),
      behavior: HitTestBehavior.opaque,
      onTap: () => ketukKursi(no),
      child: Container(
        color: dipilih ? gold : (ditukar ? const Color(0xFFFFE0B2) : isi[no]?.warna),
        constraints: const BoxConstraints(minHeight: 44),
        alignment: Alignment.center,
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        child: Text(isi[no] != null && isi[no]!.label.isNotEmpty ? isi[no]!.label : '$no',
          textAlign: TextAlign.center,
          style: TextStyle(fontSize: 13, color: navy,
              fontWeight: (dipilih || ditukar) ? FontWeight.w800 : FontWeight.w400))));
  }
  Widget _selNama(int no) {
    final dipilih = terpilih.contains(no);
    final ditukar = tukarDari == no;
    final nama = isi[no]?.nama ?? '';
    return GestureDetector(
      key: ValueKey('sel-nama-$no'),
      behavior: HitTestBehavior.opaque,
      onTap: () => ketukKursi(no),
      child: Container(
        color: dipilih ? gold : (ditukar ? const Color(0xFFFFE0B2) : isi[no]?.warna),
        constraints: const BoxConstraints(minHeight: 44),
        alignment: Alignment.centerLeft,
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
        child: Text('${dipilih ? '✓ ' : (ditukar ? '⇄ ' : '')}$nama',
          style: TextStyle(fontSize: 13, color: navy,
              fontWeight: (dipilih || ditukar) ? FontWeight.w800 : FontWeight.w400))));
  }
}

// ---------- Digital Marketing: pusat konten, pengingat, bank ide, laporan ----------
// Pilihan Zahran 1, 6, 4, 3. Data asli dari API /api/marketing/*.
class KontenLive {
  int id;
  String judul, platform, format, status; // Draft|Terjadwal|Terposting
  DateTime? jadwal;
  int views, engagement, followerBaru;
  String caption, idea, script, postUrl, notes;
  int likes, comments, shares, saves;
  DateTime? postedAt, scheduledAt;
  KontenLive(this.judul, this.platform, this.format, this.status, this.jadwal,
      {this.id = 0, this.views = 0, this.engagement = 0, this.followerBaru = 0,
       this.caption = '', this.likes = 0, this.comments = 0, this.shares = 0,
       this.saves = 0, this.postedAt, this.scheduledAt, this.idea = '',
       this.script = '', this.postUrl = '', this.notes = ''});
  factory KontenLive.dariApi(Map<String, dynamic> d) => KontenLive(
    _teks(d['title']), _teks(d['platform']), _teks(d['format']),
    _teks(d['status_label']).isEmpty ? _teks(d['status']) : _teks(d['status_label']),
    DateTime.tryParse(_teks(d['scheduled_at'] ?? d['posted_at'])),
    id: _angka(d['id']), views: _angka(d['views']), engagement: _angka(d['engagement']),
    followerBaru: _angka(d['new_followers']), caption: _teks(d['caption']),
    likes: _angka(d['likes']), comments: _angka(d['comments']), shares: _angka(d['shares']),
    saves: _angka(d['saves']), postedAt: DateTime.tryParse(_teks(d['posted_at'])),
    scheduledAt: DateTime.tryParse(_teks(d['scheduled_at'])), idea: _teks(d['idea']),
    script: _teks(d['script']), postUrl: _teks(d['post_url']), notes: _teks(d['notes']));
}
class IdeLive {
  int id;
  String judul, jenis, kategori, isi; // Ide|Hook|Audio
  bool dipakai;
  String audioName, sourceUrl, status;
  IdeLive(this.judul, this.jenis, this.kategori, this.isi, {this.id = 0,
    this.dipakai = false, this.audioName = '', this.sourceUrl = '', this.status = 'baru'});
  factory IdeLive.dariApi(Map<String, dynamic> d) => IdeLive(
    _teks(d['title']), switch (_teks(d['type']).isEmpty ? _teks(d['type_label']).toLowerCase() : _teks(d['type'])) {
      'hook' => 'Hook', 'audio' || 'audio trending' => 'Audio', _ => 'Ide'},
    _teks(d['category']), _teks(d['description']), id: _angka(d['id']),
    dipakai: d['status'] == 'dipakai', audioName: _teks(d['audio_name']),
    sourceUrl: _teks(d['source_url']), status: _teks(d['status']).isEmpty ? 'baru' : _teks(d['status']));
}
final liveKonten = <KontenLive>[];
final liveIde = <IdeLive>[];

/// Angka KPI/laporan marketing: UTAMAKAN respons report server
/// (GET /api/marketing/report: contents_posted, kpi{posted,
/// target_min, target_max, remaining_to_min}, views, engagement,
/// new_followers) bila tersedia; hitungan lokal dari daftar konten
/// bulan ini hanya cadangan bila report belum termuat (audit 19 Des
/// M1). Daftar lokal bisa tidak lengkap (filter/bulan), server yang
/// menghitung resmi.
({int terposting, int targetMin, int targetMaks, int kurang,
    int views, int engagement, int followerBaru, bool dariServer})
    ringkasanKpiMarketing(
  Map<String, dynamic> report, {
  required int terpostingLokal,
  required int viewsLokal,
  required int engagementLokal,
  required int followerLokal,
}) {
  final kpi = report['kpi'] is Map
      ? Map<String, dynamic>.from(report['kpi'] as Map)
      : const <String, dynamic>{};
  int? angkaAda(Map<String, dynamic> m, String kunci) =>
      m.containsKey(kunci) && m[kunci] != null ? _angka(m[kunci]) : null;
  final terposting = angkaAda(report, 'contents_posted') ??
      angkaAda(kpi, 'posted') ??
      terpostingLokal;
  final targetMin = angkaAda(kpi, 'target_min') ??
      angkaAda(report, 'target_contents') ??
      angkaAda(report, 'kpi_target') ??
      angkaAda(report, 'target') ??
      20;
  var targetMaks = angkaAda(kpi, 'target_max') ?? 25;
  if (targetMaks < targetMin) targetMaks = targetMin;
  final kurang = angkaAda(kpi, 'remaining_to_min') ??
      (targetMin - terposting > 0 ? targetMin - terposting : 0);
  return (
    terposting: terposting,
    targetMin: targetMin > 0 ? targetMin : 20,
    targetMaks: targetMaks,
    kurang: kurang,
    views: angkaAda(report, 'views') ?? viewsLokal,
    engagement: angkaAda(report, 'engagement') ?? engagementLokal,
    followerBaru: angkaAda(report, 'new_followers') ?? followerLokal,
    dariServer: report.isNotEmpty,
  );
}

/// Strategi mingguan benar-benar ada isinya? Respons kosong / bentuk
/// tak dikenal (tanpa this_week dan tanpa daftar apa pun) dianggap
/// BELUM TERMUAT, bukan angka 0 seolah asli (audit 19 Des M7).
bool strategiAdaIsi(Map<String, dynamic> s) {
  if (s.isEmpty) return false;
  final mingguIni = s['this_week'];
  if (mingguIni is Map && mingguIni.isNotEmpty) return true;
  for (final kunci in ['recommendations', 'best_times', 'formats', 'hooks']) {
    final v = s[kunci];
    if (v is List && v.isNotEmpty) return true;
  }
  return false;
}

/// CSV resmi dari backend: jangan membangun ulang dari kalender/cache HP.
Future<void> exportCsvMarketing(
  String month, {
  required Future<Uint8List> Function(String path) unduh,
  required Future<void> Function(Uint8List, String, String) bagikan,
}) async {
  if (!RegExp(r'^\d{4}-(0[1-9]|1[0-2])$').hasMatch(month)) {
    throw const ApiException('Periode laporan tidak valid.');
  }
  final bytes = await unduh('/api/marketing/report.csv?month=$month');
  final header = utf8.encode('\uFEFF"Laporan Digital Marketing Barokah Tour Indonesia",');
  if (bytes.length < header.length ||
      !Iterable<int>.generate(header.length).every((i) => bytes[i] == header[i])) {
    throw const ApiException('CSV laporan dari server tidak valid.');
  }
  await bagikan(bytes, 'laporan-marketing-$month.csv', 'text/csv');
}

Future<void> exportLaporanMarketingAman(String month, {required bool csv,
    required bool Function() masihAktif}) async {
  if (!RegExp(r'^\d{4}-(0[1-9]|1[0-2])$').hasMatch(month)) {
    throw const ApiException('Periode laporan tidak valid.');
  }
  final tokenAwal = await TokenStore.read();
  Future<void> cekAkun() async {
    if (!masihAktif() || tokenAwal.isEmpty || await TokenStore.read() != tokenAwal ||
        (!hanyaMarketing && !hanyaOwner)) {
      throw const ApiException('Akun berubah. Unduhan dibatalkan.');
    }
  }
  await cekAkun();
  if (csv) {
    await exportCsvMarketing(month, unduh: ApiClient.downloadParitas,
      bagikan: (data, filename, mime) async {
        await cekAkun();
        await bagikanBerkasParitas(data, filename, mime);
      });
  } else {
    final data = await ApiClient.get('/api/marketing/report?month=$month');
    if (data is! Map || data['month'] != month || data['text'] is! String ||
        (data['text'] as String).trim().isEmpty) {
      throw const ApiException('Laporan dari server tidak valid.');
    }
    await cekAkun();
    await bagikanBerkasParitas(
      buatPdfTeks('LAPORAN DIGITAL MARKETING', (data['text'] as String).split('\n')),
      'laporan-marketing-$month.pdf', 'application/pdf');
  }
}

class MarketingPage extends StatefulWidget {
  final Map<String, dynamic>? hasilCariAwal;
  final String? jenisCariAwal;
  final String tabAwal;
  final bool dariTab;
  const MarketingPage({super.key, this.hasilCariAwal, this.jenisCariAwal,
    this.tabAwal = 'Konten', this.dariTab = false});
  @override
  State<MarketingPage> createState() => _MarketingPageState();
}
class _MarketingPageState extends State<MarketingPage> {
  late String tab = widget.tabAwal;
  @override
  void initState() {
    super.initState();
    final d = widget.hasilCariAwal;
    if (d == null || !hanyaMarketing) return;
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted || !hanyaMarketing) return;
      if (widget.jenisCariAwal == 'content') {
        await _formKonten(KontenLive.dariApi(d));
      } else if (widget.jenisCariAwal == 'idea') {
        await _formIde(IdeLive.dariApi(d));
      }
      if (mounted) Navigator.pop(context);
    });
  }

  String get _bulanIni => tanggalIso(hariIniWib()).substring(0, 7);
  String? _bulanPilihan;
  String get _bulan => _bulanPilihan ?? _bulanIni;
  Map<String, dynamic>? _laporanPilihan;
  Map<String, dynamic> get _laporan => _laporanPilihan?['month'] == _bulan
      ? _laporanPilihan!
      : (liveMarketingReport['month'] == _bulan ? liveMarketingReport : {});
  bool _memuatLaporan = false;
  bool _exporting = false;
  String? _gagalLaporan;
  int _generasiLaporan = 0;
  Future<void> _muatLaporan(String month) async {
    final generasi = ++_generasiLaporan;
    setState(() {
      _bulanPilihan = month;
      _laporanPilihan = null;
      _memuatLaporan = true;
      _gagalLaporan = null;
    });
    try {
      final data = await ApiClient.get('/api/marketing/report?month=$month');
      if (data is! Map || data['month'] != month) {
        throw const ApiException('Periode laporan dari server tidak sesuai.');
      }
      if (!mounted || generasi != _generasiLaporan) return;
      setState(() => _laporanPilihan = Map<String, dynamic>.from(data));
    } catch (e) {
      if (!mounted || generasi != _generasiLaporan) return;
      setState(() => _gagalLaporan = 'Laporan belum dapat dimuat. Coba lagi.');
    } finally {
      if (mounted && generasi == _generasiLaporan) {
        setState(() => _memuatLaporan = false);
      }
    }
  }

  void _geserBulan(int delta) {
    final parts = _bulan.split('-').map(int.parse).toList();
    final next = DateTime(parts[0], parts[1] + delta, 1);
    _muatLaporan(tanggalIso(next).substring(0, 7));
  }

  Future<void> _exportLaporan({required bool csv}) async {
    if (_exporting) return;
    final month = _bulan;
    setState(() => _exporting = true);
    try {
      await exportLaporanMarketingAman(month, csv: csv, masihAktif: () => mounted);
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyiapkan laporan: $e');
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }

  bool _hariIni(DateTime? d) {
    if (d == null) return false;
    final kini = hariIniWib();
    final w = _keWib(d.toIso8601String()) ?? d;
    return w.year == kini.year && w.month == kini.month && w.day == kini.day;
  }
  bool _terlewat(KontenLive k) =>
      k.status != 'Terposting' &&
      k.jadwal != null &&
      (_keWib(k.jadwal!.toIso8601String()) ?? k.jadwal!)
          .isBefore(hariIniWib());
  ({int terposting, int targetMin, int targetMaks, int kurang,
      int views, int engagement, int followerBaru, bool dariServer})
      get _kpi {
    final posted = liveKonten.where((k) => k.status == 'Terposting');
    return ringkasanKpiMarketing(
      liveMarketingReport,
      terpostingLokal: posted.length,
      viewsLokal: posted.fold(0, (a, k) => a + k.views),
      engagementLokal: posted.fold(0, (a, k) => a + k.engagement),
      followerLokal: posted.fold(0, (a, k) => a + k.followerBaru),
    );
  }
  int get _targetKpi => _kpi.targetMin;
  int get _followerTotal => _angka(liveMarketingReport['followers'] ??
      liveMarketingReport['total_followers'] ??
      liveMarketingReport['instagram_followers']);

  @override
  Widget build(BuildContext context) {
    final terposting = _kpi.terposting;
    final hariIni = liveKonten.where((k) => k.status != 'Terposting' && _hariIni(k.jadwal)).toList();
    final terlewat = liveKonten.where(_terlewat).toList();
    final jumlahItem = tab == 'Konten'
        ? liveKonten.length + 1
        : (tab == 'Bank Ide' ? liveIde.length + 1 : 1);
    return Scaffold(
      body: GlassBg(child: Column(children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 6),
          child: Row(children: [
            if (!widget.dariTab) GestureDetector(onTap: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back, color: ink, size: 26)),
            const SizedBox(width: 6),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Digital Marketing', style: h1),
              Text('Pusat konten • strategi mingguan • bank ide • laporan', style: sub)])),
            liveBadge(),
          ])),
        Expanded(child: refreshable(context, ListView.builder(
          key: PageStorageKey('marketing-$tab'),
          physics: const AlwaysScrollableScrollPhysics(),
          scrollCacheExtent: const ScrollCacheExtent.pixels(320),
          padding: const EdgeInsets.only(bottom: 40),
          itemCount: jumlahItem + 1,
          itemBuilder: (context, idx) {
            if (idx == 0) return _kepala(terposting, hariIni, terlewat);
            final i = idx - 1;
            if (tab == 'Konten') {
              if (i == liveKonten.length) {
                return Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
                  child: SizedBox(height: 52, child: CupertinoButton(
                    color: azure, borderRadius: BorderRadius.circular(18),
                    onPressed: () => _formKonten(),
                    child: const Text('+ Konten Baru',
                        style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white)))));
              }
              return RepaintBoundary(child: _kartuKonten(liveKonten[i]));
            }
            if (tab == 'Bank Ide') {
              if (i == liveIde.length) {
                return Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
                  child: SizedBox(height: 52, child: CupertinoButton(
                    color: azure, borderRadius: BorderRadius.circular(18),
                    onPressed: () => _formIde(),
                    child: const Text('+ Simpan Ide / Hook / Audio',
                        style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white)))));
              }
              return RepaintBoundary(child: _kartuIde(liveIde[i]));
            }
            if (tab == 'Strategi') return _tabStrategi();
            return _tabLaporan(terposting);
          },
        ), () { if (mounted) setState(() {}); })),
      ])),
    );
  }

  Widget _kepala(int terposting, List<KontenLive> hariIni, List<KontenLive> terlewat) =>
      Column(children: [
        Padding(padding: const EdgeInsets.fromLTRB(18, 12, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              const Expanded(child: Text('KPI Konten Bulan Ini', style: cardTitle)),
              const SizedBox(width: 12),
              Text('$terposting / $_targetKpi–${_kpi.targetMaks}',
                  style: const TextStyle(color: goldText, fontWeight: FontWeight.w800)),
            ]),
            const SizedBox(height: 10),
            ClipRRect(borderRadius: BorderRadius.circular(99),
              child: LinearProgressIndicator(
                  value: (terposting / _targetKpi).clamp(0, 1).toDouble(),
                  minHeight: 9,
                  backgroundColor: azure.withValues(alpha: 0.10), color: gold)),
            const SizedBox(height: 8),
            Text(terposting >= _targetKpi
                ? 'Target minimal tercapai 🎉'
                : 'Kurang ${_kpi.kurang} konten lagi ke target minimal $_targetKpi.',
                style: sub),
            if (_followerTotal > 0)
              Padding(padding: const EdgeInsets.only(top: 6),
                child: Text('Follower tercatat: $_followerTotal', style: sub)),
          ]))),
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('⏰ Pengingat Posting', style: cardTitle),
            if (hariIni.isEmpty && terlewat.isEmpty)
              Padding(padding: const EdgeInsets.only(top: 6),
                child: Text('Tidak ada jadwal posting hari ini dan tidak ada yang terlewat.', style: sub)),
            for (final k in terlewat) _barisPengingat(k, 'Terlewat', const Color(0xFFD63A55)),
            for (final k in hariIni) _barisPengingat(k, 'Hari ini', gold),
          ]))),
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 14),
          child: Wrap(runSpacing: 8, children: [
            for (final t in ['Konten', 'Strategi', 'Bank Ide', 'Laporan'])
              Padding(padding: const EdgeInsets.only(right: 8),
                child: GestureDetector(
                  onTap: () => setState(() => tab = t),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 13),
                    decoration: BoxDecoration(
                        color: tab == t
                            ? azure.withValues(alpha: 0.20)
                            : azure.withValues(alpha: 0.08),
                        borderRadius: BorderRadius.circular(99)),
                    child: Text(t,
                        style: const TextStyle(color: ink, fontWeight: FontWeight.w700, fontSize: 13)),
                  ))),
          ])),
      ]);

  Widget _barisPengingat(KontenLive k, String label, Color warna) => Padding(
        padding: const EdgeInsets.only(top: 10),
        child: Row(children: [
          Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
            decoration: BoxDecoration(color: warna.withValues(alpha: 0.25), borderRadius: BorderRadius.circular(99)),
            child: Text(label, style: TextStyle(color: warna, fontSize: 11, fontWeight: FontWeight.w800))),
          const SizedBox(width: 10),
          Expanded(child: Text('${k.judul}\n${k.platform} • ${k.format}', style: sub)),
          CupertinoButton(color: azure, borderRadius: BorderRadius.circular(12),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
            onPressed: () => _tandaiTerposting(k),
            child: const Text('Terposting', style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700))),
        ]));

  Widget _tombolKecilM(String label, VoidCallback onTap, {bool merah = false}) =>
      Expanded(child: CupertinoButton(
        color: merah
            ? const Color(0xFFD63A55).withValues(alpha: 0.12)
            : azure.withValues(alpha: 0.10),
        borderRadius: BorderRadius.circular(13),
        padding: const EdgeInsets.symmetric(vertical: 14),
        onPressed: onTap,
        child: Text(label,
            style: TextStyle(
                color: merah ? const Color(0xFFD63A55) : ink,
                fontWeight: FontWeight.w800, fontSize: 12.5)),
      ));

  String _jadwalTeks(KontenLive k) {
    final mentah = k.scheduledAt ?? k.jadwal;
    if (mentah == null) return 'belum dijadwalkan';
    final d = _keWib(mentah.toIso8601String()) ?? mentah;
    return 'jadwal ${d.day}/${d.month}/${d.year} '
        '${d.hour.toString().padLeft(2, '0')}:${d.minute.toString().padLeft(2, '0')} WIB';
  }

  Widget _kartuKonten(KontenLive k) => Padding(
        padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(k.judul, style: cardTitle)),
            Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
              decoration: BoxDecoration(
                  color: (k.status == 'Terposting' ? const Color(0xFF0A9D74) : gold).withValues(alpha: 0.25),
                  borderRadius: BorderRadius.circular(99)),
              child: Text(k.status, style: const TextStyle(color: ink, fontSize: 11, fontWeight: FontWeight.w700))),
          ]),
          Text('${k.platform} • ${k.format} • ${_jadwalTeks(k)}', style: sub),
          if (k.caption.isNotEmpty)
            Padding(padding: const EdgeInsets.only(top: 6),
              child: Text(k.caption, maxLines: 3, overflow: TextOverflow.ellipsis, style: sub)),
          if (k.status == 'Terposting')
            Padding(padding: const EdgeInsets.only(top: 6),
              child: Text('Views ${k.views} • Engagement ${k.engagement} • '
                  'Likes ${k.likes} • Komentar ${k.comments} • Share ${k.shares} • '
                  'Save ${k.saves} • +${k.followerBaru} follower', style: sub)),
          const SizedBox(height: 10),
          Row(children: [
            _tombolKecilM('Edit', () => _formKonten(k)),
            const SizedBox(width: 8),
            _tombolKecilM('Caption', () => _lihatCaption(k)),
            const SizedBox(width: 8),
            _tombolKecilM('Hapus', () => _hapusKonten(k), merah: true),
          ]),
          if (k.status != 'Terposting') ...[
            const SizedBox(height: 8),
            SizedBox(width: double.infinity, child: CupertinoButton(
              color: gold, borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed: () => _tandaiTerposting(k),
              child: const Text('Tandai Terposting',
                  style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
          ],
        ])),
      );

  Widget _kartuIde(IdeLive i) => Padding(
        padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [
            Expanded(child: Text(i.judul, style: cardTitle)),
            Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
              decoration: BoxDecoration(color: azure.withValues(alpha: 0.18), borderRadius: BorderRadius.circular(99)),
              child: Text(i.dipakai ? '${i.jenis} • Dipakai' : i.jenis,
                  style: const TextStyle(color: ink, fontSize: 11, fontWeight: FontWeight.w700))),
          ]),
          Text('${i.kategori}\n${i.isi}', style: sub),
          if (i.audioName.isNotEmpty) Text('Audio: ${i.audioName}', style: sub),
          if (i.sourceUrl.isNotEmpty) SelectableText(i.sourceUrl, style: sub),
          if (i.status == 'arsip') const Text('Diarsipkan', style: sub),
          const SizedBox(height: 10),
          Row(children: [
            _tombolKecilM('Edit', () => _formIde(i)),
            const SizedBox(width: 8),
            _tombolKecilM('Hapus', () => _hapusIde(i), merah: true),
          ]),
          if (!i.dipakai && i.status != 'arsip') ...[
            const SizedBox(height: 8),
            SizedBox(width: double.infinity, child: CupertinoButton(
              color: gold, borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed: () async {
                final platform = await showCupertinoModalPopup<String>(
                  context: context,
                  builder: (ctx) => CupertinoActionSheet(
                    title: const Text('Jadikan Konten di Platform'),
                    actions: [
                      for (final pl in ['Instagram', 'TikTok', 'Facebook', 'YouTube'])
                        CupertinoActionSheetAction(
                          onPressed: () => Navigator.pop(ctx, pl),
                          child: Text(pl),
                        ),
                    ],
                    cancelButton: CupertinoActionSheetAction(
                      onPressed: () => Navigator.pop(ctx),
                      child: const Text('Batal'),
                    ),
                  ),
                );
                if (platform == null || !mounted) return;
                final bodyConvert = {'platform': platform};
                final lingkupIdem = 'ide-convert-${i.id}';
                final kunciIdem =
                    kunciIdempotencyStabil(lingkupIdem, bodyConvert);
                final ok = await jalankanAksi(
                  context,
                  'Gagal menjadikan konten',
                  () async {
                    final r = await ApiClient.post(
                        '/api/marketing/ideas/${i.id}/convert',
                        {...bodyConvert, 'idempotency_key': kunciIdem},
                        idempotencyKey: kunciIdem);
                    lupakanKunciIdempotency(lingkupIdem, bodyConvert);
                    return r;
                  },
                  kunci: 'ide-convert-${i.id}',
                  hanya: {'marketing'},
                );
                if (ok && mounted) setState(() => tab = 'Konten');
              },
              child: const Text('Jadikan Konten →',
                  style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
          ],
        ])),
      );

  /// Panel Strategi Mingguan dari GET /api/marketing/strategy:
  /// rekomendasi, jam posting terbaik, format yang lagi jalan,
  /// ide hook tren wisata. Angka dari server (data asli/patokan umum
  /// berlabel), aplikasi tidak mengarang.
  Widget _tabStrategi() {
    final s = liveStrategi;
    if (!strategiAdaIsi(s)) {
      return Padding(
        padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: Glass(child: Column(
            crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('🎯 Strategi Mingguan', style: cardTitle),
          const SizedBox(height: 6),
          Text('Strategi belum termuat. Tarik layar untuk refresh — '
              'perlu koneksi ke server sekali.', style: sub),
        ])),
      );
    }
    final mingguIni = _peta(s['this_week']);
    Widget kartu(String judul, List<Widget> isi) => Padding(
          padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [Text(judul, style: cardTitle), ...isi])),
        );
    Widget baris(String utama, String detail) => Padding(
          padding: const EdgeInsets.only(top: 10),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(utama, style: const TextStyle(
                    color: ink, fontWeight: FontWeight.w700, fontSize: 13.5)),
                if (detail.isNotEmpty)
                  Padding(padding: const EdgeInsets.only(top: 2),
                      child: Text(detail, style: sub)),
              ]),
        );
    return Column(children: [
      kartu('🎯 Strategi Mingguan ${_teks(s['week_label'])}', [
        baris(
            'Minggu ini: ${_angka(mingguIni['scheduled'])} rencana • '
            '${_angka(mingguIni['posted'])} terposting • '
            'hari ini ${_angka(mingguIni['due_today'])} • '
            'terlewat ${_angka(mingguIni['overdue'])}',
            mingguIni.containsKey('kpi_posted')
                ? 'KPI bulan ini ${_angka(mingguIni['kpi_posted'])}/'
                    '${_angka(mingguIni['kpi_target_min'])}–'
                    '${_angka(mingguIni['kpi_target_max'])}'
                    '${_angka(mingguIni['kpi_remaining']) > 0 ? ' (kurang ${_angka(mingguIni['kpi_remaining'])} ke target minimal)' : ' (target minimal tercapai 🎉)'}'
                    ' • ${_angka(mingguIni['ideas_new'])} ide baru di Bank Ide'
                : 'KPI bulan ini belum termuat dari server.'),
        baris('', '${_teks(s['data_basis'])}${_teks(s['generated_at']).isEmpty ? '' : ' Data per ${waktuIdWib(s['generated_at'])}.'} Tarik layar untuk refresh.'),
      ]),
      kartu('📌 Rekomendasi Konten Minggu Ini', [
        for (final raw in _daftar(s['recommendations']))
          if (raw is Map)
            baris('[${_teks(raw['priority']).isEmpty ? '' : _teks(raw['priority'])[0].toUpperCase() + _teks(raw['priority']).substring(1)}] ${_teks(raw['title'])}',
                _teks(raw['detail'])),
      ]),
      kartu('⏰ Jam Posting Terbaik (WIB)', [
        for (final raw in _daftar(s['best_times']))
          if (raw is Map)
            baris(
                '${_teks(raw['platform'])}: '
                '${_daftar(raw['windows']).map(_teks).join(' & ')}',
                _teks(raw['basis'])),
      ]),
      kartu('📈 Format yang Lagi Jalan', [
        for (final raw in _daftar(s['formats']))
          if (raw is Map)
            baris(
                '${_teks(raw['format'])}'
                '${_angka(raw['posts']) > 0 ? ' • ${_angka(raw['posts'])} konten • rata-rata ${_angka(raw['avg_views'])} views • ${_angka(raw['avg_engagement'])} engagement' : ' • ${_teks(raw['basis'])}'}',
                _teks(raw['verdict'])),
      ]),
      kartu('🪝 Ide Hook Tren Wisata Minggu Ini', [
        for (final raw in _daftar(s['hooks']))
          if (raw is Map)
            baris('“${_teks(raw['hook'])}” (${_teks(raw['format'])} • '
                '${_teks(raw['source'])})', _teks(raw['angle'])),
      ]),
    ]);
  }

  Widget _tabLaporan(int terposting) {
    final r = _laporan;
    final kpi = ringkasanKpiMarketing(r,
      terpostingLokal: 0, viewsLokal: 0, engagementLokal: 0, followerLokal: 0);
    String nilai(String key) => r[key] == null ? '—' : _teks(r[key]);
    Widget baris(String label, String nilai) => Padding(
          padding: const EdgeInsets.only(top: 10),
          // Label Expanded + jarak tetap: nilai besar tidak nempel label
          // dan tidak overflow di layar sempit.
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text(label, style: sub)),
            const SizedBox(width: 12),
            Flexible(
              child: Text(nilai,
                  textAlign: TextAlign.right,
                  style: const TextStyle(
                      color: ink, fontWeight: FontWeight.w800)),
            ),
          ]));
    return Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
      child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(_bulan == _bulanIni ? 'Laporan Bulan Ini' : 'Laporan Bulanan', style: cardTitle),
        Row(children: [
          IconButton(tooltip: 'Bulan sebelumnya', onPressed: _exporting ? null : () => _geserBulan(-1),
            icon: const Icon(CupertinoIcons.chevron_left)),
          Expanded(child: Text(_teks(r['month_label'] ?? _bulan), textAlign: TextAlign.center,
            style: cardTitle)),
          IconButton(tooltip: 'Bulan berikutnya', onPressed: _exporting ? null : () => _geserBulan(1),
            icon: const Icon(CupertinoIcons.chevron_right)),
        ]),
        if (_memuatLaporan) const LinearProgressIndicator(),
        if (_gagalLaporan != null || r.isEmpty)
          Text(_gagalLaporan ?? 'Belum ada laporan server untuk periode ini.', style: sub),
        if (!_memuatLaporan)
          TextButton(onPressed: () => _muatLaporan(_bulan), child: const Text('Muat laporan terbaru')),
        baris('Konten terposting', r.isEmpty ? '—' : '${kpi.terposting} / ${kpi.targetMin}–${kpi.targetMaks}'),
        baris('Total views', nilai('views')),
        baris('Engagement', nilai('engagement')),
        baris('Like', nilai('likes')),
        baris('Komentar', nilai('comments')),
        baris('Share', nilai('shares')),
        baris('Save', nilai('saves')),
        baris('Follower baru', nilai('new_followers')),
        baris('Total follower tercatat', nilai('total_followers')),
        baris('Peserta dari digital', r['digital_pax'] == null ? '—' : '${r['digital_pax']} orang'),
        baris('Uang masuk dari digital', r['digital_money_in'] == null ? '—' : rp(_angka(r['digital_money_in']))),
        if (r['per_platform'] is List) ...[
          const SizedBox(height: 12), Text('Per platform', style: cardTitle),
          for (final row in r['per_platform'] as List)
            if (row is Map) baris(_teks(row['platform']),
              '${row['contents']} konten • ${row['views']} views • ${row['engagement']} engagement'),
        ],
        if (r['per_source'] is List) ...[
          const SizedBox(height: 12), Text('Sumber digital', style: cardTitle),
          for (final row in r['per_source'] as List)
            if (row is Map) baris(_teks(row['source']), '${row['pax']} orang • ${rp(_angka(row['money_in']))}'),
        ],
        if (r['contents'] is List) ...[
          const SizedBox(height: 12), Text('Konten terposting', style: cardTitle),
          for (final row in r['contents'] as List)
            if (row is Map) baris(_teks(row['title']), '${row['platform']} • ${row['views']} views'),
        ],
        if (_teks(r['monthly_notes']).isNotEmpty)
          Padding(padding: const EdgeInsets.only(top: 12), child: Text('Catatan: ${r['monthly_notes']}', style: sub)),
        const SizedBox(height: 12),
        Text('Ekspor selalu mengambil laporan resmi bulan terpilih dari server, bukan daftar kalender di HP.', style: sub),
        if (_exporting) const Padding(padding: EdgeInsets.symmetric(vertical: 8),
          child: LinearProgressIndicator()),
        const SizedBox(height: 14),
        Row(children: [
          _tombolKecilM('Catat Follower', _formFollower),
          const SizedBox(width: 8),
          _tombolKecilM('Export CSV', () => _exportLaporan(csv: true)),
          const SizedBox(width: 8),
          _tombolKecilM('Export PDF', () => _exportLaporan(csv: false)),
        ]),
        if (hanyaMarketing)
          TextButton(onPressed: _editingMonthlyStat ? null : _formStatBulanan,
            child: const Text('Edit statistik bulanan')),
        if (r['text'] is String)
          TextButton(onPressed: () async {
            await Clipboard.setData(ClipboardData(text: r['text'] as String));
            if (mounted) _info(context, 'Teks laporan disalin.');
          }, child: const Text('Salin teks laporan')),
      ])),
    );
  }

  Future<void> _tandaiTerposting(KontenLive k) async {
    final lingkupIdem = 'konten-posted-${k.id}';
    final kunciIdem = kunciIdempotencyStabil(lingkupIdem, 'mark-posted');
    await jalankanAksi(
      context,
      'Gagal menandai terposting',
      () async {
        final r = await ApiClient.post(
            '/api/marketing/contents/${k.id}/mark-posted',
            {'idempotency_key': kunciIdem},
            idempotencyKey: kunciIdem);
        lupakanKunciIdempotency(lingkupIdem, 'mark-posted');
        return r;
      },
      kunci: 'konten-posted-${k.id}',
      hanya: {'marketing'},
    );
    if (mounted) setState(() {});
  }

  void _lihatCaption(KontenLive k) {
    showCupertinoModalPopup<void>(
      context: context,
      builder: (ctx) => Container(
        padding: const EdgeInsets.fromLTRB(20, 18, 20, 24),
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        child: SafeArea(
          top: false,
          child: Column(mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(k.judul, style: cardTitle),
            const SizedBox(height: 10),
            ConstrainedBox(
              constraints: BoxConstraints(
                  maxHeight: MediaQuery.of(ctx).size.height * 0.5),
              child: SingleChildScrollView(
                child: Text(
                    k.caption.isEmpty
                        ? 'Caption belum diisi. Ketuk Edit untuk menulis caption.'
                        : k.caption,
                    style: const TextStyle(color: ink, fontSize: 13.5, height: 1.5)),
              ),
            ),
            const SizedBox(height: 16),
            Row(children: [
              Expanded(child: CupertinoButton(
                color: azure, borderRadius: BorderRadius.circular(14),
                onPressed: k.caption.isEmpty
                    ? null
                    : () async {
                        await Clipboard.setData(ClipboardData(text: k.caption));
                        if (ctx.mounted) Navigator.pop(ctx);
                        if (mounted) _info(context, 'Caption tersalin, siap ditempel.');
                      },
                child: const Text('Salin Caption',
                    style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
              const SizedBox(width: 8),
              Expanded(child: CupertinoButton(
                color: azure.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(14),
                onPressed: () => Navigator.pop(ctx),
                child: const Text('Tutup',
                    style: TextStyle(color: ink, fontWeight: FontWeight.w800)))),
            ]),
          ]),
        ),
      ),
    );
  }

  Future<void> _hapusKonten(KontenLive k) async {
    final yakin = await konfirmasi(context, 'Hapus konten ini?',
        '"${k.judul}" dihapus dari pusat konten server.',
        labelYa: 'Hapus Konten');
    if (!yakin || !mounted) return;
    await jalankanAksi(context, 'Gagal menghapus konten',
        () => hapusDenganIdempotency('/api/marketing/contents/${k.id}'),
        kunci: 'konten-hapus-${k.id}', hanya: {'marketing'});
    if (mounted) setState(() {});
  }

  Future<void> _hapusIde(IdeLive i) async {
    final yakin = await konfirmasi(context, 'Hapus ide ini?',
        '"${i.judul}" dihapus dari bank ide server.', labelYa: 'Hapus Ide');
    if (!yakin || !mounted) return;
    await jalankanAksi(context, 'Gagal menghapus ide',
        () => hapusDenganIdempotency('/api/marketing/ideas/${i.id}'),
        kunci: 'ide-hapus-${i.id}', hanya: {'marketing'});
    if (mounted) setState(() {});
  }

  Future<void> _formKonten([KontenLive? k]) async {
    final judul = TextEditingController(text: k?.judul ?? '');
    final caption = TextEditingController(text: k?.caption ?? '');
    final idea = TextEditingController(text: k?.idea ?? '');
    final script = TextEditingController(text: k?.script ?? '');
    final postUrl = TextEditingController(text: k?.postUrl ?? '');
    final notes = TextEditingController(text: k?.notes ?? '');
    final views = TextEditingController(text: k == null ? '' : '${k.views}');
    final likes = TextEditingController(text: k == null ? '' : '${k.likes}');
    final comments =
        TextEditingController(text: k == null ? '' : '${k.comments}');
    final shares = TextEditingController(text: k == null ? '' : '${k.shares}');
    final saves = TextEditingController(text: k == null ? '' : '${k.saves}');
    final follower =
        TextEditingController(text: k == null ? '' : '${k.followerBaru}');
    var platform = k?.platform ?? 'Instagram';
    var format = k?.format ?? 'Reels';
    var status = k?.status ?? 'Draft';
    // Picker values are wall-clock WIB, regardless of phone timezone.
    DateTime? jamWib(DateTime? d) {
      if (d == null) return null;
      final w = _keWib(d.toIso8601String()) ?? d;
      return DateTime(w.year, w.month, w.day, w.hour, w.minute);
    }
    DateTime? jadwal = jamWib(k?.scheduledAt);
    DateTime? posted = jamWib(k?.postedAt);
    bool scheduleChanged = false, postedChanged = false;
    String? apiWib(DateTime? value) => value == null ? null :
      DateTime.utc(value.year, value.month, value.day, value.hour, value.minute)
        .subtract(const Duration(hours: 7)).toIso8601String();
    const platforms = ['Instagram', 'TikTok', 'Facebook', 'YouTube'];
    const formats = ['Reels', 'Carousel', 'Foto', 'Story', 'Video', 'Live'];
    const statuses = ['Draft', 'Terjadwal', 'Terposting'];
    String statusApi(String s) => switch (s) {
          'Terposting' => 'posted',
          'Terjadwal' => 'scheduled',
          _ => 'draft',
        };
    final kirim = await showCupertinoModalPopup<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Container(
          height: MediaQuery.of(ctx).size.height * 0.92,
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
          child: SafeArea(
            top: false,
            child: ListView(
              padding: EdgeInsets.fromLTRB(
                  20, 18, 20, 24 + MediaQuery.of(ctx).viewInsets.bottom),
              children: [
                Text(k == null ? 'Konten Baru' : 'Edit Konten',
                    style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
                const SizedBox(height: 16),
                kolomForm('Judul konten', judul, placeholder: 'Judul / hook utama'),
                const Text('Platform',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 7),
                pilihanChip([for (final pl in platforms) (pl, pl == platform)],
                    (i) => setSheet(() => platform = platforms[i])),
                const SizedBox(height: 13),
                const Text('Format',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 7),
                pilihanChip([for (final f in formats) (f, f == format)],
                    (i) => setSheet(() => format = formats[i])),
                const SizedBox(height: 13),
                const Text('Status',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 7),
                pilihanChip([for (final st in statuses) (st, st == status)],
                    (i) => setSheet(() => status = statuses[i])),
                const SizedBox(height: 13),
                const Text('Jadwal posting',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 5),
                GestureDetector(
                  onTap: () async {
                    var sementara = jadwal ?? jamWib(DateTime.now().toUtc())!;
                    final dipilih = await showCupertinoModalPopup<DateTime>(
                      context: ctx,
                      builder: (c2) => Container(
                        height: 320,
                        decoration: const BoxDecoration(
                          color: Colors.white,
                          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
                        child: SafeArea(
                          top: false,
                          child: Column(children: [
                            Padding(
                              padding: const EdgeInsets.fromLTRB(22, 14, 14, 0),
                              child: Row(children: [
                                const Expanded(child: Text('Jadwal Posting',
                                    style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: ink))),
                                CupertinoButton(
                                  onPressed: () => Navigator.pop(c2, sementara),
                                  child: const Text('Pilih',
                                      style: TextStyle(color: goldText, fontWeight: FontWeight.w800))),
                              ]),
                            ),
                            Expanded(child: CupertinoDatePicker(
                              mode: CupertinoDatePickerMode.dateAndTime,
                              initialDateTime: sementara,
                              use24hFormat: true,
                              onDateTimeChanged: (d) => sementara = d,
                            )),
                          ]),
                        ),
                      ),
                    );
                    if (dipilih != null) {
                      setSheet(() {
                        jadwal = dipilih;
                        scheduleChanged = true;
                        if (status == 'Draft') status = 'Terjadwal';
                      });
                    }
                  },
                  child: Container(
                    width: double.infinity,
                    padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
                    decoration: BoxDecoration(
                      color: azure.withValues(alpha: 0.06),
                      borderRadius: BorderRadius.circular(12),
                      border: Border.all(color: lineSoft)),
                    child: Row(children: [
                      const Icon(CupertinoIcons.calendar, color: goldText, size: 18),
                      const SizedBox(width: 10),
                      Expanded(child: Text(
                          jadwal == null
                              ? 'Belum dijadwalkan — ketuk untuk atur (WIB)'
                              : '${jadwal!.day}/${jadwal!.month}/${jadwal!.year} '
                                  '${jadwal!.hour.toString().padLeft(2, '0')}:'
                                  '${jadwal!.minute.toString().padLeft(2, '0')}',
                          style: const TextStyle(color: ink, fontSize: 14, fontWeight: FontWeight.w700))),
                      if (jadwal != null)
                        GestureDetector(
                          onTap: () => setSheet(() { jadwal = null; scheduleChanged = true; }),
                          child: const Icon(CupertinoIcons.xmark_circle_fill,
                              color: inkSoft, size: 20)),
                    ]),
                  ),
                ),
                const SizedBox(height: 13),
                if (status == 'Terposting') ...[
                  TextButton(onPressed: () async {
                    final now = jamWib(DateTime.now().toUtc())!;
                    final current = posted ?? now;
                    final date = await showDatePicker(context: ctx, initialDate: current,
                      firstDate: DateTime(2000), lastDate: DateTime(2100));
                    if (date == null || !ctx.mounted) return;
                    final time = await showTimePicker(context: ctx, initialTime: TimeOfDay.fromDateTime(current));
                    if (time == null || !ctx.mounted) return;
                    setSheet(() { posted = DateTime(date.year, date.month, date.day, time.hour, time.minute); postedChanged = true; });
                  }, child: Text(posted == null ? 'Waktu terposting: sekarang (WIB)' :
                    'Waktu terposting: ${tanggalIso(posted!)} ${posted!.hour.toString().padLeft(2,'0')}:${posted!.minute.toString().padLeft(2,'0')} WIB')),
                ],
                kolomForm('Ide konten', idea, lines: 3),
                kolomForm('Skrip / hook', script, lines: 4),
                kolomForm('Link posting', postUrl, placeholder: 'https://…'),
                kolomForm('Catatan', notes, lines: 3),
                kolomForm('Caption', caption,
                    placeholder: 'Caption siap posting', lines: 5),
                const Text('Insight (isi setelah terposting, dari aplikasi platform)',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 8),
                kolomForm('Views', views, keyboard: TextInputType.number),
                // Engagement total dihitung server dari likes+komentar+share+save.
                kolomForm('Likes', likes, keyboard: TextInputType.number),
                kolomForm('Komentar', comments, keyboard: TextInputType.number),
                kolomForm('Share', shares, keyboard: TextInputType.number),
                kolomForm('Save', saves, keyboard: TextInputType.number),
                kolomForm('Follower baru dari konten ini', follower,
                    keyboard: TextInputType.number),
                tombolUtama(k == null ? 'Simpan Konten' : 'Simpan Perubahan',
                    () => Navigator.pop(ctx, true)),
                const SizedBox(height: 8),
                tombolUtama('Batal', () => Navigator.pop(ctx, false),
                    warna: azure.withValues(alpha: 0.10), teks: ink),
              ],
            ),
          ),
        ),
      ),
    );
    if (kirim != true || !mounted) return;
    if (judul.text.trim().isEmpty) {
      _info(context, 'Judul konten wajib diisi.');
      return;
    }
    final body = <String, dynamic>{
      'title': judul.text.trim(),
      'platform': platform,
      'format': format,
      'status': statusApi(status),
      'caption': caption.text.trim().isEmpty ? null : caption.text.trim(),
      'idea': idea.text.trim().isEmpty ? null : idea.text.trim(),
      'script': script.text.trim().isEmpty ? null : script.text.trim(),
      'post_url': postUrl.text.trim().isEmpty ? null : postUrl.text.trim(),
      'notes': notes.text.trim().isEmpty ? null : notes.text.trim(),
      'scheduled_at': !scheduleChanged && k?.scheduledAt != null ? k!.scheduledAt!.toIso8601String() : apiWib(jadwal),
      'posted_at': status == 'Terposting' ? (!postedChanged && k?.postedAt != null ? k!.postedAt!.toIso8601String() : (apiWib(posted) ?? DateTime.now().toUtc().toIso8601String())) : null,
      'views': angkaDari(views.text),
      'likes': angkaDari(likes.text),
      'comments': angkaDari(comments.text),
      'shares': angkaDari(shares.text),
      'saves': angkaDari(saves.text),
      'new_followers': angkaDari(follower.text),
    };
    final lingkupIdem = 'konten-simpan-${k?.id ?? 0}';
    final kunciIdem = kunciIdempotencyStabil(lingkupIdem, body);
    final ok = await jalankanAksi(
      context,
      k == null ? 'Gagal menyimpan konten' : 'Gagal mengubah konten',
      () async {
        final r = k == null
            ? await ApiClient.post('/api/marketing/contents',
                {...body, 'idempotency_key': kunciIdem},
                idempotencyKey: kunciIdem)
            : await ApiClient.put('/api/marketing/contents/${k.id}',
                {...body, 'idempotency_key': kunciIdem},
                idempotencyKey: kunciIdem);
        lupakanKunciIdempotency(lingkupIdem, body);
        return r;
      },
      kunci: 'konten-simpan-${k?.id ?? 0}',
      hanya: {'marketing'},
    );
    if (ok && mounted) setState(() {});
  }

  Future<void> _formIde([IdeLive? i]) async {
    final judul = TextEditingController(text: i?.judul ?? '');
    final kategori = TextEditingController(text: i?.kategori ?? '');
    final isi = TextEditingController(text: i?.isi ?? '');
    final audio = TextEditingController(text: i?.audioName ?? '');
    final source = TextEditingController(text: i?.sourceUrl ?? '');
    var status = i == null ? 'baru' : (i.dipakai ? 'dipakai' : (i.status == 'arsip' ? 'arsip' : 'baru'));
    const statuses = ['baru', 'dipakai', 'arsip'];
    const statusLabels = ['Baru', 'Sudah dipakai', 'Arsip'];
    var jenis = i?.jenis ?? 'Ide';
    const jenises = ['Ide', 'Hook', 'Audio'];
    String jenisApi(String j) => j.toLowerCase();
    final kirim = await showCupertinoModalPopup<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Container(
          padding: EdgeInsets.fromLTRB(
              20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
          child: SafeArea(
            top: false,
            child: SingleChildScrollView(
              child: Column(mainAxisSize: MainAxisSize.min,
                  crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(i == null ? 'Simpan Ide / Hook / Audio' : 'Edit Ide',
                    style: const TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
                const SizedBox(height: 16),
                kolomForm('Judul', judul, placeholder: 'Judul ide / hook / nama audio'),
                const Text('Jenis',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 7),
                pilihanChip([for (final j in jenises) (j, j == jenis)],
                    (idx) => setSheet(() => jenis = jenises[idx])),
                const SizedBox(height: 13),
                kolomForm('Kategori', kategori, placeholder: 'Contoh: Dufan, Edukasi, Promo'),
                kolomForm('Isi / keterangan', isi, lines: 3),
                kolomForm('Nama audio', audio, placeholder: 'Nama audio trending (opsional)'),
                kolomForm('Link sumber', source, placeholder: 'https://…'),
                const Text('Status', style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
                pilihanChip([for (var n=0; n<statuses.length; n++) (statusLabels[n], statuses[n]==status)],
                  (idx) => setSheet(() => status = statuses[idx])),
                const SizedBox(height: 12),
                tombolUtama(i == null ? 'Simpan Ide' : 'Simpan Perubahan',
                    () => Navigator.pop(ctx, true)),
                const SizedBox(height: 8),
                tombolUtama('Batal', () => Navigator.pop(ctx, false),
                    warna: azure.withValues(alpha: 0.10), teks: ink),
              ]),
            ),
          ),
        ),
      ),
    );
    if (kirim != true || !mounted) return;
    if (judul.text.trim().isEmpty) {
      _info(context, 'Judul ide wajib diisi.');
      return;
    }
    final body = <String, dynamic>{
      'title': judul.text.trim(),
      'type': jenisApi(jenis),
      'category': kategori.text.trim().isEmpty ? 'Lainnya' : kategori.text.trim(),
      'description': isi.text.trim().isEmpty ? null : isi.text.trim(),
      'audio_name': audio.text.trim().isEmpty ? null : audio.text.trim(),
      'source_url': source.text.trim().isEmpty ? null : source.text.trim(),
      'status': status,
    };
    final lingkupIdem = 'ide-simpan-${i?.id ?? 0}';
    final kunciIdem = kunciIdempotencyStabil(lingkupIdem, body);
    final ok = await jalankanAksi(
      context,
      i == null ? 'Gagal menyimpan ide' : 'Gagal mengubah ide',
      () async {
        final r = i == null
            ? await ApiClient.post('/api/marketing/ideas',
                {...body, 'idempotency_key': kunciIdem},
                idempotencyKey: kunciIdem)
            : await ApiClient.put('/api/marketing/ideas/${i.id}',
                {...body, 'idempotency_key': kunciIdem},
                idempotencyKey: kunciIdem);
        lupakanKunciIdempotency(lingkupIdem, body);
        return r;
      },
      kunci: 'ide-simpan-${i?.id ?? 0}',
      hanya: {'marketing'},
    );
    if (ok && mounted) setState(() {});
  }

  bool _editingMonthlyStat = false;

  Future<void> _formStatBulanan() async {
    if (_editingMonthlyStat || !hanyaMarketing) return;
    final month = _bulan;
    setState(() => _editingMonthlyStat = true);
    try {
      final token = await TokenStore.read();
      final data = await ApiClient.get('/api/marketing/report?month=$month');
      if (!mounted) return;
      if (data is! Map || data['month'] != month ||
          !data.containsKey('new_followers_manual') ||
          !data.containsKey('monthly_notes')) {
        throw const ApiException('Server laporan belum mendukung edit statistik bulanan.');
      }
      String? teks(String key) => data[key]?.toString();
      final baru = TextEditingController(text: teks('new_followers_manual'));
      final total = TextEditingController(text: teks('total_followers'));
      final catatan = TextEditingController(text: teks('monthly_notes'));
      try {
        final kirim = await showDialog<bool>(context: context, builder: (ctx) =>
          AlertDialog(title: Text('Statistik bulan $month'),
            content: SingleChildScrollView(child: Column(
              mainAxisSize: MainAxisSize.min, children: [
                const Text('Kosongkan follower baru untuk memakai hitungan per konten dari server.', style: sub),
                kolomForm('Follower baru (override)', baru, keyboard: TextInputType.number),
                kolomForm('Total follower akhir bulan', total, keyboard: TextInputType.number),
                kolomForm('Catatan laporan', catatan, lines: 3),
              ])),
            actions: [
              TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
              TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Simpan')),
            ]));
        if (kirim != true || !mounted) return;
        int? parse(String raw) {
          final t = raw.trim();
          if (t.isEmpty) return null;
          final n = int.tryParse(t);
          if (!RegExp(r'^\d+$').hasMatch(t) || n == null || n > 1000000000) {
            throw const ApiException('Follower wajib angka 0–1.000.000.000 atau kosong.');
          }
          return n;
        }
        final body = <String, dynamic>{
          'month': month, 'new_followers': parse(baru.text),
          'total_followers': parse(total.text), 'notes': catatan.text.trim().isEmpty ? null : catatan.text.trim(),
        };
        if (!mounted || token.isEmpty || await TokenStore.read() != token || !hanyaMarketing) {
          throw const ApiException('Akun berubah. Penyimpanan dibatalkan.');
        }
        final key = kunciIdempotencyStabil('marketing-stat-$month', body);
        final ok = await jalankanAksi(context, 'Gagal memperbarui statistik bulanan', () async {
          final r = await ApiClient.put('/api/marketing/monthly-stat',
            {...body, 'idempotency_key': key}, idempotencyKey: key);
          lupakanKunciIdempotency('marketing-stat-$month', body);
          return r;
        }, kunci: 'marketing-stat-$month', hanya: {'marketing'});
        if (ok && mounted) await _muatLaporan(month);
      } finally {
        baru.dispose(); total.dispose(); catatan.dispose();
      }
    } catch (e) {
      if (mounted) _info(context, 'Statistik belum disimpan: $e');
    } finally {
      if (mounted) setState(() => _editingMonthlyStat = false);
    }
  }

  Future<void> _formFollower() async {
    final jumlah = TextEditingController(
        text: _followerTotal > 0 ? '$_followerTotal' : '');
    var platform = 'Instagram';
    const platforms = ['Instagram', 'TikTok', 'Facebook', 'YouTube'];
    final kirim = await showCupertinoModalPopup<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Container(
          padding: EdgeInsets.fromLTRB(
              20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
          child: SafeArea(
            top: false,
            child: Column(mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Catat Total Follower',
                  style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
              Text('Isi angka follower asli dari aplikasi platform hari ini.',
                  style: sub),
              const SizedBox(height: 16),
              pilihanChip([for (final pl in platforms) (pl, pl == platform)],
                  (idx) => setSheet(() => platform = platforms[idx])),
              const SizedBox(height: 13),
              kolomForm('Total follower', jumlah,
                  placeholder: 'Contoh: 12500', keyboard: TextInputType.number),
              tombolUtama('Simpan Follower', () => Navigator.pop(ctx, true)),
              const SizedBox(height: 8),
              tombolUtama('Batal', () => Navigator.pop(ctx, false),
                  warna: azure.withValues(alpha: 0.10), teks: ink),
            ]),
          ),
        ),
      ),
    );
    if (kirim != true || !mounted) return;
    if (angkaDari(jumlah.text) <= 0) {
      _info(context, 'Total follower wajib diisi angka.');
      return;
    }
    // POST /api/marketing/followers {platform, followers, recorded_at}.
    final bodyFollower = <String, dynamic>{
      'platform': platform,
      'followers': angkaDari(jumlah.text),
      'recorded_at': tanggalIso(hariIniWib()),
    };
    final kunciIdem =
        kunciIdempotencyStabil('marketing-follower', bodyFollower);
    final ok = await jalankanAksi(
      context,
      'Gagal mencatat follower',
      () async {
        final r = await ApiClient.post('/api/marketing/followers',
            {...bodyFollower, 'idempotency_key': kunciIdem},
            idempotencyKey: kunciIdem);
        lupakanKunciIdempotency('marketing-follower', bodyFollower);
        return r;
      },
      kunci: 'marketing-follower',
      hanya: {'marketing'},
    );
    if (ok && mounted) {
      setState(() {});
      _info(context, 'Total follower $platform tercatat.');
    }
  }
}

// ---------- Notifikasi admin: peserta baru, pembayaran, reminder H-5 ----------
// Data asli dari GET /api/notifications. Push HP saat aplikasi tertutup
// butuh FCM/APNs.
Future<void> bukaTujuanNotifikasi(BuildContext context, {required String type,
    required int tripId, required int participantId, required String title,
    bool tripDeleted = false, bool participantDeleted = false}) async {
  final target = tujuanNotifikasiNative(role: peranPengguna, type: type,
    tripId: tripId, participantId: participantId, tripDeleted: tripDeleted,
    participantDeleted: participantDeleted);
  final Widget? page = switch (target) {
    'pantau' => PantauPage(api: apiParitas()),
    'sharelock' => halamanSharelock(),
    'reminder' => hanyaOwner ? const OwnerOperationalReadPage(module: 'reminder')
      : const Scaffold(body: ReminderPage()),
    'participant' => _DetailCariPage(hit: (kind: 'participant', id: participantId,
      grup: 'Peserta', judul: title, ket: '')),
    'trip' => _DetailCariPage(hit: (kind: 'trip', id: tripId,
      grup: 'Trip', judul: title, ket: '')),
    _ => null,
  };
  if (page == null) {
    _info(context, tripDeleted ? 'Trip notifikasi sudah dihapus.' : 'Tujuan notifikasi tidak tersedia.');
    return;
  }
  await Navigator.push(context, CupertinoPageRoute(builder: (_) => page));
}

class NotifikasiPage extends StatefulWidget {
  const NotifikasiPage({super.key});
  @override
  State<NotifikasiPage> createState() => _NotifikasiPageState();
}
class _NotifikasiPageState extends State<NotifikasiPage> {
  Future<void> _bukaNotifikasi(NotifikasiAdmin n) async {
    await jagaSekali('notif-buka-${n.id}', () async {
      // Tandai dibaca setelah server mengonfirmasi; gagal menandai tidak
      // menghalangi membuka tujuan.
      if (!n.dibaca) {
        try {
          final kunciIdem = kunciIdempotencyStabil(
              'notif-read-${n.id}', 'read');
          await ApiClient.post('/api/notifications/${n.id}/read',
              {'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem);
          lupakanKunciIdempotency('notif-read-${n.id}', 'read');
          n.dibaca = true;
          if (mounted) setState(() {});
        } catch (_) {
          if (mounted) _info(context, 'Notifikasi belum berhasil ditandai dibaca.');
        }
      }
      if (!mounted) return;
      await bukaTujuanNotifikasi(context, type: n.jenis, tripId: n.tripId,
        participantId: n.participantId, title: n.judul, tripDeleted: n.tripDeleted,
        participantDeleted: n.participantDeleted);
      if (mounted) setState(() {});
    });
  }
  @override
  Widget build(BuildContext context) {
    final belum = notifikasiBelumDibaca;
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 6),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            if (!_DockRoot.of(context)) GestureDetector(onTap: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back, color: ink, size: 26)),
            const SizedBox(width: 6),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Notifikasi', style: h1),
              Text(belum > 0
                  ? '$belum belum dibaca • peserta baru, pembayaran masuk, reminder H-5'
                  : 'Semua sudah dibaca', style: sub)])),
            liveBadge(),
          ])),
        if (belum > 0)
          Padding(padding: const EdgeInsets.fromLTRB(18, 8, 18, 4),
            child: CupertinoButton(
              color: gold, borderRadius: BorderRadius.circular(16),
              onPressed: () async {
                final kunciIdem =
                    kunciIdempotencyStabil('notif-read-all', 'read-all');
                await jalankanAksi(context, 'Gagal menandai notifikasi',
                    () async {
                      final r = await ApiClient.post(
                          '/api/notifications/read-all',
                          {'idempotency_key': kunciIdem},
                          idempotencyKey: kunciIdem);
                      lupakanKunciIdempotency('notif-read-all', 'read-all');
                      return r;
                    },
                    kunci: 'notif-read-all', hanya: {'notifikasi'});
                if (mounted) setState(() {});
              },
              child: const Text('Tandai Semua Sudah Dibaca',
                  style: TextStyle(color: Color(0xFF4A3500), fontWeight: FontWeight.w800)))),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 10),
          child: Text('Ketuk notifikasi untuk membuka tujuannya (peserta/invoice/reminder/denah) sekaligus menandai sudah dibaca. Notifikasi muncul selama aplikasi terbuka dan izin diberikan.',
              style: sub)),
        for (final n in liveNotifikasi)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: GestureDetector(
              onTap: () => _bukaNotifikasi(n),
              child: Glass(child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Container(width: 46, height: 46,
                  decoration: BoxDecoration(borderRadius: BorderRadius.circular(15),
                      color: n.warna.withValues(alpha: 0.25),
                      border: Border.all(color: n.warna)),
                  child: Icon(n.ikon, color: n.warna, size: 22)),
                const SizedBox(width: 14),
                Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Row(children: [
                    if (!n.dibaca) ...[
                      Container(width: 9, height: 9,
                        decoration: const BoxDecoration(shape: BoxShape.circle, color: gold)),
                      const SizedBox(width: 7),
                    ],
                    Expanded(child: Text(n.judul, style: cardTitle)),
                  ]),
                  const SizedBox(height: 3),
                  Text(n.isi, style: sub),
                  const SizedBox(height: 5),
                  Text('${n.label} • ${n.waktu}${n.dibaca ? ' • Sudah dibaca' : ''}', style: sub),
                ])),
              ])))),
      ])),
    );
  }
}

// ---------- Pencarian global (satu kolom, ketat per role) ----------
/// Hasil pencarian dari data yang sudah dimuat aplikasi (ringan,
/// tanpa request baru). Marketing hanya konten/ide; operasional
/// trip/peserta/invoice peserta. Data role lain tidak dibaca.
typedef HasilCariGlobal = ({
  String grup,
  String judul,
  String ket,
  int tripId,
  int pesertaId
});

/// Hasil pencarian + total sebelum dipotong 60, agar UI bisa
/// memberi label jujur "menampilkan 60 dari X" (audit 19 Des M3).
({List<HasilCariGlobal> hasil, int total}) hasilPencarianGlobalLengkap({
  required String? peran,
  required String q,
  required List<Trip> trips,
  required List<Peserta> peserta,
  required List<KontenLive> konten,
  required List<IdeLive> ide,
}) {
  final kata = q.trim().toLowerCase();
  if (kata.length < 2) return (hasil: const [], total: 0);
  bool cocok(String s) => s.toLowerCase().contains(kata);
  // Nomor WA dibandingkan sesudah normalisasi 0/62 + digit saja:
  // cari "0859-3000", "628593000", atau "8593000" sama-sama ketemu.
  final digitQ = kata.replaceAll(RegExp(r'\D'), '');
  bool cocokWa(String wa) =>
      cocok(wa) ||
      (digitQ.length >= 3 &&
          normalisasiWa(wa).contains(normalisasiWa(kata)));
  final hasil = <HasilCariGlobal>[];
  if (peran == 'operasional') {
    // Trip template bukan trip asli: tidak ditampilkan di pencarian.
    for (final t in trips.where(
        (t) => !t.isTemplate && (cocok(t.nama) || cocok(t.tujuan)))) {
      hasil.add((grup: 'Trip', judul: t.nama,
          ket: '${t.tanggal} • sisa ${t.sisa} kursi',
          tripId: t.id, pesertaId: 0));
    }
    for (final p in peserta.where((p) =>
        cocok(p.nama) || cocokWa(p.wa) || cocok(p.invoiceNumber))) {
      hasil.add((grup: p.invoiceNumber.isNotEmpty && cocok(p.invoiceNumber)
              ? 'Invoice' : 'Peserta',
          judul: p.nama,
          ket: '${p.tripNama} • ${p.wa} • ${p.status}'
              '${p.invoiceNumber.isEmpty ? '' : ' • Invoice ${p.invoiceNumber}'}',
          tripId: p.tripId, pesertaId: p.id));
    }
  } else if (peran == 'marketing') {
    for (final k in konten.where((k) =>
        cocok(k.judul) || cocok(k.platform) || cocok(k.format) ||
        cocok(k.caption))) {
      hasil.add((grup: 'Konten', judul: k.judul,
          ket: '${k.platform} • ${k.format} • ${k.status}',
          tripId: 0, pesertaId: 0));
    }
    for (final i in ide.where((i) =>
        cocok(i.judul) || cocok(i.kategori) || cocok(i.isi))) {
      hasil.add((grup: 'Bank Ide', judul: i.judul, ket: i.kategori,
          tripId: 0, pesertaId: 0));
    }
  }
  return (hasil: hasil.take(60).toList(), total: hasil.length);
}

List<HasilCariGlobal> hasilPencarianGlobal({
  required String? peran,
  required String q,
  required List<Trip> trips,
  required List<Peserta> peserta,
  required List<KontenLive> konten,
  required List<IdeLive> ide,
}) =>
    hasilPencarianGlobalLengkap(
            peran: peran, q: q, trips: trips, peserta: peserta,
            konten: konten, ide: ide)
        .hasil;

typedef HasilCariServer = ({String kind, int id, String grup, String judul, String ket});

/// Parse only known native destinations allowed by the current role.
List<HasilCariServer> parseHasilCariServer(dynamic data, String? role, String q) {
  if (data is! Map || data['q'] != q || data['groups'] is! List) {
    throw const ApiException('Respons pencarian tidak valid.');
  }
  final allowed = role == 'marketing' ? {'content', 'idea'} :
      (role == 'operasional' || role == 'owner')
          ? {'trip', 'participant', 'participant-invoice', 'manual-invoice'}
          : <String>{};
  return [
    for (final group in data['groups'] as List)
      if (group is Map && group['items'] is List)
        for (final item in group['items'] as List)
          if (item is Map && allowed.contains(item['kind']) && _angka(item['id']) > 0)
            (kind: _teks(item['kind']), id: _angka(item['id']),
             grup: _teks(group['label']), judul: _teks(item['title']), ket: _teks(item['subtitle'])),
  ];
}

class PencarianGlobalPage extends StatefulWidget {
  final Future<dynamic> Function(String path)? cariServer;
  const PencarianGlobalPage({super.key, this.cariServer});
  @override
  State<PencarianGlobalPage> createState() => _PencarianGlobalPageState();
}
class _PencarianGlobalPageState extends State<PencarianGlobalPage> {
  String _q = '';
  Timer? _debounce;
  int _request = 0;
  bool _loading = false;
  bool _offline = false;
  String? _error;
  List<HasilCariServer> _results = [];
  @override
  void dispose() {
    _debounce?.cancel();
    _request++;
    super.dispose();
  }

  void _cari(String value) {
    _debounce?.cancel();
    final q = value.trim();
    final seq = ++_request;
    final role = peranPengguna;
    final akun = usernamePengguna;
    setState(() {
      _q = q;
      _error = null;
      _offline = false;
      _results = [];
      _loading = q.length >= 2;
    });
    if (q.length < 2) return;
    _debounce = Timer(const Duration(milliseconds: 350), () async {
      bool current() => mounted && seq == _request &&
          peranPengguna == role && usernamePengguna == akun;
      try {
        final data = await (widget.cariServer ?? ApiClient.get)(
            '/api/search?q=${Uri.encodeQueryComponent(q)}');
        if (!current()) return;
        setState(() {
          _results = parseHasilCariServer(data, role, q);
          _loading = false;
        });
      } on ApiException catch (e) {
        if (!current()) return;
        setState(() {
          // Never show cached claims after a permission/validation error.
          _offline = e.jaringan;
          _error = e.jaringan ? null : e.message;
          _loading = false;
        });
      } catch (_) {
        if (!current()) return;
        setState(() {
          _error = 'Pencarian gagal. Coba lagi.';
          _loading = false;
        });
      }
    });
  }

  Widget _tile(String group, String title, String subtitle, VoidCallback? tap) =>
    Padding(
      padding: const EdgeInsets.fromLTRB(18, 0, 18, 10),
      child: GestureDetector(onTap: tap,
        child: Glass(child: Row(children: [
          Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(group.toUpperCase(), style: const TextStyle(fontSize: 11,
              fontWeight: FontWeight.w800, color: azureDeep)),
            const SizedBox(height: 3),
            Text(title, style: cardTitle), Text(subtitle, style: sub),
          ])),
          if (tap != null) const Icon(CupertinoIcons.chevron_right, color: inkSoft, size: 18),
        ]))),
    );

  @override
  Widget build(BuildContext context) {
    final offline = _offline ? hasilPencarianGlobalLengkap(
      peran: peranPengguna, q: _q, trips: liveTrips,
      peserta: livePeserta, konten: liveKonten, ide: liveIde,
    ).hasil : <HasilCariGlobal>[];
    return halamanTurunan(context, 'Pencarian Global',
        hanyaMarketing ? 'Cari konten atau ide' : 'Cari trip, peserta, atau invoice',
        ListView(padding: const EdgeInsets.only(bottom: 120), children: [
          Padding(padding: const EdgeInsets.fromLTRB(18, 4, 18, 12),
            child: CupertinoSearchTextField(
              placeholder: hanyaMarketing ? 'Judul konten, platform, ide…'
                  : 'Nama peserta, nomor WA, trip, nomor invoice…',
              onChanged: _cari,
            )),
          if (_q.length < 2)
            const Padding(padding: EdgeInsets.all(18), child: Text('Ketik minimal 2 huruf ya.', style: sub))
          else if (_loading)
            const Padding(padding: EdgeInsets.all(18), child: CupertinoActivityIndicator())
          else if (_error != null)
            Padding(padding: const EdgeInsets.all(18), child: Text(_error!, style: sub))
          else if (_offline) ...[
            const Padding(padding: EdgeInsets.all(18), child: Text(
              'Offline — hanya data tersimpan di HP, belum tentu lengkap atau terbaru. Buka detail saat online.', style: sub)),
            TextButton(onPressed: () => _cari(_q), child: const Text('Coba lagi')),
            for (final h in offline) _tile(h.grup, h.judul, h.ket, null),
          ] else if (_results.isEmpty)
            Padding(padding: const EdgeInsets.all(18), child: Text('Tidak ada hasil untuk “$_q”.', style: sub))
          else ...[
            const Padding(padding: EdgeInsets.fromLTRB(18, 0, 18, 12), child: Text(
              'Hasil dari server (maks. 8 per kelompok, termasuk invoice peserta terkait). Persempit kata pencarian bila perlu.', style: sub)),
            for (final h in _results)
              _tile(h.grup, h.judul, h.ket, () => Navigator.push(context,
                CupertinoPageRoute(builder: (_) => _DetailCariPage(hit: h)))),
          ],
        ]));
  }
}

/// Real exact-record native detail, reauthorized at open. Never opens URLs
/// supplied by search results or substitutes a similarly named cached item.
class TombolCetakKeuangan extends StatefulWidget {
  final String module;
  final int id;
  const TombolCetakKeuangan({super.key, required this.module, required this.id});
  @override
  State<TombolCetakKeuangan> createState() => _TombolCetakKeuanganState();
}

String? jalurCetakKeuangan(String module, int id) {
  if (id <= 0) return null;
  return switch (module) {
    'participant-invoice' => '/api/participants/$id/invoice/print',
    'manual-invoice' => '/api/manual-invoices/$id/print',
    'estimates' => '/api/estimates/$id/print',
    'purchase_orders' => '/api/purchase-orders/$id/print',
    'receipts' => '/api/receipts/$id/print', _ => null,
  };
}

class _TombolCetakKeuanganState extends State<TombolCetakKeuangan> {
  bool _busy = false;
  Future<void> _cetak() async {
    final path = jalurCetakKeuangan(widget.module, widget.id);
    if (_busy || path == null || (!hanyaOwner && !hanyaOperasional)) return;
    setState(() => _busy = true);
    try {
      await cetakDokumenParitas(path, '${widget.module}-${widget.id}');
    } catch (e) {
      if (mounted) _info(context, 'Dokumen belum dapat dicetak: $e');
    } finally { if (mounted) setState(() => _busy = false); }
  }
  @override
  Widget build(BuildContext context) {
    if ((!hanyaOwner && !hanyaOperasional) || jalurCetakKeuangan(widget.module, widget.id) == null) {
      return const SizedBox.shrink();
    }
    return OutlinedButton.icon(onPressed: _busy ? null : _cetak,
      icon: const Icon(CupertinoIcons.printer),
      label: Text(_busy ? 'Menyiapkan dokumen…' : 'Cetak / Simpan PDF'));
  }
}

class _DetailCariPage extends StatefulWidget {
  final HasilCariServer hit;
  const _DetailCariPage({required this.hit});
  @override
  State<_DetailCariPage> createState() => _DetailCariPageState();
}

class _DetailCariPageState extends State<_DetailCariPage> {
  late Future<dynamic> _detail;
  @override
  void initState() { super.initState(); _detail = _load(); }
  Future<dynamic> _load() async {
    final h = widget.hit;
    final user = usernamePengguna;
    final role = peranPengguna;
    final r = await ApiClient.get('/api/search/${h.kind}/${h.id}');
    if (!mounted || usernamePengguna != user || peranPengguna != role ||
        r is! Map || r['kind'] != h.kind || _angka(_peta(r['data'])['id']) != h.id) {
      throw const ApiException('Detail pencarian sudah tidak valid.');
    }
    return r['data'];
  }

  Widget _baris(String label, Object? value) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Text(label, style: sub), const SizedBox(height: 3),
      SelectableText(_teks(value).isEmpty ? '—' : _teks(value), style: cardTitle),
    ]));

  void _edit(Widget page) async {
    await Navigator.push(context, CupertinoPageRoute(builder: (_) => page));
    if (mounted) setState(() { _detail = _load(); });
  }

  List<Widget> _isi(Map<String, dynamic> d) {
    final h = widget.hit;
    if (h.kind == 'trip') {
      final t = Trip(_teks(d['name']), _tanggalId(d['departure_date']), _teks(d['meeting_points']),
        _angka(d['price_per_person']), _angka(d['seat_quota']), _angka(d['seats_taken']),
        _angka(d['money_in']), id: h.id, destination: _teks(d['destination']),
        berangkat: DateTime.tryParse(_teks(d['departure_date'])), meetingPoints: _teks(d['meeting_points']),
        notes: _teks(d['notes']), photoUrl: _teks(d['photo_url']),
        totalTagihan: _angka(d['total_bill']), belumTerbayar: _angka(d['money_outstanding']));
      return [
        _baris('Nama trip', t.nama), _baris('Tujuan', t.destination), _baris('Tanggal', t.tanggal),
        _baris('Titik kumpul', t.meetingPoints), _baris('Harga per orang', rp(t.harga)),
        _baris('Kursi', '${t.terisi}/${t.kuota} • sisa ${t.sisa}'),
        _baris('Tagihan', rp(t.totalTagihan)), _baris('Uang masuk', rp(t.uangMasuk)),
        _baris('Belum terbayar', rp(t.belumTerbayar)), _baris('Catatan', t.notes),
        if (hanyaOwner) ...[
          tombolUtama('Lihat denah duduk', () => Navigator.push(context,
            CupertinoPageRoute(builder: (_) => OwnerSeatMapPage(tripId: t.id, title: t.nama)))),
          const SizedBox(height: 8),
          tombolUtama('Lihat laporan trip', () => Navigator.push(context,
            CupertinoPageRoute(builder: (_) => OwnerOperationalReadPage(module:'trip-report',tripId:t.id)))),
        ],
        if (hanyaOperasional) ...[
          tombolUtama('Edit Trip', () => _edit(TripFormPage(trip: t))),
          const SizedBox(height: 8),
          tombolUtama('Denah Duduk', () => _edit(DenahPage(trip: t))),
        ],
      ];
    }
    if (h.kind == 'participant' || h.kind == 'participant-invoice') {
      final p = _pesertaDariApi(d, tripNama: _teks(d['trip_name']),
        tripTanggal: _tanggalId(d['departure_date']),
        berangkat: DateTime.tryParse(_teks(d['departure_date'])));
      return [
        _baris('Nama peserta', p.nama), _baris('Trip', p.tripNama), _baris('Tanggal', p.tripTanggal),
        _baris('WhatsApp', p.wa), _baris('Jumlah orang', p.jumlah), _baris('Titik kumpul', p.titik),
        _baris('Sumber', p.sumber), _baris('Status', p.status), _baris('Tagihan', rp(p.total)),
        _baris('Dibayar bersih', rp(p.dibayar)), _baris('Sisa', rp(p.sisaBayar)),
        _baris('Nomor invoice', p.invoiceNumber), _baris('Kursi', d['seat_numbers']),
        if (p.invoiceText.isNotEmpty) _baris('Invoice', p.invoiceText),
        if (p.invoiceNumber.isNotEmpty) TombolCetakKeuangan(module: 'participant-invoice', id: p.id),
        for (final pay in p.pembayaran)
          _baris('Pembayaran ${pay.tanggal}', '${rp(pay.jumlah)} • ${pay.metode} • ${pay.catatan}'),
        for (final n in p.catatan) _baris(n.penting ? 'Catatan penting' : 'Catatan', n.isi),
        if (hanyaOperasional && liveTrips.any((t) => t.id == p.tripId))
          tombolUtama('Edit Peserta', () => _edit(PesertaFormPage(peserta: p))),
      ];
    }
    if (h.kind == 'manual-invoice') {
      final inv = ManualInvoice.dariJson(d);
      return [
        _ManualInvoiceSheet(clientName: inv.clientName, clientWhatsapp: inv.clientWhatsapp,
          category: inv.category, invoiceNo: inv.invoiceNo, invoiceDate: inv.invoiceDate,
          dueDate: inv.dueDate, items: inv.items, paid: inv.paid,
          discountPercent: inv.discountPercent, discountAmount: inv.discountAmount,
          taxPercent: inv.taxPercent, taxAmount: inv.taxAmount, notes: inv.notes,
          issuedBy: inv.issuedBy, signerName: inv.signerName, signatureUrl: inv.signatureUrl),
        TombolCetakKeuangan(module: 'manual-invoice', id: inv.id),
        if (hanyaOperasional) tombolUtama('Edit Invoice', () => _edit(InvoiceAdvanceFormPage(invoice: inv))),
      ];
    }
    final fields = h.kind == 'content' ? <String,String>{
      'title':'Judul', 'platform':'Platform', 'format':'Format', 'status_label':'Status',
      'scheduled_at':'Jadwal', 'posted_at':'Terposting', 'idea':'Ide', 'script':'Skrip',
      'caption':'Caption', 'post_url':'Link posting', 'views':'Views', 'likes':'Like',
      'comments':'Komentar', 'shares':'Share', 'saves':'Save', 'new_followers':'Follower baru',
      'notes':'Catatan',
    } : <String,String>{
      'title':'Judul', 'type_label':'Jenis', 'category':'Kategori', 'description':'Keterangan',
      'audio_name':'Audio', 'source_url':'Sumber', 'status_label':'Status',
    };
    return [
      for (final entry in fields.entries) _baris(entry.value, d[entry.key]),
      if (hanyaMarketing)
        tombolUtama('Edit ${h.kind == 'content' ? 'Konten' : 'Ide'}',
          () => _edit(MarketingPage(hasilCariAwal: d, jenisCariAwal: h.kind))),
    ];
  }

  @override
  Widget build(BuildContext context) => halamanTurunan(context, widget.hit.grup,
    'Detail hasil pencarian dari server',
    FutureBuilder<dynamic>(future: _detail, builder: (context, snap) {
      if (snap.connectionState != ConnectionState.done) {
        return const Center(child: CupertinoActivityIndicator());
      }
      if (snap.hasError || snap.data is! Map) {
        return Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
          const Text('Detail tidak tersedia atau akses sudah berubah.', style: sub),
          TextButton(onPressed: () => setState(() { _detail = _load(); }), child: const Text('Coba lagi')),
        ]));
      }
      return ListView(padding: const EdgeInsets.fromLTRB(18, 12, 18, 90), children: [
        Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start,
          children: _isi(_peta(snap.data)))),
      ]);
    }));
}

/// Tour Leader's actual assigned trips. No operational or payment data
/// is loaded into the global cache, and no mutation is enabled for viewers.
class TripSayaPage extends StatefulWidget {
  final Future<dynamic> Function(String path)? get;
  const TripSayaPage({super.key, this.get});
  @override
  State<TripSayaPage> createState() => _TripSayaPageState();
}
class _TripSayaPageState extends State<TripSayaPage> {
  Future<dynamic> _load() => (widget.get ?? ApiClient.get)('/api/assigned-trips');
  late Future<dynamic> _trips = _load();
  @override
  Widget build(BuildContext context) => halamanTurunan(context, 'Trip Saya',
    'Trip yang ditugaskan • laporan dan peserta',
    FutureBuilder<dynamic>(future: _trips, builder: (context, snap) {
      if (snap.connectionState != ConnectionState.done) return const Center(child: CupertinoActivityIndicator());
      if (snap.hasError) return Center(child: TextButton(
        onPressed: () => setState(() { _trips = _load(); }),
        child: const Text('Trip belum termuat. Coba lagi')));
      final trips = _daftar(_peta(snap.data)['data']).map(_peta).toList();
      return RefreshIndicator(onRefresh: () async {
        setState(() { _trips = _load(); });
        try { await _trips; } catch (_) {}
      }, child: ListView(physics: const AlwaysScrollableScrollPhysics(), padding: const EdgeInsets.all(18), children: [
        if (trips.isEmpty) const Text('Belum ada penugasan trip. Laporan mandiri tetap tersedia.'),
        for (final t in trips) Padding(padding: const EdgeInsets.only(bottom: 10),
          child: Glass(child: Material(type: MaterialType.transparency, child: ListTile(title: Text(_teks(t['name']), style: cardTitle),
            subtitle: Text('${_tanggalId(t['departure_date'])} • ${t['participants_count']} peserta'),
            trailing: const Icon(CupertinoIcons.chevron_right),
            onTap: () => Navigator.push(context, CupertinoPageRoute(
              builder: (_) => _TripSayaDetail(id: _angka(t['id'])))))))),
      ]));
    }));
}

class _TripSayaDetail extends StatefulWidget {
  final int id;
  const _TripSayaDetail({required this.id});
  @override
  State<_TripSayaDetail> createState() => _TripSayaDetailState();
}
class _TripSayaDetailState extends State<_TripSayaDetail> {
  String get _path => '/api/assigned-trips/${widget.id}';
  String get _scope => 'legacy-expense.${widget.id}';
  late final _journal = JurnalKirimTl(_idAkunLaporanTl);
  late Future<dynamic> _detail = ApiClient.get(_path);
  bool _checking = false;
  String? _pendingMessage;
  Future<void> _refresh() async {
    if (!mounted) return;
    setState(() { _detail = ApiClient.get(_path); });
    try { await _detail; } catch (_) {}
  }

  Future<bool> _checkPending() async {
    final key = await _journal.baca(_scope);
    if (key == null) return true;
    final res = _peta(_peta(await ApiClient.get(
      '$_path/submission-status?key=${Uri.encodeQueryComponent(key)}'))['data']);
    if (!mounted) return false;
    if (res['status'] == 'completed') {
      await _journal.hapus(_scope);
      await _refresh();
      if (mounted) _info(context, 'Kiriman sebelumnya sudah tersimpan. Periksa daftar biaya.');
      return false;
    }
    // Never silently discard or resubmit an uncertain payment/expense.
    setState(() => _pendingMessage = 'Kiriman sebelumnya belum terkonfirmasi. Periksa daftar biaya; hubungi Admin sebelum mencatat ulang.');
    if (res['status'] == 'missing' && await _journal.cukupLama(_scope) && mounted) {
      final resolved = await konfirmasi(context, 'Periksa kiriman biaya',
        'Server tidak menemukan status kiriman lama. Ini bukan bukti belum tersimpan. Hanya lanjut jika daftar biaya sudah diperiksa bersama Admin dan dipastikan kiriman belum masuk.',
        labelYa: 'Sudah diperiksa', merusak: false);
      if (resolved) {
        await _journal.hapus(_scope);
        if (mounted) setState(() => _pendingMessage = null);
        return true;
      }
    }
    return false;
  }

  Future<void> _tambah() async {
    if (_checking) return;
    setState(() => _checking = true);
    try {
      if (!await _checkPending() || !mounted) return;
      await Navigator.push(context, CupertinoPageRoute(builder: (_) =>
        _TripSayaExpenseForm(id: widget.id, journal: _journal, scope: _scope)));
      await _refresh();
    } catch (e) {
      if (mounted) _info(context, 'Status biaya tidak dapat diperiksa: $e');
    } finally {
      if (mounted) setState(() => _checking = false);
    }
  }

  Future<void> _hapus(int id) async {
    if (_checking || !await konfirmasi(context, 'Hapus biaya?', 'Biaya milikmu akan dihapus dari trip ini.')) return;
    if (!mounted) return;
    setState(() => _checking = true);
    try { await hapusDenganIdempotency('$_path/expenses/$id'); await _refresh(); }
    catch (e) { if (mounted) _info(context, 'Biaya belum terhapus: $e'); }
    finally { if (mounted) setState(() => _checking = false); }
  }

  Future<void> _struk(int id) async {
    try {
      final bytes = await ApiClient.downloadParitas('/api/expenses/$id/receipt');
      if (!mounted) return;
      await showDialog<void>(context: context, builder: (ctx) => AlertDialog(
        title: const Text('Foto struk'), content: Image.memory(bytes, fit: BoxFit.contain,
          errorBuilder: (_, __, ___) => const Text('Foto tidak dapat dibaca.')),
        actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Tutup'))]));
    } catch (e) { if (mounted) _info(context, 'Foto struk gagal dimuat: $e'); }
  }

  @override
  Widget build(BuildContext context) => halamanTurunan(context, 'Detail Trip Saya',
    'Peserta dan biaya trip penugasan',
    FutureBuilder<dynamic>(future: _detail, builder: (context, snap) {
      if (snap.connectionState != ConnectionState.done) return const Center(child: CupertinoActivityIndicator());
      if (snap.hasError) return Center(child: TextButton(onPressed: _refresh,
        child: const Text('Detail tidak tersedia. Coba lagi')));
      final d = _peta(_peta(snap.data)['data']);
      if (_angka(d['id']) != widget.id || !hanyaTourLeader) return const Center(child: Text('Akses tidak tersedia.'));
      return RefreshIndicator(onRefresh: _refresh, child: ListView(
        padding: const EdgeInsets.all(18), physics: const AlwaysScrollableScrollPhysics(), children: [
        Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(_teks(d['name']), style: h1),
          Text('${_teks(d['destination'])} • ${_tanggalId(d['departure_date'])}', style: sub),
          Text('Titik kumpul: ${_teks(d['meeting_points'])}', style: sub),
        ])),
        const SizedBox(height: 12),
        tombolUtama('Sharelock & SOS (global)', () => Navigator.push(context,
          CupertinoPageRoute(builder: (_) => halamanSharelock()))),
        const SizedBox(height: 8),
        tombolUtama('Buat Laporan Mandiri Trip Ini', () => Navigator.push(context,
          CupertinoPageRoute(builder: (_) => halamanLaporanTl(tripAwal: _teks(d['name']),
            tanggalAwal: _teks(d['departure_date']))))),
        const SizedBox(height: 14),
        Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Peserta (${_angka(d['participants_count'])})', style: cardTitle),
          for (final p in _daftar(d['participants']).map(_peta))
            Material(type: MaterialType.transparency, child: ListTile(contentPadding: EdgeInsets.zero,
              title: Text(_teks(p['name'])),
              subtitle: Text('${_angka(p['pax'])} orang • ${_teks(p['meeting_point'])}'),
              trailing: _teks(p['whatsapp']).isEmpty ? null : TextButton(onPressed: () async {
                if (!await bukaWa(_teks(p['whatsapp'])) && mounted) _info(context, 'WhatsApp tidak dapat dibuka.');
              }, child: const Text('WA')))),
        ])),
        const SizedBox(height: 14),
        Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Biaya lama trip penugasan', style: cardTitle),
          Text('Total biaya: ${rp(_angka(d['total']))}', style: cardTitle),
          for (final c in _peta(d['by_category']).entries) Text('${c.key}: ${rp(_angka(c.value))}', style: sub),
          if (_pendingMessage != null) Text(_pendingMessage!, style: sub),
          if (!_checking) tombolUtama('Catat biaya / Periksa kiriman', _tambah),
          if (_checking) const Center(child: CupertinoActivityIndicator()),
          for (final e in _daftar(d['expenses']).map(_peta)) ...[
            const Divider(),
            Text('${rp(_angka(e['amount']))} • ${_teks(e['description'])}', style: cardTitle),
            Text('${_tanggalId(e['expense_date'])} • ${_teks(e['user_name'])}', style: sub),
            if (e['receipt_private'] == true) const Text('Bukti hanya dapat dilihat pemilik.', style: sub)
            else if (_teks(e['receipt_url']).isNotEmpty)
              TextButton(onPressed: () => _struk(_angka(e['id'])), child: const Text('Lihat foto struk'))
            else const Text('Tanpa struk', style: sub),
            if (e['can_delete'] == true && !_checking)
              TextButton(onPressed: () => _hapus(_angka(e['id'])), child: const Text('Hapus biaya')),
          ],
        ])),
      ]));
    }));
}

class _TripSayaExpenseForm extends StatefulWidget {
  final int id;
  final JurnalKirimTl journal;
  final String scope;
  const _TripSayaExpenseForm({required this.id, required this.journal, required this.scope});
  @override
  State<_TripSayaExpenseForm> createState() => _TripSayaExpenseFormState();
}
class _TripSayaExpenseFormState extends State<_TripSayaExpenseForm> {
  final _desc = TextEditingController();
  final _amount = TextEditingController();
  DateTime _day = hariIniWib();
  Uint8List? _photo;
  bool _saving = false;
  bool _sent = false;
  @override
  void dispose() { _desc.dispose(); _amount.dispose(); super.dispose(); }
  Future<void> _camera() async {
    try {
      final f = await ImagePicker().pickImage(source: ImageSource.camera, preferredCameraDevice: CameraDevice.rear,
        imageQuality: 82, maxWidth: 1800, maxHeight: 1800);
      if (f == null) return;
      final bytes = await f.readAsBytes();
      if (bytes.length > 10240 * 1024) throw const ApiException('Foto terlalu besar, maksimum 10 MB.');
      if (mounted) setState(() => _photo = bytes);
    } catch (e) { if (mounted) _info(context, 'Kamera tidak dapat dibuka: $e'); }
  }
  Future<void> _simpan() async {
    if (_saving || _sent) return;
    final nominal = parseNominalTl(_amount.text);
    if (nominal == null || _desc.text.trim().isEmpty || _desc.text.trim().length > 255) {
      _info(context, 'Isi keterangan (maks. 255 karakter) dan nominal rupiah yang valid.');
      return;
    }
    final key = buatIdempotencyKey('tl-legacy');
    final body = <String,dynamic>{'description': _desc.text.trim(), 'amount': nominal, 'expense_date': tanggalIso(_day)};
    final path = '/api/assigned-trips/${widget.id}/expenses';
    setState(() => _saving = true);
    try {
      await widget.journal.simpan(widget.scope, key);
      if (_photo == null) {
        await ApiClient.post(path, body, idempotencyKey: key);
      } else {
        await ApiClient.uploadMultipart(path,
          fields: body.map((key, value) => MapEntry(key, '$value')),
          fileField: 'receipt', fileBytes: _photo!, filename: 'struk.jpg', idempotencyKey: key);
      }
      await widget.journal.hapus(widget.scope);
      if (mounted) Navigator.pop(context, true);
    } on ApiException catch (e) {
      if (const [401, 403, 404, 405, 422, 429].contains(e.statusCode)) {
        await widget.journal.hapus(widget.scope);
      } else if (mounted) { setState(() => _sent = true); }
      if (mounted) _info(context, _sent ? 'Kiriman belum terkonfirmasi. Kembali dan periksa status; jangan catat ulang.' : e.message);
    } catch (_) {
      if (mounted) {
        setState(() => _sent = true);
        _info(context, 'Kiriman belum terkonfirmasi. Kembali dan periksa status.');
      }
    } finally { if (mounted) setState(() => _saving = false); }
  }
  @override
  Widget build(BuildContext context) => halamanTurunan(context, 'Catat biaya trip',
    'Foto struk memakai kamera langsung',
    ListView(padding: const EdgeInsets.all(18), children: [
      kolomForm('Keterangan', _desc),
      kolomForm('Nominal (Rp)', _amount, keyboard: TextInputType.number),
      ListTile(title: Text('Tanggal: ${tanggalIso(_day)}'), trailing: const Icon(CupertinoIcons.calendar),
        onTap: _saving || _sent ? null : () async {
          final d = await showDatePicker(context: context, initialDate: _day,
            firstDate: DateTime(2000), lastDate: DateTime(2100));
          if (d != null && mounted) setState(() => _day = d);
        }),
      if (_photo != null) ...[
        Image.memory(_photo!, height: 180, fit: BoxFit.contain),
        TextButton(onPressed: _saving || _sent ? null : () => setState(() => _photo = null),
          child: const Text('Hapus foto')),
      ],
      if (!_saving && !_sent) tombolUtama(_photo == null ? 'Ambil foto struk (opsional)' : 'Foto ulang', _camera),
      const SizedBox(height: 12),
      if (!_saving && !_sent) tombolUtama('Simpan biaya', _simpan),
      if (_saving) const Center(child: CupertinoActivityIndicator()),
      if (_sent) const Text('Status belum pasti. Kembali ke detail untuk periksa kiriman.'),
    ]));
}

/// Owner-only browse pages deliberately do not reuse Admin screens with
/// mutating buttons or global operational cache. GETs are already authorized
/// by the server's web-equivalent read-only Owner role.
class OwnerReadPage extends StatefulWidget {
  final String module;
  final int? tripId;
  final Future<dynamic> Function(String path)? get;
  const OwnerReadPage({super.key, this.module = 'trips', this.tripId, this.get});
  @override
  State<OwnerReadPage> createState() => _OwnerReadPageState();
}
class _OwnerReadPageState extends State<OwnerReadPage> {
  int _page = 1;
  String _month = tanggalIso(hariIniWib()).substring(0,7);
  bool _exporting = false;
  Future<void> _export(bool csv) async {
    if (!hanyaOwner || _exporting) return;
    final month = _month;
    setState(() => _exporting = true);
    try {
      await exportLaporanMarketingAman(month, csv: csv, masihAktif: () => mounted && hanyaOwner);
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyiapkan laporan: $e');
    } finally {
      if (mounted) setState(() => _exporting = false);
    }
  }
  late Future<dynamic> _data = _load();
  String get _title => switch (widget.module) {
    'participants' => 'Peserta Trip', 'invoices' => 'Invoice Lanjutan',
    'contents' => 'Digital Marketing', 'ideas' => 'Bank Ide',
    'report' => 'Laporan Marketing', 'strategy'=>'Strategi Marketing', 'dashboard'=>'Dashboard', _ => 'Daftar Trip',
  };
  Future<dynamic> _load() async {
    if (!hanyaOwner) throw const ApiException('Khusus Owner.');
    final path = switch (widget.module) {
      'participants' => '/api/trips/${widget.tripId}/participants?page=$_page&per_page=50',
      'invoices' => '/api/manual-invoices?page=$_page&per_page=50',
      'contents' => '/api/marketing/contents?month=$_month',
      'ideas' => '/api/marketing/ideas',
      'report' => '/api/marketing/report?month=$_month',
      'strategy'=>'/api/marketing/strategy', 'dashboard'=>'/api/dashboard',
      _ => '/api/trips?page=$_page&per_page=50',
    };
    return (widget.get ?? ApiClient.get)(path);
  }
  void _reload() => setState(() { _data = _load(); });
  void _monthStep(int step) {
    final d = DateTime.parse('$_month-01');
    setState(() {
      _month = tanggalIso(DateTime(d.year,d.month + step,1)).substring(0,7);
      _data = _load();
    });
  }
  void _open(Map<String,dynamic> d) {
    final id = _angka(d['id']);
    if (id <= 0) return;
    final kind = switch (widget.module) {
      'participants' => 'participant', 'invoices' => 'manual-invoice', _ => 'trip',
    };
    if (widget.module == 'contents' || widget.module == 'ideas') {
      // These list APIs return full records (not cached thumbnails).
      final fields = widget.module == 'contents' ? <String,String>{
        'title':'Judul','platform':'Platform','format':'Format','status_label':'Status',
        'scheduled_at':'Jadwal','posted_at':'Terposting','idea':'Ide','script':'Skrip','caption':'Caption',
        'post_url':'Link posting','views':'Views','likes':'Like','comments':'Komentar','shares':'Share',
        'saves':'Save','new_followers':'Follower baru','notes':'Catatan',
      } : <String,String>{'title':'Judul','type_label':'Jenis','category':'Kategori','description':'Keterangan',
        'audio_name':'Audio','source_url':'Sumber','status_label':'Status'};
      Navigator.push(context, CupertinoPageRoute(builder: (ctx) => halamanTurunan(ctx, _title,
        'Data server • lihat saja', ListView(padding: const EdgeInsets.all(18), children: [
          if (hanyaOwner) Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            for (final f in fields.entries) Padding(padding: const EdgeInsets.only(bottom: 12),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(f.value, style: sub), SelectableText(_teks(d[f.key]).isEmpty ? '—' : _teks(d[f.key]), style: cardTitle),
              ])),
          ])),
        ]))));
    } else {
      Navigator.push(context, CupertinoPageRoute(builder: (_) => _DetailCariPage(hit:
        (kind:kind,id:id,grup:_title,judul:_teks(d['name'] ?? d['invoice_no']),ket:''))));
    }
  }
  @override
  Widget build(BuildContext context) => halamanTurunan(context, _title, 'Owner • mode lihat saja',
    FutureBuilder<dynamic>(future: _data, builder: (context,snap) {
      if (!hanyaOwner) return const Center(child: Text('Akses tidak tersedia.'));
      if (snap.connectionState != ConnectionState.done) return const Center(child: CupertinoActivityIndicator());
      if (snap.hasError) return Center(child: TextButton(onPressed: _reload, child: const Text('Data gagal dimuat. Coba lagi')));
      final r = _peta(snap.data);
      final rows = _daftar(r['data']).map(_peta).toList();
      final meta = _peta(r['meta']);
      return ListView(padding: const EdgeInsets.all(18), children: [
        if (widget.module == 'contents' || widget.module == 'report')
          Row(children: [
            IconButton(tooltip:'Bulan sebelumnya',onPressed:()=>_monthStep(-1),icon:const Icon(CupertinoIcons.chevron_left)),
            Expanded(child:Text(_month,textAlign:TextAlign.center,style:cardTitle)),
            IconButton(tooltip:'Bulan berikutnya',onPressed:()=>_monthStep(1),icon:const Icon(CupertinoIcons.chevron_right)),
          ]),
        if(widget.module=='dashboard') ...[
          Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text('Ringkasan operasional',style:cardTitle),
            for(final e in {'tripCount':'Trip','packageCount':'Paket','guidebookCount':'Buku panduan','unreadNotifications':'Notifikasi belum dibaca (jumlah sistem)'}.entries)
              Text('${e.value}: ${_peta(r['data'])[e.key] ?? '—'}',style:sub),
            if(_peta(r['data'])['totalMoneyIn']!=null) Text('Uang masuk: ${rp(_angka(_peta(r['data'])['totalMoneyIn']))}',style:cardTitle),
            if(_peta(r['data'])['totalOutstanding']!=null) Text('Belum lunas: ${rp(_angka(_peta(r['data'])['totalOutstanding']))}',style:sub),
          ])),
          const SizedBox(height:10),Text('3 trip berikutnya',style:cardTitle),
          for(final trip in _daftar(_peta(r['data'])['upcomingTrips']).map(_peta))
            Padding(padding:const EdgeInsets.only(top:8),child:Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text(_teks(trip['name']),style:cardTitle),Text(_tanggalId(trip['departure_date']),style:sub),
              TextButton(onPressed:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>_DetailCariPage(hit:(
                kind:'trip',id:_angka(trip['id']),grup:'Trip',judul:_teks(trip['name']),ket:'')))),
                child:const Text('Lihat detail')),
            ]))),
          TextButton(onPressed:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const KeuanganPage())),
            child:const Text('Grafik dan Laporan Keuangan')),
        ] else if(widget.module=='strategy') ...[
          Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(_teks(r['week_label']),style:cardTitle),Text(_teks(r['data_basis']),style:sub),
            Text('Terposting: ${_peta(r['this_week'])['posted'] ?? '—'} • Terlewat: ${_peta(r['this_week'])['overdue'] ?? '—'}',style:cardTitle),
            const SizedBox(height:8),Text('Rekomendasi',style:cardTitle),
            for(final e in _daftar(r['recommendations']).map(_peta)) Text('${e['title']}: ${e['detail']}',style:sub),
            const SizedBox(height:8),Text('Jam posting (WIB)',style:cardTitle),
            for(final e in _daftar(r['best_times']).map(_peta))
              Text('${e['platform']}: ${_daftar(e['windows']).map(_teks).join(' & ')} • ${e['basis']}',style:sub),
            const SizedBox(height:8),Text('Format konten',style:cardTitle),
            for(final e in _daftar(r['formats']).map(_peta)) Text('${e['format']}: ${e['verdict']}',style:sub),
            const SizedBox(height:8),Text('Ide hook',style:cardTitle),
            for(final e in _daftar(r['hooks']).map(_peta)) Text('${e['hook']} • ${e['angle']} (${e['source']})',style:sub),
          ])),
        ] else if (widget.module == 'report') ...[
          Glass(child: Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(_teks(r['month_label']),style:cardTitle),
            SelectableText(_teks(r['text']).isEmpty ? 'Laporan belum tersedia.' : _teks(r['text']),style:sub),
          ])),
          if (r['month'] == _month && r['text'] is String && _teks(r['text']).trim().isNotEmpty) ...[
            Wrap(spacing: 8, children: [
              OutlinedButton(onPressed: _exporting ? null : () => _export(true), child: const Text('Export CSV')),
              OutlinedButton(onPressed: _exporting ? null : () => _export(false), child: const Text('Export PDF')),
            ]),
            if (_exporting) const LinearProgressIndicator(),
          ],
          if (r['text'] is String) TextButton(onPressed:() async {
            await Clipboard.setData(ClipboardData(text:r['text'] as String));
            if(mounted) _info(context,'Teks laporan disalin.');
          },child:const Text('Salin laporan')),
        ] else ...[
          if(rows.isEmpty) const Text('Tidak ada data.'),
          for(final d in rows) Padding(padding:const EdgeInsets.only(bottom:10),
            child: Glass(child: Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
              Text(_teks(d['name'] ?? d['title'] ?? d['invoice_no']),style:cardTitle),
              Text(switch(widget.module) {
                'trips' => '${_tanggalId(d['departure_date'])} • ${d['participants_count']} peserta',
                'participants' => '${_teks(d['status'])} • ${d['pax']} orang',
                'invoices' => '${_teks(d['client_name'])} • ${rp(_angka(d['total']))}',
                'contents' => '${_teks(d['platform'])} • ${_teks(d['status_label'])}',
                _ => '${_teks(d['category'])} • ${_teks(d['status_label'])}',
              },style:sub),
              TextButton(onPressed:()=>_open(d),child:const Text('Lihat detail')),
              if(widget.module=='trips') ...[
                TextButton(onPressed:()=>Navigator.push(context,
                  CupertinoPageRoute(builder:(_)=>OwnerReadPage(module:'participants',tripId:_angka(d['id'])))),
                  child:const Text('Lihat daftar peserta')),
                TextButton(onPressed:()=>Navigator.push(context,
                  CupertinoPageRoute(builder:(_)=>OwnerSeatMapPage(tripId:_angka(d['id']),title:_teks(d['name'])))),
                  child:const Text('Lihat denah')),
              ],
            ]))),
          if (_angka(meta['last_page']) > 1)
            Row(mainAxisAlignment:MainAxisAlignment.spaceBetween,children:[
              TextButton(onPressed:_page>1?(){setState((){_page--;_data=_load();});}:null,child:const Text('Sebelumnya')),
              Text('Halaman $_page/${meta['last_page']}'),
              TextButton(onPressed:_page<_angka(meta['last_page'])?(){setState((){_page++;_data=_load();});}:null,child:const Text('Berikutnya')),
            ]),
        ],
        TextButton(onPressed:_reload,child:const Text('Muat ulang')),
      ]);
    }));
}

/// Owner can see only a saved seat layout. Server supplies row geometry
/// and occupant data, and the GET never constructs a map or rotates its link.
String? linkDenahPublikAman(Map<String, dynamic> data) {
  if (data['share_expired'] == true) return null;
  final raw = _teks(data['url'] ?? data['share_url']);
  final uri = Uri.tryParse(raw);
  if (uri == null || uri.scheme != 'https' || uri.host != Uri.parse(ApiClient.defaultBaseUrl).host ||
      uri.userInfo.isNotEmpty || uri.hasPort || uri.pathSegments.length != 2 ||
      uri.pathSegments.first != 'denah' || uri.pathSegments.last.isEmpty ||
      uri.hasQuery || uri.hasFragment) return null;
  return raw;
}

class OwnerSeatMapPage extends StatefulWidget {
  final int tripId;
  final String title;
  final Future<dynamic> Function(String path)? get;
  const OwnerSeatMapPage({super.key, required this.tripId, required this.title, this.get});
  @override
  State<OwnerSeatMapPage> createState() => _OwnerSeatMapPageState();
}
class _OwnerSeatMapPageState extends State<OwnerSeatMapPage> {
  Future<dynamic> _load() async {
    if(!hanyaOwner) throw const ApiException('Khusus Owner.');
    return (widget.get ?? ApiClient.get)('/api/trips/${widget.tripId}/seat-map');
  }
  late Future<dynamic> _data = _load();
  bool _checkingLink = false;
  Future<void> _lihatLink() async {
    if (!hanyaOwner || _checkingLink) return;
    final username = usernamePengguna;
    setState(() => _checkingLink = true);
    try {
      final r = await (widget.get ?? ApiClient.get)('/api/trips/${widget.tripId}/seat-map/share-link');
      if (!mounted || !hanyaOwner || usernamePengguna != username) return;
      final link = linkDenahPublikAman(_peta(_peta(r)['data']));
      if (link == null) {
        _info(context, 'Link denah tidak aktif. Hanya Admin yang dapat membuat link baru.');
      } else {
        await showDialog<void>(context: context, builder: (ctx) => AlertDialog(
          title: const Text('Link denah publik'),
          content: SelectableText(link),
          actions: [TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Tutup')),
            TextButton(onPressed: () async {
              if (!hanyaOwner || usernamePengguna != username) return;
              await Clipboard.setData(ClipboardData(text: link));
              if (ctx.mounted) Navigator.pop(ctx);
              if (mounted) _info(context, 'Link denah disalin.');
            }, child: const Text('Salin link'))],
        ));
      }
    } catch (e) {
      if (mounted) _info(context, 'Link denah belum dapat dimuat. Coba lagi.');
    } finally {
      if (mounted) setState(() => _checkingLink = false);
    }
  }
  @override
  Widget build(BuildContext context)=>halamanTurunan(context,'Denah Duduk',widget.title,
    FutureBuilder<dynamic>(future:_data,builder:(context,snap){
      if(!hanyaOwner) return const Center(child:Text('Akses tidak tersedia.'));
      if(snap.connectionState!=ConnectionState.done) return const Center(child:CupertinoActivityIndicator());
      if(snap.hasError) return Center(child:TextButton(onPressed:()=>setState((){_data=_load();}),
        child:const Text('Denah belum termuat. Coba lagi')));
      final r=_peta(snap.data), d=_peta(r['data']);
      if(r['configured']==false) return const Center(child: Padding(padding: EdgeInsets.all(20),
        child:Text('Denah belum dibuat oleh Admin. Tidak ada kursi atau link baru yang dibuat.',
          textAlign:TextAlign.center)));
      if(_angka(d['trip_id'])!=widget.tripId || d['rows'] is! List) {
        return const Center(child:Text('Denah dari server tidak sesuai.'));
      }
      final seats = {for(final e in _daftar(d['seats']).map(_peta)) _angka(e['seat_number']):e};
      Widget seat(dynamic raw) {
        final no=_angka(raw), e=seats[no]??{};
        final name=_teks(e['occupant_name']), label=_teks(e['label']);
        final colorRaw=_teks(e['color']).replaceFirst('#','');
        final colorValue=RegExp(r'^[0-9a-fA-F]{6}$').hasMatch(colorRaw)
          ? int.tryParse(colorRaw,radix:16):null;
        final color=name.isEmpty?Colors.white:colorValue==null?azure.withValues(alpha:.20):Color(0xff000000|colorValue).withValues(alpha:.32);
        return GestureDetector(
          onTap:()=>showDialog<void>(context:context,builder:(ctx)=>AlertDialog(
            title:Text('Kursi ${label.isEmpty?no:label}'),
            content:Text(name.isEmpty?'Kosong':name),actions:[
              TextButton(onPressed:()=>Navigator.pop(ctx),child:const Text('Tutup')),
            ])),
          child:Container(width:62,height:58,margin:const EdgeInsets.all(2),
            decoration:BoxDecoration(color:color,borderRadius:BorderRadius.circular(8),border:Border.all(color:lineSoft)),
            child:Column(mainAxisAlignment:MainAxisAlignment.center,children:[
              Text(label.isEmpty?'$no':label,style:const TextStyle(color:ink,fontWeight:FontWeight.w700)),
              Text(name.isEmpty?'Kosong':name,maxLines:2,overflow:TextOverflow.ellipsis,
                textAlign:TextAlign.center,style:const TextStyle(color:ink,fontSize:10)),
            ])));
      }
      return ListView(padding:const EdgeInsets.all(18),children:[
        Text(_teks(d['custom_title']).isEmpty?'DENAH DUDUK':_teks(d['custom_title']),style:cardTitle),
        Text('${_angka(d['occupied_count'])}/${_angka(d['total_seats'])} kursi terisi • lihat saja',style:sub),
        const SizedBox(height:10),
        Glass(child:SingleChildScrollView(scrollDirection:Axis.horizontal,child:Column(
          crossAxisAlignment:CrossAxisAlignment.center,children:[
            Text(_teks(d['dashboard_label']),style:cardTitle),
            Text('${_teks(d['co_driver_label'])}   ${_teks(d['tl_label'])}   ${_teks(d['driver_label'])}',style:sub),
            const SizedBox(height:8),
            for(final row in _daftar(d['rows']).map(_peta)) Row(mainAxisSize:MainAxisSize.min,children:[
              for(final no in _daftar(row['left'])) seat(no),
              if(row['back']!=true && _daftar(row['right']).isNotEmpty) const SizedBox(width:22),
              for(final no in _daftar(row['right'])) seat(no),
            ]),
          ]))),
        if(d['show_facilities']==true) ...[
          const SizedBox(height:12),Text('Fasilitas bus',style:cardTitle),
          for(final item in _daftar(d['facilities'])) Text('• ${_teks(item)}',style:sub),
        ],
        const SizedBox(height:10),
        TextButton(onPressed: _checkingLink ? null : _lihatLink, child: const Text('Lihat link denah publik')),
        TextButton(onPressed:()=>setState((){_data=_load();}),child:const Text('Muat ulang')),
      ]);
    }));
}

class OwnerOperationalReadPage extends StatefulWidget {
  final String module;
  final int? tripId;
  final Future<dynamic> Function(String path)? get;
  const OwnerOperationalReadPage({super.key,required this.module,this.tripId,this.get});
  @override
  State<OwnerOperationalReadPage> createState()=>_OwnerOperationalReadPageState();
}
class _OwnerOperationalReadPageState extends State<OwnerOperationalReadPage> {
  String _search='';
  int _limit=50;
  String get _title=>switch(widget.module){
    'reminder'=>'Reminder H-5', 'history'=>'Riwayat Refund & Reschedule',
    'settings'=>'Pengaturan Invoice', 'signers'=>'Penanda Tangan Invoice',
    'trip-report'=>'Laporan Trip','lead'=>'Sumber Lead',_=>'Akses',
  };
  String get _path=>switch(widget.module){
    'reminder'=>'/api/reminders','history'=>'/api/reports/refund-reschedule?limit=$_limit',
    'settings'=>'/api/invoice-settings','signers'=>'/api/invoice-signers',
    'trip-report'=>'/api/trips/${widget.tripId}/report','lead'=>'/api/reports/lead-sources',
    _=>'',
  };
  Future<dynamic> _load() async {
    if(!hanyaOwner || _path.isEmpty) throw const ApiException('Akses tidak tersedia.');
    return (widget.get ?? ApiClient.get)(_path);
  }
  late Future<dynamic> _data=_load();
  void _reload()=>setState((){_data=_load();});
  void _participant(int id,String title) {
    if(id<=0) return;
    Navigator.push(context,CupertinoPageRoute(builder:(_)=>_DetailCariPage(hit:(
      kind:'participant',id:id,grup:'Peserta',judul:title,ket:''))));
  }
  Widget _card(List<Widget> children)=>Padding(padding:const EdgeInsets.only(bottom:10),
    child:Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:children)));
  bool _match(String value)=>_search.isEmpty||value.toLowerCase().contains(_search.toLowerCase());
  @override
  Widget build(BuildContext context)=>halamanTurunan(context,_title,'Owner • lihat saja',
    FutureBuilder<dynamic>(future:_data,builder:(context,snap){
      if(!hanyaOwner) return const Center(child:Text('Akses tidak tersedia.'));
      if(snap.connectionState!=ConnectionState.done) return const Center(child:CupertinoActivityIndicator());
      if(snap.hasError) return Center(child:TextButton(onPressed:_reload,child:const Text('Data belum termuat. Coba lagi')));
      final r=_peta(snap.data),d=_peta(r['data']),rows=_daftar(r['data']).map(_peta).toList();
      return ListView(padding:const EdgeInsets.all(18),children:[
        if(widget.module=='reminder'||widget.module=='history') CupertinoSearchTextField(
          placeholder:'Cari nama peserta atau trip…',onChanged:(v)=>setState(()=>_search=v)),
        if(widget.module=='reminder') ...[
          if(rows.isEmpty) const Text('Tidak ada peserta belum lunas pada keberangkatan H-5.'),
          for(final e in rows)
            if(_match('${_peta(e['participant'])['name']} ${_peta(e['trip'])['name']}'))
              _card([
                Text('${_teks(e['bucket'])} • ${_teks(_peta(e['participant'])['name'])}',style:cardTitle),
                Text('${_teks(_peta(e['trip'])['name'])} • ${_tanggalId(_peta(e['trip'])['departure_date'])}',style:sub),
                Text('Sisa: ${rp(_angka(e['balance']))}',style:cardTitle),
                TextButton(onPressed:()=>_participant(_angka(_peta(e['participant'])['id']),_teks(_peta(e['participant'])['name'])),
                  child:const Text('Lihat detail peserta')),
                if (_teks(e['billing_link']).isNotEmpty)
                  TextButton(onPressed: () async {
                    if (!hanyaOwner) return;
                    final link = _teks(e['billing_link']);
                    final host = Uri.tryParse(link)?.host;
                    final ok = const {'wa.me','api.whatsapp.com'}.contains(host) && await bukaLinkEksternal(link);
                    if (!ok && mounted) _info(context, 'Tidak bisa membuka WhatsApp.');
                  }, child: const Text('Buka tagihan di WhatsApp')),
              ]),
        ],
        if(widget.module=='history') ...[
          Text('Maks. $_limit catatan terbaru dari server',style:sub),
          if(rows.isEmpty) const Text('Belum ada riwayat.'),
          for(final e in rows)
            if(_match('${e['participant_name']} ${e['from_trip']} ${e['to_trip']}'))
              _card([
                Text('${_teks(e['type'])} • ${_teks(e['participant_name'])}',style:cardTitle),
                Text(_tanggalId(e['created_at']),style:sub),
                if(_teks(e['type'])=='refund') Text(rp(_angka(e['amount'])),style:cardTitle),
                Text('${_teks(e['from_trip'])} → ${_teks(e['to_trip'])}',style:sub),
                if(_teks(e['note']).isNotEmpty) SelectableText(_teks(e['note']),style:sub),
              ]),
          if(rows.length>=_limit && _limit<200)
            TextButton(onPressed:(){_limit=(_limit+50).clamp(50,200).toInt();_reload();},child:const Text('Muat lebih banyak')),
        ],
        if(widget.module=='settings') ...[
          if(r['initialized']==false) const Text('Pengaturan belum disimpan. Menampilkan nilai bawaan server (tidak dibuat otomatis).'),
          _card([
            for(final e in {
              'company_name':'Nama perusahaan','brand_name':'Merek','address':'Alamat','mobile':'HP',
              'telephone':'Telepon','email':'Email','website':'Situs web','bank_name':'Bank',
              'bank_account_number':'Nomor rekening','bank_account_name':'Nama rekening','terms':'Syarat & ketentuan',
              'signer_name':'Penanda tangan bawaan',
            }.entries) ...[
              Text(e.value,style:sub),SelectableText(_teks(d[e.key]).isEmpty?'—':_teks(d[e.key]),style:cardTitle),
              const SizedBox(height:12),
            ],
          ]),
        ],
        if(widget.module=='signers') ...[
          if(rows.isEmpty) const Text('Belum ada profil penanda tangan.'),
          for(final e in rows) _card([
            Text(_teks(e['name']),style:cardTitle),
            Text(e['is_default']==true?'Penanda tangan default':'Profil tambahan',style:sub),
            if(_teks(e['signature_url']).isNotEmpty) gambarServer(_teks(e['signature_url']),height:90,width:150,
              fit:BoxFit.contain,cadangan:const Text('Foto tanda tangan tidak tersedia.'))
            else const Text('Belum ada foto tanda tangan.',style:sub),
          ]),
        ],
        if(widget.module=='trip-report') _card([
          Text('Laporan asli dari server',style:cardTitle),
          SelectableText(_teks(d['report_text']).isEmpty?'Laporan belum tersedia.':_teks(d['report_text']),style:sub),
          if(_teks(d['report_text']).isNotEmpty) TextButton(onPressed:()=>Clipboard.setData(ClipboardData(text:_teks(d['report_text']))),
            child:const Text('Salin laporan')),
        ]),
        if(widget.module=='lead') ...[
          if(rows.isEmpty) const Text('Belum ada data.'),
          for(final e in rows) _card([Text(_teks(e['source']),style:cardTitle),
            Text('${e['participants_count']} peserta • ${e['pax']} orang • ${rp(_angka(e['money_in']))}',style:sub)]),
        ],
        TextButton(onPressed:_reload,child:const Text('Muat ulang')),
      ]);
    }));
}

/// Explicit read-only financial/maintenance document browsing. Only
/// allowlisted GET paths are used; only explicit mark-read actions for notifications.
class OwnerDocumentsPage extends StatefulWidget {
  final String module;
  final Future<dynamic> Function(String path)? get;
  final Future<dynamic> Function(String path, Map<String,dynamic> body)? post;
  const OwnerDocumentsPage({super.key, required this.module, this.get, this.post});
  @override
  State<OwnerDocumentsPage> createState() => _OwnerDocumentsPageState();
}
class _OwnerDocumentsPageState extends State<OwnerDocumentsPage> {
  int _page = 1;
  String _q = '', _status = '', _trashKind = 'trips';
  static const titles = <String,String>{
    'invoice':'Invoice Peserta','estimates':'Penawaran','purchase_orders':'Purchase Orders',
    'items':'Inventory','receipts':'Kwitansi','notifications':'Notifikasi','trash':'Sampah',
  };
  static const trashTitles = <String,String>{
    'trips':'Trip','participants':'Peserta','manual_invoices':'Invoice Lanjutan',
    'estimates':'Penawaran','purchase_orders':'Purchase Orders','inventory_items':'Inventory','receipts':'Kwitansi',
  };
  bool get _boleh => hanyaOwner || (widget.module == 'notifications' && hanyaMarketing);
  bool _marking = false;
  String get _title => titles[widget.module] ?? 'Akses';
  Future<void> _markRead([int? id]) async {
    if(!_boleh || _marking || widget.module!='notifications' || (id!=null && id<=0)) return;
    if(id==null && !await konfirmasi(context,'Tandai semua sudah dibaca?',
      'Hanya notifikasi yang dapat dilihat akun ini ditandai.',labelYa:'Tandai',merusak:false)) return;
    if(!mounted) return;
    setState(()=>_marking=true);
    try {
      await (widget.post ?? ApiClient.post)(id==null?'/api/notifications/read-all':'/api/notifications/$id/read',{});
      if(mounted) _reload();
    } catch(e) {
      if(mounted) _info(context,'Notifikasi belum ditandai: $e');
    } finally { if(mounted) setState(()=>_marking=false); }
  }
  Future<dynamic> _get(String path) async {
    if (!_boleh) throw const ApiException('Akses tidak tersedia.');
    return (widget.get ?? ApiClient.get)(path);
  }
  Future<dynamic> _load() {
    final path = switch(widget.module) {
      'invoice'=>'/api/invoices','estimates'=>'/api/estimates',
      'purchase_orders'=>'/api/purchase-orders','items'=>'/api/inventory-items',
      'receipts'=>'/api/receipts','notifications'=>'/api/notifications','trash'=>'/api/trash',
      _=>'',
    };
    if(path.isEmpty) return Future.error(const ApiException('Modul tidak dikenal.'));
    final query = Uri(queryParameters: {
      'page':'$_page','per_page':'50',
      if(_q.trim().isNotEmpty && !{'trash','notifications'}.contains(widget.module)) 'q':_q.trim(),
      if(_status.isNotEmpty && widget.module=='invoice') 'status':_status,
      if(_status=='low' && widget.module=='items') 'low':'1',
    }).query;
    return _get('$path?$query');
  }
  late Future<dynamic> _data = _load();
  void _reload({bool initial=false}) => setState(() {
    if(initial) _page=1;
    _data=_load();
  });
  String _name(Map<String,dynamic> d) => _teks(d['name'] ?? d['estimate_no'] ?? d['po_no'] ??
    d['receipt_no'] ?? d['invoice_no'] ?? d['title'] ?? d['client_name']);
  String _subtitle(Map<String,dynamic> d) {
    if(widget.module=='invoice') return '${_teks(d['trip_name'])} • ${_teks(d['status_label'])} • sisa ${rp(_angka(d['balance_due']))}';
    if(widget.module=='items') return 'Stok ${_teks(d['stock'])} ${_teks(d['unit'])}${d['low_stock']==true?' • stok rendah':''}';
    if(widget.module=='notifications') return '${_teks(d['body'])} • ${_teks(d['created_at'])}';
    if(widget.module=='trash') return '${_teks(d['client_name'] ?? d['vendor_name'] ?? d['trip_name'])} • Dihapus ${_teks(d['deleted_at'])}';
    return '${_teks(d['client_name'] ?? d['vendor_name'])} • ${rp(_angka(d['total'] ?? d['amount']))} • ${_teks(d['status_label'])}';
  }

  void _open(Map<String,dynamic> d) {
    if(widget.module=='invoice') {
      final id=_angka(d['participant_id']);
      if(id>0) Navigator.push(context,CupertinoPageRoute(builder:(_)=>_DetailCariPage(hit:(
        kind:d['invoice_issued']==true?'participant-invoice':'participant',id:id,
        grup:'Invoice Peserta',judul:_name(d),ket:''))));
      return;
    }
    final path = switch(widget.module) {
      'estimates'=>'/api/estimates/${_angka(d['id'])}',
      'purchase_orders'=>'/api/purchase-orders/${_angka(d['id'])}',
      'receipts'=>'/api/receipts/${_angka(d['id'])}',
      _=>null,
    };
    final initial = path==null?Future<dynamic>.value(d):_get(path).then((r){
      final data=_peta(_peta(r)['data']);
      if(_angka(data['id'])!=_angka(d['id'])) throw const ApiException('Detail tidak sesuai.');
      return data;
    });
    Navigator.push(context,CupertinoPageRoute(builder:(ctx)=>halamanTurunan(ctx,_title,'Owner • lihat saja',
      FutureBuilder<dynamic>(future:initial,builder:(context,snap){
        if(!_boleh) return const Center(child:Text('Akses tidak tersedia.'));
        if(snap.connectionState!=ConnectionState.done) return const Center(child:CupertinoActivityIndicator());
        if(snap.hasError) return const Center(child:Text('Detail tidak dapat dimuat.'));
        final data=_peta(snap.data);
        final fields = switch(widget.module) {
          'estimates'=>{'estimate_no':'Nomor penawaran','client_name':'Klien','client_whatsapp':'WhatsApp klien',
            'category':'Kategori','estimate_date':'Tanggal','expiry_date':'Berlaku sampai','status_label':'Status','notes':'Catatan','issued_by':'Diterbitkan oleh','signer_name':'Penanda tangan'},
          'purchase_orders'=>{'po_no':'Nomor PO','vendor_name':'Vendor','vendor_whatsapp':'WhatsApp vendor',
            'category':'Kategori','order_date':'Tanggal PO','expected_date':'Tanggal harapan','paid_date':'Tanggal bayar','status_label':'Status','notes':'Catatan','issued_by':'Diterbitkan oleh'},
          'receipts'=>{'receipt_no':'Nomor kwitansi','client_name':'Klien','client_whatsapp':'WhatsApp klien',
            'invoice_no':'Invoice terkait','receipt_date':'Tanggal','method':'Metode','notes':'Catatan','issued_by':'Diterbitkan oleh'},
          'items'=>{'name':'Nama','sku':'SKU','unit':'Satuan','stock':'Stok','min_stock':'Stok minimum','notes':'Catatan'},
          'notifications'=>{'title':'Judul','body':'Isi','created_at':'Tanggal'},
          _=> <String,String>{},
        };
        Widget line(String label,Object? value)=>Padding(padding:const EdgeInsets.only(bottom:12),
          child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(label,style:sub),SelectableText(_teks(value).isEmpty?'—':_teks(value),style:cardTitle),
          ]));
        return ListView(padding:const EdgeInsets.all(18),children:[
          Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            for(final entry in fields.entries) line(entry.value,data[entry.key]),
            for(final entry in {
              'subtotal':'Subtotal','discount_amount':'Diskon','tax_amount':'Pajak',
              'total':'Total','paid':'Dibayar','balance_due':'Sisa',
              'purchase_price':'Harga beli','selling_price':'Harga jual','amount':'Nominal',
            }.entries) if(data[entry.key]!=null) line(entry.value,rp(_angka(data[entry.key]))),
            if(data['items'] is List) ...[
              Text('Rincian item',style:cardTitle), const Divider(),
              for(final item in _daftar(data['items']).map(_peta))
                line(_teks(item['description']),'${item['qty']} × ${rp(_angka(item['rate']))} = ${rp(_angka(item['amount']))}'),
            ],
            if(widget.module=='items') ...[
              line('Status stok',data['low_stock']==true?'Stok rendah':'Stok normal'),
              const Text('Riwayat stok terbaru (maks. 50 dari server)',style:cardTitle),
              for(final m in _daftar(data['movements']).map(_peta))
                line('${m['type']} • ${_teks(m['created_at'])}',
                  '${m['qty']} • stok setelah ${m['stock_after']} • ${_teks(m['note'])}'),
            ],
            if (const {'estimates','purchase_orders','receipts'}.contains(widget.module))
              TombolCetakKeuangan(module: widget.module, id: _angka(data['id'])),
            for(final key in ['estimate_text','po_text','receipt_text'])
              if(_teks(data[key]).isNotEmpty) ...[
                line('Teks dokumen',data[key]),
                TextButton(onPressed:()=>Clipboard.setData(ClipboardData(text:_teks(data[key]))),
                  child:const Text('Salin teks dokumen')),
              ],
          ])),
        ]);
      }))));
  }
  @override
  Widget build(BuildContext context)=>halamanTurunan(context,_title,widget.module=='notifications'?'Notifikasi akun • server':'Owner • lihat saja',
    FutureBuilder<dynamic>(future:_data,builder:(context,snap){
      if(!_boleh) return const Center(child:Text('Akses tidak tersedia.'));
      if(snap.connectionState!=ConnectionState.done) return const Center(child:CupertinoActivityIndicator());
      if(snap.hasError) return Center(child:TextButton(onPressed:()=>_reload(),child:const Text('Data gagal dimuat. Coba lagi')));
      final r=_peta(snap.data), data=_peta(r['data']);
      final rows=widget.module=='notifications'?_daftar(r['data']).map(_peta).toList():
        _daftar(data[widget.module=='invoice'?'invoices':widget.module=='trash'?_trashKind:widget.module]).map(_peta).toList();
      final rootMeta=_peta(r['meta']);
      final meta=widget.module=='invoice'?data:widget.module=='trash'?_peta(_peta(rootMeta['pagination'])[_trashKind]):rootMeta;
      final summary=_peta(data['summary']);
      return ListView(padding:const EdgeInsets.all(18),children:[
        if(!{'trash','notifications'}.contains(widget.module)) ...[
          CupertinoSearchTextField(placeholder:'Cari data…',onChanged:(v)=>_q=v,
            onSubmitted:(v){_q=v;_reload(initial:true);}),
          TextButton(onPressed:()=>_reload(initial:true),child:const Text('Cari dari server')),
        ],
        if(widget.module=='invoice') ...[
          Wrap(spacing:6,children:[
            for(final e in {'':'Semua','lunas':'Lunas','dp':'DP','belum':'Belum','overdue':'Jatuh tempo'}.entries)
              ChoiceChip(label:Text(e.value),selected:_status==e.key,onSelected:(_){_status=e.key;_reload(initial:true);}),
          ]),
          if(summary['total_bill']!=null) Text('Total tagihan: ${rp(_angka(summary['total_bill']))}',style:cardTitle),
          if(summary['outstanding']!=null) Text('Sisa tagihan: ${rp(_angka(summary['outstanding']))}',style:sub),
        ],
        if(widget.module=='items') SwitchListTile(title:const Text('Hanya stok rendah'),value:_status=='low',
          onChanged:(v){_status=v?'low':'';_reload(initial:true);}),
        if(widget.module=='trash') Wrap(spacing:6,children:[
          for(final e in trashTitles.entries) ChoiceChip(label:Text(e.value),selected:_trashKind==e.key,
            onSelected:(_){_trashKind=e.key;_reload(initial:true);}),
        ]),
        if(widget.module=='notifications') ...[
          Text('${_angka(r['unread_count'])} belum dibaca',style:cardTitle),
          TextButton(onPressed:_marking||_angka(r['unread_count'])==0?null:()=>_markRead(),child:const Text('Tandai semua dibaca')),
        ],
        if(rows.isEmpty) const Text('Tidak ada data.'),
        for(final d in rows) Padding(padding:const EdgeInsets.only(bottom:10),child:Glass(
          child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(_name(d),style:cardTitle),Text(_subtitle(d),style:sub),
            if(widget.module=='notifications') ...[
              Text(d['is_unread']==true?'Belum dibaca':'Sudah dibaca',style:sub),
              if (tujuanNotifikasiNative(role: peranPengguna, type: _teks(d['type']),
                  tripId: _angka(d['trip_id']), participantId: _angka(d['participant_id']),
                  tripDeleted: d['trip_deleted']==true, participantDeleted: d['participant_deleted']==true) != null)
                TextButton(onPressed: _marking ? null : () async {
                  if(d['is_unread']==true) await _markRead(_angka(d['id']));
                  if (!mounted || !_boleh) return;
                  await bukaTujuanNotifikasi(context, type:_teks(d['type']), tripId:_angka(d['trip_id']),
                    participantId:_angka(d['participant_id']), title:_teks(d['title']),
                    tripDeleted:d['trip_deleted']==true, participantDeleted:d['participant_deleted']==true);
                }, child: const Text('Buka tujuan')),
              if(d['is_unread']==true && (hanyaOwner || const {'sos','sharelock_started'}.contains(d['type'])))
                TextButton(onPressed:_marking?null:()=>_markRead(_angka(d['id'])),child:const Text('Tandai dibaca')),
            ],
            if(widget.module!='trash') TextButton(onPressed:()=>_open(d),child:const Text('Lihat detail')),
          ]))),
        if(_angka(meta['last_page'])>1) Row(mainAxisAlignment:MainAxisAlignment.spaceBetween,children:[
          TextButton(onPressed:_page>1?(){_page--;_reload();}:null,child:const Text('Sebelumnya')),
          Text('Halaman $_page/${meta['last_page']}'),
          TextButton(onPressed:_page<_angka(meta['last_page'])?(){_page++;_reload();}:null,child:const Text('Berikutnya')),
        ]),
        TextButton(onPressed:()=>_reload(),child:const Text('Muat ulang')),
      ]);
    }));
}

class PantauRiwayatPage extends StatefulWidget {
  const PantauRiwayatPage({super.key});
  @override
  State<PantauRiwayatPage> createState() => _PantauRiwayatPageState();
}
class _PantauRiwayatPageState extends State<PantauRiwayatPage> {
  late Future<dynamic> _data = ApiClient.get('/api/pantau/data');
  @override
  Widget build(BuildContext context) => halamanTurunan(context,'Riwayat Lapangan','SOS dan laporan terbaru dari server',
    FutureBuilder<dynamic>(future:_data,builder:(context,snap){
      if(snap.connectionState!=ConnectionState.done) return const Center(child:CupertinoActivityIndicator());
      if(snap.hasError) return Center(child:TextButton(onPressed:()=>setState(() { _data = ApiClient.get('/api/pantau/data'); }),
        child:const Text('Riwayat gagal dimuat. Coba lagi')));
      final d=_peta(_peta(snap.data)['data']);
      return ListView(padding:const EdgeInsets.all(18),children:[
        Text('10 SOS terbaru',style:cardTitle),
        if(_daftar(d['recent_sos']).isEmpty) const Text('Belum ada SOS.'),
        for(final e in _daftar(d['recent_sos']).map(_peta))
          Padding(padding:const EdgeInsets.only(top:8),child:Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text('${_teks(e['name'])} • ${_teks(e['status'])}',style:cardTitle),
            Text('${_teks(e['message'])} • ${_teks(e['created_at'])}',style:sub),
            if(_teks(e['acknowledged_by_name']).isNotEmpty) Text('Ditangani: ${e['acknowledged_by_name']}',style:sub),
            if(_teks(e['resolved_at']).isNotEmpty) Text('Selesai: ${e['resolved_at']}',style:sub),
          ]))),
        const SizedBox(height:12),Text('10 laporan trip terbaru',style:cardTitle),
        if(_daftar(d['recent_reports']).isEmpty) const Text('Belum ada laporan.'),
        for(final r in _daftar(d['recent_reports']).map(_peta))
          Padding(padding:const EdgeInsets.only(top:8),child:Glass(child:Column(crossAxisAlignment:CrossAxisAlignment.start,children:[
            Text(_teks(r['trip_name']),style:cardTitle),
            Text('${_teks(r['user_name'])} • ${_teks(r['report_date'])} • ${rp(_angka(r['total']))}',style:sub),
            TextButton(onPressed:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>halamanLaporanTl(reportIdAwal:_angka(r['id'])))),
              child:const Text('Buka laporan')),
          ]))),
      ]);
    }));
}

// ---------- Lainnya: semua fitur native di aplikasi ----------
class LainnyaPage extends StatefulWidget {
  const LainnyaPage({super.key, this.onMenuChanged, this.customDock = false});
  final ValueChanged<PersonalMenuSnapshot>? onMenuChanged;
  final bool customDock;
  @override
  State<LainnyaPage> createState() => _LainnyaPageState();
}
class _LainnyaPageState extends State<LainnyaPage> {
  @override
  Widget build(BuildContext context) {
    return refreshable(context, ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Lainnya', hanyaMarketing
          ? 'Digital Marketing & pengaturan akun'
          : hanyaOperasional
              ? 'Laporan, Admin & pengaturan'
              : 'Sharelock & pengaturan akun'),
      const SizedBox(height: 10),
      if (peranValid) _menu(context, CupertinoIcons.chat_bubble_2_fill, 'Obrolan Tim',
          'Grup privat, pesan dan Snap sekali lihat / 24 jam',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => halamanTeamChat()))),
      if (peranValid) _menu(context, CupertinoIcons.person_crop_circle, 'Profil Saya',
          hanyaTourLeader ? 'Foto, nama, WhatsApp dan pengalaman sendiri' : 'Foto profil akun sendiri',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => ProfilSayaPage(
            role: peranPengguna, username: usernamePengguna,
            load: () => ApiClient.get('/api/settings/profile'),
            loadPhoto: () => ApiClient.downloadParitas('/api/settings/profile/photo'),
            save: simpanProfilPribadi,
          )))),
      if (peranValid) _menu(context, CupertinoIcons.slider_horizontal_3, 'Menu Utama',
          'Pilih hingga 4 pintasan; Lainnya selalu tersedia',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => MenuUtamaPage(
            role: peranPengguna!,
            load: () => ApiClient.get('/api/settings/menu'),
            save: (keys) => ApiClient.post('/api/settings/menu', {'menu': keys}),
            reset: () => ApiClient.post('/api/settings/menu/reset', {}),
            onChanged: widget.onMenuChanged ?? (_) {},
          )))),
      if (hanyaOperasional && widget.customDock)
        for (final entry in <(IconData, String, Widget)>[
          (CupertinoIcons.square_grid_2x2_fill, 'Beranda', const DashboardPage()),
          (CupertinoIcons.bus, 'Trip', const TripPage()),
          (CupertinoIcons.person_2_fill, 'Peserta', const ManifestPage()),
          (CupertinoIcons.bell_fill, 'Reminder', const ReminderPage()),
        ])
          _menu(context, entry.$1, entry.$2, 'Buka halaman',
              onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) =>
                  Scaffold(appBar: AppBar(title: Text(entry.$2)), body: GlassBg(child: entry.$3))))),
      if (hanyaTourLeader) _menu(context, CupertinoIcons.bus, 'Trip Saya',
          'Peserta dan biaya trip penugasan', onTap: () => Navigator.push(context,
            CupertinoPageRoute(builder: (_) => const TripSayaPage()))),
      // Sharelock untuk semua role (Owner/TL juga tab utama).
      _menu(context, CupertinoIcons.location_solid, 'Sharelock Lapangan',
          'Peta 2D posisi tim + bagikan lokasi langsung ala WhatsApp',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => halamanSharelock()))),
      _menu(context, CupertinoIcons.doc_text_fill, 'Laporan Pengeluaran Trip',
          hanyaTourLeader
              ? 'Catat pengeluaran saat trip + foto struk, total otomatis'
              : 'Total pengeluaran per tanggal/trip/orang + rincian struk',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => halamanLaporanTl()))),
      // Paritas web: Admin mengelola Paket/Elena, Harga Vendor,
      // Buku Panduan, dan Pantau; Owner mengelola Pantau;
      // Digital Marketing Pantau lihat saja; Tour Leader tidak
      // melihat layar pengelolaan ini.
      if (hanyaOperasional || hanyaOwner) _menu(context, CupertinoIcons.sparkles, 'Paket & Elena',
          hanyaOwner ? 'Lihat paket dan harga terverifikasi' : 'Susun paket dari harga vendor, chat Elena, teks WhatsApp',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => PaketPage(api: apiParitas())))),
      if (hanyaOperasional || hanyaOwner) _menu(context, CupertinoIcons.tag_fill, 'Harga Vendor',
          'Harga asli vendor + sumber & tanggal verifikasi, badge basi',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => HargaVendorPage(api: apiParitas())))),
      if (hanyaOperasional || hanyaOwner) _menu(context, CupertinoIcons.book_fill, 'Buku Panduan',
          hanyaOwner ? 'Lihat, cetak/PDF, unduh DOCX' : 'Panduan trip peserta: edit, cetak/PDF, unduh DOCX',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => BukuPanduanPage(api: apiParitas())))),
      if (hanyaOperasional || hanyaOwner || hanyaMarketing) _menu(context, CupertinoIcons.person_2_fill, 'Pantau Lapangan',
          hanyaMarketing
              ? 'Status tim & SOS, lihat saja'
              : 'Status tim, SOS, penugasan trip, akun & profil lapangan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => PantauPage(api: apiParitas())))),
      if (hanyaOperasional || hanyaOwner || hanyaMarketing) _menu(context, CupertinoIcons.clock_fill, 'Riwayat Lapangan',
          'SOS dan laporan trip terbaru', onTap: () => Navigator.push(context,
            CupertinoPageRoute(builder: (_) => const PantauRiwayatPage()))),
      if(hanyaMarketing) _menu(context, CupertinoIcons.bell_fill, 'Notifikasi Lapangan', 'Notifikasi SOS/lokasi untuk akun sendiri',
        onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const OwnerDocumentsPage(module:'notifications')))),
      if (hanyaOwner) ...[
        for(final e in const {
          'reminder':'Reminder H-5','history':'Riwayat Refund & Reschedule',
          'settings':'Pengaturan Invoice (lihat saja)','signers':'Profil Penanda Tangan (lihat saja)','lead':'Laporan Sumber Lead',
        }.entries)
          _menu(context,CupertinoIcons.doc_text_fill,e.value,'Data server • lihat saja',
            onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>OwnerOperationalReadPage(module:e.key)))),
        _menu(context,CupertinoIcons.bus,'Denah Duduk','Pilih trip untuk melihat denah tersimpan',
          onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const OwnerReadPage()))),
        _menu(context, CupertinoIcons.square_grid_2x2_fill, 'Dashboard', 'Ringkasan operasional dari server',
          onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const OwnerReadPage(module:'dashboard')))),
        _menu(context, CupertinoIcons.list_bullet, 'Strategi Marketing', 'Lihat rekomendasi mingguan',
          onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const OwnerReadPage(module:'strategy')))),
        _menu(context, CupertinoIcons.sparkles, 'Memori Elena', 'Lihat memori yang diizinkan server',
          onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>MemoriElenaPage(api:apiParitas())))),
        for(final e in const {
          'invoice':'Invoice Peserta','estimates':'Penawaran','purchase_orders':'Purchase Orders',
          'items':'Inventory','receipts':'Kwitansi','notifications':'Notifikasi','trash':'Sampah',
        }.entries)
          _menu(context, CupertinoIcons.doc_text_fill, e.value, 'Data server • lihat saja',
            onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>OwnerDocumentsPage(module:e.key)))),
        _menu(context, CupertinoIcons.cloud_upload_fill, 'Backup', 'Lihat dan unduh backup dengan konfirmasi',
          onTap:()=>Navigator.push(context,CupertinoPageRoute(builder:(_)=>const BackupPage()))),
        _menu(context, CupertinoIcons.bus, 'Daftar Trip & Peserta', 'Lihat data trip dan peserta dari server',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const OwnerReadPage()))),
        _menu(context, CupertinoIcons.doc_text_fill, 'Invoice Lanjutan', 'Lihat invoice klien',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const OwnerReadPage(module:'invoices')))),
        _menu(context, CupertinoIcons.speaker_2_fill, 'Digital Marketing', 'Lihat kalender konten',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const OwnerReadPage(module:'contents')))),
        _menu(context, CupertinoIcons.lightbulb, 'Bank Ide', 'Lihat ide dan hook',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const OwnerReadPage(module:'ideas')))),
        _menu(context, CupertinoIcons.chart_bar_fill, 'Laporan Marketing', 'Lihat laporan bulanan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const OwnerReadPage(module:'report')))),
        _menu(context, CupertinoIcons.money_dollar_circle_fill, 'Keuangan', 'Lihat ringkasan uang masuk dan tagihan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const KeuanganPage()))),
        _menu(context, CupertinoIcons.list_bullet_below_rectangle, 'Audit Log', 'Lihat riwayat aktivitas',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const AuditLogPage()))),
      ],
      if (hanyaMarketing || hanyaOperasional || hanyaOwner) _menu(context, CupertinoIcons.search, 'Pencarian Global',
          hanyaMarketing
              ? 'Cari konten atau ide dalam satu kolom'
              : 'Cari trip, peserta, atau invoice dalam satu kolom',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const PencarianGlobalPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.bell_fill, 'Notifikasi',
          notifikasiBelumDibaca > 0
              ? '$notifikasiBelumDibaca belum dibaca • peserta baru, pembayaran, reminder H-5'
              : 'Peserta baru, pembayaran masuk & reminder H-5',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const NotifikasiPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.chart_bar_fill, 'Laporan',
          'Laporan lengkap per trip & sumber lead, bisa dibagikan sebagai teks',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const LaporanPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.money_dollar_circle_fill, 'Keuangan',
          'Grafik uang masuk per bulan, belum lunas per trip & rekap metode bayar',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const KeuanganPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.arrow_down_doc_fill, 'Import Peserta',
          'Tempel CSV peserta, anti duplikat nomor WA, ada template siap salin',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const ImportPesertaPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.arrow_uturn_left_circle_fill, 'Refund & Reschedule',
          'Proses refund dan pindah trip peserta langsung dari aplikasi',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const RefundReschedulePage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.cloud_upload_fill, 'Backup',
          'Lihat daftar backup, buat backup baru, unduh/bagikan file backup',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const BackupPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.trash_fill, 'Sampah',
          'Data terhapus (soft-delete): pulihkan atau hapus permanen',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const SampahPage()))),
      _menu(context, CupertinoIcons.lock_shield_fill, 'Token API',
          'Perangkat yang login: lihat & cabut token yang tidak dikenal',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const TokenApiPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.person_crop_circle_badge_checkmark, 'Penanda Tangan Invoice',
          'Tambah, edit, jadikan default, dan hapus profil penanda tangan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const InvoiceSignersPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.list_bullet_below_rectangle, 'Audit Log',
          'Riwayat aktivitas admin di server: pembayaran, refund, backup, dan lainnya',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const AuditLogPage()))),
      _menu(context, CupertinoIcons.lock_rotation, 'Ganti Password',
          'Ganti password akun yang sedang login',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const GantiPasswordPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.bus, 'Denah Duduk',
          'Pilih trip asli: preset bus/Hiace/custom 1-100, kursi terisi terlihat, bagikan link/WA',
          onTap: () => _pilihTripDenah(context)),
      if (hanyaMarketing) _menu(context, CupertinoIcons.speaker_2_fill, 'Digital Marketing',
          'Pusat konten & KPI 20–25, strategi mingguan, pengingat posting, bank ide/hook, laporan bulanan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const MarketingPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.doc_text_fill, 'Invoice',
          'Satu orang satu invoice: nama, sudah bayar berapa, sisa, lunas/belum lunas/overdue',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const InvoiceDashboardPage()))),
      // Modul InvoiceTemple dibuka langsung dari sini (tab hub), tidak
      // perlu masuk Invoice dulu lalu mencari tombol Advance kecil.
      if (hanyaOperasional) _menu(context, CupertinoIcons.bolt_fill, 'Invoice Lanjutan',
          'Buat invoice bebas satu per satu: sewa bus, gathering, study tour, event, jasa lain',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const InvoiceTempleHubPage()))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.doc_on_doc_fill, 'Estimates',
          'Penawaran harga untuk klien, bisa diubah jadi Invoice Lanjutan',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(
                  builder: (_) => const InvoiceTempleHubPage(tabAwal: 1)))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.cart_fill, 'Purchase Orders',
          'Pesanan pembelian ke vendor, bisa diubah jadi invoice',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(
                  builder: (_) => const InvoiceTempleHubPage(tabAwal: 2)))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.cube_box_fill, 'Inventory',
          'Stok barang: tambah item, stok masuk/keluar, riwayat pergerakan',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(
                  builder: (_) => const InvoiceTempleHubPage(tabAwal: 3)))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.creditcard_fill, 'Receipts',
          'Bukti pembayaran yang diterima dari klien',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(
                  builder: (_) => const InvoiceTempleHubPage(tabAwal: 4)))),
      if (hanyaOperasional) _menu(context, CupertinoIcons.gear_alt_fill, 'Pengaturan Invoice',
          'Kop perusahaan, rekening bank, terms, dan penanda tangan invoice',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const InvoiceSettingsPage()))),
      ValueListenableBuilder<FcmSosStatus>(
        valueListenable: FcmSos.status,
        builder: (context, statusFcm, _) => _menu(
            context,
            CupertinoIcons.bell_fill,
            'Status FCM SOS',
            statusFcm.teks,
            onTap: () => _info(context, statusFcm.teks)),
      ),
      _menu(context, CupertinoIcons.exclamationmark_triangle_fill, 'Log Error Aplikasi',
          'Catatan gangguan di HP ini. Bagikan hanya bila diminta pengelola aplikasi.',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const LogErrorPage()))),
      _menu(context, CupertinoIcons.lock_fill, 'Server (Terkunci)',
          'Terhubung ke ${ApiClient.defaultBaseUrl}. Alamat server dikunci '
          'demi keamanan token dan tidak bisa diganti dari aplikasi.',
          onTap: () => _info(context,
              'Server terkunci ke ${ApiClient.defaultBaseUrl}. '
              'Tidak ada pengaturan ganti URL di aplikasi ini.')),
      _menu(context, CupertinoIcons.square_arrow_right, 'Logout',
          'Keluar dari akun di HP ini; token dicabut di server',
          onTap: () => _logout(context)),
      Padding(padding: const EdgeInsets.all(18),
        child: Center(child: Text('My Team Barokah • Barokah Tour Indonesia\nIngat Liburan, Ingat Barokah Tour Indonesia!',
            textAlign: TextAlign.center, style: sub))),
    ]), () { if (mounted) setState(() {}); });
  }
  Future<void> _pilihTripDenah(BuildContext context) async {
    if (liveTrips.isEmpty) {
      _info(context, 'Belum ada trip. Buat trip dulu dari tab Trip, '
          'lalu buka denahnya agar kursi terisi terlihat.');
      return;
    }
    final trip = await showCupertinoModalPopup<Trip>(
      context: context,
      builder: (ctx) => Container(
        height: MediaQuery.of(ctx).size.height * 0.66,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        child: SafeArea(
          top: false,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(22, 18, 22, 6),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('Pilih Trip untuk Denah',
                    style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
                Text('Denah dibuka dengan data trip & kursi terisi yang asli.',
                    style: TextStyle(color: inkSoft, fontSize: 13.5)),
              ]),
            ),
            Expanded(child: ListView.builder(
              padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
              itemCount: liveTrips.length,
              itemBuilder: (context2, i) {
                final t = liveTrips[i];
                return Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: GestureDetector(
                    onTap: () => Navigator.pop(ctx, t),
                    child: Glass(
                      padding: const EdgeInsets.all(15),
                      child: Row(children: [
                        Expanded(child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(t.nama, style: cardTitle),
                              Text('${t.tanggal} • terisi ${t.terisi}/${t.kuota} kursi',
                                  style: sub),
                            ])),
                        const Icon(CupertinoIcons.chevron_right,
                            color: inkSoft, size: 18),
                      ]),
                    ),
                  ),
                );
              },
            )),
          ]),
        ),
      ),
    );
    if (trip != null && context.mounted) {
      await Navigator.push(context,
          CupertinoPageRoute(builder: (_) => DenahPage(trip: trip)));
      if (mounted) setState(() {});
    }
  }
  Future<void> _logout(BuildContext context) async {
    final yakin = await showCupertinoDialog<bool>(context: context,
        builder: (ctx) => CupertinoAlertDialog(
              title: const Text('Logout?'),
              content: const Text('Token login di HP ini akan dicabut di server '
                  'dan dihapus dari HP. Anda harus login lagi untuk masuk.'),
              actions: [
                CupertinoDialogAction(child: const Text('Batal'),
                    onPressed: () => Navigator.pop(ctx, false)),
                CupertinoDialogAction(isDestructiveAction: true,
                    child: const Text('Logout'),
                    onPressed: () => Navigator.pop(ctx, true)),
              ]));
    if (yakin != true) return;
    final tercabutDiServer = await ApiClient.logout();
    await hapusCache();
    bersihkanStateSesi();
    if (!context.mounted) return;
    Navigator.pushAndRemoveUntil(context,
        CupertinoPageRoute(builder: (_) => const LoginScreen()), (_) => false);
    if (!tercabutDiServer) {
      // Offline: token lokal sudah dihapus, tetapi token di server
      // mungkin masih hidup. Sampaikan jujur, jangan klaim tercabut.
      WidgetsBinding.instance.addPostFrameCallback((_) => infoGlobal(
          'Logout selesai di HP ini, tetapi server tidak terjangkau '
          'sehingga token login di server MUNGKIN MASIH HIDUP sampai '
          'kedaluwarsa. Setelah online dan login lagi, buka Lainnya → '
          'Token API lalu cabut token perangkat yang tidak dikenal.'));
    }
  }
  Widget _menu(BuildContext c, IconData icon, String judul, String ket, {required VoidCallback onTap}) =>
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: GestureDetector(
          onTap: onTap,
          child: Glass(child: Row(children: [
            Container(width: 46, height: 46,
              decoration: BoxDecoration(borderRadius: BorderRadius.circular(15),
                  color: azure.withValues(alpha: 0.16)),
              child: Icon(icon, color: azureDeep, size: 22)),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(judul, style: cardTitle), Text(ket, style: sub)])),
            const Icon(CupertinoIcons.chevron_right, color: inkSoft, size: 18),
          ]))));
}

/// Dashboard keuangan operasional (menu sendiri di Lainnya, bukan
/// Daftar Trip). Angka dihitung server dari GET /api/keuangan;
/// halaman ini hanya menampilkan, tidak menghitung ulang uang.
class KeuanganPage extends StatefulWidget {
  const KeuanganPage({super.key});
  @override
  State<KeuanganPage> createState() => _KeuanganPageState();
}
class _KeuanganPageState extends State<KeuanganPage> {
  Map<String, dynamic> _data = {};
  bool _memuat = true;
  String _galat = '';
  @override
  void initState() {
    super.initState();
    _muat();
  }
  Future<void> _muat() async {
    if (mounted && !_memuat) setState(() => _memuat = true);
    try {
      final hasil = await ApiClient.get('/api/keuangan');
      if (!mounted) return;
      final data = _peta(_peta(hasil)['data']);
      setState(() {
        // Respons kosong/bentuk tak dikenal = belum termuat, bukan
        // keuangan Rp0. Data lama yang bagus tidak ditimpa kosong.
        if (data.isNotEmpty) _data = data;
        _memuat = false;
        _galat = data.isEmpty
            ? 'Respons keuangan server kosong, data belum termuat.'
            : '';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _galat = '$e';
      });
    }
  }
  Widget _stat(String label, String nilai, [String ket = '']) => Glass(
        padding: const EdgeInsets.all(15),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label.toUpperCase(),
              style: const TextStyle(
                  fontSize: 10.5,
                  fontWeight: FontWeight.w700,
                  letterSpacing: 1.1,
                  color: inkSoft)),
          const SizedBox(height: 5),
          Text(nilai,
              style: const TextStyle(
                  fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
          if (ket.isNotEmpty) Text(ket, style: sub),
        ]),
      );
  @override
  Widget build(BuildContext context) {
    final ringkasan = _peta(_data['ringkasan']);
    final peserta = _peta(_data['peserta']);
    final bulanan = _daftar(_data['bulanan']).map(_peta).toList();
    final perTrip = _daftar(_data['per_trip']).map(_peta).toList();
    final metode = _daftar(_data['metode']).map(_peta).toList();
    final maksBulan = bulanan.fold<int>(
        1, (m, b) => _angka(b['uang_masuk']).abs() > m ? _angka(b['uang_masuk']).abs() : m);
    final maksMetode = metode.fold<int>(
        1, (m, b) => _angka(b['total']) > m ? _angka(b['total']) : m);
    String pesertaKet(String kunci) {
      final p = _peta(peserta[kunci]);
      return 'nama • ${_angka(p['orang'])} org';
    }
    // Galat + belum ada data sama sekali: tampilkan error SAJA.
    // Statistik Rp0 + "semua lunas" dari data kosong itu bohong
    // (audit 19 Des M2). Bila data lama ada, statistik tetap tampil
    // dengan banner galat di atasnya (data terakhir, bukan live).
    if (!_memuat && _galat.isNotEmpty && _data.isEmpty) {
      return halamanTurunan(
        context,
        'Keuangan',
        'Uang peserta trip dari data manifest',
        RefreshIndicator(
          color: azure,
          onRefresh: _muat,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
            children: [
              Glass(
                padding: const EdgeInsets.all(18),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Keuangan belum termuat', style: cardTitle),
                      const SizedBox(height: 6),
                      Text('Gagal memuat keuangan: $_galat\n'
                          'Angka tidak ditampilkan supaya tidak terbaca '
                          'Rp0 seolah asli. Periksa koneksi, lalu coba lagi.',
                          style: sub),
                      const SizedBox(height: 14),
                      SizedBox(
                        width: double.infinity,
                        child: CupertinoButton(
                          color: azure,
                          borderRadius: BorderRadius.circular(14),
                          onPressed: _muat,
                          child: const Text('Coba Lagi',
                              style: TextStyle(
                                  color: Colors.white,
                                  fontWeight: FontWeight.w800)),
                        ),
                      ),
                    ]),
              ),
            ],
          ),
        ),
      );
    }
    return halamanTurunan(
      context,
      'Keuangan',
      'Uang peserta trip dari data manifest',
      _memuat && _data.isEmpty
          ? const Center(child: CupertinoActivityIndicator())
          : RefreshIndicator(
              color: azure,
              onRefresh: _muat,
              child: ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
                children: [
                  if (_galat.isNotEmpty) ...[
                    Glass(
                        padding: const EdgeInsets.all(15),
                        child: Text('Gagal memuat ulang keuangan: $_galat\nAngka di bawah adalah data terakhir yang berhasil dimuat, belum tentu terbaru. Tarik ke bawah untuk coba lagi.',
                            style: sub)),
                    const SizedBox(height: 12),
                  ],
                  _stat('Total uang masuk', rp(_angka(ringkasan['uang_masuk']))),
                  const SizedBox(height: 10),
                  _stat('Total belum lunas', rp(_angka(ringkasan['belum_lunas']))),
                  const SizedBox(height: 10),
                  Row(children: [
                    Expanded(child: _stat('Sudah DP', '${_angka(_peta(peserta['sudah_dp'])['nama'])}', pesertaKet('sudah_dp'))),
                    const SizedBox(width: 10),
                    Expanded(child: _stat('Lunas', '${_angka(_peta(peserta['lunas'])['nama'])}', pesertaKet('lunas'))),
                  ]),
                  const SizedBox(height: 10),
                  Row(children: [
                    Expanded(child: _stat('Belum DP', '${_angka(_peta(peserta['belum_dp'])['nama'])}', pesertaKet('belum_dp'))),
                    const SizedBox(width: 10),
                    Expanded(child: _stat('Jumlah trip', '${_angka(ringkasan['jumlah_trip'])}')),
                  ]),
                  const SizedBox(height: 14),
                  Glass(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Uang Masuk per Bulan', style: cardTitle),
                          const Text(
                              '12 bulan terakhir, bersih setelah refund bulan yang sama.',
                              style: sub),
                          const SizedBox(height: 14),
                          SizedBox(
                            height: 150,
                            child: Row(
                              crossAxisAlignment: CrossAxisAlignment.end,
                              children: [
                                for (final b in bulanan)
                                  Expanded(
                                    child: Column(
                                      mainAxisAlignment: MainAxisAlignment.end,
                                      children: [
                                        Container(
                                          margin: const EdgeInsets.symmetric(horizontal: 2),
                                          height: (110 *
                                                  _angka(b['uang_masuk']).abs() /
                                                  maksBulan)
                                              .clamp(3, 110)
                                              .toDouble(),
                                          decoration: BoxDecoration(
                                            borderRadius: const BorderRadius.vertical(
                                                top: Radius.circular(6)),
                                            gradient: LinearGradient(
                                              begin: Alignment.topCenter,
                                              end: Alignment.bottomCenter,
                                              colors: _angka(b['uang_masuk']) < 0
                                                  ? const [gold, Color(0xFFE09A00)]
                                                  : const [azure, azureDeep],
                                            ),
                                          ),
                                        ),
                                        const SizedBox(height: 5),
                                        Text(_teks(b['label_pendek']),
                                            maxLines: 1,
                                            style: const TextStyle(
                                                fontSize: 10, color: inkSoft)),
                                      ],
                                    ),
                                  ),
                              ],
                            ),
                          ),
                          if (bulanan.isNotEmpty)
                            Text(
                                'Bulan ini (${_teks(bulanan.last['label'])}): ${rp(_angka(bulanan.last['uang_masuk']))}',
                                style: sub),
                        ]),
                  ),
                  const SizedBox(height: 14),
                  Glass(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Belum Lunas per Trip', style: cardTitle),
                          const SizedBox(height: 6),
                          if (perTrip.isEmpty)
                            const Text(
                                'Tidak ada sisa belum lunas. Semua peserta trip aktif sudah lunas.',
                                style: sub),
                          for (final t in perTrip)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 7),
                              child: Row(children: [
                                Expanded(
                                  child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(_teks(t['nama']), style: cardTitle),
                                        Text(
                                            '${_teks(t['tanggal_label'])} • Belum DP ${_angka(t['belum_dp'])} • Sudah DP ${_angka(t['sudah_dp'])} • Lunas ${_angka(t['lunas'])}',
                                            style: sub),
                                      ]),
                                ),
                                Text(rp(_angka(t['belum_lunas'])),
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w800, color: ink)),
                              ]),
                            ),
                        ]),
                  ),
                  const SizedBox(height: 14),
                  Glass(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('Rekap per Metode Bayar', style: cardTitle),
                          const Text(
                              'Dari metode tercatat tiap pembayaran peserta; refund tidak masuk rekap ini.',
                              style: sub),
                          const SizedBox(height: 8),
                          if (metode.isEmpty)
                            const Text('Belum ada pembayaran peserta yang tercatat.',
                                style: sub),
                          for (final m in metode)
                            Padding(
                              padding: const EdgeInsets.symmetric(vertical: 6),
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Row(children: [
                                      Expanded(
                                          child: Text(
                                              '${_teks(m['metode'])} • ${_angka(m['transaksi'])} transaksi',
                                              style: cardTitle)),
                                      Text(rp(_angka(m['total'])),
                                          style: const TextStyle(
                                              fontWeight: FontWeight.w800,
                                              color: ink)),
                                    ]),
                                    const SizedBox(height: 5),
                                    ClipRRect(
                                      borderRadius: BorderRadius.circular(99),
                                      child: LinearProgressIndicator(
                                        value: (_angka(m['total']) / maksMetode)
                                            .clamp(0.02, 1)
                                            .toDouble(),
                                        minHeight: 9,
                                        backgroundColor:
                                            azure.withValues(alpha: 0.12),
                                        valueColor:
                                            const AlwaysStoppedAnimation(azure),
                                      ),
                                    ),
                                  ]),
                            ),
                        ]),
                  ),
                ],
              ),
            ),
    );
  }
}

// ---------- Parity fitur native (trip, peserta, import, laporan, dll) ----------
// Semua layar di bawah memakai kartu Glass putih yang sama (tanpa blur) dan
// ListView.builder untuk daftar panjang, aman untuk HP RAM 4GB.

/// Kerangka halaman turunan: latar terang + tombol kembali + judul.
Widget halamanTurunan(BuildContext context, String judul, String keterangan,
        Widget isi) =>
    Scaffold(
      backgroundColor: paper,
      body: GlassBg(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(10, 8, 18, 0),
            // Layar sempit: badge live disembunyikan supaya kolom
            // judul/keterangan tidak terjepit sampai overflow vertikal.
            child: LayoutBuilder(
              builder: (context, c) => Row(children: [
              if (!_DockRoot.of(context)) CupertinoButton(
                padding: const EdgeInsets.all(8),
                onPressed: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back,
                    color: ink, size: 24),
              ),
              Expanded(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(judul,
                          style: const TextStyle(
                              color: ink,
                              fontSize: 22,
                              fontWeight: FontWeight.w800,
                              letterSpacing: -0.4)),
                      if (keterangan.isNotEmpty)
                        Text(keterangan, style: sub),
                    ]),
              ),
              if (c.maxWidth >= 340) liveBadge(),
              ]),
            ),
          ),
          const SizedBox(height: 10),
          Expanded(child: isi),
        ]),
      ),
    );

/// Kolom Discount/Tax dua mode: persen (%) atau nominal (Rp).
/// Mode nominal mengirim persen null ke server supaya nominal dipakai
/// apa adanya (persen 0 akan menimpa nominal). [kunciPersen] dipertahankan
/// dari form lama; mode nominal memakai [kunciNominal].
/// Dua kolom form berdampingan; di lebar sempit (<260) ditumpuk vertikal
/// supaya label + chip mode Discount/Tax tidak kepotong/nempel.
Widget barisDuaKolom(Widget kiri, Widget kanan) =>
    LayoutBuilder(builder: (context, c) {
      if (c.maxWidth < 260) {
        return Column(children: [kiri, kanan]);
      }
      return Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(child: kiri),
          const SizedBox(width: 12),
          Expanded(child: kanan),
        ],
      );
    });

/// Logo Barokah dari asset bundel (bukan jaringan). cacheWidth membatasi
/// decode bitmap agar ringan di RAM 4GB; errorBuilder menampilkan nama
/// brand sebagai teks, bukan kotak kosong, bila asset gagal dimuat.
Widget logoBarokah({double? width, double? height}) => Image.asset(
      'assets/logo-barokah.png',
      width: width,
      height: height,
      cacheWidth: 360,
      errorBuilder: (_, __, ___) => const Text(
        'Barokah Tour Indonesia',
        style: TextStyle(
            color: azureDeep, fontSize: 14, fontWeight: FontWeight.w800),
      ),
    );

Widget kolomDiskonPajak({
  required String label,
  required bool pakaiNominal,
  required TextEditingController persen,
  required TextEditingController nominal,
  required Key kunciPersen,
  required Key kunciNominal,
  required Key kunciModePersen,
  required Key kunciModeNominal,
  required ValueChanged<bool> onMode,
  required VoidCallback onBerubah,
}) =>
    Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
      Row(children: [
        Expanded(
          child: Text(label,
              style: const TextStyle(
                  color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
        ),
        GestureDetector(
          key: kunciModePersen,
          onTap: () => onMode(false),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: !pakaiNominal
                  ? azure.withValues(alpha: 0.20)
                  : azure.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(99),
              border: Border.all(color: lineSoft),
            ),
            child: const Text('%',
                style: TextStyle(
                    color: ink, fontSize: 12, fontWeight: FontWeight.w800)),
          ),
        ),
        const SizedBox(width: 6),
        GestureDetector(
          key: kunciModeNominal,
          onTap: () => onMode(true),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
            decoration: BoxDecoration(
              color: pakaiNominal
                  ? azure.withValues(alpha: 0.20)
                  : azure.withValues(alpha: 0.06),
              borderRadius: BorderRadius.circular(99),
              border: Border.all(color: lineSoft),
            ),
            child: const Text('Rp',
                style: TextStyle(
                    color: ink, fontSize: 12, fontWeight: FontWeight.w800)),
          ),
        ),
      ]),
      const SizedBox(height: 5),
      Padding(
        padding: const EdgeInsets.only(bottom: 13),
        child: CupertinoTextField(
          key: pakaiNominal ? kunciNominal : kunciPersen,
          controller: pakaiNominal ? nominal : persen,
          keyboardType: pakaiNominal
              ? TextInputType.number
              : const TextInputType.numberWithOptions(decimal: true),
          onChanged: (_) => onBerubah(),
          placeholder: pakaiNominal ? 'Contoh: 50000' : 'Contoh: 10',
          style: const TextStyle(color: ink, fontSize: 14),
          placeholderStyle: const TextStyle(color: inkSoft),
          decoration: BoxDecoration(
            color: azure.withValues(alpha: 0.06),
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: lineSoft),
          ),
        ),
      ),
    ]);

Widget kolomForm(String label, TextEditingController c,
        {String placeholder = '',
        TextInputType? keyboard,
        int lines = 1,
        bool obscure = false,
        Key? kunci,
        ValueChanged<String>? onChanged}) =>
    Padding(
      padding: const EdgeInsets.only(bottom: 13),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
        Text(label,
            style: const TextStyle(
                color: ink,
                fontSize: 12.5,
                fontWeight: FontWeight.w700)),
        const SizedBox(height: 5),
        CupertinoTextField(
          key: kunci,
          controller: c,
          maxLines: lines,
          obscureText: obscure,
          keyboardType: keyboard,
          onChanged: onChanged,
          placeholder: placeholder,
          style: const TextStyle(color: ink, fontSize: 14),
          placeholderStyle: const TextStyle(color: inkSoft),
          decoration: BoxDecoration(
            color: azure.withValues(alpha: 0.06),
            borderRadius: BorderRadius.circular(12),
            border: Border.all(color: lineSoft),
          ),
        ),
      ]),
    );

Widget tombolUtama(String label, VoidCallback? onPressed,
        {Color warna = azure, Color teks = Colors.white}) =>
    SizedBox(
      width: double.infinity,
      child: CupertinoButton(
        color: warna,
        disabledColor: lineSoft,
        borderRadius: BorderRadius.circular(16),
        padding: const EdgeInsets.symmetric(vertical: 14),
        onPressed: onPressed,
        child: Text(label,
            style: TextStyle(
                color: teks, fontWeight: FontWeight.w800, fontSize: 14.5)),
      ),
    );

/// Pilihan chip satu baris yang bisa digeser (trip / sumber lead / filter).
/// [bungkus] true = chip membungkus ke baris berikut (kategori layanan di
/// form) supaya semua pilihan terlihat di layar sempit, tidak kepotong
/// di luar layar dan harus digeser dulu.
Widget pilihanChip(List<(String, bool)> opsi, ValueChanged<int> onPilih,
    {bool bungkus = false}) {
  Widget chip(int i) => GestureDetector(
        onTap: () => onPilih(i),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
          decoration: BoxDecoration(
            color: opsi[i].$2
                ? azure.withValues(alpha: 0.20)
                : azure.withValues(alpha: 0.08),
            borderRadius: BorderRadius.circular(99),
            border: Border.all(color: lineSoft),
          ),
          child: Text(opsi[i].$1,
              style: const TextStyle(
                  color: ink, fontSize: 12, fontWeight: FontWeight.w700)),
        ),
      );
  if (bungkus) {
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [for (var i = 0; i < opsi.length; i++) chip(i)],
    );
  }
  return SizedBox(
    height: 48,
    child: ListView.builder(
      scrollDirection: Axis.horizontal,
      itemCount: opsi.length,
      itemBuilder: (context, i) => Padding(
        padding: const EdgeInsets.only(right: 8),
        child: chip(i),
      ),
    ),
  );
}

/// Angka rupiah utuh dari teks form, JUJUR (audit 42):
/// "-5000" tetap -5000 (validasi >0 akan menolak, bukan jadi +5000),
/// "1.500.000" ribuan Indonesia = 1500000, "5000,00" = 5000,
/// sedangkan "1.5"/"1,5" (desimal) dan teks bukan angka = 0 dan
/// [pesanAngkaTidakValid] menandainya agar tidak terkirim diam-diam
/// sebagai 15/0. Kosong = 0 (valid, artinya belum diisi).
int angkaDari(String teks) {
  var t = teks.trim().replaceAll(' ', '').replaceAll('Rp', '');
  if (t.isEmpty) return 0;
  final negatif = t.startsWith('-');
  if (negatif || t.startsWith('+')) t = t.substring(1);
  if (RegExp(r'^\d+$').hasMatch(t)) {
    final v = int.tryParse(t) ?? 0;
    return negatif ? -v : v;
  }
  if (RegExp(r'^\d{1,3}(\.\d{3})+$').hasMatch(t)) {
    final v = int.tryParse(t.replaceAll('.', '')) ?? 0;
    return negatif ? -v : v;
  }
  final desimalNol = RegExp(r'^(\d+)[.,]0{1,2}$').firstMatch(t);
  if (desimalNol != null) {
    final v = int.tryParse(desimalNol.group(1)!) ?? 0;
    return negatif ? -v : v;
  }
  return 0;
}

/// Teks angka utuh valid? Kosong valid. Desimal/negatif/teks invalid
/// menghasilkan pesan agar form menolak sebelum simpan/preview dipercaya.
String? pesanAngkaTidakValid(String label, String teks,
    {bool bolehNegatif = false}) {
  final t = teks.trim();
  if (t.isEmpty) return null;
  final bersih = t.replaceAll(' ', '').replaceAll('Rp', '');
  final pola = RegExp(r'^[+-]?(\d+|\d{1,3}(\.\d{3})+|\d+[.,]0{1,2})$');
  if (!pola.hasMatch(bersih)) {
    return '$label "$t" tidak valid. Isi angka utuh saja, mis. 150000 '
        'atau 150.000 (tanpa desimal seperti 1,5).';
  }
  if (!bolehNegatif && angkaDari(t) < 0) {
    return '$label tidak boleh negatif. Periksa lagi nominalnya.';
  }
  return null;
}

String tanggalIso(DateTime d) =>
    '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

String ukuranFile(int bytes) {
  if (bytes <= 0) return '-';
  if (bytes < 1024) return '$bytes B';
  if (bytes < 1024 * 1024) return '${(bytes / 1024).toStringAsFixed(1)} KB';
  return '${(bytes / (1024 * 1024)).toStringAsFixed(1)} MB';
}

/// Gambar siap tanam di PDF lokal: JPEG diteruskan apa adanya
/// (DCTDecode), PNG diurai ke RGB + FlateDecode (alpha dikomposit ke
/// putih). Tanpa paket berat, cukup untuk logo & tanda tangan.
class GambarPdf {
  final Uint8List data;
  final int lebar, tinggi;
  final String filter; // DCTDecode | FlateDecode
  final String ruangWarna; // DeviceRGB | DeviceGray
  const GambarPdf(this.data, this.lebar, this.tinggi, this.filter,
      [this.ruangWarna = 'DeviceRGB']);
}

int _u32be(Uint8List b, int o) =>
    (b[o] << 24) | (b[o + 1] << 16) | (b[o + 2] << 8) | b[o + 3];

/// Urai PNG 8-bit non-interlace (gray/RGB/palette/gray+alpha/RGBA)
/// menjadi RGB mentah terkompresi. Null bila format tidak didukung
/// (pemanggil memakai fallback teks, bukan gambar rusak).
GambarPdf? gambarPdfDariPng(Uint8List bytes, {int maksLebar = 800}) {
  try {
    if (bytes.length < 8 ||
        bytes[0] != 0x89 ||
        bytes[1] != 0x50 ||
        bytes[2] != 0x4E ||
        bytes[3] != 0x47) {
      return null;
    }
    var lebar = 0, tinggi = 0, bitDepth = 0, colorType = -1, interlace = 1;
    Uint8List? palet, transparansi;
    final idat = BytesBuilder();
    var o = 8;
    while (o + 12 <= bytes.length) {
      final panjang = _u32be(bytes, o);
      final tipe = String.fromCharCodes(bytes.sublist(o + 4, o + 8));
      final data = bytes.sublist(o + 8, o + 8 + panjang);
      switch (tipe) {
        case 'IHDR':
          lebar = _u32be(data, 0);
          tinggi = _u32be(data, 4);
          bitDepth = data[8];
          colorType = data[9];
          interlace = data[12];
        case 'PLTE':
          palet = data;
        case 'tRNS':
          transparansi = data;
        case 'IDAT':
          idat.add(data);
        case 'IEND':
          o = bytes.length;
      }
      o += 12 + panjang;
    }
    if (lebar <= 0 ||
        tinggi <= 0 ||
        lebar * tinggi > 4000000 ||
        bitDepth != 8 ||
        interlace != 0 ||
        ![0, 2, 3, 4, 6].contains(colorType)) {
      return null;
    }
    final kanal = switch (colorType) { 0 => 1, 2 => 3, 3 => 1, 4 => 2, _ => 4 };
    final mentah = ZLibCodec().decode(idat.toBytes());
    final stride = lebar * kanal;
    if (mentah.length < tinggi * (stride + 1)) return null;
    // Unfilter PNG (None/Sub/Up/Average/Paeth) per baris.
    final piksel = Uint8List(tinggi * stride);
    for (var y = 0; y < tinggi; y++) {
      final filter = mentah[y * (stride + 1)];
      final awal = y * (stride + 1) + 1;
      for (var x = 0; x < stride; x++) {
        final kiri = x >= kanal ? piksel[y * stride + x - kanal] : 0;
        final atas = y > 0 ? piksel[(y - 1) * stride + x] : 0;
        final kiriAtas =
            (x >= kanal && y > 0) ? piksel[(y - 1) * stride + x - kanal] : 0;
        final nilai = mentah[awal + x];
        piksel[y * stride + x] = switch (filter) {
          0 => nilai,
          1 => (nilai + kiri) & 0xFF,
          2 => (nilai + atas) & 0xFF,
          3 => (nilai + ((kiri + atas) >> 1)) & 0xFF,
          4 => (nilai + _paeth(kiri, atas, kiriAtas)) & 0xFF,
          _ => nilai,
        };
      }
    }
    // Kecilkan (nearest) bila lebih lebar dari kebutuhan cetak.
    final skala = lebar > maksLebar ? maksLebar / lebar : 1.0;
    final lebarOut = math.max(1, (lebar * skala).round());
    final tinggiOut = math.max(1, (tinggi * skala).round());
    final rgb = Uint8List(lebarOut * tinggiOut * 3);
    for (var y = 0; y < tinggiOut; y++) {
      final sy = math.min(tinggi - 1, math.max(0, (y / skala).floor()));
      for (var x = 0; x < lebarOut; x++) {
        final sx = math.min(lebar - 1, math.max(0, (x / skala).floor()));
        final i = (sy * lebar + sx) * kanal;
        var r = 255, g = 255, b = 255, a = 255;
        switch (colorType) {
          case 0:
            r = g = b = piksel[i];
          case 2:
            r = piksel[i];
            g = piksel[i + 1];
            b = piksel[i + 2];
          case 3:
            final idx = piksel[i];
            if (palet != null && idx * 3 + 2 < palet.length) {
              r = palet[idx * 3];
              g = palet[idx * 3 + 1];
              b = palet[idx * 3 + 2];
            }
            if (transparansi != null && idx < transparansi.length) {
              a = transparansi[idx];
            }
          case 4:
            r = g = b = piksel[i];
            a = piksel[i + 1];
          case 6:
            r = piksel[i];
            g = piksel[i + 1];
            b = piksel[i + 2];
            a = piksel[i + 3];
        }
        final o2 = (y * lebarOut + x) * 3;
        rgb[o2] = (r * a + 255 * (255 - a)) ~/ 255;
        rgb[o2 + 1] = (g * a + 255 * (255 - a)) ~/ 255;
        rgb[o2 + 2] = (b * a + 255 * (255 - a)) ~/ 255;
      }
    }
    return GambarPdf(Uint8List.fromList(ZLibCodec().encode(rgb)), lebarOut,
        tinggiOut, 'FlateDecode');
  } catch (_) {
    return null;
  }
}

int _paeth(int a, int b, int c) {
  final p = a + b - c;
  final pa = (p - a).abs(), pb = (p - b).abs(), pc = (p - c).abs();
  return pa <= pb && pa <= pc ? a : (pb <= pc ? b : c);
}

/// JPEG diteruskan apa adanya; dimensi dari segmen SOF0/SOF2.
GambarPdf? gambarPdfDariJpeg(Uint8List bytes) {
  try {
    if (bytes.length < 4 || bytes[0] != 0xFF || bytes[1] != 0xD8) return null;
    var o = 2;
    while (o + 9 < bytes.length) {
      if (bytes[o] != 0xFF) return null;
      final marker = bytes[o + 1];
      final panjang = (bytes[o + 2] << 8) | bytes[o + 3];
      if (marker == 0xC0 || marker == 0xC2) {
        final tinggi = (bytes[o + 5] << 8) | bytes[o + 6];
        final lebar = (bytes[o + 7] << 8) | bytes[o + 8];
        final komponen = bytes[o + 9];
        if (lebar <= 0 || tinggi <= 0 || ![1, 3].contains(komponen)) {
          return null;
        }
        return GambarPdf(bytes, lebar, tinggi, 'DCTDecode',
            komponen == 1 ? 'DeviceGray' : 'DeviceRGB');
      }
      if (panjang < 2) return null;
      o += 2 + panjang;
    }
    return null;
  } catch (_) {
    return null;
  }
}

GambarPdf? gambarPdfDariBytes(Uint8List bytes, {int maksLebar = 800}) =>
    gambarPdfDariPng(bytes, maksLebar: maksLebar) ??
    gambarPdfDariJpeg(bytes);

/// Logo Barokah dari asset aplikasi untuk kop PDF.
Future<GambarPdf?> _logoPdf() async {
  try {
    final data = await rootBundle.load('assets/logo-barokah.png');
    return gambarPdfDariBytes(data.buffer.asUint8List(), maksLebar: 744);
  } catch (_) {
    return null;
  }
}

/// Gambar tanda tangan dari server (hanya URL allowlist gambar server,
/// dibatasi ukuran). Gagal -> null, PDF memakai garis + nama (fallback).
Future<GambarPdf?> _tandaTanganPdf(String? url) async {
  if (!urlGambarDiizinkan(url)) return null;
  try {
    final r = await http
        .get(Uri.parse(url!.trim()))
        .timeout(const Duration(seconds: 15));
    if (r.statusCode != 200 || r.bodyBytes.length > 3 * 1024 * 1024) {
      return null;
    }
    return gambarPdfDariBytes(r.bodyBytes, maksLebar: 600);
  } catch (_) {
    return null;
  }
}

/// Encode teks ke WinAnsi (Helvetica): huruf beraksen Latin-1 dan
/// tanda baca umum (—, –, •, ', ", …, €, ×) dipertahankan sebagai
/// escape oktal, bukan dibuang jadi spasi. Simbol di luar WinAnsi
/// diganti padanan teks terdekat (✓ -> v, → -> ->, ≤ -> <=).
String encodePdfWinAnsi(String t) {
  const peta = <int, String>{
    0x2013: r'\226', // en dash
    0x2014: r'\227', // em dash
    0x2018: r'\221',
    0x2019: r'\222',
    0x201C: r'\223',
    0x201D: r'\224',
    0x2022: r'\225', // bullet
    0x2026: r'\205', // ellipsis
    0x20AC: r'\200', // euro
    0x2122: r'\231', // trademark
    0x2713: 'v',
    0x2714: 'v',
    0x2192: '->',
    0x2190: '<-',
    0x2264: '<=',
    0x2265: '>=',
    0x00A0: ' ',
  };
  final out = StringBuffer();
  for (final rune in t.runes) {
    if (rune == 0x5C) {
      out.write(r'\\');
    } else if (rune == 0x28) {
      out.write(r'\(');
    } else if (rune == 0x29) {
      out.write(r'\)');
    } else if (rune >= 0x20 && rune <= 0x7E) {
      out.writeCharCode(rune);
    } else if (peta.containsKey(rune)) {
      out.write(peta[rune]);
    } else if (rune >= 0xA1 && rune <= 0xFF) {
      out.write('\\${rune.toRadixString(8).padLeft(3, '0')}');
    } else if (rune == 0x0A || rune == 0x0D || rune == 0x09) {
      out.write(' ');
    } else {
      // Aksara di luar WinAnsi (mis. emoji/aksara lain): tanda tanya
      // jujur, bukan hilang diam-diam menggeser arti kalimat.
      out.write('?');
    }
  }
  return out.toString();
}

/// Perkiraan lebar teks Helvetica 11pt (unit em/1000) untuk wrap PDF:
/// baris panjang/huruf lebar (W, M, kapital) tidak keluar halaman
/// A4 (lebar teks 595-96=499pt). Nilai konservatif per kelompok huruf.
double lebarTeksPdf(String teks) {
  var total = 0.0;
  for (final r in teks.runes) {
    total += switch (r) {
      0x20 => 2.78, // spasi
      0x69 || 0x6C || 0x6A || 0x49 || 0x2E || 0x2C || 0x3A || 0x3B ||
      0x27 || 0x7C || 0x21 =>
        2.78, // i l j I . , : ; ' | !
      0x66 || 0x74 || 0x72 || 0x28 || 0x29 || 0x5B || 0x5D || 0x2D =>
        3.67, // f t r ( ) [ ] -
      0x6D || 0x77 => 8.89, // m w
      0x4D || 0x57 => 9.44, // M W
      >= 0x41 && <= 0x5A => 7.22, // kapital lain
      >= 0x30 && <= 0x39 => 6.11, // angka
      _ => 6.11,
    };
  }
  return total;
}

/// Bungkus satu baris logis menjadi baris fisik yang muat di halaman.
/// Kata tunggal yang lebih lebar dari halaman dipotong paksa per
/// karakter (tidak dibiarkan keluar halaman).
List<String> bungkusBarisPdf(String baris, {double lebarMaks = 492}) {
  if (lebarTeksPdf(baris) <= lebarMaks) return [baris];
  final hasil = <String>[];
  var sisa = baris.trimLeft();
  while (sisa.isNotEmpty && lebarTeksPdf(sisa) > lebarMaks) {
    final runes = sisa.runes.toList();
    var potong = 0;
    var lebar = 0.0;
    for (var i = 0; i < runes.length; i++) {
      final w = lebarTeksPdf(String.fromCharCode(runes[i]));
      if (lebar + w > lebarMaks) break;
      lebar += w;
      potong = i + 1;
    }
    if (potong <= 0) potong = 1;
    // Utamakan potong di spasi terakhir yang masih muat.
    var potongSpasi = -1;
    for (var i = potong - 1; i >= potong ~/ 3; i--) {
      if (runes[i] == 0x20) {
        potongSpasi = i;
        break;
      }
    }
    if (potongSpasi > 0) {
      hasil.add(String.fromCharCodes(runes.take(potongSpasi)));
      sisa = String.fromCharCodes(runes.skip(potongSpasi)).trimLeft();
    } else {
      hasil.add(String.fromCharCodes(runes.take(potong)));
      sisa = String.fromCharCodes(runes.skip(potong)).trimLeft();
    }
  }
  if (sisa.isNotEmpty || hasil.isEmpty) hasil.add(sisa);
  return hasil;
}

/// Ukuran gambar PDF yang mempertahankan rasio aspek di dalam kotak
/// [lebarMaks] x [tinggiMaks] (TTD/logo tidak distorsi).
({double lebar, double tinggi}) ukuranGambarPdfAman(
    GambarPdf g, double lebarMaks, double tinggiMaks) {
  if (g.lebar <= 0 || g.tinggi <= 0) return (lebar: 0, tinggi: 0);
  final skala = math.min(lebarMaks / g.lebar, tinggiMaks / g.tinggi);
  return (lebar: g.lebar * skala, tinggi: g.tinggi * skala);
}

/// PDF dibuat lokal (tanpa paket berat): teks WinAnsi + logo kop +
/// gambar tanda tangan bila tersedia, aman untuk HP RAM 4GB.
Uint8List buatPdfTeks(String judul, List<String> baris,
    {GambarPdf? logo, GambarPdf? tandaTangan}) {
  final semua = <String>[judul, '', ...baris];
  final terbungkus = <String>[
    for (final b in semua) ...bungkusBarisPdf(b),
  ];
  // Logo kop dibatasi 150x64pt (rasio dipertahankan); halaman pertama
  // lebih pendek sebanding tinggi logo sebenarnya.
  final ukuranLogo =
      logo == null ? null : ukuranGambarPdfAman(logo, 150, 64);
  final halaman = <List<String>>[];
  var indeks = 0;
  var pertama = true;
  while (indeks < terbungkus.length || halaman.isEmpty) {
    final kapasitas = pertama && ukuranLogo != null
        ? math.max(10, ((800 - ukuranLogo.tinggi - 54) / 15).floor())
        : 44;
    final akhir = math.min(indeks + kapasitas, terbungkus.length);
    halaman.add(terbungkus.sublist(indeks, akhir));
    indeks = akhir;
    pertama = false;
    if (indeks >= terbungkus.length) break;
  }
  // Objek: 1 katalog, 2 pages, 3 font, lalu gambar, lalu page+content.
  final objek = <Uint8List>[];
  Uint8List teksObjek(String isi) => Uint8List.fromList(isi.codeUnits);
  int? objekLogo, objekTtd;
  var nomorBerikut = 4;
  if (logo != null) objekLogo = nomorBerikut++;
  if (tandaTangan != null) objekTtd = nomorBerikut++;
  final nomorHalaman = <int>[];
  for (var i = 0; i < halaman.length; i++) {
    nomorHalaman.add(nomorBerikut);
    nomorBerikut += 2;
  }
  // Tanda tangan diletakkan DI BAWAH teks halaman terakhir (memperhitungkan
  // logo di halaman pertama bila hanya satu halaman), dengan rasio
  // aspek asli. Bila ruang habis, halaman sendiri — tidak menimpa teks.
  final ukuranTtd = tandaTangan == null
      ? null
      : ukuranGambarPdfAman(tandaTangan, 150, 64);
  final yMulaiTerakhir = halaman.length == 1 && ukuranLogo != null
      ? 842 - 36 - ukuranLogo.tinggi - 18
      : 800.0;
  final yAkhirTeks = yMulaiTerakhir - halaman.last.length * 15;
  final yTtd = ukuranTtd == null ? 0.0 : yAkhirTeks - 14 - ukuranTtd.tinggi;
  final ttdHalamanSendiri = tandaTangan != null && yTtd < 56;
  int? nomorHalamanTtd;
  if (ttdHalamanSendiri) {
    nomorHalamanTtd = nomorBerikut;
    nomorBerikut += 2;
  }
  final kids = [
    for (final n in nomorHalaman) '$n 0 R',
    if (nomorHalamanTtd != null) '$nomorHalamanTtd 0 R',
  ].join(' ');
  final jumlahHalaman = halaman.length + (ttdHalamanSendiri ? 1 : 0);
  objek.add(teksObjek('<< /Type /Catalog /Pages 2 0 R >>'));
  objek.add(
      teksObjek('<< /Type /Pages /Kids [$kids] /Count $jumlahHalaman >>'));
  objek.add(
      teksObjek('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica '
          '/Encoding /WinAnsiEncoding >>'));
  void tambahGambar(GambarPdf g) {
    final kepala = teksObjek('<< /Type /XObject /Subtype /Image '
        '/Width ${g.lebar} /Height ${g.tinggi} '
        '/ColorSpace /${g.ruangWarna} /BitsPerComponent 8 '
        '/Filter /${g.filter} /Length ${g.data.length} >>\nstream\n');
    final ekor = teksObjek('\nendstream');
    objek.add(Uint8List.fromList([...kepala, ...g.data, ...ekor]));
  }

  if (logo != null) tambahGambar(logo);
  if (tandaTangan != null) tambahGambar(tandaTangan);
  String sumberDaya({bool pakaiLogo = false, bool pakaiTtd = false}) =>
      '<< /Font << /F1 3 0 R >> /XObject << '
      '${pakaiLogo && objekLogo != null ? '/Logo $objekLogo 0 R ' : ''}'
      '${pakaiTtd && objekTtd != null ? '/Ttd $objekTtd 0 R ' : ''}'
      '>> >>';
  void tambahHalaman(String isi, String sumber) {
    final isiBytes = Uint8List.fromList(isi.codeUnits);
    objek.add(teksObjek('<< /Type /Page /Parent 2 0 R '
        '/MediaBox [0 0 595 842] /Contents ${objek.length + 2} 0 R '
        '/Resources $sumber >>'));
    objek.add(Uint8List.fromList([
      ...teksObjek('<< /Length ${isiBytes.length} >>\nstream\n'),
      ...isiBytes,
      ...teksObjek('\nendstream'),
    ]));
  }

  for (var i = 0; i < halaman.length; i++) {
    final isi = StringBuffer();
    var yMulai = 800;
    if (i == 0 && logo != null && ukuranLogo != null) {
      isi.write('q ${ukuranLogo.lebar.toStringAsFixed(1)} 0 0 '
          '${ukuranLogo.tinggi.toStringAsFixed(1)} '
          '48 ${(842 - 36 - ukuranLogo.tinggi).toStringAsFixed(1)} '
          'cm /Logo Do Q\n');
      yMulai = (842 - 36 - ukuranLogo.tinggi - 18).floor();
    }
    isi.write('BT /F1 11 Tf 48 $yMulai Td 15 TL');
    for (final b in halaman[i]) {
      isi.write(' (${encodePdfWinAnsi(b)}) Tj T*');
    }
    isi.write(' ET');
    final halamanTerakhir = i == halaman.length - 1;
    if (halamanTerakhir && tandaTangan != null && !ttdHalamanSendiri &&
        ukuranTtd != null) {
      isi.write('\nq ${ukuranTtd.lebar.toStringAsFixed(1)} 0 0 '
          '${ukuranTtd.tinggi.toStringAsFixed(1)} '
          '48 ${yTtd.toStringAsFixed(1)} cm /Ttd Do Q');
    }
    tambahHalaman(
        isi.toString(),
        sumberDaya(
            pakaiLogo: i == 0 && logo != null,
            pakaiTtd: halamanTerakhir && tandaTangan != null));
  }
  if (ttdHalamanSendiri && ukuranTtd != null) {
    tambahHalaman(
        'BT /F1 11 Tf 48 790 Td (Tanda tangan:) Tj ET\n'
        'q ${ukuranTtd.lebar.toStringAsFixed(1)} 0 0 '
        '${ukuranTtd.tinggi.toStringAsFixed(1)} '
        '48 ${(770 - ukuranTtd.tinggi).toStringAsFixed(1)} cm /Ttd Do Q',
        sumberDaya(pakaiTtd: true));
  }
  final out = BytesBuilder();
  out.add('%PDF-1.4\n'.codeUnits);
  final offsets = <int>[];
  for (var i = 0; i < objek.length; i++) {
    offsets.add(out.length);
    out.add('${i + 1} 0 obj\n'.codeUnits);
    out.add(objek[i]);
    out.add('\nendobj\n'.codeUnits);
  }
  final xref = out.length;
  final ekor = StringBuffer('xref\n0 ${objek.length + 1}\n'
      '0000000000 65535 f \n');
  for (final o in offsets) {
    ekor.write('${o.toString().padLeft(10, '0')} 00000 n \n');
  }
  ekor.write('trailer\n<< /Size ${objek.length + 1} /Root 1 0 R >>\n'
      'startxref\n$xref\n%%EOF');
  out.add(ekor.toString().codeUnits);
  return out.toBytes();
}

/// Bagikan PDF lokal; kegagalan share sheet ditampilkan ke admin
/// (tidak diam). [signatureUrl] gambar TTD server bila ada; tanpa
/// gambar, garis + nama penanda tangan di teks menjadi fallback.
Future<void> bagikanPdf(String namaFile, String judul, List<String> baris,
    {String? signatureUrl, bool pakaiLogo = false}) async {
  try {
    final logo = pakaiLogo ? await _logoPdf() : null;
    final ttd = await _tandaTanganPdf(signatureUrl);
    final ttdGagal = signatureUrl != null &&
        signatureUrl.trim().isNotEmpty &&
        ttd == null;
    await SharePlus.instance.share(ShareParams(
      files: [
        XFile.fromData(
            buatPdfTeks(judul, baris, logo: logo, tandaTangan: ttd),
            name: namaFile,
            mimeType: 'application/pdf')
      ],
      text: judul,
    ));
    if (ttdGagal) {
      infoGlobal('PDF dibagikan TANPA gambar tanda tangan: gambar TTD '
          'gagal dimuat/ditanam (URL tidak diizinkan, jaringan, atau '
          'format tidak didukung). Nama penanda tangan tetap tercetak '
          'sebagai fallback — periksa TTD di Pengaturan Invoice.');
    }
  } catch (e) {
    infoGlobal('Gagal membagikan PDF: $e');
  }
}

String selCsv(Object? v) {
  final t = '${v ?? ''}';
  return t.contains(RegExp(r'[",\n;]')) ? '"${t.replaceAll('"', '""')}"' : t;
}

Future<void> bagikanCsv(String namaFile, List<List<Object?>> baris) async {
  try {
    await SharePlus.instance.share(ShareParams(
      files: [
        XFile.fromData(
            Uint8List.fromList(utf8.encode(
                baris.map((r) => r.map(selCsv).join(',')).join('\n'))),
            name: namaFile,
            mimeType: 'text/csv')
      ],
      text: namaFile,
    ));
  } catch (e) {
    infoGlobal('Gagal membagikan CSV: $e');
  }
}

/// Bagikan teks biasa; kegagalan share sheet ditampilkan ke admin.
Future<void> bagikanTeksAman(String teks, String label) async {
  try {
    await SharePlus.instance.share(ShareParams(text: teks));
  } catch (e) {
    infoGlobal('Gagal membagikan $label: $e');
  }
}

/// Dialog konfirmasi wajib sebelum aksi merusak (hapus/refund/dll).
Future<bool> konfirmasi(BuildContext context, String judul, String isi,
    {String labelYa = 'Ya, lanjutkan', bool merusak = true}) async {
  final hasil = await showCupertinoDialog<bool>(
    context: context,
    builder: (ctx) => CupertinoAlertDialog(
      title: Text(judul),
      content: Padding(
          padding: const EdgeInsets.only(top: 8), child: Text(isi)),
      actions: [
        CupertinoDialogAction(
            child: const Text('Batal'),
            onPressed: () => Navigator.pop(ctx, false)),
        CupertinoDialogAction(
          isDestructiveAction: merusak,
          isDefaultAction: !merusak,
          child: Text(labelYa),
          onPressed: () => Navigator.pop(ctx, true),
        ),
      ],
    ),
  );
  return hasil == true;
}

/// Jalankan aksi API lalu muat ulang data live; error ditampilkan jujur.
/// Guard double-tap per label/kunci, reload parsial bila [hanya] diisi, dan
/// reload-gagal setelah simpan-sukses tidak dilaporkan sebagai gagal simpan.
Future<bool> jalankanAksi(BuildContext context, String labelGagal,
    Future<dynamic> Function() aksi,
    {String? kunci, Set<String>? hanya}) async {
  final hasil = await jagaSekali<bool>(kunci ?? labelGagal, () async {
    try {
      await aksi();
    } catch (e) {
      if (context.mounted) _info(context, '$labelGagal: $e');
      return false;
    }
    if (context.mounted) await segarkanSetelahSimpan(context, hanya: hanya);
    return true;
  });
  return hasil ?? false;
}

/// Duplikat trip sebagai template keberangkatan baru (endpoint trip biasa,
/// tanggal baru wajib dipilih admin; peserta tidak ikut tersalin).
Future<void> duplikatTrip(
    BuildContext context, Trip t, VoidCallback? onChanged) async {
  final tanggalC = TextEditingController(
      text: tanggalIso(DateTime.now().add(const Duration(days: 7))));
  final kirim = await showCupertinoDialog<bool>(
    context: context,
    builder: (ctx) => CupertinoAlertDialog(
      title: const Text('Duplikat Trip'),
      content: Padding(
        padding: const EdgeInsets.only(top: 10),
        child: Column(mainAxisSize: MainAxisSize.min, children: [
          Text('"${t.nama}" disalin (harga, kuota, titik kumpul, catatan) '
              'tanpa peserta. Isi tanggal keberangkatan baru:'),
          const SizedBox(height: 10),
          CupertinoTextField(controller: tanggalC,
              placeholder: 'YYYY-MM-DD', textAlign: TextAlign.center),
        ]),
      ),
      actions: [
        CupertinoDialogAction(child: const Text('Batal'),
            onPressed: () => Navigator.pop(ctx, false)),
        CupertinoDialogAction(isDefaultAction: true,
            child: const Text('Duplikat'),
            onPressed: () => Navigator.pop(ctx, true)),
      ],
    ),
  );
  if (kirim != true || !context.mounted) return;
  final tanggal = DateTime.tryParse(tanggalC.text.trim());
  if (tanggal == null) {
    _info(context, 'Format tanggal harus YYYY-MM-DD.');
    return;
  }
  final body = <String, dynamic>{
    'name': t.nama,
    'destination': t.destination.isEmpty ? null : t.destination,
    'departure_date': tanggalIso(tanggal),
    'price_per_person': t.harga,
    'seat_quota': t.kuota,
    'meeting_points': t.meetingPoints.isEmpty ? null : t.meetingPoints,
    'notes': t.notes.isEmpty ? null : t.notes,
  };
  final kunciIdem = kunciIdempotencyStabil('trip-duplikat-${t.id}', body);
  final ok = await jalankanAksi(
    context,
    'Gagal menduplikat trip',
    () => ApiClient.post('/api/trips',
        {...body, 'idempotency_key': kunciIdem},
        idempotencyKey: kunciIdem),
    kunci: 'duplikat-trip-${t.id}',
    hanya: {'peserta'},
  );
  if (ok) {
    lupakanKunciIdempotency('trip-duplikat-${t.id}', body);
    onChanged?.call();
    if (context.mounted) {
      _info(context, 'Trip "${t.nama}" terduplikat untuk ${_tanggalId(tanggalIso(tanggal))}.');
    }
  }
}

Future<void> hapusTrip(
    BuildContext context, Trip t, VoidCallback? onChanged) async {
  final yakin = await konfirmasi(
    context,
    'Hapus trip ini?',
    'Trip "${t.nama}" (${t.tanggal}) beserta ${t.terisi} peserta di dalamnya '
        'akan dipindah ke Sampah (soft-delete) beserta pesertanya dan '
        'bisa dipulihkan dari menu Lainnya → Sampah.',
    labelYa: 'Hapus Trip',
  );
  if (!yakin || !context.mounted) return;
  String pesan = '';
  final ok = await jalankanAksi(context, 'Gagal menghapus trip', () async {
    final r = await hapusDenganIdempotency('/api/trips/${t.id}');
    pesan = r is Map ? _teks(r['message']) : '';
    return r;
  }, kunci: 'hapus-trip-${t.id}', hanya: {'peserta'});
  if (ok) {
    onChanged?.call();
    if (context.mounted) {
      _info(context, pesan.isEmpty ? 'Trip "${t.nama}" terhapus.' : pesan);
    }
  }
}

Future<void> hapusPeserta(
    BuildContext context, Peserta p, VoidCallback? onChanged) async {
  final yakin = await konfirmasi(
    context,
    'Hapus peserta ini?',
    '${p.nama} (${p.jumlah} orang, dibayar ${rp(p.dibayar)}) akan dihapus '
        'dipindah ke Sampah (soft-delete) beserta riwayat '
        'pembayarannya, dan bisa dipulihkan dari menu Lainnya → Sampah.',
    labelYa: 'Hapus Peserta',
  );
  if (!yakin || !context.mounted) return;
  String pesan = '';
  final ok = await jalankanAksi(context, 'Gagal menghapus peserta', () async {
    final r = await hapusDenganIdempotency('/api/participants/${p.id}');
    pesan = r is Map ? _teks(r['message']) : '';
    return r;
  }, kunci: 'hapus-peserta-${p.id}', hanya: {'peserta'});
  if (ok) {
    onChanged?.call();
    if (context.mounted) {
      _info(context, pesan.isEmpty ? 'Peserta ${p.nama} terhapus.' : pesan);
    }
  }
}

Future<void> lunasiPeserta(
    BuildContext context, Peserta p, VoidCallback? onChanged) async {
  var metode = 'Transfer';
  var tanggal = DateTime.now();
  final catatan = TextEditingController();
  final kirim = await showCupertinoModalPopup<bool>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setSheet) => Container(
        padding: EdgeInsets.fromLTRB(
            20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Lunasi Pembayaran?',
                  style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
              Text('Sisa ${rp(p.sisaBayar)} untuk ${p.nama} dicatat sebagai '
                  'pembayaran pelunasan. Statusnya menjadi Lunas.', style: sub),
              const SizedBox(height: 16),
              const Text('Metode pembayaran',
                  style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
              const SizedBox(height: 7),
              pilihanChip(
                [for (final m in metodePembayaran) (m, m == metode)],
                (i) => setSheet(() => metode = metodePembayaran[i]),
              ),
              const SizedBox(height: 13),
              kolomForm('Tanggal pembayaran (YYYY-MM-DD)',
                  TextEditingController(text: tanggalIso(tanggal)),
                  placeholder: tanggalIso(DateTime.now()),
                  onChanged: (v) =>
                      tanggal = DateTime.tryParse(v.trim()) ?? tanggal),
              kolomForm('Catatan (opsional)', catatan,
                  placeholder: 'Contoh: pelunasan via QRIS', lines: 2),
              tombolUtama('Catat Pelunasan', () => Navigator.pop(ctx, true),
                  warna: gold, teks: navy),
              const SizedBox(height: 8),
              tombolUtama('Batal', () => Navigator.pop(ctx, false),
                  warna: azure.withValues(alpha: 0.10), teks: ink),
            ]),
          ),
        ),
      ),
    ),
  );
  if (kirim != true || !context.mounted) return;
  final bodyLunas = <String, dynamic>{
    'method': metode,
    'paid_at': tanggalIso(tanggal),
    if (catatan.text.trim().isNotEmpty) 'note': catatan.text.trim(),
  };
  final kunciIdem = kunciIdempotencyStabil('lunas-${p.id}', bodyLunas);
  String pesan = '';
  final ok = await jalankanAksi(
    context,
    'Gagal melunasi peserta',
    () async {
      final r = await ApiClient.post('/api/participants/${p.id}/pay-off', {
        ...bodyLunas,
        'idempotency_key': kunciIdem,
      }, idempotencyKey: kunciIdem);
      pesan = r is Map ? _teks(r['message']) : '';
      return r;
    },
    kunci: 'lunas-${p.id}',
    hanya: {'peserta', 'notifikasi', 'reminder'},
  );
  if (ok) {
    lupakanKunciIdempotency('lunas-${p.id}', bodyLunas);
    onChanged?.call();
    if (context.mounted) {
      _info(context, pesan.isEmpty ? '${p.nama} sekarang Lunas.' : pesan);
    }
  }
}

Future<void> terbitkanInvoice(
    BuildContext context, Peserta p, VoidCallback? onChanged) async {
  String nomor = '';
  final lingkupIdem = 'terbitkan-invoice-${p.id}';
  final kunciIdem = kunciIdempotencyStabil(
      lingkupIdem, {'participant_id': p.id, 'invoice_number': p.invoiceNumber});
  final ok = await jalankanAksi(
      context, 'Gagal menerbitkan invoice', () async {
    final r = await ApiClient.post(
        '/api/participants/${p.id}/invoice/issue',
        {'idempotency_key': kunciIdem},
        idempotencyKey: kunciIdem);
    lupakanKunciIdempotency(lingkupIdem,
        {'participant_id': p.id, 'invoice_number': p.invoiceNumber});
    final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
    nomor = _teks(data['invoice_number'] ?? data['invoice_no']);
    return r;
  }, kunci: 'terbitkan-invoice-${p.id}', hanya: {'peserta'});
  if (ok) {
    onChanged?.call();
    if (context.mounted) {
      _info(
          context,
          nomor.isEmpty
              ? 'Invoice untuk ${p.nama} diterbitkan.'
              : 'Invoice $nomor untuk ${p.nama} diterbitkan.');
    }
  }
}


const metodePembayaran = ['Transfer', 'Tunai', 'QRIS', 'E-Wallet', 'Lainnya'];

/// Dialog catat pembayaran lengkap: nominal, metode, tanggal, catatan.
/// Idempotency key mengikuti sidik isi penuh pembayaran: retry isi sama
/// memakai kunci sama (server menolak dobel), isi diubah = kunci baru.
Future<bool> catatPembayaranDialog(BuildContext context,
    {required int participantId, required String nama, int sisa = 0}) async {
  final nominal = TextEditingController();
  final catatan = TextEditingController();
  var metode = 'Transfer';
  var tanggal = DateTime.now();
  var sibuk = false;
  // Kunci mengikuti isi penuh: retry isi sama = kunci sama, nominal/
  // metode/tanggal/catatan diubah setelah gagal = kunci baru.
  final kunciForm = KunciIdempotencyForm();
  final hasil = await showCupertinoModalPopup<bool>(
    context: context,
    builder: (ctx) => StatefulBuilder(
      builder: (ctx, setSheet) => Container(
        padding: EdgeInsets.fromLTRB(
            20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
        child: SafeArea(
          top: false,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start, children: [
              const Text('Catat Pembayaran',
                  style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
              Text(sisa > 0 ? '$nama • sisa ${rp(sisa)}' : nama, style: sub),
              const SizedBox(height: 16),
              kolomForm('Nominal (rupiah)', nominal,
                  placeholder: 'Contoh: 150000', keyboard: TextInputType.number),
              const Text('Metode pembayaran',
                  style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
              const SizedBox(height: 7),
              pilihanChip(
                [for (final m in metodePembayaran) (m, m == metode)],
                (i) => setSheet(() => metode = metodePembayaran[i]),
              ),
              const SizedBox(height: 13),
              const Text('Tanggal pembayaran',
                  style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
              const SizedBox(height: 5),
              GestureDetector(
                onTap: () async {
                  var sementara = tanggal;
                  final dipilih = await showCupertinoModalPopup<DateTime>(
                    context: ctx,
                    builder: (c2) => Container(
                      height: 300,
                      decoration: const BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
                      child: SafeArea(
                        top: false,
                        child: Column(children: [
                          Padding(
                            padding: const EdgeInsets.fromLTRB(22, 14, 14, 0),
                            child: Row(children: [
                              const Expanded(child: Text('Tanggal Pembayaran',
                                  style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: ink))),
                              CupertinoButton(
                                onPressed: () => Navigator.pop(c2, sementara),
                                child: const Text('Pilih',
                                    style: TextStyle(color: goldText, fontWeight: FontWeight.w800))),
                            ]),
                          ),
                          Expanded(child: CupertinoDatePicker(
                            mode: CupertinoDatePickerMode.date,
                            initialDateTime: tanggal,
                            maximumDate: DateTime.now(),
                            onDateTimeChanged: (d) => sementara = d,
                          )),
                        ]),
                      ),
                    ),
                  );
                  if (dipilih != null) setSheet(() => tanggal = dipilih);
                },
                child: Container(
                  width: double.infinity,
                  padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 13),
                  decoration: BoxDecoration(
                    color: azure.withValues(alpha: 0.06),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: lineSoft)),
                  child: Row(children: [
                    const Icon(CupertinoIcons.calendar, color: goldText, size: 18),
                    const SizedBox(width: 10),
                    Text(_tanggalId(tanggalIso(tanggal)),
                        style: const TextStyle(color: ink, fontSize: 14, fontWeight: FontWeight.w700)),
                    const Spacer(),
                    const Text('Ketuk untuk ganti',
                        style: TextStyle(color: inkSoft, fontSize: 12)),
                  ]),
                ),
              ),
              const SizedBox(height: 13),
              kolomForm('Catatan (opsional)', catatan,
                  placeholder: 'Contoh: DP via BCA, bukti di WA admin', lines: 2),
              tombolUtama(sibuk ? 'Menyimpan…' : 'Simpan Pembayaran', sibuk
                  ? null
                  : () async {
                      final pesanNominal = pesanAngkaTidakValid(
                          'Nominal pembayaran', nominal.text);
                      if (pesanNominal != null) {
                        _info(ctx, pesanNominal);
                        return;
                      }
                      final amount = angkaDari(nominal.text);
                      if (amount <= 0) {
                        _info(ctx, 'Nominal pembayaran wajib diisi.');
                        return;
                      }
                      setSheet(() => sibuk = true);
                      final bodyBayar = <String, dynamic>{
                        'amount': amount,
                        'method': metode,
                        'paid_at': tanggalIso(tanggal),
                        if (catatan.text.trim().isNotEmpty)
                          'note': catatan.text.trim(),
                      };
                      final kunciIdem =
                          kunciForm.untuk('bayar-$participantId', bodyBayar);
                      final ok = await jalankanAksi(
                        ctx,
                        'Catat pembayaran gagal',
                        () => ApiClient.post(
                          '/api/participants/$participantId/payments',
                          {...bodyBayar, 'idempotency_key': kunciIdem},
                          idempotencyKey: kunciIdem,
                        ),
                        kunci: 'bayar-$participantId',
                        hanya: {'peserta', 'notifikasi', 'reminder'},
                      );
                      if (ctx.mounted) {
                        setSheet(() => sibuk = false);
                        if (ok) Navigator.pop(ctx, true);
                      }
                    }),
              const SizedBox(height: 8),
              tombolUtama('Batal', sibuk ? null : () => Navigator.pop(ctx, false),
                  warna: azure.withValues(alpha: 0.10), teks: ink),
            ]),
          ),
        ),
      ),
    ),
  );
  return hasil == true;
}


/// Baris teks invoice untuk PDF lokal (cetak/bagikan).
List<String> barisInvoicePdf(Peserta p) {
  final st = liveInvoiceSettings;
  String v(String k) => (st[k] ?? '').trim();
  return [
    if (v('company_name').isNotEmpty) v('company_name'),
    if (v('brand_name').isNotEmpty) v('brand_name'),
    if (v('address').isNotEmpty) v('address'),
    if (v('mobile').isNotEmpty) 'Mobile: ${v('mobile')}',
    if (v('email').isNotEmpty) 'Email: ${v('email')}',
    '',
    'Invoice No: ${p.invoiceNumber.isEmpty ? '-' : p.invoiceNumber}',
    // Tanggal invoice ASLI dari server; bila server belum mengirimnya,
    // baris tanggal dihilangkan — bukan diganti tanggal hari ini.
    if (p.invoiceIssuedAt.isNotEmpty)
      'Invoice Date: ${_tanggalId(p.invoiceIssuedAt)}',
    if (p.invoiceDueDate.isNotEmpty)
      'Due Date: ${_tanggalId(p.invoiceDueDate)}',
    'Bill To: ${p.nama} (${p.jumlah} pax)',
    'Trip: ${p.tripNama}${p.tripTanggal.isEmpty ? '' : ' (${p.tripTanggal})'}',
    '',
    'Description: ${p.invoiceCustomDescription.isEmpty ? p.tripNama : p.invoiceCustomDescription}',
    'Qty: ${p.jumlah}',
    'Total: ${rp(p.total)}',
    'Paid: ${rp(p.dibayar)}',
    'Balance Due: ${rp(p.sisaBayar)}',
    '',
    if (v('bank_name').isNotEmpty || v('bank_account_number').isNotEmpty)
      'Payment: ${v('bank_name')} ${v('bank_account_number')}'
          '${v('bank_account_name').isEmpty ? '' : ' a.n ${v('bank_account_name')}'}',
    if (p.invoiceCustomTerms.isNotEmpty) 'Terms: ${p.invoiceCustomTerms}',
    if (p.invoiceCustomTerms.isEmpty && v('terms').isNotEmpty)
      'Terms: ${v('terms')}',
    '',
    '______________________',
    'Penanda tangan: ${p.invoiceSignerName.isEmpty ? v('signer_name') : p.invoiceSignerName}',
    if (p.invoiceIssuedBy.isNotEmpty) 'Dibuat oleh: ${p.invoiceIssuedBy}',
  ];
}
Future<void> bagikanInvoicePdf(Peserta p) => bagikanPdf(
    'invoice-${p.invoiceNumber.isEmpty ? p.id : p.invoiceNumber}.pdf',
    'INVOICE ${p.nama}', barisInvoicePdf(p),
    signatureUrl: p.invoiceSignatureUrl, pakaiLogo: true);

/// Custom invoice PER PESERTA (deskripsi, jatuh tempo, terms khusus).
/// PUT /api/participants/{id}/invoice/custom {description, due_date, terms, note}.
Future<void> customInvoiceDialog(BuildContext context, Peserta p,
    VoidCallback? onChanged) async {
  final deskripsi = TextEditingController(text: p.invoiceCustomDescription);
  final jatuhTempo = TextEditingController(text: p.invoiceDueDate);
  final terms = TextEditingController(text: p.invoiceCustomTerms);
  final catatan = TextEditingController();
  final kirim = await showCupertinoModalPopup<bool>(
    context: context,
    builder: (ctx) => Container(
      padding: EdgeInsets.fromLTRB(
          20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
      child: SafeArea(
        top: false,
        child: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start, children: [
            const Text('Custom Invoice Peserta',
                style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: ink)),
            Text('${p.nama} • ${p.tripNama} • total ${rp(p.total)}', style: sub),
            const SizedBox(height: 16),
            kolomForm('Deskripsi invoice khusus', deskripsi,
                placeholder: 'Kosong = nama trip', lines: 2),
            kolomForm('Jatuh tempo (YYYY-MM-DD)', jatuhTempo,
                placeholder: 'Contoh: 2026-12-15'),
            kolomForm('Terms khusus peserta ini', terms,
                placeholder: 'Kosong = terms umum pengaturan invoice', lines: 3),
            kolomForm('Catatan internal (opsional)', catatan, lines: 2),
            tombolUtama('Simpan Custom Invoice',
                () => Navigator.pop(ctx, true)),
            const SizedBox(height: 8),
            tombolUtama('Batal', () => Navigator.pop(ctx, false),
                warna: azure.withValues(alpha: 0.10), teks: ink),
          ]),
        ),
      ),
    ),
  );
  if (kirim != true || !context.mounted) return;
  if (jatuhTempo.text.trim().isNotEmpty &&
      DateTime.tryParse(jatuhTempo.text.trim()) == null) {
    _info(context, 'Format jatuh tempo harus YYYY-MM-DD.');
    return;
  }
  final bodyCustom = <String, dynamic>{
    'description': deskripsi.text.trim().isEmpty ? null : deskripsi.text.trim(),
    'due_date': jatuhTempo.text.trim().isEmpty ? null : jatuhTempo.text.trim(),
    'terms': terms.text.trim().isEmpty ? null : terms.text.trim(),
    if (catatan.text.trim().isNotEmpty) 'note': catatan.text.trim(),
  };
  final lingkupIdem = 'custom-invoice-${p.id}';
  final kunciIdem = kunciIdempotencyStabil(lingkupIdem, bodyCustom);
  final ok = await jalankanAksi(
    context,
    'Gagal menyimpan custom invoice',
    () async {
      final r = await ApiClient.put(
          '/api/participants/${p.id}/invoice/custom',
          {...bodyCustom, 'idempotency_key': kunciIdem},
          idempotencyKey: kunciIdem);
      lupakanKunciIdempotency(lingkupIdem, bodyCustom);
      return r;
    },
    kunci: 'custom-invoice-${p.id}',
    hanya: {'peserta'},
  );
  if (ok) {
    onChanged?.call();
    if (context.mounted) _info(context, 'Custom invoice ${p.nama} tersimpan.');
  }
}

/// Riwayat pembayaran peserta + hapus pembayaran (konfirmasi dulu).
void riwayatPembayaran(
    BuildContext context, Peserta p, VoidCallback? onChanged) {
  showCupertinoModalPopup<void>(
    context: context,
    builder: (ctx) => Container(
      height: MediaQuery.of(ctx).size.height * 0.72,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        top: false,
        child: Column(children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(22, 18, 14, 6),
            child: Row(children: [
              Expanded(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Riwayat Pembayaran',
                          style: TextStyle(
                              fontSize: 19,
                              fontWeight: FontWeight.w800,
                              color: ink)),
                      Text(
                          '${p.nama} • dibayar ${rp(p.dibayar)} dari ${rp(p.total)}',
                          style: sub),
                    ]),
              ),
              CupertinoButton(
                padding:
                    const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                color: azure.withValues(alpha: 0.10),
                borderRadius: BorderRadius.circular(99),
                onPressed: () => Navigator.pop(ctx),
                child: const Text('Tutup',
                    style: TextStyle(
                        color: ink, fontWeight: FontWeight.w700)),
              ),
            ]),
          ),
          Expanded(
            child: p.pembayaran.isEmpty
                ? Center(
                    child: Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(
                          'Belum ada pembayaran tercatat untuk peserta ini.',
                          style: sub,
                          textAlign: TextAlign.center),
                    ),
                  )
                : ListView.builder(
                    padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
                    itemCount: p.pembayaran.length,
                    itemBuilder: (context2, i) {
                      final b = p.pembayaran[i];
                      return Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Glass(
                          padding: const EdgeInsets.all(15),
                          child: Row(children: [
                            Expanded(
                              child: Column(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  children: [
                                    Text(rp(b.jumlah), style: cardTitle),
                                    Text(
                                        [b.tanggal, b.metode, b.catatan]
                                            .where((e) => e.isNotEmpty)
                                            .join(' • '),
                                        style: sub),
                                  ]),
                            ),
                            CupertinoButton(
                              padding: const EdgeInsets.symmetric(
                                  horizontal: 12, vertical: 8),
                              color: const Color(0xFFD63A55)
                                  .withValues(alpha: 0.85),
                              borderRadius: BorderRadius.circular(12),
                              onPressed: () async {
                                final yakin = await konfirmasi(
                                  ctx,
                                  'Hapus pembayaran ini?',
                                  'Pembayaran ${rp(b.jumlah)} (${b.tanggal}) '
                                      'untuk ${p.nama} akan dihapus. Status '
                                      'DP/lunas peserta dihitung ulang.',
                                  labelYa: 'Hapus Pembayaran',
                                );
                                if (!yakin || !ctx.mounted) return;
                                final ok = await jalankanAksi(
                                    ctx,
                                    'Gagal menghapus pembayaran',
                                    () => hapusDenganIdempotency(
                                        '/api/payments/${b.id}'),
                                    kunci: 'hapus-bayar-${b.id}',
                                    hanya: {'peserta', 'notifikasi', 'reminder'});
                                if (ok) {
                                  onChanged?.call();
                                  if (ctx.mounted) Navigator.pop(ctx);
                                }
                              },
                              child: const Text('Hapus',
                                  style: TextStyle(
                                      color: Colors.white,
                                      fontWeight: FontWeight.w800,
                                      fontSize: 12.5)),
                            ),
                          ]),
                        ),
                      );
                    },
                  ),
          ),
        ]),
      ),
    ),
  );
}

/// Sheet refund: nominal (kosong = seluruh terbayar BERSIH p.dibayar,
/// yaitu batas maksimum yang diterima server) + alasan, konfirmasi.
Future<void> refundPeserta(
    BuildContext context, Peserta p, VoidCallback? onChanged) async {
  final nominal = TextEditingController();
  final alasan = TextEditingController();
  final kirim = await showCupertinoModalPopup<bool>(
    context: context,
    builder: (ctx) => Container(
      padding: EdgeInsets.fromLTRB(
          20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        top: false,
        child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Refund Peserta',
                  style: TextStyle(
                      fontSize: 19,
                      fontWeight: FontWeight.w800,
                      color: ink)),
              Text(
                  '${p.nama} • sudah dibayar ${rp(p.dibayar)} dari ${rp(p.total)}',
                  style: sub),
              const SizedBox(height: 16),
              kolomForm('Nominal refund (rupiah)', nominal,
                  placeholder:
                      'Kosongkan = refund penuh ${rp(p.dibayar)}',
                  keyboard: TextInputType.number),
              kolomForm('Alasan refund', alasan,
                  placeholder: 'Contoh: peserta batal berangkat', lines: 2),
              tombolUtama('Proses Refund', () => Navigator.pop(ctx, true),
                  warna: const Color(0xFFD63A55)),
              const SizedBox(height: 8),
              tombolUtama('Batal', () => Navigator.pop(ctx, false),
                  warna: azure.withValues(alpha: 0.10), teks: ink),
            ]),
      ),
    ),
  );
  if (kirim != true || !context.mounted) return;
  final jumlah = angkaDari(nominal.text);
  if (jumlah > p.dibayar) {
    _info(context,
        'Nominal refund ${rp(jumlah)} melebihi yang sudah dibayar ${rp(p.dibayar)}.');
    return;
  }
  final yakin = await konfirmasi(
    context,
    'Yakin proses refund?',
    jumlah > 0
        ? '${p.nama} akan direfund ${rp(jumlah)} dan statusnya menjadi Refund. '
            'Kursi yang dipilih dilepas.'
        : '${p.nama} akan direfund penuh ${rp(p.dibayar)} dan statusnya '
            'menjadi Refund. Kursi yang dipilih dilepas.',
    labelYa: 'Ya, Refund',
  );
  if (!yakin || !context.mounted) return;
  final bodyRefund = <String, dynamic>{
    'refund_amount': jumlah > 0 ? jumlah : p.dibayar,
    if (alasan.text.trim().isNotEmpty) 'refund_note': alasan.text.trim(),
  };
  final kunciIdem = kunciIdempotencyStabil('refund-${p.id}', bodyRefund);
  final ok = await jalankanAksi(
    context,
    'Gagal memproses refund',
    // Kontrak final: refund_amount wajib (kosong di form = refund penuh),
    // alasan opsional sebagai refund_note.
    () => ApiClient.post('/api/participants/${p.id}/refund',
        {...bodyRefund, 'idempotency_key': kunciIdem},
        idempotencyKey: kunciIdem),
    kunci: 'refund-${p.id}',
    hanya: {'peserta', 'notifikasi', 'reminder'},
  );
  if (ok) {
    lupakanKunciIdempotency('refund-${p.id}', bodyRefund);
    onChanged?.call();
    if (context.mounted) _info(context, 'Refund ${p.nama} tercatat.');
  }
}

/// Sheet reschedule: pilih trip tujuan, konfirmasi, pindahkan peserta.
Future<void> reschedulePeserta(
    BuildContext context, Peserta p, VoidCallback? onChanged) async {
  final tujuan = liveTrips.where((t) => t.id != p.tripId).toList();
  if (tujuan.isEmpty) {
    _info(context, 'Tidak ada trip lain untuk tujuan reschedule.');
    return;
  }
  final dipilih = await showCupertinoModalPopup<Trip>(
    context: context,
    builder: (ctx) => Container(
      height: MediaQuery.of(ctx).size.height * 0.66,
      decoration: const BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
      ),
      child: SafeArea(
        top: false,
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(22, 18, 22, 6),
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  const Text('Reschedule Peserta',
                      style: TextStyle(
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                          color: ink)),
                  Text(
                      '${p.nama} (${p.jumlah} orang) sekarang di ${p.tripNama}. '
                      'Pilih trip tujuan:',
                      style: sub),
                ]),
          ),
          Expanded(
            child: ListView.builder(
              padding: const EdgeInsets.fromLTRB(18, 8, 18, 24),
              itemCount: tujuan.length,
              itemBuilder: (context2, i) {
                final t = tujuan[i];
                return Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: GestureDetector(
                    onTap: () => Navigator.pop(ctx, t),
                    child: Glass(
                      padding: const EdgeInsets.all(15),
                      child: Row(children: [
                        Expanded(
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(t.nama, style: cardTitle),
                                Text(
                                    '${t.tanggal} • ${rp(t.harga)}/orang • sisa ${t.sisa} kursi',
                                    style: sub),
                              ]),
                        ),
                        const Icon(CupertinoIcons.chevron_right,
                            color: inkSoft, size: 18),
                      ]),
                    ),
                  ),
                );
              },
            ),
          ),
        ]),
      ),
    ),
  );
  if (dipilih == null || !context.mounted) return;
  final yakin = await konfirmasi(
    context,
    'Pindahkan peserta?',
    '${p.nama} dipindah dari ${p.tripNama} ke ${dipilih.nama} '
        '(${dipilih.tanggal}). Pembayaran yang sudah masuk ikut terbawa; '
        'kursi lama dilepas.',
    labelYa: 'Ya, Pindahkan',
    merusak: false,
  );
  if (!yakin || !context.mounted) return;
  final bodyReschedule = <String, dynamic>{'to_trip_id': dipilih.id};
  final kunciIdem =
      kunciIdempotencyStabil('reschedule-${p.id}', bodyReschedule);
  final ok = await jalankanAksi(
    context,
    'Gagal reschedule peserta',
    () => ApiClient.post('/api/participants/${p.id}/reschedule',
        {...bodyReschedule, 'idempotency_key': kunciIdem},
        idempotencyKey: kunciIdem),
    kunci: 'reschedule-${p.id}',
    hanya: {'peserta', 'notifikasi', 'reminder'},
  );
  if (ok) {
    lupakanKunciIdempotency('reschedule-${p.id}', bodyReschedule);
    onChanged?.call();
    if (context.mounted) {
      _info(context, '${p.nama} pindah ke ${dipilih.nama}.');
    }
  }
}

/// Buat/edit trip native: POST /api/trips atau PUT /api/trips/{id}.
class TripFormPage extends StatefulWidget {
  final Trip? trip;
  const TripFormPage({super.key, this.trip});
  @override
  State<TripFormPage> createState() => _TripFormPageState();
}

class _TripFormPageState extends State<TripFormPage> {
  late final nama = TextEditingController(text: widget.trip?.nama ?? '');
  late final harga = TextEditingController(
      text: widget.trip == null ? '' : '${widget.trip!.harga}');
  late final kuota = TextEditingController(
      text: widget.trip == null ? '50' : '${widget.trip!.kuota}');
  late final titik =
      TextEditingController(text: widget.trip?.meetingPoints ?? '');
  late final catatan = TextEditingController(text: widget.trip?.notes ?? '');
  late final tujuan =
      TextEditingController(text: widget.trip?.destination ?? '');
  late DateTime tanggal =
      widget.trip?.berangkat ?? DateTime.now().add(const Duration(days: 7));
  bool sibuk = false;
  Uint8List? fotoBytes;
  String fotoNama = 'foto-trip.jpg';
  bool hapusFoto = false;

  @override
  void dispose() {
    for (final c in [nama, harga, kuota, titik, catatan, tujuan]) {
      c.dispose();
    }
    super.dispose();
  }

  void _pakaiTemplate(Trip t) {
    setState(() {
      nama.text = t.nama;
      tujuan.text = t.destination;
      harga.text = '${t.harga}';
      kuota.text = '${t.kuota}';
      titik.text = t.meetingPoints;
      catatan.text = t.notes;
      // Tanggal sengaja tidak disalin: keberangkatan baru dipilih admin.
    });
    _info(context, 'Template dari "${t.nama}" terisi. Periksa nama & tanggal '
        'keberangkatan baru sebelum menyimpan.');
  }

  Future<void> _pilihFoto() async {
    final berkas = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 1600,
      imageQuality: 85,
    );
    if (berkas == null) return;
    final bytes = await berkas.readAsBytes();
    if (bytes.length > 5 * 1024 * 1024) {
      if (mounted) _info(context, 'Foto trip maksimal 5 MB.');
      return;
    }
    if (mounted) {
      setState(() {
        fotoBytes = bytes;
        fotoNama = berkas.name;
        hapusFoto = false;
      });
    }
  }

  Future<void> _pilihTanggal() async {
    var sementara = tanggal;
    final hasil = await showCupertinoModalPopup<DateTime>(
      context: context,
      builder: (ctx) => Container(
        height: 320,
        decoration: const BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
        ),
        child: SafeArea(
          top: false,
          child: Column(children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(22, 16, 14, 0),
              child: Row(children: [
                const Expanded(
                  child: Text('Tanggal Keberangkatan',
                      style: TextStyle(
                          fontSize: 17,
                          fontWeight: FontWeight.w800,
                          color: ink)),
                ),
                CupertinoButton(
                  onPressed: () => Navigator.pop(ctx, sementara),
                  child: const Text('Pilih',
                      style: TextStyle(
                          color: goldText, fontWeight: FontWeight.w800)),
                ),
              ]),
            ),
            Expanded(
              child: CupertinoTheme(
                data: const CupertinoThemeData(
                    brightness: Brightness.light, primaryColor: azureDeep),
                child: CupertinoDatePicker(
                  mode: CupertinoDatePickerMode.date,
                  initialDateTime: tanggal,
                  minimumYear: 2024,
                  maximumYear: 2035,
                  onDateTimeChanged: (d) => sementara = d,
                ),
              ),
            ),
          ]),
        ),
      ),
    );
    if (hasil != null && mounted) setState(() => tanggal = hasil);
  }

  Future<void> _simpan() async {
    if (nama.text.trim().isEmpty) {
      _info(context, 'Nama trip wajib diisi.');
      return;
    }
    if (harga.text.trim().isEmpty) {
      _info(context, 'Harga per orang wajib diisi.');
      return;
    }
    if (sibuk) return;
    setState(() => sibuk = true);
    final body = <String, dynamic>{
      'name': nama.text.trim(),
      'destination': tujuan.text.trim().isEmpty ? null : tujuan.text.trim(),
      'departure_date': tanggalIso(tanggal),
      'price_per_person': angkaDari(harga.text),
      'seat_quota': angkaDari(kuota.text),
      'meeting_points':
          titik.text.trim().isEmpty ? null : titik.text.trim(),
      'notes': catatan.text.trim().isEmpty ? null : catatan.text.trim(),
    };
    final edit = widget.trip != null && widget.trip!.id > 0;
    int tripId = edit ? widget.trip!.id : 0;
    // Kunci stabil isi penuh: retry buat trip yang sama setelah respons
    // hilang tidak membuat trip dobel di server yang mendukungnya.
    final lingkupIdem = edit ? 'trip-edit-${widget.trip!.id}' : 'trip-buat';
    final kunciIdem = kunciIdempotencyStabil(lingkupIdem, body);
    try {
      final r = edit
          ? await ApiClient.put('/api/trips/${widget.trip!.id}',
              {...body, 'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem)
          : await ApiClient.post('/api/trips',
              {...body, 'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem);
      lupakanKunciIdempotency(lingkupIdem, body);
      if (!edit) {
        tripId = _angka(_peta(r is Map ? (r['data'] ?? r) : null)['id']);
      }
    } catch (e) {
      if (mounted) {
        setState(() => sibuk = false);
        _info(context, edit ? 'Gagal menyimpan trip: $e' : 'Gagal membuat trip: $e');
      }
      return;
    }
    // Trip sudah tersimpan; kegagalan foto/reload tidak boleh membuat
    // admin membuat trip lagi (dobel).
    String? pesanFoto;
    try {
      if (tripId > 0 && fotoBytes != null) {
        // POST multipart /api/trips/{id}/photo (field photo); hapus: DELETE endpoint sama.
        final lingkupFoto = 'trip-foto-$tripId';
        final sidikFoto = {
          'filename': fotoNama,
          'photo': sidikBytes(fotoBytes!),
        };
        final kunciFoto =
            kunciIdempotencyStabil(lingkupFoto, sidikFoto);
        await ApiClient.uploadMultipart('/api/trips/$tripId/photo',
            fields: {'idempotency_key': kunciFoto},
            fileField: 'photo',
            fileBytes: fotoBytes!,
            filename: fotoNama,
            idempotencyKey: kunciFoto);
        lupakanKunciIdempotency(lingkupFoto, sidikFoto);
      } else if (tripId > 0 && hapusFoto) {
        await hapusDenganIdempotency('/api/trips/$tripId/photo');
      } else if (fotoBytes != null && tripId <= 0) {
        pesanFoto = 'Trip tersimpan, tapi ID trip baru tidak terbaca dari '
            'server sehingga foto belum terupload. Edit trip ini untuk '
            'upload foto — jangan buat trip lagi.';
      }
    } catch (e) {
      pesanFoto = 'Trip tersimpan di server, tapi foto gagal diproses ($e). '
          'Edit trip ini untuk mencoba foto lagi — jangan buat trip lagi.';
    }
    if (!mounted) return;
    await segarkanSetelahSimpan(context, hanya: {'peserta'});
    if (!mounted) return;
    setState(() => sibuk = false);
    if (pesanFoto != null) _info(context, pesanFoto);
    Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final edit = widget.trip != null;
    return halamanTurunan(
      context,
      edit ? 'Edit Trip' : 'Buat Trip Baru',
      edit
          ? 'Perubahan tersimpan langsung ke server'
          : 'Trip baru langsung muncul di daftar trip & manifest',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          if (!edit && liveTrips.isNotEmpty) ...[
            const Padding(
              padding: EdgeInsets.only(left: 4, bottom: 8),
              child: Text('Template trip (salin dari trip tersimpan)',
                  style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
            ),
            pilihanChip(
              [for (final t in liveTrips) ('${t.nama} • ${t.tanggal}', false)],
              (i) => _pakaiTemplate(liveTrips[i]),
            ),
            const SizedBox(height: 14),
          ],
          Glass(
            child: Column(children: [
              kolomForm('Nama trip', nama,
                  placeholder: 'Contoh: Open Trip Dufan Ancol'),
              kolomForm('Tujuan', tujuan,
                  placeholder: 'Contoh: Dufan Ancol, Jakarta'),
              Padding(
                padding: const EdgeInsets.only(bottom: 13),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Tanggal keberangkatan',
                          style: TextStyle(
                              color: ink,
                              fontSize: 12.5,
                              fontWeight: FontWeight.w700)),
                      const SizedBox(height: 5),
                      GestureDetector(
                        onTap: _pilihTanggal,
                        child: Container(
                          width: double.infinity,
                          padding: const EdgeInsets.symmetric(
                              horizontal: 13, vertical: 13),
                          decoration: BoxDecoration(
                            color: azure.withValues(alpha: 0.06),
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(
                                color: lineSoft),
                          ),
                          child: Row(children: [
                            const Icon(CupertinoIcons.calendar,
                                color: goldText, size: 18),
                            const SizedBox(width: 10),
                            Text(_tanggalId(tanggalIso(tanggal)),
                                style: const TextStyle(
                                    color: ink,
                                    fontSize: 14,
                                    fontWeight: FontWeight.w700)),
                            const Spacer(),
                            const Text('Ketuk untuk ganti',
                                style: TextStyle(
                                    color: inkSoft, fontSize: 12)),
                          ]),
                        ),
                      ),
                    ]),
              ),
              kolomForm('Harga per orang (rupiah)', harga,
                  placeholder: 'Contoh: 345000',
                  keyboard: TextInputType.number),
              kolomForm('Kuota kursi', kuota,
                  placeholder: 'Contoh: 50',
                  keyboard: TextInputType.number),
              kolomForm('Titik kumpul', titik,
                  placeholder:
                      'Contoh: Bundaran Sukaraja, Alun-alun Cisaat',
                  lines: 2),
              kolomForm('Catatan trip (opsional)', catatan,
                  placeholder: 'Catatan internal admin', lines: 2),
              const Align(
                alignment: Alignment.centerLeft,
                child: Text('Foto trip',
                    style: TextStyle(color: ink, fontSize: 12.5, fontWeight: FontWeight.w700)),
              ),
              const SizedBox(height: 7),
              if (fotoBytes != null)
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: Image.memory(fotoBytes!,
                      height: 150, width: double.infinity, fit: BoxFit.cover,
                      cacheWidth: 720),
                )
              else if (!hapusFoto &&
                  widget.trip?.photoUrl != null &&
                  widget.trip!.photoUrl!.isNotEmpty)
                ClipRRect(
                  borderRadius: BorderRadius.circular(14),
                  child: gambarServer(widget.trip!.photoUrl,
                      height: 150,
                      width: double.infinity,
                      fit: BoxFit.cover,
                      cacheWidth: 720,
                      cadangan: const _ArtBanner()),
                )
              else
                const _ArtBanner(),
              const SizedBox(height: 10),
              Row(children: [
                Expanded(child: CupertinoButton(
                  color: azure.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(13),
                  padding: const EdgeInsets.symmetric(vertical: 10),
                  onPressed: sibuk ? null : _pilihFoto,
                  child: Text(
                      fotoBytes != null
                          ? 'Ganti Foto Terpilih'
                          : (widget.trip?.photoUrl != null &&
                                  widget.trip!.photoUrl!.isNotEmpty
                              ? 'Ganti Foto Trip'
                              : 'Upload Foto Trip'),
                      style: const TextStyle(color: ink, fontWeight: FontWeight.w800, fontSize: 12.5)),
                )),
                if (fotoBytes != null ||
                    (widget.trip?.photoUrl != null &&
                        widget.trip!.photoUrl!.isNotEmpty && !hapusFoto)) ...[
                  const SizedBox(width: 8),
                  Expanded(child: CupertinoButton(
                    color: const Color(0xFFD63A55).withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(13),
                    padding: const EdgeInsets.symmetric(vertical: 10),
                    onPressed: sibuk
                        ? null
                        : () => setState(() {
                              fotoBytes = null;
                              hapusFoto = true;
                            }),
                    child: const Text('Hapus Foto',
                        style: TextStyle(color: Color(0xFFD63A55), fontWeight: FontWeight.w800, fontSize: 12.5)),
                  )),
                ],
              ]),
              if (hapusFoto)
                const Padding(
                  padding: EdgeInsets.only(top: 8),
                  child: Text('Foto akan dihapus dari server saat disimpan.',
                      style: TextStyle(color: Color(0xFFD63A55), fontSize: 12.5)),
                ),
            ]),
          ),
          const SizedBox(height: 16),
          tombolUtama(
              sibuk
                  ? 'Menyimpan ke server…'
                  : (edit ? 'Simpan Perubahan Trip' : 'Buat Trip'),
              sibuk ? null : _simpan),
          if (edit) ...[
            const SizedBox(height: 10),
            tombolUtama('Hapus Trip Ini', () async {
              await hapusTrip(context, widget.trip!, null);
              if (context.mounted &&
                  !liveTrips.any((t) => t.id == widget.trip!.id)) {
                Navigator.pop(context);
              }
            }, warna: const Color(0xFFD63A55)),
          ],
        ],
      ),
    );
  }
}

const sumberLead = ['Instagram', 'TikTok', 'Facebook', 'WhatsApp', 'Lainnya'];

/// Buat/edit peserta native:
/// POST /api/trips/{id}/participants atau PUT /api/participants/{id}.
class PesertaFormPage extends StatefulWidget {
  final Peserta? peserta;
  final int? tripIdAwal;
  const PesertaFormPage({super.key, this.peserta, this.tripIdAwal});
  @override
  State<PesertaFormPage> createState() => _PesertaFormPageState();
}

class _PesertaFormPageState extends State<PesertaFormPage> {
  late final nama = TextEditingController(text: widget.peserta?.nama ?? '');
  late final wa = TextEditingController(text: widget.peserta?.wa ?? '');
  late final jumlah = TextEditingController(
      text: widget.peserta == null ? '1' : '${widget.peserta!.jumlah}');
  late final titik = TextEditingController(text: widget.peserta?.titik ?? '');
  late int tripId = widget.peserta?.tripId ??
      widget.tripIdAwal ??
      (liveTrips.isEmpty ? 0 : liveTrips.first.id);
  late String sumber = sumberLead.contains(widget.peserta?.sumber)
      ? widget.peserta!.sumber
      : 'Lainnya';
  bool sibuk = false;

  @override
  void dispose() {
    for (final c in [nama, wa, jumlah, titik]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _simpan() async {
    if (sibuk) return;
    if (nama.text.trim().isEmpty) {
      _info(context, 'Nama peserta wajib diisi.');
      return;
    }
    if (wa.text.replaceAll(RegExp(r'\D'), '').length < 9) {
      _info(context, 'Nomor WhatsApp peserta belum valid.');
      return;
    }
    final edit = widget.peserta != null && widget.peserta!.id > 0;
    if (!edit && tripId <= 0) {
      _info(context, 'Buat trip dulu sebelum menambah peserta.');
      return;
    }
    setState(() => sibuk = true);
    final body = <String, dynamic>{
      'name': nama.text.trim(),
      'whatsapp': normalisasiWa(wa.text.trim()),
      'pax': angkaDari(jumlah.text) < 1 ? 1 : angkaDari(jumlah.text),
      'meeting_point': titik.text.trim().isEmpty ? null : titik.text.trim(),
      'lead_source': sumber,
    };
    final lingkupIdem =
        edit ? 'peserta-edit-${widget.peserta!.id}' : 'peserta-buat-$tripId';
    final kunciIdem = kunciIdempotencyStabil(lingkupIdem, body);
    final ok = await jalankanAksi(
      context,
      edit ? 'Gagal menyimpan peserta' : 'Gagal menambah peserta',
      () => edit
          ? ApiClient.put('/api/participants/${widget.peserta!.id}',
              {...body, 'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem)
          : ApiClient.post('/api/trips/$tripId/participants',
              {...body, 'idempotency_key': kunciIdem},
              idempotencyKey: kunciIdem),
      kunci: 'peserta-simpan-${widget.peserta?.id ?? 0}',
      hanya: {'peserta', 'notifikasi'},
    );
    if (ok) lupakanKunciIdempotency(lingkupIdem, body);
    if (!mounted) return;
    setState(() => sibuk = false);
    if (ok) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) {
    final edit = widget.peserta != null;
    return halamanTurunan(
      context,
      edit ? 'Edit Peserta' : 'Tambah Peserta',
      edit
          ? 'Pindah trip pakai menu Reschedule di kartu peserta'
          : 'Peserta baru langsung masuk manifest trip terpilih',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          if (!edit) ...[
            const Padding(
              padding: EdgeInsets.only(left: 4, bottom: 8),
              child: Text('Trip tujuan',
                  style: TextStyle(
                      color: ink,
                      fontSize: 12.5,
                      fontWeight: FontWeight.w700)),
            ),
            if (liveTrips.isEmpty)
              Glass(
                  child: Text(
                      'Belum ada trip. Buat trip dulu dari tab Trip.',
                      style: sub))
            else
              pilihanChip(
                [
                  for (final t in liveTrips)
                    ('${t.nama} • ${t.tanggal}', t.id == tripId)
                ],
                (i) => setState(() => tripId = liveTrips[i].id),
              ),
            const SizedBox(height: 14),
          ],
          Glass(
            child: Column(children: [
              kolomForm('Nama peserta', nama,
                  placeholder: 'Nama lengkap pemesan'),
              kolomForm('Nomor WhatsApp', wa,
                  placeholder: 'Contoh: 0859-3000-5544',
                  keyboard: TextInputType.phone),
              kolomForm('Jumlah orang', jumlah,
                  placeholder: '1', keyboard: TextInputType.number),
              kolomForm('Titik kumpul', titik,
                  placeholder: 'Contoh: Alun-alun Cisaat'),
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Sumber lead',
                          style: TextStyle(
                              color: ink,
                              fontSize: 12.5,
                              fontWeight: FontWeight.w700)),
                      const SizedBox(height: 7),
                      pilihanChip(
                        [for (final s in sumberLead) (s, s == sumber)],
                        (i) => setState(() => sumber = sumberLead[i]),
                      ),
                    ]),
              ),
            ]),
          ),
          const SizedBox(height: 16),
          tombolUtama(
              sibuk
                  ? 'Menyimpan ke server…'
                  : (edit ? 'Simpan Perubahan Peserta' : 'Tambah Peserta'),
              sibuk ? null : _simpan),
          if (edit) ...[
            const SizedBox(height: 10),
            tombolUtama('Hapus Peserta Ini', () async {
              await hapusPeserta(context, widget.peserta!, null);
              if (context.mounted &&
                  !livePeserta.any((p) => p.id == widget.peserta!.id)) {
                Navigator.pop(context);
              }
            }, warna: const Color(0xFFD63A55)),
          ],
        ],
      ),
    );
  }
}

const templateImportCsv =
    'nama,whatsapp,jumlah,titik_kumpul,sumber_lead\n'
    'Contoh Peserta,085900000001,2,Alun-alun Cisaat,Instagram\n'
    'Contoh Kedua,085900000002,1,Bundaran Sukaraja,TikTok';

/// Hasil urai CSV peserta: baris valid siap kirim, nomor baris CSV
/// aslinya (sejajar [rows], untuk memetakan error server), dan laporan
/// baris invalid yang dilewati.
typedef HasilParseCsvPeserta = ({
  List<Map<String, dynamic>> rows,
  List<int> nomorBaris,
  List<String> galatBaris,
});

/// Urai CSV tempelan (pemisah koma/titik koma, field berpetik didukung)
/// menjadi rows JSON untuk POST /api/import. Header wajib nama+whatsapp;
/// tanpa header, urutan kolom dianggap sama seperti template.
///
/// Baris invalid TIDAK ikut dikirim: validasi rows.* di backend
/// (nama wajib maks 150, whatsapp wajib maks 20, pax 1-100) menolak
/// SELURUH request 422 bila satu baris saja melanggar, jadi baris
/// seperti itu disaring di sini dan dilaporkan per baris, sedangkan
/// baris valid tetap diimpor. Duplikat/kuota tetap dinilai server
/// per baris seperti sebelumnya.
HasilParseCsvPeserta parseCsvPesertaDetail(String teks) {
  final baris = <(List<String>, int)>[];
  var field = StringBuffer();
  var row = <String>[];
  var dalamPetik = false;
  var barisFisik = 1;
  var mulaiBaris = 1;
  // Template resmi backend diawali BOM UTF-8 (EF BB BF) agar Excel
  // membacanya benar; tanpa dibuang, header pertama terbaca
  // "\uFEFFnama" dan tidak dikenali sebagai header.
  final bersih = teks
      .replaceFirst(RegExp('^\uFEFF+'), '')
      .replaceAll('\r\n', '\n')
      .replaceAll('\r', '\n');
  final pemisah =
      bersih.split('\n').first.split(';').length >
              bersih.split('\n').first.split(',').length
          ? ';'
          : ',';
  for (var i = 0; i < bersih.length; i++) {
    final ch = bersih[i];
    if (dalamPetik) {
      if (ch == '"') {
        if (i + 1 < bersih.length && bersih[i + 1] == '"') {
          field.write('"');
          i++;
        } else {
          dalamPetik = false;
        }
      } else {
        if (ch == '\n') barisFisik++;
        field.write(ch);
      }
    } else if (ch == '"') {
      dalamPetik = true;
    } else if (ch == pemisah) {
      row.add(field.toString().trim());
      field = StringBuffer();
    } else if (ch == '\n') {
      row.add(field.toString().trim());
      field = StringBuffer();
      if (row.any((c) => c.isNotEmpty)) baris.add((row, mulaiBaris));
      row = <String>[];
      barisFisik++;
      mulaiBaris = barisFisik;
    } else {
      field.write(ch);
    }
  }
  row.add(field.toString().trim());
  if (row.any((c) => c.isNotEmpty)) baris.add((row, mulaiBaris));
  if (baris.isEmpty) {
    return (rows: [], nomorBaris: [], galatBaris: []);
  }

  String norm(String s) =>
      s.replaceAll('\uFEFF', '').trim().toLowerCase().replaceAll(' ', '_');
  final header = baris.first.$1.map(norm).toList();
  final adaHeader =
      header.contains('nama') || header.contains('name');
  int idx(List<String> namaKolom, int bawaan) {
    // Tanpa header, baris pertama adalah data: jangan cari nama
    // kolom di dalamnya (sumber lead "wa" bisa terbaca kolom WA).
    if (!adaHeader) return bawaan;
    for (final n in namaKolom) {
      final i = header.indexOf(n);
      if (i >= 0) return i;
    }
    return adaHeader ? -1 : bawaan;
  }

  final iNama = idx(['nama', 'name'], 0);
  final iWa = idx(['whatsapp', 'wa', 'no_whatsapp', 'nomor_wa'], 1);
  final iJml = idx(['jumlah', 'pax', 'jumlah_orang'], 2);
  final iTitik = idx(['titik_kumpul', 'meeting_point'], 3);
  final iSumber = idx(['sumber_lead', 'sumber', 'lead_source'], 4);
  String sel(List<String> r, int i) =>
      (i >= 0 && i < r.length) ? r[i].trim() : '';

  // Sumber lead tidak peka huruf besar/kecil & spasi: "instagram",
  // "INSTAGRAM", " tik tok " semua dikenali.
  String sumberKanonik(String mentah) {
    final kunci = mentah.trim().toLowerCase().replaceAll(RegExp(r'[\s_-]'), '');
    return switch (kunci) {
      'instagram' || 'ig' => 'Instagram',
      'tiktok' || 'tt' => 'TikTok',
      'facebook' || 'fb' => 'Facebook',
      'whatsapp' || 'wa' => 'WhatsApp',
      _ => 'Lainnya',
    };
  }
  bool barisContoh(List<String> r) {
    final nama = sel(r, iNama).trim().toLowerCase();
    final wa = sel(r, iWa).replaceAll(RegExp(r'\D'), '');
    // Hanya pasangan nama+nomor contoh persis yang dilewati,
    // peserta asli bernama sama tidak ikut terbuang.
    return (nama == 'contoh nama' &&
            (wa == '081234567890' || wa == '6281234567890')) ||
        (nama == 'contoh peserta' &&
            (wa == '085900000001' || wa == '6285900000001')) ||
        (nama == 'contoh kedua' &&
            (wa == '085900000002' || wa == '6285900000002'));
  }

  final rows = <Map<String, dynamic>>[];
  final nomorBaris = <int>[];
  final galatBaris = <String>[];
  for (final (r, noBaris) in baris.skip(adaHeader ? 1 : 0)) {
    // Baris contoh template TIDAK ikut terimport.
    if (barisContoh(r)) continue;
    final nama = sel(r, iNama);
    final waMentah = sel(r, iWa);
    final wa = normalisasiWa(waMentah);
    final jmlMentah = sel(r, iJml);
    final titik = sel(r, iTitik);
    final sumber = sel(r, iSumber);
    // Baris sisa pemisah tanpa isi kolom mana pun bukan data peserta.
    if ([nama, waMentah, jmlMentah, titik, sumber]
        .every((c) => c.isEmpty)) {
      continue;
    }
    // Cermin aturan backend (ImportController rows.* +
    // ParticipantImport/ManifestRules) supaya baris yang pasti
    // ditolak tidak menggagalkan baris valid lain dalam satu request.
    final alasan = <String>[];
    if (nama.isEmpty) {
      alasan.add('nama kosong');
    } else if (nama.runes.length > 150) {
      alasan.add('nama melebihi 150 karakter');
    }
    if (!RegExp(r'^\+?[0-9\s\-()]+$').hasMatch(waMentah) ||
        !RegExp(r'^62\d{8,14}$').hasMatch(wa)) {
      alasan.add('nomor WhatsApp tidak valid');
    }
    var pax = 1;
    if (jmlMentah.isNotEmpty) {
      if (!RegExp(r'^\d+$').hasMatch(jmlMentah)) {
        alasan.add('jumlah orang harus bilangan bulat '
            '(desimal/notasi ilmiah tidak diterima)');
      } else {
        pax = int.tryParse(jmlMentah) ?? 0;
        if (pax < 1 || pax > 100) {
          alasan.add('jumlah orang harus 1-100');
        }
      }
    }
    if (titik.runes.length > 255) {
      alasan.add('titik kumpul melebihi 255 karakter');
    }
    if (alasan.isNotEmpty) {
      galatBaris.add('Baris $noBaris '
          '${nama.isEmpty ? '(tanpa nama)' : nama}: ${alasan.join(', ')}');
      continue;
    }
    rows.add({
      'name': nama,
      'whatsapp': wa,
      'pax': pax,
      if (titik.isNotEmpty) 'meeting_point': titik,
      'lead_source': sumberKanonik(sumber),
    });
    nomorBaris.add(noBaris);
  }
  return (rows: rows, nomorBaris: nomorBaris, galatBaris: galatBaris);
}

/// Baris valid saja dari [parseCsvPesertaDetail] (preview/import lama).
List<Map<String, dynamic>> parseCsvPeserta(String teks) =>
    parseCsvPesertaDetail(teks).rows;

/// Import peserta native: tempel CSV -> rows JSON ke POST /api/import.
class ImportPesertaPage extends StatefulWidget {
  const ImportPesertaPage({super.key});
  @override
  State<ImportPesertaPage> createState() => _ImportPesertaPageState();
}

class _ImportPesertaPageState extends State<ImportPesertaPage> {
  final csv = TextEditingController();
  int tripId = liveTrips.isEmpty ? 0 : liveTrips.first.id;
  bool sibuk = false;
  bool _memuatPreview = false;
  ParticipantImportPreview? _excelPreview;
  String? _excelName;
  int? _excelTripId;
  String? _excelSessionToken;
  bool _memilihFile = false;
  HasilParseCsvPeserta get _detailPreview => _excelPreview ?? parseCsvPesertaDetail(csv.text);
  String? hasil;
  List<String> galat = [];
  String? _kunciImport;
  String _sidikRows = '';
  // Penjaga sinkron sejak ketukan pertama: sibuk baru menyala setelah
  // dialog konfirmasi, jadi tanpa ini ketuk ganda membuka dua dialog
  // konfirmasi (dan dua proses import) sekaligus.
  bool _importBerjalan = false;

  @override
  void dispose() {
    csv.dispose();
    super.dispose();
  }

  Future<void> _pilihFile() async {
    if (sibuk || _memuatPreview || _importBerjalan || _memilihFile) return;
    _memilihFile = true;
    try {
      final hasilPilih = await FilePicker.platform.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['xlsx', 'csv', 'txt'],
        withData: true,
      );
      final berkas = hasilPilih?.files.firstOrNull;
      if (berkas == null || !mounted) return;
      final bytes = berkas.bytes;
      if (bytes == null) {
        if (mounted) {
          _info(context, 'File tidak terbaca. Pilih ulang file atau tempel CSV manual.');
        }
        return;
      }
      final isExcel = berkas.name.toLowerCase().endsWith('.xlsx');
      final maxBytes = (isExcel ? 5 : 2) * 1024 * 1024;
      if (bytes.length > maxBytes) {
        _info(context, isExcel ? 'File Excel maksimal 5 MB.' : 'File CSV maksimal 2 MB.');
        return;
      }
      if (!isExcel) {
        setState(() {
          _excelPreview = null;
          _excelName = null;
          _excelTripId = null;
          _excelSessionToken = null;
          csv.text = utf8.decode(bytes, allowMalformed: true);
          hasil = null;
          galat = [];
        });
        return;
      }
      if (tripId <= 0) {
        _info(context, 'Pilih trip tujuan sebelum membuka file Excel.');
        return;
      }
      final previewTrip = tripId;
      final tokenAwal = await TokenStore.read();
      if (!mounted || tokenAwal.isEmpty || tripId != previewTrip) return;
      setState(() {
        _memuatPreview = true;
        _excelPreview = null;
        _excelName = null;
        _excelTripId = null;
        _excelSessionToken = null;
        // File baru tidak boleh secara tidak sengaja mengimpor CSV sebelumnya.
        csv.clear();
        hasil = null;
        galat = [];
      });
      try {
        final response = await ApiClient.uploadMultipart('/api/import/preview',
          fields: {'trip_id': '$previewTrip'}, fileField: 'file',
          fileBytes: bytes, filename: berkas.name, rejectRedirects: true);
        if (!mounted || tripId != previewTrip || await TokenStore.read() != tokenAwal) return;
        final parsed = parseParticipantImportPreview(response, expectedTripId: previewTrip);
        if (parsed == null) throw const ApiException('Pratinjau server tidak valid. Tidak ada data yang disimpan.');
        setState(() {
          _excelPreview = parsed;
          _excelName = berkas.name;
          _excelTripId = previewTrip;
          _excelSessionToken = tokenAwal;
        });
      } catch (e) {
        if (mounted) _info(context, 'Pratinjau Excel gagal. Tidak ada peserta yang ditambahkan. $e');
      } finally {
        if (mounted) setState(() => _memuatPreview = false);
      }
    } catch (_) {
      if (mounted) {
        _info(context, 'File tidak dapat dibuka. Pilih ulang atau gunakan CSV manual.');
      }
    } finally {
      _memilihFile = false;
    }
  }

  Future<void> _templateExcel() async {
    if (_memuatPreview || _importBerjalan || sibuk || tripId <= 0) return;
    final awal = await TokenStore.read();
    if (!mounted || awal.isEmpty) return;
    try {
      final bytes = await ApiClient.downloadBytes('/api/trips/$tripId/import/template?format=xlsx');
      if (!mounted || await TokenStore.read() != awal) return;
      if (bytes.length < 4 || bytes[0] != 0x50 || bytes[1] != 0x4b ||
          bytes[2] != 3 || bytes[3] != 4) {
        throw const ApiException('Template Excel dari server belum tersedia.');
      }
      await bagikanBerkasParitas(bytes, 'template-peserta.xlsx',
          'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    } catch (e) {
      if (mounted) _info(context, 'Template Excel belum bisa diunduh. $e');
    }
  }

  Future<void> _import() async {
    if (sibuk || _memuatPreview || _importBerjalan) return;
    _importBerjalan = true;
    if (mounted) setState(() {});
    try {
      await _importSekali();
    } finally {
      _importBerjalan = false;
      if (mounted) setState(() {});
    }
  }

  Future<void> _importSekali() async {
    if (tripId <= 0) {
      _info(context, 'Buat trip dulu sebelum import peserta.');
      return;
    }
    // Baris invalid disaring + dilaporkan per baris di sini; yang
    // dikirim hanya baris valid, jadi satu baris rusak tidak lagi
    // menggagalkan seluruh import lewat validasi rows.* backend.
    if (_excelPreview != null && (_excelTripId != tripId || await TokenStore.read() != _excelSessionToken)) {
      if (mounted) _info(context, 'Trip atau akun berubah. Pilih ulang file Excel untuk validasi.');
      return;
    }
    if (!mounted) return;
    final detail = _detailPreview;
    final rows = detail.rows;
    final galatLokal = detail.galatBaris;
    if (rows.isEmpty) {
      if (galatLokal.isEmpty) {
        _info(context,
            'Belum ada baris peserta terbaca. Tempel CSV sesuai template.');
      } else {
        setState(() {
          hasil = 'Import selesai: 0 peserta masuk, '
              '${galatLokal.length} baris dilewati.';
          galat = galatLokal;
        });
        _info(context,
            'Tidak ada baris valid untuk diimport. ${galatLokal.length} '
            'baris dilewati, rinciannya di bawah tombol Import.');
      }
      return;
    }
    final trip = liveTrips.where((t) => t.id == tripId).firstOrNull;
    if (trip == null) {
      _info(context, 'Trip tidak ditemukan. Muat ulang daftar trip.');
      return;
    }
    final yakin = await konfirmasi(
      context,
      'Import ${rows.length} peserta?',
      'Baris valid masuk ke trip "${trip.nama}". Nama dan nomor WA yang sama persis '
          'akan dilewati; keluarga dengan nomor WA sama tetapi nama berbeda tetap boleh.',
      labelYa: 'Ya, Import',
      merusak: false,
    );
    if (!yakin || !mounted) return;
    setState(() {
      sibuk = true;
      hasil = null;
      galat = [];
    });
    // Idempotency key sama hanya untuk ISI PENUH rows yang sama
    // (semua kolom semua baris), bukan hanya nomor WA + jumlah baris:
    // nama/pax/titik/sumber berubah = import berbeda = kunci baru.
    final sidik = jsonEncode({'trip_id': tripId, 'rows': rows});
    if (_kunciImport == null || _sidikRows != sidik) {
      _kunciImport = buatIdempotencyKey('import-$tripId');
      _sidikRows = sidik;
    }
    var masuk = 0;
    var lewatServer = 0;
    final errorsServer = <String>[];
    List<String> semuaGalat() {
      int nomorDari(String g) =>
          int.tryParse(
              RegExp(r'^Baris (\d+)').firstMatch(g)?.group(1) ?? '') ??
          0;
      return [...galatLokal, ...errorsServer]
        ..sort((a, b) => nomorDari(a).compareTo(nomorDari(b)));
    }

    try {
      // Backend menerima maks 1000 rows per request; kirim per
      // potongan 1000 dengan kunci turunan per potongan. Potongan
      // yang sudah masuk ter-replay (bukan dobel) bila import yang
      // sama diulang setelah gagal di tengah.
      for (var awal = 0; awal < rows.length; awal += 1000) {
        final potongan =
            rows.sublist(awal, math.min(awal + 1000, rows.length));
        final kunciPotongan = rows.length <= 1000
            ? _kunciImport
            : '$_kunciImport-${awal ~/ 1000}';
        final r = await ApiClient.post('/api/import',
            {'trip_id': tripId, 'rows': potongan, 'idempotency_key': kunciPotongan},
            idempotencyKey: kunciPotongan);
        final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
        masuk += _angka(data['imported']);
        lewatServer += _angka(data['skipped']);
        for (final e in _daftar(data['errors'])) {
          if (e is! Map) continue;
          // line dari server = urutan dalam potongan terkirim;
          // petakan balik ke nomor baris CSV aslinya.
          final idx = awal + _angka(e['line']) - 1;
          final noAsli = (idx >= 0 && idx < detail.nomorBaris.length)
              ? detail.nomorBaris[idx]
              : _angka(e['line']);
          errorsServer.add('Baris $noAsli ${_teks(e['name'])}: '
              '${_daftar(e['errors']).join(', ')}');
        }
      }
      // Semua potongan sukses di server: kunci idempotency WAJIB
      // direset sekarang juga. Tanpa reset, import ulang CSV yang
      // sama memakai kunci lama sehingga server me-replay hasil lama
      // dan peserta lama dilaporkan "masuk" lagi padahal tidak
      // diproses. Dengan kunci baru, import ulang benar-benar
      // diproses (duplikat WA dilewati + dilaporkan server).
      // Kegagalan di tengah (catch) sengaja TIDAK mereset kunci,
      // agar melanjutkan import tidak menggandakan potongan yang
      // sudah masuk.
      _kunciImport = null;
      _sidikRows = '';
      Object? galatMuatUlang;
      try {
        await muatDataLive(hanya: {'peserta'});
      } catch (e) {
        galatMuatUlang = e;
      }
      if (!mounted) return;
      final lewat = lewatServer + galatLokal.length;
      final teksHasil =
          'Import selesai: $masuk peserta masuk, $lewat baris dilewati.';
      setState(() {
        hasil = teksHasil;
        galat = semuaGalat();
      });
      // Satu dialog hasil saja: kegagalan muat ulang layar digabung
      // ke dialog ini, bukan dialog terpisah sebelum hasil tampil.
      _info(
          context,
          galatMuatUlang == null
              ? teksHasil
              : '$teksHasil\n\nTapi layar gagal dimuat ulang '
                  '($galatMuatUlang). JANGAN ulangi import agar tidak '
                  'dobel — tarik layar untuk refresh.');
    } catch (e) {
      if (masuk > 0) {
        try {
          await muatDataLive(hanya: {'peserta'});
        } catch (_) {}
      }
      if (mounted) {
        setState(() {
          hasil = masuk > 0
              ? 'Import belum selesai: $masuk peserta sudah masuk, '
                  'sisanya belum terimport. Ketuk Import Sekarang untuk '
                  'melanjutkan tanpa menggandakan data.'
              : (galatLokal.isEmpty
                  ? null
                  : 'Baris tidak valid dilewati:');
          galat = semuaGalat();
        });
        _info(context, 'Import gagal: $e');
      }
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final detailPreview = _detailPreview;
    final rowsPreview = detailPreview.rows;
    final galatPreview = detailPreview.galatBaris;
    final terbaca = rowsPreview.length;
    String kunciPeserta(String nama, String wa) =>
        '${nama.trim().replaceAll(RegExp(r'\s+'), ' ').toLowerCase()}|${normalisasiWa(wa)}';
    final pesertaDiFile = <String>{};
    final pesertaSudahAda = {
      for (final p in livePeserta.where((e) => e.tripId == tripId && !e.refund))
        kunciPeserta(p.nama, p.wa),
    };
    String statusBaris(Map<String, dynamic> r) {
      final wa = normalisasiWa(_teks(r['whatsapp']));
      if (_teks(r['name']).trim().isEmpty) return '⚠ nama kosong';
      if (wa.length < 9) return '⚠ nomor WA tidak valid';
      final key = kunciPeserta(_teks(r['name']), wa);
      if (!pesertaDiFile.add(key)) return '⚠ peserta sama di file';
      if (pesertaSudahAda.contains(key)) return '⚠ peserta sudah ada';
      return 'siap';
    }
    final statusPreview = [for (final r in rowsPreview) statusBaris(r)];
    return halamanTurunan(
      context,
      'Import Peserta',
      'Pilih Excel atau CSV, tinjau hasil sebelum menyimpan',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          const Padding(
            padding: EdgeInsets.only(left: 4, bottom: 8),
            child: Text('Trip tujuan import',
                style: TextStyle(
                    color: ink,
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700)),
          ),
          if (liveTrips.isEmpty)
            Glass(
                child: Text('Belum ada trip. Buat trip dulu dari tab Trip.',
                    style: sub))
          else
            pilihanChip(
              [
                for (final t in liveTrips)
                  ('${t.nama} • ${t.tanggal}', t.id == tripId)
              ],
              (i) {
                if (sibuk || _memuatPreview || _importBerjalan) return;
                final selected = liveTrips[i].id;
                if (selected == tripId) return;
                setState(() {
                  tripId = selected;
                  // Preview Excel memuat validasi server untuk trip tertentu.
                  _excelPreview = null;
                  _excelName = null;
                  _excelTripId = null;
                  _excelSessionToken = null;
                  hasil = null;
                  galat = [];
                });
              },
            ),
          const SizedBox(height: 14),
          Glass(
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Template CSV', style: cardTitle),
                  const SizedBox(height: 6),
                  Text(templateImportCsv,
                      style: const TextStyle(
                          color: inkSoft,
                          fontSize: 11.5,
                          height: 1.5,
                          fontFamily: 'monospace')),
                  const SizedBox(height: 12),
                  Row(children: [
                    Expanded(
                      child: CupertinoButton(
                        color: azure.withValues(alpha: 0.10),
                        borderRadius: BorderRadius.circular(12),
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        onPressed: () async {
                          await Clipboard.setData(
                              const ClipboardData(text: templateImportCsv));
                          if (context.mounted) {
                            _info(context,
                                'Template CSV tersalin. Tempel di Excel/Google Sheets, isi, lalu salin kembali ke sini.');
                          }
                        },
                        child: const Text('Salin Template',
                            style: TextStyle(
                                color: ink,
                                fontWeight: FontWeight.w700,
                                fontSize: 12.5)),
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: CupertinoButton(
                        color: azure.withValues(alpha: 0.10),
                        borderRadius: BorderRadius.circular(12),
                        padding: const EdgeInsets.symmetric(vertical: 10),
                        onPressed: (_memuatPreview || sibuk || _importBerjalan) ? null : () =>
                            setState(() {
                              _excelPreview = null;
                              _excelName = null;
                              _excelTripId = null;
                              _excelSessionToken = null;
                              csv.text = templateImportCsv;
                            }),
                        child: const Text('Isi Contoh (Tidak Terimport)',
                            style: TextStyle(
                                color: ink,
                                fontWeight: FontWeight.w700,
                                fontSize: 12.5)),
                      ),
                    ),
                  ]),
                  if (tripId > 0)
                    CupertinoButton(
                      padding: const EdgeInsets.only(top: 8),
                      onPressed: (_memuatPreview || sibuk || _importBerjalan) ? null : _templateExcel,
                      child: const Text('Unduh template Excel (.xlsx)'),
                    ),
                ]),
          ),
          const SizedBox(height: 14),
          SizedBox(
            width: double.infinity,
            child: CupertinoButton(
              color: azure.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(16),
              padding: const EdgeInsets.symmetric(vertical: 12),
              onPressed: (sibuk || _memuatPreview || _importBerjalan) ? null : _pilihFile,
              child: Text(_memuatPreview ? 'Memeriksa file Excel…' : 'Pilih File Excel / CSV dari HP',
                  style: const TextStyle(color: ink, fontWeight: FontWeight.w800)),
            ),
          ),
          const SizedBox(height: 14),
          if (_excelName != null)
            Glass(child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('File Excel siap ditinjau', style: cardTitle),
                const SizedBox(height: 6),
                Text(_excelName!, style: sub),
                Text('Lembar pertama diperiksa server. Nomor WA harus bertipe Teks. Tidak ada data yang disimpan sebelum kamu mengonfirmasi.', style: sub),
                CupertinoButton(
                  padding: EdgeInsets.zero,
                  onPressed: (sibuk || _importBerjalan) ? null : () => setState(() {
                    _excelPreview = null;
                    _excelName = null;
                    _excelTripId = null;
                    _excelSessionToken = null;
                  }),
                  child: const Text('Ganti ke CSV manual'),
                ),
              ],
            ))
          else
          Glass(
            child: Column(children: [
              kolomForm('Tempel data CSV peserta di sini', csv,
                  placeholder: templateImportCsv,
                  lines: 8,
                  onChanged: (_) => setState(() {})),
              Align(
                alignment: Alignment.centerLeft,
                child: Text(
                    terbaca == 0
                        ? (galatPreview.isEmpty
                            ? 'Belum ada baris peserta terbaca.'
                            : 'Tidak ada baris valid; '
                                '${galatPreview.length} baris tidak valid '
                                'akan dilewati.')
                        : '$terbaca baris peserta siap diimport'
                            '${galatPreview.isEmpty ? '.' : ', ${galatPreview.length} baris tidak valid dilewati.'}',
                    style: sub),
              ),
            ]),
          ),
          if (rowsPreview.isNotEmpty || galatPreview.isNotEmpty) ...[
            const SizedBox(height: 14),
            Glass(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Preview Import (${rowsPreview.length} baris)',
                        style: cardTitle),
                    const SizedBox(height: 4),
                    Text('Periksa dulu sebelum import. Isi data peserta yang benar. Baris bermasalah dilewati server '
                        'dan dilaporkan.', style: sub),
                    const SizedBox(height: 10),
                    for (var i = 0; i < rowsPreview.length && i < 30; i++)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 7),
                        child: Row(children: [
                          Expanded(child: Text(
                              'Baris ${detailPreview.nomorBaris[i]}. ${_teks(rowsPreview[i]['name'])} • '
                              '${_teks(rowsPreview[i]['whatsapp'])} • '
                              '${_angka(rowsPreview[i]['pax'])} orang • '
                              '${_teks(rowsPreview[i]['lead_source'])}',
                              style: const TextStyle(color: ink, fontSize: 12.5))),
                          Text(statusPreview[i],
                              style: TextStyle(
                                  color: statusPreview[i] == 'siap'
                                      ? artTeal
                                      : const Color(0xFFD63A55),
                                  fontSize: 11.5,
                                  fontWeight: FontWeight.w800)),
                        ]),
                      ),
                    if (rowsPreview.length > 30)
                      Text('…dan ${rowsPreview.length - 30} baris lain ikut '
                          'diimport setelah konfirmasi.', style: sub),
                    for (final g in galatPreview.take(30))
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text('⚠ $g — dilewati, tidak diimport.',
                            style: const TextStyle(
                                color: Color(0xFFD63A55), fontSize: 12.5)),
                      ),
                    if (galatPreview.length > 30)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                            '…dan ${galatPreview.length - 30} baris tidak '
                            'valid lain ikut dilewati.',
                            style: sub),
                      ),
                  ]),
            ),
          ],
          const SizedBox(height: 16),
          tombolUtama(sibuk ? 'Mengimport ke server…' : 'Import Sekarang',
              (sibuk || _memuatPreview || _importBerjalan) ? null : _import),
          if (hasil != null) ...[
            const SizedBox(height: 14),
            Glass(
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(hasil!, style: cardTitle),
                    for (final g in galat)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text('• $g',
                            style: const TextStyle(
                                color: Color(0xFFD63A55), fontSize: 12.5)),
                      ),
                  ]),
            ),
          ],
        ],
      ),
    );
  }
}

/// Daftar peserta untuk refund/reschedule dari menu Lainnya.
class RefundReschedulePage extends StatefulWidget {
  const RefundReschedulePage({super.key});
  @override
  State<RefundReschedulePage> createState() => _RefundReschedulePageState();
}

class _RefundReschedulePageState extends State<RefundReschedulePage> {
  String cari = '';
  List<Map<String, dynamic>> riwayatServer = [];
  @override
  void initState() {
    super.initState();
    _muatRiwayat();
  }
  Future<void> _muatRiwayat() async {
    try {
      // GET /api/reports/refund-reschedule
      // -> {data:[{participant_name,type,amount,note,from_trip,to_trip,created_at}]}
      final r = await ApiClient.get('/api/reports/refund-reschedule');
      final daftar = r is List ? r : _daftar(_peta(r)['data']);
      if (!mounted) return;
      setState(() {
        riwayatServer = [
          for (final e in daftar)
            if (e is Map) Map<String, dynamic>.from(e),
        ];
      });
    } catch (_) {
      // Riwayat dari data peserta lokal tetap ditampilkan di bawah.
    }
  }

  @override
  Widget build(BuildContext context) {
    final list = livePeserta
        .where((p) =>
            cari.isEmpty ||
            p.nama.toLowerCase().contains(cari.toLowerCase()) ||
            p.wa.contains(cari))
        .toList();
    return halamanTurunan(
      context,
      'Refund & Reschedule',
      'Pilih peserta, lalu proses refund atau pindah trip',
      Column(children: [
        if (riwayatServer.isNotEmpty ||
            livePeserta.any((e) => e.refund || e.riwayatReschedule.isNotEmpty))
          Padding(
            padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: Glass(
              padding: const EdgeInsets.all(15),
              child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Riwayat Refund & Reschedule', style: cardTitle),
                    const SizedBox(height: 8),
                    if (riwayatServer.isNotEmpty)
                      for (final r in riwayatServer.take(8))
                        Padding(
                          padding: const EdgeInsets.only(bottom: 7),
                          child: Text(
                              '${_tanggalId(r['created_at'])} • '
                              '${_teks(r['type'])} • '
                              '${_teks(r['participant_name'] ?? r['name'])}'
                              '${_angka(r['amount']) > 0 ? ' • ${rp(_angka(r['amount']))}' : ''}'
                              '${_teks(r['from_trip']).isEmpty ? '' : ' • ${_teks(r['from_trip'])} → ${_teks(r['to_trip'])}'}'
                              '${_teks(r['note']).isEmpty ? '' : ' • ${_teks(r['note'])}'}',
                              style: sub),
                        )
                    else
                      for (final ps in livePeserta
                          .where((e) => e.refund || e.riwayatReschedule.isNotEmpty)
                          .take(8))
                        Padding(
                          padding: const EdgeInsets.only(bottom: 7),
                          child: Text(
                              ps.refund
                                  ? 'Refund • ${ps.nama} • ${rp(ps.refundAmount)}'
                                      '${ps.refundAt.isEmpty ? '' : ' • ${ps.refundAt}'}'
                                      '${ps.refundNote.isEmpty ? '' : ' • ${ps.refundNote}'}'
                                  : 'Reschedule • ${ps.nama} • ${ps.riwayatReschedule}',
                              style: sub),
                        ),
                  ]),
            ),
          ),
        Padding(
          padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: CupertinoSearchTextField(
            placeholder: 'Cari nama atau nomor WA peserta',
            style: const TextStyle(color: ink),
            backgroundColor: azure.withValues(alpha: 0.10),
            onChanged: (v) => setState(() => cari = v.trim()),
          ),
        ),
        Expanded(
          child: list.isEmpty
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text('Tidak ada peserta yang cocok.',
                        style: sub, textAlign: TextAlign.center),
                  ),
                )
              : ListView.builder(
                  padding: const EdgeInsets.fromLTRB(18, 0, 18, 40),
                  itemCount: list.length,
                  itemBuilder: (context, i) {
                    final p = list[i];
                    return RepaintBoundary(
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 10),
                        child: Glass(
                          padding: const EdgeInsets.all(15),
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Row(children: [
                                  Expanded(
                                    child: Column(
                                        crossAxisAlignment:
                                            CrossAxisAlignment.start,
                                        children: [
                                          Text(p.nama, style: cardTitle,
                    maxLines: 2, overflow: TextOverflow.ellipsis),
                                          Text(
                                              '${p.tripNama} • ${p.tripTanggal} • '
                                              '${p.jumlah} orang • dibayar ${rp(p.dibayar)}',
                                              style: sub),
                                        ]),
                                  ),
                                  Container(
                                    padding: const EdgeInsets.symmetric(
                                        horizontal: 9, vertical: 4),
                                    decoration: BoxDecoration(
                                        color: p.statusColor
                                            .withValues(alpha: 0.22),
                                        borderRadius:
                                            BorderRadius.circular(99),
                                        border:
                                            Border.all(color: p.statusColor)),
                                    child: Text(p.status,
                                        style: TextStyle(
                                            color: p.statusColor,
                                            fontSize: 11,
                                            fontWeight: FontWeight.w800)),
                                  ),
                                ]),
                                const SizedBox(height: 11),
                                Row(children: [
                                  Expanded(
                                    child: CupertinoButton(
                                      padding: const EdgeInsets.symmetric(
                                          vertical: 10),
                                      color: ink
                                          .withValues(alpha: 0.16),
                                      borderRadius: BorderRadius.circular(13),
                                      onPressed: () => reschedulePeserta(
                                          context, p,
                                          () { if (mounted) setState(() {}); }),
                                      child: const Text('Reschedule',
                                          style: TextStyle(
                                              color: ink,
                                              fontWeight: FontWeight.w800,
                                              fontSize: 12.5)),
                                    ),
                                  ),
                                  if (!p.refund) ...[
                                    const SizedBox(width: 8),
                                    Expanded(
                                      child: CupertinoButton(
                                        padding: const EdgeInsets.symmetric(
                                            vertical: 10),
                                        color: const Color(0xFFD63A55)
                                            .withValues(alpha: 0.85),
                                        borderRadius:
                                            BorderRadius.circular(13),
                                        onPressed: () => refundPeserta(
                                            context, p,
                                            () { if (mounted) setState(() {}); }),
                                        child: const Text('Refund',
                                            style: TextStyle(
                                                color: Colors.white,
                                                fontWeight: FontWeight.w800,
                                                fontSize: 12.5)),
                                      ),
                                    ),
                                  ],
                                ]),
                              ]),
                        ),
                      ),
                    );
                  },
                ),
        ),
      ]),
    );
  }
}

/// Laporan lengkap native: ringkasan semua/per trip dari data live,
/// laporan server GET /api/trips/{id}/report, dan sumber lead
/// GET /api/reports/lead-sources. Bisa dibagikan sebagai teks.
class LaporanPage extends StatefulWidget {
  final int? tripIdAwal;
  const LaporanPage({super.key, this.tripIdAwal});
  @override
  State<LaporanPage> createState() => _LaporanPageState();
}

class _LaporanPageState extends State<LaporanPage> {
  late int tripId = widget.tripIdAwal ?? 0; // 0 = semua trip
  bool memuat = false;
  String? errorServer;
  Map<String, dynamic> laporanTrip = {};
  List<Map<String, dynamic>> sumberLeadRows = [];

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    setState(() {
      memuat = true;
      errorServer = null;
    });
    try {
      final hasil = await Future.wait<dynamic>([
        ApiClient.get(tripId == 0
            ? '/api/reports/lead-sources'
            : '/api/reports/lead-sources?trip_id=$tripId'),
        if (tripId > 0) ApiClient.get('/api/trips/$tripId/report'),
      ]);
      if (!mounted) return;
      // Kontrak final GET /api/trips/{id}/report: data.summary,
      // data.status_counts, data.lead_sources, data.participants,
      // data.report_text.
      final laporan = hasil.length > 1
          ? _peta(_peta(hasil[1])['data'] ?? hasil[1])
          : <String, dynamic>{};
      final leadDariLaporan = _daftar(laporan['lead_sources']);
      setState(() {
        laporanTrip = laporan;
        sumberLeadRows = [
          for (final r in (leadDariLaporan.isNotEmpty
              ? leadDariLaporan
              : _daftar(_peta(hasil[0])['data'])))
            if (r is Map) Map<String, dynamic>.from(r),
        ];
        memuat = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        memuat = false;
        errorServer =
            'Laporan server gagal dimuat ($e). Ringkasan di bawah dari data '
            'manifest terakhir yang termuat di aplikasi.';
        sumberLeadRows = [];
        laporanTrip = {};
      });
    }
  }

  List<Peserta> get _peserta => livePeserta
      .where((p) => tripId == 0 || p.tripId == tripId)
      .toList();

  String _teksLaporan() {
    // Satu trip: pakai report_text server (sama persis laporan web).
    final teksServer = _teks(laporanTrip['report_text']);
    if (tripId > 0 && teksServer.isNotEmpty) return teksServer;
    final peserta = _peserta;
    final aktif = peserta.where((p) => !p.refund).toList();
    final trip = tripId == 0
        ? null
        : liveTrips.where((t) => t.id == tripId).firstOrNull;
    // Uang masuk bersih: dibayar peserta sudah net (refund historis
    // terpotong); peserta berstatus Refund ikut dihitung sebesar
    // bersih yang masih tertahan, sama seperti money_in server.
    // Belum terbayar hanya dari peserta aktif.
    final uang = peserta.fold(0, (a, p) => a + p.dibayar);
    final uangAktif = aktif.fold(0, (a, p) => a + p.dibayar);
    final tagihan = aktif.fold(0, (a, p) => a + p.total);
    final b = StringBuffer()
      ..writeln('LAPORAN BAROKAH MANIFEST')
      ..writeln(trip == null
          ? 'Semua trip (${liveTrips.length} keberangkatan)'
          : '${trip.nama} • ${trip.tanggal}')
      ..writeln('Pemesan aktif: ${aktif.length} '
          '(${aktif.fold(0, (a, p) => a + p.jumlah)} orang)')
      ..writeln('Lunas: ${aktif.where((p) => p.status == 'Lunas').length} • '
          'Sudah DP: ${aktif.where((p) => p.status == 'Sudah DP').length} • '
          'Belum DP: ${aktif.where((p) => p.status == 'Belum DP').length} • '
          'Refund: ${peserta.where((p) => p.refund).length}')
      ..writeln('Uang masuk bersih: ${rp(uang)} dari tagihan ${rp(tagihan)}')
      ..writeln(
          'Belum terbayar: ${rp(tagihan - uangAktif < 0 ? 0 : tagihan - uangAktif)}')
      ..writeln()
      ..writeln('Sumber lead:');
    for (final r in sumberLeadRows) {
      b.writeln('- ${_teks(r['source'])}: ${_angka(r['participants_count'])} '
          'pemesan, ${_angka(r['pax'])} orang, ${rp(_angka(r['money_in']))}');
    }
    b
      ..writeln()
      ..writeln('Peserta:');
    for (final p in peserta) {
      b.writeln('- ${p.nama} (${p.jumlah} orang, ${p.titik}) — ${p.status}, '
          'dibayar ${rp(p.dibayar)}/${rp(p.total)}'
          '${p.kursi.isEmpty ? '' : ', kursi ${p.kursi.join(', ')}'}');
    }
    return b.toString();
  }

  Widget _baris(String label, String nilai, {Color? warna}) => Padding(
        padding: const EdgeInsets.symmetric(vertical: 5),
        child: Row(children: [
          Expanded(child: Text(label, style: sub)),
          Text(nilai,
              style: TextStyle(
                  color: warna ?? ink,
                  fontWeight: FontWeight.w800,
                  fontSize: 13.5)),
        ]),
      );

  @override
  Widget build(BuildContext context) {
    final peserta = _peserta;
    final aktif = peserta.where((p) => !p.refund).toList();
    // Fallback lokal selaras money_in server: bersih semua peserta
    // (termasuk sisa tertahan peserta Refund); belum terbayar dari
    // peserta aktif saja.
    final uang = peserta.fold(0, (a, p) => a + p.dibayar);
    final uangAktif = aktif.fold(0, (a, p) => a + p.dibayar);
    final tagihan = aktif.fold(0, (a, p) => a + p.total);
    final trip = tripId == 0
        ? null
        : liveTrips.where((t) => t.id == tripId).firstOrNull;
    // Angka ringkasan dari data.summary laporan server bila tersedia.
    final ringkas = _peta(laporanTrip['summary']);
    final hitungStatus = _peta(laporanTrip['status_counts']);
    int? dariServer(String kunci) =>
        ringkas[kunci] == null ? null : _angka(ringkas[kunci]);
    int statusDari(String status, int bawaan) =>
        hitungStatus[status] == null ? bawaan : _angka(hitungStatus[status]);

    return halamanTurunan(
      context,
      'Laporan',
      'Ringkasan keuangan, peserta & sumber lead',
      ListView.builder(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        itemCount: peserta.length + 4,
        itemBuilder: (context, i) {
          if (i == 0) {
            return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  pilihanChip(
                    [
                      ('Semua Trip', tripId == 0),
                      for (final t in liveTrips)
                        ('${t.nama} • ${t.tanggal}', t.id == tripId),
                    ],
                    (idx) {
                      setState(
                          () => tripId = idx == 0 ? 0 : liveTrips[idx - 1].id);
                      _muat();
                    },
                  ),
                  const SizedBox(height: 14),
                  if (memuat)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Text('Memuat laporan…', style: sub),
                    ),
                  if (errorServer != null)
                    Container(
                      width: double.infinity,
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(13),
                      decoration: BoxDecoration(
                        color: const Color(0xFFFFF3CD),
                        borderRadius: BorderRadius.circular(15),
                        border: Border.all(color: gold),
                      ),
                      child: Text(errorServer!,
                          style: const TextStyle(
                              color: ink,
                              fontSize: 12.5,
                              height: 1.4)),
                    ),
                  Glass(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                              trip == null
                                  ? 'Semua Trip'
                                  : '${trip.nama} • ${trip.tanggal}',
                              style: cardTitle),
                          const SizedBox(height: 8),
                          _baris('Pemesan aktif',
                              '${aktif.length} (${aktif.fold(0, (a, p) => a + p.jumlah)} orang)'),
                          if (trip != null)
                            _baris('Kursi terisi',
                                '${trip.terisi}/${trip.kuota} (sisa ${trip.sisa})'),
                          _baris('Lunas',
                              '${statusDari('Lunas', aktif.where((p) => p.status == 'Lunas').length)} pemesan',
                              warna: artTeal),
                          _baris('Sudah DP',
                              '${statusDari('Sudah DP', aktif.where((p) => p.status == 'Sudah DP').length)} pemesan',
                              warna: goldText),
                          _baris('Belum DP',
                              '${statusDari('Belum DP', aktif.where((p) => p.status == 'Belum DP').length)} pemesan',
                              warna: const Color(0xFFD63A55)),
                          _baris('Refund',
                              '${statusDari('Refund', peserta.where((p) => p.refund).length)} pemesan'),
                          const Divider(color: lineSoft, height: 20),
                          _baris('Total tagihan',
                              rp(dariServer('total_bill') ?? tagihan)),
                          if (dariServer('gross_paid') != null)
                            _baris('Terbayar kotor',
                                rp(dariServer('gross_paid')!)),
                          if ((dariServer('refund_total') ?? 0) > 0)
                            _baris('Total refund',
                                rp(dariServer('refund_total')!),
                                warna: const Color(0xFFD63A55)),
                          _baris('Uang masuk bersih',
                              rp(dariServer('money_in') ?? uang),
                              warna: artTeal),
                          _baris(
                              'Belum terbayar',
                              rp(dariServer('money_outstanding') ??
                                  (tagihan - uangAktif < 0
                                      ? 0
                                      : tagihan - uangAktif)),
                              warna: goldText),
                        ]),
                  ),
                  const SizedBox(height: 14),
                ]);
          }
          if (i == 1) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Glass(
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Per Sumber Lead', style: cardTitle),
                      const SizedBox(height: 6),
                      if (sumberLeadRows.isEmpty)
                        Text(
                            memuat
                                ? 'Memuat…'
                                : 'Data sumber lead dari server belum tersedia.',
                            style: sub)
                      else
                        for (final r in sumberLeadRows)
                          _baris(
                            _teks(r['source']),
                            '${_angka(r['participants_count'])} pemesan • '
                            '${_angka(r['pax'])} orang • '
                            '${rp(_angka(r['money_in']))}',
                          ),
                    ]),
              ),
            );
          }
          if (i == 2) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Column(children: [
              Row(children: [
                Expanded(
                  child: CupertinoButton(
                    color: azure,
                    borderRadius: BorderRadius.circular(15),
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    onPressed: () async {
                      await Clipboard.setData(
                          ClipboardData(text: _teksLaporan()));
                      if (context.mounted) {
                        _info(context, 'Laporan tersalin, siap ditempel.');
                      }
                    },
                    child: const Text('Salin Laporan',
                        style: TextStyle(
                            color: Colors.white, fontWeight: FontWeight.w800)),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: CupertinoButton(
                    color: gold,
                    borderRadius: BorderRadius.circular(15),
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    onPressed: () =>
                        bagikanTeksAman(_teksLaporan(), 'laporan'),
                    child: const Text('Bagikan Laporan',
                        style: TextStyle(
                            color: navy, fontWeight: FontWeight.w800)),
                  ),
                ),
              ]),
              const SizedBox(height: 10),
              Row(children: [
                Expanded(
                  child: CupertinoButton(
                    color: azure.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(15),
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    onPressed: () => bagikanCsv('laporan-manifest.csv', [
                      ['nama', 'trip', 'tanggal', 'orang', 'titik_kumpul',
                       'sumber_lead', 'status', 'dibayar', 'total', 'kursi'],
                      for (final ps in peserta)
                        [ps.nama, ps.tripNama, ps.tripTanggal, ps.jumlah,
                         ps.titik, ps.sumber, ps.status, ps.dibayar,
                         ps.total, ps.kursi.join(' ')],
                    ]),
                    child: const Text('Export CSV',
                        style: TextStyle(color: ink, fontWeight: FontWeight.w800)),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: CupertinoButton(
                    color: azure.withValues(alpha: 0.12),
                    borderRadius: BorderRadius.circular(15),
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    onPressed: () => bagikanPdf('laporan-manifest.pdf',
                        'LAPORAN BAROKAH MANIFEST',
                        _teksLaporan().split('\n')),
                    child: const Text('Export PDF',
                        style: TextStyle(color: ink, fontWeight: FontWeight.w800)),
                  ),
                ),
              ]),
              ]),
            );
          }
          if (i == 3) {
            return Padding(
              padding: const EdgeInsets.only(left: 4, bottom: 10),
              child: Text('Daftar Peserta (${peserta.length})',
                  style: cardTitle),
            );
          }
          final p = peserta[i - 4];
          return RepaintBoundary(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 9),
              child: Glass(
                padding: const EdgeInsets.all(14),
                child: Row(children: [
                  Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(p.nama, style: cardTitle,
                    maxLines: 2, overflow: TextOverflow.ellipsis),
                          Text(
                              '${p.jumlah} orang • ${p.titik} • ${p.sumber}'
                              '${tripId == 0 ? ' • ${p.tripNama}' : ''}'
                              '${p.kursi.isEmpty ? '' : ' • Kursi ${p.kursi.join(', ')}'}',
                              style: sub),
                        ]),
                  ),
                  Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                    Text(p.status,
                        style: TextStyle(
                            color: p.statusColor,
                            fontWeight: FontWeight.w800,
                            fontSize: 12)),
                    Text('${rp(p.dibayar)} / ${rp(p.total)}', style: sub),
                  ]),
                ]),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Backup native: daftar GET /api/backups, buat POST /api/backup,
/// unduh/bagikan GET /api/backups/{name}/download.
// ---------- Sampah (soft-delete) & Token API ----------
// Parity web: GET /api/trash (pagination per jenis), POST
// /api/trash/{jenis}/{id}/restore, DELETE /api/trash/{jenis}/{id}
// (hapus PERMANEN, hanya dari sini), GET /api/tokens,
// DELETE /api/tokens/{id}, POST /api/tokens/revoke-others.

class ItemSampah {
  final String jenis; // trips|participants|manual-invoices|estimates|...
  final String labelJenis;
  final int id;
  final String judul, detail, dihapusPada;
  const ItemSampah(this.jenis, this.labelJenis, this.id, this.judul,
      this.detail, this.dihapusPada);
  String get pathRestore => '/api/trash/$jenis/$id/restore';
  String get pathPermanen => '/api/trash/$jenis/$id';
}

/// Respons GET /api/trash: {data:{trips:[],participants:[],
/// manual_invoices:[],estimates:[],purchase_orders:[],
/// inventory_items:[],receipts:[]}, meta:{..._total, pagination:{...}}}.
({List<ItemSampah> daftar, bool adaHalamanBerikut, int total})
    parseSampah(dynamic r) {
  final root = _peta(r);
  final data = _peta(root['data']);
  final meta = _peta(root['meta']);
  final pagination = _peta(meta['pagination']);
  final daftar = <ItemSampah>[];
  var adaBerikut = false;
  void tambah(String kunciData, String jenis, String label,
      String Function(Map<String, dynamic>) judul,
      String Function(Map<String, dynamic>) detail) {
    final pag = _peta(pagination[kunciData]);
    if (_angka(pag['current_page']) > 0 &&
        _angka(pag['current_page']) < _angka(pag['last_page'])) {
      adaBerikut = true;
    }
    for (final e in _daftar(data[kunciData])) {
      if (e is! Map) continue;
      final j = Map<String, dynamic>.from(e);
      daftar.add(ItemSampah(jenis, label, _angka(j['id']), judul(j),
          detail(j), _tanggalId(j['deleted_at'])));
    }
  }

  tambah('trips', 'trips', 'Trip', (j) => _teks(j['name']),
      (j) => 'Berangkat ${_tanggalId(j['departure_date'])}');
  tambah(
      'participants',
      'participants',
      'Peserta',
      (j) => _teks(j['name']),
      (j) =>
          '${_teks(j['trip_name'])} • ${_angka(j['pax'])} orang');
  tambah(
      'manual_invoices',
      'manual-invoices',
      'Invoice Lanjutan',
      (j) => _teks(j['client_name']),
      (j) =>
          '${_teks(j['invoice_no'])} • Total ${rp(_angka(j['total']))} • '
          'Dibayar ${rp(_angka(j['paid']))}');
  tambah(
      'estimates',
      'estimates',
      'Estimate',
      (j) => _teks(j['client_name']),
      (j) => '${_teks(j['estimate_no'])} • Total ${rp(_angka(j['total']))}');
  tambah(
      'purchase_orders',
      'purchase-orders',
      'Purchase Order',
      (j) => _teks(j['vendor_name']),
      (j) => '${_teks(j['po_no'])} • Total ${rp(_angka(j['total']))}');
  tambah(
      'inventory_items',
      'inventory-items',
      'Inventory',
      (j) => _teks(j['name']),
      (j) =>
          '${_teks(j['sku'])} • Stok ${formatDesimal(desimalDari(j['stock']))} '
          '${_teks(j['unit'])}');
  tambah(
      'receipts',
      'receipts',
      'Receipt',
      (j) => _teks(j['client_name']),
      (j) => '${_teks(j['receipt_no'])} • ${rp(_angka(j['amount']))}');
  final total = _angka(meta['trips_total']) +
      _angka(meta['participants_total']) +
      _angka(meta['manual_invoices_total']) +
      _angka(meta['estimates_total']) +
      _angka(meta['purchase_orders_total']) +
      _angka(meta['inventory_items_total']) +
      _angka(meta['receipts_total']);
  return (
    daftar: daftar,
    adaHalamanBerikut: adaBerikut,
    total: total > 0 ? total : daftar.length,
  );
}

class SampahPage extends StatefulWidget {
  final List<ItemSampah>? dataAwal;
  const SampahPage({super.key, this.dataAwal});
  @override
  State<SampahPage> createState() => _SampahPageState();
}

class _SampahPageState extends State<SampahPage> {
  List<ItemSampah> _daftar = [];
  bool _memuat = true, _memuatLagi = false, _adaBerikut = false;
  String _error = '';
  int _halaman = 1, _total = 0;
  final _sibuk = <String>{};

  @override
  void initState() {
    super.initState();
    if (widget.dataAwal != null) {
      _daftar = widget.dataAwal!;
      _total = _daftar.length;
      _memuat = false;
    } else {
      _muat();
    }
  }

  Future<void> _muat({bool lagi = false}) async {
    if (widget.dataAwal != null) return;
    if (lagi && (_memuatLagi || !_adaBerikut)) return;
    setState(() {
      if (lagi) {
        _memuatLagi = true;
      } else {
        _memuat = true;
      }
      _error = '';
    });
    try {
      final tujuan = lagi ? _halaman + 1 : 1;
      // Pagination per jenis di server; satu tombol memajukan semua jenis.
      final r = await ApiClient.get('/api/trash?per_page=50'
          '&trips_page=$tujuan&participants_page=$tujuan'
          '&invoices_page=$tujuan&estimates_page=$tujuan'
          '&purchase_orders_page=$tujuan&inventory_page=$tujuan'
          '&receipts_page=$tujuan');
      final hasil = parseSampah(r);
      if (!mounted) return;
      setState(() {
        if (lagi) {
          final ada = _daftar.map((e) => '${e.jenis}-${e.id}').toSet();
          _daftar = [
            ..._daftar,
            ...hasil.daftar
                .where((e) => !ada.contains('${e.jenis}-${e.id}')),
          ];
        } else {
          _daftar = hasil.daftar;
        }
        _halaman = tujuan;
        _adaBerikut = hasil.adaHalamanBerikut;
        _total = hasil.total;
        _memuat = false;
        _memuatLagi = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _memuatLagi = false;
        _error = '$e';
      });
    }
  }

  Future<void> _pulihkan(ItemSampah item) async {
    final kunciAksi = 'sampah-pulih-${item.jenis}-${item.id}';
    if (!_sibuk.add(kunciAksi)) return;
    setState(() {});
    try {
      final kunci = kunciIdempotencyStabil('sampah-restore', item.pathRestore);
      final r = await ApiClient.post(item.pathRestore,
          {'idempotency_key': kunci},
          idempotencyKey: kunci);
      lupakanKunciIdempotency('sampah-restore', item.pathRestore);
      if (!mounted) return;
      setState(() {
        _daftar.remove(item);
        if (_total > _daftar.length) _total--;
      });
      _info(context,
          r is Map && _teks(r['message']).isNotEmpty
              ? _teks(r['message'])
              : '${item.labelJenis} "${item.judul}" dipulihkan.');
      // Reload setelah restore sukses: gagal reload BUKAN gagal
      // memulihkan (jangan tampilkan sukses lalu gagal).
      try {
        await muatDataLive(hanya: {'peserta'});
      } catch (e) {
        if (mounted) {
          _info(context,
              'Item sudah dipulihkan, tetapi data gagal dimuat ulang '
              '($e). Tarik layar untuk refresh.');
        }
      }
    } catch (e) {
      if (mounted) _info(context, 'Gagal memulihkan: $e');
    } finally {
      _sibuk.remove(kunciAksi);
      if (mounted) setState(() {});
    }
  }

  Future<void> _hapusPermanen(ItemSampah item) async {
    final yakin = await konfirmasi(
      context,
      'Hapus permanen?',
      '${item.labelJenis} "${item.judul}" akan dihapus PERMANEN dari '
          'server. Ini satu-satunya hapus yang tidak bisa dipulihkan.',
      labelYa: 'Hapus Permanen',
    );
    if (!yakin || !mounted) return;
    final kunciAksi = 'sampah-permanen-${item.jenis}-${item.id}';
    if (!_sibuk.add(kunciAksi)) return;
    setState(() {});
    try {
      await hapusDenganIdempotency(item.pathPermanen);
      if (!mounted) return;
      setState(() {
        _daftar.remove(item);
        if (_total > _daftar.length) _total--;
      });
      _info(context, '${item.labelJenis} "${item.judul}" dihapus permanen.');
    } catch (e) {
      if (mounted) _info(context, 'Gagal menghapus permanen: $e');
    } finally {
      _sibuk.remove(kunciAksi);
      if (mounted) setState(() {});
    }
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      'Sampah',
      'Data yang dihapus masuk sini dulu (soft-delete): pulihkan, atau '
          'hapus permanen bila memang sudah tidak dibutuhkan.',
      RefreshIndicator(
        color: azure,
        onRefresh: _muat,
        child: ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
          itemCount: _daftar.length + 2,
          itemBuilder: (context, i) {
            if (i == 0) {
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  if (_memuat)
                    const Padding(
                      padding: EdgeInsets.all(28),
                      child: Center(
                          child:
                              CupertinoActivityIndicator(color: azureDeep)),
                    )
                  else if (_error.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Glass(
                          child: Text(
                              'Gagal memuat Sampah: $_error\n'
                              'Tarik layar untuk mencoba lagi.',
                              style: sub)),
                    )
                  else if (_daftar.isEmpty)
                    const Padding(
                      padding: EdgeInsets.only(bottom: 12),
                      child: Glass(
                          child: Text(
                              'Sampah kosong. Data yang dihapus dari '
                              'aplikasi akan muncul di sini dan bisa '
                              'dipulihkan.',
                              style: sub)),
                    )
                  else
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Text(
                          'Menampilkan ${_daftar.length} dari $_total '
                          'item di Sampah.',
                          style: sub),
                    ),
                ],
              );
            }
            if (i == _daftar.length + 1) {
              return _adaBerikut
                  ? tombolMuatLagiTemple(_daftar.length, _total,
                      () => _muat(lagi: true),
                      memuat: _memuatLagi)
                  : const SizedBox.shrink();
            }
            final item = _daftar[i - 1];
            final sibuk = _sibuk.any((k) => k.endsWith('${item.jenis}-${item.id}'));
            return Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Glass(
                padding: const EdgeInsets.all(15),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(children: [
                      Expanded(
                        child: Text(item.judul.isEmpty ? '(tanpa nama)' : item.judul,
                            style: cardTitle),
                      ),
                      badgeTemple(item.labelJenis, goldText),
                    ]),
                    const SizedBox(height: 3),
                    Text(item.detail, style: sub),
                    if (item.dihapusPada.isNotEmpty)
                      Text('Dihapus ${item.dihapusPada}', style: sub),
                    const SizedBox(height: 10),
                    Row(children: [
                      Expanded(
                        child: CupertinoButton(
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          color: azure.withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(14),
                          onPressed: sibuk ? null : () => _pulihkan(item),
                          child: const Text('Pulihkan',
                              style: TextStyle(
                                  color: ink, fontWeight: FontWeight.w800)),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: CupertinoButton(
                          padding: const EdgeInsets.symmetric(vertical: 12),
                          color: const Color(0xFFD63A55)
                              .withValues(alpha: 0.12),
                          borderRadius: BorderRadius.circular(14),
                          onPressed:
                              sibuk ? null : () => _hapusPermanen(item),
                          child: const Text('Hapus Permanen',
                              style: TextStyle(
                                  color: Color(0xFFD63A55),
                                  fontWeight: FontWeight.w800)),
                        ),
                      ),
                    ]),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

class TokenApi {
  final int id;
  final String nama, terakhirDipakai, kedaluwarsa, dibuat;
  final bool saatIni, sudahKedaluwarsa;
  const TokenApi(this.id, this.nama, this.terakhirDipakai, this.kedaluwarsa,
      this.dibuat, this.saatIni, this.sudahKedaluwarsa);
  factory TokenApi.dariJson(Map<String, dynamic> j) => TokenApi(
        _angka(j['id']),
        _teks(j['name']),
        waktuIdWib(j['last_used_at']),
        waktuIdWib(j['expires_at']),
        waktuIdWib(j['created_at']),
        boolDariApi(j['is_current']),
        boolDariApi(j['is_expired']),
      );
}

/// Respons GET /api/tokens: {data:[{id,name,last_used_at,expires_at,
/// created_at,is_current,is_expired}]}.
List<TokenApi> parseDaftarTokenApi(dynamic r) => <TokenApi>[
      for (final e in _daftar(_peta(r)['data']))
        if (e is Map) TokenApi.dariJson(Map<String, dynamic>.from(e)),
    ];

class TokenApiPage extends StatefulWidget {
  final List<TokenApi>? dataAwal;
  const TokenApiPage({super.key, this.dataAwal, this.cabutSemua, this.selesaiCabutSemua});
  final Future<dynamic> Function()? cabutSemua;
  final Future<void> Function()? selesaiCabutSemua;
  @override
  State<TokenApiPage> createState() => _TokenApiPageState();
}

class _TokenApiPageState extends State<TokenApiPage> {
  List<TokenApi> _daftar = [];
  bool _memuat = true, _sibuk = false;
  String _error = '';

  @override
  void initState() {
    super.initState();
    if (widget.dataAwal != null) {
      _daftar = widget.dataAwal!;
      _memuat = false;
    } else {
      _muat();
    }
  }

  Future<void> _muat() async {
    if (widget.dataAwal != null) return;
    setState(() {
      _memuat = true;
      _error = '';
    });
    try {
      final r = await ApiClient.get('/api/tokens');
      if (!mounted) return;
      setState(() {
        _daftar = parseDaftarTokenApi(r);
        _memuat = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuat = false;
        _error = '$e';
      });
    }
  }

  Future<void> _cabut(TokenApi token) async {
    final yakin = await konfirmasi(
      context,
      token.saatIni ? 'Cabut token HP ini?' : 'Cabut token ini?',
      token.saatIni
          ? 'Ini token yang sedang dipakai HP ini. Mencabutnya akan '
              'mengeluarkan Anda dari aplikasi dan harus login lagi.'
          : 'Perangkat "${token.nama.isEmpty ? 'tanpa nama' : token.nama}" '
              '(token #${token.id}'
              '${token.dibuat.isEmpty ? '' : ', login ${token.dibuat}'}) '
              'akan dikeluarkan dan harus login lagi untuk masuk.',
      labelYa: 'Cabut Token',
    );
    if (!yakin || !mounted || _sibuk) return;
    setState(() => _sibuk = true);
    try {
      await hapusDenganIdempotency('/api/tokens/${token.id}');
      if (!mounted) return;
      if (token.saatIni) {
        await paksaKeLogin();
        return;
      }
      setState(() => _daftar.remove(token));
      _info(context, 'Token dicabut. Perangkat itu harus login ulang.');
    } catch (e) {
      if (mounted) _info(context, 'Gagal mencabut token: $e');
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _cabutLainnya() async {
    final yakin = await konfirmasi(
      context,
      'Cabut semua token lain?',
      'Semua perangkat lain akan dikeluarkan dan harus login lagi. '
          'HP ini tetap masuk.',
      labelYa: 'Cabut Token Lain',
    );
    if (!yakin || !mounted || _sibuk) return;
    setState(() => _sibuk = true);
    try {
      final kunci = kunciIdempotencyStabil('token-revoke-others', 'semua');
      final r = await ApiClient.post('/api/tokens/revoke-others',
          {'idempotency_key': kunci},
          idempotencyKey: kunci);
      lupakanKunciIdempotency('token-revoke-others', 'semua');
      if (!mounted) return;
      await _muat();
      if (mounted) {
        _info(context,
            r is Map && _teks(r['message']).isNotEmpty
                ? _teks(r['message'])
                : 'Token perangkat lain dicabut.');
      }
    } catch (e) {
      if (mounted) _info(context, 'Gagal mencabut token lain: $e');
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _cabutSemua() async {
    if (_sibuk) return;
    final yakin = await konfirmasi(context, 'Cabut semua token termasuk HP ini?',
      'Semua perangkat akan keluar, termasuk HP ini. Notifikasi SOS di perangkat '
      'tersebut berhenti sampai login kembali.', labelYa: 'Cabut Semua');
    if (!yakin || !mounted || _sibuk) return;
    setState(() => _sibuk = true);
    try {
      final r = await (widget.cabutSemua?.call() ?? ApiClient.post('/api/tokens/revoke-all', {}));
      if (r is! Map || r['data'] is! Map || r['data']['all_revoked'] != true ||
          r['data']['revoked'] is! num || r['data']['revoked'] <= 0) {
        throw const ApiException('Server belum mengonfirmasi pencabutan.');
      }
      if (!mounted) return;
      await (widget.selesaiCabutSemua?.call() ?? paksaKeLogin());
    } catch (_) {
      if (mounted) _info(context, 'Status pencabutan belum terkonfirmasi. Periksa sesi '
        'perangkat setelah koneksi stabil.');
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final adaLain = _daftar.any((t) => !t.saatIni);
    return halamanTurunan(
      context,
      'Token API',
      'Setiap login membuat token perangkat. Cabut token yang tidak '
          'dikenal supaya perangkat itu tidak bisa masuk lagi.',
      RefreshIndicator(
        color: azure,
        onRefresh: _muat,
        child: ListView.builder(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
          itemCount: _daftar.length + 2,
          itemBuilder: (context, i) {
            if (i == 0) {
              return Column(children: [
                if (_memuat)
                  const Padding(
                    padding: EdgeInsets.all(28),
                    child: Center(
                        child: CupertinoActivityIndicator(color: azureDeep)),
                  )
                else if (_error.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: Glass(
                        child: Text(
                            'Gagal memuat token: $_error\n'
                            'Tarik layar untuk mencoba lagi.',
                            style: sub)),
                  )
                else if (_daftar.isEmpty)
                  const Padding(
                    padding: EdgeInsets.only(bottom: 12),
                    child: Glass(
                        child: Text('Tidak ada token aktif.', style: sub)),
                  ),
                if (!_memuat && _error.isEmpty && _daftar.isNotEmpty)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: tombolUtama('Cabut Semua Token Termasuk HP Ini',
                        _sibuk ? null : _cabutSemua, warna: const Color(0xFFD63A55)),
                  ),
                if (adaLain)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 12),
                    child: tombolUtama(
                        'Cabut Semua Token Perangkat Lain',
                        _sibuk ? null : _cabutLainnya,
                        warna: const Color(0xFFD63A55)),
                  ),
              ]);
            }
            if (i == _daftar.length + 1) return const SizedBox.shrink();
            final token = _daftar[i - 1];
            return Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Glass(
                padding: const EdgeInsets.all(15),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(children: [
                      Expanded(
                        child: Text(
                            '${token.nama.isEmpty ? 'Perangkat tanpa nama' : token.nama}'
                            ' (#${token.id})',
                            style: cardTitle,
                            maxLines: 2,
                            overflow: TextOverflow.ellipsis),
                      ),
                      if (token.saatIni) badgeTemple('HP ini', artTeal),
                      if (token.sudahKedaluwarsa)
                        badgeTemple('Kedaluwarsa', const Color(0xFFD63A55)),
                    ]),
                    const SizedBox(height: 3),
                    Text(
                        [
                          if (token.dibuat.isNotEmpty)
                            'Login ${token.dibuat}',
                          if (token.terakhirDipakai.isNotEmpty)
                            'Terakhir dipakai ${token.terakhirDipakai}',
                          if (token.kedaluwarsa.isNotEmpty)
                            'Kedaluwarsa ${token.kedaluwarsa}',
                        ].join(' • '),
                        style: sub),
                    const SizedBox(height: 10),
                    SizedBox(
                      width: double.infinity,
                      child: CupertinoButton(
                        padding: const EdgeInsets.symmetric(vertical: 12),
                        color:
                            const Color(0xFFD63A55).withValues(alpha: 0.12),
                        borderRadius: BorderRadius.circular(14),
                        onPressed: _sibuk ? null : () => _cabut(token),
                        child: Text(
                            token.saatIni
                                ? 'Cabut & Keluar dari HP Ini'
                                : 'Cabut Token',
                            style: const TextStyle(
                                color: Color(0xFFD63A55),
                                fontWeight: FontWeight.w800)),
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        ),
      ),
    );
  }
}

class BackupPage extends StatefulWidget {
  const BackupPage({super.key});
  @override
  State<BackupPage> createState() => _BackupPageState();
}

class _BackupPageState extends State<BackupPage> {
  bool memuat = true, membuat = false;
  String? error;
  List<Map<String, dynamic>> backups = [];
  final Set<String> mengunduh = {};

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    setState(() {
      memuat = true;
      error = null;
    });
    try {
      final r = await ApiClient.get('/api/backups');
      final daftar = r is List ? r : _daftar(_peta(r)['data']);
      if (!mounted) return;
      setState(() {
        backups = [
          for (final b in daftar)
            if (b is Map) Map<String, dynamic>.from(b),
        ];
        memuat = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        memuat = false;
        error = 'Daftar backup gagal dimuat: $e';
      });
    }
  }

  Future<void> _buat() async {
    if (!hanyaOperasional) return;
    final yakin = await konfirmasi(
      context,
      'Buat backup sekarang?',
      'Database manifest saat ini dibackup di server. '
          'File backup bisa diunduh dari daftar di bawah.',
      labelYa: 'Buat Backup',
      merusak: false,
    );
    if (!yakin || !mounted) return;
    setState(() => membuat = true);
    // Kunci stabil untuk percobaan ini: retry setelah respons hilang
    // tidak membuat backup dobel; dilupakan setelah sukses supaya
    // backup berikutnya yang disengaja tetap bisa dibuat.
    final kunciIdem = kunciIdempotencyStabil('backup-buat', 'backup');
    try {
      final r = await ApiClient.post('/api/backup',
          {'idempotency_key': kunciIdem},
          idempotencyKey: kunciIdem);
      lupakanKunciIdempotency('backup-buat', 'backup');
      final data = r is Map ? _peta(r['data'] ?? r) : <String, dynamic>{};
      final nama = _teks(data['name']);
      await _muat();
      if (mounted) {
        _info(
            context,
            nama.isEmpty
                ? 'Backup database dibuat.'
                : 'Backup database dibuat: $nama');
      }
    } catch (e) {
      if (mounted) _info(context, 'Backup gagal dibuat: $e');
    } finally {
      if (mounted) setState(() => membuat = false);
    }
  }

  Future<void> _unduh(Map<String, dynamic> b) async {
    if (!hanyaOperasional && !hanyaOwner) return;
    if (hanyaOwner && b['encrypted'] != true) {
      _info(context, 'Backup lama tanpa enkripsi tidak dapat dibagikan dari aplikasi Owner.');
      return;
    }
    final nama = _teks(b['name'] ?? b['filename'] ?? b['file']);
    if (nama.isEmpty || mengunduh.contains(nama)) return;
    // File backup berisi SELURUH database (nama/WA peserta, pembayaran):
    // peringatkan sensitivitasnya sebelum dibagikan ke aplikasi lain.
    final partial = b['complete'] == false;
    final yakin = await konfirmasi(
      context,
      partial ? 'Unduh cadangan parsial?' : 'Unduh file backup?',
      (partial ? 'Cadangan ini tidak lengkap dan tidak boleh digunakan untuk pemulihan biasa. ' : '') +
          'File cadangan berisi data sensitif manifest. Simpan hanya di tempat aman dan jangan kirim ke orang/aplikasi yang tidak dipercaya.',
      labelYa: 'Ya, Unduh',
      merusak: false,
    );
    if (!yakin || !mounted) return;
    setState(() => mengunduh.add(nama));
    try {
      // Streaming ke file sementara: backup besar tidak dimuat penuh
      // ke RAM. Nama file disanitasi; satu salinan temp ditimpa tiap
      // unduhan (tidak menumpuk data sensitif di HP).
      final namaAman = nama.replaceAll(RegExp(r'[^A-Za-z0-9._-]'), '_');
      final berkas = File('${Directory.systemTemp.path}/$namaAman');
      final ukuran = await ApiClient.downloadKeFile(
          '/api/backups/${Uri.encodeComponent(nama)}/download', berkas);
      if (ukuran <= 0) {
        throw const ApiException('File backup dari server kosong.');
      }
      await SharePlus.instance.share(ShareParams(
        files: [
          XFile(berkas.path,
              name: nama, mimeType: 'application/octet-stream')
        ],
        text: 'Backup My Team Barokah: $nama',
      ));
    } catch (e) {
      if (mounted) _info(context, 'Unduh backup gagal: $e');
    } finally {
      if (mounted) setState(() => mengunduh.remove(nama));
    }
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      'Backup',
      'Cadangan harian dan status kelengkapan data',
      ListView.builder(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        itemCount: backups.length + 2,
        itemBuilder: (context, i) {
          if (i == 0) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Column(children: [
                if (hanyaOperasional) tombolUtama(
                    membuat ? 'Membuat backup…' : 'Buat Backup Sekarang',
                    membuat ? null : _buat),
                const SizedBox(height: 10),
                tombolUtama('Muat Ulang Daftar', memuat ? null : _muat,
                    warna: azure.withValues(alpha: 0.10), teks: ink),
                if (memuat)
                  Padding(
                    padding: const EdgeInsets.only(top: 14),
                    child: Text('Memuat daftar backup…', style: sub),
                  ),
                if (!memuat && error == null && !backups.any((b) {
                  final timestamp = int.tryParse('${b['modified_at_epoch'] ?? ''}');
                  return b['complete'] == true && timestamp != null &&
                      DateTime.fromMillisecondsSinceEpoch(timestamp * 1000).isAfter(DateTime.now().subtract(const Duration(hours: 36)));
                }))
                  Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Text('Cadangan lengkap dalam 36 jam belum terkonfirmasi. Hubungi pengelola.',
                        style: const TextStyle(color: goldText, fontSize: 12.5, fontWeight: FontWeight.w700)),
                  ),
                if (error != null)
                  Container(
                    width: double.infinity,
                    margin: const EdgeInsets.only(top: 14),
                    padding: const EdgeInsets.all(13),
                    decoration: BoxDecoration(
                      color: const Color(0xFFFFF3CD),
                      borderRadius: BorderRadius.circular(15),
                      border: Border.all(color: gold),
                    ),
                    child: Text(error!,
                        style: const TextStyle(
                            color: ink, fontSize: 12.5, height: 1.4)),
                  ),
              ]),
            );
          }
          if (i == backups.length + 1) {
            return Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                  backups.isEmpty && !memuat && error == null
                      ? 'Belum ada file backup di server.'
                      : 'Ketuk Unduh untuk menyimpan/membagikan file backup '
                          'ke HP atau aplikasi lain.',
                  style: sub),
            );
          }
          final b = backups[i - 1];
          final nama = _teks(b['name'] ?? b['filename'] ?? b['file']);
          final ukuran = _angka(b['size'] ?? b['size_bytes']);
          final dibuat = _tanggalId(b['created_at'] ?? b['modified_at']);
          return RepaintBoundary(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Glass(
                padding: const EdgeInsets.all(15),
                child: Row(children: [
                  const Icon(CupertinoIcons.cloud_upload_fill,
                      color: goldText, size: 26),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(nama.isEmpty ? 'Backup' : nama,
                              style: cardTitle,
                              overflow: TextOverflow.ellipsis),
                          Text(
                              [dibuat, ukuranFile(ukuran)]
                                  .where((e) => e.isNotEmpty && e != '-')
                                  .join(' • '),
                              style: sub),
                          Text(
                              b['complete'] == false
                                  ? 'Cadangan parsial • ${_angka(b['missing_files_count'])} media tidak tersedia'
                                  : b['complete'] == true
                                      ? 'Tercatat lengkap • validasi pemulihan tetap diperlukan'
                                      : 'Kelengkapan belum diketahui',
                              style: TextStyle(
                                  color: b['complete'] == true ? inkSoft : goldText,
                                  fontSize: 12,
                                  fontWeight: FontWeight.w700)),
                        ]),
                  ),
                  if (hanyaOperasional || (hanyaOwner && b['encrypted'] == true)) CupertinoButton(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 13, vertical: 9),
                    color: azure,
                    borderRadius: BorderRadius.circular(12),
                    onPressed:
                        mengunduh.contains(nama) ? null : () => _unduh(b),
                    child: Text(
                        mengunduh.contains(nama) ? 'Mengunduh…' : 'Unduh',
                        style: const TextStyle(
                            color: Colors.white,
                            fontWeight: FontWeight.w800,
                            fontSize: 12.5)),
                  ),
                ]),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Kelola penanda tangan invoice native:
/// GET/POST /api/invoice-signers, PUT/DELETE /api/invoice-signers/{id},
/// POST /api/invoice-signers/{id}/default.
class InvoiceSignersPage extends StatefulWidget {
  const InvoiceSignersPage({super.key});
  @override
  State<InvoiceSignersPage> createState() => _InvoiceSignersPageState();
}

class _InvoiceSignersPageState extends State<InvoiceSignersPage> {
  bool memuat = true;
  String? error;
  List<Map<String, dynamic>> signers = [];

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat() async {
    setState(() {
      memuat = true;
      error = null;
    });
    try {
      final r = await ApiClient.get('/api/invoice-signers');
      final daftar = r is List ? r : _daftar(_peta(r)['data']);
      if (!mounted) return;
      setState(() {
        signers = [
          for (final s in daftar)
            if (s is Map) Map<String, dynamic>.from(s),
        ];
        memuat = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        memuat = false;
        error = 'Daftar penanda tangan gagal dimuat: $e';
      });
    }
  }

  Future<void> _form([Map<String, dynamic>? s]) async {
    final nama = TextEditingController(text: _teks(s?['name']));
    var jadikanDefault = boolDariApi(s?['is_default']);
    Uint8List? ttdBytes;
    var ttdNama = 'tanda-tangan.png';
    var hapusTtd = false;
    final kirim = await showCupertinoModalPopup<bool>(
      context: context,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) => Container(
          padding: EdgeInsets.fromLTRB(
              20, 18, 20, 18 + MediaQuery.of(ctx).viewInsets.bottom),
          decoration: const BoxDecoration(
            color: Colors.white,
            borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
          ),
          child: SafeArea(
            top: false,
            child: Column(
                mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                      s == null
                          ? 'Tambah Penanda Tangan'
                          : 'Edit Penanda Tangan',
                      style: const TextStyle(
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                          color: ink)),
                  const SizedBox(height: 16),
                  kolomForm('Nama penanda tangan', nama,
                      placeholder: 'Nama yang tercetak di invoice'),
                  if (ttdBytes != null)
                    Container(
                      width: double.infinity,
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: Image.memory(ttdBytes!,
                          height: 72, fit: BoxFit.contain),
                    ),
                  if (ttdBytes == null &&
                      !hapusTtd &&
                      s != null &&
                      _teks(s['signature_url']).isNotEmpty)
                    Container(
                      width: double.infinity,
                      margin: const EdgeInsets.only(bottom: 12),
                      padding: const EdgeInsets.all(10),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF4F7FA),
                        borderRadius: BorderRadius.circular(14),
                        border: Border.all(color: lineSoft),
                      ),
                      child: gambarServer(_teks(s['signature_url']),
                          height: 72,
                          fit: BoxFit.contain,
                          cacheWidth: 360,
                          cadangan: const SizedBox(height: 44)),
                    ),
                  if (hapusTtd)
                    const Padding(
                      padding: EdgeInsets.only(bottom: 12),
                      child: Text('Gambar tanda tangan akan dihapus dari '
                          'server saat disimpan.',
                          style: TextStyle(color: Color(0xFFD63A55), fontSize: 12.5)),
                    ),
                  tombolUtama(
                    ttdBytes == null
                        ? (s == null ||
                                _teks(s['signature_url']).isEmpty ||
                                hapusTtd
                            ? 'Pilih Gambar Tanda Tangan PNG (opsional)'
                            : 'Ganti Gambar Tanda Tangan')
                        : 'Gambar Tanda Tangan Terpilih — Ketuk untuk Ganti',
                    () async {
                      // TANPA maxWidth/imageQuality: kompresi ulang
                      // image_picker mengubah PNG jadi JPEG dan
                      // transparansi tanda tangan hilang. Byte asli
                      // diupload apa adanya.
                      final berkas = await ImagePicker().pickImage(
                        source: ImageSource.gallery,
                      );
                      if (berkas == null) return;
                      final bytes = await berkas.readAsBytes();
                      if (bytes.length > 2 * 1024 * 1024) {
                        if (ctx.mounted) {
                          _info(ctx,
                              'Gambar tanda tangan maksimal 2 MB. Pilih gambar yang lebih kecil.');
                        }
                        return;
                      }
                      final png = bytes.length > 8 &&
                          bytes[0] == 0x89 && bytes[1] == 0x50 &&
                          bytes[2] == 0x4E && bytes[3] == 0x47;
                      if (!png && ctx.mounted) {
                        _info(ctx, 'Gambar bukan PNG: latar transparan '
                            'tidak terjaga. Disarankan PNG transparan agar '
                            'tanda tangan menyatu di invoice.');
                      }
                      setSheet(() {
                        ttdBytes = bytes;
                        ttdNama = berkas.name;
                        hapusTtd = false;
                      });
                    },
                    warna: azure.withValues(alpha: 0.10), teks: ink,
                  ),
                  if (ttdBytes != null ||
                      (s != null &&
                          _teks(s['signature_url']).isNotEmpty &&
                          !hapusTtd)) ...[
                    const SizedBox(height: 8),
                    tombolUtama('Hapus Gambar Tanda Tangan', () {
                      setSheet(() {
                        ttdBytes = null;
                        hapusTtd = true;
                      });
                    },
                        warna: const Color(0xFFD63A55).withValues(alpha: 0.12),
                        teks: const Color(0xFFD63A55)),
                  ],
                  const SizedBox(height: 14),
                  Row(children: [
                    const Expanded(
                      child: Text('Jadikan penanda tangan default',
                          style: TextStyle(
                              color: ink,
                              fontWeight: FontWeight.w700)),
                    ),
                    CupertinoSwitch(
                      value: jadikanDefault,
                      activeTrackColor: gold,
                      onChanged: (v) => setSheet(() => jadikanDefault = v),
                    ),
                  ]),
                  const SizedBox(height: 16),
                  tombolUtama('Simpan', () => Navigator.pop(ctx, true)),
                  const SizedBox(height: 8),
                  tombolUtama('Batal', () => Navigator.pop(ctx, false),
                      warna: azure.withValues(alpha: 0.10), teks: ink),
                ]),
          ),
        ),
      ),
    );
    if (kirim != true || !mounted) return;
    if (nama.text.trim().isEmpty) {
      _info(context, 'Nama penanda tangan wajib diisi.');
      return;
    }
    if (aksiSedangBerjalan('signer-simpan')) return;
    _aksiBerjalan.add('signer-simpan');
    // Kunci idempotency stabil per isi penuh (termasuk sidik gambar
    // TTD): retry setelah respons hilang tidak membuat signer dobel.
    final sidikSigner = <String, dynamic>{
      'id': s == null ? 0 : _angka(s['id']),
      'name': nama.text.trim(),
      'is_default': jadikanDefault,
      'remove_signature': hapusTtd,
      'signature': ttdBytes == null ? '' : sidikBytes(ttdBytes!),
      'filename': ttdBytes == null ? '' : ttdNama,
    };
    final kunciIdem =
        kunciIdempotencyStabil('signer-simpan', sidikSigner);
    Future<void> jadikanDefaultSigner(int id) async {
      final lingkup = 'signer-default-$id';
      final kunci = kunciIdempotencyStabil(lingkup, 'default');
      await ApiClient.post('/api/invoice-signers/$id/default',
          {'idempotency_key': kunci},
          idempotencyKey: kunci);
      lupakanKunciIdempotency(lingkup, 'default');
    }

    try {
      if (s == null && ttdBytes != null) {
        // Buat + upload TTD: multipart POST /api/invoice-signers.
        await ApiClient.uploadMultipart(
          '/api/invoice-signers',
          fields: {
            'name': nama.text.trim(),
            'is_default': jadikanDefault ? '1' : '0',
            'idempotency_key': kunciIdem,
          },
          fileField: 'signature',
          fileBytes: ttdBytes!,
          filename: ttdNama,
          idempotencyKey: kunciIdem,
        );
      } else if (s == null) {
        await ApiClient.post(
            '/api/invoice-signers',
            {
              'name': nama.text.trim(),
              'is_default': jadikanDefault,
              'idempotency_key': kunciIdem,
            },
            idempotencyKey: kunciIdem);
      } else if (ttdBytes != null) {
        // Edit + upload TTD: multipart POST dengan _method=PUT
        // (PHP tidak mem-parsing multipart pada PUT murni).
        await ApiClient.uploadMultipart(
          '/api/invoice-signers/${_angka(s['id'])}',
          fields: {
            '_method': 'PUT',
            'name': nama.text.trim(),
            'idempotency_key': kunciIdem,
          },
          fileField: 'signature',
          fileBytes: ttdBytes!,
          filename: ttdNama,
          idempotencyKey: kunciIdem,
        );
        if (jadikanDefault && !boolDariApi(s['is_default'])) {
          await jadikanDefaultSigner(_angka(s['id']));
        }
      } else {
        // Edit nama / hapus gambar TTD: PUT JSON (is_default lewat
        // endpoint default). remove_signature menghapus gambar TTD di server.
        await ApiClient.put(
            '/api/invoice-signers/${_angka(s['id'])}',
            {
              'name': nama.text.trim(),
              if (hapusTtd) 'remove_signature': true,
              'idempotency_key': kunciIdem,
            },
            idempotencyKey: kunciIdem);
        if (jadikanDefault && !boolDariApi(s['is_default'])) {
          await jadikanDefaultSigner(_angka(s['id']));
        }
      }
      lupakanKunciIdempotency('signer-simpan', sidikSigner);
      await _muat();
      if (mounted) _info(context, 'Penanda tangan tersimpan.');
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyimpan penanda tangan: $e');
    } finally {
      _aksiBerjalan.remove('signer-simpan');
    }
  }

  Future<void> _jadikanDefault(Map<String, dynamic> s) async {
    if (aksiSedangBerjalan('signer-default-${_angka(s['id'])}')) return;
    _aksiBerjalan.add('signer-default-${_angka(s['id'])}');
    try {
      final lingkup = 'signer-default-${_angka(s['id'])}';
      final kunci = kunciIdempotencyStabil(lingkup, 'default');
      await ApiClient.post('/api/invoice-signers/${_angka(s['id'])}/default',
          {'idempotency_key': kunci},
          idempotencyKey: kunci);
      lupakanKunciIdempotency(lingkup, 'default');
      await _muat();
      if (mounted) {
        _info(context, '${_teks(s['name'])} sekarang penanda tangan default.');
      }
    } catch (e) {
      if (mounted) _info(context, 'Gagal menjadikan default: $e');
    } finally {
      _aksiBerjalan.remove('signer-default-${_angka(s['id'])}');
    }
  }

  Future<void> _hapus(Map<String, dynamic> s) async {
    final yakin = await konfirmasi(
      context,
      'Hapus penanda tangan ini?',
      'Profil "${_teks(s['name'])}" dihapus dari daftar penanda tangan '
          'invoice. Invoice yang sudah terbit tidak berubah.',
      labelYa: 'Hapus Penanda Tangan',
    );
    if (!yakin || !mounted) return;
    if (aksiSedangBerjalan('signer-hapus-${_angka(s['id'])}')) return;
    _aksiBerjalan.add('signer-hapus-${_angka(s['id'])}');
    try {
      await hapusDenganIdempotency('/api/invoice-signers/${_angka(s['id'])}');
      await _muat();
      if (mounted) _info(context, 'Penanda tangan terhapus.');
    } catch (e) {
      if (mounted) _info(context, 'Gagal menghapus penanda tangan: $e');
    } finally {
      _aksiBerjalan.remove('signer-hapus-${_angka(s['id'])}');
    }
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      'Penanda Tangan Invoice',
      'Profil nama & tanda tangan untuk invoice peserta',
      ListView.builder(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        itemCount: signers.length + 2,
        itemBuilder: (context, i) {
          if (i == 0) {
            return Padding(
              padding: const EdgeInsets.only(bottom: 14),
              child: Column(children: [
                tombolUtama('Tambah Penanda Tangan', () => _form()),
                if (memuat)
                  Padding(
                    padding: const EdgeInsets.only(top: 14),
                    child: Text('Memuat penanda tangan…', style: sub),
                  ),
                if (error != null)
                  Container(
                    width: double.infinity,
                    margin: const EdgeInsets.only(top: 14),
                    padding: const EdgeInsets.all(13),
                    decoration: BoxDecoration(
                      color: const Color(0xFFFFF3CD),
                      borderRadius: BorderRadius.circular(15),
                      border: Border.all(color: gold),
                    ),
                    child: Text(error!,
                        style: const TextStyle(
                            color: ink, fontSize: 12.5, height: 1.4)),
                  ),
              ]),
            );
          }
          if (i == signers.length + 1) {
            return Text(
                signers.isEmpty && !memuat && error == null
                    ? 'Belum ada penanda tangan. Tambahkan profil pertama.'
                    : 'Penanda tangan default dipakai untuk invoice baru.',
                style: sub);
          }
          final s = signers[i - 1];
          final isDefault = boolDariApi(s['is_default']);
          final ttd = _teks(s['signature_url']);
          return RepaintBoundary(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 10),
              child: Glass(
                padding: const EdgeInsets.all(15),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Row(children: [
                        if (ttd.isNotEmpty) ...[
                          ClipRRect(
                            borderRadius: BorderRadius.circular(10),
                            child: Container(
                              color: Colors.white,
                              padding: const EdgeInsets.all(4),
                              child: gambarServer(ttd,
                                  width: 64,
                                  height: 40,
                                  cacheWidth: 192,
                                  fit: BoxFit.contain,
                                  cadangan: const Icon(
                                      CupertinoIcons.signature,
                                      color: navy,
                                      size: 24)),
                            ),
                          ),
                          const SizedBox(width: 12),
                        ],
                        Expanded(
                          child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(_teks(s['name']), style: cardTitle),
                                Text(
                                    isDefault
                                        ? 'Penanda tangan default'
                                        : 'Penanda tangan cadangan',
                                    style: sub),
                              ]),
                        ),
                        if (isDefault)
                          Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 9, vertical: 4),
                            decoration: BoxDecoration(
                              gradient: const LinearGradient(
                                  colors: [Color(0xFFFFE29A), gold]),
                              borderRadius: BorderRadius.circular(99),
                            ),
                            child: const Text('DEFAULT',
                                style: TextStyle(
                                    color: navy,
                                    fontSize: 10.5,
                                    fontWeight: FontWeight.w800)),
                          ),
                      ]),
                      const SizedBox(height: 11),
                      Row(children: [
                        Expanded(
                          child: CupertinoButton(
                            padding: const EdgeInsets.symmetric(vertical: 14),
                            color: azure.withValues(alpha: 0.10),
                            borderRadius: BorderRadius.circular(12),
                            onPressed: () => _form(s),
                            child: const Text('Edit',
                                style: TextStyle(
                                    color: ink,
                                    fontWeight: FontWeight.w800,
                                    fontSize: 12.5)),
                          ),
                        ),
                        if (!isDefault) ...[
                          const SizedBox(width: 8),
                          Expanded(
                            child: CupertinoButton(
                              padding: const EdgeInsets.symmetric(vertical: 14),
                              color: azure,
                              borderRadius: BorderRadius.circular(12),
                              onPressed: () => _jadikanDefault(s),
                              child: const Text('Jadikan Default',
                                  style: TextStyle(
                                      color: Colors.white,
                                      fontWeight: FontWeight.w800,
                                      fontSize: 12.5)),
                            ),
                          ),
                        ],
                        const SizedBox(width: 8),
                        Expanded(
                          child: CupertinoButton(
                            padding: const EdgeInsets.symmetric(vertical: 14),
                            color: const Color(0xFFD63A55)
                                .withValues(alpha: 0.85),
                            borderRadius: BorderRadius.circular(12),
                            onPressed: () => _hapus(s),
                            child: const Text('Hapus',
                                style: TextStyle(
                                    color: Colors.white,
                                    fontWeight: FontWeight.w800,
                                    fontSize: 12.5)),
                          ),
                        ),
                      ]),
                    ]),
              ),
            ),
          );
        },
      ),
    );
  }
}

/// Audit log native: GET /api/audit-log dengan pencarian lokal.
class AuditLogPage extends StatefulWidget {
  const AuditLogPage({super.key});
  @override
  State<AuditLogPage> createState() => _AuditLogPageState();
}

class _AuditLogPageState extends State<AuditLogPage> {
  bool memuat = true, memuatLagi = false;
  String? error;
  String cari = '';
  List<Map<String, dynamic>> logs = [];
  // Paginasi server: meta.current_page/last_page/total, 50 per halaman.
  int halaman = 0, halamanTerakhir = 1, totalLog = 0;

  @override
  void initState() {
    super.initState();
    _muat();
  }

  Future<void> _muat({bool tambah = false}) async {
    if (tambah && (memuatLagi || halaman >= halamanTerakhir)) return;
    setState(() {
      if (tambah) {
        memuatLagi = true;
      } else {
        memuat = true;
      }
      error = null;
    });
    try {
      final tujuan = tambah ? halaman + 1 : 1;
      final r =
          await ApiClient.get('/api/audit-log?page=$tujuan&per_page=50');
      final daftar = r is List ? r : _daftar(_peta(r)['data']);
      final meta = _peta(_peta(r)['meta']);
      if (!mounted) return;
      setState(() {
        final baru = [
          for (final l in daftar)
            if (l is Map) Map<String, dynamic>.from(l),
        ];
        logs = tambah ? [...logs, ...baru] : baru;
        halaman = _angka(meta['current_page']) > 0
            ? _angka(meta['current_page'])
            : tujuan;
        halamanTerakhir = _angka(meta['last_page']) > 0
            ? _angka(meta['last_page'])
            : halaman;
        totalLog = _angka(meta['total']);
        memuat = false;
        memuatLagi = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        memuat = false;
        memuatLagi = false;
        error = 'Audit log gagal dimuat: $e';
      });
    }
  }

  String _judul(Map<String, dynamic> l) {
    // Kontrak final: ringkasan aktivitas ada di field summary.
    final d = _teks(l['summary'] ?? l['description'] ?? l['message']);
    if (d.isNotEmpty) return d;
    return _teks(l['action'] ?? l['event'] ?? l['type']);
  }

  String _detail(Map<String, dynamic> l) {
    final bagian = <String>[
      _teks(l['action'] ?? l['event'] ?? l['type']),
      _teks(l['user_name'] ??
          l['admin_name'] ??
          _peta(l['user'])['name'] ??
          l['actor']),
      _tanggalId(l['created_at'] ?? l['time'] ?? l['timestamp']),
    ].where((e) => e.isNotEmpty).toList();
    return bagian.join(' • ');
  }

  @override
  Widget build(BuildContext context) {
    final tampil = logs
        .where((l) =>
            cari.isEmpty ||
            '${_judul(l)} ${_detail(l)}'
                .toLowerCase()
                .contains(cari.toLowerCase()))
        .toList();
    return halamanTurunan(
      context,
      'Audit Log',
      'Riwayat aktivitas admin di server',
      Column(children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: CupertinoSearchTextField(
            placeholder: 'Cari aktivitas, contoh: refund',
            style: const TextStyle(color: ink),
            backgroundColor: azure.withValues(alpha: 0.10),
            onChanged: (v) => setState(() => cari = v.trim()),
          ),
        ),
        if (memuat)
          Padding(
            padding: const EdgeInsets.only(bottom: 12),
            child: Text('Memuat audit log…', style: sub),
          ),
        if (error != null)
          Container(
            margin: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            padding: const EdgeInsets.all(13),
            decoration: BoxDecoration(
              color: const Color(0xFFFFF3CD),
              borderRadius: BorderRadius.circular(15),
              border: Border.all(color: gold),
            ),
            child: Column(children: [
              Text(error!,
                  style: const TextStyle(
                      color: ink, fontSize: 12.5, height: 1.4)),
              const SizedBox(height: 10),
              tombolUtama('Coba Lagi', _muat,
                  warna: azure.withValues(alpha: 0.10), teks: ink),
            ]),
          ),
        Expanded(
          child: tampil.isEmpty
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text(
                        memuat
                            ? 'Memuat…'
                            : 'Belum ada catatan audit yang cocok.',
                        style: sub,
                        textAlign: TextAlign.center),
                  ),
                )
              : ListView.builder(
                  padding: const EdgeInsets.fromLTRB(18, 0, 18, 40),
                  itemCount: tampil.length + 1,
                  itemBuilder: (context, i) {
                    if (i == tampil.length) {
                      return Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Column(children: [
                          Text(
                              'Halaman $halaman dari $halamanTerakhir'
                              '${totalLog > 0 ? ' • $totalLog catatan' : ''}'
                              '${cari.isEmpty ? '' : ' • pencarian menyaring catatan yang sudah dimuat'}',
                              style: sub,
                              textAlign: TextAlign.center),
                          if (halaman < halamanTerakhir) ...[
                            const SizedBox(height: 10),
                            tombolUtama(
                                memuatLagi
                                    ? 'Memuat halaman berikutnya…'
                                    : 'Muat Lebih Banyak',
                                memuatLagi
                                    ? null
                                    : () => _muat(tambah: true),
                                warna:
                                    azure.withValues(alpha: 0.10), teks: ink),
                          ],
                        ]),
                      );
                    }
                    final l = tampil[i];
                    return RepaintBoundary(
                      child: Padding(
                        padding: const EdgeInsets.only(bottom: 9),
                        child: Glass(
                          padding: const EdgeInsets.all(14),
                          child: Row(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                const Icon(CupertinoIcons.clock_fill,
                                    color: goldText, size: 20),
                                const SizedBox(width: 11),
                                Expanded(
                                  child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(_judul(l),
                                            style: const TextStyle(
                                                color: ink,
                                                fontSize: 13.5,
                                                height: 1.35,
                                                fontWeight: FontWeight.w600)),
                                        if (_detail(l).isNotEmpty)
                                          Padding(
                                            padding:
                                                const EdgeInsets.only(top: 3),
                                            child: Text(_detail(l), style: sub),
                                          ),
                                      ]),
                                ),
                              ]),
                        ),
                      ),
                    );
                  },
                ),
        ),
      ]),
    );
  }
}


/// Log error lokal (crash reporting tanpa layanan eksternal berbayar).
class LogErrorPage extends StatefulWidget {
  const LogErrorPage({super.key});
  @override
  State<LogErrorPage> createState() => _LogErrorPageState();
}
class _LogErrorPageState extends State<LogErrorPage> {
  List<String> logs = [];
  bool memuat = true;
  @override
  void initState() {
    super.initState();
    _muat();
  }
  Future<void> _muat() async {
    final hasil = await bacaLogErrorLokal();
    if (mounted) setState(() { logs = hasil; memuat = false; });
  }
  @override
  Widget build(BuildContext context) => halamanTurunan(
        context,
        'Log Error Aplikasi',
        'Tersimpan lokal di HP ini saja, maks 20 error terakhir',
        ListView.builder(
          padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
          itemCount: logs.length + 1,
          itemBuilder: (context, i) {
            if (i == 0) {
              return Padding(
                padding: const EdgeInsets.only(bottom: 14),
                child: Column(children: [
                  Row(children: [
                    Expanded(child: CupertinoButton(
                      color: azure, borderRadius: BorderRadius.circular(14),
                      padding: const EdgeInsets.symmetric(vertical: 11),
                      onPressed: logs.isEmpty
                          ? null
                          : () => bagikanTeksAman(
                              'Log error My Team Barokah:\n${logs.join('\n')}',
                              'log error'),
                      child: const Text('Bagikan Log',
                          style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
                    )),
                    const SizedBox(width: 8),
                    Expanded(child: CupertinoButton(
                      color: const Color(0xFFD63A55).withValues(alpha: 0.12),
                      borderRadius: BorderRadius.circular(14),
                      padding: const EdgeInsets.symmetric(vertical: 11),
                      onPressed: logs.isEmpty
                          ? null
                          : () async {
                              logErrorMemori.clear();
                              try {
                                await (await SharedPreferences.getInstance())
                                    .remove('log_error_lokal');
                              } catch (_) {}
                              await _muat();
                            },
                      child: const Text('Hapus Log',
                          style: TextStyle(color: Color(0xFFD63A55), fontWeight: FontWeight.w800)),
                    )),
                  ]),
                  if (memuat)
                    Padding(padding: const EdgeInsets.only(top: 14),
                        child: Text('Memuat log…', style: sub)),
                  if (!memuat && logs.isEmpty)
                    Padding(padding: const EdgeInsets.only(top: 14),
                        child: Text('Belum ada error tercatat. Aplikasi berjalan normal.',
                            style: sub)),
                ]),
              );
            }
            return Padding(
              padding: const EdgeInsets.only(bottom: 9),
              child: Glass(
                padding: const EdgeInsets.all(14),
                child: Text(logs[i - 1],
                    style: const TextStyle(color: ink, fontSize: 12, height: 1.4)),
              ),
            );
          },
        ),
      );
}

/// Ganti password native: POST /api/change-password.
class GantiPasswordPage extends StatefulWidget {
  const GantiPasswordPage({super.key});
  @override
  State<GantiPasswordPage> createState() => _GantiPasswordPageState();
}

class _GantiPasswordPageState extends State<GantiPasswordPage> {
  final sekarang = TextEditingController();
  final baru = TextEditingController();
  final konfirmasiBaru = TextEditingController();
  bool tampil = false, sibuk = false;

  @override
  void dispose() {
    sekarang.dispose();
    baru.dispose();
    konfirmasiBaru.dispose();
    super.dispose();
  }

  Future<void> _simpan() async {
    if (sekarang.text.isEmpty) {
      _info(context, 'Password saat ini wajib diisi.');
      return;
    }
    if (baru.text.length < 8) {
      _info(context, 'Password baru minimal 8 karakter.');
      return;
    }
    if (baru.text != konfirmasiBaru.text) {
      _info(context, 'Konfirmasi password baru tidak sama.');
      return;
    }
    final yakin = await konfirmasi(
      context,
      'Ganti password?',
      'Password akun Anda diganti sekarang. Setelah berhasil, Anda akan '
          'dikeluarkan dari aplikasi ini dan harus LOGIN ULANG dengan '
          'password baru. Sesi di HP lain juga mungkin diminta login ulang.',
      labelYa: 'Ya, Ganti Password',
      merusak: false,
    );
    if (!yakin || !mounted || sibuk) return;
    setState(() => sibuk = true);
    try {
      await ApiClient.post('/api/change-password', {
        'current_password': sekarang.text,
        'password': baru.text,
        'password_confirmation': konfirmasiBaru.text,
      });
    } catch (e) {
      if (mounted) {
        setState(() => sibuk = false);
        _info(context, 'Gagal mengganti password: $e');
      }
      return;
    }
    // Sukses: token lama tidak dipakai lagi, arahkan login ulang dengan jelas.
    await TokenStore.clear();
    await hapusCache();
    bersihkanStateSesi();
    if (!mounted) return;
    await showCupertinoDialog<void>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Password Berhasil Diganti'),
        content: const Text('Silakan login ulang dengan password baru Anda.'),
        actions: [
          CupertinoDialogAction(
            isDefaultAction: true,
            child: const Text('Login Ulang'),
            onPressed: () => Navigator.pop(ctx),
          ),
        ],
      ),
    );
    if (!mounted) return;
    Navigator.pushAndRemoveUntil(context,
        CupertinoPageRoute(builder: (_) => const LoginScreen()), (_) => false);
  }

  @override
  Widget build(BuildContext context) {
    return halamanTurunan(
      context,
      'Ganti Password',
      'Untuk akun yang sedang login',
      ListView(
        padding: const EdgeInsets.fromLTRB(18, 4, 18, 40),
        children: [
          Glass(
            child: Column(children: [
              kolomForm('Password saat ini', sekarang,
                  placeholder: 'Password yang dipakai login sekarang',
                  obscure: !tampil),
              kolomForm('Password baru', baru,
                  placeholder: 'Minimal 8 karakter', obscure: !tampil),
              kolomForm('Ulangi password baru', konfirmasiBaru,
                  placeholder: 'Ketik ulang password baru',
                  obscure: !tampil),
              Row(children: [
                const Expanded(
                  child: Text('Tampilkan password',
                      style: TextStyle(
                          color: ink, fontWeight: FontWeight.w700)),
                ),
                CupertinoSwitch(
                  value: tampil,
                  activeTrackColor: gold,
                  onChanged: (v) => setState(() => tampil = v),
                ),
              ]),
            ]),
          ),
          const SizedBox(height: 16),
          tombolUtama(sibuk ? 'Mengganti password…' : 'Ganti Password',
              sibuk ? null : _simpan),
        ],
      ),
    );
  }
}
