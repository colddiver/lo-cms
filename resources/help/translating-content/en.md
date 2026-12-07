# Translating content

Every document is written in a **reference language** and translated into the other active languages. Readers see their own language; where a translation is missing they see the reference text, marked *untranslated*.

## Translation status {#status}

Each translation has a status, shown on the document's page (to those who can edit it) and in the editor:

- **Current**: it follows the reference text.
- **Outdated**: the reference text changed since it was translated. Readers see an *outdated* mark.
- **Needs review**: a model produced it and nobody has confirmed it yet.

Saving a change to the reference text makes every other translation **outdated**, unless you tick **Minor change** (a spelling or layout fix): then they stay current.

## The translation editor {#editing}

In a document's form, each field of the reference text has its translations beside it. For an outdated translation, **What changed in the reference since this translation** shows the reference's changes, deleted text struck out and new text underlined, so you can update just those sentences.

![An outdated translation: Update from the reference, and what changed in the reference since the translation](figures/outdated.en.png)

When AI assistance is connected for translation:

- **Translate** fills a language's fields with a translation of the reference text as it stands in the form (saved or not).
- **Update from the reference** (on an outdated translation) carries only what changed in the reference into the translation, keeping its own wording elsewhere.

What the model returns is checked: a translation that loses an attachment link, a link target, a placeholder or part of the structure (headings, lists, tables) is refused. A filled-in translation is saved as **needs review**, unless you tick **I have reviewed this translation**. Administrators decide which documents may be sent (exams are not, by default).

## The glossary {#glossary}

**Administration › Glossary** holds the organization's terms and their translations: *performance environment* = *environnement de performance*. The terms that appear in a text are sent with every translation request, so the model uses them. Add a term once a translation has settled it.
