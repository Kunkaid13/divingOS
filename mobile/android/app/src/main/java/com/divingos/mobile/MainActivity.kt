package com.divingos.mobile

import android.content.Intent
import android.hardware.usb.UsbManager
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.navigationBars
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.FlightTakeoff
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.ScubaDiving
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.navigation.NavGraph.Companion.findStartDestination
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.divingos.mobile.ui.AppViewModel
import com.divingos.mobile.ui.DiveDetailScreen
import com.divingos.mobile.ui.DiveListScreen
import com.divingos.mobile.ui.DivingOsTheme
import com.divingos.mobile.ui.EquipmentDetailScreen
import com.divingos.mobile.ui.EquipmentEditScreen
import com.divingos.mobile.ui.EquipmentListScreen
import com.divingos.mobile.ui.ImportScreen
import com.divingos.mobile.ui.PlannerViewModel
import com.divingos.mobile.ui.TripDetailScreen
import com.divingos.mobile.ui.TripEditScreen
import com.divingos.mobile.ui.TripListScreen

private data class TopLevel(val route: String, val label: String, val icon: ImageVector)

private val TOP_LEVEL = listOf(
    TopLevel("dives", "Logbook", Icons.Outlined.ScubaDiving),
    TopLevel("trips", "Trips", Icons.Outlined.FlightTakeoff),
    TopLevel("equipment", "Equipment", Icons.Outlined.Inventory2),
)

class MainActivity : ComponentActivity() {
    private val vm: AppViewModel by viewModels()
    private val planner: PlannerViewModel by viewModels()

    /** Set when the app was opened by plugging in a cradle, so it jumps straight to Import. */
    private var openImport by mutableStateOf(false)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        openImport = intent.isUsbAttach()

        setContent {
            DivingOsTheme {
                val nav = rememberNavController()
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
                            DiveListScreen(vm, onOpenDive = { nav.navigate("dive/$it") }, onImport = { nav.navigate("import") })
                        }
                        composable("dive/{id}", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            DiveDetailScreen(vm, entry.arguments!!.getLong("id"), onBack = { nav.popBackStack() })
                        }
                        composable("import") {
                            ImportScreen(vm, onBack = { nav.popBackStack() }, onFinished = { nav.popBackStack("dives", inclusive = false) })
                        }

                        composable("trips") {
                            TripListScreen(planner, onOpen = { nav.navigate("trip/$it") }, onAdd = { nav.navigate("trip-new") })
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
                                onOpenDive = { nav.navigate("dive/$it") },
                            )
                        }
                        composable("trip/{id}/edit", arguments = listOf(navArgument("id") { type = NavType.LongType })) { entry ->
                            TripEditScreen(planner, entry.arguments!!.getLong("id"), onBack = { nav.popBackStack() }, onSaved = { nav.popBackStack() })
                        }

                        composable("equipment") {
                            EquipmentListScreen(planner, onOpen = { nav.navigate("equipment/$it") }, onAdd = { nav.navigate("equipment-new") })
                        }
                        composable("equipment-new") {
                            EquipmentEditScreen(planner, null, onBack = { nav.popBackStack() }, onSaved = { id ->
                                nav.navigate("equipment/$id") { popUpTo("equipment") }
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
