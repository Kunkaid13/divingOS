package com.divingos.mobile.data

/**
 * Reads the website's own dive-site and species CSV files (same headers as its import templates),
 * so one file fills both. Existing records only get their empty fields filled in.
 */
class CsvImport(private val store: RecordStore) {
    class Result(val kind: String, val added: Int, val completed: Int, val links: Int, val skipped: Int) {
        val summary: String
            get() = listOfNotNull(
                "$added $kind added",
                completed.takeIf { it > 0 }?.let { "$it completed" },
                links.takeIf { it > 0 }?.let { "$it species linked to sites" },
                skipped.takeIf { it > 0 }?.let { "$it rows without a name skipped" },
            ).joinToString(", ") + "."
    }

    fun import(text: String): Result {
        val rows = parse(text.removePrefix("﻿"))
        val headers = rows.firstOrNull()?.map { it.trim().lowercase().replace(Regex("[^a-z0-9]+"), "_").trim('_') }.orEmpty()
        val records = rows.drop(1).map { cells -> headers.zip(cells.map(String::trim)).filter { it.second.isNotEmpty() }.toMap() }.filter { it.isNotEmpty() }
        return store.transaction {
            when {
                "common_name" in headers -> species(records)
                "name" in headers -> sites(records)
                else -> throw IllegalArgumentException("This isn't a dive-site or species file. The first row needs a \"name\" or \"common_name\" column.")
            }
        }
    }

    private fun sites(rows: List<Map<String, String>>): Result {
        var added = 0; var completed = 0; var links = 0; var skipped = 0
        rows.forEach { row ->
            val name = row["name"]
            if (name == null) { skipped++; return@forEach }
            val values = values(row, Forms.SITE)
            val existing = store.siteByName(name)
            val id = upsert("dive_sites", existing, values) { completed++ }
            if (existing == null) added++
            (row["species"] ?: "").split(';', '\n').forEach { part ->
                val (speciesName, likelihood) = named(part) ?: return@forEach
                val species = store.speciesByName(speciesName)?.id ?: store.save("species", 0, mapOf("common_name" to speciesName))
                if (store.linkSpecies(id, species, likelihood)) links++
            }
        }
        return Result("dive sites", added, completed, links, skipped)
    }

    private fun species(rows: List<Map<String, String>>): Result {
        var added = 0; var completed = 0; var links = 0; var skipped = 0
        rows.forEach { raw ->
            val name = raw["common_name"]
            if (name == null) { skipped++; return@forEach }
            val row = raw.mapKeys { (k, _) -> ALIASES[k] ?: k }
            val existing = store.speciesByName(name) ?: row["scientific_name"]?.let { store.speciesByName(it) }
            var values = values(row, Forms.SPECIES)
            if (row["wanted"] != null) values = values + ("is_wanted" to yes(row["wanted"]))
            if (existing?.bool("is_catalogue") == true) values = values.filterKeys { it == "is_wanted" }
            val id = upsert("species", existing, values) { completed++ }
            if (existing == null) added++
            (row["dive_sites"] ?: "").split(';', '\n').forEach { part ->
                val (siteName, likelihood) = named(part) ?: return@forEach
                val site = store.siteByName(siteName)?.id ?: store.save("dive_sites", 0, mapOf("name" to siteName))
                if (store.linkSpecies(site, id, likelihood)) links++
            }
        }
        // Groups may come after their members in the file.
        rows.forEach { row ->
            val parent = row["group"]?.let { store.speciesByName(it) } ?: return@forEach
            val child = row["common_name"]?.let { store.speciesByName(it) } ?: return@forEach
            if (child.id != parent.id && !child.bool("is_catalogue") && child.long("parent_species_id") == null) {
                store.save("species", child.id, mapOf("parent_species_id" to parent.id))
            }
        }
        return Result("species", added, completed, links, skipped)
    }

    private fun upsert(table: String, existing: Record?, values: Map<String, Any?>, onCompleted: () -> Unit): Long {
        if (existing == null) return store.save(table, 0, values)
        val missing = values.filter { (k, v) -> v != null && v != false && (existing.str(k) == null || (v == true && !existing.bool(k))) }
        if (missing.isNotEmpty()) {
            store.save(table, existing.id, missing)
            onCompleted()
        }
        return existing.id
    }

    private fun values(row: Map<String, String>, fields: List<Field>): Map<String, Any?> = fields.mapNotNull { f ->
        val text = row[f.key] ?: return@mapNotNull null
        f.key to when (f.type) {
            FieldType.NUMBER -> text.replace(',', '.').toDoubleOrNull()?.takeIf { (f.min == null || it >= f.min) && (f.max == null || it <= f.max) } ?: return@mapNotNull null
            FieldType.YES_NO -> yes(text)
            FieldType.CHOICE -> f.options.firstOrNull { it.equals(text, ignoreCase = true) } ?: return@mapNotNull null
            else -> text
        }
    }.toMap()

    /** "Potato Grouper | Common" → name and likelihood. */
    private fun named(part: String): Pair<String, String?>? {
        val bits = part.split('|').map(String::trim)
        val name = bits[0].ifEmpty { return null }
        return name to bits.getOrNull(1)?.let { l -> Forms.LIKELIHOODS.firstOrNull { it.equals(l, ignoreCase = true) } }
    }

    private fun yes(text: String?) = text?.lowercase() in setOf("1", "y", "yes", "true", "x", "wanted")

    companion object {
        private val ALIASES = mapOf(
            "depth_min_m" to "depth_range_min_m", "depth_max_m" to "depth_range_max_m", "distribution" to "geographic_distribution",
        )

        /** RFC 4180: quoted fields may hold separators, doubled quotes and line breaks. Accepts ; or , as separator. */
        fun parse(text: String): List<List<String>> {
            val firstLine = text.lineSequence().firstOrNull().orEmpty()
            val separator = if (firstLine.count { it == ';' } > firstLine.count { it == ',' }) ';' else ','
            val rows = mutableListOf<List<String>>()
            var row = mutableListOf<String>()
            val cell = StringBuilder()
            var quoted = false
            var i = 0
            fun endRow() {
                row.add(cell.toString()); cell.clear()
                if (row.any { it.isNotBlank() }) rows.add(row)
                row = mutableListOf()
            }
            while (i < text.length) {
                val c = text[i]
                when {
                    quoted && c == '"' && text.getOrNull(i + 1) == '"' -> { cell.append('"'); i++ }
                    c == '"' -> quoted = !quoted
                    quoted -> cell.append(c)
                    c == separator -> { row.add(cell.toString()); cell.clear() }
                    c == '\n' -> endRow()
                    c != '\r' -> cell.append(c)
                }
                i++
            }
            if (cell.isNotEmpty() || row.isNotEmpty()) endRow()
            return rows
        }
    }
}
