"""Builds the Android app's logbook database (divingos.db) from a DiveMate
.ddb export, so the app can be previewed with real dives before the dive
computer itself is downloaded.

    python divemate_to_app_db.py DiveMate.ddb out/divingos.db

The schema must match DiveDatabase.onCreate() (user_version 1).
DiveMate profile format: `Profile` = 12-char records, depth in cm in the
first 5 digits (position 7 is an undocumented flag, ignored); `Profile2` = 11-char
records, temperature in 0.1 °C in the first 3 digits; `ProfileInt` = seconds
between records.
"""
import json
import os
import re
import sqlite3
import sys
import time

SCHEMA = """
CREATE TABLE dives (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    number INTEGER NOT NULL DEFAULT 0,
    device_serial INTEGER,
    computer TEXT NOT NULL,
    fingerprint TEXT NOT NULL,
    started_at TEXT,
    duration_s INTEGER,
    max_depth REAL,
    avg_depth REAL,
    temp_min REAL,
    temp_max REAL,
    temp_surface REAL,
    water TEXT,
    dive_mode TEXT,
    gasmixes TEXT NOT NULL DEFAULT '[]',
    tanks TEXT NOT NULL DEFAULT '[]',
    samples TEXT NOT NULL DEFAULT '[]',
    raw BLOB,
    site TEXT,
    notes TEXT,
    imported_at INTEGER NOT NULL,
    UNIQUE (device_serial, fingerprint)
);
CREATE INDEX dives_started ON dives (started_at);
CREATE TABLE computers (
    serial INTEGER PRIMARY KEY,
    vendor TEXT NOT NULL,
    product TEXT NOT NULL,
    model INTEGER,
    firmware INTEGER,
    fingerprint TEXT,
    last_download INTEGER
);
"""


def temp(value):
    """DiveMate uses -300 for 'no reading'; anything outside plausible water temperatures is treated as missing."""
    v = num(value)
    return v if v is not None and -3 <= v <= 40 else None


def num(value):
    try:
        v = float(value)
        return v if v != 0 else None
    except (TypeError, ValueError):
        return None


def samples(profile, profile2, interval):
    if not profile:
        return []
    interval = int(interval or 4) or 4
    depths = [profile[i:i + 12] for i in range(0, len(profile) - 11, 12)]
    temps = [profile2[i:i + 11] for i in range(0, len(profile2) - 10, 11)] if profile2 else []
    out = []
    for i, rec in enumerate(depths):
        s = {"t": i * interval, "d": int(rec[:5]) / 100.0}
        if i < len(temps) and temps[i][:3].isdigit() and int(temps[i][:3]) > 0:
            s["temp"] = int(temps[i][:3]) / 10.0
        out.append(s)
    return out


def main(src, dst):
    if os.path.exists(dst):
        os.remove(dst)
    os.makedirs(os.path.dirname(dst) or ".", exist_ok=True)
    dm = sqlite3.connect(src)
    dm.row_factory = sqlite3.Row
    places = {r["ID"]: r["Place"] for r in dm.execute("SELECT ID, Place FROM Place")}
    tanks = {}
    for r in dm.execute("SELECT * FROM Tank ORDER BY SortOrd"):
        tanks.setdefault(r["LogID"], []).append(r)

    out = sqlite3.connect(dst)
    out.executescript(SCHEMA)
    out.execute("PRAGMA user_version = 1")
    now = int(time.time() * 1000)

    for r in dm.execute("SELECT * FROM Logbook ORDER BY Divedate, Entrytime"):
        computer = (r["Computer"] or "DiveMate").strip()
        m = re.search(r"(\d{5,})$", computer)
        serial = int(m.group(1)) if m else None
        label = re.sub(r"\s*\d{5,}$", "", computer).replace("Scubapro-Uwatec", "Scubapro") or "DiveMate"

        prof = samples(r["Profile"], r["Profile2"], r["ProfileInt"])
        temps = [s["temp"] for s in prof if "temp" in s]
        o2 = (num(r["O2"]) or 21) / 100.0
        tank_rows = tanks.get(r["ID"]) or []
        tank_json = [
            {k: v for k, v in {"volume": num(t["Tanksize"]), "begin": num(t["PresS"]), "end": num(t["PresE"]), "workPressure": num(t["PresW"])}.items() if v is not None}
            for t in tank_rows
        ] or ([{k: v for k, v in {"volume": num(r["Tanksize"]), "begin": num(r["PresS"]), "end": num(r["PresE"])}.items() if v is not None}]
              if num(r["PresS"]) or num(r["Tanksize"]) else [])
        time_part = (r["Entrytime"] or "00:00:00")[:8]
        minutes = num(r["Divetime"])

        out.execute(
            """INSERT OR IGNORE INTO dives (device_serial, computer, fingerprint, started_at, duration_s, max_depth, avg_depth,
                temp_min, temp_max, temp_surface, water, dive_mode, gasmixes, tanks, samples, site, notes, imported_at)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)""",
            (
                serial, f"{label} (DiveMate)", r["UUID"], f"{r['Divedate']}T{time_part}",
                int(minutes * 60) if minutes else (prof[-1]["t"] if prof else None),
                num(r["Depth"]), num(r["DepthAvg"]),
                min(temps) if temps else temp(r["Watertemp"]), max(temps) if temps else None, temp(r["Airtemp"]),
                None, "oc", json.dumps([{"o2": o2, "he": 0.0}]), json.dumps(tank_json), json.dumps(prof),
                places.get(r["PlaceID"]), (r["Comments"] or "").strip() or None, now,
            ),
        )

    out.execute(
        """UPDATE dives SET number = (SELECT COUNT(*) FROM dives d2
           WHERE COALESCE(d2.started_at,'') < COALESCE(dives.started_at,'')
              OR (COALESCE(d2.started_at,'') = COALESCE(dives.started_at,'') AND d2.id <= dives.id))"""
    )
    out.commit()
    n, p = out.execute("SELECT COUNT(*), SUM(samples != '[]') FROM dives").fetchone()
    print(f"{n} dives ({p} with profiles) -> {dst}")


if __name__ == "__main__":
    main(sys.argv[1], sys.argv[2])
