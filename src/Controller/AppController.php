<?php
declare(strict_types=1);

namespace App\Controller;

use App\Ai\AiClient;
use App\I18n\Locales;
use App\Middleware\LocaleMiddleware;
use App\Policy\AccessPolicy;
use App\Service\Assistant\Assistant;
use App\Service\CurrentUser;
use Cake\Controller\Controller;
use Cake\Event\EventInterface;
use Cake\I18n\I18n;

/**
 * Application controller: authentication and RBAC (CakeDC/Users), the
 * current user for footprints and the audit log, the user's locale and
 * time zone.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 * @property \Authorization\Controller\Component\AuthorizationComponent $Authorization
 */
class AppController extends Controller
{
    /**
     * @return void
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Flash');
        $this->loadComponent('CakeDC/Users.Setup');
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $identity = $this->request->getAttribute('identity');
        CurrentUser::set($identity?->getIdentifier() !== null ? (string)$identity->getIdentifier() : null);

        // The signed-in user's preference comes first, unless ?lang asks for a
        // document in a given language.
        $preferred = $identity?->get('locale');
        if ($preferred && $this->request->getAttribute('localeSource') !== 'query' && Locales::isActive($preferred)) {
            I18n::setLocale($preferred);
        }
    }

    /**
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $identity = $this->request->getAttribute('identity');
        $this->set('currentUser', $identity?->getOriginalData());
        $this->set('activeLocales', Locales::active());
        $this->set('currentLocale', I18n::getLocale());
        $this->set('userTimezone', $identity?->get('timezone') ?: 'UTC');
        $this->set('assistantOn', $identity !== null && AiClient::fromSettings()->isEnabled(Assistant::CATEGORY));
    }

    /**
     * Remember the language chosen in the header switch.
     *
     * @param string $locale Locale
     * @return void
     */
    protected function rememberLocale(string $locale): void
    {
        $this->request->getSession()->write(LocaleMiddleware::SESSION_KEY, $locale);
    }

    /**
     * The signed-in user's data, as the access policy takes it (null for a guest).
     *
     * @return array<string, mixed>|null
     */
    protected function userData(): ?array
    {
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return null;
        }
        $data = $identity->getOriginalData();
        if (is_array($data)) {
            return $data;
        }

        return is_object($data) && method_exists($data, 'toArray') ? $data->toArray() : null;
    }

    /**
     * @return \App\Policy\AccessPolicy
     */
    protected function policy(): AccessPolicy
    {
        return $this->policyInstance ??= new AccessPolicy();
    }

    private ?AccessPolicy $policyInstance = null;
}
