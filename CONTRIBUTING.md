# Contributing to lo-cms

The [README](README.md) covers what lo-cms does and how to run it, and
[docs/design.md](docs/design.md) the concepts, the data model and the decisions behind them. This
file is for working on the code: the rules it follows, the checks, and what is easy to get wrong.

## How contributions work

lo-cms is developed in another repository and published on GitHub at each release, as one commit
per release, so a pull request is not merged on GitHub. When one is accepted, the change is applied
to the main repository with you credited as co-author (`Co-authored-by`), it ships in the next
release, and the pull request is closed with a link to that release. Issues are welcome as usual.

Contributions are accepted under the project's license, AGPL-3.0-or-later ([LICENSE](LICENSE)).
Before you open a pull request, `composer check` must pass, and a change in behaviour comes with
tests.

## Rules for changes

- **Every user-visible string goes through `__()`**, and its French goes in `bin/i18n/fr_CA.py`
  (then `python3 bin/i18n/build_po.py fr_CA`). `bin/cake i18n_check` fails otherwise. To collect
  new strings: `bin/cake i18n extract --paths src,templates,config --output resources/locales
  --merge no --overwrite --extract-core no`.
- **Update the help manual with the feature.** If a change alters what somebody sees or does, the
  topic in `resources/help/<slug>/{en,fr}.md` is part of the change, not a follow-up. New screens
  get a topic (listed in `resources/help/manifest.php`) and a `Ui->helpLink()` beside their title.
  `bin/cake help_audit` checks languages, headings, figures, sections and links, but it cannot know
  a screen was added: walk the navigation.
- **Screenshots in the manual are generated, never taken by hand:** after changing a screen that a
  topic shows (`resources/help/*/figures/*.png`), run `composer screenshots`, look at the images,
  and commit them with the change.
- The manual describes what exists; `docs/design.md` records decisions. Neither copies the other.
- **lo-cms ships no content from any real organization.** Examples, tests and screenshots use the
  invented *Floor Fire Warden* reference course, `example.com` / `example.org` addresses and the
  documentation IP ranges (`192.0.2.0/24`, `198.51.100.0/24`, `203.0.113.0/24`).

## Checks

```bash
composer check      # tests (in-memory SQLite), phpcs, PHPStan, translations, help manual
composer cs-fix     # fix code style
composer browser    # browser smoke tests (Playwright for Python and headless Chromium)
composer screenshots   # regenerate the help manual's screenshots
```

`bin/check.sh` runs `composer check`, then the tests again on MariaDB, so database portability is
checked rather than assumed. Give it a test database whose name ends in `_test` (it is dropped and
created again on each run), either per run or once per clone:

```bash
LOCMS_MARIADB_TEST_URL='mysql://user:pass@host/locms_test?encoding=utf8mb4' bin/check.sh
git config locms.mariadbTestUrl 'mysql://user:pass@host/locms_test?encoding=utf8mb4'
```

`SKIP_MARIADB=1` skips the MariaDB run where there is none.

`composer hooks` (once per clone, `git config core.hooksPath .githooks`) turns on a pre-push hook
that runs `bin/check.sh`, then `composer browser` when the pushed commits change what makes a page,
so a push that would fail stops before it leaves your machine.

## Easy to get wrong

- **A topic's screenshot belongs to one language:** `editor.fr.png` is used only by `fr.md`; the
  audit fails otherwise. Regeneration is byte-stable, so an unchanged screen leaves no diff.
- **Sections in the help manifest are plain English data,** never `__()`: the manifest is cached
  per process, so a translation there would serve the first request's language to everyone.
- **A help link names a section by an explicit `{#id}`** on the heading, the same in both
  languages; `help_audit` checks every `Ui->helpLink()`.
- **No raw HTML from users:** content written in the application goes through HTMLPurifier. Help
  topics are the exception, since they are reviewed with the code.
