# Mise en forme et pièces jointes

## Mise en forme {#formatting}

Le texte du matériel pédagogique s'écrit en **Markdown** : du texte simple avec quelques marques.

| Écrivez | Pour obtenir |
|---|---|
| `## Titre` | Un titre de section (`###` pour un plus petit) |
| `**gras**`, `*italique*` | **gras**, *italique* |
| `- élément` | Une liste à puces (`1. élément` pour une liste numérotée) |
| `[texte](https://example.org)` | Un lien |
| `![description](attachment:tableau.png)` | Une image jointe, avec sa description pour les lecteurs d'écran |
| `[le formulaire](attachment:formulaire.pdf)` | Un lien vers un fichier joint |
| Une ligne vide | Un nouveau paragraphe |

Les tableaux fonctionnent aussi : une ligne `| a | b |`, puis `|---|---|`, puis les lignes.

Les titres d'un texte se placent sous les sections de la page, donc commencez par `##`. Le HTML tapé dans un texte est affiché comme du texte, pas exécuté : on peut toujours coller sans risque.

## Pièces jointes {#attachments}

Des images, des PDF et des fichiers bureautiques peuvent être joints à une référence, un objet d'apprentissage, une activité d'apprentissage ou un examen, sous **Pièces jointes** sur sa page. Quiconque peut modifier le document peut joindre et retirer des fichiers ; quiconque peut le lire peut les ouvrir.

- Choisissez le fichier et donnez une **description** : pour une image, c'est le texte de remplacement lu aux personnes qui ne la voient pas.
- La page affiche ensuite la ligne à coller dans le texte, par exemple `![Tableau des classes de feux](attachment:tableau.png)`. Le nom est celui du fichier, débarrassé des espaces et des accents.
- Sont acceptés les images, les PDF, le texte brut, le CSV, les documents bureautiques (Word, Excel, PowerPoint, OpenDocument), le ZIP, le MP4 et le MP3, jusqu'à 25 Mo. Le type est lu dans le fichier lui-même ; les dessins SVG ne sont pas acceptés, car ils peuvent contenir du script.
- Un texte qui pointe vers une pièce jointe retirée affiche *[pièce jointe manquante : nom]*.

Les pièces jointes ne sont pas versionnées : restaurer une révision antérieure ne ramène pas un fichier retiré.
