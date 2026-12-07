<?php
declare(strict_types=1);

/**
 * The manual's table of contents: every topic in reading order, with everything about it that is
 * not its prose. See App\Service\Help\HelpTopics.
 *
 * - **No titles here.** A topic's title is the first `#` heading of each language file.
 * - **`section`** is plain English data, translated where it is shown. Never `__()` here: this file
 *   is loaded once per process and cached. A new section goes in App\Service\Help\HelpSections.
 * - **`audience`**: `everyone` (guests too, when guest access is on), a role (`reader`,
 *   `instructor`, `competency_manager`, `publisher`, `admin`: that role and those after it), or
 *   `superuser`. Anything else reads as `superuser`, and the audit fails on it.
 * - **`icon`**: a Bootstrap Icons class (`bi-shield-lock`).
 * - A slug with no directory is skipped, so a topic can be planned here before it is written.
 *
 * @return array<string, array<string, mixed>>
 */
return [
    // Start here
    'what-lo-cms-is' => ['audience' => 'everyone', 'icon' => 'bi-compass', 'section' => 'Start here', 'position' => 10],

    // Using lo-cms
    'signing-in-and-two-factor' => ['audience' => 'everyone', 'icon' => 'bi-shield-lock', 'section' => 'Using lo-cms', 'position' => 20],
    'languages-and-translations' => ['audience' => 'everyone', 'icon' => 'bi-translate', 'section' => 'Using lo-cms', 'position' => 25],
    'revisions-drafts-and-locks' => ['audience' => 'everyone', 'icon' => 'bi-clock-history', 'section' => 'Using lo-cms', 'position' => 30],
    'the-assistant' => ['audience' => 'reader', 'icon' => 'bi-stars', 'section' => 'Using lo-cms', 'position' => 35],
    'reviewing-proposals' => ['audience' => 'instructor', 'icon' => 'bi-inbox', 'section' => 'Using lo-cms', 'position' => 36],
    'reviewing-courseware' => ['audience' => 'instructor', 'icon' => 'bi-patch-check', 'section' => 'Using lo-cms', 'position' => 37],

    // Phase 2: competencies
    'competency-hierarchy' => ['audience' => 'competency_manager', 'icon' => 'bi-diagram-3', 'section' => 'Competencies', 'position' => 40],
    'writing-competency-statements' => ['audience' => 'everyone', 'icon' => 'bi-pencil', 'section' => 'Competencies', 'position' => 42],
    'competency-tables' => ['audience' => 'competency_manager', 'icon' => 'bi-table', 'section' => 'Competencies', 'position' => 44],
    'importing-a-hierarchy' => ['audience' => 'competency_manager', 'icon' => 'bi-upload', 'section' => 'Competencies', 'position' => 46],
    'drafting-a-branch' => ['audience' => 'competency_manager', 'icon' => 'bi-stars', 'section' => 'Competencies', 'position' => 47],

    // Phase 3: courseware
    'learning-objects' => ['audience' => 'everyone', 'icon' => 'bi-journal-richtext', 'section' => 'Courseware', 'position' => 50],
    'references' => ['audience' => 'everyone', 'icon' => 'bi-bookmark', 'section' => 'Courseware', 'position' => 52],
    'learning-activities' => ['audience' => 'instructor', 'icon' => 'bi-easel', 'section' => 'Courseware', 'position' => 54],
    'exams' => ['audience' => 'instructor', 'icon' => 'bi-ui-checks', 'section' => 'Courseware', 'position' => 56],
    'formatting-and-attachments' => ['audience' => 'everyone', 'icon' => 'bi-type', 'section' => 'Courseware', 'position' => 58],
    'translating-content' => ['audience' => 'everyone', 'icon' => 'bi-translate', 'section' => 'Courseware', 'position' => 60],

    // Phase 4: courses
    'courses-and-outlines' => ['audience' => 'everyone', 'icon' => 'bi-mortarboard', 'section' => 'Courses', 'position' => 70],
    'searching' => ['audience' => 'everyone', 'icon' => 'bi-search', 'section' => 'Courses', 'position' => 72],

    // Phase 6: curricula
    'external-training-and-staffing' => ['audience' => 'everyone', 'icon' => 'bi-building', 'section' => 'Curricula', 'position' => 73],
    'curricula-and-coverage' => ['audience' => 'everyone', 'icon' => 'bi-signpost-split', 'section' => 'Curricula', 'position' => 74],

    // Phase 5: publications
    'publishing-manuals' => ['audience' => 'everyone', 'icon' => 'bi-file-earmark-pdf', 'section' => 'Publications', 'position' => 76],
    'draft-and-official-releases' => ['audience' => 'instructor', 'icon' => 'bi-patch-check', 'section' => 'Publications', 'position' => 78],

    // Administration
    'users-roles-and-units' => ['audience' => 'admin', 'icon' => 'bi-people', 'section' => 'Administration', 'position' => 80],
    'taxonomy-and-lists' => ['audience' => 'admin', 'icon' => 'bi-card-list', 'section' => 'Administration', 'position' => 82],
    'ai-assistance' => ['audience' => 'admin', 'icon' => 'bi-stars', 'section' => 'Administration', 'position' => 84],
    'audit-log' => ['audience' => 'admin', 'icon' => 'bi-journal-text', 'section' => 'Administration', 'position' => 86],
    'installing-and-upgrading' => ['audience' => 'superuser', 'icon' => 'bi-hdd-stack', 'section' => 'Administration', 'position' => 90],
];
