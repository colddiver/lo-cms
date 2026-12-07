# Curricula and coverage

A **curriculum** says how people get every competency a job asks for. It leads to a [competency table](competency-tables), and its outline puts in order what provides the competencies: [staffing processes](external-training-and-staffing) (people are chosen with them), [external training](external-training-and-staffing) and [courses](courses-and-outlines). Its page then shows, row by row, what the table asks for and what the outline gives: the **coverage**.

In Floor Fire Warden, *Floor fire warden qualification* leads to the *Floor fire warden* table: the appointment, then the course *FFW-101* and the live-fire practice.

Everyone who can read courseware opens curricula: **Curricula** in the header.

## What a curriculum page shows {#reading}

- The **competency table** it leads to, and the planned duration of its courses added up.
- The **description**, and how the competencies are **maintained**: refreshers, drills, recertification.
- The **outline** and the **coverage** of the table.

## The outline {#outline}

The outline is read top to bottom: **groups** are stages (appointment, initial training, on the job), and in each come staffing processes, external training and courses, in order. A course shows its planned duration, external training its provider.

## The coverage {#coverage}

For each row of the competency table, the coverage lists what in the outline gives the competency, and the environment it reaches:

- a **staffing process** or **external training**: the competencies it lists, at their environments;
- a **course**: the sub-competencies of its learning objects, at the environments of the activities that teach them. A learning object taught directly in a group, without an activity, has **no environment**.

Something given for a specific or general competency is given for every sub-competency under it. A row that asks for a specific or general competency asks for every sub-competency under it; the page says how many are given at the required environment, and which are short.

Environments are compared by their order in the list of environments (N, X, A, S, O, P by default): one further down the list meets one above it. So the walk-through, at S, covers *Identify the evacuation routes of a floor*, which the table asks for at A.

- **Covered**: every sub-competency the row asks for is given at the required environment or above.
- **Partly covered**: some are given, or all are given but some below the required environment. In Floor Fire Warden, the appointment explains the warden's role at X; the table asks for A.
- **Not covered**: nothing in the outline gives it. These are the gaps to close: a course, external training, or a requirement when people are chosen.
- **Not applicable**: the row is at N; it is not counted.

The coverage is worked out from what is saved, each time the page opens: change a course's outline, the competencies of external training or the table, and the coverage follows.

![The coverage of the Floor fire warden table: what is covered, partly covered and not covered, and by what](figures/coverage.en.png)

## Writing a curriculum {#editing}

Instructors choose **New: curriculum**, or **Edit** on a curriculum of their units. Choose the **competency table** it leads to, write the title, description and maintenance beside their translations as in any courseware, then build the outline. **Save**, or **Save draft**. Nothing uses a curriculum, so it can always be deleted; what it uses (courses, external training, staffing processes) can then be retired but not deleted.

## Editing the outline {#outline-editor}

- **Group**: type its title and **Add**. Each group has a title box per language.
- **Staffing process**, **External training**, **Course**: choose it and **Add**.
- Drag a row, or use the arrows. A group moves with what it holds; removing it removes that too.

![The outline editor of a curriculum: groups with their staffing processes, external training and courses](figures/outline-editor.en.png)

## Drafting a qualification process :ai: {#ai}

When AI assistance is connected for analysis, the outline editor offers **Draft a qualification process**. Choose the competency table first. lo-cms works out what every staffing process, external training and course gives towards the table, as the coverage does, and sends that with the table's rows; a model says, for each row, whether recruitment (a staffing process), external training or a course should provide it, which existing one, and why. Rows nothing gives yet are shown as gaps, with the kind of training a model would choose. The outline it proposes replaces the one in the editor, in groups; nothing is saved until you save, and the revision is marked as AI-assisted. The coverage on the curriculum's page then shows what the saved outline actually gives.
