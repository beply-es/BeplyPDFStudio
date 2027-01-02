import importlib.util
import json
import tempfile
import unittest
from pathlib import Path
import subprocess

spec = importlib.util.spec_from_file_location('gate', Path(__file__).with_name('release_gate.py'))
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)


class ReviewGateTests(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.root = Path(self.tmp.name)
        self.git('init', '-q')
        self.git('config', 'user.name', 'Fixture')
        self.git('config', 'user.email', 'fixture@example.invalid')
        (self.root / 'facturascripts.ini').write_text('name = TestPlugin\nversion = 1.2\n')
        (self.root / 'evidence.md').write_text('Synthetic test evidence only')
        self.git('add', '.')
        self.git('commit', '-qm', 'fixture')
        self.review = gate.prepare(self.root)
        self.git('add', gate.REVIEW)

    def git(self, *args):
        return subprocess.check_output(['git', '-C', str(self.root), *args], text=True).strip()

    def approve_fixture(self):
        self.review.update(status='reviewed', reviewer='fixture', editorialApproval='approved', coreEvidence=['evidence.md'])
        for item in self.review['impact'].values():
            item.update(decision='unchanged', reason='Fixture-only review demonstrates gate behavior, not real approval.', evidence=['evidence.md'])
        self.save()

    def save(self):
        (self.root / gate.REVIEW).write_text(json.dumps(self.review))

    def test_pending_is_never_approval(self):
        with self.assertRaises(ValueError): gate.verify(self.root)

    def test_untracked_review_is_rejected(self):
        self.git('rm', '--cached', gate.REVIEW)
        self.approve_fixture()
        with self.assertRaisesRegex(ValueError, 'versioned'): gate.verify(self.root)

    def test_changed_source_requires_review(self):
        self.approve_fixture()
        (self.root / 'facturascripts.ini').write_text('name = TestPlugin\nversion = 1.3\n')
        with self.assertRaisesRegex(ValueError, 'DRIFT'): gate.verify(self.root)

    def test_no_impact_is_allowed_with_evidence(self):
        self.approve_fixture()
        self.assertEqual(gate.verify(self.root)['testCoreVersion'], '2025.71')

    def test_untracked_evidence_rejected(self):
        self.approve_fixture()
        self.review['coreEvidence'] = ['missing.md']; self.save()
        with self.assertRaises(ValueError): gate.verify(self.root)

    def test_core_mismatch(self):
        self.approve_fixture()
        self.review['testCoreVersion'] = '2026.3'; self.save()
        with self.assertRaisesRegex(ValueError, '2025.71'): gate.verify(self.root)

    def test_exact_tag_approval_and_promotion_sha(self):
        self.approve_fixture(); self.git('add', '.'); self.git('commit', '-qm', 'review'); self.git('tag', 'v1.2')
        self.assertEqual(gate.verify(self.root, 'v1.2')['status'], 'validated-not-published')
        with self.assertRaises(ValueError): gate.verify(self.root, 'v9.9')
        with self.assertRaises(ValueError): gate.verify(self.root, 'v1.2', '0' * 40)
        self.review['editorialApproval'] = 'pending'; self.save(); self.git('add', '.'); self.git('commit', '-qm', 'pending'); self.git('tag', '-d', 'v1.2'); self.git('tag', 'v1.2')
        with self.assertRaisesRegex(ValueError, 'editorial approval'): gate.verify(self.root, 'v1.2')


if __name__ == '__main__': unittest.main()
