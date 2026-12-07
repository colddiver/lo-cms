<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Query\SelectQuery;
use finfo;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Files attached to a document (a reference, learning object, learning activity or exam), stored
 * in the data directory under a random name and served after an access check on the document.
 * A document's text points to one with `attachment:<file name>`.
 *
 * The media type is read from the file, not trusted from the browser; only the types below are
 * accepted. SVG is not: a drawing can carry script.
 */
class AttachmentsTable extends AppTable
{
    public const SOURCES = [
        'ReferenceDocuments', 'LearningObjects', 'LearningActivities', 'Exams', 'Courses', 'Curricula', 'ExternalTrainings', 'StaffingProcesses',
    ];

    /**
     * Accepted media types, and whether a browser may show them in the page.
     *
     * @var array<string, bool>
     */
    public const TYPES = [
        'image/png' => true,
        'image/jpeg' => true,
        'image/gif' => true,
        'image/webp' => true,
        'application/pdf' => true,
        'text/plain' => false,
        'text/csv' => false,
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => false,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => false,
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => false,
        'application/vnd.oasis.opendocument.text' => false,
        'application/vnd.oasis.opendocument.spreadsheet' => false,
        'application/vnd.oasis.opendocument.presentation' => false,
        'application/zip' => false,
        'video/mp4' => false,
        'audio/mpeg' => false,
    ];

    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setDisplayField('filename');
    }

    /**
     * Attachments of one document, by file name.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function forDocument(string $source, int $id): SelectQuery
    {
        return $this->find()->where(['source' => $source, 'foreign_key' => $id])->orderByAsc('filename');
    }

    /**
     * Store an uploaded file for a document.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file Upload
     * @param string $source Table alias
     * @param int $id Document id
     * @param string|null $description Description (alternative text for an image)
     * @return \Cake\Datasource\EntityInterface The attachment, with errors when refused
     */
    public function store(UploadedFileInterface $file, string $source, int $id, ?string $description = null): EntityInterface
    {
        $entity = $this->newEmptyEntity();
        if (!in_array($source, self::SOURCES, true)) {
            throw new RuntimeException("Attachments are not kept for {$source}.");
        }
        if ($file->getError() !== UPLOAD_ERR_OK) {
            $entity->setError('file', __('The file did not arrive. Try again, or try a smaller file.'));

            return $entity;
        }
        $max = (int)Configure::read('LoCms.attachmentMaxBytes', 25 * 1024 * 1024);
        if ((int)$file->getSize() > $max) {
            $entity->setError('file', __('The file is larger than {0} MB.', intdiv($max, 1024 * 1024)));

            return $entity;
        }
        $content = (string)$file->getStream();
        $type = (string)(new finfo(FILEINFO_MIME_TYPE))->buffer($content);
        if (!isset(self::TYPES[$type])) {
            $entity->setError('file', __('Files of this type ({0}) cannot be attached.', $type));

            return $entity;
        }
        $stored = bin2hex(random_bytes(16));
        $directory = self::directory();
        if (!is_dir($directory)) {
            mkdir($directory, 0770, true);
        }
        file_put_contents($directory . $stored, $content);
        $entity = $this->patchEntity($entity, [
            'source' => $source,
            'foreign_key' => $id,
            'filename' => $this->uniqueName($source, $id, self::cleanName((string)$file->getClientFilename(), $type)),
            'stored_name' => $stored,
            'media_type' => $type,
            'size' => strlen($content),
            'description' => $description !== null && trim($description) !== '' ? mb_substr(trim($description), 0, 500) : null,
        ], ['accessibleFields' => ['*' => true]]);
        if (!$this->save($entity)) {
            if (is_file($directory . $stored)) {
                unlink($directory . $stored);
            }
        }

        return $entity;
    }

    /**
     * Remove the stored file with its record.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event Event
     * @param \Cake\Datasource\EntityInterface $entity Attachment
     * @return void
     */
    public function afterDelete(EventInterface $event, EntityInterface $entity): void
    {
        $path = self::directory() . basename((string)$entity->get('stored_name'));
        if (is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Delete every attachment of a document.
     *
     * @param string $source Table alias
     * @param int $id Document id
     * @return void
     */
    public function deleteFor(string $source, int $id): void
    {
        foreach ($this->forDocument($source, $id)->all() as $attachment) {
            $this->deleteOrFail($attachment);
        }
    }

    /**
     * @param \Cake\Datasource\EntityInterface $attachment Attachment
     * @return string
     */
    public static function path(EntityInterface $attachment): string
    {
        return self::directory() . basename((string)$attachment->get('stored_name'));
    }

    /**
     * @param \Cake\Datasource\EntityInterface $attachment Attachment
     * @return bool
     */
    public static function isImage(EntityInterface $attachment): bool
    {
        return str_starts_with((string)$attachment->get('media_type'), 'image/');
    }

    /**
     * @return string
     */
    public static function directory(): string
    {
        return rtrim((string)Configure::read('LoCms.dataDir', DATA_DIR), DS) . DS . 'attachments' . DS;
    }

    /**
     * A file name safe in a Markdown link and on any disk: letters, digits, dots, hyphens and
     * underscores, with an extension for the type.
     *
     * @param string $name Name given by the browser
     * @param string $type Media type
     * @return string
     */
    public static function cleanName(string $name, string $type): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $ascii = (string)(transliterator_transliterate('Any-Latin; Latin-ASCII', $name) ?: $name);
        $ascii = (string)preg_replace('/[^A-Za-z0-9._-]+/', '-', $ascii);
        $ascii = trim((string)preg_replace('/-+/', '-', $ascii), '-.');
        if ($ascii === '' || !str_contains($ascii, '.')) {
            $extensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
            $extension = $extensions[$type] ?? 'bin';
            $ascii = ($ascii ?: 'file') . '.' . $extension;
        }

        return mb_substr($ascii, -200);
    }

    /**
     * @param string $source Table alias
     * @param int $id Document id
     * @param string $name Clean name
     * @return string
     */
    private function uniqueName(string $source, int $id, string $name): string
    {
        $dot = strrpos($name, '.');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $extension = $dot === false ? '' : substr($name, $dot);
        $candidate = $name;
        $n = 2;
        while ($this->exists(['source' => $source, 'foreign_key' => $id, 'filename' => $candidate])) {
            $candidate = $base . '-' . $n++ . $extension;
        }

        return $candidate;
    }
}
