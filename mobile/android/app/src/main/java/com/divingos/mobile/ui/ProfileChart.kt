package com.divingos.mobile.ui

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.background
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.text.TextStyle
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.divingos.mobile.data.Sample
import kotlin.math.ceil

/** Depth profile (filled, depth increasing downwards) with water temperature on the same time axis. */
@Composable
fun ProfileChart(samples: List<Sample>, modifier: Modifier = Modifier) {
    val points = samples.filter { it.depthM != null }
    if (points.size < 2) {
        Text("This dive has no depth profile.", color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = modifier)
        return
    }
    val depthColor = MaterialTheme.colorScheme.primary
    val tempColor = MaterialTheme.colorScheme.secondary
    val gridColor = MaterialTheme.colorScheme.outline
    val labelColor = MaterialTheme.colorScheme.onSurfaceVariant
    val measurer = rememberTextMeasurer()
    val labelStyle = TextStyle(fontSize = 10.sp, color = labelColor)

    val maxTime = points.last().timeS.coerceAtLeast(1.0)
    val maxDepth = points.maxOf { it.depthM!! }
    val depthStep = when {
        maxDepth > 40 -> 10.0
        maxDepth > 15 -> 5.0
        else -> 2.0
    }
    val depthAxis = ceil(maxDepth / depthStep).coerceAtLeast(1.0) * depthStep
    val temps = samples.filter { it.tempC != null }
    val tMin = temps.minOfOrNull { it.tempC!! }
    val tMax = temps.maxOfOrNull { it.tempC!! }
    val events = samples.filter { it.events.isNotEmpty() && it.depthM != null }

    Column(modifier) {
        Canvas(Modifier.fillMaxWidth().height(220.dp)) {
            val left = 34.dp.toPx()
            val bottom = 18.dp.toPx()
            val w = size.width - left - 4.dp.toPx()
            val h = size.height - bottom - 4.dp.toPx()
            fun x(t: Double) = left + (t / maxTime * w).toFloat()
            fun y(d: Double) = 4.dp.toPx() + (d / depthAxis * h).toFloat()

            // Depth grid + labels.
            var d = 0.0
            while (d <= depthAxis + 0.001) {
                drawLine(gridColor, Offset(left, y(d)), Offset(left + w, y(d)), strokeWidth = 1f)
                val text = measurer.measure("${d.toInt()} m", labelStyle)
                drawText(text, topLeft = Offset(left - text.size.width - 4.dp.toPx(), y(d) - text.size.height / 2f))
                d += depthStep
            }
            // Time labels every ~10 minutes.
            val minuteStep = when {
                maxTime > 90 * 60 -> 20
                maxTime > 40 * 60 -> 10
                else -> 5
            }
            var minute = 0
            while (minute * 60 <= maxTime) {
                val text = measurer.measure("$minute'", labelStyle)
                drawText(text, topLeft = Offset(x(minute * 60.0) - text.size.width / 2f, size.height - text.size.height))
                minute += minuteStep
            }

            val line = Path()
            val fill = Path().apply { moveTo(x(points.first().timeS), y(0.0)) }
            points.forEachIndexed { i, s ->
                val px = x(s.timeS)
                val py = y(s.depthM!!)
                if (i == 0) line.moveTo(px, py) else line.lineTo(px, py)
                fill.lineTo(px, py)
            }
            fill.lineTo(x(points.last().timeS), y(0.0))
            fill.close()
            drawPath(fill, Brush.verticalGradient(listOf(depthColor.copy(alpha = 0.35f), depthColor.copy(alpha = 0.05f))))
            drawPath(line, depthColor, style = Stroke(width = 2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round))

            // Temperature, scaled into the top third so it doesn't hide the profile.
            if (tMin != null && tMax != null && temps.size >= 2) {
                val span = (tMax - tMin).coerceAtLeast(1.0)
                val tempPath = Path()
                temps.forEachIndexed { i, s ->
                    val py = 4.dp.toPx() + ((tMax - s.tempC!!) / span * h * 0.3).toFloat()
                    if (i == 0) tempPath.moveTo(x(s.timeS), py) else tempPath.lineTo(x(s.timeS), py)
                }
                drawPath(tempPath, tempColor, style = Stroke(width = 1.5.dp.toPx(), cap = StrokeCap.Round))
            }

            events.forEach { s ->
                drawCircle(Color(0xFFB23A2E), radius = 3.5.dp.toPx(), center = Offset(x(s.timeS), y(s.depthM!!)))
            }
        }
        Spacer(Modifier.height(6.dp))
        Row(verticalAlignment = Alignment.CenterVertically) {
            Legend(depthColor, "Depth")
            if (tMin != null) {
                Spacer(Modifier.width(14.dp))
                Legend(tempColor, "Temperature ${formatTemp(tMin)}–${formatTemp(tMax)}")
            }
            if (events.isNotEmpty()) {
                Spacer(Modifier.width(14.dp))
                Legend(Color(0xFFB23A2E), "Alarms/events")
            }
        }
    }
}

@Composable
private fun Legend(color: Color, label: String) {
    Row(verticalAlignment = Alignment.CenterVertically) {
        Spacer(Modifier.size(10.dp).background(color, CircleShape))
        Spacer(Modifier.width(4.dp))
        Text(label, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}
