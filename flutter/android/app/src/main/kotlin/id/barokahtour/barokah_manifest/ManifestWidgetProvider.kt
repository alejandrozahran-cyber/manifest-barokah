package id.barokahtour.barokah_manifest

import android.app.PendingIntent
import android.appwidget.AppWidgetManager
import android.appwidget.AppWidgetProvider
import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.view.View
import android.widget.RemoteViews

/**
 * Widget layar utama Barokah Manifest: ringkasan sesuai role akun
 * yang login (operasional: trip terdekat, belum lunas, reminder
 * H-5; marketing: konten minggu ini). Teks ringkasan dihitung dan
 * ditulis aplikasi Flutter ke SharedPreferences setiap data dimuat
 * (perbaruiWidgetLayarUtama) dan dibersihkan saat logout, jadi
 * widget tidak pernah menampilkan data akun/role sebelumnya.
 * Widget ini hanya membaca teks itu — tanpa jaringan, ringan.
 */
class ManifestWidgetProvider : AppWidgetProvider() {

    override fun onUpdate(
        context: Context,
        appWidgetManager: AppWidgetManager,
        appWidgetIds: IntArray
    ) {
        for (id in appWidgetIds) {
            appWidgetManager.updateAppWidget(id, buatTampilan(context))
        }
    }

    companion object {
        /** Minta semua widget Manifest menggambar ulang (dari Flutter). */
        fun refresh(context: Context) {
            val manager = AppWidgetManager.getInstance(context)
            val ids = manager.getAppWidgetIds(
                ComponentName(context, ManifestWidgetProvider::class.java)
            )
            for (id in ids) {
                manager.updateAppWidget(id, buatTampilan(context))
            }
        }

        private fun buatTampilan(context: Context): RemoteViews {
            // shared_preferences Flutter menyimpan di file ini dengan
            // awalan kunci "flutter.".
            val prefs = context.getSharedPreferences(
                "FlutterSharedPreferences", Context.MODE_PRIVATE
            )
            fun teks(kunci: String, bawaan: String): String =
                prefs.getString("flutter.$kunci", bawaan) ?: bawaan

            val views = RemoteViews(context.packageName, R.layout.widget_manifest)
            views.setTextViewText(R.id.widget_judul, teks("widget_judul", "Barokah Manifest"))
            val baris1 = teks("widget_baris1", "Ketuk untuk login")
            val baris2 = teks("widget_baris2", "")
            val baris3 = teks("widget_baris3", "")
            val kaki = teks("widget_kaki", "")
            views.setTextViewText(R.id.widget_baris1, baris1)
            views.setTextViewText(R.id.widget_baris2, baris2)
            views.setTextViewText(R.id.widget_baris3, baris3)
            views.setTextViewText(R.id.widget_kaki, kaki)
            views.setViewVisibility(
                R.id.widget_baris2, if (baris2.isEmpty()) View.GONE else View.VISIBLE
            )
            views.setViewVisibility(
                R.id.widget_baris3, if (baris3.isEmpty()) View.GONE else View.VISIBLE
            )
            views.setViewVisibility(
                R.id.widget_kaki, if (kaki.isEmpty()) View.GONE else View.VISIBLE
            )

            // Ketuk widget = buka aplikasi.
            val intent = Intent(context, MainActivity::class.java).apply {
                flags = Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_CLEAR_TOP
            }
            val pending = PendingIntent.getActivity(
                context, 0, intent,
                PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
            )
            views.setOnClickPendingIntent(R.id.widget_root, pending)
            return views
        }
    }
}
