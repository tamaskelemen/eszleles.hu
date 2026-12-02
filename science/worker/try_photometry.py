"""Plate solves and measures one FITS file without the queue and without saving, for trying out changes:

    docker compose exec science python3 -m worker.try_photometry /fits/<file> [<target ra> <target dec>]

The file is not deleted. The solution is cached next to it (<file>.wcs), so a second run only measures.
"""

import os
import sys
import time
from types import SimpleNamespace

from . import fitsfile, fitsjob, photometry


def main():
    path = sys.argv[1]
    target = ("target", float(sys.argv[2]), float(sys.argv[3])) if len(sys.argv) > 3 else None
    lines = []
    data = fitsfile.read(path)
    print(f"{data.data_kind} {data.width}×{data.height}, filter {data.filter}, mid {data.mid_time}")

    # the solution and whether the pixels were turned over for it
    cached = path + ".wcs"
    if os.path.exists(cached):
        with open(cached) as f:
            flipped, wcs = f.read().split("\n", 1)
        if flipped == "1":
            fitsjob.turn_over(data)
    else:
        ctx = SimpleNamespace(beat=lambda: None, stopping=lambda: False, db=None)
        solved = fitsjob.solve(data, target, ctx, lines)
        print("\n".join(lines))
        if solved["solve_status"] != "solved":
            sys.exit("not solved")
        flipped = any(line.startswith("turned over:") for line in lines)
        lines.clear()
        wcs = solved["wcs"]
        with open(cached, "w") as f:
            f.write(("1" if flipped else "0") + "\n" + wcs)

    started = time.monotonic()
    result = photometry.measure(data, wcs, lines)
    print("\n".join(lines))
    print(f"=== {result.status} in {time.monotonic() - started:.1f} s: {result.message or ''}")
    print(f"band {result.band}, slope {result.slope}, scatter {result.scatter}, limit {result.limiting_mag}, "
          f"FWHM {result.fwhm}, comps {result.comparison_count}")
    for m in sorted(result.measurements, key=lambda m: (m.magnitude is None, m.upper_limit, m.magnitude or 0)):
        value = ("–" if m.magnitude is None else (f">{m.magnitude:.2f}" if m.upper_limit
                                                  else f"{m.magnitude:.3f} ± {m.error:.3f}"))
        print(f"  {m.star.name:32} {m.star.type or '':12} {value:18} S/N {m.snr:7.1f}  "
              f"VSX {m.star.max_mag}–{m.star.min_mag} {m.star.max_band}  {','.join(m.flags)}")


if __name__ == "__main__":
    main()
