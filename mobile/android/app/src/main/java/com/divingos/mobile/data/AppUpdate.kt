package com.divingos.mobile.data

import android.content.Context
import android.content.Intent
import androidx.core.content.FileProvider
import androidx.core.content.pm.PackageInfoCompat
import com.divingos.mobile.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.ensureActive
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.io.File
import java.io.IOException
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest

/**
 * Updates from the project's GitHub repository. mobile/release/ there holds the newest app and latest.json,
 * which describes it; tools/release-app.php makes both. Android itself refuses an update that isn't signed
 * with the same key as the installed app.
 */
object AppUpdate {
    class Release(val versionCode: Long, val versionName: String, val notes: String, val file: String, val size: Long, val sha256: String)

    private const val DAY = 24 * 60 * 60 * 1000L

    /** A newer version than the installed one, once a check has found it. */
    private val _available = MutableStateFlow<Release?>(null)
    val available: StateFlow<Release?> = _available

    fun installedName(context: Context): String = context.packageManager.getPackageInfo(context.packageName, 0).versionName.orEmpty()
    private fun installedCode(context: Context): Long = PackageInfoCompat.getLongVersionCode(context.packageManager.getPackageInfo(context.packageName, 0))

    /** At most once a day, and silent when there's no connection. */
    suspend fun checkDaily(context: Context) {
        val prefs = context.getSharedPreferences("divingos", Context.MODE_PRIVATE)
        val due = System.currentTimeMillis() - prefs.getLong("update_checked_at", 0) !in 0..DAY
        // A version found earlier is remembered, so the notice doesn't vanish until the next day's check.
        if (!due) prefs.getString("update_found", null)?.let { _available.value = runCatching { parse(it) }.getOrNull()?.takeIf { r -> r.versionCode > installedCode(context) } }
        if (due) runCatching { check(context) }
    }

    /** Asks GitHub for the newest version. Returns null when this is it. */
    suspend fun check(context: Context): Release? = withContext(Dispatchers.IO) {
        val text = open("latest.json").run { try { inputStream.bufferedReader().use { it.readText() } } finally { disconnect() } }
        val release = parse(text)
        val newer = release.takeIf { it.versionCode > installedCode(context) }
        context.getSharedPreferences("divingos", Context.MODE_PRIVATE).edit()
            .putLong("update_checked_at", System.currentTimeMillis()).putString("update_found", if (newer != null) text else null).apply()
        _available.value = newer
        newer
    }

    private fun parse(text: String): Release = runCatching {
        val o = JSONObject(text)
        Release(o.getLong("versionCode"), o.getString("versionName"), o.optString("notes"), o.getString("file"), o.getLong("size"), o.getString("sha256").lowercase())
            .also { require(Regex("""[A-Za-z0-9._-]+\.apk""").matches(it.file) && Regex("[0-9a-f]{64}").matches(it.sha256) && it.size in 1..200_000_000L) }
    }.getOrElse { throw IOException("The update information on GitHub can't be read.") }

    private fun open(file: String): HttpURLConnection {
        val c = URL(BuildConfig.UPDATE_URL + file).openConnection() as HttpURLConnection
        c.connectTimeout = 15_000
        c.readTimeout = 30_000
        c.setRequestProperty("User-Agent", "divingOS-app")
        val status = try {
            c.responseCode
        } catch (e: IOException) {
            c.disconnect()
            throw IOException("GitHub couldn't be reached. Check your connection and try again.")
        }
        if (status != 200) {
            c.disconnect()
            throw IOException(if (status == 404) "No app has been published on GitHub yet, or the repository is private." else "GitHub answered with error $status. Try again later.")
        }
        return c
    }

    /** Downloads the app and checks that it arrived whole. [onProgress] gets 0..1. */
    suspend fun download(context: Context, release: Release, onProgress: (Float) -> Unit): File = withContext(Dispatchers.IO) {
        val dir = File(context.cacheDir, "updates").apply { deleteRecursively(); mkdirs() }
        val file = File(dir, release.file)
        val digest = MessageDigest.getInstance("SHA-256")
        val c = open(release.file)
        try {
            c.inputStream.use { input ->
                file.outputStream().use { output ->
                    val buffer = ByteArray(64 * 1024)
                    var total = 0L
                    while (true) {
                        ensureActive()
                        val n = input.read(buffer)
                        if (n < 0) break
                        total += n
                        if (total > release.size) break
                        digest.update(buffer, 0, n)
                        output.write(buffer, 0, n)
                        onProgress(total.toFloat() / release.size)
                    }
                }
            }
        } finally {
            c.disconnect()
        }
        if (digest.digest().joinToString("") { "%02x".format(it) } != release.sha256) {
            file.delete()
            throw IOException("The download was incomplete. Try again.")
        }
        val info = context.packageManager.getPackageArchiveInfo(file.path, 0)
        if (info?.packageName != context.packageName) {
            file.delete()
            throw IOException("That download isn't a divingOS app.")
        }
        file
    }

    /** Opens Android's own install screen. [context] is the activity: in a task of its own, a half-finished install would come back instead. */
    fun install(context: Context, file: File) {
        val uri = FileProvider.getUriForFile(context, "${context.packageName}.files", file)
        context.startActivity(
            Intent(Intent.ACTION_VIEW).setDataAndType(uri, "application/vnd.android.package-archive")
                .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION),
        )
    }
}
