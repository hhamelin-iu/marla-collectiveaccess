#!/usr/bin/env python3
"""
Append changes made by a PHP tool to logs/internal_data_changes.csv.

    podman exec -u www-data marla-ca-web php /tmp/add_system_part.php 1007 --apply | python3 tools/log_changes.py

Reads one JSON object per line with the log's columns (change_id, table, row_id, field,
value_source, before, after, reason); other lines are passed through to stdout.
"""
import json
import sys

from marla_db import Changer


class _NoDb:  # the PHP tool already wrote to the database; Changer only needs to log
    def commit(self):
        pass


ch = Changer(_NoDb(), True)
for line in sys.stdin:
    try:
        r = json.loads(line)
    except ValueError:
        sys.stdout.write(line)
        continue
    ch.log(r["change_id"], r["table"], r["row_id"], r["field"], r.get("value_source", ""), r.get("before", ""), r.get("after", ""), r.get("reason", ""))
if ch.rows:
    ch.flush()
