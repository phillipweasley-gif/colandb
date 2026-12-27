# Local test kit

Both plugins are tested in a real, throwaway WordPress install (SQLite, so no MySQL or Docker needed; PHP 8.1+ with `pdo_sqlite`, `curl`, `unzip`). This is the "real WordPress" check that `community-events-calendar/TECHNICAL_BRIEF.md` Appendix B says earlier releases never had.

```bash
export WPTEST=/tmp/wptest            # any empty folder outside the repo
bash tests/setup.sh                  # downloads WordPress + WP-CLI, installs both plugins from this repo
(cd $WPTEST/wordpress && php $WPTEST/wp-cli.phar --allow-root eval-file "$PWD/tests/seed.php")   # sample events
bash tests/e2e.sh                    # member plugin: 57 end-to-end checks over real HTTP
bash tests/account-e2e.sh            # member plugin Account tab + dashboard lockout: 64 checks
bash tests/profile-e2e.sh            # member plugin profiles, photos, preferences, menus, account bar: 80 checks
bash tests/dynamics-e2e.sh           # dynamics between members, incl. ending, declining and turning off quietly (CMP 0.39.0): 70 checks
bash tests/homework-e2e.sh           # homework programs: 44 checks
bash tests/chastity-e2e.sh           # chastity tracking, incl. keyholder-proposed locks, "verified elsewhere", last verified on badges, handing a running lock to a keyholder and setting the end date, encrypted photos, share links, the 90-day purge, consent, download and delete, correcting any day, the star calendar, milestone stars, runs, Locktober, late logging, undo, self check-ins, new-star notifications and sharing, the profile-stars prompt and icons only: 222 checks
bash tests/image-report-e2e.sh        # intimate-image reports (CMP 0.32.0): public form, limits, emails, admin screen, remove a photo by link, never cached: 24 checks
bash tests/e2e-photos-e2e.sh          # end-to-end photos (CMP 0.33.0) in real Chromium via Playwright: 33 checks
bash tests/feedback-e2e.sh            # "Need help?" link and form (CMP 0.34.0): 20 checks
bash tests/agreements-e2e.sh          # event agreements, e.g. the mosh pit (CMP 0.40.0): QR link, signing in or joining free, confirming, renewal, versions, limits, admin list and CSV, privacy: 53 checks
bash tests/feed-e2e.sh               # member feed: 41 checks
bash tests/messages-e2e.sh           # member messages: 52 checks
bash tests/follows-e2e.sh            # follow / unfollow: 27 checks
bash tests/directory-e2e.sh          # Members search and the profile view: 21 checks
bash tests/nods-e2e.sh               # nods: 20 checks
bash tests/member-admin-e2e.sh       # Users → Member Dynamics & Locks: 43 checks
bash tests/retention-e2e.sh          # daily data clean-up: 17 checks
bash tests/setup-e2e.sh              # profiles v2 + step-by-step setup: 32 checks
bash tests/mcp-e2e.sh                # Claude connector (MCP server): 61 checks, needs jq
bash tests/dob-e2e.sh                # date of birth at sign-up, one-time step, under-18 lock, Show switches: 33 checks
bash tests/org-e2e.sh                # organization & titleholder submissions, pages, grid, member links, page editor, menus, titleholder events, state and city filter, multiple titles, homepage limit and See More: 146 checks
bash tests/org-hidden-e2e.sh         # hidden organizations (CEC 1.54.0): page and feed 404, left out of the grid, Submit an Event, email-updates, event chips, next-event links, REST and the sitemap; wp-admin still shows it; untick to restore; nothing deleted: 22 checks
bash tests/import-e2e.sh             # importing .ics/.csv events for an organizer, and "Copy for Facebook, FetLife or Telegram": 30 checks
bash tests/recurrence-e2e.sh         # recurring series saved from wp-admin: approving keeps each date, a schedule change regenerates once, no per-date emails: 5 checks
bash tests/series-e2e.sh             # a series saved in wp-admin keeps its dates (1.45.1), and the 1.45.2 in-place repair: 13 checks
bash tests/ends-e2e.sh               # event ends: past midnight is the next day, earlier dates refused, the 1.45.3 repair: 18 checks
bash tests/fundraisers-e2e.sh        # public fundraising tracker: wp-admin entry, totals-only cards, private donations: 21 checks
bash tests/meetings-e2e.sh           # meeting notes: Secretary portal, drafts/approval, motions, files, public page: 27 checks
bash tests/telegram-intake-e2e.sh    # Telegram event intake + calendar intake API (CEC 1.47.0): webhook secret, allowlist, text and flyer posts, field rules, duplicates, edits, failures and retries, dry run, never publishes, secrets in Settings, diagnostics, groups and topics, a flyer sent apart from its text, processing on arrival, saved venues: 109 checks against a fake Telegram and Claude (tests/mock-intake.php)
bash tests/telegram-announce-e2e.sh # posting newly published events to Telegram (colandb-telegram-intake 0.5.0 + CEC 1.68.0): Columbus and rest-of-Ohio feeds, queued on publish only, quiet events still posted, the per-event "Don't post to Telegram" box and REST field, online and series rules, one post for events published together, escaping, posted once, checks before posting, retries and failures, admin tab, one post per event with the flyer or host logo in the template's order, the sample button, the on-publish self-call over HTTP, a channel both read and posted to (0.8.0): 67 checks against the fake Telegram
bash tests/telegram-roundup-e2e.sh # the weekly Telegram roundup (colandb-telegram-intake 0.7.0 + CEC 1.70.0): settings, the weekly time and 12-hour limit, the post by day with what is left out, once a week, empty weeks, failures, retries and the admin email, splitting a busy week, the sample button, the admin tab, starting on time from a page visit over HTTP, the support line (0.8.0), sorted by city then date (0.9.0) or by date per feed (0.10.0), updating a posted roundup (0.11.0), day headings in date order (0.12.0): 65 checks against the fake Telegram
bash tests/intake-rest-e2e.sh        # intake REST routes (CEC 1.50.0/1.51.0): admins only, created pending, every field, updates, duplicates, venues, organization profiles, no email: 56 checks, needs jq
bash tests/intake-repeat-e2e.sh      # repeating events through the intake routes (CEC 1.58.0): weekly and monthly series, dates synced on edit, one email per series, refused values: 26 checks, needs jq
bash tests/regional-e2e.sh           # calendar feeds (pending only, dedupe, log), bar and venue guide, city pages, venue intake route (CEC 1.59.0), repeating feed entries (CEC 1.61.0): 62 checks, needs jq
bash tests/quiet-publish-e2e.sh      # publish without the subscriber email (CEC 1.61.0): intake cec_announce, the edit-screen box on the publishing click, series, forged box ignored: 12 checks
bash tests/org-faq-e2e.sh            # FAQs on organization and titleholder pages, their search titles with the next date, extra questions (wp-admin and intake), and [cec_orgs_faq] for the Organizations page (CEC 1.62.0), with YOAST_ZIP=<wordpress-seo.zip> also under Yoast SEO: 73 checks, needs jq
bash tests/guide-banner-e2e.sh      # bar guide banner (CEC 1.60.0): city buttons, scrolling photo cards, details card, outside/inside photos, Google reviews loaded on open with the monthly cap and per-visitor limit (never stored), COL&B call to action, intake photo/place-id fields, Bar Guide admin screen, and in real Chromium desktop and phone: 82 checks, needs jq
bash tests/guide-seo-e2e.sh         # bar guide search data (CEC 1.63.0): ItemList/LocalBusiness JSON-LD, [cec_guide_faq] and FAQPage, h1/intro, listed venues' titles, descriptions, header and data over HTTP: 31 checks
bash tests/city-page-e2e.sh        # city pages in the bar guide's style (CEC 1.64.0): header and H1, events by day with pictures, next three days open and later days folded, quick filters in real Chromium, bar photo cards, call to action, FAQ block as tap-to-open questions, phone layout: 59 checks
bash tests/support-e2e.sh          # mental health support page and the city pages' "Need support?" box (CEC 1.66.0): every line and city section, call/text links, the box and its switches, the box at the foot of the main pages (setting), escaping, and in real Chromium desktop and phone: 78 checks
bash tests/faq-accordion-e2e.sh      # tap-to-open questions everywhere (CEC 1.65.0): event pages' FAQ sections, organization and titleholder pages, [cec_orgs_faq], shared faq.css, in real Chromium desktop and phone: 49 checks
bash tests/locations-e2e.sh         # calendar Country / State / City filter and the day list beside the grid (CEC 1.49.0): addresses read in 25 real styles, filtered month on the page, by AJAX and from a shared link, the cache, and in real Chromium the dropdowns, arrows, Today, the URL and the wide / medium / phone layouts: 36 checks
bash tests/upcoming-e2e.sh           # homepage upcoming strip shows only events in one state, Ohio by default (CEC 1.53.0): 15 checks
bash tests/week-link-e2e.sh          # one-week links for the events list, ?cec_date_range=week-YYYY-MM-DD (CEC 1.55.0): edges, multi-day, label, AJAX, sort, past week, bad values, page load: 21 checks
bash tests/phone-week-e2e.sh         # phone week view, Week / Month switch, centered arrows, clean shared links (CEC 1.57.0): server, AJAX, place filter, and in real Chromium phone / desktop: 48 checks
bash tests/event-seo-e2e.sh           # event page search titles, descriptions and Event data (CEC 1.56.0), FAQPage data from an event's questions and no made-up organizer (CEC 1.67.0), with YOAST_ZIP=<wordpress-seo.zip> also under Yoast SEO: 52 checks
bash tests/form-cache-e2e.sh         # form pages never cached (host CDN header copied by a test mu-plugin), expired nonces accepted when signed out, guest edit links: 36 checks
```

| File | What it does |
|---|---|
| `setup.sh` | Builds/refreshes the test site and copies the current plugin code into it. Re-run after every code change. |
| `capture-mail.php` | Must-use plugin: writes outgoing email to `wp-content/mail.log` instead of sending it. |
| `seed.php` | Creates sample events through the real wp-admin save path (all admission/location/time modes, multi-day, week-crossing, overlaps, a pending duplicate). |
| `e2e.sh` | Member plugin end-to-end: logged-out, unverified, unattested, member and a second member; tokens, rate limits, nonces, headers, sitemap/search exclusion, quiet hours, audit log. Prints `RESULT: N passed, M failed` and any plugin warnings from `debug.log`. |
| `account-e2e.sh` | Member plugin Account tab and dashboard lockout: details, email change by link, password, devices, privacy requests, exporter/eraser, who is kept out of wp-admin. Copies the plugin from this repo into the test site first. |
| `dynamics-e2e.sh` | Dynamics (CMP 0.6.0): propose / accept / decline / withdraw / end, who may direct whom, connections, the profile Dynamics card, the 10-pending limit, duplicates, access, export/erase. Empties the dynamics table before and after. |
| `homework-e2e.sh` | Homework (CMP 0.7.0): programs only from the leading side, tasks, member logging (date window, proof types), proof photos (EXIF stripped, private to the pair), lead review, archive when the dynamic ends, access, export/erase. Needs PHP GD. Empties the dynamics and homework tables before and after. |
| `feedback-e2e.sh` | "Need help?" (CMP 0.34.0): the link under `[cmp_account_bar]`, the `[cmp_feedback]` form signed out and in, spam limits, emails with Reply-To, Users → Help requests and replies, export/erase by email, 2-year clean-up. Creates and deletes its own pages and test user. |
| `e2e-photos-e2e.sh` + `e2e-photos.js` | End-to-end encrypted chastity photos (CMP 0.33.0), driven in Chromium with Playwright (`NODE_PATH=/opt/node-tools/node_modules` in the cloud sandbox): key setup, browser encryption and upload, wearer/keyholder decryption, unlock/forget/wrong passphrase, non-recipients, refused plain uploads, share links with the key in the #fragment, download, passphrase change. Creates and removes its own users and lock. |
| `agreements-e2e.sh` | Event agreements (CMP 0.40.0): the seeded mosh pit agreement, Users → Event agreements (Create the page, edit, versions, on/off), the `?cmp_agree=` QR link, the `[cmp_agreement]` page signed out (email look-up, password step, join free with name / date of birth / password, 18+ and tick-box checks, honeypot, timing, 20 look-ups per 10 minutes, sign-ups closed) and signed in (confirm, nonce, date of birth for older accounts, under-18 lock), the 12-hour renewal, rule changes asking again, who agreed and the CSV (formula-safe), export/erase by email, 3-year clean-up. Creates and deletes its own pages and users. |
| `image-report-e2e.sh` | Intimate-image reports (CMP 0.32.0): the public `[cmp_image_report]` form (honeypot, timing, daily limit, signature and statement), team and reporter emails, possible-minor wording, Users → Image reports, closing a report, removing a photo by its link, export by email, 3-year clean-up. Creates and deletes its own page and test user. |
| `chastity-e2e.sh` | Chastity (CMP 0.8.0): starting a lock (self / keyholder only from a dynamic), keyholder time and rules, hidden timer, verification codes and photo privacy, hygiene, releases, ask to unlock, profile badge, dynamic ending (self-lock), emergency unlock, keyholder-proposed locks (CMP 0.24.0: propose, accept, decline, withdraw, dropped when the dynamic ends), export/erase. Needs PHP GD. Empties the lock and dynamics tables before and after. |
| `feed-e2e.sh` | Feed (CMP 0.9.0): posting rules (empty, length, audience, photos, event window), who sees what (members / connections / signed out / not yet members), photo privacy and re-encoding, likes, reports (admin email), admin hide, delete, profile posts, dynamic ending, export/erase. Needs PHP GD. Creates and removes two test events and an administrator "mod". |
| `messages-e2e.sh` | Messages (CMP 0.11.0): requests vs. inbox, the 3-message request limit, accepting, connected members, conversation privacy, requests off, the daily limit, deleting, blocking (messages, profiles, feed, dynamics), reports and the admin screen, export/erase. Creates and removes an administrator "mod". |
| `org-e2e.sh` | Organization & titleholder listings (CEC 1.34.0) and member ↔ group links (CMP 0.20.0): the public form, review (approve/decline/existing group), `/partner/<slug>/` pages, the grid, old-address redirects, member links, export/erase. Switches the test site to pretty permalinks while it runs and restores them. |
| `follows-e2e.sh` | Follow (CMP 0.12.0 + CEC 1.28.0): following, the opt-in Going to card (upcoming published RSVPs only), the calendar label, RSVP and post notifications, the Following feed filter, blocks, export/erase. Creates and removes three test events. |
| `directory-e2e.sh` | Members (CMP 0.13.0): who is listed (not self, opted out, blocked, unverified), only shown answers matched, each filter, sort, profile items linking to a filtered list, the cover on profiles, tabs, the opt-out, export/erase. Re-seeds the starter option lists first. |
| `member-admin-e2e.sh` | Users → Member Dynamics & Locks (CMP 0.26.0): only administrators, reasons required, removing a stuck waiting lock, recording a lock (keyholder must hold the key, no future start, no second running lock), correcting days / start / planned end / end, hidden-timer privacy, ending a lock, lock settings and keyholder (0.27.0), dynamic profile switches, quiet by default (no notifications unless ticked), turning off an add-on, ending a dynamic, deleting a record, notifications and the audit log. |
| `nods-e2e.sh` | Nods (CMP 0.14.0): sending, taking back, the notification and Nods list, mutual nods (both told; messages go to the inbox), pronoun-free wording, the daily limit, blocks, export/erase. |
| `retention-e2e.sh` | Data clean-up (CEC 1.29.0 + CMP 0.15.0): both daily jobs scheduled; old RSVPs/waitlists, submitter emails and edit links, volunteers, event log, audit log, reports and never-verified accounts removed; newer data and protected accounts kept; the overdue-deletion reminder. Runs the jobs directly (no web server needed). |
| `setup-e2e.sh` | Profiles v2 (CMP 0.5.0): starter lists, new field types (height, weight, month, rated kinks), health starting hidden, the six setup steps (one-step saves, resume, skip / later / finish), the home nudge for existing members, and the new profile display. Resets the profile option lists to the starter lists. |
| `dob-e2e.sh` | Date of birth (CMP 0.4.0 + CEC 1.27.1 sign-up hooks): `[cec_register]` refusals and success, existing member asked once, under-18 lock and site-team unlock, calculated age, "a filled-in field starts shown", export/erase. Creates its own `[cec_register]` page and turns on registration. |
| `profile-e2e.sh` | Member profiles: options admin, validation, who-sees-what, photos (upload checks, metadata stripping, permission-checked serving), preferences, export/erasure, sign-in-aware menus and `[cmp_account_bar]`. Starts the test server with 12 MB upload limits; test photos are made with PHP's GD. |
| `mcp-e2e.sh` | COL&B Claude Connector: the MCP server over real HTTP with application passwords (who may connect, the Claude Agent role's reach in core REST, protocol errors, each tool's results and refusals, per-tool capabilities, the call log). Allows application passwords over HTTP with a temporary must-use plugin, removed at the end. |
| `updater-e2e.sh` + `mock-github.php` | COL&B Plugin Updater: 27 checks against a local stand-in for GitHub (tokens, staging vs live channel, install, background auto-update, rejected zips, token never sent to the storage server). Run with `WPTEST` set, after `setup.sh`. The mock's release list expects member plugin releases 0.1.0/0.2.0; update `mock-github.php` if that test data needs to move. |
| `recurrence-e2e.sh` + `recurrence-e2e.php` | Recurring events (CEC 1.45.1) through the wp-admin save hooks with the form post.php sends: a pending monthly series published from the edit screen keeps each date's day, only the series emails subscribers, and changing "Repeat until" regenerates the dates once. Runs in `wp eval-file` (no web server); creates and deletes its own "ZZ Recurrence Series" events. |
| `form-cache-e2e.sh` | Pages with forms (CEC 1.46.1): with a must-use plugin adding the host's `ec-cdn-cache-control` header, every form page (sign-in, sign-up, event and organization submission, guest edit, subscribe, volunteer, meeting portal, an Elementor-only page) sends `no-store` and drops the hint while other pages keep it; signed out, a 2-day-old nonce still signs in, signs up, volunteers, subscribes, requests an edit link, submits and withdraws an event, while honeypots, missing nonces and signed-in nonces are still refused; guest edit links open (plain and pretty permalinks). Creates and deletes its own pages, events and user; restores settings. |
| `snap.php` | `wp eval-file tests/snap.php <dir>` saves the public month calendar's HTML for 12 cases. Run it before and after any change to `CEC_Month_Grid` and `diff -r` the two folders: they must be identical unless the change is meant to alter the markup (then check every difference is intended). |
| `shots.js` | `node tests/shots.js <outdir> <member-page-id>` (Playwright): screenshots of each member-area state and a horizontal-overflow check at 320/375/768/1440 px. Expects users `unv`, `att`, `mem` (password `pass1234`) in the matching states. |

If wordpress.org can't be reached (some sandboxes only allow GitHub), clone WordPress from `https://github.com/WordPress/WordPress.git --branch <latest x.y.z tag>` into `$WPTEST/wordpress` and the SQLite plugin from `https://github.com/WordPress/sqlite-database-integration.git --branch <tag>` (its plugin is in `packages/plugin-sqlite-database-integration`), do the `wp-config.php` / `core install` steps from `setup.sh` by hand, then run `setup.sh` as usual.

The test site runs on `http://localhost:8899` via `php -S 127.0.0.1:8899 -t $WPTEST/wordpress` (e2e.sh starts and stops it).

## Running the kit on a Mac

The scripts assume Linux (GNU) tools. On macOS, two differences break them: `sed -i "expr" file` (BSD sed needs `sed -i '' ...`) in `setup.sh`, and `wc -l` padding its count with spaces, which fails the `[ "$(wc -l < file)" = 1 ]` checks. Without changing the scripts, put two small wrappers ahead of the system ones on `PATH` for the test run:

```bash
mkdir -p /tmp/gnu-shim
printf '#!/bin/bash\nif [ "$1" = "-i" ]; then shift; exec /usr/bin/sed -i "" "$@"; fi\nexec /usr/bin/sed "$@"\n' > /tmp/gnu-shim/sed
printf '#!/bin/bash\n/usr/bin/wc "$@" | sed -E "s/^[[:space:]]+//"\n' > /tmp/gnu-shim/wc
chmod +x /tmp/gnu-shim/*; export PATH=/tmp/gnu-shim:$PATH
```

PHP 8.1+ with `pdo_sqlite` is needed; a standalone build such as static-php-cli's `php-8.4.x-cli-macos-aarch64` works without Homebrew.
