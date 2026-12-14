"""Offline tests of ci/github-security.py: GitHub's answers are faked, no request leaves the machine."""

import importlib.util
import json
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('github_security', ROOT / 'ci/github-security.py')
security = importlib.util.module_from_spec(spec)
spec.loader.exec_module(security)

CODE = {'rule': {'id': 'js/xss', 'description': 'Cross-site scripting', 'severity': 'error',
                 'security_severity_level': 'high'},
        'tool': {'name': 'CodeQL'}, 'most_recent_instance': {'location': {'path': 'assets/js/app.js'}},
        'html_url': 'https://github.com/o/r/security/code-scanning/1'}
QUALITY = {'rule': {'id': 'js/unused-local-variable', 'severity': 'note'}, 'tool': {'name': 'CodeQL'}}
SECRET = {'secret_type': 'github_personal_access_token', 'secret_type_display_name': 'GitHub token'}
MALWARE = {'security_advisory': {'ghsa_id': 'GHSA-mal', 'classification': 'malware', 'severity': 'low',
                                 'summary': 'Malware in x'},
           'dependency': {'package': {'name': 'x', 'ecosystem': 'npm'}}}
MODERATE = {'security_advisory': {'ghsa_id': 'GHSA-mod', 'classification': 'general', 'severity': 'medium'},
            'dependency': {'package': {'name': 'y', 'ecosystem': 'composer'}}}


def fake(pages, disabled=()):
    def fetch(url, token):
        for feature in disabled:
            if f'/{feature}/' in url:
                raise security.Disabled('HTTP 404')
        return pages[url]
    return fetch


class CollectTest(unittest.TestCase):
    def urls(self, feature):
        return f'{security.API}/repos/o/r/{security.FEATURES[feature]}'

    def test_alerts_of_every_page_and_feature(self):
        second = self.urls('code-scanning') + '&page=2'
        pages = {
            self.urls('code-scanning'): ([CODE], second), second: ([QUALITY], None),
            self.urls('secret-scanning'): ([SECRET], None),
            self.urls('dependabot'): ([MALWARE, MODERATE], None),
        }

        alerts = security.collect('o/r', 't', fake(pages))

        self.assertEqual([('code-scanning', 'js/xss', 'high', False), ('code-scanning', 'js/unused-local-variable',
                          'low', False), ('secret-scanning', 'github_personal_access_token', 'critical', False),
                          ('dependabot', 'GHSA-mal', 'critical', True), ('dependabot', 'GHSA-mod', 'medium', False)],
                         [(a['feature'], a['id'], a['severity'], a['malware']) for a in alerts])
        self.assertEqual('assets/js/app.js', alerts[0]['path'])

    def test_a_feature_turned_off_is_a_blocking_alert(self):
        pages = {self.urls('secret-scanning'): ([], None), self.urls('dependabot'): ([], None)}

        alerts = security.collect('o/r', 't', fake(pages, disabled=['code-scanning']))

        self.assertEqual([('not-enabled:code-scanning', 'high')], [(a['id'], a['severity']) for a in alerts])


class MainTest(unittest.TestCase):
    def run_main(self, environment, alerts=()):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, environment, clear=True), \
                patch.object(security, 'collect', return_value=list(alerts)):
            report = Path(directory) / 'github.json'
            code = security.main(['github-security.py', str(report)])
            return code, json.loads(report.read_text())

    def test_without_a_token_nothing_is_pretended(self):
        code, report = self.run_main({'GITHUB_REPOSITORY': 'o/r'})

        self.assertEqual(0, code)
        self.assertFalse(report['configured'])

    def test_malware_and_high_alerts_block(self):
        for item in [security.dependabot(MALWARE), security.code_scanning(CODE), security.secret_scanning(SECRET)]:
            code, report = self.run_main({'GITHUB_REPOSITORY': 'o/r', 'GITHUB_SECURITY_TOKEN': 't'}, [item])
            self.assertEqual(1, code, item)
            self.assertTrue(report['configured'])

    def test_medium_alerts_do_not_block(self):
        code, _ = self.run_main({'GITHUB_REPOSITORY': 'o/r', 'GITHUB_SECURITY_TOKEN': 't'},
                                [security.dependabot(MODERATE)])

        self.assertEqual(0, code)

    def test_a_justified_exclusion_lifts_the_block(self):
        item = security.code_scanning(CODE)
        exclusion = {'tool': 'github', 'id': 'js/xss', 'path': 'assets/js/app.js', 'reason': 'Checked.',
                     'expires': '2999-01-01'}

        self.assertTrue(security.excluded([exclusion], item, '2026-12-12'))
        self.assertFalse(security.excluded([{**exclusion, 'expires': '2020-01-01'}], item, '2026-12-12'))
        self.assertFalse(security.excluded([{**exclusion, 'reason': ''}], item, '2026-12-12'))


if __name__ == '__main__':
    unittest.main()
