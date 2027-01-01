package id.barokahtour.barokah_manifest

import android.app.AlarmManager
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.media.AudioAttributes
import android.net.Uri
import android.os.Build
import android.app.Notification
import org.json.JSONArray
import org.json.JSONObject

/**
 * Notifikasi lokal Manifest tanpa Firebase/layanan berbayar:
 * jadwal dibuat aplikasi Flutter dari data yang dimuat (reminder
 * H-5, pengingat posting), disimpan di SharedPreferences, dan
 * dipasang sebagai alarm. Sesudah HP restart, jadwal yang belum
 * lewat dipasang ulang oleh ManifestBootReceiver.
 * Bunyi: chime imut pendek (res/raw/notif_imut), bukan default kaku.
 */
object ManifestNotif {
    private const val CHANNEL_ID = "manifest_imut_v1"
    // Channel khusus SOS darurat: kepentingan tertinggi, bunyi
    // Morse SOS internasional, getar berpola. Terpisah dari pengingat biasa
    // agar pengguna tidak mematikan SOS saat mematikan reminder
    // (dan sebaliknya). Channel yang sudah dibuat tidak bisa
    // dinaikkan kepentingannya dari aplikasi bila pengguna
    // menurunkannya di pengaturan HP — batas Android.
    private const val CHANNEL_SOS_LEGACY_ID = "manifest_sos_darurat_v1"
    private const val CHANNEL_SOS_ID = "manifest_sos_darurat_v2"
    private val SOS_VIBRATION = longArrayOf(
        0, 120, 120, 120, 120, 120, 120, 360, 120, 360,
        120, 360, 120, 120, 120, 120, 120, 120
    )
    private fun bunyiSos(context: Context): Uri =
        Uri.parse("android.resource://${context.packageName}/raw/" +
            context.resources.getResourceEntryName(R.raw.sos_morse))
    private fun atributSos(): AudioAttributes = AudioAttributes.Builder()
        .setUsage(AudioAttributes.USAGE_ALARM)
        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
        .build()
    private const val ID_SOS = 9901
    // Re-bunyi SOS yang sama paling cepat tiap 60 detik: bunyi
    // insistent berulang sendiri, polling Dart 12 detik tidak
    // boleh me-restart notifikasi (dan fullScreenIntent) terus
    // menerus saat penerima sedang menelepon/membuka WA. SOS
    // BARU (daftar id berubah) selalu langsung berbunyi.
    private const val JARAK_REBUNYI_SOS_MS = 60_000L
    private var sosIdsAktif: Set<Int> = emptySet()
    private var sosTerakhirBunyiMs = 0L
    private const val PREFS = "manifest_notif"
    private const val KEY_JADWAL = "jadwal_json"
    private const val KEY_DIBUAT_PADA = "jadwal_dibuat_pada"
    private const val KEY_SOS_LEDGER = "sos_ledger_v1"
    private var ledgerCache: SosIncidentLedger? = null

    private fun ledger(context: Context): SosIncidentLedger {
        ledgerCache?.let { return it }
        val raw = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getString(KEY_SOS_LEDGER, null)
        val state = try {
            val obj = if (raw != null) JSONObject(raw) else JSONObject()
            val events = mutableMapOf<Int, SosIncidentLedger.Event>()
            val rows = obj.optJSONArray("states") ?: JSONArray()
            for (i in 0 until rows.length()) {
                val row = rows.getJSONObject(i)
                val id = row.getInt("id")
                val version = row.optLong("version", 0L).takeIf { it > 0 }
                if (id > 0) events[id] = SosIncidentLedger.Event(version, row.getBoolean("active"))
            }
            SosIncidentLedger(obj.optBoolean("enabled", false), obj.optLong("revision", 0L), events)
        } catch (_: Exception) { SosIncidentLedger() }
        ledgerCache = state
        return state
    }

    private fun persistLedger(context: Context, state: SosIncidentLedger) {
        val rows = JSONArray()
        for ((id, event) in state.states) rows.put(JSONObject().apply {
            put("id", id); put("version", event.version ?: 0L); put("active", event.active)
        })
        val value = JSONObject().apply {
            put("enabled", state.enabled); put("revision", state.revision); put("states", rows)
        }
        // Save before notification changes; service process may be killed immediately.
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit()
            .putString(KEY_SOS_LEDGER, value.toString()).commit()
    }

    @Synchronized fun sosEnable(context: Context) {
        val state = ledger(context)
        if (state.enable()) persistLedger(context, state)
    }

    @Synchronized fun sosRevision(context: Context): Long = ledger(context).revision

    /** Only authenticated device sessions may show queued generic FCM notices.
     * Same lock as sosDisable: logout cannot race past the check and post. */
    @Synchronized fun tampilkanPushTim(context: Context, id: Int, judul: String, isi: String) {
        if (!ledger(context).enabled || id !in setOf(7000, 9802)) return
        tampilkan(context, id, judul, isi)
    }

    @Synchronized fun sosPush(context: Context, id: Int, version: Long?, active: Boolean): Map<String, Boolean> {
        val state = ledger(context)
        val changed = state.push(id, version, active)
        if (changed) persistLedger(context, state)
        return renderSos(context, state.activeIds, changed)
    }

    @Synchronized fun sosSnapshot(context: Context, token: Long, active: Map<Int, Long?>): Map<String, Boolean> {
        val state = ledger(context)
        val previousRevision = state.revision
        val applied = state.snapshot(token, active)
        if (applied && previousRevision != state.revision) persistLedger(context, state)
        return renderSos(context, state.activeIds, applied)
    }

    /** Explicit session logout/revocation only. Never an FCM resolve. */
    @Synchronized fun sosDisable(context: Context) {
        val state = ledger(context)
        state.disable(); persistLedger(context, state)
        stopSosNotification(context)
        // These IDs belong only to generic Sharelock/team-chat pushes,
        // not to scheduled reminders (1000/2000/3000 series).
        val manager = context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.cancel(7000); manager.cancel(9802)
    }

    // Anti-basi per item, BUKAN batch >24 jam dibatalkan semua:
    // jadwal memang sengaja dibuat untuk beberapa hari ke depan
    // (reminder 3 pagi, pengingat posting s.d. 7 hari). Batch
    // kedaluwarsa hanya bila dibuat >7 hari lalu (Dart tidak
    // menjadwalkan posting lebih jauh dari itu) atau item
    // terakhirnya sudah lewat >1 jam. Item yang epoch-nya sudah
    // lewat >1 jam tidak bunyi (alarm sangat telat / data basi),
    // tapi item lain yang belum waktunya tetap jalan.
    private const val MAKS_UMUR_BATCH_MS = 7L * 24L * 60L * 60L * 1000L
    private const val TOLERANSI_LEWAT_MS = 60L * 60L * 1000L

    data class Jadwal(val id: Int, val judul: String, val isi: String, val epochMillis: Long)

    fun jadwalkan(context: Context, jadwal: List<Jadwal>) {
        simpan(context, jadwal)
        pasangSemua(context, jadwal)
    }

    fun batalkanSemua(context: Context) {
        val lama = baca(context)
        val alarm = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        for (j in lama) {
            alarm.cancel(pendingIntent(context, j))
        }
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit().remove(KEY_JADWAL).remove(KEY_DIBUAT_PADA).apply()
    }

    /** Batch kedaluwarsa: tanpa timestamp pembuatan, dibuat
     *  >7 hari lalu, kosong, atau item terakhirnya sudah lewat
     *  >1 jam. Batch berumur 1-7 hari TIDAK basi selama itemnya
     *  memang dijadwalkan sejauh itu. */
    fun jadwalBasi(context: Context): Boolean {
        val dibuat = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getLong(KEY_DIBUAT_PADA, 0L)
        if (dibuat <= 0L) return true
        val sekarang = System.currentTimeMillis()
        if (sekarang - dibuat > MAKS_UMUR_BATCH_MS) return true
        val terakhir = baca(context).maxOfOrNull { it.epochMillis }
            ?: return true
        return sekarang > terakhir + TOLERANSI_LEWAT_MS
    }

    /** Satu item basi bila epoch-nya sudah lewat >1 jam. */
    fun itemBasi(epochMillis: Long): Boolean =
        epochMillis <= 0L ||
            System.currentTimeMillis() > epochMillis + TOLERANSI_LEWAT_MS

    /** Buang item yang sudah lewat >1 jam dari simpanan (alarmnya
     *  dibatalkan), item lain dibiarkan. Timestamp batch asli
     *  dipertahankan agar umur batch tidak diperpanjang. */
    fun bersihkanItemBasi(context: Context) {
        val sekarang = System.currentTimeMillis()
        val semua = baca(context)
        val sisa = semua.filter { it.epochMillis + TOLERANSI_LEWAT_MS >= sekarang }
        if (sisa.size == semua.size) return
        val alarm = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        for (j in semua) {
            if (j !in sisa) alarm.cancel(pendingIntent(context, j))
        }
        val dibuat = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getLong(KEY_DIBUAT_PADA, 0L)
        simpan(context, sisa, dibuat)
    }

    /** Pasang ulang jadwal tersimpan yang belum basi (sesudah boot). */
    fun pasangUlangDariSimpanan(context: Context) {
        // Sesudah boot, batch kedaluwarsa dibatalkan total; batch
        // yang masih berlaku dipasang ulang TANPA memperbarui
        // timestamp pembuatannya. Item yang terlewat saat HP mati
        // tapi belum >1 jam tetap dipasang (bunyi sesaat lagi),
        // yang lewat >1 jam dibuang per item.
        if (jadwalBasi(context)) {
            batalkanSemua(context)
            return
        }
        val dibuat = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getLong(KEY_DIBUAT_PADA, 0L)
        val sekarang = System.currentTimeMillis()
        val sisa = baca(context)
            .filter { it.epochMillis + TOLERANSI_LEWAT_MS >= sekarang }
        simpan(context, sisa, dibuat)
        pasangSemua(context, sisa)
    }

    fun tampilkan(context: Context, id: Int, judul: String, isi: String) {
        buatChannel(context)
        val bukaApp = PendingIntent.getActivity(
            context, id,
            Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            },
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        val bunyi = Uri.parse(
            "android.resource://${context.packageName}/${R.raw.notif_imut}"
        )
        val builder = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Notification.Builder(context, CHANNEL_ID)
        } else {
            @Suppress("DEPRECATION")
            Notification.Builder(context).setSound(bunyi)
        }
        val notif = builder
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle(judul)
            .setContentText(isi)
            .setStyle(Notification.BigTextStyle().bigText(isi))
            .setContentIntent(bukaApp)
            .setAutoCancel(true)
            .build()
        val manager =
            context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        try {
            manager.notify(id, notif)
        } catch (_: SecurityException) {
            // Izin notifikasi belum diberikan user: diam saja.
        }
    }

    /**
     * Nyalakan alarm SOS: notifikasi ongoing + no-clear (tidak
     * bisa digeser/dismiss penerima), autoCancel false, kategori
     * alarm, fullScreenIntent, bunyi Morse SOS dengan
     * FLAG_INSISTENT (berulang sampai notifikasi dibatalkan
     * aplikasi sesudah server menyatakan SOS selesai), getar
     * pola panjang dari channel. Mengembalikan status izin agar
     * layar SOS bisa menampilkan peringatan jujur + tombol
     * pengaturan bila izin notifikasi/layar penuh belum ada.
     */
    private fun renderSos(
        context: Context, idSet: Set<Int>, applied: Boolean
    ): Map<String, Boolean> {
        buatChannelSos(context)
        val manager =
            context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        val izinNotif = Build.VERSION.SDK_INT < 33 ||
            context.checkSelfPermission(
                android.Manifest.permission.POST_NOTIFICATIONS
            ) == android.content.pm.PackageManager.PERMISSION_GRANTED
        // Android 14+: fullScreenIntent hanya otomatis untuk
        // aplikasi telepon/alarm; aplikasi lain butuh izin
        // pengguna di pengaturan. Tanpa izin, notifikasi tetap
        // ongoing + heads-up + bunyi, hanya tidak membuka layar
        // penuh saat HP terkunci.
        val fullScreen = if (Build.VERSION.SDK_INT >= 34) {
            manager.canUseFullScreenIntent()
        } else {
            true
        }
        val hasil = mapOf("izinNotif" to izinNotif, "fullScreen" to fullScreen,
            "active" to idSet.isNotEmpty(), "applied" to applied)
        // Reject invalid/stale events without changing Android notification state.
        if (!applied) return hasil
        if (idSet.isEmpty()) {
            stopSosNotification(context)
            return hasil
        }
        val sekarang = System.currentTimeMillis()
        // On removal of any but the final alarm, preserve existing ongoing audio.
        // Generic text means it never describes the now-resolved sender or count.
        val added = idSet.any { it !in sosIdsAktif }
        if (!added && sosIdsAktif.isNotEmpty() &&
            sekarang - sosTerakhirBunyiMs in 0L until JARAK_REBUNYI_SOS_MS) {
            sosIdsAktif = idSet
            return hasil
        }
        sosIdsAktif = idSet
        sosTerakhirBunyiMs = sekarang
        val judul = "🚨 SOS DARURAT"
        val isi = "Ada SOS darurat dari tim. Buka aplikasi untuk melihat status dan penanganan."
        val bukaApp = PendingIntent.getActivity(
            context, ID_SOS,
            Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or
                    Intent.FLAG_ACTIVITY_CLEAR_TOP
                putExtra("sos_darurat", true)
            },
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        val bunyiAlarm = bunyiSos(context)
        val builder = if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            Notification.Builder(context, CHANNEL_SOS_ID)
        } else {
            @Suppress("DEPRECATION")
            Notification.Builder(context)
                .setSound(bunyiAlarm, atributSos())
                .setVibrate(SOS_VIBRATION)
        }
        @Suppress("DEPRECATION")
        val notif = builder
            .setSmallIcon(R.mipmap.ic_launcher)
            .setContentTitle(judul)
            .setContentText(isi)
            .setStyle(Notification.BigTextStyle().bigText(isi))
            .setContentIntent(bukaApp)
            .setFullScreenIntent(bukaApp, true)
            .setCategory(Notification.CATEGORY_ALARM)
            .setVisibility(Notification.VISIBILITY_PRIVATE)
            .setPriority(Notification.PRIORITY_MAX)
            .setOngoing(true)
            .setAutoCancel(false)
            .setOnlyAlertOnce(false)
            .setColor(0xFFC62828.toInt())
            .setWhen(sekarang)
            .setShowWhen(true)
            .build()
        // INSISTENT: bunyi berulang terus. ONGOING + NO_CLEAR:
        // tidak bisa digeser/dihapus penerima, termasuk tombol
        // "hapus semua". Hanya stopSosNotification() yang membatalkan,
        // dipanggil Dart sesudah polling server menyatakan SOS
        // ditangani Owner/Admin atau dibatalkan pengirim.
        notif.flags = notif.flags or Notification.FLAG_INSISTENT or
            Notification.FLAG_ONGOING_EVENT or Notification.FLAG_NO_CLEAR
        try {
            manager.notify(ID_SOS, notif)
        } catch (_: SecurityException) {
            // Izin notifikasi belum diberikan: layar merah di
            // aplikasi tetap tampil; status izin dikembalikan
            // ke Dart untuk peringatan + tombol izinkan.
        }
        return hasil
    }

    /** Cancel only when the ledger has no active incidents or the session ended. */
    private fun stopSosNotification(context: Context) {
        sosIdsAktif = emptySet()
        sosTerakhirBunyiMs = 0L
        val manager =
            context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        manager.cancel(ID_SOS)
    }

    /** Buat channel SOS lebih awal (sesudah login, sebelum token
     *  FCM didaftarkan) agar notifikasi FCM pertama sudah masuk
     *  channel kepentingan tertinggi ini, bukan channel bawaan. */
    fun buatChannelSos(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val manager =
            context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (manager.getNotificationChannel(CHANNEL_SOS_ID) != null) return
        // Android tidak mengizinkan mengganti bunyi channel yang telah
        // dibuat. Migrasi sekali ke v2; jangan menyalakan ulang channel
        // yang dibisukan dan hormati pilihan bunyi/getar pengguna.
        val legacy = manager.getNotificationChannel(CHANNEL_SOS_LEGACY_ID)
        val pertahankanBunyi = legacy != null && (
            legacy.sound == null ||
                Build.VERSION.SDK_INT < 30 ||
                (Build.VERSION.SDK_INT >= 30 && legacy.hasUserSetSound())
        )
        val bunyiAlarm = if (pertahankanBunyi) legacy?.sound else bunyiSos(context)
        val atributAlarm = if (pertahankanBunyi) legacy?.audioAttributes else atributSos()
        val channel = NotificationChannel(
            CHANNEL_SOS_ID, "SOS Darurat Lapangan (Morse)",
            // IMPORTANCE_HIGH adalah kepentingan channel tertinggi
            // yang efektif di Android (heads-up + bunyi); builder
            // memakai PRIORITY_MAX untuk Android lama.
            legacy?.importance ?: NotificationManager.IMPORTANCE_HIGH
        ).apply {
            description = "Alarm SOS darurat tim lapangan. Menyala " +
                "terus sampai ditangani Owner/Admin atau " +
                "dibatalkan pengirim."
            setSound(
                bunyiAlarm,
                atributAlarm
            )
            val polaLama = legacy?.vibrationPattern
            val polaBawaanLama = longArrayOf(0, 700, 300, 700, 300, 1000)
            vibrationPattern = if (legacy == null || polaLama?.contentEquals(polaBawaanLama) == true) {
                SOS_VIBRATION
            } else {
                polaLama
            }
            enableVibration(legacy?.shouldVibrate() ?: true)
            enableLights(legacy?.shouldShowLights() ?: true)
            lightColor = legacy?.lightColor ?: 0xFFC62828.toInt()
            lockscreenVisibility = legacy?.lockscreenVisibility ?: Notification.VISIBILITY_PRIVATE
            setShowBadge(legacy?.canShowBadge() ?: true)
            // Tembus mode Jangan Ganggu hanya bila pengguna
            // memberi akses kebijakan DND ke aplikasi; tanpa itu
            // panggilan ini tidak berpengaruh (batas Android).
            try {
                setBypassDnd(legacy?.canBypassDnd() ?: true)
            } catch (_: Exception) {
            }
        }
        manager.createNotificationChannel(channel)
    }

    private fun buatChannel(context: Context) {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val manager =
            context.getSystemService(Context.NOTIFICATION_SERVICE) as NotificationManager
        if (manager.getNotificationChannel(CHANNEL_ID) != null) return
        val bunyi = Uri.parse(
            "android.resource://${context.packageName}/${R.raw.notif_imut}"
        )
        val channel = NotificationChannel(
            CHANNEL_ID, "Pengingat Manifest",
            NotificationManager.IMPORTANCE_DEFAULT
        ).apply {
            description = "Reminder H-5, pembayaran baru, dan pengingat posting konten"
            setSound(
                bunyi,
                AudioAttributes.Builder()
                    .setUsage(AudioAttributes.USAGE_NOTIFICATION)
                    .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION)
                    .build()
            )
            enableVibration(true)
            vibrationPattern = longArrayOf(0, 60, 80, 60)
        }
        manager.createNotificationChannel(channel)
    }

    private fun pasangSemua(context: Context, jadwal: List<Jadwal>) {
        val alarm = context.getSystemService(Context.ALARM_SERVICE) as AlarmManager
        val sekarang = System.currentTimeMillis()
        for (j in jadwal) {
            if (itemBasi(j.epochMillis)) continue
            // Item terlewat <1 jam (mis. HP baru nyala sesudah boot):
            // bunyikan sesaat lagi, bukan dibuang. Receiver tetap
            // memeriksa epoch aslinya.
            val waktu = if (j.epochMillis > sekarang) j.epochMillis
                else sekarang + 5_000L
            // Inexact: tanpa izin alarm persis, cukup untuk pengingat
            // pagi / 1 jam sebelum posting, dan hemat baterai.
            alarm.setAndAllowWhileIdle(
                AlarmManager.RTC_WAKEUP, waktu, pendingIntent(context, j)
            )
        }
    }

    private fun pendingIntent(context: Context, j: Jadwal): PendingIntent {
        val intent = Intent(context, ManifestNotifReceiver::class.java).apply {
            putExtra("id", j.id)
            putExtra("judul", j.judul)
            putExtra("isi", j.isi)
            putExtra("epochMillis", j.epochMillis)
        }
        return PendingIntent.getBroadcast(
            context, j.id, intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }

    private fun simpan(
        context: Context,
        jadwal: List<Jadwal>,
        dibuatPada: Long = System.currentTimeMillis()
    ) {
        val arr = JSONArray()
        for (j in jadwal) {
            arr.put(JSONObject().apply {
                put("id", j.id); put("judul", j.judul)
                put("isi", j.isi); put("epochMillis", j.epochMillis)
            })
        }
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit().putString(KEY_JADWAL, arr.toString())
            .putLong(KEY_DIBUAT_PADA, dibuatPada).apply()
    }

    private fun baca(context: Context): List<Jadwal> {
        val raw = context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .getString(KEY_JADWAL, null) ?: return emptyList()
        return try {
            val arr = JSONArray(raw)
            List(arr.length()) { i ->
                val o = arr.getJSONObject(i)
                Jadwal(
                    o.optInt("id"), o.optString("judul"),
                    o.optString("isi"), o.optLong("epochMillis")
                )
            }
        } catch (_: Exception) {
            emptyList()
        }
    }
}

class ManifestNotifReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        // Batch kedaluwarsa (>7 hari / item terakhir lewat >1 jam):
        // jangan bunyi, batalkan sisanya sekalian. Batch berumur
        // >24 jam tapi itemnya memang dijadwalkan hari ini tetap
        // bunyi — itu tujuan jadwal 3 pagi / posting 7 hari.
        if (ManifestNotif.jadwalBasi(context)) {
            ManifestNotif.batalkanSemua(context)
            return
        }
        // Per item: alarm yang sangat telat (>1 jam dari epoch
        // item ini) tidak bunyi, tapi item berikutnya yang belum
        // waktunya tidak ikut dibatalkan. Alarm lama tanpa extra
        // epoch (versi sebelum ini) cukup lolos cek batch di atas.
        val epoch = intent.getLongExtra("epochMillis", 0L)
        if (epoch > 0L && ManifestNotif.itemBasi(epoch)) {
            ManifestNotif.bersihkanItemBasi(context)
            return
        }
        ManifestNotif.tampilkan(
            context,
            intent.getIntExtra("id", 1000),
            intent.getStringExtra("judul") ?: "Barokah Manifest",
            intent.getStringExtra("isi") ?: ""
        )
    }
}

class ManifestBootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent) {
        if (intent.action == Intent.ACTION_BOOT_COMPLETED) {
            ManifestNotif.pasangUlangDariSimpanan(context)
        }
    }
}
