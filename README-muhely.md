# Műhely – research topics on the plate-solved images

What the citizen science pipeline (README-tudomany.md) measures in the images, one topic at a time, compared across
the images of different observers. **Open to everyone** since 2026-12-03 (admins only before), "Béta" in the navbar
(`/muhely`): guests browse, members upload FITS files and delete their own uploads (admins any), the buttons that
queue worker jobs (galaxy re-measure, missing measurements) are admins only (`Discoveries::canUpload()` /
`canDelete()` / `isAdmin()`; the `WorkshopAccess` trait of the controllers: `memberActions()` need a login,
`adminActions()` an admin, 403). The AAVSO comparison of a star page is members only.

The first topic is **galaxy morphology**. The second is **Változócsillagok** (FITS uploads, variable star photometry),
see README-valtozocsillagok.md. Transients (novae, supernovae) and others come later as more topics.

## Decisions (2026-12-01)

- **The pipeline is a chain of steps.** Plate solving is the first. When a step is done, the steps that follow it are
  queued for the same image in the same transaction (`science/worker/steps.py`). Galaxy morphology follows a
  `solved` plate solving, with one job per galaxy on the image.
- **Every catalogued galaxy on the image is measured**, not only the identified one (`science.galaxy_targets()`:
  type `G`, with a size, major axis ≥ 40 px, at most the 20 biggest). An image of M51 also measures NGC 5195,
  IC 4263 and the others.
- **The results are generic.** `science.analyses` has one row per (module, image, object) with its status, quality
  score, flags and viewer layers. `science.measurements` has one row per number (key, value, error). A new measure
  needs no new column, and the comparison works the same for every module. What a key means (label, unit, category,
  reliability) is defined on the PHP side: `components/discoveries/galaxy/Measures`.
- **Calibrated photometry (level 3) is out** of this topic. It comes with the photometry topic.
- **pip is allowed** in the worker image when a library is not packaged in Debian (statmorph, phase 4). Phase 1 uses
  Debian's scipy, scikit-image and photutils.

## Reliability levels

The images are stretched, processed 8-bit JPEGs/PNGs, not linear FITS. Every measure has a level
(`Measure::LEVEL_*`, shown as a badge):

| Level | What | On our images |
|---|---|---|
| 1 – reliable | center, axes, axis ratio, ellipticity, position angle | Geometry survives the stretch, so images from different telescopes can be compared |
| 2 – relative | extent and area at 2σ, later the profile, CAS, Gini/M20, Sérsic | Depend on the depth and the processing |
| 3 – calibrated | flux, surface brightness in mag/″², limiting magnitude | Need linear data, so not measured |

The quality measures of the image (FWHM, noise, …) have no level.

## Galaxy morphology

### The measurement (`science/worker/galaxy.py`, `VERSION`)

The depth differs on every image. An isophote at a fixed number of noise sigmas is much bigger on a deep image than
on a shallow one, so sizes measured that way can't be compared. So:

- **The shape is measured on the reference isophote.** That is the level (2σ, then 25% higher each) whose area is
  closest to the catalog ellipse's, about D25. That is the same part of the galaxy on every image. An image that
  doesn't reach it uses 2σ and gets the **shallow** flag.
- **The extent and area at 2σ** measure the depth of the image (level 2).
- **The center** is the nucleus: the light-weighted center of the brightest blob near the catalog position.

Steps:
1. Cut out 4 catalog diameters, binned to at most 1500 px.
2. Run photutils `Background2D` twice, the second time with the sources masked. The noise σ has an 8-bit
   quantization floor.
3. At each level, take the connected area of the smoothed image above k·σ at the catalog position. **Neighbors**
   (other catalogued galaxies inside it, ≥ 15 px) are split off by a watershed on a strongly smoothed image
   (σ = 4% of the diameter, so the companion can't run along a bright arm). A neighbor keeps only what is inside its
   own catalog ellipse. The rest goes to the target if it is inside the target's catalog ellipse, otherwise to
   nobody. This gives M51 its outer disk and gives NGC 5195's tidal plume to neither. Flag: **blended**.
4. Fit the ellipse with the same area and second moments. The position angle is measured on the sky through the
   WCS, so mirrored or rotated images are fine. The error is the mean difference to the levels 25% below and above,
   at least one pixel.
5. Measure the quality: Gaussian fits of up to 60 unsaturated stars near the galaxy (FWHM, PSF ellipticity),
   background noise and gradient (a plane fitted to an 8×8 grid of clipped medians), SNR, dynamic range,
   saturation, coverage of the catalog ellipse, depth, resolution (major axis / FWHM), and star density.
   `quality_score` (0–100) picks the best image. Its weights are in `quality_score()`.

Flags (`Analysis::getFlagLabels()`): `shallow`, `blended`, `edge` (cut by the image edge, left out of the
consensus), `round` (PA uncertain), `saturated_core`, `clipped_background`, `few_stars`.

Bump `VERSION` when the results would change, then rerun with `php yii science/galaxies 1` (or "Minden kép
újramérése" on a galaxy's page).

Trying a change without the queue (prints everything, saves nothing):

```bash
docker compose exec science python3 -m worker.try_galaxy <image id> ["NGC 5194" | sky object id]
```

### The pages (`GalaxyMorphologyController`, `views/galaxy-morphology/`)

- `/muhely/galaxismorfologia`: the measured galaxies, the most images first, each with its best image.
  "Hiányzó mérések sorba" queues the solved images that have no measurement yet.
- `/muhely/galaxismorfologia/<sky object id>`: the best image (or `?kep=<analysis id>`) in the **layer viewer**
  (`web/js/galaxy-viewer.js`, SVG over the image in the original's pixels, wheel to zoom and drag to move). Layers:
  galaxy mask, isophotes, ellipse and axes, center, catalog ellipse, measured stars, detected sources, separated
  neighbors. Next to it are the measures of the image in the three categories (intrinsic morphology, photometric
  properties, observation quality and consistency) with the consensus of all images. Below is the comparison table
  of every image. The consensus (`Measures::consensus()`) is a weighted mean (1/(σ² + scatter²)) ± robust scatter.
  Position angles are averaged as axes. Edge-cut images are left out of the shape.
- Admin links: the science image page lists the galaxies measured on it, and the job page has "Újramérés".

### Tested on (local data, 2026-12-01)

13 images of M51 (2018–2026, 0.6–4.1″/px). NGC 5195: q 0.73–0.78, PA 81–104° (catalog 0.79, 79°). M51's deep images
give PA 157–178° (catalog 163°). The shallow ones only reach the inner disk and are flagged. IC 4263: q 0.21, PA
104.7° (catalog 0.25, 102°). M31: q 0.31, PA 37.8° (catalog 0.39, 35°). NGC 5169: PA 103° (104°).

Known limits: deblending interacting galaxies is approximate (phase 2's isophote fitting can mask the companion
instead). The 2σ extent of a very deep image picks up background structure (IFN, gradients).

## Phases

1. ✅ Pipeline steps, galaxies in the field, geometry (level 1), image quality, viewer, comparison table.
2. Isophote fitting (`photutils.isophote`, companion masked) and radial profile (relative), Petrosian radius.
3. —
4. CAS, Gini, M20, Sérsic: statmorph (pip), level 2.
5. Comparison engine and **morphological stability score**: per image, the deviation from the consensus in units of
   its error plus the scatter. Per galaxy, how robustly its shape is reproduced across observations.
6. Later: bulge/disk decomposition, spiral arms, tidal features; the owner's own UI requirements.

## Adding a topic

1. A step in `science/worker/steps.py` (`kind`, `after`, `needs`, `targets()`, `run()`), writing
   `science.analyses`/`measurements` with its own `module`.
2. A `Job::KIND_*` constant with its label.
3. A `Topic` subclass listed in `Discoveries::TOPICS`, with its controller (using the `WorkshopAccess` trait: list the actions that need a login or an admin), views and
   routes under `muhely/…`.
