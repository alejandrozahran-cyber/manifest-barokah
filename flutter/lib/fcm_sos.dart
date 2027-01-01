import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter/widgets.dart';

import 'fcm_sos_payload.dart';
import 'sos_darurat.dart';

// FCM SOS Darurat — push agar alarm SOS sampai walau aplikasi
// ditutup total/dibunuh Android (polling sos_darurat.dart hanya
// jalan selama proses hidup; keduanya jalan bersamaan, polling
// tetap penentu keadaan akhir dari server).
//
// AMAN TANPA KONFIGURASI: selama google-services.json belum
// dipasang Zahran di flutter/android/app/ (lihat flutter/README.md
// "Aktivasi FCM SOS"), Firebase.initializeApp gagal, ditangkap di
// sini, status menjadi "FCM belum aktif", dan aplikasi berjalan
// normal dengan polling seperti sebelumnya. Tidak ada config
// palsu di repo.
//
// Alur:
// - main(): FcmSos.inisialisasiAwal() (tanpa menunggu) — init
//   Firebase + daftarkan background handler.
// - Sesudah login (Shell): FcmSos.aktifkanSetelahLogin(...) —
//   izin notifikasi, buat channel SOS native, getToken +
//   onTokenRefresh -> POST /api/device-token (ApiClient yang sama,
//   token Bearer + host terkunci; file ini tidak tahu base URL).
// - Logout: ApiClient.logout() memanggil
//   FcmSos.hapusTokenDariServer(...) SEBELUM token login dicabut,
//   DELETE /api/device-token dengan body token perangkat ini.
// - Pesan type=sos: notifikasi alarm ongoing/insistent/
//   fullScreenIntent yang sama dengan polling (MethodChannel
//   ".../notif" -> ManifestNotif.sosPush, channel
//   manifest_sos_darurat_v2) + polling SOS disegarkan agar layar
//   merah tampil. type=sos_resolved: hanya ID yang selesai dihapus;
//   alarm SOS lain tetap menyala tanpa menunggu polling.
// - Aplikasi dibunuh: isolate background Dart TIDAK punya
//   MethodChannel MainActivity, jadi jalur utama saat tertutup
//   adalah service native ManifestFcmService.kt (subclass service
//   firebase_messaging) yang memanggil ManifestNotif langsung;
//   background handler Dart di bawah adalah lapis kedua dan
//   dedupe 60 detik di ManifestNotif mencegah bunyi dobel.
// - Ketuk notifikasi: onMessageOpenedApp + getInitialMessage
//   membuka peta Sharelock terfokus ke pengirim (callback dari
//   main.dart); layar merah SOS tampil dari polling sesudah login.
//
// Kontrak server: data-only message prioritas tinggi,
// type=sos|sos_resolved, sos_id, sender_name, lat, lng,
// accuracy, created_at (lihat fcm_sos_payload.dart).
// POST /api/device-token body {token, fcm_token, platform} dan
// DELETE body yang sama — dua nama field dikirim agar server
// boleh memakai salah satu; field tak dikenal diabaikan Laravel.

typedef FcmPost = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef FcmDelete = Future<dynamic> Function(
    String path, Map<String, dynamic> body);
typedef FcmBukaSos = void Function(FcmSosPayload payload);

const _kanalNotifFcm =
    MethodChannel('id.barokahtour.barokah_manifest/notif');

/// Id channel notifikasi SOS — HARUS sama dengan CHANNEL_SOS_ID
/// di ManifestNotif.kt dan meta-data default_notification_channel_id
/// di AndroidManifest.xml.
const channelSosFcmId = 'manifest_sos_darurat_v2';

/// Status diagnostik FCM untuk menu Lainnya → Status FCM SOS.
/// Teksnya untuk pengguna, tanpa token/detail config.
class FcmSosStatus {
  final bool aktif;
  final String teks;
  const FcmSosStatus(this.aktif, this.teks);
}

const _statusBelumAktif = FcmSosStatus(
  false,
  'FCM belum aktif di HP ini — SOS diterima lewat polling saat '
  'aplikasi terbuka. Aktivasi: lihat README flutter (pasang '
  'google-services.json lalu build ulang).',
);

/// Background handler FCM (aplikasi di latar belakang/dibunuh).
/// Wajib top-level + @pragma agar tidak dibuang tree-shaking.
/// MethodChannel di sini best-effort: di isolate background
/// channel MainActivity biasanya tidak terdaftar, alarm utama
/// dinyalakan ManifestFcmService.kt secara native.
@pragma('vm:entry-point')
Future<void> fcmSosBackgroundHandler(RemoteMessage message) async {
  WidgetsFlutterBinding.ensureInitialized();
  final payload = parseFcmSosPayload(message.data);
  if (payload == null) return;
  try {
    await _terapkanPayloadNative(payload);
  } catch (_) {
    // Channel tidak ada di isolate ini: native service yang
    // menangani; jangan crash isolate background.
  }
}

Future<void> _terapkanPayloadNative(FcmSosPayload payload) async {
  // Generic Sharelock notices are handled once by the native service,
  // which checks the persisted authenticated-session ledger. Background
  // isolates must not bypass that gate via the generic reminder channel.
  if (payload.isSharelockStarted) return;
  await _kanalNotifFcm.invokeMethod<dynamic>('sosPush', {
    'id': payload.sosId,
    'version': payload.eventVersion,
    'active': !payload.isResolved,
  });
}

class FcmSos {
  /// Status untuk diagnostik sederhana di menu Lainnya.
  static final status = ValueNotifier<FcmSosStatus>(
      const FcmSosStatus(false, 'FCM belum diperiksa…'));

  static Future<bool>? _inisialisasi;
  static bool _firebaseSiap = false;
  static bool _loginAktif = false;
  static String? _tokenPerangkat;
  static FcmPost? _post;
  static FcmBukaSos? _bukaSos;
  static String? Function()? _username;
  static FcmSosPayload? _pendingBuka;
  static final _langganan = <StreamSubscription<dynamic>>[];

  static bool get firebaseSiap => _firebaseSiap;

  /// Init Firebase sekali, aman gagal (tanpa google-services.json
  /// aplikasi tetap jalan, status "FCM belum aktif"). Dipanggil
  /// main() sebelum runApp tanpa ditunggu; pemanggil lain
  /// menunggu future yang sama.
  static Future<bool> inisialisasiAwal() {
    return _inisialisasi ??= () async {
      try {
        if (Firebase.apps.isEmpty) {
          await Firebase.initializeApp();
        }
        _firebaseSiap = true;
        // Daftarkan background handler sedini mungkin agar pesan
        // saat aplikasi dibunuh sampai ke handler Dart juga
        // (native service tetap jalur utama alarmnya).
        FirebaseMessaging.onBackgroundMessage(
            fcmSosBackgroundHandler);
        status.value = const FcmSosStatus(
          true,
          'FCM aktif di HP ini. Token perangkat didaftarkan ke '
          'server sesudah login.',
        );
      } catch (_) {
        _firebaseSiap = false;
        status.value = _statusBelumAktif;
      }
      return _firebaseSiap;
    }();
  }

  /// Sesudah login (Shell initState, bersama SosDaruratManager).
  /// Meminta izin notifikasi, mendaftarkan token perangkat ke
  /// server, dan memasang listener foreground/ketuk notifikasi.
  /// Semua kegagalan ditangkap: login tidak boleh gagal karena FCM.
  static Future<void> aktifkanSetelahLogin({
    required FcmPost post,
    required FcmBukaSos bukaSos,
    required String? Function() username,
  }) async {
    _post = post;
    _bukaSos = bukaSos;
    _username = username;
    _loginAktif = true;
    if (!await inisialisasiAwal()) return;
    try {
      final messaging = FirebaseMessaging.instance;
      // Channel SOS dibuat SEBELUM token didaftarkan agar
      // notifikasi pertama sudah masuk channel kepentingan
      // tertinggi yang benar (bukan channel bawaan FCM).
      try {
        await _kanalNotifFcm.invokeMethod<void>('buatChannelSos');
      } catch (_) {}
      final izin = await messaging.requestPermission(
        alert: true,
        badge: true,
        sound: true,
      );
      // Foreground: jangan tampilkan banner bawaan sistem;
      // alarm ongoing + layar merah aplikasi yang menangani.
      await messaging.setForegroundNotificationPresentationOptions(
        alert: false,
        badge: false,
        sound: false,
      );
      _pasangListener(messaging);
      final token = await messaging.getToken();
      if (token == null || token.isEmpty) {
        throw StateError('Token FCM belum tersedia.');
      }
      await _kirimToken(token);
      if (!_loginAktif) return;
      final izinDitolak =
          izin.authorizationStatus == AuthorizationStatus.denied;
      status.value = FcmSosStatus(
        true,
        izinDitolak
            ? 'FCM aktif, tetapi izin notifikasi HP ini ditolak — '
                'alarm SOS tidak berbunyi di luar aplikasi. '
                'Izinkan notifikasi Barokah Manifest di '
                'pengaturan HP.'
            : 'FCM terdaftar — penerimaan SOS saat aplikasi tertutup '
                'bergantung izin, jaringan, dan pembatasan Android. '
                'Gunakan telepon/WA sebagai cadangan.',
      );
      // Ketuk notifikasi yang membuka aplikasi dari keadaan
      // tertutup total, atau payload yang menunggu login.
      final awal = await messaging.getInitialMessage();
      final payloadAwal =
          awal == null ? null : parseFcmSosPayload(awal.data);
      final pending = _pendingBuka;
      _pendingBuka = null;
      final tujuan = payloadAwal ?? pending;
      if (tujuan != null && tujuan.isSos) _buka(tujuan);
    } catch (_) {
      // Token/izin gagal (mis. Play Services tidak ada): polling
      // SOS tetap jalan; status jujur, jangan klaim aktif penuh.
      if (_firebaseSiap) {
        status.value = const FcmSosStatus(
          false,
          'FCM terpasang tetapi token perangkat belum berhasil '
          'didaftarkan (periksa Google Play Services/koneksi). '
          'SOS sementara lewat polling saat aplikasi terbuka.',
        );
      }
    }
  }

  static void _pasangListener(FirebaseMessaging messaging) {
    // Listener sesi lama selalu diganti, tidak ditumpuk tiap
    // Shell dibuat ulang (login ulang/ganti akun).
    _batalkanListener();
    _langganan.add(messaging.onTokenRefresh.listen((token) {
      if (!_loginAktif || token.isEmpty) return;
      unawaited(_kirimToken(token).catchError((_) {}));
    }));
    _langganan.add(FirebaseMessaging.onMessage.listen((message) {
      final payload = parseFcmSosPayload(message.data);
      if (payload == null) return;
      unawaited(_tanganiForeground(payload));
    }));
    _langganan.add(
        FirebaseMessaging.onMessageOpenedApp.listen((message) {
      final payload = parseFcmSosPayload(message.data);
      if (payload == null) return;
      if (payload.isSharelockStarted) {
        // Ketuk notifikasi berbagi: buka peta sharelock
        // lewat jalur buka yang sama (fokus koordinat bila ada).
        _buka(payload);
        return;
      }
      if (!payload.isSos) return;
      _buka(payload);
    }));
  }

  static Future<void> _tanganiForeground(FcmSosPayload payload) async {
    if (!_loginAktif) return;
    try {
      // SOS sendiri tidak boleh membunyikan alarm di HP pengirim;
      // polling yang menentukan status pengirim di panel.
      if (!(payload.isSos && payload.milikSendiri(_username?.call()))) {
        await _terapkanPayloadNative(payload);
      }
    } catch (_) {}
    if (payload.isSharelockStarted) return;
    // Keadaan akhir selalu dari server: polling menampilkan
    // layar merah (sos) atau menutupnya (sos_resolved; SOS lain
    // yang masih aktif menyalakan alarm lagi).
    unawaited(SosDaruratManager.segarkan());
  }

  static void _buka(FcmSosPayload payload) {
    if (!_loginAktif || _bukaSos == null) {
      // Belum login/Shell belum siap: simpan, dibuka sesudah
      // aktifkanSetelahLogin. Layar SOS sendiri tampil dari
      // polling begitu login.
      _pendingBuka = payload;
      return;
    }
    unawaited(SosDaruratManager.segarkan());
    _bukaSos!.call(payload);
  }

  static Future<void> _kirimToken(String token) async {
    final post = _post;
    if (post == null || !_loginAktif) return;
    _tokenPerangkat = token;
    await post('/api/device-token', {
      'token': token,
      'fcm_token': token,
      'platform': defaultTargetPlatform == TargetPlatform.iOS
          ? 'ios'
          : 'android',
    });
  }

  /// Logout: hapus pendaftaran token perangkat ini dari server.
  /// WAJIB dipanggil sebelum token login dicabut/dihapus
  /// (ApiClient.logout melakukannya). Kegagalan (offline) tidak
  /// memblokir logout; token yang sama didaftarkan ulang ke akun
  /// berikutnya saat login, server menimpa pemiliknya.
  static Future<void> hapusTokenDariServer(FcmDelete delete) async {
    if (!_firebaseSiap) return;
    try {
      var token = _tokenPerangkat;
      if (token == null || token.isEmpty) {
        token = await FirebaseMessaging.instance
            .getToken()
            .timeout(const Duration(seconds: 5));
      }
      if (token == null || token.isEmpty) return;
      await delete('/api/device-token', {
        'token': token,
        'fcm_token': token,
        'platform': defaultTargetPlatform == TargetPlatform.iOS
            ? 'ios'
            : 'android',
      }).timeout(const Duration(seconds: 8));
    } catch (_) {
      // Offline/server gagal: logout tetap lanjut.
    }
  }

  /// Sesi berakhir (logout/401/ganti akun, dari
  /// bersihkanStateSesi): listener FCM sesi ini berhenti agar
  /// token refresh/pesan tidak memakai akun lama. Token
  /// perangkat TIDAK dihapus dari Firebase — pendaftaran server
  /// yang dihapus saat logout, login berikutnya mendaftar ulang.
  static void berhentiSesi() {
    _loginAktif = false;
    _batalkanListener();
  }

  static void _batalkanListener() {
    for (final s in _langganan) {
      unawaited(s.cancel());
    }
    _langganan.clear();
  }
}
