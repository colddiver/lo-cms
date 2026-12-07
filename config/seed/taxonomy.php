<?php
declare(strict_types=1);

/**
 * Seed data written for lo-cms: verb taxonomy (after Bloom, 1956),
 * performance environments, generic lookups, languages and a first unit.
 * Every text in English (en_CA) and French (fr_CA). The seeder is idempotent:
 * rows are matched by key and existing ones are left as the organization
 * edited them.
 *
 * Verbs: [key, rank|complexity, en name, en definition, fr name, fr definition]
 */
return [
    'languages' => [
        ['locale' => 'en_CA', 'name' => 'English', 'is_default' => true, 'sort_order' => 1],
        ['locale' => 'fr_CA', 'name' => 'Français', 'is_default' => false, 'sort_order' => 2],
    ],

    'units' => [
        ['key' => 'training', 'en' => 'Training team', 'fr' => 'Équipe de formation'],
    ],

    'verb_domains' => [
        ['key' => 'cognitive', 'sort_order' => 1, 'en' => 'Cognitive', 'fr' => 'Cognitif'],
        ['key' => 'affective', 'sort_order' => 2, 'en' => 'Affective', 'fr' => 'Affectif'],
        ['key' => 'psychomotor', 'sort_order' => 3, 'en' => 'Psychomotor', 'fr' => 'Psychomoteur'],
    ],

    'verbs' => [
        'cognitive' => [
            ['c-list', 1, 'List', 'Give items from memory, one after another, without explaining them.', 'Énumérer', 'Donner de mémoire des éléments, l\'un après l\'autre, sans les expliquer.'],
            ['c-define', 1, 'Define', 'State the precise meaning of a term.', 'Définir', 'Énoncer le sens précis d\'un terme.'],
            ['c-identify', 1, 'Identify', 'Recognize and name an item among others.', 'Identifier', 'Reconnaître et nommer un élément parmi d\'autres.'],
            ['c-name', 1, 'Name', 'Give the correct name of an object, person or concept.', 'Nommer', 'Donner le nom exact d\'un objet, d\'une personne ou d\'un concept.'],
            ['c-state', 1, 'State', 'Express a fact, rule or principle clearly, as learned.', 'Énoncer', 'Exprimer clairement un fait, une règle ou un principe, tel qu\'appris.'],
            ['c-describe', 2, 'Describe', 'Give the characteristics or parts of something in one\'s own words.', 'Décrire', 'Donner dans ses propres mots les caractéristiques ou les parties d\'une chose.'],
            ['c-explain', 2, 'Explain', 'Make clear how or why something happens or is done.', 'Expliquer', 'Faire comprendre comment ou pourquoi une chose se produit ou se fait.'],
            ['c-summarize', 2, 'Summarize', 'Give the main points of a body of information briefly.', 'Résumer', 'Donner brièvement les points principaux d\'un ensemble d\'information.'],
            ['c-classify', 2, 'Classify', 'Arrange items in groups according to shared characteristics.', 'Classer', 'Répartir des éléments en groupes selon des caractéristiques communes.'],
            ['c-discuss', 2, 'Discuss', 'Examine a subject by presenting several points of view.', 'Discuter', 'Examiner un sujet en présentant plusieurs points de vue.'],
            ['c-interpret', 2, 'Interpret', 'Give the meaning of information such as a chart, a sign or a result.', 'Interpréter', 'Donner le sens d\'une information comme un graphique, un signal ou un résultat.'],
            ['c-apply', 3, 'Apply', 'Use a rule, method or principle in a new, concrete situation.', 'Appliquer', 'Utiliser une règle, une méthode ou un principe dans une situation nouvelle et concrète.'],
            ['c-calculate', 3, 'Calculate', 'Find a quantity by working through a procedure.', 'Calculer', 'Trouver une quantité en suivant une procédure.'],
            ['c-solve', 3, 'Solve', 'Find the answer to a problem using known methods.', 'Résoudre', 'Trouver la réponse à un problème à l\'aide de méthodes connues.'],
            ['c-prepare', 3, 'Prepare', 'Put together what a task requires, following known guidelines.', 'Préparer', 'Rassembler ce qu\'exige une tâche en suivant des lignes directrices connues.'],
            ['c-analyze', 4, 'Analyze', 'Break information into parts and show how they relate.', 'Analyser', 'Décomposer une information en parties et montrer leurs relations.'],
            ['c-compare', 4, 'Compare', 'Show the similarities and differences between two or more things.', 'Comparer', 'Faire ressortir les ressemblances et les différences entre deux choses ou plus.'],
            ['c-differentiate', 4, 'Differentiate', 'Tell apart things that are alike by their distinguishing features.', 'Différencier', 'Distinguer des choses semblables par leurs traits distinctifs.'],
            ['c-examine', 4, 'Examine', 'Inspect a situation in detail to find causes or faults.', 'Examiner', 'Étudier une situation en détail pour en trouver les causes ou les défauts.'],
            ['c-design', 5, 'Design', 'Create an original plan, product or solution that meets requirements.', 'Concevoir', 'Créer un plan, un produit ou une solution originale qui répond à des exigences.'],
            ['c-plan', 5, 'Plan', 'Arrange the steps, means and time needed to reach a goal.', 'Planifier', 'Organiser les étapes, les moyens et le temps nécessaires pour atteindre un but.'],
            ['c-develop', 5, 'Develop', 'Build something new by combining elements into a whole.', 'Élaborer', 'Bâtir une chose nouvelle en combinant des éléments en un tout.'],
            ['c-formulate', 5, 'Formulate', 'Express a hypothesis, policy or proposal in a systematic way.', 'Formuler', 'Exprimer de façon méthodique une hypothèse, une politique ou une proposition.'],
            ['c-organize', 5, 'Organize', 'Put the parts of an activity or body of information into a coherent structure.', 'Organiser', 'Mettre les parties d\'une activité ou d\'une information dans une structure cohérente.'],
            ['c-evaluate', 6, 'Evaluate', 'Judge the value of something against stated criteria.', 'Évaluer', 'Juger la valeur d\'une chose selon des critères énoncés.'],
            ['c-assess', 6, 'Assess', 'Estimate the nature, extent or quality of a situation in order to act.', 'Estimer', 'Apprécier la nature, l\'ampleur ou la qualité d\'une situation pour agir.'],
            ['c-judge', 6, 'Judge', 'Form a reasoned opinion and decide.', 'Juger', 'Se former une opinion raisonnée et trancher.'],
            ['c-justify', 6, 'Justify', 'Give the reasons that support a decision or conclusion.', 'Justifier', 'Donner les raisons qui appuient une décision ou une conclusion.'],
            ['c-recommend', 6, 'Recommend', 'Propose the best course of action after weighing the options.', 'Recommander', 'Proposer la meilleure ligne de conduite après avoir pesé les options.'],
        ],
        'affective' => [
            ['a-accept', null, 'Accept', 'Receive an idea, rule or responsibility willingly.', 'Accepter', 'Recevoir de bon gré une idée, une règle ou une responsabilité.'],
            ['a-appreciate', null, 'Appreciate', 'Recognize the worth or importance of something.', 'Apprécier', 'Reconnaître la valeur ou l\'importance d\'une chose.'],
            ['a-value', null, 'Value', 'Show by one\'s choices that something matters.', 'Valoriser', 'Montrer par ses choix qu\'une chose compte.'],
            ['a-respect', null, 'Respect', 'Act with consideration for people, rules or property.', 'Respecter', 'Agir avec égard envers les personnes, les règles ou les biens.'],
            ['a-comply', null, 'Comply with', 'Follow a rule, standard or instruction consistently and willingly.', 'Se conformer à', 'Suivre une règle, une norme ou une consigne avec constance et de bon gré.'],
            ['a-support', null, 'Support', 'Act in favour of a person, idea or practice.', 'Soutenir', 'Agir en faveur d\'une personne, d\'une idée ou d\'une pratique.'],
            ['a-share', null, 'Share', 'Willingly give information, experience or resources to others.', 'Partager', 'Donner de bon gré de l\'information, de l\'expérience ou des ressources aux autres.'],
        ],
        'psychomotor' => [
            ['p-handle', 'low', 'Handle', 'Hold and move an object or tool safely, with guidance.', 'Manipuler', 'Tenir et déplacer un objet ou un outil de façon sécuritaire, avec de l\'aide.'],
            ['p-position', 'low', 'Position', 'Place oneself, equipment or a person correctly for a task.', 'Positionner', 'Placer correctement soi-même, l\'équipement ou une personne pour une tâche.'],
            ['p-imitate', 'low', 'Imitate', 'Reproduce an action after watching it demonstrated.', 'Imiter', 'Reproduire un geste après l\'avoir vu démontré.'],
            ['p-connect', 'low', 'Connect', 'Join components or equipment as instructed.', 'Raccorder', 'Relier des composants ou de l\'équipement selon les consignes.'],
            ['p-operate', 'medium', 'Operate', 'Run equipment or a system correctly and on one\'s own.', 'Faire fonctionner', 'Utiliser correctement et de façon autonome un équipement ou un système.'],
            ['p-perform', 'medium', 'Perform', 'Carry out a procedure completely, in the right order.', 'Exécuter', 'Accomplir une procédure au complet, dans le bon ordre.'],
            ['p-adjust', 'medium', 'Adjust', 'Change settings or position until the result is correct.', 'Ajuster', 'Modifier des réglages ou une position jusqu\'à obtenir le bon résultat.'],
            ['p-measure', 'medium', 'Measure', 'Obtain an accurate value with an instrument.', 'Mesurer', 'Obtenir une valeur exacte à l\'aide d\'un instrument.'],
            ['p-maintain', 'medium', 'Maintain', 'Keep equipment in working order through routine care.', 'Entretenir', 'Garder l\'équipement en bon état par des soins courants.'],
            ['p-coordinate', 'high', 'Coordinate', 'Combine several actions or people smoothly under pressure.', 'Coordonner', 'Combiner avec aisance plusieurs gestes ou personnes, sous pression.'],
            ['p-adapt', 'high', 'Adapt', 'Modify a skilled performance to fit an unusual situation.', 'Adapter', 'Modifier une exécution experte pour l\'ajuster à une situation inhabituelle.'],
            ['p-troubleshoot', 'high', 'Troubleshoot', 'Find and correct the fault in equipment or a system.', 'Dépanner', 'Trouver et corriger la panne d\'un équipement ou d\'un système.'],
            ['p-calibrate', 'high', 'Calibrate', 'Set an instrument precisely against a standard.', 'Étalonner', 'Régler précisément un instrument par rapport à une référence.'],
            ['p-improvise', 'high', 'Improvise', 'Create an effective course of action on the spot with the means at hand.', 'Improviser', 'Créer sur-le-champ une façon de faire efficace avec les moyens disponibles.'],
        ],
    ],

    'performance_environments' => [
        ['N', 'Not applicable', 'The competency is not required for this job.', 'Sans objet', 'La compétence n\'est pas exigée pour cet emploi.'],
        ['X', 'Basic awareness', 'The person knows the competency exists and why it matters. No evaluation.', 'Sensibilisation', 'La personne sait que la compétence existe et pourquoi elle importe. Aucune évaluation.'],
        ['A', 'Academic understanding', 'The person shows understanding in an individual evaluation, such as a written or oral test.', 'Compréhension théorique', 'La personne démontre sa compréhension dans une évaluation individuelle, comme un examen écrit ou oral.'],
        ['S', 'Simulated setting', 'The person demonstrates the competency in a scenario, case study or simulation.', 'Milieu simulé', 'La personne démontre la compétence dans un scénario, une étude de cas ou une simulation.'],
        ['O', 'Operational setting', 'The person demonstrates the competency in real working conditions.', 'Milieu opérationnel', 'La personne démontre la compétence dans des conditions réelles de travail.'],
        ['P', 'Preceptorship', 'The person demonstrates the competency in supervised practice on the job.', 'Préceptorat', 'La personne démontre la compétence en pratique supervisée au travail.'],
    ],

    'lookups' => [
        'learning_strategy' => [
            ['lecture', 'Lecture', 'Exposé', [
                ['presentation', 'Presentation', 'Présentation'],
                ['demonstration', 'Demonstration', 'Démonstration'],
            ]],
            ['interactive-lecture', 'Interactive lecture', 'Exposé interactif', [
                ['questioning', 'Questioning', 'Questionnement'],
                ['class-discussion', 'Class discussion', 'Discussion en classe'],
                ['brainstorming', 'Brainstorming', 'Remue-méninges'],
            ]],
            ['individual-work', 'Individual work', 'Travail individuel', [
                ['exercise', 'Exercise', 'Exercice'],
                ['guided-reading', 'Guided reading', 'Lecture dirigée'],
                ['case-study', 'Case study', 'Étude de cas'],
                ['supervised-practice', 'Supervised practice', 'Pratique supervisée'],
            ]],
            ['team-work', 'Team work', 'Travail d\'équipe', [
                ['group-discussion', 'Group discussion', 'Discussion de groupe'],
                ['role-play', 'Role play', 'Jeu de rôle'],
                ['simulation', 'Simulation', 'Simulation'],
                ['project', 'Project', 'Projet'],
            ]],
        ],
        'resource' => [
            ['projector', 'Projector', 'Projecteur', []],
            ['whiteboard', 'Whiteboard', 'Tableau blanc', []],
            ['flipchart', 'Flipchart', 'Tableau à feuilles', []],
            ['computer-room', 'Computer room', 'Laboratoire informatique', []],
        ],
    ],
];
