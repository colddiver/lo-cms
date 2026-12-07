# Traduire le contenu

Chaque document est rédigé dans une **langue de référence** et traduit dans les autres langues actives. Les lecteurs voient leur propre langue ; là où une traduction manque, ils voient le texte de référence, marqué *non traduit*.

## État de la traduction {#status}

Chaque traduction a un état, affiché sur la page du document (pour ceux qui peuvent le modifier) et dans l'éditeur :

- **À jour** : elle suit le texte de référence.
- **Périmée** : le texte de référence a changé depuis sa traduction. Les lecteurs voient une marque *périmée*.
- **À réviser** : un modèle l'a produite et personne ne l'a encore confirmée.

Enregistrer une modification du texte de référence rend **périmées** toutes les autres traductions, sauf si vous cochez **Modification mineure** (une faute ou une mise en page) : elles restent alors à jour.

## L'éditeur de traduction {#editing}

Dans le formulaire d'un document, chaque champ du texte de référence a ses traductions à côté. Pour une traduction périmée, **Ce qui a changé dans la référence depuis cette traduction** montre les modifications de la référence, le texte supprimé barré et le nouveau souligné, pour que vous ne mettiez à jour que ces phrases.

![Une traduction périmée : Mettre à jour d'après la référence, et ce qui a changé dans la référence depuis la traduction](figures/outdated.fr.png)

Quand l'assistance par IA est branchée pour la traduction :

- **Traduire** remplit les champs d'une langue avec une traduction du texte de référence tel qu'il est dans le formulaire (enregistré ou non).
- **Mettre à jour d'après la référence** (sur une traduction périmée) ne reporte dans la traduction que ce qui a changé dans la référence, en gardant ailleurs sa propre formulation.

La réponse du modèle est vérifiée : une traduction qui perd un lien vers une pièce jointe, une cible de lien, un paramètre ou une partie de la structure (titres, listes, tableaux) est refusée. Une traduction ainsi remplie est enregistrée **à réviser**, sauf si vous cochez **J'ai révisé cette traduction**. Les administrateurs décident quels documents peuvent être envoyés (les examens ne le sont pas, par défaut).

## Le glossaire {#glossary}

**Administration › Glossaire** contient les termes de l'organisation et leurs traductions : *performance environment* = *environnement de performance*. Les termes présents dans un texte sont envoyés avec chaque demande de traduction, pour que le modèle les emploie. Ajoutez un terme dès qu'une traduction l'a fixé.
