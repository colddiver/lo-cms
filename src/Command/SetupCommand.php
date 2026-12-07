<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Competencies\ReferenceDataset;
use App\Service\Seeder;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Utility\Security;
use Migrations\Migrations;

/**
 * First-run and upgrade setup: migrate the database (CakeDC/Users, then
 * lo-cms), seed the taxonomy and lookups, and create the first
 * administrator (a superuser) when there is none.
 *
 *     bin/cake setup --admin-username admin --admin-email admin@example.org
 *
 * Safe to run on every container start.
 */
class SetupCommand extends Command
{
    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Migrate the database, seed reference data and create the first administrator.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription(static::getDescription())
            ->addOption('admin-username', ['help' => 'Username of the first administrator.', 'default' => 'admin'])
            ->addOption('admin-email', ['help' => 'Email of the first administrator.'])
            ->addOption('admin-password', ['help' => 'Password (default: ADMIN_PASSWORD, else generated and printed).'])
            ->addOption('no-seed', ['help' => 'Skip reference data.', 'boolean' => true])
            ->addOption('reference-data', [
                'help' => 'Also load the invented Floor Fire Warden dataset (default: REFERENCE_DATA=true).',
                'boolean' => true,
            ])
            ->addOption('no-migrate', ['help' => 'Skip migrations.', 'boolean' => true]);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io IO
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        if (!is_dir(DATA_DIR)) {
            mkdir(DATA_DIR, 0770, true);
        }
        if (!$args->getOption('no-migrate')) {
            $io->out('Migrating the database…');
            $migrations = new Migrations(['connection' => 'default']);
            $migrations->migrate(['plugin' => 'CakeDC/Users']);
            $migrations->migrate();
        }
        if (!$args->getOption('no-seed')) {
            $created = (new Seeder())->run();
            $io->out($created ? 'Seeded: ' . json_encode($created) : 'Reference data already present.');
        }
        if ($args->getOption('reference-data') || filter_var(getenv('REFERENCE_DATA'), FILTER_VALIDATE_BOOLEAN)) {
            $loaded = (new ReferenceDataset())->load();
            $io->out(sprintf('Reference dataset: %d competencies and %d tables added.', $loaded['competencies'], $loaded['tables']));
            $courseware = (new ReferenceDataset())->loadCourseware();
            $io->out(sprintf(
                'Reference courseware: %d references, %d learning objects, %d learning activities, %d exams, %d courses, '
                . '%d staffing processes, %d external trainings and %d curricula added.',
                $courseware['references'],
                $courseware['learning_objects'],
                $courseware['learning_activities'],
                $courseware['exams'],
                $courseware['courses'],
                $courseware['staffing_processes'],
                $courseware['external_trainings'],
                $courseware['curricula'],
            ));
        }

        $users = $this->fetchTable('Users');
        if ($users->exists(['is_superuser' => true])) {
            $io->out('An administrator exists.');

            return static::CODE_SUCCESS;
        }
        $password = (string)($args->getOption('admin-password') ?: (getenv('ADMIN_PASSWORD') ?: ''));
        $generated = $password === '';
        if ($generated) {
            $password = rtrim(strtr(base64_encode(Security::randomBytes(18)), '+/', '-_'), '=');
        }
        $username = (string)$args->getOption('admin-username');
        $email = (string)($args->getOption('admin-email') ?: (getenv('ADMIN_EMAIL') ?: $username . '@localhost'));
        $user = $users->newEntity([
            'username' => $username,
            'email' => $email,
            'password' => $password,
            'active' => true,
            'is_superuser' => true,
            'role' => 'admin',
        ], ['accessibleFields' => ['*' => true], 'validate' => false]);
        $users->saveOrFail($user);
        $io->success("Administrator '{$username}' created.");
        if ($generated) {
            $io->out("Password: {$password}");
            $io->out('Sign in, then set up two-factor authentication (required for administrators).');
        }

        return static::CODE_SUCCESS;
    }
}
