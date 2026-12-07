# lo-cms design

lo-cms manages **competencies and the courseware built from them**: an organization-wide competency hierarchy, competency tables for jobs, learning objects built around sub-competencies, learning activities, exams, courses and curricula, published as instructor manuals, reference manuals and learner workbooks. It is meant for any organization that trains people against defined competencies: a training institution, a professional association, an employer's training unit.

**Status:** draft, 2026-12-05. Phases 1 to 5 implemented, and from phase 6 curricula with external training, staffing processes and coverage, and the AI drafts of a hierarchy branch, a competency table and a qualification process (see [Implementation notes](#implementation-notes)).

## Background

lo-cms is a proof of concept and a reference implementation of the competency-based approach described in Étienne Beaulé's paper *From Competency Table to Training* (Memorial University of Newfoundland, M.Ed. (IT), 2008). The approach was first implemented around 2008 to 2011 as a customization of the Daisy CMS, which is no longer maintained. This design keeps that system's concepts and proven structure (its document types, its competency table editor, its three publications) and describes them in general terms. Nothing in lo-cms is tied to the organization that used the original.

## Concepts

1. **Verb taxonomy:** competency statements use action verbs in three domains, after Bloom (1956): **cognitive** verbs ranked by complexity (List … Evaluate), **affective** verbs (not ranked), and **psychomotor** verbs grouped as low, medium and high complexity.
2. **Performance environments:** where, or how, a competency must be demonstrated. Default set: **N** not applicable, **X** basic awareness (no evaluation), **A** academic understanding (individual evaluation), **S** simulated setting (scenario, case study, simulation), **O** operational setting, **P** preceptorship (supervised practice on the job). The set is configurable.
3. **Competency hierarchy**, one for the organization: competency area → general competency → specific competency → sub-competency. Areas, general and specific competencies have a label; a sub-competency is a **verb** and a **body**, displayed as "verb body" ("Describe the components of an oral report"). A sub-competency is the unit a learning object is built around; a specific competency is close to a traditional terminal objective, a sub-competency to an enabling objective.
4. **Competency table:** for one job or role, an ordered list of hierarchy nodes (usually sub-competencies), each with the **performance environment required for that job**. The same sub-competency can be at A in one table and S in another. Displayed grouped as a tree (area › general › specific › sub-competency (environment)). A competency table belongs to the client who needs the job done; the training team facilitates it.
5. **Learning object:** built around one sub-competency: reference information, instructor information, learner workbook information. Shared material is not copied: it lives in **references** that learning objects include.
6. **Learning activity:** how something is taught and practised: performance environment, delivery time, learning strategies, resources, aim, instructor information, learner workbook information, attachments. A learning activity covers one or more learning objects.
7. **Exam:** learner copy, answer sheet, answer key, marking guide.
8. **Course:** introduction, summary, course standards (for learners: prerequisites, pass or fail criteria, number of exams, theory and practice ratio), course training standards (qualifying bodies, instructor qualifications, client), schedule, prerequisite courses, exams, and an **outline**: groups, learning activities and their learning objects, in order.
9. **External training** (a provider, the competencies it gives) and **staffing process** (recruitment: the competencies a new hire brings).
10. **Curriculum:** the competency table it leads to, a description, and an outline mixing staffing processes, external training and courses: how each competency is acquired (recruited, trained externally, trained in-house) and how it is maintained.
11. **Publications** of a course: **Instructor Manual**, **Reference Manual** (for learners) and **Learner Workbook** (exercises), each a draft or official release, as PDF.

## Scope

**Version 1 (phases 1–5):** taxonomy, hierarchy, competency tables, references, learning objects, learning activities, exams, courses and their three publications, revisions, English and French for interface and content, organizational units and roles.

**Later:** the AI assistant with tools, external training, staffing processes, curricula, the coverage of a competency table by a curriculum (fully, partially or not acquired, and at which environment), delivery-time totals and timeframe checks, review workflow. All are built in phase 6.

## Data model

Every table has `id`, `created`, `modified`, `created_by`, `modified_by`. Translatable fields are listed under [Languages](#languages), versioned records under [Revisions](#revisions).

### Organization

| Table | Fields | Notes |
|---|---|---|
| `units` | `key`, name, `sort_order` | Organizational units that own courseware: departments, schools, programs, whatever the organization calls them. Every document belongs to one or more units, which drive unit home pages and permissions. An organization with one team uses one unit |
| `users` (CakeDC/Users), `unit_memberships` | | [Users, roles and permissions](#users-roles-and-permissions) |

### Taxonomy

| Table | Fields | Notes |
|---|---|---|
| `verb_domains` | `key` (`affective`, `cognitive`, `psychomotor`), name | Seeded |
| `verbs` | `verb_domain_id`, `key` (`c-discuss`), name, definition, `rank` (cognitive), `complexity` (psychomotor `low`/`medium`/`high`), `sort_order`, `active` | Seeded in English and French ([Seed data](#seed-data-and-import)). Retired, never deleted, when in use |
| `performance_environments` | `code`, name, definition, `sort_order`, `active` | Seeded with the default set above. The guideline "cognitive verbs at X and A, psychomotor at S and O, affective anywhere" is a **warning** in competency tables, not a hard rule |

### Competency hierarchy

| Table | Fields | Notes |
|---|---|---|
| `competencies` | `parent_id`, `level` (`area`, `general`, `specific`, `sub`), `key` (stable identifier), label (area, general, specific), `verb_id` and body (sub), `sort_order`, `active` | One tree (Tree behaviour). A sub-competency's display text is the verb's name and the body in the reader's language. Retiring a node hides it from pickers but keeps every table, learning object and publication that uses it |

### Competency tables

| Table | Fields | Notes |
|---|---|---|
| `competency_tables` | title, job or role, owner, description | Versioned |
| `competency_table_items` | `competency_table_id`, `competency_id`, `performance_environment_id`, `sort_order` | One row per selected node, with the environment for this job. Editor: browse the hierarchy, select a node to append it (or insert it below the current row), set its environment, move rows up and down, remove them. Display groups the rows by their path |

### Courseware

| Table | Fields | Notes |
|---|---|---|
| `references` | title, content, `competency_id` (optional) | Shared material (guidelines, procedures, standards). Included into learning objects, never copied. Shown without its own header when included |
| `learning_objects` | title, `competency_id` (a sub-competency, required), reference information, instructor information, learner workbook information | Versioned |
| `learning_object_references` | `learning_object_id`, `reference_id`, `sort_order` | The references included, in order |
| `learning_activities` | title, `performance_environment_id`, `delivery_minutes`, aim, instructor information, learner workbook information | Versioned |
| `learning_activity_strategies` | `learning_activity_id`, `learning_strategy_id` | Several per activity |
| `learning_activity_resources` | `learning_activity_id`, `resource_id` | The resources an activity needs (equipment, rooms, simulators) |
| `learning_activity_objects` | `learning_activity_id`, `learning_object_id`, `sort_order` | The learning objects an activity covers |
| `exams` | title, learner copy, answer sheet, answer key, marking guide | Versioned |
| `courses` | code, title, introduction, summary, course standards, course training standards, schedule | Versioned |
| `course_prerequisites` | `course_id`, `prerequisite_course_id` (later also external training) | |
| `course_exams` | `course_id`, `exam_id`, `sort_order` | |
| `course_outline_items` | `course_id`, `parent_id`, `type` (`group`, `learning_activity`, `learning_object`), the linked record, title (groups), `sort_order` | The outline: groups (modules), learning activities, and under each activity its learning objects. A learning object can also sit directly in a group |
| `attachments` | owner (learning activity, learning object, reference, exam), file, media type, size, description | Stored in the data directory, served after an access check |
| `lookups` | `type` (`learning_strategy`, `resource`), `parent_id`, `key`, name, `sort_order`, `active` | Administrable lists. Learning strategies are two levels (strategy › method); resources are one level |

Rich-text fields are Markdown, rendered and sanitised server-side, with images uploaded as attachments.

### Curricula

| Table | Fields |
|---|---|
| `external_trainings` | title, provider, description; covered competencies (`external_training_competencies`: competency, environment, order) |
| `staffing_processes` | title, description; covered competencies (`staffing_process_competencies`: competency, environment, order) |
| `curricula` | title, description, maintenance, `competency_table_id`; outline (`curriculum_items`: groups, staffing processes, external trainings, courses, in order) |

Coverage: for each row of the curriculum's competency table, which outline items cover it (from the competencies of staffing processes and external training, and the learning objects of courses), and whether at the required environment.

### Revisions

Learning objects, learning activities, references, exams, courses, competency tables and the hierarchy are versioned. Every save writes a revision (number, author, comment, JSON snapshot of the record, its translations and its links); revisions can be compared side by side and restored. A new version is published by default; an author can save a draft instead, so the published version stays visible while the next one is prepared.

**Edit locks:** opening a record for editing takes a lock (15 minutes, renewed while editing) so two authors don't overwrite each other.

### Publications

| Table | Fields | Notes |
|---|---|---|
| `publications` | `course_id`, `type` (`instructor`, `reference`, `workbook`), `release` (`draft`, `official`), `locale`, `stored_name`, `size`, `pages`, `warnings` (JSON), generated at, by | A generated PDF, kept in `<data>/publications/` |
| `publication_items` | `publication_id`, `source` and `foreign_key` (the document), its `revision` number and `title` as printed | The bill of material: exactly which version of every document went into this release |

What each publication contains:

| | Instructor Manual | Reference Manual | Learner Workbook |
|---|---|---|---|
| Course | summary, standards, training standards, schedule | summary | introduction, summary, standards |
| Learning activity | heading "title – environment", fields, aim, instructor information | title only | aim, learner workbook information |
| Learning object | competency path, instructor information | reference information and included references | learner workbook information |
| Extra | competency index (the course's competencies as a tree), exams appendix (all parts) | | |
| Who can read | instructors of the course's units | everyone | instructors of the course's units |

Order: the course page, then the outline in order. A draft release carries a DRAFT watermark. Every manual can have a copyright or licence page, set by the administrator.

## Languages

English and French for the interface and the content, with languages addable later. Everything uses CakePHP's internationalization and localization features ([CakePHP book: Internationalization & Localization](https://book.cakephp.org/5.x/core-libraries/internationalization-and-localization.html)); nothing is home-grown where CakePHP has a feature.

### Locales

- **Languages table:** `languages` (`locale` such as `en_CA`, `fr_CA`; name in its own language; `default`, `active`, `sort_order`). The active rows are the locales the application accepts. Adding a language is a row plus its message catalogue; no code change.
- **Choosing the locale** for each request, in this order: the signed-in user's preference (`users.locale`), the language switch in the page header (kept in the session), the browser's `Accept-Language` restricted to the active locales (CakePHP's `LocaleSelectorMiddleware`), then the default. The result is set with `I18n::setLocale()`, so everything below follows it.
- **URLs** stay the same in every language; the locale is not part of the route. A published document can be linked in a given language with `?lang=fr_CA`, for manuals and sharing.

### Interface text

- Every string in templates, controllers, forms, validation messages and emails goes through CakePHP's translation functions: `__()`, `__n()` for plurals, `__x()` where the same English word needs different translations by context, `__d()` for plugin domains.
- Messages use placeholders (`__('Learning object {0} saved', $title)`), never concatenated fragments, so word order can change between languages. Plurals use ICU message syntax where a language needs it.
- Catalogues are gettext files in `resources/locales/<locale>/default.po`, extracted with `bin/cake i18n extract` and compiled to `.mo`. CakeDC/Users' own strings come from its `cake_d_c/users` domain; its French (shipped as `fr_FR`) is provided for `fr_CA` in `resources/locales/fr_CA/cake_d_c_users.po`.
- A CI check fails when a template contains user-visible text outside a translation function, or when the French catalogue has untranslated or fuzzy entries.

### Dates, numbers and durations

- Dates and times use CakePHP's `Date`, `DateTime` and `Time` classes with `i18nFormat()` (or the `Time` helper), so month names, order and separators follow the locale. Machine formats (form values, API, file names) stay ISO 8601.
- Numbers and durations use the `Number` helper (`Number::format()`), so `1 234,5` in French and `1,234.5` in English. Delivery time is stored in minutes and shown as hours and minutes in the reader's locale.
- Each user has a time zone (`users.timezone`), used for display; everything is stored in UTC.

### Content translation

- Content is translated with CakePHP's **Translate behaviour, shadow table strategy** (`<table>_translations`), for every translatable field: hierarchy labels and bodies, verb and environment names, lookups, every title and rich-text field. Reads in the current locale come back translated through the ORM; editors load all translations with `find('translations')`.
- Each translatable record has a **reference language** (`reference_locale`, the language it was written in, by default the author's). Each translation row has a **status** (current, outdated, or needs review when a model produced it) and the reference revision it was translated from. Editing the reference language marks the other translations outdated, unless the author marks the change as minor.
- **Fallback:** a missing translation shows the reference language, marked untranslated (the Translate behaviour's `onlyTranslated` is off; the view marks fallback text).
- The editor can show the reference and the translation side by side, field by field, with the reference's changes since the translation highlighted.
- Publications are generated in one locale at a time; a manual in a language with missing translations is generated with a warning listing them.

## Users, roles and permissions

Accounts, sign-in, roles and permissions use **CakeDC/Users** and its **CakeDC/Auth** RBAC, extended rather than replaced.

- **Users:** CakeDC/Users' `users` table, extended with `locale` and `timezone`, through an application `UsersTable` that extends the plugin's. Registration is closed by default (administrators invite users); password reset by email; **TOTP two-factor authentication** with the plugin's built-in support, required for administrators and publishers.
- **Roles:** CakeDC/Users' `role` field holds the user's global role. Unit-specific rights (instructor of a unit) are kept in `unit_memberships` (`user_id`, `unit_id`, `role`).
- **Permissions:** `config/permissions.php`, CakeDC/Auth's RBAC rules by role, controller and action. Rules that depend on the record (an instructor may edit courseware of their own units; Instructor Manuals and Learner Workbooks are readable only by instructors of the course's units) use RBAC rules with an `allowed` callback, backed by a policy service so the same check serves controllers, views (hiding buttons) and the publication downloader.
- **Superuser:** CakeDC's `is_superuser` for the first administrator, created by a setup command.

| Role | Can |
|---|---|
| Guest (not signed in, if enabled) | Read published competency tables, learning objects and courses, and Reference Manuals |
| `reader` | The same, signed in |
| `instructor` (with unit memberships) | Read everything in their units, including Instructor Manuals and Learner Workbooks; create and edit courseware in them; generate draft publications |
| `competency_manager` | Edit the hierarchy and competency tables |
| `publisher` | Generate official releases |
| `admin` | Users, roles, units, languages, taxonomy and lookups |

Every change is written to an audit log (who, when, what, before and after).

## AI assistance

lo-cms works without AI. When an administrator connects a model, it speeds up the slow parts of competency-based development: drafting, aligning, translating and checking. The model **proposes**; a person reviews, edits and saves. Nothing the model writes is saved or published on its own.

### Principles

- **Off by default.** A new installation uses a built-in provider that calls nothing. Connecting a real model is a deliberate act by an administrator.
- **One gateway.** All features go through one client (`AiClient`). It picks the connection for the task, caps what is sent, and turns any failure into one "AI unavailable" error the page can show calmly. No feature talks to a vendor directly.
- **Two provider types:** **Anthropic** (its own API) and **OpenAI-compatible** (the chat completions API, which covers OpenRouter, local and self-hosted models, and most other services). Nothing else to configure or maintain.
- **Connections:** a few named connections (up to four), each a provider type, an endpoint, a key and a default model. They exist so different tasks can use different models: a cheap fast model for translation, a stronger one for drafting, a local one for content that must stay in-house. Set on the settings page or in the server's environment (the settings page wins; a blank field falls back to the environment).
- **Task categories:** `translation`, `drafting`, `analysis`, `assistant`. Each points to one connection (or off) and may override its model, with its own timeout and limits. A paragraph translation and a long drafting session neither cost nor are bounded the same way.
- **Every call is recorded** in `ai_runs`: task, category, provider, model, user, record concerned, tokens, latency, outcome. Failures too. This gives cost per unit and per task, debugging, and evidence for an organization's AI impact assessment.
- **Suggestions, not writes.** Results land in the editor (or in a proposal, below) for a person to read. What is accepted is saved as an ordinary revision marked **AI-assisted**, with the run it came from. Accepted text is sanitised like anything typed.
- **Code checks what a model can't be trusted to keep:** placeholders, links to other records, Markdown structure, attachment names. An answer that breaks them is refused, not handed over.
- **What may be sent:** administrators choose per category which content can leave the server (for example: translation may send learning objects but not exams). Content marked confidential is never sent.
- **Permissions:** the model acts with the rights of the person asking. An agent's tools can only draft what that user could draft; there is no AI publish.

### Features

**Translation** (category `translation`)

- **Translate a record** into another active language, all fields at once. The result fills the translation editor side by side with the reference.
- **Language sync:** after an edit in the reference language, propagate just that change to the other languages, shown the before and after of the reference and the translation as it stands, so deliberate wording in the translation survives. With no translation yet, translate the whole record instead.
- **Glossary:** `glossary_terms`, the organization's terminology per language ("performance environment" = « environnement de performance »), sent with every translation so terms stay consistent. Editors can add a term from any accepted translation.
- Machine-produced translations get the status **needs review** until a person saves them; manuals list any still in that state.

**Competencies** (category `analysis`)

- **Statement check** while writing a sub-competency: is the verb from the right domain for what the body describes, is it one measurable competency (not two joined by "and"), is the body written as a competency rather than a topic.
- **Reuse before creating:** before a new sub-competency is saved, find existing ones with a similar body anywhere in the hierarchy and offer them, with their verbs and environments. This protects the whole point of the approach: one competency, written once, used everywhere.
- **Draft a branch** of the hierarchy from material the organization owns (a job description, an occupational standard, an old course outline, pasted or uploaded): proposed areas, general, specific and sub-competencies with verbs, mapped onto existing nodes where they exist.

**Competency tables** (category `analysis`)

- **Draft a table** for a job from its description: existing nodes selected and new ones proposed, each with a suggested performance environment and the reason for it.
- **Environment check:** flag rows whose verb and environment don't match (a psychomotor verb at A, a cognitive verb at O) with a suggested correction.

**Learning objects and activities** (category `drafting`)

- **Draft a learning object** from its sub-competency, the competency path and the references it includes: reference information, instructor information and learner workbook information, written for the verb's domain and level (explain and check understanding for cognitive verbs; demonstrate, practise and assess for psychomotor ones; discuss and reflect for affective ones).
- **Suggest learning activities** for a set of learning objects: strategy, method, resources and a delivery-time estimate suited to the required environment (a classroom briefing for A, a scenario or simulation for S, supervised practice for O or P).
- **Alignment check:** does the content actually teach and assess at the level of the verb and the environment? Flag an "Operate" taught only by lecture, or an "Evaluate" assessed by recall questions.
- **Accessibility:** alt text for images, plain-language suggestions.

**Exams** (category `drafting`)

- **Draft exam items** aligned to the course's sub-competencies: questions with an answer key for cognitive ones, practical checklists with a marking guide for psychomotor ones, each item tagged with the sub-competency it assesses, so the exam's coverage can be shown.

**Courses** (category `drafting` and `analysis`)

- **Propose an outline:** group the course's learning objects into modules, order them by prerequisite, attach suggested activities, and build a schedule from delivery times.
- **Draft the course texts:** introduction, summary, course standards, from the outline and its competencies.
- **Timeframe check,** the paper's central argument made concrete: when the competencies don't fit the course's duration, show by how much, and the options with their effect: drop non-essential competencies, move some to recruitment or prerequisites, lower verbs or environments, or lengthen the course.

**Curricula** (later, category `analysis`)

- **Draft a qualification process** from a competency table: for each competency, whether recruitment, external training or an in-house course should provide it, and the coverage gaps that remain.

**Assistant** (category `assistant`)

- A conversation panel on any page ("What does this course not cover from the Floor fire warden table?", "Draft learning objects for every sub-competency of this specific competency"). The assistant uses **tools** that read the hierarchy, tables and courseware, search for similar records, and create **drafts**. All of this is bounded per turn (tool calls, model calls, seconds) and per conversation (tokens), and every limit reached is said, never silent.
- Drafts made by the assistant are grouped in a **proposal** (`ai_proposals`, `ai_proposal_items`): a set of new or changed records the user reviews one by one, accepts, edits or discards. Accepted items become ordinary revisions.

### Data

| Table | Fields | Notes |
|---|---|---|
| `ai_runs` | task, category, connection, provider, model, `user_id`, record (model and id), input and output tokens, latency, outcome, error, created | One row per call |
| `ai_proposals` | `user_id`, title, status (open, closed), source conversation, created | A batch of suggested changes |
| `ai_proposal_items` | `ai_proposal_id`, record (model and id, or new), action (create, update), payload (JSON of the proposed fields), status (pending, accepted, edited, discarded), `ai_run_id`, decided by and when | Reviewed one by one |
| `ai_conversations`, `ai_messages` | the assistant's turns, tool calls and results | Kept so a conversation can resume and be audited |
| `glossary_terms` | term key, translations (Translate behaviour), notes | Organizational terminology for translation |
| settings | connections (type, endpoint, key, default model), categories (connection, model, limits), what may be sent | Settings page first, environment second, safe default last |

Revisions get an `ai_run_id` (nullable) so "AI-assisted" is visible in every history.

### Testing

A **fixture provider** returns recorded answers, so every AI feature is tested without a network or a key. `bin/cake ai check` sends a tiny request to each configured category and reports what answered; a benchmark command runs a feature against the reference dataset with a chosen model, to compare models before switching.

## Screens

- **Home** and a **unit home** for each unit: its authors, counts per document type, recently modified documents.
- **Hierarchy manager:** the tree, with search; add, edit, move and retire nodes; translations.
- **Competency table editor:** the hierarchy picker beside the ordered rows (environment, move, remove), and the grouped view.
- **Document pages** for each type, with **"Referenced by"** (which learning activities, courses and tables use this record), revisions and translations.
- **Course outline editor:** drag groups, activities and learning objects into order.
- **Search** with facets on learning strategy, document type, unit and each level of the competency hierarchy.
- **Publish** from a course page: type, release, language; the generated PDFs and their bills of material.

## In-app manual

A manual written as files, shipped with the code it describes, served at `/help`, and checked in CI.

### Why files

A topic describes how this application works, so it goes stale when a screen changes, not when an organization's content does. It is written in the same pull request as the change, reviewed with it, and is the same on every installation. The cost (nothing forces a French version or a valid figure) is paid by an audit command in CI. Organizations cannot write their own topics: this is the manual, not a place for local procedures.

### Layout

```
resources/help/manifest.php           slug => audience, icon, section, position
resources/help/<slug>/en.md           the topic, one file per interface language
resources/help/<slug>/fr.md
resources/help/<slug>/figures/*.svg   drawings, referenced as ordinary Markdown images
resources/help/<slug>/figures/*.<language>.png   screenshots, generated
```

- **Locale files are named by language** (`en`, `fr`), not by locale: `en_CA` and a future `en_GB` read the same topic. A topic missing the reader's language is shown in English with a "not translated yet" notice.
- **The title is the first `#` heading** of each file, so translating a topic translates its title in the same edit. The manifest holds no titles.
- **Sections in the manifest are plain English data**, translated where they are shown, never `__()` in the manifest (it is loaded once per process and cached; a translation there would serve the first request's language to everyone). The audit checks each section name is in the catalogue.
- **A manifest entry without a directory is skipped**, so a topic can be planned before it is written.
- **`audience`** is `everyone`, a role from `Roles` (`instructor`, `competency_manager`, `publisher`, `admin`) or `superuser`; roles include those above them as `AccessPolicy` already does. An unknown value reads as `superuser`: a typo hides a topic, never exposes one.
- **`icon`** is a Bootstrap Icons name (`bi-diagram-3`).

### Reading it

- `/help` (index grouped by section, with search) and `/help/{slug}` (slug pinned to `[a-z0-9]+(-[a-z0-9]+)*`), outside `/admin` because instructors and readers need it. Links in the navbar (a `bi-question-circle` entry) and in the administration sidebar.
- **Who can read it:** signed-in users; guests too when guest access is on, but only `everyone` topics about reading published material. A topic the reader may not open is **404, not 403**: whether a procedure exists is not confirmed to someone who may not read it, and "not allowed" on a help page reads as a fault.
- **Rendering:** league/commonmark (already a dependency) with tables; raw HTML allowed, since topic authors are committers reviewed in a pull request (unlike user content, which goes through HTMLPurifier). The first heading becomes the page's `<h1>`; every `<h2>` gets an id derived from its words, so a link to a section survives a section being added above it. Tables get the theme's table classes at render time; topics never style themselves.
- **Search:** in-process over the reader's topics in their language (folded case and accents, matching sections with excerpts). No index table; the manual is small.
- **Contextual links:** a screen links to its topic (or a section of it) with a small help link in its heading, through one `Ui->helpLink('slug', 'section')` helper, so a renamed slug fails in one place. Old slugs are kept in a `MOVED` map that redirects (301), so pasted links keep working.
- **Mentions of the AI mark:** a heading ending in `:ai:` gets the same mark the screens use for AI-assisted features.

### Figures

Two kinds, each for what it does best.

- **Drawings** (hand-written SVG) explain how something is organized. Inlined, so they follow the page's theme and print with the text, with their stylesheet emitted in the page. Labels are tokens, `{{Competency tables}}`, translated through the application catalogue at render time, so a drawing captions a button exactly as the button captions itself, in the reader's language. `{{cake_d_c/users::Sign in}}` reads from a plugin's domain; `{{Message {0}|arg}}` passes arguments. Prefer the longer string the real screen uses: a short token collides with an unrelated message.
- **Screenshots** (PNG) show a screen as it is. They were first ruled out because a screenshot carries real content into the repository and goes stale silently. Both objections go away when screenshots are never taken by hand: `composer screenshots` regenerates every one, in every interface language, from a throwaway installation loaded with the invented reference dataset. One file per language (`editor.fr.png`), used only by that language's topic file (the audit checks it), served by `/help/<slug>/figures/<file>` to readers of the topic. Regeneration is byte-stable, so an unchanged screen leaves no diff. Drawn from the reference dataset, they also show that its content reads well.

### The audit: `bin/cake help_audit`

Run in CI next to `i18n_check`, and part of `composer check`. It fails on:

1. a manifest topic missing one of the interface languages;
2. a topic file without a `#` heading;
3. a figure referenced but missing from `figures/`, a figure file nothing references, or a screenshot used by a topic file in another language than its name;
4. a figure label token not in the catalogue (in its domain);
5. a manifest section name not in the catalogue;
6. a directory under `resources/help/` with no manifest entry;
7. an `audience` or `icon` the manifest spells wrong (an unknown audience would hide the topic silently);
8. a `Ui->helpLink()` in a template naming a slug or section anchor that does not exist.

What it cannot catch is a missing topic: nothing knows a screen was added. That check is human, and is written into the contributor rules below.

### Rule for contributors

Anything a user sees or does differently is documented in the same change, in English and French. Added to the README's development section and to `CONTRIBUTING.md`: *"Update the help manual with the feature. Topics are `resources/help/<slug>/{en,fr}.md`, listed in `resources/help/manifest.php`; `bin/cake help_audit` runs in CI."* The design (this file) records decisions; the manual records how to use what exists. Neither copies the other.

### Topics

Written as each phase delivers its screens. Sections and first topics:

| Section | Topic (slug) | Audience | Phase |
|---|---|---|---|
| Start here | `what-lo-cms-is` (concepts: hierarchy, tables, environments, courseware, publications) | everyone | 1 |
| Using lo-cms | `signing-in-and-two-factor` | everyone | 1 |
| | `languages-and-translations` (interface language, reference language, untranslated marks) | everyone | 1 |
| | `revisions-drafts-and-locks` | instructor | 1 (text completed in 3) |
| Administration | `users-roles-and-units` (invitations, roles, unit memberships, resetting two-factor) | admin | 1 |
| | `taxonomy-and-lists` (verbs, environments, strategies, resources, retiring instead of deleting) | admin | 1 |
| | `ai-assistance` (connections, categories, what is sent, the run log, `bin/cake ai check`) | admin | 1 |
| | `audit-log` | admin | 1 |
| | `installing-and-upgrading` (Docker, TrueNAS, `bin/cake setup`, backups of `/data`) | superuser | 1 |
| Competencies | `competency-hierarchy`, `writing-competency-statements`, `competency-tables`, `importing-a-hierarchy` | competency_manager (statements: everyone) | 2 |
| Courseware | `references`, `learning-objects`, `learning-activities`, `exams`, `translating-content` | instructor | 3 |
| Courses | `courses-and-outlines`, `searching` (search and unit pages) | everyone | 4 |
| Publications | `publishing-manuals`, `draft-and-official-releases` | everyone / instructor | 5 |
| Curricula | `external-training-and-staffing`, `curricula-and-coverage` | everyone | 6 |

The reference dataset (*Floor Fire Warden*) is the running example in every topic, so a reader can follow along on a fresh installation.

### The assistant reads it

The assistant's `read_help` tool searches the topics (`HelpSearch`) and reads one, for the reader's language and audience, so its answers about using lo-cms come from the same manual people read.

## Seed data and import

lo-cms ships no content from any real organization or published competency profile. A new installation gets the taxonomy, generic lookups and an invented reference course.

- **Verb taxonomy** (seeded): the cognitive (ranked), affective and psychomotor (low, medium, high) verbs with their definitions, in English and French.
- **Performance environments** (seeded): the default set (N, X, A, S, O, P) with names and definitions written for lo-cms. Each organization can rename, redefine or replace them.
- **Lookups** (seeded): generic learning strategies (lecture, interactive lecture, individual work, team work, each with typical methods) and common resources (projector, whiteboard, flipchart, computer room).
- **Reference dataset** (optional, removable): a small invented course that shows every part of the model working together, and doubles as the fixture data for tests and demos. Every record exists in English and French.

### The reference dataset: Workplace Fire Safety

A deliberately ordinary subject, so that nothing in it needs domain knowledge to follow.

| Part | Content |
|---|---|
| Hierarchy | Area *Workplace safety* › general *Respond to fire emergencies* › specific *Use a portable fire extinguisher* and *Evacuate a building*, with sub-competencies such as *List the classes of fire*, *Describe the PASS technique*, *Operate a portable fire extinguisher*, *Identify the evacuation routes of a floor*, *Value the role of the floor fire warden*. One more area (*Communications*) so tables show grouping |
| Competency tables | *Employee*: the sub-competencies at X or A. *Floor fire warden*: the same at higher environments (operate at S, evacuation at O) plus warden-specific ones. Together they show one hierarchy feeding two jobs at different environments |
| References | *Fire extinguisher types and labels*, included by two learning objects |
| Learning objects | One per warden sub-competency, with reference, instructor and learner workbook information |
| Learning activities | *Classroom briefing* (A, interactive lecture, 30 min, projector) and *Extinguisher practice* (S, individual work, 45 min, training extinguishers), each covering several learning objects |
| Exam | *Fire warden quiz* with learner copy, answer sheet, answer key and marking guide |
| Course | *Floor Fire Warden* (code FFW-101): introduction, summary, standards, schedule, the exam, and an outline of two groups holding the two activities and their learning objects |
| Publications | The three manuals can be generated from it out of the box |

### Import

The hierarchy importer reads a simple JSON or CSV tree. An importer for the Daisy hierarchy format (structure JSON plus `hierarchyData` XML) is kept as an optional tool for anyone migrating from a Daisy installation; it ships with no data.

## Architecture

CakePHP 5.4 on PHP 8.5, one Docker image (nginx and PHP-FPM), all state in one data directory, SQLite through the ORM to start with MariaDB tested in CI, Bootstrap 5, PDF from HTML (dompdf, LGPL, compatible with the AGPL licence; chosen in phase 5 after checking headers, footers, watermark and table of contents). Deployment files for any Docker host (a production Docker Compose file) and for TrueNAS SCALE (`deploy/truenas-custom-app.yaml`, a Custom App), using a published image. Licence AGPL-3.0.

## Phases

1. **Skeleton:** app, image, CI, locales and catalogues (interface in English and French), CakeDC/Users with roles, RBAC and TOTP, units, audit log, edit locks, revisions framework; taxonomy and lookups seeded and editable. The AI gateway, settings, run log and fixture provider (off by default). The in-app manual (`/help`, search, figures, `help_audit` in CI) with the phase 1 topics.
2. **Competencies:** the hierarchy manager and importer, competency tables with the picker and grouped view. AI: statement check, reuse before creating, environment check.
3. **Courseware:** references, learning objects, learning activities, exams, attachments, "referenced by", translations with status. AI: translation, language sync and glossary; drafting learning objects, activities and exam items.
4. **Courses:** courses, prerequisites, exams, the outline editor, unit homes, faceted search. AI: outline proposal, course texts, timeframe check, alignment check.
5. **Publications:** the three manuals, draft and official releases, bill of material, competency index, exams appendix.
6. **Later:** external training, staffing processes, curricula, coverage (built), delivery-time totals, workflow. AI: the assistant with read-only tools and proposals (built); drafting a hierarchy branch or a competency table from documents, qualification process drafts (built).

Every phase from 2 on adds the topics for its screens (see [Topics](#topics)).

## Open questions

1. **Competency table rows above sub-competency level:** keep the ability to select a whole specific or general competency at one environment, or require sub-competencies?
2. **Who owns competency tables:** a client organization with its own users, or a named person?
3. **Course duration and the timeframe check:** activities have delivery minutes. Show totals per course in version 1, or wait for curricula?
4. **AI features first:** translation and the reuse check are the cheapest and most useful early. Which drafting features matter most to the first users?

## Implementation notes

Decisions made while building phase 1, where the design left room:

- **Translations:** the main table holds each record's text in its reference language; the shadow table holds every other language. The Translate behaviour is given a placeholder default locale (`zxx`) so every real locale is looked up in the shadow table and falls back to the reference text, flagged `_untranslated` for the view (`TranslatableBehavior`, `ReferenceShadowTableStrategy`). Translation status columns arrive with content translation in phase 3.
- **Locale selection:** `LocaleMiddleware` applies `?lang`, the language switch (session), `Accept-Language` restricted to the active locales (the same matching as CakePHP's `LocaleSelectorMiddleware`) and the default; `AppController` then applies the signed-in user's preference, which comes first. The header switch also updates a signed-in user's preference.
- **Two-factor authentication:** `RoleBasedOneTimePasswordChecker` requires TOTP for superusers, administrators, publishers and anyone who has set it up; other users may opt in.
- **Revisions:** `RevisionsBehavior` (used through `getBehavior('Revisions')`) snapshots the record with its translations and configured links after every save; drafts are revisions with status `draft` that leave the record untouched. It is exercised in tests and attached to the versioned types as they arrive in phases 2 to 4.
- **Audit log:** `AuditBehavior` on every application table, including users and settings; secrets are masked.
- **AI gateway:** `AiClient` with the Anthropic provider (official PHP SDK; the server-side refusal fallback is on for models that support it; default model `claude-opus-5-5`), the OpenAI-compatible provider (chat completions over HTTP), the built-in off state and a fixture provider for tests. Until an administrator decides what may be sent, everything except exams may be sent. API keys are stored encrypted with the application salt.
- **CI:** at first the tests ran in CI on SQLite and MariaDB, in an image built from the Dockerfile's `ci` stage. They now run before every push (`bin/check.sh` from the pre-push hook, see README), and CI only builds the image.

Phase 2:

- **Reuse before creating** is lexical, not AI: the Dice coefficient over significant words of a body against every translation of every sub-competency (threshold 0.5), live while typing and again before a new sub-competency is saved. It works with AI off and costs nothing; an AI reuse check can be added on top later.
- **Competency table rows** may list a sub-competency or a whole specific or general competency (open question 1 kept open, the permissive answer). **Owner** is free text for now (open question 2).
- **Environment guideline** (cognitive X/A, psychomotor S/O/P, affective any) is a warning shown to competency managers only, in the editor and on the table's page, and applies only to the default environment codes.
- A competency table and its rows save together as **one revision** (rows are contained in the snapshot and restored with it). Tree columns are excluded from competency revisions; restoring does not move a node.
- **Importer:** JSON tree or CSV, matched by key, all or nothing in one transaction, never deletes; the same importer loads the invented reference dataset (`config/seed/reference/`, `bin/cake setup --reference-data` or `REFERENCE_DATA=true`).

Phase 3:

- **References** live in `reference_documents` (`references` is an SQL keyword); the URL stays `/references`.
- The four document types share one base table class (`DocumentsTable`) and one controller (`DocumentsController`) with shared templates; each type declares its fields, which are for instructors only, its links and when it counts as used. A document needs at least one unit; the units' instructors edit it, publishers and administrators edit all.
- **Who reads what:** references and learning objects (without instructor and workbook information) are open to every reader, and to guests when guest access is on. Learning activities and exams are read only by instructors of their units, publishers and administrators.
- **Translation status** lives in each shadow table row (`translation_status`, `translated_from` = the reference revision followed), kept by `TranslationStatusBehavior` after `RevisionsBehavior`. A changed reference outdates the other languages unless the author marks the change minor. Model output saved without the author ticking "reviewed" is `review`. The editor's "what changed" diff and language sync compare against the `translated_from` revision.
- **AI translation and drafting** answers are checked by code before use: attachment links, link targets, `{n}` placeholders and Markdown structure must survive translation; drafted activities may only use known environment, strategy and resource keys. Exams stay unsent by default.
- **Drafts** are usable: "Save draft" keeps a revision with status `draft`; the editor opens it with `?draft=N`, and saving publishes it.
- **Attachments** are stored under the data directory with random names, type sniffed from the content, SVG and HTML refused, served with `nosniff` and a sandbox CSP. They are not versioned. Text points to them as `attachment:<name>`.
- **Markdown** is rendered by CommonMark with HTML escaped and unsafe links dropped; headings shift down two levels to sit under the page's sections.
- A competency used by a learning object, reference or exam counts as used and cannot be deleted.
- **Reference courseware** (`config/seed/reference/courseware.json`, loaded by `bin/cake setup --reference-data` after the hierarchy): two references, five learning objects, two learning activities (*Extinguisher briefing*, A; *Evacuation walk-through*, S) and one exam, all in English and French. Documents have no key, so it is added only while there is no courseware at all. The course comes with phase 4.

Browser checks (after phase 3):

- **Smoke tests in a real browser** (`tests/Browser`, Python `unittest` with Playwright and headless Chromium, `composer browser`) cover the page scripts PHPUnit cannot run: the courseware editor's ordered lists, AI translation, sync and drafting, and the review box. They start a throwaway installation (temporary data directory, the reference dataset, an author without two-factor authentication, AI answered from `tests/Browser/ai`) on PHP's built-in server. They are kept out of `composer check` and CI: the CI image has no browser. A pre-push hook (`.githooks/pre-push`, enabled per clone with `composer hooks`) runs them when the pushed commits touch what makes a page, so a failure shows on the machine that caused it, before review; CI was weighed and set aside for now (a larger image, and results the author's session cannot see).
- **Editors read the reference text with `find('forEditing')`** (`TranslatableBehavior`), never `find('translations')` alone, which still puts the interface language's text in the main fields: with the interface in French, an editor showed the French title in the reference column, and the record, read that way, saved its "reference" fields into the French translation. Revision snapshots and the hierarchy importer read the same way.
- **Form classes:** Bootstrap's classes are defaults added by `App\View\Helper\FormHelper`, not written in the templates, where they made a second `class` attribute that browsers ignore whenever a template passed its own (labels meant to be hidden showed, outline buttons came out solid). The error class is Bootstrap's `is-invalid`.

Phase 4:

- **Courses** are a fifth courseware type on the shared document table and controller, open to every reader like learning objects. Training standards, the schedule, the exams and links to learning activities are for instructors of the course's units; readers see activity titles in the outline. A course code is unique. Courses take attachments like the other types.
- **The outline is a flat list with a depth**, not a tree with `parent_id`: a group at depth 0, an activity or learning object in a group at 1, a learning object under the activity above it at 2. Code makes the depths consistent (a learning object sits under an activity only right after one), and a revision restores the outline by rewriting its rows, which a parent key would break as rows get new ids. A group's title is stored in the course's reference language with its other languages in a JSON column on the row: group titles are short, and a shadow table would lose its rows each time the outline is rewritten.
- **The outline editor** adds an activity with its learning objects (copied from the activity, then the course's own), moves a row with its block (a group with what it holds, an activity with its learning objects) by arrows or by dragging, and indents a learning object under the activity above.
- **Delivery time** (open question 3): the course page shows the outline's total and each group's, against a **planned duration** stored on the course (`duration_minutes`), which the timeframe check needs. Activities without a time are counted apart.
- **"Referenced by":** learning activities, learning objects and exams list the courses that use them; a course another requires, and anything a course uses, is retired rather than deleted.
- **AI for courses:** the outline proposal and the course texts are `drafting`; the timeframe and alignment checks are `analysis` and read the course without changing it. The timeframe numbers are worked out in code and a model is asked for options only when the outline is over the planned duration. Exam text goes only to the alignment check, and only when administrators allow exams for analysis; exam titles go to the course texts only when exams may be sent.
- **Search** is in-process, like the manual's: words are matched with `LIKE` in every translated field of every language (and a course's code), the documents found are faceted in memory, and each facet's counts take the other chosen facets into account. A learning object carries the strategies of the activities that cover it; an activity and a course the sub-competencies of their learning objects; each competency counts under every level above it. No index table until the volume calls for one.
- **Unit pages** (`/units/<key>`) show counts per type, the documents modified last and the unit's instructors as its authors; the home page shows the same for all units. Activities and exams are counted only where the reader may open them.
- **Reference course** *FFW-101* in `courseware.json`, loaded with the rest of the courseware; on an installation whose courseware was loaded before, it is added on its own, linked to those documents by their English titles.

Phase 5:

- **dompdf** (3.1, LGPL) was kept after checking it: a running header and footer drawn on every page but the cover (`page_script`), a DRAFT watermark, and a table of contents with page numbers. The page numbers come from **two passes**: the first records the page on which each element with an `id` starts (dompdf's `end_frame` callback), the second renders the same HTML with them; the table of contents has the same lines in both passes, so nothing moves. The competency index points to the pages of the learning objects the same way. DejaVu Sans, bundled with dompdf, covers French. No remote files; images come from the attachments directory (`chroot`), so the image needs `gd`.
- **The manual is an ordinary template** (`templates/Publications/pdf/manual.php`, layout `pdf`) rendered by `App\Service\Publications\Publisher` with I18n's locale set to the manual's language, so the Translate behaviour reads every document in it and untranslated text falls back as on screen. Markdown is rendered with headings below the outline's (group, activity, learning object).
- **What a manual holds** follows the table above. Two details: a reference included by several learning objects of a Reference Manual is printed once, later ones pointing to its page; the Instructor Manual's activity facts are its delivery time, strategies and resources.
- **The bill of material** is each document's latest published revision when the manual is generated (the approved one in an official release, since phase 6) (drafts of documents are not printed), with the title as printed. The course is in it.
- **Warnings** are kept with the publication (JSON): documents or group titles not translated into the manual's language, translations outdated or awaiting review, retired documents in the outline, a licence page missing in that language. A manual is generated anyway; the warnings show on its page and in the course's list.
- **Who:** drafts are generated and read by instructors of the course's units and publishers, and can be deleted; official releases are generated by publishers only, never deleted, and make the course "in use" (retired rather than deleted). Official Reference Manuals are readable by everyone who may read (guests when guest access is on); official Instructor Manuals and Learner Workbooks by instructors of the course's units and publishers (who release them).
- **Copyright and licence page:** a setting (`publications.licence`, locale ⇒ Markdown) under Administration › Publications, printed after the cover; a language without one prints the default language's page, with a warning.
- **Generated synchronously** in the request (under a second for the reference course). A queue waits until manuals are large enough to need one.

Phase 6, curricula:

- **External training and staffing processes** are courseware documents on the shared table and controller (units, translations with status, revisions, attachments), open to every reader like courses. Each lists the competencies it gives, in order, each at a performance environment, edited with the competency table's picker (`templates/element/competency_rows.php`, now shared) and versioned with the document. A row may name a specific or general competency, as a competency table's may.
- **A curriculum** is a document too, with a required competency table, a description and how the competencies are maintained. Its outline is a flat list like a course's: groups at depth 0, staffing processes, external training and courses at depth 1; group titles in the reference language with the others in a JSON column. A course, external training or staffing process in a curriculum is in use (retired, not deleted); nothing uses a curriculum. The planned durations of its courses are added up on its page.
- **Coverage** (`App\Service\Curricula\Coverage`) is worked out when the page is read, from what is saved; nothing is stored. A course gives the sub-competencies of its learning objects at the environments of the activities that teach them (a learning object directly in a group gives its competency with no environment, which never meets a requirement); something given for a node is given for every sub-competency under it; a row naming a node above sub-competency level asks for every active sub-competency under it (or the node itself when it has none). A row is covered when each is given at the required environment or above, partly covered when some are given or given below, not covered otherwise; a row at N is not applicable and not counted.
- **Environments are compared by their order** in the administrable list (`sort_order`, then id): no rank column was added, and an organization that reorders or replaces the environments gets the comparison it set. With the default set, P (preceptorship) meets O.
- The header gained **Curricula**; external training and staffing processes are in the Courseware menu. Between the xl and xxl widths the language and account menus show their icons only, so the links fit in French.
- **Search and unit pages** count the three types; their facets are the competencies they give (external training, staffing processes) and those of the competency table (curricula). The document type names are in one place (`CoursewareSearch::typeNames()`).
- The **reference dataset** adds *Appointing floor fire wardens* (staffing), *Live-fire extinguisher practice* (external, from the city fire department) and *Floor fire warden qualification*, leading to the *Floor fire warden* table: 8 rows covered, 1 partly (the warden's role at X for A) and 2 not covered, so the page shows every status. They are added while there are none of the three.
- In French, a curriculum is a **programme**, external training **formation externe** and a staffing process **processus de dotation**; a unit is described as « un service, une école ou une équipe » so that « programme » means one thing.

Phase 6, AI drafting:

- **Three drafts, one pattern:** a model proposes, code checks every id, level, verb and environment code in the answer against what it was given (an answer that names anything else is refused, as the other features do), and a person reviews before anything is written. None of them uses `ai_proposals`: the competency table's rows and the qualification process fill the editor, which the author saves as usual (the revision carries the run, "AI-assisted"); the branch has its own review screen, posted back whole, so nothing is kept between the draft and the review. The proposal tables stay for the assistant.
- **Categories:** the competency table's rows and the qualification process are `analysis`, as the design groups them (they choose among existing records); the branch is `drafting`, because it writes statements and needs drafting's larger output and time limits. Each is offered only when its category is connected and may send its record type (`CompetencyTables`, `Curricula`, `Competencies`).
- **A table's rows** are chosen from the active sub-competencies and specific competencies, with their paths and verb domains; a repeated competency is dropped. Competencies the job needs and the hierarchy lacks are listed, not created: a model cannot add to the hierarchy from the table editor.
- **The qualification process** is told what every active staffing process, external training and course gives towards the table, worked out by `Coverage` as if all of them were in the outline, so the model chooses among facts. Its answer is checked so a row's record is of the provider type it names. A row with no record is a gap; the outline it proposes uses only existing records.
- **The branch** is answered as a flat list, parents first, each node new or mapped onto an existing node (`C<id>`) of the subtree it goes under (the whole hierarchy when it goes at the top). Levels follow the parent; the review shows the lexical reuse check (`similar()`) beside each new sub-competency. Creation is all or nothing; a node left out leaves out its descendants; every node gets a revision with the run and the comment *Drafted with AI*. Material is pasted or a text file (.txt, .md); other formats were left out rather than add a PDF or Word reader. Translations are not drafted: the existing translation feature does that per competency.

Phase 6, the assistant (first part: reading):

- **Tool calling in the gateway:** `AiClient::chat()` is one model call of a conversation with tools, with the same checks as `run()` (category on, input cap, run log), one `ai_runs` row per call. Providers implement `ChatProviderInterface` on a provider-neutral transcript (user text, assistant text with tool calls, tool results). Anthropic uses the Messages API's client tools, `tool_choice` left to the model; within a turn the assistant's content blocks are replayed as returned (thinking included), earlier turns as their text. The OpenAI-compatible provider maps to `tools`, `tool_calls` and `role: tool`; a server whose model has no tools simply answers. The fixture provider plays queued turns, or the turns of a recorded `assistant.json` by the number of tool results since the person's message.
- **Read-only tools, run as the person:** search the courseware, read a document, find competencies, similar sub-competencies, read a competency table, a curriculum's coverage, read the manual. Each reuses the screen's own service (`CoursewareSearch`, `CourseOutline`, `Coverage`, `HelpSearch`, `similar()`), applies `AccessPolicy` (a document one may not open is "not found"; instructor-only fields are left out and the result says so) and "what may be sent" for category `assistant` (a refused record type is named, so the model can tell the person). Results are JSON with each record's URL, so answers link to it; Markdown answers are rendered by `Markdown`, which keeps them safe.
- **Limits:** per turn 12 tool calls, 8 model calls and 100 seconds before a new call starts (a call itself may take the category's 180-second timeout, within the web server's 300); per conversation 600,000 tokens. Each tool result is cut at 30,000 characters, earlier turns at 40,000. At the tool-call limit the remaining calls get an error result asking for an answer now, so the person still gets one; at the others the turn stops. Each limit is stored as a notice and said in the panel, in the reader's language. They are constants of `Assistant`, not settings, until use shows they need tuning.
- **Storage:** `ai_conversations` (the person's own, with token totals) and `ai_messages` (the person's messages with the page they were on, answers, tool calls with their input and a cut result, notices). Conversations are listed and deletable in the panel; nobody else reads them. The run log keeps recording calls, not content.
- **The panel** is an offcanvas in the layout while the category is on, for signed-in people; the conversation follows them between pages (`sessionStorage`), and each message carries the page's title and path so "this course" means the one on screen.

Phase 6, the assistant (second part: proposals):

- **Two drafting tools, offered only to people who may write courseware:** `propose_learning_objects` (one per active sub-competency: title and the three texts) and `propose_changes` (the title and Markdown fields of a courseware document the person may edit, in its reference language; `read_document` now reads the reference texts, with `reference_locale` and `may_edit`). Each call makes one proposal of at most 20 items, after checking every id, type and field; a field equal to the document's is dropped, and a refused record type is named. Other kinds (competencies, activities, exams, outlines) were left for later: they need choices (verbs, environments, structure) that a proposal item would have to carry, and learning objects and texts are what the design's examples ask for.
- **Items keep what they change from:** an update stores the proposed fields and, in `base`, those fields as they were. Accepting is refused when the document has changed since (or someone holds its edit lock); the person edits the proposal instead. Nothing is merged automatically.
- **Accept, edit, discard:** accepting saves through the table with the form's checks made again (who may write, units, the table's rules), revision comment *Proposed by the assistant* and the item's AI run. Editing opens the record's own form (`?proposal_item=`), prefilled; saving it marks the item edited, with the same run on the revision. A new learning object goes to the person's only unit, or to the one they choose. A proposal closes when no item is left to review. Decisions keep who and when, and the record produced.
- **Review without AI:** the review screen and accept or edit need no connection, so proposals made while the assistant was on can be decided after it is off.
- **Word differences** (`WordDiff`) now show a run of changed words as one removal then one insertion, spaces included, instead of interleaving them word by word; the translation editor benefits too.

Phase 6, the review workflow:

- **What is reviewed:** courseware (learning objects, activities, references, exams, courses, external training, staffing processes, curricula). Competencies and competency tables are not: they are owned by competency managers, a small group that already works by agreement, and they are not printed as approved text.
- **Review does not hold edits back.** Saves show at once, as before; what changes is what an official manual prints. Holding edits until approval would have needed a second copy of every document (the approved and the pending) in every screen and in search; revisions already keep every state, so an approval is a pointer to one.
- **Tables:** `reviews` (record, revision reviewed, status requested / approved / changes_requested / withdrawn, who asked, the reviewer named or none, who decided and when) and `review_comments` (the thread: the request, comments and decisions, each with the revision it was about). A document's **approved revision** is the revision of its latest approved review. One review is open per document at a time.
- **Who reviews:** another instructor of one of the document's units, or a publisher (or an administrator). Never someone who saved a published revision since the last approval: the authors of what is reviewed, however many there were. The author may name a reviewer from those people; a request naming nobody goes to the units' instructors by email (publishers would be told of every request, so they are not).
- **Approving names the revision read.** The form carries it; approval is refused when a newer revision exists, so nobody approves text they have not seen. Asking for changes needs a comment.
- **What the reviewer reads** is the comparison from the approved revision to the current one (`compareRevisions`), shown word by word, translations included and row keys left out; a document never approved is read whole.
- **Approval covers the whole revision**, translations included: a translation-only save makes a revision that needs approval. Approving languages separately was weighed and left out (a status per language and per revision, for a case the organization has not asked for).
- **Official manuals** print each document's approved revision: `ManualContent` replaces the title and text fields with those of the approved snapshot in the manual's language (the reference text where that snapshot has no translation, with the usual warning); the bill of material records the approved revision. A document changed since its approval, or never approved, gets a warning; the never-approved one prints its latest revision, so a course can be released before every document is reviewed. **What links documents** (the outline, a learning object's competency and references, an activity's environments) is read as it is now: printing old structure would mean rebuilding the course from snapshots, and structure changes are visible in the course's own revisions. Drafts print the latest text, as before.
- **Email notices** (`ReviewNotices`, text only, in each recipient's language, with the link): a request to the named reviewer or the eligible instructors; a decision to who asked; a comment to everyone else in the thread. A failed email is logged and never fails the step; the **Reviews** page (to review, asked for by me) is the reliable list. The transport is the existing `EMAIL_TRANSPORT_DEFAULT_URL` and `EMAIL_FROM`.

