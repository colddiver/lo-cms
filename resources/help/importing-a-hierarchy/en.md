# Importing a hierarchy

**Competencies › Import** loads competencies from a file: a hierarchy written elsewhere, a branch prepared in a spreadsheet, or the same file again after corrections.

## How an import works {#how}

- Competencies are matched by **key**. A key that already exists updates that competency (its texts, verb and parent); a new key adds one. Nothing is deleted or retired.
- **Check the file** first: lo-cms reads it and says how many competencies it would add and update, or lists every problem (an unknown verb, a parent that does not exist, a level that does not fit, a key written twice).
- **Import** then applies exactly what was checked. It is all or nothing: if anything fails, nothing changes.
- Every competency added or changed gets a revision, with the file name in the comment.

## JSON {#json}

A tree. `level` can be left out: it follows from the parent. Texts are given per language (`en`, `fr`, or a locale such as `fr_CA`); `language` is the reference language of new competencies.

```json
{"language": "en", "competencies": [
  {"level": "area", "key": "workplace-safety",
   "label": {"en": "Workplace safety", "fr": "Sécurité au travail"},
   "children": [
     {"key": "respond-to-fire", "label": {"en": "Respond to fire emergencies"}, "children": [
       {"key": "use-extinguisher", "label": {"en": "Use a portable fire extinguisher"}, "children": [
         {"key": "fire-classes", "verb": "c-list",
          "body": {"en": "the classes of fire", "fr": "les classes de feux"}}
       ]}
     ]}
   ]}
]}
```

## CSV {#csv}

One row per competency, parents before their children, with a header row. Columns: `key`; `parent` (the parent's key, blank for an area); `level` (optional); `verb` (the verb's key, for sub-competencies); then `label_en`, `label_fr`, `body_en`, `body_fr` as needed. Commas or semicolons both work, so a spreadsheet's export can be used as it is.

```
key,parent,verb,label_en,label_fr,body_en,body_fr
workplace-safety,,,Workplace safety,Sécurité au travail,,
respond-to-fire,workplace-safety,,Respond to fire emergencies,,,
use-extinguisher,respond-to-fire,,Use a portable fire extinguisher,,,
fire-classes,use-extinguisher,c-list,,,the classes of fire,les classes de feux
```

Verb keys are listed under Administration › Verbs (`c-` cognitive, `a-` affective, `p-` psychomotor).

## From the command line {#command}

On the server, `bin/cake competencies_import file.json` imports a file, and `--dry-run` only checks it.
