package com.divingos.mobile.ui

import android.content.Intent
import android.net.Uri
import android.widget.Toast
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.Place
import androidx.compose.material.icons.outlined.Star
import androidx.compose.material.icons.outlined.StarBorder
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Forms
import com.divingos.mobile.data.Record

@Composable
fun SiteList(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val sites = rememberData(vm) { sites() } ?: return
    if (sites.isEmpty()) {
        EmptyState(Icons.Outlined.Place, "No dive sites yet", "Add the places you dive, with their depth, hazards and marine life.", "Add a site") { navigate("site-edit/0") }
        return
    }
    ListPage("Add a site", { navigate("site-edit/0") }) {
        items(sites, key = { it.id }) { s ->
            RowCard(
                s.str("name").orEmpty(),
                listOfNotNull(s.str("region"), s.str("country"), s.str("site_type"), s.dbl("typical_depth_m")?.let { formatDepth(it) }).joinToString(" · "),
                onClick = { navigate("site/${s.id}") },
                trailing = { if (s.bool("is_favourite")) Icon(Icons.Outlined.Star, "Favourite", tint = MaterialTheme.colorScheme.secondary) },
            ) {
                val facts = listOfNotNull(s.int("dive_count")?.takeIf { it > 0 }?.let { plural(it, "dive") }, s.int("species_count")?.takeIf { it > 0 }?.let { "$it species" })
                if (facts.isNotEmpty()) Text(facts.joinToString(" · "), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.primary)
            }
        }
    }
}

fun plural(n: Int, word: String) = "$n $word${if (n == 1) "" else "s"}"

private class SiteDetail(val site: Record, val species: List<Record>, val dives: List<Record>, val allSpecies: List<Choice>)

@Composable
fun SiteDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, navigate: (String) -> Unit) {
    val d = rememberData(vm, id) {
        find("dive_sites", id)?.let { site ->
            SiteDetail(
                site, siteSpecies(id),
                query("SELECT id, number, started_at, max_depth, duration_s FROM dives WHERE dive_site_id = ? ORDER BY started_at DESC", id),
                species().map { Choice(it.id, it.str("common_name").orEmpty(), it.str("scientific_name")) },
            )
        }
    }
    var confirmDelete by remember { mutableStateOf(false) }
    var addSpecies by remember { mutableStateOf(false) }
    var editLink by remember { mutableStateOf<Record?>(null) }
    val context = LocalContext.current
    val site = d?.site

    BackScaffold(site?.str("name") ?: "Dive site", onBack, actions = {
        if (site != null) {
            val favourite = site.bool("is_favourite")
            IconButton(onClick = { vm.write { vm.store.save("dive_sites", id, mapOf("is_favourite" to !favourite)) } }) {
                Icon(if (favourite) Icons.Outlined.Star else Icons.Outlined.StarBorder, if (favourite) "Remove from favourites" else "Add to favourites",
                    tint = if (favourite) MaterialTheme.colorScheme.secondary else MaterialTheme.colorScheme.onSurface)
            }
            IconButton(onClick = { navigate("site-edit/$id") }) { Icon(Icons.Outlined.Edit, "Edit") }
            IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete") }
        }
    }) {
        if (site == null) return@BackScaffold
        SectionCard(null) {
            if (hasAny(Forms.SITE.drop(1), site)) RecordDetails(Forms.SITE.drop(1).filter { it.key != "latitude" && it.key != "longitude" }, site, vm.currency)
            else Muted("No details yet. Tap the pencil to add depth, hazards and how to get there.")
            val lat = site.dbl("latitude")
            val lon = site.dbl("longitude")
            if (lat != null && lon != null) {
                LabelValue("Position", "$lat, $lon")
                OutlinedButton(onClick = {
                    val uri = Uri.parse("geo:$lat,$lon?q=$lat,$lon(${Uri.encode(site.str("name"))})")
                    runCatching { context.startActivity(Intent(Intent.ACTION_VIEW, uri)) }
                        .onFailure { Toast.makeText(context, "No maps app on this phone.", Toast.LENGTH_SHORT).show() }
                }, modifier = Modifier.fillMaxWidth()) { Text("Open in maps") }
            }
        }

        SectionCard("Marine life here") {
            if (d.species.isEmpty()) Muted("List what can be seen here.")
            d.species.forEach { s ->
                Row(Modifier.fillMaxWidth().clickable { navigate("species/${s.id}") }, verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f).padding(vertical = 4.dp)) {
                        Text(s.str("common_name").orEmpty(), fontWeight = FontWeight.Medium)
                        val seen = when {
                            (s.int("seen_here") ?: 0) > 0 -> "Seen here"
                            (s.int("encounter_count") ?: 0) > 0 -> "Seen elsewhere"
                            s.bool("is_wanted") -> "Wanted"
                            else -> null
                        }
                        Muted(listOfNotNull(s.str("likelihood") ?: "Likelihood not set", seen).joinToString(" · "))
                    }
                    IconButton(onClick = { editLink = s }) { Icon(Icons.Outlined.Edit, "Change ${s.str("common_name")}", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
            TextButton(onClick = { addSpecies = true }) { Text("+ Add species") }
        }

        SectionCard("Dives here") {
            if (d.dives.isEmpty()) Muted("You haven't logged a dive here.")
            d.dives.forEach { dive ->
                Row(Modifier.fillMaxWidth().clickable { navigate("dive/${dive.id}") }.padding(vertical = 6.dp)) {
                    Text("#${dive.int("number")}  ${formatShortDate(dive.date("started_at"))}", Modifier.weight(1f))
                    Text("${formatDepth(dive.dbl("max_depth"))} · ${formatDuration(dive.int("duration_s"))}", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
    }

    if (addSpecies && d != null) {
        val linked = d.species.map { it.id }.toSet()
        ChoiceDialog("Species at this site", d.allSpecies.filter { it.id !in linked }, emptySet(), onAdd = { name ->
            addSpecies = false
            vm.write { vm.store.linkSpecies(id, vm.store.speciesByName(name)?.id ?: vm.store.save("species", 0, mapOf("common_name" to name)), null) }
        }, onDismiss = { addSpecies = false }) { picked ->
            addSpecies = false
            vm.write { picked.forEach { vm.store.linkSpecies(id, it, null) } }
        }
    }
    editLink?.let { s ->
        AlertDialog(
            onDismissRequest = { editLink = null },
            title = { Text(s.str("common_name").orEmpty()) },
            text = {
                Dropdown("How likely is it here?", s.str("likelihood").orEmpty(), listOf("") + Forms.LIKELIHOODS, { value ->
                    editLink = null
                    vm.write { vm.store.save("dive_site_species", s.long("link_id")!!, mapOf("likelihood" to value)) }
                }, display = { it.ifEmpty { "Not set" } })
            },
            confirmButton = { TextButton(onClick = { editLink = null }) { Text("Close") } },
            dismissButton = {
                TextButton(onClick = {
                    editLink = null
                    vm.write { vm.store.delete("dive_site_species", s.long("link_id")!!) }
                }) { Text("Remove from site") }
            },
        )
    }
    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this site?", "Dives logged here stay in your logbook and keep the site's name.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = { vm.divesChanged(); onBack() }) {
                vm.store.transaction {
                    vm.store.exec("UPDATE dives SET site = (SELECT name FROM dive_sites WHERE id = ?) WHERE dive_site_id = ?", id, id)
                    vm.store.delete("dive_sites", id)
                }
            }
        }, onDismiss = { confirmDelete = false })
    }
}

@Composable
fun SiteEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onSaved: (Long) -> Unit) = RecordEditScreen(
    vm, "dive_sites", id, if (id == 0L) "Add a dive site" else "Edit dive site", Forms.SITE, onBack,
    onSaved = { vm.divesChanged(); onSaved(it) },
)
