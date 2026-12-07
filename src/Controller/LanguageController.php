<?php
declare(strict_types=1);

namespace App\Controller;

use App\I18n\Locales;
use Cake\Http\Response;
use Cake\Routing\Router;

/**
 * The language switch in the page header.
 */
class LanguageController extends AppController
{
    /**
     * Keep the chosen language in the session; for a signed-in user, also
     * make it their preference (which comes first on later requests).
     *
     * @return \Cake\Http\Response|null
     */
    public function switch(): ?Response
    {
        $this->request->allowMethod(['post']);
        $locale = Locales::match((string)$this->request->getData('locale'));
        if ($locale !== null) {
            $this->rememberLocale($locale);
            $identity = $this->request->getAttribute('identity');
            if ($identity !== null) {
                $users = $this->fetchTable('Users');
                $user = $users->get($identity->getIdentifier());
                $user->set('locale', $locale);
                $users->save($user);
                $this->Authentication->setIdentity($user);
            }
        }
        $redirect = (string)$this->request->getData('redirect');
        // Only local paths: never redirect off-site.
        if ($redirect === '' || !str_starts_with($redirect, '/') || str_starts_with($redirect, '//')) {
            $redirect = Router::url('/');
        }

        return $this->redirect($redirect);
    }
}
