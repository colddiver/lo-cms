<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Entity\Publication;
use Cake\Core\Configure;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;

/**
 * Generated manuals. The PDF is a file in the data directory (`publications/`); the row keeps who
 * generated it, when, and the bill of material. Official releases are kept for good; drafts can
 * be deleted, and go with their course.
 *
 * @property \Cake\ORM\Association\BelongsTo<\App\Model\Table\CoursesTable> $Courses
 * @property \Cake\ORM\Association\HasMany<\App\Model\Table\PublicationItemsTable> $PublicationItems
 * @method \App\Model\Entity\Publication newEmptyEntity()
 * @method \App\Model\Entity\Publication get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 */
class PublicationsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setEntityClass(Publication::class);
        $this->belongsTo('Courses');
        $this->hasMany('PublicationItems', [
            'sort' => ['PublicationItems.sort_order' => 'ASC'],
            'dependent' => true,
        ]);
    }

    /**
     * @return \Cake\Database\Schema\TableSchemaInterface
     */
    public function getSchema(): TableSchemaInterface
    {
        return parent::getSchema()->setColumnType('warnings', 'json');
    }

    /**
     * The file goes with the row.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Publication
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity): void
    {
        $path = self::path($entity);
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Publications of a course, newest first.
     *
     * @param int $courseId Course
     * @return list<\App\Model\Entity\Publication>
     */
    public function forCourse(int $courseId): array
    {
        /** @var list<\App\Model\Entity\Publication> */
        return $this->find()
            ->where(['course_id' => $courseId])
            ->orderByDesc('Publications.created')
            ->orderByDesc('Publications.id')
            ->all()
            ->toList();
    }

    /**
     * Whether a course has an official release (it is then retired rather than deleted).
     *
     * @param int $courseId Course
     * @return bool
     */
    public function hasOfficial(int $courseId): bool
    {
        return $this->exists(['course_id' => $courseId, 'release' => Publication::OFFICIAL]);
    }

    /**
     * @return string Directory, with a trailing separator
     */
    public static function directory(): string
    {
        return rtrim((string)Configure::read('LoCms.dataDir', DATA_DIR), DS) . DS . 'publications' . DS;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $publication Publication
     * @return string
     */
    public static function path(EntityInterface $publication): string
    {
        return self::directory() . basename((string)$publication->get('stored_name'));
    }
}
