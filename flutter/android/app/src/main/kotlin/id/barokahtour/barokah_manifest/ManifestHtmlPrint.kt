package id.barokahtour.barokah_manifest

import android.app.Activity
import android.content.Context
import android.os.Bundle
import android.os.CancellationSignal
import android.os.Handler
import android.os.Looper
import android.os.ParcelFileDescriptor
import android.print.PageRange
import android.print.PrintAttributes
import android.print.PrintDocumentAdapter
import android.print.PrintManager
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import io.flutter.plugin.common.MethodChannel

/**
 * One-purpose, off-screen native printing. Only authenticated HTML delivered
 * from Flutter API is rendered; no web navigation, external network loads,
 * JavaScript, content/file access, cookies, or API credentials are needed.
 * Android's print dialog supplies actual printer/PDF preview and Save as PDF.
 */
internal class ManifestHtmlPrint(private val activity: Activity) {
    private val handler = Handler(Looper.getMainLooper())
    private var pending: WebView? = null
    private var pendingResult: MethodChannel.Result? = null
    private var busy = false
    private var timeout: Runnable? = null

    fun start(html: String, name: String, result: MethodChannel.Result) {
        if (busy) {
            result.error("PRINT_BUSY", "Selesaikan dialog cetak sebelumnya dulu.", null)
            return
        }
        if (html.isBlank() || html.length > 24 * 1024 * 1024 || name.isBlank()) {
            result.error("PRINT_INVALID", "Dokumen cetak kosong atau terlalu besar.", null)
            return
        }
        if (activity.isFinishing || activity.isDestroyed) {
            result.error("PRINT_UNAVAILABLE", "Layar cetak tidak tersedia.", null)
            return
        }
        val manager = activity.getSystemService(Context.PRINT_SERVICE) as? PrintManager
        if (manager == null) {
            result.error("PRINT_UNAVAILABLE", "Layanan cetak Android belum tersedia.", null)
            return
        }
        val title = name.replace(Regex("[\\r\\n]"), " ").take(100)
        val view = try {
            WebView(activity)
        } catch (_: Exception) {
            result.error("PRINT_UNAVAILABLE", "Android WebView tidak tersedia.", null)
            return
        }
        busy = true
        pending = view
        pendingResult = result
        try {
            view.settings.apply {
                // Print neither logs into the web app nor opens external URLs.
                javaScriptEnabled = false
                domStorageEnabled = false
                allowFileAccess = false
                allowContentAccess = false
                blockNetworkLoads = true
                setSupportMultipleWindows(false)
                defaultTextEncodingName = "UTF-8"
            }
            view.webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean = true

                override fun onReceivedError(view: WebView, request: WebResourceRequest, error: WebResourceError) {
                    if (request.isForMainFrame && pending === view) {
                        failPending("Dokumen cetak tidak dapat ditampilkan.")
                    }
                }

                override fun onPageFinished(view: WebView, url: String?) {
                    // onPageFinished may occur more than once; single job only.
                    if (pending !== view) return
                    clearTimeout()
                    val target = pendingResult
                    pending = null
                    pendingResult = null
                    try {
                        val delegate = view.createPrintDocumentAdapter(title)
                        val adapter = object : PrintDocumentAdapter() {
                            override fun onStart() = delegate.onStart()

                            override fun onLayout(
                                oldAttributes: PrintAttributes?,
                                newAttributes: PrintAttributes,
                                cancellationSignal: CancellationSignal,
                                callback: LayoutResultCallback,
                                extras: Bundle?
                            ) = delegate.onLayout(oldAttributes, newAttributes, cancellationSignal, callback, extras)

                            override fun onWrite(
                                pages: Array<PageRange>,
                                destination: ParcelFileDescriptor,
                                cancellationSignal: CancellationSignal,
                                callback: WriteResultCallback
                            ) = delegate.onWrite(pages, destination, cancellationSignal, callback)

                            override fun onFinish() {
                                try {
                                    delegate.onFinish()
                                } finally {
                                    busy = false
                                    view.destroy()
                                }
                            }
                        }
                        val attributes = PrintAttributes.Builder()
                            .setMediaSize(PrintAttributes.MediaSize.ISO_A4)
                            .setColorMode(PrintAttributes.COLOR_MODE_COLOR)
                            .build()
                        manager.print(title, adapter, attributes)
                        // Result means the print UI was opened, not that
                        // the user chose a printer/saved a PDF successfully.
                        target?.success(null)
                    } catch (_: Exception) {
                        busy = false
                        view.destroy()
                        target?.error("PRINT_FAILED", "Dialog cetak Android gagal dibuka.", null)
                    }
                }
            }
            timeout = Runnable {
                if (pending === view) failPending("Pratinjau cetak terlalu lama dimuat.")
            }.also { handler.postDelayed(it, 30_000L) }
            // null base URL: no application or remote origin to use.
            view.loadDataWithBaseURL(null, html, "text/html", "UTF-8", null)
        } catch (_: Exception) {
            failPending("Dokumen cetak tidak dapat ditampilkan.")
        }
    }

    private fun clearTimeout() {
        timeout?.let { handler.removeCallbacks(it) }
        timeout = null
    }

    private fun failPending(message: String) {
        clearTimeout()
        val view = pending
        val result = pendingResult
        pending = null
        pendingResult = null
        busy = false
        view?.destroy()
        result?.error("PRINT_FAILED", message, null)
    }

    fun cancelPending() {
        if (pending != null) failPending("Pratinjau cetak dibatalkan.")
        // An already opened system print job retains its own adapter and
        // releases the WebView via onFinish; don't destroy it prematurely.
    }
}
