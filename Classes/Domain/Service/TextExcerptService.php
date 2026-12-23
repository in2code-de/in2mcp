<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

class TextExcerptService
{
    private const LENGTH = 200;
    private const LENGTH_BEFORE_MATCH = 60;
    private const ELLIPSIS = '…';

    /**
     * The text around the first word that is found, null when the text contains none of the words
     *
     * @param list<string> $words
     */
    public function getExcerpt(string $content, array $words): ?string
    {
        $text = $this->getPlainText($content);
        $position = $this->findFirstPosition($text, $words);
        if ($position === null) {
            // The match is inside of the markup, for example in the target of a link
            $text = $this->normalizeWhitespace($content);
            $position = $this->findFirstPosition($text, $words);
        }
        return $position === null ? null : $this->cut($text, $position);
    }

    private function getPlainText(string $content): string
    {
        // A space in front of every tag keeps the words of neighbouring elements apart
        $text = strip_tags(str_replace('<', ' <', $content));
        return $this->normalizeWhitespace(html_entity_decode($text, ENT_QUOTES | ENT_HTML5));
    }

    private function normalizeWhitespace(string $text): string
    {
        return trim((string)preg_replace('~\s+~u', ' ', $text));
    }

    /**
     * @param list<string> $words
     */
    private function findFirstPosition(string $text, array $words): ?int
    {
        $positions = array_filter(
            array_map(static fn (string $word): int|false => mb_stripos($text, $word), $words),
            static fn (int|false $position): bool => $position !== false
        );
        return $positions === [] ? null : min($positions);
    }

    private function cut(string $text, int $position): string
    {
        $start = max(0, $position - self::LENGTH_BEFORE_MATCH);
        $excerpt = trim(mb_substr($text, $start, self::LENGTH));
        $isCutAtTheEnd = $start + self::LENGTH < mb_strlen($text);
        return ($start > 0 ? self::ELLIPSIS : '') . $excerpt . ($isCutAtTheEnd ? self::ELLIPSIS : '');
    }
}
