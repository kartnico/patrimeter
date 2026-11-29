"""Reconcile a GitHub Release with the changelogs exported from its public tag."""

import json
import os
import re
import sys
from http.client import HTTPSConnection
from pathlib import Path


def section(path, version):
    text = path.read_text(encoding='utf-8')
    headings = list(re.finditer(rf'^## \[{re.escape(version)}\] - \d{{4}}-\d{{2}}-\d{{2}}$', text, re.M))
    if len(headings) != 1:
        raise ValueError(f'Expected one section for {version} in {path.name}')
    body = re.split(r'^## |^\[[^\]\n]+\]:', text[headings[0].end():], maxsplit=1, flags=re.M)[0].strip()
    if not body:
        raise ValueError(f'Empty section for {version} in {path.name}')
    return body


def request(method, path, payload=None):
    connection = HTTPSConnection('api.github.com', timeout=30)
    headers = {'Authorization': 'Bearer ' + os.environ['GITHUB_PUBLISH_TOKEN'],
               'Accept': 'application/vnd.github+json', 'Content-Type': 'application/json',
               'User-Agent': 'Patrimeter-Releases', 'X-GitHub-Api-Version': '2022-11-28'}
    try:
        connection.request(method, path, None if payload is None else json.dumps(payload), headers)
        response = connection.getresponse()
        if method == 'GET' and response.status == 404:
            return None
        if response.status != (201 if method == 'POST' else 200):
            raise RuntimeError(f'GitHub Release {method} failed: HTTP {response.status}')
        return json.load(response)
    finally:
        connection.close()


def publish(directory, repository, tag):
    fr, en = (section(directory / name, tag[1:]) for name in ('CHANGELOG.md', 'CHANGELOG.en.md'))
    body = f'## Français\n\n{fr}\n\n## English\n\n{en}'
    releases = f'/repos/{repository}/releases'
    release = request('GET', f'{releases}/tags/{tag}')
    if release is None:
        request('POST', releases, {'tag_name': tag, 'name': tag, 'body': body})
    elif release['body'] != body or release['draft']:
        request('PATCH', f"{releases}/{release['id']}", {'body': body, 'draft': False})


if __name__ == '__main__':
    publish(Path(sys.argv[1]), os.environ['GITHUB_REPOSITORY'], os.environ['CI_COMMIT_TAG'])
