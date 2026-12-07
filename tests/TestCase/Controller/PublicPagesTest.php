<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Middleware\LocaleMiddleware;
use App\Test\TestCase\IntegrationCase;

class PublicPagesTest extends IntegrationCase
{
    public function testHomeRequiresSignInByDefault(): void
    {
        $this->get('/');
        $this->assertRedirectContains('/login');
    }

    public function testLoginPageInEnglishAndFrench(): void
    {
        $this->get('/login');
        $this->assertResponseOk();
        $this->assertResponseContains('lang="en-CA"');
        $this->assertResponseContains('Sign in');

        $this->configRequest(['headers' => ['Accept-Language' => 'fr-CA,fr;q=0.9']]);
        $this->get('/login');
        $this->assertResponseOk();
        $this->assertResponseContains('lang="fr-CA"');
        $this->assertResponseContains('Se connecter');
    }

    public function testLanguageSwitchIsKeptInSessionAndOnlyRedirectsLocally(): void
    {
        $this->post('/language', ['locale' => 'fr_CA', 'redirect' => 'https://evil.example/']);
        $this->assertRedirect('/');
        $this->assertSession('fr_CA', LocaleMiddleware::SESSION_KEY);
    }

    public function testSignedInHome(): void
    {
        $this->signIn('reader');
        $this->get('/');
        $this->assertResponseOk();
        $this->assertResponseContains('Training team');
        $this->assertResponseNotContains('Administration');
    }

    public function testUserPreferenceComesFirstAndSwitchUpdatesIt(): void
    {
        $user = $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/');
        $this->assertResponseContains('Équipe de formation');

        $this->post('/language', ['locale' => 'en_CA', 'redirect' => '/']);
        $this->assertSame('en_CA', $this->fetchTable('Users')->get($user->id)->get('locale'));
    }

    public function testAccountEdit(): void
    {
        $user = $this->signIn('instructor');
        $this->get('/account');
        $this->assertResponseOk();
        $this->post('/account', ['first_name' => 'Ana', 'timezone' => 'America/St_Johns', 'locale' => 'fr_CA', 'role' => 'admin']);
        $this->assertRedirect('/account');
        $saved = $this->fetchTable('Users')->get($user->id);
        $this->assertSame('Ana', $saved->get('first_name'));
        $this->assertSame('America/St_Johns', $saved->get('timezone'));
        $this->assertSame('instructor', $saved->get('role'), 'role cannot be changed from the account page');
    }

    public function testLocksRenewJson(): void
    {
        $this->signIn('reader');
        $this->post('/locks/renew', ['source' => 'Units', 'key' => '1']);
        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertResponseContains('"ok":true');
    }
}
