import 'dart:convert';
import 'dart:ui';
import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

// Barokah Manifest — Flutter, iOS-style glassmorphism premium.
// Role: Admin saja. Bahasa Indonesia. Aksen Vivid Azure #00AAFF.
const azure = Color(0xFF00AAFF);
const azureDeep = Color(0xFF0077CC);
const navy = Color(0xFF06283D);
const gold = Color(0xFFFFBC11);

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

/// Klien API siap nyambung ke server Laravel Barokah Manifest.
/// Base URL + token diatur admin di menu Pengaturan (tersimpan di HP).
/// Endpoint server Laravel (token Bearer, role Admin): POST /api/login,
/// GET /api/trips,
/// GET /api/trips/{id}/participants, POST /api/participants/{id}/payments,
/// POST /api/participants/{id}/check-in, GET /api/participants/{id}/invoice,
/// GET/PUT /api/trips/{id}/seat-map, PUT/DELETE /api/trips/{id}/seat-map/seats/{no},
/// POST /api/trips/{id}/seat-map/swap, POST /api/trips/{id}/seat-map/auto-fill,
/// GET /api/reminders,
/// GET /api/reports/lead-sources, POST /api/import, POST /api/backup,
/// GET /api/marketing/dashboard, GET/POST/PUT/DELETE /api/marketing/contents,
/// POST /api/marketing/contents/{id}/mark-posted,
/// GET/POST/PUT/DELETE /api/marketing/ideas, POST /api/marketing/ideas/{id}/convert,
/// GET /api/marketing/report, PUT /api/marketing/monthly-stat.
class ApiClient {
  static Future<String> baseUrl() async =>
      (await SharedPreferences.getInstance()).getString('base_url') ?? '';
  static Future<String> token() async =>
      (await SharedPreferences.getInstance()).getString('token') ?? '';
  static Future<Map<String, String>> _headers() async => {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        if ((await token()).isNotEmpty) 'Authorization': 'Bearer ${await token()}',
      };
  static Future<dynamic> get(String path) async {
    final r = await http.get(Uri.parse('${await baseUrl()}$path'), headers: await _headers());
    if (r.statusCode >= 400) throw Exception('Server ${r.statusCode}');
    return jsonDecode(r.body);
  }
  static Future<dynamic> put(String path, Map<String, dynamic> body) async {
    final r = await http.put(Uri.parse('${await baseUrl()}$path'),
        headers: await _headers(), body: jsonEncode(body));
    if (r.statusCode >= 400) throw Exception('Server ${r.statusCode}');
    return jsonDecode(r.body);
  }
  static Future<dynamic> delete(String path) async {
    final r = await http.delete(Uri.parse('${await baseUrl()}$path'), headers: await _headers());
    if (r.statusCode >= 400) throw Exception('Server ${r.statusCode}');
    return jsonDecode(r.body);
  }
  static Future<dynamic> post(String path, Map<String, dynamic> body) async {
    final r = await http.post(Uri.parse('${await baseUrl()}$path'),
        headers: await _headers(), body: jsonEncode(body));
    if (r.statusCode >= 400) throw Exception('Server ${r.statusCode}');
    return jsonDecode(r.body);
  }
}

// ---------- Model + data contoh demo UI (bukan data peserta asli) ----------
class Trip {
  final String nama, tanggal, tujuan;
  final int harga, kuota, terisi, uangMasuk;
  const Trip(this.nama, this.tanggal, this.tujuan, this.harga, this.kuota, this.terisi, this.uangMasuk);
  int get sisa => kuota - terisi;
}
class Peserta {
  final String nama, wa, titik, sumber;
  final int jumlah, dibayar, total;
  bool checkIn;
  Peserta(this.nama, this.wa, this.titik, this.sumber, this.jumlah, this.dibayar, this.total, {this.checkIn = false});
  String get status => dibayar <= 0 ? 'Belum DP' : (dibayar >= total ? 'Lunas' : 'Sudah DP');
  Color get statusColor => status == 'Lunas' ? const Color(0xFF2EE6A8) : (status == 'Sudah DP' ? gold : const Color(0xFFFF7A90));
}
const demoTrips = [
  Trip('Open Trip Dufan Ancol', '17 Jan 2027', 'Ancol, Jakarta', 345000, 50, 38, 9870000),
  Trip('Open Trip Dufan Ancol', '31 Jan 2027', 'Ancol, Jakarta', 345000, 50, 21, 4830000),
  Trip('Bromo–Yogyakarta', '29–31 Jan 2027', 'Bromo & Yogyakarta', 1555000, 40, 27, 31450000),
];
final demoPeserta = [
  Peserta('Contoh Peserta A', '6281200000001', 'Bundaran Sukaraja', 'Instagram', 2, 690000, 690000, checkIn: true),
  Peserta('Contoh Peserta B', '6281200000002', 'Toserba Slamet', 'TikTok', 1, 150000, 345000),
  Peserta('Contoh Peserta C', '6281200000003', 'Alun-alun Cisaat', 'WhatsApp', 3, 0, 1035000),
  Peserta('Contoh Peserta D', '6281200000004', 'Searah Tol Parungkuda', 'Facebook', 1, 345000, 345000),
];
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
          const Positioned(top: 180, left: -120, child: _Orb(280, Color(0x3D5AC8FA))),
          const Positioned(bottom: 60, left: -80, child: _Orb(300, Color(0x4700E5FF))),
          const Positioned(bottom: -70, right: -50, child: _Orb(210, Color(0x2EFFBC11))),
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

Widget demoBadge() => Container(
      padding: const EdgeInsets.symmetric(horizontal: 11, vertical: 5),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [Color(0xFFFFE29A), gold]),
        borderRadius: BorderRadius.circular(99),
        border: Border.all(color: Colors.white.withValues(alpha: 0.65)),
        boxShadow: [BoxShadow(color: gold.withValues(alpha: 0.35), blurRadius: 16, offset: const Offset(0, 6))],
      ),
      child: const Text('Data contoh demo UI', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: navy)),
    );

// ---------- Login ----------
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});
  @override
  State<LoginScreen> createState() => _LoginScreenState();
}
class _LoginScreenState extends State<LoginScreen> {
  final email = TextEditingController(), pass = TextEditingController();
  bool sibuk = false;
  Future<void> masuk() async {
    setState(() => sibuk = true);
    try {
      final base = await ApiClient.baseUrl();
      if (base.isNotEmpty) {
        final r = await ApiClient.post('/api/login', {'email': email.text, 'password': pass.text});
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString('token', (r['token'] ?? '').toString());
      }
      if (!mounted) return;
      Navigator.pushReplacement(context, CupertinoPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Login gagal: $e')));
    } finally {
      if (mounted) setState(() => sibuk = false);
    }
  }
  @override
  Widget build(BuildContext context) => Scaffold(
        body: GlassBg(
          child: Center(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(24),
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                ClipRRect(borderRadius: BorderRadius.circular(28),
                    child: Image.asset('assets/icon-512.png', width: 104, height: 104)),
                const SizedBox(height: 18),
                Text('Barokah Manifest', style: h1),
                Text('Manifest peserta • DP • Lunas • Tagih WA', style: sub),
                const SizedBox(height: 26),
                Glass(child: Column(children: [
                  _field(email, 'Email admin', CupertinoIcons.mail),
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
                  Text('Server belum diatur? Masuk untuk melihat demo UI.\nAtur URL server di menu Lainnya → Pengaturan API.',
                      textAlign: TextAlign.center, style: sub),
                ])),
              ]),
            ),
          ),
        ),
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

Widget pageHeader(String judul, String keterangan) => Padding(
      padding: const EdgeInsets.fromLTRB(22, 22, 22, 8),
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
        demoBadge(),
      ]),
    );

// ---------- Dashboard ----------
class DashboardPage extends StatelessWidget {
  const DashboardPage({super.key});
  @override
  Widget build(BuildContext context) {
    final peserta = demoTrips.fold(0, (a, t) => a + t.terisi);
    final uang = demoTrips.fold(0, (a, t) => a + t.uangMasuk);
    final sisa = demoTrips.fold(0, (a, t) => a + t.sisa);
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader('Halo, Admin', 'Ringkasan Barokah Tour Indonesia hari ini'),
      Padding(padding: const EdgeInsets.all(18), child: Glass(child: Column(
        crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Uang masuk', style: sub),
          Text(rp(uang), style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, color: Colors.white)),
          const SizedBox(height: 6),
          Text('Dari ${demoTrips.length} keberangkatan aktif', style: sub),
        ]))),
      Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
        child: Row(children: [
          _stat('Trip aktif', '${demoTrips.length}', CupertinoIcons.bus),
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
      for (final t in demoTrips) Padding(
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
              widthFactor: (t.terisi / t.kuota).clamp(0, 1).toDouble(),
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

// ---------- Trip ----------
class TripPage extends StatelessWidget {
  const TripPage({super.key});
  @override
  Widget build(BuildContext context) => ListView(padding: const EdgeInsets.only(bottom: 120), children: [
        pageHeader('Daftar Trip', 'Template Dufan & Bromo–Yogyakarta siap pakai'),
        const SizedBox(height: 10),
        for (final t in demoTrips)
          Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12), child: TripCard(t)),
        Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
          child: SizedBox(height: 52, child: CupertinoButton(
            color: azure, borderRadius: BorderRadius.circular(18),
            onPressed: () => _info(context, 'Buat trip baru tersambung ke POST /api/trips setelah server diatur.'),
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
    final list = demoPeserta.where((p) => filter == 'Semua' || p.status == filter).toList();
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader('Manifest Peserta', 'Status DP & lunas terhitung otomatis'),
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
                Text('${p.jumlah} orang • ${p.titik} • dari ${p.sumber}', style: sub),
              ])),
              Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
                decoration: BoxDecoration(color: p.statusColor.withValues(alpha: 0.22), borderRadius: BorderRadius.circular(99),
                    border: Border.all(color: p.statusColor)),
                child: Text(p.status, style: TextStyle(color: p.statusColor, fontSize: 11, fontWeight: FontWeight.w800))),
            ]),
            const SizedBox(height: 10),
            Text('Dibayar ${rp(p.dibayar)} dari ${rp(p.total)}', style: sub),
            const SizedBox(height: 10),
            Row(children: [
              _aksi(CupertinoIcons.chat_bubble_fill, p.status == 'Lunas' ? 'Bukti Lunas' : 'Tagih WA',
                  () => _wa(p)),
              const SizedBox(width: 8),
              _aksi(CupertinoIcons.money_dollar_circle_fill, 'Catat Bayar',
                  () => _info(context, 'Catat pembayaran tersambung ke API setelah server diatur.')),
              const SizedBox(width: 8),
              _aksi(p.checkIn ? CupertinoIcons.checkmark_circle_fill : CupertinoIcons.circle,
                  p.checkIn ? 'Sudah naik' : 'Check-in',
                  () => setState(() => p.checkIn = !p.checkIn)),
            ]),
            if (p.dibayar > 0) ...[
              const SizedBox(height: 8),
              Row(children: [
                _aksi(CupertinoIcons.doc_text_fill, 'Kirim Invoice WA', () => _invoiceWa(p)),
              ]),
            ],
          ]))),
    ]);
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
  Future<void> _invoiceWa(Peserta p) async {
    // Teks sama dengan invoice Laravel (Participant::invoiceText).
    // Saat tersambung server, ambil invoice_text dari
    // GET /api/participants/{id}/invoice agar nomor invoice resmi.
    final sisa = p.total - p.dibayar;
    final teks = Uri.encodeComponent(
        'Halo Kak ${p.nama}, terima kasih 🙏\n\n'
        '*INVOICE / BUKTI PEMBAYARAN*\n'
        'Barokah Tour Indonesia\n\n'
        'Trip: Open Trip Dufan Ancol\n'
        'Tanggal keberangkatan: 17 Januari 2027\n'
        'Jumlah peserta: ${p.jumlah} orang\n'
        'Titik kumpul: ${p.titik}\n\n'
        'Total tagihan: ${rp(p.total)}\n'
        'Sudah dibayar: ${rp(p.dibayar)}\n'
        'Sisa pelunasan: ${rp(sisa < 0 ? 0 : sisa)}\n'
        'Status: ${p.status.toUpperCase()}\n\n'
        '${p.status == 'Lunas' ? 'Pembayaran Kakak sudah LUNAS ✅ Kursi sudah terkunci.' : 'DP Kakak sudah kami terima dan kursi sudah terkunci. Sisa pelunasan mohon dibayar sebelum keberangkatan ya Kak.'}\n\n'
        '— Barokah Tour Indonesia');
    await launchUrl(Uri.parse('https://wa.me/${p.wa}?text=$teks'), mode: LaunchMode.externalApplication);
  }
  Future<void> _wa(Peserta p) async {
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

// ---------- Reminder H-7 / H-3 ----------
class ReminderPage extends StatelessWidget {
  const ReminderPage({super.key});
  @override
  Widget build(BuildContext context) {
    final belum = demoPeserta.where((p) => p.status != 'Lunas').toList();
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader('Reminder', 'Belum lunas H-7 & H-3 keberangkatan'),
      const SizedBox(height: 10),
      for (var i = 0; i < belum.length; i++)
        Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
          child: Glass(child: Row(children: [
            Container(width: 52, height: 52, alignment: Alignment.center,
              decoration: BoxDecoration(shape: BoxShape.circle,
                  color: (i == 0 ? const Color(0xFFFF7A90) : gold).withValues(alpha: 0.25),
                  border: Border.all(color: i == 0 ? const Color(0xFFFF7A90) : gold)),
              child: Text(i == 0 ? 'H-3' : 'H-7',
                  style: TextStyle(fontWeight: FontWeight.w800, color: i == 0 ? const Color(0xFFFF7A90) : gold))),
            const SizedBox(width: 14),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(belum[i].nama, style: cardTitle),
              Text('Sisa ${rp(belum[i].total - belum[i].dibayar)} • ${belum[i].status}', style: sub),
            ])),
            CupertinoButton(padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 9),
              color: const Color(0xFF25D366), borderRadius: BorderRadius.circular(14),
              onPressed: () => launchUrl(Uri.parse('https://wa.me/${belum[i].wa}'),
                  mode: LaunchMode.externalApplication),
              child: const Text('Tagih WA', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: 13))),
          ]))),
      Padding(padding: const EdgeInsets.symmetric(horizontal: 18),
        child: Text('Tagih berurutan dari yang paling dekat keberangkatannya.', style: sub)),
    ]);
  }
}


// ---------- Denah Duduk (sama seperti contoh denah Barokah) ----------
// Preset bus besar 50 / medium 33 / Hiace 15 / Elf 19 / custom 1-100,
// klik kursi untuk pilih peserta/nama manual/warna rombongan/label nomor,
// tukar kursi, isi otomatis, bagikan teks WA. Tersambung ke API seat-map
// setelah server diatur; di bawah ini demo UI dengan data contoh.
class KursiIsi {
  String nama; Color warna; String label;
  KursiIsi(this.nama, this.warna, [this.label = '']);
}
const paletKursi = [
  Color(0xFFFFE699), Color(0xFFC6EFCE), Color(0xFFF8BBD0), Color(0xFFD1C4E9),
  Color(0xFFBBDEFB), Color(0xFFFFCC80), Color(0xFFB2DFDB), Color(0xFFF0F4C3),
  Color(0xFFFFCDD2), Color(0xFFD7CCC8), Color(0xFFC5CAE9), Color(0xFFDCEDC8),
];
class DenahPage extends StatefulWidget {
  final Trip trip;
  const DenahPage({super.key, this.trip = const Trip('Open Trip Ancol – Dufan', '20 Des 2026', 'Ancol, Jakarta', 335000, 50, 48, 0)});
  @override
  State<DenahPage> createState() => _DenahPageState();
}
class _DenahPageState extends State<DenahPage> {
  int total = 50, kiri = 2, kanan = 2, belakang = 6;
  String preset = 'Bus Besar 50';
  int? tukarDari;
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
    const contoh = ['Contoh 1','Contoh 2','Contoh 3','Contoh 4','Contoh 5','Contoh 6','Contoh 7','Contoh 8','Contoh 9','Contoh 10','Contoh 11','Contoh 12'];
    for (var i = 0; i < contoh.length; i++) {
      isi[i + 1] = KursiIsi(contoh[i], paletKursi[(i ~/ 2) % paletKursi.length]);
    }
  }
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
  void isiOtomatis() {
    final kosong = [for (var n = 1; n <= total; n++) if (!isi.containsKey(n)) n];
    var terisi = 0;
    for (var i = 0; i < demoPeserta.length && kosong.isNotEmpty; i++) {
      final p = demoPeserta[i];
      for (var j = 0; j < p.jumlah && kosong.isNotEmpty; j++) {
        isi[kosong.removeAt(0)] = KursiIsi(j == 0 ? p.nama : '${p.nama} (${j + 1})',
            paletKursi[i % paletKursi.length]);
        terisi++;
      }
    }
    setState(() {});
    _info(context, terisi > 0 ? '$terisi kursi terisi otomatis dari manifest contoh.' : 'Tidak ada kursi kosong.');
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
    if (tukarDari != null && tukarDari != no) {
      setState(() {
        final a = isi.remove(tukarDari), b = isi.remove(no);
        if (b != null) isi[tukarDari!] = b;
        if (a != null) isi[no] = a;
        tukarDari = null;
      });
      return;
    }
    final sekarang = isi[no];
    final namaC = TextEditingController(text: sekarang?.nama ?? '');
    final labelC = TextEditingController(text: sekarang?.label ?? '');
    var warna = sekarang?.warna ?? paletKursi.first;
    showModalBottomSheet<void>(
      context: context, isScrollControlled: true, backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(builder: (ctx, setSheet) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(ctx).viewInsets.bottom),
        child: Glass(radius: 28, child: Column(mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text('Kursi $no${sekarang != null ? ' — ${sekarang.nama}' : ' (kosong)'}', style: cardTitle),
          const SizedBox(height: 10),
          Wrap(spacing: 8, runSpacing: 8, children: [
            for (final p in demoPeserta)
              GestureDetector(onTap: () => setSheet(() => namaC.text = p.nama),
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
              onPressed: () {
                setState(() {
                  if (namaC.text.trim().isEmpty && labelC.text.trim().isEmpty) {
                    isi.remove(no);
                  } else {
                    isi[no] = KursiIsi(namaC.text.trim(), warna, labelC.text.trim());
                  }
                });
                Navigator.pop(ctx);
              },
              child: const Text('Simpan Kursi', style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700)))),
            const SizedBox(width: 8),
            Expanded(child: CupertinoButton(color: Colors.white.withValues(alpha: 0.16),
              borderRadius: BorderRadius.circular(14),
              onPressed: () { setState(() => isi.remove(no)); Navigator.pop(ctx); },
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
        Padding(padding: const EdgeInsets.fromLTRB(18, 14, 18, 0),
          child: Row(children: [
            CupertinoButton(padding: EdgeInsets.zero, onPressed: () => Navigator.pop(context),
              child: const Icon(CupertinoIcons.chevron_left, color: Colors.white, size: 26)),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Denah Duduk', style: h1),
              Text('${widget.trip.nama} • ketuk kursi untuk mengatur', style: sub),
            ])),
            demoBadge(),
          ])),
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
          color: k?.warna ?? Colors.white,
          border: Border.all(color: tukarDari == no ? const Color(0xFFF28C13) : const Color(0xFF5B7A8A),
              width: tukarDari == no ? 2.5 : 1.2)),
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
// Pilihan Zahran 1, 6, 4, 3. Data contoh demo UI; tersambung ke API
// /api/marketing/* setelah server diatur.
class KontenDemo {
  String judul, platform, format, status; // Draft|Terjadwal|Terposting
  DateTime? jadwal;
  int views, engagement, followerBaru;
  KontenDemo(this.judul, this.platform, this.format, this.status, this.jadwal,
      {this.views = 0, this.engagement = 0, this.followerBaru = 0});
}
class IdeDemo {
  String judul, jenis, kategori, isi; // Ide|Hook|Audio
  bool dipakai;
  IdeDemo(this.judul, this.jenis, this.kategori, this.isi, {this.dipakai = false});
}
final demoKonten = <KontenDemo>[
  KontenDemo('Contoh Konten Terposting', 'Instagram', 'Reels', 'Terposting',
      DateTime.now().subtract(const Duration(days: 2)), views: 12500, engagement: 980, followerBaru: 45),
  KontenDemo('Contoh Jadwal Hari Ini', 'TikTok', 'Video', 'Terjadwal',
      DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day, 19)),
  KontenDemo('Contoh Jadwal Terlewat', 'Facebook', 'Foto', 'Terjadwal',
      DateTime.now().subtract(const Duration(days: 1))),
  KontenDemo('Contoh Draft Carousel', 'Instagram', 'Carousel', 'Draft', null),
];
final demoIde = <IdeDemo>[
  IdeDemo('Contoh Hook Pembuka', 'Hook', 'Relatable / Lucu', 'Kerja terus, liburannya kapan?'),
  IdeDemo('Contoh Ide Dokumentasi', 'Ide', 'Dokumentasi Trip', 'Momen peserta naik bus sampai pulang.'),
  IdeDemo('Contoh Audio Trending', 'Audio', 'Promo', 'Nama audio + bagian chorus-nya.'),
];

class MarketingPage extends StatefulWidget {
  const MarketingPage({super.key});
  @override
  State<MarketingPage> createState() => _MarketingPageState();
}
class _MarketingPageState extends State<MarketingPage> {
  String tab = 'Konten';
  bool _hariIni(DateTime? d) => d != null &&
      d.year == DateTime.now().year && d.month == DateTime.now().month && d.day == DateTime.now().day;
  bool _terlewat(KontenDemo k) => k.status != 'Terposting' && k.jadwal != null &&
      k.jadwal!.isBefore(DateTime(DateTime.now().year, DateTime.now().month, DateTime.now().day));

  @override
  Widget build(BuildContext context) {
    final terposting = demoKonten.where((k) => k.status == 'Terposting').length;
    final hariIni = demoKonten.where((k) => k.status != 'Terposting' && _hariIni(k.jadwal)).toList();
    final terlewat = demoKonten.where(_terlewat).toList();
    return Scaffold(
      body: GlassBg(child: ListView(padding: const EdgeInsets.only(bottom: 40), children: [
        Padding(padding: const EdgeInsets.fromLTRB(22, 18, 22, 6),
          child: Row(children: [
            GestureDetector(onTap: () => Navigator.pop(context),
                child: const Icon(CupertinoIcons.chevron_back, color: Colors.white, size: 26)),
            const SizedBox(width: 6),
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text('Digital Marketing', style: h1),
              Text('Pusat konten • bank ide • laporan bulanan', style: sub)])),
            demoBadge(),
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

  Widget _barisPengingat(KontenDemo k, String label, Color warna) => Padding(
        padding: const EdgeInsets.only(top: 10),
        child: Row(children: [
          Container(padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
            decoration: BoxDecoration(color: warna.withValues(alpha: 0.25), borderRadius: BorderRadius.circular(99)),
            child: Text(label, style: TextStyle(color: warna, fontSize: 11, fontWeight: FontWeight.w800))),
          const SizedBox(width: 10),
          Expanded(child: Text('${k.judul}\n${k.platform} • ${k.format}', style: sub)),
          CupertinoButton(color: azure, borderRadius: BorderRadius.circular(12),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
            onPressed: () => setState(() { k.status = 'Terposting'; }),
            child: const Text('Terposting', style: TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w700))),
        ]));

  List<Widget> _tabKonten() => [
        for (final k in demoKonten)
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
                    onPressed: () => setState(() { k.status = 'Terposting'; k.jadwal ??= DateTime.now(); }),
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
        for (final i in demoIde)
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
                    onPressed: () => setState(() {
                      i.dipakai = true;
                      demoKonten.add(KontenDemo(i.judul, 'Instagram',
                          i.jenis == 'Audio' ? 'Reels' : 'Video', 'Draft', null));
                      tab = 'Konten';
                    }),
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
    final posted = demoKonten.where((k) => k.status == 'Terposting').toList();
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
          baris('Peserta dari digital', 'dari manifest'),
          baris('Uang masuk dari digital', 'dari manifest'),
          const SizedBox(height: 12),
          Text('Angka peserta & uang masuk dihitung server dari manifest sumber '
              'Instagram/TikTok/Facebook. Export PDF/CSV ada di web: menu Digital '
              'Marketing → Laporan Bulanan.', style: sub),
        ]))),
    ];
  }

  Future<void> _tambahKonten() async {
    final c = TextEditingController();
    final judul = await _dialogJudul('Konten Baru', 'Judul konten', c);
    if (judul == null || judul.trim().isEmpty) return;
    setState(() => demoKonten.add(KontenDemo(judul.trim(), 'Instagram', 'Reels', 'Draft', null)));
  }

  Future<void> _tambahIde() async {
    final c = TextEditingController();
    final judul = await _dialogJudul('Bank Ide & Hook', 'Judul ide / hook / audio', c);
    if (judul == null || judul.trim().isEmpty) return;
    setState(() => demoIde.add(IdeDemo(judul.trim(), 'Ide', 'Lainnya', '')));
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

// ---------- Lainnya: laporan, check-in, import, refund, backup, API ----------
class LainnyaPage extends StatelessWidget {
  const LainnyaPage({super.key});
  @override
  Widget build(BuildContext context) {
    final sumber = <String, int>{};
    for (final p in demoPeserta) {
      sumber[p.sumber] = (sumber[p.sumber] ?? 0) + p.dibayar;
    }
    final hadir = demoPeserta.where((p) => p.checkIn).length;
    return ListView(padding: const EdgeInsets.only(bottom: 120), children: [
      pageHeader('Lainnya', 'Laporan, operasional & pengaturan'),
      const SizedBox(height: 10),
      _menu(context, CupertinoIcons.chart_bar_fill, 'Laporan per Sumber Lead',
          sumber.entries.map((e) => '${e.key}: ${rp(e.value)}').join(' • ')),
      _menu(context, CupertinoIcons.checkmark_seal_fill, 'Check-in Hari H',
          '$hadir dari ${demoPeserta.length} peserta contoh sudah naik bus'),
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
          'Custom kop, alamat, bank, terms & profil penanda tangan (upload TTD) — tersambung ke API invoice-settings & invoice-signers'),
      _menu(context, CupertinoIcons.gear_solid, 'Pengaturan API Server',
          'Atur URL server Laravel & token login admin', onTap: () => _pengaturanApi(context)),
      Padding(padding: const EdgeInsets.all(18),
        child: Center(child: Text('Barokah Manifest • Barokah Tour Indonesia\nIngat Liburan, Ingat Barokah Tour Indonesia!',
            textAlign: TextAlign.center, style: sub))),
    ]);
  }
  Widget _menu(BuildContext c, IconData icon, String judul, String ket, {VoidCallback? onTap}) =>
      Padding(padding: const EdgeInsets.fromLTRB(18, 0, 18, 12),
        child: GestureDetector(
          onTap: onTap ?? () => _info(c, '$judul tersambung ke API server setelah URL diatur di Pengaturan API.'),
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
    final c = TextEditingController(text: prefs.getString('base_url') ?? '');
    showCupertinoDialog(context: context, builder: (ctx) => CupertinoAlertDialog(
          title: const Text('URL Server Barokah Manifest'),
          content: Padding(padding: const EdgeInsets.only(top: 12),
            child: CupertinoTextField(controller: c, placeholder: 'https://manifest.barokahtour.id')),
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
