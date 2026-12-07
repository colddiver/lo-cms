"""Smoke tests of the courseware editor in a real browser (webroot/js/documents.js).

Ordered lists (included references, covered learning objects), AI translation and language sync,
the "I have reviewed this translation" box, and the drafting buttons, against the reference
courseware and the fixture AI provider (tests/Browser/ai). Run with `composer browser`.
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


class EditorCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def edit(self, path: str, title: str) -> None:
        """Open the editor of the document titled `title` from the list at `path`."""
        self.page.goto(app.url(path))
        heading = self.page.locator('.fw-semibold', has_text=re.compile(r'^\s*' + re.escape(title) + r'\s*$'))
        self.page.locator('a.list-group-item', has=heading).click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))
        self.page.goto(self.page.url.replace('/view/', '/edit/'))

    def choose(self, select: str, text: str) -> None:
        """Select the option of `select` whose text contains `text`."""
        locator = self.page.locator(select)
        value = locator.locator('option', has_text=text).first.get_attribute('value')
        locator.select_option(value)

    def save(self) -> None:
        self.page.locator('button[name=save]').click()
        self.page.wait_for_url(re.compile(r'/view/\d+'))

    def reopen(self) -> None:
        self.page.goto(self.page.url.replace('/view/', '/edit/'))

    def ordered(self, name: str):
        return self.page.locator(f'[data-ordered="{name}"]')

    def items(self, name: str) -> list[str]:
        """Titles of the rows, without the sub-competency some lists add in brackets."""
        texts = self.ordered(name).locator('[data-ordered-items] [data-ordered-text]').all_inner_texts()
        return [t.split(' (')[0].strip() for t in texts]

    def add(self, name: str, title: str) -> None:
        self.choose(f'[data-ordered="{name}"] [data-ordered-source]', title)
        self.ordered(name).locator('[data-ordered-add]').click()

    def input_names(self, name: str) -> list[str]:
        return self.ordered(name).locator('[data-ordered-items] input[type=hidden]').evaluate_all('els => els.map(e => e.name)')

    def field(self, field: str, locale: str | None = None):
        if locale is None:
            return self.page.locator(f'[data-reference][data-field="{field}"]')
        return self.page.locator(f'[data-locale="{locale}"][data-field="{field}"]')


class OrderedListTest(EditorCase):
    def test_learning_objects_of_an_activity_are_reordered_removed_added_and_saved(self) -> None:
        name = 'learning_activity_objects'
        self.edit('/learning-activities', 'Extinguisher briefing')
        self.assertEqual(['The classes of fire', 'Reading an extinguisher label', 'The PASS technique'], self.items(name))

        box = self.ordered(name)
        box.locator('li', has_text='The PASS technique').locator('[data-move=up]').click()
        box.locator('li', has_text='The classes of fire').locator('[data-move=down]').click()
        box.locator('li', has_text='Reading an extinguisher label').locator('[data-move=remove]').click()
        self.add(name, 'When the fire alarm sounds')
        # Adding one that is already there changes nothing.
        self.add(name, 'The PASS technique')

        self.assertEqual(['The PASS technique', 'The classes of fire', 'When the fire alarm sounds'], self.items(name))
        self.assertEqual([f'{name}[{i}][learning_object_id]' for i in range(3)], self.input_names(name))
        self.assertEqual('', box.locator('[data-ordered-source]').input_value())

        self.save()
        self.reopen()
        self.assertEqual(['The PASS technique', 'The classes of fire', 'When the fire alarm sounds'], self.items(name))

    def test_references_of_a_learning_object_can_be_emptied(self) -> None:
        name = 'learning_object_references'
        self.edit('/learning-objects', 'The PASS technique')
        box = self.ordered(name)
        self.assertEqual([], self.items(name))
        self.assertTrue(box.locator('[data-ordered-empty]').is_visible())

        self.add(name, 'Fire classes chart')
        self.assertFalse(box.locator('[data-ordered-empty]').is_visible())
        self.assertTrue(box.locator('[data-ordered-blank]').is_disabled())
        self.save()
        self.assertIn('Fire classes chart', self.page.locator('main').inner_text())

        self.reopen()
        self.assertEqual(['Fire classes chart'], self.items(name))
        box.locator('li', has_text='Fire classes chart').locator('[data-move=remove]').click()
        self.assertTrue(box.locator('[data-ordered-empty]').is_visible())
        # With no rows left, the blank input posts the empty list so the link is removed.
        self.assertTrue(box.locator('[data-ordered-blank]').is_enabled())
        self.save()
        self.reopen()
        self.assertEqual([], self.items(name))


class TranslationTest(EditorCase):
    def review_box(self, locale: str = 'fr_CA'):
        return self.page.locator(f'[data-reviewed="{locale}"]')

    def review_value(self, locale: str = 'fr_CA') -> str:
        return self.page.locator(f'[data-review="{locale}"]').input_value()

    def status(self, locale: str = 'fr_CA') -> str:
        return self.page.locator(f'[data-translation-head="{locale}"] .badge').inner_text().strip()

    def test_translate_fills_the_translation_and_asks_for_a_review(self) -> None:
        self.page.goto(app.url('/learning-objects/add'))
        self.field('title').fill('Keep exits clear')
        self.field('reference_information').fill('Never block an exit door, even for a moment.')
        self.choose('#competency-id', 'evacuation routes')
        self.page.locator('input[name="units[_ids][]"]').first.check()
        self.assertFalse(self.review_box().is_visible())

        self.page.locator('[data-ai="translate"][data-locale="fr_CA"]').click()
        self.page.locator('[data-ai-result="fr_CA"]').filter(has_text='Filled in by a model').wait_for()
        self.assertEqual('Garder les issues dégagées', self.field('title', 'fr_CA').input_value())
        self.assertIn("Ne bloquez jamais une porte d'issue", self.field('reference_information', 'fr_CA').input_value())
        self.assertNotEqual('', self.page.locator('#ai-run-id').input_value())
        self.assertTrue(self.page.locator('[data-ai="translate"]').is_enabled())

        # The box is shown unticked; ticking it says the translation was read.
        self.assertTrue(self.review_box().is_visible())
        self.assertFalse(self.review_box().locator('input').is_checked())
        self.assertEqual('1', self.review_value())
        self.review_box().locator('input').check()
        self.assertEqual('0', self.review_value())
        self.review_box().locator('input').uncheck()
        self.assertEqual('1', self.review_value())

        self.save()
        self.reopen()
        self.assertEqual('Needs review', self.status())
        self.assertTrue(self.review_box().is_visible())
        self.review_box().locator('input').check()
        self.save()
        self.reopen()
        self.assertEqual('Current', self.status())
        self.assertFalse(self.review_box().is_visible())

    def test_update_from_the_reference_after_the_reference_changed(self) -> None:
        self.edit('/learning-objects', 'When the fire alarm sounds')
        self.assertEqual('Current', self.status())
        self.assertEqual(0, self.page.locator('[data-ai="sync"]').count())
        self.field('reference_information').fill(
            'Stop work, take your warden vest and flashlight, and start the floor\'s evacuation. '
            'Do not wait to find out whether it is a drill.'
        )
        self.save()

        self.reopen()
        self.assertEqual('Outdated', self.status())
        self.page.locator('[data-ai="sync"][data-locale="fr_CA"]').click()
        self.page.locator('[data-ai-result="fr_CA"]').filter(has_text='Filled in by a model').wait_for()
        self.assertIn('lampe de poche', self.field('reference_information', 'fr_CA').input_value())
        self.assertTrue(self.review_box().is_visible())
        self.save()
        self.reopen()
        self.assertEqual('Needs review', self.status())


class DraftingTest(EditorCase):
    def test_draft_the_content_asks_before_replacing_text(self) -> None:
        self.edit('/learning-objects', 'The evacuation routes of your floor')
        before = self.field('reference_information').input_value()
        button = self.page.locator('[data-ai-draft="fields"]')

        self.page.once('dialog', lambda dialog: dialog.dismiss())
        button.click()
        self.assertEqual(before, self.field('reference_information').input_value())

        self.page.once('dialog', lambda dialog: dialog.accept())
        button.click()
        self.page.locator('[data-ai-draft-result]').filter(has_text='Filled in by a model').wait_for()
        self.assertEqual('Drafted reference information.', self.field('reference_information').input_value())
        self.assertEqual('Drafted instructor information.', self.field('instructor_information').input_value())
        self.assertEqual('1. A drafted workbook question.', self.field('workbook_information').input_value())
        self.assertNotEqual('', self.page.locator('#ai-run-id').input_value())

    def test_suggested_activity_fills_the_form(self) -> None:
        self.page.goto(app.url('/learning-activities/add'))
        self.add('learning_activity_objects', 'Reading an extinguisher label')
        self.page.locator('[data-ai-draft="activities"]').click()
        suggestions = self.page.locator('#activity-suggestions .list-group-item')
        suggestions.first.wait_for()
        self.assertEqual(2, suggestions.count())
        self.assertIn('Label quiz – A, 20 min', suggestions.first.inner_text())

        suggestions.first.get_by_role('button', name='Use this').click()
        self.assertEqual('Label quiz', self.field('title').input_value())
        self.assertEqual('20', self.page.locator('#delivery-minutes').input_value())
        self.assertEqual('A – Academic understanding', self.page.locator('#environment-id option:checked').inner_text().strip())
        self.assertEqual(['Questioning'], self.checked('strategy'))
        self.assertEqual(['Whiteboard'], self.checked('resource'))
        self.assertEqual('Learners read the labels of three extinguishers.', self.field('aim').input_value())
        self.assertIn('active', suggestions.first.get_attribute('class'))

    def checked(self, lookup: str) -> list[str]:
        return self.page.locator(f'[data-lookup={lookup}]:checked').evaluate_all(
            'els => els.map(e => document.querySelector(`label[for="${e.id}"]`).textContent.trim())'
        )

    def test_drafted_exam_items_are_appended_numbered(self) -> None:
        self.page.goto(app.url('/exams/add'))
        self.choose('#exam-competencies', 'List the classes of fire')
        self.page.locator('[data-ai-draft="exam-items"]').click()
        self.page.locator('[data-ai-draft-result]').filter(has_text='Filled in by a model').wait_for()
        self.assertEqual('1. Name the class of a fire in a deep fryer.', self.field('learner_copy').input_value())
        self.assertEqual('1. Class K.\n   *Assesses: List the classes of fire*', self.field('answer_key').input_value())
        self.assertEqual('1. One mark.', self.field('marking_guide').input_value())


if __name__ == '__main__':
    unittest.main()
