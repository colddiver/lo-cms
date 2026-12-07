"""Smoke tests of the AI drafts in a real browser, answered by the fixture provider
(tests/Browser/ai): a competency table's rows (competency-table-draft.js), a curriculum's
qualification process (curriculum-outline.js) and a branch of the hierarchy (competency-branch.js).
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


class DraftCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)
        self.page.on('dialog', lambda dialog: dialog.accept())

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def test_a_table_is_drafted_from_its_description(self) -> None:
        page = self.page
        page.goto(app.url('/competency-tables/add'))
        page.locator('input[name=title]').fill('Kitchen staff')
        page.locator('textarea[name=description]').fill('Cooks working by the deep fryers.')
        page.locator('[data-table-draft]').click()
        page.locator('#table-draft-missing').wait_for()
        rows = page.locator('#rows tbody tr')
        self.assertEqual(3, rows.count())
        self.assertIn('Operate a portable fire extinguisher', rows.nth(1).inner_text())
        self.assertIn('They practise on a training fire.', rows.nth(1).locator('.row-note').inner_text())
        self.assertEqual('S', rows.nth(1).locator('select option:checked').inner_text()[0])
        self.assertIn('Smother a pan fire with a fire blanket', page.locator('[data-table-draft-result]').inner_text())
        self.assertNotEqual('', page.locator('#ai-run-id').input_value())
        page.get_by_role('button', name='Save', exact=True).click()
        page.wait_for_url(re.compile(r'/view/\d+'))
        page.get_by_role('link', name='In order').click()
        text = page.locator('table').inner_text()
        self.assertIn('List the classes of fire', text)
        self.assertIn('Explain what to do when the fire alarm sounds', text)

    def test_a_qualification_process_replaces_the_outline(self) -> None:
        page = self.page
        page.goto(app.url('/curricula'))
        page.locator('a.list-group-item', has_text='Floor fire warden qualification').click()
        page.wait_for_url(re.compile(r'/view/\d+'))
        page.get_by_role('link', name='Edit', exact=True).click()
        page.locator('[data-curriculum-draft]').click()
        page.locator('#curriculum-draft-rows').wait_for()
        outline = page.locator('[data-outline-items] > li').evaluate_all('''els => els.map(li =>
            li.dataset.type === "group" ? "group:" + li.querySelector("[data-outline-title]").value
                : li.dataset.type + ":" + li.querySelector("[data-outline-text]").textContent)''')
        self.assertEqual([
            'group:Appointment', 'staffing_process:Appointing floor fire wardens',
            'group:Training', 'external_training:Live-fire extinguisher practice', 'course:FFW-101 – Floor Fire Warden',
        ], outline)
        table = page.locator('#curriculum-draft-rows').inner_text()
        self.assertIn('nothing yet (a gap)', table)
        self.assertIn('Live fire needs the fire department.', table)
        page.locator('form button[type=submit]', has_text=re.compile(r'^Save$')).click()
        page.wait_for_url(re.compile(r'/view/\d+'))
        self.assertIn('Covered: 8', page.locator('#coverage-summary').inner_text())

    def test_a_branch_is_drafted_reviewed_and_added(self) -> None:
        page = self.page
        page.goto(app.url('/competencies'))
        page.get_by_role('link', name='Draft a branch with AI').click()
        page.locator('textarea[name=material]').fill('Kitchen safety notice: keep escape routes free of boxes and trolleys.')
        page.locator('#branch-material button[type=submit]').click()
        page.locator('#branch-review').wait_for()
        items = page.locator('#branch-nodes > li')
        self.assertEqual(5, items.count())
        self.assertIn('Already in the hierarchy', items.nth(0).inner_text())
        # The evacuation routes exist already: the review says so.
        self.assertIn('Identify the evacuation routes of a floor', items.nth(4).locator('[data-branch-similar]').inner_text())
        # Leaving a competency out leaves out what is under it.
        items.nth(2).locator('[data-branch-keep]').uncheck()
        self.assertTrue(items.nth(3).locator('[data-branch-keep]').is_disabled())
        items.nth(2).locator('[data-branch-keep]').check()
        self.assertFalse(items.nth(3).locator('[data-branch-keep]').is_disabled())
        items.nth(4).locator('[data-branch-keep]').uncheck()
        items.nth(3).locator('input[type=text]').fill('the obstacles on an escape route of a kitchen')
        page.get_by_role('button', name='Add the competencies kept').click()
        page.wait_for_url(re.compile(r'/competencies$'))
        self.assertIn('3 competencies added from the draft. 1 left out.', page.locator('.alert').first.inner_text())
        self.assertIn('Identify the obstacles on an escape route of a kitchen', page.locator('main').inner_text())


if __name__ == '__main__':
    unittest.main()
