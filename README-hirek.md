# Hírek (news feed)

A chronological feed at `/hirek` showing what happens in the community (uploads, new members, badges, blog posts,
comments of followed people, observing plans) and in the sky (moon phases, eclipses, comets, best times to observe an
object). Newest first, **never ranked or randomized** (it is not Facebook). Endless scrolling for members.

## Status

**Phases 0–4 done, Hírek released 2026-11-29** (the `news` flag is on; posts 534522f, comment box + welcome at the
email confirmation 2254808, admin comment deletion 2026-11-28, comments on news items 2026-11-29). Phase 5 (likes)
started 2026-11-29: posts (blogs and announcements) and earned badges (single or grouped) can be liked; other news
items later.

Naming: the admin's posts are **"Közlemény" / "Közlemények"** (`/kozlemenyek`), renamed from "Bejelentés" at the
user's request; code names stay `announcement`. "Bejegyzés" is kept for the later regular posts (the post URL is
`/bejegyzes/<id>-<slug>`), the members' posts are "Blog" ("Blog írása"). Planned 2026-11-27/28. Update this file as
phases are done: mark the phase, list the files it added, note any decision that changed.

| Phase | Content | Visible to | Status |
|---|---|---|---|
| 0 | Skeleton: `news_items` table, type registry, `NewsSource`, `/hirek` page, `news` flag, navbar item | admin | **done** |
| 1 | Observation uploads (grouped) + backfill of past uploads; start recording comment items | admin | **done** |
| 2 | New members, earned badges | admin | **done** |
| 3 | Moon phases (Meeus algorithm), hand-made sky events with warning + "now" items | admin | **done** |
| 4 | Posts: admin announcements/blog, profile posts tab, comments on posts, move the home-page Hírek articles into posts; inline comment box in the feed for posts **and single (not grouped) uploads** | everyone | **done**, released 2026-11-29 |
| 5 | Likes (posts, badges, later plans — **never observations**) | everyone | **posts, badges done** 2026-11-29; other news items todo |
| 6 | Following; comments of followed people in the feed; "Csak akiket követek" filter | everyone | todo |
| 7 | Curated observing programs with best-time reminders; user observing plans once that feature is rewritten | everyone | todo |

Release can happen after phase 3 or 4, when the feed has enough variety. Later phases add item types to a live feed.

## The user's decisions (do not re-ask)

- **Build at the final URL, hidden by a feature flag**, not inside the admin panel. `Features::NEWS = 'news'` in
  `components/Features.php`, `'news' => false` in `config/params.php`. Flag off → only admins (`User::isAdmin()`) see
  the navbar item and can open the pages (others get 404). Release = set the flag to true.
- **Chronological only**, newest first. Endless scrolling with the existing `InfiniteList`/`FeedSource`.
- **Guests can open `/hirek`** but see only the first ~5 items (8 since 2026-11-29, teaser height 56rem), no endless scrolling. The last one or two fade out
  under a gradient overlay with a login CTA (e.g. "Jelentkezz be, hogy lásd a közösség összes hírét" + Belépés /
  Regisztráció). Enforce it **on the server**: no cursor is rendered for guests and the batch endpoint refuses guests
  — CSS hiding alone would leak the content. Idea not yet decided: celestial events could be fully visible to guests.
- **Blog posts: only the admin can write at launch**, but code it so opening it to every member is one switch:
  every post has an author (`user_id`), the permission lives in one place (`Post::canCreate($user)` → `isAdmin()`
  for now), the profile gets a posts tab from the start. Commenting on posts is open to all logged-in members.
- **Comments are not in the shared feed.** Exception: comments of people **the viewer follows**, on observations
  **and** on blog posts, are shown to that viewer (personal items). Never to guests. Comments on the viewer's own
  content are left out (they already get a notification). Bursts are grouped: "X hozzászólt Y észleléséhez (5)".
- **Commenting from the feed** (phase 4, one shared inline box): under a post and under a **single** observation
  upload item — comment count, latest 1–2 comments, a one-line input, sent via AJAX and saved as a normal comment
  through `CommentForm` (so notifications, badges and the follower items still work), "Mind a n hozzászólás" link to
  the observation. Not on grouped uploads (their thumbnails link to each observation), not for guests.
- **Observations cannot be liked** — no like race. Likes are for posts, badges and (later) observing plans; a like
  shows everywhere the object is shown (feed, profile, programs page).
- **Every item type has its own look.** Small events are compact one-liners **with an icon or small image** (avatar,
  observation thumbnail, badge icon, moon phase icon, Font Awesome icon, or an image attached by the admin); posts and
  announcements are big cards. A type can get a fully custom layout later.
- **Filters** (built 2026-11-29): a left column that stays on the screen while scrolling (a row of chips on phones),
  combinations allowed, "Minden hír" clears them. Guests see it greyed out with a login hint and always get the
  whole feed. See "Filters" below.
- Back navigation must restore the loaded items and scroll position on Hírek, via **sessionStorage** (opt-in option of
  `InfiniteList`), **not** a URL query param (the user rejected a `?db=` version before).
- All UI text Hungarian.

## What phase 0 built

- `migrations/m261128_100000_create_news_items_table.php` — the table below (applied locally).
- `models/NewsItem.php` (+ `$subject`, filled by the type; `getNewsType()`, `getPayloadValue()`),
  `models/NewsItemsQuery.php` (`published()`, `ofTypes()`, `ofSubject()`, `visibleTo()` — the latter drops every
  personal item until following exists; phase 6 changes only this scope).
- `components/news/NewsType.php` — abstract type: `getKey()`, `getLabel()`, `getGroup()`, `prepare(array $items)`
  (batch-load subjects, no N+1), `isShown($item)` (false → skipped, e.g. subject gone), `render()` (renders
  `views/news/types/_<key>.php` with `$item`, `$type`).
- `components/news/NewsTypes.php` — `TYPES` registry (**still empty**: phase 1 adds the first type in
  `components/news/types/`), `GROUP_*` constants with Hungarian names, `getAll()`, `get()`, `keysOfGroups()`.
  Items of a type not in `TYPES` are never shown.
- `components/feed/NewsSource.php` — keyset cursor `"<published_at>|<id>"`, optional groups filter in the constructor
  (filters UI not built yet), calls `prepare()` per type, drops `!isShown()` items (a batch may be shorter).
- `controllers/NewsController.php` — `/hirek` (`index`), `/hirek/tovabbiak` (`items`, members only, 403 for guests).
  First batch 20, then 10, guests 5. `beforeAction()` → 404 unless `Features::isVisible(Features::NEWS)`.
- `components/Features.php` — `NEWS` constant, `isVisible()` = enabled or the visitor is an admin.
  `config/params.php` `'news' => false`. `config/url_rules.php` routes.
- `views/news/index.php` (member list / guest teaser with gradient + login CTA; a "Teszt" alert while the flag is off),
  `views/news/_compact.php` (`$item, $picture, $text, $url?, $modifier?`), `views/news/_card.php`
  (`$item, $title, $url?, $text, $image?, $footer?, $modifier?`). CSS: "news feed (Hírek)" section at the end of
  `web/css/site.css`.
- Navbar: "Hírek" after "Észlelőprogram", with a "Teszt" label while the flag is off (`views/layouts/main.php`).
- `widgets/InfiniteList.php`: new options `remember` (Back restores loaded batches + scroll from sessionStorage,
  30 min, implemented in `web/js/infinite-scroll.js`, saved on `pagehide`) and `emptyText`.

Verified locally with a throwaway test type: guest teaser (4 of 5 shown when one is `!isShown`, gradient, CTA),
guest batch endpoint 403, flag off → 404, future and unknown-type rows hidden, member paging 20 + 10 without
duplicates, invalid cursor rejected. The logged-in page and the Back restore were checked in a browser by the user (2026-11-28).

## What phase 1 built

- `NewsType::recordGrouped()` (protected, shared): adds an id to the open group of the same kind (same `$match`
  attributes, group started within `GROUP_HOURS` = 3), or starts a new item; adding moves the item to the top
  (`published_at` = latest, `created_at` = start of the group). Takes an `$at` time so the rebuild reproduces it.
- `components/news/types/ObservationUpload.php` (`observation_upload`, Közösség): grouped per user, payload
  `observation_ids`, subject = latest observation. View `views/news/types/_observation_upload.php`: one upload →
  thumbnail (or type icon) + "X feltöltött egy észlelést: <title> <type>"; several → avatar + "X n észlelést töltött
  fel" + up to 6 thumbnails and a "+n" to the profile.
- `components/news/types/ObservationComment.php` (`observation_comment`, Közösség, **personal** → hidden from everyone
  until phase 6): grouped per user + observation, payload `comment_ids`, `owner_id` (owner of the observation, for
  the "not on your own content" rule of phase 6). View: avatar + "X hozzászólt Y észleléséhez: <title> (n
  hozzászólás)" linking to `#hozzaszolas-<id>`, the latest comment quoted (160 chars).
- Hooks: `ObservationUpload::record($observe)` right after `Activity::log(..., TYPE_OBSERVATION_CREATE, ...)` in all 9
  upload forms (`models/forms/*Form.php`, incl. `QuickObservationForm`); `ObservationComment::record($comment)` in
  `CommentForm::add()`. Both catch and log errors, never break the upload/comment. `php yii seed` doesn't call them.
- Deletions are handled **lazily**: `prepare()` loads only the observations/comments that still exist, `isShown()`
  drops an item with nothing left. No delete hooks (there are several delete paths, incl. `Comment::deleteAll`).
- `php yii news/rebuild [YYYY-MM-DD]` (`commands/NewsController.php`): deletes and rebuilds the upload and comment
  items from `observations.uploaded_at` / `comments.created_at` in one transaction; idempotent; other types are not
  touched. **Run it on production after deploying** (`php yii migrate`, then `php yii news/rebuild`); pass a date to
  leave out old imports if their upload dates would flood the feed.

Verified locally: rebuild (26 uploads of one evening → 1 item), rerun gives the same counts, guest page renders the
upload items without errors and no comment items, a comment item renders correctly in isolation, two new uploads
grouped into one new item.

## What phase 2 built

- `components/news/types/NewMember.php` (`new_member`, Közösség): one per user. **Changed in phase 4: made when the
  email address is confirmed** (see "Welcome at the email confirmation" below). The original version, replaced:
  made at the first upload or comment, not at signup (there was no email confirmation then). Called from
  `ObservationUpload::record()` / `ObservationComment::record()` (live only) right before the upload/comment item,
  so it sits under it. `recordIfFirst()` checks observations + comments ≤ 1 and that no welcome exists. View: avatar +
  "X most landolt nálunk. Üdv a fedélzeten! 🚀".
- `components/news/types/BadgeEarned.php` (`badge_earned`, Közösség): grouped per user, payload `badges` =
  `"<category> <threshold>"` strings (`recordGrouped()` now accepts string keys). Recorded in
  `BadgeSync::notify()`, i.e. only for new badges on the web — `php yii badges/sync` and other commands never make
  items. A badge is in the feed once only (`jsonb_exists` check), even if lost and earned again. `prepare()` loads the
  user's current badges; lost badges and removed categories are dropped. View: the badge mark + "X új jelvényt
  kapott: <title>" (link to the profile's #jelvenyek / #eszleloprogramok), or "X n új jelvényt kapott" + the marks.
- `php yii news/rebuild` now rebuilds all four types (`commands/NewsController::TYPES`): welcomes from the first
  upload/comment per user, then uploads, comments, badges by `earned_at` (badges without it are skipped).

**Big card for a single upload with an image** (added in phase 2 at the user's request):
- New image size `Image::SIZE_MEDIUM`: a JPEG fitting in 1280×1280 (not cropped, not enlarged, quality 82,
  transparency → black), `web/uploads/medium/<original name>.jpg`, with `width`/`height` stored (migration
  `m261128_120000_add_dimensions_to_images`, only the medium rows have them) so the card reserves its height (matters
  for the Back restore). Made by `Image::createMedium()` in `AbstractObserveForm::uploadImage()` for every new image
  version; a failure is only logged (the upload goes on). `Observe::getMedium()`.
- `php yii images/medium` (`commands/ImagesController.php`) makes the missing ones for existing images; idempotent.
  Locally a 14 MB JPG became 64 KB.
- `views/news/types/_observation_upload.php`: one upload **with a medium image** → `//news/_card` (author +
  "feltöltött egy észlelést", time, object name as title, type, description truncated to 240, the big image linking
  to the observation, `max-height: 36rem`, `object-fit: contain`). Without a medium image (no image, or the command not
  run yet) → the compact line with the thumbnail. Grouped uploads stay compact. `_card` got an optional `$action`.
  This card is where the phase 4 comment box goes.
- **Production order:** `php yii migrate`, `php yii images/medium`, `php yii news/rebuild`.

Verified locally: rebuild, every visible item renders (order on a first day: upload, badge, welcome), guest page
without errors, a repeated badge/welcome adds nothing, a new badge recorded twice is in one item once.

## What phase 3 built

User's decisions: all four main phases; moon phases get **one item at the exact time** (no warning); admin events
get a **warning at 08:00 on the day of the event** (the day before if the event is at or before 08:00) plus an item
at the event time.

- `components/MoonPhases.php`: Meeus ch. 49 with all corrections, ΔT = 69 s. Checked: Meeus example 49.a exact,
  7 USNO phases of 2024–2026 within 40 s. `between($from, $to)`, `getNames()` (Újhold, Első negyed, Telihold,
  Utolsó negyed).
- `components/news/types/MoonPhase.php` (`moon_phase`, Égi események): no user/subject, payload `phase`, `time`
  (unix); `published_at` = the phase time, so it appears on its own. `php yii news/moon [months=12] [since]`
  adds the missing ones (idempotent, dedup on `published_at`). **Production: run once
  `php yii news/moon 1200 2026-11-01`** — 100 years ahead (≈ 4 950 rows, until 2126-11), the user's choice, so no
  cron is needed. Checked locally: no gaps, always in order. ΔT is a constant (69 s), so the times far ahead can be
  off by a few minutes (ΔT can't be predicted precisely); rerunning later only adds what is missing (matched by the UTC
  `payload.time`), it does not correct the existing rows. Daylight saving: the shown time is converted from the UTC
  timestamp at render time, so it is always right; `published_at` is stored in Budapest local time with today's
  CET/CEST rules (checked around the 2027 switches). If the rules change (e.g. the EU drops the switch), delete the
  `moon_phase` items and run the command again. View:
  SVG moon icon of the phase, "Telihold – november 24., 15:54 (budapesti idő)" (rounded to the minute) + a hint line
  for observers.
- Admin events: table `sky_events` (migration `m261128_140000_create_sky_events_table`), `models/SkyEvent.php`
  (title ≤ 120, description, `event_at` via `eventAtInput` = `<input type="datetime-local">`, optional link,
  optional image resized to a 1280 JPEG in `web/uploads/events/`, deleted with the event or when replaced/removed).
  `saveWithNews()` saves + syncs the items in one transaction.
- `components/news/SkyEventNews.php`: `getWarningTime()`, `sync()` (event item at `event_at`; warning at the
  morning rule, or now if that is gone; a warning already out keeps its time on edits; an event that is over gets no
  warning), `forget()` on delete.
- Types `SkyEventWarning` (`sky_event_warning`) and `SkyEventNow` (`sky_event`), both Égi események, subject
  `sky_event`. Views: warning = bell icon + "Ma/Holnap/<date> HH:mm-kor: <title>" + first 160 chars; event = card
  without author (title, "Égi esemény · date", description with line breaks, image, "További részletek" link).
- Admin pages: "Égi események" in the admin menu → `/admin/egi-esemenyek` (list, `uj`, `<id>`, `<id>/torles`), in
  `AdminController` (`actionSkyEvents`, `actionSkyEventCreate/Update/Delete`), views `views/admin/sky-events.php`,
  `views/admin/sky-event-form.php`.
- Also: grouped uploads show the type icon instead of "noimage" for observations without an image.

Verified locally: phase times, idempotent `news/moon`, the four warning cases (tonight → now, tomorrow evening →
tomorrow 08:00, the day after at 05:00 → tomorrow 08:00, past → no warning), editing keeps a published warning,
Hungarian validation errors, delete removes items and image, both items render, guest page OK, admin page 404 for
guests. **Not checked: the admin pages in a browser.**

Note: Yii's `timestamp()` is `timestamp(0)`, so `published_at` has whole seconds; the cursor relies on that plus `id`.

## Phase 4 plan: posts (decided 2026-11-28)

The user's decisions (do not re-ask):

- **Two kinds of posts in one `posts` table**: admin **announcements** ("Közlemény") and personal **blogs** ("Blog").
  **Every logged-in member can write a blog from the start** (this replaces the earlier "admin only at launch";
  `Post::canCreate()` still holds the rule). Anyone, guests too, can read posts and their comments; every logged-in
  member can comment. The admin can delete any post.
- **Announcements are public or internal** (members only, "Belső"). Internal ones are never shown to guests (home
  page, `/kozlemenyek`, profile, Hírek, direct link → login). Written and edited in the admin area only
  (`/admin/kozlemenyek`).
- **Posting an announcement notifies every member** (in-app notification, no e-mail), linking to the post. Editing
  never notifies again; the migrated old articles notified nobody.
- **Home page**: the latest public announcements, **looking like before**: title, date (relative, "x óta", like
  everywhere), text, image, **no author**. Elsewhere (post page, `/kozlemenyek`, Hírek, profile) the author's name
  and avatar are shown.
- **`/kozlemenyek`**: all announcements one after the other, in full, like a feed (guests: public ones only).
- **Editor**: not Markdown — a simple editor with **bold, italic, lists** (and links). Stored as sanitized HTML
  (HTMLPurifier whitelist). Later: URLs typed or pasted into **any** text field (comments, posts, …) become clickable
  links automatically, like on Facebook.
- **URLs**: `/bejegyzes/<id>-<slug>` (a post, shareable, with a share button and og: tags), `/bejegyzes/uj`,
  `/bejegyzes/<id>/modositas`, `/bejegyzes/<id>/torles`. Old home-page anchors (`/#egterkep`, …) are redirected to the
  posts. Posts are in the sitemap.
- **Comments**: the same logic as under an observation (replies, notifications, badges count them, "Friss
  hozzászólások" on the home page includes them). **More kinds of things will get comments later** (plans, …), so
  the target of a comment is generic in the code (`Comment::getTarget()` → `CommentTarget`), one nullable FK
  column per target kind in `comments`, exactly one of them set.
- **Profile tabs** under the badges: 1. **Észlelőprogramok** (only the program badges move into the tab; the
  activity badges stay above), 2. **Blog (n)**. Tabs follow the URL hash (`#eszleloprogramok`, `#blog`). The blog
  tab shows the first 3 posts (beginning only + "Tovább olvasom"), then a "Továbbiak betöltése" button (no automatic
  loading). The admin's announcements also appear on the admin's profile. Own profile: "Blog írása" button. ("Bejegyzés"
  as a word is kept for the later regular posts.)
- **Release**: posts go live right away, not behind the `news` flag (the home page must read them from the DB at
  deploy). Their Hírek items are made now and show up when Hírek is released.
- **No observation is required before blogging** (decided 2026-11-28).
- **Admins can delete any comment** (decided 2026-11-28), see "Comment deletion" below.

## What phase 4 built (posts)

- Migrations `m261128_160000_create_posts_table` (`posts`; `comments.post_id` + check `num_nonnulls(observation_id,
  post_id) = 1`; `notifications.post_id` + the check extended; `news_items.members_only`) and
  `m261128_170000_move_home_news_into_posts` (the 4 home-page articles → public announcements of the first admin, at
  their old dates, with `anchor`; nobody notified). **Production: `php yii migrate`** (needs an admin user).
- `models/Post.php` (+ `PostsQuery`): `KIND_BLOG` / `KIND_ANNOUNCEMENT`, `is_public`, `purify()` (HTMLPurifier,
  `ALLOWED_HTML`, Linkify, external links nofollow + new tab), `makeSlug()`, `canCreate()` (any member) /
  `canUpdate()` (blog: author or admin; announcement: admin) / `canDelete()`, `isVisibleTo()`, `saveAll()` (image to
  `web/uploads/posts`, news item, announcement notifications on create only), `getExcerpt()` (50 words, formatting
  kept), `loadCommentCounts()`.
- Comments are generic: `models/CommentTarget.php` (implemented by `Observe` and `Post`), `Comment::TARGETS`,
  `getTarget()`, `getUrl()`; `CommentForm` has `post_id`, the comment views pick the hidden field by
  `getTargetColumn()`. The comment endpoint is still `observe/comment`, it redirects to the target.
  `Notification::markSeen($user, $id, 'post_id')`, `createForAnnouncement()` (one INSERT … SELECT, not deleted users),
  type `announcement`, the comment notification text comes from the target ("hozzászólt a blogodhoz:").
- `controllers/PostController.php`: `/bejegyzes/<id>-<slug>` (wrong/missing slug → 301; internal → login),
  `/bejegyzes/uj`, `/bejegyzes/<id>/modositas` (announcements → admin form), `/bejegyzes/<id>/torles`,
  `/kozlemenyek` (+ `/tovabbiak`, `PostsSource`, in full). Views in `views/post/`.
- Admin: "Közlemények" in the admin menu, `/admin/kozlemenyek` (`uj`, `<id>`), `views/admin/announcement*.php`,
  the form is the shared `views/post/_form.php` with the "Nyilvános" checkbox.
- Editor: `web/js/rich-editor.js` (contenteditable over `textarea[data-rich-editor]`: bold, italic, lists, link,
  pasting keeps only the text), CSS "posts" section at the end of `site.css`.
- Home page: the latest 4 public announcements (`views/site/_announcement.php`, no author), "Összes közlemény",
  the old anchors are redirected by JS; "Friss hozzászólások" hides comments of internal announcements from guests.
- Profile: activity badges above, then tabs Észlelőprogramok / Blog (n) following the hash (also `#badges-program`);
  blog tab = `InfiniteList` with the new `manual` option (button only), 3 + 3; "Blog írása" on the own profile.
- Hírek: types `Announcement`, `BlogPost` (shared `PostType`, card `views/news/_post.php`) synced by
  `components/news/PostNews.php`; `PostComment` (personal, like `ObservationComment`, in `php yii news/rebuild`).
  `NewsItemsQuery::visibleTo(null)` drops `members_only` items.
- Sitemap: public posts.

Verified locally with a throwaway script (46 checks, rolled back): sanitizing/linkify, slug, notifications (once,
not the author, not on edit, marked seen on the post page), comment/reply notifications on posts, invalid targets
rejected, guest/member/admin views of posts, internal announcements, profile tabs and paging, admin pages, Hírek,
delete. **Not checked in a browser**: the editor, the tabs, the look of the cards.

## What phase 4 built (comment box, welcome)

**Welcome at the email confirmation** (the user's request, since the confirmation is mandatory now):
`User::afterSave()` calls `NewMember::recordSafely()` when `email_confirmed_at` goes from null to set — the link of
the email, the admin's manual confirmation, and a signup with an external account that gave a verified address (set at
insert). **Not at a password reset login** (the user's decision: changing the password is no arrival), it confirms
with `EmailConfirmation::confirm($user, false)` → `User::$welcomeOnConfirm`. One per user, a failure is only logged. The `recordIfFirst()` hooks in the upload
and comment types are gone. `php yii news/rebuild` makes the welcomes at `users.email_confirmed_at`; note that the
confirmation migration set it to `created_at` for every older user, so the rebuild welcomes every older account at its
signup time (idle ones too) — pass a date to `news/rebuild` to leave old ones out.

**The inline comment box** (`components/news/FeedComments.php`, `views/news/_comments.php`,
`web/js/feed-comments.js`, CSS "comment box" in the news section of `site.css`):
- Under every post card and every **single** upload (the big card and the compact line, `_compact` got a `$footer`);
  not on grouped uploads, **not for guests** (they keep the "n hozzászólás" link on posts).
- `FeedComments::load()` is called from `ObservationUpload::prepare()` / `PostType::prepare()`, stores the box in
  `NewsItem::$comments`: the count (replies too) and the latest `LATEST` = 2 comments (any level, oldest first) in 2
  queries per kind of target (a `row_number()` window). "Mind a n hozzászólás" to `<target url>#hozzaszolasok` when
  there are more (the observation page's comments section got `id="hozzaszolasok"`), each comment's time links to its
  `#hozzaszolas-<id>`.
- Input: auto-growing one-line textarea, Enter sends, Shift+Enter is a new line. `POST /hirek/hozzaszolas`
  (`NewsController::actionComment`, members only, behind the `news` flag like the rest) saves a first-level comment
  through `CommentForm::add()` (notifications, badges, news items as usual) and returns the box again as `html`, which
  replaces the old one; errors come back as `error` (404 target gone, 422 empty) and show under the input.

**Comment deletion** (admins only): a "Törlés" button on every comment and reply under observations and posts
(`views/_common-items/_comment.php`, `$canDelete` overrides the admin check), confirm dialog (a first-level comment
warns that its replies go too), `POST /hozzaszolas/<id>/torles` → `ObserveController::actionDeleteComment` (admin rule
like observation delete). **Soft delete only** (the user's rule: comments, posts and observations are never removed
from the database, see "Soft delete" in CLAUDE.md): the comment and its replies are marked, their notifications and
news items leave them out, badges are counted again; redirects to `<target>#hozzaszolasok`. Not in the feed's comment
box.

Verified locally with a throwaway script (rolled back): welcome only at the confirmation, once, also for a verified
signup; boxes on posts and single uploads only, none for guests; comments saved escaped with line breaks, first level
even if a `parent_id` is sent; latest two + "Mind a n"; 404/422 errors. **Not checked in a browser.**

## Comments on news items (2026-11-29)

The user's request: members can comment under the items that have nothing commentable of their own, e.g. "X earned a
badge", "X just arrived" (congratulations, welcomes).

- `comments.news_item_id` (migration `m261129_100000_add_news_item_id_to_comments`, RESTRICT, the target check is
  `num_nonnulls(observation_id, post_id, news_item_id) = 1`), `Comment::TARGETS['news_item_id']`, `NewsItem` implements
  `CommentTarget`: the page is `/hirek/<id>`, the owner (notified) is the item's member, the title and the notification
  text come from the type (`NewsType::getCommentTitle()` / `getCommentNotificationText()`).
- **Which items**: `NewsType::acceptsComments()`, true for `NewMember` and `BadgeEarned` only (posts and single uploads
  are commented on their subject; sky events and moon phases have no comments for now — one method to switch on, but
  `SkyEventNews` deletes and remakes its items, so it would need the same care as the rebuild). `Comment` refuses a
  comment on any other item, a hidden or a future one.
- The comment box of the feed (`FeedComments`) under them, loaded in their `prepare()`; on the item's own page
  (`NewsController::actionView`) the box is replaced by every comment with the replies (`_common-items/_comments`), the
  notifications about them are marked seen there. Members only, like the item page.
- No news items are made of these comments (`CommentForm::add()`), and the home page's "Friss hozzászólások" leaves
  them out (chatter for the Hírek, and the page is members only).
- `php yii news/rebuild` keeps the items that have comments (deleted ones too, they are never removed); the welcome and
  the badges are then not recorded twice (the existing checks of `NewMember::record()` / `BadgeEarned::record()`).

Verified locally with a throwaway script (rolled back): comment + reply under a badge and a welcome, notification to
the member with the right text and title, no comment item, a moon phase refused (no box), box in the feed, threads
and the reply form on the item page, no box for guests, rebuild keeps the commented items without duplicates. **Not
checked in a browser.**

## Design

### Table `news_items`

```
id            serial PK
type          varchar(32)   -- one of the type classes, e.g. 'observation_upload', 'full_moon', 'post'
user_id       int null      -- actor (uploader, new member, badge earner, commenter, author); FK users, CASCADE
subject_type  varchar(32) null  -- what it points to: 'observation', 'post', 'badge', 'plan', 'comment', ...
subject_id    int null
published_at  timestamp     -- when it appears; may be in the future (scheduled sky events, warnings)
payload       jsonb null    -- type-specific data: count of a group, event title, image path, link, phase time...
is_personal   bool default false -- true = only for followers of user_id (comments)
hidden        bool default false -- admin can hide an item without deleting its subject
created_at    timestamp
index (published_at desc, id desc); index (type, published_at, id); index (user_id) 
```

Why a dedicated table and not a UNION over observations/users/badges at read time: trivial keyset cursor
(`published_at, id`), scheduled items are just future rows (the feed query is `published_at <= now()`, no cron needed
to "publish" them), the admin can hide items, and grouping/payload have a place to live.

**Not the `activities` table**: that is a security/audit log (logins, failed logins, IPs, user agents). The places
that call `Activity::log()` are, however, good hooks for creating feed items.

### Item types

One class per type, registered in one constant (like `Recommender::FILTERS` and `RelatedObservations::REASONS`):
`components/news/NewsTypes` (registry) + `components/news/types/<Type>.php`, each with:

- its `type` key and Hungarian label,
- its **group** (for filters): Közösség, Égi események, Közlemények, Blog, Észlelési tervek,
- whether it is personal,
- how it is created (a static helper called from the place where the thing happens),
- its view: `views/news/types/_<type>.php`, usually wrapping one of two shared layouts
  (`views/news/_compact.php`: picture + one line + time; `views/news/_card.php`: title, text, big image,
  likes/comments).

### Feed query

`components/feed/NewsSource implements FeedSource` (keyset cursor on `published_at, id`, like
`UserObservationsSource`):

```
published_at <= now() AND NOT hidden
AND (NOT is_personal OR (user_id IN <followed by viewer> AND user_id <> viewer AND subject is not the viewer's own))
[AND type IN <types of the selected groups>]
ORDER BY published_at DESC, id DESC
```

Controller: a `NewsController` (route `/hirek`, URL rule in `config/url_rules.php`), batch action returning
`InfiniteList::respond()`. `beforeAction()` 404s when the flag is off and the user is not an admin.

### Rules for creating items

- **Grouping**: consecutive uploads by the same user within a few hours update one item (`payload.count`, latest
  thumbnails) instead of adding new ones. Same for comments by the same user under the same subject.
- **Imports never create items**: `php yii seed`, VEGA imports, `sky/import`, any console bulk job.
- **Deleting the subject removes the item** (observation, post, comment deleted → item gone). Done lazily, see
  phase 1.
- **Badges**: `BadgeSync` deletes and re-inserts `user_badges` rows, so never reference their ids. Key the item on
  `(user_id, category, threshold)` in `payload`/`subject`, create it only for a newly earned level, never during a full
  rebuild (`php yii badges/sync`).
- **New members**: when the email address is confirmed, see phase 4.
- **Moon phases**: `components/Astro` is too imprecise (~0.5° for the Moon → full-moon time off by minutes to an hour).
  Implement Meeus' phase algorithm (Astronomical Algorithms, ch. 49), insert a year ahead with a console command, show
  times in Europe/Budapest.
- **Sky events with warnings**: one event = two rows, a warning a few hours before (during the day) and one at the
  event time.

### Likes (phase 5)

**Built 2026-11-29 for posts** (blogs and announcements). The user's requests: only posts now, but ready for badges
and any news item later; log the activity; notify the owner; **the like icon only, no text on the item** (the
notifications say "N embernek tetszik a blogod: …").

- Table `likes (id, user_id, post_id, created_at)`, unique `(user_id, post_id)`. Like the comments (not
  `target_type/target_id` as first planned): **one nullable FK column per kind of target**, exactly one set (CHECK
  `chk_likes_target`), whitelisted in `Like::TARGETS` — observations are not there and never will be. The target is
  the object (post, later badge, news item), not the feed row. Unliking deletes the row (a like is not content, the
  soft delete rule does not apply).
- `models/LikeTarget` (interface, implemented by `Post`: owner, `isLikeableBy()`, URL, title, picture, notification
  text), `models/Like`, `components/Likes` (state of a button: count + whether the visitor likes it; `load()` for a
  list in one query per kind, `of()`, `set()` = like/unlike + notification + activity), `LikeController::actionSet`
  (`POST /tetszik`, members only, `column`/`id`/`like` = the wanted state, not a toggle, so a double click is
  harmless; returns the button), `views/_common-items/_like.php` (thumbs-up icon + count; guests get a link to the
  login), `web/js/likes.js` (in `AppAsset`, delegated).
- Shown on the feed card (`views/news/_post.php`, row `news-item__actions` above the comment box), the post lists
  (`views/post/_item.php`: `/kozlemenyek`, profile blog tab) and the post page. Not on the home page's announcements
  (they look like before). Counts are loaded in `PostNews::loadPosts()` / `PostsSource::fetch()`.
- **Notification**: one per liked target (`notifications.type = 'like'`, `post_id`), replaced by a new unread one at
  every new like so it goes to the top (`Notification::createForLike()`); removed when nobody but the owner likes it
  any more. Text: "👍 **N embernek** tetszik a blogod/közleményed: **title**", under it the latest two names + "még
  k ember". Own likes are allowed, counted on the button, never notified. The unique index of notifications is now
  `(user_id, post_id, type)`. Opening the post marks it seen (`markSeen` by `post_id`).
- **Activity**: `Activity::TYPE_LIKE` / `TYPE_UNLIKE` with `post_id`, only when something changed.
- **Adding a kind**: see the docblock of `models/LikeTarget.php` — a column in `likes`,
  `notifications` and `activities`, `Like::TARGETS`, the interface, render `_like` and `Likes::load()` the list.
- **Earned badges** (2026-11-29, the user's request: single or grouped): the target is the **news item** itself
  (`likes.news_item_id`, same in `notifications` and `activities`, migration `m261129_160000`), so a group of
  badges gets one like, like its comments. `NewsItem implements LikeTarget`; a type opts in with
  `NewsType::acceptsLikes()` (only `BadgeEarned` now, hidden/personal items never) and words its notification with
  `getLikeNotificationText()` ("tetszik az új jelvényed:" / "tetszenek az új jelvényeid:"). The button is in a
  `news-item__actions` row above the comment box (guests: the login link only). Liked items are kept by
  `php yii news/rebuild` (RESTRICT FK, like the commented ones); notifications of hidden items are left out; the item
  page marks them seen. To make another news item type likeable: `acceptsLikes()`, the text, `Likes::load($items)`
  in its `prepare()` and the button in its view. Verified with a throwaway script (19 checks, rolled back) and a real
  rebuild with a liked item. **Not checked in a browser.**

Verified locally with a throwaway script (28 checks, rolled back): like/unlike idempotent, one notification moved up,
owner's like not notified, texts, removal, activities, controller refuses observations/missing/deleted posts,
announcements, guest link; guest pages render. **Not checked in a browser** (the look, the click).

### Comments on posts (phase 4)

`comments` currently only has `observation_id` (plus `parent_id` for replies). Add a general target
(`target_type`/`target_id`, or at least a `post_id`) so posts — and later plans — can have comments.

### Following (phase 6)

Doesn't exist yet. `follows (follower_id, followed_id, created_at, unique pair)`, follow button on the profile.
Comment items are recorded from phase 1 (as `is_personal`), so history exists when following launches.

## Related code to read first

- `components/feed/*`, `widgets/InfiniteList.php`, `web/js/infinite-scroll.js` — the endless-list mechanism.
- `components/feed/UserObservationsSource.php` — keyset cursor example.
- `components/Features.php`, `config/params.php` — feature flag; `README-eszlelesi-tervek.md` shows how a flagged
  feature is hidden.
- `models/Activity.php` — hook points (`Activity::log` calls) for uploads, comments.
- `components/BadgeSync.php`, `components/Badges.php` — badges and their icons.
- `components/Astro.php` — existing (low-precision) astronomy.
- `views/site/index.php` — the current hand-written "Hírek" section (4 articles: Égtérkép, Megújulás, VEGA észlelések feltöltve, Elindult az észlelésfeltöltő!) to migrate into posts in phase 4.
- `views/layouts/main.php` — navbar.

## Open questions

- Which sky events are generated automatically besides moon phases (planet oppositions, meteor shower peaks)? For
  now only moon phases; the rest is added by the admin.
- Should celestial events be fully visible to guests beyond the first ~5 items?
- Exact guest teaser count and CTA text.

## Filters

Built 2026-11-29 at the user's request (also a first step towards a wider feed column later).

- `NewsTypes::getFilters()`: slug → label, FA 4 icon, type keys. Finer than the groups: Észlelések, Égi események,
  Közlemények, Blog, Új tagok, Jelvények. The personal comment items go with what they are on (observation comments
  → Észlelések, post comments → Blog). A new type must be added to a filter, or it shows only under "Minden hír".
- URL: `/hirek?szuro=eszlelesek,blog`; `NewsTypes::parseFilters()` keeps the known slugs only. Each filter link
  toggles itself, so the page reloads with the new set (server side, works with the Back restore, which is keyed by
  the URL). The batch URL of the `InfiniteList` carries `szuro` too (`NewsSource::withFilters()`).
- Guests: `views/news/_filters.php` with `disabled` → spans instead of links, greyed, "Lépj be, hogy szűrhesd a
  híreket."; the controller ignores `szuro` for them.
- Layout: `.news-layout` grid (13rem column + feed up to 44rem) in `views/news/index.php`, the column is
  `position: sticky` under the navbar; below `lg` it turns into a horizontally scrolling chip row above the feed.
