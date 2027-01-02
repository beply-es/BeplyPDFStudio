#!/usr/bin/env python3
"""Owner-local impact review gate. Does not approve, publish, or activate content."""
import argparse
import hashlib
import json
import re
import subprocess
from pathlib import Path

REVIEW = 'docs/documentation-release/review.json'
DIMENSIONS = ('text', 'screenshots', 'video', 'captions')


def git(root, *args):
    return subprocess.check_output(['git', '-C', str(root), *args], text=True).strip()


def snapshot(root):
    result = {}
    for name in git(root, 'ls-files', '-z').split('\0'):
        if not name or name == REVIEW:
            continue
        file = root / name
        if file.is_symlink() or not file.is_file():
            raise ValueError('Missing or symlinked tracked input: ' + name)
        result[name] = hashlib.sha256(file.read_bytes()).hexdigest()
    return result


def product(root):
    text = (root / 'facturascripts.ini').read_text()
    def field(key):
        match = re.search(r'^' + key + r'\s*=\s*([^\r\n]+)', text, re.M)
        if not match:
            raise ValueError('Missing product ' + key)
        return match[1].strip().strip('"\'')
    return {'owner': field('name'), 'productVersion': field('version')}


def prepare(root):
    target = root / REVIEW
    if target.exists():
        raise ValueError('Review exists: retain its history and update it explicitly')
    data = {'schema': 1, **product(root), 'testCoreVersion': '2025.71',
            'compatibleCoreVersions': ['2025.71'], 'status': 'pending',
            'reviewer': '', 'sources': snapshot(root),
            'impact': {key: {'decision': 'pending', 'reason': '', 'evidence': []}
                       for key in DIMENSIONS}, 'coreEvidence': [],
            'editorialApproval': 'pending'}
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps(data, ensure_ascii=False, indent=2) + '\n')
    return data


def verify(root, tag=None, expected_sha=None):
    if REVIEW not in git(root, 'ls-files', '-z').split('\0'):
        raise ValueError('The impact review must be versioned in Git')
    review = json.loads((root / REVIEW).read_text())
    current = snapshot(root)
    if review.get('sources') != current:
        raise ValueError('DOCUMENTATION_DRIFT: review all changed inputs and affected media')
    if review.get('schema') != 1 or review.get('status') != 'reviewed' or not review.get('reviewer', '').strip():
        raise ValueError('An explicit completed impact review is required')
    for key, value in product(root).items():
        if review.get(key) != value:
            raise ValueError('Product identity/version changed: ' + key)
    cores = review.get('compatibleCoreVersions', [])
    if review.get('testCoreVersion') != '2025.71' or not isinstance(cores, list) or '2025.71' not in cores:
        raise ValueError('Documentation tests must use core 2025.71')
    def evidence(items):
        if not isinstance(items, list) or not items:
            raise ValueError('Versioned evidence paths required')
        for path in items:
            if path not in current:
                raise ValueError('Evidence must be a hashed tracked file: ' + str(path))
    evidence(review.get('coreEvidence'))
    for dimension in DIMENSIONS:
        item = review.get('impact', {}).get(dimension, {})
        if item.get('decision') not in ('updated', 'unchanged') or len(item.get('reason', '').strip()) < 30:
            raise ValueError('Missing substantive impact decision: ' + dimension)
        evidence(item.get('evidence'))
    revision = git(root, 'rev-parse', 'HEAD')
    if expected_sha and revision != expected_sha:
        raise ValueError('Promotion SHA differs from checked-out documentation')
    if tag:
        if tag != 'v' + review['productVersion']:
            raise ValueError('Tag must match the exact plugin version')
        if git(root, 'rev-parse', 'refs/tags/' + tag + '^{commit}') != revision:
            raise ValueError('Tag differs from checked-out product revision')
        if git(root, 'status', '--porcelain', '--untracked-files=no'):
            raise ValueError('Release inputs must be committed')
        if review.get('editorialApproval') != 'approved':
            raise ValueError('Release documentation has no editorial approval')
    return {'schema': 1, **product(root), 'productTag': tag,
            'productRevision': revision, 'compatibleCoreVersions': cores,
            'testCoreVersion': '2025.71',
            'reviewSha256': hashlib.sha256((root / REVIEW).read_bytes()).hexdigest(),
            'artifactHashes': {k: v for k, v in current.items() if k.startswith('docs/')},
            'status': 'validated-not-published', 'activation': 'production-product-state-required'}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('command', choices=['prepare', 'verify'])
    parser.add_argument('--tag')
    parser.add_argument('--expected-sha')
    parser.add_argument('--output')
    args = parser.parse_args()
    root = Path(git(Path.cwd(), 'rev-parse', '--show-toplevel'))
    try:
        result = prepare(root) if args.command == 'prepare' else verify(root, args.tag, args.expected_sha)
        if args.output:
            Path(args.output).write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n')
        print('Impact review prepared (pending).' if args.command == 'prepare' else 'Documentation impact verified; publication and activation remain separate.')
    except (ValueError, FileNotFoundError, subprocess.CalledProcessError) as error:
        parser.exit(1, 'DOCUMENTATION_REQUIRED: ' + str(error) + '\n')
