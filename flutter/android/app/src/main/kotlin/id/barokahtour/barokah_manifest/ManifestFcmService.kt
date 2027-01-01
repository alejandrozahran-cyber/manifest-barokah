package id.barokahtour.barokah_manifest

import com.google.firebase.messaging.RemoteMessage
import io.flutter.plugins.firebase.messaging.FlutterFirebaseMessagingService

/**
 * Service FCM Manifest: subclass service firebase_messaging agar
 * alarm SOS tetap menyala saat aplikasi ditutup total/dibunuh
 * Android. Isolate background Dart tidak punya MethodChannel
 * MainActivity, jadi notifikasi ongoing/insistent/fullScreenIntent
 * dinyalakan langsung di sini lewat ManifestNotif yang sama
 * dengan jalur polling; sesudah itu super.onMessageReceived tetap
 * dipanggil agar handler Dart (foreground/background/ketuk)
 * menerima pesan seperti biasa. Dedupe 60 detik di ManifestNotif
 * mencegah bunyi dobel; ledger per-ID menyaring push ulang.
 *
 * Di AndroidManifest.xml service bawaan plugin
 * (FlutterFirebaseMessagingService) di-remove dan diganti service
 * ini, karena FCM hanya mengantar ke satu service
 * MESSAGING_EVENT. Tanpa google-services.json tidak ada pesan
 * yang datang dan service ini tidak pernah dipanggil; aplikasi
 * berjalan normal dengan polling.
 *
 * Kontrak data message server: type=sos|sos_resolved, sos_id,
 * event_version. Rincian diambil dari API setelah login, bukan push.
 * Payload lain diteruskan apa adanya ke Dart.
 */
class ManifestFcmService : FlutterFirebaseMessagingService() {

    override fun onMessageReceived(message: RemoteMessage) {
        try {
            tanganiSos(message.data)
        } catch (_: Exception) {
            // Alarm gagal dinyalakan native tidak boleh menghalangi
            // pengantaran pesan ke Dart di bawah.
        }
        super.onMessageReceived(message)
    }

    private fun tanganiSos(data: Map<String, String>) {
        when (data["type"]?.trim()?.lowercase()) {
            "sos", "sos_resolved" -> {
                val id = (data["sos_id"] ?: data["id"])?.trim()?.toIntOrNull() ?: return
                if (id <= 0) return
                val rawVersion = data["event_version"]
                val version = rawVersion?.trim()?.toLongOrNull()
                if (rawVersion != null && (version == null || version <= 0)) return
                ManifestNotif.sosPush(this, id, version, data["type"]?.trim()?.lowercase() == "sos")
            }
            "team_chat" -> {
                // Generic lock-screen notice; no sender, group or Snap detail.
                ManifestNotif.tampilkanPushTim(this, 9802, "Pesan baru My Team Barokah", "Buka Obrolan Tim untuk melihat pesan.")
            }
            "sharelock_started" -> {
                // Notifikasi biasa saat seseorang mulai berbagi
                // lokasi langsung — BUKAN alarm SOS.
                ManifestNotif.tampilkanPushTim(this, 7000, "Tim berbagi lokasi", "Buka aplikasi untuk melihat status lokasi.")
            }
        }
    }
}
