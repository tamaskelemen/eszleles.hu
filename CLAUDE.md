# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Overview

eszleles.hu — "VCSE Észlelések", a Hungarian astronomy observation-sharing site. Built on the Yii 2 Basic Project Template (PHP, Bootstrap 4, PostgreSQL). All user-facing text, URL slugs, validation messages and flash messages are in Hungarian; keep new UI strings in Hungarian.

## Commands

```bash
composer install                      # install dependencies (vendor/ is gitignored)
docker-compose up -d                  # local stack: php/apache (port 80), postgres, memcached
php yii migrate                       # apply DB migrations (migrations/)
php yii migrate/create <name>         # new migration
php yii seed                          # import seed/megfigyelesek.csv as deepsky observations
php yii sitemap                       # generate sitemap
php yii images/medium                 # make the missing medium-size images (idempotent)
php yii news/moon [months] [since]    # add the moon phases ahead to Hírek (idempotent; prod has 100 years)
php yii news/rebuild [YYYY-MM-DD]     # rebuild the Hírek upload/comment items from the data (idempotent)
php yii science/enqueue               # queue the plate solving of the deep sky images without a result (idempotent)
php yii science/grant                 # (re)grant the rights of the science_worker DB role
php yii science/galaxies [1]          # queue the galaxy measurements of the solved images without one (1: all again)
php yii science/ztf [1] [star id]     # mark the measured variable stars for the worker to fetch their ZTF g curves (1: again)
php yii sky/position-angles           # set sky_objects.position_angle from OpenNGC (the full sky/import does it too)
php yii radio/import <station> <file>  # import an RMOB .dat file of a radio meteor station (idempotent)
php yii starters                      # one-off: emails every user the launch announcement — do not run casually

vendor/bin/codecept run               # all test suites
vendor/bin/codecept run unit          # one suite
vendor/bin/codecept run unit models/UserTest           # one test file
vendor/bin/codecept run unit models/UserTest:testFindUserById  # one test method
```

Tests are the stock Yii template tests (login/contact/user) and `config/test_db.php` still points to a MySQL `yii2basic_test` DB, so they are not maintained for this app's PostgreSQL schema. No linter is configured.

## Local config (gitignored, required)

Setting up a new machine step by step (config files, folders, DB role, migrations, index files): the "New machine
checklist" of `README.md`.

- `config/db_local.php` — merged over `config/db.php` in `config/web.php`; template in `sample/db_local.php`.
- `config/smtp.php` — mailer transport, required by both web and console config; template in `sample/smtp.php`.

Note the console config (`config/console.php`) uses `db.php` only, not `db_local.php`. Dev home URL is `http://obs.test` (`YII_ENV_DEV`); debug and gii modules are enabled in dev.

## Architecture

**Observation types share one table.** Every observation (deepsky, moon, planet, meteor, landscape, comet, sun, eclipse) is a row in `observations`, discriminated by the `type` column (`Observe::TYPE_*` constants, Hungarian labels in `Observe::getAllTypes()`). `models/Observe.php` holds the union of all type-specific columns (`moon_phase`, `meteor_membership`, `coverage`, …). Adding a type or type-specific field touches all of these:

- `models/Observe.php` — constant, `getAllTypes()`, rules/labels for new columns, plus a migration.
- `models/observations/<Type>.php` — thin subclass of `Observe` that only overrides `getVisibleAttributes()` (which fields show on the detail view).
- `models/forms/<Type>Form.php` — extends `AbstractObserveForm`; its `register()` builds a plain `Observe`, copies fields over, saves it and calls `uploadImage()` in a transaction. Updates bypass the form and load/save the `Observe` AR directly.
- `controllers/<Type>Controller.php` — near-identical CRUD controllers (duplicated per type). `index` filters `ObserveSearch` by type; `view`/`create`/`update` render the shared `views/observe/*` templates (`//observe/view`, etc.); only `index` and `_form` live in `views/<type>/`.
- `config/url_rules.php` — Hungarian slug routes per type (`hold`, `melyeg`, `bolygo`, `ustokos`, `nap`, `fogyatkozas`, `asztrotajkep`, `meteor`), each with `/<id>`, `/feltoltes` (create), `/modositas` (update).

`Observe::getViewUrl()` routes by `"/{type}/view"`, so the controller ID must equal the type constant's value.

**Soft delete — never hard delete observations, comments or posts** (the owner's rule). They have `deleted_at` /
`deleted_by`; `models/SoftDelete` (trait of `Observe`, `Comment`, `Post`) turns `delete()` and `deleteAll()` into
marking, and `afterSoftDelete()` marks what goes with the row with the same time (a post's or an observation's comments,
a comment's replies); images, identifications and news items are kept. `models/SoftDeleteQuery` (trait of their query
classes) adds `<alias>.deleted_at IS NULL` to every ActiveRecord query, relations and subqueries included
(`withDeleted()` to see them). **Plain `Query` joins on these tables and `joinWith()` need the condition by hand**
(e.g. `'o.id = l.observation_id AND o.deleted_at IS NULL'`). `NotificationsQuery` hides notifications of deleted
comments/posts. The foreign keys that would cascade a DELETE to posts/comments are RESTRICT.

**Query classes.** ActiveRecords return custom query classes (`ObservesQuery`, `UsersQuery`, …) with chainable scopes like `ofId()`, `ofUser()`.

**Images.** `AbstractObserveForm::uploadImage()` writes the original to `web/uploads/{id}.{ext}`, a thumbnail to `web/uploads/thumbnails/` and a medium JPEG (fits 1280×1280, has `width`/`height`) to `web/uploads/medium/` (all gitignored), creating `Image` rows distinguished by `size` (`SIZE_ORIGINAL` / `SIZE_THUMBNAIL` / `SIZE_MEDIUM`); `Observe::getImage()`/`getThumbnail()`/`getMedium()` filter on that. Image annotations/tags (`ImageTag`, `TagController`) use Annotorious (`web/annotorius`, `web/js/annotate*.js`, `image-tag*.js`).

**Access control.** Controllers use `AccessControl`: create/update require login; delete requires `User::isAdmin()`. Roles are in `users.role` (`User::ROLE_*`: user < moderator < admin); `isModerator()` is true for admins too. User id 1 (`User::SUPERADMIN_ID`) is always an admin and nobody can change that role; admins can't change their own either (`canRoleBeChangedBy()`). `AdminController` is the admin panel: moderators only reach the actions in `AdminController::MODERATOR_ACTIONS` (azonosítás, égi események), and admins manage roles on `/admin/szerepkorok`. Moderators also see the flagged features (`Features::isVisible()`).

**Recommender ("Mit észleljek most?").** The home page recommends a deep sky object visible now. `components/recommender/Context` holds the place (Budapest by default), time, Sun and Moon (`components/Astro` does the astronomy); `Recommender` builds one SQL query over `sky_objects` and picks a weighted random row. Each filter is a `Filter` subclass in `components/recommender/filters` (`apply()` narrows the query, optional `getWeight()` biases the pick) with its control in `views/recommend/filters/_<key>.php`; add or remove one via `Recommender::FILTERS`. Guests always get each filter's `getDefault()`, the controls are shown disabled. `magnitude`, `surface_brightness` (estimated when missing), `min_axis` and `catalogs` (alias prefixes) of `sky_objects` are filled by `php yii sky/import`, so a new catalog only needs its raw data.

**Related observations ("Ez is érdekelhet").** Under each observation (`views/observe/_related.php`) `components/related/RelatedObservations` picks 4 of the same type: every `Reason` in `REASONS` (`components/related/reasons`) that matches a candidate adds its weight and its label to the card. Free texts are compared in PHP with `related/Text` (lowercase, no accents, ≥ 90% similar via `SimilarTextReason`). The whole list (`TOTAL` = 24) is picked and cached at once and shown in batches of `BATCH` = 4 as it is scrolled; the same-observer cap is per batch. If no pick of the first batch `isSameObject()`, its last card is a random observation of any type. Add a reason with a subclass listed in `REASONS`; results are cached for an hour.

**Endless lists.** `widgets/InfiniteList` renders the first batch of a `components/feed/FeedSource` and `web/js/infinite-scroll.js` loads the next ones from an action that returns `InfiniteList::respond()` (JSON `{html, count, next}`; query params `utana` = cursor, `osszes=1` = all the rest). The cursor is opaque, owned by the source (`UserObservationsSource` uses a keyset). Options: `first`, `maxLoads`, `loadAll`, `preload` (px before the end where loading starts); the action sets the size of the next batches. Used by the profile (`/profil/<id>/eszlelesek`) and the related observations (`/eszleles/<id>/kapcsolodok`, `RelatedObservationsSource`, offset cursor).

**News feed ("Hírek", `/hirek`).** Chronological feed of `news_items` rows; each kind of item is a `components/news/NewsType` subclass listed in `NewsTypes::TYPES` with its view in `views/news/types/_<key>.php` (usually wrapping `//news/_compact` or `//news/_card`). `components/feed/NewsSource` feeds an `InfiniteList` for members; guests get the first few items and a login CTA, the batch action is members only. Items without a commentable subject of their own (welcome, badges: `NewsType::acceptsComments()`) are comment targets themselves (`comments.news_item_id`), so `news/rebuild` keeps the items that have comments. Behind the `news` flag (on since the release, 2026-11-29); admins see it while it is off (`Features::isVisible()`). Plan, decisions and status: `README-hirek.md`.

**Likes ("Tetszik").** Posts (blogs, announcements) and earned-badge news items (`NewsType::acceptsLikes()`, the
target is the news item, so a group gets one like) can be liked; **never observations**.
`likes` has one nullable FK column per kind of target (like `comments`), whitelisted in `Like::TARGETS`, the model
implements `LikeTarget`. `components/Likes` loads the button states (`load()` for lists) and likes/unlikes (`set()`:
notification "N embernek tetszik…", one per target, and activity log); button `views/_common-items/_like.php` (icon
and count only), `POST /tetszik`, `web/js/likes.js`. How to add a kind: `models/LikeTarget.php`.

**Citizen science ("Tudomány", `/admin/tudomany`, admins only).** Plate solving of the deep sky images by a Python
worker in Docker (`science/`, astrometry.net), the only container on the production host. Same DB, `science` schema
(owned by the Yii migrations, the worker never changes it, connects as the `science_worker` role). The queue is
`science.jobs`: `Science::onImageUploaded()` inserts the job in the upload's transaction (in a savepoint, a failure
never stops an upload), a trigger NOTIFYs the worker at commit. Results in `science.plate_solutions` (one row per
original image, `hint_in_field` flags likely wrong identifications), heartbeat in `science.workers`, worker messages
in `science.log`. Deploy: `science/deploy.sh` after `git pull && php yii migrate`. Setup, design and how to add a
job kind: `README-tudomany.md`.

**Műhely (research topics, `/muhely`, open to everyone, "Béta").** Guests browse, members upload and delete their
own uploads, admins run the worker buttons (`WorkshopAccess` trait: `memberActions()` / `adminActions()`). What the pipeline measures after the plate solving,
compared across observers. The worker's jobs are a chain of steps (`science/worker/steps.py`: a solved plate solving
queues one `galaxy_morphology` job per catalogued galaxy on the image, `science.galaxy_targets()`); results are generic:
`science.analyses` (per module, image, object: status, quality score, flags, viewer layers) and `science.measurements`
(key, value, error), the keys are defined in `components/discoveries/galaxy/Measures` (label, unit, category,
reliability level). Topics are `Topic` subclasses in `Discoveries::TOPICS` with their own controller
(`GalaxyMorphologyController`). Shape is measured on the isophote of the catalog ellipse's area, because the images
are stretched JPEGs of different depth. Decisions, method, phases: `README-muhely.md`.

**Műhely / Változócsillagok (`/muhely/valtozocsillagok`).** FITS uploads (≤ 500 MB, chunked by
`web/js/fits-upload.js`, `VariableStarController`, `FitsStorage`) processed by the worker's `fits_file` job
(`science/worker/fitsjob.py`): kept header values only (never the site or serial numbers), plate solving with the
header/target hints, photometry of the VSX variables against Gaia (`photometry.py`, `catalogs.py`; results in
`science.variable_measurements`; no catalogue → the job waits, keeping the FITS, up to 24 h), an auto-stretched
preview, then **the FITS file is deleted** (only results and previews stay, in
`params['scienceFitsDir']`, mounted read-write as /fits). Not an observation type. Plan, phases, setup:
`README-valtozocsillagok.md`. The main page is the filterable, paged list of the stars measured
(`VariableStarSearch`, filtered by the main category of the VSX type; the glossary of the categories and types with
the info tip texts is `VariableTypes`, shown on `/muhely/valtozocsillagok/tipusok`); a row opens in place with its details and light curve (loaded once, `_star-panel.php`), the
uploads are on `/muhely/valtozocsillagok/feltoltesek`. Each star's light curve (time or folded by the VSX period, upper
limits) is also on `/muhely/valtozocsillagok/csillag/<id>`, an SVG drawn on the server
(`components/discoveries/variable/LightCurve`). Below it a zoomable uPlot chart (`web/uplot`,
`web/js/light-curve-compare.js`) puts our measurements (the viewer's own marked) on the AAVSO observations
(`components/discoveries/variable/Aavso`, needs `params['aavsoToken']`); the AAVSO rows are stored in
`science.aavso_observations` and each star keeps the span fetched, so a span is asked from AAVSO only once (AAVSO
throttles a token after a few hundred requests an hour). The ZTF g light curves on the same chart are collected by a thread of the worker
(`science/worker/ztf.py`, one IRSA request at a time) for the stars marked by a new measurement or by
`php yii science/ztf`; stored in `science.ztf_observations`, read by `components/discoveries/variable/Ztf`.

**Műhely / Rádiós meteorészlelés (`/muhely/radiometeor`).** Radio meteor detectors (RMOB stations, `RadioStation`,
soft deleted, added by admins on `/admin/radio-allomasok`) and their hourly counts (`radio_meteor_counts`, one row per
station and hour in UT, always upserted, `components/radio/RadioCounts`). The stations send the counts to the token API
`controllers/api/v1/RadioController` (`/api/v1/radio/station`, `/api/v1/radio/counts`, versioned by folder; a token per station, only its SHA-256
stored, JSON or RMOB .dat text; documented in `docs/openapi.yaml`, Swagger UI on `/api/docs` for members). Each
station page has the zoomable canvas heatmap with daily total bars `web/js/radio-heatmap.js`. API and
details: `README-radiometeor.md`.

**Knowledge base ("Tudástár", `/tudastar`).** Articles in categories, written in the browser by moderators and admins
(`KnowledgeArticle::canEdit()`; only admins delete: soft delete, `canDelete()`). `KnowledgeController`, views in
`views/knowledge`. The body is HTML from `web/js/rich-editor.js` with `data-rich-editor="headings"` (H2/H3/blockquote,
`KnowledgeArticle::ALLOWED_HTML`); the H2s make the table of contents (`getBodyWithContents()`). Every save that changes
the category, title, summary or body adds a `knowledge_revisions` row (the latest is the current text); "Előzmények"
shows them and restoring saves an old one as a new revision. URLs: article `/tudastar/<id>-<slug>` (wrong slug → 301),
category `/tudastar/<slug>` (always starts with a letter, `KnowledgeCategory::RESERVED_SLUGS`). Search is accent- and
case-insensitive `LIKE` in SQL (`KnowledgeArticlesQuery::search()`). A category can only be deleted while it has no
articles, deleted ones included. Linked from the footer only.

**Feature flags.** `components/Features::isEnabled()` reads `params['features']` (`config/params.php`). The observing plans ("Észlelési tervek") are built but switched off there; see `README-eszlelesi-tervek.md`.

**Email confirmation.** Users registered with a password (or with an external account that gave no address) can not log in until they click the link of the confirmation email (`components/EmailConfirmation`, `users.email_confirmed_at`/`email_confirm_token`, routes `/email-megerosites/...`). A password reset login confirms the address too; admins can confirm by hand on `/admin/user`. Google addresses are verified ones only (`config/auth_clients.php`).

**Account deactivation.** "Fiók deaktiválása" at the bottom of `/profil/modositas` (`POST /profil/deaktivalas`,
`User::deactivate()`, not for the superadmin) sets `users.deactivated_at`; nothing is deleted. `User::__get()` then
reads `name` as `User::DEACTIVATED_NAME` ("(törölt felhasználó)") and `PERSONAL_ATTRIBUTES` (email, introduction,
links, avatar, location) as null everywhere, while saving keeps the stored values. Login is refused on every route
(the `beforeLogin` handler in `config/web.php`, plus messages in `LoginForm` and `SiteController`), `findIdentity()`
ends the existing sessions. Admins undo it with "Újraaktiválás" on `/admin/felhasznalo/<id>` (`User::reactivate()`;
that page shows the stored name/email via `getStoredValue()`). Raw SQL on `users` must filter or mask such accounts itself (e.g. name searches,
`Notification::createForAnnouncement()`).

**Activity log** (`activities`, `/admin`, per user on `/admin/felhasznalo/<id>`): `Activity::log($userId, $type,
$observationId, ['post_id', 'comment_id', 'target_user_id'])`, called after the transaction commits. An admin's action
on someone else (reactivation, role change, manual email confirmation, deleting or editing their content) is logged
under the admin with `target_user_id`; the user's page lists those too. The deletes are logged in the `afterDelete()`
of `Observe`/`Post`/`Comment`, so every path is covered.

**Helpers.** `components/Flash` (flash messages), `components/Email` (templated mail from `mail/` in the branded `mail/layouts/html.php`, buttons via `mail/_button.php`, plain text version from `mail/text/<view>.php`), `components/Data` (deepsky object-type code lists), `components/Helper` (accent stripping for URLs).

**Frontend assets.** Bootstrap 4, Font Awesome, lightgallery and JS are committed directly under `web/` (no build step); app styles in `web/css/site.css`.

**Deploy.** `Dockerfile` builds on `yiisoftware/yii2-php:8.3-apache` (docker-compose's dev image is still PHP 7.4).
