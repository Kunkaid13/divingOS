package com.divingos.mobile

import android.content.Intent
import android.graphics.Color
import android.hardware.usb.UsbManager
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.SystemBarStyle
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.EmojiEvents
import androidx.compose.material.icons.outlined.FlightTakeoff
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.ScubaDiving
import androidx.compose.material.icons.outlined.TravelExplore
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.lifecycle.lifecycleScope
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavGraphBuilder
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.divingos.mobile.data.AppUpdate
import com.divingos.mobile.ui.AppViewModel
import com.divingos.mobile.ui.BucketDetailScreen
import com.divingos.mobile.ui.BucketEditScreen
import com.divingos.mobile.ui.BucketList
import com.divingos.mobile.ui.CertificationDetailScreen
import com.divingos.mobile.ui.CertificationEditScreen
import com.divingos.mobile.ui.CertificationList
import com.divingos.mobile.ui.CsvImportScreen
import com.divingos.mobile.ui.DiveDetailScreen
import com.divingos.mobile.ui.DiveEditScreen
import com.divingos.mobile.ui.DiveList
import com.divingos.mobile.ui.DivingOsTheme
import com.divingos.mobile.ui.EquipmentDetailScreen
import com.divingos.mobile.ui.EquipmentEditScreen
import com.divingos.mobile.ui.EquipmentList
import com.divingos.mobile.ui.ExportScreen
import com.divingos.mobile.ui.GoalList
import com.divingos.mobile.ui.GoalNewScreen
import com.divingos.mobile.ui.Hub
import com.divingos.mobile.ui.ImportScreen
import com.divingos.mobile.ui.MaintenancePage
import com.divingos.mobile.ui.PlannerViewModel
import com.divingos.mobile.ui.SiteDetailScreen
import com.divingos.mobile.ui.SiteEditScreen
import com.divingos.mobile.ui.SiteList
import com.divingos.mobile.ui.SpeciesDetailScreen
import com.divingos.mobile.ui.SpeciesEditScreen
import com.divingos.mobile.ui.SpeciesList
import com.divingos.mobile.ui.StatisticsPage
import com.divingos.mobile.ui.TripDetailScreen
import com.divingos.mobile.ui.TripDetailsEditScreen
import com.divingos.mobile.ui.TripEditScreen
import com.divingos.mobile.ui.TripList
import com.divingos.mobile.ui.UpdateScreen
import com.divingos.mobile.ui.WebsiteImportScreen
import kotlinx.coroutines.launch

private data class TopLevel(val route: String, val label: String, val icon: ImageVector)

/** The website's menu groups. Social, journal, and tides and weather are website-only. */
private val TOP_LEVEL = listOf(
    TopLevel("dives", "Dive", Icons.Outlined.ScubaDiving),
    TopLevel("trips", "Plan", Icons.Outlined.FlightTakeoff),
    TopLevel("explore", "Explore", Icons.Outlined.TravelExplore),
    TopLevel("gear", "Gear", Icons.Outlined.Inventory2),
    TopLevel("progress", "Progress", Icons.Outlined.EmojiEvents),
)

class MainActivity : ComponentActivity() {
    private val vm: AppViewModel by viewModels()
    private val planner: PlannerViewModel by viewModels()

    /** Set when the app was opened by plugging in a cradle, so it jumps straight to Import. */
    private var openImport by mutableStateOf(false)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        // The app is always dark, like the website, so the system bars need light icons.
        enableEdgeToEdge(SystemBarStyle.dark(Color.TRANSPARENT), SystemBarStyle.dark(Color.TRANSPARENT))
        planner.onDivesChanged = vm::refresh
        openImport = intent.isUsbAttach()
        lifecycleScope.launch { AppUpdate.checkDaily(applicationContext) }

        setContent {
            DivingOsTheme {
                val nav = rememberNavController()
                val go = { target: String -> nav.navigate(target) }
                val back: () -> Unit = { nav.popBackStack() }
                val current by nav.currentBackStackEntryAsState()
                val route = current?.destination?.route

                LaunchedEffect(openImport) {
                    if (openImport) {
                        openImport = false
                        nav.navigate("import") { launchSingleTop = true }
                    }
                }

                Scaffold(
                    contentWindowInsets = WindowInsets(0),
                    bottomBar = {
                        if (TOP_LEVEL.any { it.route == route }) {
                            NavigationBar {
                                TOP_LEVEL.forEach { item ->
                                    NavigationBarItem(
                                        selected = route == item.route,
                                        onClick = {
                                            nav.navigate(item.route) {
                                                popUpTo(nav.graph.findStartDestination().id) { saveState = true }
                                                launchSingleTop = true
                                                restoreState = true
                                            }
                                        },
                                        icon = { Icon(item.icon, null) },
                                        label = { Text(item.label) },
                                        colors = NavigationBarItemDefaults.colors(selectedTextColor = MaterialTheme.colorScheme.onSurface),
                                    )
                                }
                            }
                        }
                    },
                ) { padding ->
                    NavHost(
                        nav,
                        startDestination = "dives",
                        modifier = Modifier.padding(padding).let { if (TOP_LEVEL.any { it.route == route }) it.consumeWindowInsets(WindowInsets.navigationBars) else it },
                    ) {
                        composable("dives") {
                            Hub("Dive", listOf("Log", "Sites"), go) { if (it == 0) DiveList(vm, go) else SiteList(planner, go) }
                        }
                        page("dive/{id}") { id -> DiveDetailScreen(vm, planner, id, back, go) }
                        page("dive-edit/{id}") { id ->
                            DiveEditScreen(planner, id, back, onSaved = { saved ->
                                if (id == 0L) nav.navigate("dive/$saved") { popUpTo("dives") } else nav.popBackStack()
                            })
                        }
                        page("site/{id}") { id -> SiteDetailScreen(planner, id, back, go) }
                        page("site-edit/{id}") { id -> SiteEditScreen(planner, id, back, nav.afterSave("site", id)) }
                        composable("import-csv") { CsvImportScreen(planner, back) }
                        composable("export") { ExportScreen(planner, back) }
                        composable("import-website") { WebsiteImportScreen(planner, back) }
                        composable("updates") { UpdateScreen(back) }

                        composable("explore") {
                            Hub("Explore", listOf("Species", "Bucket list"), go) { if (it == 0) SpeciesList(planner, go) else BucketList(planner, go) }
                        }
                        page("species/{id}") { id -> SpeciesDetailScreen(planner, id, back, go) }
                        page("species-edit/{id}") { id -> SpeciesEditScreen(planner, id, back, nav.afterSave("species", id)) }
                        page("bucket/{id}") { id -> BucketDetailScreen(planner, id, back, go) }
                        page("bucket-edit/{id}") { id -> BucketEditScreen(planner, id, back, nav.afterSave("bucket", id)) }

                        composable("progress") {
                            Hub("Progress", listOf("Certifications", "Goals", "Statistics"), go) {
                                when (it) {
                                    0 -> CertificationList(planner, go)
                                    1 -> GoalList(planner, go)
                                    else -> StatisticsPage(planner, go)
                                }
                            }
                        }
                        page("cert/{id}") { id -> CertificationDetailScreen(planner, id, back, go) }
                        page("cert-edit/{id}") { id -> CertificationEditScreen(planner, id, back, nav.afterSave("cert", id)) }
                        composable("goal-new") { GoalNewScreen(planner, back, onSaved = { nav.popBackStack() }) }

                        composable("import") {
                            ImportScreen(vm, onBack = { nav.popBackStack() }, onFinished = { planner.refresh(); nav.popBackStack("dives", inclusive = false) })
                        }

                        composable("trips") {
                            Hub("Plan", listOf("Trips"), go) { TripList(planner, onOpen = { nav.navigate("trip/$it") }, onAdd = { nav.navigate("trip-new") }) }
                        }
                        composable("trip-new") {
                            TripEditScreen(planner, null, onBack = { nav.popBackStack() }, onSaved = { id ->
                                nav.navigate("trip/$id") { popUpTo("trips") }
                            })
                        }
                        composable("trip/{id}", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            val id = entry.arguments!!.getLong("id")
                            TripDetailScreen(
                                planner, id,
                                onBack = { nav.popBackStack() },
                                onEdit = { nav.navigate("trip/$id/edit") },
                                onEditDetails = { nav.navigate("trip-details/$id") },
                                onOpenDive = { nav.navigate("dive/$it") },
                            )
                        }
                        composable("trip/{id}/edit", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            TripEditScreen(planner, entry.arguments!!.getLong("id"), onBack = { nav.popBackStack() }, onSaved = { nav.popBackStack() })
                        }

                        page("trip-details/{id}") { id -> TripDetailsEditScreen(planner, id, back) }

                        composable("gear") {
                            Hub("Gear", listOf("Equipment", "Maintenance"), go) {
                                if (it == 0) EquipmentList(planner, onOpen = { id -> nav.navigate("equipment/$id") }, onAdd = { nav.navigate("equipment-new") }) else MaintenancePage(planner, go)
                            }
                        }
                        composable("equipment-new") {
                            EquipmentEditScreen(planner, null, onBack = { nav.popBackStack() }, onSaved = { id ->
                                nav.navigate("equipment/$id") { popUpTo("gear") }
                            })
                        }
                        composable("equipment/{id}", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            val id = entry.arguments!!.getLong("id")
                            EquipmentDetailScreen(planner, id, onBack = { nav.popBackStack() }, onEdit = { nav.navigate("equipment/$id/edit") })
                        }
                        composable("equipment/{id}/edit", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            EquipmentEditScreen(planner, entry.arguments!!.getLong("id"), onBack = { nav.popBackStack() }, onSaved = { nav.popBackStack() })
                        }
                    }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        if (intent.isUsbAttach()) openImport = true
    }

    private fun Intent?.isUsbAttach() = this?.action == UsbManager.ACTION_USB_DEVICE_ATTACHED
}

/** A screen for one record: its id is the last part of the route (0 for a new one on edit screens). */
private fun NavGraphBuilder.page(route: String, content: @Composable (Long) -> Unit) =
    composable(route, arguments = listOf(navArgument("id") { type = NavType.LongType })) { content(it.arguments!!.getLong("id")) }

/** A new record opens its page in place of the form; an edited one goes back to the page it came from. */
private fun NavHostController.afterSave(page: String, id: Long): (Long) -> Unit = { saved ->
    if (id == 0L) navigate("$page/$saved") { popUpTo("$page-edit/{id}") { inclusive = true } } else popBackStack()
}
