# Tableaux de compétences

Un **tableau de compétences** dit ce qu'exige un emploi ou un rôle : des compétences de la hiérarchie, chacune avec l'**environnement de performance** où la personne doit la démontrer pour cet emploi. La même sous-compétence peut être en A dans un tableau et en S dans un autre : dans l'exemple du responsable d'étage, tout *Employé* doit savoir comment fonctionne un extincteur (A), alors qu'un *Responsable d'étage* doit en faire fonctionner un lors d'un incendie simulé (S).

Un tableau appartient à qui a besoin que le travail soit fait, son **propriétaire** ; l'équipe de formation le construit avec lui.

## Lire un tableau {#reading}

**Tableaux de compétences** dans la barre du haut les énumère. La page d'un tableau le montre de deux façons :

- **Groupé** (par défaut) : en arbre, domaine › générale › spécifique › sous-compétence, chaque compétence énumérée avec le code de son environnement. C'est ainsi qu'on le lit habituellement.
- **Dans l'ordre** : les lignes telles que le tableau les énumère, numérotées.

Les codes d'environnement sont expliqués au bas de la page, sous les **programmes** qui mènent au tableau (voir [Programmes et couverture](curricula-and-coverage)). Lorsque l'accès invité est activé, les personnes non connectées peuvent aussi lire les tableaux.

## Construire un tableau {#editing}

Les gestionnaires des compétences choisissent **Nouveau tableau de compétences** ou **Modifier** :

![L'éditeur : les lignes du tableau à côté du sélecteur de la hiérarchie](figures/table-editor.svg)

1. Remplissez le titre, l'emploi ou le rôle, le propriétaire et une description, avec leurs traductions.
2. Dans **La hiérarchie**, à droite, tapez quelques mots pour filtrer, puis **+** pour ajouter une compétence au tableau. On ajoute habituellement des sous-compétences ; une compétence spécifique peut être énumérée en entier quand c'est ainsi que l'emploi est décrit.
3. Choisissez l'**environnement** de chaque ligne.
4. Sélectionnez une ligne (le bouton rond) pour ajouter la compétence suivante juste en dessous ; sinon, elle s'ajoute à la fin. Les flèches déplacent une ligne, **×** la retire.
5. **Enregistrer.** Le tableau et toutes ses lignes sont enregistrés ensemble, en une seule révision.

## La ligne directrice des environnements {#guideline}

En règle générale, les verbes **cognitifs** se démontrent en X ou en A, les verbes **psychomoteurs** en S, O ou P, et les verbes **affectifs** n'importe où. Une ligne qui s'en écarte affiche un avertissement, pour les gestionnaires des compétences seulement, dans l'éditeur et sur la page du tableau. C'est un avertissement, pas une erreur : un tableau peut avoir de bonnes raisons de s'en écarter, comme un employé qui doit seulement comprendre comment on fait fonctionner un extincteur. Elle s'applique aux codes d'environnement par défaut.

## La vérification des environnements :ai: {#ai-check}

Lorsque l'assistance par IA est connectée, **Vérifier les environnements** sur la page d'un tableau demande à un modèle de juger chaque ligne pour cet emploi : il énumère les lignes dont l'environnement ne convient pas, avec celui qu'il choisirait et pourquoi. Rien n'est modifié ; modifiez le tableau pour suivre une suggestion.

## Ébaucher les lignes :ai: {#ai}

Lorsque l'assistance par IA est connectée pour l'analyse, l'éditeur offre **Ébaucher les lignes à partir de la description**. lo-cms envoie le titre, l'emploi et la description du tableau, avec les compétences de la hiérarchie (ses sous-compétences et compétences spécifiques) et les environnements ; un modèle choisit celles dont cet emploi a besoin, chacune à un environnement, avec sa raison sous la ligne. L'ébauche remplace les lignes dans l'éditeur : vérifiez chacune, changez ce que vous choisiriez autrement, puis **Enregistrer** ; la révision est marquée comme assistée par l'IA. Un modèle ne peut choisir que des compétences qui existent : celles dont l'emploi a besoin et qui manquent à la hiérarchie sont énumérées sous le bouton, à ajouter d'abord à la hiérarchie (à la main, ou en [ébauchant une branche](drafting-a-branch)).

## Retirer un tableau {#retiring}

**Retirer** cache un tableau de la liste sans le supprimer ni supprimer son historique ; **Afficher les tableaux retirés** l'énumère de nouveau, et **Remettre en usage** le rétablit.
