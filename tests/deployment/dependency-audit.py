"""Offline tests of ci/dependency-audit.py: no request leaves the machine (OSV.dev answers are faked)."""

import importlib.util
import json
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('dependency_audit', ROOT / 'ci/dependency-audit.py')
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)

COMPOSER = json.dumps({
    'packages': [{'name': 'symfony/http-kernel', 'version': 'v7.4.24', 'license': ['MIT']}],
    'packages-dev': [{'name': 'phpunit/phpunit', 'version': '12.5.0', 'license': ['BSD-3-Clause']}],
})
NPM = json.dumps({'lockfileVersion': 3, 'packages': {
    '': {'name': 'root'},
    'node_modules/flatmap-stream': {'version': '0.1.1', 'license': 'MIT', 'dev': True},
    'node_modules/a/node_modules/b': {'version': '1.0.0', 'license': '(MIT OR GPL-3.0-only)', 'dev': True,
                                      'hasInstallScript': True},
    'node_modules/linked': {'link': True, 'resolved': 'packages/linked'},
}})
CI = '  # renovate: datasource=pypi depName=semgrep\n  SEMGREP_VERSION: "1.185.0"\n'


def reader(files):
    return lambda path: files.get(path)


class FakeOsv:
    """OSV.dev with a few advisories: a malware entry, an advisory and its alias, an unrated one."""

    RECORDS = {
        'MAL-2025-1': {'id': 'MAL-2025-1', 'summary': 'Malicious code in flatmap-stream',
                       'database_specific': {'malicious-packages-origins': []}},
        'GHSA-aaaa': {'id': 'GHSA-aaaa', 'aliases': ['CVE-2026-1'], 'summary': 'Header injection',
                      'database_specific': {'severity': 'MODERATE'},
                      'affected': [{'package': {'name': 'symfony/http-kernel', 'ecosystem': 'Packagist'},
                                    'ranges': [{'events': [{'introduced': '0'}, {'fixed': '7.4.25'}]}]}]},
        'CVE-2026-1': {'id': 'CVE-2026-1', 'aliases': ['GHSA-aaaa'], 'summary': 'Same flaw, unrated'},
        'PYSEC-1': {'id': 'PYSEC-1', 'summary': 'Unrated flaw',
                    'severity': [{'type': 'CVSS_V3', 'score': 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H'}]},
        'GHSA-gone': {'id': 'GHSA-gone', 'withdrawn': '2026-01-01T00:00:00Z'},
    }
    AFFECTED = {
        ('npm', 'flatmap-stream'): ['MAL-2025-1'],
        ('Packagist', 'symfony/http-kernel'): ['GHSA-aaaa', 'CVE-2026-1', 'GHSA-gone'],
        ('PyPI', 'semgrep'): ['PYSEC-1'],
    }

    def __init__(self):
        self.calls = []

    def __call__(self, url, payload=None):
        self.calls.append(url)
        if url.endswith('/querybatch'):
            return {'results': [{'vulns': [{'id': i} for i in self.AFFECTED.get(
                (q['package']['ecosystem'], q['package']['name']), [])]} for q in payload['queries']]}
        return self.RECORDS[url.rsplit('/', 1)[1]]


class InventoryTest(unittest.TestCase):
    def test_every_lock_file_and_pinned_tool(self):
        packages = audit.read_inventory(reader({'composer.lock': COMPOSER, 'package-lock.json': NPM,
                                                '.gitlab-ci.yml': CI}))
        keys = {(p['ecosystem'], p['name'], p['version'], p['scope']) for p in packages}

        self.assertEqual({
            ('Packagist', 'symfony/http-kernel', '7.4.24', 'runtime'),
            ('Packagist', 'phpunit/phpunit', '12.5.0', 'development'),
            ('npm', 'flatmap-stream', '0.1.1', 'development'),
            ('npm', 'b', '1.0.0', 'development'),
            ('PyPI', 'semgrep', '1.185.0', 'development'),
        }, keys)

    def test_missing_files_give_an_empty_inventory(self):
        self.assertEqual([], audit.read_inventory(reader({})))


class FindingsTest(unittest.TestCase):
    def setUp(self):
        self.packages = audit.read_inventory(reader({'composer.lock': COMPOSER, 'package-lock.json': NPM,
                                                     '.gitlab-ci.yml': CI}))
        osv = FakeOsv()
        self.findings = {f['package']: f for f in audit.findings(self.packages, audit.advisories(self.packages, osv),
                                                                 osv)}

    def test_malware_is_critical(self):
        finding = self.findings['flatmap-stream']

        self.assertTrue(finding['malware'])
        self.assertEqual('critical', finding['severity'])

    def test_an_advisory_and_its_alias_count_once_with_the_rated_record(self):
        finding = self.findings['symfony/http-kernel']

        self.assertEqual('GHSA-aaaa', finding['id'])
        self.assertEqual(['CVE-2026-1'], finding['aliases'])
        self.assertEqual('medium', finding['severity'])
        self.assertEqual(['7.4.25'], finding['fixed'])

    def test_a_cvss_vector_rates_an_advisory_without_severity(self):
        self.assertEqual('critical', self.findings['semgrep']['severity'])

    def test_withdrawn_advisories_are_ignored(self):
        ids = [f['id'] for f in self.findings.values()]

        self.assertNotIn('GHSA-gone', ids)
        self.assertEqual(3, len(ids))


class ScoreTest(unittest.TestCase):
    def test_reference_scores_of_cvss_3_1(self):
        for vector, score in [
            ('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H', 9.8),
            ('CVSS:3.1/AV:N/AC:L/PR:N/UI:R/S:C/C:L/I:L/A:N', 6.1),
            ('CVSS:3.1/AV:L/AC:L/PR:L/UI:N/S:U/C:H/I:N/A:N', 5.5),
            ('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:C/C:H/I:H/A:H', 10.0),
            ('CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:N/A:N', 0.0),
        ]:
            self.assertEqual(score, audit.cvss3_score(vector), vector)

    def test_an_unreadable_vector_has_no_score(self):
        self.assertIsNone(audit.cvss3_score('CVSS:3.1/AV:X'))

    def test_unrated_records_have_an_unknown_severity(self):
        self.assertEqual('unknown', audit.severity({'id': 'PYSEC-2'}))


class ExclusionTest(unittest.TestCase):
    EXCLUSION = {'tool': 'dependency-audit', 'id': 'GHSA-aaaa', 'path': 'symfony/http-kernel',
                 'reason': 'Not reachable: checked.', 'expires': '2999-01-01'}

    def test_the_reported_advisory_matches_a_justified_exclusion(self):
        self.assertIsNotNone(audit.excluded([self.EXCLUSION], 'dependency-audit', {'GHSA-aaaa'},
                                            'symfony/http-kernel', '2026-12-12'))
        self.assertIsNotNone(audit.excluded([{**self.EXCLUSION, 'path': ''}], 'dependency-audit', {'GHSA-aaaa'},
                                            'symfony/http-kernel', '2026-12-12'))

    def test_expired_unjustified_or_foreign_exclusions_do_not_apply(self):
        for change in [{'expires': '2026-01-01'}, {'reason': ' '}, {'path': 'other/package'},
                       {'tool': 'semgrep'}]:
            self.assertIsNone(audit.excluded([{**self.EXCLUSION, **change}], 'dependency-audit', {'GHSA-aaaa'},
                                             'symfony/http-kernel', '2026-12-12'), change)


class ReviewTest(unittest.TestCase):
    def test_new_dependencies_are_checked_against_the_licence_lists(self):
        base = audit.read_inventory(reader({'composer.lock': json.dumps({'packages': [], 'packages-dev': []})}))
        current = audit.read_inventory(reader({'composer.lock': json.dumps({
            'packages': [{'name': 'a/copyleft', 'version': '1.0.0', 'license': ['GPL-3.0-only']},
                         {'name': 'a/permissive', 'version': '1.0.0', 'license': ['MIT']},
                         {'name': 'a/weak', 'version': '1.0.0', 'license': ['MPL-2.0']}],
            'packages-dev': [{'name': 'a/tool', 'version': '1.0.0', 'license': ['MPL-2.0']},
                             {'name': 'a/unknown', 'version': '1.0.0'}],
        })}))

        result = audit.review(current, base)

        self.assertEqual(['Packagist:a/copyleft', 'Packagist:a/unknown', 'Packagist:a/weak'],
                         sorted(issue['id'] for issue in result['findings']))
        self.assertEqual(5, len(result['added']))

    def test_changed_packages_with_an_install_script_are_listed(self):
        base = audit.read_inventory(reader({'package-lock.json': json.dumps({'packages': {
            'node_modules/b': {'version': '0.9.0', 'license': 'MIT', 'hasInstallScript': True}}})}))
        current = audit.read_inventory(reader({'package-lock.json': json.dumps({'packages': {
            'node_modules/b': {'version': '1.0.0', 'license': 'MIT', 'hasInstallScript': True}}})}))

        result = audit.review(current, base)

        self.assertEqual(['npm:b 0.9.0 -> 1.0.0'], result['changed'])
        self.assertEqual(['b@1.0.0'], result['install_scripts'])
        self.assertEqual([], result['findings'])

    def test_a_second_version_of_a_package_is_reviewed(self):
        def lock(*versions):
            return reader({'package-lock.json': json.dumps({'packages': {
                path: {'version': version, 'license': licence, 'hasInstallScript': script}
                for path, version, licence, script in versions}})})
        base = audit.read_inventory(lock(('node_modules/b', '1.0.0', 'MIT', False)))
        current = audit.read_inventory(lock(('node_modules/b', '1.0.0', 'MIT', False),
                                            ('node_modules/a/node_modules/b', '2.0.0', 'GPL-3.0-only', True)))

        result = audit.review(current, base)

        self.assertEqual(['npm:b@2.0.0 (GPL-3.0-only)'], result['added'])
        self.assertEqual(['b@2.0.0'], result['install_scripts'])
        self.assertEqual(['npm:b'], [issue['id'] for issue in result['findings']])

    def test_a_changed_version_under_another_licence_is_reported(self):
        base = audit.read_inventory(reader({'package-lock.json': json.dumps({'packages': {
            'node_modules/c': {'version': '1.0.0', 'license': 'MIT', 'dev': False}}})}))
        current = audit.read_inventory(reader({'package-lock.json': json.dumps({'packages': {
            'node_modules/c': {'version': '2.0.0', 'license': 'GPL-3.0-only', 'dev': False}}})}))

        result = audit.review(current, base)

        self.assertEqual(['npm:c 1.0.0 -> 2.0.0'], result['changed'])
        self.assertEqual(['npm:c'], [issue['id'] for issue in result['findings']])

    def test_spdx_expressions(self):
        self.assertTrue(audit.licence_allowed('(MIT OR GPL-3.0-only)', 'runtime'))
        self.assertTrue(audit.licence_allowed('MIT AND ISC', 'runtime'))
        self.assertFalse(audit.licence_allowed('MIT AND GPL-3.0-only', 'runtime'))
        self.assertTrue(audit.licence_allowed('Apache-2.0 WITH LLVM-exception', 'runtime'))
        self.assertFalse(audit.licence_allowed(None, 'development'))
        # Parentheses group, and AND binds tighter than OR.
        self.assertFalse(audit.licence_allowed('(MIT OR ISC) AND GPL-3.0-only', 'runtime'))
        self.assertTrue(audit.licence_allowed('MIT OR ISC AND GPL-3.0-only', 'runtime'))
        self.assertTrue(audit.licence_allowed('(Apache-2.0 OR MIT) AND (BSD-3-Clause OR GPL-2.0-only)', 'runtime'))
        self.assertFalse(audit.licence_allowed('GPL-2.0-only WITH Classpath-exception-2.0', 'runtime'))
        # An expression that cannot be read is refused.
        for unreadable in ['(MIT', 'MIT)', 'MIT OR', 'AND MIT', 'MIT WITH', {'type': 'MIT'}]:
            self.assertFalse(audit.licence_allowed(unreadable, 'runtime'), unreadable)


if __name__ == '__main__':
    unittest.main()
