# Monitoring

Two addresses, without session or authentication, for a probe or a metrics collector. They give no user data;
like the rest of the site, nginx only serves them to private networks ([installation, § 6](installation.en.md#6-nginx)).
To restrict them to the monitoring machine, on Linux, add a `location ^~ /sante` with its own `allow` directives
to `/etc/nginx/snippets/patrimeter-app.conf`.

Do not expose either route to the Internet: disk space and backup age reveal operational information. Behind a
reverse proxy, restrict access at the public entry point: nginx may see only the proxy’s private address. When the
container publishes the site over HTTPS itself ([Docker, § 3](docker.en.md#3-publishing-over-https)), it takes care of
that.

| Address | Format | For |
|---|---|---|
| `/sante` | JSON (`application/health+json`, ["health check" format](https://datatracker.ietf.org/doc/html/draft-inadarei-api-health-check)) | availability probe: Uptime Kuma, proxy monitoring… |
| `/sante/metriques` | [Prometheus](https://prometheus.io/docs/instrumenting/exposition_formats/) text | Prometheus, Grafana Alloy, OpenTelemetry Collector |

## Checks

| Check | Failure | Threshold |
|---|---|---|
| Database | `fail`: `/sante` answers **503** | the database does not answer a basic query |
| Last successful backup | `warn` | more than 26 hours (one backup a day) |
| Last scheduled tasks | `warn` | more than 2 hours (run every hour) |
| Free space on the `var/` disk | `warn` | less than 512 MiB |
| New version | `warn` | a more recent version is published (daily check, if enabled) |
| HTTPS seen by the application | `warn` | a `__Host-` cookie sent without HTTPS in the last 24 hours: behind the proxy, signing in fails ([installation, § 6.1](installation.en.md#61-behind-a-reverse-proxy)) |

A warning keeps the answer at 200: the application remains usable. The age of the backup comes from a marker
file that the backup script writes in `var/supervision/` (the application has no access to the archive
folder); the scheduled tasks write their own at every run. As long as one of them has never succeeded, its
check stays in warning.

**Latest published version**: disabled by default, Patrimeter then calls nothing outside. To turn it on, put the
address of the latest published version in `UPDATE_CHECK_URL`:

```text
UPDATE_CHECK_URL=https://api.github.com/repos/kartzone-org/patrimeter/releases/latest
```

A scheduled task reads it every day. A more recent version is reported once by email to `ADMIN_EMAIL`, then by the
`update:available` check and the `patrimeter_update_available` metric until the update. The Releases API of a GitLab
project works too, with `UPDATE_CHECK_TOKEN` (`read_api` scope) for a private project.

```json
{
  "status": "pass",
  "checks": {
    "database:responseTime": [{"status": "pass", "observedValue": 0.41, "observedUnit": "ms"}],
    "backup:age": [{"status": "pass", "observedValue": 21340, "observedUnit": "s"}],
    "scheduler:age": [{"status": "pass", "observedValue": 1250, "observedUnit": "s"}],
    "disk:free": [{"status": "pass", "observedValue": 21474836480, "observedUnit": "bytes"}],
    "update:available": [{"status": "pass", "observedValue": null}],
    "https:insecureCookie": [{"status": "pass", "observedValue": null, "observedUnit": "s"}]
  }
}
```

## Metrics

| Metric | Meaning |
|---|---|
| `patrimeter_up` | 1 if no check fails (the database answers) |
| `patrimeter_database_up` | 1 if the database answers |
| `patrimeter_database_response_seconds` | duration of a basic query on the database |
| `patrimeter_last_backup_timestamp_seconds` | Unix time of the last successful backup (0: none) |
| `patrimeter_last_maintenance_timestamp_seconds` | Unix time of the last run of the scheduled tasks (0: none) |
| `patrimeter_disk_free_bytes` | free space on the `var/` disk |
| `patrimeter_update_available` | 1 if a more recent version is published (daily check enabled) |
| `patrimeter_last_insecure_cookie_timestamp_seconds` | Unix date of the last `__Host-` cookie sent without HTTPS (0: none) |

Timestamps rather than ages: this is the Prometheus way, the age is computed in the alerting rule.

## Examples

Prometheus:

```yaml
scrape_configs:
  - job_name: patrimeter
    scheme: https
    metrics_path: /sante/metriques
    static_configs:
      - targets: ['patrimeter.example.org']
```

Alerting rules:

```yaml
groups:
  - name: patrimeter
    rules:
      - alert: PatrimeterDown
        expr: up{job="patrimeter"} == 0 or patrimeter_up == 0
        for: 5m
      - alert: PatrimeterBackupTooOld
        expr: time() - patrimeter_last_backup_timestamp_seconds > 26 * 3600
      - alert: PatrimeterScheduledTasksStopped
        expr: time() - patrimeter_last_maintenance_timestamp_seconds > 2 * 3600
      - alert: PatrimeterDiskFull
        expr: patrimeter_disk_free_bytes < 512 * 1024 * 1024
      - alert: PatrimeterHttpsUnseen
        expr: time() - patrimeter_last_insecure_cookie_timestamp_seconds < 24 * 3600
```

OpenTelemetry Collector:

```yaml
receivers:
  prometheus:
    config:
      scrape_configs:
        - job_name: patrimeter
          scheme: https
          metrics_path: /sante/metriques
          static_configs:
            - targets: ['patrimeter.example.org']
```

Uptime Kuma: "HTTP(s) - Json Query" probe on `https://patrimeter.example.org/sante`, expression `status`,
expected value `pass` (or a plain HTTP probe: 503 if the database does not answer).

## Other signals

- **Email alerts** (`ADMIN_EMAIL`): critical application error; on Linux, also a failed backup or scheduled tasks
  ([installation](installation.en.md#7-services)). With Docker, these failures show in
  `docker compose logs scheduler backup`.
- **CSP violations** reported by browsers: `var/log/csp-YYYY-MM-DD.log` ([SECURITY.md](../SECURITY.en.md)).
