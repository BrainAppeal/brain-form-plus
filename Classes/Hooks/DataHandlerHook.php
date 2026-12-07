<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Hooks;

use BrainAppeal\FormPlus\Repository\StructureRepository;
use BrainAppeal\FormPlus\Service\FormStructureCache;
use BrainAppeal\FormPlus\Service\JsonMirror;
use BrainAppeal\FormPlus\Service\StructureWriter;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/**
 * - Removes the structured rows when a form_definition record is deleted (form manager, list module).
 * - Flushes the compiled form cache whenever structured rows change (e.g. translations edited in the list module).
 * - Mirrors the structured rows of the affected forms into form_definition.configuration once per
 *   DataHandler run (after all datamap / cmdmap operations), so that the JSON column stays complete.
 */
final class DataHandlerHook
{
    /**
     * Form uids to mirror, keyed by DataHandler instance (the hook object is shared between nested runs)
     *
     * @var array<int, array<int, true>>
     */
    private array $pending = [];

    public function __construct(
        private readonly StructureWriter $writer,
        private readonly FormStructureCache $cache,
        private readonly JsonMirror $mirror,
    ) {}

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function processDatamap_afterDatabaseOperations(string $status, string $table, int|string $id, array $fieldArray, DataHandler $dataHandler): void
    {
        if (!in_array($table, StructureRepository::TABLES, true)) {
            return;
        }
        $this->cache->flushAll();
        $uid = $status === 'new' ? ($dataHandler->substNEWwithIDs[$id] ?? null) : $id;
        if ($uid !== null) {
            $this->collect($dataHandler, $table, (int)$uid);
        }
    }

    public function processDatamap_afterAllOperations(DataHandler $dataHandler): void
    {
        $this->mirrorPending($dataHandler);
    }

    public function processCmdmap_postProcess(string $command, string $table, int|string $id, mixed $value, DataHandler $dataHandler): void
    {
        if ($table === 'form_definition' && $command === 'delete') {
            $this->writer->deleteForm((int)$id);
            $this->cache->flushForm((int)$id);
            return;
        }
        if (!in_array($table, StructureRepository::TABLES, true)) {
            return;
        }
        $this->cache->flushAll();
        $this->collect($dataHandler, $table, (int)$id);
    }

    public function processCmdmap_afterFinish(DataHandler $dataHandler): void
    {
        $this->mirrorPending($dataHandler);
    }

    private function collect(DataHandler $dataHandler, string $table, int $uid): void
    {
        $formUid = $this->mirror->resolveFormUid($table, $uid);
        if ($formUid !== null) {
            $this->pending[spl_object_id($dataHandler)][$formUid] = true;
        }
    }

    private function mirrorPending(DataHandler $dataHandler): void
    {
        $key = spl_object_id($dataHandler);
        $formUids = array_keys($this->pending[$key] ?? []);
        unset($this->pending[$key]);
        foreach ($formUids as $formUid) {
            try {
                $this->mirror->mirror($formUid);
            } catch (\Throwable $exception) {
                $dataHandler->log(StructureRepository::TABLES[0], $formUid, 2, null, 1, 'form_definition JSON could not be updated: ' . $exception->getMessage());
            }
        }
    }
}
