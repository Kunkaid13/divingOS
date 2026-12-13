package com.divingos.mobile.dc

import android.app.PendingIntent
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.hardware.usb.UsbDevice
import android.hardware.usb.UsbManager
import androidx.core.content.ContextCompat
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.DiveDatabase
import com.hoho.android.usbserial.driver.UsbSerialDriver
import com.hoho.android.usbserial.driver.UsbSerialProber
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withContext
import org.json.JSONObject
import java.nio.ByteBuffer
import java.nio.ByteOrder
import java.util.concurrent.atomic.AtomicBoolean
import kotlin.coroutines.resume

sealed interface ImportState {
    data object Idle : ImportState
    data object WaitingForPermission : ImportState
    data object Connecting : ImportState
    data class Downloading(val fraction: Float?, val received: Int, val computerSerial: Long?) : ImportState
    data class Done(val newDives: Int, val alreadyLogged: Int, val failed: Int, val computer: String, val serial: Long?, val firmware: Int?) : ImportState
    data class Failed(val message: String, val log: String) : ImportState
}

class DiveImporter(private val context: Context, private val db: DiveDatabase) {

    private val usbManager = context.getSystemService(Context.USB_SERVICE) as UsbManager
    private val cancelled = AtomicBoolean(false)
    private val _state = MutableStateFlow<ImportState>(ImportState.Idle)
    val state: StateFlow<ImportState> = _state

    /** USB-serial adapters currently plugged into the phone (cradles, interface cables). */
    fun findAdapters(): List<UsbSerialDriver> = UsbSerialProber.getDefaultProber().findAllDrivers(usbManager)

    fun cancel() = cancelled.set(true)

    fun reset() {
        if (_state.value !is ImportState.Downloading && _state.value !is ImportState.Connecting) {
            _state.value = ImportState.Idle
        }
    }

    suspend fun download(computer: ComputerDescriptor, onlyNewDives: Boolean, verboseLog: Boolean) {
        cancelled.set(false)
        val driver = findAdapters().firstOrNull()
        if (driver == null) {
            _state.value = ImportState.Failed(
                "No dive computer cradle found. Plug the cradle into the phone with a USB-OTG adapter, then try again.", "",
            )
            return
        }

        if (!usbManager.hasPermission(driver.device)) {
            _state.value = ImportState.WaitingForPermission
            if (!requestPermission(driver.device)) {
                _state.value = ImportState.Failed("USB access was not allowed. Tap Download again and choose Allow.", "")
                return
            }
        }

        _state.value = ImportState.Connecting
        withContext(Dispatchers.IO) {
            val connection = usbManager.openDevice(driver.device)
            if (connection == null) {
                _state.value = ImportState.Failed("Could not open the USB cradle.", "")
                return@withContext
            }
            val port = driver.ports.first()
            try {
                port.open(connection)
                port.dtr = true
                port.rts = true
                runDownload(computer, onlyNewDives, verboseLog) { listener ->
                    NativeDiveComputer.download(computer.vendor, computer.product, UsbSerialIo(port), listener, verboseLog)
                }
            } catch (e: Exception) {
                _state.value = ImportState.Failed("USB error: ${e.message}", "")
            } finally {
                runCatching { port.close() }
            }
        }
    }

    /**
     * Imports a raw memory dump written by the desktop probe script
     * (header: model u8, hardware u8, firmware u8, serial u32le, devtime u32le, systime f64le; then the dive memory).
     * Used to test parsing without the cradle (e.g. on an emulator).
     */
    suspend fun importDump(computer: ComputerDescriptor, bytes: ByteArray) = withContext(Dispatchers.IO) {
        cancelled.set(false)
        if (bytes.size < 19) {
            _state.value = ImportState.Failed("That file is too small to be a dive computer dump.", "")
            return@withContext
        }
        val header = ByteBuffer.wrap(bytes, 0, 19).order(ByteOrder.LITTLE_ENDIAN)
        header.get(); header.get()
        val firmware = header.get().toInt() and 0xFF
        val serial = header.int.toLong() and 0xFFFFFFFFL
        val devtime = header.int.toLong() and 0xFFFFFFFFL
        val systime = header.double.toLong()
        val memory = bytes.copyOfRange(19, bytes.size)

        runDownload(computer, onlyNewDives = false, verboseLog = false, knownSerial = serial, knownFirmware = firmware) { listener ->
            NativeDiveComputer.parseDump(computer.vendor, computer.product, memory, devtime, systime, listener)
        }
    }

    private fun runDownload(
        computer: ComputerDescriptor,
        onlyNewDives: Boolean,
        verboseLog: Boolean,
        knownSerial: Long? = null,
        knownFirmware: Int? = null,
        call: (DownloadListener) -> String,
    ) {
        var serial: Long? = knownSerial
        var newest: String? = null
        var inserted = 0
        var duplicates = 0
        var received = 0
        _state.value = ImportState.Downloading(null, 0, serial)

        val listener = object : DownloadListener {
            override fun onProgress(current: Int, maximum: Int) {
                val fraction = if (maximum > 0) (current.toFloat() / maximum).coerceIn(0f, 1f) else null
                _state.value = ImportState.Downloading(fraction, received, serial)
            }

            override fun onDeviceInfo(model: Int, firmware: Int, serial: Long): String? {
                val deviceSerial = serial
                setSerial(deviceSerial)
                return if (onlyNewDives) db.fingerprintFor(deviceSerial) else null
            }

            private fun setSerial(value: Long) {
                serial = value
            }

            override fun onDive(json: String) {
                val dive = Dive.fromNative(JSONObject(json), computer.label, serial)
                if (newest == null) newest = dive.fingerprint // libdivecomputer delivers newest first
                received++
                if (db.insertIfNew(dive)) inserted++ else duplicates++
                val current = _state.value
                _state.value = ImportState.Downloading((current as? ImportState.Downloading)?.fraction, received, serial)
            }

            override fun isCancelled(): Boolean = cancelled.get()
        }

        val result = NativeResult.parse(call(listener))
        db.renumber()

        if (result.ok) {
            val s = result.deviceSerial ?: serial
            if (s != null) {
                db.saveComputer(s, computer.vendor, computer.product, result.deviceModel, result.deviceFirmware ?: knownFirmware, newest)
            }
            _state.value = ImportState.Done(inserted, duplicates, result.failed, computer.label, s, result.deviceFirmware ?: knownFirmware)
        } else {
            val saved = if (inserted > 0) " $inserted dives were saved before it stopped." else ""
            _state.value = ImportState.Failed(
                (result.message.ifEmpty { "Download failed" }) + " (${result.status})." + saved,
                result.log,
            )
        }
    }

    private suspend fun requestPermission(device: UsbDevice): Boolean = suspendCancellableCoroutine { cont ->
        val action = "${context.packageName}.USB_PERMISSION"
        val receiver = object : BroadcastReceiver() {
            override fun onReceive(ctx: Context, intent: Intent) {
                if (intent.action != action) return
                runCatching { context.unregisterReceiver(this) }
                if (cont.isActive) cont.resume(intent.getBooleanExtra(UsbManager.EXTRA_PERMISSION_GRANTED, false))
            }
        }
        ContextCompat.registerReceiver(context, receiver, IntentFilter(action), ContextCompat.RECEIVER_NOT_EXPORTED)
        cont.invokeOnCancellation { runCatching { context.unregisterReceiver(receiver) } }
        val intent = Intent(action).setPackage(context.packageName)
        val pending = PendingIntent.getBroadcast(context, 0, intent, PendingIntent.FLAG_MUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        usbManager.requestPermission(device, pending)
    }
}
