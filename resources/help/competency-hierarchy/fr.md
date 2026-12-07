# La hiérarchie des compétences

**Compétences** dans la barre du haut. L'organisation a une seule hiérarchie, commune à tous les tableaux de compétences, cours et programmes.

## Quatre niveaux {#levels}

| Niveau | Ce que c'est | Responsable d'étage |
|---|---|---|
| **Domaine de compétences** | Un vaste champ, au sommet | *Sécurité au travail* |
| **Compétence générale** | Une grande capacité dans le domaine | *Intervenir en cas d'incendie* |
| **Compétence spécifique** | Proche d'un objectif terminal traditionnel | *Utiliser un extincteur portatif* |
| **Sous-compétence** | Un verbe et un complément, proche d'un objectif intermédiaire ; l'unité autour de laquelle se construit un objet d'apprentissage | *Énumérer les classes de feux* |

Les domaines, compétences générales et spécifiques ont un libellé. Une sous-compétence est un **verbe** d'action de la taxonomie et un **complément**, affichés ensemble : « Énumérer » + « les classes de feux ». Voir *Rédiger des énoncés de compétence*.

## Parcourir et chercher {#browsing}

La page montre l'arbre entier. **Chercher dans la hiérarchie** trouve les compétences dont le texte contient tous les mots tapés et montre où chacune se trouve. **Afficher les compétences retirées** inclut celles qui ne sont plus utilisées.

![La page de la hiérarchie : chaque niveau est indiqué, avec des boutons pour déplacer une compétence parmi ses voisines](figures/hierarchy.fr.png)

La page d'une compétence montre son chemin, ce qui se trouve sous elle, sa clé, son verbe avec sa définition, son historique et **Utilisé par** : les tableaux de compétences qui l'énumèrent.

## Ajouter et modifier {#editing}

Les gestionnaires des compétences et les administrateurs voient les boutons de modification.

- **Ajouter un domaine de compétences** en ajoute un au sommet. Le **+** à côté d'une compétence en ajoute une sous elle, au niveau suivant.
- **Modifier** change le texte, ses traductions et la langue de référence. **Sous** la déplace vers un autre parent du bon niveau, avec tout ce qui se trouve sous elle.
- Les flèches montent ou descendent une compétence parmi ses voisines.
- La **clé** est un identifiant stable que les importations utilisent pour reconnaître une compétence. Laissez-la vide et lo-cms en crée une à partir du texte.
- Le **commentaire** facultatif est conservé dans l'historique avec la modification.

Chaque enregistrement est conservé comme une révision : l'historique montre ce qui a changé et peut restaurer une version antérieure. Pendant que vous la modifiez, la compétence est verrouillée pour les autres (voir *Révisions et verrous de modification*).

## Retirer {#retiring}

Une compétence utilisée, par un tableau de compétences ou par des compétences sous elle, ne peut pas être supprimée. **Retirez-la** plutôt : elle reste partout où elle est utilisée et dans l'historique, mais n'est plus proposée pour construire des tableaux. **Remettre en usage** annule le retrait. Une compétence que rien n'utilise peut être supprimée depuis sa page.
