"""Renders icon.svg to icon.png (1024 x 1024) with headless Chromium.

Needs Playwright for Python and its Chromium. Usage: python3 render-icon.py [output.png]
"""

import pathlib
import sys

from playwright.sync_api import sync_playwright

here = pathlib.Path(__file__).resolve().parent
out = pathlib.Path(sys.argv[1]) if len(sys.argv) > 1 else here / 'icon.png'
svg = (here / 'icon.svg').read_text(encoding='utf-8')

with sync_playwright() as p:
    browser = p.chromium.launch()
    page = browser.new_page(viewport={'width': 1024, 'height': 1024})
    page.set_content(
        '<style>html,body{margin:0;background:transparent}svg{display:block}</style>' + svg)
    page.locator('svg').screenshot(path=str(out), omit_background=True)
    browser.close()
print(out)
