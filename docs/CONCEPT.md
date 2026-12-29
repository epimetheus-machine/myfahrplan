# myFahrplan – Concept

myFahrplan is a personal schedule planner for **conference visitors**. It imports
conference schedules in the formats produced by [frab](https://github.com/frab/frab),
[pretalx](https://pretalx.com/) and Pentabarf, as well as iCalendar files (e.g. from Indico), and lets people mark talks, follow speakers across
events, write notes, share their plans with groups and subscribe to their plan as a
calendar.

It is **not** a tool for organizers or speakers: speakers are data from the schedule
imports and never interact with the tool.

- License: AGPL-3.0
- Status: concept, version 3

---

## 1. Goals and non-goals

**Goals (v1)**

- Plan your visit to several conferences on one instance.
- Mark talks with an interest level, take private notes, tag talks.
- Follow speakers across events and get told when they appear at a new event.
- Share plans and comments within admin-managed groups.
- Subscribe to your plan as an iCal feed; get notified when talks change.
- Easy to self-host with Docker.

**Non-goals (for now)**

- Public comments, public profiles, posting to Mastodon.
- Speaker or organizer features (claiming profiles, statistics for organizers).
- Merging several schedules into one conference.
- Federation between instances (planned for a later phase, see section 9).

---

## 2. Conferences and schedule import

- **Only the instance admin adds conferences.** A conference is global state shared by
  all users of the instance.
- **One conference has exactly one schedule URL.**
- Supported formats, detected from the content:
  - frab `schedule.xml` (structure of the c3voc `schedule.xml.xsd`)
  - c3voc `schedule.json` (structure of the c3voc JSON schema)
  - iCalendar with one event per talk, e.g. Indico's `event.ics?scope=contribution`.
    It has no conference title, tracks or speaker IDs: the title falls back to the
    URL, the time zone to the one set for the conference, and speakers are read
    from Indico's "Speakers:" line in the description.

  Real exports often deviate a little from the schemas, so they are read leniently
  rather than validated: a talk that cannot be read (no title, no start time) is
  skipped with a warning in the import log; a talk without a `guid` gets one derived
  from the conference acronym and its id.
- The schedule is **re-imported periodically** (interval per conference) and can be
  re-imported manually by the admin. HTTP `ETag`/`Last-Modified` are honoured, so an
  unchanged schedule costs one conditional request.

### Identity

| Thing | Identity |
|---|---|
| Talk | frab `guid` (UUID, globally unique and stable between imports) |
| Room | name (plus `guid` if present) within the conference |
| Person (per conference) | person `guid` if present, else source `id` within the conference |

### Change detection

Each import is compared against the current state, talk by talk:

- **New talk** → created.
- **Changed talk** (time, duration, room, title, persons, …) → updated, the talk's
  `sequence` is increased, a change record is stored.
- **Talk missing from the schedule** → kept, marked `cancelled` (never deleted, so marks,
  comments and calendar entries stay consistent).
- **Cancelled talk reappears** → reactivated.
- **Schedule without any talks** → the import fails and nothing is cancelled: that is
  almost always a broken export.

Change records are not written for the first import of a conference.

Changes to talks that a user has marked produce a notification (section 6) and update
the user's iCal feed.

### Speakers across events

Person IDs in frab and pretalx are only meaningful within one source, so speakers are
modeled in two layers:

- `ConferencePerson`: one record per person per conference, exactly as imported.
- `SpeakerIdentity`: the person across conferences. Each `ConferencePerson` links to at
  most one identity.

Linking, in order of confidence:

1. Same person `guid` → linked automatically.
2. Same source instance and same person ID → linked automatically.
3. Same normalized name → **suggestion only**; the admin confirms or rejects it.

A wrong merge is worse than a missed one, so name matches are never applied
automatically. When a new conference is imported and one of its persons is linked to a
`SpeakerIdentity` that users have favorited, those users are notified:
"*X speaks at Conference Y: ‹talk›*".

### Time zones

Times are stored as UTC (`timestamptz`), each conference keeps its time zone, and times
are shown in the conference's time zone.

---

## 3. Users, invitations and groups

- **Registration** is configurable per instance: `invite` (default), `open` or `closed`.
- **Invitations** are created by the admin as single-use links with an expiry date. An
  invitation can add the new user to one or more groups right away.
- **Groups** are created and managed **only by the admin**. A user can be a member of
  several groups. Each group is for an explicit list of conferences (people who go to
  one event together are not necessarily the same at the next). Members of a group see
  each other's shared marks and comments only at those conferences. New conferences are
  not added to any group automatically; the admin can pick groups when adding one.
- Groups exist only on this instance (no synchronization).
- Roles: `ROLE_USER`, `ROLE_ADMIN`.
- **E-mail addresses** are confirmed with a link after registration (when the instance
  sends e-mails). E-mail notifications only go to confirmed addresses. Accounts an admin
  creates count as confirmed.
- **Password reset** by e-mail link, valid for an hour. The links for both are signed
  (HMAC over the user's ID, the expiry and, for the reset, the password hash), so nothing
  is stored and a reset link stops working once the password changed.

---

## 4. What users can do

| Action | Applies to | Values | Visibility |
|---|---|---|---|
| Interest level ("mark") | Talk | `maybe` · `attending` · `watch_later` | `private` or `groups` (chosen per mark, user-wide default) |
| Comment | Talk | free text (Markdown subset) | `private` or `groups` |
| Tag | Talk | free text | always private |
| Favorite | Speaker identity | on/off | always private |

- `groups` means: visible to the members of the user's groups **for the talk's
  conference**. Whether a mark is visible is decided when it is read, so adding or
  removing a conference from a group takes effect right away.
- On each talk, a user sees which members of their groups have marked it (and how), plus
  the comments shared with them.
- Per conference, a user sees their own plan (timeline and list view) and can filter the
  schedule by interest level, tag, track, room and day.
- Talks whose speakers the user has favorited are highlighted.

---

## 5. Calendar and schedule export

- **iCal feed** per user, under a secret URL that the user can rotate at any time:
  `/ical/{token}/plan.ics?level=attending,maybe&conference=…`
  - `UID` = talk `guid`, so calendar apps update entries instead of duplicating them.
  - `SEQUENCE` = the talk's sequence, increased on every change.
  - Cancelled talks are kept in the feed with `STATUS:CANCELLED`.
  - Optional reminders (`VALARM`).
- **Personal `schedule.xml`**: the user's plan as a frab-compatible schedule that
  schedule apps such as Giggity can load (same secret token).
- **Data export** of everything a user has stored, as JSON.

---

## 6. Notifications

Events that produce notifications:

- A marked talk changed (time, room, …) or was cancelled.
- A favorited speaker appears in a newly imported conference.
- Added to a group.

Channels:

- **In-app**: always on.
- **E-mail** and **ntfy**: opt-in; users choose per event type which channels they
  want. ntfy messages go to a topic URL of the user's choice (any public HTTPS ntfy
  server), with an optional access token.

Delivery runs in the worker. A new or changed notification queues a delivery for its
user that waits about a minute, so several changes from one import arrive as one e-mail
(and as one ntfy summary when there are more than three). Each notification is delivered
once, and again if it changes while unread; notifications already read in the app, or
older than a day, are not sent. A failed delivery is logged and not retried.

The channels use a small interface of their own rather than Symfony Notifier: its
channel policy decides by importance, not per user and event type, and its ntfy
transport is configured with one fixed DSN, while here every user has their own topic.

---

## 7. Data model (sketch)

All primary keys are UUIDs (v7), which keeps IDs stable and non-guessable, and maps
cleanly to ActivityPub object IDs later.

```
User ──< GroupMembership >── Group >──< Conference   (the group's conferences)
 │
 ├──< Invitation (created_by / used_by) >── Group (many-to-many)
 ├──< TalkMark      (user, talk, level, visibility)            unique(user, talk)
 ├──< TalkComment   (user, talk, body, visibility)
 ├──< TalkTag       (user, talk, label)                        unique(user, talk, label)
 ├──< SpeakerFavorite (user, speaker_identity)                 unique
 ├──< HiddenRoom    (user, room)                               unique(user, room)
 ├──< Notification  (user, type, payload json, read_at, delivered_at)
 └──1 NotificationSettings  (channel → event types, ntfy URL and token)

Conference ──< ScheduleImport (status, etag, version, hash, changes json, error)
 ├──< Room
 ├──< ConferencePerson ──> SpeakerIdentity (nullable)
 └──< Talk (guid unique per conference, room, start, duration, state, sequence)
        ├──< TalkPerson >── ConferencePerson   (role: speaker, moderator, …)
        └──< TalkChange (import, fields json)

SpeakerMatchSuggestion (conference_person, speaker_identity, reason, status)
```

Key fields:

- **User**: email (and when it was confirmed), display name, password hash, roles, locale, time zone, iCal token
  (stored hashed), default mark visibility.
- **Conference**: slug, title, acronym, schedule URL, c3nav URL, time zone, start/end date,
  refresh interval, active flag, last import. The format is detected from the content on
  every import and stored with the `ScheduleImport`.
- **Talk**: guid, source id, slug, title, subtitle, abstract, description, track, type,
  language, start, duration, room, URL, state (`scheduled`/`cancelled`), sequence.
  Changes are detected by comparing the talk's fields before and after an import.

---

## 8. Architecture and stack

| Layer | Choice |
|---|---|
| Language / framework | PHP 8.4, Symfony 8 (currently 8.2; following the minor releases up to the 8.4 LTS) |
| Web server / runtime | FrankenPHP (Caddy, automatic HTTPS, worker mode) |
| Database | PostgreSQL, Doctrine ORM, Doctrine Migrations |
| Background work | Symfony Messenger (Doctrine transport) and Symfony Scheduler, in a separate worker container |
| Templates | Twig, server-rendered |
| i18n | Symfony Translation (ICU message format). UI in English; every string goes through translation keys from day one |
| Frontend assets | AssetMapper (no Node, no bundler). All third-party assets are vendored into the repository |
| CSS / JS | Bootstrap 6 (alpha), `system-ui` font stack, no web fonts, no CDNs |
| Icons | Lucide, stored locally as SVG, rendered via `symfony/ux-icons` |
| Interactivity | htmx where needed; no SPA |
| iCal | `sabre/vobject` |
| Quality | PHPUnit, PHPStan, PHP-CS-Fixer, GitHub Actions |
| Deployment | Docker Compose: `php` (FrankenPHP), `worker`, `database` (PostgreSQL) |

Security baseline:

- Strict Content Security Policy (no inline scripts, no external origins).
- CSRF protection on all forms; login rate limiting.
- Passwords hashed with Symfony's `auto` hasher (Argon2id/bcrypt).
- Invitation and iCal tokens are random (≥ 256 bit) and stored hashed.
- No tracking, no third-party requests from the browser.

Design rules for later phases:

- Server endpoints return HTML and, where useful, JSON with `ETag`, so an offline PWA can
  be added without changing the backend.
- Visibility is an explicit field everywhere, so it can be mapped to ActivityPub
  addressing later.

---

## 9. Later phases

### PWA / offline

Conference Wi-Fi is unreliable: cache the schedule and the user's plan in a service
worker, allow marking offline and sync when online again.

### More ideas

- Overlap warning when two `attending` talks overlap.
- Recordings: media.ccc.de uses the frab `guid`, so users can be notified when a
  `watch_later` talk (or one they missed because of an overlap) is published.
- "3 people from your groups attend this talk."
- Year in review: the talks you attended.

### ActivityPub federation

Goal: connect users across myFahrplan instances (no Mastodon posting).

- Each user is an actor (`Person`, discoverable via WebFinger).
- Connections are `Follow`s that need approval.
- Talks are AS `Event` objects identified by `urn:uuid:<guid>` and carrying a summary
  (title, start, duration, room, conference) so remote instances can show them without
  importing the conference.
- `attending` → `Accept`, `maybe` → `TentativeAccept`, `watch_later` → custom type in
  our own JSON-LD namespace, removing a mark → `Undo`.
- Comments shared with connections → `Note` with `inReplyTo` the talk.
- HTTP Signatures, authorized fetch, instance and user blocks.

Groups stay local; the federation design will decide whether they map to AS `Group`
actors.

---

## 10. Roadmap

1. **Skeleton** – Symfony, Docker, PostgreSQL, worker, layout, CI.
2. **MVP** – accounts and invitations, admin: conferences and import, schedule views,
   marks, private comments and tags, iCal feed.
3. **Groups** – groups and shared visibility, speaker identities and favorites,
   change and speaker notifications (in-app).
4. **Notifications** – e-mail and ntfy channels.
5. **PWA** – offline support, overlap warnings.
6. **Federation** – ActivityPub.
