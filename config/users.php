<?php
declare(strict_types=1);

/**
 * CakeDC/Users configuration for lo-cms (loaded through Users.config).
 */
use App\Auth\RoleBasedOneTimePasswordChecker;

return [
    'Users.table' => 'Users',
    // Registration is closed: administrators invite users.
    'Users.Registration.active' => false,
    'Users.Registration.reCaptcha' => false,
    'Users.Registration.defaultRole' => 'reader',
    'Users.Tos.required' => false,
    'Users.Social.login' => false,
    'Users.Profile.viewOthers' => false,
    'Users.Email.validate' => true,
    'Users.passwordMeter.requiredScore' => 2,
    'Users.passwordMeter.pswMinLength' => 10,
    'Users.Superuser.allowedToChangePasswords' => true,
    'Users.RememberMe.active' => false,
    'Auth.AuthenticationComponent.loginRedirect' => '/',
    'OneTimeLogin.enabled' => false,
    // TOTP is available to everyone and required for administrators and publishers.
    'OneTimePasswordAuthenticator.login' => true,
    'OneTimePasswordAuthenticator.issuer' => 'lo-cms',
    'OneTimePasswordAuthenticator.checker' => RoleBasedOneTimePasswordChecker::class,
];
