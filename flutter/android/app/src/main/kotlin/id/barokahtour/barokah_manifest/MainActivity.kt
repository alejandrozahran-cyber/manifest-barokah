package id.barokahtour.barokah_manifest

import android.Manifest
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.provider.Settings
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    private var htmlPrinter: ManifestHtmlPrint? = null

    // Layar SOS boleh tampil di atas kunci layar HANYA saat
    // dibuka dari notifikasi/fullScreenIntent SOS (extra
    // sos_darurat). Peluncuran biasa tetap di belakang kunci
    // layar seperti aplikasi normal, agar data peserta tidak
    // terbuka tanpa membuka kunci HP.
    override fun onCreate(savedInstanceState: android.os.Bundle?) {
        super.onCreate(savedInstanceState)
        terapkanModeSos(intent)
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        terapkanModeSos(intent)
    }

    override fun onDestroy() {
        htmlPrinter?.cancelPending()
        htmlPrinter = null
        super.onDestroy()
    }

    private fun terapkanModeSos(intent: Intent?) {
        if (Build.VERSION.SDK_INT < 27) return
        val sos = intent?.getBooleanExtra("sos_darurat", false) == true
        setShowWhenLocked(sos)
        setTurnScreenOn(sos)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        val printer = htmlPrinter ?: ManifestHtmlPrint(this).also { htmlPrinter = it }
        MethodChannel(
            flutterEngine.dartExecutor.binaryMessenger,
            "id.barokahtour.barokah_manifest/print"
        ).setMethodCallHandler { call, result ->
            if (call.method == "html") {
                val html = call.argument<String>("html")
                val name = call.argument<String>("name")
                if (html == null || name == null) {
                    result.error("PRINT_INVALID", "Dokumen cetak tidak valid.", null)
                } else {
                    printer.start(html, name, result)
                }
            } else {
                result.notImplemented()
            }
        }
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
                "sosMulai" -> {
                    // Alarm SOS darurat ongoing/insistent/full
                    // screen; lihat ManifestNotif.sosMulai.
                    val m = call.arguments as? Map<*, *> ?: emptyMap<Any, Any>()
                    val ids = (m["ids"] as? List<*>)?.mapNotNull {
                        (it as? Number)?.toInt()
                    } ?: emptyList()
                    result.success(
                        ManifestNotif.sosMulai(
                            applicationContext,
                            ids,
                            m["judul"] as? String ?: "🚨 SOS DARURAT",
                            m["isi"] as? String ?: ""
                        )
                    )
                }
                "buatChannelSos" -> {
                    // Channel SOS dibuat sebelum token FCM
                    // didaftarkan ke server (lihat fcm_sos.dart).
                    ManifestNotif.buatChannelSos(applicationContext)
                    result.success(null)
                }
                "sosBerhenti" -> {
                    ManifestNotif.sosBerhenti(applicationContext)
                    // Selesai SOS: aplikasi kembali normal di
                    // belakang kunci layar.
                    if (Build.VERSION.SDK_INT >= 27) {
                        setShowWhenLocked(false)
                        setTurnScreenOn(false)
                    }
                    result.success(null)
                }
                "bukaPengaturanFullScreen" -> {
                    // Android 14+: izin notifikasi layar penuh
                    // diatur pengguna per aplikasi.
                    try {
                        if (Build.VERSION.SDK_INT >= 34) {
                            startActivity(
                                Intent(
                                    Settings.ACTION_MANAGE_APP_USE_FULL_SCREEN_INTENT,
                                    Uri.parse("package:$packageName")
                                )
                            )
                        } else {
                            startActivity(
                                Intent(Settings.ACTION_APP_NOTIFICATION_SETTINGS)
                                    .putExtra(
                                        Settings.EXTRA_APP_PACKAGE, packageName
                                    )
                            )
                        }
                    } catch (_: Exception) {
                        // Pengaturan tidak tersedia di HP ini: diam,
                        // layar SOS tetap menjelaskan batasnya.
                    }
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
