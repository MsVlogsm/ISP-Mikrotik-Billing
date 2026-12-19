package bd.xlink.billing

import android.content.Intent
import android.content.pm.PackageInfo
import android.content.pm.PackageManager
import android.content.pm.Signature
import android.net.Uri
import android.os.Build
import androidx.core.content.FileProvider
import com.facebook.react.bridge.Promise
import com.facebook.react.bridge.ReactApplicationContext
import com.facebook.react.bridge.ReactContextBaseJavaModule
import com.facebook.react.bridge.ReactMethod
import java.io.File
import java.net.HttpURLConnection
import java.net.URL
import java.security.MessageDigest
import java.util.Locale

class XLinkApkUpdaterModule(
    private val context: ReactApplicationContext
) : ReactContextBaseJavaModule(context) {

    override fun getName(): String = "XLinkApkUpdater"

    @ReactMethod
    fun downloadAndInstall(
        downloadUrl: String,
        expectedSha256: String,
        expectedVersionCode: Double,
        promise: Promise
    ) {
        Thread {
            var connection: HttpURLConnection? = null
            try {
                val uri = Uri.parse(downloadUrl)
                if (uri.scheme != "https" || uri.host != "bill.xlinkbd.net" ||
                    uri.port != -1 || uri.userInfo != null ||
                    uri.path?.startsWith("/api/mobile/v1/app-updates/") != true
                ) {
                    throw SecurityException("The update URL is not an approved X-Link download address.")
                }
                if (!expectedSha256.matches(Regex("^[a-fA-F0-9]{64}$"))) {
                    throw SecurityException("The update manifest contains an invalid SHA-256 digest.")
                }

                connection = (URL(downloadUrl).openConnection() as HttpURLConnection).apply {
                    connectTimeout = 20000
                    readTimeout = 120000
                    instanceFollowRedirects = false
                    requestMethod = "GET"
                }
                if (connection.responseCode != HttpURLConnection.HTTP_OK) {
                    throw IllegalStateException("The APK download failed (HTTP ${connection.responseCode}).")
                }

                val updateDirectory = File(context.cacheDir, "apk-updates")
                if (!updateDirectory.exists() && !updateDirectory.mkdirs()) {
                    throw IllegalStateException("Unable to prepare the APK download directory.")
                }
                val apk = File(updateDirectory, "xlink-update.apk")
                connection.inputStream.use { input ->
                    apk.outputStream().use { output -> input.copyTo(output) }
                }

                if (apk.length() > 200L * 1024L * 1024L) {
                    apk.delete()
                    throw SecurityException("The APK exceeds the allowed update file size.")
                }
                val digest = MessageDigest.getInstance("SHA-256")
                apk.inputStream().use { input ->
                    val buffer = ByteArray(64 * 1024)
                    while (true) {
                        val count = input.read(buffer)
                        if (count < 0) break
                        digest.update(buffer, 0, count)
                    }
                }
                val actualDigest = digest.digest().joinToString("") { "%02x".format(it) }
                if (!actualDigest.equals(expectedSha256, ignoreCase = true)) {
                    apk.delete()
                    throw SecurityException("The downloaded APK failed SHA-256 verification.")
                }

                validateApk(apk, expectedVersionCode.toLong())

                if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
                    !context.packageManager.canRequestPackageInstalls()
                ) {
                    promise.reject("INSTALL_PERMISSION_REQUIRED", "Allow X-Link Billing to install updates from this source in Android settings.")
                    return@Thread
                }

                val apkUri = FileProvider.getUriForFile(
                    context,
                    "${context.packageName}.xlink-apk-updater.fileprovider",
                    apk
                )
                val installIntent = Intent(Intent.ACTION_INSTALL_PACKAGE).apply {
                    data = apkUri
                    addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
                    addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                    putExtra(Intent.EXTRA_RETURN_RESULT, true)
                }
                context.startActivity(installIntent)
                promise.resolve(true)
            } catch (error: Exception) {
                promise.reject("APK_UPDATE_FAILED", error.message, error)
            } finally {
                connection?.disconnect()
            }
        }.start()
    }

    @Suppress("DEPRECATION")
    private fun validateApk(apk: File, expectedVersionCode: Long) {
        val flags = if (Build.VERSION.SDK_INT >= 28) {
            PackageManager.GET_SIGNING_CERTIFICATES
        } else {
            PackageManager.GET_SIGNATURES
        }
        val archive = context.packageManager.getPackageArchiveInfo(apk.absolutePath, flags)
            ?: throw SecurityException("The downloaded file is not a valid Android APK.")
        if (archive.packageName != context.packageName) {
            throw SecurityException("The APK package name does not match this installation.")
        }
        val version = if (Build.VERSION.SDK_INT >= 28) archive.longVersionCode else archive.versionCode.toLong()
        if (version != expectedVersionCode || version <= currentVersionCode()) {
            throw SecurityException("The APK version does not match the release manifest.")
        }

        val installed = context.packageManager.getPackageInfo(context.packageName, flags)
        if (certificateDigests(archive) != certificateDigests(installed) ||
            certificateDigests(archive).isEmpty()
        ) {
            throw SecurityException("The APK signing certificate does not match the installed app.")
        }
    }

    private fun currentVersionCode(): Long {
        val info = context.packageManager.getPackageInfo(context.packageName, 0)
        if (Build.VERSION.SDK_INT >= 28) return info.longVersionCode
        @Suppress("DEPRECATION")
        return info.versionCode.toLong()
    }

    @ReactMethod
    fun openInstallPermissionSettings(promise: Promise) {
        try {
            if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O &&
                !context.packageManager.canRequestPackageInstalls()
            ) {
                val intent = Intent(
                    android.provider.Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
                    Uri.parse("package:${context.packageName}")
                ).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
                context.startActivity(intent)
            }
            promise.resolve(true)
        } catch (error: Exception) {
            promise.reject("INSTALL_SETTINGS_FAILED", error.message, error)
        }
    }

    @Suppress("DEPRECATION")
    private fun certificateDigests(info: PackageInfo): Set<String> {
        val signatures: Array<Signature>? = if (Build.VERSION.SDK_INT >= 28) {
            info.signingInfo?.apkContentsSigners
        } else {
            info.signatures
        }
        return signatures.orEmpty().map { signature ->
            MessageDigest.getInstance("SHA-256").digest(signature.toByteArray())
                .joinToString("") { String.format(Locale.US, "%02x", it) }
        }.toSet()
    }
}
