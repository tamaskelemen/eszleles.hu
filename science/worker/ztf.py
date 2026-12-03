"""The ZTF g light curves of the variable stars (Műhely / Változócsillagok, README-valtozocsillagok.md).

A star is marked (`science.variable_stars.ztf_wanted_at`) when it gets a new measurement (`Db.save_photometry`, at most
once in REFRESH_DAYS: ZTF publishes a new data release every few months) or by `php yii science/ztf` (the stars measured
before). A star with no new upload is never fetched again.

The collector is a thread of the worker with its own connection, so a slow answer never holds up the FITS files. It is
gentle with IRSA: one request at a time, GAP seconds after each, the stars in the order they were marked; a failure
puts that star back for a growing pause (and gives it up after MAX_ATTEMPTS). Its answers are slow: 10 s – 4 min a star
on 2026-12-03, every point of the star in one CSV.

The rows of a star are replaced at each fetch; only the good ones (catflags 0) of the g filter are kept, of every ZTF
object (oid: one per field and CCD) within RADIUS.
"""

import csv
import io
import logging
import os
import time
import urllib.error
import urllib.parse
import urllib.request
from typing import Callable, List, Optional, Tuple

import psycopg2
import psycopg2.extras

from . import config

log = logging.getLogger("science.ztf")

IRSA = "https://irsa.ipac.caltech.edu/cgi-bin/ZTF/nph_light_curves"
USER_AGENT = "eszleles-science"
# arcseconds around the VSX position
RADIUS = 1.5
# the most a single answer may take
TIMEOUT = 600
# seconds after each request, whatever its result (SCIENCE_ZTF_GAP)
GAP = int(os.environ.get("SCIENCE_ZTF_GAP", "30"))
# seconds between two looks for a marked star when there was none
IDLE = 60
# ZTF's sky: no stars south of this
MIN_DEC = -31
# a new measurement marks the star again only this many days after its last fetch
REFRESH_DAYS = 30
MAX_ATTEMPTS = 5
# minutes of the pause after the first failure of a star, doubled after each next one
FAIL_PAUSE = 60
MJD_TO_JD = 2400000.5


class ZtfError(Exception):
    pass


def fetch(ra: float, dec: float) -> Tuple[List[Tuple[float, float, Optional[float], int]], int]:
    """:return: the good g points (jd, mag, err, oid) by time, and the count of all the rows of the answer"""
    query = urllib.parse.urlencode({
        "POS": f"CIRCLE {ra:.6f} {dec:.6f} {RADIUS / 3600:.6f}",
        "BANDNAME": "g",
        "FORMAT": "csv",
    })
    request = urllib.request.Request(f"{IRSA}?{query}", headers={"User-Agent": USER_AGENT})
    try:
        with urllib.request.urlopen(request, timeout=TIMEOUT) as response:
            text = response.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        raise ZtfError(f"IRSA HTTP {e.code}")
    except (urllib.error.URLError, TimeoutError, OSError) as e:
        raise ZtfError(f"IRSA: {e}")

    reader = csv.DictReader(io.StringIO(text))
    if not reader.fieldnames or "mjd" not in reader.fieldnames:
        # an error page, not a light curve
        raise ZtfError("IRSA: unexpected answer: " + " ".join(text.split())[:200])

    points, total = [], 0
    for row in reader:
        total += 1
        try:
            if row.get("filtercode") != "zg" or int(row.get("catflags") or 0) != 0:
                continue
            err = float(row["magerr"]) if row.get("magerr") else None
            points.append((float(row["mjd"]) + MJD_TO_JD, float(row["mag"]), err, int(row["oid"])))
        except (TypeError, ValueError):
            continue
    points.sort()
    return points, total


class Collector:
    def __init__(self, stopping: Callable[[], bool]):
        self.stopping = stopping
        self.conn = None

    def run(self):
        log.info("ZTF collector started, %s s between requests", GAP)
        while not self.stopping():
            try:
                if self.conn is None:
                    self.conn = psycopg2.connect(config.DSN, application_name=f"science {config.NAME} ztf")
                star = self.next_star()
                if star is None:
                    self.sleep(IDLE)
                    continue
                self.collect(star)
                self.sleep(GAP)
            except psycopg2.Error as e:
                log.error("ZTF collector, database: %s, reconnecting in 60s", e)
                self.close()
                self.sleep(60)
            except Exception:
                log.exception("ZTF collector crashed, again in 60s")
                self.close()
                self.sleep(60)
        self.close()

    def close(self):
        if self.conn is not None:
            try:
                self.conn.close()
            except Exception:
                pass
            self.conn = None

    def sleep(self, seconds: float):
        end = time.monotonic() + seconds
        while not self.stopping() and time.monotonic() < end:
            time.sleep(1)

    def execute(self, sql, params=None, fetch=None):
        with self.conn:
            with self.conn.cursor(cursor_factory=psycopg2.extras.RealDictCursor) as cur:
                cur.execute(sql, params)
                return cur.fetchone() if fetch else cur.rowcount

    def next_star(self):
        # one worker on the server, so no lock is held during the slow request
        return self.execute(
            """
            SELECT id, name, ra, dec, ztf_attempts FROM science.variable_stars
            WHERE ztf_wanted_at IS NOT NULL AND coalesce(ztf_retry_after, '-infinity') <= now()
            ORDER BY ztf_wanted_at, id
            LIMIT 1
            """,
            fetch=True,
        )

    def collect(self, star):
        if star["dec"] < MIN_DEC:
            self.save(star, [], 0)
            log.info("ZTF %s: south of ZTF's sky", star["name"])
            return
        started = time.monotonic()
        try:
            points, total = fetch(star["ra"], star["dec"])
        except ZtfError as e:
            self.failed(star, str(e))
            return
        self.save(star, points, total)
        log.info("ZTF %s: %s good g points of %s rows in %.0fs", star["name"], len(points), total,
                 time.monotonic() - started)

    def save(self, star, points, total):
        with self.conn:
            with self.conn.cursor() as cur:
                cur.execute("DELETE FROM science.ztf_observations WHERE variable_star_id = %s", (star["id"],))
                psycopg2.extras.execute_values(
                    cur,
                    "INSERT INTO science.ztf_observations (variable_star_id, jd, magnitude, uncertainty, ztf_oid) "
                    "VALUES %s",
                    [(star["id"],) + p for p in points],
                    page_size=1000,
                )
                cur.execute(
                    """
                    UPDATE science.variable_stars SET ztf_wanted_at = NULL, ztf_fetched_at = now(), ztf_count = %s,
                        ztf_attempts = 0, ztf_retry_after = NULL, ztf_error = NULL
                    WHERE id = %s
                    """,
                    (len(points), star["id"]),
                )

    def failed(self, star, error: str):
        attempts = star["ztf_attempts"] + 1
        give_up = attempts >= MAX_ATTEMPTS
        self.execute(
            """
            UPDATE science.variable_stars SET ztf_attempts = %(attempts)s, ztf_error = %(error)s,
                ztf_retry_after = now() + make_interval(mins => %(pause)s),
                ztf_wanted_at = CASE WHEN %(give_up)s THEN NULL ELSE ztf_wanted_at END
            WHERE id = %(id)s
            """,
            {"attempts": attempts, "error": error[:500], "pause": FAIL_PAUSE * 2 ** (attempts - 1),
             "give_up": give_up, "id": star["id"]},
        )
        message = f"ZTF {star['name']}: {error}" + (", given up" if give_up else f", attempt {attempts}")
        log.warning(message)
        if give_up:
            self.execute("INSERT INTO science.log (worker, level, message) VALUES (%s, 'warning', %s)",
                         (config.NAME, message))
