"""Reconcile a GitHub Release with the changelogs exported from its public tag and with the files to download."""

import hashlib
import json
import os
import re
import sys
from http.client import HTTPSConnection
from pathlib import Path
from urllib.parse import quote

API = 'api.github.com'
UPLOADS = 'uploads.github.com'
EXPECTED = {'GET': 200, 'POST': 201, 'PATCH': 200, 'DELETE': 204}


def section(path, version):
    text = path.read_text(encoding='utf-8')
    headings = list(re.finditer(rf'^## \[{re.escape(version)}\] - \d{{4}}-\d{{2}}-\d{{2}}$', text, re.M))
    if len(headings) != 1:
        raise ValueError(f'Expected one section for {version} in {path.name}')
    body = re.split(r'^## |^\[[^\]\n]+\]:', text[headings[0].end():], maxsplit=1, flags=re.M)[0].strip()
    if not body:
        raise ValueError(f'Empty section for {version} in {path.name}')
    return body


def request(method, path, payload=None, content=None):
    """Answer of the API; a file (content) goes to the upload host as it is, a payload as JSON."""
    connection = HTTPSConnection(API, timeout=30) if content is None else HTTPSConnection(UPLOADS, timeout=300)
    headers = {'Authorization': 'Bearer ' + os.environ['GITHUB_PUBLISH_TOKEN'],
               'Accept': 'application/vnd.github+json',
               'Content-Type': 'application/json' if content is None else 'application/octet-stream',
               'User-Agent': 'Patrimeter-Releases', 'X-GitHub-Api-Version': '2022-11-28'}
    body = content if payload is None else json.dumps(payload)
    try:
        connection.request(method, path, body, headers)
        response = connection.getresponse()
        if method == 'GET' and response.status == 404:
            return None
        if response.status != EXPECTED[method]:
            raise RuntimeError(f'GitHub Release {method} failed: HTTP {response.status}')
        return None if method == 'DELETE' else json.load(response)
    finally:
        connection.close()


def find(releases, tag):
    """Release of the tag, or the draft left by an interrupted publication: only the list shows drafts."""
    published = request('GET', f'{releases}/tags/{tag}')
    if published is not None:
        return published
    drafts = request('GET', f'{releases}?per_page=100') or []
    return next((release for release in drafts if release['draft'] and release['tag_name'] == tag), None)


def attach(releases, release, files):
    """Uploads the files, except those already there, complete and identical."""
    known = {asset['name']: asset for asset in release['assets']}
    for file in files:
        content = file.read_bytes()
        asset = known.get(file.name)
        if asset is not None:
            if asset['state'] == 'uploaded' and asset.get('digest') == 'sha256:' + hashlib.sha256(content).hexdigest():
                continue
            request('DELETE', f"{releases}/assets/{asset['id']}")
        request('POST', f"{releases}/{release['id']}/assets?name={quote(file.name)}", content=content)


def publish(directory, repository, tag, files):
    fr, en = (section(directory / name, tag[1:]) for name in ('CHANGELOG.md', 'CHANGELOG.en.md'))
    body = f'## Français\n\n{fr}\n\n## English\n\n{en}'
    releases = f'/repos/{repository}/releases'
    release = find(releases, tag)
    if release is None:
        # A draft until its files are there: nobody finds a version without its archive.
        release = request('POST', releases, {'tag_name': tag, 'name': tag, 'body': body, 'draft': True})
    attach(releases, release, files)
    if release['body'] != body or release['draft']:
        request('PATCH', f"{releases}/{release['id']}", {'body': body, 'draft': False})


if __name__ == '__main__':
    publish(Path(sys.argv[1]), os.environ['GITHUB_REPOSITORY'], os.environ['CI_COMMIT_TAG'],
            [Path(file) for file in sys.argv[2:]])
