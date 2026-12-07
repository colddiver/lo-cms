# Signing in and two-factor authentication

## Your account

There is no public registration: an administrator invites you, and you receive an email with a link to choose a password. The link is valid for seven days. If it expired, use **Reset Password** on the sign-in page.

## Signing in

Sign in with your username or email and your password. If your account uses two-factor authentication, lo-cms then asks for a six-digit code from your authenticator app.

## Two-factor authentication {#two-factor}

Two-factor authentication adds a code that changes every 30 seconds, produced by an app on your phone (any TOTP app: Google Authenticator, Microsoft Authenticator, 1Password, Aegis, FreeOTP…). Someone who learns your password still cannot sign in without your phone.

It is **required** for administrators and publishers, because they can change what everyone else sees. For other roles it is optional; once set up, it is always asked for.

**Setting it up:** at your first sign-in after it becomes required, lo-cms shows a QR code. Scan it with your app, then type the code the app shows. From then on, each sign-in asks for a code.

**Lost or replaced phone:** ask an administrator to reset your two-factor authentication. You will set it up again with a new QR code at your next sign-in.

## My account {#your-account}

**My account** (under your name in the top bar) holds your name, email, language and time zone. Dates and times are shown in your time zone. It also shows whether two-factor authentication is set up and required for you, and your role and units, which only an administrator can change.

**Change password** is in the same menu. Passwords must be at least 10 characters and not easy to guess.
