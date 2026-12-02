"""Plate solving of one image with astrometry.net's solve-field.

The image (JPEG/PNG/GIF, stretched, whatever size) is turned into a grayscale FITS, flipped so that FITS pixel rows
count from the bottom of the image as usual, then solve-field looks for it around the identified object first and
everywhere after that. The result is measured on the image's own pixels (the original size, not the shrunk one).
"""

import math
import os
import re
import signal
import subprocess
import tempfile
import time
import warnings
from dataclasses import dataclass, field
from typing import Callable, List, Optional

import numpy as np
from astropy import units as u
from astropy.coordinates import SkyCoord
from astropy.io import fits
from astropy.wcs import WCS, FITSFixedWarning
from astropy.wcs.utils import proj_plane_pixel_scales
from PIL import Image

from . import config

# bump it when the results would be different, so the old ones can be found and redone
PIPELINE_VERSION = 1

# big stacks are fine, they are not decompression bombs
Image.MAX_IMAGE_PIXELS = 600_000_000

ASTROMETRY_CONFIG = os.path.join(os.path.dirname(__file__), "..", "astrometry.cfg")


class Interrupted(Exception):
    """The worker is stopping, the job goes back to the queue."""


class Postponed(Exception):
    """Something the job needs is not available now (the catalogues): the job goes back to the queue for later, it
    does not count as an attempt."""

    def __init__(self, minutes: int, reason: str):
        super().__init__(reason)
        self.minutes = minutes


@dataclass
class Hint:
    sky_object_id: int
    name: str
    ra: float
    dec: float


@dataclass
class Outcome:
    status: str  # solved / failed
    log: List[str] = field(default_factory=list)
    hint: Optional[Hint] = None
    hint_used: bool = False
    image_width: Optional[int] = None
    image_height: Optional[int] = None
    values: dict = field(default_factory=dict)  # the columns of science.plate_solutions


def solver_version() -> str:
    try:
        with open("/solver-version") as f:
            return f.read().strip()[:32]
    except OSError:
        return "unknown"


def solve(path: str, hint: Optional[Hint], tick: Callable[[], None], stopping: Callable[[], bool],
          log: List[str]) -> Outcome:
    """
    :param tick: called every few seconds while solve-field runs (heartbeat)
    :param stopping: tells whether the worker is stopping, then the search is killed and Interrupted is raised
    :param log: the output lines are appended to it
    """
    outcome = Outcome(status="failed", hint=hint, log=log)
    log = outcome.log

    with tempfile.TemporaryDirectory(prefix="solve-") as tmp:
        fits_path = os.path.join(tmp, "image.fits")
        width, height = to_fits(path, fits_path)
        outcome.image_width, outcome.image_height = width, height
        downsample = max(1, math.ceil(max(width, height) / config.SOLVE_MAX_SIZE))
        log.append(f"image {path}: {width}×{height} px, downsample {downsample}")

        attempts = []
        if hint is not None:
            attempts.append(Attempt("around " + hint.name, ["--ra", f"{hint.ra:.6f}", "--dec", f"{hint.dec:.6f}",
                                                           "--radius", str(config.HINT_RADIUS)], config.CPU_LIMIT_HINTED))
        else:
            log.append("no identified object, blind search only")
        attempts.append(Attempt("blind", [], config.CPU_LIMIT_BLIND))

        found = search(fits_path, tmp, width, height, downsample, attempts, tick, stopping, log)
        if found is not None:
            attempt, wcs_path, index_name = found
            outcome.status = "solved"
            outcome.hint_used = bool(attempt.extra)
            outcome.values = measure(wcs_path, width, height, hint)
            outcome.values["index_name"] = index_name
            log.append(f"solved: {summary(outcome.values)}")
            return outcome

    if hint is not None:
        outcome.values = {"hint_in_field": None, "hint_offset": None}
    return outcome


@dataclass
class Attempt:
    label: str
    extra: List[str]  # more arguments of solve-field (where to look)
    cpu_limit: int
    scale: Optional[tuple] = None  # (low, high) in arcsec per pixel of the searched image, instead of the wide range


def search(fits_path: str, tmp: str, width: int, height: int, downsample: int, attempts: List[Attempt],
           tick: Callable[[], None], stopping: Callable[[], bool], log: List[str]):
    """
    Runs the attempts one after the other until one solves.
    :return: (the attempt that solved, the path of its .wcs file, the name of the index), or None
    """
    for attempt in attempts:
        wcs_path = os.path.join(tmp, "solution.wcs")
        if os.path.exists(wcs_path):
            os.remove(wcs_path)
        log.append(f"--- search {attempt.label} (cpu limit {attempt.cpu_limit}s"
                   + (f", {attempt.scale[0]:.2f}–{attempt.scale[1]:.2f}″/px" if attempt.scale else "") + ")")
        output = run_solve_field(fits_path, tmp, wcs_path, downsample, attempt.cpu_limit, attempt.extra, tick,
                                 stopping, attempt.scale)
        log.append(output)

        if os.path.exists(wcs_path):
            match = re.search(r"solved with index (\S+?)\.?$", output, re.MULTILINE)
            return attempt, wcs_path, os.path.basename(match.group(1))[:64] if match else None

        log.append(f"--- not solved ({attempt.label})")
    return None


def to_fits(path: str, fits_path: str):
    with Image.open(path) as im:
        im.seek(0)  # the first frame of a GIF
        width, height = im.size

        if im.mode in ("I;16", "I;16B", "I;16L", "I", "F"):
            data = np.asarray(im, dtype=np.float32)
        else:
            data = np.asarray(im.convert("L"), dtype=np.uint8)

    # FITS rows go up from the bottom
    fits.PrimaryHDU(np.flipud(data)).writeto(fits_path, overwrite=True)
    return width, height


def run_solve_field(fits_path, tmp, wcs_path, downsample, cpu_limit, extra, tick, stopping, scale=None) -> str:
    """:param scale: (low, high) arcsec per pixel of the full size image; by default the field width is 0.1°–30°"""
    if scale:
        scale_args = ["--scale-units", "arcsecperpix", "--scale-low", f"{scale[0]:.4f}", "--scale-high", f"{scale[1]:.4f}"]
    else:
        scale_args = ["--scale-units", "degwidth", "--scale-low", str(config.SCALE_LOW), "--scale-high", str(config.SCALE_HIGH)]
    command = [
        "solve-field", fits_path,
        "--config", ASTROMETRY_CONFIG,
        "--dir", tmp, "--temp-dir", tmp,
        "--overwrite", "--no-plots", "--crpix-center",
        "--downsample", str(downsample),
        *scale_args,
        "--cpulimit", str(cpu_limit),
        "--wcs", wcs_path,
        "--new-fits", "none", "--corr", "none", "--rdls", "none", "--match", "none", "--index-xyls", "none",
        *extra,
    ]
    output_path = os.path.join(tmp, "solve-field.log")

    with open(output_path, "w") as output:
        process = subprocess.Popen(command, stdout=output, stderr=subprocess.STDOUT, start_new_session=True)
        # wall clock limit: the cpu limit is of the search only, leave time for finding the stars
        deadline = time.monotonic() + cpu_limit * 2 + 120

        while True:
            try:
                process.wait(timeout=5)
                break
            except subprocess.TimeoutExpired:
                pass

            if stopping() or time.monotonic() > deadline:
                os.killpg(process.pid, signal.SIGKILL)
                process.wait()
                if stopping():
                    raise Interrupted()
                with open(output_path, "a") as f:
                    f.write("\nkilled: over the time limit\n")
                break

            tick()

    with open(output_path) as f:
        return f.read().strip()


def measure(wcs_path: str, width: int, height: int, hint: Optional[Hint]) -> dict:
    header = fits.getheader(wcs_path)
    with warnings.catch_warnings():
        # the .wcs file has the header only, no image
        warnings.simplefilter("ignore", FITSFixedWarning)
        wcs = WCS(header)

    def sky(x, y_from_top):
        """the sky position of a point of the image, in pixels from its top left corner (edges are whole numbers)"""
        ra, dec = wcs.all_pix2world([[x - 0.5, height - y_from_top - 0.5]], 0)[0]
        return SkyCoord(ra * u.deg, dec * u.deg)

    center = sky(width / 2, height / 2)
    corners = [sky(0, 0), sky(width, 0), sky(width, height), sky(0, height)]
    field_width = sky(0, height / 2).separation(sky(width, height / 2)).deg
    field_height = sky(width / 2, 0).separation(sky(width / 2, height)).deg
    radius = max(center.separation(c).deg for c in corners)
    # the direction of the top of the image
    orientation = center.position_angle(sky(width / 2, height / 2 - 10)).deg % 360
    mirrored = bool(np.linalg.det(wcs.pixel_scale_matrix) > 0)
    # degrees per pixel along the two axes (a plain array, unlike WCS.proj_plane_pixel_scales())
    pixel_scale = float(np.mean(proj_plane_pixel_scales(wcs)) * 3600)
    if not math.isfinite(pixel_scale):
        pixel_scale = field_width * 3600 / width

    values = {
        "ra": float(center.ra.deg),
        "dec": float(center.dec.deg),
        "field_width": float(field_width),
        "field_height": float(field_height),
        "radius": float(radius),
        "pixel_scale": float(pixel_scale),
        "orientation": float(orientation),
        "mirrored": mirrored,
        "corners": [[float(c.ra.deg), float(c.dec.deg)] for c in corners],
        "wcs": header.tostring(sep="\n").strip(),
        "hint_in_field": None,
        "hint_offset": None,
    }

    if hint is not None:
        target = SkyCoord(hint.ra * u.deg, hint.dec * u.deg)
        values["hint_offset"] = float(center.separation(target).arcmin)
        try:
            x, y = wcs.all_world2pix([[hint.ra, hint.dec]], 0)[0]
            inside = -0.5 <= x <= width - 0.5 and -0.5 <= y <= height - 0.5
            # far away points can project back into the frame
            values["hint_in_field"] = bool(inside and center.separation(target).deg <= radius * 1.01)
        except Exception:
            values["hint_in_field"] = False

    return values


def summary(values: dict) -> str:
    return (f"center {values['ra']:.4f} {values['dec']:+.4f}, field {values['field_width'] * 60:.1f}′ × "
            f"{values['field_height'] * 60:.1f}′, {values['pixel_scale']:.2f}″/px, up = PA {values['orientation']:.1f}°"
            f"{', mirrored' if values['mirrored'] else ''}, object in field: {values['hint_in_field']}")
