# Utilisateurs, rôles et unités

Administration › **Utilisateurs** énumère tous les comptes avec leur rôle et leurs unités.

## Inviter un utilisateur {#inviting}

L'inscription est fermée : on obtient un compte sur invitation. Choisissez **Inviter un utilisateur**, remplissez le nom d'utilisateur, le courriel, le nom, la langue, le fuseau horaire et le rôle, puis **Inviter**. La personne reçoit un courriel avec un lien pour choisir son mot de passe, valide sept jours. Si le courriel n'a pas pu être envoyé, lo-cms l'indique ; la personne peut alors utiliser **Réinitialiser le mot de passe** sur la page de connexion.

## Rôles {#roles}

| Rôle | Peut |
|---|---|
| **Lecteur** | Lire le matériel publié |
| **Instructeur** | Tout lire dans ses unités ; y créer et modifier le matériel pédagogique |
| **Gestionnaire des compétences** | Gérer la hiérarchie des compétences et les tableaux de compétences |
| **Éditeur** | Produire les versions officielles des publications |
| **Administrateur** | Tout, y compris les utilisateurs, les listes, les langues et les paramètres de l'IA |

Vous ne pouvez ni changer votre propre rôle ni désactiver votre propre compte : une organisation garde ainsi toujours un administrateur. Décocher **Actif (peut se connecter)** empêche une personne de se connecter sans supprimer son travail ni son historique.

L'authentification à deux facteurs est obligatoire pour les administrateurs et les éditeurs. Si une personne perd son téléphone, ouvrez son compte et choisissez **Réinitialiser l'authentification à deux facteurs** : elle la configurera de nouveau à sa prochaine connexion.

## Unités {#units}

Une **unité** est un service, une école ou une équipe à qui appartient du matériel pédagogique. Administration › **Unités** les gère (une clé, le nom dans chaque langue, l'ordre). Une unité qui a encore des membres ne peut pas être supprimée : retirez-les-en d'abord.

Les unités d'un utilisateur se choisissent dans son compte, sous **Instructeur dans ces unités**. Les instructeurs lisent tout dans leurs unités, y compris les manuels de l'instructeur et les cahiers de l'apprenant, et y créent et modifient le matériel pédagogique. L'appartenance est distincte du rôle : un lecteur qui est instructeur dans une unité a les droits d'un instructeur dans cette unité seulement.
