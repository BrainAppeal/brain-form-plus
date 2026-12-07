<?php

declare(strict_types=1);

/*
 * This file is part of the "brain_form_plus" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace BrainAppeal\FormPlus\Utility;

/**
 * Converts (rich text) HTML to plain text for the text part of mails: block elements and line
 * breaks become new lines, links with absolute URLs keep their URL, all other tags are removed.
 */
final class HtmlToText
{
    public static function convert(string $html): string
    {
        // <a href="https://example.org">text</a> => text (https://example.org)
        $text = (string)preg_replace_callback(
            '~<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)</a>~is',
            static function (array $matches): string {
                $url = html_entity_decode(trim($matches[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $label = html_entity_decode(trim(strip_tags($matches[3])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // only absolute URLs and mail addresses are useful in a text mail (not "t3://page?uid=1")
                if (preg_match('~^(https?://|mailto:)~i', $url) === 1) {
                    $url = (string)preg_replace('~^mailto:~i', '', $url);
                    $label = $label === '' || $label === $url ? $url : $label . ' (' . $url . ')';
                }
                return htmlspecialchars($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            },
            $html
        );
        $text = (string)preg_replace('~<br\s*/?>~i', "\n", $text);
        $text = (string)preg_replace('~<li\b[^>]*>~i', '- ', $text);
        $text = (string)preg_replace('~</(p|div|h[1-6]|ul|ol|table|blockquote)>~i', "\n\n", $text);
        $text = (string)preg_replace('~</(li|tr)>~i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = (string)preg_replace('~[ \t]+\n~', "\n", $text);
        $text = (string)preg_replace('~\n{3,}~', "\n\n", $text);
        return trim($text);
    }
}
