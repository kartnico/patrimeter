"""Offline tests of ci/github-security.py: GitHub's answers are faked, no request leaves the machine."""

import contextlib
import importlib.util
import io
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

SECRET = {'secret_type': 'github_personal_access_token', 'secret_type_display_name': 'GitHub token'}
MALWARE = {'security_advisory': {'ghsa_id': 'GHSA-mal', 'classification': 'malware', 'severity': 'low',
                                 'summary': 'Malware in x'},
           'dependency': {'package': {'name': 'x', 'ecosystem': 'npm'}}}
HIGH = {'security_advisory': {'ghsa_id': 'GHSA-high', 'classification': 'general', 'severity': 'high'},
        'dependency': {'package': {'name': 'z', 'ecosystem': 'composer'}}}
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
        second = self.urls('dependabot') + '&page=2'
        pages = {
            self.urls('secret-scanning'): ([SECRET], None),
            self.urls('dependabot'): ([MALWARE, HIGH], second), second: ([MODERATE], None),
        }

        alerts, off = security.collect('o/r', 't', fake(pages))

        self.assertEqual([], off)
        self.assertEqual([('secret-scanning', 'github_personal_access_token', 'critical', False),
                          ('dependabot', 'GHSA-mal', 'critical', True), ('dependabot', 'GHSA-high', 'high', False),
                          ('dependabot', 'GHSA-mod', 'medium', False)],
                         [(a['feature'], a['id'], a['severity'], a['malware']) for a in alerts])
        self.assertEqual('x', alerts[1]['path'])

    def test_a_feature_turned_off_does_not_hide_the_others(self):
        pages = {self.urls('dependabot'): ([HIGH], None)}

        alerts, off = security.collect('o/r', 't', fake(pages, disabled=['secret-scanning']))

        self.assertEqual((['GHSA-high'], ['secret-scanning']), ([a['id'] for a in alerts], off))

    def test_nothing_that_needs_github_actions_is_asked_for(self):
        self.assertEqual(['secret-scanning', 'dependabot'], list(security.FEATURES))


class MainTest(unittest.TestCase):
    def run_main(self, environment, alerts=(), off=()):
        with tempfile.TemporaryDirectory() as directory, patch.dict(os.environ, environment, clear=True), \
                patch.object(security, 'collect', return_value=(list(alerts), list(off))):
            report = Path(directory) / 'github.json'
            with contextlib.redirect_stdout(io.StringIO()) as log:
                code = security.main(['github-security.py', str(report)])
            self.log = log.getvalue()
            return code, json.loads(report.read_text())

    def test_without_a_token_nothing_is_pretended(self):
        code, report = self.run_main({'GITHUB_REPOSITORY': 'o/r'})

        self.assertEqual(0, code)
        self.assertFalse(report['configured'])

    def test_what_is_off_on_github_is_said_and_does_not_block(self):
        code, report = self.run_main({'GITHUB_REPOSITORY': 'o/r', 'GITHUB_SECURITY_TOKEN': 't'}, off=['dependabot'])

        self.assertEqual((0, ['dependabot']), (code, report['off']))
        self.assertIn('secret-scanning 0, dependabot not read (off on GitHub, or closed to the token)', self.log)

    def test_malware_and_high_alerts_block(self):
        for item in [security.dependabot(MALWARE), security.dependabot(HIGH), security.secret_scanning(SECRET)]:
            code, report = self.run_main({'GITHUB_REPOSITORY': 'o/r', 'GITHUB_SECURITY_TOKEN': 't'}, [item])
            self.assertEqual(1, code, item)
            self.assertTrue(report['configured'])

    def test_medium_alerts_do_not_block(self):
        code, _ = self.run_main({'GITHUB_REPOSITORY': 'o/r', 'GITHUB_SECURITY_TOKEN': 't'},
                                [security.dependabot(MODERATE)])

        self.assertEqual(0, code)

    def test_a_justified_exclusion_lifts_the_block(self):
        item = security.dependabot(HIGH)
        exclusion = {'tool': 'github', 'id': 'GHSA-high', 'path': 'z', 'reason': 'Checked.', 'expires': '2999-01-01'}

        self.assertTrue(security.excluded([exclusion], item, '2026-12-12'))
        self.assertFalse(security.excluded([{**exclusion, 'expires': '2020-01-01'}], item, '2026-12-12'))
        self.assertFalse(security.excluded([{**exclusion, 'reason': ''}], item, '2026-12-12'))


if __name__ == '__main__':
    unittest.main()
