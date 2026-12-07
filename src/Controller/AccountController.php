<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\RoleBasedOneTimePasswordChecker;
use App\I18n\Locales;
use Cake\Http\Response;
use DateTimeZone;

/**
 * The signed-in user's own account: name, language, time zone, two-factor status.
 */
class AccountController extends AppController
{
    /**
     * @return \Cake\Http\Response|null
     */
    public function edit(): ?Response
    {
        $users = $this->fetchTable('Users');
        $user = $users->get($this->request->getAttribute('identity')->getIdentifier(), contain: ['UnitMemberships.Units']);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $user = $users->patchEntity($user, $this->request->getData(), [
                'fields' => ['first_name', 'last_name', 'email', 'locale', 'timezone'],
            ]);
            if ($users->save($user)) {
                $this->Authentication->setIdentity($user);
                if ($user->get('locale')) {
                    $this->rememberLocale((string)$user->get('locale'));
                }
                $this->Flash->success(__('Your account has been saved.'));

                return $this->redirect(['action' => 'edit']);
            }
            $this->Flash->error(__('Your account could not be saved. Check the form.'));
        }
        $this->set('user', $user);
        $this->set('locales', Locales::active());
        $this->set('timezones', array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()));
        $checker = new RoleBasedOneTimePasswordChecker();
        $this->set('twoFactorRequired', $checker->isRequired($user->toArray() + ['secret_verified' => $user->get('secret_verified')]));

        return null;
    }
}
