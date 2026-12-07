# Programmes et couverture

Un **programme** indique comment les personnes acquièrent chaque compétence qu'exige un emploi. Il mène à un [tableau de compétences](competency-tables), et son plan met en ordre ce qui donne les compétences : des [processus de dotation](external-training-and-staffing) (on choisit les personnes avec eux), des [formations externes](external-training-and-staffing) et des [cours](courses-and-outlines). Sa page montre ensuite, ligne par ligne, ce que demande le tableau et ce que donne le plan : la **couverture**.

Dans Responsable d'étage en cas d'incendie, la *Qualification de responsable d'étage* mène au tableau *Responsable d'étage en cas d'incendie* : la désignation, puis le cours *FFW-101* et la pratique sur feu réel.

Toute personne qui peut lire le matériel pédagogique ouvre les programmes : **Programmes** dans l'en-tête.

## Le contenu de la page d'un programme {#reading}

- Le **tableau de compétences** auquel il mène, et la somme des durées prévues de ses cours.
- La **description**, et le **maintien des compétences** : rappels, exercices, renouvellement des certifications.
- Le **plan du programme** et la **couverture** du tableau.

## Le plan du programme {#outline}

Le plan se lit de haut en bas : les **groupes** sont des étapes (désignation, formation initiale, travail), et dans chacun viennent des processus de dotation, des formations externes et des cours, dans l'ordre. Un cours indique sa durée prévue, une formation externe son fournisseur.

## La couverture {#coverage}

Pour chaque ligne du tableau de compétences, la couverture indique ce qui, dans le plan, donne la compétence, et l'environnement atteint :

- un **processus de dotation** ou une **formation externe** : les compétences qu'il indique, à leurs environnements;
- un **cours** : les sous-compétences de ses objets d'apprentissage, aux environnements des activités qui les enseignent. Un objet d'apprentissage enseigné directement dans un groupe, sans activité, n'a **pas d'environnement**.

Ce qui est donné pour une compétence spécifique ou générale l'est pour chaque sous-compétence qu'elle contient. Une ligne qui demande une compétence spécifique ou générale demande chaque sous-compétence qu'elle contient; la page indique combien sont données à l'environnement exigé, et lesquelles manquent.

Les environnements se comparent selon leur ordre dans la liste des environnements (N, X, A, S, O, P par défaut) : un environnement plus bas dans la liste satisfait ceux du dessus. Ainsi l'exercice commenté, à S, couvre *Identifier les voies d'évacuation d'un étage*, que le tableau demande à A.

- **Couverte** : chaque sous-compétence que demande la ligne est donnée à l'environnement exigé ou au-delà.
- **Couverte en partie** : certaines sont données, ou toutes le sont mais certaines sous l'environnement exigé. Dans Responsable d'étage en cas d'incendie, la désignation explique le rôle du responsable à X; le tableau demande A.
- **Non couverte** : rien dans le plan ne la donne. Ce sont les écarts à combler : un cours, une formation externe, ou une exigence au moment de choisir les personnes.
- **Sans objet** : la ligne est à N; elle n'est pas comptée.

La couverture est établie d'après ce qui est enregistré, chaque fois que la page s'ouvre : modifiez le plan d'un cours, les compétences d'une formation externe ou le tableau, et la couverture suit.

![La couverture du tableau Responsable d'étage en cas d'incendie : ce qui est couvert, couvert en partie et non couvert, et par quoi](figures/coverage.fr.png)

## Rédiger un programme {#editing}

Les formateurs choisissent **Nouveau : programme**, ou **Modifier** sur un programme de leurs unités. Choisissez le **tableau de compétences** auquel il mène, rédigez le titre, la description et le maintien des compétences à côté de leurs traductions comme pour tout matériel pédagogique, puis construisez le plan. **Enregistrer**, ou **Enregistrer l'ébauche**. Rien n'utilise un programme : on peut donc toujours le supprimer; ce qu'il utilise (cours, formations externes, processus de dotation) peut alors être retiré, mais non supprimé.

## Modifier le plan du programme {#outline-editor}

- **Groupe** : tapez son titre et **Ajouter**. Chaque groupe a une case de titre par langue.
- **Processus de dotation**, **Formation externe**, **Cours** : choisissez-le et **Ajouter**.
- Faites glisser une ligne, ou utilisez les flèches. Un groupe se déplace avec ce qu'il contient; le retirer retire aussi son contenu.

![L'éditeur du plan d'un programme : des groupes avec leurs processus de dotation, formations externes et cours](figures/outline-editor.fr.png)

## Ébaucher un processus de qualification :ai: {#ai}

Lorsque l'assistance par IA est connectée pour l'analyse, l'éditeur du plan offre **Ébaucher un processus de qualification**. Choisissez d'abord le tableau de compétences. lo-cms établit ce que chaque processus de dotation, formation externe et cours donne pour le tableau, comme la couverture, et l'envoie avec les lignes du tableau ; un modèle dit, pour chaque ligne, si le recrutement (un processus de dotation), une formation externe ou un cours devrait la fournir, lequel parmi ceux qui existent, et pourquoi. Les lignes que rien ne donne encore apparaissent comme des lacunes, avec le genre de formation qu'un modèle choisirait. Le plan qu'il propose remplace celui de l'éditeur, en groupes ; rien n'est enregistré avant que vous enregistriez, et la révision est marquée comme assistée par l'IA. La couverture, sur la page du programme, montre ensuite ce que donne vraiment le plan enregistré.
