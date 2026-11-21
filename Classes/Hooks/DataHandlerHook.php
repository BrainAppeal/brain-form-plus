<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Hooks;

use BrainAppeal\FormStorage\Repository\StructureRepository;
use BrainAppeal\FormStorage\Service\FormStructureCache;
use BrainAppeal\FormStorage\Service\StructureWriter;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * - Removes the structured rows when a form_definition record is deleted (form manager, list module).
 * - Flushes the compiled form cache whenever structured rows change (e.g. translations edited in the list module).
 */
final readonly class DataHandlerHook
{
    public function __construct(
        private StructureWriter $writer,
        private FormStructureCache $cache,
    ) {}

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, int|string $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if (in_array($table, StructureRepository::TABLES, true)) {
            $this->cache->flushAll();
        }
    }

    public function processCmdmap_postProcess(string $command, string $table, int|string $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($table === 'form_definition' && $command === 'delete') {
            $this->writer->deleteForm((int)$id);
            $this->cache->flushForm((int)$id);
            return;
        }
        if (in_array($table, StructureRepository::TABLES, true)) {
            $this->cache->flushAll();
        }
    }
}
