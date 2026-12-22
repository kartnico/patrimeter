# Installing on a Synology NAS

Patrimeter installs on a Synology NAS with the image and the `compose.yaml` of each version, as in
[Installing with Docker](docker.en.md): Container Manager runs the three containers, and DSM's reverse proxy publishes
them over HTTPS, with a Let's Encrypt certificate. The commands run over SSH, as root.

## 1. Requirements

- **DSM 7.2** or newer, with the **Container Manager** package up to date (**Package Center**): its `docker compose`
  command exists since version 24.0.2-1542.
- A NAS with an **Intel or AMD processor** (x86_64), shown in **Control Panel > Info Center**: the image is only
  published for this architecture, and does not run on the models with an ARM processor.
- A **domain name** that points to the NAS, for instance a `synology.me` address (**Control Panel > External Access >
  DDNS**), with ports 80 and 443 of the router forwarded to the NAS: HTTPS is mandatory, and Let's Encrypt checks the
  name through port 80.
- The **SSH service** enabled (**Control Panel > Terminal & SNMP**), and an account of the `administrators` group.
- Optional: an SMTP server, for the emails (registrations, forgotten password, alerts).

## 2. Installing

Download `compose.yaml` and `patrimeter.env.example` from the `docker/` folder of the public GitHub repository
(<https://github.com/kartnico/patrimeter/tree/main/docker>). With **File Station**, create a `patrimeter` folder in
the `docker` shared folder, which Container Manager created, and upload both files there. Keep this shared folder for
administrators only: `patrimeter.env` will hold the instance's secrets.

Sign in over SSH with the administrator account, then open a root session with `sudo -i`, alone on its line: it asks
for the account's password. Replace `volume1` below with the volume of the `docker` shared folder if it is elsewhere.

```sh
# Folder of the installation, with the two uploaded files
cd /volume1/docker/patrimeter
# Published image, and container port open to DSM's reverse proxy only
printf 'PATRIMETER_IMAGE=docker.io/kartnico/patrimeter:latest\nPATRIMETER_PORT=127.0.0.1:8080\n' > .env
cp patrimeter.env.example patrimeter.env
# Two secrets to copy into patrimeter.env: APP_SECRET, then AUTH_SECRET_KEY
openssl rand -hex 32
openssl rand -base64 32
```

Open `patrimeter.env` with `vi`, or with DSM's **Text Editor** (Package Center), and set:

- `APP_SECRET` and `AUTH_SECRET_KEY`: the two values shown;
- `DEFAULT_URI`: the public address of the site, in `https://`;
- `SMTP_*`, `MAIL_FROM` and `ADMIN_EMAIL`, for the emails.

`TRUSTED_PROXIES` stays as it is: its address ranges include the Docker network through which DSM's reverse proxy
reaches the container. Keep a copy of `patrimeter.env` off the NAS: without `AUTH_SECRET_KEY`, the users must set up
their authenticator app again.

## 3. Starting

```sh
cd /volume1/docker/patrimeter
# Download of the image, then start of the three services
docker compose up -d
# Status of the services: "app" must be "healthy"
docker compose ps
```

The three containers also show in **Container Manager**, **Container** tab, with their log. Only `app` has an HTTP
probe: `scheduler` and `backup` run without the `healthy` status.

## 4. Publishing over HTTPS

**Certificate**: **Control Panel > Security > Certificate**, **Add** button, then a new Let's Encrypt certificate for
the name of the site, for instance `patrimeter.example.fr`.

**Reverse proxy**: **Control Panel > Login Portal > Advanced > Reverse Proxy**, **Create** button:

- source: HTTPS protocol, hostname `patrimeter.example.fr`, port 443;
- destination: HTTP protocol, hostname `127.0.0.1`, port 8080.

No custom header is needed: DSM forwards the name of the site, the visitor's address and the protocol (`Host`,
`X-Forwarded-For`, `X-Forwarded-Proto`). Then go back to **Certificate**, **Settings** button, to assign the
Let's Encrypt certificate to `patrimeter.example.fr`. If DSM's firewall is enabled, it must let ports 80 and 443
through. If another service already uses port 8080, pick another one in `.env` (`PATRIMETER_PORT=127.0.0.1:8081`) and
in the destination, then run `docker compose up -d` again.

Finally open `https://patrimeter.example.fr`: the **installation wizard** checks the configuration (HTTPS, address of
the site, sending emails, alerts) and creates the **administration account** with a **setup code** (valid for
24 hours), shown in your SSH session, never in the container's log:

```sh
cd /volume1/docker/patrimeter
docker compose exec app patrimeter-console app:admin:setup-code
```

If the wizard reports that Patrimeter does not see HTTPS, add to the reverse proxy rule, **Custom Header** tab, the
`X-Forwarded-Proto` header with the value `https`. Users and settings are then managed as with Docker
([Installing with Docker, § 3](docker.en.md#3-starting)).

## 5. Updating

First read the **Installation** part of the [CHANGELOG](../CHANGELOG.en.md) for each newer version.

```sh
cd /volume1/docker/patrimeter
# Image of the latest version
docker compose pull
# Restart: the "app" container backs up the database, then applies the migrations
docker compose up -d
```

Tags of the image and going back to the previous version: [Installing with Docker, § 4](docker.en.md#4-updating).

## 6. Backing up off the NAS

The `backup` service keeps 30 archives of the database in the `backups` Docker volume, outside the shared folders:
Hyper Backup does not see them. To put an encrypted copy into the installation folder, first create an age key pair
off the NAS and keep the private key in a safe place ([backup, § 2](backup.en.md#2-copying-off-the-server)).

Next to `compose.yaml`, then create `compose.override.yaml`, which `docker compose` reads with it, replacing `age1…`
with the public key. These settings only concern the `backup` service, the only one with the `/offsite` folder.

```yaml
# Encrypted copy of each daily backup into the offsite folder of the installation
services:
  backup:
    environment:
      PATRIMETER_BACKUP_AGE_RECIPIENTS: age1…
      PATRIMETER_BACKUP_COPY: cp -t /offsite
    volumes:
      - ./offsite:/offsite
```

```sh
cd /volume1/docker/patrimeter
mkdir -p offsite
# New configuration, then immediate backup
docker compose up -d
docker compose exec backup patrimeter-backup
# The encrypted archive (.age) must be there
ls -l offsite
```

In **Hyper Backup**, then back up the `docker/patrimeter` folder to a destination off the NAS (USB disk, another NAS,
online storage), with **client-side encryption**: this folder also holds `patrimeter.env`. A copy is added to
`offsite` every day: delete the oldest ones from time to time.

To restore an archive, follow [Installing with Docker, § 5](docker.en.md#5-backing-up-and-restoring) from
`/volume1/docker/patrimeter`. An encrypted copy is first decrypted on the machine of the private key
([backup, § 2](backup.en.md#2-copying-off-the-server)); put into `offsite`, it is restored under the name
`/offsite/patrimeter-YYYYMMDD-HHMMSS.sqlite.gz`.
