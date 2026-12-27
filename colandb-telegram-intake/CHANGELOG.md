# Changelog — COL&B Telegram Event Intake

Versions follow semver: PATCH = fixes, MINOR = features.

## 0.12.0

**Date-order roundups get a heading for each day** (owner, 2026-12-27, describing the Columbus roundup he pictured: "**Thu, Dec 31** / 8:00 pm Event Name/Location / 9:00 pm Event Name/Location").

- A feed set to "By date" now lists each day under its own bold heading ("**Thu, Dec 31**"). Under it, each event's line is the time, the linked title and the place: "8:00 pm  *Title* — Venue". The town still follows the venue outside the feed's own city, and online events say "Online". The lines no longer repeat the day or start with a bullet.
- A long week split across posts repeats the day's heading at the top of the next post.
- "By city, then date" (Ohio Regional) is unchanged.

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 65/65. The date-order checks were rewritten for day headings and the new line, and a new check covers a split date-order week.

## 0.11.1

**Fix: a blank line under the dates in a date-order roundup.** The 0.10.0 date-order list started on the line right under the week's dates. The by-city list gets a blank line there from its first city heading, so the date-order list looked cramped next to it. Found when checking the updated Columbus roundup in the channel on 2026-12-27.

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 64/64. The date-order check now also checks the blank line.

## 0.11.0

**A roundup already in a channel can be updated in place** (owner, 2026-12-27, after the Columbus roundup was switched to date order: "Can you edit the post you just made to reflect that?").

- New "Update the post" button for each feed in the roundup table on the Post to Telegram tab. The bot rewrites its own post (Telegram's editMessageText) with the next 7 days' events and the feed's current settings. Nobody gets a new post or notification.
- "Send a sample roundup" now remembers the post number(s) it made for each feed, and the box next to the button is filled in with them. Any other roundup post can be updated by pasting its t.me link or number.
- If the roundup now needs more or fewer posts than were given, it isn't changed: editing can't add or remove a post. A post that already matches counts as done.
- New file `class-cti-announce-roundup-edit.php`. Bots can only edit their own posts, so this works only on posts this bot made.
- Not covered: the Columbus sample sent on 2026-12-27 before this version was installed wasn't remembered, so its number has to be entered by hand.

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 64/64. The new checks cover the remembered number, reading links, the edit call (same chat and number, HTML, previews off, no new post), "not modified", a missing post, a wrong post count, no number, and the tab's form. Also `tests/telegram-announce-e2e.sh` 67/67 and `tests/telegram-intake-e2e.sh` 109/109; the fake Telegram now answers editMessageText.

## 0.10.0

**Each channel's roundup can be listed by city or by date** (owner, 2026-12-27, after seeing both roundups: "The columbus one can be sorted by date. since it's all in the same city but the regional one should be by city then date").

- New "Roundup order" choice for each feed on the Post to Telegram tab: "By city, then date" (as in 0.9.0) or "By date".
- "By date" lists every event of the week in one list in date and time order, with no city headings. Each line names the town after the venue ("— Bexley Bar, Bexley"), except for the feed's own city, so a Columbus list only names the suburbs. Online events say "— Online".
- Feeds saved before 0.10.0 keep listing by city until the choice is changed. On the live site the Columbus feed is set to "By date" after install; Ohio Regional stays "By city, then date".

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 55/55 (new checks: date order, the town after the venue, the setting's default, saving it per feed and the tab's choice) and `tests/telegram-announce-e2e.sh` 67/67.

## 0.9.0

**The weekly roundup is sorted by city, then date** (owner, 2026-12-27, after the first regional roundup: "I feel like it should be sorted by city and then date").

- Events are now grouped under a heading for each city ("📍 Cleveland"), with cities in A–Z order. Online events come next, then any event with no city. Within a city, events are listed by date and time.
- Each line reads "• **Tue, Dec 29 · 7:00 pm** *Title* — Venue". The city is in the heading, so the line no longer repeats it. The venue is left off when there's no saved venue, as before.
- A week split across several posts repeats the city heading at the top of the next post.

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 49/49. New and updated checks cover the city order (A–Z, cities that differ only in capitals grouped together, then Online, then no city), date order within a city, the new line format and the repeated heading when a week is split.

## 0.8.0

**A support line at the end of every weekly roundup** (owner, 2026-12-27: "Can we make sure to add a line of if you need assistance or help with mental or family issues and direct to the mental health page? I feel like that wording is wrong but it should be on the bottom of the weekly roundup.").

- The last line of each roundup now reads: "💜 Going through a hard time with your mental health, family or anything else? You are not alone. *Find support and crisis lines*". The link goes to the site's mental health support page (`/mental-health-support/`, the page with each city's crisis and support lines).
- Both the text and the link can be changed on the Post to Telegram tab, under the roundup day and time. If the text is emptied, the line is left out. If no link is set and the page isn't published, the line is left out as well, so it never points nowhere.
- In a week split into several posts, the line appears only once, at the very end, after the calendar link.

**A channel can be both read for events and posted to** (owner, 2026-12-27, chose the CCP PAH event channel @ccpchannel, already on the approved list, for Columbus events: "that will be fr Columbus based events and the bot should send those there", and "that's important otherwise it'll create a cycle").

- **The bot never reads its own posts back in.** A message whose text has the site's own "Full details on colandb.com" (an event post) or "Full calendar on colandb.com" (a roundup) is skipped on arrival (`filtered_own_post`), in channels and groups. A host's own posts in that channel are still read as before.
- **An event is not posted back into the channel it came from.** If an event was read from a post in a feed's channel, that feed skips it, with the reason "came from a post in this same Telegram channel" on the tab, because the host already announced it there. It still goes to the other feeds and is still listed in the weekly roundup. A feed given as `@username` is matched by asking Telegram for the channel's number (`getChat`, remembered for a day).
- New file `class-cti-announce-source.php`. `class-cti-receiver.php` and `class-cti-announce-sender.php` each gained one check.

**Verified** in the local WordPress kit: `tests/telegram-roundup-e2e.sh` 48/48. New checks cover the default line and link, its place at the end, changing and escaping the text, emptying it, and the feeds staying unchanged when saved. `tests/telegram-announce-e2e.sh` 67/67. Its new checks cover the bot's own posts in a channel it reads not being read back in while a host's post still is, and an event from a channel's post not being posted back there, by @username or number, while it still goes to other feeds. Regression: `tests/telegram-intake-e2e.sh` 109/109.

## 0.7.0

**A weekly roundup of the coming week's events** (owner, 2026-12-27: "how do we handle events that have already been posted? Do we have a once a week post for events for the coming week?", then chose "Weekly roundup post"; and "when events get added after the roundup they'll be posted to the channel as well?" Yes: new events still get their own post).

- **When:** once a week, **Tuesday at 9:00 am** by default (after the Tuesday event search, matching the weekly Instagram post). Day and time are settings on the Post to Telegram tab. It lists the events starting from then until the day before the next roundup (Tuesday through Monday).
- **Where:** each feed that is on and has the new **Weekly roundup** box ticked (on by default, also for feeds saved before 0.7.0). Same group, topic and places as the feed's new-event posts.
- **What:** "🗓 *Columbus* events this week" and the dates, then the events by day: time (or "All day"), the title linked to its page, and the venue and city. It ends with a link to the calendar (new per-feed **Roundup links to**, for example the city's events page; empty means the events calendar) and "New events are posted here as they are added." Text only, link previews off. A busy week is split into several posts under Telegram's 4,096 characters, never mid-line; later posts say "(continued)" and repeat the day.
- **Left out:** events in other places, online events (for feeds with a place), cancelled events, events with "Don't post this event to Telegram", unpublished ones, and events already started. Each date of a series is listed on its own day.
- **Once a week per feed** (option `cti_roundup_state`). A roundup more than 12 hours late is skipped, so installing or turning a feed on mid-week doesn't post a stale one. A week with no events posts nothing (logged). Telegram outages are retried every 15 minutes, 4 tries, carrying on from the part that failed; a permanent error emails the site admin once per 6 hours and shows on the tab.
- **On time without WP-Cron** (off on the live site): at the end of any request, one autoloaded number (`cti_roundup_next`) says when a roundup is next due; once it has passed the site calls itself (`/colandb-intake/v1/roundup`, its own HMAC key) and that call posts. WP-Cron is the backup.
- **Admin:** a "Weekly roundup" section on the Post to Telegram tab shows when it posts next, each feed's last roundup and result, and **Send a sample roundup** (posts the next 7 days now; doesn't count as the week's). Log entries `announce_roundup_sent`, `_empty`, `_failed`.
- Separate files: `class-cti-announce-roundup.php` (when and what to post), `-roundup-format.php` (the post), `-roundup-trigger.php` (starting it on time). `class-cti-announce-config.php` gained the settings, `class-cti-announce-admin.php` the section, `class-cti-notify.php` the failure email.
- Needs Community Events Calendar 1.70.0 (`cec_get_public_event_ids_between()`); with an older calendar the tab says so and no roundup is posted.

**Verified** in the local WordPress kit against a fake Telegram: new `tests/telegram-roundup-e2e.sh` 43/43 (settings and older saved feeds, the weekly time including a clock change, 12-hour limit, the post's order, lines, escaping and link, everything left out, once a week, empty week, chat not found with the admin email, outage retries then Failed, then posted once Telegram answers, splitting 90 events, the sample button, the tab, and starting on its own from a page visit over real HTTP with WP-Cron off). Regression: `tests/telegram-announce-e2e.sh` 62/62, `tests/telegram-intake-e2e.sh` 109/109. Not yet run against real Telegram: the first check is "Send a sample roundup" after install.

## 0.6.0

**Each new event is its own Telegram post, with its flyer and the details in the Event Board template's order** (owner, 2026-12-27, after the first test post: "It should post the flyer and all the pertinent details along with a link to the colandb.com post", and "Much like the template we used for CLC we should post the details in a consistent format that's easy to follow. So, Poster/Image or Logo of the host (Flyer should be the default), then the event details, then the link to the event").

- **Picture first:** the event's flyer (its picture on the calendar); with none, the linked host organization's logo; with neither, a text post with a preview of the event page. If Telegram can't fetch the picture, the text post goes out and the row notes it.
- **Then the details**, labelled as in the pinned "How to post an event" template: title, Date, Time, Venue, Address, Host, Price, Tickets or info, About (shortened so a caption stays within Telegram's 1,024 characters). No Venue line when there's no saved venue (the calendar would only repeat the address).
- **Then the link** to the event's page on colandb.com.
- **One post per event**, in date order, 3 seconds apart (filter `cti_announce_gap`), instead of one combined list. The wait before posting still applies. A Telegram outage stops the rest of the batch until the retry; a permanent error on one event doesn't stop the others.
- **"Try it with a real event"** on the Post to Telegram tab: sends a published event's post to a feed without recording it, so the event still posts normally later. Logged.
- Needs Community Events Calendar 1.69.0 for the summary, ticket link, address, host and host logo (older versions: those lines are left out).

**Verified** in the local WordPress kit against a fake Telegram: `tests/telegram-announce-e2e.sh` 62/62 (new: photo posts with the flyer, the logo fallback, text fallback when the picture can't be fetched, template order and labels, caption length, several-day and late-night dates, all-day and varies times, online events, no repeated venue, the sample button). Regression: `tests/telegram-intake-e2e.sh` 109/109.

## 0.5.0

**Posts newly published events to Telegram, by area** (owner, 2026-12-27: "Is there a way for the bot to post into a telegram channel when a corresponding event is available and added to the website?", "We would want a way to configure it to post just events for columbus to start", and "a regional events option as well that excludes columbus but posts the rest of ohio").

- **New tab: Events → Telegram Intake → Post to Telegram.** A table of feeds, each a group (with optional topic) or channel and the events it takes: state, "only these cities", "leave out these cities". It starts with **Columbus** (Ohio, only Columbus) and **Rest of Ohio** (Ohio, not Columbus), both **off**, pointing at the COL&B Event Board with no topic yet. Rows can be added, changed or emptied to remove them. **Send a test post** checks a destination.
- **When:** an event is queued when it goes live (`cec_event_went_live`, Community Events Calendar 1.68.0): published, never pending or in review; a series once, not each date. Events published with "Don't email subscribers" **are** posted: that choice is about email, and many events are added that way (review of this PR). Online events have no place, so only a feed with no state or cities takes them.
- **Per event: "Don't post this event to Telegram"** box on the event edit screen (`class-cti-announce-event-box.php`, meta `_cti_no_telegram`), also the REST field `cti_no_telegram` on `/wp/v2/cec_event`. Read on the publishing click itself (WordPress publishes before it saves boxes and REST fields) and again just before posting, so ticking it after publishing still stops the post.
- **Once only:** a row per feed and event in the new `{prefix}cti_announcements` table (database version 2) means an event is never posted twice to a feed, even after edits or being published again.
- **Together:** posting waits until no new event has been published for 2 minutes (setting; at most 15 minutes from the first), so events published together go out as one post, in date order. One event: title (linked), date and time, place, admission, and a link preview of its page. Several: a list with title, date and place, split under Telegram's 4,096-character limit.
- **Checked again** just before posting; unpublished, cancelled, finished or moved events are left out, with the reason.
- **Right away** although WP-Cron is off on the live site: the site calls itself (`/colandb-intake/v1/announce`, its own HMAC key) after a publish; WP-Cron is the backup.
- **Error log:** the tab lists every post, skip and failure, and a log of `announce_*` entries. Telegram outages are retried (5 tries); a permanent error marks the row Failed, emails the site admin (at most once per 6 hours per problem) and offers **Post again**.
- Separate files per job: `class-cti-announce-config.php`, `-match`, `-queue`, `-format`, `-sender`, `-runner`, `-admin`, `-event-box`. `class-cti-admin.php` only gained the tab; `class-cti-install.php` the table; `class-cti-notify.php` the failure email.
- Nothing posts until a feed is turned on in the tab. The intake's dry-run setting does not affect posting.

**Verified** in the local WordPress kit against a fake Telegram: `tests/telegram-announce-e2e.sh` 51/51, including the self-call over real HTTP with WP-Cron off (published through the REST API, posted on its own a few seconds later). Regression: `tests/telegram-intake-e2e.sh` 109/109. Not run against real Telegram: the first real check is "Send a test post" after install.

## 0.4.0

**Events are linked to saved venues, and new venues are created** (owner, 2026-11-03: "It should if they're present and if it doesn't exist check for it and then create it").

- **Linking.** When an in-person or hybrid event is submitted, its venue is looked up among the site's saved venues with `cec_intake_find_venue()` (Community Events Calendar 1.48.0). Matches are by name (allowing "The", "Saloon", "Bar" and so on) or by street address; a different city rules a match out. The event is linked, so it shows "Venue — City, State" with the venue's address and map, and the note says "Linked to the saved venue … (same name)".
- **Creating.** If there's no match, a new venue is created from the post (name, address, city, state, country) and linked. The note says "New venue … was created from this post. Check its address under Events → Venues", and the log records it. A name already in use in another city becomes "Name (City)".
- **Not linked or created:**
  - online events;
  - an uncertain venue name (noted);
  - two equally likely venues (noted);
  - dry run, and entries waiting in the review queue. Editors' "Create pending event" does link venues.
- **Edits.** A source edit that changes the venue of a still-pending event links the new venue, unless an editor has already picked a different one (noted instead).
- Without Community Events Calendar 1.48.0, the typed-in venue text is kept, as before.

**Verified** in the local WordPress kit: `tests/telegram-intake-e2e.sh` 109/109. The 9 new venue checks:
- a new venue created with its address and city;
- "The Leather Stallion" linked to the saved "Leather Stallion Saloon";
- a different name at the same street address linked;
- the same name in another city made a new "(City)" venue;
- a later post at a created venue reuses it;
- a venue change in an edit relinks;
- online events get none, and dry run creates none.

## 0.3.2

**Posts are processed as soon as they arrive** (owner, 2026-11-03: "Yes", to making the bot independent of the site's background timer). On colandb.com, WP-Cron is switched off (`DISABLE_WP_CRON`) and the host's server cron had stopped: every scheduled job was over an hour late, so new posts waited in the queue.

- After the webhook stores a new or edited post, the site calls itself (`POST /wp-json/colandb-intake/v1/run`, without waiting for the answer). That call waits out the album wait (90 seconds) and then processes the queue. Posts that arrive meanwhile are picked up in up to 4 rounds; only one such call waits at a time.
- The internal call needs a key derived from the webhook secret (`X-CTI-Run-Key`, an HMAC; never stored) and only starts processing.
- WP-Cron stays as the backup, and still handles timed retries.
- Filter `cti_process_on_arrival` (default true) turns this off.

**Verified** in the local WordPress kit with WP-Cron off: `tests/telegram-intake-e2e.sh` 100/100. The 3 new checks:
- a new post is processed within seconds;
- so is the next one;
- the run address refuses calls without the key.

## 0.3.1

**Fix: the real Claude API refused the reading request** (found on colandb.com, 2026-11-03, with the first real test post: "Claude API 400: The compiled grammar is too large"). The strict structured-output schema (26 fields, each with value, confidence, evidence and source) is too large for the API to compile. The test kit's fake Claude didn't check this.

- **Reply format.** The same JSON layout is now described in the instructions, and the reply is checked here: it's read even if wrapped in a sentence or code fences, and `CTI_Extractors::clean()` still coerces every field. Unreadable output goes to an editor as before.
- **Checked against the real API** on colandb.com, read-only, with the owner's test post (a text message and a separate flyer): it found 4 events with dates, times, venue, organizer, evidence and confidence, and left the unstated price as "not posted". About 40 seconds and $0.14 for that post.
- **A flyer and its text sent as two messages** (a photo with no caption, then the text, or the other way round) by the same sender, in the same chat and topic, within 90 seconds, are now processed as one post, like an album. To match them, a salted hash of the sender is kept for 5 minutes in a transient; the sender's Telegram ID is never stored. The wait before processing a new post went from 45 to 90 seconds to allow for this.
- Removed a PHP 8.5 deprecation notice (`finfo_close()`).

**Verified** in the local WordPress kit: `tests/telegram-intake-e2e.sh` 97/97. The 7 new checks:
- the request carries no schema;
- a fenced reply is read;
- a flyer after its text, and text after its flyer, are joined;
- someone else's photo and the same member in another topic are not joined;
- the joined post is read once, with its flyer.

## 0.3.0

**Groups and their topics** (owner, 2026-11-03: the events are posted by members of a Telegram group, in topics set aside for events: `t.me/c/3923571403/129`, `/275`, `/573`).

- **Group messages are read as well as channel posts**, only from groups on the allowlist. The bot now asks Telegram for `message` and `edited_message` updates too. Private chats with the bot are still never read.
- **Topics.** `| topics: 129, 275, 573` on a group's line reads only those topics. Messages in other topics, or in General, are skipped and **not stored**. Only the topic number is remembered (last 20), so an administrator can check which is which. This keeps ordinary chat out.
- **`| admins`** (optional) reads only messages from the group's administrators or sent as the group. The admin list is asked of Telegram at most once an hour. Not used for COL&B's group, where members post the events.
- **Always skipped:** service messages (joins, pins), messages from other bots, and a group message presented as a channel post.
- **No member data:** the sender's name, username and ID are never stored. A group post's link points at the topic message (`t.me/c/<group>/<topic>/<message>`).
- Settings explains the group format and lists skipped topics. Recently ignored chats show their type and topic. `cti_diagnostics()` adds `skipped_topics`.

**After installing:**
- reconnect the webhook so Telegram sends group messages;
- in @BotFather, allow the bot in groups (`/setjoingroups` → Enable) and turn off privacy mode (`/setprivacy` → Disable). Otherwise a bot that isn't an admin only sees commands.

**Verified** in the local WordPress kit: `tests/telegram-intake-e2e.sh` 90/90. The 17 new checks:
- topic messages kept, other topics, General, service and bot messages skipped and not stored;
- member details never stored;
- edits handled;
- admins-only groups, including messages sent as the group;
- unlisted groups listed with their type;
- the allowlist format reads back the same.

## 0.2.0

**Secrets can be pasted in Settings, and one call reports the bot's health** (owner, 2026-11-03: "Do settings boxes and fill them on this initial setup"; "I need you to be able to control and troubleshoot the bot").

- **Secrets boxes.**
  - Settings now has boxes for the **Telegram bot token** and the **Claude API key**. A saved value is never shown again: the page says "Saved ✓", and a new paste replaces it. **Remove** clears it.
  - A value that doesn't look right (a token not shaped like `123456789:AAE…`, a key not starting `sk-ant-`) is refused with a clear message.
  - Stored in the `cti_secrets` option, not autoloaded.
  - wp-config.php constants and environment variables still win; Settings then shows "Set in wp-config.php".
- **Webhook secret made automatically.** It's created when the plugin is activated, or on first connect: 64 random characters, made once. Nobody has to type it.
- **`cti_diagnostics()`** (and `wp colandb-intake diagnose`) reports, read-only:
  - the plugin and calendar versions;
  - where each secret comes from (never the value);
  - the settings;
  - what Telegram says about the bot and webhook: address, pending updates, last delivery error;
  - queue counts, the last 10 problems and log entries, and ignored channels.

  This is what a Claude session uses through the site connection to troubleshoot without ever seeing the token.
- The Connection tab shows where each secret comes from.

**Verified** in the local WordPress kit: `tests/telegram-intake-e2e.sh` 73/73. The 10 new checks:
- missing secrets reported;
- webhook secret made once, not autoloaded;
- a wrong token refused;
- token and key saved and used, an empty box keeping the saved value, Remove clearing it;
- the Settings page and diagnostics never containing a value;
- wp-config and environment values winning over Settings.

## 0.1.0

**First version** (owner, 2026-11-03: "a Telegram-to-calendar event intake bot … monitor a specific, administrator-approved list of Telegram channels … submit the results to the COL&B WordPress event calendar for editorial review. Do not publish events publicly without human approval.").

- **Receiving.**
  - An HTTPS webhook (`/wp-json/colandb-intake/v1/telegram`) that requires Telegram's secret-token header, records each update ID once, and keeps only posts from allowlisted channels.
  - Only `channel_post` and `edited_channel_post` updates are used. No user data is stored.
  - Albums are processed as one post.
  - Long polling through WP-CLI, for local development only.
- **Reading.** A replaceable reader (`cti_extractors` filter):
  - **Claude** reads the post text and flyer images through structured output (`claude-opus-5-5`, medium effort, server-side refusal fallback on, raw HTTP because these plugins ship without Composer dependencies). Post text is passed as untrusted data.
  - A **text-pattern** reader works without any outside service.
  - Images are checked by their actual bytes and size before reading.
- **Calendar rules** (`CTI_Normalizer`):
  - only the calendar's own values and existing Event Types;
  - "free" only with explicit wording; no made-up links; no guessed times or timezones; missing years flagged;
  - multi-day events kept as one event;
  - each field keeps its evidence, confidence and source (text or image), and uncertain fields are listed for the editor.
- **Submitting.** Through Community Events Calendar 1.47.0's intake API: **pending only**. Missing or uncertain titles or dates, and past dates, stay in the intake queue ("Needs details").
- **Duplicates.** Scored against every calendar event (published, pending, rejected, past, cancelled) and open intake entries:
  - link, flyer, text, date, title, venue and organizer signals, each documented in the README;
  - a title alone never matches, and another date of a recurring event is a new event;
  - checked under a lock so simultaneous posts can't both go through;
  - an editor links (another source on the same event, nothing overwritten), confirms a separate event, or dismisses.
- **Edits.** Unapproved events are updated except fields an editor has changed (noted). Published or reviewed events are never changed; an editor gets a review item with the differences.
- **Flyers** become the event image by default (owner, 2026-11-03: "Flyers always be used"). A channel can be marked "no".
- **Reliability.** Retries with back-off, failures kept and listed, admin alerts (at most once per 6 hours per problem), hourly submission limit, dry-run mode (on by default), one digest email per run to the editors.
- **Screens and tools.** Events → Telegram Intake (review queue with evidence, decisions, settings, connection) and `wp colandb-intake` commands.

**Verified** in the local WordPress kit:
- `tests/telegram-intake-e2e.sh`: 63/63 checks against a fake Telegram Bot API and a fake Claude API (`tests/mock-intake.php`), with Community Events Calendar 1.47.0;
- calendar regression suites: import 30, ends 18, series 13, recurrence 5, form-cache 36.

**Not yet tried:** a real bot, real channels or the real Claude API (see `TEST_PLAN.md`).
