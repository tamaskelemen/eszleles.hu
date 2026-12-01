"""The image loaded for measuring, and its sky coordinates from the WCS of the plate solving.

Pixel coordinates are those of the array: x is the column, y the row counted from the top, the center of a pixel is a
whole number. The layers of the image viewer use SVG coordinates, where the top left corner of the image is (0, 0),
so a pixel center is (x + 0.5, y + 0.5).
"""

import math
import warnings
from typing import List, Tuple

import numpy as np
from astropy import units as u
from astropy.coordinates import SkyCoord
from astropy.io import fits
from astropy.wcs import WCS, FITSFixedWarning
from astropy.wcs.utils import proj_plane_pixel_scales
from PIL import Image

# big stacks are fine, they are not decompression bombs
Image.MAX_IMAGE_PIXELS = 600_000_000


def load(path: str) -> Tuple[np.ndarray, np.ndarray]:
    """
    :return: the brightness (mean of the channels) scaled to 0–1, and where the image is saturated (any channel at
        the top of its range)
    """
    with Image.open(path) as im:
        im.seek(0)  # the first frame of a GIF

        if im.mode in ("I;16", "I;16B", "I;16L", "I"):
            data = np.asarray(im, dtype=np.float32)
            top = 65535.0
            data, peak = data / top, data / top
        elif im.mode == "F":
            data = np.asarray(im, dtype=np.float32)
            top = float(np.nanmax(data)) or 1.0
            data = peak = data / top
        else:
            rgb = np.asarray(im.convert("RGB"), dtype=np.float32) / 255.0
            data = rgb.mean(axis=2)
            peak = rgb.max(axis=2)

    data = np.nan_to_num(data, nan=0.0)
    return data, peak >= 0.995


class Sky:
    def __init__(self, wcs_header: str, width: int, height: int):
        header = fits.Header.fromstring(wcs_header, sep="\n")
        with warnings.catch_warnings():
            # the header only, no image
            warnings.simplefilter("ignore", FITSFixedWarning)
            self.wcs = WCS(header)
        self.width = width
        self.height = height
        self.scale = float(np.mean(proj_plane_pixel_scales(self.wcs)) * 3600)  # arcsec/pixel
        if not math.isfinite(self.scale) or self.scale <= 0:
            raise ValueError("the WCS has no usable pixel scale")

    def to_pixel(self, ra: float, dec: float) -> Tuple[float, float]:
        # FITS rows count from the bottom
        x, y = self.wcs.all_world2pix([[ra, dec]], 0)[0]
        return float(x), float(self.height - 1 - y)

    def to_sky(self, x: float, y: float) -> SkyCoord:
        ra, dec = self.wcs.all_pix2world([[x, self.height - 1 - y]], 0)[0]
        return SkyCoord(ra * u.deg, dec * u.deg)

    def inside(self, x: float, y: float, margin: float = 0) -> bool:
        return -0.5 + margin <= x <= self.width - 0.5 - margin and -0.5 + margin <= y <= self.height - 0.5 - margin

    def position_angle(self, x: float, y: float, angle: float, length: float) -> float:
        """the position angle on the sky (east of north, 0–180) of a direction of the image (radians from +x
        towards +y) through a point"""
        start = self.to_sky(x - math.cos(angle) * length, y - math.sin(angle) * length)
        end = self.to_sky(x + math.cos(angle) * length, y + math.sin(angle) * length)
        return float(start.position_angle(end).deg % 180)

    def ellipse(self, ra: float, dec: float, major: float, minor: float, pa: float, points=72) -> List[Tuple[float, float]]:
        """the outline of an ellipse of the sky (axes in arc minutes, position angle in degrees) in pixels"""
        center = SkyCoord(ra * u.deg, dec * u.deg)
        a, b = major / 2, minor / 2
        t = np.linspace(0, 2 * math.pi, points, endpoint=False)
        # along the major axis, then the minor one (90° further east)
        along, across = a * np.cos(t), b * np.sin(t)
        angles = pa + np.degrees(np.arctan2(across, along))
        distances = np.hypot(along, across)
        sky = center.directional_offset_by(angles * u.deg, distances * u.arcmin)
        xs, ys = self.wcs.all_world2pix(sky.ra.deg, sky.dec.deg, 0)
        return [(float(x), float(self.height - 1 - y)) for x, y in zip(xs, ys)]

    def image_angle(self, ra: float, dec: float, pa: float) -> float:
        """the direction of a position angle of the sky on the image, radians from +x towards +y"""
        center = SkyCoord(ra * u.deg, dec * u.deg)
        end = center.directional_offset_by(pa * u.deg, 1 * u.arcmin)
        x0, y0 = self.to_pixel(ra, dec)
        x1, y1 = self.to_pixel(end.ra.deg, end.dec.deg)
        return math.atan2(y1 - y0, x1 - x0)
