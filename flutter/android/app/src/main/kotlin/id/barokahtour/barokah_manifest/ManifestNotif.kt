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
    private const val PREFS = "manifest_notif"
    private const val KEY_JADWAL = "jadwal_json"
    private const val KEY_DIBUAT_PADA = "jadwal_dibuat_pada"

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
