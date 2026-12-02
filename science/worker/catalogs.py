"""The star catalogues of Műhely / Változócsillagok (README-valtozocsillagok.md): Gaia DR3 (the comparison stars) and
VSX (the variable stars), by cone searches.

Sources, tried in order: VizieR at CDS, its CfA mirror (CDS was down for days in 2026), and for Gaia the TAP of
NOIRLab's Data Lab (`gaia_dr3.gaia_source`; its ADQL geometry is broken, so a box is asked and cut to the circle), then
the TAP of GAVO (Heidelberg, `gaia.dr3lite`, no variability flag; its sync mode times out after ~30 s when busy, its
async queue did not run jobs for minutes on 2026-12-02); twice, ROUND_PAUSE apart. A VizieR server that has trouble answers
200 with `Error=` in the comments, or without the description of the table: that counts as a failure, never as an
empty field (a real empty answer still has its `#Table` and `#Column` lines).

The answers are cached as JSON files under FITS_DIR/catalogs for CACHE_DAYS: a cached cone that covers the asked one
(deep enough for Gaia) is used, so the raw frames of a night (a slowly drifting field) cost one query. The cones are
asked a bit wider than needed for the same reason.
"""

import glob
import json
import math
import os
import time
import urllib.parse
import urllib.request
from dataclasses import asdict, dataclass
from typing import List, Optional, Tuple

from . import config

VIZIER = ("https://vizier.cds.unistra.fr/viz-bin/asu-tsv", "https://vizier.cfa.harvard.edu/viz-bin/asu-tsv")
NOIRLAB_TAP = "https://datalab.noirlab.edu/tap/sync"
GAVO_TAP = "https://dc.zah.uni-heidelberg.de/tap"
# the most rows of NOIRLab's box (the circle is cut out of it)
NOIRLAB_MAX = 30000
USER_AGENT = "eszleles-science"
TIMEOUT = 45
ROUNDS = 2
ROUND_PAUSE = 5
CACHE_DAYS = 30
# the most Gaia stars of one field (the brightest ones)
GAIA_MAX = 8000
# a cone is asked this much wider (and this many degrees more), so the next frames of a night find it in the cache
WIDER = 1.15
WIDER_PLUS = 0.03


class CatalogError(Exception):
    """No source answered."""


@dataclass
class GaiaStar:
    source: int
    ra: float
    dec: float
    g: float
    bp_rp: Optional[float]
    variable: bool  # Gaia's VarFlag = VARIABLE (only VizieR has it)


@dataclass
class VsxStar:
    oid: int
    name: str
    type: Optional[str]
    ra: float
    dec: float
    max_mag: Optional[float]
    max_band: Optional[str]
    min_mag: Optional[float]
    min_band: Optional[str]
    min_is_amplitude: bool  # VSX: the "min" is an amplitude
    period: Optional[float]
    epoch: Optional[float]


def gaia(ra: float, dec: float, radius: float, g_limit: float, lines: List[str]) -> Tuple[List[GaiaStar], float]:
    """the Gaia stars of the cone brighter than g_limit, the brightest GAIA_MAX of them
    :return: the stars and the magnitude the list is complete to (lower than g_limit when it was cut)"""
    cached = from_cache("gaia", ra, dec, radius, g_limit)
    if cached is not None:
        rows, complete = cached
        lines.append(f"Gaia: {len(rows)} stars from the cache")
        return [GaiaStar(**r) for r in rows], complete

    wide = radius * WIDER + WIDER_PLUS
    sources = [(url, lambda url=url: gaia_vizier(url, ra, dec, wide, g_limit)) for url in VIZIER]
    sources.append((NOIRLAB_TAP, lambda: gaia_noirlab(ra, dec, wide, g_limit)))
    sources.append((GAVO_TAP, lambda: gaia_gavo(ra, dec, wide, g_limit)))
    errors = []
    stars = None
    for round_ in range(ROUNDS):
        if round_:
            time.sleep(ROUND_PAUSE)
        for source, query in sources:
            try:
                stars, complete = query()
                break
            except Exception as e:
                errors.append(f"{source}: {type(e).__name__}: {e}")
        if stars is not None:
            break
    if stars is None:
        lines += errors
        raise CatalogError("Gaia")

    lines += errors
    lines.append(f"Gaia: {len(stars)} stars from {source} (complete to G {complete:.2f})")
    to_cache("gaia", ra, dec, wide, complete, [asdict(s) for s in stars])
    return stars, complete


def gaia_vizier(url: str, ra: float, dec: float, radius: float, g_limit: float):
    text = fetch(url + "?" + urllib.parse.urlencode({
        "-source": "I/355/gaiadr3", "-c": f"{ra:.6f} {dec:+.6f}", "-c.rd": f"{radius:.5f}",
        "-out": "Source,RA_ICRS,DE_ICRS,Gmag,BP-RP,VarFlag", "Gmag": f"<{g_limit:.2f}",
        "-out.max": str(GAIA_MAX), "-sort": "Gmag"}), vizier=True)
    stars = [GaiaStar(int(c[0]), float(c[1]), float(c[2]), float(c[3]), number(c[4]), c[5] == "VARIABLE")
             for c in tsv_rows(text, 6) if number(c[3]) is not None]
    return stars, depth(stars, g_limit, GAIA_MAX)


def gaia_noirlab(ra: float, dec: float, radius: float, g_limit: float):
    """NOIRLab's TAP: its ADQL geometry (POINT, CIRCLE) does not work, so a box of ra/dec is asked and cut to the
    circle here"""
    where = []
    if abs(dec) + radius >= 89.5:
        where.append(f"dec {'>' if dec > 0 else '<'} {dec - radius if dec > 0 else dec + radius:.6f}")
    else:
        d_ra = radius / math.cos(math.radians(abs(dec) + radius))
        low, high = (ra - d_ra) % 360, (ra + d_ra) % 360
        ra_part = (f"ra BETWEEN {low:.6f} AND {high:.6f}" if low < high
                   else f"(ra >= {low:.6f} OR ra <= {high:.6f})")
        where += [ra_part, f"dec BETWEEN {dec - radius:.6f} AND {dec + radius:.6f}"]
    query = (f"SELECT TOP {NOIRLAB_MAX} source_id, ra, dec, phot_g_mean_mag, bp_rp, phot_variable_flag "
             f"FROM gaia_dr3.gaia_source WHERE {' AND '.join(where)} AND phot_g_mean_mag < {g_limit:.2f} "
             f"ORDER BY phot_g_mean_mag")
    rows = csv_rows(fetch(NOIRLAB_TAP, {"REQUEST": "doQuery", "LANG": "ADQL", "FORMAT": "csv", "QUERY": query}),
                    "source_id")
    box_depth = depth(rows, g_limit, NOIRLAB_MAX, key=lambda c: number(c[3]))
    stars = [GaiaStar(int(c[0]), float(c[1]), float(c[2]), float(c[3]), number(c[4]), c[5] == "VARIABLE")
             for c in rows if number(c[3]) is not None and separation(ra, dec, float(c[1]), float(c[2])) <= radius]
    stars = stars[:GAIA_MAX]
    return stars, min(box_depth, depth(stars, g_limit, GAIA_MAX))


def gaia_gavo(ra: float, dec: float, radius: float, g_limit: float):
    """GAVO's TAP (sync: it times out after ~30 s on a busy server)"""
    query = (f"SELECT TOP {GAIA_MAX} source_id, ra, dec, phot_g_mean_mag, phot_bp_mean_mag, phot_rp_mean_mag "
             f"FROM gaia.dr3lite WHERE 1 = CONTAINS(POINT('ICRS', ra, dec), "
             f"CIRCLE('ICRS', {ra:.6f}, {dec:.6f}, {radius:.5f})) AND phot_g_mean_mag < {g_limit:.2f} "
             f"ORDER BY phot_g_mean_mag")
    rows = csv_rows(fetch(f"{GAVO_TAP}/sync", {"REQUEST": "doQuery", "LANG": "ADQL", "FORMAT": "csv",
                                                "QUERY": query}), "source_id")
    stars = []
    for c in rows:
        if number(c[3]) is None:
            continue
        bp, rp = number(c[4]), number(c[5])
        stars.append(GaiaStar(int(c[0]), float(c[1]), float(c[2]), float(c[3]),
                              bp - rp if bp is not None and rp is not None else None, False))
    return stars, depth(stars, g_limit, GAIA_MAX)


def depth(rows: list, g_limit: float, cap: int, key=lambda s: s.g) -> float:
    """the magnitude a list sorted by G is complete to: g_limit, or its faintest when it was cut at cap"""
    return g_limit if len(rows) < cap else max(key(r) for r in rows)


def csv_rows(text: str, first_column: str) -> List[List[str]]:
    """the rows of a CSV answer of TAP; an error (a VOTable) or anything without the header raises"""
    rows = text.splitlines()
    if not rows or not rows[0].startswith(first_column):
        raise CatalogError("not a table: " + " ".join(text[:300].split()))
    return [line.split(",") for line in rows[1:] if line.count(",") >= 5]


def vsx(ra: float, dec: float, radius: float, lines: List[str]) -> List[VsxStar]:
    """the VSX stars of the cone"""
    cached = from_cache("vsx", ra, dec, radius, 0)
    if cached is not None:
        lines.append(f"VSX: {len(cached[0])} stars from the cache")
        return [VsxStar(**r) for r in cached[0]]

    wide = radius * WIDER + WIDER_PLUS
    errors = []
    for round_ in range(ROUNDS):
        if round_:
            time.sleep(ROUND_PAUSE)
        for url in VIZIER:
            try:
                text = fetch(url + "?" + urllib.parse.urlencode({
                    "-source": "B/vsx/vsx", "-c": f"{ra:.6f} {dec:+.6f}", "-c.rd": f"{wide:.5f}",
                    "-out": "OID,Name,Type,max,n_max,f_min,min,n_min,Period,Epoch,RAJ2000,DEJ2000",
                    "-out.max": "20000"}), vizier=True)
            except Exception as e:
                errors.append(f"{url}: {type(e).__name__}: {e}")
                continue
            stars = []
            for c in tsv_rows(text, 12):
                if number(c[0]) is None or number(c[10]) is None or number(c[11]) is None:
                    continue
                stars.append(VsxStar(oid=int(c[0]), name=c[1][:64], type=c[2][:48] or None, ra=float(c[10]),
                                     dec=float(c[11]), max_mag=number(c[3]), max_band=c[4][:8] or None,
                                     min_is_amplitude=c[5] == "Y", min_mag=number(c[6]), min_band=c[7][:8] or None,
                                     period=number(c[8]), epoch=number(c[9])))
            lines += errors
            lines.append(f"VSX: {len(stars)} stars from {url}")
            if stars:
                # an empty field is asked again next time: an empty answer is the most likely to be a wrong one
                to_cache("vsx", ra, dec, wide, 0, [asdict(s) for s in stars])
            return stars
    lines += errors
    raise CatalogError("VSX")


def vsx_position(name: str, lines: List[str]) -> Optional[Tuple[float, float]]:
    """the position of a variable star by its exact VSX name (e.g. "AS Cyg")"""
    params = urllib.parse.urlencode({"-source": "B/vsx/vsx", "Name": name, "-out": "Name,RAJ2000,DEJ2000",
                                     "-out.max": "5"})
    for url in VIZIER:
        try:
            text = fetch(f"{url}?{params}", vizier=True)
        except Exception as e:
            lines.append(f"VizieR {url}: {type(e).__name__}: {e}")
            continue
        for cells in tsv_rows(text, 3):
            if cells[0].lower() == name.lower() and number(cells[1]) is not None and number(cells[2]) is not None:
                return float(cells[1]), float(cells[2])
        return None
    return None


def fetch(url: str, form: Optional[dict] = None, vizier: bool = False) -> str:
    data = urllib.parse.urlencode(form).encode() if form else None
    request = urllib.request.Request(url, data=data, headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(request, timeout=TIMEOUT) as response:
        text = response.read().decode("utf-8", "replace")
    if vizier:
        if "QUERY_STATUS=ERROR" in text or "\tError=" in text:
            raise CatalogError("the server reports an error")
        if "\n#Table" not in text or "\n#Column" not in text:
            raise CatalogError("no table in the answer")
    return text


def tsv_rows(text: str, columns: int) -> List[List[str]]:
    """the data rows of a VizieR TSV answer (the header, the units and the dashes are skipped; the rows may start
    with a space)"""
    rows = []
    header_seen = False
    for line in text.splitlines():
        if not line.strip() or line.startswith("#"):
            continue
        cells = [c.strip() for c in line.split("\t")]
        if len(cells) < columns:
            continue
        if not header_seen:
            # the column names, then the units, then the dashes
            header_seen = True
            continue
        if set(cells[0]) <= {"-"} or not any(ch.isdigit() for ch in "".join(cells)):
            continue
        rows.append(cells)
    return rows


def number(text) -> Optional[float]:
    try:
        v = float(text)
    except (TypeError, ValueError):
        return None
    return v if math.isfinite(v) else None


# --- the cache


def cache_dir() -> str:
    path = os.path.join(config.FITS_DIR, "catalogs")
    os.makedirs(path, exist_ok=True)
    return path


def from_cache(kind: str, ra: float, dec: float, radius: float, depth: float):
    """the rows of a cached cone that covers this one (and is at least as deep), or None"""
    limit = time.time() - CACHE_DAYS * 86400
    for path in glob.glob(os.path.join(cache_dir(), f"{kind}_*.json")):
        try:
            if os.path.getmtime(path) < limit:
                os.remove(path)
                continue
            _, c_ra, c_dec, c_radius, c_depth = os.path.basename(path)[:-5].split("_")
            if float(c_depth) + 1e-6 < depth:
                continue
            if separation(ra, dec, float(c_ra), float(c_dec)) + radius > float(c_radius):
                continue
            with open(path) as f:
                return json.load(f), float(c_depth)
        except (OSError, ValueError):
            continue
    return None


def to_cache(kind: str, ra: float, dec: float, radius: float, depth: float, rows: list):
    path = os.path.join(cache_dir(), f"{kind}_{ra:.5f}_{dec:.5f}_{radius:.5f}_{depth:.2f}.json")
    tmp = path + ".tmp"
    try:
        with open(tmp, "w") as f:
            json.dump(rows, f)
        os.replace(tmp, path)
    except OSError:
        pass


def separation(ra1, dec1, ra2, dec2) -> float:
    """degrees"""
    r1, d1, r2, d2 = map(math.radians, (ra1, dec1, ra2, dec2))
    c = math.sin(d1) * math.sin(d2) + math.cos(d1) * math.cos(d2) * math.cos(r1 - r2)
    return math.degrees(math.acos(max(-1.0, min(1.0, c))))
