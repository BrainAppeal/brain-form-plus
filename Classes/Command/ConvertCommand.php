<?php

declare(strict_types=1);

namespace BrainAppeal\FormStorage\Command;

use BrainAppeal\FormStorage\Repository\StructureRepository;
use BrainAppeal\FormStorage\Service\FormStructureCache;
use BrainAppeal\FormStorage\Service\StorageSettings;
use BrainAppeal\FormStorage\Service\StructureReader;
use BrainAppeal\FormStorage\Service\StructureWriter;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Form\Domain\DTO\FormData;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Storage\JsonObjectKeyOrderPreserver;

/**
 * Converts form_definition records between the core JSON blob and the structured storage.
 */
final class ConvertCommand extends Command
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FormDefinitionRepository $formDefinitionRepository,
        private readonly StructureRepository $structureRepository,
        private readonly StructureReader $reader,
        private readonly StructureWriter $writer,
        private readonly StorageSettings $settings,
        private readonly FormStructureCache $cache,
        private readonly JsonObjectKeyOrderPreserver $jsonObjectKeyOrderPreserver,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp('Without --to-json every form_definition record whose definition still lives in the JSON column is converted to structured records. With --to-json the structured records are written back into the JSON column and removed (e.g. before uninstalling this extension). With --resave the structured records of every form are read and written again, which moves values into columns added later (e.g. mandatory, css_class, autocomplete_*).')
            ->addOption('uid', 'u', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Only convert these form_definition uids')
            ->addOption('to-json', null, InputOption::VALUE_NONE, 'Reverse direction: structured records => JSON column')
            ->addOption('resave', null, InputOption::VALUE_NONE, 'Normalize existing structured records (read and write them again)')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would be converted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        Bootstrap::initializeBackendAuthentication();
        $request = new ServerRequest('https://localhost/', 'GET');
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $uids = array_values(array_filter(array_map('intval', (array)$input->getOption('uid'))));
        $toJson = (bool)$input->getOption('to-json');
        $resave = (bool)$input->getOption('resave');
        $dryRun = (bool)$input->getOption('dry-run');
        if ($toJson && $resave) {
            $io->error('--to-json and --resave exclude each other.');
            return Command::INVALID;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(FormDefinitionRepository::TABLE_NAME);
        $queryBuilder->select('uid', 'identifier', 'label', 'configuration')->from(FormDefinitionRepository::TABLE_NAME)->orderBy('uid');
        if ($uids !== []) {
            $queryBuilder->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)));
        }
        $rows = $queryBuilder->executeQuery()->fetchAllAssociative();

        $converted = 0;
        $skipped = 0;
        $errors = 0;
        foreach ($rows as $row) {
            $uid = (int)$row['uid'];
            $hasStructure = $this->structureRepository->hasStructure($uid);
            try {
                if ($resave) {
                    if (!$hasStructure) {
                        $skipped++;
                        continue;
                    }
                    $definition = $this->reader->build($uid);
                    $io->writeln(sprintf(' %s #%d %s => structured (normalized)', $dryRun ? '○' : '✓', $uid, $row['identifier']));
                    if (!$dryRun && $definition !== null) {
                        $this->writer->write($uid, $definition, $this->settings->resolveStoragePid($uid));
                        $this->cache->flushForm($uid);
                    }
                    $converted++;
                    continue;
                }
                if ($toJson) {
                    if (!$hasStructure) {
                        $skipped++;
                        continue;
                    }
                    $definition = $this->reader->build($uid);
                    $io->writeln(sprintf(' %s #%d %s => JSON', $dryRun ? '○' : '✓', $uid, $row['identifier']));
                    if (!$dryRun && $definition !== null) {
                        if (!$this->formDefinitionRepository->update($uid, FormData::fromArray($definition))) {
                            throw new \RuntimeException('form_definition could not be updated');
                        }
                        $this->writer->deleteForm($uid);
                        $this->cache->flushForm($uid);
                    }
                    $converted++;
                    continue;
                }

                if ($hasStructure) {
                    $skipped++;
                    continue;
                }
                $definition = json_decode((string)$row['configuration'], true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($definition)) {
                    throw new \RuntimeException('invalid JSON');
                }
                $definition = $this->jsonObjectKeyOrderPreserver->restore($definition);
                $definition['identifier'] = (string)$row['identifier'];
                $definition['label'] = (string)($definition['label'] ?? $row['label']);
                $io->writeln(sprintf(' %s #%d %s => structured (%d top level elements, %d finishers)', $dryRun ? '○' : '✓', $uid, $row['identifier'], count($definition['renderables'] ?? []), count($definition['finishers'] ?? [])));
                if (!$dryRun) {
                    $this->writer->write($uid, $definition, $this->settings->resolveStoragePid($uid));
                    $formData = FormData::fromArray($definition);
                    $head = new FormData($formData->identifier, $formData->type, $formData->name, $formData->prototypeName, [], [], [], []);
                    if (!$this->formDefinitionRepository->update($uid, $head)) {
                        throw new \RuntimeException('form_definition could not be updated');
                    }
                    $this->cache->flushForm($uid);
                }
                $converted++;
            } catch (\Throwable $exception) {
                $errors++;
                $io->error(sprintf('#%d %s: %s', $uid, $row['identifier'], $exception->getMessage()));
            }
        }

        $summary = sprintf('%d converted, %d skipped (%s), %d errors.', $converted, $skipped, $resave ? 'no structured records' : 'already in target format', $errors);
        if ($errors > 0) {
            $io->warning($summary);
            return Command::FAILURE;
        }
        $io->success($summary);
        return Command::SUCCESS;
    }
}
