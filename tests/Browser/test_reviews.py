"""Smoke test of the review of courseware in a real browser: the author asks a peer to review a
learning object, the peer asks for changes, the author edits and asks again, the peer approves,
and the document shows its approved revision. Run with `composer browser`.
"""

from __future__ import annotations

import re
import sys
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))

from harness import PEER, App  # noqa: E402

app: App


def setUpModule() -> None:
    global app
    app = App().__enter__()


def tearDownModule() -> None:
    app.__exit__(None, None, None)


class ReviewsCase(unittest.TestCase):
    def _open(self, username: str | None = None):
        browser = app.browser()
        page = browser.__enter__()
        self.addCleanup(lambda: self._close(browser, page))
        if username is None:
            app.sign_in(page)
        else:
            app.sign_in(page, username)
        page.on('dialog', lambda dialog: dialog.accept())
        return page

    def _close(self, browser, page) -> None:
        errors = list(page.errors)
        browser.__exit__(None, None, None)
        self.assertEqual([], errors, 'JavaScript errors on the page')

    def _edit(self, page, document: str, text: str) -> None:
        page.goto(app.url(document))
        page.get_by_role('link', name='Edit', exact=True).first.click()
        page.locator('textarea[name=reference_information]').fill(text)
        page.get_by_role('button', name=re.compile('^Save')).first.click()
        page.wait_for_url(re.compile(r'/view/\d+'))

    def test_ask_change_approve(self) -> None:
        author = self._open()
        author.goto(app.url('/learning-objects'))
        author.get_by_role('link', name='The PASS technique').first.click()
        document = re.sub(r'^https?://[^/]+', '', author.url)
        self._edit(author, document, 'Pull the pin, aim, squeeze, sweep.')

        state = author.locator('#review-state')
        self.assertIn('Not yet approved', state.inner_text())
        author.locator('#ask-review summary').click()
        author.locator('select[name=reviewer_id]').select_option(label=PEER)
        author.locator('textarea[name=comment]').fill('The four steps are new.')
        author.get_by_role('button', name=re.compile('^Ask for a review of revision')).click()
        author.wait_for_url(re.compile(r'/reviews/view/\d+'))
        review = re.sub(r'^https?://[^/]+', '', author.url)
        self.assertEqual('Review requested', author.locator('#review-status').inner_text().strip())
        self.assertEqual(0, author.locator('#decide').count(), 'the author cannot decide')

        peer = self._open(PEER)
        peer.goto(app.url('/reviews'))
        peer.locator('#to-review').get_by_role('link', name=re.compile('The PASS technique')).click()
        self.assertIn('The four steps are new.', peer.locator('#thread').inner_text())
        peer.locator('#decide textarea[name=comment]').fill('Say where to aim.')
        peer.get_by_role('button', name='Ask for changes').click()
        peer.wait_for_load_state()
        self.assertEqual('Changes requested', peer.locator('#review-status').inner_text().strip())

        self._edit(author, document, 'Pull the pin, aim at the base of the fire, squeeze, sweep.')
        self.assertIn('asked for changes', author.locator('#review-state').inner_text())
        author.locator('#ask-review summary').click()
        author.get_by_role('button', name=re.compile('^Ask for a review of revision')).click()
        author.wait_for_url(re.compile(r'/reviews/view/\d+'))
        self.assertNotEqual(review, re.sub(r'^https?://[^/]+', '', author.url))

        peer.goto(app.url('/reviews'))
        peer.locator('#to-review').get_by_role('link', name=re.compile('The PASS technique')).click()
        peer.locator('#comment-form textarea[name=body]').fill('Better.')
        peer.get_by_role('button', name='Comment', exact=True).click()
        peer.wait_for_load_state()
        self.assertIn('Better.', peer.locator('#thread').inner_text())
        peer.get_by_role('button', name=re.compile('^Approve revision')).click()
        peer.wait_for_load_state()
        self.assertEqual('Approved', peer.locator('#review-status').inner_text().strip())

        author.goto(app.url(document))
        state = author.locator('#review-state').inner_text()
        self.assertIn('Approved', state)
        self.assertIn('by peer', state)
        self.assertEqual(0, author.locator('#ask-review').count())


if __name__ == '__main__':
    unittest.main()
