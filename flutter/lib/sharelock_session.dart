import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geolocator_android/geolocator_android.dart';
import 'package:geolocator_apple/geolocator_apple.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'sharelock_baterai.dart';
import 'sos_darurat.dart';

/// One explicit-consent location session per signed-in account, not per page.
/// The foreground GPS stream is retained when the map widget is disposed.
/// The OS may still stop/kill the process; the server then shows a stale fix.
class SharelockSession extends ChangeNotifier with WidgetsBindingObserver {
  SharelockSession({
    Future<bool> Function()? locationEnabled,
    Future<LocationPermission> Function()? permission,
    Future<LocationPermission> Function()? requestPermission,
    Future<LocationAccuracyStatus> Function()? accuracy,
    Stream<Position> Function(LocationSettings)? positions,
    Future<Position> Function()? freshPosition,
  }) : _locationEnabled =
           locationEnabled ?? Geolocator.isLocationServiceEnabled,
       _permission = permission ?? Geolocator.checkPermission,
       _requestPermission = requestPermission ?? Geolocator.requestPermission,
       _accuracy = accuracy ?? Geolocator.getLocationAccuracy,
       _positions =
           positions ??
           ((settings) =>
               Geolocator.getPositionStream(locationSettings: settings)),
       _freshPosition =
           freshPosition ??
           (() => Geolocator.getCurrentPosition(
             locationSettings: const LocationSettings(
               accuracy: LocationAccuracy.high,
               timeLimit: Duration(seconds: 10),
             ),
           ));
  final Future<bool> Function() _locationEnabled;
  final Future<LocationPermission> Function() _permission, _requestPermission;
  final Future<LocationAccuracyStatus> Function() _accuracy;
  final Stream<Position> Function(LocationSettings) _positions;
  final Future<Position> Function() _freshPosition;
  bool _refreshing = false;
  DateTime? _lastFixAttempt;
  static final instance = SharelockSession();
  Future<dynamic> Function(String, Map<String, dynamic>)? _post;
  Future<dynamic> Function()? _getStatus;
  String Function()? _account;
  String _bound = '';
  bool _listening = false,
      _foreground = true,
      _sending = false,
      _stopping = false;
  Future<void>? _inflight;
  int _generation = 0;
  StreamSubscription<Position>? _stream;
  Timer? _timer;
  DateTime? _lastAttempt, _lastMotion;
  Position? _anchor;
  bool _lastFailed = false;
  int? _autoSosId, _ignoredSosId;
  bool Function(Object)? _terminal, _conflict;
  // The UUID belongs to this explicit session, not the device or user.
  // Generate once before start and reuse even if the start response is lost.
  String? _sessionId, _pendingStopId;
  bool _restoredStop = false;
  Future<void>? _restoreFuture;
  static const _savedSessionKey = 'sharelock_server_session_v1';

  bool get stopPending => _pendingStopId != null;

  static String _newSessionId() {
    final random = Random.secure();
    final bytes = List<int>.generate(16, (_) => random.nextInt(256));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    final h = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
    return '${h.substring(0, 8)}-${h.substring(8, 12)}-${h.substring(12, 16)}-${h.substring(16, 20)}-${h.substring(20)}';
  }

  // Persist only the ID/account (not coordinates or token) before a start
  // may reach the server. A lost response is therefore recoverable after
  // process death. Never restore a GPS stream automatically.
  Future<void> _rememberServerSession(String id, String account) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(
        _savedSessionKey,
        jsonEncode({'account': account, 'id': id}),
      );
    } catch (_) {}
  }

  Future<void> _restoreServerSession(String account, int gen) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      final record = jsonDecode(prefs.getString(_savedSessionKey) ?? 'null');
      if (!_valid || gen != _generation || account != _bound || sharing || busy)
        return;
      if (record is Map &&
          record['account'] == account &&
          record['id'] is String) {
        final id = record['id'] as String;
        if (RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ).hasMatch(id)) {
          _pendingStopId = id;
          _restoredStop = true;
          error =
              'GPS HP ini berhenti; sesi sebelumnya belum terkonfirmasi berhenti di server. Coba hentikan kembali.';
          notifyListeners();
        }
      }
    } catch (_) {}
  }

  Future<void> _forgetServerSession(String? id, String account) async {
    if (id == null) return;
    try {
      final prefs = await SharedPreferences.getInstance();
      final record = jsonDecode(prefs.getString(_savedSessionKey) ?? 'null');
      if (record is Map && record['account'] == account && record['id'] == id) {
        await prefs.remove(_savedSessionKey);
      }
    } catch (_) {}
  }

  bool sharing = false,
      busy = false,
      needsStart = true,
      reduced = false,
      sosOwn = false;
  Position? position, lastSentPosition;
  DateTime? lastSuccess, expiresAt;
  String? error;
  int duration = 480;
  int? reportId;
  var battery = PengaturanBateraiSharelock.seimbang;
  var mode = ModeKirimSharelock.live;
  bool get _valid => _bound.isNotEmpty && _account?.call() == _bound;

  void bind({
    required String Function() identity,
    required Future<dynamic> Function(String, Map<String, dynamic>) post,
    bool Function(Object)? terminal,
    bool Function(Object)? conflict,
    Future<dynamic> Function()? getStatus,
  }) {
    final next = identity();
    final changed = next != _bound;
    if (changed) {
      unawaited(clear());
      _bound = next;
    }
    _account = identity;
    _post = post;
    _terminal = terminal;
    _conflict = conflict;
    _getStatus = getStatus;
    if (changed && next.isNotEmpty)
      _restoreFuture = _restoreServerSession(next, _generation);
    if (!_listening) {
      _listening = true;
      WidgetsBinding.instance.addObserver(this);
      SosDaruratManager.aktif.addListener(_sosChanged);
    }
    unawaited(_loadBattery());
    _sosChanged();
  }

  Future<void> _loadBattery() async {
    final gen = _generation;
    try {
      final prefs = await SharedPreferences.getInstance();
      if (gen != _generation || !_valid) return;
      battery = pengaturanBateraiDariTeks(
        prefs.getString('sharelock_mode_baterai'),
      );
      notifyListeners();
    } catch (_) {}
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    _foreground = state == AppLifecycleState.resumed;
    if (_foreground && _valid) {
      _sosChanged();
      if (sharing) unawaited(_tick());
    }
  }

  void _sosChanged() {
    if (!_valid) return;
    final list = SosDaruratManager.aktif.value;
    final own = list
        .where((e) => e.milikSendiri(SosDaruratManager.usernameSaya))
        .firstOrNull;
    final before = sosOwn;
    sosOwn = own != null;
    if (sharing && before != sosOwn) {
      mode = ModeKirimSharelock.live;
      _lastMotion = DateTime.now();
      notifyListeners();
      final p = position;
      if (p != null) unawaited(_send(p, force: true));
    }
    if (own != null &&
        !sharing &&
        !busy &&
        !stopPending &&
        _foreground &&
        _ignoredSosId != own.id &&
        _autoSosId != own.id) {
      _autoSosId = own.id;
      // User initiated their own SOS. Only auto-start while foreground and
      // permission is already granted; never surprise-prompt in background.
      unawaited(
        start(minutes: 4320, dariSos: true).catchError((Object e) {
          if (_valid) {
            error = '$e';
            notifyListeners();
          }
        }),
      );
    }
  }

  Future<void> setBattery(PengaturanBateraiSharelock value) async {
    battery = value;
    mode = ModeKirimSharelock.live;
    _lastMotion = DateTime.now();
    notifyListeners();
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(
        'sharelock_mode_baterai',
        teksPengaturanBaterai(value),
      );
    } catch (_) {}
    final p = position;
    if (sharing && p != null) unawaited(_send(p, force: true));
  }

  Future<void> start({
    required int minutes,
    int? report,
    bool dariSos = false,
  }) async {
    await _restoreFuture;
    if (!_valid || sharing || busy || _stopping || stopPending || !_foreground)
      return;
    final gen = ++_generation;
    _sessionId = _newSessionId();
    busy = true;
    error = null;
    notifyListeners();
    try {
      if (!await _locationEnabled())
        throw StateError('GPS HP mati. Nyalakan lokasi dahulu.');
      var permission = await _permission();
      if (permission == LocationPermission.denied && !dariSos)
        permission = await _requestPermission();
      if (permission != LocationPermission.whileInUse &&
          permission != LocationPermission.always)
        throw StateError('Izinkan akses lokasi untuk menyalakan Sharelock.');
      if (gen != _generation || !_valid) return;
      if (!_foreground)
        throw StateError('Buka aplikasi lagi untuk memulai Sharelock.');
      reduced = false;
      try {
        reduced = await _accuracy() == LocationAccuracyStatus.reduced;
      } catch (_) {}
      if (gen != _generation || !_valid) return;
      if (!_foreground)
        throw StateError('Buka aplikasi lagi untuk memulai Sharelock.');
      duration = minutes;
      reportId = report;
      needsStart = true;
      lastSuccess = null;
      lastSentPosition = null;
      position = null;
      _lastAttempt = null;
      _lastFailed = false;
      _anchor = null;
      _lastMotion = DateTime.now();
      mode = ModeKirimSharelock.live;
      expiresAt = DateTime.now().add(Duration(minutes: minutes));
      sharing = true;
      // Keep one foreground service for the entire session. Adaptive mode
      // still limits network sends. Avoid restarting location FGS while the
      // app is locked or backgrounded (Android restrictions).
      final settings = defaultTargetPlatform == TargetPlatform.android
          ? AndroidSettings(
              accuracy: LocationAccuracy.bestForNavigation,
              distanceFilter: 5,
              forceLocationManager: true,
              intervalDuration: Duration(seconds: 8),
              foregroundNotificationConfig: const ForegroundNotificationConfig(
                notificationTitle: 'Sharelock Barokah nyala',
                notificationText:
                    'Lokasi dibagikan ke tim. Buka aplikasi untuk menghentikan.',
                notificationChannelName: 'Sharelock Lapangan',
                enableWakeLock: true,
              ),
            )
          : defaultTargetPlatform == TargetPlatform.iOS
          ? AppleSettings(
              accuracy: LocationAccuracy.high,
              distanceFilter: 5,
              pauseLocationUpdatesAutomatically: false,
            )
          : const LocationSettings(
              accuracy: LocationAccuracy.high,
              distanceFilter: 5,
            );
      _stream = _positions(settings).listen(
        (p) {
          if (gen == _generation && _valid && sharing) {
            position = p;
            unawaited(_tick());
          }
        },
        onError: (Object e) {
          if (gen == _generation && _valid) {
            error = 'GPS bermasalah: $e';
            notifyListeners();
          }
        },
      );
      _timer = Timer.periodic(
        const Duration(seconds: 5),
        (_) => unawaited(_tick()),
      );
    } catch (e) {
      if (gen == _generation) {
        sharing = false;
        error = '$e';
        _timer?.cancel();
        await _stream?.cancel();
        _stream = null;
      }
      rethrow;
    } finally {
      if (gen == _generation) {
        busy = false;
        notifyListeners();
      }
    }
  }

  void applySession(dynamic r) {
    if (r is! Map || r['ok'] == false || r['sharing'] == false) {
      throw StateError('Server belum mengonfirmasi sesi berbagi.');
    }
    final returnedId = r['session_id'];
    if (returnedId != null && returnedId != _sessionId) {
      throw StateError(
        'Sesi berubah; hentikan GPS lokal dan periksa status server.',
      );
    }
    final expiry = DateTime.tryParse(
      '${r['expires_at'] ?? r['sharing_until'] ?? ''}',
    );
    if (expiry != null) expiresAt = expiry;
    final d = r['duration_minutes'];
    if (d is num) duration = d.toInt();
    notifyListeners();
  }

  Future<void> extend(int minutes, String how) async {
    if (!_valid || !sharing || _sessionId == null) return;
    final gen = _generation;
    final r = await _post!('/api/sharelock/extend', {
      'session_id': _sessionId,
      'duration_minutes': minutes,
      'extend_mode': how,
    });
    if (_valid && gen == _generation) applySession(r);
  }

  double? _speed(Position p) =>
      p.speed.isFinite && p.speed >= 0 ? p.speed : null;
  Future<void> _tick() async {
    if (!sharing || !_valid) return;
    if (!sosOwn && expiresAt != null && !expiresAt!.isAfter(DateTime.now())) {
      await stop();
      return;
    }
    final now = DateTime.now();
    var p = position;
    // A cached fix is not a new live location. Ask the provider for a real
    // fix if the stream is quiet, but do not invent timestamps or status.
    if (p == null ||
        now.difference(p.timestamp) > const Duration(seconds: 30)) {
      if (_refreshing ||
          (_lastFixAttempt != null &&
              now.difference(_lastFixAttempt!) < const Duration(seconds: 30)))
        return;
      final gen = _generation;
      _refreshing = true;
      _lastFixAttempt = now;
      try {
        final fresh = await _freshPosition();
        if (gen != _generation || !_valid || !sharing) return;
        if (DateTime.now().difference(fresh.timestamp) >
            const Duration(seconds: 30))
          return;
        position = fresh;
        p = fresh;
      } catch (_) {
        if (gen == _generation) {
          error =
              'GPS belum memberi posisi terbaru; lokasi terakhir dapat menjadi basi.';
          notifyListeners();
        }
        return;
      } finally {
        if (gen == _generation) _refreshing = false;
      }
    }
    final current = position;
    if (current == null) return;
    p = current;
    final anchor = _anchor;
    final delta = anchor == null
        ? 0.0
        : Geolocator.distanceBetween(
            anchor.latitude,
            anchor.longitude,
            p.latitude,
            p.longitude,
          );
    final speed = now.difference(p.timestamp) > const Duration(seconds: 30)
        ? null
        : _speed(p);
    if (anchor == null || delta >= ambangPerpindahanDiamMeter) {
      _anchor = p;
      _lastMotion = now;
    } else if ((speed ?? 0) >= ambangKecepatanDiamMps) {
      _lastMotion = now;
    }
    final next = tentukanModeKirim(
      pengaturan: battery,
      sosAktifSendiri: sosOwn,
      kecepatanMps: speed,
      perpindahanDariJangkarMeter: delta,
      durasiDiam: _lastMotion == null
          ? Duration.zero
          : now.difference(_lastMotion!),
    );
    final changed = next != mode;
    mode = next;
    notifyListeners();
    await _send(p, force: changed);
  }

  Future<void> _send(Position p, {bool force = false}) async {
    if (!_valid ||
        !sharing ||
        _sending ||
        DateTime.now().difference(p.timestamp) > const Duration(seconds: 30))
      return;
    final now = DateTime.now(), sent = lastSentPosition, gen = _generation;
    final speed = now.difference(p.timestamp) > const Duration(seconds: 30)
        ? null
        : _speed(p);
    if (!bolehKirimPosisi(
      pengaturan: battery,
      sosAktifSendiri: sosOwn,
      mode: mode,
      jedaSejakPercobaanTerakhir: _lastAttempt == null
          ? null
          : now.difference(_lastAttempt!),
      jarakDariTerkirimMeter: sent == null
          ? null
          : Geolocator.distanceBetween(
              sent.latitude,
              sent.longitude,
              p.latitude,
              p.longitude,
            ),
      selisihAkurasiMeter: sent == null ? null : p.accuracy - sent.accuracy,
      kecepatanMps: speed,
      paksa: force || needsStart,
      percobaanTerakhirGagal: _lastFailed,
    ))
      return;
    _lastAttempt = now;
    _sending = true;
    final start = needsStart;
    final future = () async {
      try {
        if (start && _sessionId != null) {
          // Write before sending. If stop changed the generation while
          // persistence was in progress, skip the start entirely.
          await _rememberServerSession(_sessionId!, _bound);
          if (gen != _generation || !_valid || !sharing) return;
        }
        final r = await _post!('/api/sharelock/location', {
          'session_id': _sessionId,
          'latitude': bulatkanKoordinat(p.latitude),
          'longitude': bulatkanKoordinat(p.longitude),
          'accuracy': double.parse(p.accuracy.toStringAsFixed(1)),
          'heading': p.heading.isFinite && p.heading >= 0 ? p.heading : null,
          'speed': speed,
          'client_timestamp': sharelockClientTimestampMs(p.timestamp, now),
          'start': start,
          'client_mode': sosOwn ? 'live' : mode.clientMode,
          if (start) 'duration_minutes': duration,
          if (start && reportId != null) 'report_id': reportId,
        });
        if (gen != _generation || !_valid) return;
        applySession(r);
        needsStart = false;
        if (start && r is Map && r['session_id'] == null) {
          // An acknowledged legacy server ignored the client UUID. Keep
          // the running in-memory session compatible, but do not persist
          // a recovery ID that cannot scope a later stop.
          await _forgetServerSession(_sessionId, _bound);
          if (gen != _generation || !_valid) return;
        }
        if (r is Map && r['position_accepted'] == false) {
          // Receipt of a stale or out-of-order ping is not confirmation of GPS.
          _lastFailed = true;
          position = null;
          error = 'Posisi lama diabaikan server. Menunggu GPS terbaru.';
          return;
        }
        lastSentPosition = p;
        lastSuccess = DateTime.now();
        _lastFailed = false;
        error = null;
      } catch (e) {
        if (gen != _generation || !_valid) return;
        _lastFailed = true;
        error = 'Posisi belum terkirim. Mencoba lagi.';
        if ((_terminal?.call(e) ?? false) || (_conflict?.call(e) ?? false)) {
          final ended = _sessionId, account = _bound;
          await clear(keepBinding: true);
          await _forgetServerSession(ended, account);
          if (_bound == account && _valid) {
            error =
                'Sesi berbagi tidak aktif lagi di HP ini. Periksa status sebelum membagikan ulang.';
            notifyListeners();
          }
        }
      } finally {
        if (gen == _generation) {
          _sending = false;
          notifyListeners();
        }
      }
    }();
    _inflight = future;
    await future;
  }

  Future<void> stop() async {
    await _restoreFuture;
    if ((!sharing && !busy && !stopPending) || _stopping || !_valid) return;
    final target = _pendingStopId ?? _sessionId;
    if (target == null) return;
    _stopping = true;
    final bound = _bound, post = _post, inflight = _inflight;
    final own = SosDaruratManager.aktif.value
        .where((s) => s.milikSendiri(SosDaruratManager.usernameSaya))
        .firstOrNull;
    if (own != null) _ignoredSosId = own.id;
    try {
      // Stop local collection immediately, then wait for any in-flight
      // start/ping so a late start cannot resurrect the server session.
      _pendingStopId = target;
      await clear(keepBinding: true);
      final gen = _generation;
      busy = true;
      error = 'GPS HP berhenti; menunggu konfirmasi server.';
      notifyListeners();
      try {
        await inflight;
      } catch (_) {}
      if (_bound == bound && _valid && post != null && gen == _generation) {
        try {
          if (_restoredStop) {
            // Check the authenticated server's protocol before recovered
            // stop: older deployments ignore unknown UUIDs and would stop
            // every device. Never send that ambiguous stop after restart.
            final status = await _getStatus?.call();
            if (gen != _generation || !_valid || _bound != bound) return;
            final rows = status is Map ? status['statuses'] : null;
            final username = bound.split(':').last.trim().toLowerCase();
            final supportsScope =
                rows is List &&
                rows.any(
                  (r) =>
                      r is Map &&
                      '${r['username'] ?? ''}'.trim().toLowerCase() ==
                          username &&
                      r.containsKey('session_id'),
                );
            if (!supportsScope) {
              error =
                  'Server belum dapat memastikan identitas sesi lama. Hentikan lewat perangkat yang berbagi atau coba lagi setelah server diperbarui.';
              return;
            }
          }
          final r = await post('/api/sharelock/stop', {'session_id': target});
          if (gen != _generation || !_valid || _bound != bound) return;
          if (r is! Map || r['ok'] != true || r['sharing'] == true) {
            throw StateError('Server belum mengonfirmasi berhenti.');
          }
          await _forgetServerSession(target, bound);
          if (gen != _generation || !_valid || _bound != bound) return;
          _pendingStopId = null;
          _restoredStop = false;
          error = null;
        } catch (e) {
          if (gen != _generation || !_valid || _bound != bound) return;
          if (_conflict?.call(e) ?? false) {
            // Server says another UUID now owns the active session. Never
            // send an unscoped stop that would end the newer device's sharing.
            await _forgetServerSession(target, bound);
            if (gen != _generation || !_valid || _bound != bound) return;
            _pendingStopId = null;
            _restoredStop = false;
            error =
                'Sesi HP ini berakhir; perangkat lain mungkin masih berbagi. Periksa status.';
          } else {
            error =
                'GPS HP berhenti; server belum mengonfirmasi. Coba hentikan lagi.';
          }
        }
      }
    } finally {
      _stopping = false;
      if (_bound == bound) {
        busy = false;
        notifyListeners();
      }
    }
  }

  Future<void> clear({bool keepBinding = false}) async {
    ++_generation;
    sharing = false;
    busy = false;
    needsStart = true;
    position = null;
    lastSuccess = null;
    lastSentPosition = null;
    expiresAt = null;
    _sessionId = null;
    error = null;
    _timer?.cancel();
    _timer = null;
    final stream = _stream;
    _stream = null;
    _sending = false;
    _refreshing = false;
    _lastFixAttempt = null;
    _lastAttempt = null;
    _lastFailed = false;
    if (!keepBinding) {
      _pendingStopId = null;
      _restoredStop = false;
      _restoreFuture = null;
      _bound = '';
      _account = null;
      _post = null;
      _getStatus = null;
      _autoSosId = null;
      _ignoredSosId = null;
      sosOwn = false;
      if (_listening) {
        _listening = false;
        SosDaruratManager.aktif.removeListener(_sosChanged);
        WidgetsBinding.instance.removeObserver(this);
      }
    }
    notifyListeners();
    try {
      await stream?.cancel();
    } catch (_) {}
  }
}
