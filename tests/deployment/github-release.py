"""Offline GitHub publication tests; neither Git nor HTTPS writes to a remote."""

import hashlib
import importlib.util
import io
import json
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import unittest
from unittest.mock import patch
from uuid import uuid4


ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('github_release', ROOT / 'ci/github-release.py')
release = importlib.util.module_from_spec(spec)
spec.loader.exec_module(release)
TAG = 'v1.2.3'
REPO = 'example/project'


class FakeGitHub:
    """Releases of the API as GitHub keeps them: a tag only leads to a published one, the list also shows drafts."""

    def __init__(self, *releases):
        self.releases = list(releases)
        self.writes = []
        self.broken = False

    def request(self, method, path, payload=None, content=None):
        root = f'/repos/{REPO}/releases'
        if method != 'GET':
            self.writes.append(f'{method} {path.removeprefix(root)}')
        if path == f'{root}/tags/{TAG}':
            return next((r for r in self.releases if r['tag_name'] == TAG and not r['draft']), None)
        if method == 'GET' and path.startswith(f'{root}?'):
            return self.releases
        if method == 'POST' and path == root:
            self.releases.append({'id': 7, 'assets': [], **payload})
            return self.releases[-1]
        if method == 'DELETE':
            for release_ in self.releases:
                release_['assets'] = [a for a in release_['assets'] if path != f"{root}/assets/{a['id']}"]
            return None
        target = next(r for r in self.releases if path.startswith(f"{root}/{r['id']}"))
        if method == 'PATCH':
            target.update(payload)
            return target
        if self.broken:
            raise RuntimeError('GitHub Release POST failed: HTTP 502')
        name = path.split('?name=')[1]
        assert name not in [a['name'] for a in target['assets']], 'GitHub refuses a second file of the same name'
        target['assets'].append({'id': 70 + len(self.writes), 'name': name, 'state': 'uploaded',
                                 'digest': 'sha256:' + hashlib.sha256(content).hexdigest(), 'draft': target['draft']})
        return target['assets'][-1]


class ReleaseTest(unittest.TestCase):
    BODY = ('## Ce qui change\n\n### Évolution\n\n- "ok"\n\n## What\'s Changed\n\n### Change\n\n- "ok"'
            f'\n\n**Full Changelog**: https://github.com/{REPO}/compare/v1.2.2...{TAG}')

    def setUp(self):
        self.directory = ROOT / ('.github-release-test-' + uuid4().hex)
        self.directory.mkdir()
        self.addCleanup(shutil.rmtree, self.directory)
        for name, entry in [('CHANGELOG.md', 'Évolution'), ('CHANGELOG.en.md', 'Change')]:
            (self.directory / name).write_text(f'## [1.2.30] - 2026-11-29\n\nLater\n\n'
                                               f'## [1.2.3] - 2026-11-28\n\n### {entry}\n\n- "ok"\n\n'
                                               '## [1.2.2] - 2026-11-27\n\nBefore\n\n'
                                               '[1.2.3]: https://example.org\n', encoding='utf-8')
        self.files = [self.directory / 'patrimeter-v1.2.3.tar.gz', self.directory / 'patrimeter-v1.2.3.tar.gz.sha256']
        for file in self.files:
            file.write_bytes(file.name.encode())

    def publish(self, github=None):
        with patch.object(release, 'request', (github or FakeGitHub()).request):
            release.publish(self.directory, REPO, TAG, self.files)

    def assertComplete(self, github):
        published = [r for r in github.releases if r['tag_name'] == TAG]
        self.assertEqual(1, len(published))
        self.assertEqual(('Patrimeter v1.2.3', self.BODY, False), (published[0]['name'], published[0]['body'], published[0]['draft']))
        self.assertEqual({f.name: 'sha256:' + hashlib.sha256(f.read_bytes()).hexdigest() for f in self.files},
                         {a['name']: a['digest'] for a in published[0]['assets']})

    def test_a_version_appears_with_its_files_then_nothing_changes(self):
        github = FakeGitHub({'id': 6, 'tag_name': 'v1.2.2', 'draft': False, 'body': 'older', 'assets': []})
        self.publish(github)
        self.assertComplete(github)
        self.assertEqual([True, True], [a['draft'] for a in github.releases[1]['assets']], 'attached before publishing')
        self.assertEqual([], github.releases[0]['assets'], 'the other versions are left alone')
        github.writes.clear()
        self.publish(github)
        self.assertEqual([], github.writes)

    def test_an_interrupted_publication_resumes(self):
        github = FakeGitHub()
        github.broken = True
        with self.assertRaisesRegex(RuntimeError, '502'):
            self.publish(github)
        self.assertTrue(github.releases[0]['draft'], 'nobody sees a version without its archive')
        # The upload cut short left an incomplete file, which GitHub keeps under its name.
        github.releases[0]['assets'] = [{'id': 1, 'name': self.files[0].name, 'state': 'starter', 'digest': None}]
        github.broken = False
        self.publish(github)
        self.assertComplete(github)

    def test_a_published_version_is_corrected_in_place(self):
        github = FakeGitHub({'id': 7, 'tag_name': TAG, 'name': TAG, 'draft': False, 'body': 'obsolete', 'assets': [
            {'id': 1, 'name': self.files[0].name, 'state': 'uploaded', 'digest': 'sha256:other'},
            {'id': 2, 'name': 'added-by-hand.txt', 'state': 'uploaded', 'digest': 'sha256:hand'}]})
        self.publish(github)
        github.releases[0]['assets'] = [a for a in github.releases[0]['assets'] if a['id'] != 2]
        self.assertComplete(github)
        self.assertNotIn('DELETE /assets/2', github.writes)

    def test_the_first_version_has_nothing_to_compare_with(self):
        for name in ('CHANGELOG.md', 'CHANGELOG.en.md'):
            (self.directory / name).write_text('## [1.2.3] - 2026-11-28\n\n- "ok"\n')
        self.assertEqual('## Ce qui change\n\n- "ok"\n\n## What\'s Changed\n\n- "ok"', release.notes(self.directory, REPO, TAG))

    def test_an_entry_keeps_to_one_line(self):
        """GitHub shows each line break of a release as one: the wrapping of the changelog stays out of it."""
        for name in ('CHANGELOG.md', 'CHANGELOG.en.md'):
            (self.directory / name).write_text('## [1.2.3] - 2026-11-28\n\n### Fixes\n\n- fix(a): one sentence\n  that goes on\n  and on\n- fix(b): "ok"\n')
        self.assertEqual(2, release.notes(self.directory, REPO, TAG).count('- fix(a): one sentence that goes on and on\n- fix(b): "ok"'))

    def test_missing_translation_never_calls_api(self):
        (self.directory / 'CHANGELOG.en.md').write_text('## [1.2.30] - 2026-11-29\nLater\n')
        with patch.object(release, 'request') as api, self.assertRaises(ValueError):
            self.publish()
        api.assert_not_called()

    def test_only_lookup_404_means_absent(self):
        with patch.dict(os.environ, GITHUB_PUBLISH_TOKEN='offline'), patch.object(release, 'HTTPSConnection') as https:
            connection = https.return_value
            for method, status in [('GET', 403), ('GET', 500), ('POST', 422), ('PATCH', 404), ('DELETE', 404), ('GET', 404)]:
                connection.getresponse.return_value.status = status
                if method == 'GET' and status == 404:
                    self.assertIsNone(release.request(method, '/fixture'))
                else:
                    with self.assertRaisesRegex(RuntimeError, str(status)):
                        release.request(method, '/fixture')
            response = io.BytesIO(b'{"id": 7}')
            response.status = 201
            connection.getresponse.return_value = response
            self.assertEqual({'id': 7}, release.request('POST', '/fixture', {'body': 'Français'}))
            self.assertEqual({'body': 'Français'}, json.loads(connection.request.call_args.args[2]))
            self.assertEqual('api.github.com', https.call_args.args[0])
            response = io.BytesIO(b'{"id": 8}')
            response.status = 201
            connection.getresponse.return_value = response
            release.request('POST', '/fixture?name=a.tar.gz', content=b'\x1f\x8b')
            self.assertEqual('uploads.github.com', https.call_args.args[0])
            self.assertEqual(b'\x1f\x8b', connection.request.call_args.args[2])
            connection.getresponse.return_value.status = 204
            self.assertIsNone(release.request('DELETE', '/fixture'))

    def test_shell_first_publication_then_retry_from_public_tag(self):
        work = self.directory
        tools = work / 'bin'
        tools.mkdir()
        (tools / 'git').write_text('''#!/bin/sh
set -eu
case "$1" in
    rev-parse) test "$2" = --absolute-git-dir && echo /unused;;
    init|remote|fetch|update-ref) :;;
    show-ref) test -f "$FIXTURE/pushed";;
    tag) :;;
    --git-dir=*) cat "$FIXTURE/source.tar";;
    --work-tree=*) if test -f "$3/CHANGELOG.md"; then cp "$3"/CHANGELOG*.md "$FIXTURE/public/"; fi;;
    write-tree|commit-tree) echo unused;;
    push) test "$2" = --atomic && touch "$FIXTURE/pushed";;
    show) test -f "$FIXTURE/pushed"; case "$2" in
        refs/tags/v1.2.3:CHANGELOG*.md) cat "$FIXTURE/public/${2#*:}";;
        refs/tags/v1.2.3:docker/*) echo "${2#*:}";;
        *) exit 1;; esac;;
    *) exit 1;;
esac
''')
        (tools / 'python3').write_text('''#!/bin/sh
set -eu
test "$1" = -I && test "$2" = ci/github-release.py
for file in CHANGELOG.md CHANGELOG.en.md; do grep -Fx 'https://gitlab.example.org/' "$3/$file"; done
test "$4 $5" = 'release/public/patrimeter-v1.2.3.tar.gz release/public/patrimeter-v1.2.3.tar.gz.sha256'
test "$(cat "$6" "$7")" = "$(printf 'docker/compose.yaml\\ndocker/patrimeter.env.example')"
test -f "$FIXTURE/api-available"
''')
        for tool in tools.iterdir():
            tool.chmod(0o755)
        (work / 'ci').symlink_to(ROOT / 'ci')
        (work / 'public').mkdir()
        (work / 'release/public').mkdir(parents=True)
        for file in self.files:
            shutil.copy(file, work / 'release/public')
        digest = hashlib.sha256(self.files[0].read_bytes()).hexdigest()
        (work / 'release/public' / self.files[1].name).write_text(f'{digest}  {self.files[0].name}\n')
        files = {'VERSION': '1.2.3', 'documentation/build.sh': 'set -eu\ncd "$(dirname "$0")"\n'
                 'for lang in fr en; do mkdir -p site/$lang; echo OK >site/$lang/index.html; done\n'}
        for lang in ('fr', 'en'):
            folder = work / f'documentation/{lang}/captures'
            folder.mkdir(parents=True)
            (folder / 'test.png').touch()
        for ext in ('', '.en'):
            files.update({f'CHANGELOG{ext}.md': 'https://gitlab.internal.test/\n', f'README{ext}.md': '',
                          f'documentation/zensical{ext}.toml': ''})
        with tarfile.open(work / 'source.tar', 'w') as archive:
            for name, content in files.items():
                data = content.encode()
                info = tarfile.TarInfo(name)
                info.size = len(data)
                archive.addfile(info, io.BytesIO(data))
        env = dict(os.environ, PATH=f'{tools}:{os.environ["PATH"]}', FIXTURE=str(work), GITHUB_REPOSITORY=REPO,
                   GITHUB_PUBLISH_TOKEN='offline', CI_SERVER_HOST='gitlab.internal.test', CI_COMMIT_TAG=TAG,
                   CI_COMMIT_SHA='offline')
        def run():
            return subprocess.run(['sh', 'ci/publish-github.sh'], cwd=work, env=env, capture_output=True, text=True)

        first = run()
        self.assertNotEqual(0, first.returncode)
        self.assertEqual(2, first.stdout.count('https://gitlab.example.org/'), first.stderr)
        self.assertTrue((work / 'pushed').exists())
        (work / 'source.tar').unlink()
        (work / 'api-available').touch()
        result = run()
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn('Tag already published', result.stdout)
        (work / 'release/public' / self.files[0].name).write_bytes(b'damaged')
        self.assertNotEqual(0, run().returncode, 'an archive that does not match its checksum is not published')


def load_tests(loader, tests, _pattern):
    """The CI job runs this file only: the tests of the robot of `stable` come with it."""
    robot = importlib.util.spec_from_file_location('stable_patch_test', ROOT / 'tests/deployment/stable-patch.py')
    module = importlib.util.module_from_spec(robot)
    robot.loader.exec_module(module)
    tests.addTests(loader.loadTestsFromModule(module))
    return tests


if __name__ == '__main__':
    unittest.main()
