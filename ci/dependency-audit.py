#!/usr/bin/env python3
"""Dependency audit of the pipeline (job "dependency-audit", docs/ci.md).

Reads every locked dependency (composer.lock, package-lock.json, and the Python tools that .gitlab-ci.yml pins with a
"# renovate: datasource=pypi" comment), asks OSV.dev which known vulnerabilities and malware affect each exact version
(GitHub advisories, PyPA, the OpenSSF malicious packages list) and writes a JSON report for the security gate.

Blocks (exit 1) on any malware and on any High or Critical vulnerability that security/exclusions.json does not
exclude (tool "dependency-audit", id: the advisory as the report names it, path: the package), with the same rule as
tools/security-gate.php. A vulnerability whose severity is unknown counts as High: an advisory nobody rated yet is
read before it is let through.

In a merge request (CI_MERGE_REQUEST_DIFF_BASE_SHA), also reviews what the merge request adds or changes, version by
version (npm may lock several versions of a package): a new dependency, or a new version of one, under a licence
outside the allowed lists (SPDX expression read with its grouping; unreadable: refused) blocks, unless excluded (tool
"dependency-review", id: ecosystem:package); a new or changed npm package that runs an install script is reported.

Exit codes: 0 clean, 1 blocking finding, 2 unreadable input, 75 OSV.dev unreachable (the job retries).
Usage: python3 -I ci/dependency-audit.py REPORT.json
"""

import datetime
import json
import math
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request
from pathlib import Path

OSV = 'https://api.osv.dev/v1'
ROOT = Path(__file__).resolve().parents[1]
BATCH = 500
EXIT_BLOCKED = 1
EXIT_INPUT = 2
EXIT_TEMPFAIL = 75
LEVELS = ['low', 'medium', 'high', 'critical']
BLOCKING = {'high', 'critical'}
# Licences a new dependency may have (SPDX). Production code (Composer "packages") ships with Patrimeter under the MIT
# licence: permissive licences only. Development tools never ship: weak copyleft is accepted for them as well.
PERMISSIVE = {
    '0BSD', 'Apache-2.0', 'BlueOak-1.0.0', 'BSD-2-Clause', 'BSD-3-Clause', 'CC0-1.0', 'ISC', 'MIT', 'MIT-0',
    'PSF-2.0', 'Python-2.0', 'Unlicense', 'Zlib',
}
TOOLS_ONLY = PERMISSIVE | {
    'EPL-2.0', 'LGPL-2.1-only', 'LGPL-2.1-or-later', 'LGPL-3.0-only', 'LGPL-3.0-or-later', 'MPL-2.0', 'OSL-3.0',
}
PYPI_PIN = re.compile(r'# renovate: datasource=pypi depName=(\S+)\n\s+[A-Z0-9_]+: "([^"]+)"')


class Unreachable(Exception):
    """OSV.dev did not answer after the retries."""


def package(ecosystem, name, version, source, scope, licence=None, install_script=False):
    return {
        'ecosystem': ecosystem, 'name': name, 'version': version, 'source': source, 'scope': scope,
        'licence': licence, 'install_script': install_script,
    }


def composer_version(version):
    """Composer writes "v7.4.24" for a tag v7.4.24; OSV compares "7.4.24"."""
    return version[1:] if re.match(r'v\d', version) else version


def read_inventory(read):
    """Every locked dependency; read(path) returns a file's text, or None when the file does not exist."""
    packages = []
    composer = read('composer.lock')
    if composer is not None:
        lock = json.loads(composer)
        for section, scope in [('packages', 'runtime'), ('packages-dev', 'development')]:
            for entry in lock.get(section) or []:
                licence = ' OR '.join(entry.get('license') or []) or None
                packages.append(package('Packagist', entry['name'], composer_version(entry['version']),
                                        'composer.lock', scope, licence))
    npm = read('package-lock.json')
    if npm is not None:
        lock = json.loads(npm)
        for path, entry in (lock.get('packages') or {}).items():
            if not path or entry.get('link') or 'version' not in entry:
                continue
            name = entry.get('name') or path.rsplit('node_modules/', 1)[-1]
            packages.append(package('npm', name, entry['version'], 'package-lock.json',
                                    'development' if entry.get('dev', True) else 'runtime', entry.get('license'),
                                    bool(entry.get('hasInstallScript'))))
    ci = read('.gitlab-ci.yml')
    if ci is not None:
        for name, version in PYPI_PIN.findall(ci):
            packages.append(package('PyPI', name, version, '.gitlab-ci.yml', 'development'))
    unique = {}
    for item in packages:
        unique.setdefault((item['ecosystem'], item['name'], item['version']), item)
    return list(unique.values())


def fetch(url, payload=None, attempts=3):
    """JSON from OSV.dev; retried on a network error, a 429 or a 5xx."""
    data = None if payload is None else json.dumps(payload).encode()
    for attempt in range(attempts):
        request = urllib.request.Request(url, data=data, headers={
            'Content-Type': 'application/json', 'User-Agent': 'patrimeter-ci-dependency-audit'})
        try:
            with urllib.request.urlopen(request, timeout=60) as response:
                return json.load(response)
        except urllib.error.HTTPError as error:
            if error.code != 429 and error.code < 500:
                raise Unreachable(f'{url}: HTTP {error.code}') from error
            reason = f'HTTP {error.code}'
        except (urllib.error.URLError, TimeoutError, ConnectionError) as error:
            reason = str(error)
        if attempt + 1 < attempts:
            time.sleep(2 ** (attempt + 1))
    raise Unreachable(f'{url}: {reason}')


def advisories(packages, get=fetch):
    """Identifiers of the advisories affecting each package, by its key (ecosystem, name, version)."""
    found = {}
    pending = [(item, None) for item in packages]
    while pending:
        batch, pending = pending[:BATCH], pending[BATCH:]
        queries = []
        for item, token in batch:
            query = {'package': {'name': item['name'], 'ecosystem': item['ecosystem']}, 'version': item['version']}
            if token:
                query['page_token'] = token
            queries.append(query)
        results = get(f'{OSV}/querybatch', {'queries': queries}).get('results') or []
        if len(results) != len(batch):
            raise Unreachable('OSV.dev answered a batch of the wrong size')
        for (item, _), result in zip(batch, results):
            key = (item['ecosystem'], item['name'], item['version'])
            found.setdefault(key, []).extend(v['id'] for v in result.get('vulns') or [])
            if result.get('next_page_token'):
                pending.append((item, result['next_page_token']))
    return found


def is_malware(record):
    specific = record.get('database_specific') or {}
    return (record.get('id', '').startswith('MAL-') or 'malicious-packages-origins' in specific
            or 'CWE-506' in (specific.get('cwe_ids') or []))


def roundup(value):
    """CVSS 3.1 Roundup: the smallest number with one decimal that is at least the value."""
    scaled = round(value * 100000)
    return scaled / 100000.0 if scaled % 10000 == 0 else (math.floor(scaled / 10000) + 1) / 10.0


def cvss3_score(vector):
    """Base score of a CVSS 3.0 or 3.1 vector; None if the vector cannot be read."""
    metrics = dict(part.split(':', 1) for part in vector.split('/')[1:] if ':' in part)
    try:
        changed = metrics['S'] == 'C'
        av = {'N': 0.85, 'A': 0.62, 'L': 0.55, 'P': 0.2}[metrics['AV']]
        ac = {'L': 0.77, 'H': 0.44}[metrics['AC']]
        pr = {'N': 0.85, 'L': 0.68 if changed else 0.62, 'H': 0.5 if changed else 0.27}[metrics['PR']]
        ui = {'N': 0.85, 'R': 0.62}[metrics['UI']]
        c, i, a = ({'H': 0.56, 'L': 0.22, 'N': 0.0}[metrics[m]] for m in ('C', 'I', 'A'))
    except KeyError:
        return None
    iss = 1 - (1 - c) * (1 - i) * (1 - a)
    impact = 7.52 * (iss - 0.029) - 3.25 * (iss - 0.02) ** 15 if changed else 6.42 * iss
    if impact <= 0:
        return 0.0
    exploitability = 8.22 * av * ac * pr * ui
    return roundup(min((1.08 if changed else 1.0) * (impact + exploitability), 10))


def level_of_score(score):
    if score >= 9.0:
        return 'critical'
    if score >= 7.0:
        return 'high'
    if score >= 4.0:
        return 'medium'
    return 'low'


def severity(record):
    """low, medium, high, critical, or unknown; malware is always critical."""
    if is_malware(record):
        return 'critical'
    rated = str((record.get('database_specific') or {}).get('severity') or '').upper()
    mapped = {'LOW': 'low', 'MODERATE': 'medium', 'MEDIUM': 'medium', 'HIGH': 'high', 'CRITICAL': 'critical'}
    if rated in mapped:
        return mapped[rated]
    for entry in record.get('severity') or []:
        if entry.get('type') == 'CVSS_V3':
            score = cvss3_score(entry.get('score') or '')
            if score is not None:
                return level_of_score(score)
    return 'unknown'


def fixed_versions(record, item):
    fixed = []
    for affected in record.get('affected') or []:
        target = affected.get('package') or {}
        if target.get('name') != item['name'] or target.get('ecosystem') != item['ecosystem']:
            continue
        for interval in affected.get('ranges') or []:
            fixed += [event['fixed'] for event in interval.get('events') or [] if 'fixed' in event]
    return sorted(set(fixed))


def findings(packages, found, get=fetch):
    """One finding per advisory and package; an advisory and its aliases count once (the rated one is kept)."""
    records = {}
    result = []
    for item in packages:
        ids = found.get((item['ecosystem'], item['name'], item['version'])) or []
        kept = []
        for identifier in ids:
            if identifier not in records:
                records[identifier] = get(f'{OSV}/vulns/{identifier}')
            record = records[identifier]
            if record.get('withdrawn'):
                continue
            kept.append(record)
        # Aliases of one advisory (GHSA, CVE, PYSEC...): keep the most severe, rated record of the group.
        groups = []
        for record in kept:
            names = {record['id'], *(record.get('aliases') or [])}
            group = next((g for g in groups if g['names'] & names), None)
            if group is None:
                groups.append({'names': names, 'records': [record]})
            else:
                group['names'] |= names
                group['records'].append(record)
        for group in groups:
            def rank(record):
                level = severity(record)
                return (is_malware(record), LEVELS.index(level) if level in LEVELS else -1,
                        record['id'].startswith('GHSA-'))
            best = max(group['records'], key=rank)
            level = severity(best)
            malware = any(is_malware(record) for record in group['records'])
            result.append({
                'id': best['id'], 'aliases': sorted(group['names'] - {best['id']}), 'ecosystem': item['ecosystem'],
                'package': item['name'], 'version': item['version'], 'source': item['source'],
                'scope': item['scope'], 'severity': 'critical' if malware else level, 'malware': malware,
                'summary': best.get('summary') or best.get('details', '')[:200],
                'fixed': fixed_versions(best, item),
                'url': f'https://osv.dev/vulnerability/{best["id"]}',
            })
    return result


def load_exclusions(text):
    return [e for e in (json.loads(text).get('exclusions') or []) if isinstance(e, dict)]


def excluded(exclusions, tool, ids, path, today):
    """Same rule as tools/security-gate.php: tool and id match, path empty or equal, a reason and a date not past."""
    for exclusion in exclusions:
        if (exclusion.get('tool') == tool and exclusion.get('id') in ids
                and (exclusion.get('path') or '') in ('', path) and str(exclusion.get('reason') or '').strip()
                and str(exclusion.get('expires') or '') >= today):
            return exclusion
    return None


def licence_allowed(expression, scope):
    """An SPDX expression is allowed when it holds with the allowed licences: one side of an OR, every part of an AND,
    AND binding tighter than OR, parentheses grouping, "WITH exception" keeping its licence. An expression that cannot
    be read is refused: it is read by hand, then excluded if it is fine."""
    if not isinstance(expression, str) or not expression.strip():
        return False
    allowed = PERMISSIVE if scope == 'runtime' else TOOLS_ONLY
    tokens = re.findall(r'\(|\)|[^\s()]+', expression)
    position = 0

    def peek():
        return tokens[position].upper() if position < len(tokens) else None

    def take():
        nonlocal position
        if position >= len(tokens):
            raise ValueError('unexpected end')
        position += 1
        return tokens[position - 1]

    def disjunction():
        value = conjunction()
        while peek() == 'OR':
            take()
            value = conjunction() or value
        return value

    def conjunction():
        value = term()
        while peek() == 'AND':
            take()
            value = term() and value
        return value

    def term():
        token = take()
        if token == '(':
            value = disjunction()
            if take() != ')':
                raise ValueError('unbalanced parentheses')
            return value
        if token == ')' or token.upper() in ('AND', 'OR', 'WITH'):
            raise ValueError(f'unexpected {token}')
        if peek() == 'WITH':
            take()
            exception = take()
            if exception in ('(', ')') or exception.upper() in ('AND', 'OR', 'WITH'):
                raise ValueError(f'unexpected {exception}')
        return token in allowed

    try:
        value = disjunction()
    except ValueError:
        return False
    return value and position == len(tokens)


def review(current, base):
    """Dependencies added, changed and removed by a merge request, and what in them must be read. A package may be
    locked in several versions at once (npm): each version counts, and a new one is read like a new dependency."""
    def versions(packages):
        grouped = {}
        for item in packages:
            grouped.setdefault((item['ecosystem'], item['name']), {})[item['version']] = item
        return grouped

    before, after = versions(base), versions(current)
    added, removed, changed = [], [], []
    for key in sorted(after.keys() | before.keys()):
        old_versions, new_versions = before.get(key, {}), after.get(key, {})
        gone = [old_versions[version] for version in sorted(old_versions.keys() - new_versions.keys())]
        come = [new_versions[version] for version in sorted(new_versions.keys() - old_versions.keys())]
        # A version replaced by another is a change; the versions left over on either side are added or removed.
        pairs = min(len(gone), len(come))
        changed += list(zip(gone[:pairs], come[:pairs]))
        added += come[pairs:]
        removed += gone[pairs:]
    issues = []
    for item in added + [new for _, new in changed]:
        if item['ecosystem'] != 'PyPI' and not licence_allowed(item['licence'], item['scope']):
            issues.append({
                'id': f'{item["ecosystem"]}:{item["name"]}', 'package': item['name'], 'version': item['version'],
                'severity': 'high', 'summary': f'new {item["scope"]} dependency under licence '
                                               f'"{item["licence"] or "unknown"}", outside the allowed list',
            })
    scripts = [item for item in added + [new for _, new in changed] if item['install_script']]
    return {
        'added': [f'{p["ecosystem"]}:{p["name"]}@{p["version"]} ({p["licence"] or "?"})' for p in added],
        'changed': [f'{old["ecosystem"]}:{old["name"]} {old["version"]} -> {new["version"]}' for old, new in changed],
        'removed': [f'{p["ecosystem"]}:{p["name"]}@{p["version"]}' for p in removed],
        'install_scripts': [f'{p["name"]}@{p["version"]}' for p in scripts],
        'findings': issues,
    }


def git_reader(revision):
    """Reads a file at a revision, fetching the revision first when the clone is too shallow to hold it."""
    def read(path):
        for attempt in range(2):
            shown = subprocess.run(['git', 'show', f'{revision}:{path}'], cwd=ROOT, capture_output=True, text=True)
            if shown.returncode == 0:
                return shown.stdout
            exists = subprocess.run(['git', 'cat-file', '-e', f'{revision}^{{commit}}'], cwd=ROOT,
                                    capture_output=True)
            if exists.returncode == 0:
                return None
            if attempt == 0:
                subprocess.run(['git', 'fetch', '--quiet', '--depth=1', 'origin', revision], cwd=ROOT, check=True)
        return None
    return read


def file_reader(path):
    file = ROOT / path
    return file.read_text(encoding='utf-8') if file.is_file() else None


def main(argv):
    if len(argv) != 2:
        print(__doc__.strip().splitlines()[-1], file=sys.stderr)
        return EXIT_INPUT
    report_path = Path(argv[1])
    today = datetime.datetime.now(datetime.timezone.utc).date().isoformat()
    try:
        packages = read_inventory(file_reader)
        exclusions = load_exclusions(file_reader('security/exclusions.json') or '{}')
        base_revision = os.environ.get('CI_MERGE_REQUEST_DIFF_BASE_SHA', '')
        base = read_inventory(git_reader(base_revision)) if re.fullmatch(r'[0-9a-f]{40}', base_revision) else None
    except (ValueError, KeyError, subprocess.CalledProcessError) as error:
        print(f'Unreadable input: {error}', file=sys.stderr)
        return EXIT_INPUT
    try:
        audit = findings(packages, advisories(packages))
    except Unreachable as error:
        print(f'OSV.dev unreachable: {error}', file=sys.stderr)
        return EXIT_TEMPFAIL

    blocking = []
    for finding in audit:
        finding['excluded'] = excluded(exclusions, 'dependency-audit', {finding['id']}, finding['package'],
                                       today) is not None
        if not finding['excluded'] and (finding['malware'] or finding['severity'] in BLOCKING | {'unknown'}):
            blocking.append(finding)
    reviewed = review(packages, base) if base is not None else None
    for issue in (reviewed or {}).get('findings', []):
        issue['excluded'] = excluded(exclusions, 'dependency-review', {issue['id']}, '', today) is not None
        if not issue['excluded']:
            blocking.append(issue)

    counts = {}
    for item in packages:
        counts[item['ecosystem']] = counts.get(item['ecosystem'], 0) + 1
    report = {
        'tool': 'dependency-audit', 'source': 'https://osv.dev', 'date': today, 'packages': counts,
        'findings': audit, 'review': reviewed,
    }
    report_path.parent.mkdir(parents=True, exist_ok=True)
    report_path.write_text(json.dumps(report, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')

    print('Dependencies checked against OSV.dev: ' + ', '.join(f'{n} {e}' for e, n in sorted(counts.items())))
    for finding in sorted(audit, key=lambda f: (f['package'], f['id'])):
        kind = 'MALWARE' if finding['malware'] else finding['severity']
        state = ' (excluded)' if finding['excluded'] else ''
        fixed = f', fixed in {", ".join(finding["fixed"])}' if finding['fixed'] else ''
        print(f'- [{kind}] {finding["package"]}@{finding["version"]} {finding["id"]}{state}: '
              f'{finding["summary"]}{fixed}')
    if reviewed is not None:
        print(f'Merge request: {len(reviewed["added"])} added, {len(reviewed["changed"])} changed, '
              f'{len(reviewed["removed"])} removed dependencies.')
        for label in ('added', 'changed', 'removed'):
            for line in reviewed[label]:
                print(f'  {label}: {line}')
        for line in reviewed['install_scripts']:
            print(f'  install script to read: {line}')
        for issue in reviewed['findings']:
            state = ' (excluded)' if issue['excluded'] else ''
            print(f'- [review] {issue["id"]}{state}: {issue["summary"]}')
    if blocking:
        print(f'Blocked: {len(blocking)} finding(s) to fix or to exclude with a reason (security/exclusions.json).')
        return EXIT_BLOCKED
    print('No blocking finding.')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
