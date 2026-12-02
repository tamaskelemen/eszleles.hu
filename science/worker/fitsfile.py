"""A FITS file of Műhely / Változócsillagok (README-valtozocsillagok.md): the values of its header that are kept, its
pixels for the plate solving (and later the photometry), and its auto-stretched preview.

Privacy: only the keys of KEEP are ever read out of the header, so the site (SITELAT, SITELONG, …), the observer and
the like never reach the database. Serial numbers are cut out of the device names.

Pixel arrays are in the FITS order: row 0 is the bottom of the image (a TOP-DOWN file is turned over), so the WCS of
the plate solving takes the array indices as they are, and the preview is the array upside down.
"""

import math
import re
import warnings
from dataclasses import dataclass, field
from datetime import datetime, timedelta, timezone
from typing import List, Optional

import numpy as np
from astropy import units as u
from astropy.coordinates import SkyCoord
from astropy.io import fits
from PIL import Image

# the header keys that are kept (stored in fits_files.header and shown); nothing else is read
KEEP = (
    "BITPIX", "NAXIS1", "NAXIS2", "NAXIS3",
    "DATE-OBS", "DATE-AVG", "DATE-END", "DATE-EXP", "TIME-OBS", "MJD-OBS", "JD",
    "EXPTIME", "EXPOSURE", "TOTALEXP", "STACKCNT", "NCOMBINE", "LIVETIME",
    "INSTRUME", "TELESCOP", "CREATOR", "PROGRAM", "SWCREATE", "PRODUCER",
    "FILTER", "IMAGETYP", "OBJECT",
    "BAYERPAT", "COLORTYP", "XBAYROFF", "YBAYROFF", "ROWORDER",
    "XPIXSZ", "YPIXSZ", "PIXSIZE1", "PIXSIZE2", "XBINNING", "YBINNING", "FOCALLEN", "APERTURE", "APTDIA",
    "GAIN", "EGAIN", "CVF", "OFFSET", "CCD-TEMP", "SET-TEMP",
    "RA", "DEC", "OBJCTRA", "OBJCTDEC",
)
# device names: "S50_9c7d5247" → "S50"
SERIAL = re.compile(r"[_ -]?(?:sn|s/n)?[0-9a-f]{6,}$", re.IGNORECASE)
CFA_PATTERNS = ("RGGB", "BGGR", "GRBG", "GBRG")
PREVIEW_SIZE = 1280
THUMBNAIL_SIZE = 360


class FitsError(Exception):
    """The file can not be used; the message is shown to the uploader (Hungarian)."""


@dataclass
class FitsData:
    header: dict  # the kept keys (and HISTORY) as plain values
    data_kind: str  # cfa (raw colour sensor) / rgb / mono
    luminance: np.ndarray  # 2D float32, FITS order
    rgb: Optional[np.ndarray]  # (3, h, w) float32, FITS order, None for mono
    binning: int  # 2 when a raw colour frame is turned into colour pixels 2×2
    date_obs: Optional[datetime] = None
    mid_time: Optional[datetime] = None
    mid_time_exact: Optional[bool] = None
    exposure: Optional[float] = None
    stack_count: Optional[int] = None
    instrument: Optional[str] = None
    telescope: Optional[str] = None
    filter: Optional[str] = None
    bayer_pattern: Optional[str] = None
    header_scale: Optional[float] = None  # ″/px of the processed pixels, from the pixel size and the focal length
    header_ra: Optional[float] = None
    header_dec: Optional[float] = None
    notes: List[str] = field(default_factory=list)

    @property
    def height(self) -> int:
        return int(self.luminance.shape[0])

    @property
    def width(self) -> int:
        return int(self.luminance.shape[1])


def read(path: str) -> FitsData:
    try:
        hdul = fits.open(path, memmap=False)
    except Exception as e:
        raise FitsError(f"A fájl nem olvasható FITS-ként ({type(e).__name__}).")

    with hdul, warnings.catch_warnings():
        warnings.simplefilter("ignore")
        hdu = next((h for h in hdul if getattr(h, "data", None) is not None and getattr(h.data, "ndim", 0) in (2, 3)),
                   None)
        if hdu is None:
            raise FitsError("A fájlban nincs kép (2 vagy 3 dimenziós adat).")
        # a compressed (.fz) file has an empty primary header: take the keys of both, the image's own win
        raw_header = fits.Header(hdul[0].header)
        if hdu is not hdul[0]:
            raw_header.update(hdu.header)
        data = np.asarray(hdu.data, dtype=np.float32)

    header = kept_header(raw_header)
    data = np.nan_to_num(data, nan=0.0, posinf=0.0, neginf=0.0)

    bayer = str(header.get("BAYERPAT") or header.get("COLORTYP") or "").strip().upper()
    rgb = None
    binning = 1

    if data.ndim == 3:
        if data.shape[0] == 3:
            rgb = data
        elif data.shape[2] == 3:
            rgb = np.moveaxis(data, 2, 0)
        elif data.shape[0] == 1:
            data = data[0]
        else:
            raise FitsError(f"Ismeretlen adatformátum: {data.shape} (3 színcsatornát vagy egy képet várunk).")

    if rgb is not None:
        kind = "rgb"
        luminance = rgb.mean(axis=0)
    elif bayer in CFA_PATTERNS:
        kind = "cfa"
        rgb = superpixel(data, bayer, int(header.get("XBAYROFF") or 0), int(header.get("YBAYROFF") or 0))
        # all the light of the 2×2 cell, the best signal for finding the stars
        luminance = rgb[0] + 2 * rgb[1] + rgb[2]
        binning = 2
    else:
        kind = "mono"
        luminance = data
        bayer = ""

    if str(header.get("ROWORDER") or "").strip().upper() == "TOP-DOWN":
        luminance = luminance[::-1]
        rgb = rgb[:, ::-1] if rgb is not None else None

    result = FitsData(header=header, data_kind=kind, luminance=np.ascontiguousarray(luminance, dtype=np.float32),
                      rgb=np.ascontiguousarray(rgb, dtype=np.float32) if rgb is not None else None, binning=binning,
                      bayer_pattern=bayer or None)
    times(result, header)
    describe(result, header)
    return result


def kept_header(raw: fits.Header) -> dict:
    header = {}
    for key in KEEP:
        if key in raw:
            value = raw[key]
            if isinstance(value, str):
                value = value.strip()
                if key in ("INSTRUME", "TELESCOP"):
                    value = SERIAL.sub("", value)
            elif isinstance(value, (bool, np.bool_)):
                value = bool(value)
            elif isinstance(value, (int, np.integer)):
                value = int(value)
            elif isinstance(value, (float, np.floating)):
                value = float(value) if math.isfinite(value) else None
            else:
                continue
            header[key] = value
    # what was done to the image (Siril writes its stretches here); nothing with a path in it
    history = [str(h).strip() for h in raw.get("HISTORY", [])] if "HISTORY" in raw else []
    history = [h for h in history if h and "/" not in h and "\\" not in h]
    if history:
        header["HISTORY"] = history[:50]
    return header


def superpixel(data: np.ndarray, pattern: str, x_offset: int = 0, y_offset: int = 0) -> np.ndarray:
    """a raw colour frame → (3, h/2, w/2): every 2×2 cell is one colour pixel (no interpolation, the photometry needs
    the measured values); the two green ones are averaged"""
    data = data[y_offset % 2:, x_offset % 2:]
    h, w = data.shape[0] // 2 * 2, data.shape[1] // 2 * 2
    data = data[:h, :w]
    cells = {"R": [], "G": [], "B": []}
    for i, (dy, dx) in enumerate(((0, 0), (0, 1), (1, 0), (1, 1))):
        cells[pattern[i]].append(data[dy::2, dx::2])
    return np.stack([cells["R"][0], np.mean(cells["G"], axis=0), cells["B"][0]]).astype(np.float32)


def parse_time(value) -> Optional[datetime]:
    if not value or not isinstance(value, str):
        return None
    text = value.strip().replace(" ", "T")
    try:
        t = datetime.fromisoformat(text[:26])
    except ValueError:
        try:
            t = datetime.strptime(text[:10], "%Y-%m-%d")
        except ValueError:
            return None
    return t.replace(tzinfo=timezone.utc) if t.tzinfo is None else t


def number(value) -> Optional[float]:
    try:
        v = float(value)
    except (TypeError, ValueError):
        return None
    return v if math.isfinite(v) else None


def times(result: FitsData, header: dict):
    date_obs = parse_time(header.get("DATE-OBS"))
    if date_obs is not None and "T" not in str(header.get("DATE-OBS")) and header.get("TIME-OBS"):
        date_obs = parse_time(f"{header['DATE-OBS'][:10]}T{header['TIME-OBS']}")
    exposure = number(header.get("EXPTIME")) or number(header.get("EXPOSURE"))
    stack = header.get("STACKCNT") or header.get("NCOMBINE")
    stack = int(stack) if isinstance(stack, (int, float)) and stack > 0 else None

    result.date_obs = date_obs
    result.exposure = exposure
    result.stack_count = stack

    average = parse_time(header.get("DATE-AVG"))
    end = parse_time(header.get("DATE-EXP")) or parse_time(header.get("DATE-END"))
    if average is not None:
        result.mid_time, result.mid_time_exact = average, True
    elif date_obs is not None and end is not None and end > date_obs and (stack or 1) == 1:
        result.mid_time, result.mid_time_exact = date_obs + (end - date_obs) / 2, True
    elif date_obs is not None and exposure and (stack or 1) == 1:
        result.mid_time, result.mid_time_exact = date_obs + timedelta(seconds=exposure / 2), True
    elif date_obs is not None and exposure and stack:
        # a stack: DATE-OBS is the start of its first frame, the gaps between the frames are not known
        result.mid_time, result.mid_time_exact = date_obs + timedelta(seconds=exposure * stack / 2), False
        result.notes.append("stack: the middle of the exposure is estimated from STACKCNT × EXPTIME")
    elif date_obs is not None:
        result.mid_time, result.mid_time_exact = date_obs, False


def describe(result: FitsData, header: dict):
    result.instrument = (header.get("INSTRUME") or None) and str(header["INSTRUME"])[:128]
    result.telescope = (header.get("TELESCOP") or None) and str(header["TELESCOP"])[:128]
    result.filter = (header.get("FILTER") or None) and str(header["FILTER"])[:32]

    pixel = number(header.get("XPIXSZ")) or number(header.get("PIXSIZE1"))
    focal = number(header.get("FOCALLEN"))
    if pixel and focal and pixel > 0 and focal > 0:
        result.header_scale = 206.265 * pixel / focal * result.binning

    ra, dec = number(header.get("RA")), number(header.get("DEC"))
    if ra is None or dec is None:
        try:
            c = SkyCoord(str(header["OBJCTRA"]), str(header["OBJCTDEC"]), unit=(u.hourangle, u.deg))
            ra, dec = float(c.ra.deg), float(c.dec.deg)
        except Exception:
            ra = dec = None
    if ra is not None and dec is not None and 0 <= ra < 360 and -90 <= dec <= 90:
        result.header_ra, result.header_dec = ra, dec


def write_fits(luminance: np.ndarray, path: str):
    fits.PrimaryHDU(luminance).writeto(path, overwrite=True)


def autostretch(channels: np.ndarray, target: float = 0.20) -> np.ndarray:
    """(c, h, w) linear → 0..1: every channel is shifted and scaled so its sky background has the same level and the
    same spread (a neutral grey sky), then one midtone transfer puts the background at `target`"""
    out = np.empty_like(channels, dtype=np.float32)
    for c in range(channels.shape[0]):
        sample = channels[c, ::4, ::4]
        median = float(np.median(sample))
        mad = float(np.median(np.abs(sample - median))) * 1.4826 or 1e-6
        # the background at 1, its black point at 0, in units of its own noise
        out[c] = (channels[c] - (median - 2.8 * mad)) / (2.8 * mad)
    top = max(float(np.percentile(out[:, ::4, ::4], 99.995)), 1.001)
    out = np.clip(out / top, 0, 1)
    x = min(max(1 / top, 1e-6), 0.999)
    m = x * (target - 1) / (2 * x * target - target - x)
    m = min(max(m, 1e-6), 0.999999)
    return ((m - 1) * out) / ((2 * m - 1) * out - m)


def write_previews(data: FitsData, medium_path: str, thumbnail_path: str):
    channels = data.rgb if data.rgb is not None else data.luminance[np.newaxis]
    stretched = autostretch(channels)
    # FITS order → picture order (top row first)
    pixels = (np.clip(stretched[:, ::-1], 0, 1) * 255 + 0.5).astype(np.uint8)
    image = Image.fromarray(np.moveaxis(pixels, 0, 2) if pixels.shape[0] == 3 else pixels[0])
    for path, size in ((medium_path, PREVIEW_SIZE), (thumbnail_path, THUMBNAIL_SIZE)):
        copy = image.copy()
        copy.thumbnail((size, size), Image.LANCZOS)
        copy.save(path, "JPEG", quality=88, optimize=True)
