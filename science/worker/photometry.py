"""The brightness of the known variable stars of a FITS file, Műhely / Változócsillagok phase 2
(README-valtozocsillagok.md, "Phase 2: the method, from the pilots").

On the pixels the `fits_file` job has read (FITS order, turned over when the solution was mirrored, so the WCS of the
plate solving fits the array indices: x = column, y = row, 0-based):

1. The channel: the green one of a colour image (band TG), a mono camera's image without a filter (CV) or with V (V).
   Other filters are skipped (no transformation yet).
2. A stretch recorded by Siril (`HISTORY Histogram Transf. (mid=, lo=, hi=)`) is undone; any other recorded stretch
   can't be, then only the slope test decides.
3. Gaia DR3 stars → comparison stars (isolated, unsaturated, not variable, quiet background), their V from G and
   BP−RP (Riello et al. 2021).
4. FWHM from the second moments of isolated stars; aperture radius 0.7 × FWHM, background from an annulus of 2.5–4
   apertures (sigma-clipped median).
5. The noise of an aperture is measured: the scatter (MAD) of ~300 random apertures on empty sky. Debayering and
   stacking correlate the pixels, so the noise of the annulus would be far too optimistic.
6. The fit V = a + b·m + k·(BP−RP) with 3σ clipping. b within 0.95–1.05 → linear, "measured": refit with b = 1. Not
   linear → "estimated": a cubic V(m) through the comparison stars (the rank-based method of the JPEG pilot); its
   values are a separate class, never averaged with measured ones.
7. Every VSX star in the frame that can be bright enough: magnitude ± error, or an upper limit (S/N < 5) at the
   limiting magnitude; flags for what makes a value doubtful.
"""

import math
import re
import warnings
from dataclasses import dataclass, field
from typing import Callable, Dict, List, Optional, Tuple

import numpy as np
from astropy.io import fits
from astropy.stats import SigmaClip
from astropy.wcs import WCS, FITSFixedWarning
from photutils.aperture import ApertureStats, CircularAnnulus, CircularAperture, aperture_photometry

from . import catalogs

# Gaia stars are fetched to this G (the brightest GAIA_MAX of them, catalogs.py)
G_LIMIT = 18.0
# aperture radius / FWHM (the best S/N on the NGC 2392 stack), and its smallest value in pixels (undersampled images:
# a radius below ~2 px makes the centring error dominate)
APERTURE_FWHM = 0.7
APERTURE_MIN = 2.0
ANNULUS = (2.5, 4.0)
# random empty-sky apertures for the noise
NOISE_APERTURES = 300
NOISE_FREE = 4.0  # no Gaia star within this many apertures
# linear: the slope of the fit within these; it is fitted on the stars of S/N ≥ LINEARITY_SNR only (near the S/N cut of
# the comparison stars the ones that came out brighter by noise are kept, the others not: that bias tilts the slope)
SLOPE_RANGE = (0.95, 1.05)
LINEARITY_SNR = 20
# weights 1 / (σ² + WEIGHT_FLOOR²): the noise of the faint stars counts, the brightest don't dominate
WEIGHT_FLOOR = 0.02
# the fewest comparison stars of a fit
MIN_COMPARISONS = 5
# a comparison star: S/N at least, isolated (no Gaia neighbour within ISOLATION apertures less than NEIGHBOUR_DMAG
# fainter), a quiet annulus (its scatter at most BUSY times the sky's)
COMP_SNR = 10
ISOLATION = 2.5
NEIGHBOUR_DMAG = 3.0
BUSY = 2.5
# a pixel above this part of the brightest one is taken as saturated
SATURATION = 0.9
# a star is detected at S/N 5; the limiting magnitude is there too
DETECTION_SNR = 5
# VSX types that are not measured (old supernovae of other galaxies)
SKIPPED_TYPES = re.compile(r"^SN")
# a VSX star is measured when its brightest magnitude is at most this much fainter than the limit
MAX_BEYOND_LIMIT = 1.0
# the estimated (rank-based) values: the scatter of the comparison stars around the star is the error, a value is not
# given above this
ESTIMATE_MAX_ERROR = 0.7
ESTIMATE_WINDOW = 0.75
# Johnson V from Gaia G and BP−RP (Riello et al. 2021, table C2), valid for −0.5 < BP−RP < 5
COLOR_RANGE = (-0.5, 5.0)

SIRIL_STRETCH = re.compile(r"Histogram Transf\.\s*\(mid=([\d.]+),\s*lo=([\d.]+),\s*hi=([\d.]+)\)", re.IGNORECASE)
# what can't be undone: other stretches and curves
OTHER_STRETCH = re.compile(r"asinh|generali[sz]ed hyperbolic|\bGHS\b|curves|saturation|log(arithmic)? stretch|"
                           r"autostretch|deconvolution|unsharp|wavelet", re.IGNORECASE)


@dataclass
class Measurement:
    star: catalogs.VsxStar
    x: float
    y: float
    magnitude: Optional[float]
    error: Optional[float]
    upper_limit: bool
    snr: Optional[float]
    flags: List[str] = field(default_factory=list)


@dataclass
class Result:
    status: str  # measured / estimated / failed / skipped
    message: Optional[str] = None  # for the uploader (Hungarian)
    band: Optional[str] = None
    slope: Optional[float] = None
    slope_error: Optional[float] = None
    scatter: Optional[float] = None
    stretch_inverted: bool = False
    fwhm: Optional[float] = None
    aperture: Optional[float] = None
    limiting_mag: Optional[float] = None
    comparison_count: Optional[int] = None
    measurements: List[Measurement] = field(default_factory=list)
    details: Dict = field(default_factory=dict)


def gaia_v(g: np.ndarray, c: np.ndarray) -> np.ndarray:
    """Johnson V from Gaia G and BP−RP"""
    return g - (-0.02704 + 0.01424 * c - 0.2156 * c ** 2 + 0.01426 * c ** 3)

# narrowband and dual-band (light pollution) filters of colour cameras: the green channel is not TG then, the colour
# term only partly makes up for it (Seestar "LP" = Hα + OIII; red stars differed by up to 0.4 mag between frames of
# minutes). Measured, but every value is flagged.
NARROWBAND = re.compile(r"^(LP|DUO|DUAL|NB|HA|H-?ALPHA|OIII|O3|SII|S2|HOO|SHO)\b|L-?E(NHANCE|XTREME|ULTIMATE)|"
                        r"DUAL[ -]?BAND|NARROW|NBZ|ALP-?T|QUAD", re.IGNORECASE)


def is_narrowband(name: Optional[str]) -> bool:
    return bool(name) and bool(NARROWBAND.search(name.strip()))


def band_of(data) -> Tuple[Optional[str], Optional[np.ndarray]]:
    """the band and the channel to measure, or (None, None) when the filter has no transformation yet"""
    if data.rgb is not None:
        return "TG", data.rgb[1]
    name = (data.filter or "").strip().upper()
    if name in ("", "L", "LUM", "LUMINANCE", "CLEAR", "C", "CLR", "NONE", "NO", "OPEN", "CV", "IRCUT", "UVIR"):
        return "CV", data.luminance
    if name in ("V", "JOHNSON V", "V-JOHNSON", "JV", "GREEN", "G"):
        return "V", data.luminance
    return None, None


def stretches_of(header: dict) -> Tuple[List[Tuple[float, float, float]], List[str]]:
    """Siril's histogram transformations (mid, lo, hi) in the order they were done, and the other recorded stretches"""
    found, others = [], []
    for line in header.get("HISTORY") or []:
        m = SIRIL_STRETCH.search(line)
        if m:
            found.append((float(m.group(1)), float(m.group(2)), float(m.group(3))))
        elif OTHER_STRETCH.search(line):
            others.append(line)
    return found, others


def mtf(m: float, x: np.ndarray) -> np.ndarray:
    """the midtone transfer function of Siril / PixInsight"""
    return (m - 1) * x / ((2 * m - 1) * x - m)


def undo_stretches(channel: np.ndarray, stretches, full_scale: float) -> np.ndarray:
    """x' = (x − lo)/(hi − lo) clipped, y = MTF(mid, x'); undone in reverse: x' = MTF(1 − mid, y), x = x'(hi − lo) + lo"""
    y = np.clip(channel / full_scale, 0, 1).astype(np.float64)
    for mid, lo, hi in reversed(stretches):
        y = mtf(1 - mid, y) * (hi - lo) + lo
    return y.astype(np.float32)


def measure(data, wcs_header: str, lines: List[str], check: Callable[[], None] = lambda: None) -> Result:
    band, channel = band_of(data)
    if band is None:
        return Result("skipped", f"A(z) {data.filter} szűrős képekhez még nincs átszámítás (V, szűrő nélküli és "
                                 "színes képeket mérünk).")

    narrowband = data.rgb is not None and is_narrowband(data.filter)
    if narrowband:
        lines.append(f"narrowband filter {data.filter!r}: every value is flagged")
    stretches, others = stretches_of(data.header)
    image = channel
    inverted = False
    if stretches and not others:
        bitpix = data.header.get("BITPIX")
        full_scale = 65535.0 if (isinstance(bitpix, int) and bitpix > 0) or float(channel.max()) > 1.5 else 1.0
        image = undo_stretches(channel, stretches, full_scale)
        inverted = True
        lines.append(f"Siril's stretches undone: {stretches} (of {full_scale:g})")
    elif others:
        lines.append(f"stretches that can't be undone: {others}")

    height, width = image.shape
    with warnings.catch_warnings():
        warnings.simplefilter("ignore", FITSFixedWarning)
        wcs = WCS(fits.Header.fromstring(wcs_header, sep="\n"))
    scale = float(np.mean(np.abs(np.linalg.eigvals(wcs.pixel_scale_matrix)))) * 3600

    center = wcs.all_pix2world([[(width - 1) / 2, (height - 1) / 2]], 0)[0]
    corners = wcs.all_pix2world([[0, 0], [width - 1, 0], [0, height - 1], [width - 1, height - 1]], 0)
    radius = max(catalogs.separation(center[0], center[1], ra, dec) for ra, dec in corners)

    # raises catalogs.CatalogError when no source answers (the job waits then, fitsjob.py)
    gaia, complete = catalogs.gaia(float(center[0]), float(center[1]), radius, G_LIMIT, lines)
    vsx = catalogs.vsx(float(center[0]), float(center[1]), radius, lines)
    check()

    def to_pixels(ras, decs) -> Tuple[np.ndarray, np.ndarray]:
        if len(ras) == 0:
            return np.zeros(0), np.zeros(0)
        xy = wcs.all_world2pix(np.column_stack([ras, decs]), 0)
        return xy[:, 0], xy[:, 1]

    g_ra = np.array([s.ra for s in gaia])
    g_dec = np.array([s.dec for s in gaia])
    g_mag = np.array([s.g for s in gaia])
    g_color = np.array([np.nan if s.bp_rp is None else s.bp_rp for s in gaia])
    g_var = np.array([s.variable for s in gaia], dtype=bool)
    gx, gy = to_pixels(g_ra, g_dec)

    # the sky: level, the noise of one pixel, the saturation level
    sample = image[::3, ::3]
    clip = SigmaClip(sigma=3, maxiters=5)
    sky = clip(sample[np.isfinite(sample)], masked=False)
    sky_level, sky_sigma = float(np.median(sky)), float(np.std(sky))
    peak_level = float(np.max(image))
    saturation = sky_level + SATURATION * (peak_level - sky_level)
    if sky_sigma <= 0:
        return Result("failed", "A kép háttere üres (nulla zaj): nem mérhető.", band=band)

    inside = (gx > 1) & (gx < width - 2) & (gy > 1) & (gy < height - 2)

    # --- FWHM from isolated bright stars
    fwhm = max(1.5, min(40.0, 3.0 / scale))
    for _ in range(2):
        found = []
        isolation = 4 * fwhm
        for i in np.argsort(g_mag):
            if not inside[i] or len(found) >= 60:
                continue
            if neighbours(i, gx, gy, g_mag, isolation, 2.5).size:
                continue
            value = star_fwhm(image, gx[i], gy[i], fwhm, sky_sigma, saturation)
            if value is not None:
                found.append(value)
        if len(found) < 3:
            return Result("failed", "Nem találtunk elég mérhető csillagot a képen.", band=band,
                          details={"stars_for_fwhm": len(found)})
        fwhm = float(np.median(found))
    lines.append(f"FWHM {fwhm:.2f} px = {fwhm * scale:.1f}″ (from {len(found)} stars), sky {sky_level:.4g} "
                 f"± {sky_sigma:.3g}, saturation {saturation:.4g}")
    check()

    r = max(APERTURE_FWHM * fwhm, APERTURE_MIN)
    r_in, r_out = ANNULUS[0] * r, ANNULUS[1] * r
    margin = r_out + 2

    def photometry(xs, ys):
        """flux (background subtracted), the scatter of the annulus, the peak pixel"""
        positions = np.column_stack([xs, ys])
        aperture = CircularAperture(positions, r)
        annulus = CircularAnnulus(positions, r_in, r_out)
        background = ApertureStats(image, annulus, sigma_clip=clip)
        total = aperture_photometry(image, aperture, method="exact")["aperture_sum"]
        flux = np.asarray(total, dtype=float) - np.asarray(background.median, dtype=float) * aperture.area
        peak = np.asarray(ApertureStats(image, aperture).max, dtype=float)
        return flux, np.asarray(background.std, dtype=float), peak

    # --- the noise of an aperture, measured on empty sky
    rng = np.random.default_rng(12345)
    free = NOISE_FREE * r
    spots = []
    if gx.size:
        from scipy.spatial import cKDTree
        tree = cKDTree(np.column_stack([gx, gy]))
    else:
        tree = None
    for _ in range(NOISE_APERTURES * 10):
        x = rng.uniform(margin, width - margin)
        y = rng.uniform(margin, height - margin)
        if tree is None or not tree.query_ball_point([x, y], free):
            spots.append((x, y))
            if len(spots) >= NOISE_APERTURES:
                break
    if len(spots) < 30:
        return Result("failed", "Túl zsúfolt a mező: nincs elég üres égterület a zaj méréséhez.", band=band)
    flux, busy, _ = photometry(np.array([s[0] for s in spots]), np.array([s[1] for s in spots]))
    # stars fainter than the catalogue and nebulae make a tail: the MAD is robust to it
    noise = 1.4826 * float(np.median(np.abs(flux - np.median(flux))))
    pixel_noise = sky_sigma * math.sqrt(math.pi * r * r)
    lines.append(f"aperture r = {r:.2f} px, annulus {r_in:.1f}–{r_out:.1f} px; noise of an aperture {noise:.4g} "
                 f"(measured on {len(spots)} empty apertures; uncorrelated pixels would give {pixel_noise:.4g})")
    if noise <= 0:
        return Result("failed", "A kép zaja nem mérhető.", band=band)
    sky_busy = float(np.median(busy))
    check()

    # --- comparison stars
    near_vsx = np.zeros(gx.size, dtype=bool)
    vx, vy = to_pixels(np.array([v.ra for v in vsx]), np.array([v.dec for v in vsx]))
    if tree is not None and vx.size:
        for x, y in zip(vx, vy):
            for j in tree.query_ball_point([x, y], max(1.0, 2.0 / scale)):
                near_vsx[j] = True

    candidates = [i for i in range(gx.size)
                  if margin < gx[i] < width - margin and margin < gy[i] < height - margin
                  and not g_var[i] and not near_vsx[i] and COLOR_RANGE[0] < g_color[i] < COLOR_RANGE[1]
                  and g_mag[i] <= complete - NEIGHBOUR_DMAG
                  and not neighbours(i, gx, gy, g_mag, ISOLATION * r, NEIGHBOUR_DMAG).size]
    if not candidates:
        return Result("failed", "Nincs összehasonlító csillag a mezőben.", band=band, fwhm=fwhm, aperture=r)
    idx = np.array(candidates)
    cx, cy = centroids(image, gx[idx], gy[idx], fwhm, sky_sigma)
    moved = np.hypot(cx - gx[idx], cy - gy[idx])
    flux, busy, peak = photometry(cx, cy)
    snr = flux / noise
    good = ((snr >= COMP_SNR) & (peak < saturation) & (busy <= BUSY * sky_busy) & (moved <= max(1.0, fwhm)))
    idx, cx, cy, flux, snr = idx[good], cx[good], cy[good], flux[good], snr[good]
    lines.append(f"comparison stars: {len(candidates)} isolated Gaia stars, {idx.size} measurable")
    if idx.size < MIN_COMPARISONS:
        return Result("failed", f"Kevés az összehasonlító csillag ({idx.size}).", band=band, fwhm=fwhm, aperture=r,
                      comparison_count=int(idx.size))

    m = -2.5 * np.log10(flux)
    m_err = 1.0857 / snr
    color = g_color[idx]
    v = gaia_v(g_mag[idx], color)

    # --- the linearity test: V = a + b·m + k·c
    weight = 1 / (m_err ** 2 + WEIGHT_FLOOR ** 2)
    bright = snr >= LINEARITY_SNR
    if bright.sum() < MIN_COMPARISONS:
        bright = np.ones_like(bright)
    design = np.column_stack([np.ones_like(m), m, color])
    kept = clipped_fit(design[bright], v[bright], weight[bright])
    coef, cov, resid_scatter = solve(design[bright][kept], v[bright][kept], weight[bright][kept])
    slope, slope_error = float(coef[1]), float(math.sqrt(max(cov[1, 1], 0)))
    lines.append(f"linearity: V = {coef[0]:.3f} + {slope:.3f}(±{slope_error:.3f})·m + {coef[2]:.3f}·(BP−RP), "
                 f"scatter {resid_scatter:.3f} on {int(kept.sum())} of {int(bright.sum())} stars of S/N ≥ "
                 f"{LINEARITY_SNR}, V {v[bright][kept].min():.2f}–{v[bright][kept].max():.2f}")
    linear = SLOPE_RANGE[0] <= slope <= SLOPE_RANGE[1]
    uncertain = False
    if not linear and slope_error > 0.025 and abs(slope - 1) <= 2 * slope_error and slope_error <= 0.1:
        # too few or too similar stars to tell: taken as linear, flagged
        linear, uncertain = True, True

    result = Result("measured" if linear else "estimated", band=band, slope=slope, slope_error=slope_error,
                    stretch_inverted=inverted, fwhm=fwhm, aperture=r)

    if linear:
        # b = 1: V − m = a + k·c
        design = np.column_stack([np.ones_like(m), color])
        used = clipped_fit(design, v - m, weight)
        coef2, cov2, scatter = solve(design[used], (v - m)[used], weight[used])
        a, k = float(coef2[0]), float(coef2[1])
        zp_error = math.sqrt(max(cov2[0, 0], 0))
        # the scatter the noise does not explain (flat field, colour, the catalogue): added to every error
        extra = math.sqrt(max(0.0, scatter ** 2 - float(np.median(m_err[used] ** 2))))

        def magnitude(mi, ci):
            return a + mi + k * ci

        fit = {"a": a, "k": k, "zero_point_error": zp_error, "extra": extra}
        lines.append(f"measured: V = m + {a:.3f} + {k:.3f}·(BP−RP), scatter {scatter:.3f}, extra {extra:.3f}")
    else:
        used = clipped_fit(np.column_stack([np.ones_like(m), m, m ** 2, m ** 3]), v, weight)
        poly = np.polyfit(m[used], v[used], 3, w=np.sqrt(weight[used]))
        resid = v - np.polyval(poly, m)
        scatter = robust_std(resid[used])
        a = k = 0.0

        def magnitude(mi, ci):
            return float(np.polyval(poly, mi))

        fit = {"polynomial": [float(p) for p in poly]}
        lines.append(f"not linear (slope {slope:.3f}): estimated with a cubic V(m), scatter {scatter:.3f}")

    result.scatter = scatter
    result.comparison_count = int(used.sum())
    median_color = float(np.median(color[used]))
    m_limit = -2.5 * math.log10(DETECTION_SNR * noise)
    result.limiting_mag = magnitude(m_limit, median_color)
    m_used = m[used]
    lines.append(f"limiting magnitude {result.limiting_mag:.2f} (S/N {DETECTION_SNR})")

    def estimate_error(mi) -> Optional[float]:
        near = np.abs(m_used - mi) <= ESTIMATE_WINDOW
        values = resid[used][near] if near.sum() >= 3 else resid[used]
        return robust_std(values)

    # --- the variable stars
    for j, star in enumerate(vsx):
        x, y = vx[j], vy[j]
        if not (margin < x < width - margin and margin < y < height - margin):
            continue
        if star.type and SKIPPED_TYPES.match(star.type):
            continue
        if star.max_mag is not None and star.max_mag > result.limiting_mag + MAX_BEYOND_LIMIT:
            continue
        flags = []
        # the star in Gaia: its colour
        match = None
        if tree is not None:
            hits = tree.query_ball_point([x, y], max(1.0, 1.5 / scale))
            if hits:
                match = min(hits, key=lambda h: g_mag[h])
        if match is not None and np.isfinite(g_color[match]):
            ci = float(np.clip(g_color[match], *COLOR_RANGE))
        else:
            ci = median_color
            flags.append("no_color")
        # forced at the catalogue position, centred when it is bright enough
        f0, _, _ = photometry(np.array([x]), np.array([y]))
        if f0[0] / noise >= COMP_SNR:
            sx, sy = centroids(image, np.array([x]), np.array([y]), fwhm, sky_sigma)
            if math.hypot(sx[0] - x, sy[0] - y) <= max(1.0, fwhm):
                x, y = float(sx[0]), float(sy[0])
            else:
                flags.append("offset")
        f, b, p = photometry(np.array([x]), np.array([y]))
        f, b, p = float(f[0]), float(b[0]), float(p[0])
        s = f / noise
        g_star = g_mag[match] if match is not None else (star.max_mag if star.max_mag is not None else 99)
        if tree is not None:
            close = [h for h in tree.query_ball_point([x, y], ISOLATION * r)
                     if h != match and g_mag[h] < g_star + NEIGHBOUR_DMAG]
            if close:
                flags.append("blend")
        if b > BUSY * sky_busy:
            flags.append("background")
        if uncertain:
            flags.append("linearity_uncertain")
        if narrowband:
            flags.append("narrowband_filter")
        if not data.mid_time_exact:
            flags.append("time_estimated")

        if p >= saturation:
            flags.append("saturated")
            result.measurements.append(Measurement(star, x, y, None, None, False, s, flags))
            continue
        if s < DETECTION_SNR:
            result.measurements.append(Measurement(star, x, y, result.limiting_mag, None, True, s, flags))
            continue
        mi = -2.5 * math.log10(f)
        value = magnitude(mi, ci)
        if linear:
            error = math.sqrt((1.0857 / s) ** 2 + zp_error ** 2 + extra ** 2)
        else:
            if mi < m_used.min() - 0.3 or mi > m_used.max() + 0.3:
                flags.append("outside_comparisons")
            error = estimate_error(mi)
            if error is None or error > ESTIMATE_MAX_ERROR:
                flags.append("too_uncertain")
                result.measurements.append(Measurement(star, x, y, None, None, False, s, flags))
                continue
            error = math.sqrt(error ** 2 + (1.0857 / s) ** 2)
        result.measurements.append(Measurement(star, x, y, value, error, False, s, flags))

    measured = sum(1 for mm in result.measurements if mm.magnitude is not None and not mm.upper_limit)
    lines.append(f"variable stars: {len(result.measurements)} in the frame and possibly visible, {measured} measured")

    result.details = {
        "fit": {**fit, "slope": slope, "slope_error": slope_error, "scatter": scatter, "n": int(used.sum()),
                "uncertain": uncertain},
        "narrowband_filter": data.filter if narrowband else None,
        "noise": {"aperture": noise, "pixel": sky_sigma, "uncorrelated": pixel_noise, "spots": len(spots)},
        "aperture": {"r": r, "r_in": r_in, "r_out": r_out},
        "saturation": saturation,
        "stretches": [list(s) for s in stretches] if inverted else [],
        "other_stretches": others,
        "gaia_complete": complete,
        # Gaia source, x, y, V (catalogue), BP−RP, m (instrumental), used in the fit
        "comparisons": [[int(gaia[i].source), round(float(cx[n]), 1), round(float(cy[n]), 1), round(float(v[n]), 3),
                         round(float(color[n]), 3), round(float(m[n]), 4), bool(used[n])]
                        for n, i in enumerate(idx)],
    }
    return result


def neighbours(i: int, xs: np.ndarray, ys: np.ndarray, mags: np.ndarray, radius: float, dmag: float) -> np.ndarray:
    """the other stars within radius that are less than dmag fainter than star i"""
    d = np.hypot(xs - xs[i], ys - ys[i])
    near = (d < radius) & (mags < mags[i] + dmag)
    near[i] = False
    return np.nonzero(near)[0]


def cutout(image: np.ndarray, x: float, y: float, half: int):
    """the box around (x, y) and its origin, or None near the edge"""
    ix, iy = int(round(x)), int(round(y))
    if ix - half < 0 or iy - half < 0 or ix + half >= image.shape[1] or iy + half >= image.shape[0]:
        return None
    return image[iy - half:iy + half + 1, ix - half:ix + half + 1], ix - half, iy - half


def centroids(image: np.ndarray, xs, ys, fwhm: float, sky_sigma: float) -> Tuple[np.ndarray, np.ndarray]:
    """intensity-weighted centres within one FWHM, three rounds; a star that can't be centred stays where it was"""
    half = int(math.ceil(2.5 * fwhm)) + 1
    out_x, out_y = np.array(xs, dtype=float), np.array(ys, dtype=float)
    for n in range(out_x.size):
        x, y = out_x[n], out_y[n]
        for _ in range(3):
            box = cutout(image, x, y, half)
            if box is None:
                break
            pixels, x0, y0 = box
            level = np.median(pixels)
            yy, xx = np.mgrid[0:pixels.shape[0], 0:pixels.shape[1]]
            weight = pixels - level
            weight[(np.hypot(xx + x0 - x, yy + y0 - y) > max(fwhm, 1.5)) | (weight < 2 * sky_sigma)] = 0
            total = weight.sum()
            if total <= 0:
                break
            x, y = float((weight * (xx + x0)).sum() / total), float((weight * (yy + y0)).sum() / total)
        out_x[n], out_y[n] = x, y
    return out_x, out_y


def star_fwhm(image: np.ndarray, x: float, y: float, fwhm: float, sky_sigma: float, saturation: float) -> Optional[float]:
    """the FWHM of a bright unsaturated star from its second moments, or None"""
    cx, cy = centroids(image, [x], [y], fwhm, sky_sigma)
    if math.hypot(cx[0] - x, cy[0] - y) > max(2.0, 1.5 * fwhm):
        return None
    half = int(math.ceil(3 * fwhm)) + 2
    box = cutout(image, cx[0], cy[0], half)
    if box is None:
        return None
    pixels, x0, y0 = box
    yy, xx = np.mgrid[0:pixels.shape[0], 0:pixels.shape[1]]
    d = np.hypot(xx + x0 - cx[0], yy + y0 - cy[0])
    ring = pixels[(d > 2.2 * fwhm) & (d <= half)]
    if ring.size < 8:
        return None
    level = float(np.median(ring))
    signal = pixels - level
    peak = float(pixels[d <= max(fwhm, 1.5)].max())
    if peak >= saturation or peak - level < 30 * sky_sigma:
        return None
    signal[(d > 2 * fwhm) | (signal < 0)] = 0
    total = signal.sum()
    if total <= 0:
        return None
    dx, dy = xx + x0 - cx[0], yy + y0 - cy[0]
    sigma2 = float((signal * (dx ** 2 + dy ** 2)).sum() / total) / 2
    if sigma2 <= 0:
        return None
    value = 2.3548 * math.sqrt(sigma2)
    return value if 0.8 <= value <= 80 else None


def solve(a: np.ndarray, b: np.ndarray, w: np.ndarray):
    """weighted least squares: the coefficients, their covariance (scaled by the scatter), the robust scatter of the
    residuals"""
    sw = np.sqrt(w)
    coef, *_ = np.linalg.lstsq(a * sw[:, None], b * sw, rcond=None)
    resid = b - a @ coef
    dof = max(1, a.shape[0] - a.shape[1])
    s2 = float((w * resid ** 2).sum() / dof)
    try:
        cov = np.linalg.inv((a * w[:, None]).T @ a) * s2
    except np.linalg.LinAlgError:
        cov = np.full((a.shape[1], a.shape[1]), np.inf)
    return coef, cov, robust_std(resid)


def clipped_fit(a: np.ndarray, b: np.ndarray, w: np.ndarray, rounds: int = 5, sigma: float = 3.0) -> np.ndarray:
    """the rows kept by sigma clipping (MAD) of a weighted least squares fit"""
    used = np.ones(b.size, dtype=bool)
    sw = np.sqrt(w)
    for _ in range(rounds):
        if used.sum() <= a.shape[1] + 1:
            break
        coef, *_ = np.linalg.lstsq(a[used] * sw[used, None], b[used] * sw[used], rcond=None)
        resid = b - a @ coef
        s = robust_std(resid[used]) or 1e-9
        now = np.abs(resid - np.median(resid[used])) <= sigma * max(s, 0.005)
        if (now == used).all():
            break
        used = now
    return used


def robust_std(values) -> Optional[float]:
    values = np.asarray(values, dtype=float)
    if values.size == 0:
        return None
    return 1.4826 * float(np.median(np.abs(values - np.median(values))))
