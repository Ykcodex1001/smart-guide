package dz.smartfurniture.smart_furniture

import android.content.Intent
import com.google.ar.core.ArCoreApk
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

/**
 * Hosts the Flutter app and the Android room scan (ARCore), reached from
 * Dart through the "smartroom/arcore" channel:
 *   isSupported() -> bool         ARCore can run on this phone
 *   scanRoom({lang}) -> String?   floor_plan JSON, null when cancelled
 */
class MainActivity : FlutterActivity() {
    private var pending: MethodChannel.Result? = null

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "smartroom/arcore").setMethodCallHandler { call, result ->
            when (call.method) {
                "isSupported" -> {
                    val availability = ArCoreApk.getInstance().checkAvailability(this)
                    // Transient = still checking: treat as supported, the scan screen handles install.
                    result.success(availability.isSupported || availability.isTransient)
                }
                "scanRoom" -> {
                    if (pending != null) {
                        result.error("busy", "A scan is already running", null)
                        return@setMethodCallHandler
                    }
                    pending = result
                    val intent = Intent(this, RoomScanActivity::class.java)
                        .putExtra(RoomScanActivity.EXTRA_LANG, call.argument<String>("lang") ?: "ar")
                    startActivityForResult(intent, SCAN_REQUEST)
                }
                else -> result.notImplemented()
            }
        }
    }

    @Deprecated("Activity result API of FlutterActivity")
    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode != SCAN_REQUEST) return
        val result = pending ?: return
        pending = null
        val error = data?.getStringExtra("error")
        when {
            resultCode == RESULT_OK -> result.success(data?.getStringExtra(RoomScanActivity.EXTRA_RESULT))
            error != null -> result.error(error, error, null)
            else -> result.success(null)
        }
    }

    companion object {
        private const val SCAN_REQUEST = 4207
    }
}
