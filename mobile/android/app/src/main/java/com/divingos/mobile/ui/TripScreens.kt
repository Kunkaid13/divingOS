package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.FlightTakeoff
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.AssistChip
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.PrimaryScrollableTabRow
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.EquipmentItem
import com.divingos.mobile.data.Field
import com.divingos.mobile.data.Forms
import com.divingos.mobile.data.Record
import com.divingos.mobile.data.Trip
import com.divingos.mobile.data.TripOptions
import java.time.LocalDate
import java.time.temporal.ChronoUnit

private fun countdown(trip: Trip): String? {
    val start = trip.startDate ?: return null
    val today = LocalDate.now()
    val end = trip.endDate ?: start
    val days = ChronoUnit.DAYS.between(today, start)
    return when {
        trip.status == "Cancelled" -> null
        days > 1 -> "In $days days"
        days == 1L -> "Tomorrow"
        !today.isAfter(end) -> "On now"
        else -> null
    }
}

// ============================================================ list

@Composable
fun TripList(vm: PlannerViewModel, onOpen: (Long) -> Unit, onAdd: () -> Unit) {
    val trips by vm.trips.collectAsState()
    Scaffold(
        contentWindowInsets = WindowInsets(0),
        floatingActionButton = {
            if (trips.isNotEmpty()) ExtendedFloatingActionButton(onClick = onAdd, icon = { Icon(Icons.Filled.Add, "Plan a trip") }, text = { Text("Plan a trip") })
        },
    ) { padding ->
        if (trips.isEmpty()) {
            Box(Modifier.padding(padding)) {
                EmptyState(Icons.Outlined.FlightTakeoff, "No trips yet", "Plan a dive trip: checklist, gear, packing, budget and the sites you want to dive.", "Plan a trip", onAdd)
            }
            return@Scaffold
        }
        LazyColumn(
            Modifier.padding(padding),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 96.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            items(trips, key = { it.id }) { trip ->
                Card(Modifier.fillMaxWidth().clickable { onOpen(trip.id) }, colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
                    Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Text(trip.name, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
                            StatusChip(trip.status)
                        }
                        Text(
                            listOf(trip.place, formatDateRange(trip.startDate, trip.endDate)).filter { it.isNotBlank() }.joinToString(" · "),
                            style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                        )
                        countdown(trip)?.let { Text(it, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.secondary) }
                        if (trip.checklistTotal > 0) {
                            Spacer(Modifier.padding(2.dp))
                            LinearProgressIndicator(progress = { trip.checklistDone.toFloat() / trip.checklistTotal }, modifier = Modifier.fillMaxWidth())
                            Text("${trip.checklistDone} of ${trip.checklistTotal} planning steps done", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun StatusChip(status: String) {
    val color = when (status) {
        "Confirmed" -> MaterialTheme.colorScheme.primary
        "Completed" -> MaterialTheme.colorScheme.onSurfaceVariant
        "Cancelled" -> MaterialTheme.colorScheme.error
        else -> MaterialTheme.colorScheme.secondary
    }
    Text(status, style = MaterialTheme.typography.labelMedium, color = color, fontWeight = FontWeight.Bold)
}

// ============================================================ edit

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TripEditScreen(vm: PlannerViewModel, id: Long?, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    var trip by remember { mutableStateOf(Trip()) }
    var savings by remember { mutableStateOf("") }
    var loaded by remember { mutableStateOf(id == null) }
    var error by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(id) {
        if (id != null) vm.trip(id)?.let { trip = it; savings = it.currentSavings?.toString().orEmpty() }
        loaded = true
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(if (id == null) "Plan a trip" else "Edit trip") },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
            )
        },
    ) { padding ->
        if (!loaded) return@Scaffold
        Column(
            Modifier.padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            TextInput("Trip name", trip.name, { trip = trip.copy(name = it) })
            TextInput("Destination", trip.destination.orEmpty(), { trip = trip.copy(destination = it) })
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                TextInput("Country", trip.country.orEmpty(), { trip = trip.copy(country = it) }, Modifier.weight(1f))
                TextInput("Region", trip.region.orEmpty(), { trip = trip.copy(region = it) }, Modifier.weight(1f))
            }
            DateField("Start date", trip.startDate, { trip = trip.copy(startDate = it) })
            DateField("End date", trip.endDate, { trip = trip.copy(endDate = it) })
            Dropdown("Status", trip.status, TripOptions.STATUSES, { trip = trip.copy(status = it) })
            TextInput("Primary quest (what makes this trip a success)", trip.primaryQuest.orEmpty(), { trip = trip.copy(primaryQuest = it) }, minLines = 2)
            TextInput("Dive operator", trip.diveOperator.orEmpty(), { trip = trip.copy(diveOperator = it) })
            TextInput("Accommodation", trip.accommodation.orEmpty(), { trip = trip.copy(accommodation = it) }, minLines = 2)
            TextInput("Transport", trip.transport.orEmpty(), { trip = trip.copy(transport = it) }, minLines = 2)
            TextInput("Contacts", trip.contacts.orEmpty(), { trip = trip.copy(contacts = it) }, minLines = 2)
            TextInput("Saved so far (${vm.currency})", savings, { savings = it }, number = true)
            TextInput("Notes", trip.notes.orEmpty(), { trip = trip.copy(notes = it) }, minLines = 4)
            error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            Button(
                onClick = {
                    val toSave = trip.copy(currentSavings = parseAmount(savings))
                    var savedId = id ?: 0L
                    vm.write(onError = { error = it }, onDone = { onSaved(savedId) }) { savedId = vm.tripRepo.save(toSave) }
                },
                modifier = Modifier.fillMaxWidth(),
            ) { Text(if (id == null) "Create trip" else "Save") }
            if (id == null) {
                Text("New trips start with the divingOS planning checklist (destination, research, budget, booking, preparation, final countdown, safety admin).",
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        }
    }
}

// ============================================================ detail

private val TABS = listOf("Overview", "Checklist", "Gear & packing", "Budget", "Dive sites", "Options")

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TripDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onEdit: () -> Unit, onEditDetails: () -> Unit, onOpenDive: (Long) -> Unit) {
    val version by vm.version.collectAsState()
    var detail by remember { mutableStateOf<TripDetail?>(null) }
    var tab by rememberSaveable { mutableIntStateOf(0) }
    var confirmDelete by remember { mutableStateOf(false) }
    LaunchedEffect(id, version) { detail = vm.tripDetail(id) }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(detail?.trip?.name ?: "Trip", maxLines = 1, overflow = TextOverflow.Ellipsis) },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
                actions = {
                    IconButton(onClick = onEdit) { Icon(Icons.Outlined.Edit, "Edit trip") }
                    IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete trip") }
                },
            )
        },
    ) { padding ->
        val d = detail ?: return@Scaffold
        Column(Modifier.padding(padding)) {
            PrimaryScrollableTabRow(selectedTabIndex = tab, edgePadding = 8.dp) {
                TABS.forEachIndexed { i, title -> Tab(selected = tab == i, onClick = { tab = i }, unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant, text = { Text(title) }) }
            }
            Column(
                Modifier.verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                when (tab) {
                    0 -> OverviewTab(d, vm.currency, onOpenDive, onEditDetails)
                    1 -> ChecklistTab(vm, d)
                    2 -> GearTab(vm, d)
                    3 -> BudgetTab(vm, d)
                    4 -> SitesTab(vm, d)
                    else -> OptionsTab(vm, d)
                }
                Spacer(Modifier.padding(24.dp))
            }
        }
    }

    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this trip?", "Its checklist, gear, packing list, budget and sites are deleted too. Logged dives stay in your logbook.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = onBack) { vm.tripRepo.delete(id) }
        }, onDismiss = { confirmDelete = false })
    }
}

@Composable
private fun OverviewTab(d: TripDetail, currency: String, onOpenDive: (Long) -> Unit, onEditDetails: () -> Unit) {
    val t = d.trip
    val planned = d.budget.sumOf { it.planned }
    val spent = d.budget.sumOf { it.actual }
    val done = d.checklist.count { it.done }
    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        StatTile("Planning", if (d.checklist.isEmpty()) "—" else "${done * 100 / d.checklist.size}%", Modifier.weight(1f))
        StatTile("Budget", formatMoney(planned, currency), Modifier.weight(1f))
        StatTile("Packed", "${d.packing.count { it.packed }}/${d.packing.size}", Modifier.weight(1f))
    }
    SectionCard(null) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(t.place.ifBlank { "Destination not set" }, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.weight(1f))
            StatusChip(t.status)
        }
        Text(formatDateRange(t.startDate, t.endDate), color = MaterialTheme.colorScheme.onSurfaceVariant)
        countdown(t)?.let { Text(it, color = MaterialTheme.colorScheme.secondary, fontWeight = FontWeight.SemiBold) }
        LabelValue("Primary quest", t.primaryQuest)
        LabelValue("Region", t.region)
        LabelValue("Dive operator", t.diveOperator)
        LabelValue("Accommodation", t.accommodation)
        LabelValue("Transport", t.transport)
        LabelValue("Contacts", t.contacts)
    }
    if (planned > 0 || t.currentSavings != null) {
        SectionCard("Savings") {
            val saved = t.currentSavings ?: 0.0
            if (planned > 0) {
                LinearProgressIndicator(progress = { (saved / planned).toFloat().coerceIn(0f, 1f) }, modifier = Modifier.fillMaxWidth())
            }
            Text("Saved ${formatMoney(saved, currency)} of ${formatMoney(planned, currency)} planned" +
                if (planned > saved) " — ${formatMoney(planned - saved, currency)} to go" else "")
            if (spent > 0) Text("Spent so far: ${formatMoney(spent, currency)}", color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
    if (d.dives.isNotEmpty()) {
        SectionCard("Dives on this trip") {
            d.dives.forEach { dive ->
                Row(Modifier.fillMaxWidth().clickable { onOpenDive(dive.id) }.padding(vertical = 4.dp)) {
                    Text("#${dive.number}", fontWeight = FontWeight.Bold, modifier = Modifier.width(48.dp))
                    Text(listOfNotNull(formatShortDate(dive.startedAt?.toLocalDate()), dive.site).joinToString(" · "), Modifier.weight(1f))
                    Text("${formatDepth(dive.maxDepthM)} · ${formatDuration(dive.durationS)}", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
    }
    Forms.TRIP_DETAILS.groupBy { it.section }.forEach { (section, fields) ->
        if (hasAny(fields, d.record)) SectionCard(section) { RecordDetails(fields, d.record, currency) }
    }
    OutlinedButton(onClick = onEditDetails, modifier = Modifier.fillMaxWidth()) { Text("Flights, insurance, documents and more") }
    LabelValue("Notes", t.notes)
}

@Composable
private fun ChecklistTab(vm: PlannerViewModel, d: TripDetail) {
    var adding by remember { mutableStateOf<String?>(null) }
    val bySection = d.checklist.groupBy { it.section }
    val sections = (TripOptions.PLANNING_SECTIONS + bySection.keys).distinct()
    sections.forEach { section ->
        val items = bySection[section].orEmpty()
        SectionCard(null) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(section, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                if (items.isNotEmpty()) Text("${items.count { it.done }}/${items.size}", style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
            items.forEach { item ->
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = item.done, onCheckedChange = { checked -> vm.write { vm.tripRepo.setChecklistDone(item.id, checked) } })
                    Text(
                        item.text,
                        Modifier.weight(1f),
                        color = if (item.done) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface,
                        textDecoration = if (item.done) TextDecoration.LineThrough else null,
                    )
                    IconButton(onClick = { vm.write { vm.tripRepo.deleteChecklistItem(item.id) } }) { Icon(Icons.Outlined.Delete, "Remove", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
            TextButton(onClick = { adding = section }) { Text("+ Add to $section") }
        }
    }
    adding?.let { section ->
        TextPrompt("Add to $section", "To-do", onDismiss = { adding = null }) { text ->
            adding = null
            vm.write { vm.tripRepo.addChecklistItem(d.trip.id, section, text) }
        }
    }
}

@Composable
private fun GearTab(vm: PlannerViewModel, d: TripDetail) {
    val equipment by vm.equipment.collectAsState()
    var pickOwned by remember { mutableStateOf(false) }
    var addOther by remember { mutableStateOf(false) }
    var addPacking by remember { mutableStateOf(false) }
    val linked = d.gear.mapNotNull { it.equipmentId }.toSet()

    SectionCard("Dive gear") {
        if (d.gear.isEmpty()) Text("Add the gear you're taking, renting or buying.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        d.gear.forEach { g ->
            Column {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Column(Modifier.weight(1f)) {
                        Text(g.name, fontWeight = FontWeight.Medium)
                        equipment.firstOrNull { it.id == g.equipmentId }?.let {
                            Text("Your ${it.displayName}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.primary)
                        }
                    }
                    IconButton(onClick = { vm.write { vm.tripRepo.deleteGear(g.id) } }) { Icon(Icons.Outlined.Delete, "Remove", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    TripOptions.GEAR_STATUSES.forEach { s ->
                        FilterChip(
                            selected = g.status == s,
                            onClick = { if (g.status != s) vm.write { vm.tripRepo.setGearStatus(g.id, s) } },
                            label = { Text(TripOptions.GEAR_STATUS_LABELS.getValue(s)) },
                        )
                    }
                }
                HorizontalDivider(Modifier.padding(top = 4.dp))
            }
        }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedButton(onClick = { pickOwned = true }, enabled = equipment.any { it.status == "Active" && it.id !in linked }, modifier = Modifier.weight(1f)) { Text("From my equipment") }
            OutlinedButton(onClick = { addOther = true }, modifier = Modifier.weight(1f)) { Text("Rent / buy item") }
        }
        val renting = d.gear.count { it.status == "rent" }
        val buying = d.gear.count { it.status == "purchase" }
        if (renting + buying > 0) {
            Text(listOfNotNull(renting.takeIf { it > 0 }?.let { "$it to rent" }, buying.takeIf { it > 0 }?.let { "$it to buy before the trip" }).joinToString(" · "),
                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }

    SectionCard("Packing list") {
        if (d.packing.isEmpty()) Text("Nothing on the list yet.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        d.packing.forEach { p ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Checkbox(checked = p.packed, onCheckedChange = { checked -> vm.write { vm.tripRepo.setPacked(p.id, checked) } })
                Text(p.name, Modifier.weight(1f), textDecoration = if (p.packed) TextDecoration.LineThrough else null,
                    color = if (p.packed) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface)
                IconButton(onClick = { vm.write { vm.tripRepo.deletePacking(p.id) } }) { Icon(Icons.Outlined.Delete, "Remove", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
        }
        TextButton(onClick = { addPacking = true }) { Text("+ Add item") }
    }

    if (pickOwned) {
        EquipmentPicker(equipment.filter { it.status == "Active" && it.id !in linked }, onDismiss = { pickOwned = false }) { chosen ->
            pickOwned = false
            vm.write { chosen.forEach { vm.tripRepo.addGear(d.trip.id, "${it.type} — ${it.displayName}", "owned", it.id) } }
        }
    }
    if (addOther) {
        GearPrompt(onDismiss = { addOther = false }) { name, status ->
            addOther = false
            vm.write { vm.tripRepo.addGear(d.trip.id, name, status, null) }
        }
    }
    if (addPacking) {
        TextPrompt("Add to packing list", "Item", onDismiss = { addPacking = false }) { text ->
            addPacking = false
            vm.write { vm.tripRepo.addPacking(d.trip.id, text) }
        }
    }
}

@Composable
private fun BudgetTab(vm: PlannerViewModel, d: TripDetail) {
    var editCategory by remember { mutableStateOf<String?>(null) }
    var addCost by remember { mutableStateOf(false) }
    val planned = d.budget.sumOf { it.planned }
    val actual = d.budget.sumOf { it.actual }

    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        StatTile("Planned", formatMoney(planned, vm.currency), Modifier.weight(1f))
        StatTile("Spent", formatMoney(actual, vm.currency), Modifier.weight(1f))
        StatTile(if (actual > planned) "Over" else "Left", formatMoney(kotlin.math.abs(planned - actual), vm.currency), Modifier.weight(1f))
    }
    SectionCard("Budget per category") {
        Text("Tap a category to set its planned amount.", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        d.budget.forEach { row ->
            Row(Modifier.fillMaxWidth().clickable { editCategory = row.category }.padding(vertical = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                Text(row.category, Modifier.weight(1f))
                Column(horizontalAlignment = Alignment.End) {
                    Text(if (row.planned > 0) formatMoney(row.planned, vm.currency) else "—", fontWeight = FontWeight.SemiBold)
                    if (row.actual > 0) {
                        Text("spent ${formatMoney(row.actual, vm.currency)}", style = MaterialTheme.typography.labelSmall,
                            color = if (row.actual > row.planned) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
            }
            HorizontalDivider()
        }
    }
    SectionCard("Spending") {
        if (d.costs.isEmpty()) Text("Log what you actually spend to compare it with the plan.", color = MaterialTheme.colorScheme.onSurfaceVariant)
        d.costs.forEach { c ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(c.description ?: c.category, fontWeight = FontWeight.Medium)
                    Text(listOfNotNull(c.category.takeIf { c.description != null }, c.date?.let { formatShortDate(it) }).joinToString(" · "),
                        style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                Text(formatMoney(c.amount, vm.currency), fontWeight = FontWeight.SemiBold)
                IconButton(onClick = { vm.write { vm.tripRepo.deleteCost(c.id) } }) { Icon(Icons.Outlined.Delete, "Remove", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
        }
        OutlinedButton(onClick = { addCost = true }, modifier = Modifier.fillMaxWidth()) { Text("Log spending") }
    }

    editCategory?.let { category ->
        val current = d.budget.first { it.category == category }.planned
        TextPrompt("Planned: $category", "Amount (${vm.currency})", initial = if (current > 0) current.toString() else "", number = true,
            onDismiss = { editCategory = null }) { text ->
            editCategory = null
            vm.write { vm.tripRepo.setPlanned(d.trip.id, category, parseAmount(text)) }
        }
    }
    if (addCost) {
        CostDialog(vm.currency, onDismiss = { addCost = false }) { category, description, amount, date ->
            vm.write(onDone = { addCost = false }) { vm.tripRepo.addCost(d.trip.id, category, description, amount, date) }
        }
    }
}

/** Puts one option forward. The website allows one choice per trip for destinations and places to stay. */
private fun PlannerViewModel.choose(table: String, tripId: Long, id: Long, chosen: Boolean) = write {
    store.transaction {
        store.exec("UPDATE $table SET is_selected = 0 WHERE trip_id = ?", tripId)
        if (chosen) store.save(table, id, mapOf("is_selected" to true))
    }
}

/** A list of things being compared: tick, edit, delete, add. */
@Composable
private fun OptionCards(
    vm: PlannerViewModel, table: String, tripId: Long, rows: List<Record>, fields: List<Field>, hint: String, addLabel: String,
    onTick: (Record, Boolean) -> Unit, ticked: String, unticked: String, summary: @Composable (Record) -> Unit = {},
) {
    var editing by remember { mutableStateOf<Record?>(null) }
    var removing by remember { mutableStateOf<Record?>(null) }
    if (rows.isEmpty()) Text(hint, color = MaterialTheme.colorScheme.onSurfaceVariant)
    rows.forEach { r ->
        SectionCard(null) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Checkbox(checked = r.bool("is_selected"), onCheckedChange = { onTick(r, it) })
                Column(Modifier.weight(1f)) {
                    Text(r.str("name").orEmpty(), fontWeight = FontWeight.SemiBold)
                    Text(if (r.bool("is_selected")) ticked else unticked, style = MaterialTheme.typography.labelSmall,
                        color = if (r.bool("is_selected")) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant)
                }
                IconButton(onClick = { editing = r }) { Icon(Icons.Outlined.Edit, "Edit ${r.str("name")}") }
                IconButton(onClick = { removing = r }) { Icon(Icons.Outlined.Delete, "Remove ${r.str("name")}", tint = MaterialTheme.colorScheme.onSurfaceVariant) }
            }
            summary(r)
            RecordDetails(fields.drop(1), r, vm.currency)
        }
    }
    OutlinedButton(onClick = { editing = Record.EMPTY }, modifier = Modifier.fillMaxWidth()) { Text(addLabel) }
    editing?.let { r ->
        FormDialog(if (r.id == 0L) addLabel else "Edit", fields, r, vm.currency, onDismiss = { editing = null }) { values ->
            editing = null
            vm.write { vm.store.save(table, r.id, values + ("trip_id" to tripId)) }
        }
    }
    removing?.let { r ->
        ConfirmDeleteDialog("Remove ${r.str("name")}?", "Everything you noted about it is removed from this trip.", onConfirm = {
            removing = null
            vm.write { vm.store.delete(table, r.id) }
        }, onDismiss = { removing = null })
    }
}

@Composable
private fun OptionsTab(vm: PlannerViewModel, d: TripDetail) {
    Text("Destinations", style = MaterialTheme.typography.titleMedium)
    OptionCards(vm, "trip_destination_options", d.trip.id, d.destinations, Forms.DESTINATION, "Score the places you're choosing between, from 1 to 10.", "Add a destination",
        onTick = { r, on -> vm.choose("trip_destination_options", d.trip.id, r.id, on) }, ticked = "Chosen", unticked = "Considering") { r ->
        val scores = Forms.RATINGS.mapNotNull { r.int(it.key) }
        if (scores.isNotEmpty()) Text("Total ${scores.sum()} of ${scores.size * 10}", fontWeight = FontWeight.SemiBold)
    }
    HorizontalDivider()
    Text("Places to stay", style = MaterialTheme.typography.titleMedium)
    OptionCards(vm, "trip_accommodation_options", d.trip.id, d.accommodation, Forms.ACCOMMODATION, "Compare prices, kitchens and distance to the dive sites.", "Add a place to stay",
        onTick = { r, on -> vm.choose("trip_accommodation_options", d.trip.id, r.id, on) }, ticked = "Chosen", unticked = "Considering")
}

@Composable
private fun SitesTab(vm: PlannerViewModel, d: TripDetail) {
    val mySites = rememberData(vm) { sites() }.orEmpty()
    var pick by remember { mutableStateOf(false) }
    val listed = d.sites.mapNotNull { it.long("linked_dive_site_id") }.toSet()
    OptionCards(vm, "trip_candidate_sites", d.trip.id, d.sites, Forms.CANDIDATE_SITE,
        "List the dive sites you're considering: depth, difficulty, certification and what lives there.", "Add a dive site",
        onTick = { r, on -> vm.write { vm.store.save("trip_candidate_sites", r.id, mapOf("is_selected" to on)) } }, ticked = "On the plan", unticked = "Considering")
    OutlinedButton(onClick = { pick = true }, enabled = mySites.any { it.id !in listed }, modifier = Modifier.fillMaxWidth()) { Text("Add from my dive sites") }
    if (pick) {
        ChoiceDialog("My dive sites", mySites.filter { it.id !in listed }.map { Choice(it.id, it.str("name").orEmpty(), it.str("country")) }, emptySet(), onDismiss = { pick = false }) { ids ->
            pick = false
            vm.write {
                mySites.filter { it.id in ids }.forEach { s ->
                    vm.store.save("trip_candidate_sites", 0, mapOf(
                        "trip_id" to d.trip.id, "linked_dive_site_id" to s.id, "name" to s.str("name"),
                        "location_text" to listOfNotNull(s.str("region"), s.str("country")).joinToString(", "),
                        "dive_type" to s.str("site_type"), "max_depth_m" to s.dbl("typical_depth_m"),
                        "signature_species" to vm.store.siteSpecies(s.id).joinToString(", ") { it.str("common_name").orEmpty() },
                    ))
                }
            }
        }
    }
}

@Composable
fun TripDetailsEditScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit) =
    RecordEditScreen(vm, "trips", id, "Planning details", Forms.TRIP_DETAILS, onBack, onSaved = { onBack() })

// ============================================================ dialogs

@Composable
private fun TextPrompt(title: String, label: String, initial: String = "", number: Boolean = false, onDismiss: () -> Unit, onSave: (String) -> Unit) {
    var text by remember { mutableStateOf(initial) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = { TextInput(label, text, { text = it }, number = number) },
        confirmButton = { TextButton(onClick = { onSave(text) }, enabled = number || text.isNotBlank()) { Text("Save") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@Composable
private fun GearPrompt(onDismiss: () -> Unit, onSave: (String, String) -> Unit) {
    var name by remember { mutableStateOf("") }
    var status by remember { mutableStateOf("rent") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Gear to rent or buy") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                TextInput("Item (e.g. Regulator)", name, { name = it })
                Dropdown("Status", status, TripOptions.GEAR_STATUSES, { status = it }, display = { TripOptions.GEAR_STATUS_LABELS.getValue(it) })
            }
        },
        confirmButton = { TextButton(onClick = { onSave(name, status) }, enabled = name.isNotBlank()) { Text("Add") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@Composable
private fun EquipmentPicker(items: List<EquipmentItem>, onDismiss: () -> Unit, onPick: (List<EquipmentItem>) -> Unit) {
    var chosen by remember { mutableStateOf(setOf<Long>()) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Gear you're taking") },
        text = {
            LazyColumn(Modifier.heightIn(max = 420.dp)) {
                items(items, key = { it.id }) { e ->
                    Row(
                        Modifier.fillMaxWidth().clickable { chosen = if (e.id in chosen) chosen - e.id else chosen + e.id },
                        verticalAlignment = Alignment.CenterVertically,
                    ) {
                        Checkbox(checked = e.id in chosen, onCheckedChange = null)
                        Column {
                            Text(e.displayName)
                            Text(e.type, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = { onPick(items.filter { it.id in chosen }) }, enabled = chosen.isNotEmpty()) { Text("Add ${chosen.size}") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@Composable
private fun CostDialog(currency: String, onDismiss: () -> Unit, onSave: (String, String, Double, LocalDate?) -> Unit) {
    var category by remember { mutableStateOf("Diving") }
    var description by remember { mutableStateOf("") }
    var amount by remember { mutableStateOf("") }
    var date by remember { mutableStateOf<LocalDate?>(LocalDate.now()) }
    val value = parseAmount(amount)
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Log spending") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Dropdown("Category", category, TripOptions.COST_CATEGORIES, { category = it })
                TextInput("What for", description, { description = it })
                TextInput("Amount ($currency)", amount, { amount = it }, number = true)
                DateField("Date", date, { date = it })
            }
        },
        confirmButton = { TextButton(onClick = { onSave(category, description, value!!, date) }, enabled = value != null && value > 0) { Text("Save") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}
