#!/usr/bin/env python3
"""
MARLA - The ROM Collection: Provenance & Multi-Source Artwork Management Tool
Author: MARLA Catalog Automation
License: Institutional / Open Source

Manages field-level and asset-level metadata provenance in CollectiveAccess.
Supports auditing data sources, exporting source backups, surgically purging 
specific external sources without touching internal data, and toggling primary 
artwork source preferences (SteamGridDB vs MobyGames).
"""

import sys
import os
import json
import argparse
import pymysql

# Database defaults matching MARLA container network
DB_CONFIG = {
    "host": os.environ.get("CA_DB_HOST", "127.0.0.1"),
    "port": int(os.environ.get("CA_DB_PORT", "3306")),
    "user": os.environ.get("CA_DB_USER", "ca_user"),
    "password": os.environ.get("CA_DB_PASSWORD", "<DB_PASSWORD>"),
    "database": os.environ.get("CA_DB_NAME", "collectiveaccess"),
    "charset": "utf8mb4",
    "cursorclass": pymysql.cursors.DictCursor
}

def get_connection():
    return pymysql.connect(**DB_CONFIG)

def get_source_item_ids(conn):
    """Retrieves mapping of source codes to ca_list_items.item_id across source lists."""
    mapping = {"occurrence_sources": {}, "object_sources": {}, "object_representation_sources": {}, "metadata_sources": {}}
    with conn.cursor() as cur:
        cur.execute("""
            SELECT l.list_code, li.item_id, li.idno 
            FROM ca_lists l 
            JOIN ca_list_items li ON l.list_id = li.list_id 
            WHERE l.list_code IN ('occurrence_sources', 'object_sources', 'object_representation_sources', 'metadata_sources');
        """)
        for row in cur.fetchall():
            list_code = row["list_code"]
            code = row["idno"]
            item_id = row["item_id"]
            if list_code in mapping:
                mapping[list_code][code] = item_id
    return mapping

def audit_catalog(conn):
    """Outputs a comprehensive report of metadata and media provenance."""
    print("=" * 70)
    print(" MARLA Catalog Provenance Audit Report")
    print("=" * 70)
    
    with conn.cursor() as cur:
        # 1. Attributes by Source
        print("\n[1] Field Attributes Provenance (ca_attributes.value_source):")
        cur.execute("""
            SELECT COALESCE(NULLIF(value_source, ''), '(unassigned)') AS src, count(*) AS cnt 
            FROM ca_attributes 
            GROUP BY src 
            ORDER BY cnt DESC;
        """)
        for row in cur.fetchall():
            print(f"    - {row['src']:<25}: {row['cnt']:>6} fields")

        # 2. Objects by Source
        print("\n[2] Physical Catalog Objects Provenance (ca_objects):")
        cur.execute("""
            SELECT COALESCE(li.idno, 'legacy_null') AS src, count(*) AS cnt 
            FROM ca_objects o 
            LEFT JOIN ca_list_items li ON o.source_id = li.item_id 
            GROUP BY src 
            ORDER BY cnt DESC;
        """)
        for row in cur.fetchall():
            print(f"    - {row['src']:<25}: {row['cnt']:>6} objects")

        # 3. Occurrences (Works) by Source
        print("\n[3] Intellectual Works Provenance (ca_occurrences):")
        cur.execute("""
            SELECT COALESCE(li.idno, 'legacy_null') AS src, count(*) AS cnt 
            FROM ca_occurrences occ 
            LEFT JOIN ca_list_items li ON occ.source_id = li.item_id 
            GROUP BY src 
            ORDER BY cnt DESC;
        """)
        for row in cur.fetchall():
            print(f"    - {row['src']:<25}: {row['cnt']:>6} works")

        # 4. Media Representations by Source
        print("\n[4] Media Representations & Artwork (ca_object_representations):")
        cur.execute("""
            SELECT COALESCE(li.idno, 'legacy_null') AS src, count(*) AS cnt 
            FROM ca_object_representations r 
            LEFT JOIN ca_list_items li ON r.source_id = li.item_id 
            GROUP BY src 
            ORDER BY cnt DESC;
        """)
        reps = cur.fetchall()
        if reps:
            for row in reps:
                print(f"    - {row['src']:<25}: {row['cnt']:>6} assets")
        else:
            print("    (No media representations currently stored)")

        # 5. Primary Cover Art Preference Breakdown
        print("\n[5] Primary Browse Thumbnail Breakdown:")
        cur.execute("""
            SELECT COALESCE(li.idno, 'unassigned') AS src, count(*) AS cnt 
            FROM ca_object_representations_x_occurrences ro 
            JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
            LEFT JOIN ca_list_items li ON r.source_id = li.item_id 
            WHERE ro.is_primary = 1 
            GROUP BY src 
            ORDER BY cnt DESC;
        """)
        primary_breakdown = cur.fetchall()
        if primary_breakdown:
            for row in primary_breakdown:
                print(f"    - Primary Cover [{row['src']}]: {row['cnt']:>6} titles")
        else:
            print("    (No primary representations currently active)")

        # 6. External System Authority IDs
        print("\n[6] External Authority Database Keys:")
        for elem_code in ['igdb_id', 'steamgriddb_id', 'wikidata_id', 'mobygames_id', 'bgg_id', 'tmdb_id']:
            cur.execute("""
                SELECT count(*) AS cnt 
                FROM ca_attribute_values v 
                JOIN ca_metadata_elements e ON v.element_id = e.element_id 
                WHERE e.element_code = %s AND v.value_longtext1 IS NOT NULL AND v.value_longtext1 != '';
            """, (elem_code,))
            res = cur.fetchone()
            print(f"    - {elem_code:<25}: {res['cnt']:>6} values")

    print("\n" + "=" * 70)

def set_primary_image_source(conn, preferred_source):
    """
    Toggles the primary representation across all works.
    Promotes the preferred source to is_primary = 1 (rank = 1),
    and demotes other sources to is_primary = 0 (rank = 2).
    """
    preferred_source = preferred_source.lower()
    source_map = get_source_item_ids(conn).get("object_representation_sources", {})
    if preferred_source not in source_map:
        print(f"ERROR: Unknown source '{preferred_source}'. Available: {list(source_map.keys())}")
        return False

    preferred_item_id = source_map[preferred_source]
    print(f"Setting primary cover artwork preference to: '{preferred_source}' (item_id: {preferred_item_id})...")

    with conn.cursor() as cur:
        # Find occurrences with multiple representations
        cur.execute("""
            SELECT occurrence_id 
            FROM ca_object_representations_x_occurrences 
            GROUP BY occurrence_id 
            HAVING count(*) > 1;
        """)
        multi_occurrences = [row["occurrence_id"] for row in cur.fetchall()]
        print(f"Found {len(multi_occurrences)} works with multiple artwork representations.")

        updated_count = 0
        for occ_id in multi_occurrences:
            # Check if this work has a representation from the preferred source
            cur.execute("""
                SELECT ro.relation_id, r.representation_id, r.source_id 
                FROM ca_object_representations_x_occurrences ro 
                JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                WHERE ro.occurrence_id = %s;
            """, (occ_id,))
            reps = cur.fetchall()

            has_preferred = any(r["source_id"] == preferred_item_id for r in reps)
            if has_preferred:
                # Demote all
                cur.execute("""
                    UPDATE ca_object_representations_x_occurrences 
                    SET is_primary = 0, rank = 2 
                    WHERE occurrence_id = %s;
                """, (occ_id,))
                # Promote preferred
                cur.execute("""
                    UPDATE ca_object_representations_x_occurrences ro 
                    JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                    SET ro.is_primary = 1, ro.rank = 1 
                    WHERE ro.occurrence_id = %s AND r.source_id = %s;
                """, (occ_id, preferred_item_id))
                updated_count += 1

        # Also update physical objects with multiple representations
        cur.execute("""
            SELECT object_id 
            FROM ca_objects_x_object_representations 
            GROUP BY object_id 
            HAVING count(*) > 1;
        """)
        multi_objects = [row["object_id"] for row in cur.fetchall()]
        updated_obj_count = 0
        for obj_id in multi_objects:
            cur.execute("""
                SELECT ro.relation_id, r.representation_id, r.source_id 
                FROM ca_objects_x_object_representations ro 
                JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                WHERE ro.object_id = %s;
            """, (obj_id,))
            reps = cur.fetchall()

            has_preferred = any(r["source_id"] == preferred_item_id for r in reps)
            if has_preferred:
                cur.execute("""
                    UPDATE ca_objects_x_object_representations 
                    SET is_primary = 0, rank = 2 
                    WHERE object_id = %s;
                """, (obj_id,))
                cur.execute("""
                    UPDATE ca_objects_x_object_representations ro 
                    JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                    SET ro.is_primary = 1, ro.rank = 1 
                    WHERE ro.object_id = %s AND r.source_id = %s;
                """, (obj_id, preferred_item_id))
                updated_obj_count += 1

        conn.commit()
        print(f"Successfully updated primary thumbnail preference on {updated_count} works and {updated_obj_count} physical objects!")

        # Update config file
        cfg_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), "enrichment_config.json")
        if os.path.exists(cfg_path):
            try:
                with open(cfg_path, "r") as f:
                    cfg = json.load(f)
                cfg["preferred_image_source"] = preferred_source
                with open(cfg_path, "w") as f:
                    json.dump(cfg, f, indent=2)
                print(f"Updated enrichment_config.json preferred_image_source to '{preferred_source}'.")
            except Exception as e:
                print(f"Warning: Could not update config file: {e}")
    return True

def export_source_data(conn, source, output_file):
    """Exports all metadata and records originating from a specific source to JSON."""
    source = source.lower()
    print(f"Exporting all metadata originating from '{source}' to {output_file}...")
    
    export_payload = {
        "source": source,
        "attributes": [],
        "representations": [],
        "occurrence_links": []
    }

    with conn.cursor() as cur:
        # Export attributes
        cur.execute("""
            SELECT a.attribute_id, a.element_id, e.element_code, a.table_num, a.row_id, a.value_source,
                   v.value_longtext1, v.value_longtext2, v.value_decimal1, v.value_integer1 
            FROM ca_attributes a 
            JOIN ca_metadata_elements e ON a.element_id = e.element_id 
            JOIN ca_attribute_values v ON a.attribute_id = v.attribute_id 
            WHERE a.value_source = %s;
        """, (source,))
        export_payload["attributes"] = cur.fetchall()

        # Export representations
        source_map = get_source_item_ids(conn).get("object_representation_sources", {})
        if source in source_map:
            item_id = source_map[source]
            cur.execute("""
                SELECT r.representation_id, r.idno, r.original_filename, r.mimetype, r.md5,
                       ro.occurrence_id, ro.is_primary, ro.rank 
                FROM ca_object_representations r 
                LEFT JOIN ca_object_representations_x_occurrences ro ON r.representation_id = ro.representation_id 
                WHERE r.source_id = %s;
            """, (item_id,))
            export_payload["representations"] = cur.fetchall()

    with open(output_file, "w") as f:
        json.dump(export_payload, f, indent=2, default=str)

    print(f"Export complete: {len(export_payload['attributes'])} fields, {len(export_payload['representations'])} media assets.")

def purge_source_data(conn, source, confirm=False):
    """
    Surgically purges all data originating from a specific source.
    Guarantees internal data and alternate sources remain 100% untouched.
    """
    source = source.lower()
    if source == "internal":
        print("CRITICAL ERROR: Purging 'internal' is blocked. Internal is the MARLA curatorial baseline.")
        return False

    if not confirm:
        print(f"DRY RUN: Purging source '{source}'. Use --confirm to perform actual deletion.")

    with conn.cursor() as cur:
        # 1. Count attributes to remove
        cur.execute("SELECT count(*) AS cnt FROM ca_attributes WHERE value_source = %s;", (source,))
        attr_count = cur.fetchone()["cnt"]

        # 2. Count representations to remove
        source_map = get_source_item_ids(conn).get("object_representation_sources", {})
        rep_count = 0
        rep_item_id = source_map.get(source)
        if rep_item_id:
            cur.execute("SELECT count(*) AS cnt FROM ca_object_representations WHERE source_id = %s;", (rep_item_id,))
            rep_count = cur.fetchone()["cnt"]

        print(f"Targeted records for source '{source}':")
        print(f"  - Field attributes to delete: {attr_count}")
        print(f"  - Media representations to delete: {rep_count}")

        if confirm:
            print(f"Executing surgical purge for source '{source}'...")
            
            # Delete attribute values and attributes where value_source matches
            cur.execute("""
                DELETE v FROM ca_attribute_values v 
                JOIN ca_attributes a ON v.attribute_id = a.attribute_id 
                WHERE a.value_source = %s;
            """, (source,))
            cur.execute("DELETE FROM ca_attributes WHERE value_source = %s;", (source,))
            print(f"  Deleted {attr_count} attributes.")

            # Delete representation relations, labels, and representations
            if rep_item_id:
                cur.execute("""
                    DELETE l FROM ca_object_representation_labels l
                    JOIN ca_object_representations r ON l.representation_id = r.representation_id
                    WHERE r.source_id = %s;
                """, (rep_item_id,))
                cur.execute("""
                    DELETE ro FROM ca_object_representations_x_occurrences ro 
                    JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                    WHERE r.source_id = %s;
                """, (rep_item_id,))
                cur.execute("""
                    DELETE ro FROM ca_objects_x_object_representations ro 
                    JOIN ca_object_representations r ON ro.representation_id = r.representation_id 
                    WHERE r.source_id = %s;
                """, (rep_item_id,))
                cur.execute("DELETE FROM ca_object_representations WHERE source_id = %s;", (rep_item_id,))
                print(f"  Deleted {rep_count} media representations.")

            conn.commit()
            print(f"Purge of source '{source}' completed successfully. Zero residue remaining.")
    return True

def main():
    parser = argparse.ArgumentParser(description="MARLA Metadata Provenance & Multi-Source Management Tool")
    parser.add_argument("--audit", action="store_true", help="Print audit report of all metadata sources")
    parser.add_argument("--set-primary-source", type=str, choices=["steamgriddb", "igdb", "mobygames", "internal"],
                        help="Set primary browse thumbnail preference (steamgriddb, igdb, mobygames)")
    parser.add_argument("--export", action="store_true", help="Export metadata for a specific source")
    parser.add_argument("--purge", action="store_true", help="Surgically purge metadata for a specific source")
    parser.add_argument("--source", type=str, help="Source name (e.g., mobygames, steamgriddb)")
    parser.add_argument("--output", type=str, default="source_export.json", help="Output file for export")
    parser.add_argument("--confirm", action="store_true", help="Confirm destructive purge action")

    args = parser.parse_args()

    try:
        conn = get_connection()
    except Exception as e:
        print(f"Database connection error: {e}", file=sys.stderr)
        sys.exit(1)

    try:
        if args.audit:
            audit_catalog(conn)
        elif args.set_primary_source:
            set_primary_image_source(conn, args.set_primary_source)
        elif args.export:
            if not args.source:
                print("Error: --source required for export.", file=sys.stderr)
                sys.exit(1)
            export_source_data(conn, args.source, args.output)
        elif args.purge:
            if not args.source:
                print("Error: --source required for purge.", file=sys.stderr)
                sys.exit(1)
            purge_source_data(conn, args.source, confirm=args.confirm)
        else:
            parser.print_help()
    finally:
        conn.close()

if __name__ == "__main__":
    main()
