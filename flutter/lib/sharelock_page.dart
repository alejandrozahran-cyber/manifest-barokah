import 'dart:async';
import 'dart:convert';
import 'dart:math' as math;

import 'package:flutter/cupertino.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geolocator_android/geolocator_android.dart';
import 'package:geolocator_apple/geolocator_apple.dart';
import 'package:maplibre_gl/maplibre_gl.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:url_launcher/url_launcher.dart';

import 'sharelock_baterai.dart';
import 'sos_darurat.dart';

// Sharelock Lapangan — peta 2D ringan (MapLibre) + berbagi lokasi
// langsung ala WhatsApp (pilih durasi, sisa waktu, berhenti otomatis)
// sendiri (geolocator). File terpisah agar main.dart tidak makin
// raksasa; akses API lewat callback dari main.dart (ApiClient.get /
// ApiClient.post, token Bearer + host terkunci tetap di main.dart),
// jadi tidak ada circular import dan tidak ada jalur token kedua.
//
// API (kontrak server):
//   GET  /api/sharelock/status   -> {statuses: [{user_id, name,
//        username, role (label tampil), state: nyala|basi|mati,
//        lat, lng, accuracy, heading, speed, trip, ago, sos, photo}]}
//        lat/lng/accuracy null bila mati.
//   POST /api/sharelock/location {latitude, longitude, accuracy,
//        heading, speed, client_timestamp, start,
//        client_mode: 'live'|'hemat'} -> {ok, sharing, ...}
// Hemat baterai adaptif (keputusan murni di sharelock_baterai.dart):
// bergerak = live GPS maksimum kirim 5–10 detik; diam terbukti
// 2,5 menit = hemat, GPS jarang + heartbeat 90 detik (ambang basi
// server 5 menit, status tetap nyala); bergerak lagi naik live +
// kirim segera. Pengaturan Akurat = selalu maksimum, Seimbang
// (default) = adaptif. SOS aktif milik sendiri mengabaikan hemat:
// GPS maksimum + kirim sering sampai ditangani/dibatalkan, dan
// menyalakan sharelock otomatis bila belum nyala (matikan manual
// selama SOS yang sama tetap dihormati). Stream GPS di-restart
// HANYA saat konfigurasi berubah (transisi mode/SOS/pengaturan)
// karena LocationSettings tidak bisa diubah di tengah stream;
// throttle kirim + dedupe posisi sama menjaga jaringan. Polling
// status peta: terlihat 15 detik (5 detik bila ada SOS aktif),
// background 120 detik (30 detik bila SOS aktif) lewat lifecycle
// observer; polling SOS global tetap 12 detik di SosDaruratManager
// selama proses hidup, GPS pengirim tetap jalan di background
// selama foreground service Android menyala. MapLibre tidak
// punya API pause render di maplibre_gl: saat background Flutter
// berhenti menggambar frame dan halaman ini tidak memperbarui
// pin, jadi tidak ada render sia-sia dari sisi aplikasi.
//   POST /api/sharelock/stop     {} -> {ok: true}
// SOS darurat (tombol tahan 2 detik + status pengirim) ada di
// sos_darurat.dart; polling/alarm penerima global di main.dart
// lewat SosDaruratManager. Kontrak: GET /api/sos/active,
// POST /api/sos, POST /api/sos/{id}/ack (Owner/Admin),
// POST /api/sos/{id}/cancel (pengirim).

typedef SharelockGet = Future<dynamic> Function(String path);
typedef SharelockPost = Future<dynamic> Function(
    String path, Map<String, dynamic> body);

const _azure = Color(0xFF00AAFF);
const _azureDeep = Color(0xFF0077CC);
const _gold = Color(0xFFFFBC11);
const _ink = Color(0xFF12242E);
const _inkSoft = Color(0xFF5B7180);
const _lineSoft = Color(0xFFDCE7EF);
const _merah = Color(0xFFE53935);
const _kuningBasi = Color(0xFFF59E0B);
const _hijauNyala = Color(0xFF0A9D74);

/// Label tampil role: nilai internal server ('operasional' dll)
/// maupun label yang sudah jadi dari server sama-sama dinormalkan.
/// Teh Syifa itu Admin, bukan "Operasional".
String labelRoleSharelock(dynamic mentah) {
  final r = '${mentah ?? ''}'.trim();
  return switch (r.toLowerCase()) {
    'operasional' => 'Admin',
    'marketing' => 'Digital Marketing',
    'tour_leader' => 'Tour Leader',
    'owner' => 'Owner',
    '' => '—',
    _ => r,
  };
}

class _StatusOrang {
  final String nama;
  final String username;
  final String roleLabel;
  final String state; // nyala | basi | mati
  final double? lat;
  final double? lng;
  final double? accuracy;
  final double? speed;
  final String trip;
  final String agoTeks;
  final bool sos;
  final String photo;

  /// client_mode dari server ('live'|'hemat'|'' bila server lama
  /// belum mengirimnya): penanda pengirim sedang hemat baterai.
  final String clientMode;
  final String whatsappUrl;
  final String remainingLabel;

  const _StatusOrang({
    required this.nama,
    required this.username,
    required this.roleLabel,
    required this.state,
    required this.lat,
    required this.lng,
    required this.accuracy,
    required this.speed,
    required this.trip,
    required this.agoTeks,
    required this.sos,
    required this.photo,
    required this.clientMode,
    this.whatsappUrl = '',
    this.remainingLabel = '',
  });

  bool get adaPin => state != 'mati' && lat != null && lng != null;
  Color get warna =>
      sos ? _merah : (state == 'nyala' ? _hijauNyala : _kuningBasi);
  String get warnaHex =>
      sos ? '#E53935' : (state == 'nyala' ? '#0A9D74' : '#F59E0B');
}

double? _angkaAtauNull(dynamic v) {
  if (v is num) return v.toDouble();
  return double.tryParse('${v ?? ''}'.replaceAll(',', '.'));
}

bool _boolDari(dynamic v) =>
    v == true || v == 1 || '${v ?? ''}'.toLowerCase() == 'true' || v == '1';

/// ago dari server bisa detik (angka), teks siap tampil, atau ISO
/// timestamp; ketiganya ditampilkan apa adanya / dihitung jujur.
String _agoTeks(dynamic ago) {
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
    if (selisih >= 0) return _agoTeks(selisih);
  }
  return teks;
}

_StatusOrang _statusDariJson(Map<String, dynamic> j) {
  final stateMentah = '${j['state'] ?? 'mati'}'.trim().toLowerCase();
  final tripMentah = j['trip'];
  return _StatusOrang(
    nama: '${j['name'] ?? j['username'] ?? 'Tanpa nama'}'.trim(),
    username: '${j['username'] ?? ''}'.trim(),
    roleLabel: labelRoleSharelock(j['role']),
    state: const {'nyala', 'basi', 'mati'}.contains(stateMentah)
        ? stateMentah
        : 'mati',
    lat: _angkaAtauNull(j['lat'] ?? j['latitude']),
    lng: _angkaAtauNull(j['lng'] ?? j['longitude']),
    accuracy: _angkaAtauNull(j['accuracy']),
    speed: _angkaAtauNull(j['speed']),
    trip: tripMentah is Map
        ? '${tripMentah['name'] ?? ''}'.trim()
        : '${tripMentah ?? ''}'.trim(),
    agoTeks: _agoTeks(j['ago']),
    sos: _boolDari(j['sos']),
    photo: '${j['photo'] ?? ''}'.trim(),
    clientMode: '${j['client_mode'] ?? ''}'.trim().toLowerCase(),
    whatsappUrl: '${j['whatsapp_url'] ?? ''}'.trim(),
    remainingLabel: '${j['remaining_label'] ?? ''}'.trim(),
  );
}

/// Style MapLibre inline 2D datar ringan. Default peta
/// jalan terang OpenStreetMap; satelit Esri 2D + label
/// sebagai pilihan. Tanpa ubin relief. Atribusi tampil.
String _stylePeta({required bool satelit}) {
  final sources = <String, dynamic>{
    if (satelit) ...{
      'esri-imagery': {
        'type': 'raster',
        'tiles': [
          'https://server.arcgisonline.com/ArcGIS/rest/services/'
              'World_Imagery/MapServer/tile/{z}/{y}/{x}'
        ],
        'tileSize': 256,
        'maxzoom': 19,
        'attribution': 'Esri, Maxar, Earthstar Geographics',
      },
      'esri-transportation': {
        'type': 'raster',
        'tiles': [
          'https://server.arcgisonline.com/ArcGIS/rest/services/'
              'Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}'
        ],
        'tileSize': 256,
        'maxzoom': 19,
        'attribution': 'Esri',
      },
      'esri-labels': {
        'type': 'raster',
        'tiles': [
          'https://server.arcgisonline.com/ArcGIS/rest/services/'
              'Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}'
        ],
        'tileSize': 256,
        'maxzoom': 19,
        'attribution': 'Esri',
      },
    } else
      'osm': {
        'type': 'raster',
        'tiles': ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
        'tileSize': 256,
        'maxzoom': 19,
        'attribution': '© OpenStreetMap contributors',
      },
  };
  Map<String, dynamic> raster(String id, String source,
          {double opacity = 1}) =>
      {
        'id': id,
        'type': 'raster',
        'source': source,
        'paint': {'raster-opacity': opacity},
      };
  final layers = <Map<String, dynamic>>[
    {
      'id': 'latar',
      'type': 'background',
      'paint': {'background-color': satelit ? '#0B1D2A' : '#EAF2F8'},
    },
    if (satelit) raster('satelit', 'esri-imagery') else raster('peta-osm', 'osm'),
    if (satelit) ...[
      raster('jalan', 'esri-transportation', opacity: 0.85),
      raster('label', 'esri-labels'),
    ],
  ];
  return jsonEncode({
    'version': 8,
    'name': satelit ? 'Barokah Satelit 2D' : 'Barokah Peta Jalan',
    'glyphs': 'https://demotiles.maplibre.org/font/{fontstack}/{range}.pbf',
    'sources': sources,
    'layers': layers,
  });
}

class SharelockPage extends StatefulWidget {
  final SharelockGet get;
  final SharelockPost post;

  /// Label role akun yang login (mis. 'Admin', 'Owner',
  /// 'Tour Leader', 'Digital Marketing') untuk subjudul.
  final String peranLabel;

  /// true bila jadi tab utama Shell (ruang bawah untuk nav
  /// melayang); false bila dibuka dari menu Lainnya (ada tombol
  /// kembali).
  final bool dariTab;

  /// Role internal + username akun login, untuk panel SOS
  /// pengirim (membedakan SOS sendiri dari SOS orang lain).
  final String? peran;
  final String? username;

  /// Fokus kamera awal ke titik ini (dibuka dari layar SOS
  /// penerima: langsung ke lokasi pengirim, tanpa fit awal).
  final double? fokusLat;
  final double? fokusLng;

  const SharelockPage({
    super.key,
    required this.get,
    required this.post,
    required this.peranLabel,
    this.dariTab = false,
    this.peran,
    this.username,
    this.fokusLat,
    this.fokusLng,
  });

  @override
  State<SharelockPage> createState() => _SharelockPageState();
}

class _SharelockPageState extends State<SharelockPage>
    with WidgetsBindingObserver {
  // Kamera awal: Sukabumi (kantor Barokah) 2D datar; fit awal
  // sekali ke pin yang ada begitu data + style siap, sesudah itu
  // polling TIDAK menggeser kamera.
  static const _targetAwal = LatLng(-6.9277, 106.9300);
  static const _tiltAwal = 0.0;
  static const _bearingAwal = 0.0;

  MapLibreMapController? _controller;
  bool _satelit = false;
  bool _styleSiap = false;
  bool _layerTerpasang = false;
  bool _petaGagal = false;
  int _percobaanPeta = 0;
  Timer? _timerPetaGagal;

  List<_StatusOrang> _statuses = const [];
  bool _memuatAwal = true;
  bool _sedangMemuat = false;
  String? _errorStatus;
  Timer? _timerPolling;
  bool _fitAwalSelesai = false;

  // Berbagi posisi sendiri + hemat baterai adaptif.
  bool _berbagi = false;
  bool _sibukToggle = false;
  bool _perluStart = true;
  bool _presisiRendah = false;
  StreamSubscription<Position>? _streamPosisi;
  Timer? _timerBerkala;
  Position? _posisiTerakhir;
  DateTime? _terakhirPercobaanKirim;
  DateTime? _terakhirKirimSukses;
  Position? _posisiTerkirimSukses;
  bool _percobaanTerakhirGagal = false;
  String? _errorKirim;

  PengaturanBateraiSharelock _pengaturanBaterai =
      PengaturanBateraiSharelock.seimbang;
  ModeKirimSharelock _modeKirim = ModeKirimSharelock.live;
  KonfigurasiGpsSharelock? _konfigurasiGpsAktif;
  int _generasiStream = 0;
  Position? _jangkarDiam;
  DateTime? _terakhirBergerak;
  bool _aplikasiTerlihat = true;
  bool _adaSosAktif = false;
  bool _sosSendiriAktif = false;
  int? _idSosSendiri;
  int? _autoSosDicobaId;
  int? _tolakAutoSosId;

  static const _kunciPengaturanBaterai = 'sharelock_mode_baterai';

  // Sesi ala WhatsApp: durasi pilihan, expiry server,
  // hitung mundur, laporan trip terkait (opsional).
  int _durasiMenit = 480;
  int? _reportIdPilihan;
  List<Map<String, dynamic>> _pilihanLaporan = const [];
  DateTime? _expiresAt;
  Timer? _timerHitungMundur;
  String _filterStatus = 'semua';
  final _cariOrang = TextEditingController();

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // Dibuka dari SOS: kamera sudah di titik pengirim, jangan
    // dilompatkan fit-awal ke semua pin.
    if (widget.fokusLat != null && widget.fokusLng != null) {
      _fitAwalSelesai = true;
    }
    unawaited(_muatPengaturanBaterai());
    SosDaruratManager.aktif.addListener(_sosBerubah);
    _perbaruiKeadaanSos(SosDaruratManager.aktif.value);
    _muatStatus();
    unawaited(_muatPilihanLaporan());
    _jadwalkanPolling();
    _jagaPetaGagal();
    // Halaman dibuka saat SOS sendiri sudah aktif (mis. kembali
    // dari layar lain): boost GPS maksimum berlaku sejak awal.
    if (_sosSendiriAktif) {
      WidgetsBinding.instance
          .addPostFrameCallback((_) => _sosBerubah());
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    SosDaruratManager.aktif.removeListener(_sosBerubah);
    _timerPolling?.cancel();
    _timerPetaGagal?.cancel();
    _timerHitungMundur?.cancel();
    _cariOrang.dispose();
    _timerBerkala?.cancel();
    _timerHitungMundur?.cancel();
    _expiresAt = null;
    // Meninggalkan layar menghentikan pengiriman dari HP ini;
    // membatalkan stream juga menghentikan foreground service +
    // notifikasi Sharelock Android (geolocator). Server menandai
    // basi lalu mati sendiri. Tombol Matikan tetap jalur resmi
    // yang mengirim POST /stop.
    unawaited(_streamPosisi?.cancel() ?? Future<void>.value());
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final terlihat = state == AppLifecycleState.resumed;
    if (terlihat == _aplikasiTerlihat) return;
    _aplikasiTerlihat = terlihat;
    _jadwalkanPolling();
    if (terlihat) {
      // Kembali terlihat: status + pin segar sekali, lalu polling
      // normal. Selama background pin tidak diperbarui (tidak ada
      // render sia-sia); GPS pengirim + polling SOS global tetap
      // jalan sesuai jalurnya masing-masing.
      unawaited(_muatStatus());
      if (mounted && _berbagi) setState(() {});
    }
  }

  /// Polling status peta adaptif: terlihat 15 detik (5 detik bila
  /// ada SOS aktif agar pin pengirim cepat bergerak), background
  /// 120 detik (30 detik bila SOS aktif). Polling SOS darurat
  /// sendiri tetap 12 detik di SosDaruratManager selama proses
  /// hidup — tidak disentuh di sini.
  void _jadwalkanPolling() {
    _timerPolling?.cancel();
    final interval = _aplikasiTerlihat
        ? Duration(seconds: _adaSosAktif ? 5 : 15)
        : Duration(seconds: _adaSosAktif ? 30 : 120);
    _timerPolling = Timer.periodic(interval, (_) => _muatStatus());
  }

  Future<void> _muatPengaturanBaterai() async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final tersimpan =
          pengaturanBateraiDariTeks(prefs.getString(_kunciPengaturanBaterai));
      if (!mounted || tersimpan == _pengaturanBaterai) return;
      setState(() => _pengaturanBaterai = tersimpan);
      if (_berbagi) _terapkanPengaturanBaterai();
    } catch (_) {
      // Gagal baca preferensi: tetap Seimbang adaptif (default).
    }
  }

  void _perbaruiKeadaanSos(List<SosDarurat> daftar) {
    _adaSosAktif = daftar.isNotEmpty;
    SosDarurat? sendiri;
    final usernameSaya =
        (widget.username?.trim().isNotEmpty ?? false)
            ? widget.username
            : SosDaruratManager.usernameSaya;
    for (final s in daftar) {
      if (s.milikSendiri(usernameSaya)) sendiri = s;
    }
    _sosSendiriAktif = sendiri != null;
    _idSosSendiri = sendiri?.id;
  }

  /// SOS berubah: sesuaikan polling peta, dan SOS sendiri
  /// mengabaikan hemat — GPS maksimum + kirim sering sampai
  /// ditangani/dibatalkan. Bila sharelock belum nyala, SOS
  /// sendiri menyalakannya otomatis (tanpa dialog; lokasi memang
  /// sudah terkirim bersama SOS) kecuali pengguna mematikan
  /// manual selama SOS yang sama.
  void _sosBerubah() {
    if (!mounted) return;
    final adaSebelumnya = _adaSosAktif;
    final sendiriSebelumnya = _sosSendiriAktif;
    _perbaruiKeadaanSos(SosDaruratManager.aktif.value);
    if (_adaSosAktif != adaSebelumnya) _jadwalkanPolling();
    if (_sosSendiriAktif == sendiriSebelumnya &&
        !(_sosSendiriAktif && !_berbagi)) {
      if (mounted) setState(() {});
      return;
    }
    setState(() {});
    if (_sosSendiriAktif) {
      if (_berbagi) {
        _modeKirim = ModeKirimSharelock.live;
        unawaited(_mulaiStream());
        final p = _posisiTerakhir;
        if (p != null) unawaited(_kirimPosisi(p, paksa: true));
      } else if (_idSosSendiri != null &&
          _idSosSendiri != _tolakAutoSosId &&
          _idSosSendiri != _autoSosDicobaId &&
          !_sibukToggle) {
        _autoSosDicobaId = _idSosSendiri;
        unawaited(_nyalakan(dariSos: true));
      }
    } else if (sendiriSebelumnya && _berbagi) {
      // SOS selesai: kembali adaptif, buktikan diam dari awal
      // agar tidak langsung hemat sesaat sesudah darurat.
      _jangkarDiam = _posisiTerakhir;
      _terakhirBergerak = DateTime.now();
      _modeKirim = ModeKirimSharelock.live;
      unawaited(_mulaiStream());
      final p = _posisiTerakhir;
      if (p != null) unawaited(_kirimPosisi(p, paksa: true));
    }
  }

  void _jagaPetaGagal() {
    _timerPetaGagal?.cancel();
    _timerPetaGagal = Timer(const Duration(seconds: 15), () {
      if (mounted && !_styleSiap) setState(() => _petaGagal = true);
    });
  }

  // ---------- Status semua orang ----------

  Future<void> _muatPilihanLaporan() async {
    if (widget.peran != 'tour_leader') return;
    try {
      final r = await widget.get('/api/tour-leader-reports');
      final data = r is Map ? r['data'] : null;
      if (!mounted || data is! List) return;
      setState(() {
        _pilihanLaporan = [
          for (final item in data)
            if (item is Map) Map<String, dynamic>.from(item),
        ];
      });
    } catch (_) {
      // Pilihan laporan opsional; sharelock tetap jalan.
    }
  }

  String get _sisaWaktuTeks {
    final expiry = _expiresAt;
    if (!_berbagi || expiry == null) return '';
    final detik = expiry.difference(DateTime.now()).inSeconds;
    if (detik <= 0) return 'sisa 0 detik';
    if (detik >= 86400) {
      return 'sisa ${detik ~/ 86400} hari ${(detik % 86400) ~/ 3600} jam';
    }
    if (detik >= 3600) {
      return 'sisa ${detik ~/ 3600} jam ${(detik % 3600) ~/ 60} menit';
    }
    if (detik >= 60) return 'sisa ${detik ~/ 60} menit';
    return 'sisa $detik detik';
  }

  void _terapkanSesi(dynamic respons) {
    if (respons is! Map) return;
    final expiry = DateTime.tryParse(
        '${respons['expires_at'] ?? respons['sharing_until'] ?? ''}');
    if (expiry != null) _expiresAt = expiry.toLocal();
    final durasi = respons['duration_minutes'];
    if (durasi is num) _durasiMenit = durasi.toInt();
    _timerHitungMundur?.cancel();
    _timerHitungMundur = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted || !_berbagi) return;
      if (_expiresAt != null &&
          !_sosSendiriAktif &&
          !_expiresAt!.isAfter(DateTime.now())) {
        unawaited(_matikan(dariExpiry: true));
        return;
      }
      setState(() {});
    });
  }

  Future<void> _muatStatus() async {
    if (_sedangMemuat) return;
    _sedangMemuat = true;
    try {
      final r = await widget.get('/api/sharelock/status');
      final daftar = r is Map ? r['statuses'] : null;
      final hasil = <_StatusOrang>[
        if (daftar is List)
          for (final item in daftar)
            if (item is Map)
              _statusDariJson(Map<String, dynamic>.from(item)),
      ];
      const urutan = {'nyala': 0, 'basi': 1, 'mati': 2};
      hasil.sort((a, b) {
        if (a.sos != b.sos) return a.sos ? -1 : 1;
        final s = (urutan[a.state] ?? 3).compareTo(urutan[b.state] ?? 3);
        return s != 0 ? s : a.nama.toLowerCase().compareTo(b.nama.toLowerCase());
      });
      if (!mounted) return;
      setState(() {
        _statuses = hasil;
        _memuatAwal = false;
        _errorStatus = null;
      });
      // Background: daftar tetap segar untuk saat kembali, tapi
      // pin peta tidak digambar ulang sia-sia; resume memuat
      // ulang + memperbarui pin sekali.
      if (_aplikasiTerlihat) {
        await _perbaruiPin();
        await _fitAwalBilaPerlu();
      }
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _memuatAwal = false;
        _errorStatus = 'Status sharelock gagal dimuat: $e';
      });
    } finally {
      _sedangMemuat = false;
    }
  }

  Map<String, dynamic> _geoJsonPin() => {
        'type': 'FeatureCollection',
        'features': [
          for (final s in _statuses.where((s) => s.adaPin))
            {
              'type': 'Feature',
              'properties': {
                'name': s.nama,
                'inisial': s.nama.trim().isEmpty
                    ? '?'
                    : s.nama.trim()[0].toUpperCase(),
                'warna': s.warnaHex,
                'state': s.state,
              },
              'geometry': {
                'type': 'Point',
                'coordinates': [s.lng, s.lat],
              },
            },
        ],
      };

  /// Lingkaran akurasi sebagai poligon geografis (radius meter
  /// asli), bukan radius piksel yang berubah tiap zoom.
  Map<String, dynamic> _geoJsonAkurasi() {
    final fitur = <Map<String, dynamic>>[];
    for (final s in _statuses.where((s) => s.adaPin)) {
      final acc = s.accuracy;
      if (acc == null || acc <= 0 || acc > 5000) continue;
      final dLat = acc / 111320.0;
      final dLng = acc / (111320.0 * math.cos(s.lat! * math.pi / 180.0));
      final cincin = <List<double>>[
        for (var i = 0; i <= 48; i++)
          [
            s.lng! + dLng * math.cos(i / 48 * 2 * math.pi),
            s.lat! + dLat * math.sin(i / 48 * 2 * math.pi),
          ],
      ];
      fitur.add({
        'type': 'Feature',
        'properties': {'warna': s.warnaHex},
        'geometry': {
          'type': 'Polygon',
          'coordinates': [cincin],
        },
      });
    }
    return {'type': 'FeatureCollection', 'features': fitur};
  }

  Future<void> _pasangLayer() async {
    final c = _controller;
    if (c == null || _layerTerpasang) return;
    try {
      await c.addGeoJsonSource('sharelock-accuracy', _geoJsonAkurasi());
      await c.addFillLayer(
        'sharelock-accuracy',
        'sharelock-accuracy-fill',
        const FillLayerProperties(
          fillColor: ['get', 'warna'],
          fillOpacity: 0.15,
        ),
      );
      await c.addLineLayer(
        'sharelock-accuracy',
        'sharelock-accuracy-line',
        const LineLayerProperties(
          lineColor: ['get', 'warna'],
          lineWidth: 1.5,
          lineOpacity: 0.55,
        ),
      );
      await c.addGeoJsonSource('sharelock-pin', _geoJsonPin());
      await c.addCircleLayer(
        'sharelock-pin',
        'sharelock-pin-luar',
        const CircleLayerProperties(
          circleRadius: 19,
          circleColor: '#FFFFFF',
          circleStrokeColor: ['get', 'warna'],
          circleStrokeWidth: 3.5,
        ),
      );
      await c.addCircleLayer(
        'sharelock-pin',
        'sharelock-pin-dalam',
        const CircleLayerProperties(
          circleRadius: 15,
          circleColor: '#FFFFFF',
        ),
      );
      await c.addSymbolLayer(
        'sharelock-pin',
        'sharelock-pin-inisial',
        const SymbolLayerProperties(
          textField: ['get', 'inisial'],
          textFont: ['Open Sans Semibold'],
          textSize: 13,
          textColor: '#12242E',
          textAnchor: 'center',
        ),
      );
      await c.addSymbolLayer(
        'sharelock-pin',
        'sharelock-pin-label',
        const SymbolLayerProperties(
          textField: ['get', 'name'],
          textFont: ['Open Sans Semibold'],
          textSize: 12.5,
          textColor: '#12242E',
          textHaloColor: '#FFFFFF',
          textHaloWidth: 1.6,
          textAnchor: 'top',
          textOffset: [0, 1.4],
        ),
      );
      _layerTerpasang = true;
      await _fitAwalBilaPerlu();
    } catch (e) {
      if (mounted) setState(() => _petaGagal = true);
    }
  }

  Future<void> _perbaruiPin() async {
    final c = _controller;
    if (c == null || !_layerTerpasang) return;
    try {
      await c.setGeoJsonSource('sharelock-accuracy', _geoJsonAkurasi());
      await c.setGeoJsonSource('sharelock-pin', _geoJsonPin());
    } catch (_) {
      // Style sedang berganti; layer dipasang ulang di
      // onStyleLoadedCallback dengan data terbaru.
    }
  }

  Future<void> _fitAwalBilaPerlu() async {
    if (_fitAwalSelesai || !_layerTerpasang || _memuatAwal) return;
    final pin = _statuses.where((s) => s.adaPin).toList();
    if (pin.isEmpty) {
      _fitAwalSelesai = true; // tetap di Sukabumi, jangan lompat nanti
      return;
    }
    _fitAwalSelesai = true;
    await _fitKePin(pin);
  }

  Future<void> _fitKePin(List<_StatusOrang> pin) async {
    final c = _controller;
    if (c == null || pin.isEmpty) return;
    try {
      if (pin.length == 1) {
        await c.animateCamera(
          CameraUpdate.newCameraPosition(CameraPosition(
            target: LatLng(pin.first.lat!, pin.first.lng!),
            zoom: 15,
            tilt: _tiltAwal,
            bearing: _bearingAwal,
          )),
          duration: const Duration(milliseconds: 900),
        );
        return;
      }
      var minLat = pin.first.lat!, maxLat = pin.first.lat!;
      var minLng = pin.first.lng!, maxLng = pin.first.lng!;
      for (final s in pin) {
        minLat = math.min(minLat, s.lat!);
        maxLat = math.max(maxLat, s.lat!);
        minLng = math.min(minLng, s.lng!);
        maxLng = math.max(maxLng, s.lng!);
      }
      // Rentang nol (semua di titik sama) membuat bounds invalid.
      if ((maxLat - minLat).abs() < 0.001) {
        minLat -= 0.005;
        maxLat += 0.005;
      }
      if ((maxLng - minLng).abs() < 0.001) {
        minLng -= 0.005;
        maxLng += 0.005;
      }
      await c.animateCamera(
        CameraUpdate.newLatLngBounds(
          LatLngBounds(
            southwest: LatLng(minLat, minLng),
            northeast: LatLng(maxLat, maxLng),
          ),
          left: 56,
          top: 56,
          right: 56,
          bottom: 56,
        ),
        duration: const Duration(milliseconds: 900),
      );
      final posisi = await c.queryCameraPosition();
      if (posisi != null) {
        await c.animateCamera(
          CameraUpdate.newCameraPosition(CameraPosition(
            target: posisi.target,
            zoom: posisi.zoom,
            tilt: _tiltAwal,
            bearing: _bearingAwal,
          )),
          duration: const Duration(milliseconds: 600),
        );
      }
    } catch (_) {}
  }

  Future<void> _resetTiltArah() async {
    final c = _controller;
    if (c == null) return;
    try {
      final posisi = await c.queryCameraPosition();
      await c.animateCamera(
        CameraUpdate.newCameraPosition(CameraPosition(
          target: posisi?.target ?? _targetAwal,
          zoom: posisi?.zoom ?? 11,
          tilt: _tiltAwal,
          bearing: _bearingAwal,
        )),
        duration: const Duration(milliseconds: 600),
      );
    } catch (_) {}
  }

  Future<void> _zoomPeta(double delta) async {
    final c = _controller;
    if (c == null) return;
    final posisi = await c.queryCameraPosition();
    if (posisi == null) return;
    await c.animateCamera(
      CameraUpdate.newCameraPosition(CameraPosition(
        target: posisi.target,
        zoom: (posisi.zoom + delta).clamp(3.0, 19.0),
      )),
      duration: const Duration(milliseconds: 350),
    );
  }

  Future<void> _keLokasiSaya() async {
    try {
      final pos = await Geolocator.getCurrentPosition(
        locationSettings:
            const LocationSettings(accuracy: LocationAccuracy.high),
      );
      final c = _controller;
      if (c == null) return;
      await c.animateCamera(
        CameraUpdate.newCameraPosition(CameraPosition(
          target: LatLng(pos.latitude, pos.longitude),
          zoom: 15,
        )),
        duration: const Duration(milliseconds: 800),
      );
    } catch (_) {
      _pesan('Lokasi saya belum terbaca. Izinkan akses lokasi.');
    }
  }

  void _gantiGaya(bool satelit) {
    if (_satelit == satelit) return;
    setState(() {
      _satelit = satelit;
      _styleSiap = false;
      _layerTerpasang = false;
      _petaGagal = false;
    });
    _jagaPetaGagal();
  }

  void _cobaLagiPeta() {
    setState(() {
      _percobaanPeta++;
      _controller = null;
      _styleSiap = false;
      _layerTerpasang = false;
      _petaGagal = false;
    });
    _jagaPetaGagal();
  }

  // ---------- Berbagi posisi sendiri ----------

  Future<void> _nyalakan({bool dariSos = false}) async {
    if (_berbagi || _sibukToggle) return;
    if (!dariSos) {
      final lanjut = await showCupertinoDialog<bool>(
        context: context,
        builder: (ctx) => CupertinoAlertDialog(
          title: const Text('Nyalakan Sharelock?'),
          content: const Text(
            'Posisi GPS HP ini dikirim ke server Barokah selama '
            'Sharelock nyala, supaya tim bisa memantau di peta.\n\n'
            'Saat izin lokasi muncul, pilih lokasi PRESISI '
            '(bukan perkiraan) agar pin akurat. Mode Seimbang '
            'menghemat baterai otomatis saat Anda diam; bergerak '
            'lagi langsung akurat. Matikan kapan saja dari tombol '
            'yang sama.',
          ),
          actions: [
            CupertinoDialogAction(
              child: const Text('Batal'),
              onPressed: () => Navigator.pop(ctx, false),
            ),
            CupertinoDialogAction(
              isDefaultAction: true,
              child: const Text('Lanjut'),
              onPressed: () => Navigator.pop(ctx, true),
            ),
          ],
        ),
      );
      if (lanjut != true || !mounted) return;
    }
    setState(() => _sibukToggle = true);
    try {
      final layananNyala = await Geolocator.isLocationServiceEnabled();
      if (!layananNyala) {
        _pesan('GPS/layanan lokasi HP mati. Nyalakan lokasi di '
            'pengaturan HP, lalu coba lagi.');
        return;
      }
      var izin = await Geolocator.checkPermission();
      if (izin == LocationPermission.denied) {
        izin = await Geolocator.requestPermission();
      }
      if (izin == LocationPermission.deniedForever) {
        _pesan('Izin lokasi ditolak permanen. Buka Pengaturan '
            'aplikasi dan izinkan lokasi presisi untuk Barokah '
            'Manifest.');
        unawaited(Geolocator.openAppSettings());
        return;
      }
      if (izin != LocationPermission.whileInUse &&
          izin != LocationPermission.always) {
        _pesan('Izin lokasi belum diberikan, Sharelock tidak '
            'dinyalakan.');
        return;
      }
      // Presisi vs perkiraan (Android 12+ / iOS): peringatkan
      // jujur, jangan blokir — akurasi live tetap ditampilkan.
      var presisiRendah = false;
      try {
        presisiRendah = await Geolocator.getLocationAccuracy() ==
            LocationAccuracyStatus.reduced;
      } catch (_) {}
      if (!mounted) return;

      _perluStart = true;
      _terakhirPercobaanKirim = null;
      _terakhirKirimSukses = null;
      _posisiTerkirimSukses = null;
      _percobaanTerakhirGagal = false;
      _jangkarDiam = null;
      _terakhirBergerak = DateTime.now();
      _modeKirim = ModeKirimSharelock.live;
      _konfigurasiGpsAktif = null;
      setState(() {
        _berbagi = true;
        _presisiRendah = presisiRendah;
        _errorKirim = null;
      });
      await _mulaiStream();
      // Timer berkala 5 detik: menilai transisi diam->hemat
      // (sampel GPS bisa berhenti saat diam karena
      // distanceFilter), mengirim heartbeat sesuai mode
      // (hemat 90 detik, live diam 30 detik, Akurat/SOS 5
      // detik) dari posisi terakhir, dan menyegarkan teks
      // "terakhir terkirim". Timer ini murah; yang mahal (GPS
      // + jaringan) diatur logika di sharelock_baterai.dart.
      _timerBerkala?.cancel();
      _timerBerkala =
          Timer.periodic(const Duration(seconds: 5), (_) => _tickBerkala());
      if (dariSos) {
        _pesan('SOS aktif: Sharelock menyala otomatis dengan GPS '
            'akurasi maksimum sampai SOS ditangani/dibatalkan.');
      }
      if (presisiRendah) {
        _pesan('Izin lokasi masih PERKIRAAN, bukan presisi. Pin '
            'bisa meleset jauh. Ubah ke lokasi presisi di '
            'pengaturan aplikasi.');
      }
    } catch (e) {
      if (mounted) setState(() => _berbagi = false);
      _pesan('Sharelock gagal dinyalakan: $e');
    } finally {
      if (mounted) setState(() => _sibukToggle = false);
    }
  }

  /// LocationSettings untuk konfigurasi GPS saat ini. Android:
  /// foreground service + notifikasi HANYA selama stream ini
  /// hidup (sharelock nyala, mode apa pun); membatalkan stream
  /// di _matikan/dispose menghentikannya total.
  LocationSettings _pengaturanLokasi(KonfigurasiGpsSharelock konfigurasi) {
    final akurasi = konfigurasi.akurasiMaksimum
        ? LocationAccuracy.bestForNavigation
        : LocationAccuracy.high;
    if (defaultTargetPlatform == TargetPlatform.android) {
      return AndroidSettings(
        accuracy: akurasi,
        distanceFilter: konfigurasi.distanceFilterMeter,
        forceLocationManager: true,
        intervalDuration: Duration(seconds: konfigurasi.intervalDetik),
        foregroundNotificationConfig: const ForegroundNotificationConfig(
          notificationTitle: 'Sharelock Barokah nyala',
          notificationText:
              'Posisi Anda dibagikan ke tim Barokah. Ketuk untuk membuka aplikasi.',
          notificationChannelName: 'Sharelock Lapangan',
          enableWakeLock: true,
        ),
      );
    }
    if (defaultTargetPlatform == TargetPlatform.iOS ||
        defaultTargetPlatform == TargetPlatform.macOS) {
      return AppleSettings(
        accuracy: akurasi,
        distanceFilter: konfigurasi.distanceFilterMeter,
        pauseLocationUpdatesAutomatically: false,
      );
    }
    return LocationSettings(
      accuracy: akurasi,
      distanceFilter: konfigurasi.distanceFilterMeter,
    );
  }

  /// Mulai/restart stream GPS bila konfigurasi keadaan sekarang
  /// berbeda dari yang berjalan. Restart hanya pada transisi
  /// (live<->hemat, SOS mulai/selesai, ganti pengaturan) —
  /// LocationSettings tidak bisa diubah di tengah stream, dan
  /// restart per sampel akan mengedipkan foreground service +
  /// menghilangkan fix berulang. Generasi menjaga restart
  /// beruntun tidak meninggalkan dua stream.
  Future<void> _mulaiStream() async {
    if (!_berbagi) return;
    final konfigurasi = konfigurasiGps(
      pengaturan: _pengaturanBaterai,
      sosAktifSendiri: _sosSendiriAktif,
      mode: _modeKirim,
    );
    if (konfigurasi == _konfigurasiGpsAktif && _streamPosisi != null) {
      return;
    }
    final generasi = ++_generasiStream;
    final lama = _streamPosisi;
    _streamPosisi = null;
    _konfigurasiGpsAktif = null;
    await lama?.cancel();
    if (generasi != _generasiStream || !_berbagi || !mounted) return;
    _konfigurasiGpsAktif = konfigurasi;
    _streamPosisi = Geolocator.getPositionStream(
      locationSettings: _pengaturanLokasi(konfigurasi),
    ).listen(
      (p) {
        if (generasi == _generasiStream) _posisiBaru(p);
      },
      onError: (Object e) {
        if (!mounted || generasi != _generasiStream) return;
        setState(() => _errorKirim = 'GPS bermasalah: $e');
      },
    );
  }

  Future<void> _matikan({bool dariExpiry = false}) async {
    setState(() => _sibukToggle = true);
    if (_sosSendiriAktif && _idSosSendiri != null) {
      // Matikan manual selama SOS: dihormati, tidak dinyalakan
      // otomatis lagi untuk SOS yang sama.
      _tolakAutoSosId = _idSosSendiri;
    }
    _timerBerkala?.cancel();
    _generasiStream++;
    await _streamPosisi?.cancel();
    _streamPosisi = null;
    _konfigurasiGpsAktif = null;
    if (mounted) {
      setState(() {
        _berbagi = false;
        _posisiTerakhir = null;
        _jangkarDiam = null;
        _modeKirim = ModeKirimSharelock.live;
        _errorKirim = null;
      });
    }
    try {
      await widget.post('/api/sharelock/stop', {});
    } catch (e) {
      _pesan('Sharelock mati di HP ini, tapi server belum '
          'terkonfirmasi ($e). Status di peta bisa terlihat '
          'basi sebentar lalu mati sendiri.');
    } finally {
      if (mounted) setState(() => _sibukToggle = false);
    }
    if (dariExpiry) {
      _pesan('Berbagi lokasi berhenti otomatis, durasi habis.');
    }
    if (_sosSendiriAktif) {
      _pesan('Sharelock dimatikan. SOS tetap aktif, tapi posisi '
          'live berhenti terkirim sampai Anda menyalakannya lagi.');
    }
    unawaited(_muatStatus());
  }

  double? _kecepatanValid(Position p) =>
      (p.speed.isFinite && p.speed >= 0) ? p.speed : null;

  void _posisiBaru(Position p) {
    if (!mounted || !_berbagi) return;
    final sekarang = DateTime.now();
    final kecepatan = _kecepatanValid(p);
    double perpindahan = 0;
    final jangkar = _jangkarDiam;
    if (jangkar == null) {
      _jangkarDiam = p;
      _terakhirBergerak = sekarang;
    } else {
      perpindahan = Geolocator.distanceBetween(
          jangkar.latitude, jangkar.longitude, p.latitude, p.longitude);
      if (perpindahan >= ambangPerpindahanDiamMeter) {
        // Bergeser >=10 m dari jangkar: jangkar + jam diam
        // mulai lagi di titik baru (perpindahan lama tetap
        // dipakai menilai gerakan pada sampel ini).
        _jangkarDiam = p;
        _terakhirBergerak = sekarang;
      } else if ((kecepatan ?? 0) >= ambangKecepatanDiamMps) {
        _terakhirBergerak = sekarang;
      }
    }
    setState(() => _posisiTerakhir = p);
    final berubah = _evaluasiMode(
        perpindahanDariJangkar: perpindahan, kecepatan: kecepatan);
    unawaited(_kirimPosisi(p, paksa: berubah));
  }

  /// Nilai ulang mode dari keadaan terakhir; true bila berubah
  /// (stream di-restart + kirim segera agar server/UI langsung
  /// tahu client_mode baru).
  bool _evaluasiMode(
      {required double perpindahanDariJangkar, required double? kecepatan}) {
    if (!_berbagi) return false;
    final modeBaru = tentukanModeKirim(
      pengaturan: _pengaturanBaterai,
      sosAktifSendiri: _sosSendiriAktif,
      kecepatanMps: kecepatan,
      perpindahanDariJangkarMeter: perpindahanDariJangkar,
      durasiDiam: _terakhirBergerak == null
          ? Duration.zero
          : DateTime.now().difference(_terakhirBergerak!),
    );
    if (modeBaru == _modeKirim) return false;
    setState(() => _modeKirim = modeBaru);
    unawaited(_mulaiStream());
    return true;
  }

  void _tickBerkala() {
    if (!_berbagi || !mounted) return;
    final p = _posisiTerakhir;
    if (p != null) {
      final jangkar = _jangkarDiam;
      final perpindahan = jangkar == null
          ? 0.0
          : Geolocator.distanceBetween(
              jangkar.latitude, jangkar.longitude, p.latitude, p.longitude);
      // Kecepatan dari fix lama (>30 detik, sampel berhenti)
      // tidak boleh menahan mode hemat selamanya.
      final fixBasi =
          DateTime.now().difference(p.timestamp) >
              const Duration(seconds: 30);
      final berubah = _evaluasiMode(
          perpindahanDariJangkar: perpindahan,
          kecepatan: fixBasi ? null : _kecepatanValid(p));
      // Heartbeat/coba-lagi sesuai logika murni; posisi sama
      // tidak dikirim sebelum heartbeat mode-nya jatuh tempo.
      unawaited(_kirimPosisi(p, paksa: berubah));
    }
    if (_aplikasiTerlihat) setState(() {});
  }

  /// Ganti pengaturan Akurat/Seimbang: simpan, terapkan segera
  /// bila sedang berbagi (restart stream + kirim sekali).
  void _gantiPengaturanBaterai(PengaturanBateraiSharelock baru) {
    if (baru == _pengaturanBaterai) return;
    setState(() => _pengaturanBaterai = baru);
    unawaited(() async {
      try {
        final prefs = await SharedPreferences.getInstance();
        await prefs.setString(
            _kunciPengaturanBaterai, teksPengaturanBaterai(baru));
      } catch (_) {}
    }());
    if (_berbagi) _terapkanPengaturanBaterai();
  }

  void _terapkanPengaturanBaterai() {
    // Buktikan diam dari awal pada pengaturan baru; Akurat
    // langsung live maksimum, Seimbang mulai adaptif lagi.
    _jangkarDiam = _posisiTerakhir;
    _terakhirBergerak = DateTime.now();
    _modeKirim = ModeKirimSharelock.live;
    if (mounted) setState(() {});
    unawaited(_mulaiStream());
    final p = _posisiTerakhir;
    if (p != null) unawaited(_kirimPosisi(p, paksa: true));
  }

  /// Kirim ter-throttle menurut logika murni sharelock_baterai:
  /// bergerak 5–10 detik, hemat heartbeat 90 detik, posisi sama
  /// ditahan sampai heartbeat, SOS/Akurat tiap 5 detik. Payload
  /// kecil: koordinat 7 desimal + client_mode live/hemat.
  Future<void> _kirimPosisi(Position p, {bool paksa = false}) async {
    if (!_berbagi && !_perluStart) return;
    final sekarang = DateTime.now();
    final terkirim = _posisiTerkirimSukses;
    final jarak = terkirim == null
        ? null
        : Geolocator.distanceBetween(
            terkirim.latitude, terkirim.longitude, p.latitude, p.longitude);
    // Fix basi (heartbeat posisi terakhir): kecepatan lamanya
    // bukan gerakan sekarang, jangan dipakai keputusan/payload.
    final fixBasi =
        sekarang.difference(p.timestamp) > const Duration(seconds: 30);
    final kecepatan = fixBasi ? null : _kecepatanValid(p);
    final boleh = bolehKirimPosisi(
      pengaturan: _pengaturanBaterai,
      sosAktifSendiri: _sosSendiriAktif,
      mode: _modeKirim,
      jedaSejakPercobaanTerakhir: _terakhirPercobaanKirim == null
          ? null
          : sekarang.difference(_terakhirPercobaanKirim!),
      jarakDariTerkirimMeter: jarak,
      selisihAkurasiMeter:
          terkirim == null ? null : p.accuracy - terkirim.accuracy,
      kecepatanMps: kecepatan,
      paksa: paksa || _perluStart,
      percobaanTerakhirGagal: _percobaanTerakhirGagal,
    );
    if (!boleh) return;
    // Cadangkan slot throttle sebelum await agar update GPS
    // beruntun tidak mengirim dobel bersamaan.
    _terakhirPercobaanKirim = sekarang;
    final start = _perluStart;
    // client_timestamp: waktu fix GPS bila masih segar; fix lama
    // yang dikirim ulang heartbeat memakai waktu kirim agar
    // server tidak menganggapnya basi.
    final fixSegar =
        sekarang.difference(p.timestamp) < const Duration(seconds: 30);
    try {
      final respons = await widget.post('/api/sharelock/location', {
        'latitude': bulatkanKoordinat(p.latitude),
        'longitude': bulatkanKoordinat(p.longitude),
        'accuracy': double.parse(p.accuracy.toStringAsFixed(1)),
        'heading': (p.heading.isFinite && p.heading >= 0)
            ? double.parse(p.heading.toStringAsFixed(2))
            : null,
        'speed': kecepatan == null
            ? null
            : double.parse(kecepatan.toStringAsFixed(2)),
        'client_timestamp':
            (fixSegar ? p.timestamp : sekarang).toUtc().toIso8601String(),
        'start': start,
        'client_mode': _sosSendiriAktif
            ? ModeKirimSharelock.live.clientMode
            : _modeKirim.clientMode,
        if (start) 'duration_minutes': _durasiMenit,
        if (start && _reportIdPilihan != null)
          'report_id': _reportIdPilihan,
      });
      _terapkanSesi(respons);
      _perluStart = false;
      _percobaanTerakhirGagal = false;
      _posisiTerkirimSukses = p;
      _terakhirKirimSukses = DateTime.now();
      if (mounted) setState(() => _errorKirim = null);
    } catch (e) {
      // Gagal kirim: start berikutnya tetap start:true; coba
      // lagi dipercepat logika murni (SOS 5 dtk, live 10 dtk,
      // hemat 30 dtk), tidak menunggu heartbeat penuh.
      if (start) _perluStart = true;
      _percobaanTerakhirGagal = true;
      if (mounted) {
        setState(() => _errorKirim =
            'Posisi gagal terkirim ke server ($e). Mencoba lagi otomatis.');
      }
    }
  }

  void _pesan(String teks) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(teks)));
  }

  // ---------- Tampilan ----------

  @override
  Widget build(BuildContext context) {
    final isi = Stack(
      children: [
        Positioned.fill(child: _peta()),
        DraggableScrollableSheet(
          initialChildSize: 0.34,
          minChildSize: 0.20,
          maxChildSize: 0.82,
          builder: (context, scrollController) => Container(
            decoration: const BoxDecoration(
              color: Color(0xFFF4F7FA),
              borderRadius:
                  BorderRadius.vertical(top: Radius.circular(26)),
              boxShadow: [
                BoxShadow(
                    color: Color(0x33000000),
                    blurRadius: 24,
                    offset: Offset(0, -6))
              ],
            ),
            child: _daftar(scrollController: scrollController),
          ),
        ),
      ],
    );
    if (widget.dariTab) {
      return SafeArea(bottom: false, child: isi);
    }
    return Scaffold(
      backgroundColor: const Color(0xFFF4F7FA),
      appBar: AppBar(
        backgroundColor: Colors.white,
        foregroundColor: _ink,
        elevation: 0,
        title: const Text('Sharelock Lapangan',
            style: TextStyle(fontWeight: FontWeight.w800, fontSize: 17)),
      ),
      body: SafeArea(top: false, child: isi),
    );
  }

  Widget _peta() {
    return Stack(
          children: [
            Positioned.fill(
              child: MapLibreMap(
                key: ValueKey('sharelock-map-$_percobaanPeta'),
                styleString: _stylePeta(satelit: _satelit),
                initialCameraPosition: CameraPosition(
                  target: (widget.fokusLat != null &&
                          widget.fokusLng != null)
                      ? LatLng(widget.fokusLat!, widget.fokusLng!)
                      : _targetAwal,
                  zoom: (widget.fokusLat != null &&
                          widget.fokusLng != null)
                      ? 15
                      : 11,
                  tilt: _tiltAwal,
                  bearing: _bearingAwal,
                ),
                myLocationEnabled: false,
                compassEnabled: false,
                rotateGesturesEnabled: false,
                tiltGesturesEnabled: false,
                onMapCreated: (c) => _controller = c,
                onStyleLoadedCallback: () {
                  _styleSiap = true;
                  _layerTerpasang = false;
                  if (mounted && _petaGagal) {
                    setState(() => _petaGagal = false);
                  }
                  unawaited(_pasangLayer());
                },
              ),
            ),
            // Bilah atas melayang: judul + cari orang + chip filter.
            Positioned(
              top: 12,
              left: 12,
              right: 12,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Container(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 16, vertical: 4),
                    decoration: BoxDecoration(
                      color: Colors.white,
                      borderRadius: BorderRadius.circular(999),
                      boxShadow: const [
                        BoxShadow(color: Color(0x33000000), blurRadius: 14)
                      ],
                    ),
                    child: Row(children: [
                      const Text('Sharelock',
                          style: TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w800,
                              color: _ink)),
                      const SizedBox(width: 10),
                      Expanded(
                        child: CupertinoSearchTextField(
                          controller: _cariOrang,
                          placeholder: 'Cari orang…',
                          backgroundColor: Colors.transparent,
                          onChanged: (_) => setState(() {}),
                        ),
                      ),
                    ]),
                  ),
                  const SizedBox(height: 9),
                  Wrap(spacing: 7, children: [
                    for (final (nilai, label) in const [
                      ('semua', 'Semua'),
                      ('nyala', 'Nyala'),
                      ('mati', 'Mati'),
                      ('sos', 'SOS'),
                    ])
                      GestureDetector(
                        onTap: () => setState(() => _filterStatus = nilai),
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 14, vertical: 8),
                          decoration: BoxDecoration(
                            color: _filterStatus == nilai
                                ? (nilai == 'sos' ? _merah : _azure)
                                : Colors.white,
                            borderRadius: BorderRadius.circular(99),
                            boxShadow: const [
                              BoxShadow(
                                  color: Color(0x26000000), blurRadius: 10)
                            ],
                          ),
                          child: Text(label,
                              style: TextStyle(
                                  fontSize: 13,
                                  fontWeight: FontWeight.w800,
                                  color: _filterStatus == nilai
                                      ? Colors.white
                                      : (nilai == 'sos' ? _merah : _ink))),
                        ),
                      ),
                  ]),
                ],
              ),
            ),
            // Kontrol kanan vertikal: layer, lokasi saya, zoom, fit.
            Positioned(
              top: 118,
              right: 12,
              child: Column(children: [
                GestureDetector(
                  onTap: () => _gantiGaya(!_satelit),
                  child: Container(
                    padding: const EdgeInsets.symmetric(
                        horizontal: 14, vertical: 10),
                    decoration: BoxDecoration(
                      color: Colors.white.withValues(alpha: 0.96),
                      borderRadius: BorderRadius.circular(99),
                      boxShadow: const [
                        BoxShadow(color: Color(0x33000000), blurRadius: 9)
                      ],
                    ),
                    child: Text(_satelit ? 'Peta' : 'Satelit',
                        style: const TextStyle(
                            fontSize: 13,
                            fontWeight: FontWeight.w800,
                            color: _azureDeep)),
                  ),
                ),
                const SizedBox(height: 9),
                _tombolPeta(CupertinoIcons.location_fill, 'Lokasi saya',
                    () => unawaited(_keLokasiSaya())),
                const SizedBox(height: 9),
                _tombolPeta(CupertinoIcons.add, 'Perbesar',
                    () => unawaited(_zoomPeta(1))),
                const SizedBox(height: 9),
                _tombolPeta(CupertinoIcons.minus, 'Perkecil',
                    () => unawaited(_zoomPeta(-1))),
                const SizedBox(height: 9),
                _tombolPeta(
                    CupertinoIcons.arrow_up_left_arrow_down_right,
                    'Tampilkan semua pin',
                    () => unawaited(
                        _fitKePin(_statuses.where((s) => s.adaPin).toList()))),
              ]),
            ),
            // Atribusi sumber peta, selalu tampil di peta.
            Positioned(
              left: 8,
              bottom: 210,
              child: Container(
                padding:
                    const EdgeInsets.symmetric(horizontal: 7, vertical: 3),
                decoration: BoxDecoration(
                  color: Colors.black.withValues(alpha: 0.45),
                  borderRadius: BorderRadius.circular(6),
                ),
                child: Text(
                  _satelit
                      ? '© Esri, Maxar, Earthstar Geographics'
                      : '© OpenStreetMap contributors',
                  style: const TextStyle(fontSize: 9.5, color: Colors.white),
                ),
              ),
            ),
            if (_petaGagal)
              Positioned.fill(
                child: Container(
                  color: const Color(0xFFF4F7FA).withValues(alpha: 0.96),
                  padding: const EdgeInsets.all(20),
                  child: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      const Icon(CupertinoIcons.map_fill,
                          size: 40, color: _inkSoft),
                      const SizedBox(height: 10),
                      const Text('Peta gagal dimuat',
                          style: TextStyle(
                              fontSize: 16,
                              fontWeight: FontWeight.w800,
                              color: _ink)),
                      const SizedBox(height: 4),
                      const Text(
                        'Periksa koneksi internet, lalu coba lagi. '
                        'Daftar status di bawah tetap bisa dipakai.',
                        textAlign: TextAlign.center,
                        style: TextStyle(fontSize: 12.5, color: _inkSoft),
                      ),
                      const SizedBox(height: 12),
                      CupertinoButton(
                        color: _azure,
                        borderRadius: BorderRadius.circular(14),
                        onPressed: _cobaLagiPeta,
                        child: const Text('Coba Lagi',
                            style: TextStyle(
                                fontWeight: FontWeight.w700,
                                color: Colors.white)),
                      ),
                    ],
                  ),
                ),
              ),
          ],
    );
  }

  Widget _tombolGaya(String teks, bool aktif, VoidCallback onTap) =>
      GestureDetector(
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 13, vertical: 7),
          decoration: BoxDecoration(
            color: aktif ? _azure : Colors.transparent,
            borderRadius: BorderRadius.circular(99),
          ),
          child: Text(teks,
              style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: aktif ? Colors.white : _ink)),
        ),
      );

  Widget _tombolPeta(IconData ikon, String tooltip, VoidCallback onTap) =>
      Tooltip(
        message: tooltip,
        child: GestureDetector(
          onTap: onTap,
          child: Container(
            width: 42,
            height: 42,
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.94),
              shape: BoxShape.circle,
              boxShadow: const [
                BoxShadow(color: Color(0x33000000), blurRadius: 8)
              ],
            ),
            child: Icon(ikon, size: 19, color: _azureDeep),
          ),
        ),
      );

  /// Indikator mode kirim saat ini + penjelasan singkatnya.
  Widget _indikatorMode() {
    final (label, detail, warna) = _sosSendiriAktif
        ? (
            'SOS aktif — Live akurat maksimum',
            'Hemat baterai diabaikan sampai SOS ditangani/dibatalkan',
            _merah,
          )
        : _modeKirim == ModeKirimSharelock.hemat
            ? (
                'Hemat baterai, diam',
                'Heartbeat tiap 90 detik • bergerak lagi langsung live',
                _hijauNyala,
              )
            : _pengaturanBaterai == PengaturanBateraiSharelock.akurat
                ? (
                    'Live akurat',
                    'Pengaturan Akurat: GPS maksimum terus',
                    _azureDeep,
                  )
                : (
                    'Live akurat',
                    'Diam 2,5 menit otomatis hemat baterai',
                    _azureDeep,
                  );
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 9),
      decoration: BoxDecoration(
        color: warna.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: warna.withValues(alpha: 0.5)),
      ),
      child: Row(children: [
        Container(
          width: 9,
          height: 9,
          decoration: BoxDecoration(shape: BoxShape.circle, color: warna),
        ),
        const SizedBox(width: 9),
        Expanded(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label,
                  style: const TextStyle(
                      fontSize: 13,
                      fontWeight: FontWeight.w800,
                      color: _ink)),
              Text(detail,
                  style:
                      const TextStyle(fontSize: 11.5, color: _inkSoft)),
            ],
          ),
        ),
      ]),
    );
  }

  String _teksTerakhirKirim() {
    final t = _terakhirKirimSukses;
    if (t == null) return '';
    final lokal = t.toLocal();
    String dua(int n) => n.toString().padLeft(2, '0');
    final jam =
        '${dua(lokal.hour)}.${dua(lokal.minute)}.${dua(lokal.second)}';
    final selisih = DateTime.now().difference(t).inSeconds;
    final relatif = selisih < 5
        ? 'baru saja'
        : selisih < 60
            ? '$selisih dtk lalu'
            : '${selisih ~/ 60} mnt lalu';
    return ' • terakhir terkirim $jam ($relatif)';
  }

  /// Pilihan sederhana Akurat/Seimbang (tersimpan di
  /// SharedPreferences, default Seimbang adaptif).
  Widget _pilihanPengaturanBaterai() {
    Widget pilihan(String teks, PengaturanBateraiSharelock nilai) {
      final aktif = _pengaturanBaterai == nilai;
      return Expanded(
        child: GestureDetector(
          onTap: () => _gantiPengaturanBaterai(nilai),
          child: Container(
            padding: const EdgeInsets.symmetric(vertical: 9),
            decoration: BoxDecoration(
              color: aktif ? _azure : Colors.transparent,
              borderRadius: BorderRadius.circular(99),
            ),
            child: Text(teks,
                textAlign: TextAlign.center,
                style: TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w800,
                    color: aktif ? Colors.white : _ink)),
          ),
        ),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const Text('Mode baterai Sharelock',
            style: TextStyle(
                fontSize: 12, fontWeight: FontWeight.w800, color: _ink)),
        const SizedBox(height: 6),
        Container(
          padding: const EdgeInsets.all(3),
          decoration: BoxDecoration(
            color: const Color(0xFFF4F7FA),
            borderRadius: BorderRadius.circular(99),
            border: Border.all(color: _lineSoft),
          ),
          child: Row(children: [
            pilihan('Seimbang', PengaturanBateraiSharelock.seimbang),
            pilihan('Akurat', PengaturanBateraiSharelock.akurat),
          ]),
        ),
      ],
    );
  }


  /// Lembar pilihan durasi ala WhatsApp: pratinjau posisi,
  /// 15 menit / 1 jam / 8 jam / Sampai saya matikan,
  /// pilihan laporan trip, tombol Bagikan. Mode extend
  /// untuk perpanjang/ubah durasi tanpa mati dulu.
  Future<void> _bukaLembarDurasi({bool extend = false}) async {
    await _muatPilihanLaporan();
    if (!mounted) return;
    var durasi = _durasiMenit;
    int? reportId = _reportIdPilihan;
    final hasil = await showModalBottomSheet<(int, int?, String)>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.transparent,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setSheet) {
          final pos = _posisiTerakhir;
          Widget pilihanDurasi(int menit, String label, String ket) {
            final aktif = durasi == menit;
            return GestureDetector(
              onTap: () => setSheet(() => durasi = menit),
              child: Container(
                margin: const EdgeInsets.only(top: 9),
                padding: const EdgeInsets.symmetric(
                    horizontal: 15, vertical: 14),
                decoration: BoxDecoration(
                  color: aktif ? const Color(0xFFEAF7FF) : Colors.white,
                  borderRadius: BorderRadius.circular(16),
                  border: Border.all(
                      color: aktif ? _azure : _lineSoft,
                      width: aktif ? 1.8 : 1),
                ),
                child: Row(children: [
                  Container(
                    width: 21,
                    height: 21,
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(
                          color: aktif ? _azure : _inkSoft, width: 2),
                    ),
                    child: aktif
                        ? Center(
                            child: Container(
                              width: 11,
                              height: 11,
                              decoration: const BoxDecoration(
                                  shape: BoxShape.circle, color: _azure),
                            ),
                          )
                        : null,
                  ),
                  const SizedBox(width: 12),
                  Text(label,
                      style: const TextStyle(
                          fontSize: 15,
                          fontWeight: FontWeight.w800,
                          color: _ink)),
                  if (ket.isNotEmpty)
                    Text('  • $ket',
                        style: const TextStyle(
                            fontSize: 12.5, color: _inkSoft)),
                ]),
              ),
            );
          }

          return Container(
            margin: const EdgeInsets.only(top: 50),
            padding: const EdgeInsets.fromLTRB(18, 12, 18, 22),
            decoration: const BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.vertical(top: Radius.circular(26)),
            ),
            child: SingleChildScrollView(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                mainAxisSize: MainAxisSize.min,
                children: [
                  Center(
                    child: Container(
                      width: 44,
                      height: 5,
                      decoration: BoxDecoration(
                        color: _lineSoft,
                        borderRadius: BorderRadius.circular(99),
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),
                  Text(
                      extend
                          ? 'Perpanjang / ubah durasi'
                          : 'Bagikan lokasi langsung',
                      style: const TextStyle(
                          fontSize: 20,
                          fontWeight: FontWeight.w800,
                          color: _ink)),
                  const SizedBox(height: 5),
                  const Text(
                      'Tim Barokah yang login bisa melihat posisimu '
                      'bergerak di peta selama durasi yang dipilih.',
                      style: TextStyle(
                          fontSize: 13, height: 1.4, color: _inkSoft)),
                  const SizedBox(height: 13),
                  Container(
                    height: 120,
                    decoration: BoxDecoration(
                      borderRadius: BorderRadius.circular(18),
                      gradient: const LinearGradient(colors: [
                        Color(0xFFDFF3E4),
                        Color(0xFFE8F6FF),
                        Color(0xFFFFF3D6),
                      ]),
                    ),
                    child: Center(
                      child: Column(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          const Icon(CupertinoIcons.location_solid,
                              size: 34, color: _azure),
                          const SizedBox(height: 6),
                          Text(
                              pos == null
                                  ? 'Posisi saya dicari saat Bagikan ditekan'
                                  : 'Posisi saya • akurasi '
                                      '±${pos.accuracy.round()} m',
                              style: const TextStyle(
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w700,
                                  color: _ink)),
                        ],
                      ),
                    ),
                  ),
                  pilihanDurasi(15, '15 menit', ''),
                  pilihanDurasi(60, '1 jam', ''),
                  pilihanDurasi(480, '8 jam', 'pas satu trip'),
                  pilihanDurasi(
                      4320, 'Sampai saya matikan', 'maksimal 3 hari'),
                  if (_pilihanLaporan.isNotEmpty && !extend) ...[
                    const SizedBox(height: 15),
                    const Text('Kaitkan ke laporan trip (opsional)',
                        style: TextStyle(
                            fontWeight: FontWeight.w800, color: _ink)),
                    const SizedBox(height: 8),
                    Wrap(spacing: 7, runSpacing: 7, children: [
                      GestureDetector(
                        onTap: () => setSheet(() => reportId = null),
                        child: Container(
                          padding: const EdgeInsets.symmetric(
                              horizontal: 12, vertical: 8),
                          decoration: BoxDecoration(
                            color: reportId == null
                                ? _azure
                                : Colors.white,
                            borderRadius: BorderRadius.circular(99),
                            border: Border.all(
                                color: reportId == null
                                    ? _azure
                                    : _lineSoft),
                          ),
                          child: Text('Tanpa laporan',
                              style: TextStyle(
                                  fontSize: 12.5,
                                  fontWeight: FontWeight.w700,
                                  color: reportId == null
                                      ? Colors.white
                                      : _ink)),
                        ),
                      ),
                      for (final laporan in _pilihanLaporan.take(6))
                        GestureDetector(
                          onTap: () => setSheet(() => reportId =
                              (laporan['id'] as num?)?.toInt()),
                          child: Container(
                            padding: const EdgeInsets.symmetric(
                                horizontal: 12, vertical: 8),
                            decoration: BoxDecoration(
                              color: reportId ==
                                      (laporan['id'] as num?)?.toInt()
                                  ? _azure
                                  : Colors.white,
                              borderRadius: BorderRadius.circular(99),
                              border: Border.all(color: _lineSoft),
                            ),
                            child: Text(
                                '${laporan['report_date']} — '
                                '${laporan['trip_name']}',
                                style: TextStyle(
                                    fontSize: 12.5,
                                    fontWeight: FontWeight.w700,
                                    color: reportId ==
                                            (laporan['id'] as num?)?.toInt()
                                        ? Colors.white
                                        : _ink)),
                          ),
                        ),
                    ]),
                  ],
                  const SizedBox(height: 18),
                  SizedBox(
                    height: 56,
                    child: CupertinoButton(
                      color: _azure,
                      borderRadius: BorderRadius.circular(16),
                      onPressed: () =>
                          Navigator.pop(ctx, (durasi, reportId, 'set')),
                      child: Text(extend ? 'Terapkan Durasi Baru' : 'Bagikan',
                          style: const TextStyle(
                              fontSize: 17,
                              fontWeight: FontWeight.w800,
                              color: Colors.white)),
                    ),
                  ),
                  if (extend) ...[
                    const SizedBox(height: 9),
                    CupertinoButton(
                      color: const Color(0xFFEAF7FF),
                      borderRadius: BorderRadius.circular(16),
                      onPressed: () =>
                          Navigator.pop(ctx, (durasi, reportId, 'add')),
                      child: const Text(
                          'Perpanjang sisa waktu (+ durasi pilihan)',
                          style: TextStyle(
                              fontWeight: FontWeight.w800, color: _ink)),
                    ),
                  ],
                ],
              ),
            ),
          );
        },
      ),
    );
    if (hasil == null || !mounted) return;
    setState(() {
      _durasiMenit = hasil.$1;
      _reportIdPilihan = hasil.$2;
    });
    if (extend) {
      try {
        final respons = await widget.post('/api/sharelock/extend', {
          'duration_minutes': hasil.$1,
          'extend_mode': hasil.$3,
        });
        _terapkanSesi(respons);
        if (mounted) setState(() {});
        _pesan('Durasi berbagi diperbarui, $_sisaWaktuTeks.');
      } catch (e) {
        _pesan('Perpanjang durasi gagal: $e');
      }
    } else {
      await _nyalakan();
    }
  }

  Widget _panelToggle() {
    final acc = _posisiTerakhir?.accuracy;
    return Padding(
      padding: const EdgeInsets.fromLTRB(0, 12, 0, 4),
      child: Container(
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(20),
          border: Border.all(color: _lineSoft),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            SizedBox(
              height: 54,
              child: CupertinoButton(
                color: _berbagi ? _merah : _azure,
                borderRadius: BorderRadius.circular(16),
                onPressed: _sibukToggle
                    ? null
                    : () => unawaited(_berbagi
                        ? _matikan()
                        : _bukaLembarDurasi()),
                child: Text(
                  _sibukToggle
                      ? 'Memproses…'
                      : _berbagi
                          ? 'Berhenti Berbagi'
                          : '📍 Bagikan Lokasi Langsung',
                  style: const TextStyle(
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                      color: Colors.white),
                ),
              ),
            ),
            if (_berbagi) ...[
              const SizedBox(height: 10),
              Row(children: [
                Container(
                  width: 12,
                  height: 12,
                  decoration: const BoxDecoration(
                      shape: BoxShape.circle, color: _hijauNyala),
                ),
                const SizedBox(width: 9),
                Expanded(
                  child: Text(
                      'Berbagi lokasi langsung'
                      '${_sisaWaktuTeks.isEmpty ? '' : ' • $_sisaWaktuTeks'}',
                      style: const TextStyle(
                          fontSize: 15,
                          fontWeight: FontWeight.w800,
                          color: _ink)),
                ),
              ]),
              const SizedBox(height: 10),
              CupertinoButton(
                color: const Color(0xFFEAF7FF),
                borderRadius: BorderRadius.circular(15),
                onPressed: () => unawaited(_bukaLembarDurasi(extend: true)),
                child: const Text('Perpanjang / Ubah Durasi',
                    style: TextStyle(
                        fontWeight: FontWeight.w800, color: _ink)),
              ),
            ],
            const SizedBox(height: 8),
            if (_berbagi) ...[
              _indikatorMode(),
              const SizedBox(height: 6),
              Text(
                acc == null
                    ? 'Menunggu sinyal GPS pertama…'
                    : 'Posisi saya terkirim • akurasi ±${acc.round()} m'
                        '${_teksTerakhirKirim()}',
                style: const TextStyle(
                    fontSize: 12.5,
                    fontWeight: FontWeight.w700,
                    color: _ink),
              ),
            ],
            if (_berbagi && acc != null && acc > 100)
              const Padding(
                padding: EdgeInsets.only(top: 4),
                child: Text(
                  'Akurasi masih kasar (>100 m). Pindah ke area '
                  'terbuka, jauh dari gedung/atap, dan pastikan '
                  'izin lokasi presisi aktif.',
                  style: TextStyle(fontSize: 12, color: _merah),
                ),
              ),
            if (_presisiRendah && _berbagi)
              const Padding(
                padding: EdgeInsets.only(top: 4),
                child: Text(
                  'Izin lokasi masih perkiraan, bukan presisi — '
                  'pin bisa meleset jauh dari posisi asli.',
                  style: TextStyle(fontSize: 12, color: _merah),
                ),
              ),
            if (_errorKirim != null)
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(_errorKirim!,
                    style: const TextStyle(fontSize: 12, color: _merah)),
              ),
            const SizedBox(height: 12),
            _pilihanPengaturanBaterai(),
            const SizedBox(height: 8),
            const Text(
              'Seimbang (default): bergerak akurat, diam 2,5 menit '
              'otomatis hemat baterai dengan heartbeat 90 detik; '
              'bergerak lagi langsung akurat. Akurat: GPS maksimum '
              'terus. SOS aktif selalu maksimum. Akurasi tergantung '
              'GPS HP dan izin lokasi presisi. Di Android posisi '
              'tetap terkirim selama notifikasi Sharelock berjalan '
              'dan notifikasi berhenti total saat dimatikan; di iOS '
              'selama aplikasi terbuka. Menutup aplikasi / '
              'meninggalkan layar ini menghentikan pengiriman.',
              style: TextStyle(fontSize: 11.5, height: 1.4, color: _inkSoft),
            ),
          ],
        ),
      ),
    );
  }

  bool _terlihat(_StatusOrang s) {
    final cari = _cariOrang.text.trim().toLowerCase();
    if (cari.isNotEmpty &&
        !'${s.nama} ${s.username} ${s.roleLabel}'
            .toLowerCase()
            .contains(cari)) {
      return false;
    }
    return switch (_filterStatus) {
      'nyala' => s.state != 'mati',
      'mati' => s.state == 'mati',
      'sos' => s.sos,
      _ => true,
    };
  }

  Widget _daftar({ScrollController? scrollController}) {
    if (_memuatAwal) {
      return const Center(child: CupertinoActivityIndicator());
    }
    final tampil = _statuses.where(_terlihat).toList();
    final nyala = _statuses.where((s) => s.state != 'mati').length;
    return ListView(
      controller: scrollController,
      padding: EdgeInsets.fromLTRB(14, 8, 14, widget.dariTab ? 120 : 32),
      children: [
        Center(
          child: Container(
            width: 44,
            height: 5,
            decoration: BoxDecoration(
              color: _lineSoft,
              borderRadius: BorderRadius.circular(99),
            ),
          ),
        ),
        const SizedBox(height: 10),
        Text('$nyala berbagi • ${_statuses.length - nyala} tidak berbagi',
            style: const TextStyle(
                fontSize: 16, fontWeight: FontWeight.w800, color: _ink)),
        _panelToggle(),
        PanelSosPengirim(post: widget.post, username: widget.username),
        const SizedBox(height: 12),
        if (_errorStatus != null)
          Container(
            margin: const EdgeInsets.only(bottom: 10),
            padding: const EdgeInsets.all(12),
            decoration: BoxDecoration(
              color: const Color(0xFFFFF3CD),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: _gold),
            ),
            child: Text(_errorStatus!,
                style: const TextStyle(fontSize: 12.5, color: _ink)),
          ),
        if (_statuses.isEmpty && _errorStatus == null)
          const Padding(
            padding: EdgeInsets.all(18),
            child: Text(
              'Belum ada akun lapangan yang terdaftar untuk '
              'sharelock.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 13, color: _inkSoft),
            ),
          ),
        for (final s in tampil) _barisStatus(s),
      ],
    );
  }

  Widget _barisStatus(_StatusOrang s) {
    final detail = <String>[
      s.roleLabel,
      if (s.trip.isNotEmpty) s.trip,
      if (s.adaPin && s.accuracy != null) '±${s.accuracy!.round()} m',
      if (s.adaPin && (s.speed ?? 0) > 0.5)
        '${(s.speed! * 3.6).round()} km/jam',
      if (s.remainingLabel.isNotEmpty) s.remainingLabel,
      if (s.adaPin && s.clientMode == 'hemat') 'hemat baterai, diam',
      if (s.agoTeks.isNotEmpty)
        s.state == 'mati' ? 'terakhir ${s.agoTeks}' : s.agoTeks,
    ].join(' • ');
    final labelState = switch (s.state) {
      'nyala' => 'Nyala',
      'basi' => 'Basi',
      _ => 'Mati',
    };
    return Padding(
      padding: const EdgeInsets.only(bottom: 9),
      child: GestureDetector(
        onTap: () => _kartuOrang(s),
        child: Container(
          padding: const EdgeInsets.all(13),
          decoration: BoxDecoration(
            color: s.sos ? const Color(0xFFFDECEA) : Colors.white,
            borderRadius: BorderRadius.circular(18),
            border: Border.all(
                color: s.sos ? _merah : _lineSoft,
                width: s.sos ? 1.6 : 1),
          ),
          child: Row(children: [
            _avatar(s),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Row(children: [
                    Flexible(
                      child: Text(s.nama,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              fontSize: 15,
                              fontWeight: FontWeight.w700,
                              color: _ink)),
                    ),
                    if (s.sos) ...[
                      const SizedBox(width: 8),
                      Container(
                        padding: const EdgeInsets.symmetric(
                            horizontal: 8, vertical: 2),
                        decoration: BoxDecoration(
                          color: _merah,
                          borderRadius: BorderRadius.circular(99),
                        ),
                        child: const Text('SOS',
                            style: TextStyle(
                                fontSize: 11,
                                fontWeight: FontWeight.w800,
                                color: Colors.white)),
                      ),
                    ],
                  ]),
                  const SizedBox(height: 2),
                  Text(detail,
                      style: const TextStyle(
                          fontSize: 12.5, height: 1.4, color: _inkSoft)),
                ],
              ),
            ),
            Container(
              padding:
                  const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(
                color: s.warna.withValues(alpha: 0.14),
                borderRadius: BorderRadius.circular(99),
                border: Border.all(color: s.warna.withValues(alpha: 0.5)),
              ),
              child: Text(labelState,
                  style: TextStyle(
                      fontSize: 11.5,
                      fontWeight: FontWeight.w800,
                      color: s.state == 'mati' ? _inkSoft : s.warna)),
            ),
          ]),
        ),
      ),
    );
  }

  void _kartuOrang(_StatusOrang s) {
    if (s.adaPin) {
      final c = _controller;
      if (c != null) {
        unawaited(c.animateCamera(
          CameraUpdate.newCameraPosition(CameraPosition(
            target: LatLng(s.lat!, s.lng!),
            zoom: 16,
          )),
          duration: const Duration(milliseconds: 800),
        ));
      }
    }
    showModalBottomSheet<void>(
      context: context,
      backgroundColor: Colors.transparent,
      builder: (ctx) => Container(
        margin: const EdgeInsets.all(12),
        padding: const EdgeInsets.all(18),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(24),
        ),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(children: [
              _avatar(s),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(s.nama + (s.sos ? ' 🆘 SOS' : ''),
                        style: const TextStyle(
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                            color: _ink)),
                    Text(s.roleLabel,
                        style: const TextStyle(
                            fontSize: 12.5,
                            fontWeight: FontWeight.w700,
                            color: _azureDeep)),
                  ],
                ),
              ),
            ]),
            const SizedBox(height: 12),
            Text(
              [
                s.sos
                    ? 'SOS aktif'
                    : s.state == 'mati'
                        ? 'Tidak berbagi'
                        : 'Berbagi lokasi langsung',
                if (s.remainingLabel.isNotEmpty) s.remainingLabel,
                if (s.trip.isNotEmpty) 'Trip: ${s.trip}',
                if (s.adaPin && s.accuracy != null)
                  'Akurasi GPS ±${s.accuracy!.round()} m',
                if (s.adaPin && s.clientMode == 'hemat')
                  '🔋 Hemat baterai, diam',
                if (s.agoTeks.isNotEmpty)
                  'Terakhir update ${s.agoTeks}',
              ].join(' • '),
              style: const TextStyle(
                  fontSize: 13.5, height: 1.5, color: _inkSoft),
            ),
            if (s.whatsappUrl.startsWith('http')) ...[
              const SizedBox(height: 15),
              CupertinoButton(
                color: const Color(0xFF16A34A),
                borderRadius: BorderRadius.circular(15),
                onPressed: () async {
                  final uri = Uri.tryParse(s.whatsappUrl);
                  if (uri != null) {
                    await launchUrl(uri,
                        mode: LaunchMode.externalApplication);
                  }
                },
                child: const Text('Chat WhatsApp',
                    style: TextStyle(
                        fontWeight: FontWeight.w800,
                        color: Colors.white)),
              ),
            ],
          ],
        ),
      ),
    );
  }

  Widget _avatar(_StatusOrang s) {
    final inisial = s.nama.trim().isEmpty
        ? '?'
        : s.nama.trim().split(RegExp(r'\s+')).take(2).map((k) => k[0]).join().toUpperCase();
    final cadangan = Container(
      width: 44,
      height: 44,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        color: s.warna.withValues(alpha: 0.16),
        border: Border.all(color: s.warna, width: 2),
      ),
      child: Center(
        child: Text(inisial,
            style: TextStyle(
                fontSize: 14, fontWeight: FontWeight.w800, color: s.warna)),
      ),
    );
    if (!s.photo.startsWith('http')) return cadangan;
    return ClipOval(
      child: Image.network(
        s.photo,
        width: 44,
        height: 44,
        fit: BoxFit.cover,
        errorBuilder: (_, __, ___) => cadangan,
      ),
    );
  }
}
