// Parsing payload FCM SOS — logika MURNI tanpa Firebase/Flutter
// agar bisa dites unit tanpa plugin (test/fcm_sos_payload_test.dart).
//
// Kontrak data message dari server (semua nilai FCM data adalah
// string di Android):
//   type        : 'sos' | 'sos_resolved' | 'sharelock_started'
// sharelock_started: notifikasi biasa (bukan alarm) saat
// seseorang mulai berbagi lokasi langsung, sekali per sesi.
//   sos_id      : id SOS di server (angka sebagai string)
//   sender_name : nama pengirim SOS
//   lat / lng   : koordinat pengirim (string desimal, boleh kosong)
//   accuracy    : akurasi GPS meter (boleh kosong)
//   created_at  : waktu SOS dibuat (ISO, boleh kosong)
// Field opsional yang ditoleransi bila server mengirimnya:
//   sender_username / username, message, trip.
// Server mengirim data-only message (tanpa notification payload)
// agar aplikasi yang menampilkan notifikasi alarm ongoing sendiri
// lewat ManifestNotif.kt; payload tak dikenal diabaikan diam-diam.

/// Jenis payload FCM yang dikenal aplikasi.
enum JenisFcmSos { sos, sosResolved, sharelockStarted }

class FcmSosPayload {
  final JenisFcmSos jenis;
  final int sosId;
  final int? eventVersion;
  final String senderName;
  final String senderUsername;
  final double? lat;
  final double? lng;
  final double? accuracy;
  final String createdAt;
  final String message;
  final String trip;

  const FcmSosPayload({
    required this.jenis,
    required this.sosId,
    this.eventVersion,
    required this.senderName,
    this.senderUsername = '',
    this.lat,
    this.lng,
    this.accuracy,
    this.createdAt = '',
    this.message = '',
    this.trip = '',
  });

  bool get isSos => jenis == JenisFcmSos.sos;
  bool get isResolved => jenis == JenisFcmSos.sosResolved;
  bool get isSharelockStarted => jenis == JenisFcmSos.sharelockStarted;

  /// SOS ini milik akun yang sedang login? Hanya bisa dipastikan
  /// bila server mengirim username pengirim; tanpa itu dianggap
  /// bukan milik sendiri (alarm tetap menyala — lebih aman untuk
  /// darurat; server seharusnya tidak mengirim SOS ke pengirimnya).
  bool milikSendiri(String? usernameSaya) {
    final saya = (usernameSaya ?? '').trim().toLowerCase();
    return saya.isNotEmpty && senderUsername.trim().toLowerCase() == saya;
  }

  String get judulNotif => isSharelockStarted
      ? '📍 $senderName berbagi lokasi langsung'
      : '🚨 SOS DARURAT — $senderName';

  String get isiNotif => isSharelockStarted
      ? [
          if (trip.isNotEmpty) trip,
          if (message.isNotEmpty) message,
          'Buka Sharelock untuk melihat posisinya di peta.',
        ].join(' • ')
      : [
          if (trip.isNotEmpty) trip,
          if (message.isNotEmpty) message,
          if (accuracy != null) 'akurasi ±${accuracy!.round()} m',
          'Alarm ini tidak bisa dimatikan/digeser. Berhenti hanya '
              'setelah ditangani Owner/Admin atau dibatalkan pengirim.',
        ].join(' • ');
}

double? _angkaFcm(dynamic v) {
  if (v is num) return v.toDouble();
  final teks = '${v ?? ''}'.trim().replaceAll(',', '.');
  if (teks.isEmpty) return null;
  return double.tryParse(teks);
}

int _intFcm(dynamic v) {
  if (v is int) return v;
  if (v is num) return 0;
  return int.tryParse('${v ?? ''}'.trim()) ?? 0;
}

String _teksFcm(dynamic v) => '${v ?? ''}'.trim();

/// Parse data message FCM. Mengembalikan null untuk payload yang
/// bukan SOS (type lain/kosong) atau sos_id tidak valid, agar
/// pemanggil cukup mengabaikannya.
FcmSosPayload? parseFcmSosPayload(Map<String, dynamic> data) {
  final jenis = switch (_teksFcm(data['type']).toLowerCase()) {
    'sos' => JenisFcmSos.sos,
    'sos_resolved' => JenisFcmSos.sosResolved,
    'sharelock_started' => JenisFcmSos.sharelockStarted,
    _ => null,
  };
  if (jenis == null) return null;
  var sosId = _intFcm(data['sos_id'] ?? data['id']);
  if (jenis == JenisFcmSos.sharelockStarted) {
    // Id notifikasi biasa dari user_id pengirim.
    sosId = _intFcm(data['user_id'] ?? data['sender_id']);
    if (sosId <= 0) sosId = 7000;
  }
  if (sosId <= 0 || sosId > 2147483647) return null;
  final version = data['event_version'] == null
      ? null
      : _intFcm(data['event_version']);
  if (version != null && version <= 0) return null;
  final nama = _teksFcm(data['sender_name'] ?? data['name']);
  return FcmSosPayload(
    jenis: jenis,
    sosId: sosId,
    eventVersion: version,
    senderName: nama.isEmpty ? 'Tanpa nama' : nama,
    senderUsername: _teksFcm(data['sender_username'] ?? data['username']),
    lat: _angkaFcm(data['lat'] ?? data['latitude']),
    lng: _angkaFcm(data['lng'] ?? data['longitude']),
    accuracy: _angkaFcm(data['accuracy']),
    createdAt: _teksFcm(data['created_at']),
    message: _teksFcm(data['message'] ?? data['remaining_label']),
    trip: _teksFcm(data['trip']),
  );
}
