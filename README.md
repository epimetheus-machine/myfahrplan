# myFahrplan

A personal schedule planner for conference visitors.

myFahrplan imports conference schedules in the formats produced by
[frab](https://github.com/frab/frab) and [pretalx](https://pretalx.com/)
(`schedule.xml`, `schedule.json`) and lets you:

- mark talks as *maybe*, *attending* or *watch later*,
- write private notes and tag talks,
- follow speakers across conferences and get notified when they speak at a new event,
- share your plan and comments with groups on your instance,
- subscribe to your plan as an iCal feed.

The project is at an early stage. See [docs/CONCEPT.md](docs/CONCEPT.md) for the
concept and roadmap.

## Stack

PHP 8.4, Symfony 7.4, PostgreSQL, FrankenPHP, Twig, AssetMapper, Bootstrap 6 (alpha),
htmx and Lucide icons. All frontend assets are served locally; the app loads nothing
from CDNs and uses no web fonts.

## Development

Requirements: Docker with Docker Compose.

```bash
docker compose up --build --wait
```

Then open <https://localhost> and accept the locally generated TLS certificate.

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

## Production

```bash
SERVER_NAME=fahrplan.example.org \
APP_SECRET=$(openssl rand -hex 32) \
POSTGRES_PASSWORD=$(openssl rand -hex 32) \
docker compose -f compose.yaml -f compose.prod.yaml up --build --wait
```

Keep the values in an `.env` file next to the compose files (not committed), so they
stay the same across restarts. Caddy obtains a TLS certificate for `SERVER_NAME`
automatically.

| Variable | Description |
|---|---|
| `SERVER_NAME` | Public host name of the instance |
| `APP_SECRET` | Long random string, required |
| `POSTGRES_PASSWORD` | Database password, required |
| `APP_SOURCE_URL` | Link to the source code shown in the footer. If you run a modified version, point it to your modified source code (AGPL-3.0 §13). |
| `TRUSTED_PROXIES` | Reverse proxies in front of the container (IPs/CIDRs or `private_ranges`) |

## Third-party assets

Vendored frontend libraries and their licenses are listed in
[assets/lib/README.md](assets/lib/README.md).

## License

myFahrplan is free software, licensed under the
[GNU Affero General Public License v3.0](LICENSE).
