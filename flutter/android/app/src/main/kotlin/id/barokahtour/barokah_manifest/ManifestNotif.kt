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
            .edit().remove(KEY_JADWAL).apply()
    }

    /** Pasang ulang jadwal tersimpan yang belum lewat (sesudah boot). */
    fun pasangUlangDariSimpanan(context: Context) {
        val sekarang = System.currentTimeMillis()
        val sisa = baca(context).filter { it.epochMillis > sekarang }
        simpan(context, sisa)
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
            if (j.epochMillis <= sekarang) continue
            // Inexact: tanpa izin alarm persis, cukup untuk pengingat
            // pagi / 1 jam sebelum posting, dan hemat baterai.
            alarm.setAndAllowWhileIdle(
                AlarmManager.RTC_WAKEUP, j.epochMillis, pendingIntent(context, j)
            )
        }
    }

    private fun pendingIntent(context: Context, j: Jadwal): PendingIntent {
        val intent = Intent(context, ManifestNotifReceiver::class.java).apply {
            putExtra("id", j.id)
            putExtra("judul", j.judul)
            putExtra("isi", j.isi)
        }
        return PendingIntent.getBroadcast(
            context, j.id, intent,
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
    }

    private fun simpan(context: Context, jadwal: List<Jadwal>) {
        val arr = JSONArray()
        for (j in jadwal) {
            arr.put(JSONObject().apply {
                put("id", j.id); put("judul", j.judul)
                put("isi", j.isi); put("epochMillis", j.epochMillis)
            })
        }
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
            .edit().putString(KEY_JADWAL, arr.toString()).apply()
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
