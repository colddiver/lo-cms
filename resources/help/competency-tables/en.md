# Competency tables

A **competency table** says what one job or role requires: competencies from the hierarchy, each with the **performance environment** where the person must demonstrate it for that job. The same sub-competency can be at A in one table and at S in another: in Floor Fire Warden, every *Employee* must know how an extinguisher works (A), while a *Floor fire warden* must operate one in a simulated fire (S).

A table belongs to whoever needs the job done, its **owner**; the training team builds it with them.

## Reading a table {#reading}

**Competency tables** in the top bar lists them. A table's page shows it two ways:

- **Grouped** (the default): as a tree, area › general › specific › sub-competency, each listed competency with its environment code. This is how people usually read it.
- **In order**: the rows as the table lists them, numbered.

The environment codes are explained at the bottom of the page, below the **curricula** that lead to the table (see [Curricula and coverage](curricula-and-coverage)). When guest access is on, people who are not signed in can read the tables too.

## Building a table {#editing}

Competency managers choose **New competency table** or **Edit**:

![The editor: the table's rows beside the hierarchy picker](figures/table-editor.svg)

1. Fill in the title, the job or role, the owner and a description, and their translations.
2. In **The hierarchy**, on the right, type a few words to filter, then **+** to add a competency to the table. Usually you add sub-competencies; a specific competency can be listed as a whole when that is how the job is described.
3. Choose each row's **environment**.
4. Select a row (the round button) to add the next competency just below it; otherwise it goes at the end. The arrows move a row, **×** removes it.
5. **Save.** The table and all its rows are saved together, as one revision.

## The environment guideline {#guideline}

As a rule of thumb, **cognitive** verbs are demonstrated at X or A, **psychomotor** verbs at S, O or P, and **affective** verbs anywhere. A row that differs shows a warning, for competency managers only, in the editor and on the table's page. It is a warning, not an error: a table may have good reasons to differ, such as an employee who only needs to understand how an extinguisher is operated. It applies to the default environment codes.

## The environment check :ai: {#ai-check}

When AI assistance is connected, **Check the environments** on a table's page asks a model to judge each row for this job: it lists the rows whose environment does not fit, with the environment it would choose and why. It changes nothing; edit the table to follow a suggestion.

## Drafting the rows :ai: {#ai}

When AI assistance is connected for analysis, the editor offers **Draft the rows from the description**. lo-cms sends the table's title, job and description, with the competencies of the hierarchy (its sub-competencies and specific competencies) and the environments; a model chooses those this job needs, each at an environment, with its reason under the row. The draft replaces the rows in the editor: check each one, change what you would choose differently, then **Save**; the revision is marked as AI-assisted. A model can only choose competencies that exist: those the job needs and the hierarchy lacks are listed below the button, to add to the hierarchy first (by hand, or with [Drafting a branch](drafting-a-branch)).

## Retiring a table {#retiring}

**Retire** hides a table from the list without deleting it or its history; **Show retired tables** lists it again, and **Bring back** restores it.
