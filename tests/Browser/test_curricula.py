"""Smoke tests of the curriculum screens in a real browser: the competency rows editor
(webroot/js/competency-table.js) on external training and on a competency table, the curriculum
outline editor (webroot/js/curriculum-outline.js), and the coverage that follows what is saved.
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


class CurriculumCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def open(self, path: str, title: str) -> None:
        self.page.goto(app.url(path))
        self.page.locator('a.list-group-item', has_text=title).first.click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))

    def pick(self, words: str, text: str, code: str) -> None:
        """Add a competency from the hierarchy picker and set its environment."""
        self.page.locator('#picker-search').fill(words)
        self.page.locator('.picker-list li:not([hidden]) [data-pick]', has=self.page.locator('xpath=..', has_text=text)).first.click()
        row = self.page.locator('#rows tbody tr', has=self.page.locator('.row-text', has_text=text))
        select = row.locator('select')
        select.select_option(select.locator('option', has_text=re.compile(r'^' + code + ' –')).get_attribute('value'))

    def save(self) -> None:
        self.page.locator('form button[type=submit]', has_text=re.compile(r'^Save$')).click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))

    def outline_rows(self) -> list[str]:
        return self.page.locator('[data-outline-items] > li').evaluate_all('''els => els.map(li =>
            li.dataset.type === "group" ? "group:" + li.querySelector("[data-outline-title]").value
                : li.dataset.type + ":" + li.querySelector("[data-outline-text]").textContent)''')

    def test_external_training_fills_a_gap_in_the_coverage(self) -> None:
        page = self.page
        page.goto(app.url('/external-trainings/add'))
        page.locator('input[name=title]').fill('Floor sweep drill')
        page.locator('#provider').fill('Safety college')
        self.pick('sweep', 'Perform a sweep of the floor', 'S')
        self.pick('coordinate', 'Coordinate the evacuation', 'S')
        # The insert point: the next one goes below the selected row, so the order is kept here.
        self.assertEqual(
            ['covered_competencies[0][competency_id]', 'covered_competencies[1][competency_id]'],
            page.locator('#rows [data-field=competency_id]').evaluate_all('els => els.map(e => e.name)'),
        )
        self.save()
        self.assertIn('Safety college', page.locator('#provider').inner_text())
        self.assertEqual(2, page.locator('#covered-competencies li').count())

        self.open('/curricula', 'Floor fire warden qualification')
        page.get_by_role('link', name='Edit', exact=True).click()
        select = page.locator('[data-outline-source=external_training]')
        select.select_option(select.locator('option', has_text='Floor sweep drill').get_attribute('value'))
        page.locator('[data-outline-add=external_training]').click()
        self.assertEqual('external_training:Floor sweep drill', self.outline_rows()[-1])
        self.save()
        summary = page.locator('#coverage-summary').inner_text()
        # The sweep is now covered; coordinating the evacuation at S is below the O required.
        self.assertIn('Covered: 9', summary)
        self.assertIn('Partly covered: 2', summary)
        self.assertNotIn('Not covered', summary.replace('Not covered: 0', ''))

    def test_the_outline_editor_moves_a_group_with_what_it_holds(self) -> None:
        page = self.page
        self.open('/curricula', 'Floor fire warden qualification')
        page.get_by_role('link', name='Edit', exact=True).click()
        before = self.outline_rows()
        self.assertEqual('group:Appointment', before[0])
        training = page.locator('[data-outline-items] > li[data-type=group]').nth(1)
        training.locator('[data-outline-action=up]').click()
        rows = self.outline_rows()
        self.assertEqual('group:Training', rows[0])
        self.assertEqual(['group:Appointment', 'staffing_process:Appointing floor fire wardens'], rows[-2:])
        self.assertEqual(
            [f'curriculum_items[{i}][type]' for i in range(len(rows))],
            page.locator('[data-outline-items] input[name$="[type]"]').evaluate_all('els => els.map(e => e.name)'),
        )
        page.locator('#curriculum-group-title').fill('On the job')
        page.locator('[data-outline-add=group]').click()
        self.assertEqual('group:On the job', self.outline_rows()[-1])
        # Removing a group removes what it holds.
        page.locator('[data-outline-items] > li[data-type=group]').nth(0).locator('[data-outline-action=remove]').click()
        self.assertEqual(['group:Appointment', 'staffing_process:Appointing floor fire wardens', 'group:On the job'], self.outline_rows())

    def test_the_competency_table_editor_still_saves_its_rows(self) -> None:
        page = self.page
        page.goto(app.url('/competency-tables'))
        page.locator('a.list-group-item', has=page.locator('.fw-semibold', has_text=re.compile(r'^\s*Employee\s*$'))).click()
        page.wait_for_url(re.compile(r'/view/\d+'))
        page.get_by_role('link', name='Edit', exact=True).click()
        count = page.locator('#rows tbody tr').count()
        self.pick('sweep', 'Perform a sweep of the floor', 'S')
        page.locator('#rows tbody tr').first.locator('[data-act=remove]').click()
        self.assertEqual(count, page.locator('#rows tbody tr').count())
        page.get_by_role('button', name='Save', exact=True).click()
        page.wait_for_url(re.compile(r'/view/\d+'))
        page.get_by_role('link', name='In order').click()
        text = page.locator('table').inner_text()
        self.assertIn('Perform a sweep of the floor before leaving it', text)
        self.assertNotIn('List the classes of fire', text)


if __name__ == '__main__':
    unittest.main()
