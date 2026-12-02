"""One uploaded FITS file of Műhely / Változócsillagok (README-valtozocsillagok.md), the `fits_file` job.

Header (only the kept keys) → plate solving (the header's position and scale, the target of the upload, then blind)
→ photometry of the variable stars (photometry.py) → preview → the FITS is deleted. Everything that needs the pixels
has to happen in this one job, since the file is gone after it. The progress is in science.fits_files (stage), the
messages there are for the uploader, in Hungarian; the details go into the job's log.
"""

import json
import math
import os
import tempfile
import time
import traceback
from datetime import datetime, timezone
from typing import Optional, Tuple

from . import catalogs, config, fitsfile, photometry
from .platesolve import Attempt, Interrupted, Postponed, measure, search, summary

# bump it when the results would be different (2: the photometry)
VERSION = 2

# where the plate solving looks around the header's position or the target, degrees
NEAR_RADIUS = 3
# the scale range tried around the header's scale (reducers, drizzle, wrong settings)
SCALE_FACTOR = 1.5
# when the catalogues can't be reached, the job (with its FITS) waits and tries again this often, until the file is
# this old; then it is finished without the photometry
CATALOG_RETRY_MINUTES = 15
CATALOG_WAIT_HOURS = 24


def process(ctx, job) -> str:
    """:return: the result of the job: solved / unsolved / failed / skipped"""
    db, lines = ctx.db, ctx.lines
    row = db.fits_file(job.fits_file_id) if job.fits_file_id else None
    if row is None:
        lines.append("the file is not in the database any more")
        return "skipped"
    if not row["path"]:
        lines.append("the FITS file is deleted already")
        return "skipped"

    path = os.path.join(config.FITS_DIR, row["path"])
    file_id = row["id"]
    started = time.monotonic()
    keep = False

    def update(**values):
        db.update_fits_file(file_id, values)

    try:
        update(status="processing", stage="header", message=None)
        lines.append(f"file {file_id}: {row['original_name']} ({row['size_bytes']} bytes)")

        try:
            data = fitsfile.read(path)
        except fitsfile.FitsError as e:
            lines.append(f"not usable: {e}")
            update(status="failed", stage=None, message=str(e), processed_at=now(), pipeline_version=VERSION,
                   duration_ms=elapsed(started))
            return "failed"

        lines.append(f"{data.data_kind}, {data.width}×{data.height} px (binning {data.binning}), "
                     f"header scale {fmt(data.header_scale, '.3f')}″/px, position {fmt(data.header_ra, '.4f')} "
                     f"{fmt(data.header_dec, '+.4f')}, mid time {data.mid_time} (exact: {data.mid_time_exact})")
        lines += data.notes
        update(stage="plate_solve", header=json.dumps(data.header), date_obs=data.date_obs, mid_time=data.mid_time,
               mid_time_exact=data.mid_time_exact, exposure=data.exposure, stack_count=data.stack_count,
               instrument=data.instrument, telescope=data.telescope, filter=data.filter,
               bayer_pattern=data.bayer_pattern, data_kind=data.data_kind, width=data.width, height=data.height,
               binning=data.binning, header_scale=data.header_scale, header_ra=data.header_ra,
               header_dec=data.header_dec)

        target = resolve_target(db, row, lines)
        solved = solve(data, target, ctx, lines)
        update(stage="photometry", **solved)

        measured = None
        if solved["solve_status"] == "solved":
            measured = run_photometry(data, solved["wcs"], row, ctx, lines)
            db.save_photometry(file_id, measured, data.mid_time, VERSION)
        update(stage="preview")

        previews = os.path.join(config.FITS_DIR, "previews")
        os.makedirs(previews, exist_ok=True)
        medium, thumbnail = f"previews/{file_id}.jpg", f"previews/{file_id}_t.jpg"
        fitsfile.write_previews(data, os.path.join(config.FITS_DIR, medium), os.path.join(config.FITS_DIR, thumbnail))

        message = None
        if solved["solve_status"] != "solved":
            message = "A plate solving nem sikerült: a kép égi helye nem ismert."
        else:
            message = " ".join(m for m in (scale_warning(data, solved["pixel_scale"]),
                                            measured.message if measured else None) if m) or None
        update(status="done", stage=None, message=message, preview_path=medium, thumbnail_path=thumbnail,
               processed_at=now(), pipeline_version=VERSION, duration_ms=elapsed(started))
        return "solved" if solved["solve_status"] == "solved" else "unsolved"
    except Interrupted:
        keep = True
        update(status="queued", stage=None)
        raise
    except Postponed:
        keep = True
        update(status="queued", stage=None,
               message="A csillagkatalógusok most nem érhetők el, a feldolgozó később újra megpróbálja.")
        raise
    except Exception:
        # the FITS is deleted below, so a second attempt would find nothing: the job ends here
        lines.append(traceback.format_exc())
        update(status="failed", stage=None, message="Váratlan hiba a feldolgozásban.", processed_at=now(),
               pipeline_version=VERSION, duration_ms=elapsed(started))
        return "failed"
    finally:
        if not keep:
            delete(path, lines)
            update(path=None, fits_deleted_at=now())


def solve(data, target, ctx, lines) -> dict:
    scale = data.header_scale
    scale_range = (scale / SCALE_FACTOR, scale * SCALE_FACTOR) if scale else None

    attempts = []
    if data.header_ra is not None:
        attempts.append(Attempt("header", near(data.header_ra, data.header_dec), config.CPU_LIMIT_HINTED, scale_range))
    if target is not None and (data.header_ra is None
                               or separation(target[1], target[2], data.header_ra, data.header_dec) > 1):
        attempts.append(Attempt("target", near(target[1], target[2]), config.CPU_LIMIT_HINTED, scale_range))
    if scale_range:
        attempts.append(Attempt("scale", [], config.CPU_LIMIT_BLIND, scale_range))
    attempts.append(Attempt("blind", [], config.CPU_LIMIT_BLIND))

    width, height = data.width, data.height
    downsample = max(1, math.ceil(max(width, height) / config.SOLVE_MAX_SIZE))
    with tempfile.TemporaryDirectory(prefix="fits-solve-") as tmp:
        fits_path = os.path.join(tmp, "image.fits")
        fitsfile.write_fits(data.luminance, fits_path)
        found = search(fits_path, tmp, width, height, downsample, attempts, ctx.beat, ctx.stopping, lines)
        if found is None:
            return {"solve_status": "failed", "solve_hint": None}

        attempt, wcs_path, index_name = found
        values = measure(wcs_path, width, height, None)
        lines.append(f"solved ({attempt.label}): {summary(values)}")

        if values["mirrored"]:
            # many programs (ZWO, Seestar, Siril's stacks) store the top row first, against the FITS convention: turn
            # it over and solve again where it is now known to be, so the preview shows the sky as it is (a really
            # mirroring optics gets the same, the true sky)
            flipped = turn_over(data)
            fitsfile.write_fits(data.luminance, fits_path)
            scale_now = values["pixel_scale"]
            again = [Attempt("turned over", ["--ra", f"{values['ra']:.6f}", "--dec", f"{values['dec']:.6f}",
                                             "--radius", "1"], config.CPU_LIMIT_HINTED,
                             (scale_now / 1.1, scale_now * 1.1))]
            found = search(fits_path, tmp, width, height, downsample, again, ctx.beat, ctx.stopping, lines)
            if found is not None:
                _, wcs_path, index_name = found
                values = measure(wcs_path, width, height, None)
                lines.append(f"turned over: {summary(values)}")
            else:
                turn_over(flipped)
                lines.append("turned over it did not solve, kept as it was")
        keep = ("ra", "dec", "field_width", "field_height", "radius", "pixel_scale", "orientation", "mirrored", "wcs")
        result = {k: values[k] for k in keep}
        result.update(solve_status="solved", solve_hint=attempt.label, index_name=index_name,
                      corners=json.dumps(values["corners"]))
        return result


def run_photometry(data, wcs: str, row, ctx, lines) -> photometry.Result:
    """the photometry; an error in it is logged and the file is still finished (header, plate solving, preview).
    Without the catalogues the job is postponed (the FITS is kept) while the file is young enough."""
    def check():
        ctx.beat()
        if ctx.stopping():
            raise Interrupted()

    started = time.monotonic()
    try:
        result = photometry.measure(data, wcs, lines, check)
    except Interrupted:
        raise
    except catalogs.CatalogError as e:
        age = now() - row["created_at"]
        if age.total_seconds() < CATALOG_WAIT_HOURS * 3600:
            raise Postponed(CATALOG_RETRY_MINUTES, f"catalog not available: {e}")
        result = photometry.Result("failed", "A csillagkatalógusok (Gaia, VSX) nem voltak elérhetők, a fényességek "
                                             "mérése elmaradt.")
    except Exception:
        lines.append(traceback.format_exc())
        result = photometry.Result("failed", "Váratlan hiba a fotometriában.")
    lines.append(f"photometry: {result.status} in {time.monotonic() - started:.1f} s"
                 + (f" ({result.message})" if result.message else ""))
    return result


def turn_over(data):
    """turns the pixels of the file upside down (in place); returns the data, so it can be turned back"""
    data.luminance = data.luminance[::-1].copy()
    if data.rgb is not None:
        data.rgb = data.rgb[:, ::-1].copy()
    return data


def near(ra: float, dec: float):
    return ["--ra", f"{ra:.6f}", "--dec", f"{dec:.6f}", "--radius", str(NEAR_RADIUS)]


def separation(ra1, dec1, ra2, dec2) -> float:
    """degrees"""
    r1, d1, r2, d2 = map(math.radians, (ra1, dec1, ra2, dec2))
    c = math.sin(d1) * math.sin(d2) + math.cos(d1) * math.cos(d2) * math.cos(r1 - r2)
    return math.degrees(math.acos(max(-1.0, min(1.0, c))))


def scale_warning(data, solved_scale: float) -> Optional[str]:
    """the header's focal length or pixel size is off (e.g. a reducer not set in the capture program)"""
    if not data.header_scale or not solved_scale:
        return None
    ratio = solved_scale / data.header_scale
    if 0.85 < ratio < 1.18:
        return None
    focal = data.header.get("FOCALLEN")
    if isinstance(focal, (int, float)) and focal > 0:
        return (f"A fejlécben {focal:.0f} mm fókusz szerepel, a kép alapján {focal / ratio:.0f} mm "
                "(reduktor vagy rossz beállítás?).")
    return f"A fejlécből számolt lépték {data.header_scale:.2f}″/px, a kép alapján {solved_scale:.2f}″/px."


def resolve_target(db, row, lines) -> Optional[Tuple[str, float, float]]:
    """the target of the upload: found among the deep sky objects by the site, or a variable star by its VSX name"""
    name = (row["target"] or "").strip()
    if not name:
        return None
    if row["target_ra"] is not None and row["target_dec"] is not None:
        return name, row["target_ra"], row["target_dec"]

    found = catalogs.vsx_position(name, lines)
    if found is None:
        lines.append(f"target {name!r}: not found in VSX")
        return None
    db.set_upload_target(row["upload_id"], *found)
    lines.append(f"target {name!r}: VSX {found[0]:.5f} {found[1]:+.5f}")
    return name, found[0], found[1]


def delete(path: str, lines):
    try:
        os.remove(path)
        lines.append("the FITS file is deleted")
    except FileNotFoundError:
        pass
    except OSError as e:
        lines.append(f"could not delete the FITS file: {e}")


def now() -> datetime:
    return datetime.now(timezone.utc)


def elapsed(started: float) -> int:
    return int((time.monotonic() - started) * 1000)


def fmt(value, spec: str) -> str:
    return "–" if value is None else format(value, spec)
