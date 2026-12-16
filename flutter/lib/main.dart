import 'dart:async';
import 'dart:convert';
import 'dart:io' show SocketException;
import 'dart:math' as math;
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

// Barokah Manifest — Flutter, iOS-style glassmorphism premium.
// Role: Admin saja. Bahasa Indonesia. Aksen Vivid Azure #00AAFF.
const azure = Color(0xFF00AAFF);
const azureDeep = Color(0xFF0077CC);
const navy = Color(0xFF06283D);
const gold = Color(0xFFFFBC11);
// Kombinasi warna artistik (aurora art) di atas dasar biru glass premium.
const artPink = Color(0xFFFF6EC7);
const artViolet = Color(0xFF7C5DFA);
const artCoral = Color(0xFFFF8A65);
const artTeal = Color(0xFF2EE6A8);
const artCyan = Color(0xFF00E5FF);
const auroraGradient = LinearGradient(
  begin: Alignment.topLeft, end: Alignment.bottomRight,
  colors: [artCyan, azure, artViolet, artPink, artCoral, gold, artTeal]);

void main() => runApp(const BarokahManifestApp());

class BarokahManifestApp extends StatelessWidget {
  const BarokahManifestApp({super.key});
  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      title: 'Barokah Manifest',
      debugShowCheckedModeBanner: false,
      theme: ThemeData(
        useMaterial3: true,
        fontFamily: 'Poppins',
        colorScheme: ColorScheme.fromSeed(seedColor: azure, brightness: Brightness.dark),
        scaffoldBackgroundColor: navy,
      ),
      navigatorKey: navigatorKey,
      home: const LoginScreen(),
    );
  }
}

/// Kunci navigasi global: dipakai untuk memaksa kembali ke login
/// saat server menjawab 401 (token kedaluwarsa/dicabut) dari layar mana pun.
final navigatorKey = GlobalKey<NavigatorState>();

/// Peringatan degradasi: endpoint non-kritis yang gagal dimuat.
/// Ditampilkan sebagai banner jujur, bukan menggagalkan seluruh aplikasi.
final livePeringatan = <String>[];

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
  const ApiException(this.message, {this.statusCode, this.jaringan = false});
  bool get unauthorized => statusCode == 401;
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
/// 401 global: hapus token lokal dan kembali ke layar login.
Future<void> paksaKeLogin() async {
  await TokenStore.clear();
  try {
    await (await SharedPreferences.getInstance()).remove('cache_data_v1');
  } catch (_) {}
  liveTrips.clear(); livePeserta.clear(); liveReminder.clear();
  liveNotifikasi.clear(); liveKonten.clear(); liveIde.clear();
  liveInvoiceSettings = {}; invoiceSettingsDimuat = false;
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
/// POST /api/logout, GET /api/trips, GET /api/trips/{id}/participants,
/// POST /api/participants/{id}/payments, POST /api/participants/{id}/check-in,
/// GET /api/participants/{id}/invoice, GET/PUT /api/invoice-settings,
/// GET/PUT /api/trips/{id}/seat-map, PUT/DELETE .../seat-map/seats/{no},
/// POST .../seat-map/swap, POST .../seat-map/auto-fill,
/// POST /api/participants/{id}/seats, GET /api/reminders,
/// GET /api/reports/lead-sources, POST /api/import, POST /api/backup,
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
  static String _pesanError(http.Response r) {
    try {
      final body = jsonDecode(r.body);
      if (body is Map) {
        if (body['message'] != null) return body['message'].toString();
        final errors = body['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final pertama = errors.values.first;
          if (pertama is List && pertama.isNotEmpty) return pertama.first.toString();
        }
      }
    } catch (_) {}
    return 'Server menjawab ${r.statusCode}. Coba lagi nanti.';
  }
  static Future<dynamic> _kirim(String method, String path,
      [Map<String, dynamic>? body]) async {
    http.Response r;
    try {
      final headers = await _headers();
      final uri = _uri(path);
      r = await switch (method) {
        'PUT' => http.put(uri, headers: headers, body: jsonEncode(body ?? {})),
        'DELETE' => http.delete(uri, headers: headers),
        'POST' => http.post(uri, headers: headers, body: jsonEncode(body ?? {})),
        _ => http.get(uri, headers: headers),
      }.timeout(_timeout);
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
      final e = ApiException(pesan, statusCode: r.statusCode);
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
  static Future<dynamic> get(String path) => _kirim('GET', path);
  static Future<dynamic> put(String path, Map<String, dynamic> body) =>
      _kirim('PUT', path, body);
  static Future<dynamic> post(String path, Map<String, dynamic> body) =>
      _kirim('POST', path, body);
  static Future<dynamic> delete(String path) => _kirim('DELETE', path);

  /// Logout: revoke token di server (best effort), lalu hapus token lokal.
  static Future<void> logout() async {
    try {
      await post('/api/logout', {});
    } catch (_) {
      // Token lokal tetap dihapus walau server tak terjangkau.
    }
    await TokenStore.clear();
  }
}

// ---------- Model data asli dari API server live ----------
class Trip {
  final int id;
  final String nama, tanggal, tujuan;
  final int harga, kuota, terisi, uangMasuk;
  final String? photoUrl; // foto event/trip dari server (photo_url API)
  final DateTime? berangkat; // departure_date asli, untuk hitung H-x
  const Trip(this.nama, this.tanggal, this.tujuan, this.harga, this.kuota, this.terisi, this.uangMasuk, {this.id = 0, this.photoUrl, this.berangkat});
  int get sisa => kuota - terisi;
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
class NotifikasiAdmin {
  final int id;
  final String jenis, judul, isi, waktu; // peserta_baru | pembayaran | reminder_h5
  bool dibaca;
  NotifikasiAdmin(this.jenis, this.judul, this.isi, this.waktu, {this.id = 0, this.dibaca = false});
  String get label => jenis == 'peserta_baru'
      ? 'Peserta Baru'
      : (jenis == 'pembayaran' ? 'Pembayaran Masuk' : 'Reminder H-5');
  IconData get ikon => jenis == 'peserta_baru'
      ? CupertinoIcons.person_add_solid
      : (jenis == 'pembayaran'
          ? CupertinoIcons.money_dollar_circle_fill
          : CupertinoIcons.bell_fill);
  Color get warna => jenis == 'peserta_baru'
      ? artTeal
      : (jenis == 'pembayaran' ? gold : const Color(0xFFFF7A90));
}
final liveNotifikasi = <NotifikasiAdmin>[];
int get notifikasiBelumDibaca => liveNotifikasi.where((n) => !n.dibaca).length;
class Peserta {
  final int id, tripId;
  final String nama, wa, titik, sumber, tripNama, tripTanggal;
  final int jumlah, dibayar, total;
  final String invoiceText, billingLink;
  final String statusServer; // status API: Belum DP|Sudah DP|Lunas|Refund
  final bool refund;
  final String invoiceNumber, invoiceIssuedBy, invoiceSignerName, invoiceSignatureUrl;
  final DateTime? berangkat;
  bool checkIn;
  List<int> kursi = [];
  List<CatatanPeserta> catatan;
  Peserta(this.nama, this.wa, this.titik, this.sumber, this.jumlah, this.dibayar, this.total,
      {this.id = 0, this.tripId = 0, this.tripNama = '', this.tripTanggal = '',
       this.invoiceText = '', this.billingLink = '', this.checkIn = false,
       this.statusServer = '', this.refund = false,
       this.invoiceNumber = '', this.invoiceIssuedBy = '',
       this.invoiceSignerName = '', this.invoiceSignatureUrl = '',
       this.berangkat,
       List<int>? kursi, List<CatatanPeserta>? catatan})
      : kursi = kursi ?? [], catatan = catatan ?? [];
  int get catatanPenting => catatan.where((c) => c.penting).length;
  String get status => refund
      ? 'Refund'
      : (statusServer.isNotEmpty
          ? statusServer
          : (dibayar <= 0 ? 'Belum DP' : (dibayar >= total ? 'Lunas' : 'Sudah DP')));
  Color get statusColor => status == 'Lunas'
      ? const Color(0xFF2EE6A8)
      : (status == 'Sudah DP'
          ? gold
          : (status == 'Refund' ? const Color(0xFFB0BEC5) : const Color(0xFFFF7A90)));
  int get sisaBayar => refund ? 0 : (total - dibayar < 0 ? 0 : total - dibayar);
  /// Hari menuju keberangkatan dari tanggal asli (negatif = sudah lewat).
  int? get hariKeBerangkat {
    final d = berangkat;
    if (d == null) return null;
    final now = DateTime.now();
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

int _angka(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;
String _teks(dynamic v) => (v ?? '').toString();
String _tanggalId(dynamic v) {
  final d = DateTime.tryParse(_teks(v));
  if (d == null) return _teks(v);
  const bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  return '${d.day} ${bulan[d.month - 1]} ${d.year}';
}
Peserta _pesertaDariApi(Map<String, dynamic> j,
    {String tripNama = '', String tripTanggal = '', DateTime? berangkat}) {
  final catatan = <CatatanPeserta>[
    for (final n in (j['notes'] as List? ?? const []))
      if (n is Map) CatatanPeserta(_teks(n['body']), id: _angka(n['id']), penting: n['is_important'] == true),
  ]..sort((a, b) => (b.penting ? 1 : 0).compareTo(a.penting ? 1 : 0));
  final statusServer = _teks(j['status']);
  return Peserta(
    _teks(j['name']), _teks(j['whatsapp']), _teks(j['meeting_point']),
    _teks(j['lead_source']).isEmpty ? 'Lainnya' : _teks(j['lead_source']),
    _angka(j['pax']), _angka(j['total_paid']), _angka(j['total_due']),
    id: _angka(j['id']), tripId: _angka(j['trip_id']),
    tripNama: tripNama, tripTanggal: tripTanggal, berangkat: berangkat,
    invoiceText: _teks(j['invoice_text']), billingLink: _teks(j['billing_link']),
    statusServer: statusServer,
    refund: statusServer == 'Refund' || _teks(j['booking_status']) == 'refund',
    invoiceNumber: _teks(j['invoice_number']),
    invoiceIssuedBy: _teks(j['invoice_issued_by']),
    invoiceSignerName: _teks(j['invoice_signer_name']),
    invoiceSignatureUrl: _teks(j['invoice_signature_url']),
    checkIn: j['checked_in_at'] != null,
    kursi: [for (final k in (j['seat_numbers'] as List? ?? const [])) _angka(k)],
    catatan: catatan,
  );
}

Map<String, dynamic> _peta(dynamic v) =>
    v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};
List<dynamic> _daftar(dynamic v) => v is List ? v : const [];

/// Terapkan snapshot JSON (dari server atau cache terakhir) ke state live.
void _terapkanSnapshot(Map<String, dynamic> snap) {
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
        dibaca: raw['is_unread'] != true,
      ),
  ];
  // Reminder: days_left/bucket ASLI dari server; saring ulang di klien
  // (refund/lunas/>5 hari/sudah lewat tidak ditampilkan).
  var reminder = <ReminderItem>[
    for (final raw in _daftar(_peta(snap['reminder'])['data']))
      if (raw is Map && raw['participant'] is Map)
        ReminderItem(
          _pesertaDariApi(Map<String, dynamic>.from(raw['participant'] as Map),
              tripNama: _teks((raw['trip'] as Map?)?['name']),
              tripTanggal: _tanggalId((raw['trip'] as Map?)?['departure_date']),
              berangkat: DateTime.tryParse(_teks((raw['trip'] as Map?)?['departure_date']))),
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
      if (raw is Map) KontenLive(
        _teks(raw['title']), _teks(raw['platform']), _teks(raw['format']),
        _teks(raw['status_label']).isEmpty ? _teks(raw['status']) : _teks(raw['status_label']),
        DateTime.tryParse(_teks(raw['scheduled_at'] ?? raw['posted_at'])),
        id: _angka(raw['id']), views: _angka(raw['views']),
        engagement: _angka(raw['engagement']), followerBaru: _angka(raw['new_followers']),
      ),
  ];
  final ide = <IdeLive>[
    for (final raw in _daftar(_peta(snap['ide'])['data']))
      if (raw is Map) IdeLive(
        _teks(raw['title']),
        _teks(raw['type_label']).isEmpty ? _teks(raw['type']) : _teks(raw['type_label']),
        _teks(raw['category']),
        _teks(raw['description']).isNotEmpty ? _teks(raw['description']) : _teks(raw['audio_name']),
        id: _angka(raw['id']), dipakai: _teks(raw['status']) == 'dipakai',
      ),
  ];
  final inv = _peta(_peta(snap['invoice'])['data']);
  if (inv.isNotEmpty) {
    liveInvoiceSettings = {
      for (final e in inv.entries) e.key: _teks(e.value),
    };
    invoiceSettingsDimuat = true;
  }
  liveTrips..clear()..addAll(trips);
  livePeserta..clear()..addAll(peserta);
  liveReminder..clear()..addAll(reminder);
  liveNotifikasi..clear()..addAll(notifikasi);
  liveKonten..clear()..addAll(konten);
  liveIde..clear()..addAll(ide);
  liveMarketingReport = _peta(snap['report']);
}

/// Cache snapshot data terakhir (tanpa token/password) agar aplikasi
/// tetap menampilkan data terakhir saat server tak terjangkau.
const _cacheKey = 'cache_data_v1';
Future<void> _simpanCache(Map<String, dynamic> snap) async {
  try {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(_cacheKey, jsonEncode(snap));
  } catch (_) {}
}
Future<Map<String, dynamic>?> _bacaCache() async {
  try {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(_cacheKey);
    if (raw == null || raw.isEmpty) return null;
    final decoded = jsonDecode(raw);
    return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
  } catch (_) {
    return null;
  }
}

/// Memuat data utama dari server secara PARALEL. Endpoint non-kritis yang
/// gagal tidak menggagalkan login: data bagian itu kosong/dihitung lokal
/// dan banner peringatan ditampilkan. Trip adalah endpoint kritis; bila
/// gagal karena jaringan dan ada cache, cache terakhir dipakai + banner.
Future<void> muatDataLive() async {
  livePeringatan.clear();
  dynamic tripsJson;
  try {
    tripsJson = await ApiClient.get('/api/trips');
  } on ApiException catch (e) {
    if (!e.unauthorized) {
      final cache = await _bacaCache();
      if (cache != null) {
        _terapkanSnapshot(cache);
        livePeringatan.add(
            'Server tidak terjangkau. Menampilkan data terakhir tersimpan'
            '${_teks(cache['waktu']).isEmpty ? '' : ' (${_teks(cache['waktu'])})'}. '
            'Tarik layar ke bawah untuk mencoba lagi.');
        return;
      }
    }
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
      livePeringatan.add('$label gagal dimuat: ${e.message}');
      return null;
    }
  }
  // Semua request lain jalan bersamaan, bukan sekuensial N+1.
  final hasil = await Future.wait<dynamic>([
    Future.wait<dynamic>([
      for (final id in tripIds)
        aman('Peserta trip #$id', ApiClient.get('/api/trips/$id/participants')),
    ]),
    aman('Notifikasi', ApiClient.get('/api/notifications')),
    aman('Reminder', ApiClient.get('/api/reminders')),
    aman('Konten marketing', ApiClient.get('/api/marketing/contents')),
    aman('Bank ide', ApiClient.get('/api/marketing/ideas')),
    aman('Laporan marketing', ApiClient.get('/api/marketing/report')),
    aman('Pengaturan invoice', ApiClient.get('/api/invoice-settings')),
  ]);
  final pesertaHasil = hasil[0] as List<dynamic>;
  final snap = <String, dynamic>{
    'waktu': _tanggalId(DateTime.now().toIso8601String()),
    'trips': tripsJson,
    'peserta': {
      for (var i = 0; i < tripIds.length; i++)
        if (pesertaHasil[i] != null) '${tripIds[i]}': pesertaHasil[i],
    },
    'notif': hasil[1],
    'reminder': hasil[2],
    'konten': hasil[3],
    'ide': hasil[4],
    'report': hasil[5],
    'invoice': hasil[6],
  };
  _terapkanSnapshot(snap);
  await _simpanCache(snap);
}

String rp(int v) => 'Rp${v.toString().replaceAllMapped(RegExp(r'(\d)(?=(\d{3})+$)'), (m) => '${m[1]}.')}';

// ---------- Komponen kaca (glassmorphism) ----------
class GlassBg extends StatelessWidget {
  final Widget child;
  const GlassBg({super.key, required this.child});
  @override
  Widget build(BuildContext context) => Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight,
              stops: [0, .34, .58, .82, 1],
              colors: [Color(0xFF00AAFF), Color(0xFF0086D6), Color(0xFF005F99), Color(0xFF06334F), Color(0xFF041E30)]),
        ),
        child: Stack(children: [
          const Positioned(top: -90, right: -60, child: _Orb(240, Color(0x59FFBC11))),
          const Positioned(top: 120, left: -130, child: _Orb(280, Color(0x47FF6EC7))),
          const Positioned(top: 340, right: -140, child: _Orb(300, Color(0x407C5DFA))),
          const Positioned(bottom: 180, left: -110, child: _Orb(260, Color(0x382EE6A8))),
          const Positioned(bottom: 40, right: -90, child: _Orb(240, Color(0x33FF8A65))),
          const Positioned(bottom: -70, left: 60, child: _Orb(210, Color(0x4700E5FF))),
          SafeArea(child: child),
        ]),
      );
}
class _Orb extends StatelessWidget {
  final double s; final Color c;
  const _Orb(this.s, this.c);
  @override
  Widget build(BuildContext context) => Container(width: s, height: s,
      decoration: BoxDecoration(shape: BoxShape.circle, color: c,
          boxShadow: [BoxShadow(color: c, blurRadius: 36, spreadRadius: 12)]));
}
/// Kartu "glass" pekat TANPA BackdropFilter blur: blur per kartu di
/// ListView berat untuk HP RAM 4GB. Tampilan kaca dipertahankan lewat
/// gradasi semi-pekat + border terang + bayangan ringan.
class Glass extends StatelessWidget {
  final Widget child; final EdgeInsets padding; final double radius;
  const Glass({super.key, required this.child, this.padding = const EdgeInsets.all(20), this.radius = 28});
  @override
  Widget build(BuildContext context) => RepaintBoundary(
        child: Container(
          padding: padding,
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              begin: Alignment.topLeft, end: Alignment.bottomRight,
              colors: [Color(0xE61B6FA8), Color(0xE6124E78), Color(0xE60B3A5C)],
            ),
            borderRadius: BorderRadius.circular(radius),
            border: Border.all(color: Colors.white.withValues(alpha: 0.38), width: 0.9),
            boxShadow: [
              BoxShadow(color: Colors.black.withValues(alpha: 0.22), blurRadius: 18, offset: const Offset(0, 10)),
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
      color: const Color(0xE65A4300),
      borderRadius: BorderRadius.circular(16),
      border: Border.all(color: gold),
    ),
    child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
      const Icon(CupertinoIcons.exclamationmark_triangle_fill, color: gold, size: 18),
      const SizedBox(width: 10),
      Expanded(child: Text(livePeringatan.join('\n'),
          style: const TextStyle(color: Colors.white, fontSize: 12.5, height: 1.4))),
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

TextStyle h1 = const TextStyle(fontSize: 32, fontWeight: FontWeight.w800, color: Colors.white, letterSpacing: -0.9, height: 1.08, shadows: [Shadow(color: Color(0x66001830), blurRadius: 22, offset: Offset(0, 3))]);
TextStyle sub = TextStyle(fontSize: 13.5, height: 1.45, color: Colors.white.withValues(alpha: 0.76));
TextStyle cardTitle = const TextStyle(fontSize: 16.5, fontWeight: FontWeight.w700, color: Colors.white, letterSpacing: -0.25);

Widget liveBadge() => Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 5),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [Color(0xFFFFE29A), gold]),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: Colors.white.withValues(alpha: 0.65)),
        boxShadow: [BoxShadow(color: gold.withValues(alpha: 0.35), blurRadius: 16, offset: const Offset(0, 6))],
      ),
      child: const Text('Data server live', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: navy)),
    );


// ---------- Login ----------
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}
class _LoginScreenState extends State<LoginScreen>
    with TickerProviderStateMixin {
  final username = TextEditingController(), pass = TextEditingController();
  bool sibuk = false;
  // Maskot bergerak: melayang idle + pandangannya mengikuti kursor/sentuhan.
  late final AnimationController _layang = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 3400))
    ..repeat(reverse: true);
  Offset _arah = Offset.zero;      // posisi pegas maskot
  Offset _target = Offset.zero;    // target kursor/jari
  Offset _vel = Offset.zero;       // kecepatan pegas
  final _maskotKey = GlobalKey();
  late final AnimationController _goyang = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 550));
  String? _overlay; // 'berangkat' | 'terkunci'
  bool _cekSesi = true;
  @override
  void initState() {
    super.initState();
    _autoLogin();
  }
  /// Auto-login: token tersimpan (secure storage, termasuk hasil migrasi
  /// plaintext lama) divalidasi ke GET /api/me. 401 -> tetap di login.
  Future<void> _autoLogin() async {
    try {
      final token = await TokenStore.read();
      if (token.isEmpty) return;
      await ApiClient.get('/api/me');
      await muatDataLive();
      if (!mounted) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (_) {
      // Token tidak valid / server tak terjangkau: tampilkan form login.
      // (401 sudah membersihkan token lewat handler global.)
    } finally {
      if (mounted) setState(() => _cekSesi = false);
    }
  }
  @override
  void dispose() { _layang.dispose(); _goyang.dispose(); super.dispose(); }
  void _ikuti(Offset posisi) {
    final box = _maskotKey.currentContext?.findRenderObject() as RenderBox?;
    if (box == null) return;
    final tengah = box.localToGlobal(Offset(box.size.width / 2, box.size.height * 0.34));
    final layar = MediaQuery.of(context).size;
    _target = Offset(
      ((posisi.dx - tengah.dx) / (layar.width / 2)).clamp(-1, 1),
      ((posisi.dy - tengah.dy) / (layar.height / 2)).clamp(-1, 1),
    );
  }
  Future<void> masuk() async {
    if (username.text.trim().isEmpty || pass.text.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(
          content: Text('Isi username dan password dulu ya.')));
      return;
    }
    setState(() => sibuk = true);
    try {
      final r = await ApiClient.post('/api/login', {
        'username': username.text.trim(),
        'password': pass.text,
        'device_name': 'Barokah Manifest Android',
      });
      final token = (r['token'] ?? '').toString();
      if (token.isEmpty) throw const ApiException('Server tidak memberi token login.');
      await TokenStore.write(token);
      await muatDataLive();
      if (!mounted) return;
      // Animasi Berangkat: maskot berangkat ke pantai/gunung.
      SystemSound.play(SystemSoundType.click);
      setState(() => _overlay = 'berangkat');
      await Future<void>.delayed(const Duration(milliseconds: 1550));
      if (!mounted) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      if (!mounted) return;
      final salahKredensial = e is ApiException && e.unauthorized;
      if (salahKredensial) {
        // Hanya password/username salah yang memicu animasi terkunci.
        setState(() => _overlay = 'terkunci');
        _goyang.forward(from: 0);
        for (var i = 0; i < 3; i++) {
          SystemSound.play(SystemSoundType.alert);
          HapticFeedback.heavyImpact();
          await Future<void>.delayed(const Duration(milliseconds: 260));
        }
        await Future<void>.delayed(const Duration(milliseconds: 700));
        if (!mounted) return;
        setState(() => _overlay = null);
      }
      if (!mounted) return;
      final pesan = e is ApiException
          ? (e.jaringan
              ? 'Login gagal: ${e.message}'
              : (e.unauthorized
                  ? 'Username atau password salah, coba lagi ya.'
                  : 'Login gagal: ${e.message}'))
          : 'Login gagal: $e';
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(pesan)));
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }
  Widget _overlayWidget() {
    if (_overlay == 'terkunci') {
      return Container(
        color: navy.withValues(alpha: 0.94),
        child: Center(child: Column(mainAxisSize: MainAxisSize.min, children: [
          SizedBox(width: 210, height: 210, child: Stack(alignment: Alignment.center, children: [
            Container(width: 208, height: 208,
              decoration: BoxDecoration(shape: BoxShape.circle,
                border: Border.all(color: const Color(0xFFDEE9F5).withValues(alpha: 0.45), width: 1.4))),
            Container(width: 172, height: 172,
              decoration: BoxDecoration(shape: BoxShape.circle,
                border: Border.all(color: const Color(0xFFDEE9F5).withValues(alpha: 0.28), width: 1.2))),
          AnimatedBuilder(
            animation: _goyang,
            builder: (_, child) => Transform.rotate(
                angle: math.sin(_goyang.value * math.pi * 6) * 0.12, child: child),
            child: Container(
              width: 128, height: 128,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(38),
                color: Colors.white.withValues(alpha: 0.12),
                border: Border.all(color: const Color(0xFFDEE9F5).withValues(alpha: 0.7)),
                boxShadow: [BoxShadow(color: const Color(0xFFC5D8EA).withValues(alpha: 0.4), blurRadius: 44)],
              ),
              child: const Icon(CupertinoIcons.lock_fill, size: 62, color: Color(0xFFEAF2FA)),
            ),
          ),
          ])),
          const SizedBox(height: 20),
          const Text('Terkunci!', style: TextStyle(fontSize: 34, fontWeight: FontWeight.w800, color: Colors.white)),
          const SizedBox(height: 6),
          Text('Username atau password salah, coba lagi ya.', style: sub),
        ])),
      );
    }
    // Berangkat: matahari, gunung, laut, maskot meluncur menyeberang.
    return Container(
      decoration: const BoxDecoration(gradient: LinearGradient(
          begin: Alignment.topCenter, end: Alignment.bottomCenter,
          colors: [Color(0xFF7ED6FF), Color(0xFF33BEFF), azure, azureDeep])),
      child: Stack(children: [
        const Positioned(top: 70, right: 44,
            child: Icon(CupertinoIcons.sun_max_fill, size: 84, color: Color(0xFFFFD34D))),
        const Positioned(bottom: 190, right: 10,
            child: Icon(Icons.landscape, size: 200, color: Color(0x40065A96))),
        const Positioned(bottom: 150, left: 20,
            child: Icon(Icons.landscape, size: 170, color: Color(0x6604466E))),
        for (var i = 0; i < 7; i++)
          Positioned(
            left: 24 + i * 48.0,
            bottom: 150 + math.sin(i / 6 * math.pi) * 120 + (i % 3) * 14,
            child: TweenAnimationBuilder<double>(
              tween: Tween(begin: 0, end: 1),
              duration: Duration(milliseconds: 700 + i * 130),
              curve: Curves.easeOut,
              builder: (_, v, child) => Opacity(
                  opacity: (v * (1 - v) * 4).clamp(0.0, 1.0),
                  child: Transform.scale(scale: 0.5 + v, child: child)),
              child: Text('✦', style: TextStyle(color: Colors.white,
                  fontSize: 13 + (i % 4) * 6,
                  shadows: const [Shadow(color: Colors.white, blurRadius: 14)])),
            ),
          ),
        const Positioned(bottom: 26, left: 0, right: 0,
            child: Icon(Icons.waves, size: 90, color: Color(0x99FFFFFF))),
        TweenAnimationBuilder<double>(
          tween: Tween(begin: -0.25, end: 0.72),
          duration: const Duration(milliseconds: 1500),
          curve: Curves.easeInOutCubic,
          builder: (_, v, child) => Positioned(
            left: MediaQuery.of(context).size.width * v,
            bottom: 120 + math.sin(v * math.pi) * 70,
            child: child!,
          ),
          child: Image.asset('assets/maskot-barokah.png', height: 190),
        ),
        const Positioned(bottom: 84, left: 0, right: 0,
            child: Text('Berangkat!', textAlign: TextAlign.center,
                style: TextStyle(fontSize: 38, fontWeight: FontWeight.w800, color: Colors.white))),
        Positioned(bottom: 52, left: 0, right: 0,
            child: Text('Login berhasil, menuju dashboard…', textAlign: TextAlign.center, style: sub)),
      ]),
    );
  }
  @override
  Widget build(BuildContext context) => Scaffold(
        body: Stack(children: [
          GlassBg(
          child: Stack(children: [
            Listener(
            onPointerMove: (e) => _ikuti(e.position),
            onPointerHover: (e) => _ikuti(e.position),
            child: SingleChildScrollView(
              padding: const EdgeInsets.fromLTRB(20, 18, 20, 28),
              child: Column(children: [
                // Panel pembuka: awan + maskot besar bergerak di latar
                // gradasi bersih — biru Vivid Azure glass premium ringan.
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.fromLTRB(24, 22, 24, 24),
                  decoration: BoxDecoration(
                    borderRadius: BorderRadius.circular(34),
                    gradient: const LinearGradient(
                      begin: Alignment.topLeft, end: Alignment.bottomRight,
                      colors: [Color(0xFF33BEFF), azure, Color(0xFF0077CC), Color(0xFF005F99)]),
                    boxShadow: [BoxShadow(color: Colors.black.withValues(alpha: 0.3),
                        blurRadius: 34, offset: const Offset(0, 18))],
                  ),
                  child: Stack(children: [
                    Positioned(top: 6, left: -34, child: _awan(170)),
                    Positioned(top: 54, right: -44, child: _awan(200)),
                    const Positioned(top: 34, left: 150,
                        child: Text('✦', style: TextStyle(color: Color(0xFFFFF3C4), fontSize: 20))),
                    const Positioned(top: 118, right: 42,
                        child: Text('✦', style: TextStyle(color: Color(0xFFFFF3C4), fontSize: 15))),
                    // Tanpa logo di dekat maskot (logo kecil hanya di header).
                    Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Center(child: AnimatedBuilder(
                        animation: _layang,
                        builder: (_, child) {
                          // Fisika pegas: maskot mengejar kursor dengan
                          // overshoot lembut, melayang + napas/squash halus.
                          _vel = (_vel + (_target - _arah) * 0.055) * 0.86;
                          _arah += _vel;
                          final layang = math.sin(_layang.value * math.pi) * -11;
                          final squash = 1 + math.sin(_layang.value * math.pi * 2 + 0.6) * 0.012;
                          return Transform.translate(
                            offset: Offset(_arah.dx * 20, _arah.dy * 11 + layang),
                            child: Transform.rotate(
                              angle: (_arah.dx * 7 + _vel.dx * 160) * math.pi / 180,
                              child: Transform.scale(
                                  scaleX: 2 - squash, scaleY: squash, child: child),
                            ),
                          );
                        },
                        child: Image.asset('assets/maskot-barokah.png',
                            key: _maskotKey, height: 252),
                      )),
                      const Text('Manifest, kursi, dan invoice dalam satu tempat.',
                          style: TextStyle(fontSize: 27, height: 1.16,
                              fontWeight: FontWeight.w800, color: Colors.white,
                              letterSpacing: -0.6)),
                      const SizedBox(height: 6),
                      Text('Geser jarimu — maskotnya ngikutin kamu.',
                          style: TextStyle(fontSize: 13.5, height: 1.45,
                              color: Colors.white.withValues(alpha: 0.9))),
                    ]),
                  ]),
                ),
                const SizedBox(height: 20),
                Text('Barokah Manifest', style: h1),
                Text('Manifest peserta • DP • Lunas • Tagih WA', style: sub),
                const SizedBox(height: 18),
                Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text('Log in', style: cardTitle),
                  const SizedBox(height: 4),
                  Text('Masuk sebagai admin Barokah Tour Indonesia.', style: sub),
                  const SizedBox(height: 14),
                  _field(username, 'Username', CupertinoIcons.person),
                  const SizedBox(height: 12),
                  _field(pass, 'Password', CupertinoIcons.lock, obscure: true),
                  const SizedBox(height: 18),
                  SizedBox(width: double.infinity, height: 52,
                    child: CupertinoButton(
                      color: azure, borderRadius: BorderRadius.circular(16),
                      onPressed: sibuk ? null : masuk,
                      child: Text(sibuk ? 'Memproses…' : 'Masuk sebagai Admin',
                          style: const TextStyle(fontWeight: FontWeight.w700, color: Colors.white)),
                    )),
                  const SizedBox(height: 10),
                  Text(_cekSesi
                          ? 'Terhubung ke manifest.barokahevent.com.\nMemeriksa sesi tersimpan…'
                          : 'Terhubung ke manifest.barokahevent.com.\nMasuk dengan akun admin Anda.',
                      textAlign: TextAlign.center, style: sub),
                ])),
              ]),
            ),
            ),
          ]),
          ),
          if (_overlay != null) Positioned.fill(child: _overlayWidget()),
        ]),
      );
  Widget _awan(double lebar) => Container(
        width: lebar, height: lebar * 0.3,
        decoration: BoxDecoration(
          color: Colors.white.withValues(alpha: 0.3),
          borderRadius: BorderRadius.circular(999)),
      );
  Widget _field(TextEditingController c, String label, IconData icon, {bool obscure = false}) =>
      CupertinoTextField(
        controller: c, obscureText: obscure, placeholder: label,
        placeholderStyle: TextStyle(color: Colors.white.withValues(alpha: 0.55)),
        style: const TextStyle(color: Colors.white),
        prefix: Padding(padding: const EdgeInsets.only(left: 12), child: Icon(icon, color: Colors.white70, size: 19)),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 15),
        decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: Colors.white.withValues(alpha: 0.25))),
      );
}

// ---------- Kerangka + navigasi kaca melayang ala iOS ----------
class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}
class _ShellState extends State<Shell> {
  int idx = 0;
  static const pages = [DashboardPage(), TripPage(), ManifestPage(), ReminderPage(), LainnyaPage()];
  static const items = [
    (CupertinoIcons.square_grid_2x2_fill, 'Beranda'),
    (CupertinoIcons.bus, 'Trip'),
    (CupertinoIcons.person_2_fill, 'Peserta'),
    (CupertinoIcons.bell_fill, 'Reminder'),
    (CupertinoIcons.ellipsis_circle_fill, 'Lainnya'),
  ];
  @override
  Widget build(BuildContext context) => Scaffold(
        body: GlassBg(child: Column(children: [
          bannerPeringatan(),
          Expanded(child: AnimatedSwitcher(
          duration: const Duration(milliseconds: 340),
          switchInCurve: Curves.easeOutCubic,
          switchOutCurve: Curves.easeInCubic,
          transitionBuilder: (child, anim) => FadeTransition(
            opacity: anim,
            child: SlideTransition(
              position: Tween<Offset>(begin: const Offset(0, 0.018), end: Offset.zero).animate(anim),
              child: child)),
          child: KeyedSubtree(key: ValueKey(idx), child: pages[idx]),
          )),
        ])),
        extendBody: true,
        bottomNavigationBar: Padding(
          padding: const EdgeInsets.fromLTRB(18, 0, 18, 18),
          child: Glass(
            radius: 30, padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 8),
            child: Row(mainAxisAlignment: MainAxisAlignment.spaceAround, children: [
              for (var i = 0; i < items.length; i++)
                GestureDetector(
                  onTap: () => setState(() => idx = i),
                  child: AnimatedContainer(
                    duration: const Duration(milliseconds: 320), curve: Curves.easeOutCubic,
                    padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
                    decoration: BoxDecoration(
                      gradient: idx == i
                          ? const LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight,
                              colors: [Color(0xFF33BEFF), azureDeep])
                          : null,
                      color: idx == i ? null : Colors.transparent,
                      borderRadius: BorderRadius.circular(22),
                      border: idx == i ? Border.all(color: Colors.white.withValues(alpha: 0.5)) : null,
                      boxShadow: idx == i
                          ? [BoxShadow(color: azure.withValues(alpha: 0.45), blurRadius: 18, offset: const Offset(0, 7))]
                          : null),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      Icon(items[i].$1, size: 21, color: Colors.white),
                      Text(items[i].$2, style: const TextStyle(fontSize: 10, color: Colors.white, fontWeight: FontWeight.w600)),
                    ]),
                  ),
                ),
            ]),
          ),
        ),
      );
}

Widget brandHeader(BuildContext context) => Padding(
      padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
      child: Row(children: [
        Image.asset('assets/logo-barokah.png', height: 26),
        const Spacer(),
        const _LoncengNotifikasi(),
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
          width: 42, height: 42,
          decoration: BoxDecoration(
            shape: BoxShape.circle,
            color: Colors.white.withValues(alpha: 0.16),
            border: Border.all(color: Colors.white.withValues(alpha: 0.42))),
          child: const Icon(CupertinoIcons.bell_fill, color: Colors.white, size: 19)),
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
    return refreshable(context, ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Halo, Admin', 'Ringkasan Barokah Tour Indonesia hari ini'),
      Padding(padding: const EdgeInsets.all(18), child: Glass(child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Uang masuk', style: sub),
          Text(rp(uang), style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, color: Colors.white)),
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
      Padding(padding: const EdgeInsets.fromLTRB(18, 16, 18, 0),
        child: GestureDetector(
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const MarketingPage())),
          child: Glass(child: Row(children: [
            const Icon(CupertinoIcons.speaker_2_fill, color: gold, size: 26),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Pengingat Posting', style: cardTitle),
              Text('Jadwal konten hari ini & yang terlewat ada di Digital Marketing. '
                  'KPI bulan ini target 20–25 konten.', style: sub),
            ])),
            const Icon(CupertinoIcons.chevron_right, color: Colors.white54, size: 18),
          ])))),
      Padding(padding: const EdgeInsets.fromLTRB(22, 22, 22, 8),
          child: Text('Keberangkatan terdekat', style: cardTitle)),
      if (liveTrips.isEmpty)
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: Glass(child: Text('Belum ada trip di server. Buat trip pertama dari web admin.', style: sub))),
      for (final t in liveTrips) Padding(
        padding: const EdgeInsets.fromLTRB(18, 0, 18, 12), child: TripCard(t)),
    ]), () { if (mounted) setState(() {}); });
  }
  Widget _stat(String label, String nilai, IconData icon) => Expanded(
        child: Glass(padding: const EdgeInsets.all(14), child: Column(children: [
          Icon(icon, color: gold, size: 22), const SizedBox(height: 6),
          Text(nilai, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: Colors.white)),
          Text(label, style: sub),
        ])));
}
class TripCard extends StatelessWidget {
  final Trip t;
  const TripCard(this.t, {super.key});
  @override
  Widget build(BuildContext context) => Glass(child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          // Foto event/trip; tanpa foto tampil banner aurora artistik.
          ClipRRect(
            borderRadius: BorderRadius.circular(18),
            child: t.photoUrl != null && t.photoUrl!.isNotEmpty
                ? Image.network(t.photoUrl!, height: 132, width: double.infinity,
                    fit: BoxFit.cover,
                    errorBuilder: (_, __, ___) => const _ArtBanner())
                : const _ArtBanner(),
          ),
          const SizedBox(height: 14),
          Row(children: [
            Expanded(child: Text(t.nama, style: cardTitle)),
            Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
              decoration: BoxDecoration(color: azure.withValues(alpha: 0.85), borderRadius: BorderRadius.circular(99)),
              child: Text(t.tanggal, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Colors.white))),
          ]),
          Text('${t.tujuan} • ${rp(t.harga)}/orang', style: sub),
          const SizedBox(height: 12),
          Container(height: 9, decoration: BoxDecoration(
              color: Colors.black.withValues(alpha: 0.24), borderRadius: BorderRadius.circular(99),
              border: Border.all(color: Colors.white.withValues(alpha: 0.16))),
            child: FractionallySizedBox(alignment: Alignment.centerLeft,
              widthFactor: t.kuota <= 0 ? 0 : (t.terisi / t.kuota).clamp(0, 1).toDouble(),
              child: Container(decoration: BoxDecoration(
                gradient: const LinearGradient(colors: [Color(0xFF2EE6A8), azure, gold]),
                borderRadius: BorderRadius.circular(99))))),
          const SizedBox(height: 8),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Text('Terisi ${t.terisi}/${t.kuota}', style: sub),
            Text('Sisa ${t.sisa} kursi', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
            Text(rp(t.uangMasuk), style: const TextStyle(color: Color(0xFF2EE6A8), fontWeight: FontWeight.w700, fontSize: 13)),
          ]),
          const SizedBox(height: 10),
          SizedBox(width: double.infinity, child: CupertinoButton(
            color: gold, borderRadius: BorderRadius.circular(14),
            padding: const EdgeInsets.symmetric(vertical: 9),
            onPressed: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => DenahPage(trip: t))),
            child: const Text('Denah Duduk', style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
        ]));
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
          const Center(child: Icon(CupertinoIcons.photo_fill, color: Colors.white, size: 40)),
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
                  onPressed: () => bukaWebAdmin(context),
                  child: const Text('Buat Trip Baru — Buka di Web Admin',
                      style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white)))));
            }
            return Padding(
                padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
                child: TripCard(liveTrips[i - 1]));
          },
        ),
        () { if (mounted) setState(() {}); },
      );
}

/// Buka web admin resmi (host terkunci) di browser eksternal.
Future<void> bukaWebAdmin(BuildContext context) async {
  final ok = await launchUrl(Uri.parse(ApiClient.defaultBaseUrl),
      mode: LaunchMode.externalApplication);
  if (!ok && context.mounted) {
    _info(context, 'Tidak bisa membuka web admin. Buka manual: ${ApiClient.defaultBaseUrl}');
  }
}

// ---------- Manifest peserta ----------
class ManifestPage extends StatefulWidget {
  const ManifestPage({super.key});
  @override
  State<ManifestPage> createState() => _ManifestPageState();
}
class _ManifestPageState extends State<ManifestPage> {
  String filter = 'Semua';
  @override
  Widget build(BuildContext context) {
    // Refund tidak tampil sebagai peserta aktif; hanya di filter Refund.
    final list = livePeserta.where((p) => filter == 'Refund'
        ? p.refund
        : (!p.refund && (filter == 'Semua' || p.status == filter))).toList();
    return refreshable(context, ListView.builder(
      physics: const AlwaysScrollableScrollPhysics(),
      padding: const EdgeInsets.only(bottom: 120),
      itemCount: list.length + 1,
      itemBuilder: (context, idx) {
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
                  padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
                  decoration: BoxDecoration(
                    color: filter == f ? azure : Colors.white.withValues(alpha: 0.14),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: Colors.white.withValues(alpha: 0.3))),
                  child: Text(f, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700))))),
        ])),
          ]);
        }
        final p = list[idx - 1];
        return RepaintBoundary(child: Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              CircleAvatar(backgroundColor: azure.withValues(alpha: 0.8),
                  child: Text(p.nama.trim().isEmpty ? '?' : p.nama.trim().split(' ').last[0], style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800))),
              const SizedBox(width: 12),
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(p.nama, style: cardTitle),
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
                  style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
              GestureDetector(
                onTap: () => _editCatatan(p),
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 6),
                  decoration: BoxDecoration(
                    color: Colors.white.withValues(alpha: 0.16),
                    borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: Colors.white.withValues(alpha: 0.35))),
                  child: const Row(mainAxisSize: MainAxisSize.min, children: [
                    Icon(CupertinoIcons.plus, size: 13, color: Colors.white),
                    SizedBox(width: 4),
                    Text('Tambah Catatan', style: TextStyle(fontSize: 11.5, color: Colors.white, fontWeight: FontWeight.w700)),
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
                        : Colors.white.withValues(alpha: 0.12),
                    border: Border.all(
                        color: c.penting ? gold : Colors.white.withValues(alpha: 0.28))),
                  child: Text('${c.penting ? '★ Penting • ' : ''}${c.isi}',
                      style: const TextStyle(color: Colors.white, fontSize: 12.5, height: 1.35)))),
            const SizedBox(height: 10),
            if (!p.refund) Row(children: [
              _aksi(CupertinoIcons.chat_bubble_fill, p.status == 'Lunas' ? 'Bukti Lunas' : 'Tagih WA',
                  () => _wa(p)),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.money_dollar_circle_fill, 'Catat Bayar',
                  () => _catatBayar(p)),
              const SizedBox(width: 8),
              _aksi(p.checkIn ? CupertinoIcons.checkmark_circle_fill : CupertinoIcons.circle,
                  p.checkIn ? 'Sudah naik' : 'Check-in',
                  () => _checkIn(p)),
            ]),
            const SizedBox(height: 8),
            if (!p.refund) Row(children: [
              _aksi(CupertinoIcons.bus, p.kursi.isEmpty
                  ? 'Pilih Kursi${p.dibayar <= 0 ? ' ⚠ Belum DP' : ''}'
                  : 'Kursi ${p.kursi.join(', ')} • Ganti', () async {
                await Navigator.push(context,
                    CupertinoPageRoute(builder: (_) => DenahPage(pilihUntuk: p)));
                if (mounted) setState(() {});
              }),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.eye_fill, 'Preview Invoice', () => _previewInvoice(p)),
              if (p.dibayar > 0) ...[
                const SizedBox(width: 8),
                _aksi(CupertinoIcons.doc_text_fill, 'Kirim Invoice WA', () => _invoiceWa(p)),
              ],
            ]),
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
            gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight,
                colors: [azure, navy]),
            borderRadius: BorderRadius.vertical(top: Radius.circular(28))),
          child: SafeArea(
            top: false,
            child: Column(mainAxisSize: MainAxisSize.min,
                crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(catatan == null ? 'Tambah Catatan' : 'Edit Catatan',
                  style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800, color: Colors.white)),
              Text(p.nama, style: sub),
              const SizedBox(height: 14),
              CupertinoTextField(
                controller: controller, maxLines: 3, autofocus: true,
                placeholder: 'Permintaan khusus / alergi / janji pelunasan tanggal berapa',
                style: const TextStyle(color: Colors.white),
                placeholderStyle: const TextStyle(color: Colors.white54),
                decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(14),
                  border: Border.all(color: Colors.white.withValues(alpha: 0.35)))),
              const SizedBox(height: 12),
              Row(children: [
                const Expanded(child: Text('Tandai penting',
                    style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700))),
                CupertinoSwitch(
                  value: penting,
                  activeTrackColor: gold,
                  onChanged: (v) => setSheet(() => penting = v)),
              ]),
              const SizedBox(height: 14),
              Row(children: [
                if (catatan != null) ...[
                  Expanded(child: CupertinoButton(
                    color: const Color(0xFFFF7A90).withValues(alpha: 0.85),
                    borderRadius: BorderRadius.circular(16),
                    onPressed: () async {
                      try {
                        if (catatan.id > 0) await ApiClient.delete('/api/notes/${catatan.id}');
                        await muatDataLive();
                      } catch (e) {
                        if (context.mounted) _info(context, 'Gagal menghapus catatan: $e');
                      }
                      if (mounted) setState(() {});
                      if (ctx.mounted) Navigator.pop(ctx);
                    },
                    child: const Text('Hapus', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
                  const SizedBox(width: 10),
                ],
                Expanded(child: CupertinoButton(
                  color: gold, borderRadius: BorderRadius.circular(16),
                  onPressed: () async {
                    final isi = controller.text.trim();
                    if (isi.isEmpty) return;
                    try {
                      final body = {'body': isi, 'is_important': penting};
                      if (catatan == null) {
                        await ApiClient.post('/api/participants/${p.id}/notes', body);
                      } else {
                        await ApiClient.put('/api/notes/${catatan.id}', body);
                      }
                      await muatDataLive();
                    } catch (e) {
                      if (context.mounted) _info(context, 'Gagal menyimpan catatan: $e');
                    }
                    if (mounted) setState(() {});
                    if (ctx.mounted) Navigator.pop(ctx);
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
  Future<void> _checkIn(Peserta p) async {
    try {
      await ApiClient.post('/api/participants/${p.id}/check-in', {'checked_in': !p.checkIn});
      await muatDataLive();
    } catch (e) {
      if (mounted) _info(context, 'Check-in gagal: $e');
    }
    if (mounted) setState(() {});
  }
  Future<void> _catatBayar(Peserta p) async {
    final c = TextEditingController();
    final nominal = await showCupertinoDialog<String>(context: context, builder: (ctx) => CupertinoAlertDialog(
      title: const Text('Catat Pembayaran'),
      content: Padding(padding: const EdgeInsets.only(top: 12), child: CupertinoTextField(
        controller: c, keyboardType: TextInputType.number, placeholder: 'Nominal rupiah, contoh 150000')),
      actions: [
        CupertinoDialogAction(child: const Text('Batal'), onPressed: () => Navigator.pop(ctx)),
        CupertinoDialogAction(isDefaultAction: true, child: const Text('Simpan'),
            onPressed: () => Navigator.pop(ctx, c.text)),
      ]));
    final amount = int.tryParse((nominal ?? '').replaceAll(RegExp(r'[^0-9]'), '')) ?? 0;
    if (amount <= 0) return;
    try {
      await ApiClient.post('/api/participants/${p.id}/payments', {'amount': amount, 'method': 'Transfer'});
      await muatDataLive();
    } catch (e) {
      if (mounted) _info(context, 'Catat pembayaran gagal: $e');
    }
    if (mounted) setState(() {});
  }
  Widget _aksi(IconData icon, String label, VoidCallback onTap) => Expanded(
        child: CupertinoButton(
          padding: const EdgeInsets.symmetric(vertical: 9),
          color: Colors.white.withValues(alpha: 0.16), borderRadius: BorderRadius.circular(14),
          onPressed: onTap,
          child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
            Icon(icon, size: 15, color: Colors.white), const SizedBox(width: 5),
            Flexible(child: Text(label, overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontSize: 12, color: Colors.white, fontWeight: FontWeight.w700))),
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
          gradient: LinearGradient(begin: Alignment.topLeft, end: Alignment.bottomRight,
              colors: [azure, navy]),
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
                      style: TextStyle(fontSize: 19, fontWeight: FontWeight.w800, color: Colors.white)),
                  Text(p.nama, style: sub),
                ])),
                CupertinoButton(
                  padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
                  color: Colors.white.withValues(alpha: 0.18),
                  borderRadius: BorderRadius.circular(99),
                  onPressed: () => Navigator.pop(ctx),
                  child: const Text('Tutup', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)),
                ),
              ]),
            ),
            Expanded(child: SingleChildScrollView(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: _InvoiceSheet.dariPengaturan(p: p, sisa: sisa < 0 ? 0 : sisa),
            )),
            Padding(
              padding: const EdgeInsets.fromLTRB(18, 12, 18, 18),
              child: Row(children: [
                Expanded(child: CupertinoButton(
                  color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(16),
                  onPressed: () { Navigator.pop(ctx); _invoiceWa(p); },
                  child: const Text('Kirim Invoice via WA',
                      style: TextStyle(color: Color(0xFF04351B), fontWeight: FontWeight.w800)),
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
    await launchUrl(Uri.parse('https://wa.me/${p.wa}?text=${Uri.encodeComponent(teksServer)}'),
        mode: LaunchMode.externalApplication);
  }
  Future<void> _wa(Peserta p) async {
    if (p.billingLink.isNotEmpty) {
      await launchUrl(Uri.parse(p.billingLink), mode: LaunchMode.externalApplication);
      return;
    }
    final teks = Uri.encodeComponent(p.status == 'Lunas'
        ? 'Halo ${p.nama}, pembayaran Anda sudah LUNAS. Terima kasih, sampai jumpa di titik kumpul ${p.titik}. — Barokah Tour Indonesia'
        : 'Halo ${p.nama}, mengingatkan pembayaran trip Anda: sudah dibayar ${rp(p.dibayar)} dari ${rp(p.total)}. Ditunggu pelunasannya ya. — Barokah Tour Indonesia');
    await launchUrl(Uri.parse('https://wa.me/${p.wa}?text=$teks'), mode: LaunchMode.externalApplication);
  }
}
void _info(BuildContext c, String pesan) => showCupertinoDialog(
      context: c,
      builder: (_) => CupertinoAlertDialog(
        title: const Text('Barokah Manifest'), content: Text(pesan),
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
    final hariIni = _tanggalId(DateTime.now().toIso8601String());
    return Container(
        padding: const EdgeInsets.fromLTRB(24, 26, 24, 22),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(18)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Center(child: Text('INVOICE',
              style: TextStyle(color: green, fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: 0.5))),
          const SizedBox(height: 14),
          if (!pengaturanTermuat)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              margin: const EdgeInsets.only(bottom: 12),
              decoration: BoxDecoration(
                  color: const Color(0xFFFFF3CD), borderRadius: BorderRadius.circular(10)),
              child: const Text(
                  'Pengaturan invoice belum termuat dari server. Kop, bank, dan '
                  'penanda tangan belum bisa ditampilkan — periksa koneksi lalu '
                  'tarik layar untuk refresh, atau buka Pengaturan Invoice.',
                  style: TextStyle(color: Color(0xFF664D03), fontSize: 12.5, height: 1.4)),
            ),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text(
              kop.isEmpty ? '(kop perusahaan belum termuat)' : kop.join('\n'),
              style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, height: 1.45))),
            Image.asset('assets/logo-barokah.png', width: 118),
          ]),
          const Divider(color: green, thickness: 1.5, height: 30),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text('Bill To\n$_tripLabel (${p.jumlah} pax) an ${p.nama}',
                style: const TextStyle(color: Color(0xFF111111), fontSize: 13, height: 1.45))),
            Text('Invoice No : ${p.invoiceNumber.isEmpty ? '—' : p.invoiceNumber}\n'
                'Invoice Date : $hariIni',
                textAlign: TextAlign.right,
                style: const TextStyle(color: green, fontSize: 13, fontWeight: FontWeight.w700, height: 1.5)),
          ]),
          const SizedBox(height: 16),
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 7),
            color: green,
            child: const Row(children: [
              Expanded(child: Text('Description', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5))),
              Text('Qty', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
              SizedBox(width: 34),
              Text('Amount', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 12.5)),
            ]),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
            child: Row(children: [
              Expanded(child: Text(_tripLabel,
                  style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5))),
              Text('${p.jumlah}', style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5)),
              const SizedBox(width: 34),
              Text(_fmt(p.total), style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5)),
            ]),
          ),
          const Divider(color: Color(0xFFE3F2EC)),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text(
              bankLine.isEmpty
                  ? 'Payment Instructions\n(rekening bank belum termuat dari server)'
                  : 'Payment Instructions\nSend to bank\n$bankLine'
                      '${bankAccountName.isEmpty ? '' : '\na.n $bankAccountName'}',
              style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, height: 1.5))),
            Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
              Text('Subtotal  Rp ${_fmt(p.total)}', style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, fontWeight: FontWeight.w700)),
              Text('Total  Rp ${_fmt(p.total)}', style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, fontWeight: FontWeight.w700)),
              Text('Paid  Rp ${_fmt(p.dibayar)}', style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5)),
              Text('Balance Due  Rp ${_fmt(sisa)}',
                  style: const TextStyle(color: green, fontSize: 13, fontWeight: FontWeight.w800)),
            ]),
          ]),
          const SizedBox(height: 18),
          Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Expanded(child: Text(terms.isEmpty ? 'Terms\n—' : 'Terms\n$terms',
              style: const TextStyle(color: Color(0xFF111111), fontSize: 12, height: 1.5))),
            Column(children: [
              if (p.invoiceSignatureUrl.isNotEmpty)
                Image.network(p.invoiceSignatureUrl, height: 52,
                    errorBuilder: (_, __, ___) => const SizedBox(height: 44))
              else
                const SizedBox(height: 44),
              Text(signerName.isEmpty ? '—' : signerName,
                  style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, fontWeight: FontWeight.w700)),
              if (issuedBy.isNotEmpty)
                Text('Dibuat oleh: $issuedBy',
                    style: const TextStyle(color: Color(0xFF555555), fontSize: 11)),
            ]),
          ]),
          const SizedBox(height: 10),
          const Align(alignment: Alignment.centerRight,
              child: Text('Page 1 of 1', style: TextStyle(color: Color(0xFF555555), fontSize: 11.5))),
        ]),
      );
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
      final r = await ApiClient.put('/api/invoice-settings', body);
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
          Text(label, style: const TextStyle(color: Colors.white,
              fontSize: 12.5, fontWeight: FontWeight.w700)),
          const SizedBox(height: 5),
          CupertinoTextField(controller: _c[key], maxLines: lines,
              onChanged: (_) => setState(() => _diedit = true),
              style: const TextStyle(color: Colors.white, fontSize: 14),
              decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: Colors.white.withValues(alpha: 0.3)))),
        ]));
  @override
  Widget build(BuildContext context) {
    final aktif = livePeserta.where((e) => !e.refund).toList();
    final contoh = aktif.isEmpty
        ? Peserta('Nama Peserta', '', '', '', 1, 0, 0)
        : aktif.first;
    final sisa = contoh.sisaBayar;
    return Scaffold(
      backgroundColor: navy,
      body: GlassBg(child: SafeArea(child: ListView(
        padding: const EdgeInsets.only(bottom: 40),
        children: [
          Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
            child: Row(children: [
              CupertinoButton(padding: EdgeInsets.zero,
                  onPressed: () => Navigator.pop(context),
                  child: const Icon(CupertinoIcons.chevron_back, color: Colors.white)),
              const Expanded(child: Text('Edit Invoice',
                  style: TextStyle(color: Colors.white, fontSize: 22,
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
                    color: const Color(0xE65A4300),
                    borderRadius: BorderRadius.circular(16),
                    border: Border.all(color: gold)),
                child: Text(_error!,
                    style: const TextStyle(color: Colors.white, fontSize: 12.5, height: 1.4)))),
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
                    style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
        ]))),
    );
  }
}

// ---------- Reminder H-5 ----------
// Badge H-x dan teks tagih dari days_left ASLI server (atau hitungan
// tanggal keberangkatan), bukan indeks daftar.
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
                  color: (dekat ? const Color(0xFFFF7A90) : gold).withValues(alpha: 0.25),
                  border: Border.all(color: dekat ? const Color(0xFFFF7A90) : gold)),
              child: Text(r.bucket,
                  style: TextStyle(fontWeight: FontWeight.w800,
                      color: dekat ? const Color(0xFFFF7A90) : gold))),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(p.nama, style: cardTitle),
              Text('${p.tripNama}${p.tripTanggal.isEmpty ? '' : ' • ${p.tripTanggal}'}\n'
                  'Sisa ${rp(p.sisaBayar)} • ${p.status}', style: sub),
            ])),
            CupertinoButton(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
              color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                if (r.billingLink.isNotEmpty) {
                  await launchUrl(Uri.parse(r.billingLink),
                      mode: LaunchMode.externalApplication);
                  return;
                }
                final teks = Uri.encodeComponent(
                    'Halo Kak ${p.nama}, kami dari Barokah Tour Indonesia. '
                    'Keberangkatan ${p.tripNama} tinggal ${r.daysLeft} hari lagi (${r.bucket})'
                    '${p.tripTanggal.isEmpty ? '' : ' pada ${p.tripTanggal}'}. '
                    'Mengingatkan sisa pembayaran ${rp(p.sisaBayar)}. '
                    'Mohon konfirmasi setelah transfer ya Kak. Terima kasih');
                await launchUrl(Uri.parse('https://wa.me/${p.wa}?text=$teks'),
                    mode: LaunchMode.externalApplication);
              },
              child: const Text('Tagih WA', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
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
  String judul = 'DENAH DUDUK', labelDashboard = 'DASHBOARD';
  String labelCoDriver = 'CO DRIVER', labelTl = 'TL', labelDriver = 'DRIVER';
  static const _presetKey = <String, String>{
    'Bus Besar 50': 'bus_besar', 'Bus Medium 33': 'bus_medium',
    'Hiace 15': 'hiace', 'Elf 19': 'elf', 'Custom': 'custom',
  };
  // Judul trip + tanggal/kapan + fasilitas: teks bebas, bisa di-custom admin.
  late String judulTrip1, judulTrip2, teksTanggal;
  String fasilitas = 'AC\nTV LCD\nKaraoke\nReclining Seat\nCharger HP';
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
    final kata = widget.trip.nama.split(' ');
    judulTrip1 = kata.take(2).join(' ');
    judulTrip2 = kata.skip(2).join(' ');
    teksTanggal = widget.trip.tanggal;
    for (final peserta in livePeserta.where((e) => e.tripId == widget.trip.id && !e.refund)) {
      for (final no in peserta.kursi) {
        isi[no] = KursiIsi(peserta.nama, paletKursi[peserta.id % paletKursi.length], '', peserta.id);
      }
    }
    if (widget.trip.id > 0) _muatDenahServer();
    final p = widget.pilihUntuk;
    if (p != null) {
      terpilih.addAll(p.kursi);
      for (var i = 0; i < p.kursi.length; i++) {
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
        total = _angka(d['total_seats']) > 0 ? _angka(d['total_seats']) : total;
        kiri = _angka(d['seats_left']); kanan = _angka(d['seats_right']);
        belakang = _angka(d['back_row_seats']);
        judul = _teks(d['custom_title']).isEmpty ? judul : _teks(d['custom_title']);
        judulTrip1 = _teks(d['trip_title_line1']); judulTrip2 = _teks(d['trip_title_line2']);
        teksTanggal = _teks(d['trip_date_text']);
        final f = d['facilities'];
        if (f is List && f.isNotEmpty) fasilitas = f.map(_teks).join('\n');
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
        for (final raw in (d['seats'] as List? ?? const [])) {
          if (raw is! Map) continue;
          final hex = _teks(raw['color']).replaceAll('#', '');
          final warna = int.tryParse(hex, radix: 16);
          final pid = _angka(raw['participant_id']);
          if (pid > 0 && livePeserta.any((e) => e.id == pid && e.refund)) continue;
          isi[_angka(raw['seat_number'])] = KursiIsi(
            _teks(raw['occupant_name']),
            warna == null ? paletKursi.first : Color(0xFF000000 | warna),
            _teks(raw['label']) == '${_angka(raw['seat_number'])}' ? '' : _teks(raw['label']),
            _angka(raw['participant_id']),
          );
        }
        final p = widget.pilihUntuk;
        if (p != null) {
          terpilih..clear()..addAll(p.kursi);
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
    final perBaris = kiri + kanan < 1 ? 1 : kiri + kanan;
    final reguler = total - belakang;
    final hasil = <(bool, List<int>, List<int>)>[];
    for (var mulai = 1; mulai <= reguler; mulai += perBaris) {
      final akhir = mulai + perBaris - 1 > reguler ? reguler : mulai + perBaris - 1;
      final visual = [for (var n = akhir; n >= mulai; n--) n];
      hasil.add((false, visual.take(kiri).toList(), visual.skip(kiri).toList()));
    }
    if (belakang > 0) {
      hasil.add((true, [for (var n = total; n > reguler; n--) n], const []));
    }
    return hasil;
  }
  void pakaiPreset(String nama) {
    final p = presets[nama]!;
    setState(() {
      preset = nama;
      if (nama != 'Custom') { total = p.$1; kiri = p.$2; kanan = p.$3; belakang = p.$4; }
      isi.removeWhere((no, _) => no > total);
    });
    if (nama != 'Custom') _simpanLayout(diam: true);
  }
  /// Simpan layout denah ke API (PUT /api/trips/{id}/seat-map), bukan lokal saja.
  Future<void> _simpanLayout({bool diam = false}) async {
    if (widget.trip.id <= 0) {
      if (!diam) _info(context, 'Denah ini belum terikat trip server, layout hanya tampil lokal. Buka denah dari kartu trip untuk menyimpan ke server.');
      return;
    }
    try {
      await ApiClient.put('/api/trips/${widget.trip.id}/seat-map', {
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
      });
      await _muatDenahServer();
      if (!diam && mounted) _info(context, 'Layout denah tersimpan di server.');
    } catch (e) {
      if (mounted) _info(context, 'Layout denah gagal disimpan ke server: $e');
    }
  }
  Future<void> isiOtomatis() async {
    if (widget.trip.id > 0) {
      try {
        await ApiClient.post('/api/trips/${widget.trip.id}/seat-map/auto-fill', {});
        await _muatDenahServer();
        await muatDataLive();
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
    _info(context, terisi > 0 ? '$terisi kursi terisi otomatis dari manifest server.' : 'Tidak ada kursi kosong.');
  }
  Widget _chipLayout(String label, VoidCallback onTap) => GestureDetector(onTap: onTap,
    child: Container(padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
      decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: Colors.white.withValues(alpha: 0.3))),
      child: Text(label, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700))));
  Future<void> _editJudul() async {
    final cJudul = TextEditingController(text: judul);
    final cTrip1 = TextEditingController(text: judulTrip1);
    final cTrip2 = TextEditingController(text: judulTrip2);
    final cTanggal = TextEditingController(text: teksTanggal);
    final cFasilitas = TextEditingController(text: fasilitas);
    final cDash = TextEditingController(text: labelDashboard);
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
        const Padding(padding: EdgeInsets.only(top: 8),
          child: Text('Fasilitas: satu per baris, tambah/hapus baris sesuka hati.',
            style: TextStyle(fontSize: 11, color: Color(0xFF5B7A8A)))),
      ])),
      actions: [
        CupertinoDialogAction(child: const Text('Batal'), onPressed: () => Navigator.pop(ctx)),
        CupertinoDialogAction(isDefaultAction: true, child: const Text('Simpan'),
          onPressed: () { setState(() {
            judul = cJudul.text.trim().isEmpty ? 'DENAH DUDUK' : cJudul.text.trim();
            judulTrip1 = cTrip1.text.trim();
            judulTrip2 = cTrip2.text.trim();
            teksTanggal = cTanggal.text.trim();
            fasilitas = cFasilitas.text.split('\n')
                .map((b) => b.trim()).where((b) => b.isNotEmpty).join('\n');
            labelDashboard = cDash.text.trim().isEmpty ? 'DASHBOARD' : cDash.text.trim();
          }); Navigator.pop(ctx); _simpanLayout(diam: true); }),
      ]));
  }
  Future<void> bagikanWa() async {
    final barisTeks = isi.entries.toList()..sort((a, b) => a.key.compareTo(b.key));
    final teks = Uri.encodeComponent('*$judul*\n$judulTrip1 $judulTrip2\n$teksTanggal\n\n'
        '${barisTeks.map((e) => 'Kursi ${e.value.label.isEmpty ? e.key : e.value.label}: ${e.value.nama}').join('\n')}'
        '\n\n— Barokah Tour Indonesia');
    await launchUrl(Uri.parse('https://wa.me/?text=$teks'), mode: LaunchMode.externalApplication);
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
      setState(() {
        final a = isi.remove(dari), b = isi.remove(no);
        if (b != null) isi[dari] = b;
        if (a != null) isi[no] = a;
        tukarDari = null;
      });
      if (widget.trip.id > 0) {
        ApiClient.post('/api/trips/${widget.trip.id}/seat-map/swap',
            {'seat_a': dari, 'seat_b': no}).then((_) => muatDataLive()).catchError((e) {
          if (mounted) _info(context, 'Tukar kursi gagal disimpan: $e');
        });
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
                child: Container(padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
                  decoration: BoxDecoration(color: azure.withValues(alpha: 0.85), borderRadius: BorderRadius.circular(99)),
                  child: Text(p.nama, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)))),
          ]),
          const SizedBox(height: 12),
          CupertinoTextField(controller: namaC, placeholder: 'Nama di denah (peserta / manual)',
            style: const TextStyle(color: Colors.white),
            placeholderStyle: TextStyle(color: Colors.white.withValues(alpha: 0.55)),
            padding: const EdgeInsets.all(13),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: Colors.white.withValues(alpha: 0.25)))),
          const SizedBox(height: 10),
          CupertinoTextField(controller: labelC, placeholder: 'Nomor tampil custom (kosong = $no)',
            style: const TextStyle(color: Colors.white),
            placeholderStyle: TextStyle(color: Colors.white.withValues(alpha: 0.55)),
            padding: const EdgeInsets.all(13),
            decoration: BoxDecoration(color: Colors.white.withValues(alpha: 0.12),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: Colors.white.withValues(alpha: 0.25)))),
          const SizedBox(height: 12),
          Text('Warna rombongan', style: sub),
          const SizedBox(height: 6),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final c in paletKursi)
              GestureDetector(onTap: () => setSheet(() => warna = c),
                child: Container(width: 36, height: 36,
                  decoration: BoxDecoration(color: c, borderRadius: BorderRadius.circular(10),
                    border: Border.all(color: warna == c ? const Color(0xFFF28C13) : Colors.white38,
                        width: warna == c ? 3 : 1.5)))),
          ]),
          const SizedBox(height: 16),
          Row(children: [
            Expanded(child: CupertinoButton(color: azure, borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                try {
                  if (widget.trip.id > 0) {
                    if (namaC.text.trim().isEmpty && labelC.text.trim().isEmpty) {
                      await ApiClient.delete('/api/trips/${widget.trip.id}/seat-map/seats/$no');
                    } else {
                      await ApiClient.put('/api/trips/${widget.trip.id}/seat-map/seats/$no', {
                        'participant_id': participantId > 0 ? participantId : null,
                        'occupant_name': namaC.text.trim(),
                        'label': labelC.text.trim().isEmpty ? null : labelC.text.trim(),
                        'color': _hex(warna),
                      });
                    }
                    await _muatDenahServer();
                    await muatDataLive();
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
                  if (mounted) _info(context, 'Kursi gagal disimpan: $e');
                }
                if (ctx.mounted) Navigator.pop(ctx);
              },
              child: const Text('Simpan Kursi', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)))),
            const SizedBox(width: 8),
            Expanded(child: CupertinoButton(color: Colors.white.withValues(alpha: 0.16),
              borderRadius: BorderRadius.circular(14),
              onPressed: () async {
                try {
                  if (widget.trip.id > 0) {
                    await ApiClient.delete('/api/trips/${widget.trip.id}/seat-map/seats/$no');
                    await _muatDenahServer();
                    await muatDataLive();
                  } else {
                    setState(() => isi.remove(no));
                  }
                } catch (e) {
                  if (mounted) _info(context, 'Kursi gagal dikosongkan: $e');
                }
                if (ctx.mounted) Navigator.pop(ctx);
              },
              child: const Text('Kosongkan', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)))),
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
        CupertinoButton(padding: EdgeInsets.zero, onPressed: nilai > min ? () => ubah(nilai - 1) : null,
          child: const Icon(CupertinoIcons.minus_circle_fill, color: Colors.white, size: 22)),
        Text('$nilai', style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16)),
        CupertinoButton(padding: EdgeInsets.zero, onPressed: nilai < maks ? () => ubah(nilai + 1) : null,
          child: const Icon(CupertinoIcons.plus_circle_fill, color: gold, size: 22)),
      ]),
    ]));
  @override
  Widget build(BuildContext context) {
    final setengah = (total / 2).ceil();
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(18, 8, 18, 0),
          child: Row(children: [
            CupertinoButton(padding: EdgeInsets.zero, onPressed: () => Navigator.pop(context),
              child: const Icon(CupertinoIcons.chevron_left, color: Colors.white, size: 26)),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Denah Duduk', style: h1),
              Text('${widget.trip.nama} • ketuk kursi untuk mengatur', style: sub),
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
                    style: const TextStyle(color: gold, fontWeight: FontWeight.w700, fontSize: 13)),
              ],
              const SizedBox(height: 12),
              Row(children: [
                Expanded(child: CupertinoButton(color: gold, borderRadius: BorderRadius.circular(14),
                  padding: const EdgeInsets.symmetric(vertical: 11),
                  onPressed: () async {
                    final p = widget.pilihUntuk!;
                    try {
                      await ApiClient.post('/api/participants/${p.id}/seats',
                          {'seat_numbers': terpilih.toList()..sort()});
                      await muatDataLive();
                    } catch (e) {
                      if (mounted) _info(context, 'Kursi gagal disimpan: $e');
                      return;
                    }
                    if (mounted) Navigator.pop(context);
                  },
                  child: Text('Simpan Kursi ${widget.pilihUntuk!.nama}',
                      style: const TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13)))),
                const SizedBox(width: 8),
                Expanded(child: CupertinoButton(color: Colors.white.withValues(alpha: 0.16),
                  borderRadius: BorderRadius.circular(14),
                  padding: const EdgeInsets.symmetric(vertical: 11),
                  onPressed: () => setState(terpilih.clear),
                  child: const Text('Lepas Semua',
                      style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)))),
              ]),
            ]))),
        Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Wrap(spacing: 8, runSpacing: 8, children: [
              for (final nama in presets.keys)
                GestureDetector(onTap: () => pakaiPreset(nama),
                  child: Container(padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 8),
                    decoration: BoxDecoration(
                      color: preset == nama ? azure : Colors.white.withValues(alpha: 0.14),
                      borderRadius: BorderRadius.circular(99),
                      border: Border.all(color: Colors.white.withValues(alpha: 0.3))),
                    child: Text(nama, style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700)))),
            ]),
            if (preset == 'Custom') ...[
              const SizedBox(height: 8),
              Row(children: [
                _stepper('Kursi 1-100', total, (v) => setState(() {
                  total = v; if (belakang > total) belakang = total;
                  isi.removeWhere((no, _) => no > total);
                }), 1, 100),
                _stepper('Kiri lorong', kiri, (v) => setState(() => kiri = v), 0, 6),
                _stepper('Kanan lorong', kanan, (v) => setState(() => kanan = v), 0, 6),
                _stepper('Belakang', belakang, (v) => setState(() => belakang = v), 0, 12),
              ]),
            ],
            const SizedBox(height: 10),
            Wrap(spacing: 8, runSpacing: 8, children: [
              _chipLayout(tabelKanan ? 'Tabel: Kanan' : 'Tabel: Bawah', () { setState(() => tabelKanan = !tabelKanan); _simpanLayout(diam: true); }),
              _chipLayout(tampilFasilitas ? 'Fasilitas: Tampil' : 'Fasilitas: Sembunyi', () { setState(() => tampilFasilitas = !tampilFasilitas); _simpanLayout(diam: true); }),
              _chipLayout('Simpan Layout ke Server', () => _simpanLayout()),
              _chipLayout('Judul Trip & Fasilitas', _editJudul),
            ]),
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
            if (tukarDari != null) Padding(padding: const EdgeInsets.only(top: 10),
              child: Text('Menukar kursi $tukarDari — ketuk kursi tujuan.',
                style: const TextStyle(color: gold, fontWeight: FontWeight.w700, fontSize: 13))),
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
              if (tabelKanan) Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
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
                columnWidths: const {0: FixedColumnWidth(40), 2: FixedColumnWidth(40)},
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
                columnWidths: const {0: FixedColumnWidth(40), 2: FixedColumnWidth(40)},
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
    child: Container(padding: const EdgeInsets.symmetric(vertical: 10),
      decoration: BoxDecoration(border: Border.all(color: const Color(0xFF7FB8D8), width: 1.5)),
      child: Text(label, textAlign: TextAlign.center,
        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 12, color: navy))));
  Widget _kursi(int no) {
    final k = isi[no];
    return Expanded(child: GestureDetector(
      onTap: () => ketukKursi(no),
      child: Container(padding: const EdgeInsets.symmetric(vertical: 7),
        decoration: BoxDecoration(
          color: terpilih.contains(no) ? gold : (k?.warna ?? Colors.white),
          border: Border.all(
              color: (tukarDari == no || terpilih.contains(no))
                  ? const Color(0xFFF28C13) : const Color(0xFF5B7A8A),
              width: (tukarDari == no || terpilih.contains(no)) ? 2.5 : 1.2)),
        child: Text(k != null && k.label.isNotEmpty ? k.label : '$no',
          textAlign: TextAlign.center,
          style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13, color: navy)))));
  }
  Widget _selNo(int no) => Container(color: isi[no]?.warna,
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    child: Text(isi[no] != null && isi[no]!.label.isNotEmpty ? isi[no]!.label : '$no',
      textAlign: TextAlign.center, style: const TextStyle(fontSize: 13, color: navy)));
  Widget _selNama(int no) => Container(color: isi[no]?.warna,
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    child: Text(isi[no]?.nama ?? '', style: const TextStyle(fontSize: 13, color: navy)));
}

// ---------- Digital Marketing: pusat konten, pengingat, bank ide, laporan ----------
// Pilihan Zahran 1, 6, 4, 3. Data asli dari API /api/marketing/*.
class KontenLive {
  int id;
  String judul, platform, format, status; // Draft|Terjadwal|Terposting
  DateTime? jadwal;
  int views, engagement, followerBaru;
  KontenLive(this.judul, this.platform, this.format, this.status, this.jadwal,
      {this.id = 0, this.views = 0, this.engagement = 0, this.followerBaru = 0});
}
class IdeLive {
  int id;
  String judul, jenis, kategori, isi; // Ide|Hook|Audio
  bool dipakai;
  IdeLive(this.judul, this.jenis, this.kategori, this.isi, {this.id = 0, this.dipakai = false});
}
final liveKonten = <KontenLive>[];
final liveIde = <IdeLive>[];

class MarketingPage extends StatefulWidget {
  const MarketingPage({super.key});
  @override
  State<MarketingPage> createState() => _MarketingPageState();
}
class _MarketingPageState extends State<MarketingPage> {
  String tab = 'Konten';
  bool _hariIni(DateTime? d) => d != null &&
      d.year == DateTime.now().year && d.month == DateTime.now().month && d.day == DateTime.now().day;
  bool _terlewat(KontenLive k) => k.status != 'Terposting' && k.jadwal != null &&
      k.jadwal!.isBefore(DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day));

  @override
  Widget build(BuildContext context) {
    final terposting = liveKonten.where((k) => k.status == 'Terposting').length;
    final hariIni = liveKonten.where((k) => k.status != 'Terposting' && _hariIni(k.jadwal)).toList();
    final terlewat = liveKonten.where(_terlewat).toList();
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 6),
          child: Row(children: [
            GestureDetector(onTap: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back, color: Colors.white, size: 26)),
            const SizedBox(width: 6),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Digital Marketing', style: h1),
              Text('Pusat konten • bank ide • laporan bulanan', style: sub)])),
            liveBadge(),
          ])),
        // KPI konten bulan ini dari target 20-25
        Padding(padding: const EdgeInsets.fromLTRB(18, 12, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
              Text('KPI Konten Bulan Ini', style: cardTitle),
              Text('$terposting / 20–25', style: const TextStyle(color: gold, fontWeight: FontWeight.w800)),
            ]),
            const SizedBox(height: 10),
            ClipRRect(borderRadius: BorderRadius.circular(99),
              child: LinearProgressIndicator(value: (terposting / 20).clamp(0, 1), minHeight: 9,
                  backgroundColor: Colors.white.withValues(alpha: 0.18), color: gold)),
            const SizedBox(height: 8),
            Text(terposting >= 20 ? 'Target minimal tercapai 🎉' : 'Kurang ${20 - terposting} konten lagi ke target minimal 20.',
                style: sub),
          ]))),
        // Pengingat posting (selalu tampil, jujur bila kosong)
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('⏰ Pengingat Posting', style: cardTitle),
            if (hariIni.isEmpty && terlewat.isEmpty)
              Padding(padding: const EdgeInsets.only(top: 6),
                child: Text('Tidak ada jadwal posting hari ini dan tidak ada yang terlewat.', style: sub)),
            for (final k in terlewat) _barisPengingat(k, 'Terlewat', const Color(0xFFFF7A90)),
            for (final k in hariIni) _barisPengingat(k, 'Hari ini', gold),
          ]))),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: Row(children: [
            for (final t in ['Konten', 'Bank Ide', 'Laporan'])
              Padding(padding: const EdgeInsets.only(right: 8),
                child: GestureDetector(
                  onTap: () => setState(() => tab = t),
                  child: Container(
                    padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 9),
                    decoration: BoxDecoration(
                        color: tab == t ? azure.withValues(alpha: 0.9) : Colors.white.withValues(alpha: 0.14),
                        borderRadius: BorderRadius.circular(99)),
                    child: Text(t, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13)),
                  ))),
          ])),
        const SizedBox(height: 14),
        if (tab == 'Konten') ..._tabKonten(),
        if (tab == 'Bank Ide') ..._tabIde(),
        if (tab == 'Laporan') ..._tabLaporan(terposting),
      ])),
    );
  }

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

  List<Widget> _tabKonten() => [
        for (final k in liveKonten)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(child: Text(k.judul, style: cardTitle)),
                Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                  decoration: BoxDecoration(
                      color: (k.status == 'Terposting' ? const Color(0xFF2EE6A8) : gold).withValues(alpha: 0.25),
                      borderRadius: BorderRadius.circular(99)),
                  child: Text(k.status, style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700))),
              ]),
              Text('${k.platform} • ${k.format}'
                  '${k.jadwal != null ? ' • ${k.jadwal!.day}/${k.jadwal!.month} ${k.jadwal!.hour.toString().padLeft(2, '0')}:00' : ' • belum dijadwalkan'}',
                  style: sub),
              if (k.status == 'Terposting')
                Text('Views ${k.views} • Engagement ${k.engagement} • +${k.followerBaru} follower', style: sub),
              if (k.status != 'Terposting')
                Padding(padding: const EdgeInsets.only(top: 10),
                  child: SizedBox(width: double.infinity, child: CupertinoButton(
                    color: gold, borderRadius: BorderRadius.circular(14),
                    padding: const EdgeInsets.symmetric(vertical: 9),
                    onPressed: () => _tandaiTerposting(k),
                    child: const Text('Tandai Terposting',
                        style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13))))),
            ]))),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: SizedBox(height: 52, child: CupertinoButton(
            color: azure, borderRadius: BorderRadius.circular(18),
            onPressed: () => _tambahKonten(),
            child: const Text('+ Konten Baru', style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white))))),
      ];

  List<Widget> _tabIde() => [
        for (final i in liveIde)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Row(children: [
                Expanded(child: Text(i.judul, style: cardTitle)),
                Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                  decoration: BoxDecoration(color: azure.withValues(alpha: 0.35), borderRadius: BorderRadius.circular(99)),
                  child: Text(i.dipakai ? '${i.jenis} • Dipakai' : i.jenis,
                      style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700))),
              ]),
              Text('${i.kategori}\n${i.isi}', style: sub),
              if (!i.dipakai)
                Padding(padding: const EdgeInsets.only(top: 10),
                  child: SizedBox(width: double.infinity, child: CupertinoButton(
                    color: gold, borderRadius: BorderRadius.circular(14),
                    padding: const EdgeInsets.symmetric(vertical: 9),
                    onPressed: () async {
                      try {
                        await ApiClient.post('/api/marketing/ideas/${i.id}/convert', {'platform': 'Instagram'});
                        await muatDataLive();
                        if (mounted) setState(() => tab = 'Konten');
                      } catch (e) {
                        if (mounted) _info(context, 'Gagal menjadikan konten: $e');
                      }
                    },
                    child: const Text('Jadikan Konten →',
                        style: TextStyle(color: navy, fontWeight: FontWeight.w700, fontSize: 13))))),
            ]))),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: SizedBox(height: 52, child: CupertinoButton(
            color: azure, borderRadius: BorderRadius.circular(18),
            onPressed: () => _tambahIde(),
            child: const Text('+ Simpan Ide / Hook / Audio',
                style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white))))),
      ];

  List<Widget> _tabLaporan(int terposting) {
    final posted = liveKonten.where((k) => k.status == 'Terposting').toList();
    final views = posted.fold(0, (a, k) => a + k.views);
    final engagement = posted.fold(0, (a, k) => a + k.engagement);
    final follower = posted.fold(0, (a, k) => a + k.followerBaru);
    Widget baris(String label, String nilai) => Padding(
          padding: const EdgeInsets.only(top: 10),
          child: Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            Text(label, style: sub),
            Text(nilai, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800)),
          ]));
    return [
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Laporan Bulan Ini', style: cardTitle),
          baris('Konten terposting', '$terposting / 20–25'),
          baris('Total views', '$views'),
          baris('Engagement', '$engagement'),
          baris('Follower baru', '$follower'),
          baris('Peserta dari digital', '${_angka(liveMarketingReport['digital_pax'])} orang'),
          baris('Uang masuk dari digital', rp(_angka(liveMarketingReport['digital_money_in']))),
          const SizedBox(height: 12),
          Text('Angka peserta & uang masuk dihitung server dari manifest sumber '
              'Instagram/TikTok/Facebook. Export PDF/CSV ada di web: menu Digital '
              'Marketing → Laporan Bulanan.', style: sub),
        ]))),
    ];
  }

  Future<void> _tandaiTerposting(KontenLive k) async {
    try {
      await ApiClient.post('/api/marketing/contents/${k.id}/mark-posted', {});
      await muatDataLive();
    } catch (e) {
      if (mounted) _info(context, 'Gagal menandai terposting: $e');
    }
    if (mounted) setState(() {});
  }
  Future<void> _tambahKonten() async {
    final c = TextEditingController();
    final judul = await _dialogJudul('Konten Baru', 'Judul konten', c);
    if (judul == null || judul.trim().isEmpty) return;
    try {
      await ApiClient.post('/api/marketing/contents', {
        'title': judul.trim(), 'platform': 'Instagram', 'format': 'Reels', 'status': 'draft',
      });
      await muatDataLive();
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyimpan konten: $e');
    }
    if (mounted) setState(() {});
  }

  Future<void> _tambahIde() async {
    final c = TextEditingController();
    final judul = await _dialogJudul('Bank Ide & Hook', 'Judul ide / hook / audio', c);
    if (judul == null || judul.trim().isEmpty) return;
    try {
      await ApiClient.post('/api/marketing/ideas', {
        'title': judul.trim(), 'type': 'ide', 'category': 'Lainnya', 'status': 'baru',
      });
      await muatDataLive();
    } catch (e) {
      if (mounted) _info(context, 'Gagal menyimpan ide: $e');
    }
    if (mounted) setState(() {});
  }

  Future<String?> _dialogJudul(String judul, String placeholder, TextEditingController c) =>
      showCupertinoDialog<String>(context: context, builder: (ctx) => CupertinoAlertDialog(
            title: Text(judul),
            content: Padding(padding: const EdgeInsets.only(top: 12),
              child: CupertinoTextField(controller: c, placeholder: placeholder)),
            actions: [
              CupertinoDialogAction(child: const Text('Batal'),
                  onPressed: () => Navigator.pop(ctx)),
              CupertinoDialogAction(isDefaultAction: true, child: const Text('Simpan'),
                  onPressed: () => Navigator.pop(ctx, c.text)),
            ]));
}


// ---------- Notifikasi admin: peserta baru, pembayaran, reminder H-5 ----------
// Data asli dari GET /api/notifications. Push HP saat aplikasi tertutup
// butuh FCM/APNs.
class NotifikasiPage extends StatefulWidget {
  const NotifikasiPage({super.key});
  @override
  State<NotifikasiPage> createState() => _NotifikasiPageState();
}
class _NotifikasiPageState extends State<NotifikasiPage> {
  @override
  Widget build(BuildContext context) {
    final belum = notifikasiBelumDibaca;
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        brandHeader(context),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 6),
          child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            GestureDetector(onTap: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back, color: Colors.white, size: 26)),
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
                try {
                  await ApiClient.post('/api/notifications/read-all', {});
                  await muatDataLive();
                } catch (e) {
                  if (mounted) _info(context, 'Gagal menandai notifikasi: $e');
                }
                if (mounted) setState(() {});
              },
              child: const Text('Tandai Semua Sudah Dibaca',
                  style: TextStyle(color: Color(0xFF4A3500), fontWeight: FontWeight.w800)))),
        Padding(padding: const EdgeInsets.fromLTRB(22, 8, 22, 10),
          child: Text('Ketuk notifikasi untuk menandai sudah dibaca. Push ke HP saat aplikasi tertutup butuh server online + FCM, belum termasuk.',
              style: sub)),
        for (final n in liveNotifikasi)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: GestureDetector(
              onTap: () async {
                try {
                  await ApiClient.post('/api/notifications/${n.id}/read', {});
                  n.dibaca = true;
                } catch (e) {
                  if (mounted) _info(context, 'Gagal menandai notifikasi: $e');
                }
                if (mounted) setState(() {});
              },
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

// ---------- Lainnya: laporan, check-in, import, refund, backup, API ----------
// Fitur yang belum native di APK diberi label jujur "Buka di Web Admin"
// dan membuka web admin resmi; tidak pura-pura tersedia di aplikasi.
class LainnyaPage extends StatefulWidget {
  const LainnyaPage({super.key});
  @override
  State<LainnyaPage> createState() => _LainnyaPageState();
}
class _LainnyaPageState extends State<LainnyaPage> {
  @override
  Widget build(BuildContext context) {
    final aktif = livePeserta.where((p) => !p.refund).toList();
    final hadir = aktif.where((p) => p.checkIn).length;
    return refreshable(context, ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Lainnya', 'Laporan, operasional & pengaturan'),
      const SizedBox(height: 10),
      _menu(context, CupertinoIcons.bell_fill, 'Notifikasi',
          notifikasiBelumDibaca > 0
              ? '$notifikasiBelumDibaca belum dibaca • peserta baru, pembayaran, reminder H-5'
              : 'Peserta baru, pembayaran masuk & reminder H-5',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const NotifikasiPage()))),
      _menu(context, CupertinoIcons.chart_bar_fill, 'Laporan — Buka di Web Admin',
          'Laporan per sumber lead & export ada di web admin, belum native di APK',
          onTap: () => bukaWebAdmin(context)),
      _menu(context, CupertinoIcons.checkmark_seal_fill, 'Check-in Hari H — Buka di Web Admin',
          '$hadir dari ${aktif.length} peserta aktif sudah naik bus. '
          'Check-in per peserta bisa dari tab Peserta; daftar lengkap di web admin',
          onTap: () => bukaWebAdmin(context)),
      _menu(context, CupertinoIcons.arrow_down_doc_fill, 'Import Peserta — Buka di Web Admin',
          'Import CSV/Excel anti duplikat WA ada di web admin, belum native di APK',
          onTap: () => bukaWebAdmin(context)),
      _menu(context, CupertinoIcons.arrow_uturn_left_circle_fill, 'Refund & Reschedule — Buka di Web Admin',
          'Proses refund/reschedule ada di web admin, belum native di APK',
          onTap: () => bukaWebAdmin(context)),
      _menu(context, CupertinoIcons.cloud_upload_fill, 'Backup — Buka di Web Admin',
          'Backup database ada di web admin, belum native di APK',
          onTap: () => bukaWebAdmin(context)),
      _menu(context, CupertinoIcons.bus, 'Denah Duduk',
          'Preset bus/Hiace/custom 1-100 kursi, klik kursi atur peserta & warna rombongan, bagikan WA',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const DenahPage()))),
      _menu(context, CupertinoIcons.speaker_2_fill, 'Digital Marketing',
          'Pusat konten & KPI 20–25, pengingat posting, bank ide/hook, laporan bulanan',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const MarketingPage()))),
      _menu(context, CupertinoIcons.doc_text_fill, 'Pengaturan Invoice',
          'Edit kop, alamat, bank, terms & penanda tangan dengan preview invoice live',
          onTap: () => Navigator.push(context,
              CupertinoPageRoute(builder: (_) => const InvoiceSettingsPage()))),
      _menu(context, CupertinoIcons.lock_fill, 'Server (Terkunci)',
          'Terhubung ke ${ApiClient.defaultBaseUrl}. Alamat server dikunci '
          'demi keamanan token dan tidak bisa diganti dari aplikasi.',
          onTap: () => _info(context,
              'Server terkunci ke ${ApiClient.defaultBaseUrl}. '
              'Tidak ada pengaturan ganti URL di aplikasi ini.')),
      _menu(context, CupertinoIcons.square_arrow_right, 'Logout',
          'Keluar dari akun admin di HP ini; token dicabut di server',
          onTap: () => _logout(context)),
      Padding(padding: const EdgeInsets.all(18),
        child: Center(child: Text('Barokah Manifest • Barokah Tour Indonesia\nIngat Liburan, Ingat Barokah Tour Indonesia!',
            textAlign: TextAlign.center, style: sub))),
    ]), () { if (mounted) setState(() {}); });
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
    await ApiClient.logout();
    try {
      await (await SharedPreferences.getInstance()).remove('cache_data_v1');
    } catch (_) {}
    liveTrips.clear(); livePeserta.clear(); liveReminder.clear();
    liveNotifikasi.clear(); liveKonten.clear(); liveIde.clear();
    livePeringatan.clear();
    liveInvoiceSettings = {}; invoiceSettingsDimuat = false;
    if (!context.mounted) return;
    Navigator.pushAndRemoveUntil(context,
        CupertinoPageRoute(builder: (_) => const LoginScreen()), (_) => false);
  }
  Widget _menu(BuildContext c, IconData icon, String judul, String ket, {VoidCallback? onTap}) =>
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: GestureDetector(
          onTap: onTap ?? () => bukaWebAdmin(c),
          child: Glass(child: Row(children: [
            Container(width: 46, height: 46,
              decoration: BoxDecoration(borderRadius: BorderRadius.circular(15),
                  gradient: const LinearGradient(colors: [azure, azureDeep])),
              child: Icon(icon, color: Colors.white, size: 22)),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(judul, style: cardTitle), Text(ket, style: sub)])),
            const Icon(CupertinoIcons.chevron_right, color: Colors.white54, size: 18),
          ]))));
}
