package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.outlined.BuildCircle
import androidx.compose.material.icons.outlined.CameraAlt
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Edit
import androidx.compose.material.icons.outlined.FlashlightOn
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.ScubaDiving
import androidx.compose.material.icons.outlined.Watch
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.EquipmentItem
import com.divingos.mobile.data.EquipmentOptions
import com.divingos.mobile.data.ServiceRecord
import com.divingos.mobile.data.ServiceUrgency
import com.divingos.mobile.data.serviceUrgency
import java.time.LocalDate
import java.time.temporal.ChronoUnit

private fun typeIcon(type: String): ImageVector = when (type) {
    "Dive Computer" -> Icons.Outlined.Watch
    "Camera" -> Icons.Outlined.CameraAlt
    "Light" -> Icons.Outlined.FlashlightOn
    "Regulator", "BCD", "Cylinder" -> Icons.Outlined.ScubaDiving
    else -> Icons.Outlined.Inventory2
}

@Composable
private fun urgencyColor(u: ServiceUrgency): Color = when (u) {
    ServiceUrgency.OVERDUE -> MaterialTheme.colorScheme.error
    ServiceUrgency.DUE_SOON -> MaterialTheme.colorScheme.secondary
    else -> MaterialTheme.colorScheme.onSurfaceVariant
}

fun serviceLabel(due: LocalDate?): String? {
    val days = due?.let { ChronoUnit.DAYS.between(LocalDate.now(), it) } ?: return null
    return when {
        days < 0 -> "Service overdue by ${-days} ${if (days == -1L) "day" else "days"}"
        days == 0L -> "Service due today"
        days <= EquipmentOptions.DUE_SOON_DAYS -> "Service due in $days ${if (days == 1L) "day" else "days"}"
        else -> "Next service ${formatShortDate(due)}"
    }
}

@Composable
fun EquipmentList(vm: PlannerViewModel, onOpen: (Long) -> Unit, onAdd: () -> Unit) {
    val items by vm.equipment.collectAsState()
    val needsService = items.count { it.status == "Active" && serviceUrgency(it.nextServiceDue) in listOf(ServiceUrgency.DUE_SOON, ServiceUrgency.OVERDUE) }

    Scaffold(
        contentWindowInsets = WindowInsets(0),
        floatingActionButton = {
            if (items.isNotEmpty()) ExtendedFloatingActionButton(onClick = onAdd, icon = { Icon(Icons.Filled.Add, "Add gear") }, text = { Text("Add gear") })
        },
    ) { padding ->
        if (items.isEmpty()) {
            Box(Modifier.padding(padding)) {
                EmptyState(Icons.Outlined.Inventory2, "No equipment yet", "Add your regulator, BCD, computer and the rest to track serial numbers, warranties and services.", "Add gear", onAdd)
            }
            return@Scaffold
        }
        LazyColumn(
            Modifier.padding(padding),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 8.dp, bottom = 96.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            item {
                Row(Modifier.fillMaxWidth().padding(vertical = 8.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    StatTile("Items", items.count { it.status == "Active" }.toString(), Modifier.weight(1f))
                    StatTile("Need service", needsService.toString(), Modifier.weight(1f))
                    val priced = items.filter { it.status == "Active" && it.purchasePrice != null }
                    StatTile("Value", if (priced.isEmpty()) "—" else formatMoney(priced.sumOf { it.purchasePrice!! }, vm.currency), Modifier.weight(1f))
                }
            }
            items(items, key = { it.id }) { item -> EquipmentRow(item) { onOpen(item.id) } }
        }
    }
}

@Composable
private fun EquipmentRow(item: EquipmentItem, onClick: () -> Unit) {
    val urgency = serviceUrgency(item.nextServiceDue)
    val inactive = item.status != "Active"
    Card(Modifier.fillMaxWidth().clickable(onClick = onClick), colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface)) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
            Surface(shape = CircleShape, color = MaterialTheme.colorScheme.primaryContainer, modifier = Modifier.size(44.dp)) {
                Box(contentAlignment = Alignment.Center) { Icon(typeIcon(item.type), null, tint = MaterialTheme.colorScheme.primary) }
            }
            Spacer(Modifier.width(14.dp))
            Column(Modifier.weight(1f)) {
                Text(item.displayName, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold,
                    color = if (inactive) MaterialTheme.colorScheme.onSurfaceVariant else MaterialTheme.colorScheme.onSurface)
                Text(
                    listOfNotNull(item.type, item.status.takeIf { inactive }).joinToString(" · "),
                    style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                if (!inactive) serviceLabel(item.nextServiceDue)?.let {
                    Text(it, style = MaterialTheme.typography.bodySmall, color = urgencyColor(urgency), fontWeight = FontWeight.Medium)
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EquipmentDetailScreen(vm: PlannerViewModel, id: Long, onBack: () -> Unit, onEdit: () -> Unit) {
    val version by vm.version.collectAsState()
    var item by remember { mutableStateOf<EquipmentItem?>(null) }
    var services by remember { mutableStateOf<List<ServiceRecord>>(emptyList()) }
    var addService by remember { mutableStateOf(false) }
    var confirmDelete by remember { mutableStateOf(false) }
    var deleteServiceId by remember { mutableStateOf<Long?>(null) }
    val diveCount = rememberData(vm, id) { count("SELECT COUNT(*) FROM dive_equipment WHERE equipment_id = ?", id) }
    LaunchedEffect(id, version) {
        item = vm.equipmentItem(id)
        services = vm.services(id)
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(item?.displayName ?: "Equipment", maxLines = 1, overflow = androidx.compose.ui.text.style.TextOverflow.Ellipsis) },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
                actions = {
                    IconButton(onClick = onEdit) { Icon(Icons.Outlined.Edit, "Edit") }
                    IconButton(onClick = { confirmDelete = true }) { Icon(Icons.Outlined.Delete, "Delete") }
                },
            )
        },
    ) { padding ->
        val e = item ?: return@Scaffold
        Column(
            Modifier.padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            SectionCard(null) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Icon(typeIcon(e.type), null, tint = MaterialTheme.colorScheme.primary)
                    Spacer(Modifier.width(8.dp))
                    Text("${e.type} · ${e.status}", fontWeight = FontWeight.SemiBold)
                }
                if (e.status == "Active") serviceLabel(e.nextServiceDue)?.let {
                    Text(it, color = urgencyColor(serviceUrgency(e.nextServiceDue)), fontWeight = FontWeight.Medium)
                }
                LabelValue("Used on", diveCount?.takeIf { it > 0 }?.let { plural(it, "dive") })
                LabelValue("Serial number", e.serialNumber)
                LabelValue("Purchased", e.purchaseDate?.let { formatShortDate(it) })
                LabelValue("Price", e.purchasePrice?.let { formatMoney(it, vm.currency) })
                LabelValue("Supplier", e.supplier)
                LabelValue("Warranty until", e.warrantyExpires?.let {
                    formatShortDate(it) + if (it.isBefore(LocalDate.now())) " (expired)" else ""
                })
                LabelValue("Notes", e.notes)
            }

            SectionCard("Service history") {
                if (services.isEmpty()) {
                    Text("No services logged yet.", color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                services.forEach { s ->
                    Row(verticalAlignment = Alignment.Top) {
                        Icon(Icons.Outlined.BuildCircle, null, tint = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(top = 2.dp))
                        Spacer(Modifier.width(10.dp))
                        Column(Modifier.weight(1f)) {
                            Text("${s.type} · ${formatShortDate(s.serviceDate)}", fontWeight = FontWeight.SemiBold)
                            Text(
                                listOfNotNull(s.provider, s.cost?.let { formatMoney(it, vm.currency) }, s.nextDueDate?.let { "next due ${formatShortDate(it)}" }).joinToString(" · "),
                                style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                            s.notes?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                        }
                        IconButton(onClick = { deleteServiceId = s.id }) { Icon(Icons.Outlined.Delete, "Delete service") }
                    }
                }
                OutlinedButton(onClick = { addService = true }, modifier = Modifier.fillMaxWidth()) { Text("Log a service") }
            }
        }
    }

    if (addService) {
        ServiceDialog(onDismiss = { addService = false }) { record ->
            vm.write(onDone = { addService = false }) { vm.equipmentRepo.addService(record.copy(equipmentId = id)) }
        }
    }
    if (confirmDelete) {
        ConfirmDeleteDialog("Delete this item?", "Its service history is deleted too. Trip gear lists keep the item name.", onConfirm = {
            confirmDelete = false
            vm.write(onDone = onBack) { vm.equipmentRepo.delete(id) }
        }, onDismiss = { confirmDelete = false })
    }
    deleteServiceId?.let { sid ->
        ConfirmDeleteDialog("Delete this service record?", "This can't be undone.", onConfirm = {
            deleteServiceId = null
            vm.write { vm.equipmentRepo.deleteService(sid) }
        }, onDismiss = { deleteServiceId = null })
    }
}

@Composable
private fun ServiceDialog(onDismiss: () -> Unit, onSave: (ServiceRecord) -> Unit) {
    var type by remember { mutableStateOf("Service") }
    var date by remember { mutableStateOf<LocalDate?>(LocalDate.now()) }
    var provider by remember { mutableStateOf("") }
    var cost by remember { mutableStateOf("") }
    var interval by remember { mutableStateOf("365") }
    var notes by remember { mutableStateOf("") }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Log a service") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Dropdown("Type", type, EquipmentOptions.SERVICE_TYPES, { type = it })
                DateField("Date", date, { date = it })
                TextInput("Done by", provider, { provider = it })
                TextInput("Cost", cost, { cost = it }, number = true)
                TextInput("Next service in (days)", interval, { interval = it }, number = true)
                TextInput("Notes", notes, { notes = it }, minLines = 2)
            }
        },
        confirmButton = {
            TextButton(onClick = {
                if (date != null) onSave(ServiceRecord(equipmentId = 0, type = type, provider = provider, serviceDate = date, cost = parseAmount(cost),
                    notes = notes, intervalDays = interval.trim().toIntOrNull()?.takeIf { it > 0 }))
            }) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EquipmentEditScreen(vm: PlannerViewModel, id: Long?, onBack: () -> Unit, onSaved: (Long) -> Unit) {
    var loaded by remember { mutableStateOf(id == null) }
    var type by remember { mutableStateOf("Regulator") }
    var manufacturer by remember { mutableStateOf("") }
    var model by remember { mutableStateOf("") }
    var serial by remember { mutableStateOf("") }
    var purchased by remember { mutableStateOf<LocalDate?>(null) }
    var price by remember { mutableStateOf("") }
    var warranty by remember { mutableStateOf<LocalDate?>(null) }
    var supplier by remember { mutableStateOf("") }
    var status by remember { mutableStateOf("Active") }
    var notes by remember { mutableStateOf("") }
    var error by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(id) {
        if (id != null) vm.equipmentItem(id)?.let { e ->
            type = e.type; manufacturer = e.manufacturer.orEmpty(); model = e.model.orEmpty(); serial = e.serialNumber.orEmpty()
            purchased = e.purchaseDate; price = e.purchasePrice?.toString().orEmpty(); warranty = e.warrantyExpires
            supplier = e.supplier.orEmpty(); status = e.status; notes = e.notes.orEmpty()
        }
        loaded = true
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(if (id == null) "Add gear" else "Edit gear") },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
            )
        },
    ) { padding ->
        if (!loaded) return@Scaffold
        Column(
            Modifier.padding(padding).verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Dropdown("Type", type, EquipmentOptions.TYPES, { type = it })
            TextInput("Manufacturer", manufacturer, { manufacturer = it })
            TextInput("Model", model, { model = it })
            TextInput("Serial number", serial, { serial = it })
            DateField("Purchase date", purchased, { purchased = it })
            TextInput("Price (${vm.currency})", price, { price = it }, number = true)
            DateField("Warranty until", warranty, { warranty = it })
            TextInput("Supplier", supplier, { supplier = it })
            Dropdown("Status", status, EquipmentOptions.STATUSES, { status = it })
            TextInput("Notes", notes, { notes = it }, minLines = 3)
            error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            Button(
                onClick = {
                    val item = EquipmentItem(
                        id = id ?: 0, type = type, manufacturer = manufacturer, model = model, serialNumber = serial,
                        purchaseDate = purchased, purchasePrice = parseAmount(price), warrantyExpires = warranty,
                        supplier = supplier, status = status, notes = notes,
                    )
                    var savedId = id ?: 0L
                    vm.write(onError = { error = it }, onDone = { onSaved(savedId) }) { savedId = vm.equipmentRepo.save(item) }
                },
                modifier = Modifier.fillMaxWidth(),
            ) { Text("Save") }
            if (id != null) TextButton(onClick = onBack, modifier = Modifier.fillMaxWidth()) { Text("Cancel") }
        }
    }
}

/** What's due, then everything done, across all your gear. */
@Composable
fun MaintenancePage(vm: PlannerViewModel, navigate: (String) -> Unit) {
    val items by vm.equipment.collectAsState()
    val history = rememberData(vm) {
        query(
            """SELECT m.*, COALESCE(NULLIF(TRIM(COALESCE(e.manufacturer, '') || ' ' || COALESCE(e.model, '')), ''), e.equipment_type) AS item
               FROM equipment_maintenance m JOIN equipment e ON e.id = m.equipment_id ORDER BY m.service_date DESC, m.id DESC""",
        )
    } ?: return
    val active = items.filter { it.status == "Active" }
    val due = active.filter { it.nextServiceDue != null }.sortedBy { it.nextServiceDue }
    val never = active.filter { e -> history.none { it.long("equipment_id") == e.id } }
    ListPage(null, {}) {
        item {
            TileRow(
                "Overdue" to due.count { serviceUrgency(it.nextServiceDue) == ServiceUrgency.OVERDUE }.toString(),
                "Due soon" to due.count { serviceUrgency(it.nextServiceDue) == ServiceUrgency.DUE_SOON }.toString(),
                "No record" to never.size.toString(),
            )
        }
        if (active.isEmpty() && history.isEmpty()) item { Muted("Add your equipment first, then log its services from the item's page.") }
        if (due.isNotEmpty()) item { Text("Next services", style = MaterialTheme.typography.titleSmall, modifier = Modifier.padding(top = 8.dp)) }
        items(due, key = { "due-${it.id}" }) { e ->
            RowCard(e.displayName, e.type, { navigate("equipment/${e.id}") }) {
                Text(serviceLabel(e.nextServiceDue).orEmpty(), style = MaterialTheme.typography.bodySmall, color = urgencyColor(serviceUrgency(e.nextServiceDue)), fontWeight = FontWeight.Medium)
            }
        }
        if (never.isNotEmpty()) item { Text("No service record", style = MaterialTheme.typography.titleSmall, modifier = Modifier.padding(top = 8.dp)) }
        items(never, key = { "never-${it.id}" }) { e -> RowCard(e.displayName, e.type, { navigate("equipment/${e.id}") }) }
        if (history.isNotEmpty()) item { Text("History", style = MaterialTheme.typography.titleSmall, modifier = Modifier.padding(top = 8.dp)) }
        items(history, key = { "done-${it.id}" }) { m ->
            RowCard(
                "${m.str("item")}: ${m.str("maintenance_type")}",
                listOfNotNull(formatShortDate(m.date("service_date")), m.str("provider"), m.dbl("cost")?.let { formatMoney(it, vm.currency) }).joinToString(" · "),
                { navigate("equipment/${m.long("equipment_id")}") },
            )
        }
    }
}
