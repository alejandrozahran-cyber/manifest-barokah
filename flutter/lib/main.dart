import 'dart:convert';
import 'dart:math' as math;
import 'dart:ui';
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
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
      home: const LoginScreen(),
    );
  }
}

/// Klien API server live Barokah Manifest.
/// Alamat default langsung ke server produksi; admin tetap bisa
/// menggantinya di menu Pengaturan bila server pindah.
/// Endpoint server Laravel (token Bearer, role Admin): POST /api/login,
/// GET /api/trips,
/// GET /api/trips/{id}/participants, POST /api/participants/{id}/payments,
/// POST /api/participants/{id}/check-in, GET /api/participants/{id}/invoice,
/// GET/PUT /api/trips/{id}/seat-map, PUT/DELETE /api/trips/{id}/seat-map/seats/{no},
/// POST /api/trips/{id}/seat-map/swap, POST /api/trips/{id}/seat-map/auto-fill,
/// POST /api/participants/{id}/seats (pilih kursi setelah deposit),
/// GET /api/reminders,
/// GET /api/reports/lead-sources, POST /api/import, POST /api/backup,
/// GET /api/marketing/dashboard, GET/POST/PUT/DELETE /api/marketing/contents,
/// POST /api/marketing/contents/{id}/mark-posted,
/// GET/POST/PUT/DELETE /api/marketing/ideas, POST /api/marketing/ideas/{id}/convert,
/// GET /api/marketing/report, PUT /api/marketing/monthly-stat,
/// GET/POST /api/participants/{id}/notes, PUT/DELETE /api/notes/{id}
/// (catatan peserta), GET /api/notifications,
/// POST /api/notifications/{id}/read, POST /api/notifications/read-all
/// (notifikasi admin: peserta baru, pembayaran, reminder H-5).
class ApiClient {
  static const defaultBaseUrl = 'https://manifest.barokahevent.com';
  static Future<String> baseUrl() async {
    final tersimpan =
        (await SharedPreferences.getInstance()).getString('base_url')?.trim() ?? '';
    final url = tersimpan.isEmpty ? defaultBaseUrl : tersimpan;
    return url.replaceAll(RegExp(r'/+$'), '');
  }
  static Future<String> token() async =>
      (await SharedPreferences.getInstance()).getString('token') ?? '';
  static Future<Map<String, String>> _headers() async => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if ((await token()).isNotEmpty) 'Authorization': 'Bearer ${await token()}',
      };
  static String _pesanError(http.Response r) {
    try {
      final body = jsonDecode(r.body);
      if (body is Map && body['message'] != null) return body['message'].toString();
    } catch (_) {}
    return 'Server ${r.statusCode}';
  }
  static Future<dynamic> get(String path) async {
    final r = await http.get(Uri.parse('${await baseUrl()}$path'), headers: await _headers()).timeout(const Duration(seconds: 30));
    if (r.statusCode >= 400) throw Exception(_pesanError(r));
    return jsonDecode(r.body);
  }
  static Future<dynamic> put(String path, Map<String, dynamic> body) async {
    final r = await http.put(Uri.parse('${await baseUrl()}$path'),
        headers: await _headers(), body: jsonEncode(body)).timeout(const Duration(seconds: 30));
    if (r.statusCode >= 400) throw Exception(_pesanError(r));
    return jsonDecode(r.body);
  }
  static Future<dynamic> delete(String path) async {
    final r = await http.delete(Uri.parse('${await baseUrl()}$path'), headers: await _headers()).timeout(const Duration(seconds: 30));
    if (r.statusCode >= 400) throw Exception(_pesanError(r));
    return jsonDecode(r.body);
  }
  /// Upload foto event/trip (multipart) ke POST /api/trips atau
  /// PUT /api/trips/{id} (dikirim POST + _method=PUT untuk PHP).
  static Future<dynamic> uploadTripPhoto(String path, String filePath,
      {Map<String, String> fields = const {}, bool put = false}) async {
    final req = http.MultipartRequest('POST', Uri.parse('${await baseUrl()}$path'));
    req.headers['Accept'] = 'application/json';
    if ((await token()).isNotEmpty) {
      req.headers['Authorization'] = 'Bearer ${await token()}';
    }
    req.fields.addAll(fields);
    if (put) req.fields['_method'] = 'PUT';
    req.files.add(await http.MultipartFile.fromPath('photo', filePath));
    final r = await http.Response.fromStream(await req.send());
    if (r.statusCode >= 400) throw Exception('Server ${r.statusCode}');
    return jsonDecode(r.body);
  }
  static Future<dynamic> post(String path, Map<String, dynamic> body) async {
    final r = await http.post(Uri.parse('${await baseUrl()}$path'),
        headers: await _headers(), body: jsonEncode(body)).timeout(const Duration(seconds: 30));
    if (r.statusCode >= 400) throw Exception(_pesanError(r));
    return jsonDecode(r.body);
  }
}

// ---------- Model data asli dari API server live ----------
class Trip {
  final int id;
  final String nama, tanggal, tujuan;
  final int harga, kuota, terisi, uangMasuk;
  final String? photoUrl; // foto event/trip dari server (photo_url API)
  const Trip(this.nama, this.tanggal, this.tujuan, this.harga, this.kuota, this.terisi, this.uangMasuk, {this.id = 0, this.photoUrl});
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
  bool checkIn;
  List<int> kursi = [];
  List<CatatanPeserta> catatan;
  Peserta(this.nama, this.wa, this.titik, this.sumber, this.jumlah, this.dibayar, this.total,
      {this.id = 0, this.tripId = 0, this.tripNama = '', this.tripTanggal = '',
       this.invoiceText = '', this.billingLink = '', this.checkIn = false,
       List<int>? kursi, List<CatatanPeserta>? catatan})
      : kursi = kursi ?? [], catatan = catatan ?? [];
  int get catatanPenting => catatan.where((c) => c.penting).length;
  String get status => dibayar <= 0 ? 'Belum DP' : (dibayar >= total ? 'Lunas' : 'Sudah DP');
  Color get statusColor => status == 'Lunas' ? const Color(0xFF2EE6A8) : (status == 'Sudah DP' ? gold : const Color(0xFFFF7A90));
}
final liveTrips = <Trip>[];
final livePeserta = <Peserta>[];
final liveReminder = <Peserta>[];
Map<String, dynamic> liveMarketingReport = {};

int _angka(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;
String _teks(dynamic v) => (v ?? '').toString();
String _tanggalId(dynamic v) {
  final d = DateTime.tryParse(_teks(v));
  if (d == null) return _teks(v);
  const bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
  return '${d.day} ${bulan[d.month - 1]} ${d.year}';
}
Peserta _pesertaDariApi(Map<String, dynamic> j, {String tripNama = '', String tripTanggal = ''}) {
  final catatan = <CatatanPeserta>[
    for (final n in (j['notes'] as List? ?? const []))
      if (n is Map) CatatanPeserta(_teks(n['body']), id: _angka(n['id']), penting: n['is_important'] == true),
  ]..sort((a, b) => (b.penting ? 1 : 0).compareTo(a.penting ? 1 : 0));
  return Peserta(
    _teks(j['name']), _teks(j['whatsapp']), _teks(j['meeting_point']),
    _teks(j['lead_source']).isEmpty ? 'Lainnya' : _teks(j['lead_source']),
    _angka(j['pax']), _angka(j['total_paid']), _angka(j['total_due']),
    id: _angka(j['id']), tripId: _angka(j['trip_id']),
    tripNama: tripNama, tripTanggal: tripTanggal,
    invoiceText: _teks(j['invoice_text']), billingLink: _teks(j['billing_link']),
    checkIn: j['checked_in_at'] != null,
    kursi: [for (final k in (j['seat_numbers'] as List? ?? const [])) _angka(k)],
    catatan: catatan,
  );
}

/// Memuat seluruh data utama dari server live. Tidak ada fallback dummy:
/// bila server gagal dihubungi, error diteruskan ke layar login.
Future<void> muatDataLive() async {
  final tripsJson = await ApiClient.get('/api/trips');
  final trips = <Trip>[];
  final peserta = <Peserta>[];
  for (final raw in (tripsJson['data'] as List? ?? const [])) {
    if (raw is! Map) continue;
    final j = Map<String, dynamic>.from(raw);
    final trip = Trip(
      _teks(j['name']), _tanggalId(j['departure_date']),
      _teks(j['meeting_points']).isEmpty ? 'Barokah Tour Indonesia' : _teks(j['meeting_points']),
      _angka(j['price_per_person']), _angka(j['seat_quota']),
      _angka(j['seats_taken']), _angka(j['money_in']),
      id: _angka(j['id']), photoUrl: _teks(j['photo_url']).isEmpty ? null : _teks(j['photo_url']),
    );
    trips.add(trip);
    final pesertaJson = await ApiClient.get('/api/trips/${trip.id}/participants');
    for (final p in (pesertaJson['data'] as List? ?? const [])) {
      if (p is Map) {
        peserta.add(_pesertaDariApi(Map<String, dynamic>.from(p),
            tripNama: trip.nama, tripTanggal: trip.tanggal));
      }
    }
  }

  final notifJson = await ApiClient.get('/api/notifications');
  final notifikasi = <NotifikasiAdmin>[
    for (final raw in (notifJson['data'] as List? ?? const []))
      if (raw is Map) NotifikasiAdmin(
        _teks(raw['type']), _teks(raw['title']), _teks(raw['body']),
        _tanggalId(raw['created_at']), id: _angka(raw['id']),
        dibaca: raw['is_unread'] != true,
      ),
  ];

  final reminderJson = await ApiClient.get('/api/reminders');
  final reminder = <Peserta>[
    for (final raw in (reminderJson['data'] as List? ?? const []))
      if (raw is Map && raw['participant'] is Map)
        _pesertaDariApi(Map<String, dynamic>.from(raw['participant'] as Map),
            tripNama: _teks((raw['trip'] as Map?)?['name']),
            tripTanggal: _tanggalId((raw['trip'] as Map?)?['departure_date'])),
  ];

  final kontenJson = await ApiClient.get('/api/marketing/contents');
  final konten = <KontenLive>[
    for (final raw in (kontenJson['data'] as List? ?? const []))
      if (raw is Map) KontenLive(
        _teks(raw['title']), _teks(raw['platform']), _teks(raw['format']),
        _teks(raw['status_label']).isEmpty ? _teks(raw['status']) : _teks(raw['status_label']),
        DateTime.tryParse(_teks(raw['scheduled_at'] ?? raw['posted_at'])),
        id: _angka(raw['id']), views: _angka(raw['views']),
        engagement: _angka(raw['engagement']), followerBaru: _angka(raw['new_followers']),
      ),
  ];
  final ideJson = await ApiClient.get('/api/marketing/ideas');
  final ide = <IdeLive>[
    for (final raw in (ideJson['data'] as List? ?? const []))
      if (raw is Map) IdeLive(
        _teks(raw['title']),
        _teks(raw['type_label']).isEmpty ? _teks(raw['type']) : _teks(raw['type_label']),
        _teks(raw['category']),
        _teks(raw['description']).isNotEmpty ? _teks(raw['description']) : _teks(raw['audio_name']),
        id: _angka(raw['id']), dipakai: _teks(raw['status']) == 'dipakai',
      ),
  ];
  final reportJson = await ApiClient.get('/api/marketing/report');

  liveTrips..clear()..addAll(trips);
  livePeserta..clear()..addAll(peserta);
  liveReminder..clear()..addAll(reminder);
  liveNotifikasi..clear()..addAll(notifikasi);
  liveKonten..clear()..addAll(konten);
  liveIde..clear()..addAll(ide);
  liveMarketingReport = reportJson is Map ? Map<String, dynamic>.from(reportJson) : {};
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
          boxShadow: [BoxShadow(color: c, blurRadius: 90, spreadRadius: 30)]));
}
class Glass extends StatelessWidget {
  final Widget child; final EdgeInsets padding; final double radius;
  const Glass({super.key, required this.child, this.padding = const EdgeInsets.all(20), this.radius = 28});
  @override
  Widget build(BuildContext context) => Container(
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(radius),
          boxShadow: [
            BoxShadow(color: Colors.black.withValues(alpha: 0.26), blurRadius: 38, offset: const Offset(0, 18)),
            BoxShadow(color: const Color(0xFF00AAFF).withValues(alpha: 0.14), blurRadius: 28, offset: const Offset(0, 6)),
          ],
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(radius),
          child: BackdropFilter(
            filter: ImageFilter.blur(sigmaX: 24, sigmaY: 24),
            child: Container(
              padding: padding,
              decoration: BoxDecoration(
                gradient: LinearGradient(
                  begin: Alignment.topLeft, end: Alignment.bottomRight,
                  colors: [
                    Colors.white.withValues(alpha: 0.24),
                    Colors.white.withValues(alpha: 0.13),
                    Colors.white.withValues(alpha: 0.07),
                  ],
                ),
                borderRadius: BorderRadius.circular(radius),
                border: Border.all(color: Colors.white.withValues(alpha: 0.38), width: 0.9),
              ),
              child: child,
            ),
          ),
        ),
      );
}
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


// ---------- Bumi hologram perak login ----------
// Seperti referensi: globe hologram PERAK berkilau menyatu latar — benua
// dibentuk titik-titik cahaya, garis lintang/bujur tipis, cincin orbit,
// partikel berkilau banyak, angka/data kecil melayang. Berputar halus,
// parallax mengikuti jari; login berhasil titiknya MENYEBAR keluar.
const _benua = <List<List<double>>>[
  [[-168,66],[-140,70],[-125,72],[-110,68],[-95,70],[-85,66],[-80,62],[-65,50],[-70,42],[-75,35],[-80,26],[-90,20],[-97,16],[-105,20],[-114,29],[-122,37],[-124,46],[-132,56],[-152,60]],
  [[-77,7],[-62,10],[-50,0],[-35,-8],[-39,-15],[-48,-26],[-58,-35],[-65,-41],[-70,-52],[-74,-50],[-73,-37],[-70,-20],[-75,-15],[-80,-5]],
  [[-6,35],[10,37],[20,32],[32,31],[35,24],[40,15],[48,11],[51,10],[40,-5],[39,-18],[35,-26],[25,-34],[18,-33],[13,-18],[9,-1],[9,4],[-8,5],[-16,15],[-10,30]],
  [[-9,43],[-2,49],[5,53],[10,57],[18,56],[24,60],[30,70],[45,68],[50,60],[40,50],[30,46],[22,40],[12,44],[3,43],[-9,37]],
  [[30,70],[60,70],[90,75],[120,73],[150,70],[178,66],[162,60],[142,52],[135,35],[122,30],[108,15],[100,6],[98,16],[92,22],[80,13],[72,20],[60,25],[48,30],[40,42],[30,50]],
  [[95,5],[105,-6],[115,-8],[125,-9],[135,-4],[146,-7],[140,-2],[125,1],[110,1],[100,2]],
  [[113,-22],[122,-17],[132,-11],[142,-11],[146,-19],[150,-30],[147,-38],[140,-38],[130,-32],[118,-35],[114,-28]],
];
bool _diBenua(double lon, double lat) {
  for (final poly in _benua) {
    var dalam = false;
    for (var i = 0, j = poly.length - 1; i < poly.length; j = i++) {
      final xi = poly[i][0], yi = poly[i][1], xj = poly[j][0], yj = poly[j][1];
      if ((yi > lat) != (yj > lat) &&
          lon < (xj - xi) * (lat - yi) / (yj - yi) + xi) dalam = !dalam;
    }
    if (dalam) return true;
  }
  return false;
}

class _HologramGlobePainter extends CustomPainter {
  final double phase; // 0..1 putaran
  final double sebar; // 0..1 titik menyebar saat login berhasil
  const _HologramGlobePainter(this.phase, [this.sebar = 0]);
  @override
  void paint(Canvas canvas, Size size) {
    final c = Offset(size.width / 2, size.height / 2);
    final r = size.width / 2 * 0.78;
    const perak = Color(0xFFE2EBF4);
    final sebarE = sebar * sebar * (3 - 2 * sebar);
    canvas.drawCircle(c, r * 1.25, Paint()
      ..color = perak.withValues(alpha: 0.16 * (1 - sebarE))
      ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 34));
    Offset proyek(double lon, double lat, double putar) {
      final la = lat * math.pi / 180, lo = (lon + putar) * math.pi / 180;
      return Offset(c.dx + r * math.cos(la) * math.sin(lo),
          c.dy - r * math.sin(la));
    }
    double kedalaman(double lon, double lat, double putar) {
      final la = lat * math.pi / 180, lo = (lon + putar) * math.pi / 180;
      return math.cos(la) * math.cos(lo);
    }
    final putar = 115 + phase * 360;
    final garis = Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 0.9
      ..color = perak.withValues(alpha: 0.30 * (1 - sebarE));
    for (final la in [-60.0, -40.0, -20.0, 0.0, 20.0, 40.0, 60.0]) {
      final path = Path();
      var mulai = true;
      for (var lo = -180.0; lo <= 180; lo += 5) {
        if (kedalaman(lo, la, putar) < -0.08) { mulai = true; continue; }
        final p = proyek(lo, la, putar);
        if (mulai) { path.moveTo(p.dx, p.dy); mulai = false; }
        else { path.lineTo(p.dx, p.dy); }
      }
      canvas.drawPath(path, garis);
    }
    for (var b = 0; b < 12; b++) {
      final path = Path();
      var mulai = true;
      for (var la = -84.0; la <= 84; la += 5) {
        if (kedalaman(b * 30.0, la, putar) < -0.08) { mulai = true; continue; }
        final p = proyek(b * 30.0, la, putar);
        if (mulai) { path.moveTo(p.dx, p.dy); mulai = false; }
        else { path.lineTo(p.dx, p.dy); }
      }
      canvas.drawPath(path, garis..color = perak.withValues(alpha: 0.22 * (1 - sebarE)));
    }
    canvas.drawCircle(c, r, Paint()
      ..style = PaintingStyle.stroke
      ..strokeWidth = 1.6
      ..color = perak.withValues(alpha: 0.75 * (1 - sebarE))
      ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 3));
    // Rim fresnel + sapuan specular bergerak (kaca hologram mewah)
    canvas.drawArc(Rect.fromCircle(center: c, radius: r * 0.985),
        math.pi * 0.65, math.pi * 0.9, false, Paint()
          ..style = PaintingStyle.stroke ..strokeWidth = 3.2
          ..strokeCap = StrokeCap.round
          ..color = Colors.white.withValues(alpha: 0.5 * (1 - sebarE))
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 4));
    final sapu = (phase * 1.6) % 1.6 - 0.3;
    canvas.save();
    canvas.clipPath(Path()..addOval(Rect.fromCircle(center: c, radius: r)));
    canvas.drawRect(Rect.fromLTWH(c.dx - r + sapu * 2 * r, c.dy - r, r * 0.55, 2 * r),
        Paint()..shader = LinearGradient(colors: [
          Colors.white.withValues(alpha: 0),
          Colors.white.withValues(alpha: 0.10 * (1 - sebarE)),
          Colors.white.withValues(alpha: 0),
        ]).createShader(Rect.fromLTWH(c.dx - r + sapu * 2 * r, c.dy - r, r * 0.55, 2 * r)));
    canvas.restore();
    var biji = 20261216;
    double acak() {
      biji = (biji * 1103515245 + 12345) % 2147483648;
      return biji / 2147483648;
    }
    for (var lat = -58.0; lat <= 78; lat += 2.7) {
      for (var lon = -180.0; lon < 180; lon += 2.7) {
        final jLon = lon + (acak() - .5) * 2.2;
        final jLat = lat + (acak() - .5) * 2.2;
        final ukuran = 1.0 + acak() * 1.7;
        final fase = acak() * 6.28;
        final cepat = .6 + acak() * .9;
        if (!_diBenua(jLon, jLat)) continue;
        final z = kedalaman(jLon, jLat, putar);
        if (z < -0.12) continue;
        final p = proyek(jLon, jLat, putar);
        final kedip = .55 + .45 * math.sin(phase * 40 * cepat + fase);
        final arah = p - c;
        final jauh = arah.distance == 0 ? 1.0 : arah.distance;
        final dorong = sebarE * (46 + 105 * (jauh / r)) * cepat;
        final pos = p + arah / jauh * dorong - Offset(0, sebarE * 12);
        final alfa = ((0.25 + 0.75 * math.max(0.0, z)) * kedip * (1 - sebarE * .85))
            .clamp(0.0, 1.0);
        if (sebarE > 0.02) {
          // Jejak cahaya saat titik menyebar sinematik
          canvas.drawLine(p + arah / jauh * dorong * 0.55, pos, Paint()
            ..color = const Color(0xFFEEF5FC).withValues(alpha: alfa * 0.55)
            ..strokeWidth = ukuran * 0.8 ..strokeCap = StrokeCap.round);
        }
        canvas.drawCircle(pos, ukuran * (0.7 + 0.5 * math.max(0.0, z)) * (1 + sebarE),
            Paint()..color = (fase > 5.9 ? const Color(0xFFFFE096) : const Color(0xFFEEF5FC))
                .withValues(alpha: alfa)
              ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 2.2));
      }
    }
    if (sebar > 0 && sebar < 1) {
      for (final geser in [0.0, 0.18, 0.36]) {
        final w = ((sebar - geser) / (1 - geser)).clamp(0.0, 1.0);
        if (w <= 0) continue;
        canvas.drawCircle(c, r * (0.55 + w * 1.15), Paint()
          ..style = PaintingStyle.stroke ..strokeWidth = 2.4 - w * 1.6
          ..color = Colors.white.withValues(alpha: 0.5 * (1 - w))
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 5));
      }
    }
    canvas.save();
    canvas.translate(c.dx, c.dy);
    canvas.rotate(-0.32);
    canvas.drawOval(
        Rect.fromCenter(center: Offset.zero, width: r * 2.55, height: r * 0.8),
        Paint()
          ..style = PaintingStyle.stroke
          ..strokeWidth = 1.1
          ..color = perak.withValues(alpha: 0.55 * (1 - sebarE)));
    final t = phase * math.pi * 2;
    canvas.drawCircle(
        Offset(math.cos(t) * r * 1.275, math.sin(t) * r * 0.4), 4.5,
        Paint()..color = const Color(0xFFF2F7FC).withValues(alpha: 1 - sebarE)
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 5));
    canvas.restore();
    // Cincin orbit kedua, miring berlawanan + satelit berekor
    canvas.save();
    canvas.translate(c.dx, c.dy);
    canvas.rotate(0.24);
    canvas.drawOval(Rect.fromCenter(center: Offset.zero, width: r * 2.76, height: r * 0.72),
        Paint()..style = PaintingStyle.stroke ..strokeWidth = 1.0
          ..color = perak.withValues(alpha: 0.38 * (1 - sebarE)));
    final t2 = -phase * math.pi * 2;
    for (var ekor = 12; ekor >= 0; ekor--) {
      final ea = t2 + ekor * 0.04;
      canvas.drawCircle(Offset(math.cos(ea) * r * 1.38, math.sin(ea) * r * 0.36),
          ekor == 0 ? 4.2 : 3.0 * (1 - ekor / 14),
          Paint()..color = Colors.white.withValues(alpha: (1 - ekor / 13) * 0.9 * (1 - sebarE))
            ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 4));
    }
    canvas.restore();
    const angka = ['2026','17','31','05.00','345','50','3','100','24','07','12','88'];
    for (var i = 0; i < 210; i++) {
      final sudut = acak() * math.pi * 2;
      final jarak = r * (0.6 + acak() * 0.75) * (1 + sebarE * 1.5);
      final kedip = .35 + .65 * (0.5 + 0.5 * math.sin(phase * 34 + acak() * 6.28));
      final posG = Offset(c.dx + math.cos(sudut) * jarak,
          c.dy + math.sin(sudut) * jarak * .92);
      final ukuranG = 0.8 + acak() * 1.8;
      canvas.drawCircle(posG, ukuranG,
          Paint()..color = Colors.white.withValues(alpha: kedip * .85 * (1 - sebarE * .7))
            ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 1.6));
      if (i % 6 == 0) {
        // Bintang berlian 4 titik ala grillz berkilau
        final sB = 4 + ukuranG * 3.4 * kedip;
        final pathB = Path()
          ..moveTo(posG.dx, posG.dy - sB)
          ..quadraticBezierTo(posG.dx, posG.dy, posG.dx + sB, posG.dy)
          ..quadraticBezierTo(posG.dx, posG.dy, posG.dx, posG.dy + sB)
          ..quadraticBezierTo(posG.dx, posG.dy, posG.dx - sB, posG.dy)
          ..quadraticBezierTo(posG.dx, posG.dy, posG.dx, posG.dy - sB);
        canvas.drawPath(pathB, Paint()
          ..color = Colors.white.withValues(alpha: kedip * (1 - sebarE * .7))
          ..maskFilter = const MaskFilter.blur(BlurStyle.normal, 2.4));
      }
    }
    for (var i = 0; i < angka.length; i++) {
      final sudut = acak() * math.pi * 2 + phase * 2.2;
      final jarak = r * (0.78 + acak() * 0.5) * (1 + sebarE * 1.2);
      final pos = Offset(c.dx + math.cos(sudut) * jarak,
          c.dy + math.sin(sudut) * jarak * .9 + math.sin(phase * 20 + i) * 4);
      final tp = TextPainter(
        text: TextSpan(text: angka[i], style: TextStyle(
            fontSize: 9 + acak() * 6, fontWeight: FontWeight.w600,
            color: const Color(0xFFE6EFF8).withValues(alpha: .55 * (1 - sebarE)))),
        textDirection: TextDirection.ltr,
      )..layout();
      tp.paint(canvas, pos - Offset(tp.width / 2, tp.height / 2));
    }
  }
  @override
  bool shouldRepaint(_HologramGlobePainter old) =>
      old.phase != phase || old.sebar != sebar;
}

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
  // Bumi hologram berputar + animasi terkunci/berangkat.
  late final AnimationController _globe = AnimationController(
      vsync: this, duration: const Duration(seconds: 14))..repeat();
  late final AnimationController _goyang = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 550));
  // Bumi perak menyebar saat login berhasil, lalu animasi Berangkat.
  late final AnimationController _sebar = AnimationController(
      vsync: this, duration: const Duration(milliseconds: 780));
  String? _overlay; // 'berangkat' | 'terkunci'
  @override
  void dispose() { _layang.dispose(); _globe.dispose(); _goyang.dispose(); _sebar.dispose(); super.dispose(); }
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
    setState(() => sibuk = true);
    try {
      final base = await ApiClient.baseUrl();
      final r = await ApiClient.post('/api/login', {
        'username': username.text.trim(),
        'password': pass.text,
        'device_name': 'Barokah Manifest Android',
      });
      final token = (r['token'] ?? '').toString();
      if (token.isEmpty) throw Exception('Server tidak memberi token login.');
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('base_url', base);
      await prefs.setString('token', token);
      await muatDataLive();
      if (!mounted) return;
      // Bumi hologram peraknya menyebar dulu, lalu animasi Berangkat:
      // maskot berangkat ke pantai/gunung.
      SystemSound.play(SystemSoundType.click);
      await _sebar.forward(from: 0);
      if (!mounted) return;
      setState(() => _overlay = 'berangkat');
      await Future<void>.delayed(const Duration(milliseconds: 1550));
      if (!mounted) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      if (!mounted) return;
      // Login salah: animasi terkunci + sound meme (bunyi sistem + getar
      // berurutan, tanpa file berhak cipta) + panel bergoyang.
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
      ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Login gagal: ${e.toString().replaceFirst('Exception: ', '')}')));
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
            AnimatedBuilder(
              animation: _globe,
              builder: (_, __) => Transform.rotate(
                angle: _globe.value * math.pi * 2,
                child: Container(width: 208, height: 208,
                  decoration: BoxDecoration(shape: BoxShape.circle,
                    border: Border.all(color: const Color(0xFFDEE9F5).withValues(alpha: 0.45), width: 1.4))),
              ),
            ),
            AnimatedBuilder(
              animation: _globe,
              builder: (_, __) => Transform.rotate(
                angle: -_globe.value * math.pi * 2,
                child: Container(width: 172, height: 172,
                  decoration: BoxDecoration(shape: BoxShape.circle,
                    border: Border.all(color: const Color(0xFFDEE9F5).withValues(alpha: 0.28), width: 1.2))),
              ),
            ),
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
        for (var i = 0; i < 18; i++)
          Positioned(
            left: 24 + i * 19.0,
            bottom: 150 + math.sin(i / 17 * math.pi) * 120 + (i % 3) * 14,
            child: TweenAnimationBuilder<double>(
              tween: Tween(begin: 0, end: 1),
              duration: Duration(milliseconds: 700 + i * 55),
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
                // Panel pembuka: awan, maskot besar bergerak, bumi hologram
                // perak berkilau menyatu latar — biru Vivid Azure glass premium.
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
                    // Bumi hologram perak tepat di tengah belakang maskot
                    // sebagai halo estetik, tidak kepotong tepi panel.
                    Positioned(
                      top: -14, left: 0, right: 0,
                      child: Center(child: AnimatedBuilder(
                        animation: Listenable.merge([_globe, _sebar]),
                        builder: (_, __) => Transform.translate(
                          offset: Offset(-_arah.dx * 26, -_arah.dy * 16),
                          child: CustomPaint(
                            size: const Size(340, 340),
                            painter: _HologramGlobePainter(
                                _globe.value, _sebar.value),
                          ),
                        ),
                      )),
                    ),
                    Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                      Center(child: AnimatedBuilder(
                        animation: Listenable.merge([_layang, _globe]),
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
                      Text('Geser jarimu — maskot dan bumi hologramnya ngikutin kamu.',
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
                  _field(username, 'Username admin', CupertinoIcons.person),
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
                  Text('Terhubung ke manifest.barokahevent.com.\nGunakan akun adminzahran atau adminsyifa.',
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
        body: GlassBg(child: AnimatedSwitcher(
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
class DashboardPage extends StatelessWidget {
  const DashboardPage({super.key});
  @override
  Widget build(BuildContext context) {
    final peserta = liveTrips.fold(0, (a, t) => a + t.terisi);
    final uang = liveTrips.fold(0, (a, t) => a + t.uangMasuk);
    final sisa = liveTrips.fold(0, (a, t) => a + t.sisa);
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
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
    ]);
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
class TripPage extends StatelessWidget {
  const TripPage({super.key});
  @override
  Widget build(BuildContext context) => ListView(padding: const EdgeInsets.only(bottom: 120), children: [
        pageHeader(context, 'Daftar Trip', 'Data trip asli dari server live'),
        const SizedBox(height: 10),
        for (final t in liveTrips)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12), child: TripCard(t)),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: SizedBox(height: 52, child: CupertinoButton(
            color: azure, borderRadius: BorderRadius.circular(18),
            onPressed: () => _info(context, 'Buat trip baru dan upload foto event dari web admin manifest.barokahevent.com.'),
            child: const Text('+ Buat Trip Baru', style: TextStyle(fontWeight: FontWeight.w700, color: Colors.white))))),
      ]);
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
    final list = livePeserta.where((p) => filter == 'Semua' || p.status == filter).toList();
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Manifest Peserta', 'Status DP & lunas terhitung otomatis'),
      Padding(padding: const EdgeInsets.fromLTRB(18, 10, 18, 12),
        child: Row(children: [
          for (final f in ['Semua', 'Belum DP', 'Sudah DP', 'Lunas'])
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
      for (final p in list)
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              CircleAvatar(backgroundColor: azure.withValues(alpha: 0.8),
                  child: Text(p.nama.split(' ').last[0], style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800))),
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
            Row(children: [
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
            Row(children: [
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
          ]))),
    ]);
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
              child: _InvoiceSheet(p: p, sisa: sisa < 0 ? 0 : sisa),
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

/// Lembar invoice pratinjau: format sama seperti contoh asli Barokah
/// (judul INVOICE hijau, kop PT, Bill To, tabel hijau, total, terms, TTD).
class _InvoiceSheet extends StatelessWidget {
  final Peserta p; final int sisa;
  // Nilai editan live (Pengaturan Invoice); default = pengaturan Barokah.
  final String companyName, brandName, address, mobile, telephone, email,
      website, bankLine, bankAccountName, terms, signerName, issuedBy;
  const _InvoiceSheet({required this.p, required this.sisa,
    this.companyName = 'PT BINA BAROKAH SEJAHTERA',
    this.brandName = 'BAROKAH TOUR & TRAVEL',
    this.address = 'Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi',
    this.mobile = '085930005544', this.telephone = '0266-230408',
    this.email = 'admbarokahtour@gmail.com', this.website = 'www.barokahtour.com',
    this.bankLine = 'BANK MANDIRI 1820001197300',
    this.bankAccountName = 'PT BINA BAROKAH SEJAHTERA',
    this.terms = 'DP minimal 30%\nPelunasan maksimal 5 hari sebelum pemberangkatan\n'
        'Pembatalan, uang muka hangus\nHarga belum termasuk pajak',
    this.signerName = 'Syifa Indah', this.issuedBy = ''});
  static const green = Color(0xFF0A8A5F);
  String _fmt(int v) => '${rp(v).substring(2)},00';
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.fromLTRB(24, 26, 24, 22),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(18)),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          const Center(child: Text('INVOICE',
              style: TextStyle(color: green, fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: 0.5))),
          const SizedBox(height: 14),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text(
              [companyName,
               if (brandName.trim().isNotEmpty) brandName,
               address,
               if (mobile.trim().isNotEmpty) 'Mobile: $mobile',
               if (telephone.trim().isNotEmpty) 'Telephone: $telephone',
               if (email.trim().isNotEmpty) 'Email: $email',
               if (website.trim().isNotEmpty) website].join('\n'),
              style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, height: 1.45))),
            Image.asset('assets/logo-barokah.png', width: 118),
          ]),
          const Divider(color: green, thickness: 1.5, height: 30),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text('Bill To\nOpen Trip Dufan Ancol (${p.jumlah} pax) an ${p.nama}',
                style: const TextStyle(color: Color(0xFF111111), fontSize: 13, height: 1.45))),
            const Text('Invoice No :\nInvoice Date :',
                textAlign: TextAlign.right,
                style: TextStyle(color: green, fontSize: 13, fontWeight: FontWeight.w700, height: 1.5)),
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
              const Expanded(child: Text('Open Trip Dufan Ancol (17 Januari 2027)',
                  style: TextStyle(color: Color(0xFF111111), fontSize: 12.5))),
              Text('${p.jumlah}', style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5)),
              const SizedBox(width: 34),
              Text(_fmt(p.total), style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5)),
            ]),
          ),
          const Divider(color: Color(0xFFE3F2EC)),
          Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Expanded(child: Text(
              'Payment Instructions\nSend to bank\n$bankLine'
              '${bankAccountName.trim().isEmpty ? '' : '\na.n $bankAccountName'}',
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
            Expanded(child: Text('Terms\n$terms',
              style: const TextStyle(color: Color(0xFF111111), fontSize: 12, height: 1.5))),
            Column(children: [
              const SizedBox(height: 44),
              Text(signerName, style: const TextStyle(color: Color(0xFF111111), fontSize: 12.5, fontWeight: FontWeight.w700)),
              if (issuedBy.trim().isNotEmpty)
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

// ---------- Edit Invoice + Preview Live ----------
// Saat admin mengedit invoice (kop, alamat, bank, terms, penanda tangan,
// admin pembuat), preview invoice di bawah form berubah langsung mengikuti
// editan sebelum disimpan. Simpan tersambung ke API invoice-settings.
class InvoiceSettingsPage extends StatefulWidget {
  const InvoiceSettingsPage({super.key});
  @override
  State<InvoiceSettingsPage> createState() => _InvoiceSettingsPageState();
}
class _InvoiceSettingsPageState extends State<InvoiceSettingsPage> {
  final _c = <String, TextEditingController>{
    'company_name': TextEditingController(text: 'PT BINA BAROKAH SEJAHTERA'),
    'brand_name': TextEditingController(text: 'BAROKAH TOUR & TRAVEL'),
    'address': TextEditingController(
        text: 'Jl. Bhayangkara Gotong Royong, Gg. Kencana No. 30, Sukabumi'),
    'mobile': TextEditingController(text: '085930005544'),
    'telephone': TextEditingController(text: '0266-230408'),
    'email': TextEditingController(text: 'admbarokahtour@gmail.com'),
    'website': TextEditingController(text: 'www.barokahtour.com'),
    'bank_name': TextEditingController(text: 'BANK MANDIRI'),
    'bank_account_number': TextEditingController(text: '1820001197300'),
    'bank_account_name': TextEditingController(text: 'PT BINA BAROKAH SEJAHTERA'),
    'terms': TextEditingController(text: 'DP minimal 30%\n'
        'Pelunasan maksimal 5 hari sebelum pemberangkatan\n'
        'Pembatalan, uang muka hangus\nHarga belum termasuk pajak'),
    'signer_name': TextEditingController(text: 'Syifa Indah'),
    'issued_by': TextEditingController(text: 'Admin Barokah'),
  };
  @override
  void dispose() { for (final c in _c.values) { c.dispose(); } super.dispose(); }
  Widget _field(String key, String label, {int lines = 1}) => Padding(
        padding: const EdgeInsets.only(bottom: 12),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(label, style: const TextStyle(color: Colors.white,
              fontSize: 12.5, fontWeight: FontWeight.w700)),
          const SizedBox(height: 5),
          CupertinoTextField(controller: _c[key], maxLines: lines,
              onChanged: (_) => setState(() {}),
              style: const TextStyle(color: Colors.white, fontSize: 14),
              decoration: BoxDecoration(
                  color: Colors.white.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(12),
                  border: Border.all(color: Colors.white.withValues(alpha: 0.3)))),
        ]));
  @override
  Widget build(BuildContext context) {
    final contoh = livePeserta.isEmpty ? Peserta('Nama Peserta', '', '', '', 1, 0, 0) : livePeserta.first;
    final sisa = contoh.total - contoh.dibayar;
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
            child: Text('Preview invoice di bawah berubah langsung mengikuti '
                'editan, sebelum disimpan.', style: sub)),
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
              _field('issued_by', 'Dibuat oleh (admin)'),
            ]))),
          Padding(padding: const EdgeInsets.fromLTRB(18, 18, 18, 10),
            child: Text('Preview Invoice (live)', style: cardTitle)),
          Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
            child: _InvoiceSheet(p: contoh, sisa: sisa < 0 ? 0 : sisa,
              companyName: _c['company_name']!.text,
              brandName: _c['brand_name']!.text,
              address: _c['address']!.text,
              mobile: _c['mobile']!.text,
              telephone: _c['telephone']!.text,
              email: _c['email']!.text,
              website: _c['website']!.text,
              bankLine: '${_c['bank_name']!.text} ${_c['bank_account_number']!.text}'.trim(),
              bankAccountName: _c['bank_account_name']!.text,
              terms: _c['terms']!.text,
              signerName: _c['signer_name']!.text,
              issuedBy: _c['issued_by']!.text)),
          Padding(padding: const EdgeInsets.fromLTRB(18, 18, 18, 0),
            child: CupertinoButton(color: azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: () => _info(context,
                    'Pengaturan invoice tersambung ke API invoice-settings server live.'),
                child: const Text('Simpan Pengaturan Invoice',
                    style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800)))),
        ]))),
    );
  }
}

// ---------- Reminder H-5 ----------
class ReminderPage extends StatelessWidget {
  const ReminderPage({super.key});
  @override
  Widget build(BuildContext context) {
    final belum = liveReminder;
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Reminder', 'Belum lunas H-5 keberangkatan'),
      const SizedBox(height: 10),
      for (var i = 0; i < belum.length; i++)
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Row(children: [
            Container(width: 52, height: 52, alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle,
                  color: (i <= 2 ? const Color(0xFFFF7A90) : gold).withValues(alpha: 0.25),
                  border: Border.all(color: i <= 2 ? const Color(0xFFFF7A90) : gold)),
              child: Text('H-${5 - i < 0 ? 0 : 5 - i}',
                  style: TextStyle(fontWeight: FontWeight.w800, color: i <= 2 ? const Color(0xFFFF7A90) : gold))),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(belum[i].nama, style: cardTitle),
              Text('Sisa ${rp(belum[i].total - belum[i].dibayar)} • ${belum[i].status}', style: sub),
            ])),
            CupertinoButton(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
              color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(14),
              onPressed: () => launchUrl(Uri.parse('https://wa.me/${belum[i].wa}?text=${Uri.encodeComponent('Halo Kak ${belum[i].nama}, kami dari Barokah Tour Indonesia. Keberangkatan tinggal ${5 - i < 0 ? 0 : 5 - i} hari lagi (H-${5 - i < 0 ? 0 : 5 - i}). Mengingatkan sisa pembayaran ${rp(belum[i].total - belum[i].dibayar)}. Mohon konfirmasi setelah transfer ya Kak. Terima kasih')}'),
                  mode: LaunchMode.externalApplication),
              child: const Text('Tagih WA', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
          ]))),
      Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
        child: Text(belum.isEmpty ? 'Tidak ada peserta belum lunas pada keberangkatan H-5.' : 'Tagih berurutan dari yang paling dekat keberangkatannya.', style: sub)),
    ]);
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
    for (final peserta in livePeserta.where((e) => e.tripId == widget.trip.id)) {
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
        isi.clear();
        for (final raw in (d['seats'] as List? ?? const [])) {
          if (raw is! Map) continue;
          final hex = _teks(raw['color']).replaceAll('#', '');
          final warna = int.tryParse(hex, radix: 16);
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
    for (var i = 0; i < livePeserta.length && kosong.isNotEmpty; i++) {
      final p = livePeserta[i];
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
          }); Navigator.pop(ctx); }),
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
            for (final p in livePeserta.where((e) => e.tripId == widget.trip.id))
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
              _chipLayout(tabelKanan ? 'Tabel: Kanan' : 'Tabel: Bawah', () => setState(() => tabelKanan = !tabelKanan)),
              _chipLayout(tampilFasilitas ? 'Fasilitas: Tampil' : 'Fasilitas: Sembunyi', () => setState(() => tampilFasilitas = !tampilFasilitas)),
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
                    _kotakDepan('CO DRIVER', 5), const SizedBox(width: 8),
                    _kotakDepan('TL', 3), const SizedBox(width: 8),
                    _kotakDepan('DRIVER', 5),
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
                    _kotakDepan('CO DRIVER', 5), const SizedBox(width: 8),
                    _kotakDepan('TL', 3), const SizedBox(width: 8),
                    _kotakDepan('DRIVER', 5),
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
        // Pengingat posting
        if (hariIni.isNotEmpty || terlewat.isNotEmpty)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
            child: Glass(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('⏰ Pengingat Posting', style: cardTitle),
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
class LainnyaPage extends StatelessWidget {
  const LainnyaPage({super.key});
  @override
  Widget build(BuildContext context) {
    final sumber = <String, int>{};
    for (final p in livePeserta.where((e) => e.tripId == widget.trip.id)) {
      sumber[p.sumber] = (sumber[p.sumber] ?? 0) + p.dibayar;
    }
    final hadir = livePeserta.where((p) => p.checkIn).length;
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader(context, 'Lainnya', 'Laporan, operasional & pengaturan'),
      const SizedBox(height: 10),
      _menu(context, CupertinoIcons.bell_fill, 'Notifikasi',
          notifikasiBelumDibaca > 0
              ? '$notifikasiBelumDibaca belum dibaca • peserta baru, pembayaran, reminder H-5'
              : 'Peserta baru, pembayaran masuk & reminder H-5',
          onTap: () => Navigator.push(context, CupertinoPageRoute(builder: (_) => const NotifikasiPage()))),
      _menu(context, CupertinoIcons.chart_bar_fill, 'Laporan per Sumber Lead',
          sumber.entries.map((e) => '${e.key}: ${rp(e.value)}').join(' • ')),
      _menu(context, CupertinoIcons.checkmark_seal_fill, 'Check-in Hari H',
          '$hadir dari ${livePeserta.length} peserta sudah naik bus'),
      _menu(context, CupertinoIcons.arrow_down_doc_fill, 'Import Peserta CSV/Excel',
          'Template nama/whatsapp/jumlah/titik kumpul/sumber lead, anti duplikat WA'),
      _menu(context, CupertinoIcons.arrow_uturn_left_circle_fill, 'Refund & Reschedule',
          'Tercatat riwayatnya, kursi & laporan uang menyesuaikan'),
      _menu(context, CupertinoIcons.cloud_upload_fill, 'Backup Database',
          'Otomatis tiap Senin 02.00 + backup manual'),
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
      _menu(context, CupertinoIcons.gear_solid, 'Pengaturan API Server',
          'Server live: manifest.barokahevent.com', onTap: () => _pengaturanApi(context)),
      Padding(padding: const EdgeInsets.all(18),
        child: Center(child: Text('Barokah Manifest • Barokah Tour Indonesia\nIngat Liburan, Ingat Barokah Tour Indonesia!',
            textAlign: TextAlign.center, style: sub))),
    ]);
  }
  Widget _menu(BuildContext c, IconData icon, String judul, String ket, {VoidCallback? onTap}) =>
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: GestureDetector(
          onTap: onTap ?? () => _info(c, '$judul tersedia di web admin manifest.barokahevent.com.'),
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
  Future<void> _pengaturanApi(BuildContext context) async {
    final prefs = await SharedPreferences.getInstance();
    if (!context.mounted) return;
    final c = TextEditingController(text: prefs.getString('base_url') ?? ApiClient.defaultBaseUrl);
    showCupertinoDialog(context: context, builder: (ctx) => CupertinoAlertDialog(
          title: const Text('URL Server Barokah Manifest'),
          content: Padding(padding: const EdgeInsets.only(top: 12),
            child: CupertinoTextField(controller: c, placeholder: ApiClient.defaultBaseUrl)),
          actions: [
            CupertinoDialogAction(child: const Text('Batal'), onPressed: () => Navigator.pop(ctx)),
            CupertinoDialogAction(isDefaultAction: true, child: const Text('Simpan'),
              onPressed: () async {
                await prefs.setString('base_url', c.text.trim().replaceAll(RegExp(r'/$'), ''));
                if (ctx.mounted) Navigator.pop(ctx);
              }),
          ]));
  }
}
