package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.interaction.MutableInteractionSource
import androidx.compose.foundation.interaction.PressInteraction
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.outlined.ArrowDropDown
import androidx.compose.material.icons.outlined.Close
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.Saver
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.divingos.mobile.data.Field
import com.divingos.mobile.data.FieldType
import com.divingos.mobile.data.Record
import com.divingos.mobile.data.RecordStore
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.time.LocalDate

/** Loads [load] off the main thread, and again after every write. Null until the first result. */
@Composable
fun <T> rememberData(vm: PlannerViewModel, key: Any? = Unit, load: RecordStore.() -> T): T? {
    val version by vm.version.collectAsState()
    var data by remember(key) { mutableStateOf<T?>(null) }
    LaunchedEffect(key, version) { data = withContext(Dispatchers.IO) { vm.store.load() } }
    return data
}

/** What's typed into a form, kept through rotation. [links] holds the ids of other records it points to. */
class FormState(text: Map<String, String> = emptyMap(), links: Map<String, Long> = emptyMap(), loaded: Boolean = false) {
    val text = mutableStateMapOf<String, String>().apply { putAll(text) }
    val links = mutableStateMapOf<String, Long>().apply { putAll(links) }
    var loaded by mutableStateOf(loaded)

    fun load(fields: List<Field>, record: Record, linkKeys: List<String> = emptyList()) {
        fields.forEach { f ->
            when (val v = record.values[f.key]) {
                null -> Unit
                is Double -> text[f.key] = number(v)
                else -> text[f.key] = v.toString()
            }
        }
        linkKeys.forEach { key -> record.long(key)?.let { links[key] = it } }
        loaded = true
    }

    /** Typed values by column. Throws with a message for the user when something can't be read. */
    fun read(fields: List<Field>, linkKeys: List<String> = emptyList()): Map<String, Any?> =
        fields.associate { it.key to read(it) } + linkKeys.associateWith { links[it] }

    private fun read(f: Field): Any? {
        val t = text[f.key]?.trim().orEmpty()
        if (f.type == FieldType.YES_NO) return t == "1"
        if (t.isEmpty()) {
            require(!f.required) { "${f.label} is required." }
            return if (f.type == FieldType.CHOICE && f.blank == null) f.options.first() else null
        }
        return when (f.type) {
            FieldType.NUMBER, FieldType.MONEY, FieldType.WHOLE -> {
                val n = if (f.type == FieldType.MONEY) parseAmount(t) else t.replace(',', '.').toDoubleOrNull()
                requireNotNull(n) { "${f.label}: \"$t\" isn't a number." }
                require((f.min == null || n >= f.min) && (f.max == null || n <= f.max)) {
                    if (f.max != null) "${f.label} must be between ${number(f.min ?: 0.0)} and ${number(f.max)}." else "${f.label} can't be less than ${number(f.min ?: 0.0)}."
                }
                if (f.type == FieldType.WHOLE) Math.round(n) else n
            }
            FieldType.TIME -> {
                val m = Regex("^(\\d{1,2})[:.h]?(\\d{2})$").find(t)
                val (h, min) = m?.destructured?.let { (a, b) -> a.toInt() to b.toInt() } ?: (99 to 99)
                require(h < 24 && min < 60) { "${f.label}: \"$t\" isn't a time." }
                "%02d:%02d".format(java.util.Locale.ROOT, h, min)
            }
            else -> t
        }
    }

    companion object {
        fun number(v: Double): String = if (v == Math.rint(v) && Math.abs(v) < 1e12) v.toLong().toString() else v.toString()

        val SAVER = Saver<FormState, ArrayList<Any>>(
            save = { arrayListOf(HashMap(it.text), HashMap(it.links), it.loaded) },
            restore = {
                @Suppress("UNCHECKED_CAST")
                FormState(it[0] as Map<String, String>, it[1] as Map<String, Long>, it[2] as Boolean)
            },
        )
    }
}

@Composable
fun rememberFormState(vararg defaults: Pair<String, String>): FormState =
    rememberSaveable(saver = FormState.SAVER) { FormState(mapOf(*defaults)) }

@Composable
fun FormInput(f: Field, state: FormState, currency: String) {
    val value = state.text[f.key].orEmpty()
    val set = { v: String -> state.text[f.key] = v }
    when (f.type) {
        FieldType.TEXT -> TextInput(f.label, value, set)
        FieldType.LONG -> TextInput(f.label, value, set, minLines = 3)
        FieldType.MONEY -> TextInput("${f.label} ($currency)", value, set, number = true)
        // A minus sign isn't on every decimal keypad, so fields that allow one get the full keyboard.
        FieldType.NUMBER, FieldType.WHOLE -> TextInput(f.label, value, set, number = (f.min ?: 0.0) >= 0.0)
        FieldType.TIME -> OutlinedTextField(value, set, label = { Text(f.label) }, singleLine = true,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Text), modifier = Modifier.fillMaxWidth())
        FieldType.DATE -> DateField(f.label, runCatching { LocalDate.parse(value) }.getOrNull(), { set(it?.toString().orEmpty()) })
        FieldType.YES_NO -> Row(Modifier.fillMaxWidth().clickable { set(if (value == "1") "0" else "1") }, verticalAlignment = Alignment.CenterVertically) {
            Text(f.label, Modifier.weight(1f))
            Switch(checked = value == "1", onCheckedChange = { set(if (it) "1" else "0") })
        }
        FieldType.CHOICE -> {
            // A value from somewhere else (an import, an older list) stays selectable.
            val options = listOfNotNull(if (f.blank != null) "" else null) + f.options + listOf(value).filter { it.isNotEmpty() && it !in f.options }
            val shown = if (value.isEmpty() && f.blank == null) f.options.first() else value
            Dropdown(f.label, shown, options, set, display = { if (it.isEmpty()) f.blank.orEmpty() else f.display(it) })
        }
    }
}

/** The inputs, in a card per section when the fields have sections. */
@Composable
fun FormInputs(fields: List<Field>, state: FormState, currency: String) {
    fields.groupBy { it.section }.forEach { (section, group) ->
        if (section == null) group.forEach { FormInput(it, state, currency) }
        else SectionCard(section) { group.forEach { FormInput(it, state, currency) } }
    }
}

/** A read-only view of the same fields: only those with something in them. */
@Composable
fun RecordDetails(fields: List<Field>, record: Record, currency: String) {
    fields.forEach { f ->
        val text = when (f.type) {
            FieldType.YES_NO -> if (record.bool(f.key)) "Yes" else null
            FieldType.DATE -> record.date(f.key)?.let { formatShortDate(it) }
            FieldType.MONEY -> record.dbl(f.key)?.let { formatMoney(it, currency) }
            FieldType.NUMBER -> record.dbl(f.key)?.let { FormState.number(it) }
            FieldType.CHOICE -> record.str(f.key)?.let(f.display)
            else -> record.str(f.key)
        }
        LabelValue(f.label, text)
    }
}

fun hasAny(fields: List<Field>, record: Record): Boolean =
    fields.any { if (it.type == FieldType.YES_NO) record.bool(it.key) else record.str(it.key) != null }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun BackScaffold(title: String, onBack: () -> Unit, actions: @Composable RowScope.() -> Unit = {}, content: @Composable ColumnScope.() -> Unit) {
    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(title, maxLines = 1, overflow = TextOverflow.Ellipsis) },
                navigationIcon = { IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back") } },
                actions = actions,
            )
        },
    ) { padding ->
        Column(
            Modifier.padding(padding).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            content()
            Spacer(Modifier.height(24.dp))
        }
    }
}

/**
 * Add/edit screen for one table. [extra] goes between the fields and the Save button, for links to other
 * records; [save] writes the values and returns the record's id.
 */
@Composable
fun RecordEditScreen(
    vm: PlannerViewModel,
    table: String,
    id: Long,
    title: String,
    fields: List<Field>,
    onBack: () -> Unit,
    onSaved: (Long) -> Unit,
    linkKeys: List<String> = emptyList(),
    state: FormState = rememberFormState(),
    load: RecordStore.() -> Record? = { if (id == 0L) Record.EMPTY else find(table, id) },
    save: RecordStore.(Map<String, Any?>) -> Long = { save(table, id, it) },
    before: @Composable ColumnScope.(FormState) -> Unit = {},
    extra: @Composable ColumnScope.(FormState) -> Unit = {},
) {
    var error by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(id) {
        if (!state.loaded) withContext(Dispatchers.IO) { vm.store.load() }?.let { state.load(fields, it, linkKeys) }
    }
    BackScaffold(title, onBack) {
        if (!state.loaded) return@BackScaffold
        before(state)
        FormInputs(fields, state, vm.currency)
        extra(state)
        error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        Button(
            onClick = {
                val values = try {
                    state.read(fields, linkKeys)
                } catch (e: IllegalArgumentException) {
                    error = e.message
                    return@Button
                }
                var savedId = id
                vm.write(onError = { error = it }, onDone = { onSaved(savedId) }) { savedId = vm.store.transaction { vm.store.save(values) } }
            },
            modifier = Modifier.fillMaxWidth(),
        ) { Text("Save") }
    }
}

class Choice(val id: Long, val label: String, val sub: String? = null)

/** A field that opens a searchable list. With [onAdd], a name that isn't listed can be added. */
@Composable
fun PickerField(label: String, choices: List<Choice>, selected: Long?, onChange: (Long?) -> Unit, none: String = "Not set", onAdd: ((String) -> Unit)? = null) {
    var open by remember { mutableStateOf(false) }
    val interaction = remember { MutableInteractionSource() }
    LaunchedEffect(interaction) { interaction.interactions.collect { if (it is PressInteraction.Release) open = true } }
    OutlinedTextField(
        value = choices.firstOrNull { it.id == selected }?.label ?: none,
        onValueChange = {},
        readOnly = true,
        label = { Text(label) },
        trailingIcon = {
            if (selected != null) IconButton(onClick = { onChange(null) }) { Icon(Icons.Outlined.Close, "Clear $label") }
            else IconButton(onClick = { open = true }) { Icon(Icons.Outlined.ArrowDropDown, "Choose $label") }
        },
        interactionSource = interaction,
        modifier = Modifier.fillMaxWidth(),
    )
    if (open) {
        ChoiceDialog(label, choices, emptySet(), multiple = false, onAdd = onAdd?.let { add -> { name -> open = false; add(name) } }, onDismiss = { open = false }) {
            open = false
            onChange(it.firstOrNull())
        }
    }
}

@Composable
fun ChoiceDialog(
    title: String,
    choices: List<Choice>,
    initial: Set<Long>,
    multiple: Boolean = true,
    onAdd: ((String) -> Unit)? = null,
    onDismiss: () -> Unit,
    onPick: (Set<Long>) -> Unit,
) {
    var search by remember { mutableStateOf("") }
    var chosen by remember { mutableStateOf(initial) }
    val shown = choices.filter { search.isBlank() || it.label.contains(search.trim(), true) || it.sub?.contains(search.trim(), true) == true }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (choices.size > 6 || onAdd != null) {
                    OutlinedTextField(search, { search = it }, label = { Text(if (onAdd != null) "Search or type a new name" else "Search") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                }
                val typed = search.trim()
                if (onAdd != null && typed.isNotEmpty() && choices.none { it.label.equals(typed, true) }) {
                    TextButton(onClick = { onAdd(typed) }) { Text("+ Add \"$typed\"") }
                }
                LazyColumn(Modifier.heightIn(max = 360.dp)) {
                    items(shown, key = { it.id }) { c ->
                        Row(
                            Modifier.fillMaxWidth().clickable {
                                if (multiple) chosen = if (c.id in chosen) chosen - c.id else chosen + c.id else onPick(setOf(c.id))
                            }.padding(vertical = if (multiple) 0.dp else 10.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            if (multiple) Checkbox(checked = c.id in chosen, onCheckedChange = null, modifier = Modifier.padding(12.dp))
                            Column {
                                Text(c.label)
                                c.sub?.let { Text(it, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                            }
                        }
                    }
                }
                if (shown.isEmpty() && onAdd == null) Text("Nothing to choose from.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            }
        },
        confirmButton = { if (multiple) TextButton(onClick = { onPick(chosen) }) { Text("Done") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

/** A form in a dialog, for small records that belong to another one. */
@Composable
fun FormDialog(title: String, fields: List<Field>, record: Record, currency: String, onDismiss: () -> Unit, onSave: (Map<String, Any?>) -> Unit) {
    val state = rememberFormState()
    var error by remember { mutableStateOf<String?>(null) }
    if (!state.loaded) state.load(fields, record)
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                fields.forEach { FormInput(it, state, currency) }
                error?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            }
        },
        confirmButton = {
            TextButton(onClick = {
                try {
                    onSave(state.read(fields))
                } catch (e: IllegalArgumentException) {
                    error = e.message
                }
            }) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}
