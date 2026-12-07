# Langues et traductions

lo-cms fonctionne en français et en anglais : l'**interface** (menus, boutons, messages) et le **contenu** (compétences, verbes, matériel pédagogique) sont traduits tous les deux.

## La langue de l'interface

lo-cms choisit la langue de l'interface dans cet ordre :

1. un lien avec `?lang=fr_CA` ou `?lang=en_CA` (pour cette page seulement) ;
2. votre préférence, choisie dans **Mon compte** ou avec le menu des **langues** dans la barre du haut ;
3. la langue de votre navigateur, si lo-cms l'offre ;
4. la langue par défaut de l'organisation.

Choisir une langue dans la barre du haut lorsque vous êtes connecté l'enregistre aussi comme votre préférence.

## Langue de référence et traductions

Chaque enregistrement est d'abord rédigé dans une langue, sa **langue de référence**, puis traduit dans les autres. Lorsqu'un enregistrement n'a pas de traduction dans la langue que vous lisez, lo-cms affiche le texte de référence avec la mention **non traduit** : rien n'est jamais vide.

![Un formulaire avec la langue de référence de l'enregistrement et une traduction en dessous](figures/translation-form.svg)

Dans un formulaire, les champs principaux contiennent le texte dans la langue de référence ; chaque autre langue a sa propre boîte **Traduction** en dessous. Une traduction laissée vide est remplacée par le texte de référence.

## Ajouter une langue {#adding-a-language}

Les administrateurs gèrent les langues dans **Administration › Langues** : le code des paramètres régionaux (par exemple `fr_CA`), le nom dans la langue elle-même, la langue par défaut et l'ordre dans les menus. Une langue inactive est cachée des menus et des formulaires.

Le contenu peut être traduit dans toute langue active. L'interface elle-même n'existe qu'en français et en anglais ; une autre langue d'interface exige d'ajouter un catalogue de messages à lo-cms.
