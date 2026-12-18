package id.barokahtour.barokah_manifest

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
    }
}
