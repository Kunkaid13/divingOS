package com.divingos.mobile.ui

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.RowScope
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.PrimaryTabRow
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Tab
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp

/** One of the five main sections. The pages under it are tabs, grouped as on the website. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Hub(title: String, tabs: List<String>, navigate: (String) -> Unit, page: @Composable (Int) -> Unit) {
    var selected by rememberSaveable { mutableIntStateOf(0) }
    var menu by remember { mutableStateOf(false) }
    Scaffold(
        topBar = {
            Column {
                TopAppBar(
                    title = { Text(title) },
                    actions = {
                        Box {
                            IconButton(onClick = { menu = true }) { Icon(Icons.Outlined.MoreVert, "More") }
                            DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                                listOf(
                                    "Import from a dive computer" to "import", "Import from the website" to "import-website", "Export for the website" to "export",
                                    "Import sites or species (CSV)" to "import-csv", "App updates" to "updates",
                                )
                                    .forEach { (label, route) -> DropdownMenuItem(text = { Text(label) }, onClick = { menu = false; navigate(route) }) }
                            }
                        }
                    },
                )
                UpdateNotice { navigate("updates") }
                if (tabs.size > 1) {
                    PrimaryTabRow(selectedTabIndex = selected) {
                        tabs.forEachIndexed { i, label -> Tab(selected = selected == i, onClick = { selected = i }, unselectedContentColor = MaterialTheme.colorScheme.onSurfaceVariant, text = { Text(label) }) }
                    }
                }
            }
        },
    ) { padding -> Box(Modifier.padding(padding)) { page(selected) } }
}

/** The list inside a hub tab, with its add button. */
@Composable
fun ListPage(addLabel: String?, onAdd: () -> Unit, content: LazyListScope.() -> Unit) {
    Scaffold(
        contentWindowInsets = WindowInsets(0),
        floatingActionButton = { if (addLabel != null) ExtendedFloatingActionButton(onClick = onAdd, icon = { Icon(Icons.Filled.Add, addLabel) }, text = { Text(addLabel) }) },
    ) { padding ->
        LazyColumn(
            Modifier.padding(padding),
            contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 12.dp, bottom = 96.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
            content = content,
        )
    }
}

@Composable
fun RowCard(title: String, sub: String?, onClick: (() -> Unit)?, trailing: @Composable () -> Unit = {}, body: @Composable ColumnScope.() -> Unit = {}) {
    Card(
        Modifier.fillMaxWidth().let { if (onClick != null) it.clickable(onClick = onClick) else it },
        colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
    ) {
        Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(10.dp)) {
            Column(Modifier.weight(1f), verticalArrangement = Arrangement.spacedBy(2.dp)) {
                Text(title, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
                if (!sub.isNullOrBlank()) Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                body()
            }
            trailing()
        }
    }
}

@Composable
fun Muted(text: String) = Text(text, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)

/** Material's outlined button writes in grey, which reads as disabled on this dark theme. */
@Composable
fun OutlinedButton(onClick: () -> Unit, modifier: Modifier = Modifier, enabled: Boolean = true, content: @Composable RowScope.() -> Unit) =
    androidx.compose.material3.OutlinedButton(onClick, modifier, enabled, colors = ButtonDefaults.outlinedButtonColors(contentColor = MaterialTheme.colorScheme.primary), content = content)
