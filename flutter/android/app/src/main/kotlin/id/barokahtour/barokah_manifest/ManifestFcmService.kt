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
 * mencegah bunyi dobel bila Dart juga memicu sosMulai.
 *
 * Di AndroidManifest.xml service bawaan plugin
 * (FlutterFirebaseMessagingService) di-remove dan diganti service
 * ini, karena FCM hanya mengantar ke satu service
 * MESSAGING_EVENT. Tanpa google-services.json tidak ada pesan
 * yang datang dan service ini tidak pernah dipanggil; aplikasi
 * berjalan normal dengan polling.
 *
 * Kontrak data message server: type=sos|sos_resolved, sos_id,
 * sender_name, lat, lng, accuracy, created_at (+ opsional
 * message/trip). Payload lain diteruskan apa adanya ke Dart.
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
            "sos" -> {
                val id = data["sos_id"]?.trim()?.toIntOrNull()
                    ?: data["id"]?.trim()?.toIntOrNull() ?: return
                if (id <= 0) return
                val nama = data["sender_name"]?.trim()
                    ?.takeIf { it.isNotEmpty() }
                    ?: data["name"]?.trim()?.takeIf { it.isNotEmpty() }
                    ?: "Tanpa nama"
                val akurasi = data["accuracy"]?.trim()
                    ?.replace(',', '.')?.toDoubleOrNull()
                val isi = listOfNotNull(
                    data["trip"]?.trim()?.takeIf { it.isNotEmpty() },
                    data["message"]?.trim()?.takeIf { it.isNotEmpty() },
                    akurasi?.let { "akurasi ±${it.toInt()} m" },
                    "Alarm ini tidak bisa dimatikan/digeser. " +
                        "Berhenti hanya setelah ditangani " +
                        "Owner/Admin atau dibatalkan pengirim."
                ).joinToString(" • ")
                ManifestNotif.sosMulai(
                    this, listOf(id), "🚨 SOS DARURAT — $nama", isi
                )
            }
            "sos_resolved" -> ManifestNotif.sosBerhenti(this)
            "team_chat" -> {
                // Generic lock-screen notice; no sender, group or Snap detail.
                ManifestNotif.tampilkan(this, 9802, "Pesan baru My Team Barokah", "Buka Obrolan Tim untuk melihat pesan.")
            }
            "sharelock_started" -> {
                // Notifikasi biasa saat seseorang mulai berbagi
                // lokasi langsung — BUKAN alarm SOS.
                val nama = data["sender_name"]?.trim()
                    ?.takeIf { it.isNotEmpty() }
                    ?: data["name"]?.trim()?.takeIf { it.isNotEmpty() }
                    ?: "Tim lapangan"
                val userId = data["user_id"]?.trim()?.toIntOrNull() ?: 0
                val isi = listOfNotNull(
                    data["trip"]?.trim()?.takeIf { it.isNotEmpty() },
                    data["remaining_label"]?.trim()
                        ?.takeIf { it.isNotEmpty() },
                    "Buka Sharelock untuk melihat posisinya di peta."
                ).joinToString(" • ")
                ManifestNotif.tampilkan(
                    this, 7000 + userId,
                    "📍 $nama berbagi lokasi langsung", isi
                )
            }
        }
    }
}
