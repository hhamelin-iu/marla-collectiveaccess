"""
Database access shared by the MARLA maintenance tools.

    from marla_db import get_connection, Changer

get_connection() opens the catalog database (settings from the environment or the
gitignored .env, see marla_env.py). Changer wraps a dry-run/apply data fix and
appends every change to logs/internal_data_changes.csv, which is required for any
script that edits lab-entered data.
"""
import csv
import datetime
import os

import pymysql

from marla_env import db_password

LOG_DIR = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "logs")
INTERNAL_LOG = os.path.join(LOG_DIR, "internal_data_changes.csv")
LOG_FIELDS = ["timestamp", "change_id", "table", "row_id", "field", "value_source", "before", "after", "reason"]


def get_connection():
    return pymysql.connect(
        host=os.environ.get("CA_DB_HOST", "127.0.0.1"),
        port=int(os.environ.get("CA_DB_PORT", "3306")),
        user=os.environ.get("CA_DB_USER", "ca_user"),
        password=db_password(),
        database=os.environ.get("CA_DB_NAME", "collectiveaccess"),
        charset="utf8mb4",
        cursorclass=pymysql.cursors.DictCursor,
    )


class Changer:
    """Collects logged changes; writes nothing unless apply is true."""

    def __init__(self, conn, apply):
        self.conn = conn
        self.apply = apply
        self.rows = []

    def log(self, change_id, table, row_id, field, value_source, before, after, reason):
        self.rows.append({
            "timestamp": datetime.datetime.now().isoformat(timespec="seconds"),
            "change_id": change_id, "table": table, "row_id": row_id, "field": field,
            "value_source": value_source, "before": before, "after": after, "reason": reason,
        })
        print(f"  [{change_id}] {table}#{row_id} {field}: {before!r} -> {after!r}")

    def execute(self, sql, params=()):
        if self.apply:
            with self.conn.cursor() as cur:
                cur.execute(sql, params)

    def one(self, sql, params=()):
        with self.conn.cursor() as cur:
            cur.execute(sql, params)
            return cur.fetchone()

    def all(self, sql, params=()):
        with self.conn.cursor() as cur:
            cur.execute(sql, params)
            return cur.fetchall()

    def flush(self):
        if not self.apply:
            print(f"\nDry run: {len(self.rows)} internal changes planned. Use --apply.")
            return
        self.conn.commit()
        os.makedirs(LOG_DIR, exist_ok=True)
        new_file = not os.path.exists(INTERNAL_LOG)
        with open(INTERNAL_LOG, "a", newline="", encoding="utf-8") as f:
            w = csv.DictWriter(f, fieldnames=LOG_FIELDS)
            if new_file:
                w.writeheader()
            w.writerows(self.rows)
        print(f"\nApplied. {len(self.rows)} internal changes logged to {INTERNAL_LOG}")
