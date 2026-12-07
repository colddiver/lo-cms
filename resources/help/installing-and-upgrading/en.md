# Installing and upgrading

lo-cms runs as one Docker image (nginx and PHP-FPM). Everything it keeps (the SQLite database, attachments and generated manuals) is in one data directory, `/data` in the container.

## Installing {#installing}

With Docker Compose, from the source repository:

```sh
cp .env.example .env        # set SECURITY_SALT and APP_FULL_BASE_URL at least
docker compose up -d --build
docker compose logs lo-cms  # the first start prints the administrator's password
```

On TrueNAS SCALE, install `deploy/truenas-custom-app.yaml` as a Custom App (Apps › Discover Apps › Custom App › Install via YAML) after changing the values marked CHANGE. TrueNAS pulls the image from a registry: build it from the repository's `Dockerfile` and push it to a registry TrueNAS can reach.

The essential settings are environment variables:

| Variable | Purpose |
|---|---|
| `SECURITY_SALT` | Long random string; encrypts sessions and stored API keys. **Never change it** after installation, or stored keys become unreadable |
| `APP_FULL_BASE_URL` | The address people use, for links in emails |
| `EMAIL_TRANSPORT_DEFAULT_URL`, `EMAIL_FROM` | Outgoing mail, for invitations and password resets |
| `DATABASE_URL` | MariaDB instead of SQLite, such as `mysql://user:pass@db/locms` |
| `ADMIN_USERNAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | The first administrator |
| `GUEST_ACCESS` | `true` lets people who are not signed in read published material |

At its first sign-in the administrator sets up two-factor authentication.

## What happens at each start {#setup}

The container runs `bin/cake setup` each time it starts: it applies database migrations, loads the reference data (languages, verbs, environments, lists) if missing, and creates the first administrator if there is none. Running it again changes nothing, so a restart is always safe.

For a demonstration or a training server, set `REFERENCE_DATA=true` (or run `bin/cake setup --reference-data`): setup also loads *Floor Fire Warden*, an invented set of competencies and two competency tables, if they are not there yet, and its courseware (references, learning objects, learning activities and an exam) if there is no courseware yet, with the course *FFW-101* if there is no course yet.

## Upgrading {#upgrading}

Get the new release's code and rebuild the image (`git pull && docker compose up -d --build`); on TrueNAS, push the new image and change the version in the app. Migrations run at start. Back up the data directory first.

## Backups {#backups}

Back up the data directory (with SQLite, stop the container or copy while idle), or the MariaDB database, together with your `.env` file: without the same `SECURITY_SALT`, stored API keys cannot be read.
