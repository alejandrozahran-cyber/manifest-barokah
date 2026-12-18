package id.barokahtour.barokah_manifest

import android.Manifest
import android.content.pm.PackageManager
import android.os.Build
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        // Flutter meminta widget layar utama menggambar ulang sesudah
        // ringkasan baru ditulis ke SharedPreferences.
        MethodChannel(
            flutterEngine.dartExecutor.binaryMessenger,
            "id.barokahtour.barokah_manifest/widget"
        ).setMethodCallHandler { call, result ->
            if (call.method == "refresh") {
                ManifestWidgetProvider.refresh(applicationContext)
                result.success(null)
            } else {
                result.notImplemented()
            }
        }
        // Notifikasi lokal terjadwal (tanpa Firebase): Flutter
        // mengirim jadwal dari data yang dimuat, native memasang
        // alarm + menampilkan dengan bunyi chime imut.
        MethodChannel(
            flutterEngine.dartExecutor.binaryMessenger,
            "id.barokahtour.barokah_manifest/notif"
        ).setMethodCallHandler { call, result ->
            when (call.method) {
                "mintaIzin" -> {
                    if (Build.VERSION.SDK_INT >= 33 &&
                        checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) !=
                        PackageManager.PERMISSION_GRANTED
                    ) {
                        requestPermissions(
                            arrayOf(Manifest.permission.POST_NOTIFICATIONS), 7001
                        )
                    }
                    result.success(null)
                }
                "jadwalkan" -> {
                    val daftar = call.arguments as? List<*> ?: emptyList<Any>()
                    val jadwal = daftar.mapNotNull { item ->
                        val m = item as? Map<*, *> ?: return@mapNotNull null
                        ManifestNotif.Jadwal(
                            (m["id"] as? Number)?.toInt() ?: 0,
                            m["judul"] as? String ?: "Barokah Manifest",
                            m["isi"] as? String ?: "",
                            (m["epochMillis"] as? Number)?.toLong() ?: 0L
                        )
                    }
                    // Jadwal lama akun/role sebelumnya selalu diganti
                    // total, bukan ditumpuk.
                    ManifestNotif.batalkanSemua(applicationContext)
                    ManifestNotif.jadwalkan(applicationContext, jadwal)
                    result.success(null)
                }
                "batalkanSemua" -> {
                    ManifestNotif.batalkanSemua(applicationContext)
                    result.success(null)
                }
                "sekarang" -> {
                    val m = call.arguments as? Map<*, *> ?: emptyMap<Any, Any>()
                    ManifestNotif.tampilkan(
                        applicationContext,
                        (m["id"] as? Number)?.toInt() ?: 3000,
                        m["judul"] as? String ?: "Barokah Manifest",
                        m["isi"] as? String ?: ""
                    )
                    result.success(null)
                }
                else -> result.notImplemented()
            }
        }
    }
}
