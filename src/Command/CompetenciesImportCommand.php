<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\Competencies\HierarchyImporter;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Import a competency hierarchy from a JSON or CSV file (see HierarchyImporter for the formats).
 *
 *     bin/cake competencies_import hierarchy.json [--dry-run]
 */
class CompetenciesImportCommand extends Command
{
    /**
     * @return string
     */
    public static function getDescription(): string
    {
        return 'Import a competency hierarchy from a JSON or CSV file, matching nodes by key.';
    }

    /**
     * @param \Cake\Console\ConsoleOptionParser $parser Parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(static::getDescription())
            ->addArgument('file', ['help' => 'A .json or .csv file.', 'required' => true])
            ->addOption('dry-run', ['help' => 'Check the file and report, without importing.', 'boolean' => true]);
    }

    /**
     * @param \Cake\Console\Arguments $args Arguments
     * @param \Cake\Console\ConsoleIo $io IO
     * @return int
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $file = (string)$args->getArgument('file');
        if (!is_file($file)) {
            $io->error("No such file: {$file}");

            return static::CODE_ERROR;
        }
        $importer = (new HierarchyImporter())->read((string)file_get_contents($file), str_ends_with(strtolower($file), '.csv') ? 'csv' : 'json');
        $result = $args->getOption('dry-run') ? $importer->plan() : $importer->apply('Imported from ' . basename($file));
        foreach ($result['errors'] as $error) {
            $io->err($error);
        }
        if ($result['errors']) {
            $io->error('Nothing was imported.');

            return static::CODE_ERROR;
        }
        $io->success(sprintf(
            '%s: %d to add, %d to update%s.',
            $args->getOption('dry-run') ? 'Checked' : 'Imported',
            $result['create'],
            $result['update'],
            $args->getOption('dry-run') ? '' : sprintf(', %d unchanged', $result['unchanged']),
        ));

        return static::CODE_SUCCESS;
    }
}
