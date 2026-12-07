# Importer une hiérarchie

**Compétences › Importer** charge des compétences à partir d'un fichier : une hiérarchie rédigée ailleurs, une branche préparée dans un tableur, ou le même fichier de nouveau après des corrections.

## Fonctionnement d'une importation {#how}

- Les compétences sont reconnues par leur **clé**. Une clé qui existe déjà met à jour cette compétence (ses textes, son verbe et son parent) ; une nouvelle clé en ajoute une. Rien n'est supprimé ni retiré.
- **Vérifier le fichier** d'abord : lo-cms le lit et indique combien de compétences il ajouterait et mettrait à jour, ou énumère chaque problème (un verbe inconnu, un parent qui n'existe pas, un niveau qui ne convient pas, une clé écrite deux fois).
- **Importer** applique ensuite exactement ce qui a été vérifié. C'est tout ou rien : si quelque chose échoue, rien ne change.
- Chaque compétence ajoutée ou modifiée reçoit une révision, avec le nom du fichier dans le commentaire.

## JSON {#json}

Un arbre. `level` peut être omis : il découle du parent. Les textes sont donnés par langue (`en`, `fr`, ou des paramètres régionaux comme `fr_CA`) ; `language` est la langue de référence des nouvelles compétences.

```json
{"language": "fr", "competencies": [
  {"level": "area", "key": "workplace-safety",
   "label": {"fr": "Sécurité au travail", "en": "Workplace safety"},
   "children": [
     {"key": "respond-to-fire", "label": {"fr": "Intervenir en cas d'incendie"}, "children": [
       {"key": "use-extinguisher", "label": {"fr": "Utiliser un extincteur portatif"}, "children": [
         {"key": "fire-classes", "verb": "c-list",
          "body": {"fr": "les classes de feux", "en": "the classes of fire"}}
       ]}
     ]}
   ]}
]}
```

## CSV {#csv}

Une ligne par compétence, les parents avant leurs enfants, avec une ligne d'en-tête. Colonnes : `key` ; `parent` (la clé du parent, vide pour un domaine) ; `level` (facultatif) ; `verb` (la clé du verbe, pour les sous-compétences) ; puis `label_fr`, `label_en`, `body_fr`, `body_en` au besoin. La virgule et le point-virgule fonctionnent tous deux : l'exportation d'un tableur peut servir telle quelle.

```
key,parent,verb,label_fr,label_en,body_fr,body_en
workplace-safety,,,Sécurité au travail,Workplace safety,,
respond-to-fire,workplace-safety,,Intervenir en cas d'incendie,,,
use-extinguisher,respond-to-fire,,Utiliser un extincteur portatif,,,
fire-classes,use-extinguisher,c-list,,,les classes de feux,the classes of fire
```

Les clés des verbes sont énumérées dans Administration › Verbes (`c-` cognitif, `a-` affectif, `p-` psychomoteur).

## En ligne de commande {#command}

Sur le serveur, `bin/cake competencies_import fichier.json` importe un fichier, et `--dry-run` le vérifie seulement.
