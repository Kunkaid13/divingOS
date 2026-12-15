package com.divingos.mobile.ui

import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Canvas
import android.graphics.Paint
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.awaitEachGesture
import androidx.compose.foundation.gestures.awaitFirstDown
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.Forms
import com.divingos.mobile.data.Record
import com.divingos.mobile.data.RecordStore
import java.io.ByteArrayOutputStream
import java.time.LocalDate
import java.util.UUID

private val DIVE_LINKS = listOf("dive_site_id", "trip_id")

/** The dive as the form shows it: what the diver typed, or else what the computer recorded. */
private fun Dive.formRecord(): Record {
    fun round(v: Double?) = v?.let { Math.round(it * 10) / 10.0 }
    return Record(
        extra.values + mapOf(
            "id" to id,
            "dive_date" to startedAt?.toLocalDate()?.toString(),
            "start_time" to if (hasTime) "%02d:%02d".format(java.util.Locale.ROOT, startedAt!!.hour, startedAt.minute) else null,
            "duration_minutes" to durationMinutes?.toLong(),
            "max_depth" to round(maxDepthM),
            "avg_depth" to round(avgDepthM),
            "water_temp_c" to round(waterTempC),
            "gas_type" to gasType,
            "nitrox_percentage" to oxygenPercent?.toLong(),
            "cylinder_size" to round(cylinderSize),
            "cylinder_unit" to cylinderUnit,
            "start_pressure_bar" to round(startPressureBar),
            "end_pressure_bar" to round(endPressureBar),
            "notes" to notes,
        ),
    )
}

private fun RecordStore.saveDive(old: Dive?, form: Map<String, Any?>, species: Set<Long>, gear: Set<Long>): Long {
    val date = form["dive_date"] as String
    val time = form["start_time"] as String?
    val minutes = (form["duration_minutes"] as Long?)?.toInt()
    val max = form["max_depth"] as Double?
    val avg = form["avg_depth"] as Double?
    require(max == null || avg == null || avg <= max) { "The average depth can't be more than the maximum." }

    val values = (form - setOf("dive_date", "start_time", "duration_minutes", "max_depth", "avg_depth")).toMutableMap()
    val before = old?.formRecord()
    // The computer's own precision (seconds, centimetres) is only replaced when the number was changed.
    if (before == null || before.str("dive_date") != date || before.str("start_time") != time) {
        values["started_at"] = "${date}T${time ?: "00:00"}"
        values["no_time"] = time == null
    }
    if (before == null || before.int("duration_minutes") != minutes) values["duration_s"] = minutes?.times(60)
    if (before == null || before.dbl("max_depth") != max) values["max_depth"] = max
    if (before == null || before.dbl("avg_depth") != avg) values["avg_depth"] = avg
    // A dive from the website can have a site name without a site page; that name stays until a site is picked.
    values["site"] = (form["dive_site_id"] as Long?)?.let { find("dive_sites", it)?.str("name") } ?: old?.site?.takeIf { old.extra.long("dive_site_id") == null }
    if (old == null) values += mapOf("computer" to "", "fingerprint" to "manual-${UUID.randomUUID()}", "imported_at" to System.currentTimeMillis())

    val id = save("dives", old?.id ?: 0, values)
    setDiveSpecies(id, species, date)
    setDiveGear(id, gear)
    return id
}

@Composable
fun DiveEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    class Options(val old: Dive?, val sites: List<Choice>, val trips: List<Choice>, val species: List<Choice>, val gear: List<Choice>, val seen: List<Long>, val used: List<Long>)

    val o = rememberData(vm, id) {
        Options(
            if (id == 0L) null else vm.dive(id),
            sites().map { Choice(it.id, it.str("name").orEmpty(), listOfNotNull(it.str("region"), it.str("country")).joinToString(", ").ifEmpty { null }) },
            query("SELECT * FROM trips ORDER BY start_date DESC").map { Choice(it.id, it.str("name").orEmpty(), it.date("start_date")?.let(::formatShortDate)) },
            species().map { Choice(it.id, it.str("common_name").orEmpty(), it.str("scientific_name")) },
            query("SELECT * FROM equipment ORDER BY status <> 'Active', equipment_type").map {
                Choice(it.id, listOfNotNull(it.str("manufacturer"), it.str("model")).joinToString(" ").ifEmpty { it.str("equipment_type").orEmpty() }, it.str("equipment_type"))
            },
            diveSpecies(id).map { it.id }, diveGear(id).map { it.id },
        )
    }
    val state = rememberFormState("dive_date" to LocalDate.now().toString(), "dive_type" to "Recreational")
    var species by rememberSaveable { mutableStateOf<ArrayList<Long>?>(null) }
    var gear by rememberSaveable { mutableStateOf<ArrayList<Long>?>(null) }
    var pick by remember { mutableStateOf<String?>(null) }
    if (o == null) return
    LaunchedEffect(Unit) {
        if (species == null) species = ArrayList(o.seen)
        if (gear == null) gear = ArrayList(o.used)
    }
    fun link(key: String, value: Long?) { if (value == null) state.links.remove(key) else state.links[key] = value }

    RecordEditScreen(
        vm, "dives", id, if (id == 0L) "Log a dive" else "Edit dive", Forms.DIVE, onBack,
        onSaved = { vm.divesChanged(); onSaved(it) },
        linkKeys = DIVE_LINKS,
        state = state,
        load = { o.old?.formRecord() ?: Record.EMPTY },
        save = { saveDive(o.old, it, species.orEmpty().toSet(), gear.orEmpty().toSet()) },
        before = {
            PickerField("Dive site", o.sites, state.links["dive_site_id"], { link("dive_site_id", it) }, onAdd = { name ->
                var newId = 0L
                vm.write(onDone = { link("dive_site_id", newId) }) { newId = vm.store.siteByName(name)?.id ?: vm.store.save("dive_sites", 0, mapOf("name" to name)) }
            })
            PickerField("Trip", o.trips, state.links["trip_id"], { link("trip_id", it) }, none = "Picked by date")
        },
        extra = {
            SectionCard("Species seen") {
                Names(o.species, species.orEmpty())
                OutlinedButton(onClick = { pick = "species" }, modifier = Modifier.fillMaxWidth()) { Text("Choose species") }
            }
            SectionCard("Gear used") {
                if (o.gear.isEmpty()) Muted("Add your equipment under Gear first.")
                Names(o.gear, gear.orEmpty())
                OutlinedButton(onClick = { pick = "gear" }, enabled = o.gear.isNotEmpty(), modifier = Modifier.fillMaxWidth()) { Text("Choose gear") }
            }
        },
    )
    when (pick) {
        "species" -> ChoiceDialog("Species seen", o.species, species.orEmpty().toSet(), onAdd = { name ->
            pick = null
            var newId = 0L
            vm.write(onDone = { species = ArrayList(species.orEmpty() + newId) }) { newId = vm.store.save("species", 0, mapOf("common_name" to name)) }
        }, onDismiss = { pick = null }) { pick = null; species = ArrayList(it) }
        "gear" -> ChoiceDialog("Gear used", o.gear, gear.orEmpty().toSet(), onDismiss = { pick = null }) { pick = null; gear = ArrayList(it) }
    }
}

@Composable
private fun Names(choices: List<Choice>, ids: List<Long>) {
    val names = choices.filter { it.id in ids }.map { it.label }
    if (names.isNotEmpty()) Text(names.joinToString(", "))
}

// ============================================================ signatures

private val ROLES = linkedMapOf("buddy" to "Buddy", "dive_master" to "Dive master")

/** Buddy and dive master sign on the phone; the website import attaches the signatures to the dive. */
@Composable
fun SignaturesCard(vm: PlannerViewModel, dive: Dive) {
    val signatures = rememberData(vm, dive.id) { signatures(dive.id) }.orEmpty()
    var signing by remember { mutableStateOf<String?>(null) }
    var remove by remember { mutableStateOf<Long?>(null) }
    SectionCard("Signatures") {
        ROLES.forEach { (role, label) ->
            val s = signatures.firstOrNull { it.str("role") == role }
            if (s == null) {
                OutlinedButton(onClick = { signing = role }, modifier = Modifier.fillMaxWidth()) { Text("$label signs") }
            } else {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(s.str("signer_name").orEmpty(), fontWeight = FontWeight.Medium)
                        Muted(label)
                    }
                    IconButton(onClick = { remove = s.id }) { Icon(Icons.Outlined.Delete, "Remove signature") }
                }
                val image = remember(s.id) { (s.values["png"] as? ByteArray)?.let { BitmapFactory.decodeByteArray(it, 0, it.size)?.asImageBitmap() } }
                image?.let { Image(it, "Signature of ${s.str("signer_name")}", Modifier.fillMaxWidth().clip(RoundedCornerShape(8.dp))) }
            }
        }
    }
    signing?.let { role ->
        SignDialog(ROLES.getValue(role), dive.extra.str(role).orEmpty(), onDismiss = { signing = null }) { name, png ->
            signing = null
            vm.write { vm.store.save("dive_signatures", 0, mapOf("dive_id" to dive.id, "role" to role, "signer_name" to name, "png" to png, "signed_at" to System.currentTimeMillis())) }
        }
    }
    remove?.let { id ->
        ConfirmDeleteDialog("Remove this signature?", "They would need to sign again.", onConfirm = { remove = null; vm.write { vm.store.delete("dive_signatures", id) } }, onDismiss = { remove = null })
    }
}

@Composable
private fun SignDialog(role: String, initialName: String, onDismiss: () -> Unit, onSave: (String, ByteArray) -> Unit) {
    var name by remember { mutableStateOf(initialName) }
    // Points as fractions of the pad, so the saved picture doesn't depend on the screen.
    val strokes = remember { mutableStateListOf<List<Offset>>() }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("$role signs") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                TextInput("Name", name, { name = it })
                androidx.compose.foundation.Canvas(
                    Modifier.fillMaxWidth().aspectRatio(PAD_WIDTH / PAD_HEIGHT.toFloat()).clip(RoundedCornerShape(8.dp)).background(Color.White).pointerInput(Unit) {
                        fun at(p: Offset) = Offset((p.x / size.width).coerceIn(0f, 1f), (p.y / size.height).coerceIn(0f, 1f))
                        awaitEachGesture {
                            val down = awaitFirstDown()
                            down.consume()
                            strokes.add(listOf(at(down.position)))
                            while (true) {
                                val change = awaitPointerEvent().changes.firstOrNull { it.id == down.id } ?: break
                                if (!change.pressed) break
                                strokes[strokes.lastIndex] = strokes.last() + at(change.position)
                                change.consume()
                            }
                        }
                    },
                ) {
                    strokes.forEach { points ->
                        val path = Path().apply {
                            moveTo(points[0].x * size.width, points[0].y * size.height)
                            points.forEach { lineTo(it.x * size.width, it.y * size.height) }
                        }
                        drawPath(path, INK, style = Stroke(size.width * STROKE / PAD_WIDTH, cap = StrokeCap.Round, join = StrokeJoin.Round))
                    }
                }
                TextButton(onClick = { strokes.clear() }, enabled = strokes.isNotEmpty()) { Text("Clear") }
            }
        },
        confirmButton = { TextButton(onClick = { onSave(name.trim(), signaturePng(strokes)) }, enabled = name.isNotBlank() && strokes.any { it.size > 2 }) { Text("Save") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

private const val PAD_WIDTH = 600
private const val PAD_HEIGHT = 220
private const val STROKE = 5f
private val INK = Color(0xFF0B1440)

private fun signaturePng(strokes: List<List<Offset>>): ByteArray {
    val bitmap = Bitmap.createBitmap(PAD_WIDTH, PAD_HEIGHT, Bitmap.Config.ARGB_8888)
    val canvas = Canvas(bitmap)
    canvas.drawColor(android.graphics.Color.WHITE)
    val paint = Paint(Paint.ANTI_ALIAS_FLAG).apply {
        color = 0xFF0B1440.toInt()
        style = Paint.Style.STROKE
        strokeWidth = STROKE
        strokeCap = Paint.Cap.ROUND
        strokeJoin = Paint.Join.ROUND
    }
    strokes.forEach { points ->
        val path = android.graphics.Path()
        path.moveTo(points[0].x * PAD_WIDTH, points[0].y * PAD_HEIGHT)
        points.forEach { path.lineTo(it.x * PAD_WIDTH, it.y * PAD_HEIGHT) }
        canvas.drawPath(path, paint)
    }
    return ByteArrayOutputStream().also { bitmap.compress(Bitmap.CompressFormat.PNG, 100, it) }.toByteArray()
}
