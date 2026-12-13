package com.divingos.mobile.data

import android.content.ContentValues
import android.database.Cursor
import java.time.LocalDate
import java.time.temporal.ChronoUnit

/** Same lists as the website's EquipmentService / MaintenanceService. */
object EquipmentOptions {
    val TYPES = listOf("Regulator", "BCD", "Dive Computer", "Wetsuit", "Cylinder", "Fins", "Mask", "SMB", "Reel", "Camera", "Light", "Other")
    val STATUSES = listOf("Active", "Retired", "Sold", "Lost", "Broken")
    val SERVICE_TYPES = listOf("Service", "Repair", "Inspection", "Replacement", "Other")
    const val DUE_SOON_DAYS = 30L
}

data class EquipmentItem(
    val id: Long = 0,
    val type: String = "Other",
    val manufacturer: String? = null,
    val model: String? = null,
    val serialNumber: String? = null,
    val purchaseDate: LocalDate? = null,
    val purchasePrice: Double? = null,
    val warrantyExpires: LocalDate? = null,
    val supplier: String? = null,
    val status: String = "Active",
    val notes: String? = null,
    /** Earliest upcoming due date from this item's service records (filled by list queries). */
    val nextServiceDue: LocalDate? = null,
) {
    val displayName: String
        get() = listOfNotNull(manufacturer, model).joinToString(" ").ifBlank { type }
}

data class ServiceRecord(
    val id: Long = 0,
    val equipmentId: Long,
    val type: String = "Service",
    val provider: String? = null,
    val serviceDate: LocalDate? = null,
    val cost: Double? = null,
    val notes: String? = null,
    val nextDueDate: LocalDate? = null,
    val intervalDays: Int? = null,
)

enum class ServiceUrgency { NONE, OK, DUE_SOON, OVERDUE }

fun serviceUrgency(due: LocalDate?, today: LocalDate = LocalDate.now()): ServiceUrgency = when {
    due == null -> ServiceUrgency.NONE
    due.isBefore(today) -> ServiceUrgency.OVERDUE
    ChronoUnit.DAYS.between(today, due) <= EquipmentOptions.DUE_SOON_DAYS -> ServiceUrgency.DUE_SOON
    else -> ServiceUrgency.OK
}

class EquipmentRepository(private val helper: DiveDatabase) {

    /**
     * Next due date = the latest service record's due date per item, so an
     * old reminder stops counting once a newer service has been logged.
     */
    fun list(): List<EquipmentItem> = helper.readableDatabase.rawQuery(
        """
        SELECT e.*, (
            SELECT m.next_due_date FROM equipment_maintenance m
            WHERE m.equipment_id = e.id
            ORDER BY COALESCE(m.service_date, '') DESC, m.id DESC LIMIT 1
        ) AS next_due
        FROM equipment e
        ORDER BY CASE e.status WHEN 'Active' THEN 0 ELSE 1 END, e.equipment_type, e.manufacturer, e.model
        """.trimIndent(),
        null,
    ).use { c -> generateSequence { if (c.moveToNext()) c.toItem() else null }.toList() }

    fun get(id: Long): EquipmentItem? = list().firstOrNull { it.id == id }

    fun save(item: EquipmentItem): Long {
        val values = ContentValues().apply {
            put("equipment_type", item.type)
            put("manufacturer", item.manufacturer.clean())
            put("model", item.model.clean())
            put("serial_number", item.serialNumber.clean())
            put("purchase_date", item.purchaseDate?.toString())
            put("purchase_price", item.purchasePrice)
            put("warranty_expires", item.warrantyExpires?.toString())
            put("supplier", item.supplier.clean())
            put("status", item.status)
            put("notes", item.notes.clean())
            put("updated_at", System.currentTimeMillis())
        }
        val db = helper.writableDatabase
        return if (item.id == 0L) {
            values.put("created_at", System.currentTimeMillis())
            db.insertOrThrow("equipment", null, values)
        } else {
            db.update("equipment", values, "id = ?", arrayOf(item.id.toString()))
            item.id
        }
    }

    fun delete(id: Long) {
        helper.writableDatabase.delete("equipment", "id = ?", arrayOf(id.toString()))
    }

    fun services(equipmentId: Long): List<ServiceRecord> = helper.readableDatabase.rawQuery(
        "SELECT * FROM equipment_maintenance WHERE equipment_id = ? ORDER BY COALESCE(service_date, '') DESC, id DESC",
        arrayOf(equipmentId.toString()),
    ).use { c ->
        generateSequence {
            if (!c.moveToNext()) null else ServiceRecord(
                id = c.long("id"),
                equipmentId = c.long("equipment_id"),
                type = c.str("maintenance_type") ?: "Service",
                provider = c.str("provider"),
                serviceDate = c.date("service_date"),
                cost = c.dbl("cost"),
                notes = c.str("notes"),
                nextDueDate = c.date("next_due_date"),
                intervalDays = c.int("service_interval_days"),
            )
        }.toList()
    }

    /** Like the website: when no due date is given, it is suggested from service date + interval. */
    fun addService(record: ServiceRecord) {
        val due = record.nextDueDate
            ?: if (record.serviceDate != null && record.intervalDays != null) record.serviceDate.plusDays(record.intervalDays.toLong()) else null
        helper.writableDatabase.insertOrThrow("equipment_maintenance", null, ContentValues().apply {
            put("equipment_id", record.equipmentId)
            put("maintenance_type", record.type)
            put("provider", record.provider.clean())
            put("service_date", record.serviceDate?.toString())
            put("cost", record.cost)
            put("notes", record.notes.clean())
            put("next_due_date", due?.toString())
            put("service_interval_days", record.intervalDays)
            put("created_at", System.currentTimeMillis())
        })
    }

    fun deleteService(id: Long) {
        helper.writableDatabase.delete("equipment_maintenance", "id = ?", arrayOf(id.toString()))
    }

    private fun Cursor.toItem() = EquipmentItem(
        id = long("id"),
        type = str("equipment_type") ?: "Other",
        manufacturer = str("manufacturer"),
        model = str("model"),
        serialNumber = str("serial_number"),
        purchaseDate = date("purchase_date"),
        purchasePrice = dbl("purchase_price"),
        warrantyExpires = date("warranty_expires"),
        supplier = str("supplier"),
        status = str("status") ?: "Active",
        notes = str("notes"),
        nextServiceDue = date("next_due"),
    )
}

internal fun String?.clean(): String? = this?.trim()?.ifEmpty { null }

internal fun Cursor.idx(name: String) = getColumnIndexOrThrow(name)
internal fun Cursor.long(name: String): Long = getLong(idx(name))
internal fun Cursor.str(name: String): String? = idx(name).let { if (isNull(it)) null else getString(it) }
internal fun Cursor.dbl(name: String): Double? = idx(name).let { if (isNull(it)) null else getDouble(it) }
internal fun Cursor.int(name: String): Int? = idx(name).let { if (isNull(it)) null else getInt(it) }
internal fun Cursor.bool(name: String): Boolean = getInt(idx(name)) != 0
internal fun Cursor.date(name: String): LocalDate? = str(name)?.let { runCatching { LocalDate.parse(it.take(10)) }.getOrNull() }
