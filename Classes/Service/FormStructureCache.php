<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Persistent cache for compiled form definition arrays (per form and language chain).
 */
final readonly class FormStructureCache
{
    public function __construct(
        private FrontendInterface $cache,
    ) {}

    /**
     * @param list<int> $languageChain
     * @return array<string, mixed>|null
     */
    public function get(int $formUid, array $languageChain): ?array
    {
        $value = $this->cache->get($this->identifier($formUid, $languageChain));
        return is_array($value) ? $value : null;
    }

    /**
     * @param list<int> $languageChain
     * @param array<string, mixed> $definition
     */
    public function set(int $formUid, array $languageChain, array $definition): void
    {
        $this->cache->set($this->identifier($formUid, $languageChain), $definition, [$this->tag($formUid)]);
    }

    public function flushForm(int $formUid): void
    {
        $this->cache->flushByTag($this->tag($formUid));
    }

    public function flushAll(): void
    {
        $this->cache->flush();
    }

    /**
     * @param list<int> $languageChain
     */
    private function identifier(int $formUid, array $languageChain): string
    {
        return 'form_' . $formUid . '_lang_' . ($languageChain === [] ? '0' : implode('_', $languageChain));
    }

    private function tag(int $formUid): string
    {
        return 'form_' . $formUid;
    }
}
