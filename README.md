# lo-cms

**Competency-based learning objects, from competency table to training.**

lo-cms is a web application for organizations that train people against defined competencies. It keeps one competency hierarchy for the whole organization, builds a competency table for each job from it, and organizes the training material around the competencies it teaches, so that material is written once and reused wherever the same competency is needed.

- **Competency hierarchy:** competency areas, general competencies, specific competencies and sub-competencies. A sub-competency is an action verb from a cognitive, affective or psychomotor taxonomy plus a body ("Describe the components of an oral report").
- **Competency tables:** the subset of the hierarchy a job needs, each competency with the performance environment in which it must be demonstrated (awareness, academic, simulated, operational, preceptorship).
- **Learning objects** built around one sub-competency, with reference material shared rather than copied.
- **Learning activities, exams and courses,** assembled into an ordered outline.
- **Publications:** an Instructor Manual, a Reference Manual and a Learner Workbook for each course, as PDF, in draft or official releases, with the exact version of every document recorded.
- **Bilingual from the start:** English and French for the interface and the content, with translation status, and more languages addable.
- **Revisions** of everything, with comparison and restore.
- **Optional AI assistance,** off until an administrator connects a model (Anthropic, or any OpenAI-compatible endpoint such as OpenRouter or a local model), with different models for different tasks: translation and language sync with a glossary, competency statement and reuse checks, drafts of learning objects, activities, exam items and course outlines, and a timeframe check. The model proposes; a person reviews and saves.

Curricula (how each competency of a table is acquired: recruitment, external training or in-house courses) come after the first version.

A new installation can load an invented reference course, *Floor Fire Warden*, which shows every part working together and serves as test data. lo-cms ships no content from any real organization.

lo-cms is free software under the AGPL-3.0-or-later. From its first release, its public home is [github.com/colddiver/lo-cms](https://github.com/colddiver/lo-cms), where each release is published; see [Contributing](#contributing).

## Status

Phases 1 to 5 are built: sign-in with roles and two-factor authentication, units, languages, the verb taxonomy, performance environments and lists in English and French, the audit log, revisions and edit locks, the AI gateway (off by default) and the in-app manual; the competency hierarchy, its importer and competency tables; references, learning objects, learning activities and exams, with attachments, translation status and AI translation and drafting; courses with their outline editor, prerequisites and exams, unit pages, faceted search, and AI outline proposals, course texts, timeframe and alignment checks; and the publications: Instructor Manual, Reference Manual and Learner Workbook as PDF, draft or official, each with its bill of material. That is version 1 (phases 1 to 5). From phase 6: curricula leading to a competency table, with external training and staffing processes, and the coverage of the table (covered, partly covered or not covered, by what and at which environment). With AI connected: drafting a branch of the hierarchy from material the organization owns, a competency table's rows from the job's description, and a curriculum's qualification process from its table, each reviewed before it is saved; and an assistant panel on every page that answers questions about the content and the manual with read-only tools, as the person asking; for instructors, it drafts new learning objects and changes to texts as proposals they accept, edit or discard item by item. Courseware is reviewed by a peer or a publisher (request, comments, approve or ask for changes, with email notices), and official manuals print each document's approved revision. See [`docs/design.md`](docs/design.md) for the concepts, data model and phases. No release yet.

## Running it

### With Docker

```sh
cp .env.example .env        # set SECURITY_SALT and APP_FULL_BASE_URL at least
docker compose up -d --build
docker compose logs lo-cms  # the first start prints the administrator's password
```

Open http://localhost:8080 and sign in as `admin`. Administrators must set up two-factor authentication (any TOTP app) at their first sign-in. Everything the application keeps (SQLite database, attachments and generated manuals) is in the `/data` volume. Set `EMAIL_TRANSPORT_DEFAULT_URL` and `EMAIL_FROM` so that invitations and review notices reach people; their links use `APP_FULL_BASE_URL`. For MariaDB, set `DATABASE_URL` (see `docker-compose.yml`). For TrueNAS SCALE, use [`deploy/truenas-custom-app.yaml`](deploy/truenas-custom-app.yaml): TrueNAS pulls the image from a registry, so build it from the `Dockerfile` and push it to one TrueNAS can reach. [`docker-compose.yml`](docker-compose.yml) is the plain Docker Compose file; it builds the image from this repository.

The container runs `bin/cake setup` on every start: it migrates the database, loads the reference data if it is missing, and creates the first administrator if there is none.

### For development

PHP 8.5 with `intl`, `pdo_sqlite`, `mbstring` and `gd`, and Composer:

```sh
composer install
bin/cake setup --admin-password 'choose-one'   # SQLite in data/
bin/cake server -p 8765
```

Checks, all run by `composer check`:

```sh
vendor/bin/phpunit                 # tests (in-memory SQLite)
vendor/bin/phpcs                   # coding standard
vendor/bin/phpstan analyse         # static analysis
bin/cake i18n_check                # no untranslated interface text
bin/cake help_audit                # the in-app manual is complete
```

In a real browser (headless Chromium through Playwright for Python, which must be installed; not part of `composer check` or CI):

```sh
composer browser                   # smoke tests of the page scripts (tests/Browser)
composer screenshots               # regenerate the help manual's screenshots, in every language
```

Both start a throwaway installation in a temporary directory, loaded with the reference dataset and with AI answered by recorded responses (`tests/Browser/ai`), on a free local port. Run `composer screenshots` when a screen a topic shows changes, look at the images, and commit them with the change; a screenshot is never taken by hand.

`bin/check.sh` runs `composer check`, then the tests again on MariaDB (`LOCMS_MARIADB_TEST_URL`, or once per clone `git config locms.mariadbTestUrl 'mysql://user:pass@host/locms_test?encoding=utf8mb4'`; the database, whose name must end in `_test`, is dropped and created again on each run, and `SKIP_MARIADB=1` skips this run where there is no MariaDB).

`composer hooks` (once per clone) turns on a pre-push hook (`.githooks/pre-push`) that runs `bin/check.sh` before every push that changes more than documentation, then `composer browser` when the commits pushed change templates, scripts, styles, PHP, configuration, catalogues or the browser tests. Either failing stops the push. The browser tests are reported as not run where Playwright is not installed; `SKIP_BROWSER_TESTS=1 git push` skips them once.

These checks are not in CI: they run before the push, where the result is seen. CI only builds the Docker image.

**Update the help manual with the feature.** Anything a user sees or does differently is documented in the same change, in English and French: topics are `resources/help/<slug>/{en,fr}.md`, listed in `resources/help/manifest.php`, served at `/help`. A screen links to its topic with `$this->Ui->helpLink('slug', 'section')`, where the section is an explicit `{#id}` on the heading, the same in both languages. Figures are drawings (SVG with `{{labels}}` taken from the interface catalogue) or screenshots generated by `composer screenshots`. See `App\Service\Help\Figures` for the details.

Interface text: wrap every string in `__()`, run `bin/cake i18n extract --paths src,templates,config --output resources/locales --merge no --overwrite --extract-core no`, add the French in `bin/i18n/fr_CA.py`, then `python3 bin/i18n/build_po.py fr_CA`.

### AI assistance

Off until an administrator connects a model under Administration › AI assistance (or through `AI_*` variables, see `.env.example`). `bin/cake ai check` sends a tiny request to each category and reports what answered. Every call is recorded in the run log.

## Background

lo-cms is a proof of concept and a reference implementation of the approach described in *From Competency Table to Training* (Étienne Beaulé, Memorial University of Newfoundland, M.Ed. (IT), 2008). That approach was first implemented on the Daisy CMS, which is no longer maintained; lo-cms rebuilds it as a modern application.

## Technology

CakePHP 5 on PHP 8.5, SQLite or MariaDB, one Docker image, deployable with Docker Compose or as a TrueNAS SCALE Custom App.

## Contributing

lo-cms is developed in another repository and published to [GitHub](https://github.com/colddiver/lo-cms) at each release, as one commit per release. Issues and pull requests are welcome there. A pull request is not merged on GitHub: once accepted, it is applied to the main repository with you credited as co-author, ships in the next release, and is closed with a link to that release. [`CONTRIBUTING.md`](CONTRIBUTING.md) has the rules the code follows and the checks a change must pass.

## Licence

Copyright © 2026 Étienne Beaulé. lo-cms is free software: you can redistribute it and/or modify it under the terms of the [GNU Affero General Public License](LICENSE), version 3 or (at your option) any later version (AGPL-3.0-or-later).
