# Languages and translations

lo-cms works in English and French: the **interface** (menus, buttons, messages) and the **content** (competencies, verbs, courseware) are both translated.

## The interface language

lo-cms chooses the interface language in this order:

1. a link with `?lang=fr_CA` or `?lang=en_CA` (for that page only);
2. your preference, set in **My account** or with the **language** menu in the top bar;
3. your browser's language, if it is one lo-cms offers;
4. the organization's default language.

Choosing a language in the top bar while signed in also saves it as your preference.

## Reference language and translations

Every record is written first in one language, its **reference language**, then translated into the others. When a record has no translation in the language you are reading, lo-cms shows the reference text with an **untranslated** mark, so nothing is ever blank.

![A form with the record's reference language and a translation below it](figures/translation-form.svg)

In a form, the main fields hold the text in the reference language; each other language has its own **Translation** box below. A translation left blank falls back to the reference text.

## Adding a language {#adding-a-language}

Administrators manage the languages under **Administration › Languages**: the locale code (such as `fr_CA`), the name in the language itself, the default language and the order in menus. A language that is not active is hidden from menus and forms.

Content can be translated into any active language. The interface itself exists only in English and French; another interface language needs a message catalogue added to lo-cms.
