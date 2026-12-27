"""Offline tests of the robot that prepares and tags the corrective versions of `stable` (ci/stable-patch.py)."""

import base64
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import importlib.util
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
import threading
import unittest
from unittest.mock import patch


ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('stable_patch', ROOT / 'ci/stable-patch.py')
robot = importlib.util.module_from_spec(spec)
spec.loader.exec_module(robot)
PROJECT = 'https://gitlab.example.org/group/project'
REMOTE = PROJECT + '.git'
LOCKED = 'composer.lock\nTHIRD-PARTY-LICENSES.md'


class StablePatchTest(unittest.TestCase):
    def setUp(self):
        self.directory = Path(tempfile.mkdtemp())
        self.addCleanup(shutil.rmtree, self.directory)
        self.addCleanup(os.chdir, os.getcwd())
        os.chdir(self.directory)
        Path('VERSION').write_text('4.2.1\n')
        for name in ('CHANGELOG.md', 'CHANGELOG.en.md'):
            Path(name).write_text('# Changelog\n\n## [4.2.1] - 2026-12-20\n\n- Before\n\n'
                                  '[4.2.1]: https://github.com/group/project/compare/v4.2.0...v4.2.1\n')

    def run_robot(self, answers, advisories):
        """Runs the robot; its git commands, those that reach GitLab marked with the credentials they use."""
        commands = []

        def git(*args):
            options = []
            while args[0] == '-c':
                options.append(args[1])
                args = args[2:]
            alone = options == [f'url.{REMOTE}.insteadOf={REMOTE}', 'credential.helper=']
            commands.append(('robot ' if alone else 'job ' if REMOTE in args else '') + ' '.join(args))
            return answers.get(' '.join(args), '')

        environment = {'CI_COMMIT_SHA': 'new', 'CI_PROJECT_URL': PROJECT}
        with patch.object(robot, 'git', git), patch.dict(os.environ, environment), \
                patch.object(robot, 'advisories', lambda ref, _directory: advisories[ref]):
            robot.main()
        return commands

    def answers(self, **more):
        return {'rev-parse FETCH_HEAD': 'new', 'tag --sort=-v:refname': 'v4.2.1\nv4.2.0', 'rev-parse v4.2.1^{}': 'old',
                **more}

    def test_a_dependency_fix_becomes_a_merge_request(self):
        commands = self.run_robot(self.answers(**{'diff --name-only v4.2.1 new': LOCKED}),
                                  {'v4.2.1': {('twig/twig', 'PKSA-1')}, 'new': set()})
        self.assertEqual('4.2.2\n', Path('VERSION').read_text())
        for name, note in (('CHANGELOG.md', '### 🔒 Sécurité\n\n- security(dépendances): correctifs de sécurité de twig/twig'),
                           ('CHANGELOG.en.md', '### 🔒 Security\n\n- security(deps): security fixes of twig/twig')):
            text = Path(name).read_text()
            self.assertLess(text.index('## [4.2.2] - '), text.index('## [4.2.1] - '))
            self.assertIn(f'\n{note}\n', text)
            self.assertIn('\n[4.2.2]: https://github.com/group/project/compare/v4.2.1...v4.2.2\n[4.2.1]: ', text)
        self.assertEqual([], [command for command in commands if command.startswith('job ')], 'the token of the job cannot push')
        self.assertTrue(commands[-1].startswith('robot push -o merge_request.create -o merge_request.target=stable'))
        self.assertTrue(commands[-1].endswith(f'{REMOTE} HEAD:refs/heads/release/security-v4.2.2'))

    def test_the_release_commit_is_tagged(self):
        Path('VERSION').write_text('4.2.2\n')
        commands = self.run_robot(self.answers(**{'diff --name-only v4.2.1 new^': LOCKED,
                                                  'diff --name-only new^ new': 'CHANGELOG.en.md\nCHANGELOG.md\nVERSION'}),
                                  {'v4.2.1': {('twig/twig', 'PKSA-1')}, 'new^': set()})
        self.assertEqual(['tag -a v4.2.2 -m Patrimeter 4.2.2 new', f'robot push {REMOTE} refs/tags/v4.2.2'], commands[-2:])

    def test_nothing_is_released_for_another_change_or_without_a_vulnerability(self):
        found = {'v4.2.1': {('twig/twig', 'PKSA-1')}, 'new': set()}
        for files, advisories in ((LOCKED + '\nsrc/Kernel.php', found), (LOCKED, {**found, 'v4.2.1': set()})):
            commands = self.run_robot(self.answers(**{'diff --name-only v4.2.1 new': files}), advisories)
            self.assertEqual([], [command for command in commands if 'push' in command])
        with self.assertRaisesRegex(RuntimeError, 'advisories remain'):
            self.run_robot(self.answers(**{'diff --name-only v4.2.1 new': LOCKED}), {**found, 'new': found['v4.2.1']})

    @unittest.skipUnless(shutil.which('git'), 'git is not in the image of the CI job')
    def test_git_sends_the_token_of_the_robot_whatever_the_runner_configured(self):
        seen = []

        class GitLab(BaseHTTPRequestHandler):
            def do_GET(self):
                given = self.headers.get('Authorization')
                self.send_response(401 if given is None else 403)
                if given is None:
                    self.send_header('WWW-Authenticate', 'Basic realm="GitLab"')
                else:
                    seen.append(base64.b64decode(given.split()[1]).decode())
                self.end_headers()

            def log_message(self, *_args):
                pass

        server = ThreadingHTTPServer(('127.0.0.1', 0), GitLab)
        threading.Thread(target=server.serve_forever, daemon=True).start()
        self.addCleanup(server.server_close)
        self.addCleanup(server.shutdown)
        host = f'127.0.0.1:{server.server_port}'
        askpass = self.directory / 'askpass'
        askpass.write_text('#!/bin/sh\ncase "$1" in *Username*) echo oauth2;; *) echo robot;; esac\n')
        askpass.chmod(0o700)
        left_by_the_runner = {
            f'url.http://gitlab-ci-token:job@{host}.insteadOf': f'http://{host}',
            f'credential.http://{host}.helper': '!f() { echo username=gitlab-ci-token; echo password=job; }; f',
        }
        environment = {'HOME': str(self.directory), 'GIT_CONFIG_NOSYSTEM': '1', 'GIT_ASKPASS': str(askpass), 'GIT_TERMINAL_PROMPT': '0'}
        for key, value in left_by_the_runner.items():
            with self.subTest(key), patch.dict(os.environ, environment):
                shutil.rmtree('.git', ignore_errors=True)
                subprocess.run(['git', 'init', '--quiet'], check=True)
                subprocess.run(['git', 'config', key, value], check=True)
                seen.clear()
                with self.assertRaises(subprocess.CalledProcessError), patch('sys.stderr'):
                    robot.remote_git(f'http://{host}/group/project.git', 'ls-remote', f'http://{host}/group/project.git')
                self.assertEqual(['oauth2:robot'], seen[:1])


if __name__ == '__main__':
    unittest.main()
