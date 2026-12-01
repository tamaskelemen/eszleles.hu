"""Galaxy morphology of one image, phase 1 (README-felfedezesek.md): where the galaxy is, how elongated it is, which
way it points, how far the image reaches into its outskirts, and how good the image is for measuring it.

The images are stretched, processed JPEGs/PNGs: the brightness is not linear and the depth is different on every
image, so an isophote of a fixed number of noise sigmas is much bigger on a deep image than on a shallow one. So:

- the shape (axes, axis ratio, ellipticity, position angle) is measured on the REFERENCE ISOPHOTE: the level whose
  area is that of the catalog ellipse (about D25). That is the same part of the galaxy on every image, so the shapes
  can be compared. On an image that does not reach it, the faintest level is used and the result is flagged
  "shallow";
- the extent and the area at DEPTH_LEVEL (2σ) tell how far the image reaches (depth, a property of the image);
- the center is the light weighted center of the nucleus: the brightest blob near the catalog position.

Steps:
1. The cut-out: a square of 4 catalog diameters around the catalog position, shrunk (binned) to at most
   MAX_WORK_SIZE pixels.
2. Background and noise: photutils Background2D, twice (the second time with the sources masked).
3. The galaxy: the connected area above k·σ of the smoothed image that covers the catalog position, at every level of
   LEVELS (2σ, then 25 % higher each). Other catalogued galaxies touching it (NGC 5195 at M51) are split off by a
   watershed from their positions on a strongly smoothed image (σ = 4 % of the diameter; on a lightly smoothed one
   the companion runs along the bright arm that leads to it). In the flat outskirts the neighbour's basin spreads as
   fast as the target's: what it gets outside its own catalog ellipse goes back to the target if it is inside the
   target's (the outer disk of M51), and to nobody otherwise (the tidal plume beyond NGC 5195).
4. Geometry of an area: the ellipse of the same area and second moments, its position angle on the sky through the
   WCS, the longest extent (Feret). The error is half the difference of the results at the levels just below and
   above, at least one pixel.
5. Quality: star FWHM and PSF ellipticity (Gaussian fits of the unsaturated stars near the galaxy), background noise
   and gradient, the signal-to-noise ratio and dynamic range of the galaxy, star density, saturated part, how much of
   the catalog ellipse is on the image, depth, resolution (major axis / FWHM), and a 0–100 score to pick the best
   image.
"""

import math
import warnings
from dataclasses import dataclass, field
from typing import Callable, Dict, List, Optional, Tuple

import numpy as np
from astropy.modeling import fitting, models
from astropy.stats import SigmaClip, sigma_clipped_stats
from astropy.utils.exceptions import AstropyUserWarning
from photutils.background import Background2D, MedianBackground
from photutils.segmentation import SourceCatalog, detect_sources
from scipy import ndimage
from skimage import draw, measure as skmeasure
from skimage.segmentation import watershed

from .sky import Sky, load

# bump it when the results would be different, the old ones can be found and redone
VERSION = 1

MODULE = "galaxy_morphology"

# the isophotes, in sigmas of the background noise above the background: 2σ, then 25 % higher each, up to ~140σ
DEPTH_LEVEL = 2.0
LEVELS = tuple(round(DEPTH_LEVEL * 1.25 ** i, 3) for i in range(20))
# the outlines drawn on the viewer besides the reference one (every third level)
CONTOUR_STEP = 3

# the longer side of the binned cut-out
MAX_WORK_SIZE = 1500
# the stars are fitted on the original pixels of a square of this size around the galaxy
STAR_REGION_MIN, STAR_REGION_MAX = 1024, 2048
MAX_STARS = 60
MIN_STARS = 5
# below this ellipticity the position angle means little
ROUND = 0.1


@dataclass
class Galaxy:
    sky_object_id: int
    name: str
    ra: float
    dec: float
    size: Optional[float]  # major axis, arc minutes
    min_axis: Optional[float]
    position_angle: Optional[float]


@dataclass
class Result:
    status: str  # measured / failed / outside (not on the image, nothing is stored)
    message: str = ""
    values: Dict[str, Tuple[Optional[float], Optional[float]]] = field(default_factory=dict)  # key: (value, error)
    flags: List[str] = field(default_factory=list)
    quality_score: Optional[float] = None
    region: Optional[List[float]] = None  # x0, y0, x1, y1 of the cut-out, image pixels
    overlays: dict = field(default_factory=dict)


@dataclass
class Shape:
    """the ellipse of an isophote area, in the coordinates of the binned cut-out"""
    level: float
    mask: np.ndarray
    pixels: int
    a: float  # semi-axes of the ellipse of the same area and second moments
    b: float
    angle: float  # of the major axis, radians from +x towards +y
    feret: float  # the longest extent
    blended: bool = False  # another galaxy had to be split off


class Interrupted(Exception):
    """The worker is stopping, the job goes back to the queue."""


def measure(path: str, wcs_header: str, galaxy: Galaxy, neighbors: List[Galaxy], log: List[str],
            tick: Callable[[], None] = lambda: None, stopping: Callable[[], bool] = lambda: False) -> Result:
    """
    :param tick: called now and then (heartbeat)
    :param stopping: when it says so, Interrupted is raised
    """
    def check():
        tick()
        if stopping():
            raise Interrupted()

    data, saturated = load(path)
    height, width = data.shape
    sky = Sky(wcs_header, width, height)
    scale = sky.scale
    log.append(f"image {width}×{height} px, {scale:.3f}″/px")

    tx, ty = sky.to_pixel(galaxy.ra, galaxy.dec)
    if not sky.inside(tx, ty):
        return Result("outside", f"{galaxy.name} is not on the image ({tx:.0f}, {ty:.0f})")

    if not galaxy.size:
        return Result("failed", "a katalógusban nincs mérete")
    diameter = galaxy.size * 60 / scale  # pixels

    # 1. the cut-out
    half = max(2 * diameter, 100)
    x0, x1 = max(0, int(math.floor(tx - half))), min(width, int(math.ceil(tx + half)))
    y0, y1 = max(0, int(math.floor(ty - half))), min(height, int(math.ceil(ty + half)))
    bin_ = max(1, math.ceil(max(x1 - x0, y1 - y0) / MAX_WORK_SIZE))
    x1, y1 = x0 + (x1 - x0) // bin_ * bin_, y0 + (y1 - y0) // bin_ * bin_
    work = block_mean(data[y0:y1, x0:x1], bin_)
    work_saturated = block_mean(saturated[y0:y1, x0:x1].astype(np.float32), bin_)
    log.append(f"cut-out {x0}–{x1} × {y0}–{y1}, binned by {bin_} to {work.shape[1]}×{work.shape[0]}")

    def full(x, y):
        """binned cut-out pixel → pixel of the image"""
        return x0 + (x + 0.5) * bin_ - 0.5, y0 + (y + 0.5) * bin_ - 0.5

    def binned(x, y):
        return (x - x0 + 0.5) / bin_ - 0.5, (y - y0 + 0.5) / bin_ - 0.5

    result = Result("measured", region=[x0, y0, x1, y1])
    flags = result.flags
    pixel = bin_ * scale  # arcsec, one pixel of the cut-out

    # 2. background and noise
    background, sigma, clipped = estimate_background(work)
    # the quantization of 8 bits sets a floor (a black, clipped background has no noise at all)
    sigma = max(sigma, 0.3 / 255 / bin_)
    sub = work - background
    smooth = ndimage.gaussian_filter(sub, 1.0)
    if clipped:
        flags.append("clipped_background")
    log.append(f"noise σ = {sigma:.5f} (of the full scale), black background: {clipped}")

    # 3. the galaxy at every level
    btx, bty = binned(tx, ty)

    # for splitting off the neighbours
    blurred = ndimage.gaussian_filter(sub, max(2.0, 0.04 * diameter / bin_))

    def footprint(g: Galaxy, x: float, y: float) -> Footprint:
        a = g.size * 60 / pixel / 2
        b = (g.min_axis or g.size) * 60 / pixel / 2
        angle = sky.image_angle(g.ra, g.dec, g.position_angle) if g.position_angle is not None else 0.0
        return Footprint(x, y, a, b, angle)

    target_footprint = footprint(galaxy, btx, bty)
    markers = []
    for n in neighbors:
        if not n.size or n.size * 60 / pixel < 15:
            continue
        bx, by = binned(*sky.to_pixel(n.ra, n.dec))
        if 0 <= bx < work.shape[1] and 0 <= by < work.shape[0]:
            markers.append((n, bx, by, footprint(n, bx, by)))

    shapes: List[Shape] = []
    split_off = set()
    for level in LEVELS:
        check()
        mask = find_galaxy(smooth, level * sigma, btx, bty, max(2.0, 0.15 * diameter / bin_))
        if mask is None or mask.sum() < 20:
            break
        inside = [m for m in markers if mask[int(round(m[2])), int(round(m[1]))]]
        if inside:
            mask = separate(blurred, mask, target_footprint, [m[3] for m in inside])
            split_off.update(m[0].name for m in inside)
        shape = shape_of(level, mask)
        shape.blended = bool(inside)
        shapes.append(shape)

    if not shapes:
        result.status = "failed"
        result.message = "a galaxis nem különül el a háttértől a katalógus szerinti helyén"
        return result
    if split_off:
        log.append("split off: " + ", ".join(sorted(split_off)))

    # the reference isophote: the area closest to the catalog ellipse's (on a log scale)
    catalog_area = math.pi * galaxy.size * (galaxy.min_axis or galaxy.size) / 4 * (60 / pixel) ** 2  # pixels
    ref = min(range(len(shapes)), key=lambda i: abs(math.log(shapes[i].pixels / catalog_area)))
    reference, depth_shape = shapes[ref], shapes[0]
    depth = depth_shape.pixels / catalog_area
    if depth < 1:
        flags.append("shallow")
    if reference.blended:
        flags.append("blended")
    log.append(f"reference isophote {reference.level:g}σ ({reference.pixels} px, catalog {catalog_area:.0f} px), "
               f"depth {depth:.2f}")

    # the center: the nucleus
    cx_b, cy_b = nucleus(sub, reference.mask, btx, bty, max(3.0, 0.1 * diameter / bin_))
    cx, cy = full(cx_b, cy_b)
    center = sky.to_sky(cx, cy)

    # 4. geometry
    def geometry(s: Shape) -> Dict[str, float]:
        a, b = s.a * bin_, s.b * bin_
        return {
            "major_axis": 2 * a * scale / 60,
            "minor_axis": 2 * b * scale / 60,
            "axis_ratio": b / a,
            "ellipticity": 1 - b / a,
            "position_angle": sky.position_angle(cx, cy, s.angle, max(a, 5)),
        }

    values = geometry(reference)
    around = [geometry(shapes[i]) for i in (ref - 1, ref + 1) if 0 <= i < len(shapes)]

    def error(key, floor) -> float:
        """the mean difference to the levels 25 % below and above"""
        diffs = []
        for other in around:
            d = other[key] - values[key]
            if key == "position_angle":
                d = (d + 90) % 180 - 90
            diffs.append(abs(d))
        spread = (sum(diffs) / len(diffs)) if diffs else 0
        return max(spread, floor)

    a_pixels = reference.a * bin_
    for key, floor in (("major_axis", pixel / 60), ("minor_axis", pixel / 60), ("axis_ratio", 1 / a_pixels),
                       ("ellipticity", 1 / a_pixels), ("position_angle", math.degrees(math.atan(1 / a_pixels)))):
        result.values[key] = (values[key], error(key, floor))

    v = result.values
    v["center_ra"] = (float(center.ra.deg), pixel / 2 / 3600 / max(math.cos(center.dec.radian), 1e-6))
    v["center_dec"] = (float(center.dec.deg), pixel / 2 / 3600)
    v["center_offset"] = (float(center.separation(sky.to_sky(tx, ty)).arcsec), pixel / 2)
    v["optical_extent"] = (depth_shape.feret * pixel / 60, pixel / 60)
    v["isophotal_area"] = (depth_shape.pixels * (pixel / 60) ** 2, 4 * math.sqrt(depth_shape.pixels) * (pixel / 60) ** 2)

    if values["ellipticity"] < ROUND:
        flags.append("round")
    mask = reference.mask
    edge = bool(mask[0, :].any() or mask[-1, :].any() or mask[:, 0].any() or mask[:, -1].any())
    if edge:
        flags.append("edge")

    # 5. quality
    saturation = float(work_saturated[mask].mean())
    snr = float(sub[mask].sum() / (sigma * math.sqrt(reference.pixels)))
    dynamic_range = float(smooth[mask].max() / sigma)
    if saturation > 0.02:
        flags.append("saturated_core")

    catalog_outline = sky.ellipse(galaxy.ra, galaxy.dec, galaxy.size, galaxy.min_axis or galaxy.size,
                                  galaxy.position_angle or 0)
    coverage = coverage_of(catalog_outline, width, height)
    gradient = background_gradient(data)
    check()

    ellipse = (cx, cy, reference.a * bin_, reference.b * bin_, reference.angle)
    stars, sources, star_area = fit_stars(data, saturated, cx, cy, max(x1 - x0, y1 - y0), ellipse, log, check)
    fwhm = psf_ellipticity = (None, None)
    if len(stars) >= MIN_STARS:
        _, f_median, f_std = sigma_clipped_stats(np.array([s[2] for s in stars]), sigma=2.5)
        _, e_median, e_std = sigma_clipped_stats(np.array([s[3] for s in stars]), sigma=2.5)
        fwhm = (float(f_median * scale), float(1.2533 * f_std * scale / math.sqrt(len(stars))))
        psf_ellipticity = (float(e_median), float(1.2533 * e_std / math.sqrt(len(stars))))
        log.append(f"FWHM {fwhm[0]:.2f}″, PSF ellipticity {psf_ellipticity[0]:.2f}")
    else:
        flags.append("few_stars")
    log.append(f"stars: {len(sources)} detected, {len(stars)} fitted")

    resolution = values["major_axis"] * 60 / fwhm[0] if fwhm[0] else None
    v["pixel_scale"] = (scale, None)
    v["fwhm"] = fwhm
    v["psf_ellipticity"] = psf_ellipticity
    v["star_count"] = (float(len(stars)), None)
    v["star_density"] = (len(sources) / (star_area * (scale / 60) ** 2), None)
    # of one original pixel, about (the mean of bin² pixels has σ/bin)
    v["background_noise"] = (sigma * bin_, None)
    v["background_gradient"] = (gradient, None)
    v["galaxy_snr"] = (snr, None)
    v["dynamic_range"] = (dynamic_range, None)
    v["saturation"] = (saturation, None)
    v["coverage"] = (coverage, None)
    v["depth"] = (depth, None)
    v["reference_level"] = (reference.level, None)
    v["resolution"] = (resolution, None)

    result.quality_score = quality_score(resolution, values["major_axis"] * 60 / scale, snr, depth, saturation,
                                         gradient, coverage, edge)

    # layers of the viewer, SVG coordinates (the top left corner of the image is 0, 0)
    def svg(points):
        return [[round(x + 0.5, 1), round(y + 0.5, 1)] for x, y in points]

    def outline_of(s: Shape):
        return [svg(full(x, y) for x, y in c) for c in outlines(s.mask)]

    contours = [{"level": s.level, "reference": i == ref, "paths": outline_of(s)}
                for i, s in enumerate(shapes) if i == ref or i % CONTOUR_STEP == 0]

    result.overlays = {
        "size": [width, height],
        "contours": contours,
        "ellipse": {"x": round(cx + 0.5, 2), "y": round(cy + 0.5, 2), "a": round(reference.a * bin_, 2),
                    "b": round(reference.b * bin_, 2), "angle": round(math.degrees(reference.angle), 2)},
        "catalog": {"name": galaxy.name, "x": round(tx + 0.5, 2), "y": round(ty + 0.5, 2),
                    "outline": svg(catalog_outline)},
        "stars": [[round(x + 0.5, 1), round(y + 0.5, 1), round(f, 2)] for x, y, f, _ in stars],
        "sources": [[round(x + 0.5, 1), round(y + 0.5, 1)] for x, y in sources],
        "neighbors": [{"name": n.name, "x": round(full(bx, by)[0] + 0.5, 1), "y": round(full(bx, by)[1] + 0.5, 1)}
                      for n, bx, by, _ in markers if n.name in split_off],
    }
    log.append("measured: " + ", ".join(f"{k} {x[0]:.4g}" for k, x in v.items() if x[0] is not None))
    return result


# --- steps

def block_mean(a: np.ndarray, n: int) -> np.ndarray:
    if n == 1:
        return a.astype(np.float32, copy=False)
    h, w = a.shape[0] // n * n, a.shape[1] // n * n
    return a[:h, :w].reshape(h // n, n, w // n, n).mean(axis=(1, 3), dtype=np.float32)


def estimate_background(work: np.ndarray) -> Tuple[np.ndarray, float, bool]:
    """:return: the background, the noise and whether the background is clipped to black"""
    box = int(max(8, min(work.shape) // 12))
    clip = SigmaClip(sigma=3.0)
    with warnings.catch_warnings():
        warnings.simplefilter("ignore", AstropyUserWarning)
        try:
            first = Background2D(work, box, filter_size=3, sigma_clip=clip, bkg_estimator=MedianBackground(),
                                 exclude_percentile=25)
            rms = float(np.median(first.background_rms))
            sources = ndimage.gaussian_filter(work - first.background, 1.0) > 2 * max(rms, 1e-4)
            sources = ndimage.binary_dilation(sources, iterations=max(2, box // 4))
            second = Background2D(work, box, mask=sources, filter_size=3, sigma_clip=clip,
                                  bkg_estimator=MedianBackground(), exclude_percentile=60)
            background, sigma = second.background, float(np.median(second.background_rms))
            bg_pixels = work[~sources]
        except ValueError:
            mean, median, std = sigma_clipped_stats(work, sigma=3.0)
            background, sigma = np.full_like(work, median), float(std)
            bg_pixels = work[work <= median + 3 * std]

    low = float(np.min(work))
    clipped = bg_pixels.size > 0 and float(np.mean(bg_pixels <= low + 0.5 / 255)) > 0.3
    return background, sigma, clipped


def find_galaxy(smooth: np.ndarray, threshold: float, x: float, y: float, radius: float) -> Optional[np.ndarray]:
    """the connected area above the threshold that covers most of a small disk around the catalog position"""
    labels, count = ndimage.label(smooth > threshold)
    if count == 0:
        return None
    rr, cc = draw.disk((y, x), radius, shape=smooth.shape)
    found = labels[rr, cc]
    found = found[found > 0]
    if found.size == 0:
        return None
    label = np.bincount(found).argmax()
    return ndimage.binary_fill_holes(labels == label)


@dataclass
class Footprint:
    """the catalog ellipse of a galaxy on the binned cut-out"""
    x: float
    y: float
    a: float
    b: float
    angle: float

    def inside(self, shape) -> np.ndarray:
        rows, cols = np.indices(shape, dtype=np.float32)
        dx, dy = cols - self.x, rows - self.y
        cos, sin = math.cos(self.angle), math.sin(self.angle)
        along, across = dx * cos + dy * sin, -dx * sin + dy * cos
        return (along / max(self.a, 1)) ** 2 + (across / max(self.b, 1)) ** 2 <= 1


def separate(blurred: np.ndarray, mask: np.ndarray, target: Footprint, others: List[Footprint]) -> np.ndarray:
    """splits an area among galaxies by a watershed from their positions (see the top). The holes the neighbours
    leave are not filled. :return: the target's part, the piece at its position"""
    markers = np.zeros(mask.shape, dtype=np.int32)
    for i, footprint in enumerate([target] + others, start=1):
        rr, cc = draw.disk((footprint.y, footprint.x), 2, shape=mask.shape)
        markers[rr, cc] = i
    markers[~mask] = 0
    parts = watershed(-blurred, markers, mask=mask)
    own = parts == 1
    target_inside = target.inside(mask.shape)
    for i, other in enumerate(others, start=2):
        own |= (parts == i) & ~other.inside(mask.shape) & target_inside
    labels, _ = ndimage.label(own)
    tx = int(round(np.clip(target.x, 0, mask.shape[1] - 1)))
    ty = int(round(np.clip(target.y, 0, mask.shape[0] - 1)))
    return own if labels[ty, tx] == 0 else labels == labels[ty, tx]


def nucleus(sub: np.ndarray, mask: np.ndarray, x: float, y: float, radius: float) -> Tuple[float, float]:
    """the light weighted center of the brightest blob (above 90 % of the peak, more smoothed) near the catalog
    position, inside the galaxy"""
    smooth = ndimage.gaussian_filter(sub, 2.0)
    rr, cc = draw.disk((y, x), radius, shape=sub.shape)
    keep = mask[rr, cc]
    rr, cc = (rr[keep], cc[keep]) if keep.any() else (rr, cc)
    i = int(np.argmax(smooth[rr, cc]))
    peak_r, peak_c = rr[i], cc[i]
    labels, _ = ndimage.label(smooth >= smooth[peak_r, peak_c] * 0.9)
    blob = labels == labels[peak_r, peak_c]
    rows, cols = np.nonzero(blob)
    weights = np.clip(sub[rows, cols], 1e-9, None)
    return float((cols * weights).sum() / weights.sum()), float((rows * weights).sum() / weights.sum())


def shape_of(level: float, mask: np.ndarray) -> Shape:
    rows, cols = np.nonzero(mask)
    n = rows.size
    cov = np.cov(np.vstack([cols - cols.mean(), rows - rows.mean()])) if n > 2 else np.eye(2)
    evals, evecs = np.linalg.eigh(cov)
    minor, major = max(evals[0], 1e-9), max(evals[1], 1e-9)
    q = math.sqrt(minor / major)
    angle = math.atan2(evecs[1, 1], evecs[0, 1])
    a = math.sqrt(n / (math.pi * q))
    props = skmeasure.regionprops(mask.astype(np.uint8))
    feret = float(props[0].feret_diameter_max) if props else 2 * a
    return Shape(level=level, mask=mask, pixels=int(n), a=a, b=a * q, angle=angle, feret=feret)


def outlines(mask: np.ndarray) -> List[List[Tuple[float, float]]]:
    """the outlines of an area as polygons (x, y), simplified, the tiny ones left out"""
    padded = np.pad(mask.astype(np.float32), 1)
    result = []
    for contour in skmeasure.find_contours(padded, 0.5):
        if len(contour) < 8:
            continue
        contour = skmeasure.approximate_polygon(contour, tolerance=0.7)
        result.append([(c - 1, r - 1) for r, c in contour])
    return result


def coverage_of(outline: List[Tuple[float, float]], width: int, height: int) -> float:
    """how much of a polygon is on the image"""
    xs = np.array([p[0] for p in outline])
    ys = np.array([p[1] for p in outline])
    if not (np.isfinite(xs).all() and np.isfinite(ys).all()):
        return 0.0
    # sampled on a grid of at most ~400 × 400 points
    step = max(1.0, max(np.ptp(xs), np.ptp(ys)) / 400)
    rr, cc = draw.polygon(ys / step, xs / step)
    if rr.size == 0:
        return 1.0 if 0 <= xs.mean() < width and 0 <= ys.mean() < height else 0.0
    x, y = cc * step, rr * step
    return float(np.mean((x >= 0) & (x < width) & (y >= 0) & (y < height)))


def background_gradient(data: np.ndarray) -> float:
    """how much the background changes over the image, in % of the full scale: a plane fitted to the sigma clipped
    medians of an 8 × 8 grid, the cells that are far from it (the galaxy, nebulae) left out"""
    h, w = data.shape
    rows, cols = 8, 8
    xs, ys, zs = [], [], []
    for i in range(rows):
        for j in range(cols):
            cell = data[i * h // rows:(i + 1) * h // rows, j * w // cols:(j + 1) * w // cols]
            step = max(1, int(math.sqrt(cell.size / 20000)))
            _, median, _ = sigma_clipped_stats(cell[::step, ::step], sigma=3.0)
            xs.append((j + 0.5) / cols)
            ys.append((i + 0.5) / rows)
            zs.append(median)
    xs, ys, zs = np.array(xs), np.array(ys), np.array(zs)
    keep = np.ones(zs.size, dtype=bool)
    for _ in range(3):
        design = np.column_stack([np.ones(keep.sum()), xs[keep], ys[keep]])
        coef, *_ = np.linalg.lstsq(design, zs[keep], rcond=None)
        residual = zs - (coef[0] + coef[1] * xs + coef[2] * ys)
        mad = np.median(np.abs(residual[keep])) * 1.4826 + 1e-6
        keep = np.abs(residual) < 3 * mad
        if keep.sum() < 10:
            break
    return float((abs(coef[1]) + abs(coef[2])) * 100)


def fit_stars(data, saturated, cx, cy, size, ellipse, log, check):
    """Gaussian fits of the unsaturated, isolated stars in a square around the galaxy, on the original pixels.

    :return: the fitted stars (x, y, FWHM px, ellipticity), every detected point-like source (x, y) and the area that
        was searched, in pixels; image coordinates
    """
    h, w = data.shape
    side = int(min(max(size, STAR_REGION_MIN), STAR_REGION_MAX))
    sx0, sy0 = max(0, int(cx - side / 2)), max(0, int(cy - side / 2))
    sx1, sy1 = min(w, sx0 + side), min(h, sy0 + side)
    sx0, sy0 = max(0, sx1 - side), max(0, sy1 - side)
    region = data[sy0:sy1, sx0:sx1]
    region_saturated = saturated[sy0:sy1, sx0:sx1]

    with warnings.catch_warnings():
        warnings.simplefilter("ignore")
        try:
            bkg = Background2D(region, 64, filter_size=3, sigma_clip=SigmaClip(sigma=3.0),
                               bkg_estimator=MedianBackground(), exclude_percentile=50)
            sub = region - bkg.background
            sigma = float(np.median(bkg.background_rms))
        except ValueError:
            _, median, std = sigma_clipped_stats(region, sigma=3.0)
            sub, sigma = region - median, float(std)
        sigma = max(sigma, 0.3 / 255)

        segments = detect_sources(ndimage.gaussian_filter(sub, 1.0), 5 * sigma, npixels=5)
        if segments is None:
            return [], [], region.size
        catalog = SourceCatalog(sub, segments)

    ex, ey, ea, eb, eangle = ellipse
    cos, sin = math.cos(eangle), math.sin(eangle)

    def in_galaxy(x, y):
        dx, dy = x - ex, y - ey
        u_, v_ = dx * cos + dy * sin, -dx * sin + dy * cos
        return (u_ / (ea * 1.3 + 3)) ** 2 + (v_ / (eb * 1.3 + 3)) ** 2 <= 1

    # the columns at once: iterating the catalog makes a new catalog per source (slow with thousands)
    xs = np.asarray(catalog.xcentroid, dtype=float)
    ys = np.asarray(catalog.ycentroid, dtype=float)
    areas = np.asarray(catalog.area.value, dtype=float)
    fluxes = np.asarray(catalog.segment_flux, dtype=float)
    bx0, bx1 = np.asarray(catalog.bbox_xmin), np.asarray(catalog.bbox_xmax)
    by0, by1 = np.asarray(catalog.bbox_ymin), np.asarray(catalog.bbox_ymax)

    sources, candidates = [], []
    for i in range(len(xs)):
        x, y, area = xs[i], ys[i], areas[i]
        if not (math.isfinite(x) and math.isfinite(y)):
            continue
        if area > 2000 or in_galaxy(x + sx0, y + sy0):
            continue
        sources.append((x + sx0, y + sy0))
        if region_saturated[by0[i]:by1[i] + 1, bx0[i]:bx1[i] + 1].any():
            continue
        candidates.append((float(fluxes[i]), x, y, area))

    candidates.sort(reverse=True)
    stars = []
    fitter = fitting.LevMarLSQFitter()
    for n, (flux, x, y, area) in enumerate(candidates):
        if len(stars) >= MAX_STARS:
            break
        if n % 10 == 0:
            check()
        r = int(np.clip(3 * math.sqrt(area / math.pi), 5, 20))
        ix, iy = int(round(x)), int(round(y))
        if ix - r < 0 or iy - r < 0 or ix + r >= sub.shape[1] or iy + r >= sub.shape[0]:
            continue
        stamp = sub[iy - r:iy + r + 1, ix - r:ix + r + 1]
        yy, xx = np.mgrid[-r:r + 1, -r:r + 1]
        model = models.Gaussian2D(amplitude=float(stamp[r, r]) or float(stamp.max()), x_mean=x - ix, y_mean=y - iy,
                                  x_stddev=1.5, y_stddev=1.5) + models.Const2D(0)
        with warnings.catch_warnings():
            warnings.simplefilter("ignore")
            try:
                fitted = fitter(model, xx, yy, stamp, maxiter=200)
            except Exception:
                continue
        g = fitted[0]
        sx, sy = abs(float(g.x_stddev.value)), abs(float(g.y_stddev.value))
        if not (g.amplitude.value > 3 * sigma and 0.4 <= min(sx, sy) and max(sx, sy) <= r
                and abs(g.x_mean.value) < 2 and abs(g.y_mean.value) < 2):
            continue
        fwhm = 2.3548 * math.sqrt(sx * sy)
        stars.append((ix + float(g.x_mean.value) + sx0, iy + float(g.y_mean.value) + sy0, fwhm,
                      1 - min(sx, sy) / max(sx, sy)))

    return stars, sources, region.size


def quality_score(resolution, major_pixels, snr, depth, saturation, gradient, coverage, edge) -> float:
    """0–100, to pick the best image of a galaxy. Resolution (FWHMs across the galaxy, 1000 is full) 40 %,
    depth (the 2σ area per the catalog area, 4× is full) 20 %, signal-to-noise (10⁵ is full) 15 %, saturation 10 %,
    background gradient 15 %; times the part of the galaxy on the image, 70 % if it is cut by the edge"""
    if resolution is None:
        # no stars: guess a FWHM of 3 pixels
        resolution = major_pixels / 3
    r = min(1.0, max(0.0, math.log10(max(resolution, 1)) / 3))
    d = min(1.0, max(0.0, math.log2(max(depth, 0.25)) / 4 + 0.5))
    s = min(1.0, max(0.0, math.log10(max(snr, 1)) / 5))
    score = (0.40 * r + 0.20 * d + 0.15 * s + 0.10 * (1 - min(1.0, saturation * 5))
             + 0.15 * (1 - min(1.0, gradient / 10)))
    score *= coverage
    if edge:
        score *= 0.7
    return round(100 * score, 1)
