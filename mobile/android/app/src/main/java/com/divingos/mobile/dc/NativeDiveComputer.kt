package com.divingos.mobile.dc

import org.json.JSONArray
import org.json.JSONObject

/**
 * Serial link supplied to libdivecomputer (see divecomputer_jni.c). All calls
 * happen on the download thread. Parity/stop-bit values are libdivecomputer's
 * dc_parity_t / dc_stopbits_t; purge direction is dc_direction_t (1=in, 2=out).
 */
interface SerialIo {
    fun configure(baudRate: Int, dataBits: Int, parity: Int, stopBits: Int, flowControl: Int): Boolean

    /** Reads up to [size] bytes into [buffer], waiting at most [timeoutMs] (negative = long wait). Returns bytes read, or -1 on error. */
    fun read(buffer: ByteArray, size: Int, timeoutMs: Int): Int

    /** Writes [size] bytes. Returns bytes written, or -1 on error. */
    fun write(buffer: ByteArray, size: Int, timeoutMs: Int): Int

    fun purge(direction: Int): Boolean
    fun setDtr(value: Boolean): Boolean
    fun setRts(value: Boolean): Boolean
    fun available(): Int
}

interface DownloadListener {
    fun onProgress(current: Int, maximum: Int)

    /** Returns the stored fingerprint (hex) for this computer so only newer dives are sent, or null for all. */
    fun onDeviceInfo(model: Int, firmware: Int, serial: Long): String?

    fun onDive(json: String)
    fun isCancelled(): Boolean
}

data class ComputerDescriptor(val vendor: String, val product: String, val model: Int) {
    val label: String get() = "$vendor $product"
}

data class NativeResult(
    val ok: Boolean,
    val status: String,
    val message: String,
    val dives: Int,
    val failed: Int,
    val deviceModel: Int?,
    val deviceFirmware: Int?,
    val deviceSerial: Long?,
    val log: String,
) {
    companion object {
        fun parse(json: String): NativeResult {
            val o = JSONObject(json)
            val device = o.optJSONObject("device")
            return NativeResult(
                ok = o.getBoolean("ok"),
                status = o.optString("status"),
                message = o.optString("message"),
                dives = o.optInt("dives"),
                failed = o.optInt("failed"),
                deviceModel = device?.optInt("model"),
                deviceFirmware = device?.optInt("firmware"),
                deviceSerial = device?.optLong("serial"),
                log = o.optString("log"),
            )
        }
    }
}

object NativeDiveComputer {
    init {
        System.loadLibrary("divecomputer_jni")
    }

    @JvmStatic external fun version(): String

    @JvmStatic private external fun listComputers(): String

    @JvmStatic external fun download(vendor: String, product: String, io: SerialIo, listener: DownloadListener, verbose: Boolean): String

    @JvmStatic external fun parseDump(vendor: String, product: String, data: ByteArray, devtime: Long, systime: Long, listener: DownloadListener): String

    /** Every computer reachable over a USB-serial cable or cradle, sorted by name. */
    val serialComputers: List<ComputerDescriptor> by lazy {
        val array = JSONArray(listComputers())
        (0 until array.length()).map {
            val o = array.getJSONObject(it)
            ComputerDescriptor(o.getString("vendor"), o.getString("product"), o.getInt("model"))
        }.sortedBy { it.label.lowercase() }
    }
}
