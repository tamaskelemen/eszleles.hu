# Műhely – Változócsillagok (variable star photometry from FITS uploads)

The second feature of Műhely (README-muhely.md). A member uploads FITS files, and everything else is automatic: plate
solving, a linearity check, and the brightness of **every known variable star in the field**, measured against Gaia
comparison stars. The results build light curves across uploads. Status: **phase 2 built** (2026-12-02): upload,
header, plate solving, linearity test, photometry of the VSX stars, preview, delete; **phase 3 built** (2026-12-02):
the light curve page of each star.

The pilot measurements behind it (AS Cyg on JPEGs, NGC 2392 on a FITS) are in `valtozo-egbolt-pilot-as-cyg.md`.

## Decisions (the owner's, 2026-12-02)

- **Not an observation type.** A separate feature in Műhely, under `/muhely/valtozocsillagok`. It does not appear on
  profiles, in Hírek or in the observation lists.
- **The FITS files are not kept.** They live only until the worker has processed them. Kept: the results and an
  auto-stretched JPEG preview of each file (the only thing displayed; the original FITS is never shown).
  Consequence: a measurement can't be redone with a newer pipeline; the results carry the pipeline version.
- **Upload: up to 500 MB in total, several files at once.**
- **Open to everyone** (2026-12-03, admins only before): guests browse the stars and uploads, members upload and
  delete their own uploads (admins any upload).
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

- `/muhely/valtozocsillagok`: the stars met in the FITS files (`VariableStarSearch`: aggregates of the measurements
  per star), 25 per page (`oldal`), filters in GET params: `nev` (spaces and case ignored), `kategoria` (main category of the VSX type, `VariableTypes`), `sav`
  (band with a value), `allapot` (`mert` default / `hatar` only upper limits / `mind`), `rendezes` (several
  conditions, comma separated, `-` = descending, the first counts most: `nev`, `periodus`, `meresek`, `fenyesseg`,
  `amplitudo`; default `-meresek,fenyesseg,-amplitudo`; the stars without a period are always last). The column heads sort (click: by that alone, shift-click: one more condition), the
  chips above the list flip/remove a condition, "+ rendezés" adds one. Each row is a `<details>`: opening it loads
  `/muhely/valtozocsillagok/csillag/<id>/panel` (`_star-panel.php`: facts, last 5 measurements, light curve) once
  (`web/js/variable-stars.js`); `#csillag-<id>` in the URL opens that row.
- `/muhely/valtozocsillagok/feltoltesek`: the uploads (newest first, with their status).
- `/muhely/valtozocsillagok/tipusok`: the glossary of the variable star types. `components/discoveries/variable/
  VariableTypes` holds it: the main categories (the five groups of the SZTE astrophysics notes, chapter 3: pulzáló,
  fedési, forgási, eruptív, kataklizmikus, plus röntgenkettős and nem besorolt) and the VSX type codes with Hungarian
  names and texts (VSX type list). `parse()` splits a compound VSX type (`|` or, `+` and, `/` subtype, `:` uncertain,
  `(B)` double mode); a star's category is the one of its first known type. The texts are the info tips
  (`_common-items/_infoTip`) of the category on the list rows and of every part of the exact type on the details
  (`_var-type.php`).
- `/muhely/valtozocsillagok/feltoltes`: the form, then the progress of the files
  (`Feltöltve → Plate solving → Linearitás → Fotometria → Kész`).
- `/muhely/valtozocsillagok/feltoltes/<id>`: one upload: preview, the measured stars table, linearity, limiting
  magnitude, FWHM.
- `/muhely/valtozocsillagok/csillag/<id>` (`science.variable_stars.id`): the light curve of a star from every upload,
  measured and estimated marked apart, with the VSX period folding when there is one, and all its measurements. The
  facts and the curve box are the partials `_star-facts.php` / `_star-curve.php`, shared with the panel of the list
  (the curve controls have per-star ids, the CSS works on classes, so several curves can be open on one page).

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
2. The FITS directory and its folders, writable by both the app (www-data) and the worker (uid 10001 in the
   container), so `0777` (the app and the worker are different users and the app's umask would take the write right
   away). Default place: `runtime/science-fits` of the app (`params['scienceFitsDir']`, mounted as `/fits` in the
   worker by `science/docker-compose.yml` through `SCIENCE_FITS_HOST_DIR`, default
   `/var/www/html/eszleleshu/runtime/science-fits`):

   | Folder | Written by | What is in it |
   |---|---|---|
   | `runtime/science-fits/` | – | the root, must exist before the worker starts (else Docker creates it as root) |
   | `runtime/science-fits/incoming/` | app (chunks), worker (deletes) | `<upload id>/<file id>.<ext>`: the uploaded FITS files until processed |
   | `runtime/science-fits/previews/` | worker | `<file id>.jpg` (1280 px) and `<file id>_t.jpg` (360 px), served by the app |
   | `runtime/science-fits/catalogs/` | worker | the Gaia and VSX answers cached as JSON for 30 days (phase 2) |

   ```bash
   cd /var/www/html/eszleleshu
   mkdir -p runtime/science-fits/incoming runtime/science-fits/previews runtime/science-fits/catalogs
   chmod -R 0777 runtime/science-fits
   ```

   The app makes `incoming/` and `previews/` itself and the worker `catalogs/`, but only when it has the right to
   write the parent, so create them by hand. To keep the files elsewhere (they can reach 500 MB per upload while
   waiting), set `SCIENCE_FITS_HOST_DIR` in `science/.env` and `params['scienceFitsDir']` to the same path.
3. `science/deploy.sh` (the new mount of `science/docker-compose.yml`).
4. PHP: a chunk is 4 MB, so `post_max_size` must be at least ~5 MB (the default 8 MB is fine).
5. Optional: a daily `php yii science/fits-cleanup` in cron.
6. The AAVSO comparison of the star page: `'aavsoToken' => '…'` (the API token of an AAVSO account) in
   `config/params_local.php`, and the PHP curl extension (`php -m | grep curl`).
7. The ZTF g light curves: after `science/deploy.sh` the worker collects them for the stars measured from then on;
   `php yii science/ztf` marks the ones measured before (`1`: all again, `0 <star id>`: one). The worker goes through
   them one at a time, ~1 min a star (`docker compose -f science/docker-compose.yml logs -f | grep ZTF`).

## Phases

1. ✅ Upload (chunked, 500 MB, admins), header reading and privacy filtering, plate solving with hints, preview,
   delete. Pages: list and upload page.
2. ✅ Linearity check (+ Siril HISTORY inversion), photometry of the VSX variables, measurements table.
3. ✅ Light curve page, folding, upper limits.
4. Later: the JPEG archive (rank-based "becsült" values of the deep sky observations), AAVSO export, everyone can
   upload, then transients (SkyBoT/MPC, TNS).

## Built (phase 2)

- Worker: `science/worker/photometry.py` (the method below), `catalogs.py` (Gaia DR3 and VSX cone searches: VizieR
  CDS → CfA mirror → for Gaia NOIRLab's Data Lab TAP (`gaia_dr3.gaia_source`; its ADQL geometry is broken, so a ra/dec
  box is asked and cut to the circle; ~10 s for a wide Seestar field) → GAVO's TAP `gaia.dr3lite` (sync, times out
  after ~30 s when busy; its async queue did not run jobs on 2026-12-02); ESA's archive answered 429 that day; VSX
  has no second source yet; two rounds; an answer with `Error=` or without its `#Table`
  lines is a failure; JSON cache in `<FITS dir>/catalogs` for 30 days, a cached cone that covers the asked one is
  used, so the frames of a night cost one query; empty VSX answers are not cached). Runs in the `fits_file` job after
  the plate solving (stage `photometry`), `VERSION` 2.
- **No catalogue, no delete:** when no source answers, the job is postponed (`Postponed`, `run_after` + 15 min, not
  an attempt) and the FITS is kept, until the file is 24 hours old; then the file is finished without photometry.
- Data: migration `m261203_100000_create_variable_measurements` (columns of `fits_files`: `phot_status` measured /
  estimated / failed / skipped, `phot_band`, `linearity_*`, `stretch_inverted`, `fwhm`, `aperture`, `limiting_mag`,
  `comparison_count`, `variable_count`, `photometry` jsonb with the fit, the noise and the comparison stars; tables
  `variable_stars` by VSX OID and `variable_measurements`). Models `VariableStar`, `VariableMeasurement` (flag labels).
- Pages: the upload page shows per file the status (mért / becsült), band, slope ± error, scatter, comparison count,
  limiting magnitude, FWHM, the preview with the variables, the hidden ones and the comparison stars circled, and the
  table (VSX link, type, value ± error or "> limit", S/N, VSX range, flags). The list page has "Mért csillagok" (the
  most measured first; star pages are phase 3, they link to VSX).
- Bands: colour → TG (green channel); mono without a filter → CV, with V → V; other filters are skipped (no
  transformation yet, `phot_status` skipped).
- Narrowband / dual-band filters on a colour camera (Seestar `LP` = Hα + OIII, L-eXtreme, L-eNhance, Duo, …,
  `photometry.NARROWBAND`): measured, every value flagged `narrowband_filter` (the owner's decision, 2026-12-02). Two
  Seestar M27 LP frames: linear (slope 0.985/0.994, scatter 0.07–0.08, ~60 comparison stars), most values within
  0.1–0.2 mag of VSX, but red irregular variables differed by up to 0.4 mag between frames minutes apart.
- Choices made while building: the slope is fitted only on comparison stars of S/N ≥ 20, weighted by 1/(σ² + 0.02²)
  (at the S/N 10 cut the stars that came out bright by noise are kept, which tilted the Seestar slope to 1.055); a slope
  outside 0.95–1.05 but within 2σ of 1 (σ ≤ 0.1) counts as linear with the flag `linearity_uncertain`. The aperture
  radius is at least 2 px (undersampled Seestar frames). Comparison stars: also not within 2″ of a VSX star, a quiet
  annulus (scatter ≤ 2.5 × the typical), centroid within one FWHM. The error of a measured value is
  √((1.0857/SNR)² + zero point error² + extra²), extra = the scatter of the comparison stars the noise does not
  explain. Saturated stars are kept with the flag and no value; VSX stars whose brightest magnitude is more than 1 mag
  below the limit and types `SN*` are not measured.
- Dev: `python3 -m worker.try_photometry /fits/<file>` measures a file without the queue (the solution is cached as
  `<file>.wcs`); run it with the code mounted: `docker compose run --rm -v "$PWD/science/worker:/app/worker" science …`.
- Tested: ASIAIR IC 417 stack (72 × 30 s, ASI294MC, 0.22″/px): linear, slope 1.000 ± 0.006, scatter 0.07 mag, 57
  comparison stars, limit V 16.2, 72 of 105 VSX stars measured; the unflagged ones agree with the VSX V ranges within
  ~0.05–0.1 mag. Seestar S50 raw frame (M51, IRCUT, 10 s): linear, ~20 comparison stars, limit ~13.3.

## Built (phase 3)

- `/muhely/valtozocsillagok/csillag/<id>` (`VariableStarController::actionStar()`, `views/variable-star/star.php`): the
  VSX data (type, range, period, epoch), the counts (values, upper limits, unmeasurable, nights, uploads), the measured
  range per band, the light curve and every measurement (newest first, JD, value, band, S/N, comparison count, flags,
  link to the upload). The star names of the list and of the upload page link here (VSX is the small icon beside).
- The chart is SVG drawn on the server (no chart library on the site): `components/discoveries/variable/LightCurve`
  computes the scales and ticks, `views/variable-star/_light-curve.php` draws them. Bright is up; colour by band
  (`LightCurve::BAND_COLORS`); filled circle = measured, hollow = estimated, faded = doubtful
  (`VariableMeasurement::DOUBTFUL`), ▽ with an arrow = upper limit; error bars; the VSX range as a dashed band when it
  falls in the chart. The time axis picks its tick step from the span (minutes for a night, dates for months). Upper
  limits more than 1 mag (`LIMIT_REACH`) fainter than the faintest value are drawn on the bottom edge (their title
  says so). Measurements without a value (saturated, too uncertain) are only in the table. Hovering a point shows its
  details (`<title>`), clicking opens its upload.
- Folding: with a VSX period and at least two values; phase 0 is the VSX epoch, or the first measurement when VSX has
  none (said under the chart); two cycles. The Idő / Fázis switch and the Felső határok / Kétes / Becsült checkboxes
  are pure CSS (`:has()`), both charts are in the page.

- **Összevetés az AAVSO fénygörbéjével** on the star page, members only even if Műhely opens up (the chart and its
  `…/aavso` JSON) (2026-12-03, `_star-compare.php`,
  `web/js/light-curve-compare.js`, `components/discoveries/variable/Aavso`), **on demand** (the owner's decision,
  2026-12-03): the page shows only the button "Adatok összehasonlítása a hivatalos AAVSO fénygörbékkel"; a click shows
  the chart with our points and a spinner ("Várjuk az AAVSO válaszát…") until the AAVSO request answers. A zoomable chart (uPlot 1.6.31, MIT, the
  library of Grafana, committed in `web/uplot`) of three layers: the AAVSO observations (small dots), the site's
  measurements (circles) and the viewer's own (◆ with a white edge); colour by band, ▽ upper limits, faded doubtful,
  hollow estimated, the VSX range dashed. Drag to zoom the time (the magnitudes follow), "Vissza" steps back, "Saját
  időszak" fits our measurements, "Teljes" / double click the whole window; toggles per layer, band, limits, doubtful;
  hover tip (the observer code for AAVSO), a click on our point opens its upload. The AAVSO data come from
  `GET /muhely/valtozocsillagok/csillag/<id>/aavso` (JSON, asked on the click): AAVSO's new API
  (`apps.aavso.org/v2/api/observations/photometry/?target=<VSX name>&start_date&end_date`, paged; it is not behind
  Cloudflare like WebObs/VSX) needs **the token of an AAVSO account**: `'aavsoToken' => '…'` in
  `config/params_local.php`; without it only our points (and the AAVSO rows already stored) show. Window: our
  measurements ± twice the period (30–400 days), not after today.
  **Stored, asked once:** the rows go to `science.aavso_observations` (by AAVSO id, `ON CONFLICT DO NOTHING`; migration
  `m261203_120000_create_aavso_observations`) and the star keeps the span already fetched
  (`variable_stars.aavso_from_jd` / `aavso_to_jd` / `aavso_fetched_at`). A view asks AAVSO only for the parts of the
  window outside that span (none: no request at all); a window that moves past today asks only the new days. One view
  fetches at most `Aavso::PAGE_BUDGET` (100) pages, newest first; a bigger span, or one cut by an error, is complete
  from its oldest row received and the next views continue it. After a failure nobody asks AAVSO for 10 min, or for
  AAVSO's `Retry-After` when it throttles (429; the pause is shared, the throttle is per token); the stored rows still
  show. Not seen: observations sent to AAVSO late, after their day was fetched (delete the star's rows and null its
  `aavso_*` columns to fetch again).
  **AAVSO throttles:** after ~350 requests within an hour (our tests, 2026-12-03) it answered 429 with
  `Retry-After: 1864`.
  What the API does (tried 2026-12-03): **10 rows a page, whatever is asked** (`page_size`, `limit` ignored), the
  newest first, ~0.6 s a page; `count` on the first page, so the rest are asked 5 at a time (`Aavso::PARALLEL`; 200
  requests in 9 s were all answered) within the page budget above. Dates as
  `YYYY-MM-DD` (a JD works too). `band` and `obstype` are numeric codes: `Aavso::BANDS` maps the bands (the API's
  enum: 0 Vis., 2 V, 4 R, 8 CV, 51 TG, …); the obstype codes have no published names, left out. Of the 200 local
  stars only 5 had AAVSO data in their window (V0452 Vul 113, DH Vul 120, HD 345455 18, CF Vul 6, OP Aur 5): our
  fields are full of faint Gaia/ASAS-SN variables nobody observes for AAVSO.

- **ZTF g a fénygörbén** (2026-12-03, the owner's request: the AAVSO has data for few of our faint stars): the same
  chart has a fourth layer, the ZTF g points of the star (always blue `#4c8dff`, small dots under the AAVSO ones), and
  the status line above the chart says per source what is shown (AAVSO: count and span; ZTF g: count, span, fetch
  date) or why not (no token / throttled / queued / failed / not in ZTF's sky / no good point).
  **Collected on upload, by the worker** (`science/worker/ztf.py`, a thread of the worker with its own connection):
  IRSA's light curve service (`irsa.ipac.caltech.edu/cgi-bin/ZTF/nph_light_curves?POS=CIRCLE ra dec 1.5″&BANDNAME=g
  &FORMAT=csv`, no account) answers in 10 s – 4 min a star (2026-12-03), too slow for a click. A new measurement with a
  value marks its star (`variable_stars.ztf_wanted_at`, `Db.save_photometry`) unless it was fetched within 30 days
  (`REFRESH_DAYS`; ZTF publishes a data release every few months); **a star without new uploads is never fetched
  again**. Gentle with IRSA: one request at a time, `SCIENCE_ZTF_GAP` (30) s after each, in the order marked; a failure
  pauses that star 1, 2, 4, 8 h and gives it up after 5 (`ztf_error`, a line in `science.log`). Each fetch replaces
  the star's rows in `science.ztf_observations` (catflags 0, filter zg, every ZTF oid within 1.5″; migration
  `m261203_150000_create_ztf_observations`). Read by `components/discoveries/variable/Ztf` into the JSON of the
  `…/aavso` action (`ztf` key).
  **Refill:** `php yii science/ztf` marks the measured stars never fetched, `php yii science/ztf 1` all of them again,
  `php yii science/ztf 0 <star id>` one; the worker works through them at its own pace (~1 min a star), so it is safe
  for any number. The worker must be redeployed (`science/deploy.sh`) for the collector.

- **Átlátszóság** on the upload page (2026-12-03, `components/discoveries/variable/TransparencyCurve`,
  `views/variable-star/_transparency.php`): the zero point `a` of each "mért" file (`photometry.fit.a`, normalised to
  1 s: a − 2.5·log10(EXPTIME)) against the time, relative to the clearest file of the same band and camera (0 at the
  top, losses below). It shows the haze, clouds and extinction the per-file calibration has already taken out of the
  variables' values. A file more than 0.3 mag under the median of its ±3 neighbours is marked as a dip (cloud?).
  Clicking a point jumps to its file (`#fajl-<id>`). Shown when an upload has at least two measured files; no
  airmass, as the site's coordinates are not kept. M51 Seestar night (78 frames): a smooth 0.76 mag loss over 3 hours
  as the target sank, no dips.

## Phase 2: the method, from the pilots (2026-12-01/02)

What was tried by hand before building (the scripts were throwaway, the numbers are these). Everything runs inside the
`fits_file` job, after the plate solving and before the delete, on the same arrays (`FitsData.luminance` / `.rgb`,
FITS order, already turned over when the solution was mirrored, so the stored WCS fits them; a raw colour frame is
2×2 binned: R, mean of the two G, B).

- **Comparison stars: Gaia DR3** from VizieR (`I/355/gaiadr3`: `Source, RA_ICRS, DE_ICRS, Gmag, BP-RP, VarFlag`),
  CDS was down for days, the CfA mirror (`vizier.cfa.harvard.edu/viz-bin/asu-tsv`) worked; note the TSV rows start with
  a space. Kept: inside the frame (margin ≥ 2 apertures), not `VarFlag = VARIABLE`, has BP−RP, no Gaia neighbour within
  2.5 apertures that is less than 3 mag fainter, no saturated pixel in the aperture, away from extended objects.
- **Johnson V from Gaia** (Riello et al. 2021): `G − V = −0.02704 + 0.01424·c − 0.2156·c² + 0.01426·c³`, c = BP−RP.
  Fit `V = a + b·m_inst + k·(BP−RP)` with 3σ (MAD) clipping, 5 rounds.
- **Aperture photometry:** centroid within one FWHM of the WCS position; background = sigma-clipped median of an annulus
  2.5–4 apertures; FWHM from second moments of isolated mid-bright stars. **Aperture 0.7 × FWHM** gave the best S/N on
  the NGC 2392 stack (1.0 and 1.5 × FWHM left only 3–4 stars above S/N 10).
- **Noise: measure it, don't compute it.** Debayering and stacking correlate neighbouring pixels, so σ_annulus·√N is far
  too optimistic. Use the scatter (MAD) of ~300 random empty-sky apertures (no Gaia star within 4 apertures), same
  aperture and annulus. Error of a star = 1.0857 · noise / flux.
- **Linearity test:** slope b of the fit above. NGC 2392 (ZWO ASI294MC Pro, LX200, 15×10 s, Siril-stretched): as saved
  b = 1.24 (scatter 0.14); after inverting the stretch b = **1.03–1.05**, scatter **0.04 mag** (green channel, 10 stars,
  V 12.4–14.9), as the noise predicted (0.07). The JPEG of the same image: b = 1.18, scatter 0.04: tight but not linear.
  Accept as linear ("mért") at 0.95 ≤ b ≤ 1.05; then fix b = 1 and fit only the zero point and the colour term.
- **Inverting Siril's stretch:** `HISTORY Histogram Transf. (mid=m, lo=l, hi=h)` is x' = (x − l)/(h − l) clipped, then
  MTF(m, x') = (m − 1)x' / ((2m − 1)x' − m). Its inverse is MTF(1 − m, y), then x = x'·(h − l) + l. Undo the lines in
  reverse order on data/65535. (Verified numerically; the order of the two lines made no difference there.) Values
  clipped to 0 by the stretch (0.66% of pixels there) are lost. Other writers (PixInsight, …) may record nothing: then
  only the slope test decides.
- **Noise is the real limit:** 150 s through f/10 gave only ~10 stars with S/N > 10. Expect the Seestar's 10 s raw frames
  to be shallow too; stacks will matter.
- **JPEG estimates ("becsült", phase 4):** rank-based, a cubic `G(m_inst)` fitted to all comparison stars, error =
  robust scatter of the comparison stars within ±0.75 of the target's m_inst; rejected above ±0.7. AS Cyg (Mira by the
  Veil Nebula, BP−RP 4.5) on 18 archive JPEGs: 5 clean, correlation 0.99 with ZTF g, slope 0.54 (our band ≠ g), scatter
  0.11; the colour term made it worse (no red comparison stars). Details in Hungarian: `valtozo-egbolt-pilot-as-cyg.md`
  (local, untracked).
- **Validation data:** ZTF light curves from IRSA work without a login
  (`irsa.ipac.caltech.edu/cgi-bin/ZTF/nph_light_curves?POS=CIRCLE ra dec 0.0008&BANDNAME=g&FORMAT=csv`, keep
  `catflags = 0`; bright stars saturate in r). AAVSO's site blocks scripts (Cloudflare).
- **How many stars to expect** (production archive, 842 solved JPEGs, VSX within the field circle): 431 long-period
  variables (M, SR, L) on ≥ 3 nights, 516 young stars (mostly the Orion Nebula), 24 eruptive. Raw VSX counts are
  dominated by flare/spotted stars (UV, BY, ROT) and old supernovae (SN*, N*): filter by type.

## State (2026-12-02)

- Phase 1 is on master (c422525), **not yet deployed** (see Setup). Tested locally: 3 Seestar frames and the NGC 2392
  stack solved in 7–11 s each; the galaxy morphology results are unchanged (same 24 values after a re-measure).
- Test files (local only, never commit): Seestar S50 raw frames in `tests/regi_seestar_light_framek.zip` (2.9 GB, 1141
  frames, 15 targets); the NGC 2392 stack in the owner's Pictures folder. More Seestar/ASIAIR files promised.
- Local leftovers: test uploads 2–6 (delete them on the page), a few orphan previews in `runtime/science-fits/previews`.

## Open questions

- **Gaia DR4** (released 2026-12-02 according to the owner; on that day ESA's archive answered 429 and the mirrors had
  only DR3). Keep DR3 for the comparison stars until the mirrors (VizieR, GAVO) carry DR4 and a G → V transformation
  for DR4 photometry is published (Riello et al. 2021 is fitted to DR3). Then switching is small in `catalogs.py` (table,
  columns, the cache key must tell DR3 and DR4 apart). Worth sooner: DR4's epoch photometry to validate our
  measurements, and its variability flags to drop variable comparison stars.

- Which FITS writers to support first: the owner will add Seestar and ASIAIR test files (do their headers have the
  scale, are their stacks linear?).
- Download the 5201/5200 index series for long focal lengths (disk on the VPS).
