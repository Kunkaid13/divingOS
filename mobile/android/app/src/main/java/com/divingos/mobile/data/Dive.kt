package com.divingos.mobile.data

import org.json.JSONArray
import org.json.JSONObject
import java.time.LocalDateTime

data class Sample(
    val timeS: Double,
    val depthM: Double?,
    val tempC: Double?,
    val pressureBar: Double?,
    val events: List<String>,
)

data class GasMix(val o2: Double, val he: Double) {
    val label: String
        get() = when {
            he > 0.001 -> "Tx ${(o2 * 100).toInt()}/${(he * 100).toInt()}"
            o2 in 0.205..0.215 -> "Air"
            else -> "EAN${(o2 * 100).toInt()}"
        }
}

data class Tank(val volumeL: Double?, val workPressureBar: Double?, val beginBar: Double?, val endBar: Double?)

data class Dive(
    val id: Long = 0,
    val number: Int = 0,
    val deviceSerial: Long?,
    val computer: String,
    val fingerprint: String,
    val startedAt: LocalDateTime?,
    val durationS: Int?,
    val maxDepthM: Double?,
    val avgDepthM: Double?,
    val tempMinC: Double?,
    val tempMaxC: Double?,
    val tempSurfaceC: Double?,
    val water: String?,
    val diveMode: String?,
    val gasMixes: List<GasMix>,
    val tanks: List<Tank>,
    val samples: List<Sample>,
    val raw: ByteArray?,
    val site: String? = null,
    val notes: String? = null,
    /** The logbook fields the diver filled in (buddy, conditions, gas…), by column name. */
    val extra: Record = Record.EMPTY,
) {
    /** Typed into the app rather than downloaded from a computer. */
    val isManual: Boolean get() = computer.isEmpty()
    val hasTime: Boolean get() = startedAt != null && !extra.bool("no_time")

    // A value typed by the diver wins over the computer's.
    /** Lowest temperature seen, from the header or, failing that, the profile. */
    val waterTempC: Double? get() = extra.dbl("water_temp_c") ?: (tempMinC ?: samples.mapNotNull { it.tempC }.minOrNull())?.takeIf { it in -3.0..45.0 }

    val startPressureBar: Double? get() = extra.dbl("start_pressure_bar") ?: tanks.firstOrNull()?.beginBar ?: samples.firstNotNullOfOrNull { it.pressureBar }
    val endPressureBar: Double? get() = extra.dbl("end_pressure_bar") ?: tanks.firstOrNull()?.endBar ?: samples.lastOrNull { it.pressureBar != null }?.pressureBar

    /** Some imported logs hold impossible mixes (240% or 4% oxygen); those say nothing about the dive. */
    val breathableMixes: List<GasMix> get() = gasMixes.filter { it.o2 <= 1.0 && (it.o2 >= 0.16 || it.he > 0.001) && it.o2 + it.he <= 1.001 }

    val gasType: String? get() = extra.str("gas_type") ?: breathableMixes.firstOrNull()?.let {
        when {
            it.he > 0.001 -> "Trimix"
            it.o2 > 0.99 -> "Oxygen"
            it.o2 in 0.205..0.215 -> "Air"
            else -> "Nitrox"
        }
    }
    val oxygenPercent: Int? get() = extra.int("nitrox_percentage") ?: breathableMixes.firstOrNull()?.takeIf { gasType != "Air" }?.let { Math.round(it.o2 * 100).toInt() }
    val cylinderSize: Double? get() = extra.dbl("cylinder_size") ?: tanks.firstOrNull()?.volumeL
    val cylinderUnit: String? get() = extra.str("cylinder_unit") ?: if (cylinderSize != null) "liters" else null
    val durationMinutes: Int? get() = durationS?.let { Math.round(it / 60.0).toInt() }

    /** Gas used per minute at the surface (litres), as on the website. Not computable for "cuft" tank ratings. */
    val sacLpm: Double?
        get() {
            val size = cylinderSize ?: return null
            val start = startPressureBar ?: return null
            val end = endPressureBar ?: return null
            val depth = avgDepthM ?: return null
            val minutes = durationMinutes ?: return null
            if (cylinderUnit == "cuft" || start <= end || minutes <= 0) return null
            return (start - end) * size / (depth / 10 + 1) / minutes
        }

    companion object {
        /** Builds a dive from one JSON object emitted by divecomputer_jni.c. */
        fun fromNative(json: JSONObject, computer: String, deviceSerial: Long?): Dive {
            val samples = parseSamples(json.optJSONArray("samples") ?: JSONArray())
            return Dive(
                deviceSerial = deviceSerial,
                computer = computer,
                fingerprint = json.getString("fingerprint"),
                startedAt = json.optString("datetime").takeIf { it.isNotEmpty() }?.let { runCatching { LocalDateTime.parse(it) }.getOrNull() },
                durationS = if (json.has("divetime")) json.getInt("divetime") else null,
                maxDepthM = json.optDoubleOrNull("maxdepth"),
                avgDepthM = json.optDoubleOrNull("avgdepth"),
                tempMinC = json.optDoubleOrNull("tempMin"),
                tempMaxC = json.optDoubleOrNull("tempMax"),
                tempSurfaceC = json.optDoubleOrNull("tempSurface"),
                water = json.optString("water").ifEmpty { null },
                diveMode = json.optString("divemode").ifEmpty { null },
                gasMixes = parseGasMixes(json.optJSONArray("gasmixes")),
                tanks = parseTanks(json.optJSONArray("tanks")),
                samples = samples,
                raw = json.optString("raw").takeIf { it.isNotEmpty() }?.let { android.util.Base64.decode(it, android.util.Base64.DEFAULT) },
            )
        }

        fun parseSamples(array: JSONArray): List<Sample> = (0 until array.length()).map { i ->
            val o = array.getJSONObject(i)
            val pressures = o.optJSONArray("p")
            val events = o.optJSONArray("ev")
            Sample(
                timeS = o.getDouble("t"),
                depthM = o.optDoubleOrNull("d"),
                tempC = o.optDoubleOrNull("temp"),
                pressureBar = pressures?.takeIf { it.length() > 0 }?.getJSONArray(0)?.optDouble(1)?.takeIf { !it.isNaN() },
                events = events?.let { e -> (0 until e.length()).map { e.getString(it) } } ?: emptyList(),
            )
        }

        fun samplesToJson(samples: List<Sample>): String = JSONArray().apply {
            samples.forEach { s ->
                put(JSONObject().apply {
                    put("t", s.timeS)
                    s.depthM?.let { put("d", it) }
                    s.tempC?.let { put("temp", it) }
                    s.pressureBar?.let { put("p", JSONArray().put(JSONArray().put(0).put(it))) }
                    if (s.events.isNotEmpty()) put("ev", JSONArray(s.events))
                })
            }
        }.toString()

        fun parseGasMixes(array: JSONArray?): List<GasMix> = array?.let { a ->
            (0 until a.length()).map { GasMix(a.getJSONObject(it).optDouble("o2", 0.21), a.getJSONObject(it).optDouble("he", 0.0)) }
        } ?: emptyList()

        fun gasMixesToJson(list: List<GasMix>): String =
            JSONArray().apply { list.forEach { put(JSONObject().put("o2", it.o2).put("he", it.he)) } }.toString()

        fun parseTanks(array: JSONArray?): List<Tank> = array?.let { a ->
            (0 until a.length()).map {
                val o = a.getJSONObject(it)
                Tank(o.optDoubleOrNull("volume"), o.optDoubleOrNull("workPressure"), o.optDoubleOrNull("begin"), o.optDoubleOrNull("end"))
            }
        } ?: emptyList()

        fun tanksToJson(list: List<Tank>): String = JSONArray().apply {
            list.forEach { t ->
                put(JSONObject().apply {
                    t.volumeL?.let { put("volume", it) }
                    t.workPressureBar?.let { put("workPressure", it) }
                    t.beginBar?.let { put("begin", it) }
                    t.endBar?.let { put("end", it) }
                })
            }
        }.toString()
    }
}

fun JSONObject.optDoubleOrNull(key: String): Double? =
    if (has(key) && !isNull(key)) optDouble(key).takeIf { !it.isNaN() } else null
