<?php
declare(strict_types=1);

namespace App\Model\Table;

/**
 * Key/value settings set by administrators (values are JSON).
 */
class SettingsTable extends AppTable
{
    /**
     * @param array<string, mixed> $config Configuration
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->getBehavior('Audit')->setConfig('secret', ['value']);
    }

    /**
     * @param string $key Setting key
     * @param mixed $default Default
     * @return mixed
     */
    public function getValue(string $key, mixed $default = null): mixed
    {
        $row = $this->find()->select(['value'])->where(['key' => $key])->first();
        if ($row === null || $row->get('value') === null) {
            return $default;
        }

        return json_decode((string)$row->get('value'), true);
    }

    /**
     * @param string $key Setting key
     * @param mixed $value JSON-serializable value
     * @return void
     */
    public function setValue(string $key, mixed $value): void
    {
        $row = $this->find()->where(['key' => $key])->first() ?? $this->newEntity(['key' => $key], ['accessibleFields' => ['key' => true]]);
        $row->set('value', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ['guard' => false]);
        $this->saveOrFail($row);
    }
}
