<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\I18n\Locales;
use App\Policy\Roles;
use Cake\Http\Response;
use Cake\Utility\Security;
use DateTimeZone;
use Throwable;

/**
 * User administration: invite (registration is closed), roles, unit
 * memberships, activation, reset two-factor authentication.
 */
class UsersController extends AppController
{
    /**
     * @return void
     */
    public function index(): void
    {
        $query = $this->fetchTable('Users')->find()
            ->contain(['UnitMemberships.Units'])
            ->orderBy(['Users.username' => 'ASC']);
        $this->set('users', $this->paginate($query, ['limit' => 50]));
        $this->set('roles', Roles::options());
    }

    /**
     * Invite a user: the account is created inactive with a reset token and
     * the user receives an email to choose a password.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        /** @var \App\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Users');
        $user = $users->newEmptyEntity();
        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $user = $users->patchEntity($user, $data + ['password' => Security::randomString(32)], [
                'fields' => ['username', 'email', 'first_name', 'last_name', 'locale', 'timezone', 'password'],
            ]);
            $user->set('role', in_array($data['role'] ?? null, Roles::all(), true) ? $data['role'] : Roles::READER);
            $user->set('active', true);
            if ($users->save($user)) {
                $sent = false;
                try {
                    $users->getBehavior('Password')->resetToken($user->get('email'), [
                        'expiration' => 7 * 24 * 3600,
                        'checkActive' => false,
                        'sendEmail' => true,
                        'type' => 'password',
                    ]);
                    $sent = true;
                } catch (Throwable $e) {
                    $this->log('Invitation email failed: ' . $e->getMessage(), 'warning');
                }
                $this->Flash->success($sent
                    ? __('User {0} invited. They will receive an email to choose a password.', $user->get('username'))
                    : __('User {0} created, but the invitation email could not be sent. Ask them to use "Reset password".', $user->get('username')));

                return $this->redirect(['action' => 'edit', $user->get('id')]);
            }
            $this->Flash->error(__('The user could not be saved. Check the form.'));
        }
        $this->setFormOptions();
        $this->set('user', $user);

        return null;
    }

    /**
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $users = $this->fetchTable('Users');
        $user = $users->get($id, contain: ['UnitMemberships.Units']);
        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $this->request->getData();
            $user = $users->patchEntity($user, $data, [
                'fields' => ['username', 'email', 'first_name', 'last_name', 'locale', 'timezone', 'active'],
            ]);
            $isSelf = $user->get('id') === (string)$this->request->getAttribute('identity')->getIdentifier();
            if (isset($data['role']) && in_array($data['role'], Roles::all(), true) && !$isSelf) {
                $user->set('role', $data['role']);
            }
            if ($isSelf && empty($user->get('active'))) {
                $user->setError('active', __('You cannot deactivate your own account.'));
            }
            if (!$user->getErrors() && $users->save($user)) {
                $this->saveMemberships((string)$user->get('id'), (array)($data['units'] ?? []));
                $this->Flash->success(__('User {0} saved.', $user->get('username')));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The user could not be saved. Check the form.'));
        }
        $this->setFormOptions();
        $this->set('user', $user);
        $this->set('memberUnits', collection($user->unit_memberships ?? [])->extract('unit_id')->toList());

        return null;
    }

    /**
     * Clear a user's TOTP secret so they set it up again at next sign-in.
     *
     * @param string $id User id
     * @return \Cake\Http\Response|null
     */
    public function resetTwoFactor(string $id): ?Response
    {
        $this->request->allowMethod(['post']);
        $users = $this->fetchTable('Users');
        $user = $users->get($id);
        $user->set(['secret' => null, 'secret_verified' => false], ['guard' => false]);
        $users->saveOrFail($user);
        $this->Flash->success(__('Two-factor authentication reset for {0}. They will set it up again at next sign-in.', $user->get('username')));

        return $this->redirect(['action' => 'edit', $id]);
    }

    /**
     * @param string $userId User id
     * @param array<int|string> $unitIds Units where the user is an instructor
     * @return void
     */
    protected function saveMemberships(string $userId, array $unitIds): void
    {
        $memberships = $this->fetchTable('UnitMemberships');
        $unitIds = array_values(array_unique(array_map('intval', array_filter($unitIds))));
        $existing = $memberships->find()->where(['user_id' => $userId])->all();
        foreach ($existing as $membership) {
            if (!in_array((int)$membership->get('unit_id'), $unitIds, true)) {
                $memberships->deleteOrFail($membership);
            }
        }
        $kept = $existing->extract('unit_id')->map('intval')->toList();
        foreach (array_diff($unitIds, $kept) as $unitId) {
            $memberships->saveOrFail($memberships->newEntity(['user_id' => $userId, 'unit_id' => $unitId, 'role' => Roles::UNIT_INSTRUCTOR]));
        }
    }

    /**
     * @return void
     */
    protected function setFormOptions(): void
    {
        $this->set('roles', Roles::options());
        $this->set('locales', Locales::active());
        $this->set('timezones', array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()));
        $this->set('units', $this->fetchTable('Units')->find('list')->orderBy(['sort_order' => 'ASC'])->toArray());
    }
}
