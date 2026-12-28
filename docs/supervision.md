# Supervision

Deux adresses, sans session ni authentification, pour une sonde ou un collecteur de métriques. Elles ne
donnent aucune donnée d'utilisateur ; nginx ne les sert, comme le reste du site, qu'aux réseaux privés
([installation, § 6](installation.md#6-nginx)). Pour les réserver à la machine de supervision, sur Linux, ajoutez
à `/etc/nginx/snippets/patrimeter-app.conf` un `location ^~ /sante` avec ses propres `allow`.

N’exposez aucune des deux routes sur Internet : l’espace disque et l’âge des sauvegardes renseignent sur le serveur.
Avec un proxy inverse, filtrez dès le point d’entrée public : nginx peut ne voir que l’adresse privée du proxy. Quand le
conteneur publie lui-même le site en HTTPS ([Docker, § 3](docker.md#3-publier-en-https)), il s'en charge.

| Adresse | Format | Pour |
|---|---|---|
| `/sante` | JSON (`application/health+json`, [format « health check »](https://datatracker.ietf.org/doc/html/draft-inadarei-api-health-check)) | sonde de disponibilité : Uptime Kuma, supervision du proxy… |
| `/sante/metriques` | texte de [Prometheus](https://prometheus.io/docs/instrumenting/exposition_formats/) | Prometheus, Grafana Alloy, collecteur OpenTelemetry |

## Vérifications

| Vérification | Échec | Seuil |
|---|---|---|
| Base | `fail` : `/sante` répond **503** | la base ne répond pas à une requête élémentaire |
| Dernière sauvegarde réussie | `warn` | plus de 26 heures (une sauvegarde par jour) |
| Dernières tâches planifiées | `warn` | plus de 2 heures (passage chaque heure) |
| Place libre du disque de `var/` | `warn` | moins de 512 Mio |
| Nouvelle version | `warn` | une version plus récente est publiée (vérification quotidienne, si elle est activée) |
| HTTPS vu par l'application | `warn` | un cookie `__Host-` envoyé sans HTTPS dans les dernières 24 heures : derrière le proxy, la connexion échoue ([installation, § 6.1](installation.md#61-derriere-un-proxy-inverse)) |

Un avertissement laisse la réponse en 200 : l'application reste utilisable. L'âge de la sauvegarde vient
d'un fichier témoin que le script de sauvegarde écrit dans `var/supervision/` (l'application n'a pas accès
au dossier des archives) ; les tâches planifiées écrivent le leur à chaque passage. Tant que l'une n'a jamais
abouti, sa vérification reste en avertissement.

**Dernière version publiée** : désactivée par défaut, Patrimeter n'appelle alors rien à l'extérieur. Pour l'activer,
indiquez dans `UPDATE_CHECK_URL` l'adresse de la dernière version publiée :

```text
UPDATE_CHECK_URL=https://api.github.com/repos/kartzone-org/patrimeter/releases/latest
```

Une tâche planifiée la consulte chaque jour. Une version plus récente est signalée une fois par e-mail à
`ADMIN_EMAIL`, puis par la vérification `update:available` et la métrique `patrimeter_update_available` jusqu'à la
mise à jour. L'API des Releases d'un projet GitLab convient aussi, avec `UPDATE_CHECK_TOKEN` (portée `read_api`) pour
un projet privé.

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

## Métriques

| Métrique | Sens |
|---|---|
| `patrimeter_up` | 1 si aucune vérification n'échoue (la base répond) |
| `patrimeter_database_up` | 1 si la base répond |
| `patrimeter_database_response_seconds` | durée d'une requête élémentaire sur la base |
| `patrimeter_last_backup_timestamp_seconds` | date Unix de la dernière sauvegarde réussie (0 : aucune) |
| `patrimeter_last_maintenance_timestamp_seconds` | date Unix du dernier passage des tâches planifiées (0 : aucun) |
| `patrimeter_disk_free_bytes` | espace libre du disque de `var/` |
| `patrimeter_update_available` | 1 si une version plus récente est publiée (vérification quotidienne activée) |
| `patrimeter_last_insecure_cookie_timestamp_seconds` | date Unix du dernier cookie `__Host-` envoyé sans HTTPS (0 : aucun) |

Des dates plutôt que des âges : c'est l'usage de Prometheus, l'âge se calcule dans la règle d'alerte.

## Exemples

Prometheus :

```yaml
scrape_configs:
  - job_name: patrimeter
    scheme: https
    metrics_path: /sante/metriques
    static_configs:
      - targets: ['patrimeter.example.org']
```

Règles d'alerte :

```yaml
groups:
  - name: patrimeter
    rules:
      - alert: PatrimeterIndisponible
        expr: up{job="patrimeter"} == 0 or patrimeter_up == 0
        for: 5m
      - alert: PatrimeterSauvegardeAncienne
        expr: time() - patrimeter_last_backup_timestamp_seconds > 26 * 3600
      - alert: PatrimeterTachesPlanifieesArretees
        expr: time() - patrimeter_last_maintenance_timestamp_seconds > 2 * 3600
      - alert: PatrimeterDisquePlein
        expr: patrimeter_disk_free_bytes < 512 * 1024 * 1024
      - alert: PatrimeterHttpsInvisible
        expr: time() - patrimeter_last_insecure_cookie_timestamp_seconds < 24 * 3600
```

Collecteur OpenTelemetry :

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

Uptime Kuma : sonde « HTTP(s) - Json Query » sur `https://patrimeter.example.org/sante`, expression
`status`, valeur attendue `pass` (ou sonde HTTP simple : 503 si la base ne répond pas).

## Autres signaux

- **Alertes par e-mail** (`ADMIN_EMAIL`) : erreur critique de l'application ; sur Linux, aussi l'échec de la
  sauvegarde ou des tâches planifiées ([installation](installation.md#7-services)). Avec Docker, ces échecs se lisent
  dans `docker compose logs scheduler backup`.
- **Violations de la CSP** signalées par les navigateurs : `var/log/csp-AAAA-MM-JJ.log`
  ([SECURITY.md](../SECURITY.md)).
