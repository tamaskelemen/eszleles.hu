# Műhely – Változócsillagok (variable star photometry from FITS uploads)

The second feature of Műhely (README-muhely.md). An admin uploads FITS files, and everything else is automatic: plate
solving, a linearity check, and the brightness of **every known variable star in the field**, measured against Gaia
comparison stars. The results build light curves across uploads. Status: **phase 1 built** (2026-12-02): upload,
header, plate solving, preview, delete; the photometry is phase 2.

The pilot measurements behind it (AS Cyg on JPEGs, NGC 2392 on a FITS) are in `valtozo-egbolt-pilot-as-cyg.md`.

## Decisions (the owner's, 2026-12-02)

- **Not an observation type.** A separate feature in Műhely, under `/muhely/valtozocsillagok`. It does not appear on
  profiles, in Hírek or in the observation lists.
- **The FITS files are not kept.** They live only until the worker has processed them. Kept: the results and an
  auto-stretched JPEG preview of each file (the only thing displayed; the original FITS is never shown).
  Consequence: a measurement can't be redone with a newer pipeline; the results carry the pipeline version.
- **Upload: up to 500 MB in total, several files at once.**
- **Admins only** for now; everyone later.
- **No manual input:** no magnitudes, comparison stars or charts. The form has the files, an optional target star
  (only a hint for the plate solving; every variable in the field is measured anyway) and an optional note.

## The upload form (`/muhely/valtozocsillagok/feltoltes`)

- A drop zone for `.fit .fits .fts .fz`. Each file's header is read **in the browser before uploading** and shown
  (time, exposure, frames stacked, camera, colour/mono, scale), so a wrong file shows up before 500 MB goes over the
  wire. Note the privacy line: the site coordinates are not stored.
- "Melyik csillagot mérted?" (optional): VSX name autocomplete.
- "Megjegyzés" (optional).
- Upload in chunks (a single 500 MB POST is fragile and needs huge PHP limits). Files go to a private directory
  outside `web/`, readable by the worker.

## The pipeline (science worker steps, README-tudomany.md)

One upload is a batch of files; each file is a job chain:

1. **Header.** Read the useful keys (DATE-OBS, EXPTIME, STACKCNT, INSTRUME, TELESCOP, FILTER, BAYERPAT, XPIXSZ,
   XBINNING, FOCALLEN, GAIN, HISTORY). **Drop the private ones** (SITELAT, SITELONG, OBSERVER, serial numbers,
   paths); they are never stored.
2. **Plate solving.** Header values are hints only: the scale from XPIXSZ/FOCALLEN within ±50% (reducers, drizzle,
   wrong settings), RA/DEC and the target star as the starting point with a wide radius (NGC 2392's header was 21′
   off). Without hints, a blind solve. A big mismatch between the header and the solved scale is reported ("a
   fejlécben 2032 mm, a kép alapján 1280 mm"). Fields under ~10′ need the 5201/5200 index series (~10+ GB).
3. **Linearity.** Aperture photometry of the Gaia stars in the field; the slope of instrumental magnitude against Gaia
   (colour term included) decides:
   - slope ≈ 1 (0.95–1.05) with a small scatter → **mért** (measured, linear).
   - not linear, but a known stretch recorded in HISTORY (Siril's histogram transformation) → invert it, test again.
   - otherwise → **becsült** (estimated): the rank-based curve of the JPEG pilot, its own badge, never averaged with
     measured values.
4. **Photometry.** Every VSX variable in the field between the saturation limit and the limiting magnitude:
   magnitude ± error (from the measured sky noise), band, comparison star count, flags. Not visible → an upper
   limit ("> 15,9"). The aperture noise is measured with random empty-sky apertures (debayering and stacking
   correlate the pixel noise, the annulus σ underestimates it).
5. **Preview.** Auto-stretched JPEG (a medium size and a thumbnail), with the measured stars marked in the viewer.
6. **Delete the FITS.**

Details:
- **Bands** (AAVSO codes): a colour sensor gives TG (green channel, the main one), TB, TR; a mono camera's FILTER
  maps to V, B, R, I, or CV (clear, V zero point).
- **Time:** the middle of the exposure as JD. For a stack, DATE-OBS is the first frame's start; the middle is
  estimated from STACKCNT × EXPTIME and flagged as approximate. Several raw frames of one night → one measurement per
  frame → a light curve of the night (eclipses, RR Lyrae).
- **Catalogues:** Gaia DR3 and VSX through VizieR (the CfA mirror when CDS is down), cached per field. The
  comparison stars used are stored with the measurement, so a value can be checked.

## Data (science schema, owned by the Yii migrations)

- `science.fits_uploads`: one per upload (user, note, target hint, created, status).
- `science.fits_files`: one per file (upload, original name, size, kept header fields, status, wcs, scale, linearity
  slope/scatter, method `measured`/`estimated`, limiting magnitude, FWHM, preview paths, pipeline version). The FITS
  path only until it is deleted.
- `science.variable_stars`: the VSX stars met so far (oid, name, type, ra, dec, max, min, period).
- `science.variable_measurements`: one per (file, star): mid-time JD, magnitude, error, band, upper-limit flag,
  method, comparison star count, flags, comparison stars (jsonb).

## Pages

- `/muhely/valtozocsillagok`: the uploads (newest first, with their status) and the stars measured, the most
  measurements first.
- `/muhely/valtozocsillagok/feltoltes`: the form, then the progress of the files
  (`Feltöltve → Plate solving → Linearitás → Fotometria → Kész`).
- `/muhely/valtozocsillagok/feltoltes/<id>`: one upload: preview, the measured stars table, linearity, limiting
  magnitude, FWHM.
- `/muhely/valtozocsillagok/<star>`: the light curve of a star from every upload, measured and estimated marked
  apart, with the VSX period folding when there is one.

## Built (phase 1)

- Upload: `views/variable-star/upload.php` + `web/js/fits-upload.js` (headers read in the browser, chunks of
  `FitsStorage::CHUNK_BYTES` as raw POST bodies, `offset` in the URL; a repeated chunk is ignored, a wrong one gets
  409 with the received size). `VariableStarController` (create, chunk, view, status, preview, delete),
  `FitsStorage` (the files), `FitsUpload` / `FitsFile` models, migration `m261202_100000_create_fits_uploads`.
- Worker: the `fits_file` job (`science/worker/fitsjob.py`, `fitsfile.py`): one job does everything and deletes the
  FITS at the end, whatever happened (`max_attempts` 1; an interrupted job keeps it and goes back to the queue). A raw
  colour frame is turned into colour pixels 2×2 (superpixel, no interpolation), so its WCS and sizes are of the binned
  image. Plate solving attempts: around the header's position (±3°, scale ±50%), around the target, the whole sky
  with the header's scale, the whole sky. A big difference of the header's and the solved scale is told to the
  uploader. Previews: neutral-sky auto stretch, `previews/<id>.jpg` (1280 px) and `_t.jpg` (360 px).
- The target: a deep sky object of the site is looked up at the upload (`sky_object_aliases`); anything else is
  looked up by the worker in VSX through VizieR (CDS, then the CfA mirror) by its exact name.
- Abandoned uploads (browser closed): `php yii science/fits-cleanup`, also run when the list opens.
- Tested with Seestar S50 raw frames (1080×1920 GRBG, 2.39″/px, 10 s, exact DATE-OBS/DATE-EXP, SITELAT/SITELONG and
  the device's serial number in TELESCOP, both dropped) and a Siril-stretched ASI294MC stack (RGB, HISTORY kept).

## Setup on the server

1. `git pull && php yii migrate` (the worker's rights come with the migration).
2. The FITS directory, writable by the app (www-data) and the worker (uid 10001):
   `mkdir -p runtime/science-fits/incoming runtime/science-fits/previews && chmod -R 0777 runtime/science-fits`
   (or set `SCIENCE_FITS_HOST_DIR` in `science/.env` to another place, and `params['scienceFitsDir']` to match).
3. `science/deploy.sh` (the new mount of `science/docker-compose.yml`).
4. PHP: a chunk is 4 MB, so `post_max_size` must be at least ~5 MB (the default 8 MB is fine).
5. Optional: a daily `php yii science/fits-cleanup` in cron.

## Phases

1. ✅ Upload (chunked, 500 MB, admins), header reading and privacy filtering, plate solving with hints, preview,
   delete. Pages: list and upload page.
2. Linearity check (+ Siril HISTORY inversion), photometry of the VSX variables, measurements table.
3. Light curve page, folding, upper limits.
4. Later: the JPEG archive (rank-based "becsült" values of the deep sky observations), AAVSO export, everyone can
   upload, then transients (SkyBoT/MPC, TNS).

## Open questions

- Which FITS writers to support first: the owner will add Seestar and ASIAIR test files (do their headers have the
  scale, are their stacks linear?).
- Download the 5201/5200 index series for long focal lengths (disk on the VPS).
