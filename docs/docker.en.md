# Installing with Docker

Patrimeter runs in three containers described by `compose.yaml`: the application, the scheduled tasks and the daily
backup. A fourth one joins them when it publishes the site over HTTPS itself. The commands run as **root** (or as a user
of the `docker` group). On a Synology NAS: [Installing on a Synology NAS](synology.en.md).

## 1. Requirements

- Linux with **Docker** and **Docker Compose** (or Podman 4.7 or newer, with `podman compose`).
- A **domain name** for the site, and the means to publish it over HTTPS, mandatory: ports 80 and 443 of the server, or
  a reverse proxy ([§ 3](#3-publishing-over-https)).
- Optional: an SMTP server, for the emails (registrations, forgotten password, alerts).

## 2. Installing

Download the two files of the latest version, then prepare the configuration:

```sh
# Folder of the installation
mkdir -p /srv/patrimeter-docker
cd /srv/patrimeter-docker
# The two files of the latest version, published on GitHub
curl -fsSLO https://raw.githubusercontent.com/kartnico/patrimeter/main/docker/compose.yaml
curl -fsSLO https://raw.githubusercontent.com/kartnico/patrimeter/main/docker/patrimeter.env.example
# Configuration from the template, readable by root only
printf 'PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:latest\n' > .env
cp patrimeter.env.example patrimeter.env
chmod 600 patrimeter.env
# Two secrets to copy into patrimeter.env: APP_SECRET, then AUTH_SECRET_KEY
openssl rand -hex 32
openssl rand -base64 32
```

In `patrimeter.env`, also set:

- `DEFAULT_URI`: the public address of the site, in `https://`;
- `SMTP_*`, `MAIL_FROM` and `ADMIN_EMAIL`, for the emails.

Keep a copy of `patrimeter.env` off the server: without `AUTH_SECRET_KEY`, the users must set up their
authenticator app again.

## 3. Publishing over HTTPS

Choose **one** of the three ways. To change it later: `docker compose down`, edit `.env`, then start again.

### 3.1 With a certificate from Let's Encrypt

Patrimeter asks for a free certificate, then renews it on its own. The name of the site must point to the server, and
ports 80 and 443 be open from the Internet: Let's Encrypt checks the name through port 80. By turning it on, you accept
its [terms](https://letsencrypt.org/repository/).

```sh
cd /srv/patrimeter-docker
# HTTPS with Let's Encrypt; port 8080, over HTTP, stays reserved to the server itself
printf 'COMPOSE_PROFILES=letsencrypt\nPATRIMETER_PORT=127.0.0.1:8080\n' >> .env
```

### 3.2 With your own certificate

```sh
cd /srv/patrimeter-docker
# Folder of the certificate, readable by root only
install -d -m 0700 certificate
# HTTPS with this certificate; port 8080, over HTTP, stays reserved to the server itself
printf 'COMPOSE_PROFILES=certificate\nPATRIMETER_PORT=127.0.0.1:8080\n' >> .env
```

Put into this folder `certificate.pem`, the certificate followed by its chain, and `key.pem`, its private key without a
password. When you replace them, Patrimeter reads them again within a minute, without a restart.

### 3.3 Behind your reverse proxy

The container serves the site over HTTP on port 8080, and the reverse proxy publishes it over HTTPS. Set its address in
`patrimeter.env`, as `TRUSTED_PROXIES`. Example with nginx on the same machine; its `patrimeter` log format, which masks
the single-use tokens of the addresses, is defined in `patrimeter-limits.conf`:

```sh
# Log format and limits of Patrimeter, in the http context of nginx
curl -fsSL -o /etc/nginx/conf.d/patrimeter-limits.conf \
    https://raw.githubusercontent.com/kartnico/patrimeter/main/docs/nginx/patrimeter-limits.conf
```

```nginx
server {
    listen 443 ssl;
    server_name patrimeter.example.fr;
    # ssl_certificate and ssl_certificate_key: your certificate

    # Single-use tokens masked in the log (format of patrimeter-limits.conf)
    access_log /var/log/nginx/access.log patrimeter;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
        proxy_set_header X-Forwarded-Port 443;
    }
}
```

## 4. Starting

```sh
cd /srv/patrimeter-docker
# Start all the services
docker compose up -d
# Status of the services: "app", and "letsencrypt" or "certificate", must be "healthy"
docker compose ps
```

`scheduler` and `backup` have no probe: they should be running, without a `healthy` status. The log of a service says
what it lacks, for instance `docker compose logs letsencrypt` for the certificate.

Finally open the site: the **installation wizard** checks the configuration (HTTPS, address of the site, sending
emails, alerts) and creates the **administration account** with a **setup code** (valid for 24 hours), shown in your
terminal, never in the container's log:

```sh
docker compose exec app patrimeter-console app:admin:setup-code
```

Then create the users' accounts in the [administration](administration.en.md), or let them register from the
sign-in page. To change a setting later (demonstration mode, email server…): the administration or
[Settings](reglages.en.md).

## 5. Updating

First read the **Installation** part of the [CHANGELOG](../CHANGELOG.en.md) for each newer version.

```sh
cd /srv/patrimeter-docker
# Image of the latest version
docker compose pull
# Restart: the "app" container backs up the database, then applies the migrations
docker compose up -d
```

On every new version, the database is backed up before any change, in the data volume
(`var/backups-before-update`, the latest three). The bottom of every page shows the installed version.

**Automatic update**, optional: once your backups are tested, you can schedule
`docker compose pull && docker compose up -d --wait` from the installation folder, and watch for failures. Never run
`docker compose down -v`, which would erase the data volumes.

**Image tags**: `latest` follows the newest version; `vX.Y.Z` stays on that version. Every day, the image of the
newest version is rebuilt with the security fixes of Debian and PHP, then `vX.Y.Z` and `latest` point to it;
`vX.Y.Z-YYYYMMDD-p<ID>` names one exact build, which never changes.

**Rolling back**: restart on the image of the previous version, then restore the backup made before the update.

```sh
cd /srv/patrimeter-docker
# Previous version (example)
export PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:vX.Y.Z
# Stop, then restore the latest backup made before the update
docker compose stop app scheduler backup
docker compose run --rm --no-deps app sh -c \
    'patrimeter-restore "$(ls var/backups-before-update/patrimeter-*.sqlite.gz | sort | tail -n 1)"'
# Restart on the previous version
docker compose up -d
```

## 6. Backing up and restoring

The `backup` service backs up the database into the `backups` volume (30 archives kept), then checks the latest
archive. If both operations succeed, the next backup runs 24 hours later by default (`PATRIMETER_BACKUP_INTERVAL`,
in seconds). If either the backup or the check fails, the service logs the failure and starts a new backup one hour
later. Copy the archives and `patrimeter.env` off the server ([backup](backup.en.md)).

```sh
cd /srv/patrimeter-docker
# Immediate backup, then list of the archives
docker compose exec backup patrimeter-backup
docker compose exec backup ls -l /var/backups/patrimeter
```

Restoring an archive:

```sh
cd /srv/patrimeter-docker
# Archive to restore (example)
ARCHIVE=/var/backups/patrimeter/patrimeter-20270115-031500.sqlite.gz
# Stop, check the archive, restore, restart
docker compose stop app scheduler backup
docker compose run --rm --no-deps backup patrimeter-restore --check "$ARCHIVE"
docker compose run --rm --no-deps backup patrimeter-restore "$ARCHIVE"
docker compose up -d
```

For an encrypted copy of each backup off the server, create an age key pair off the server
([backup, § 2](backup.en.md#2-copying-off-the-server)), then set the public key and the copy command in
`patrimeter.env`:

```text
PATRIMETER_BACKUP_AGE_RECIPIENTS=age1…
PATRIMETER_BACKUP_COPY=cp -t /offsite
```

The destination folder, off the server (network share, USB drive), is mounted into the `backup` service only, by a
`compose.override.yaml` file next to `compose.yaml`. `docker compose up -d` then applies both changes.

```yaml
# Folder /offsite of the backup service: the encrypted copy of each backup
services:
  backup:
    volumes:
      - /mnt/backup/patrimeter:/offsite
```

## 7. Podman

`compose.yaml` works as is with `podman compose`, even without root: then keep port 8080 (a port above 1024) behind a
reverse proxy, or allow ports 80 and 443 with `sysctl net.ipv4.ip_unprivileged_port_start=80`.
