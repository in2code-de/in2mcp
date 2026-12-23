<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RecordToolsTest extends AbstractFunctionalTestCase
{
    private const PASSWORD_FIELD = 'tx_in2mcpfixture_secret';

    protected array $testExtensionsToLoad = [
        'in2code/in2mcp',
        __DIR__ . '/../../../../Fixtures/Extensions/in2mcp_fixture',
    ];

    public static function invisibleMatchesDataProvider(): array
    {
        return [
            'every page and language' => [[]],
            'one page' => [['pid' => 2]],
        ];
    }

    /**
     * @param array<string, mixed> $scope
     */
    #[Test]
    #[DataProvider('invisibleMatchesDataProvider')]
    public function nextOffsetOfFindRecordsDoesNotCountRecordsTheEditorMayNotSee(array $scope): void
    {
        $this->createMatchesTheEditorMayNotSee();
        $this->loginAs(self::EDITOR);
        $filters = ['header' => ['contains' => 'needle']];
        $arguments = ['table' => 'tt_content', 'filters' => $filters, 'limit' => 1] + $scope;

        $first = $this->callTool('find_records', $arguments);
        $second = $this->callTool('find_records', $arguments + ['offset' => 1]);
        $third = $this->callTool('find_records', $arguments + ['offset' => 2]);

        self::assertSame([110], array_map('intval', array_column($first['records'], 'uid')));
        self::assertSame(1, $first['nextOffset']);
        self::assertSame([130], array_map('intval', array_column($second['records'], 'uid')));
        self::assertContains($second['nextOffset'], [null, 2]);
        self::assertSame([], $third['records']);
        self::assertNull($third['nextOffset']);
    }

    #[Test]
    public function findRecordsTellsNothingAboutALanguageOrPageTheEditorMayNotSee(): void
    {
        $this->createMatchesTheEditorMayNotSee();
        $this->loginAs(self::EDITOR);

        $translations = $this->callTool('find_records', ['table' => 'tt_content', 'languageId' => 1, 'limit' => 1]);
        $page = $this->callTool('find_records', ['table' => 'pages', 'filters' => ['uid' => 6], 'limit' => 1]);
        $subpages = $this->callTool('find_records', ['table' => 'pages', 'pid' => 1, 'limit' => 2, 'offset' => 2]);

        foreach ([$translations, $page, $subpages] as $result) {
            self::assertSame([], $result['records']);
            self::assertNull($result['nextOffset']);
        }
    }

    #[Test]
    public function getRecordReturnsARecordOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1]);

        self::assertSame('First element', $result['record']['header']);
    }

    #[Test]
    public function getRecordReadsTheTranslationOfAPage(): void
    {
        $this->loginAs(self::ADMIN);
        $translation = $this->callTool('localize_record', ['table' => 'pages', 'uid' => 2, 'languageId' => 1]);
        $translationUid = (int)$translation['record']['uid'];

        $record = $this->callTool('get_record', ['table' => 'pages', 'uid' => $translationUid]);
        $found = $this->callTool('find_records', ['table' => 'pages', 'filters' => ['uid' => $translationUid]]);

        self::assertSame(2, (int)$record['record']['l10n_parent']);
        self::assertSame(1, (int)$record['record']['sys_language_uid']);
        self::assertSame($translationUid, (int)$found['records'][0]['uid']);
    }

    #[Test]
    public function returnFieldsNeverReturnAPasswordField(): void
    {
        $this->loginAs(self::ADMIN);
        $this->writeSecret(1, 'very secret');

        $result = $this->callTool(
            'get_record',
            ['table' => 'tt_content', 'uid' => 1, 'returnFields' => [self::PASSWORD_FIELD, 'header']]
        );

        self::assertSame(['uid', 'pid', 'header'], array_keys($result['record']));
    }

    #[Test]
    public function getRecordRefusesAnUnknownReturnField(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1, 'returnFields' => ['no_such_field']]);
    }

    #[Test]
    public function getRecordRefusesARecordOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 3]);
    }

    #[Test]
    public function getRecordRefusesATableTheEditorMayNotRead(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'sys_category', 'uid' => 1]);
    }

    #[Test]
    public function getRecordRefusesADeniedTableEvenForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'be_users', 'uid' => 1]);
    }

    #[Test]
    public function getRecordRefusesAConfiguredDeniedTableEvenForAnAdministrator(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_cont*';
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(1795509483);
        $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1]);
    }

    #[Test]
    public function findRecordsRefusesAConfiguredDeniedTable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_content';
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(1795509483);
        $this->callTool('find_records', ['table' => 'tt_content', 'pid' => 2]);
    }

    #[Test]
    public function createRecordRefusesAConfiguredDeniedTable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_content';
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(1795509483);
        $this->callTool('create_record', ['table' => 'tt_content', 'pid' => 2, 'fields' => ['header' => 'x']]);
    }

    #[Test]
    public function getRecordNeverReturnsAPasswordField(): void
    {
        $this->loginAs(self::ADMIN);
        $this->writeSecret(1, 'very secret');

        $result = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1]);

        self::assertSame('First element', $result['record']['header']);
        self::assertArrayNotHasKey(self::PASSWORD_FIELD, $result['record']);
    }

    #[Test]
    public function findRecordsNeverReturnsAPasswordField(): void
    {
        $this->loginAs(self::ADMIN);
        $this->writeSecret(1, 'very secret');

        $records = $this->callTool('find_records', ['table' => 'tt_content'])['records'];

        self::assertNotSame([], $records);
        foreach ($records as $record) {
            self::assertArrayNotHasKey(self::PASSWORD_FIELD, $record);
        }
    }

    #[Test]
    public function findRecordsRefusesAPasswordFieldAsFilter(): void
    {
        $this->loginAs(self::ADMIN);
        $this->writeSecret(1, 'very secret');

        $this->expectException(ClientFacingException::class);
        $this->callTool('find_records', ['table' => 'tt_content', 'filters' => [self::PASSWORD_FIELD => 'x']]);
    }

    #[Test]
    public function findRecordsReturnsOnlyRecordsOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('find_records', ['table' => 'tt_content']);

        self::assertSame([1, 2], array_map('intval', array_column($result['records'], 'uid')));
    }

    #[Test]
    public function findRecordsPagesThroughEveryRecordWithNextOffset(): void
    {
        $this->loginAs(self::ADMIN);
        self::assertSame([1, 2, 3], $this->findAllUidsPageByPage('tt_content'));

        $this->loginAs(self::EDITOR);
        self::assertSame([1, 2], $this->findAllUidsPageByPage('tt_content'));
    }

    #[Test]
    public function findRecordsReportsTheLimitItApplies(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('find_records', ['table' => 'tt_content', 'limit' => 5000]);

        self::assertSame(500, $result['limit']);
        self::assertNull($result['nextOffset']);
    }

    #[Test]
    public function readingToolsReturnOnlyTheRequestedFields(): void
    {
        $this->loginAs(self::EDITOR);

        $found = $this->callTool('find_records', ['table' => 'tt_content', 'returnFields' => ['header']]);
        $record = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1, 'returnFields' => ['header']]);
        $page = $this->callTool('get_page', ['pageUid' => 2, 'contentFields' => ['header']]);

        self::assertSame(['uid', 'pid', 'header'], array_keys($found['records'][0]));
        self::assertSame(['uid', 'pid', 'header'], array_keys($record['record']));
        self::assertSame(['uid', 'pid', 'header'], array_keys($page['content']['colPos_0'][0]));
        self::assertArrayHasKey('title', $page['page']);
    }

    #[Test]
    public function updatingToolsReturnOnlyTheRequestedFields(): void
    {
        $this->loginAs(self::EDITOR);
        $fields = ['fields' => ['header' => 'Changed'], 'returnFields' => ['header']];

        $record = $this->callTool('update_record', ['table' => 'tt_content', 'uid' => 1, ...$fields]);
        $content = $this->callTool('update_content_element', ['contentUid' => 2, ...$fields]);
        $page = $this->callTool(
            'update_page',
            ['pageUid' => 2, 'fields' => ['title' => 'Changed'], 'returnFields' => ['title']]
        );

        self::assertSame(['uid' => 1, 'pid' => 2, 'header' => 'Changed'], $this->toInts($record['record']));
        self::assertSame(['uid' => 2, 'pid' => 2, 'header' => 'Changed'], $this->toInts($content['contentElement']));
        self::assertSame(['uid' => 2, 'pid' => 1, 'title' => 'Changed'], $this->toInts($page['page']));
    }

    #[Test]
    public function updateRecordRefusesAnUnknownReturnFieldBeforeWriting(): void
    {
        $this->loginAs(self::ADMIN);

        try {
            $this->callTool(
                'update_record',
                ['table' => 'tt_content', 'uid' => 1, 'fields' => ['header' => 'Changed'], 'returnFields' => ['x']]
            );
            self::fail('An unknown return field has to be refused');
        } catch (ClientFacingException) {
            $record = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 1])['record'];
            self::assertSame('First element', $record['header']);
        }
    }

    #[Test]
    public function findRecordsFiltersByField(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool(
            'find_records',
            ['table' => 'tt_content', 'filters' => ['header' => 'Second element']]
        );

        self::assertSame([2], array_map('intval', array_column($result['records'], 'uid')));
    }

    #[Test]
    public function findRecordsWithAListMatchesAnyOfItsValues(): void
    {
        $this->loginAs(self::ADMIN);
        $numbers = $this->callTool('find_records', ['table' => 'tt_content', 'filters' => ['uid' => [1, 3]]]);
        $texts = $this->callTool(
            'find_records',
            ['table' => 'tt_content', 'filters' => ['header' => ['First element', 'Second element']]]
        );
        $this->loginAs(self::EDITOR);
        $mounted = $this->callTool('find_records', ['table' => 'tt_content', 'filters' => ['uid' => [1, 3]]]);

        self::assertSame([1, 3], $this->getSortedUids($numbers['records']));
        self::assertSame([1, 2], $this->getSortedUids($texts['records']));
        self::assertSame([1], $this->getSortedUids($mounted['records']));
    }

    #[Test]
    public function findRecordsWithContainsMatchesAPartOfTheField(): void
    {
        $this->loginAs(self::ADMIN);
        $text = $this->callTool(
            'find_records',
            ['table' => 'tt_content', 'filters' => ['bodytext' => ['contains' => 'Sec']]]
        );
        $wildcard = $this->callTool(
            'find_records',
            ['table' => 'tt_content', 'filters' => ['bodytext' => ['contains' => '%']]]
        );
        $this->loginAs(self::EDITOR);
        $mounted = $this->callTool(
            'find_records',
            ['table' => 'tt_content', 'filters' => ['header' => ['contains' => ' element']]]
        );

        self::assertSame([2], $this->getSortedUids($text['records']));
        self::assertSame([], $wildcard['records']);
        self::assertSame([1, 2], $this->getSortedUids($mounted['records']));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidFilterListDataProvider(): array
    {
        return [
            'empty list' => [[]],
            'object' => [['uid' => 1]],
            'nested list' => [[[1, 2]]],
            'null in list' => [[1, null]],
            'unknown operator' => [['startsWith' => 'First']],
            'contains with a second key' => [['contains' => 'First', 'other' => 1]],
            'contains without text' => [['contains' => '']],
            'contains with a list' => [['contains' => ['First']]],
            'too many values' => [range(1, 1001)],
        ];
    }

    #[Test]
    #[DataProvider('invalidFilterListDataProvider')]
    public function findRecordsRefusesAnInvalidList(mixed $value): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('find_records', ['table' => 'tt_content', 'filters' => ['uid' => $value]]);
    }

    #[Test]
    public function findRecordsWithNullFindsEmptyFields(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('find_records', ['table' => 'pages', 'filters' => ['nav_title' => null]]);

        self::assertSame([1, 2, 4, 5], $this->getSortedUids($result['records']));
    }

    #[Test]
    public function findRecordsWithNullFindsEmptyNumbers(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('find_records', ['table' => 'pages', 'filters' => ['media' => null]]);

        self::assertNotContains(2, $this->getSortedUids($result['records']));
        self::assertContains(3, $this->getSortedUids($result['records']));
    }

    #[Test]
    public function findRecordsWithNullRefusesAFieldWithoutAnEmptyValue(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('find_records', ['table' => 'tt_content', 'filters' => ['CType' => null]]);
    }

    #[Test]
    public function findRecordsRefusesAPageOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('find_records', ['table' => 'tt_content', 'pid' => 4]);
    }

    #[Test]
    public function createRecordAppendsAContentElement(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool(
            'create_record',
            ['table' => 'tt_content', 'pid' => 2, 'fields' => ['CType' => 'text', 'header' => 'Created']]
        );

        self::assertSame(2, (int)$result['record']['pid']);
        self::assertSame('Created', $result['record']['header']);
    }

    #[Test]
    public function createRecordRefusesATableTheEditorMayNotModify(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('create_record', ['table' => 'sys_category', 'pid' => 2, 'fields' => ['title' => 'x']]);
    }

    #[Test]
    public function createRecordRefusesABackendUserEvenForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool(
            'create_record',
            ['table' => 'be_users', 'pid' => 0, 'fields' => ['username' => 'intruder', 'admin' => 1]]
        );
    }

    #[Test]
    public function updateRecordWritesAField(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool(
            'update_record',
            ['table' => 'tt_content', 'uid' => 2, 'fields' => ['header' => 'Updated']]
        );

        self::assertSame('Updated', $result['record']['header']);
    }

    #[Test]
    public function updateRecordRefusesTheSortingField(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('update_record', ['table' => 'tt_content', 'uid' => 2, 'fields' => ['sorting' => 1]]);
    }

    #[Test]
    public function deleteRecordRemovesTheRecord(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);

        self::assertTrue($result['deleted']);
        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 2]);
    }

    #[Test]
    public function deleteRecordRefusesARecordOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 3]);
    }

    #[Test]
    public function moveRecordPutsAnElementBehindAnother(): void
    {
        $this->loginAs(self::EDITOR);

        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 1, 'afterRecordUid' => 2]);

        $result = $this->callTool('get_page', ['pageUid' => 2]);
        self::assertSame([2, 1], array_map('intval', array_column($result['content']['colPos_0'], 'uid')));
    }

    #[Test]
    public function moveRecordIntoAnotherPageAndColumn(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool(
            'move_record',
            ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 3, 'colPos' => 2]
        );

        self::assertSame(3, (int)$result['record']['pid']);
        self::assertSame(2, (int)$result['record']['colPos']);
    }

    #[Test]
    public function moveRecordAppendsAtTheEndOfTheTargetColumn(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 3]);

        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 2, 'intoPageUid' => 3]);

        $result = $this->callTool('get_page', ['pageUid' => 3]);
        self::assertSame([1, 2], array_map('intval', array_column($result['content']['colPos_0'], 'uid')));
    }

    #[Test]
    public function moveRecordKeepsTheLastElementAtTheEndOfItsColumn(): void
    {
        $this->loginAs(self::EDITOR);

        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 2, 'intoPageUid' => 2]);

        $result = $this->callTool('get_page', ['pageUid' => 2]);
        self::assertSame([1, 2], array_map('intval', array_column($result['content']['colPos_0'], 'uid')));
    }

    #[Test]
    public function moveRecordKeepsTheLastPageAtTheEndOfItsParent(): void
    {
        $this->loginAs(self::ADMIN);

        $this->callTool('move_record', ['table' => 'pages', 'uid' => 5, 'intoPageUid' => 1]);

        $result = $this->callTool('find_records', ['table' => 'pages', 'pid' => 1]);
        self::assertSame([2, 3, 5], array_map('intval', array_column($result['records'], 'uid')));
    }

    #[Test]
    public function moveRecordRefusesATargetOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 4]);
    }

    #[Test]
    public function moveRecordRequiresExactlyOneTarget(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('move_record', ['table' => 'tt_content', 'uid' => 1]);
    }

    #[Test]
    public function localizeRecordCreatesATranslationForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('localize_record', ['table' => 'pages', 'uid' => 2, 'languageId' => 1]);

        $result = $this->callTool('localize_record', ['table' => 'tt_content', 'uid' => 1, 'languageId' => 1]);

        self::assertSame(1, (int)$result['record']['sys_language_uid']);
        self::assertSame(1, (int)$result['record']['l18n_parent']);
    }

    #[Test]
    public function localizeRecordCopiesARecordIntoALanguageInFreeMode(): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('localize_record', ['table' => 'pages', 'uid' => 2, 'languageId' => 1]);

        $result = $this->callTool(
            'localize_record',
            ['table' => 'tt_content', 'uid' => 1, 'languageId' => 1, 'mode' => 'free']
        );
        $page = $this->callTool('get_page', ['pageUid' => 2, 'languageId' => 1]);

        self::assertSame('free', $result['mode']);
        self::assertSame(1, (int)$result['record']['sys_language_uid']);
        self::assertSame(0, (int)($result['record']['l18n_parent'] ?? 0));
        self::assertSame('free', $page['translationMode']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function refusedTranslationModeDataProvider(): array
    {
        return [
            'page in free mode' => ['pages', 'free'],
            'unknown mode' => ['tt_content', 'mixed'],
        ];
    }

    #[Test]
    #[DataProvider('refusedTranslationModeDataProvider')]
    public function localizeRecordRefusesAModeThatDoesNotFit(string $table, string $mode): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(1764081000);
        $this->callTool('localize_record', ['table' => $table, 'uid' => 2, 'languageId' => 1, 'mode' => $mode]);
    }

    #[Test]
    public function localizeRecordRefusesALanguageTheEditorMayNotAccess(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('localize_record', ['table' => 'tt_content', 'uid' => 1, 'languageId' => 1]);
    }

    #[Test]
    public function localizeRecordRefusesTheDefaultLanguage(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('localize_record', ['table' => 'tt_content', 'uid' => 1, 'languageId' => 0]);
    }

    private function writeSecret(int $contentUid, string $secret): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')
            ->update('tt_content', [self::PASSWORD_FIELD => $secret], ['uid' => $contentUid]);
    }

    /**
     * @return list<int>
     */
    private function findAllUidsPageByPage(string $table): array
    {
        $uids = [];
        $offset = 0;
        $calls = 0;
        do {
            $result = $this->callTool('find_records', ['table' => $table, 'limit' => 1, 'offset' => $offset]);
            $uids = [...$uids, ...array_map('intval', array_column($result['records'], 'uid'))];
            $offset = $result['nextOffset'];
            $calls++;
        } while ($offset !== null && $calls < 10);
        sort($uids);
        return $uids;
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function toInts(array $record): array
    {
        return array_map(static fn (mixed $value): mixed => is_numeric($value) ? (int)$value : $value, $record);
    }

    /**
     * @param list<array<string, mixed>> $records
     * @return list<int>
     */
    private function getSortedUids(array $records): array
    {
        $uids = array_map('intval', array_column($records, 'uid'));
        sort($uids);
        return $uids;
    }
}
