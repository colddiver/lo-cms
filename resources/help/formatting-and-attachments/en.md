# Formatting and attachments

## Formatting {#formatting}

Courseware text is written in **Markdown**: plain text with a few marks.

| Write | To get |
|---|---|
| `## Heading` | A section heading (`###` for a smaller one) |
| `**bold**`, `*italic*` | **bold**, *italic* |
| `- item` | A bulleted list (`1. item` for a numbered one) |
| `[text](https://example.org)` | A link |
| `![description](attachment:chart.png)` | An attached image, with its description for screen readers |
| `[the form](attachment:form.pdf)` | A link to an attached file |
| A blank line | A new paragraph |

Tables work too: a row of `| a | b |`, then `|---|---|`, then the rows.

Headings inside a text sit below the page's own sections, so start with `##`. HTML typed into a text is shown as text, not run, so it is always safe to paste.

## Attachments {#attachments}

Images, PDF and office files can be attached to a reference, learning object, learning activity or exam, under **Attachments** on its page. Whoever can edit the document can attach and remove files; whoever can read it can open them.

- Choose the file and give a **description**: for an image it is the alternative text read to people who cannot see it.
- The page then shows the line to paste in the text, such as `![Fire classes chart](attachment:chart.png)`. The name is the file's own, cleaned of spaces and accents.
- Images, PDF, plain text, CSV, office documents (Word, Excel, PowerPoint, OpenDocument), ZIP, MP4 and MP3 are accepted, up to 25 MB. The type is read from the file itself; drawings in SVG are not accepted, since they can carry script.
- A text that points to an attachment that was removed shows *[missing attachment: name]*.

Attachments are not versioned: restoring an earlier revision does not bring back a removed file.
