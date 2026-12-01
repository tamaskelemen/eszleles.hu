"""Measures one galaxy on one image without the queue and without saving, for trying out changes:

    docker compose exec science python3 -m worker.try_galaxy <image id> [<sky object id or name>]

Without an object, every target of the image (science.galaxy_targets) is measured.
"""

import sys
import time

from . import galaxy
from .__main__ import image_file
from .db import Db


def main():
    image_id = int(sys.argv[1])
    db = Db()
    solution = db.plate_solution(image_id)
    image = db.image(image_id)
    if solution is None or image is None:
        sys.exit("no solved image")

    if len(sys.argv) > 2:
        arg = sys.argv[2]
        row = db._execute("SELECT id FROM sky_objects WHERE id::text = %s OR name = %s", (arg, arg), fetch="one")
        targets = [row["id"]] if row else []
    else:
        targets = db.galaxy_targets(image_id)

    for target_id in targets:
        target = db.galaxy(target_id)
        neighbors = db.galaxies_near(target.ra, target.dec, max(target.size or 1, 1) * 2 / 60 + 0.05, target_id)
        lines = []
        started = time.monotonic()
        result = galaxy.measure(image_file(image.path), solution["wcs"], target, neighbors, lines)
        print(f"=== {target.name} (catalog {target.size}′ × {target.min_axis}′, PA {target.position_angle}): "
              f"{result.status} {result.message} in {time.monotonic() - started:.1f}s")
        print("\n".join(lines))
        for key, (value, error) in result.values.items():
            print(f"  {key:20} {value!s:>24}  ± {error}")
        print(f"  flags {result.flags}, score {result.quality_score}")


if __name__ == "__main__":
    main()
