"""Smoke test of publishing a manual in a real browser: the form on a course page, the generated
draft's page and its PDF, served by the throwaway installation (tests/Browser/harness.py).
Run with `composer browser`.
"""

from __future__ import annotations

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from harness import App  # noqa: E402

app: App


def setUpModule() -> None:
    global app
    app = App().__enter__()


def tearDownModule() -> None:
    app.__exit__(None, None, None)


class PublicationCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def test_an_instructor_generates_reads_and_deletes_a_draft(self) -> None:
        page = self.page
        page.goto(app.url('/courses'))
        page.locator('a.list-group-item', has_text='FFW-101').click()
        page.wait_for_url(re.compile(r'/courses/view/\d+'))
        course = page.url
        # The author is an instructor, not a publisher: drafts only.
        self.assertEqual(['draft'], page.locator('#publish-release option').evaluate_all('os => os.map(o => o.value)'))

        page.select_option('#publish-type', 'workbook')
        page.select_option('#publish-locale', 'fr_CA')
        page.locator('#publish-form button').click()
        page.wait_for_url(re.compile(r'/publications/view/\d+'))
        self.assertIn('Learner Workbook', page.locator('h1').inner_text())
        self.assertIn('Français', page.locator('#publication-facts').inner_text())
        rows = page.locator('#bill-of-material tbody tr')
        self.assertEqual(8, rows.count())  # the course, two activities, five learning objects

        response = page.request.get(app.url(page.locator('#publication-download').get_attribute('href')))
        self.assertEqual(200, response.status)
        self.assertEqual('application/pdf', response.headers['content-type'].split(';')[0])
        self.assertTrue(response.body().startswith(b'%PDF'))

        page.goto(course)
        self.assertEqual(1, page.locator('#publication-list tbody tr').count())
        page.locator('#publication-list a', has_text='Learner Workbook').click()
        page.once('dialog', lambda dialog: dialog.accept())
        page.get_by_role('link', name='Delete the draft').click()
        page.wait_for_url(re.compile(r'/courses/view/\d+'))
        self.assertEqual(0, page.locator('#publication-list').count())


if __name__ == '__main__':
    unittest.main()
