package com.divingos.mobile.ui

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CheckCircle
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.EmojiEvents
import androidx.compose.material.icons.outlined.Flag
import androidx.compose.material.icons.outlined.WorkspacePremium
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Field
import com.divingos.mobile.data.FieldType
import com.divingos.mobile.data.Forms
import com.divingos.mobile.data.GoalProgress
import com.divingos.mobile.data.Record
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.temporal.ChronoUnit

private fun now() = LocalDateTime.now().withNano(0).toString()

// ============================================================ bucket list

@Composable
fun BucketList(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val list = rememberData(vm) { bucketList() } ?: return
    if (list.isEmpty()) {
        EmptyState(Icons.Outlined.EmojiEvents, "Nothing on your bucket list", "Wrecks, countries, skills: what do you want to do one day?", "Add to the list") { navigate("bucket-edit/0") }
        return
    }
    ListPage("Add to the list", { navigate("bucket-edit/0") }) {
        items(list, key = { it.id }) { b ->
            val done = b.str("status") == "done"
            RowCard(
                b.str("title").orEmpty(),
                listOfNotNull(b.str("category"), b.str("site_name") ?: b.str("location_text"), b.str("priority")?.takeIf { !done },
                    b.date("target_date")?.takeIf { !done }?.let { "by ${formatShortDate(it)}" }).joinToString(" · "),
                onClick = { navigate("bucket/${b.id}") },
                trailing = {
                    Text(Forms.BUCKET_STATUS[b.str("status")].orEmpty(), style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold,
                        color = if (done) MaterialTheme.colorScheme.tertiary else MaterialTheme.colorScheme.onSurfaceVariant)
                },
            )
        }
    }
}

@Composable
fun BucketDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, navigate: (String) -> Unit) {
    val item = rememberData(vm, id) { bucketList().firstOrNull { it.id == id } }
    val dives = rememberData(vm) { query("SELECT id, number, started_at, COALESCE((SELECT name FROM dive_sites s WHERE s.id = dive_site_id), site) AS site FROM dives ORDER BY started_at DESC") }.orEmpty()
    var confirmDelete by remember { mutableStateOf(false) }
    var markDone by remember { mutableStateOf(false) }
    fun set(values: Map<String, Any?>) = vm.write { vm.store.save("bucket_list_items", id, values) }

    BackScaffold(item?.str("title") ?: "Bucket list", onBack, actions = {
        IconButton(onClick = { navigate("bucket-edit/$id") }) { Icon(Icons.Outlined.Edit, "Edit") }
        IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete") }
    }) {
        if (item == null) return@BackScaffold
        val status = item.str("status")
        SectionCard(null) {
            LabelValue("Status", Forms.BUCKET_STATUS[status])
            RecordDetails(Forms.BUCKET.drop(1), item, vm.currency)
            LabelValue("Dive site", item.str("site_name"))
            if (status == "done") LabelValue("Done", listOfNotNull(formatShortDate(item.date("achieved_at")), item.int("dive_number")?.let { "on dive #$it" }).joinToString(" "))
        }
        when (status) {
            "done" -> OutlinedButton(onClick = { set(mapOf("status" to "not_started", "achieved_at" to null, "linked_dive_id" to null)) }, modifier = Modifier.fillMaxWidth()) { Text("Not done after all") }
            else -> {
                Button(onClick = { markDone = true }, modifier = Modifier.fillMaxWidth()) { Text("Mark as done") }
                if (status == "planned") OutlinedButton(onClick = { set(mapOf("status" to "not_started")) }, modifier = Modifier.fillMaxWidth()) { Text("Not planned any more") }
                else OutlinedButton(onClick = { set(mapOf("status" to "planned")) }, modifier = Modifier.fillMaxWidth()) { Text("Mark as planned") }
            }
        }
    }
    if (markDone) {
        var dive by remember { mutableStateOf<Long?>(null) }
        AlertDialog(
            onDismissRequest = { markDone = false },
            title = { Text("Done!") },
            text = { PickerField("Which dive? (optional)", dives.map { Choice(it.id, "#${it.int("number")} ${formatShortDate(it.date("started_at"))}", it.str("site")) }, dive, { dive = it }, none = "No dive") },
            confirmButton = {
                TextButton(onClick = {
                    markDone = false
                    set(mapOf("status" to "done", "achieved_at" to now(), "linked_dive_id" to dive))
                }) { Text("Save") }
            },
            dismissButton = { TextButton(onClick = { markDone = false }) { Text("Cancel") } },
        )
    }
    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this from your bucket list?", "This can't be undone.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = onBack) { vm.store.delete("bucket_list_items", id) }
        }, onDismiss = { confirmDelete = false })
    }
}

@Composable
fun BucketEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    val sites = rememberData(vm) { sites() }.orEmpty()
    RecordEditScreen(
        vm, "bucket_list_items", id, if (id == 0L) "Add to the bucket list" else "Edit", Forms.BUCKET, onBack, onSaved,
        linkKeys = listOf("linked_dive_site_id"),
        extra = { state ->
            PickerField("Dive site", sites.map { Choice(it.id, it.str("name").orEmpty(), it.str("country")) }, state.links["linked_dive_site_id"],
                { v -> if (v == null) state.links.remove("linked_dive_site_id") else state.links["linked_dive_site_id"] = v })
        },
    )
}

// ============================================================ certifications

/** Same tiers as the website. */
fun expiryStatus(expiry: LocalDate?): String {
    val days = expiry?.let { ChronoUnit.DAYS.between(LocalDate.now(), it) } ?: return "No expiry"
    return if (days < 0) "Expired" else if (days <= Forms.EXPIRING_SOON_DAYS) "Expiring soon" else "Valid"
}

@Composable
private fun ExpiryText(status: String) = Text(
    status, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold,
    color = when (status) {
        "Expired" -> MaterialTheme.colorScheme.error
        "Expiring soon" -> MaterialTheme.colorScheme.secondary
        else -> MaterialTheme.colorScheme.onSurfaceVariant
    },
)

@Composable
fun CertificationList(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val list = rememberData(vm) { certifications() } ?: return
    if (list.isEmpty()) {
        EmptyState(Icons.Outlined.WorkspacePremium, "No certifications yet", "Keep your card numbers, instructors and expiry dates with you.", "Add a certification") { navigate("cert-edit/0") }
        return
    }
    ListPage("Add a certification", { navigate("cert-edit/0") }) {
        items(list, key = { it.id }) { c ->
            RowCard(
                c.str("name").orEmpty(),
                listOfNotNull(c.str("agency"), c.str("certification_number"), c.date("issue_date")?.let { formatShortDate(it) }).joinToString(" · "),
                onClick = { navigate("cert/${c.id}") },
                trailing = { ExpiryText(expiryStatus(c.date("expiry_date"))) },
            )
        }
    }
}

@Composable
fun CertificationDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, navigate: (String) -> Unit) {
    val cert = rememberData(vm, id) { find("certifications", id) }
    val all = rememberData(vm) { certifications() }.orEmpty()
    var confirmDelete by remember { mutableStateOf(false) }
    BackScaffold(cert?.str("name") ?: "Certification", onBack, actions = {
        IconButton(onClick = { navigate("cert-edit/$id") }) { Icon(Icons.Outlined.Edit, "Edit") }
        IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete") }
    }) {
        if (cert == null) return@BackScaffold
        SectionCard(null) {
            ExpiryText(expiryStatus(cert.date("expiry_date")))
            RecordDetails(Forms.CERTIFICATION.drop(1), cert, vm.currency)
        }
        val previous = all.firstOrNull { it.id == cert.long("previous_certification_id") }
        val next = all.filter { it.long("previous_certification_id") == id }
        if (previous != null || next.isNotEmpty()) {
            SectionCard("Progression") {
                previous?.let { p -> TextButton(onClick = { navigate("cert/${p.id}") }) { Text("Builds on ${p.str("name")}") } }
                next.forEach { n -> TextButton(onClick = { navigate("cert/${n.id}") }) { Text("Led to ${n.str("name")}") } }
            }
        }
    }
    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this certification?", "This can't be undone.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = onBack) { vm.store.delete("certifications", id) }
        }, onDismiss = { confirmDelete = false })
    }
}

@Composable
fun CertificationEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    val others = rememberData(vm) { certifications().filter { it.id != id } }.orEmpty()
    RecordEditScreen(
        vm, "certifications", id, if (id == 0L) "Add a certification" else "Edit certification", Forms.CERTIFICATION, onBack, onSaved,
        linkKeys = listOf("previous_certification_id"),
        save = { values ->
            val issued = values["issue_date"] as String?
            val expires = values["expiry_date"] as String?
            require(issued == null || expires == null || expires >= issued) { "The expiry date can't be before the issue date." }
            save("certifications", id, values)
        },
        extra = { state ->
            PickerField("Builds on", others.map { Choice(it.id, it.str("name").orEmpty(), it.str("agency")) }, state.links["previous_certification_id"],
                { v -> if (v == null) state.links.remove("previous_certification_id") else state.links["previous_certification_id"] = v }, none = "Nothing")
        },
    )
}

// ============================================================ goals

@Composable
fun GoalList(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val goals = rememberData(vm) { goals() } ?: return
    val certs = rememberData(vm) { certifications() }.orEmpty()
    var open by remember { mutableStateOf<GoalProgress?>(null) }
    if (goals.isEmpty()) {
        EmptyState(Icons.Outlined.Flag, "No goals yet", "Aim for 100 dives, five sharks or your next certification. Progress is counted from your log.", "Set a goal") { navigate("goal-new") }
        return
    }
    ListPage("Set a goal", { navigate("goal-new") }) {
        items(goals, key = { "${it.isSpeciesGoal}-${it.goal.id}" }) { g ->
            RowCard(g.goal.str("title").orEmpty(), goalKind(g), onClick = { open = g }, trailing = {
                if (g.achieved) Icon(Icons.Outlined.CheckCircle, "Achieved", tint = MaterialTheme.colorScheme.tertiary)
            }) {
                if (g.abandoned) {
                    Muted("Given up")
                } else {
                    LinearProgressIndicator(progress = { g.fraction }, modifier = Modifier.fillMaxWidth())
                    Muted(
                        when {
                            g.achieved -> listOfNotNull("Achieved", g.completedOn?.let { day -> runCatching { formatShortDate(LocalDate.parse(day.take(10))) }.getOrNull() }).joinToString(" ")
                            else -> "${g.current} of ${g.target}" + (g.goal.date("target_date")?.let { " · by ${formatShortDate(it)}" } ?: "")
                        },
                    )
                }
            }
        }
    }
    open?.let { g ->
        val table = if (g.isSpeciesGoal) "species_goals" else "goals"
        fun change(values: Map<String, Any?>) {
            open = null
            vm.write { vm.store.save(table, g.goal.id, values) }
        }
        AlertDialog(
            onDismissRequest = { open = null },
            title = { Text(g.goal.str("title").orEmpty()) },
            text = {
                androidx.compose.foundation.layout.Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Muted("${goalKind(g)} · ${g.current} of ${g.target}")
                    g.goal.str("notes")?.let { Text(it) }
                    if (!g.isSpeciesGoal && g.goal.str("goal_type") == "certification") {
                        PickerField("Certification", certs.map { Choice(it.id, it.str("name").orEmpty(), it.str("agency")) }, g.goal.long("related_certification_id"),
                            { change(mapOf("related_certification_id" to it)) }, none = "Not earned yet")
                    }
                    if (!g.isSpeciesGoal && g.goal.str("goal_type") == "custom") {
                        Button(onClick = { change(mapOf("completed_at" to if (g.achieved) null else now())) }, modifier = Modifier.fillMaxWidth()) { Text(if (g.achieved) "Not achieved after all" else "Mark as achieved") }
                    }
                    OutlinedButton(onClick = { change(mapOf("status" to if (g.abandoned) "active" else "abandoned")) }, modifier = Modifier.fillMaxWidth()) { Text(if (g.abandoned) "Pick it up again" else "Give up on this") }
                }
            },
            confirmButton = { TextButton(onClick = { open = null }) { Text("Close") } },
            dismissButton = { TextButton(onClick = { open = null; vm.write { vm.store.delete(table, g.goal.id) } }) { Text("Delete") } },
        )
    }
}

private fun goalKind(g: GoalProgress): String = when {
    g.isSpeciesGoal -> listOfNotNull("Species seen", g.goal.str("category_filter")).joinToString(" · ")
    g.goal.str("goal_type") == "dive_type_count" -> "${g.goal.str("dive_type_filter")} dives"
    else -> Forms.GOAL_TYPES[g.goal.str("goal_type")].orEmpty()
}

@Composable
fun GoalNewScreen(vm: PlannerViewModel, onBack: () -> Unit, onSaved: () -> Unit) {
    val certs = rememberData(vm) { certifications() }.orEmpty()
    val state = rememberFormState("goal_type" to "dive_count")
    val type = state.text["goal_type"] ?: "dive_count"
    val fields = listOfNotNull(
        Field("goal_type", "What kind of goal?", FieldType.CHOICE, Forms.GOAL_TYPES.keys.toList(), display = { Forms.GOAL_TYPES[it] ?: it }),
        Field("title", "Goal", required = true),
        if (type == "dive_type_count") Field("dive_type_filter", "Dive type", FieldType.CHOICE, Forms.DIVE_TYPES) else null,
        if (type == "species_count") Field("category_filter", "Category", FieldType.CHOICE, Forms.SPECIES_CATEGORIES, blank = "Any") else null,
        if (type in listOf("dive_count", "dive_type_count", "trip_count", "species_count")) Field("target_count", "How many?", FieldType.WHOLE, required = true, min = 1.0, max = 100000.0) else null,
        Field("target_date", "Target date", FieldType.DATE),
        if (type != "species_count") Field("notes", "Notes", FieldType.LONG) else null,
    )
    RecordEditScreen(
        vm, "goals", 0, "Set a goal", fields, onBack, { onSaved() }, state = state,
        linkKeys = if (type == "certification") listOf("related_certification_id") else emptyList(),
        save = { values -> if (type == "species_count") save("species_goals", 0, values - "goal_type") else save("goals", 0, values) },
        extra = {
            if (type == "certification") {
                PickerField("Certification", certs.map { c: Record -> Choice(c.id, c.str("name").orEmpty(), c.str("agency")) }, state.links["related_certification_id"],
                    { v -> if (v == null) state.links.remove("related_certification_id") else state.links["related_certification_id"] = v }, none = "Not earned yet")
                Muted("It counts as achieved once you have added the certification and chosen it, here or by tapping the goal later.")
            }
        },
    )
}

@Composable
internal fun TileRow(vararg tiles: Pair<String, String>) {
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) { tiles.forEach { (label, value) -> StatTile(label, value, Modifier.weight(1f)) } }
}
