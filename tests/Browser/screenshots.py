"""Regenerate the help manual's screenshots, in every interface language.

    composer screenshots              # all of them
    composer screenshots -- editor    # those whose name contains "editor"

Each shot opens a screen of a throwaway installation loaded with the invented Floor Fire Warden
reference dataset (tests/Browser/harness.py) and writes resources/help/<topic>/figures/
<name>.<language>.png. Run it after changing a screen a topic shows, look at the result, and commit
the images with the change. Never replace one with a screenshot taken by hand: that would carry
real content into the repository and stop matching the next regeneration.

A topic shows a shot with ![caption](figures/<name>.en.png) in en.md and .fr.png in fr.md;
`bin/cake help_audit` checks the names and that every image is used.
"""

from __future__ import annotations

import io
import re
import sys
from dataclasses import dataclass
from pathlib import Path
from typing import Callable

sys.path.insert(0, str(Path(__file__).resolve().parent))

from harness import App, ROOT  # noqa: E402

LANGUAGES = {'en': 'en_CA', 'fr': 'fr_CA'}
WIDTH = 1200


@dataclass
class Shot:
    topic: str
    name: str
    path: str
    # Where the image stops: the bottom of the first element this selector finds (plus a margin),
    # else the whole page. Selectors must not depend on the language shown.
    until: str | None = None
    prepare: Callable | None = None
    # Where it starts: the top of the first element this selector finds (minus a margin), else the
    # top of the page.
    start: str | None = None


def open_details(page) -> None:
    page.locator('form details').first.evaluate('d => d.open = true')


def generate_manual(page) -> None:
    """Generate a draft Instructor Manual in the page's language; the shot is the manual's page."""
    page.select_option('#publish-type', 'instructor')
    page.select_option('#publish-release', 'draft')
    page.locator('#publish-form button').click()
    page.wait_for_url(re.compile(r'/publications/view/\d+'))


def choose_first_specific(page) -> None:
    page.locator('[data-facet="specific"] a').first.click()
    page.wait_for_load_state()


SHOTS = [
    Shot('competency-hierarchy', 'hierarchy', '/competencies', until='li.border-bottom >> nth=11'),
    Shot('learning-objects', 'editor', 'LO:The classes of fire', until='[data-field="reference_information"][data-reference]'),
    Shot('learning-activities', 'editor', 'LA:Extinguisher briefing', until='[data-ordered="learning_activity_objects"]'),
    Shot('references', 'view', 'REF:Fire classes chart'),
    Shot('translating-content', 'outdated', 'LO:When the fire alarm sounds', until='form details', prepare=open_details),
    Shot('courses-and-outlines', 'view', 'C:FFW-101', until='#outline'),
    Shot('courses-and-outlines', 'outline-editor', 'CE:FFW-101', start='#outline-editor', until='[data-outline-items]'),
    Shot('external-training-and-staffing', 'editor', 'ETE:Live-fire extinguisher practice', start='#covered-competencies', until='.picker'),
    Shot('curricula-and-coverage', 'coverage', 'CU:Floor fire warden qualification', start='#coverage', until='#coverage-table'),
    Shot('curricula-and-coverage', 'outline-editor', 'CUE:Floor fire warden qualification', start='#curriculum-outline-editor', until='[data-outline-items]'),
    Shot('publishing-manuals', 'publication', 'C:FFW-101', until='#bill-of-material', prepare=generate_manual),
    Shot('publishing-manuals', 'course-section', 'C:FFW-101', start='#publications', until='#publications'),
    Shot('searching', 'facets', '/search?q=extinguisher', until='#search-facets', prepare=choose_first_specific),
]

_ids: dict[str, int] = {}


def resolve(app: App, page, target: str) -> str:
    """Turn `LO:<title>`-style targets into URLs, using the English titles of the reference data."""
    kinds = {
        'LO': '/learning-objects', 'LA': '/learning-activities', 'REF': '/references', 'C': '/courses', 'CE': '/courses',
        'CU': '/curricula', 'CUE': '/curricula', 'ETE': '/external-trainings',
    }
    kind, _, title = target.partition(':')
    if kind not in kinds:
        return target
    if target not in _ids:
        page.goto(app.url(kinds[kind]))
        if kind in ('C', 'CE'):
            # Courses by code, which the list shows before the title.
            link = page.locator('a.list-group-item', has=page.locator('.font-monospace', has_text=re.compile(r'^' + re.escape(title) + r'$')))
        else:
            heading = page.locator('.fw-semibold', has_text=re.compile(r'^\s*' + re.escape(title) + r'\s*$'))
            link = page.locator('a.list-group-item', has=heading)
        _ids[target] = int(link.get_attribute('href').rstrip('/').split('/')[-1])
    action = 'view' if kind in ('REF', 'C', 'CU') else 'edit'
    return f'{kinds[kind]}/{action}/{_ids[target]}'


def make_outdated(app: App, page) -> None:
    """Edit a reference text so its French translation is outdated, for the translating-content shot."""
    page.goto(app.url(resolve(app, page, 'LO:When the fire alarm sounds')))
    page.locator('[data-reference][data-field="reference_information"]').fill(
        "Stop work, take your warden vest and flashlight, and start the floor's evacuation. "
        'Do not wait to find out whether it is a drill.'
    )
    page.locator('button[name=save]').click()
    page.wait_for_url(re.compile(r'/view/\d+'))


def save_png(data: bytes, path: Path) -> None:
    """Write a PNG with a reduced palette: a screen has few colours, and the repository keeps every version."""
    try:
        from PIL import Image
    except ImportError:
        path.write_bytes(data)
        return
    image = Image.open(io.BytesIO(data)).convert('RGB')
    image.quantize(colors=128, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(path, optimize=True)


def main(argv: list[str]) -> int:
    wanted = argv[1:]
    shots = [s for s in SHOTS if not wanted or any(w in f'{s.topic}/{s.name}' for w in wanted)]
    if not shots:
        print('No shot matches ' + ' '.join(wanted))
        return 1
    with App() as app:
        with app.browser(width=WIDTH, height=900) as page:
            app.sign_in(page)
            make_outdated(app, page)
            for shot in shots:
                resolve(app, page, shot.path)
        for language, locale in LANGUAGES.items():
            with app.browser(locale=locale.replace('_', '-'), width=WIDTH, height=900) as page:
                app.sign_in(page)
                app.switch_language(page, locale)
                for shot in shots:
                    page.goto(app.url(resolve(app, page, shot.path)))
                    if shot.prepare:
                        shot.prepare(page)
                    top = 0
                    height = page.evaluate('document.documentElement.scrollHeight')
                    # Measured from the top of the page, whatever is scrolled.
                    offset = page.evaluate('window.scrollY')
                    if shot.start:
                        top = max(0, int(page.locator(shot.start).first.bounding_box()['y'] + offset - 16))
                    if shot.until:
                        box = page.locator(shot.until).first.bounding_box()
                        height = min(height, int(box['y'] + offset + box['height'] + 24))
                    height -= top
                    data = page.screenshot(clip={'x': 0, 'y': top, 'width': WIDTH, 'height': height}, full_page=True)
                    target = ROOT / 'resources' / 'help' / shot.topic / 'figures' / f'{shot.name}.{language}.png'
                    target.parent.mkdir(parents=True, exist_ok=True)
                    save_png(data, target)
                    print(f'{target.relative_to(ROOT)}  {WIDTH}×{height}')
                if page.errors:
                    print('JavaScript errors: ' + '; '.join(page.errors))
                    return 1
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
