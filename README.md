# myFahrplan

This is a [frab](https://github.com/frab/frab), [pretalx](https://pretalx.com/) and
Pentabarf (`schedule.xml`, `schedule.json`), as well as plain `.ics` file, compatible conference schedule viewer, with the main features: 

- view schedules in list and timeline view
- mark talks as "must see", "maybe", or "watch recording", as well as track seen on premise/watched as recording
- share those marks with other users on the same instance
- track and get notified (email, ntfy) about changes in the schedule
- multiple conferences can be added and speakers can be followed through conferences
- export your data as well as subscribe to marked talks via ics

The main technical stack is:

- PHP/Symfony
- Bootstrap 6 (alpha)
- Htmx
- FrankenPHP for Docker

The project is developed with AI.

---

The project is at an early stage. See [docs/CONCEPT.md](docs/CONCEPT.md) for the
concept and roadmap.

## Stack

PHP 8.4, Symfony 8.2, PostgreSQL, FrankenPHP, Twig, AssetMapper, Bootstrap 6 (alpha),
htmx and Lucide icons. All frontend assets are served locally; the app loads nothing
from CDNs and uses no web fonts.

## Development

Requirements: Docker with Docker Compose.

The Compose configuration is split into `compose.yaml` (shared services),
`compose.dev.yaml` (development) and `compose.prod.yaml` (production). Tell Compose
once per shell which files to use, so all following `docker compose` commands use the
dev setup:

```bash
export COMPOSE_FILE=compose.yaml:compose.dev.yaml
```

Then start the stack:

```bash
docker compose up --build --wait
```

Open <https://localhost> and accept the locally generated TLS certificate.

Create your first admin account (the command asks for the password):

```bash
docker compose exec php bin/console app:user:create you@example.org "Your Name" --admin
```

As an admin, you can create invitation links under *Admin → Invitations*.

### Accounts and e-mail

When the instance sends e-mails (see `MAILER_DSN` below), new users get a link to
confirm their address; until they do, they get no notifications by e-mail, and the
account page offers to send the link again. Accounts created with `app:user:create` and
accounts that existed before this feature count as confirmed. *Admin → Users* shows
which addresses are not confirmed yet.

*Forgot your password?* on the login page sends a link to choose a new password. It is
valid for an hour and works once; using it also confirms the address. The page answers
the same whether an account exists or not, and requests are limited per address and per
client. Without e-mail, neither is offered.

Both e-mails are sent by the `worker` container. The links are signed with `APP_SECRET`
and nothing is stored for them; changing `APP_SECRET` invalidates links already sent.

### Conferences

Admins add conferences under *Admin → Conferences* with the URL of the
conference's `schedule.xml` or `schedule.json`, as exported by frab, pretalx or Pentabarf,
or of an iCalendar file. For Indico, that is the event's URL followed by
`/event.ics?scope=contribution`. iCalendar files rarely name the conference or
its time zone, so set those when adding the conference. The schedule is imported right away, and then again in the chosen interval by the
`worker` container. Talks that disappear from the schedule are kept and marked as
cancelled.

If the conference has a [c3nav](https://github.com/c3nav/c3nav) map, enter its address
as *c3nav URL* in the conference's settings. Talks then link to their room on the map, as
`<c3nav URL>/l/<room GUID>/`. This needs a schedule with GUIDs for its rooms, and a map
that knows its locations by them.

To import from the command line:

```bash
docker compose exec php bin/console app:schedule:import
```

Schedules are only downloaded from public addresses: URLs that point to localhost
or a private network are refused.

### Planning

Logged-in users see the imported conferences on the start page: first *your
conferences*, where you marked a talk or that one of your groups is for, then the
others. The schedule of a
conference can be filtered by day, to the talks running now or still upcoming, by room, track, your marks and tags, or searched
by title and speaker. It can be shown as a list or as a timeline with a column per
room; filtered to your marks, the timeline shows your plan for each day. The controls
in its corner swap rooms and time, and make it larger, or smaller step by step, down to a colored box
per talk. On small screens,
a bar at the bottom switches between all talks, yours and your groups' or a single member's, for whatever day
or time is chosen in the tabs. The gear next to the main stages switch hides rooms you don't
need, kept in your account per conference; rooms added later are shown, and so are talks you marked, tagged or
noted. The view, its axes and size, and the main stages switch are kept on the device;
links that ask for another view (such as `?view=timeline`) don't change that. On each talk you can set a mark (*attending*, *maybe* or
*watch later*), add tags and write notes (plain text). A talk's page shows which
of your marked talks overlap with it. Cancelled talks only stay
in your schedule if you marked, tagged or noted them.

### Groups

Admins create groups under *Admin → Groups* and add members there, or pick groups
when creating an invitation, so the new user joins them on registration. A user can
be in several groups.

Each group is for a list of conferences, which the admin chooses on the group's page
or, for a conference, on the conference's page and when adding it. Only the listed
conferences count: a new conference is not shared in any group until it is added.

Marks and notes are private by default; each one can be shared with "my groups",
which means the members of the user's groups for that talk's conference. Users choose
the default for new marks and notes on their account page. The schedule can be filtered to the talks
they marked, or that a single member did. On a talk page, users see
the marks and notes their group members shared, and the schedule shows how many group
members marked a talk. If none of a user's groups is for a conference, sharing is not
offered there. Tags are always private.

### Speakers

Speakers are linked across conferences on every import: a person with the same
`guid`, or with the same ID on the same schedule host, is treated as the same
speaker. If only the name matches, an admin decides under *Admin → Speakers* whether
it is the same person; accepting merges the two. Under *Speakers* users search
speakers, see all their talks across conferences and mark them as favorites. Talks of
favorite speakers are highlighted with a star in every schedule, and the *Your marks*
filter can show only them.

Persons imported before this feature existed are linked on the next import, or with:

```bash
docker compose exec php bin/console app:speakers:link
```

### Notifications

The bell in the navigation shows how many unread notifications you have. You are
notified when

- a talk you marked as *attending* or *maybe* changes its title, time, duration, room
  or speakers, is cancelled or comes back (only until the talk is over; further changes
  while the notification is unread are combined into it),
- a favorite speaker appears at a conference, through an import or an admin's merge,
  while they still have an upcoming talk there,
- an admin adds you to a group.

Opening the notifications page marks them as read. Read notifications are deleted after
90 days by the `worker` container.

Under *Account → Notifications* you can additionally get them by e-mail and through
[ntfy](https://ntfy.sh), chosen per type; both are off by default. For ntfy, enter a
topic URL such as `https://ntfy.sh/my-secret-topic` (any public HTTPS ntfy server; pick
a hard-to-guess topic name on public servers) and, if the topic is protected, an access
token. Both channels have a button to send a test message.

The worker sends them about a minute after a change, so several changes from one import
arrive together. Notifications you have already read in the app are not sent.

In development, e-mails are caught by [Mailpit](https://mailpit.axllent.org) at
<http://localhost:8025>.

### Your data

Under *Account → Your data* users download everything they stored as one JSON file:
profile, groups, marks, notes, tags, favorite speakers, hidden rooms and notifications. Talks are
referenced by their `guid`, together with title, start and conference.

### Calendar feed

Under *Account → Calendar feed* you can create a secret URL to subscribe to your
plan in a calendar app. It contains the talks you marked as *attending* or *maybe*
and follows schedule changes; cancelled talks stay in it as cancelled. Add
`level=attending,maybe,watch_later`, `conference=<slug>` or `alarm=<minutes>` to the
URL to change what it contains. Only a hash of the URL's token is stored, so it is
shown once; you can replace it with a new one or turn the feed off at any time.

The setup consists of three containers:

| Service | Purpose |
|---|---|
| `php` | FrankenPHP web server (worker mode, restarts on file changes); runs the database migrations on start |
| `worker` | Background jobs (Symfony Messenger) and scheduled tasks (Symfony Scheduler) |
| `database` | PostgreSQL, reachable on `127.0.0.1:5432` from the host |

Useful commands:

```bash
docker compose exec php bin/console
```

```bash
docker compose exec php composer test
```

```bash
docker compose exec php composer cs-fix
```

```bash
docker compose exec php sh -c 'bin/console cache:warmup && composer phpstan'
```

Tests need a test database once:

```bash
docker compose exec php sh -c 'bin/console doctrine:database:create --env=test --if-not-exists && bin/console doctrine:migrations:migrate --env=test -n'
```

Xdebug is installed in the dev image and off by default; start with
`XDEBUG_MODE=debug docker compose up --wait` to enable it.

To try out what depends on the time, like the schedule's Now tab or the
current-time line, outside a conference, set `APP_NOW` to the moment the
app should see. Time then stands still at that moment, in the web server only;
an open page's current-time line moves on from there:

```bash
APP_NOW='2026-12-28 14:20 Europe/Berlin' docker compose up --wait
```

Run `docker compose up --wait` without it to get the real time back.

For personal changes to the setup (other ports, extra volumes, …), create a
`compose.override.yaml`. It is ignored by git. Add it to `COMPOSE_FILE`:

```bash
export COMPOSE_FILE=compose.yaml:compose.dev.yaml:compose.override.yaml
```

## Production

Put the settings into a `compose.env` file next to the compose files. It is ignored
by git, so the secrets stay out of the repository, and the same values are used on
every restart:

```bash
printf 'SERVER_NAME=fahrplan.example.org\nAPP_SECRET=%s\nPOSTGRES_PASSWORD=%s\n' "$(openssl rand -hex 32)" "$(openssl rand -hex 32)" > compose.env
```

Then build and start the stack:

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml up --build --wait
```

Caddy obtains a TLS certificate for `SERVER_NAME` automatically.

Create the first admin account:

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml exec php bin/console app:user:create you@example.org "Your Name" --admin
```

Don't put these values into `.env`: that file belongs to Symfony and is part of the
repository.

| Variable | Description |
|---|---|
| `SERVER_NAME` | Public host name of the instance |
| `APP_SECRET` | Long random string, required |
| `POSTGRES_PASSWORD` | Database password, required |
| `APP_SOURCE_URL` | Link to the source code shown in the footer. If you run a modified version, point it to your modified source code (AGPL-3.0 §13). |
| `REGISTRATION_MODE` | Who can create an account: `invite` (default; with an invitation link created by an admin), `open` (anyone) or `closed` (only admins, with `app:user:create`) |
| `TRUSTED_PROXIES` | Reverse proxies in front of the container (IPs/CIDRs or `private_ranges`) |
| `MAILER_DSN` | How e-mails are sent, e.g. `smtp://user:pass@smtp.example.org:587` (see the [Symfony Mailer docs](https://symfony.com/doc/current/mailer.html#transport-setup)). Default `null://null`: no e-mails, so no address confirmation, password reset or e-mail notifications. |
| `MAILER_FROM` | Sender of the e-mails, default `myFahrplan <noreply@SERVER_NAME>` |

### Backups

Everything users store, avatars included, is in the database. To back it up,
dump it into a file:

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml exec -T database pg_dump -U app -Fc app > backups/myfahrplan-$(date +%F).dump
```

To do this every night, add a line like this to the crontab of the server
(`crontab -e`; `%` must be escaped there), and copy the dumps to another machine
as well, e.g. with `rsync`:

```
0 3 * * * cd /srv/myfahrplan && docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml exec -T database pg_dump -U app -Fc app > backups/myfahrplan-$(date +\%F).dump && find backups -name 'myfahrplan-*.dump' -mtime +14 -delete
```

To restore a dump, stop the app, restore and start it again:

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml stop php worker
```

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml exec -T database pg_restore -U app -d app --clean --if-exists < backups/myfahrplan-2026-12-24.dump
```

```bash
docker compose --env-file compose.env -f compose.yaml -f compose.prod.yaml up --wait
```

## Third-party assets

Vendored frontend libraries and their licenses are listed in
[assets/lib/README.md](assets/lib/README.md).

## License

myFahrplan is free software, licensed under the
[GNU Affero General Public License v3.0](LICENSE).
