#!/usr/bin/env python3
"""Security alerts of the public GitHub repository (job "github-security", docs/ci.md).

GitHub can watch the public repository (GITHUB_REPOSITORY), which receives each published version: secret scanning, and
Dependabot vulnerability and malware alerts on composer.lock and package-lock.json. None of it is required: this
pipeline already checks secrets and dependencies by itself. CodeQL needs GitHub Actions, turned off on that repository,
and reads no PHP: it is not used.

Reads the open alerts with GITHUB_SECURITY_TOKEN (fine-grained, read-only on that repository: secret scanning alerts,
Dependabot alerts) and writes a JSON report. Blocks (exit 1) on any malware, any secret, and any High or Critical alert
that security/exclusions.json does not exclude (tool "github", id: secret type or advisory, path: package). What is
turned off on GitHub is not read, and the log says so; without a token, nothing is: nothing is pretended.

Exit codes: 0 clean, 1 blocking alert, 75 GitHub unreachable (the job retries).
Usage: python3 -I ci/github-security.py REPORT.json
"""

import datetime
import json
import os
import re
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

API = 'https://api.github.com'
ROOT = Path(__file__).resolve().parents[1]
BLOCKING = {'high', 'critical'}
EXIT_TEMPFAIL = 75
FEATURES = {
    'secret-scanning': 'secret-scanning/alerts?state=open&per_page=100',
    'dependabot': 'dependabot/alerts?state=open&per_page=100',
}


class Unreachable(Exception):
    """GitHub did not answer after the retries."""


class Disabled(Exception):
    """The feature is turned off for the repository (or the token may not read it)."""


def get(url, token, attempts=3):
    """One page of a list, and the address of the next page (Link header) or None."""
    for attempt in range(attempts):
        request = urllib.request.Request(url, headers={
            'Accept': 'application/vnd.github+json', 'Authorization': f'Bearer {token}',
            'X-GitHub-Api-Version': '2022-11-28', 'User-Agent': 'patrimeter-ci-github-security'})
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                links = re.findall(r'<([^>]+)>;\s*rel="next"', response.headers.get('Link') or '')
                return json.load(response), (links[0] if links else None)
        except urllib.error.HTTPError as error:
            if error.code in (403, 404):
                raise Disabled(f'HTTP {error.code}') from error
            if error.code != 429 and error.code < 500:
                raise Unreachable(f'{url}: HTTP {error.code}') from error
            reason = f'HTTP {error.code}'
        except (urllib.error.URLError, TimeoutError, ConnectionError) as error:
            reason = str(error)
        if attempt + 1 < attempts:
            time.sleep(2 ** (attempt + 1))
    raise Unreachable(f'{url}: {reason}')


def every_page(url, token, fetch=get):
    items = []
    while url:
        page, url = fetch(url, token)
        if not isinstance(page, list):
            raise Unreachable('GitHub answered something else than a list')
        items += page
    return items


def alert(feature, identifier, path, title, level, url, malware=False):
    return {'feature': feature, 'id': str(identifier or ''), 'path': str(path or ''), 'title': str(title or ''),
            'severity': level, 'malware': malware, 'url': str(url or '')}


def secret_scanning(item):
    return alert('secret-scanning', item.get('secret_type'), '', item.get('secret_type_display_name'), 'critical',
                 item.get('html_url'))


def dependabot(item):
    advisory = item.get('security_advisory') or {}
    malware = advisory.get('classification') == 'malware'
    package = ((item.get('dependency') or {}).get('package') or {}).get('name')
    return alert('dependabot', advisory.get('ghsa_id'), package, advisory.get('summary'),
                 'critical' if malware else advisory.get('severity') or 'high', item.get('html_url'), malware)


CONVERTERS = {'secret-scanning': secret_scanning, 'dependabot': dependabot}


def collect(repository, token, fetch=get):
    """Open alerts of each feature that is on, and the names of those that are off."""
    alerts, off = [], []
    for feature, query in FEATURES.items():
        try:
            items = every_page(f'{API}/repos/{repository}/{query}', token, fetch)
        except Disabled:
            off.append(feature)
            continue
        alerts += [CONVERTERS[feature](item) for item in items]
    return alerts, off


def excluded(exclusions, item, today):
    """Same rule as tools/security-gate.php: tool, id, path empty or equal, a reason and a date not past."""
    for exclusion in exclusions:
        if (exclusion.get('tool') == 'github' and exclusion.get('id') == item['id']
                and (exclusion.get('path') or '') in ('', item['path'])
                and str(exclusion.get('reason') or '').strip() and str(exclusion.get('expires') or '') >= today):
            return True
    return False


def main(argv):
    if len(argv) != 2:
        print(__doc__.strip().splitlines()[-1], file=sys.stderr)
        return 2
    report_path = Path(argv[1])
    report_path.parent.mkdir(parents=True, exist_ok=True)
    repository = os.environ.get('GITHUB_REPOSITORY', '')
    token = os.environ.get('GITHUB_SECURITY_TOKEN', '')
    if not token or not re.fullmatch(r'[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9][A-Za-z0-9._-]*', repository):
        report_path.write_text(json.dumps({'tool': 'github', 'configured': False, 'alerts': []}) + '\n')
        print('GitHub alerts not read: GITHUB_SECURITY_TOKEN and GITHUB_REPOSITORY are needed (docs/ci.md).')
        return 0
    today = datetime.datetime.now(datetime.timezone.utc).date().isoformat()
    exclusions_file = ROOT / 'security/exclusions.json'
    exclusions = json.loads(exclusions_file.read_text(encoding='utf-8')).get('exclusions') or []
    try:
        alerts, off = collect(repository, token)
    except Unreachable as error:
        print(f'GitHub unreachable: {error}', file=sys.stderr)
        return EXIT_TEMPFAIL
    blocking = []
    for item in alerts:
        item['excluded'] = excluded([e for e in exclusions if isinstance(e, dict)], item, today)
        if not item['excluded'] and (item['malware'] or item['severity'] in BLOCKING):
            blocking.append(item)
    report = {'tool': 'github', 'configured': True, 'repository': repository, 'date': today, 'off': off,
              'alerts': alerts}
    report_path.write_text(json.dumps(report, indent=2, ensure_ascii=False) + '\n')
    counts = {feature: sum(1 for a in alerts if a['feature'] == feature) for feature in FEATURES}
    counts |= dict.fromkeys(off, 'not read (off on GitHub, or closed to the token)')
    print(f'Open alerts of {repository}: ' + ', '.join(f'{feature} {count}' for feature, count in counts.items()))
    for item in alerts:
        kind = 'MALWARE' if item['malware'] else item['severity']
        state = ' (excluded)' if item['excluded'] else ''
        print(f'- [{kind}] {item["feature"]} {item["id"]} {item["path"]}{state}: {item["title"]} {item["url"]}')
    if blocking:
        print(f'Blocked: {len(blocking)} alert(s) to fix on GitHub or to exclude with a reason.')
        return 1
    print('No blocking alert.')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
