"""A throwaway lo-cms for browser tests and screenshots.

`App()` sets up a fresh installation in a temporary data directory (migrations, the taxonomy, the
Floor Fire Warden reference dataset with its courseware), adds a browser author and a peer who
reviews their work (tests/Browser/prepare.php; same password), and serves it with PHP's built-in server on a free local port. AI goes to the fixture
provider, which answers from tests/Browser/ai/<task>.json, so nothing leaves the machine.

    with App() as app, app.browser() as page:
        app.sign_in(page)
        page.goto(app.url('/learning-objects'))

Needs Playwright for Python and its headless Chromium, installed beforehand; nothing here installs them.
"""

from __future__ import annotations

import contextlib
import os
import shutil
import signal
import socket
import subprocess
import tempfile
import time
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
HERE = Path(__file__).resolve().parent

USERNAME = 'author'
PEER = 'peer'
PASSWORD = 'a-long-browser-password'


class App:
    def __init__(self, keep: bool = False) -> None:
        self.keep = keep
        self.data_dir = Path(tempfile.mkdtemp(prefix='lo-cms-browser-'))
        self.port = _free_port()
        self.base = f'http://127.0.0.1:{self.port}'
        self.env = {
            **{k: v for k, v in os.environ.items() if not k.startswith(('AI_', 'DATABASE_URL'))},
            'DATA_DIR': str(self.data_dir),
            'DEBUG': 'false',
            'PHP_CLI_SERVER_WORKERS': '4',
            'AI_CONNECTION_1_NAME': 'recorded',
            'AI_CONNECTION_1_TYPE': 'fixture',
            'AI_CONNECTION_1_ENDPOINT': str(HERE / 'ai'),
            'AI_CONNECTION_1_MODEL': 'recorded',
            'AI_CATEGORY_TRANSLATION': '1',
            'AI_CATEGORY_DRAFTING': '1',
            'AI_CATEGORY_ANALYSIS': '1',
            'AI_CATEGORY_ASSISTANT': '1',
            # Notices (reviews) are built but not sent.
            'EMAIL_TRANSPORT_DEFAULT_URL': 'debug://localhost',
        }
        self.server: subprocess.Popen[bytes] | None = None
        self._playwright = None

    def __enter__(self) -> 'App':
        # The interface text is cached: a catalogue changed since the last run must be read again.
        self._run('bin/cake', 'cache', 'clear_all')
        self._run('bin/cake', 'setup', '--reference-data', '--admin-password', 'a-long-admin-password-for-tests')
        self._run('php', str(HERE / 'prepare.php'), USERNAME, PASSWORD)
        with open(self.data_dir / 'server.log', 'wb') as log:
            # What `bin/cake server` runs, started directly in its own process group so that
            # stopping it also stops the workers.
            self.server = subprocess.Popen(
                ['php', '-S', f'127.0.0.1:{self.port}', '-t', str(ROOT / 'webroot'), str(ROOT / 'webroot' / 'index.php')],
                cwd=ROOT, env=self.env, stdout=log, stderr=subprocess.STDOUT, start_new_session=True,
            )
        deadline = time.time() + 30
        while True:
            try:
                urllib.request.urlopen(self.url('/login'), timeout=2)
                break
            except OSError:
                if time.time() > deadline or self.server.poll() is not None:
                    raise RuntimeError('The app did not start; see ' + str(self.data_dir / 'server.log'))
                time.sleep(0.2)
        return self

    def __exit__(self, *exc: object) -> None:
        if self.server is not None:
            os.killpg(self.server.pid, signal.SIGTERM)
            try:
                self.server.wait(timeout=10)
            except subprocess.TimeoutExpired:
                os.killpg(self.server.pid, signal.SIGKILL)
        if self._playwright is not None:
            self._playwright.stop()
        if not self.keep:
            shutil.rmtree(self.data_dir, ignore_errors=True)

    def url(self, path: str) -> str:
        return self.base + path

    @contextlib.contextmanager
    def browser(self, locale: str = 'en-CA', width: int = 1280, height: int = 900):
        """A fresh browser context (no cookies) with one page; JavaScript errors fail loudly."""
        from playwright.sync_api import sync_playwright

        if self._playwright is None:
            self._playwright = sync_playwright().start()
        browser = self._playwright.chromium.launch()
        context = browser.new_context(locale=locale, viewport={'width': width, 'height': height})
        context.set_default_timeout(10_000)
        page = context.new_page()
        page.errors = []
        page.on('pageerror', lambda error: page.errors.append(str(error)))
        try:
            yield page
        finally:
            context.close()
            browser.close()

    def sign_in(self, page, username: str = USERNAME, password: str = PASSWORD) -> None:
        page.goto(self.url('/login'))
        page.locator('input[name=username]').fill(username)
        page.locator('input[name=password]').fill(password)
        page.locator('input[name=password]').press('Enter')
        page.wait_for_load_state()
        if '/login' in page.url:
            raise RuntimeError('Sign-in failed for ' + username)

    def switch_language(self, page, locale: str) -> None:
        """Use the header's language switch (it also saves the signed-in user's preference)."""
        page.locator('.navbar .dropdown-toggle', has=page.locator('.bi-translate')).click()
        page.locator(f'button.dropdown-item[lang="{locale.replace("_", "-")}"]').click()
        page.wait_for_load_state()

    def _run(self, *command: str) -> None:
        result = subprocess.run(command, cwd=ROOT, env=self.env, capture_output=True, text=True)
        if result.returncode != 0:
            raise RuntimeError(f'{" ".join(command)} failed:\n{result.stdout}\n{result.stderr}')


def _free_port() -> int:
    with socket.socket() as s:
        s.bind(('127.0.0.1', 0))
        return s.getsockname()[1]
