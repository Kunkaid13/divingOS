package com.divingos.mobile.ui

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.divingos.mobile.data.Dive
import com.divingos.mobile.data.RecordStore
import kotlin.math.abs
import kotlin.math.ceil
import kotlin.math.floor

/** The website's statistics page, worked out from the log on the phone. */
private class Stats(
    val dives: List<Dive>, val sites: Int, val countries: Int, val speciesSeen: Int, val perSite: List<Pair<String, Int>>,
    val gear: List<Pair<String, Int>>, val costPerDive: Double?, val certs: Map<String, Int>, val goals: Triple<Int, Int, Int>,
)

private fun RecordStore.stats(dives: List<Dive>): Stats {
    val trips = query(
        """SELECT t.id, t.start_date, COALESCE(t.end_date, t.start_date) AS end_date, (SELECT SUM(amount) FROM trip_costs c WHERE c.trip_id = t.id) AS cost
           FROM trips t WHERE EXISTS (SELECT 1 FROM trip_costs c WHERE c.trip_id = t.id)""",
    )
    // Only dives on a trip with costs count: the price of the others isn't known.
    val costed = trips.map { t ->
        val from = t.str("start_date")
        val to = t.str("end_date")
        (t.dbl("cost") ?: 0.0) to dives.count { d ->
            val day = d.startedAt?.toLocalDate()?.toString()
            d.extra.long("trip_id")?.let { it == t.id } ?: (from != null && to != null && day != null && day in from..to)
        }
    }.filter { it.second > 0 }
    val certs = certifications().groupingBy { expiryStatus(it.date("expiry_date")) }.eachCount()
    val goals = goals()
    return Stats(
        dives,
        dives.mapNotNull { it.extra.long("dive_site_id") }.distinct().size,
        count("SELECT COUNT(DISTINCT LOWER(s.country)) FROM dives d JOIN dive_sites s ON s.id = d.dive_site_id WHERE s.country IS NOT NULL"),
        count("SELECT COUNT(DISTINCT species_id) FROM species_encounters"),
        dives.groupingBy { it.site ?: "No site set" }.eachCount().toList().sortedByDescending { it.second }.take(10),
        query(
            """SELECT e.*, COUNT(*) AS n FROM dive_equipment de JOIN equipment e ON e.id = de.equipment_id GROUP BY e.id ORDER BY n DESC LIMIT 10""",
        ).map { e -> (listOfNotNull(e.str("manufacturer"), e.str("model")).joinToString(" ").ifEmpty { e.str("equipment_type").orEmpty() }) to (e.int("n") ?: 0) },
        costed.sumOf { it.second }.takeIf { it > 0 }?.let { n -> costed.sumOf { it.first } / n },
        certs,
        Triple(goals.count { it.achieved }, goals.count { !it.achieved && !it.abandoned }, goals.count { it.abandoned && !it.achieved }),
    )
}

@Composable
fun StatisticsPage(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val s = rememberData(vm) { stats(vm.allDives()) } ?: return
    val minutes = s.dives.sumOf { (it.durationS ?: 0).toLong() } / 60
    val depths = s.dives.mapNotNull { it.avgDepthM }
    val longest = s.dives.filter { it.durationS != null }.maxByOrNull { it.durationS!! }
    val deepest = s.dives.filter { it.maxDepthM != null }.maxByOrNull { it.maxDepthM!! }
    ListPage(null, {}) {
        item { TileRow("Dives" to s.dives.size.toString(), "Bottom time" to "${minutes / 60} h ${minutes % 60} m", "Average depth" to formatDepth(depths.takeIf { it.isNotEmpty() }?.average())) }
        item { TileRow("Sites" to s.sites.toString(), "Countries" to s.countries.toString(), "Species" to s.speciesSeen.toString()) }
        if (longest != null || deepest != null) {
            item {
                SectionCard("Records") {
                    deepest?.let { RowCard("Deepest: ${formatDepth(it.maxDepthM)}", "Dive #${it.number} · ${formatShortDate(it.startedAt?.toLocalDate())}", { navigate("dive/${it.id}") }) }
                    longest?.let { RowCard("Longest: ${formatDuration(it.durationS)}", "Dive #${it.number} · ${formatShortDate(it.startedAt?.toLocalDate())}", { navigate("dive/${it.id}") }) }
                }
            }
        }
        val years = s.dives.mapNotNull { it.startedAt?.year }.groupingBy { it }.eachCount()
        if (years.isNotEmpty()) {
            // Years without a dive are shown too, or a gap would look like an unbroken run.
            item { SectionCard("Dives per year") { Bars((years.keys.max() downTo years.keys.min()).map { it.toString() to (years[it] ?: 0) }) } }
            item { SectionCard("Most-dived sites") { Bars(s.perSite) } }
        }
        if (s.gear.isNotEmpty()) item { SectionCard("Most-used gear") { Bars(s.gear) } }
        val sac = s.dives.reversed().mapNotNull { d -> d.sacLpm?.let { d to it } }
        item {
            SectionCard("Air use (SAC, litres a minute at the surface)") {
                if (sac.size < 2) Muted("Needs at least two dives with cylinder size in litres, start and end pressure, average depth and duration.")
                else SacChart(sac)
            }
        }
        item {
            SectionCard("Cost and progress") {
                LabelValue("Average cost per dive", s.costPerDive?.let { formatMoney(it, vm.currency) } ?: "Log spending on a trip to see this")
                LabelValue("Certifications", s.certs.entries.joinToString(" · ") { "${it.value} ${it.key.lowercase()}" }.ifEmpty { "None yet" })
                LabelValue("Goals", "${s.goals.first} achieved · ${s.goals.second} in progress · ${s.goals.third} given up")
            }
        }
    }
}

/** One measure, one colour; each bar carries its own value, so there is no axis to read across to. */
@Composable
private fun Bars(rows: List<Pair<String, Int>>) {
    val max = rows.maxOf { it.second }.coerceAtLeast(1)
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        rows.forEach { (label, value) ->
            Column(verticalArrangement = Arrangement.spacedBy(3.dp)) {
                Row {
                    Text(label, Modifier.weight(1f), style = MaterialTheme.typography.bodySmall, maxLines = 1, overflow = TextOverflow.Ellipsis)
                    Text(value.toString(), style = MaterialTheme.typography.labelMedium)
                }
                if (value > 0) {
                    Box(Modifier.fillMaxWidth(value / max.toFloat()).height(8.dp).background(MaterialTheme.colorScheme.primary, RoundedCornerShape(topEnd = 4.dp, bottomEnd = 4.dp)))
                }
            }
        }
    }
}

/** Oldest dive on the left. Tap near a point to read that dive. */
@Composable
private fun SacChart(points: List<Pair<Dive, Double>>) {
    var selected by remember(points) { mutableStateOf(points.lastIndex) }
    val line = MaterialTheme.colorScheme.primary
    val grid = MaterialTheme.colorScheme.outline
    val surface = MaterialTheme.colorScheme.surface
    val measurer = rememberTextMeasurer()
    val style = TextStyle(fontSize = 10.sp, color = MaterialTheme.colorScheme.onSurfaceVariant)
    val low = floor(points.minOf { it.second } / 5) * 5
    val high = ceil(points.maxOf { it.second } / 5) * 5 + if (points.all { it.second == low }) 5.0 else 0.0
    val (dive, value) = points[selected.coerceIn(points.indices)]
    Text("%.1f L/min".format(value), style = MaterialTheme.typography.titleMedium)
    Muted("Dive #${dive.number} · ${formatShortDate(dive.startedAt?.toLocalDate())} · average ${"%.1f".format(points.map { it.second }.average())} L/min")
    Canvas(
        Modifier.fillMaxWidth().height(160.dp).pointerInput(points) {
            detectTapGestures { p ->
                val left = 30.dp.toPx()
                val w = size.width - left - 8.dp.toPx()
                selected = points.indices.minBy { abs(left + it / points.lastIndex.toFloat() * w - p.x) }
            }
        },
    ) {
        val left = 30.dp.toPx()
        val top = 8.dp.toPx()
        val w = size.width - left - 8.dp.toPx()
        val h = size.height - top * 2
        fun at(i: Int) = Offset(left + i / points.lastIndex.toFloat() * w, top + ((high - points[i].second) / (high - low) * h).toFloat())
        for (v in listOf(low, (low + high) / 2, high)) {
            val y = top + ((high - v) / (high - low) * h).toFloat()
            drawLine(grid, Offset(left, y), Offset(left + w, y), 1f)
            val text = measurer.measure(FormState.number(v), style)
            drawText(text, topLeft = Offset(left - text.size.width - 6.dp.toPx(), y - text.size.height / 2f))
        }
        val path = Path().apply { points.indices.forEach { i -> at(i).let { if (i == 0) moveTo(it.x, it.y) else lineTo(it.x, it.y) } } }
        drawPath(path, line, style = Stroke(2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round))
        val mark = at(selected.coerceIn(points.indices))
        drawCircle(surface, 7.dp.toPx(), mark)
        drawCircle(line, 5.dp.toPx(), mark)
    }
}
