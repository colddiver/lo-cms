<?php
declare(strict_types=1);

/**
 * CakeDC/Auth RBAC rules. Evaluated top-down; the first matching rule applies.
 * Record-dependent rules call App\Policy\AccessPolicy so controllers and views
 * share the same checks.
 *
 * Roles: reader, instructor, competency_manager, publisher, admin (see App\Policy\Roles).
 */
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Utility\Hash;

$guests = (bool)Configure::read('LoCms.guestAccess', false);

return [
    'CakeDC/Auth.permissions' => [
        // Sign-in, password reset and two-factor flows.
        [
            'prefix' => false,
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => [
                'login', 'logout', 'verify',
                'resetPassword', 'requestResetPassword', 'changePassword',
                'resendTokenValidation', 'validateEmail',
            ],
            'bypassAuth' => true,
        ],
        // Anyone may switch the interface language; errors render for everyone.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => ['Language', 'Error'],
            'action' => '*',
            'bypassAuth' => true,
        ],
        // Home page: public when guest access is on.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Home',
            'action' => 'index',
            'bypassAuth' => $guests,
        ],
        // The manual: every signed-in user, and guests when guest access is on. Which topics
        // each reader sees is decided by App\Service\Help\HelpTopics::mayRead().
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Help',
            'action' => ['index', 'view', 'figure'],
            'bypassAuth' => $guests,
        ],
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Help',
            'action' => ['index', 'view', 'figure'],
        ],
        // The assistant: every signed-in user; AssistantController checks the category is on
        // and keeps each conversation to its person.
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Assistant',
            'action' => ['index', 'view', 'ask', 'delete'],
        ],
        // Reviews: every signed-in user; App\Service\Reviews\Reviews decides who may take
        // which step.
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Reviews',
            'action' => ['index', 'view', 'request', 'decide', 'comment', 'withdraw'],
        ],
        // Proposals: every signed-in user; ProposalsController keeps each to its person, and
        // App\Service\Assistant\Proposals checks again who may write what is accepted.
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Proposals',
            'action' => ['index', 'view', 'accept', 'discard', 'discardRest', 'edit'],
        ],
        // Published competency tables are readable by guests when guest access is on.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'CompetencyTables',
            'action' => ['index', 'view'],
            'bypassAuth' => $guests,
        ],
        // Competency managers write the hierarchy and competency tables.
        [
            'role' => 'competency_manager',
            'prefix' => false,
            'plugin' => false,
            'controller' => ['Competencies', 'CompetencyTables'],
            'action' => '*',
        ],
        // Every signed-in user reads them, with their history.
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => ['Competencies', 'CompetencyTables'],
            'action' => ['index', 'view', 'revisions', 'compare'],
        ],
        // Courseware, unit homes and search. References, learning objects, courses, curricula,
        // external training and staffing processes are readable by guests when guest access is on; the controllers check the rest record by record
        // (App\Policy\AccessPolicy): learning activities, exams and instructor content for
        // instructors of the document's units, writing for instructors of its units.
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => ['References', 'LearningObjects', 'Courses', 'Curricula', 'ExternalTrainings', 'StaffingProcesses', 'Units', 'Search'],
            'action' => ['index', 'view'],
            'bypassAuth' => $guests,
        ],
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Attachments',
            'action' => 'view',
            'bypassAuth' => $guests,
        ],
        // Official Reference Manuals are readable by guests too; PublicationsController checks
        // each publication (App\Policy\AccessPolicy::canReadPublication).
        [
            'prefix' => false,
            'plugin' => false,
            'controller' => 'Publications',
            'action' => ['view', 'download'],
            'bypassAuth' => $guests,
        ],
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => [
                'References', 'LearningObjects', 'LearningActivities', 'Exams', 'Courses', 'Curricula', 'ExternalTrainings',
                'StaffingProcesses', 'Attachments', 'Units', 'Search', 'Publications',
            ],
            'action' => '*',
        ],
        // Superusers and administrators: everything.
        [
            'role' => 'admin',
            'prefix' => '*',
            'extension' => '*',
            'plugin' => '*',
            'controller' => '*',
            'action' => '*',
        ],
        // Every signed-in user: home, own account, language, locks, own 2FA reset.
        [
            'role' => '*',
            'prefix' => false,
            'plugin' => false,
            'controller' => ['Home', 'Account', 'Locks'],
            'action' => '*',
        ],
        [
            'role' => '*',
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => ['profile', 'logout', 'changePassword'],
        ],
        [
            'role' => '*',
            'plugin' => 'CakeDC/Users',
            'controller' => 'Users',
            'action' => 'resetOneTimePasswordAuthenticator',
            'allowed' => function (array $user, $role, ServerRequest $request) {
                $userId = Hash::get($request->getAttribute('params'), 'pass.0');

                return !empty($userId) && $userId === $user['id'];
            },
        ],
        [
            'role' => '*',
            'plugin' => 'DebugKit',
            'controller' => '*',
            'action' => '*',
            'bypassAuth' => true,
        ],
    ],
];
