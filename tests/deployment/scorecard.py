"""Offline tests of ci/scorecard.py: the Vulnerabilities check taken from the local run, and the score recomputed."""

import importlib.util
from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('scorecard', ROOT / 'ci/scorecard.py')
scorecard = importlib.util.module_from_spec(spec)
spec.loader.exec_module(scorecard)

# Result of Scorecard 5.7 on this project, 20/12/2026: its own score is 5.4.
SCORES = {'Binary-Artifacts': 10, 'Branch-Protection': 4, 'CI-Tests': 2, 'CII-Best-Practices': 0, 'Code-Review': 2,
          'Dependency-Update-Tool': 10, 'Fuzzing': 0, 'License': 10, 'Maintained': 0, 'Pinned-Dependencies': 10,
          'Security-Policy': 10}
FAILED = {'name': 'Vulnerabilities', 'score': -1, 'reason': 'internal error: vulnerabilitiesClient.ListUnfixed'
          'Vulnerabilities: osvscanner.DoScan: openat proc/tty/driver/.gitignore: permission denied'}
REMOTE = {'score': 5.4, 'checks': [{'name': name, 'score': value, 'reason': ''} for name, value in SCORES.items()]
          + [FAILED]}
LOCAL = {'score': 10, 'checks': [{'name': 'Vulnerabilities', 'score': 10, 'reason': '0 existing vulnerabilities'}]}


class ScorecardTest(unittest.TestCase):
    def test_the_score_is_the_one_of_scorecard(self):
        self.assertEqual(5.4, scorecard.score(REMOTE['checks']))

    def test_the_local_check_replaces_the_failed_one(self):
        self.assertTrue(scorecard.failed(REMOTE))

        result = scorecard.with_vulnerabilities(REMOTE, LOCAL)

        self.assertEqual(5.9, result['score'])
        self.assertIn(LOCAL['checks'][0], result['checks'])
        self.assertNotIn(FAILED, result['checks'])
        self.assertFalse(scorecard.failed(result, None))

    def test_the_result_is_kept_when_the_weights_no_longer_give_the_score(self):
        for remote in ({**REMOTE, 'score': 6.1}, {**REMOTE, 'checks': REMOTE['checks'] + [{'name': 'New', 'score': 3}]}):
            self.assertIs(remote, scorecard.with_vulnerabilities(remote, LOCAL))

    def test_a_local_run_without_result_changes_nothing(self):
        for local in (None, {'checks': [{**FAILED}]}):
            self.assertIs(REMOTE, scorecard.with_vulnerabilities(REMOTE, local))


if __name__ == '__main__':
    unittest.main()
