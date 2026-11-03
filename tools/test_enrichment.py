#!/usr/bin/env python3
"""
Test suite for MARLA catalog enrichment, IGDB integration, authority crosswalk, and provenance enforcement.
"""

import unittest
from unittest.mock import MagicMock
from enrich_catalog import (
    IGDBClient,
    set_text_attribute,
    set_date_attribute,
    _compute_date_decimals,
    normalize_title_for_search,
    titles_compatible,
    get_target_platform_ids
)
from manage_provenance import purge_source_data

class TestEnrichmentEngine(unittest.TestCase):

    def setUp(self):
        self.igdb = IGDBClient("test_id", "test_secret")

    def test_igdb_normalization(self):
        sample_raw = {
            "id": 1074,
            "name": "Super Mario 64",
            "summary": "A 3D platforming masterpiece featuring Mario exploring Peach's Castle.",
            "first_release_date": 835488000, # 1996-06-23
            "cover": {
                "image_id": "co1tmu",
                "url": "//images.igdb.com/igdb/image/upload/t_thumb/co1tmu.jpg"
            },
            "involved_companies": [
                {
                    "company": {"name": "Nintendo EAD"},
                    "developer": True,
                    "publisher": False
                },
                {
                    "company": {"name": "Nintendo"},
                    "developer": False,
                    "publisher": True
                }
            ],
            "alternative_names": [
                {"name": "SM64"}
            ]
        }

        norm = self.igdb._normalize_game(sample_raw, target_title="Super Mario 64")
        self.assertEqual(norm["igdb_id"], "1074")
        self.assertEqual(norm["title"], "Super Mario 64")
        self.assertEqual(norm["release_date"], "1996-06-23")
        self.assertEqual(norm["release_year"], "1996")
        self.assertEqual(norm["developers"], ["Nintendo EAD"])
        self.assertEqual(norm["publishers"], ["Nintendo"])
        self.assertEqual(norm["cover_url"], "https://images.igdb.com/igdb/image/upload/t_1080p/co1tmu.jpg")
        self.assertEqual(norm["similarity_score"], 1.0)
        self.assertIn("IGDB (Twitch Interactive)", norm["attribution_note"])

    def test_date_decimals(self):
        dec1, dec2, sortable = _compute_date_decimals("1996-06-23")
        self.assertEqual(dec1, 1996.0623)
        self.assertEqual(dec2, 1996.0623235959)
        self.assertEqual(sortable, "0000001996.062300000000/0000001996.062323595900")

    def test_internal_precedence_protection(self):
        """Verifies that internal curatorial attributes cannot be overwritten by external sources."""
        conn = MagicMock()
        existing_attrs = {
            "release_date": {
                "attribute_id": 999,
                "value_source": "internal",
                "value": "1996-06-23"
            },
            "description": {
                "attribute_id": 1000,
                "value_source": "internal",
                "value": "Internal curatorial accession summary."
            }
        }
        elem_map = {"release_date": 36, "description": 61}

        # Attempt to overwrite with IGDB data
        res_date = set_date_attribute(conn, 1, "1996-06-24", "igdb", elem_map, existing_attrs, dry_run=False)
        self.assertFalse(res_date, "Internal release_date must not be overwritten")

        res_desc = set_text_attribute(conn, 1, "description", "New IGDB text", "igdb", elem_map, existing_attrs, dry_run=False)
        self.assertFalse(res_desc, "Internal description must not be overwritten")

    def test_purge_blocks_internal(self):
        """Verifies that manage_provenance strictly blocks purging internal baseline data."""
        conn = MagicMock()
        res = purge_source_data(conn, "internal", confirm=True)
        self.assertFalse(res, "Purging internal must be hard blocked")

    def test_title_compatibility(self):
        """Verifies token set containment and curatorial conflict detection."""
        # Truncated title matches canonical title
        self.assertTrue(titles_compatible("Aladdin", "Disney's Aladdin"))
        self.assertTrue(titles_compatible("Beyond Atlantis", "Atlantis II: Beyond Atlantis"))
        self.assertTrue(titles_compatible("Target Fun", "Air-Sea Battle", alt_titles=["Target Fun"]))

        # Spreadsheet row-shift conflict correctly detected
        self.assertFalse(titles_compatible("LittleBigPlanet: Game of the Year Edition", "Madden NFL 06"))
        self.assertFalse(titles_compatible("Sonic and the Secret Rings", "Sonic Blast Man"))
        self.assertFalse(titles_compatible("m", "Dragon Quest IX"))

    def test_title_normalization(self):
        """Verifies that Unicode superscripts and packaging tags are cleanly normalized."""
        self.assertEqual(normalize_title_for_search("Doom³"), "Doom 3")
        self.assertEqual(normalize_title_for_search("Sports Champions {Sealed}"), "Sports Champions")
        self.assertEqual(normalize_title_for_search("Diablo: Battle Chest"), "Diablo")

    def test_platform_id_mapping(self):
        """Verifies platform string to numeric IGDB platform ID mapping."""
        self.assertIn(29, get_target_platform_ids("Genesis"))
        self.assertIn(18, get_target_platform_ids("NES"))
        self.assertIn(8, get_target_platform_ids("PlayStation 2"))
        self.assertIn(11, get_target_platform_ids("Xbox"))
        self.assertIn(6, get_target_platform_ids("PC; Windows"))

    def test_sequel_penalty(self):
        """Verifies that unnumbered titles penalize candidates that have sequel numerals."""
        norm_orig = self.igdb._normalize_game({"name": "God of War", "id": 549}, target_title="God of War")
        norm_seq = self.igdb._normalize_game({"name": "God of War II", "id": 551}, target_title="God of War")
        self.assertEqual(norm_orig["similarity_score"], 1.0)
        self.assertLess(norm_seq["similarity_score"], 0.60)
        self.assertGreater(norm_orig["similarity_score"], norm_seq["similarity_score"])

if __name__ == "__main__":
    unittest.main()
