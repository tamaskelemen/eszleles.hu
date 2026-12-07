# Műhely / Rádiós meteorészlelés

Radio meteor detectors (RMOB stations) and their hourly meteor echo counts, on `/muhely/radiometeor`.

- **Stations** (`radio_stations`, `models/RadioStation`): added by the admins on `/admin/radio-allomasok` (name,
  place with a map, frequency, antenna, receiver, RMOB link, description). Soft deleted: the counts stay, the token
  stops working.
- **Counts** (`radio_meteor_counts`, `components/radio/RadioCounts`): one row per station and hour (UT). Every write
  upserts, so a corrected or a partial hour sent again just replaces the count.
- **Pages** (`RadioMeteorController`, `views/radio-meteor`): the list with a Leaflet map (`web/js/radio-stations-map.js`)
  and each station with its facts and the zoomable heatmap, with the daily totals as bars above it on the same time
  axis (days with missing hours are lighter) (`web/js/radio-heatmap.js`, data from
  `/muhely/radiometeor/<id>/adatok?tol=YYYY-MM-DD&ig=YYYY-MM-DD`, at most 400 days per request, loaded in chunks as the
  view is panned, the latest days refetched every 10 minutes).

## Where a station detects ("Hol észlel az állomás?")

A station with a transmitter (`radio_stations.transmitter`, a key of `RadioStation::TRANSMITTERS`; GRAVES now, add
others there) gets a map on its page (`views/radio-meteor/_coverage.php`, `web/js/radio-coverage.js`): the relative
sensitivity of the forward scatter link at 100 km height, computed in the browser. The model (explained in the
Tudástár article `/tudastar/10-hol-eszlel-egy-allomas`, linked above the map; details in the JS header): both ends see the point above the horizon (tapered below 3°), the
share of the sporadic radiants whose trail is tangent to the TX–RX ellipsoid there (none right above the baseline:
the two lobes), the underdense range loss 1 / (R_T·R_R·(R_T+R_R)), the transmitter's sector (GRAVES: azimuth 90–270°)
and the station's antenna direction (`antenna_azimuth`, optional, a broad Yagi-like lobe). A sketch, not a
measurement; individual meteors can not be located with one station.

## API

Documented for the members (login needed) on `/api/docs`: Swagger UI (`web/swagger-ui`, swagger-ui-dist 5.36.0) over
`docs/openapi.yaml` (`controllers/api/DocsController`). Change the YAML with the API.

**Versions.** The paths start with the version (`/api/v1/…`, `controllers/api/v1/RadioController`). Adding fields to
an answer or a new endpoint fits in v1; a change that would break the senders (renamed fields, other formats, stricter
rules) goes in a new version: `controllers/api/v2/` with its rules in `config/url_rules.php` and its paths in the
YAML, and v1 stays until every station has moved.

Every station has its own token (`rmt_…`), made on its admin page: shown once, only its SHA-256 is stored. A token can
write only its own station; a new token or "Visszavonás" ends the old one at once. Send it as
`Authorization: Bearer rmt_…` (or `X-Api-Token: rmt_…`, for servers that drop the Authorization header, e.g. Apache with
PHP-FPM without `CGIPassAuth On`). Always over HTTPS. Answers and errors are JSON.

| Request | What it does |
|---|---|
| `GET /api/v1/radio/station` | the station, `first_hour`, `last_hour` (where to continue), `hours`, `last_upload_at` |
| `GET /api/v1/radio/counts?from=…&to=…` | its counts, `[{"hour": "2026-09-01T13:00:00Z", "count": 253}]`; default: the last 7 days, at most a year |
| `POST /api/v1/radio/counts` | saves counts, `Content-Type: application/json` or `text/plain` (an RMOB .dat file as is) |

JSON upload:

```json
{"counts": [{"hour": "2026-09-01T13:00:00Z", "count": 253}, {"hour": "2026-09-01T14:00:00Z", "count": 261}]}
```

Hours are whole hours in ISO 8601 with a zone (`Z` or an offset, converted to UT) or `YYYYMMDDHH` (UT). The RMOB text is
lines of `YYYYMMDDHH , HH , count`; negative counts (missing data) are skipped. At most 10 000 hours and 2 MB per
request, no hour later than the current one. Anything wrong → `422` with `errors` and nothing is saved; `401` bad
token, `415` other content type.

```bash
curl -X POST https://eszleles.hu/api/v1/radio/counts -H "Authorization: Bearer rmt_…" \
  -H "Content-Type: text/plain" --data-binary @RMOB-202609.dat
```

The simplest sender on a station: send the current month's RMOB file every hour (cron); the upsert makes it safe.

Import by hand: `php yii radio/import <station id> <file.dat>`.

## Not done yet

- No rate limit on the API (a valid token is needed for anything, the request size is capped).
- No alert when a station stops sending (`last_upload_at` is shown on the admin list).
- Only the hourly counts are stored, not the RMOB monthly metadata or the echo details.
