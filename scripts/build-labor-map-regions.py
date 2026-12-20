#!/usr/bin/env python3
"""Project the pinned geoBoundaries KOR ADM1 GeoJSON into the public map."""

import argparse
import hashlib
import json
from pathlib import Path


REGIONS = {
    "11": ("서울특별시", "서울", 126.68, 37.65),
    "26": ("부산광역시", "부산", 129.14, 34.98),
    "27": ("대구광역시", "대구", 128.62, 35.86),
    "28": ("인천광역시", "인천", 126.38, 37.31),
    "29": ("광주광역시", "광주", 126.73, 35.09),
    "30": ("대전광역시", "대전", 127.76, 36.16),
    "31": ("울산광역시", "울산", 129.51, 35.56),
    "41": ("경기도", "경기", 127.31, 37.35),
    "42": ("강원특별자치도", "강원", 128.20, 37.75),
    "43": ("충청북도", "충북", 127.91, 36.83),
    "44": ("충청남도", "충남", 126.74, 36.47),
    "45": ("전북특별자치도", "전북", 127.16, 35.77),
    "46": ("전라남도", "전남", 126.91, 34.75),
    "47": ("경상북도", "경북", 128.93, 36.46),
    "48": ("경상남도", "경남", 128.22, 35.37),
    "49": ("제주특별자치도", "제주", 126.54, 33.43),
    "50": ("세종특별자치시", "세종", 126.56, 36.90),
}
LABEL_ANCHORS = {"30": (127.40, 36.35), "50": (127.23, 36.54)}


def project(lon, lat):
    # Keep in sync with laborMapProject() so that verified address points align.
    return [round(38 + (lon - 124.4) * 86, 1), round(20 + (38.8 - lat) * 105, 1)]


def make_path(polygons):
    rings = []
    for polygon in polygons:
        for ring in polygon:
            points = [",".join(f"{value:g}" for value in project(*vertex)) for vertex in ring[:-1]]
            rings.append("M" + "L".join(points) + "Z")
    return "".join(rings)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("geojson", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    content = args.geojson.read_bytes()
    features = json.loads(content)["features"]
    regions = {}
    for feature in features:
        key = feature["properties"]["shapeISO"].removeprefix("KR-")
        name, label, lon, lat = REGIONS[key]
        shape = feature["geometry"]
        if shape["type"] not in ("Polygon", "MultiPolygon") or key in regions:
            parser.error("Unexpected geometry or duplicate region")
        polygons = shape["coordinates"] if shape["type"] == "MultiPolygon" else [shape["coordinates"]]
        regions[key] = {
            "name": name, "label": label, "labelAt": project(lon, lat), "path": make_path(polygons),
        }
        if key in LABEL_ANCHORS:
            regions[key]["anchorAt"] = project(*LABEL_ANCHORS[key])
    if set(regions) != set(REGIONS):
        parser.error("The dataset must contain all 17 regions")
    args.output.write_text(json.dumps(regions, ensure_ascii=False, sort_keys=True) + "\n")
    print(f"{len(regions)} regions, GeoJSON SHA-256 {hashlib.sha256(content).hexdigest()}")


if __name__ == "__main__":
    main()
