<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Determines which language overlay to apply when a form definition is loaded.
 * Only frontend requests get an overlay; the backend (form editor) always works on the default language.
 */
final readonly class LanguageResolver
{
    public function __construct(
        private Context $context,
    ) {}

    /**
     * @return list<int> Language uids to try in order (content language first, then fallbacks); empty = default language
     */
    public function resolveChain(?ServerRequestInterface $request): array
    {
        if ($request === null || !ApplicationType::fromRequest($request)->isFrontend()) {
            return [];
        }
        $chain = [];
        try {
            /** @var LanguageAspect $aspect */
            $aspect = $this->context->getAspect('language');
            $chain[] = $aspect->getContentId();
            foreach ($aspect->getFallbackChain() as $fallback) {
                if (is_int($fallback) || (is_string($fallback) && ctype_digit($fallback))) {
                    $chain[] = (int)$fallback;
                }
            }
        } catch (\Throwable) {
            // no language aspect, fall through
        }
        if ($chain === []) {
            $siteLanguage = $request->getAttribute('language');
            if ($siteLanguage instanceof SiteLanguage) {
                $chain[] = $siteLanguage->getLanguageId();
            }
        }
        return array_values(array_unique(array_filter($chain, static fn(int $uid): bool => $uid > 0)));
    }
}
