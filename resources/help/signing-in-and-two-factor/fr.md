# Connexion et authentification à deux facteurs

## Votre compte

Il n'y a pas d'inscription publique : un administrateur vous invite et vous recevez un courriel avec un lien pour choisir votre mot de passe. Le lien est valide sept jours. S'il a expiré, utilisez **Réinitialiser le mot de passe** sur la page de connexion.

## Se connecter

Connectez-vous avec votre nom d'utilisateur ou votre courriel et votre mot de passe. Si votre compte utilise l'authentification à deux facteurs, lo-cms demande ensuite le code à six chiffres de votre application d'authentification.

## Authentification à deux facteurs {#two-factor}

L'authentification à deux facteurs ajoute un code qui change toutes les 30 secondes, produit par une application sur votre téléphone (toute application TOTP : Google Authenticator, Microsoft Authenticator, 1Password, Aegis, FreeOTP…). Quelqu'un qui connaîtrait votre mot de passe ne peut pas se connecter sans votre téléphone.

Elle est **obligatoire** pour les administrateurs et les éditeurs, parce qu'ils peuvent changer ce que tous les autres voient. Pour les autres rôles, elle est facultative ; une fois configurée, elle est toujours demandée.

**La configurer :** à votre première connexion après qu'elle devient obligatoire, lo-cms affiche un code QR. Balayez-le avec votre application, puis tapez le code qu'elle affiche. Ensuite, chaque connexion demande un code.

**Téléphone perdu ou remplacé :** demandez à un administrateur de réinitialiser votre authentification à deux facteurs. Vous la configurerez de nouveau avec un nouveau code QR à votre prochaine connexion.

## Mon compte {#your-account}

**Mon compte** (sous votre nom dans la barre du haut) contient votre nom, votre courriel, votre langue et votre fuseau horaire. Les dates et heures sont affichées dans votre fuseau horaire. La page indique aussi si l'authentification à deux facteurs est configurée et obligatoire pour vous, ainsi que votre rôle et vos unités, que seul un administrateur peut changer.

**Changer le mot de passe** est dans le même menu. Un mot de passe doit compter au moins 10 caractères et ne pas être facile à deviner.
