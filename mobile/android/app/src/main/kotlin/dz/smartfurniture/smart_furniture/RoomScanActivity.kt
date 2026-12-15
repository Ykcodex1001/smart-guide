package dz.smartfurniture.smart_furniture

import android.Manifest
import android.app.Activity
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Color
import android.graphics.ImageFormat
import android.graphics.drawable.GradientDrawable
import android.opengl.GLES11Ext
import android.opengl.GLES20
import android.opengl.GLSurfaceView
import android.opengl.Matrix
import android.os.Bundle
import android.view.Gravity
import android.view.View
import android.view.ViewGroup
import android.widget.Button
import android.widget.FrameLayout
import android.widget.LinearLayout
import android.widget.TextView
import com.google.ar.core.ArCoreApk
import com.google.ar.core.Config
import com.google.ar.core.Coordinates2d
import com.google.ar.core.Frame
import com.google.ar.core.Plane
import com.google.ar.core.Session
import com.google.ar.core.TrackingState
import com.google.ar.core.exceptions.CameraNotAvailableException
import com.google.ar.core.exceptions.NotYetAvailableException
import com.google.ar.core.exceptions.UnavailableException
import org.json.JSONArray
import org.json.JSONObject
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.nio.FloatBuffer
import javax.microedition.khronos.egl.EGLConfig
import javax.microedition.khronos.opengles.GL10
import kotlin.math.abs
import kotlin.math.hypot
import kotlin.math.max
import kotlin.math.min
import kotlin.math.roundToInt

/**
 * Room measurement with ARCore, for Android phones (no LiDAR needed).
 *
 * The user aims the crosshair and taps:
 *  1. each floor corner, around the room            -> walls
 *  2. the top of a wall (where it meets the ceiling) -> height
 *  3. two opposite corners of each door / window     -> openings
 *  4. a wall and the floor                           -> real colors (camera pixels)
 *
 * Returns (extra "result") the platform's floor_plan JSON in meters:
 *   {walls: [{start: [x, z], end: [x, z], height}], openings: [{type, center: [x, z],
 *    width, height, bottom}], wall_color, floor_color, source: "arcore"}
 * The floor is ARCore's detected horizontal plane; walls are the vertical
 * planes through the measured corners, so openings and the height are hit on
 * the user's own walls (not on whatever ARCore happens to detect).
 */
class RoomScanActivity : Activity(), GLSurfaceView.Renderer {

    companion object {
        const val EXTRA_LANG = "lang"
        const val EXTRA_RESULT = "result"
        private const val CAMERA_REQUEST = 41
        private const val DEFAULT_HEIGHT = 2.7f
    }

    private enum class Step { FLOOR, CORNERS, HEIGHT, OPENINGS, COLORS }

    private lateinit var glView: GLSurfaceView
    private lateinit var status: TextView
    private lateinit var buttons: LinearLayout
    private var session: Session? = null
    private var installRequested = false
    private lateinit var lang: String

    // Measurement state (touched on the GL thread; UI reads copies).
    @Volatile private var step = Step.FLOOR
    private var floorY = Float.NaN
    private val corners = mutableListOf<FloatArray>()           // [x, z]
    private var height = Float.NaN
    private val openings = mutableListOf<JSONObject>()
    private var openingType = "door"
    private var openingFirst: FloatArray? = null                // [x, y, z, wallIndex]
    private var wallColor: String? = null
    private var floorColor: String? = null

    // Per frame: where the crosshair ray meets the floor / the walls.
    private var floorHit: FloatArray? = null                    // [x, y, z]
    private var wallHit: FloatArray? = null                     // [x, y, z, wallIndex]
    private var lastFrame: Frame? = null

    private val background = BackgroundRenderer()
    private val lines = LineRenderer()
    private val view = FloatArray(16)
    private val proj = FloatArray(16)
    private val viewProj = FloatArray(16)
    private val invViewProj = FloatArray(16)
    private var viewW = 1
    private var viewH = 1

    // ------------------------------------------------------------------ strings

    private val strings = mapOf(
        "ar" to mapOf(
            "floor" to "حرّك الهاتف ببطء نحو الأرضية حتى يتعرّف عليها",
            "corners" to "وجّه العلامة إلى زاوية الغرفة على الأرض واضغط «زاوية». دُر حول الغرفة.",
            "corners_n" to "زوايا: %d — أضف الزاوية التالية، أو «إغلاق الغرفة»",
            "height" to "وجّه العلامة إلى أعلى الجدار حيث يلتقي بالسقف واضغط «السقف»",
            "openings" to "اختر باب أو نافذة، ثم وجّه إلى زاويتين متقابلتين منه",
            "opening_second" to "الآن الزاوية المقابلة (أعلى الجهة الأخرى)",
            "colors" to "وجّه إلى الجدار ثم إلى الأرضية لأخذ اللون الحقيقي",
            "corner" to "زاوية", "undo" to "تراجع", "close" to "إغلاق الغرفة", "ceiling" to "السقف",
            "skip" to "تخطّي", "door" to "باب", "window" to "نافذة", "point" to "نقطة", "next" to "التالي",
            "wall_color" to "لون الجدار", "floor_color" to "لون الأرضية", "done" to "إنهاء",
            "no_hit" to "وجّه العلامة نحو الأرضية", "no_wall" to "وجّه العلامة نحو أحد جدران الغرفة",
            "same_wall" to "النقطتان يجب أن تكونا على نفس الجدار", "unsupported" to "هذا الهاتف لا يدعم ARCore",
            "tracking" to "التتبع ضعيف: أضئ الغرفة وحرّك الهاتف ببطء",
        ),
        "fr" to mapOf(
            "floor" to "Bougez le téléphone lentement vers le sol pour le détecter",
            "corners" to "Visez un coin de la pièce au sol et appuyez sur « Coin ». Faites le tour.",
            "corners_n" to "Coins : %d — visez le suivant, ou « Fermer la pièce »",
            "height" to "Visez le haut d’un mur, là où il rejoint le plafond, puis « Plafond »",
            "openings" to "Choisissez porte ou fenêtre, puis visez deux coins opposés",
            "opening_second" to "Maintenant le coin opposé (en haut, de l’autre côté)",
            "colors" to "Visez un mur puis le sol pour relever leur vraie couleur",
            "corner" to "Coin", "undo" to "Annuler", "close" to "Fermer la pièce", "ceiling" to "Plafond",
            "skip" to "Passer", "door" to "Porte", "window" to "Fenêtre", "point" to "Point", "next" to "Suivant",
            "wall_color" to "Couleur du mur", "floor_color" to "Couleur du sol", "done" to "Terminer",
            "no_hit" to "Visez le sol", "no_wall" to "Visez un mur de la pièce",
            "same_wall" to "Les deux points doivent être sur le même mur", "unsupported" to "Ce téléphone ne prend pas en charge ARCore",
            "tracking" to "Suivi faible : éclairez la pièce et bougez lentement",
        ),
        "en" to mapOf(
            "floor" to "Slowly move the phone towards the floor until it is detected",
            "corners" to "Aim at a corner of the room on the floor and tap “Corner”. Walk around the room.",
            "corners_n" to "Corners: %d — aim at the next one, or “Close room”",
            "height" to "Aim at the top of a wall, where it meets the ceiling, then “Ceiling”",
            "openings" to "Choose door or window, then aim at two opposite corners of it",
            "opening_second" to "Now the opposite corner (top, other side)",
            "colors" to "Aim at a wall, then at the floor, to take their real color",
            "corner" to "Corner", "undo" to "Undo", "close" to "Close room", "ceiling" to "Ceiling",
            "skip" to "Skip", "door" to "Door", "window" to "Window", "point" to "Point", "next" to "Next",
            "wall_color" to "Wall color", "floor_color" to "Floor color", "done" to "Finish",
            "no_hit" to "Aim at the floor", "no_wall" to "Aim at one of the room's walls",
            "same_wall" to "Both points must be on the same wall", "unsupported" to "This phone does not support ARCore",
            "tracking" to "Weak tracking: light the room and move slowly",
        ),
    )

    private fun t(key: String) = strings[lang]?.get(key) ?: strings["en"]!![key] ?: key

    // ------------------------------------------------------------------ lifecycle

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        lang = intent.getStringExtra(EXTRA_LANG)?.takeIf { it in strings } ?: "ar"
        val root = FrameLayout(this)
        if (lang == "ar") root.layoutDirection = View.LAYOUT_DIRECTION_RTL

        glView = GLSurfaceView(this).apply {
            preserveEGLContextOnPause = true
            setEGLContextClientVersion(2)
            setEGLConfigChooser(8, 8, 8, 8, 16, 0)
            setRenderer(this@RoomScanActivity)
            renderMode = GLSurfaceView.RENDERMODE_CONTINUOUSLY
        }
        root.addView(glView)
        root.addView(Crosshair(), FrameLayout.LayoutParams(dp(56), dp(56), Gravity.CENTER))

        status = TextView(this).apply {
            setTextColor(Color.parseColor("#2A2925"))
            textSize = 15f
            setPadding(dp(18), dp(14), dp(18), dp(14))
            background = pill(Color.argb(230, 255, 255, 255), dp(22))
            gravity = Gravity.CENTER
        }
        root.addView(status, FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.TOP).apply {
            setMargins(dp(14), dp(40), dp(14), 0)
        })

        buttons = LinearLayout(this).apply {
            orientation = LinearLayout.HORIZONTAL
            gravity = Gravity.CENTER
            setPadding(dp(8), dp(8), dp(8), dp(8))
            background = pill(Color.argb(225, 255, 255, 255), dp(34))
        }
        root.addView(buttons, FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.BOTTOM).apply {
            setMargins(dp(12), 0, dp(12), dp(28))
        })
        setContentView(root)
        showStep()
    }

    override fun onResume() {
        super.onResume()
        if (checkSelfPermission(Manifest.permission.CAMERA) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.CAMERA), CAMERA_REQUEST)
            return
        }
        if (session == null) {
            try {
                if (ArCoreApk.getInstance().requestInstall(this, !installRequested) == ArCoreApk.InstallStatus.INSTALL_REQUESTED) {
                    installRequested = true
                    return
                }
                session = Session(this).also { s ->
                    val config = Config(s).apply {
                        planeFindingMode = Config.PlaneFindingMode.HORIZONTAL_AND_VERTICAL
                        focusMode = Config.FocusMode.AUTO
                        updateMode = Config.UpdateMode.LATEST_CAMERA_IMAGE
                        if (s.isDepthModeSupported(Config.DepthMode.AUTOMATIC)) depthMode = Config.DepthMode.AUTOMATIC
                    }
                    s.configure(config)
                }
            } catch (e: UnavailableException) {
                finishWithError(t("unsupported"))
                return
            }
        }
        try {
            session?.resume()
        } catch (e: CameraNotAvailableException) {
            finishWithError(e.message ?: "camera")
            return
        }
        glView.onResume()
    }

    override fun onPause() {
        super.onPause()
        glView.onPause()
        session?.pause()
    }

    override fun onDestroy() {
        session?.close()
        session = null
        super.onDestroy()
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == CAMERA_REQUEST && grantResults.firstOrNull() != PackageManager.PERMISSION_GRANTED) {
            finishWithError("camera_permission")
        }
    }

    private fun finishWithError(code: String) {
        setResult(RESULT_CANCELED, Intent().putExtra("error", code))
        finish()
    }

    // ------------------------------------------------------------------ UI

    private fun dp(v: Int) = (v * resources.displayMetrics.density).roundToInt()

    private fun pill(color: Int, radius: Int) = GradientDrawable().apply { setColor(color); cornerRadius = radius.toFloat() }

    private fun button(label: String, primary: Boolean = false, onClick: () -> Unit) = Button(this).apply {
        text = label
        isAllCaps = false
        textSize = 14f
        setTextColor(if (primary) Color.WHITE else Color.parseColor("#2A2925"))
        background = pill(if (primary) Color.parseColor("#F2994A") else Color.parseColor("#F3EEE5"), dp(24))
        setPadding(dp(14), 0, dp(14), 0)
        minHeight = dp(46)
        minimumHeight = dp(46)
        stateListAnimator = null
        setOnClickListener { glView.queueEvent { onClick() } }
        layoutParams = LinearLayout.LayoutParams(0, dp(48), 1f).apply { setMargins(dp(4), 0, dp(4), 0) }
    }

    private fun say(text: String): Unit = runOnUiThread { status.text = text }

    /** Rebuild the buttons for the current step (UI thread). */
    private fun showStep(): Unit = runOnUiThread {
        buttons.removeAllViews()
        when (step) {
            Step.FLOOR -> status.text = t("floor")
            Step.CORNERS -> {
                status.text = if (corners.isEmpty()) t("corners") else t("corners_n").format(corners.size)
                if (corners.isNotEmpty()) buttons.addView(button(t("undo")) { corners.removeAt(corners.lastIndex); showStep() })
                buttons.addView(button(t("corner"), primary = true) { addCorner() })
                if (corners.size >= 3) buttons.addView(button(t("close")) { step = Step.HEIGHT; showStep() })
            }
            Step.HEIGHT -> {
                status.text = t("height")
                buttons.addView(button(t("skip")) { height = DEFAULT_HEIGHT; step = Step.OPENINGS; showStep() })
                buttons.addView(button(t("ceiling"), primary = true) { setHeight() })
            }
            Step.OPENINGS -> {
                status.text = if (openingFirst == null) t("openings") + "  (${openings.size})" else t("opening_second")
                buttons.addView(button((if (openingType == "door") "● " else "") + t("door")) { openingType = "door"; openingFirst = null; showStep() })
                buttons.addView(button((if (openingType == "window") "● " else "") + t("window")) { openingType = "window"; openingFirst = null; showStep() })
                buttons.addView(button(t("point"), primary = true) { addOpeningPoint() })
                buttons.addView(button(t("next")) { openingFirst = null; step = Step.COLORS; showStep() })
            }
            Step.COLORS -> {
                status.text = t("colors")
                buttons.addView(button((if (wallColor != null) "✓ " else "") + t("wall_color")) { wallColor = sampleColor(); showStep() })
                buttons.addView(button((if (floorColor != null) "✓ " else "") + t("floor_color")) { floorColor = sampleColor(); showStep() })
                buttons.addView(button(t("done"), primary = true) { finishScan() })
            }
        }
    }

    // ------------------------------------------------------------------ actions (GL thread)

    private fun addCorner() {
        val hit = floorHit ?: return say(t("no_hit"))
        corners.add(floatArrayOf(hit[0], hit[2]))
        showStep()
    }

    private fun setHeight() {
        val hit = wallHit ?: return say(t("no_wall"))
        val h = hit[1] - floorY
        if (h < 1.8f || h > 6f) return say(t("no_wall"))
        height = h
        step = Step.OPENINGS
        showStep()
    }

    private fun addOpeningPoint() {
        val hit = wallHit ?: return say(t("no_wall"))
        val first = openingFirst
        if (first == null) {
            openingFirst = hit
            showStep()
            return
        }
        if (first[3] != hit[3]) {
            openingFirst = null
            say(t("same_wall"))
            return
        }
        val y0 = min(first[1], hit[1]) - floorY
        val y1 = max(first[1], hit[1]) - floorY
        val width = hypot(hit[0] - first[0], hit[2] - first[2])
        if (width > 0.25f && y1 - y0 > 0.25f) {
            val bottom = if (openingType == "door") 0f else max(0f, y0)
            openings.add(JSONObject().apply {
                put("type", openingType)
                put("center", JSONArray().put(((first[0] + hit[0]) / 2).toDouble()).put(((first[2] + hit[2]) / 2).toDouble()))
                put("width", width.toDouble())
                put("height", (y1 - bottom).toDouble())
                put("bottom", bottom.toDouble())
            })
        }
        openingFirst = null
        showStep()
    }

    private fun finishScan() {
        val h = if (height.isNaN()) DEFAULT_HEIGHT else height
        val walls = JSONArray()
        for (i in corners.indices) {
            val a = corners[i]
            val b = corners[(i + 1) % corners.size]
            walls.put(JSONObject().apply {
                put("start", JSONArray().put(a[0].toDouble()).put(a[1].toDouble()))
                put("end", JSONArray().put(b[0].toDouble()).put(b[1].toDouble()))
                put("height", h.toDouble())
            })
        }
        val result = JSONObject().apply {
            put("walls", walls)
            put("openings", JSONArray(openings))
            put("source", "arcore")
            wallColor?.let { put("wall_color", it) }
            floorColor?.let { put("floor_color", it) }
        }
        runOnUiThread {
            setResult(RESULT_OK, Intent().putExtra(EXTRA_RESULT, result.toString()))
            finish()
        }
    }

    /** Average color of a small patch at the center of the camera image (where the crosshair is). */
    private fun sampleColor(): String? {
        val frame = lastFrame ?: return null
        return try {
            frame.acquireCameraImage().use { image ->
                if (image.format != ImageFormat.YUV_420_888) return null
                val cx = image.width / 2
                val cy = image.height / 2
                val yP = image.planes[0]
                val uP = image.planes[1]
                val vP = image.planes[2]
                var r = 0.0; var g = 0.0; var b = 0.0; var n = 0
                for (dy in -12..12 step 3) for (dx in -12..12 step 3) {
                    val x = cx + dx; val y = cy + dy
                    val yy = (yP.buffer.get(y * yP.rowStride + x * yP.pixelStride).toInt() and 0xff).toDouble()
                    val uvIndex = (y / 2) * uP.rowStride + (x / 2) * uP.pixelStride
                    val u = (uP.buffer.get(uvIndex).toInt() and 0xff) - 128.0
                    val v = (vP.buffer.get((y / 2) * vP.rowStride + (x / 2) * vP.pixelStride).toInt() and 0xff) - 128.0
                    r += yy + 1.402 * v
                    g += yy - 0.344136 * u - 0.714136 * v
                    b += yy + 1.772 * u
                    n++
                }
                fun c(v: Double) = (v / n).roundToInt().coerceIn(0, 255)
                String.format("#%02x%02x%02x", c(r), c(g), c(b))
            }
        } catch (e: NotYetAvailableException) {
            null
        }
    }

    // ------------------------------------------------------------------ rendering

    override fun onSurfaceCreated(gl: GL10?, config: EGLConfig?) {
        GLES20.glClearColor(0f, 0f, 0f, 1f)
        background.create()
        lines.create()
    }

    override fun onSurfaceChanged(gl: GL10?, width: Int, height: Int) {
        GLES20.glViewport(0, 0, width, height)
        viewW = width
        viewH = height
        session?.setDisplayGeometry(windowManager.defaultDisplay.rotation, width, height)
    }

    override fun onDrawFrame(gl: GL10?) {
        GLES20.glClear(GLES20.GL_COLOR_BUFFER_BIT or GLES20.GL_DEPTH_BUFFER_BIT)
        val s = session ?: return
        s.setCameraTextureName(background.textureId)
        val frame = try { s.update() } catch (e: Exception) { return }
        lastFrame = frame
        background.draw(frame)

        val camera = frame.camera
        if (camera.trackingState != TrackingState.TRACKING) {
            say(t("tracking"))
            return
        }
        camera.getViewMatrix(view, 0)
        camera.getProjectionMatrix(proj, 0, 0.05f, 50f)
        Matrix.multiplyMM(viewProj, 0, proj, 0, view, 0)
        Matrix.invertM(invViewProj, 0, viewProj, 0)

        if (step == Step.FLOOR) {
            // Lowest upward-facing plane is the floor.
            val floors = s.getAllTrackables(Plane::class.java)
                .filter { it.trackingState == TrackingState.TRACKING && it.type == Plane.Type.HORIZONTAL_UPWARD_FACING }
            if (floors.isNotEmpty()) {
                floorY = floors.minOf { it.centerPose.ty() }
                step = Step.CORNERS
                showStep()
            }
        } else if (status.text == t("tracking")) {
            showStep()
        }

        // Crosshair ray (screen center).
        val near = unproject(0f, 0f, -1f)
        val far = unproject(0f, 0f, 1f)
        val dir = floatArrayOf(far[0] - near[0], far[1] - near[1], far[2] - near[2])
        floorHit = if (floorY.isNaN() || abs(dir[1]) < 1e-5) null else {
            val k = (floorY - near[1]) / dir[1]
            if (k > 0) floatArrayOf(near[0] + dir[0] * k, floorY, near[2] + dir[2] * k) else null
        }
        wallHit = if (corners.size >= 3 && step != Step.CORNERS) hitWalls(near, dir) else null

        drawOverlay()
    }

    private fun unproject(x: Float, y: Float, z: Float): FloatArray {
        val v = floatArrayOf(x, y, z, 1f)
        val out = FloatArray(4)
        Matrix.multiplyMV(out, 0, invViewProj, 0, v, 0)
        return floatArrayOf(out[0] / out[3], out[1] / out[3], out[2] / out[3])
    }

    /** Nearest vertical wall (through two consecutive corners) hit by the ray: [x, y, z, wallIndex]. */
    private fun hitWalls(o: FloatArray, d: FloatArray): FloatArray? {
        var best: FloatArray? = null
        var bestK = Float.MAX_VALUE
        val top = floorY + (if (height.isNaN()) 6f else height + 0.2f)
        for (i in corners.indices) {
            val a = corners[i]
            val b = corners[(i + 1) % corners.size]
            val ex = b[0] - a[0]; val ez = b[1] - a[1]
            val len2 = ex * ex + ez * ez
            if (len2 < 1e-4f) continue
            val nx = -ez; val nz = ex                    // horizontal normal of the wall
            val denom = d[0] * nx + d[2] * nz
            if (abs(denom) < 1e-6f) continue
            val k = ((a[0] - o[0]) * nx + (a[1] - o[2]) * nz) / denom
            if (k <= 0 || k >= bestK) continue
            val hx = o[0] + d[0] * k; val hy = o[1] + d[1] * k; val hz = o[2] + d[2] * k
            val along = ((hx - a[0]) * ex + (hz - a[1]) * ez) / len2
            if (along < -0.05f || along > 1.05f || hy < floorY - 0.1f || hy > top) continue
            bestK = k
            best = floatArrayOf(hx, hy, hz, i.toFloat())
        }
        return best
    }

    private fun drawOverlay() {
        val y = floorY
        if (y.isNaN()) return
        val h = if (height.isNaN()) null else y + height
        val orange = floatArrayOf(0.95f, 0.60f, 0.29f, 1f)
        val sage = floatArrayOf(0.49f, 0.55f, 0.41f, 1f)
        val white = floatArrayOf(1f, 1f, 1f, 1f)
        val seg = ArrayList<Float>()
        val n = corners.size
        val closed = step != Step.CORNERS
        for (i in 0 until n) {
            if (i == n - 1 && !closed) break
            val a = corners[i]; val b = corners[(i + 1) % n]
            seg.addAll(listOf(a[0], y, a[1], b[0], y, b[1]))
            if (h != null) seg.addAll(listOf(a[0], h, a[1], b[0], h, b[1]))
        }
        if (h != null) for (c in corners) seg.addAll(listOf(c[0], y, c[1], c[0], h, c[1]))
        lines.drawLines(seg.toFloatArray(), viewProj, white)

        // Live segment from the last corner to the crosshair.
        val fh = floorHit
        if (step == Step.CORNERS && fh != null && n > 0) {
            val a = corners[n - 1]
            lines.drawLines(floatArrayOf(a[0], y, a[1], fh[0], y, fh[2]), viewProj, orange)
        }
        // Openings as rectangles on their wall.
        val rect = ArrayList<Float>()
        for (o in openings) {
            val c = o.getJSONArray("center")
            val wall = nearestWall(c.getDouble(0).toFloat(), c.getDouble(1).toFloat()) ?: continue
            val (ux, uz) = wall
            val hw = o.getDouble("width").toFloat() / 2
            val cx = c.getDouble(0).toFloat(); val cz = c.getDouble(1).toFloat()
            val y0 = y + o.getDouble("bottom").toFloat(); val y1 = y0 + o.getDouble("height").toFloat()
            val x0 = cx - ux * hw; val z0 = cz - uz * hw; val x1 = cx + ux * hw; val z1 = cz + uz * hw
            rect.addAll(listOf(x0, y0, z0, x1, y0, z1, x1, y0, z1, x1, y1, z1, x1, y1, z1, x0, y1, z0, x0, y1, z0, x0, y0, z0))
        }
        if (rect.isNotEmpty()) lines.drawLines(rect.toFloatArray(), viewProj, sage)

        val pts = ArrayList<Float>()
        for (c in corners) pts.addAll(listOf(c[0], y, c[1]))
        openingFirst?.let { pts.addAll(listOf(it[0], it[1], it[2])) }
        if (pts.isNotEmpty()) lines.drawPoints(pts.toFloatArray(), viewProj, orange, 26f)
        val live = if (step == Step.CORNERS) fh else wallHit
        if (live != null) lines.drawPoints(floatArrayOf(live[0], live[1], live[2]), viewProj, white, 18f)
    }

    /** Unit direction of the wall closest to a floor point. */
    private fun nearestWall(x: Float, z: Float): Pair<Float, Float>? {
        var best: Pair<Float, Float>? = null
        var bestD = Float.MAX_VALUE
        for (i in corners.indices) {
            val a = corners[i]; val b = corners[(i + 1) % corners.size]
            val ex = b[0] - a[0]; val ez = b[1] - a[1]
            val len = hypot(ex, ez)
            if (len < 1e-3f) continue
            val t = (((x - a[0]) * ex + (z - a[1]) * ez) / (len * len)).coerceIn(0f, 1f)
            val d = hypot(a[0] + ex * t - x, a[1] + ez * t - z)
            if (d < bestD) { bestD = d; best = Pair(ex / len, ez / len) }
        }
        return best
    }

    /** Crosshair drawn over the camera. */
    private inner class Crosshair : View(this@RoomScanActivity) {
        private val paint = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply {
            style = android.graphics.Paint.Style.STROKE
            strokeWidth = dp(2).toFloat()
            color = Color.WHITE
        }
        private val dot = android.graphics.Paint(android.graphics.Paint.ANTI_ALIAS_FLAG).apply { color = Color.parseColor("#F2994A") }

        override fun onDraw(canvas: android.graphics.Canvas) {
            val c = width / 2f
            canvas.drawCircle(c, c, c - dp(4), paint)
            canvas.drawCircle(c, c, dp(4).toFloat(), dot)
        }
    }
}

/** Draws the ARCore camera image behind everything. */
private class BackgroundRenderer {
    var textureId = -1
        private set
    private var program = 0
    private val quad: FloatBuffer = floats(floatArrayOf(-1f, -1f, 1f, -1f, -1f, 1f, 1f, 1f))
    private val uv: FloatBuffer = floats(FloatArray(8))

    fun create() {
        val tex = IntArray(1)
        GLES20.glGenTextures(1, tex, 0)
        textureId = tex[0]
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, textureId)
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_S, GLES20.GL_CLAMP_TO_EDGE)
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_WRAP_T, GLES20.GL_CLAMP_TO_EDGE)
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MIN_FILTER, GLES20.GL_LINEAR)
        GLES20.glTexParameteri(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, GLES20.GL_TEXTURE_MAG_FILTER, GLES20.GL_LINEAR)
        program = link(
            "attribute vec4 a_Position; attribute vec2 a_Uv; varying vec2 v_Uv; void main() { gl_Position = a_Position; v_Uv = a_Uv; }",
            "#extension GL_OES_EGL_image_external : require\nprecision mediump float; varying vec2 v_Uv; uniform samplerExternalOES u_Tex; void main() { gl_FragColor = texture2D(u_Tex, v_Uv); }",
        )
    }

    fun draw(frame: Frame) {
        if (frame.hasDisplayGeometryChanged()) {
            frame.transformCoordinates2d(Coordinates2d.OPENGL_NORMALIZED_DEVICE_COORDINATES, quad, Coordinates2d.TEXTURE_NORMALIZED, uv)
        }
        if (frame.timestamp == 0L) return
        GLES20.glDisable(GLES20.GL_DEPTH_TEST)
        GLES20.glDepthMask(false)
        GLES20.glUseProgram(program)
        GLES20.glActiveTexture(GLES20.GL_TEXTURE0)
        GLES20.glBindTexture(GLES11Ext.GL_TEXTURE_EXTERNAL_OES, textureId)
        val pos = GLES20.glGetAttribLocation(program, "a_Position")
        val tc = GLES20.glGetAttribLocation(program, "a_Uv")
        quad.position(0); uv.position(0)
        GLES20.glVertexAttribPointer(pos, 2, GLES20.GL_FLOAT, false, 0, quad)
        GLES20.glVertexAttribPointer(tc, 2, GLES20.GL_FLOAT, false, 0, uv)
        GLES20.glEnableVertexAttribArray(pos)
        GLES20.glEnableVertexAttribArray(tc)
        GLES20.glDrawArrays(GLES20.GL_TRIANGLE_STRIP, 0, 4)
        GLES20.glDisableVertexAttribArray(pos)
        GLES20.glDisableVertexAttribArray(tc)
        GLES20.glDepthMask(true)
    }
}

/** World-space lines and round points (corners, walls, openings). */
private class LineRenderer {
    private var program = 0

    fun create() {
        program = link(
            "uniform mat4 u_Mvp; uniform float u_Size; attribute vec4 a_Position; void main() { gl_Position = u_Mvp * a_Position; gl_PointSize = u_Size; }",
            "precision mediump float; uniform vec4 u_Color; uniform float u_Round; void main() {" +
                " if (u_Round > 0.5) { vec2 p = gl_PointCoord - 0.5; if (dot(p, p) > 0.25) discard; } gl_FragColor = u_Color; }",
        )
    }

    fun drawLines(xyz: FloatArray, mvp: FloatArray, color: FloatArray) = draw(xyz, mvp, color, GLES20.GL_LINES, 1f, false)

    fun drawPoints(xyz: FloatArray, mvp: FloatArray, color: FloatArray, size: Float) = draw(xyz, mvp, color, GLES20.GL_POINTS, size, true)

    private fun draw(xyz: FloatArray, mvp: FloatArray, color: FloatArray, mode: Int, size: Float, round: Boolean) {
        if (xyz.isEmpty()) return
        GLES20.glDisable(GLES20.GL_DEPTH_TEST)
        GLES20.glUseProgram(program)
        GLES20.glLineWidth(6f)
        GLES20.glUniformMatrix4fv(GLES20.glGetUniformLocation(program, "u_Mvp"), 1, false, mvp, 0)
        GLES20.glUniform4fv(GLES20.glGetUniformLocation(program, "u_Color"), 1, color, 0)
        GLES20.glUniform1f(GLES20.glGetUniformLocation(program, "u_Size"), size)
        GLES20.glUniform1f(GLES20.glGetUniformLocation(program, "u_Round"), if (round) 1f else 0f)
        val pos = GLES20.glGetAttribLocation(program, "a_Position")
        val buf = floats(xyz)
        GLES20.glVertexAttribPointer(pos, 3, GLES20.GL_FLOAT, false, 0, buf)
        GLES20.glEnableVertexAttribArray(pos)
        GLES20.glDrawArrays(mode, 0, xyz.size / 3)
        GLES20.glDisableVertexAttribArray(pos)
    }
}

private fun floats(values: FloatArray): FloatBuffer =
    ByteBuffer.allocateDirect(values.size * 4).order(ByteOrder.nativeOrder()).asFloatBuffer().apply { put(values); position(0) }

private fun link(vertex: String, fragment: String): Int {
    fun compile(type: Int, src: String): Int {
        val s = GLES20.glCreateShader(type)
        GLES20.glShaderSource(s, src)
        GLES20.glCompileShader(s)
        return s
    }
    val p = GLES20.glCreateProgram()
    GLES20.glAttachShader(p, compile(GLES20.GL_VERTEX_SHADER, vertex))
    GLES20.glAttachShader(p, compile(GLES20.GL_FRAGMENT_SHADER, fragment))
    GLES20.glLinkProgram(p)
    return p
}
