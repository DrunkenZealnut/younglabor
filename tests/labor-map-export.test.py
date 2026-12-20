from collections import Counter
import importlib.util
from pathlib import Path
import unittest

path = Path(__file__).resolve().parent.parent / "scripts/export-labor-map.py"
spec = importlib.util.spec_from_file_location("labor_map_export", path)
exporter = importlib.util.module_from_spec(spec)
spec.loader.exec_module(exporter)


class PublicCoordinatesTest(unittest.TestCase):
    def setUp(self):
        self.entry = {"id": "sample", "visit": "confirmed", "regions": ["11"], "address": "검증용로 3"}
        self.coords = {
            "organization_id": "sample", "address": "검증용로 3", "latitude": "37.55", "longitude": "126.98",
            "source_url": "https://www.openstreetmap.org/way/1", "license": "ODbL",
            "verified_on": "2026-12-20", "match_basis": "일치 근거",
        }
        self.stats = Counter()

    def apply(self, *rows):
        exporter.apply_locations({"sample": self.entry}, rows, self.stats)

    def test_rejects_wrong_id_address_visit_and_unlicensed_points(self):
        self.apply({**self.coords, "organization_id": "unknown"},
                   {**self.coords, "address": "다른로 5"},
                   {**self.coords, "license": "사용 조건 미확인"})
        self.assertNotIn("point", self.entry)
        self.assertEqual(sum(self.stats.values()), 3)
        self.entry["visit"] = "check"
        self.apply(self.coords)
        self.assertNotIn("point", self.entry)

    def test_preserves_attribution_and_withholds_unresolved_conflict(self):
        self.apply(self.coords)
        self.assertEqual(self.entry["point"]["source"], self.coords["source_url"])
        self.assertIn("OpenStreetMap", self.entry["point"]["license"])
        self.assertNotIn("match_basis", self.entry["point"])
        self.apply({**self.coords, "latitude": "37.66"}, self.coords)
        self.assertIsNone(self.entry["point"])
        self.assertEqual(self.stats["coordinates_conflict"], 1)

    def test_phone_keeps_an_institutional_line_only(self):
        self.assertEqual(exporter.phone("010-0000-0000"), "")
        self.assertEqual(exporter.phone("010-0000-0000", "02-2345-6789"), "02-2345-6789")


if __name__ == "__main__":
    unittest.main()
