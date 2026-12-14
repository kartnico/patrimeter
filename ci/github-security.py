#!/usr/bin/env python3
"""Security alerts of the public GitHub repository (job "github-security", docs/ci.md).

GitHub analyses the public repository (GITHUB_REPOSITORY), which receives each published version: CodeQL code
scanning (JavaScript and Python: CodeQL reads no PHP), secret scanning, and Dependabot vulnerability and malware
alerts on composer.lock and package-lock.json. CodeQL's terms only allow its automated use on an open source codebase
hosted on GitHub.com, so it runs there and not in this pipeline: this job brings its results back.

Reads the open alerts with GITHUB_SECURITY_TOKEN (fine-grained, read-only on that repository: code scanning alerts,
secret scanning alerts, Dependabot alerts) and writes a JSON report. Blocks (exit 1) on any malware, any secret, and
any High or Critical alert that security/exclusions.json does not exclude (tool "github", id: rule, secret type or
advisory, path: file or package); a feature turned off on GitHub blocks too ("not-enabled:<feature>"), so that a
switched-off analysis is not mistaken for a clean one. Without a token, the report says "not configured" and the job
succeeds: nothing is pretended.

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
    'code-scanning': 'code-scanning/alerts?state=open&per_page=100',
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


def code_scanning(item):
    rule = item.get('rule') or {}
    instance = item.get('most_recent_instance') or {}
    level = rule.get('security_severity_level') or {'error': 'medium'}.get(rule.get('severity'), 'low')
    return alert('code-scanning', rule.get('id'), (instance.get('location') or {}).get('path'),
                 f'{(item.get("tool") or {}).get("name", "")}: {rule.get("description", "")}', level,
                 item.get('html_url'))


def secret_scanning(item):
    return alert('secret-scanning', item.get('secret_type'), '', item.get('secret_type_display_name'), 'critical',
                 item.get('html_url'))


def dependabot(item):
    advisory = item.get('security_advisory') or {}
    malware = advisory.get('classification') == 'malware'
    package = ((item.get('dependency') or {}).get('package') or {}).get('name')
    return alert('dependabot', advisory.get('ghsa_id'), package, advisory.get('summary'),
                 'critical' if malware else advisory.get('severity') or 'high', item.get('html_url'), malware)


CONVERTERS = {'code-scanning': code_scanning, 'secret-scanning': secret_scanning, 'dependabot': dependabot}


def collect(repository, token, fetch=get):
    """Open alerts of each feature; a feature that cannot be read becomes a blocking "not-enabled" alert."""
    alerts = []
    for feature, query in FEATURES.items():
        try:
            items = every_page(f'{API}/repos/{repository}/{query}', token, fetch)
        except Disabled as error:
            alerts.append(alert(feature, f'not-enabled:{feature}', '', f'{feature} cannot be read ({error}): turn it '
                                f'on in the repository settings, or give the token read access to it', 'high', ''))
            continue
        alerts += [CONVERTERS[feature](item) for item in items]
    return alerts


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
        alerts = collect(repository, token)
    except Unreachable as error:
        print(f'GitHub unreachable: {error}', file=sys.stderr)
        return EXIT_TEMPFAIL
    blocking = []
    for item in alerts:
        item['excluded'] = excluded([e for e in exclusions if isinstance(e, dict)], item, today)
        if not item['excluded'] and (item['malware'] or item['severity'] in BLOCKING):
            blocking.append(item)
    report_path.write_text(json.dumps({'tool': 'github', 'configured': True, 'repository': repository,
                                       'date': today, 'alerts': alerts}, indent=2, ensure_ascii=False) + '\n')
    counts = {feature: sum(1 for a in alerts if a['feature'] == feature) for feature in FEATURES}
    print(f'Open alerts of {repository}: ' + ', '.join(f'{n} {f}' for f, n in counts.items()))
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
