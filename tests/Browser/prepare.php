<?php
declare(strict_types=1);

/**
 * Prepares a browser-test installation after `bin/cake setup --reference-data`: an author who can
 * sign in without two-factor authentication (a competency manager who is an instructor of the
 * training unit), and AI drafting allowed to send everything, exams included, to the fixture
 * provider. Run by tests/Browser/harness.py with DATA_DIR set to a throwaway directory; never
 * against a real installation.
 *
 *     php tests/Browser/prepare.php <username> <password>
 */

use App\Ai\AiSettings;
use App\Application;
use App\Policy\Roles;
use Cake\ORM\TableRegistry;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
$app = new Application(dirname(__DIR__, 2) . '/config');
$app->bootstrap();
$app->pluginBootstrap();

if (!getenv('DATA_DIR') || str_starts_with(realpath((string)getenv('DATA_DIR')) ?: '', realpath(dirname(__DIR__, 2) . '/data') ?: "\0")) {
    fwrite(STDERR, "Set DATA_DIR to a throwaway directory.\n");
    exit(1);
}
[, $username, $password] = $argv + [null, 'author', 'a-long-browser-password'];

$locator = TableRegistry::getTableLocator();
$users = $locator->get('Users');
$user = $users->newEntity([
    'username' => $username,
    'email' => $username . '@example.org',
    'first_name' => 'Alex',
    'last_name' => 'Author',
    'password' => $password,
    'active' => true,
], ['accessibleFields' => ['*' => true], 'validate' => false]);
$user->set('role', Roles::COMPETENCY_MANAGER);
$users->saveOrFail($user);

$unit = $locator->get('Units')->find()->where(['key' => 'training'])->firstOrFail();
$memberships = $locator->get('UnitMemberships');
$memberships->saveOrFail($memberships->newEntity(['user_id' => $user->id, 'unit_id' => $unit->id, 'role' => Roles::UNIT_INSTRUCTOR]));

// A peer: another instructor of the unit, who reviews the author's courseware.
$peer = $users->newEntity([
    'username' => 'peer',
    'email' => 'peer@example.org',
    'first_name' => 'Pat',
    'last_name' => 'Peer',
    'password' => $password,
    'active' => true,
], ['accessibleFields' => ['*' => true], 'validate' => false]);
$peer->set('role', Roles::INSTRUCTOR);
$users->saveOrFail($peer);
$memberships->saveOrFail($memberships->newEntity(['user_id' => $peer->id, 'unit_id' => $unit->id, 'role' => Roles::UNIT_INSTRUCTOR]));

/** @var \App\Model\Table\SettingsTable $settings */
$settings = $locator->get('Settings');
$settings->setValue('ai.sendable', array_fill_keys(AiSettings::CATEGORIES, AiSettings::SOURCES));

echo "Prepared: {$username}\n";
