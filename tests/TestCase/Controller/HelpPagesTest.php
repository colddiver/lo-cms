<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\IntegrationCase;
use Cake\Core\Configure;

class HelpPagesTest extends IntegrationCase
{
    public function testGuestsMustSignInUnlessGuestAccessIsOn(): void
    {
        $this->get('/help');
        $this->assertRedirectContains('/login');
    }

    public function testReaderSeesTopicsForEveryoneOnly(): void
    {
        $this->signIn('reader');
        $this->get('/help');
        $this->assertResponseOk();
        $this->assertResponseContains('Signing in and two-factor authentication');
        $this->assertResponseNotContains('Users, roles and units');
        $this->assertResponseNotContains('Installing and upgrading');

        $this->get('/help/signing-in-and-two-factor');
        $this->assertResponseOk();
        $this->assertResponseContains('<h2 id="two-factor">');

        // Not allowed reads as not there.
        $this->get('/help/users-roles-and-units');
        $this->assertResponseCode(404);
        $this->get('/help/no-such-topic');
        $this->assertResponseCode(404);
    }

    public function testAdministratorSeesAdministrationTopicsButNotSuperuserOnes(): void
    {
        $this->signIn('admin');
        $this->get('/help/users-roles-and-units');
        $this->assertResponseOk();
        $this->get('/help/installing-and-upgrading');
        $this->assertResponseCode(404);
    }

    public function testSuperuserSeesEverything(): void
    {
        $this->signIn('admin', ['is_superuser' => true]);
        $this->get('/help/installing-and-upgrading');
        $this->assertResponseOk();
        $this->assertResponseContains('SECURITY_SALT');
    }

    public function testFrenchTopicWithTranslatedFigure(): void
    {
        $this->signIn('reader', ['locale' => 'fr_CA']);
        $this->get('/help/languages-and-translations');
        $this->assertResponseOk();
        $this->assertResponseContains('<h1 class="h3">Langues et traductions</h1>');
        $this->assertResponseContains('>Langue de référence</text>');
        $this->assertResponseContains('Traduction : Français');
        $this->assertResponseContains('<h2 id="adding-a-language">Ajouter une langue</h2>');
        $this->assertResponseNotContains('has not been translated yet');
    }

    public function testScreenshotsGoToReadersOfTheirTopic(): void
    {
        $this->signIn('reader');
        $this->get('/help/learning-activities/figures/editor.en.png');
        $this->assertResponseCode(404);

        $this->signIn('instructor', ['username' => 'instructor', 'email' => 'instructor@example.org']);
        $this->get('/help/learning-activities');
        $this->assertResponseContains('src="/help/learning-activities/figures/editor.en.png"');
        $this->get('/help/learning-activities/figures/editor.en.png');
        $this->assertResponseOk();
        $this->assertContentType('image/png');
        $this->get('/help/learning-activities/figures/nothing.en.png');
        $this->assertResponseCode(404);
        // Not a screenshot's name: no route serves it.
        $this->get('/help/learning-activities/figures/..%2Fen.md');
        $this->assertNotSame(200, $this->_response->getStatusCode());
        $this->assertResponseNotContains('# Learning activities');
    }

    public function testSearch(): void
    {
        $this->signIn('reader');
        $this->get('/help?q=authenticator+phone');
        $this->assertResponseOk();
        $this->assertResponseContains('1 topic mentions');
        $this->assertResponseContains('/help/signing-in-and-two-factor');
        $this->assertResponseContains('<mark>');
    }

    public function testGuestAccessShowsTopicsForEveryone(): void
    {
        Configure::write('LoCms.guestAccess', true);
        // permissions.php reads the setting when loaded.
        Configure::delete('CakeDC/Auth.permissions');
        $this->get('/help/what-lo-cms-is');
        Configure::write('LoCms.guestAccess', false);
        $this->assertResponseOk();
        $this->assertResponseContains('Floor Fire Warden');
    }

    public function testScreensLinkToTheirTopic(): void
    {
        $this->signIn('admin');
        $this->get('/admin/verbs');
        $this->assertResponseOk();
        $this->assertResponseContains('href="/help/taxonomy-and-lists#verbs"');
        $this->assertResponseContains('Help: Verbs, environments and lists');
        $this->get('/admin/users/add');
        $this->assertResponseContains('href="/help/users-roles-and-units#inviting"');
    }
}
