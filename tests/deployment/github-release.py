"""Offline GitHub publication tests; neither Git nor HTTPS writes to a remote."""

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


class ReleaseTest(unittest.TestCase):
    def setUp(self):
        self.directory = ROOT / ('.github-release-test-' + uuid4().hex)
        self.directory.mkdir()
        self.addCleanup(shutil.rmtree, self.directory)
        for name, entry in [('CHANGELOG.md', 'Évolution'), ('CHANGELOG.en.md', 'Change')]:
            (self.directory / name).write_text(f'## [1.2.30] - 2026-11-29\n\nLater\n\n'
                                               f'## [1.2.3] - 2026-11-28\n\n### {entry}\n\n- "ok"\n\n'
                                               '[1.2.3]: https://example.org\n', encoding='utf-8')

    def publish(self):
        release.publish(self.directory, REPO, TAG)

    def test_create_update_then_noop(self):
        expected = '## Français\n\n### Évolution\n\n- "ok"\n\n## English\n\n### Change\n\n- "ok"'
        with patch.object(release, 'request') as api:
            api.return_value = None
            self.publish()
            self.assertEqual([call.args for call in api.call_args_list], [
                ('GET', '/repos/example/project/releases/tags/v1.2.3'),
                ('POST', '/repos/example/project/releases', {'tag_name': TAG, 'name': TAG, 'body': expected})])
            api.reset_mock()
            api.return_value = {'id': 7, 'body': 'obsolete', 'draft': False}
            self.publish()
            api.assert_called_with('PATCH', '/repos/example/project/releases/7', {'body': expected, 'draft': False})
            api.reset_mock()
            api.return_value['body'] = expected
            self.publish()
            api.assert_called_once_with('GET', '/repos/example/project/releases/tags/v1.2.3')

    def test_missing_translation_never_calls_api(self):
        (self.directory / 'CHANGELOG.en.md').write_text('## [1.2.30] - 2026-11-29\nLater\n')
        with patch.object(release, 'request') as api, self.assertRaises(ValueError):
            self.publish()
        api.assert_not_called()

    def test_only_lookup_404_means_absent(self):
        with patch.dict(os.environ, GITHUB_PUBLISH_TOKEN='offline'), patch.object(release, 'HTTPSConnection') as https:
            connection = https.return_value
            for method, status in [('GET', 403), ('GET', 500), ('POST', 422), ('PATCH', 404), ('GET', 404)]:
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
    show) test -f "$FIXTURE/pushed"; case "$2" in refs/tags/v1.2.3:CHANGELOG*.md) cat "$FIXTURE/public/${2#*:}";; *) exit 1;; esac;;
    *) exit 1;;
esac
''')
        (tools / 'python3').write_text('''#!/bin/sh
set -eu
test "$1" = -I && test "$2" = ci/github-release.py
for file in CHANGELOG.md CHANGELOG.en.md; do grep -Fx 'https://gitlab.example.org/' "$3/$file"; done
test -f "$FIXTURE/api-available"
''')
        for tool in tools.iterdir():
            tool.chmod(0o755)
        (work / 'ci').symlink_to(ROOT / 'ci')
        (work / 'public').mkdir()
        files = {'VERSION': '1.2.3', 'documentation/build.sh': 'set -eu\ncd "$(dirname "$0")"\n'
                 'for lang in fr en; do mkdir -p site/$lang; echo OK >site/$lang/index.html; done\n'}
        for lang in ('fr', 'en'):
            folder = work / f'documentation/{lang}/captures'
            folder.mkdir(parents=True)
            (folder / 'test.png').touch()
        for ext in ('', '.en'):
            files.update({f'CHANGELOG{ext}.md': 'https://gitlab.internal.test/\n', f'README{ext}.md': '',
                          f'docs/docker{ext}.md': '', f'documentation/zensical{ext}.toml': ''})
        with tarfile.open(work / 'source.tar', 'w') as archive:
            for name, content in files.items():
                data = content.encode()
                info = tarfile.TarInfo(name)
                info.size = len(data)
                archive.addfile(info, io.BytesIO(data))
        env = dict(os.environ, PATH=f'{tools}:{os.environ["PATH"]}', FIXTURE=str(work), GITHUB_REPOSITORY=REPO,
                   GITHUB_PUBLISH_TOKEN='offline', DOCKERHUB_REPOSITORY=REPO, CI_SERVER_HOST='gitlab.internal.test',
                   CI_COMMIT_TAG=TAG, CI_COMMIT_SHA='offline')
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


if __name__ == '__main__':
    unittest.main()
