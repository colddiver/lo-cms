# Assistance par IA

lo-cms fonctionne entièrement sans IA. Lorsqu'un administrateur connecte un modèle de langage, lo-cms peut proposer des traductions, des ébauches et des vérifications ; une personne révise, modifie et enregistre toujours. Un modèle ne lit jamais la base de données : il ne voit que ce que lo-cms lui envoie pour la tâche en cours, et sa réponse n'atteint une fiche que lorsqu'une personne l'enregistre.

**Tant qu'aucune connexion n'est configurée, lo-cms n'envoie rien nulle part.**

## Connexions {#connections}

Administration › **Assistance par IA**. Une **connexion** est un fournisseur avec son point de terminaison, sa clé d'API et son modèle par défaut. On peut en configurer jusqu'à quatre :

- **Anthropic** (modèles Claude) : laissez le point de terminaison vide ; le modèle par défaut est Claude Opus.
- **Compatible OpenAI** : tout service offrant l'interface de complétion de clavardage d'OpenAI, comme OpenRouter ou un modèle exécuté sur votre propre serveur ; indiquez son point de terminaison, par exemple `https://openrouter.ai/api/v1`.

Les clés d'API sont stockées chiffrées. Les champs laissés vides reprennent les variables d'environnement du serveur (`AI_CONNECTION_1_TYPE`, etc.), ce qui convient aux installations configurées par leur hébergeur.

## Tâches {#tasks}

Chaque **catégorie** de tâches utilise une connexion, avec un modèle particulier facultatif et des limites (délai, nombre maximal de jetons produits, nombre maximal de caractères envoyés) :

| Catégorie | Sert à |
|---|---|
| **Traduction** | Traduire le contenu et garder les langues à jour l'une par rapport à l'autre |
| **Rédaction** | Proposer des objets d'apprentissage, des activités, des questions d'examen, des textes de cours, une branche de la hiérarchie |
| **Analyse** | Vérifier les énoncés de compétence, la réutilisation, l'alignement ; ébaucher les lignes d'un tableau de compétences et un processus de qualification |
| **Assistant** | [L'assistant](the-assistant) : questions sur le contenu et le guide, auxquelles il répond avec des outils qui ne font que lire |

Une catégorie réglée à **Désactivée** n'est proposée nulle part.

## Ce qui peut être envoyé {#sending}

**Contenu pouvant être envoyé** détermine, pour chaque catégorie, quels types de fiches peuvent être envoyés à un modèle. Tant qu'un administrateur n'a rien décidé, tout peut être envoyé sauf les examens, pour que les questions d'examen ne quittent jamais le serveur par accident.

## Le journal des appels {#run-log}

Le **journal des appels** consigne chaque appel : quand, qui, la tâche, le modèle, les jetons envoyés et reçus, la durée et le résultat (terminé, erreur, refusé, ou désactivé lorsque aucun modèle n’était connecté). Il ne consigne aucun contenu. Il sert à suivre les coûts et à comprendre pourquoi une suggestion n'est pas arrivée.

Sur le serveur, `bin/cake ai check` envoie une toute petite demande par chaque catégorie et indique quel modèle a répondu.
