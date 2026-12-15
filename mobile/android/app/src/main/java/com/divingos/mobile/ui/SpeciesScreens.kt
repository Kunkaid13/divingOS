package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Bookmark
import androidx.compose.material.icons.outlined.BookmarkBorder
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Forms
import com.divingos.mobile.data.Record
import java.time.LocalDate

/** The website's four collection statuses, worked out from your sightings. */
fun speciesStatus(s: Record): String {
    val seen = s.int("encounter_count") ?: 0
    return when {
        seen >= Forms.FREQUENTLY_SEEN -> "Frequently seen"
        seen > 0 -> "Seen"
        s.bool("is_wanted") -> "Wanted"
        else -> "Not seen"
    }
}

@Composable
private fun StatusText(status: String) = Text(
    status, style = MaterialTheme.typography.labelMedium, fontWeight = FontWeight.Bold,
    color = when (status) {
        "Wanted" -> MaterialTheme.colorScheme.secondary
        "Not seen" -> MaterialTheme.colorScheme.onSurfaceVariant
        else -> MaterialTheme.colorScheme.tertiary
    },
)

@Composable
fun SpeciesList(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val all = rememberData(vm) { species() } ?: return
    var search by rememberSaveable { mutableStateOf("") }
    var status by rememberSaveable { mutableStateOf("All") }
    var category by rememberSaveable { mutableStateOf("") }
    val needle = search.trim()
    val shown = all.filter { s ->
        (status == "All" || speciesStatus(s) == status || (status == "Seen" && speciesStatus(s) == "Frequently seen")) &&
            (category.isEmpty() || s.str("category") == category) &&
            (needle.isEmpty() || listOf("common_name", "scientific_name", "aliases").any { s.str(it)?.contains(needle, true) == true })
    }
    val seen = all.count { (it.int("encounter_count") ?: 0) > 0 }

    ListPage("Add a species", { navigate("species-edit/0") }) {
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StatTile("Seen", "$seen of ${all.size}", Modifier.weight(1f))
                StatTile("Wanted", all.count { speciesStatus(it) == "Wanted" }.toString(), Modifier.weight(1f))
            }
        }
        item { OutlinedTextField(search, { search = it }, label = { Text("Search species") }, singleLine = true, modifier = Modifier.fillMaxWidth()) }
        item {
            Row(Modifier.horizontalScroll(rememberScrollState()), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                listOf("All", "Wanted", "Seen", "Not seen").forEach { FilterChip(selected = status == it, onClick = { status = it }, label = { Text(it) }) }
            }
        }
        item { Dropdown("Category", category, listOf("") + Forms.SPECIES_CATEGORIES, { category = it }, display = { it.ifEmpty { "All categories" } }) }
        if (shown.isEmpty()) item { Muted("No species match.") }
        items(shown, key = { it.id }) { s ->
            RowCard(
                s.str("common_name").orEmpty(),
                listOfNotNull(s.str("scientific_name"), s.str("category"), if (s.bool("is_group")) "Group" else null).joinToString(" · "),
                onClick = { navigate("species/${s.id}") },
                trailing = { StatusText(speciesStatus(s)) },
            )
        }
    }
}

private class SpeciesDetail(
    val species: Record, val parent: Record?, val members: List<Record>, val sightings: List<Record>, val sites: List<Record>, val allSites: List<Choice>,
)

@Composable
fun SpeciesDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, navigate: (String) -> Unit) {
    val d = rememberData(vm, id) {
        speciesById(id)?.let { s ->
            SpeciesDetail(
                s, s.long("parent_species_id")?.let { find("species", it) },
                query("SELECT * FROM species WHERE parent_species_id = ? ORDER BY common_name", id),
                sightings(id),
                query("SELECT s.*, l.likelihood FROM dive_site_species l JOIN dive_sites s ON s.id = l.dive_site_id WHERE l.species_id = ? ORDER BY s.name", id),
                sites().map { Choice(it.id, it.str("name").orEmpty(), it.str("country")) },
            )
        }
    }
    var confirmDelete by remember { mutableStateOf(false) }
    var addSighting by remember { mutableStateOf(false) }
    var deleteSighting by remember { mutableStateOf<Long?>(null) }
    val s = d?.species

    BackScaffold(s?.str("common_name") ?: "Species", onBack, actions = {
        if (s != null) {
            val wanted = s.bool("is_wanted")
            IconButton(onClick = { vm.write { vm.store.save("species", id, mapOf("is_wanted" to !wanted)) } }) {
                Icon(if (wanted) Icons.Outlined.Bookmark else Icons.Outlined.BookmarkBorder, if (wanted) "Remove from wanted" else "I want to see this",
                    tint = if (wanted) MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.onSurface)
            }
            if (!s.bool("is_catalogue")) {
                IconButton(onClick = { navigate("species-edit/$id") }) { Icon(Icons.Outlined.Edit, "Edit") }
                IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete") }
            }
        }
    }) {
        if (s == null) return@BackScaffold
        SectionCard(null) {
            StatusText(speciesStatus(s))
            s.str("scientific_name")?.let { Text(it, fontStyle = FontStyle.Italic) }
            d.parent?.let { p -> TextButton(onClick = { navigate("species/${p.id}") }) { Text("Part of ${p.str("common_name")}") } }
            val rest = Forms.SPECIES.filter { it.key !in setOf("common_name", "scientific_name", "is_group", "depth_range_min_m", "depth_range_max_m") }
            RecordDetails(rest, s, vm.currency)
            val min = s.dbl("depth_range_min_m")
            val max = s.dbl("depth_range_max_m")
            if (min != null || max != null) LabelValue("Depth", listOfNotNull(min, max).joinToString("–") { FormState.number(it) } + " m")
            if (!hasAny(rest, s)) Muted("No details yet.")
        }
        if (d.members.isNotEmpty()) {
            SectionCard("In this group") {
                d.members.forEach { m -> Text(m.str("common_name").orEmpty(), Modifier.fillMaxWidth().clickable { navigate("species/${m.id}") }.padding(vertical = 6.dp)) }
            }
        }
        SectionCard("Sightings") {
            if (d.sightings.isEmpty()) Muted("Not seen yet. You can also tick it on a dive.")
            d.sightings.forEach { e ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f).let { m -> e.long("dive_id")?.let { dive -> m.clickable { navigate("dive/$dive") } } ?: m }) {
                        Text(formatShortDate(e.date("encounter_date")), fontWeight = FontWeight.Medium)
                        Muted(listOfNotNull(e.int("dive_number")?.let { "Dive #$it" }, e.str("place"), e.str("notes")).joinToString(" · "))
                    }
                    IconButton(onClick = { deleteSighting = e.id }) { Icon(Icons.Outlined.Delete, "Delete sighting", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
            OutlinedButton(onClick = { addSighting = true }, modifier = Modifier.fillMaxWidth()) { Text("Log a sighting") }
        }
        if (d.sites.isNotEmpty()) {
            SectionCard("Where to see it") {
                d.sites.forEach { site ->
                    Row(Modifier.fillMaxWidth().clickable { navigate("site/${site.id}") }.padding(vertical = 6.dp)) {
                        Text(site.str("name").orEmpty(), Modifier.weight(1f))
                        Text(site.str("likelihood").orEmpty(), color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            }
        }
        NotesCard("My notes", id, s.str("tracking_notes")) { text -> vm.write { vm.store.save("species", id, mapOf("tracking_notes" to text)) } }
    }

    if (addSighting && d != null) SightingDialog(vm, id, d.allSites) { addSighting = false }
    deleteSighting?.let { eid ->
        ConfirmDeleteDialog("Delete this sighting?", "This can't be undone.", onConfirm = {
            deleteSighting = null
            vm.write { vm.store.delete("species_encounters", eid) }
        }, onDismiss = { deleteSighting = null })
    }
    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this species?", "Its sightings and links to dive sites are deleted too.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = onBack) { vm.store.delete("species", id) }
        }, onDismiss = { confirmDelete = false })
    }
}

@Composable
private fun SightingDialog(vm: PlannerViewModel, speciesId: Long, sites: List<Choice>, onDismiss: () -> Unit) {
    var site by remember { mutableStateOf<Long?>(null) }
    val state = rememberFormState("encounter_date" to LocalDate.now().toString())
    var error by remember { mutableStateOf<String?>(null) }
    androidx.compose.material3.AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Log a sighting") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Forms.SIGHTING.forEach { FormInput(it, state, vm.currency) }
                PickerField("Dive site", sites, site, { site = it })
                Muted("Seen on a logged dive? Open the dive and tick it there instead.")
                error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            TextButton(onClick = {
                try {
                    val values = state.read(Forms.SIGHTING) + mapOf("species_id" to speciesId, "dive_site_id" to site)
                    vm.write(onError = { error = it }, onDone = onDismiss) { vm.store.save("species_encounters", 0, values) }
                } catch (e: IllegalArgumentException) {
                    error = e.message
                }
            }) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@Composable
fun NotesCard(title: String, key: Any, saved: String?, onSave: (String) -> Unit) {
    var text by rememberSaveable(key, saved) { mutableStateOf(saved.orEmpty()) }
    SectionCard(title) {
        OutlinedTextField(text, { text = it }, minLines = 2, modifier = Modifier.fillMaxWidth())
        if (text != saved.orEmpty()) TextButton(onClick = { onSave(text) }, modifier = Modifier.align(Alignment.End)) { Text("Save notes") }
    }
}

@Composable
fun SpeciesEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    val groups = rememberData(vm) { query("SELECT id, common_name FROM species WHERE is_group = 1 AND id <> ? ORDER BY common_name", id) }.orEmpty()
    RecordEditScreen(
        vm, "species", id, if (id == 0L) "Add a species" else "Edit species", Forms.SPECIES, onBack, onSaved,
        linkKeys = listOf("parent_species_id"),
        save = { values ->
            val min = values["depth_range_min_m"] as Double?
            val max = values["depth_range_max_m"] as Double?
            require(min == null || max == null || min <= max) { "The shallowest depth can't be more than the deepest." }
            val same = speciesByName(values["common_name"] as String)
            require(same == null || same.id == id) { "${same?.str("common_name")} is already in your list." }
            save("species", id, values)
        },
        extra = { state ->
            PickerField("Part of a group", groups.map { Choice(it.id, it.str("common_name").orEmpty()) }, state.links["parent_species_id"],
                { v -> if (v == null) state.links.remove("parent_species_id") else state.links["parent_species_id"] = v }, none = "None")
        },
    )
}
