"""Smoke tests of the assistant panel (assistant.js) and its proposals in a real browser, answered
by the fixture provider (tests/Browser/ai/assistant.json: a script per question, each a tool call
then the answer). Run with `composer browser`.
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


class AssistantCase(unittest.TestCase):
    def setUp(self) -> None:
        self._browser = app.browser()
        self.page = self._browser.__enter__()
        app.sign_in(self.page)
        self.page.on('dialog', lambda dialog: dialog.accept())

    def tearDown(self) -> None:
        errors = list(self.page.errors)
        self._browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def test_a_conversation_follows_the_person_and_can_be_deleted(self) -> None:
        page = self.page
        page.goto(app.url('/courses'))
        page.get_by_role('button', name='Assistant').click()
        panel = page.locator('#assistant')
        panel.locator('[data-assistant-empty]').wait_for()
        panel.locator('#assistant-message').fill('Which course trains floor fire wardens?')
        panel.locator('#assistant-message').press('Enter')
        answer = panel.locator('[data-role=assistant]')
        answer.wait_for()
        self.assertIn('Searched the courseware: warden', panel.locator('[data-role=tool]').inner_text())
        self.assertEqual('Floor Fire Warden', answer.locator('strong').inner_text())
        self.assertEqual('/curricula', answer.locator('a').get_attribute('href'))

        # On another page the conversation is still there.
        page.goto(app.url('/curricula'))
        page.get_by_role('button', name='Assistant').click()
        panel.locator('[data-role=assistant]').wait_for()
        self.assertIn('Which course trains floor fire wardens?', panel.locator('[data-role=user]').inner_text())

        # It is listed, and deleting it empties the panel.
        panel.locator('[data-assistant-history]').click()
        row = panel.locator('#assistant-conversations .list-group-item', has_text='Which course trains floor fire wardens?')
        row.wait_for()
        row.get_by_role('button', name='Delete: Which course trains floor fire wardens?').click()
        panel.locator('[data-assistant-empty]').wait_for()
        panel.locator('#assistant-conversations', has_text='No conversations yet.').wait_for()

    def ask(self, question: str) -> None:
        page = self.page
        page.get_by_role('button', name='Assistant').click()
        panel = page.locator('#assistant')
        panel.locator('[data-assistant-new]').click()
        panel.locator('#assistant-message').fill(question)
        panel.locator('#assistant-message').press('Enter')
        panel.get_by_role('link', name='Review the proposal').click()
        page.wait_for_url(re.compile(r'/proposals/view/\d+'))

    def test_proposed_learning_objects_are_accepted_edited_or_discarded(self) -> None:
        page = self.page
        page.goto(app.url('/competencies'))
        self.ask('Draft learning objects for the sweep and the status report.')
        items = page.locator('.proposal-item')
        self.assertEqual(2, items.count())
        self.assertIn('Check every room, washroom and storeroom.', items.nth(0).inner_text())
        self.assertIn('Why: No learning object teaches the sweep yet.', items.nth(0).inner_text())

        # The first is edited in the learning object's own form.
        items.nth(0).get_by_role('link', name='Edit').click()
        page.locator('#proposal-notice').wait_for()
        self.assertEqual('Sweeping a floor before leaving it', page.locator('input[name=title]').input_value())
        page.locator('input[name=title]').fill('The floor sweep')
        page.get_by_role('button', name='Save', exact=True).click()
        page.wait_for_url(re.compile(r'/learning-objects/view/\d+'))
        self.assertIn('The floor sweep', page.locator('h1').inner_text())

        # Back on the proposal: the second is accepted as it is.
        page.goto(app.url('/proposals'))
        page.locator('#proposals a', has_text='Sweeping the floor and reporting').click()
        items = page.locator('.proposal-item')
        self.assertEqual('edited', items.nth(0).get_attribute('data-status'))
        items.nth(1).get_by_role('button', name='Accept').click()
        page.locator('.alert', has_text='Accepted and saved.').wait_for()
        self.assertEqual('accepted', page.locator('.proposal-item').nth(1).get_attribute('data-status'))
        page.locator('.proposal-item').nth(1).get_by_role('link', name='Open it').click()
        self.assertIn('Reporting to the responding team', page.locator('h1').inner_text())

    def test_a_proposed_change_is_shown_word_by_word_and_discarded(self) -> None:
        page = self.page
        page.goto(app.url('/learning-objects'))
        self.ask('Shorten the PASS title.')
        item = page.locator('.proposal-item')
        added = ' '.join(item.locator('.diff ins').all_inner_texts())
        removed = ' '.join(item.locator('.diff del').all_inner_texts())
        self.assertIn('squeeze', added)
        self.assertIn('technique', removed)
        item.get_by_role('button', name='Discard').click()
        page.locator('.alert', has_text='Discarded.').wait_for()
        self.assertEqual('discarded', page.locator('.proposal-item').get_attribute('data-status'))


if __name__ == '__main__':
    unittest.main()
