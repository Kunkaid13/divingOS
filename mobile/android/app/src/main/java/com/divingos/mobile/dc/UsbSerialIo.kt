package com.divingos.mobile.dc

import android.util.Log
import com.hoho.android.usbserial.driver.UsbSerialPort
import java.io.IOException

/**
 * [SerialIo] over a usb-serial-for-android port (CP210x, FTDI, PL2303, CH34x…).
 *
 * USB bulk reads return whatever arrived in one transfer, so bytes beyond what
 * libdivecomputer asked for are kept in [pending] for the next read.
 */
class UsbSerialIo(private val port: UsbSerialPort) : SerialIo {
    private val chunk = ByteArray(maxOf(port.readEndpoint?.maxPacketSize ?: 64, 64) * 16)
    private var pending = ByteArray(0)

    override fun configure(baudRate: Int, dataBits: Int, parity: Int, stopBits: Int, flowControl: Int): Boolean = try {
        port.setParameters(
            baudRate,
            dataBits,
            when (stopBits) {
                1 -> UsbSerialPort.STOPBITS_1_5
                2 -> UsbSerialPort.STOPBITS_2
                else -> UsbSerialPort.STOPBITS_1
            },
            when (parity) {
                1 -> UsbSerialPort.PARITY_ODD
                2 -> UsbSerialPort.PARITY_EVEN
                3 -> UsbSerialPort.PARITY_MARK
                4 -> UsbSerialPort.PARITY_SPACE
                else -> UsbSerialPort.PARITY_NONE
            },
        )
        true
    } catch (e: Exception) {
        Log.w(TAG, "configure failed", e)
        false
    }

    override fun read(buffer: ByteArray, size: Int, timeoutMs: Int): Int {
        val deadline = System.currentTimeMillis() + if (timeoutMs < 0) LONG_WAIT_MS else timeoutMs.toLong()
        var filled = takePending(buffer, 0, size)
        try {
            while (filled < size) {
                val remaining = deadline - System.currentTimeMillis()
                if (remaining <= 0 && timeoutMs != 0) break
                val n = port.read(chunk, remaining.coerceIn(1, 1000).toInt())
                if (n > 0) {
                    pending = if (pending.isEmpty()) chunk.copyOf(n) else pending + chunk.copyOf(n)
                    filled += takePending(buffer, filled, size - filled)
                } else if (timeoutMs == 0) {
                    break
                }
            }
        } catch (e: IOException) {
            Log.w(TAG, "read failed", e)
            return -1
        }
        return filled
    }

    private fun takePending(buffer: ByteArray, offset: Int, want: Int): Int {
        if (pending.isEmpty() || want <= 0) return 0
        val n = minOf(want, pending.size)
        System.arraycopy(pending, 0, buffer, offset, n)
        pending = pending.copyOfRange(n, pending.size)
        return n
    }

    override fun write(buffer: ByteArray, size: Int, timeoutMs: Int): Int = try {
        port.write(if (size == buffer.size) buffer else buffer.copyOf(size), timeoutMs.coerceAtLeast(500))
        size
    } catch (e: IOException) {
        Log.w(TAG, "write failed", e)
        -1
    }

    override fun purge(direction: Int): Boolean {
        val input = direction and 1 != 0
        val output = direction and 2 != 0
        if (input) pending = ByteArray(0)
        return try {
            port.purgeHwBuffers(output, input)
            true
        } catch (e: UnsupportedOperationException) {
            true // driver can't purge; the pending-buffer reset above is enough
        } catch (e: IOException) {
            false
        }
    }

    override fun setDtr(value: Boolean): Boolean = runCatching { port.dtr = value }.isSuccess

    override fun setRts(value: Boolean): Boolean = runCatching { port.rts = value }.isSuccess

    override fun available(): Int = pending.size

    private companion object {
        const val TAG = "UsbSerialIo"
        const val LONG_WAIT_MS = 30_000L
    }
}
