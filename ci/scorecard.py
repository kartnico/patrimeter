#!/usr/bin/env python3
"""OpenSSF Scorecard of the project (CI job "scorecard", docs/ci.md).

Downloads the Scorecard release pinned by SCORECARD_VERSION and checked against SCORECARD_SHA256, analyses this
GitLab project with a read-only token (SCORECARD_TOKEN: read_api and read_repository), and writes in scorecard/:
the JSON result, a text summary, and badge.svg, the badge that the README shows (latest artifact of main).
Without a token, the badge says "not measured" and the job succeeds: nothing is pretended.

Scorecard 5.7 cannot look for vulnerabilities in a GitLab repository (ossf/scorecard#5489: osv-scanner walks the
root of the filesystem and fails). When that check fails, a second run reads it from the checked-out tree (--local),
and the score is recomputed with Scorecard's own weights.

Usage: python3 ci/scorecard.py, or python3 ci/scorecard.py --badge-from RESULT.json (badge and summary only, to try
them without network nor token).
"""

import hashlib
import json
import os
import subprocess
import sys
import tarfile
import tempfile
import urllib.request
from pathlib import Path
from xml.sax.saxutils import escape

OUTPUT = Path("scorecard")
RELEASE = "https://github.com/ossf/scorecard/releases/download/v{version}/scorecard_{version}_linux_amd64.tar.gz"
# Risk of each check (docs/checks/internal/checks.yaml of Scorecard) and its weight in the score.
WEIGHTS = {"Critical": 10, "High": 7.5, "Medium": 5, "Low": 2.5}
RISKS = {
    "Binary-Artifacts": "High", "Branch-Protection": "High", "CI-Tests": "Low", "CII-Best-Practices": "Low",
    "Code-Review": "High", "Contributors": "Low", "Dangerous-Workflow": "Critical", "Dependency-Update-Tool": "High",
    "Fuzzing": "Medium", "License": "Low", "Maintained": "High", "Packaging": "Medium",
    "Pinned-Dependencies": "Medium", "SAST": "Medium", "SBOM": "Medium", "Security-Policy": "Medium",
    "Signed-Releases": "High", "Token-Permissions": "High", "Vulnerabilities": "High", "Webhooks": "Critical",
}


def badge(score):
    """SVG badge in the style of the other README badges: label on the left, score (or "not measured") on the right."""
    if score is None:
        value, colour = "non mesuré", "#9f9f9f"
    else:
        value = f"{score:.1f} / 10"
        colour = "#4c1" if score >= 7 else "#dfb317" if score >= 5 else "#fe7d37" if score >= 3 else "#e05d44"
    label = "OpenSSF Scorecard"
    # Width estimated from the length of the texts (Verdana 11 px, about 7 px per character).
    left, right = 10 + 7 * len(label), 10 + 7 * len(value)
    total = left + right
    title = escape(f"{label} : {value}")
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" width="{total}" height="20" role="img" aria-label="{title}">'
        f"<title>{title}</title>"
        f'<rect width="{left}" height="20" fill="#555"/>'
        f'<rect x="{left}" width="{right}" height="20" fill="{colour}"/>'
        f'<g fill="#fff" text-anchor="middle" font-family="Verdana,DejaVu Sans,sans-serif" font-size="11">'
        f'<text x="{left / 2}" y="14">{escape(label)}</text>'
        f'<text x="{left + right / 2}" y="14">{escape(value)}</text>'
        f"</g></svg>\n"
    )


def summary(result):
    """Text summary: overall score, then each check with its score and reason (-1: not applicable)."""
    lines = [f"OpenSSF Scorecard {result.get('scorecard', {}).get('version', '')} : {result.get('score')} / 10", ""]
    for check in sorted(result.get("checks", []), key=lambda c: c.get("name", "")):
        lines.append(f"{check.get('score', -1):>3}  {check.get('name')} : {check.get('reason')}")
    return "\n".join(lines) + "\n"


def score(checks):
    """Score as Scorecard computes it: mean of the checks weighted by their risk, those at -1 (not run) left out."""
    weighed = [(WEIGHTS[RISKS[c["name"]]], c["score"]) for c in checks if c.get("score", -1) >= 0]
    total = sum(weight for weight, _ in weighed)
    return round(sum(weight * value for weight, value in weighed) / total, 1) if total else -1


def with_vulnerabilities(result, local):
    """The result, with the Vulnerabilities check of the local run in place of the failed one, and its score again.
    Unchanged if the weights above no longer give Scorecard's own score: a new check or weight must not pass silently."""
    checks = result.get("checks", [])
    found = [c for c in (local or {}).get("checks", []) if c.get("name") == "Vulnerabilities" and c.get("score", -1) >= 0]
    if not found or any(c.get("name") not in RISKS for c in checks) or score(checks) != result.get("score"):
        return result
    checks = [c for c in checks if c.get("name") != "Vulnerabilities"] + found
    return {**result, "checks": checks, "score": score(checks)}


def failed(result, name="Vulnerabilities"):
    """Whether this check (any check: None) could not run."""
    return any(name in (None, c.get("name")) and c.get("score", -1) < 0 and "internal error" in str(c.get("reason"))
               for c in result.get("checks", []))


def parse(output):
    try:
        return json.loads(output) if output.strip() else None
    except json.JSONDecodeError:
        return None


def write(result):
    OUTPUT.mkdir(exist_ok=True)
    score = result.get("score") if result else None
    (OUTPUT / "badge.svg").write_text(badge(score if isinstance(score, (int, float)) and score >= 0 else None), encoding="utf-8")
    if result:
        (OUTPUT / "scorecard.json").write_text(json.dumps(result, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
        (OUTPUT / "scorecard.txt").write_text(summary(result), encoding="utf-8")
        print(summary(result))


def download(version, digest, directory):
    archive = Path(directory) / "scorecard.tar.gz"
    with urllib.request.urlopen(RELEASE.format(version=version), timeout=120) as response:
        archive.write_bytes(response.read())
    actual = hashlib.sha256(archive.read_bytes()).hexdigest()
    if actual != digest:
        sys.exit(f"Empreinte de Scorecard inattendue : {actual} (attendue : {digest})")
    with tarfile.open(archive) as tar:
        tar.extract("scorecard", directory, filter="data")
    return Path(directory) / "scorecard"


def main():
    if len(sys.argv) == 3 and sys.argv[1] == "--badge-from":
        write(json.loads(Path(sys.argv[2]).read_text(encoding="utf-8")))
        return
    token = os.environ.get("SCORECARD_TOKEN", "")
    if token == "":
        print("SCORECARD_TOKEN absent : Scorecard non mesuré (docs/ci.md).")
        write(None)
        return
    repository = f"{os.environ['CI_SERVER_HOST']}/{os.environ['CI_PROJECT_PATH']}"
    with tempfile.TemporaryDirectory() as directory:
        binary = download(os.environ["SCORECARD_VERSION"], os.environ["SCORECARD_SHA256"], directory)

        def scorecard(*arguments, **variables):
            return subprocess.run(
                [str(binary), *arguments, "--format=json", "--show-details"],
                cwd=directory,
                env={"PATH": os.environ.get("PATH", ""), "HOME": directory, **variables},
                capture_output=True, text=True, timeout=900, check=False,
            )

        # Since 5.7, Scorecard only sends the token to the GitLab named by GL_HOST (GitLab.com otherwise).
        run = scorecard(f"--repo={repository}", GITLAB_AUTH_TOKEN=token, GL_HOST=os.environ["CI_SERVER_HOST"])
        result, errors = parse(run.stdout), run.stderr
        if result is not None and failed(result):
            local = scorecard(f"--local={os.getcwd()}", "--checks=Vulnerabilities")
            result, errors = with_vulnerabilities(result, parse(local.stdout)), errors + local.stderr
    # Scorecard exits with 1 when a check could not run, but still gives the result of the others: kept, the check in
    # error counting for "-1" (not applicable). Without any result, the badge says "not measured".
    write(result)
    if result is None or failed(result, None):
        # The token never appears: Scorecard does not print it, and only the end of its error output is shown.
        print(errors[-2000:], file=sys.stderr)
    if result is None:
        sys.exit(f"Scorecard a échoué (code {run.returncode}).")
    if failed(result, None):
        print("Scorecard : une vérification n'a pas pu tourner ; les autres sont gardées.", file=sys.stderr)


if __name__ == "__main__":
    main()
