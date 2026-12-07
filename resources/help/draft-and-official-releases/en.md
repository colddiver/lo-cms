# Draft and official releases

A manual is generated as a **draft** or as an **official release**. Both are kept, each with its own bill of material (see [Publishing manuals](publishing-manuals)).

## Drafts {#drafts}

Drafts are for checking a course before it is released: instructors of the course's units, and publishers, generate them, and only they see them. Every page carries a **DRAFT** watermark. Generate as many as you need; **Delete the draft** on a draft's page removes it, and drafts are deleted with their course.

## Official releases {#official}

Only **publishers** generate official releases. They have no watermark and are kept for good: they cannot be deleted, and a course with an official release can be retired but not deleted. An official Reference Manual is readable by everyone who reads courses, guests included when guest access is on; official Instructor Manuals and Learner Workbooks stay with the instructors of the course's units (and publishers).

An official release prints the last **approved** revision of each document (see [Reviewing courseware](reviewing-courseware)): its title and texts as they were approved, in the manual's language. Its bill of material lists the revision printed. A document changed since its approval is printed as approved, with a warning; a document never approved is printed as it is now, with a warning too. The course's outline, and the links between documents, are printed as they are now. Drafts print the latest revision of everything.

Read a draft of the same manual and language first, and fix its warnings: an official release is generated even with warnings, and keeps them.

## A new release {#regenerating}

A manual does not change after it is generated. When the course or a document in it changes, generate the manual again: the new one has the new text and a new bill of material, and the earlier ones stay as they were. Compare two bills of material to see which documents changed between releases.

## The copyright and licence page {#licence-page}

Administrators write the page printed after the cover of every manual under **Administration › Publications**, in Markdown, one text per language. A manual in a language without one prints the default language's text and warns about it. Leave every text empty for no such page.
