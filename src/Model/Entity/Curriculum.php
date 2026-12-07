<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * @property int $competency_table_id
 * @property \App\Model\Entity\CompetencyTable|null $competency_table
 * @property list<\App\Model\Entity\CurriculumItem> $curriculum_items
 * @see \App\Model\Table\CurriculaTable
 */
class Curriculum extends Document
{
}
