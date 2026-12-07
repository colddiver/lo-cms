"""Smoke tests of the course screens in a real browser (webroot/js/course-outline.js and
course-checks.js): the outline editor, the AI outline proposal and course texts, and the checks on
a course page, against the reference courseware and the fixture AI provider (tests/Browser/ai).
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


class CourseCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def open_course(self, code: str) -> None:
        self.page.goto(app.url('/courses'))
        self.page.locator('a.list-group-item', has_text=code).click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))

    def outline(self):
        return self.page.locator('[data-outline-items]')

    def rows(self) -> list[tuple[str, int, str]]:
        """(type, depth, title) of each outline row, as the form would post them."""
        return [tuple(r) for r in self.outline().locator('> li').evaluate_all('''els => els.map(li => [
            li.dataset.type,
            parseInt(li.querySelector("[data-outline-depth]").value, 10),
            li.dataset.type === "group" ? li.querySelector("[data-outline-title]").value : li.querySelector("[data-outline-text]").textContent.split(" (")[0],
        ])''')]

    def row(self, text: str):
        return self.outline().locator('> li').filter(has=self.page.locator('[data-outline-text]', has_text=text)).first

    def group(self, title: str):
        index = next(i for i, r in enumerate(self.rows()) if r[0] == 'group' and r[2] == title)
        return self.outline().locator('> li').nth(index)

    def choose(self, select: str, text: str) -> None:
        locator = self.page.locator(select)
        locator.select_option(locator.locator('option', has_text=text).first.get_attribute('value'))

    def add_group(self, title: str) -> None:
        self.page.locator('#outline-group-title').fill(title)
        self.page.locator('[data-outline-add=group]').click()

    def add(self, kind: str, text: str) -> None:
        select = '#outline-activity' if kind == 'learning_activity' else '#outline-object'
        self.choose(select, text)
        self.page.locator(f'[data-outline-add={kind}]').click()

    def save(self) -> None:
        self.page.locator('button[name=save]').click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))

    def reopen(self) -> None:
        self.page.goto(self.page.url.replace('/view/', '/edit/'))


class OutlineEditorTest(CourseCase):
    def test_build_move_and_save_an_outline(self) -> None:
        self.page.goto(app.url('/courses/add'))
        self.page.locator('[data-reference][data-field="title"]').fill('Floor Fire Warden, refresher')
        self.page.locator('#course-code').fill('FFW-201')
        self.page.locator('input[name="units[_ids][]"]').first.check()

        self.add_group('Extinguishers')
        # An activity brings its learning objects beneath it.
        self.add('learning_activity', 'Extinguisher briefing')
        self.add('learning_object', 'When the fire alarm sounds')
        self.assertEqual([
            ('group', 0, 'Extinguishers'),
            ('learning_activity', 1, 'Extinguisher briefing'),
            ('learning_object', 2, 'The classes of fire'),
            ('learning_object', 2, 'Reading an extinguisher label'),
            ('learning_object', 2, 'The PASS technique'),
            ('learning_object', 1, 'When the fire alarm sounds'),
        ], self.rows())

        # Indent puts it under the activity, and back.
        alarm = self.row('When the fire alarm sounds')
        alarm.locator('[data-outline-action=indent]').click()
        self.assertEqual(('learning_object', 2, 'When the fire alarm sounds'), self.rows()[5])
        alarm.locator('[data-outline-action=indent]').click()
        self.assertEqual(('learning_object', 1, 'When the fire alarm sounds'), self.rows()[5])

        # A group moves with what it holds; an activity with its learning objects.
        self.add_group('Evacuation')
        self.add('learning_object', 'The evacuation routes of your floor')
        self.group('Evacuation').locator('[data-outline-action=up]').click()
        self.assertEqual(['Evacuation', 'The evacuation routes of your floor', 'Extinguishers', 'Extinguisher briefing'], [r[2] for r in self.rows()[:4]])
        self.row('When the fire alarm sounds').locator('[data-outline-action=up]').click()
        self.assertEqual(['Extinguishers', 'When the fire alarm sounds', 'Extinguisher briefing'], [r[2] for r in self.rows()[2:5]])
        # Above its group's title, a row joins the group before.
        self.row('When the fire alarm sounds').locator('[data-outline-action=up]').click()
        self.assertEqual(['Evacuation', 'The evacuation routes of your floor', 'When the fire alarm sounds', 'Extinguishers'], [r[2] for r in self.rows()[:4]])

        # Dragging the briefing above the alarm moves the activity and its three learning objects.
        self.row('Extinguisher briefing').drag_to(self.row('When the fire alarm sounds'), target_position={'x': 40, 'y': 2})
        self.assertEqual([
            ('group', 0, 'Evacuation'),
            ('learning_object', 1, 'The evacuation routes of your floor'),
            ('learning_activity', 1, 'Extinguisher briefing'),
            ('learning_object', 2, 'The classes of fire'),
            ('learning_object', 2, 'Reading an extinguisher label'),
            ('learning_object', 2, 'The PASS technique'),
            ('learning_object', 1, 'When the fire alarm sounds'),
            ('group', 0, 'Extinguishers'),
        ], self.rows())

        # Removing a learning object under the activity, then the empty group.
        self.row('Reading an extinguisher label').locator('[data-outline-action=remove]').click()
        self.group('Extinguishers').locator('[data-outline-action=remove]').click()
        names = self.outline().locator('input[name$="[type]"]').evaluate_all('els => els.map(e => e.name)')
        self.assertEqual([f'course_outline_items[{i}][type]' for i in range(6)], names)

        self.page.locator('[data-outline-translation="fr_CA"]').first.fill('Évacuation')
        self.save()
        main = self.page.locator('#outline').inner_text()
        self.assertIn('Evacuation', main)
        self.assertIn('Extinguisher briefing', main)
        self.reopen()
        self.assertEqual([
            ('group', 0, 'Evacuation'),
            ('learning_object', 1, 'The evacuation routes of your floor'),
            ('learning_activity', 1, 'Extinguisher briefing'),
            ('learning_object', 2, 'The classes of fire'),
            ('learning_object', 2, 'The PASS technique'),
            ('learning_object', 1, 'When the fire alarm sounds'),
        ], self.rows())
        self.assertEqual('Évacuation', self.page.locator('[data-outline-translation="fr_CA"]').first.input_value())

        # Removing a group removes what it holds; emptied, the outline posts an empty list.
        self.group('Evacuation').locator('[data-outline-action=remove]').click()
        self.assertEqual([], self.rows())
        self.assertTrue(self.page.locator('[data-outline-blank]').is_enabled())
        self.save()
        self.assertIn('The outline is empty.', self.page.locator('#outline').inner_text())


class CourseAiTest(CourseCase):
    def test_propose_an_outline_and_draft_the_texts(self) -> None:
        self.page.goto(app.url('/courses/add'))
        for title in ['The classes of fire', 'Reading an extinguisher label', 'The PASS technique',
                      'The evacuation routes of your floor', 'When the fire alarm sounds']:
            option = self.page.locator('#outline-start option', has_text=title).first
            option.evaluate('o => o.selected = true')
        self.page.locator('[data-course-ai=outline]').click()
        self.page.locator('[data-course-ai-result]').filter(has_text='Filled in by a model').wait_for()
        self.assertEqual([
            ('group', 0, 'Know your extinguishers'),
            ('learning_activity', 1, 'Extinguisher briefing'),
            ('learning_object', 2, 'The classes of fire'),
            ('learning_object', 2, 'Reading an extinguisher label'),
            ('learning_object', 2, 'The PASS technique'),
            ('group', 0, 'Lead the evacuation'),
            ('learning_object', 1, 'When the fire alarm sounds'),
            ('learning_activity', 1, 'Evacuation walk-through'),
            ('learning_object', 2, 'The evacuation routes of your floor'),
        ], self.rows())
        self.assertIn('Every learning object has an activity.', self.page.locator('[data-course-ai-result]').inner_text())
        self.assertIn('Extinguisher briefing (45 min)', self.page.locator('[data-reference][data-field="schedule"]').input_value())
        self.assertNotEqual('', self.page.locator('#ai-run-id').input_value())

        # Proposing again asks before replacing the outline.
        self.page.once('dialog', lambda dialog: dialog.dismiss())
        self.page.locator('[data-course-ai=outline]').click()
        self.assertEqual(9, len(self.rows()))

        self.page.locator('[data-course-ai=texts]').click()
        self.page.locator('[data-course-ai-result]').filter(has_text='Filled in by a model').wait_for()
        self.assertEqual('Drafted introduction.', self.page.locator('[data-reference][data-field="introduction"]').input_value())
        self.assertEqual('Drafted course standards.', self.page.locator('[data-reference][data-field="course_standards"]').input_value())

    def test_checks_on_a_course_page(self) -> None:
        self.open_course('FFW-101')
        self.reopen()
        self.page.locator('#duration-minutes').fill('90')
        self.save()
        self.assertIn('15 minutes over the planned duration', self.page.locator('#course-facts').inner_text())

        self.page.locator('[data-course-check=timeframe]').click()
        result = self.page.locator('[data-check-result=timeframe]')
        result.wait_for()
        self.assertIn('1 h 45 min, 15 minutes more than the planned 1 h 30 min', result.inner_text())
        self.assertIn('Move to recruitment or a prerequisite', result.inner_text())
        self.assertIn('List the classes of fire', result.inner_text())

        self.page.locator('[data-course-check=alignment]').click()
        result = self.page.locator('[data-check-result=alignment]')
        result.wait_for()
        self.assertIn('Describe the PASS technique', result.inner_text())
        self.assertIn('Let each learner practise with a training extinguisher.', result.inner_text())


if __name__ == '__main__':
    unittest.main()
