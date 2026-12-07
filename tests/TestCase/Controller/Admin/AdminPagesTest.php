<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Ai\AiSettings;
use App\Test\TestCase\IntegrationCase;
use Cake\I18n\I18n;
use Cake\TestSuite\EmailTrait;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminPagesTest extends IntegrationCase
{
    use EmailTrait;

    public function testNonAdminsAreKeptOut(): void
    {
        $this->signIn('instructor');
        $this->get('/admin');
        $this->assertResponseCode(302);
        $this->assertRedirectNotContains('/admin');
    }

    /**
     * @return list<array{0: string}>
     */
    public static function pages(): array
    {
        return [
            ['/admin'], ['/admin/users'], ['/admin/users/add'], ['/admin/units'], ['/admin/units/add'],
            ['/admin/languages'], ['/admin/verbs'], ['/admin/verbs?domain=psychomotor'], ['/admin/verbs/add'],
            ['/admin/performance-environments'], ['/admin/lookups'], ['/admin/lookups?type=resource'],
            ['/admin/lookups/add'], ['/admin/audit-logs'], ['/admin/ai'], ['/admin/ai/runs'],
        ];
    }

    #[DataProvider('pages')]
    public function testAdminPagesRender(string $url): void
    {
        $this->signIn('admin');
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseNotContains('Missing');
    }

    public function testEditVerbWithTranslation(): void
    {
        $this->signIn('admin');
        $verb = $this->fetchTable('Verbs')->find()->where(['Verbs.key' => 'c-discuss'])->firstOrFail();
        $this->get("/admin/verbs/edit/{$verb->id}");
        $this->assertResponseOk();
        $this->assertResponseContains('Discuter');
        $this->assertResponseContains('data-lock-source="Verbs"');

        $this->post("/admin/verbs/edit/{$verb->id}", [
            'verb_domain_id' => $verb->verb_domain_id,
            'key' => 'c-discuss',
            'name' => 'Discuss',
            'definition' => 'Talk it through.',
            'rank' => 2,
            'complexity' => '',
            'reference_locale' => 'en_CA',
            'sort_order' => 1,
            'active' => 1,
            '_translations' => ['fr_CA' => ['name' => 'Débattre', 'definition' => 'En parler.']],
        ]);
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'Verbs', 'action' => 'index']);
        I18n::setLocale('fr_CA');
        $this->assertSame('Débattre', $this->fetchTable('Verbs')->get($verb->id)->get('name'));
        I18n::setLocale('en_CA');
        $this->assertSame('Talk it through.', $this->fetchTable('Verbs')->get($verb->id)->get('definition'));
    }

    public function testEditIsRefusedWhileSomeoneElseHoldsTheLock(): void
    {
        $other = $this->fetchTable('Users')->newEntity(['username' => 'ben', 'email' => 'ben@example.org', 'password' => 'x'], ['validate' => false]);
        $this->fetchTable('Users')->saveOrFail($other);
        $unit = $this->fetchTable('Units')->find()->firstOrFail();
        $this->fetchTable('EditLocks')->acquire('Units', $unit->id, $other->id);

        $this->signIn('admin');
        $this->post("/admin/units/edit/{$unit->id}", ['key' => 'training', 'name' => 'Changed', 'reference_locale' => 'en_CA', 'sort_order' => 1]);
        $this->assertResponseOk();
        $this->assertResponseContains('ben is editing this record');
        $this->assertNotSame('Changed', $this->fetchTable('Units')->get($unit->id)->get('name'));
    }

    public function testVerbInUseIsRetiredNotDeleted(): void
    {
        $this->signIn('admin');
        $verb = $this->fetchTable('Verbs')->find()->firstOrFail();
        $this->post("/admin/verbs/delete/{$verb->id}");
        $this->assertRedirect();
        $this->assertFalse($this->fetchTable('Verbs')->get($verb->id)->get('active'));
    }

    public function testInviteUserAndSetUnitMemberships(): void
    {
        $this->signIn('admin');
        $this->post('/admin/users/add', ['username' => 'ana', 'email' => 'ana@example.org', 'role' => 'instructor', 'locale' => 'fr_CA', 'timezone' => '']);
        $user = $this->fetchTable('Users')->find()->where(['username' => 'ana'])->firstOrFail();
        $this->assertRedirect(['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'edit', $user->id]);
        $this->assertSame('instructor', $user->get('role'));
        $this->assertNotEmpty($user->get('token'), 'a password-reset token was issued');
        $this->assertMailSentTo('ana@example.org');

        $unit = $this->fetchTable('Units')->find()->firstOrFail();
        $this->post("/admin/users/edit/{$user->id}", ['username' => 'ana', 'email' => 'ana@example.org', 'role' => 'publisher', 'active' => 1, 'units' => [$unit->id]]);
        $this->assertRedirect();
        $this->assertSame('publisher', $this->fetchTable('Users')->get($user->id)->get('role'));
        $this->assertTrue($this->fetchTable('UnitMemberships')->exists(['user_id' => $user->id, 'unit_id' => $unit->id]));

        $this->post("/admin/users/edit/{$user->id}", ['username' => 'ana', 'email' => 'ana@example.org', 'role' => 'publisher', 'active' => 1, 'units' => []]);
        $this->assertFalse($this->fetchTable('UnitMemberships')->exists(['user_id' => $user->id]));
    }

    public function testAdminCannotDemoteThemselves(): void
    {
        $me = $this->signIn('admin');
        $this->post("/admin/users/edit/{$me->id}", ['username' => $me->username, 'email' => $me->email, 'role' => 'reader', 'active' => 1]);
        $this->assertSame('admin', $this->fetchTable('Users')->get($me->id)->get('role'));
    }

    public function testAiSettingsStoreKeyEncrypted(): void
    {
        $this->signIn('admin');
        $this->post('/admin/ai', [
            'connections' => [1 => ['name' => 'Claude', 'type' => 'anthropic', 'endpoint' => '', 'key' => 'sk-ant-test-123', 'model' => '']],
            'categories' => ['translation' => ['connection' => '1', 'model' => '']],
            'sendable' => ['translation' => ['LearningObjects', 'Nonsense']],
        ]);
        $this->assertRedirect();
        $raw = (string)$this->fetchTable('Settings')->find()->where(['key' => 'ai.connections'])->firstOrFail()->get('value');
        $this->assertStringNotContainsString('sk-ant-test-123', $raw);
        $settings = AiSettings::load();
        $this->assertSame('sk-ant-test-123', $settings->connection(1)?->key);
        $this->assertSame(1, $settings->category('translation')['connection']);
        $this->assertTrue($settings->maySend('translation', 'LearningObjects'));
        $this->assertFalse($settings->maySend('translation', 'Nonsense'));
        $audit = (string)$this->fetchTable('AuditLogs')->find()->where(['source' => 'Settings'])->orderByDesc('id')->firstOrFail()->get('changes');
        $this->assertStringNotContainsString('key_enc', $audit, 'setting values are masked in the audit log');
    }
}
