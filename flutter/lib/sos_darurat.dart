import 'dart:async';

import 'package:flutter/cupertino.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:geolocator/geolocator.dart';
import 'package:url_launcher/url_launcher.dart';

// SOS Darurat Lapangan — alarm yang TIDAK BISA DIMATIKAN penerima.
//
// Alur (permintaan pemilik): tour leader menekan SOS -> semua akun
// yang sedang login (Owner, Admin, Digital Marketing, tour leader
// lain) menerima notifikasi darurat yang menyala terus (ongoing,
// tidak bisa digeser/dismiss, bunyi alarm + getar berulang) dan
// layar merah penuh di aplikasi yang tidak bisa ditutup/back oleh
// penerima. Alarm HANYA berhenti bila server menyatakan SOS tidak
// aktif lagi: ditangani Owner/Admin (POST ack) atau dibatalkan
// pengirim sendiri (POST cancel). Penerima lain tidak punya tombol
// matikan/tutup sama sekali.
//
// Kontrak API server (token Bearer <redacted> ApiClient di main.dart,
// diakses lewat callback agar tidak circular import):
//   GET  /api/sos/active        -> {sos: [{id, name, username, role,
//        trip, message, lat, lng, accuracy, ago, created_at,
//        status, whatsapp}]}
//   POST /api/sos               {latitude, longitude, accuracy,
//        message} -> {ok, sos: {...}}
//   POST /api/sos/{id}/ack      {}  (hanya Owner/Admin)
//   POST /api/sos/{id}/cancel   {}  (pengirim sendiri)
//
// Notifikasi memakai pola native yang SUDAH ADA di aplikasi ini
// (MethodChannel ".../notif" + ManifestNotif.kt), bukan paket
// flutter_local_notifications baru: native memberi kontrol penuh
// FLAG_INSISTENT (bunyi SOS Morse berulang), ongoing/no-clear,
// fullScreenIntent, dan kategori alarm tanpa dependensi tambahan.
//
// BATAS JUJUR (jangan diklaim lebih):
// - Polling 12 detik hanya jalan selama aplikasi terbuka / proses
//   masih hidup di latar belakang. Aplikasi yang ditutup total /
//   dibunuh Android dibangunkan FCM push (lib/fcm_sos.dart +
//   ManifestFcmService.kt) BILA FCM sudah diaktifkan
//   (google-services.json terpasang + server mengirim push);
//   sebelum itu status aplikasi "FCM belum aktif" dan SOS hanya
//   sampai lewat polling. Polling tetap penentu keadaan akhir.
// - Android 14+: fullScreenIntent butuh izin khusus pengguna
//   (USE_FULL_SCREEN_INTENT dibatasi untuk aplikasi telepon/alarm);
//   tanpa izin itu notifikasi tetap ongoing + heads-up + bunyi,
//   tapi layar penuh baru tampil saat aplikasi dibuka. Layar SOS
//   menampilkan tombol pengaturan bila izin belum diberikan.
// - Pengguna yang mematikan izin notifikasi / menurunkan
//   kepentingan channel SOS di pengaturan HP tidak bisa dipaksa
//   dari aplikasi; layar merah di dalam aplikasi tetap tampil.
// - iOS: folder ios/ belum ada di repo ini. Saat dibuat nanti
//   wajib ditambah: entitlement time-sensitive
//   (com.apple.developer.usernotifications.time-sensitive) +
//   interruption level timeSensitive, background modes
//   (remote-notification, location), dan izin lokasi di Info.plist.
//   Critical alert iOS butuh entitlement khusus persetujuan Apple
//   dan TIDAK diklaim di sini. Selama belum ada implementasi iOS,
//   yang jalan di iOS hanya polling + layar merah saat aplikasi
//   terbuka (channel native Android tidak ada, ditangkap diam).

typedef SosGet = Future<dynamic> Function(String path);
typedef SosPost = Future<dynamic> Function(
    String path, Map<String, dynamic> body);

const _kanalNotifSos =
    MethodChannel('id.barokahtour.barokah_manifest/notif');
const _merahSos = Color(0xFFC62828);
const _merahGelapSos = Color(0xFF7F1010);

/// Label tampil role pengirim SOS. Nilai internal server
/// 'operasional' tampil "Admin" (Teh Syifa itu Admin); label yang
/// sudah jadi dari server diteruskan apa adanya.
String labelRoleSos(dynamic mentah) {
  final r = '${mentah ?? ''}'.trim();
  return switch (r.toLowerCase()) {
    'operasional' || 'admin' => 'Admin',
    'marketing' => 'Digital Marketing',
    'tour_leader' => 'Tour Leader',
    'owner' => 'Owner',
    '' => '—',
    _ => r,
  };
}

/// Siapa boleh menekan "Tangani" (ack): HANYA Owner dan Admin
/// (role internal 'operasional'). Marketing/tour leader penerima
/// tidak bisa mematikan alarm. Server tetap menegakkan ini di API;
/// fungsi ini hanya menentukan tombol tampil atau tidak.
bool sosBolehTangani(String? peran) {
  final r = (peran ?? '').trim().toLowerCase();
  return r == 'owner' || r == 'operasional' || r == 'admin';
}

double? _angkaSos(dynamic v) {
  if (v is num) return v.toDouble();
  return double.tryParse('${v ?? ''}'.replaceAll(',', '.'));
}

int _intSos(dynamic v) {
  if (v is num) return v.toInt();
  return int.tryParse('${v ?? ''}'.trim()) ?? 0;
}

/// ago server: detik (angka), teks siap tampil, atau ISO timestamp.
String agoTeksSos(dynamic ago) {
  if (ago == null) return '';
  if (ago is num) {
    final d = ago.round();
    if (d < 60) return '$d dtk lalu';
    if (d < 3600) return '${d ~/ 60} mnt lalu';
    if (d < 86400) return '${d ~/ 3600} jam lalu';
    return '${d ~/ 86400} hari lalu';
  }
  final teks = '$ago'.trim();
  final waktu = DateTime.tryParse(teks);
  if (waktu != null) {
    final selisih = DateTime.now().difference(waktu.toLocal()).inSeconds;
    if (selisih >= 0) return agoTeksSos(selisih);
  }
  return teks;
}

/// Satu SOS aktif dari server.
class SosDarurat {
  final int id;
  final int? eventVersion;
  final String locationSource;
  final int? locationAgeSeconds;
  final String locationRecordedAt;
  final String name;
  final String username;
  final String roleMentah;
  final String trip;
  final String message;
  final double? lat;
  final double? lng;
  final double? accuracy;
  final String agoTeks;
  final String createdAt;
  final String status;
  final String whatsapp;

  const SosDarurat({
    required this.id,
    this.eventVersion,
    this.locationSource = '',
    this.locationAgeSeconds,
    this.locationRecordedAt = '',
    required this.name,
    required this.username,
    required this.roleMentah,
    required this.trip,
    required this.message,
    required this.lat,
    required this.lng,
    required this.accuracy,
    required this.agoTeks,
    required this.createdAt,
    required this.status,
    required this.whatsapp,
  });

  String get roleLabel => labelRoleSos(roleMentah);

  String get locationStatus {
    if (lat == null || lng == null) return 'Lokasi tidak tersedia — hubungi pengirim';
    final parsedTime = DateTime.tryParse(locationRecordedAt);
    final age = parsedTime != null
        ? DateTime.now().difference(parsedTime).inSeconds
        : locationAgeSeconds;
    final ageText = age == null || age < 0 ? 'usia tidak diketahui' : agoTeksSos(age);
    if (locationSource == 'gps' && age != null && age >= 0 && age <= 120) {
      return 'GPS terukur • $ageText';
    }
    return 'Posisi terakhir / belum terverifikasi • $ageText. Konfirmasi lewat telepon/WA.';
  }

  /// Endpoint /active seharusnya hanya berisi yang aktif; status
  /// selesai/ditangani/dibatalkan tetap disaring di klien agar
  /// alarm tidak menyala untuk SOS yang sudah beres bila server
  /// suatu saat mengirimkannya.
  bool get aktif {
    final s = status.trim().toLowerCase();
    return !const {
      'acknowledged', 'ack', 'ditangani', 'handled', 'resolved',
      'selesai', 'cancelled', 'canceled', 'dibatalkan', 'closed',
    }.contains(s);
  }

  bool milikSendiri(String? usernameSaya) {
    final saya = (usernameSaya ?? '').trim().toLowerCase();
    return saya.isNotEmpty && username.trim().toLowerCase() == saya;
  }

  /// Pengirim sendiri boleh membatalkan; orang lain tidak.
  bool bolehDibatalkanOleh(String? usernameSaya) =>
      milikSendiri(usernameSaya);

  factory SosDarurat.dariJson(Map<String, dynamic> j) {
    final tripMentah = j['trip'];
    return SosDarurat(
      id: _intSos(j['id']),
      eventVersion: _positiveSosInt(j['event_version']),
      locationSource: '${j['location_source'] ?? ''}',
      locationAgeSeconds: int.tryParse('${j['location_age_seconds'] ?? ''}'),
      locationRecordedAt: '${j['location_recorded_at'] ?? ''}', 
      name: '${j['name'] ?? j['username'] ?? 'Tanpa nama'}'.trim(),
      username: '${j['username'] ?? ''}'.trim(),
      roleMentah: '${j['role'] ?? ''}'.trim(),
      trip: tripMentah is Map
          ? '${tripMentah['name'] ?? ''}'.trim()
          : '${tripMentah ?? ''}'.trim(),
      message: '${j['message'] ?? ''}'.trim(),
      lat: _angkaSos(j['lat'] ?? j['latitude']),
      lng: _angkaSos(j['lng'] ?? j['longitude']),
      accuracy: _angkaSos(j['accuracy']),
      agoTeks: agoTeksSos(j['ago']),
      createdAt: '${j['created_at'] ?? ''}'.trim(),
      status: '${j['status'] ?? ''}'.trim(),
      whatsapp: '${j['whatsapp'] ?? ''}'.trim(),
    );
  }
}

/// Parse respons GET /api/sos/active ({sos: [...]}) secara toleran:
/// daftar langsung / kunci data juga diterima, item bukan-Map dan
/// SOS tidak aktif dibuang.
List<SosDarurat> parseSosAktif(dynamic respons) {
  final daftar = switch (respons) {
    Map m => m['sos'] ?? m['data'],
    List l => l,
    _ => null,
  };
  if (daftar is! List) return const [];
  return [
    for (final item in daftar)
      if (item is Map)
        SosDarurat.dariJson(Map<String, dynamic>.from(item)),
  ].where((s) => s.aktif && s.id > 0).toList();
}

/// Strict parser for cancellation-authoritative snapshots. A malformed
/// successful response is not evidence that all emergencies ended.
int? _positiveSosInt(dynamic v) {
  final parsed = v is int ? v : v is String ? int.tryParse(v.trim()) : null;
  return parsed != null && parsed > 0 ? parsed : null;
}

List<SosDarurat>? parseSosSnapshot(dynamic response) {
  final rows = switch (response) {
    Map m => m['sos'] ?? m['data'],
    List l => l,
    _ => null,
  };
  if (rows is! List) return null;
  final ids = <int>{};
  final result = <SosDarurat>[];
  for (final row in rows) {
    if (row is! Map) return null;
    final id = _positiveSosInt(row['id']);
    if (id == null || id > 2147483647 || !ids.add(id)) return null;
    if (row['event_version'] != null && _positiveSosInt(row['event_version']) == null) return null;
    final status = '${row['status'] ?? ''}'.trim().toLowerCase();
    if (!const {'aktif', 'active', 'acknowledged', 'ack', 'ditangani', 'handled',
      'resolved', 'selesai', 'cancelled', 'canceled', 'dibatalkan', 'closed'}.contains(status)) return null;
    final item = SosDarurat.dariJson(Map<String, dynamic>.from(row));
    if (item.aktif) result.add(item);
  }
  return result;
}

/// Nomor WA/telepon dinormalkan ke format internasional tanpa
/// tanda + (08... -> 628...), untuk wa.me dan tel:.
String normalisasiNomorSos(String mentah) {
  var d = mentah.replaceAll(RegExp(r'\D'), '');
  if (d.startsWith('0')) d = '62${d.substring(1)}';
  return d;
}

Uri? uriWaSos(SosDarurat sos) {
  final nomor = normalisasiNomorSos(sos.whatsapp);
  if (nomor.length < 9) return null;
  final teks = Uri.encodeComponent(
      'Halo ${sos.name}, ini tim Barokah. SOS darurat Anda kami '
      'terima, Anda di mana dan kondisinya bagaimana?');
  return Uri.parse('https://wa.me/$nomor?text=$teks');
}

Uri? uriTeleponSos(SosDarurat sos) {
  final nomor = normalisasiNomorSos(sos.whatsapp);
  if (nomor.length < 9) return null;
  return Uri.parse('tel:+$nomor');
}

/// Manager polling SOS global selama aplikasi terbuka/login.
/// Dimulai Shell sesudah login, berhenti saat logout/401
/// (bersihkanStateSesi di main.dart memanggil [berhenti]).
class SosDaruratManager {
  /// SOS aktif terakhir dari polling (termasuk milik sendiri,
  /// untuk status pengirim di panel Sharelock).
  static final aktif = ValueNotifier<List<SosDarurat>>(const []);

  /// Izin Android terakhir yang dilaporkan native:
  /// notif = POST_NOTIFICATIONS, fullScreen = fullScreenIntent.
  /// null = belum diketahui / bukan Android.
  static final izin =
      ValueNotifier<({bool notif, bool fullScreen})?>(null);

  static Timer? _timer;
  static bool _jalan = false;
  static bool _sedangPoll = false;
  static int _generasi = 0;
  static SosGet? _get;
  static SosPost? _post;
  static String? Function()? _peran;
  static String? Function()? _username;
  static GlobalKey<NavigatorState>? _navigatorKey;
  static Widget Function(SosDarurat sos)? _halamanPeta;
  static Route<void>? _ruteSos;
  static bool _layarTampil = false;
  static String? _usernameDariMe;
  static bool _izinNotifDimintaSesiIni = false;

  static String? get usernameSaya {
    final dariProvider = _username?.call()?.trim();
    if (dariProvider != null && dariProvider.isNotEmpty) {
      return dariProvider;
    }
    return _usernameDariMe;
  }

  static String? get peranSaya => _peran?.call();

  static void mulai({
    required SosGet get,
    required SosPost post,
    required String? Function() peran,
    required String? Function() username,
    required GlobalKey<NavigatorState> navigatorKey,
    required Widget Function(SosDarurat sos) halamanPeta,
  }) {
    _get = get;
    _post = post;
    _peran = peran;
    _username = username;
    _navigatorKey = navigatorKey;
    _halamanPeta = halamanPeta;
    if (_jalan) {
      unawaited(segarkan());
      return;
    }
    _jalan = true;
    _generasi++;
    // Persist enabled state for the native service after an authenticated Shell.
    unawaited(_nativeEnable());
    // Izin notifikasi diminta sekali per sesi aplikasi: tanpa
    // izin ini alarm SOS tidak berbunyi di luar aplikasi.
    // Owner/tour leader bisa belum pernah diminta izin oleh
    // jalur pengingat biasa. Sistem tidak menampilkan dialog
    // bila izin sudah diberikan / ditolak permanen.
    if (!_izinNotifDimintaSesiIni) {
      _izinNotifDimintaSesiIni = true;
      unawaited(() async {
        try {
          await _kanalNotifSos.invokeMethod<void>('mintaIzin');
        } catch (_) {}
      }());
    }
    // Username bisa kosong pada login cache offline (role dari
    // snapshot, username tidak ikut tersimpan): resolusi sekali
    // dari /api/me di latar belakang agar SOS sendiri tidak
    // dianggap SOS orang lain. Polling SOS tidak menunggu ini.
    unawaited(_resolusiUsername(_generasi));
    unawaited(segarkan());
    _timer = Timer.periodic(
        const Duration(seconds: 12), (_) => unawaited(segarkan()));
  }

  /// Berhenti total: polling mati, notifikasi alarm dibatalkan,
  /// layar SOS ditutup. Dipanggil logout/401/ganti akun dan
  /// Shell dispose. SOS di server TIDAK ikut dibatalkan.
  static void berhenti({bool clearNative = true}) {
    _generasi++;
    _jalan = false;
    _timer?.cancel();
    _timer = null;
    _usernameDariMe = null;
    aktif.value = const [];
    izin.value = null;
    if (clearNative) unawaited(_nativeBerhenti());
    _tutupLayar();
  }

  static Future<void> _resolusiUsername(int generasi) async {
    if (usernameSaya != null) return;
    try {
      final r = await _get?.call('/api/me');
      if (generasi != _generasi || !_jalan) return;
      final user = r is Map ? (r['data'] ?? r['user'] ?? r) : null;
      final u = user is Map ? '${user['username'] ?? ''}'.trim() : '';
      if (u.isEmpty) return;
      _usernameDariMe = u;
      // Nilai ulang daftar yang sudah terlanjur tampil: bila
      // ternyata SOS sendiri, alarm/layar merah harus berhenti.
      if (aktif.value.isNotEmpty) unawaited(segarkan());
    } catch (_) {
      // Offline/401 ditangani jalur sesi utama; polling SOS tetap
      // jalan dan SOS tak dikenal diperlakukan sebagai SOS orang
      // lain (lebih aman untuk darurat daripada diam).
    }
  }

  /// Satu putaran polling. Kegagalan jaringan TIDAK mematikan
  /// alarm yang sedang menyala (daftar lama dipertahankan);
  /// alarm hanya berhenti bila server menjawab SOS tidak aktif.
  static Future<void> segarkan() async {
    final get = _get;
    if (!_jalan || get == null || _sedangPoll) return;
    _sedangPoll = true;
    final generasi = _generasi;
    try {
      final revision = await _nativeRevision();
      if (generasi != _generasi || !_jalan) return;
      final r = await get('/api/sos/active');
      if (generasi != _generasi || !_jalan) return;
      final daftar = parseSosSnapshot(r);
      if (daftar == null) return;
      final orangLain = daftar.where((s) => !s.milikSendiri(usernameSaya)).toList();
      if (revision != null && !await _nativeSnapshot(revision, orangLain)) return;
      if (generasi != _generasi || !_jalan) return;
      _terapkan(daftar);
    } catch (_) {
      // Server/jaringan gagal: pertahankan keadaan terakhir.
    } finally {
      _sedangPoll = false;
    }
  }

  static void _terapkan(List<SosDarurat> daftar) {
    aktif.value = daftar;
    final orangLain =
        daftar.where((s) => !s.milikSendiri(usernameSaya)).toList();
    if (orangLain.isEmpty) {
      // Tidak ada SOS orang lain (kosong, atau hanya milik
      // sendiri): alarm + layar merah berhenti. Status SOS
      // sendiri tetap tampil di panel pengirim.
      _tutupLayar();
      return;
    }
    _tampilkanLayar();
  }

  /// Catat SOS yang baru saja dikirim dari HP ini agar status
  /// "terkirim" langsung tampil, lalu polling untuk konfirmasi.
  static void catatTerkirim(SosDarurat sos) {
    if (!aktif.value.any((s) => s.id == sos.id)) {
      aktif.value = [...aktif.value, sos];
    }
    unawaited(segarkan());
  }

  /// Tangani (ack) — hanya Owner/Admin, ditegakkan server.
  /// Alarm berhenti sesudah polling berikutnya menyatakan SOS
  /// tidak aktif; bila polling gagal, alarm tetap menyala dan
  /// tombol bisa ditekan lagi.
  static Future<void> tangani(int id) async {
    final post = _post;
    if (post == null) throw StateError('Sesi belum siap.');
    await post('/api/sos/$id/ack', {});
    await segarkan();
  }

  /// Batalkan SOS sendiri (pengirim). Sama seperti ack: keadaan
  /// akhir ditentukan polling, bukan asumsi klien.
  static Future<void> batalkan(int id) async {
    final post = _post;
    if (post == null) throw StateError('Sesi belum siap.');
    await post('/api/sos/$id/cancel', {});
    await segarkan();
  }

  static Future<void> _nativeEnable() async {
    try { await _kanalNotifSos.invokeMethod<void>('sosEnable'); } catch (_) {}
  }

  static Future<int?> _nativeRevision() async {
    try { return await _kanalNotifSos.invokeMethod<int>('sosRevision'); } catch (_) { return null; }
  }

  static Future<bool> _nativeSnapshot(int revision, List<SosDarurat> daftar) async {
    try {
      final result = await _kanalNotifSos.invokeMethod<dynamic>('sosSnapshot', {
        'revision': revision,
        'rows': [for (final s in daftar) {'id': s.id, 'version': s.eventVersion}],
      });
      if (result is! Map || result['applied'] != true) return false;
      izin.value = (notif: result['izinNotif'] == true, fullScreen: result['fullScreen'] == true);
      return true;
    } catch (_) { return false; }
  }

  static Future<void> _nativeBerhenti() async {
    try {
      await _kanalNotifSos.invokeMethod<void>('sosDisable');
    } catch (_) {}
  }

  static void _tampilkanLayar() {
    if (_layarTampil) return;
    final nav = _navigatorKey?.currentState;
    if (nav == null) return;
    _layarTampil = true;
    final rute = MaterialPageRoute<void>(
      fullscreenDialog: true,
      settings: const RouteSettings(name: 'sos-darurat'),
      builder: (_) => LayarSosDarurat(
        peran: () => peranSaya,
        username: () => usernameSaya,
        onTangani: tangani,
        onBatalkan: batalkan,
        onLihatPeta: (context, sos) {
          final halaman = _halamanPeta;
          if (halaman == null) return;
          // Peta dibuka DI ATAS layar SOS: tombol kembali dari
          // peta kembali ke layar SOS, bukan keluar dari alarm.
          Navigator.of(context).push(
              CupertinoPageRoute(builder: (_) => halaman(sos)));
        },
      ),
    );
    _ruteSos = rute;
    unawaited(nav.push(rute).whenComplete(() {
      _layarTampil = false;
      if (identical(_ruteSos, rute)) _ruteSos = null;
    }));
  }

  static void _tutupLayar() {
    final rute = _ruteSos;
    final nav = _navigatorKey?.currentState;
    if (rute == null || nav == null) return;
    _ruteSos = null;
    _layarTampil = false;
    if (rute.isCurrent) {
      nav.pop();
    } else {
      // Pengguna sedang di peta di atas layar SOS: cabut layar
      // SOS di bawahnya saja, peta tidak ikut ditutup.
      nav.removeRoute(rute);
    }
  }
}

/// Layar merah penuh SOS. Penerima TIDAK bisa menutup/back;
/// hanya Tangani (Owner/Admin), Batalkan (pengirim), Lihat Peta,
/// Telepon/WA. Layar ditutup manager saat polling menyatakan
/// SOS tidak aktif lagi.
class LayarSosDarurat extends StatefulWidget {
  final String? Function() peran;
  final String? Function() username;
  final Future<void> Function(int id) onTangani;
  final Future<void> Function(int id) onBatalkan;
  final void Function(BuildContext context, SosDarurat sos)
      onLihatPeta;

  const LayarSosDarurat({
    super.key,
    required this.peran,
    required this.username,
    required this.onTangani,
    required this.onBatalkan,
    required this.onLihatPeta,
  });

  @override
  State<LayarSosDarurat> createState() => _LayarSosDaruratState();
}

class _LayarSosDaruratState extends State<LayarSosDarurat> {
  int? _sibukId;
  String? _error;

  Future<void> _konfirmasiTangani(SosDarurat sos) async {
    final ya = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('SOS sudah ditangani?'),
        content: Text(
          'Alarm SOS ${sos.name} akan berhenti di SEMUA HP '
          'penerima. Tekan hanya bila pengirim sudah benar-benar '
          'ditangani/dihubungi.',
        ),
        actions: [
          CupertinoDialogAction(
            child: const Text('Belum'),
            onPressed: () => Navigator.pop(ctx, false),
          ),
          CupertinoDialogAction(
            isDefaultAction: true,
            child: const Text('Ya, Tangani'),
            onPressed: () => Navigator.pop(ctx, true),
          ),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    await _jalankan(sos, () => widget.onTangani(sos.id));
  }

  Future<void> _konfirmasiBatalkan(SosDarurat sos) async {
    final ya = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Batalkan SOS Anda?'),
        content: const Text(
          'Alarm berhenti di semua HP penerima. Lakukan hanya '
          'bila Anda sudah aman / SOS terkirim karena salah tekan.',
        ),
        actions: [
          CupertinoDialogAction(
            child: const Text('Tidak'),
            onPressed: () => Navigator.pop(ctx, false),
          ),
          CupertinoDialogAction(
            isDestructiveAction: true,
            child: const Text('Ya, Batalkan SOS Saya'),
            onPressed: () => Navigator.pop(ctx, true),
          ),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    await _jalankan(sos, () => widget.onBatalkan(sos.id));
  }

  Future<void> _jalankan(
      SosDarurat sos, Future<void> Function() aksi) async {
    setState(() {
      _sibukId = sos.id;
      _error = null;
    });
    try {
      await aksi();
    } catch (e) {
      if (mounted) {
        setState(() => _error =
            'Gagal mengirim ke server ($e). Alarm tetap menyala, '
            'coba lagi.');
      }
    } finally {
      if (mounted) setState(() => _sibukId = null);
    }
  }

  Future<void> _buka(Uri? uri, String gagal) async {
    if (uri == null) return;
    try {
      final ok =
          await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!ok && mounted) setState(() => _error = gagal);
    } catch (_) {
      if (mounted) setState(() => _error = gagal);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      // Penerima tidak bisa back/tutup layar SOS. Layar hanya
      // ditutup manager saat server menyatakan SOS selesai.
      canPop: false,
      child: Scaffold(
        backgroundColor: _merahGelapSos,
        body: SafeArea(
          child: ValueListenableBuilder<List<SosDarurat>>(
            valueListenable: SosDaruratManager.aktif,
            builder: (context, daftar, _) {
              // Semua SOS aktif tampil (termasuk milik sendiri
              // dengan tombol Batalkan bila ada SOS orang lain).
              final tampil = daftar;
              return ListView(
                padding: const EdgeInsets.fromLTRB(18, 22, 18, 28),
                children: [
                  const Icon(CupertinoIcons.exclamationmark_triangle_fill,
                      size: 54, color: Colors.white),
                  const SizedBox(height: 10),
                  const Text(
                    'SOS DARURAT',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                      fontSize: 34,
                      fontWeight: FontWeight.w800,
                      color: Colors.white,
                      letterSpacing: 1.2,
                    ),
                  ),
                  const SizedBox(height: 6),
                  const Text(
                    'Alarm ini menyala terus dan tidak bisa '
                    'dimatikan/digeser. Berhenti hanya setelah '
                    'ditangani Owner/Admin atau dibatalkan pengirim.',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                        fontSize: 13.5, height: 1.45, color: Colors.white),
                  ),
                  if (_error != null) ...[
                    const SizedBox(height: 12),
                    Container(
                      padding: const EdgeInsets.all(12),
                      decoration: BoxDecoration(
                        color: Colors.white,
                        borderRadius: BorderRadius.circular(14),
                      ),
                      child: Text(_error!,
                          style: const TextStyle(
                              fontSize: 13,
                              fontWeight: FontWeight.w700,
                              color: _merahSos)),
                    ),
                  ],
                  const SizedBox(height: 16),
                  if (tampil.isEmpty)
                    const Text(
                      'SOS sudah ditangani/dibatalkan. Layar ini '
                      'menutup sendiri…',
                      textAlign: TextAlign.center,
                      style: TextStyle(color: Colors.white, fontSize: 14),
                    ),
                  for (final sos in tampil) _kartuSos(sos),
                  _peringatanIzin(),
                  const SizedBox(height: 14),
                  const Text(
                    'Catatan: alarm berbunyi selama aplikasi terbuka '
                    'atau prosesnya masih hidup, dan lewat push FCM '
                    'bila FCM aktif di HP ini (cek Lainnya → Status '
                    'FCM SOS).',
                    textAlign: TextAlign.center,
                    style: TextStyle(
                        fontSize: 11.5,
                        height: 1.45,
                        color: Color(0xFFFFCDD2)),
                  ),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Widget _peringatanIzin() {
    return ValueListenableBuilder<({bool notif, bool fullScreen})?>(
      valueListenable: SosDaruratManager.izin,
      builder: (context, izin, _) {
        if (izin == null || (izin.notif && izin.fullScreen)) {
          return const SizedBox.shrink();
        }
        return Container(
          margin: const EdgeInsets.only(top: 14),
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(
            color: const Color(0xFFFFF3CD),
            borderRadius: BorderRadius.circular(16),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(
                !izin.notif
                    ? 'Izin notifikasi HP ini mati, jadi bunyi alarm '
                        'SOS tidak tampil di luar aplikasi. Layar '
                        'merah ini tetap tampil selama aplikasi '
                        'terbuka.'
                    : 'Izin notifikasi layar penuh belum diberikan, '
                        'jadi saat HP terkunci SOS tampil sebagai '
                        'notifikasi berbunyi, bukan layar penuh.',
                style: const TextStyle(
                    fontSize: 12.5, height: 1.45, color: Color(0xFF5D4037)),
              ),
              const SizedBox(height: 10),
              CupertinoButton(
                color: _merahSos,
                borderRadius: BorderRadius.circular(12),
                padding: const EdgeInsets.symmetric(vertical: 11),
                onPressed: () async {
                  try {
                    await _kanalNotifSos.invokeMethod<void>(
                        !izin.notif
                            ? 'mintaIzin'
                            : 'bukaPengaturanFullScreen');
                  } catch (_) {}
                },
                child: Text(
                  !izin.notif
                      ? 'Izinkan Notifikasi'
                      : 'Buka Pengaturan Layar Penuh',
                  style: const TextStyle(
                      fontWeight: FontWeight.w800, color: Colors.white),
                ),
              ),
            ],
          ),
        );
      },
    );
  }

  Widget _kartuSos(SosDarurat sos) {
    final saya = sos.milikSendiri(widget.username());
    final bolehTangani = sosBolehTangani(widget.peran()) && !saya;
    final sibuk = _sibukId == sos.id;
    final detail = <String>[
      sos.roleLabel,
      if (sos.trip.isNotEmpty) sos.trip,
      if (sos.agoTeks.isNotEmpty) sos.agoTeks,
    ].join(' • ');
    final lokasi = (sos.lat != null && sos.lng != null)
        ? '${sos.lat!.toStringAsFixed(6)}, '
            '${sos.lng!.toStringAsFixed(6)}'
            '${sos.accuracy != null ? ' • akurasi ±${sos.accuracy!.round()} m' : ''}'
        : 'Lokasi tidak terkirim';
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(20),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            saya ? '${sos.name} (SOS Anda)' : sos.name,
            style: const TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w800,
                color: Color(0xFF12242E)),
          ),
          if (detail.isNotEmpty) ...[
            const SizedBox(height: 3),
            Text(detail,
                style: const TextStyle(
                    fontSize: 13, color: Color(0xFF5B7180))),
          ],
          if (sos.message.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('“${sos.message}”',
                style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                    color: _merahSos)),
          ],
          const SizedBox(height: 10),
          Row(children: [
            const Icon(CupertinoIcons.location_solid,
                size: 17, color: _merahSos),
            const SizedBox(width: 6),
            Expanded(
              child: Text(lokasi,
                  style: const TextStyle(
                      fontSize: 13, fontWeight: FontWeight.w700)),
            ),
          ]),
          const SizedBox(height: 6),
          Text(sos.locationStatus, style: const TextStyle(color: Color(0xFF5B7180), fontSize: 12, fontWeight: FontWeight.w700)),
          const SizedBox(height: 14),
          Wrap(spacing: 8, runSpacing: 8, children: [
            if (sos.lat != null && sos.lng != null) _tombolKartu(
              ikon: CupertinoIcons.map_fill,
              teks: 'Lihat Peta',
              warna: const Color(0xFF0077CC),
              onPressed: () => widget.onLihatPeta(context, sos),
            ),
            if (uriTeleponSos(sos) != null)
              _tombolKartu(
                ikon: CupertinoIcons.phone_fill,
                teks: 'Telepon',
                warna: const Color(0xFF0A9D74),
                onPressed: () => unawaited(_buka(uriTeleponSos(sos),
                    'Aplikasi telepon tidak bisa dibuka.')),
              ),
            if (uriWaSos(sos) != null)
              _tombolKartu(
                ikon: CupertinoIcons.chat_bubble_fill,
                teks: 'WhatsApp',
                warna: const Color(0xFF128C4B),
                onPressed: () => unawaited(_buka(
                    uriWaSos(sos), 'WhatsApp tidak bisa dibuka.')),
              ),
          ]),
          const SizedBox(height: 12),
          if (saya)
            CupertinoButton(
              color: _merahSos,
              borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed:
                  sibuk ? null : () => unawaited(_konfirmasiBatalkan(sos)),
              child: Text(
                sibuk ? 'Memproses…' : 'Batalkan SOS Saya',
                style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    color: Colors.white),
              ),
            )
          else if (bolehTangani)
            CupertinoButton(
              color: const Color(0xFF0A9D74),
              borderRadius: BorderRadius.circular(14),
              padding: const EdgeInsets.symmetric(vertical: 14),
              onPressed:
                  sibuk ? null : () => unawaited(_konfirmasiTangani(sos)),
              child: Text(
                sibuk ? 'Memproses…' : 'Sudah Ditangani — Matikan Alarm',
                style: const TextStyle(
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                    color: Colors.white),
              ),
            )
          else
            const Text(
              'Menunggu Owner/Admin menangani. Alarm tidak bisa '
              'dimatikan dari HP ini — hubungi pengirim / Owner / '
              'Admin sekarang.',
              style: TextStyle(
                  fontSize: 13,
                  height: 1.45,
                  fontWeight: FontWeight.w700,
                  color: _merahSos),
            ),
        ],
      ),
    );
  }

  Widget _tombolKartu({
    required IconData ikon,
    required String teks,
    required Color warna,
    required VoidCallback onPressed,
  }) {
    return CupertinoButton(
      color: warna,
      borderRadius: BorderRadius.circular(12),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 11),
      onPressed: onPressed,
      child: Row(mainAxisSize: MainAxisSize.min, children: [
        Icon(ikon, size: 16, color: Colors.white),
        const SizedBox(width: 6),
        Text(teks,
            style: const TextStyle(
                fontSize: 13.5,
                fontWeight: FontWeight.w800,
                color: Colors.white)),
      ]),
    );
  }
}

/// Panel pengirim SOS di halaman Sharelock: tombol besar merah
/// tahan 2 detik (anti salah tekan) + konfirmasi + pesan opsional,
/// GPS akurasi terbaik saat itu, lalu status terkirim + batalkan.
class PanelSosPengirim extends StatefulWidget {
  final SosPost post;
  final String? username;

  const PanelSosPengirim({
    super.key,
    required this.post,
    required this.username,
  });

  @override
  State<PanelSosPengirim> createState() => _PanelSosPengirimState();
}

class _PanelSosPengirimState extends State<PanelSosPengirim> {
  Timer? _timerTahan;
  double _progresTahan = 0;
  bool _sibuk = false;
  String? _error;
  String? _info;
  SosDarurat? _terkirimLokal;

  @override
  void dispose() {
    _timerTahan?.cancel();
    super.dispose();
  }

  String? get _usernameSaya =>
      (widget.username?.trim().isNotEmpty ?? false)
          ? widget.username!.trim()
          : SosDaruratManager.usernameSaya;

  void _mulaiTahan() {
    if (_sibuk) return;
    _timerTahan?.cancel();
    setState(() => _progresTahan = 0);
    // Tahan penuh 2 detik: 40 langkah x 50 ms.
    _timerTahan = Timer.periodic(const Duration(milliseconds: 50), (t) {
      if (!mounted) {
        t.cancel();
        return;
      }
      final berikut = _progresTahan + 0.025;
      if (berikut >= 1) {
        t.cancel();
        setState(() => _progresTahan = 0);
        unawaited(HapticFeedback.heavyImpact());
        unawaited(_konfirmasiKirim());
      } else {
        setState(() => _progresTahan = berikut);
      }
    });
  }

  void _lepasTahan() {
    _timerTahan?.cancel();
    _timerTahan = null;
    if (mounted && _progresTahan > 0) {
      setState(() => _progresTahan = 0);
    }
  }

  Future<void> _konfirmasiKirim() async {
    final pesanController = TextEditingController();
    final kirim = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Kirim SOS Darurat?'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          const Text(
            'Semua tim yang login (Owner, Admin, Digital '
            'Marketing, tour leader lain) menerima alarm menyala '
            'terus yang TIDAK bisa mereka matikan/geser, sampai '
            'ditangani Owner/Admin atau Anda batalkan sendiri. '
            'Lokasi GPS ikut terkirim bila tersedia. SOS tetap dikirim tanpa GPS.',
          ),
          const SizedBox(height: 12),
          CupertinoTextField(
            controller: pesanController,
            placeholder: 'Pesan singkat (opsional), mis. ban pecah',
            maxLines: 2,
            textInputAction: TextInputAction.done,
          ),
        ]),
        actions: [
          CupertinoDialogAction(
            child: const Text('Batal'),
            onPressed: () => Navigator.pop(ctx, false),
          ),
          CupertinoDialogAction(
            isDestructiveAction: true,
            child: const Text('Kirim SOS Sekarang'),
            onPressed: () => Navigator.pop(ctx, true),
          ),
        ],
      ),
    );
    final pesan = pesanController.text.trim();
    pesanController.dispose();
    if (kirim != true || !mounted) return;
    await _kirim(pesan);
  }

  Future<Position?> _posisiTerbaik() async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return null;
      final izin = await Geolocator.checkPermission();
      if (izin != LocationPermission.whileInUse && izin != LocationPermission.always) return null;
      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(accuracy: LocationAccuracy.high, timeLimit: Duration(seconds: 8)),
      );
      final age = DateTime.now().difference(position.timestamp).inSeconds;
      return age >= 0 && age <= 120 ? position : null;
    } catch (_) { return null; }
  }

  Future<void> _kirim(String pesan) async {
    setState(() {
      _sibuk = true;
      _error = null;
      _info = null;
    });
    try {
      final posisi = await _posisiTerbaik();
      if (posisi == null) {
        _info = 'GPS belum tersedia. SOS tetap dikirim; hubungi tim untuk memastikan lokasi.';
      }
      final r = await widget.post('/api/sos', {
        if (posisi != null) 'latitude': posisi.latitude,
        if (posisi != null) 'longitude': posisi.longitude,
        if (posisi != null) 'accuracy': posisi.accuracy,
        if (posisi != null) 'client_timestamp': posisi.timestamp.millisecondsSinceEpoch,
        'message': pesan,
      });
      final sosMentah = r is Map ? r['sos'] : null;
      if (sosMentah is Map) {
        final sos =
            SosDarurat.dariJson(Map<String, dynamic>.from(sosMentah));
        if (sos.id > 0) {
          _terkirimLokal = sos;
          SosDaruratManager.catatTerkirim(sos);
        }
      } else {
        unawaited(SosDaruratManager.segarkan());
      }
      if (mounted) {
        setState(() => _info ??=
            'SOS terkirim, menunggu ditangani Owner/Admin.');
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = e is StateError
            ? e.message
            : 'SOS gagal terkirim ($e). Periksa koneksi, lalu '
                'tahan tombol SOS lagi.');
      }
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  Future<void> _batalkanSaya(SosDarurat sos) async {
    final ya = await showCupertinoDialog<bool>(
      context: context,
      builder: (ctx) => CupertinoAlertDialog(
        title: const Text('Batalkan SOS Anda?'),
        content: const Text(
          'Alarm berhenti di semua HP penerima. Lakukan hanya '
          'bila Anda sudah aman / salah tekan.',
        ),
        actions: [
          CupertinoDialogAction(
            child: const Text('Tidak'),
            onPressed: () => Navigator.pop(ctx, false),
          ),
          CupertinoDialogAction(
            isDestructiveAction: true,
            child: const Text('Ya, Batalkan SOS Saya'),
            onPressed: () => Navigator.pop(ctx, true),
          ),
        ],
      ),
    );
    if (ya != true || !mounted) return;
    setState(() {
      _sibuk = true;
      _error = null;
    });
    try {
      await widget.post('/api/sos/${sos.id}/cancel', {});
      _terkirimLokal = null;
      await SosDaruratManager.segarkan();
      if (mounted) {
        setState(() => _info =
            'SOS dibatalkan. Alarm berhenti di HP penerima pada '
            'polling berikutnya (maks ±12 detik).');
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error =
            'Pembatalan gagal terkirim ($e). Alarm penerima '
            'masih menyala, coba lagi.');
      }
    } finally {
      if (mounted) setState(() => _sibuk = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<List<SosDarurat>>(
      valueListenable: SosDaruratManager.aktif,
      builder: (context, daftar, _) {
        SosDarurat? saya;
        for (final s in daftar) {
          if (s.milikSendiri(_usernameSaya)) saya = s;
        }
        saya ??= _terkirimLokal;
        return Container(
          margin: const EdgeInsets.only(top: 12),
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            color: const Color(0xFFFDECEA),
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: _merahSos, width: 1.4),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (saya != null) ...[
                const Row(children: [
                  Icon(CupertinoIcons.exclamationmark_triangle_fill,
                      color: _merahSos, size: 22),
                  SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      'SOS terkirim, menunggu ditangani',
                      style: TextStyle(
                          fontSize: 16,
                          fontWeight: FontWeight.w800,
                          color: _merahSos),
                    ),
                  ),
                ]),
                const SizedBox(height: 6),
                Text(
                  [
                    if (saya.message.isNotEmpty) '“${saya.message}”',
                    if (saya.accuracy != null)
                      'akurasi ±${saya.accuracy!.round()} m',
                    if (saya.agoTeks.isNotEmpty) saya.agoTeks,
                    saya.locationStatus,
                  ].join(' • '),
                  style: const TextStyle(
                      fontSize: 12.5, color: Color(0xFF5B7180)),
                ),
                const SizedBox(height: 6),
                const Text(
                  'Alarm di HP penerima menyala terus dan tidak '
                  'bisa mereka matikan/geser, sampai ditangani '
                  'Owner/Admin atau Anda batalkan di sini.',
                  style: TextStyle(fontSize: 12.5, height: 1.45),
                ),
                const SizedBox(height: 12),
                SizedBox(
                  height: 52,
                  child: CupertinoButton(
                    color: _merahSos,
                    borderRadius: BorderRadius.circular(16),
                    onPressed: _sibuk
                        ? null
                        : () => unawaited(_batalkanSaya(saya!)),
                    child: Text(
                      _sibuk ? 'Memproses…' : 'Batalkan SOS Saya',
                      style: const TextStyle(
                          fontSize: 15,
                          fontWeight: FontWeight.w800,
                          color: Colors.white),
                    ),
                  ),
                ),
              ] else ...[
                Semantics(
                  button: true,
                  label: 'Tahan dua detik untuk mengirim SOS darurat',
                  child: GestureDetector(
                    onTapDown: (_) => _mulaiTahan(),
                    onTapUp: (_) => _lepasTahan(),
                    onTapCancel: _lepasTahan,
                    child: Container(
                      height: 64,
                      decoration: BoxDecoration(
                        color: _sibuk
                            ? _merahSos.withValues(alpha: 0.55)
                            : _merahSos,
                        borderRadius: BorderRadius.circular(18),
                      ),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(18),
                        child: Stack(children: [
                          if (_progresTahan > 0)
                            Positioned.fill(
                              child: Align(
                                alignment: Alignment.centerLeft,
                                child: FractionallySizedBox(
                                  widthFactor: _progresTahan,
                                  heightFactor: 1,
                                  child: Container(
                                      color: Colors.white
                                          .withValues(alpha: 0.35)),
                                ),
                              ),
                            ),
                          Center(
                            child: Text(
                              _sibuk
                                  ? 'Mengirim SOS…'
                                  : _progresTahan > 0
                                      ? 'Terus tahan…'
                                      : '🚨 TAHAN 2 DETIK — SOS DARURAT',
                              style: const TextStyle(
                                  fontSize: 16,
                                  fontWeight: FontWeight.w800,
                                  color: Colors.white),
                            ),
                          ),
                        ]),
                      ),
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                const Text(
                  'Untuk keadaan darurat di lapangan. Penerima '
                  'tidak bisa mematikan alarmnya sampai ditangani '
                  'Owner/Admin atau Anda batalkan. Alarm berbunyi '
                  'di HP penerima selama aplikasi mereka terbuka/'
                  'prosesnya hidup, dan lewat push FCM bila FCM '
                  'aktif di HP mereka.',
                  style: TextStyle(
                      fontSize: 11.5,
                      height: 1.45,
                      color: Color(0xFF5B7180)),
                ),
              ],
              if (_info != null) ...[
                const SizedBox(height: 8),
                Text(_info!,
                    style: const TextStyle(
                        fontSize: 12.5, fontWeight: FontWeight.w700)),
              ],
              if (_error != null) ...[
                const SizedBox(height: 8),
                Text(_error!,
                    style: const TextStyle(
                        fontSize: 12.5,
                        fontWeight: FontWeight.w700,
                        color: _merahSos)),
              ],
            ],
          ),
        );
      },
    );
  }
}
