<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Unit\Domain\Service;

use In2code\In2mcp\Domain\Service\TextExcerptService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TextExcerptServiceTest extends UnitTestCase
{
    public static function excerptDataProvider(): array
    {
        return [
            'plain text' => ['Opening hours', ['hours'], 'Opening hours'],
            'markup and entities are removed' => ['<p>M&uuml;nchen</p><p>Nord</p>', ['MÜNCHEN'], 'München Nord'],
            'match in the markup' => ['<a href="t3://page?uid=3">x</a>', ['uid=3'], '<a href="t3://page?uid=3">x</a>'],
            'one of the words is enough' => ['Opening hours', ['missing', 'hours'], 'Opening hours'],
            'no match' => ['Opening hours', ['missing'], null],
            'empty text' => ['', ['missing'], null],
        ];
    }

    /**
     * @param list<string> $words
     */
    #[Test]
    #[DataProvider('excerptDataProvider')]
    public function getExcerptReturnsTheTextOfTheMatch(string $content, array $words, ?string $expected): void
    {
        self::assertSame($expected, (new TextExcerptService())->getExcerpt($content, $words));
    }

    #[Test]
    public function getExcerptCutsALongText(): void
    {
        $content = str_repeat('a', 500) . ' needle ' . str_repeat('b', 500);

        $excerpt = (string)(new TextExcerptService())->getExcerpt($content, ['needle']);

        self::assertStringContainsString('needle', $excerpt);
        self::assertStringStartsWith('…', $excerpt);
        self::assertStringEndsWith('…', $excerpt);
        self::assertLessThanOrEqual(202, mb_strlen($excerpt));
    }
}
