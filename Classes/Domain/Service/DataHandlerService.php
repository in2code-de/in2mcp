<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Model\TranslationMode;
use In2code\In2mcp\Domain\Repository\ContentRepository;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Every write of this extension goes through the DataHandler, so all permission checks, hooks, references,
 * slug generation, versioning and the history of TYPO3 apply exactly as if an editor had done it in the backend.
 * A denied write therefore means that the authenticated backend user is not allowed to perform it.
 */
class DataHandlerService
{
    /**
     * Placeholder of a record that is created in the current DataHandler run. It must not contain an underscore:
     * relation fields are lists of "table_uid" pairs, so a placeholder with an underscore is torn apart when it
     * is used inside such a list, and the new record silently never gets connected.
     */
    public const NEW_RECORD_PLACEHOLDER = 'NEWin2mcp';

    private const FILE_REFERENCE_TABLE = 'sys_file_reference';

    /**
     * Fields of a file reference that describe the file and the record it belongs to. They are set by this
     * service or derived by the DataHandler, a value from a client would disconnect or misplace the reference.
     */
    private const FILE_REFERENCE_PROTECTED_FIELDS = [
        'uid',
        'pid',
        'uid_local',
        'table_local',
        'uid_foreign',
        'tablenames',
        'fieldname',
        'sorting_foreign',
        'sys_language_uid',
        'l10n_parent',
        'l10n_diffsource',
        't3ver_oid',
        't3ver_wsid',
        't3ver_state',
        't3ver_stage',
    ];
    private const CONTENT_TYPE_FIELD = 'CType';
    private const LOCALIZE_COMMAND = 'localize';
    private const COPY_TO_LANGUAGE_COMMAND = 'copyToLanguage';
    private const COPY_LEVELS_SETTING = 'copyLevels';
    private const COPY_TREE_PROPERTY = 'copyTree';
    // The upper limit the DataHandler applies to the copy levels
    private const MAXIMUM_COPY_LEVELS = 100;

    public function __construct(
        private readonly BackendUserService $backendUserService,
        private readonly TableAccessService $tableAccessService,
        private readonly TcaService $tcaService,
        private readonly InlineRelationService $inlineRelationService,
        private readonly ContentTypeService $contentTypeService,
        private readonly ContentRepository $contentRepository,
        private readonly TranslationFieldService $translationFieldService,
        private readonly FlexFormValueService $flexFormValueService,
        private readonly CopyAccessService $copyAccessService,
    ) {
    }

    /**
     * @return array<string, int> Map of the new record placeholders to the created uids
     * @throws DataHandlerException
     * @throws UserNotFoundException
     */
    public function process(array $dataMap, array $commandMap = []): array
    {
        return array_map('intval', $this->run($dataMap, $commandMap)->substNEWwithIDs);
    }

    /**
     * @throws DataHandlerException
     * @throws UserNotFoundException
     */
    private function run(array $dataMap, array $commandMap, int $copyLevels = 0): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($dataMap, $commandMap, $this->backendUserService->getBackendUser());
        // TYPO3 13 takes the depth of a page copy from this property, TYPO3 14 from the user setting
        if (property_exists($dataHandler, self::COPY_TREE_PROPERTY)) {
            $dataHandler->{self::COPY_TREE_PROPERTY} = $copyLevels;
        }

        if ($dataMap !== []) {
            $dataHandler->process_datamap();
        }
        if ($commandMap !== []) {
            $dataHandler->process_cmdmap();
        }

        if ($dataHandler->errorLog !== []) {
            throw new DataHandlerException(
                'TYPO3 refused the operation: ' . implode(' | ', $dataHandler->errorLog),
                1756800800
            );
        }

        return $dataHandler;
    }

    /**
     * Creates a single record and returns its uid
     *
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     * @throws ToolExecutionException
     */
    public function createRecord(string $table, int $pid, array $fields): int
    {
        $this->tableAccessService->assertWritable($table);
        $fields = $this->flexFormValueService->expandShortForm($table, $fields);
        $this->assertKnownFields($table, $fields);
        $this->assertWritableValues($table, $fields, 0);
        if ($table === ContentRepository::TABLE_NAME && isset($fields[self::CONTENT_TYPE_FIELD])) {
            $this->contentTypeService->assertAvailableContentType(
                (string)$fields[self::CONTENT_TYPE_FIELD],
                $this->getPageUidOfNewContent($pid)
            );
        }

        $fields['pid'] = $pid;
        $newIds = $this->process([$table => [self::NEW_RECORD_PLACEHOLDER => $fields]]);
        $uid = $newIds[self::NEW_RECORD_PLACEHOLDER] ?? 0;

        if ($uid === 0) {
            throw new DataHandlerException(
                'The record in "' . $table . '" was not created and TYPO3 reported no reason',
                1756800804
            );
        }

        return $uid;
    }

    /**
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     * @throws ToolExecutionException
     */
    public function updateRecord(string $table, int $uid, array $fields): void
    {
        $this->tableAccessService->assertWritable($table);
        $fields = $this->flexFormValueService->expandShortForm($table, $fields);
        $recordFields = $this->translationFieldService->withoutStateField($fields);
        $this->assertKnownFields($table, $recordFields);
        $this->assertPermittedFields($table, $recordFields);
        $this->assertWritableValues($table, $recordFields, $uid);

        if ($fields === []) {
            throw new ToolExecutionException('No fields to update were given', 1756800808);
        }
        $this->translationFieldService->assertWritable($table, $uid, $fields);

        if ($table === ContentRepository::TABLE_NAME && isset($fields[self::CONTENT_TYPE_FIELD])) {
            $this->assertContentTypeChangeAvailable($uid, (string)$fields[self::CONTENT_TYPE_FIELD]);
        }

        $this->process([$table => [$uid => $fields]]);
    }

    /**
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function deleteRecord(string $table, int $uid): void
    {
        $this->tableAccessService->assertWritable($table);
        $this->process([], [$table => [$uid => ['delete' => 1]]]);
    }

    /**
     * Restores soft deleted records like the recycler. The DataHandler restores a record only while its page
     * exists, so a page has to come before the records and subpages on it.
     *
     * @param array<string, list<int>> $records table => uids
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function restoreRecords(array $records): void
    {
        $commandMap = [];
        foreach ($records as $table => $uids) {
            $this->tableAccessService->assertWritable($table);
            $commandMap[$table] = array_fill_keys($uids, ['undelete' => 1]);
        }
        $this->process([], $commandMap);
    }

    /**
     * Moves workspace versions to another stage like the workspaces module. Whether the user may leave the
     * current stage and edit the records is checked by EXT:workspaces.
     *
     * @param list<array{table: string, liveUid: int, versionUid: int}> $versions
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function setStage(array $versions, int $stageId, string $comment): void
    {
        $commandMap = [];
        foreach ($versions as $version) {
            $this->tableAccessService->assertWritable($version['table']);
            $commandMap[$version['table']][$version['versionUid']]['version'] = [
                'action' => 'setStage',
                'stageId' => $stageId,
                'comment' => $comment,
            ];
        }
        $this->process([], $commandMap);
    }

    /**
     * Publishes workspace versions like the workspaces module. Publish access and the publish stage are checked
     * by EXT:workspaces.
     *
     * @param list<array{table: string, liveUid: int, versionUid: int}> $versions
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function publishVersions(array $versions): void
    {
        $commandMap = [];
        foreach ($versions as $version) {
            $this->tableAccessService->assertWritable($version['table']);
            $commandMap[$version['table']][$version['liveUid']]['version'] = [
                'action' => 'swap',
                'swapWith' => $version['versionUid'],
            ];
        }
        $this->process([], $commandMap);
    }

    /**
     * Moves a record. A negative target uid means "behind the record with this uid", a positive one means
     * "into the page with this uid".
     *
     * Fields given as $update are written by the move itself. This is how the backend moves a content element
     * into another column or into a container: the target only decides the position in the sorting, the column
     * and the container are ordinary fields that have to travel with the move.
     *
     * @param array<string, mixed> $update
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     * @throws ToolExecutionException
     */
    public function moveRecord(string $table, int $uid, int $target, array $update = []): void
    {
        $this->tableAccessService->assertWritable($table);

        if ($update === []) {
            $this->process([], [$table => [$uid => ['move' => $target]]]);
            return;
        }

        $this->assertKnownFields($table, $update);
        $this->process([], [$table => [$uid => ['move' => [
            'action' => 'paste',
            'target' => $target,
            'update' => $update,
        ]]]]);
    }

    /**
     * Copies a record like the "Copy" and "Paste" buttons of the backend. Like a move, a negative target means
     * "behind the record with this uid" and $update holds the fields the copy gets on top.
     *
     * @param array<string, mixed> $update
     * @return int Uid of the copy
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function copyRecord(
        string $table,
        int $uid,
        int $target,
        array $update = [],
        bool $withSubpages = false
    ): int {
        $this->tableAccessService->assertWritable($table);
        $this->assertKnownFields($table, $update);
        if ($table === PageRepository::TABLE_NAME) {
            $this->copyAccessService->assertPageCopyable($uid, $withSubpages);
        }

        $command = $update === []
            ? ['copy' => $target]
            : ['copy' => ['action' => 'paste', 'target' => $target, 'update' => $update]];
        $dataHandler = $this->runWithCopyLevels([$table => [$uid => $command]], $withSubpages);
        $copyUid = (int)($dataHandler->copyMappingArray_merged[$table][$uid] ?? 0);

        if ($copyUid === 0) {
            throw new DataHandlerException(
                'The record "' . $table . ':' . $uid . '" was not copied and TYPO3 reported no reason',
                1797500404
            );
        }

        return $copyUid;
    }

    /**
     * The DataHandler takes the depth of a page copy from a user setting (TYPO3 14) or a property (TYPO3 13), not
     * from the command. The setting is changed for this one run and restored afterwards.
     *
     * @throws DataHandlerException
     * @throws UserNotFoundException
     */
    private function runWithCopyLevels(array $commandMap, bool $withSubpages): DataHandler
    {
        $backendUser = $this->backendUserService->getBackendUser();
        $hasCopyLevels = array_key_exists(self::COPY_LEVELS_SETTING, $backendUser->uc);
        $copyLevels = $backendUser->uc[self::COPY_LEVELS_SETTING] ?? null;
        $copyLevelsOfThisRun = $withSubpages ? self::MAXIMUM_COPY_LEVELS : 0;
        $backendUser->uc[self::COPY_LEVELS_SETTING] = $copyLevelsOfThisRun;

        try {
            $dataHandler = $this->run([], $commandMap, $copyLevelsOfThisRun);
        } finally {
            if ($hasCopyLevels) {
                $backendUser->uc[self::COPY_LEVELS_SETTING] = $copyLevels;
            } else {
                unset($backendUser->uc[self::COPY_LEVELS_SETTING]);
            }
        }

        return $dataHandler;
    }

    /**
     * Creates a record as the child of an inline field of another record, which is what an editor does with the
     * "Create new" button inside such a field.
     *
     * The child and the list in the field of the parent are written in one DataHandler run. That is what keeps
     * the child counter of the parent correct - a child created on its own leaves the parent at zero, and a
     * parent whose counter says zero has no children as far as Extbase is concerned, however many records point
     * at it.
     *
     * @return int Uid of the created child
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function createChildRecord(
        string $parentTable,
        int $parentUid,
        string $parentField,
        int $pid,
        array $fields
    ): int {
        $relation = $this->tcaService->getInlineRelation($parentTable, $parentField);
        if ($relation === null) {
            throw new ToolExecutionException(
                'The field "' . $parentField . '" of "' . $parentTable . '" is no inline relation, so it holds'
                . ' no child records. Call "get_schema" with the table to see its fields.',
                1756801512
            );
        }

        if ($relation['foreignTable'] === self::FILE_REFERENCE_TABLE) {
            throw new ToolExecutionException(
                'The field "' . $parentField . '" of "' . $parentTable . '" holds file references. Use'
                . ' "add_file_reference" to put a file on it.',
                1756801514
            );
        }

        $this->tableAccessService->assertWritable($parentTable);
        $this->tableAccessService->assertWritable($relation['foreignTable']);
        $this->assertKnownFields($relation['foreignTable'], $fields);
        $this->assertWritableValues($relation['foreignTable'], $fields, 0);
        $this->translationFieldService->assertWritable($parentTable, $parentUid, [$parentField => '']);

        $children = $this->inlineRelationService->findChildUids($relation, $parentTable, $parentUid);
        $children[] = self::NEW_RECORD_PLACEHOLDER;

        $fields['pid'] = $pid;
        $newIds = $this->process([
            $parentTable => [
                $parentUid => [$parentField => implode(',', $children)],
            ],
            $relation['foreignTable'] => [
                self::NEW_RECORD_PLACEHOLDER => $fields,
            ],
        ]);

        $uid = $newIds[self::NEW_RECORD_PLACEHOLDER] ?? 0;
        if ($uid === 0) {
            throw new DataHandlerException(
                'The child record in "' . $relation['foreignTable'] . '" was not created and TYPO3 reported no'
                . ' reason',
                1756801516
            );
        }

        return $uid;
    }

    /**
     * Attaches a file to a file field of a record by creating a sys_file_reference.
     *
     * The reference is created and connected in one DataHandler run, because the field of the parent record
     * holds the list of its references and has to be written together with the new reference. Existing
     * references are kept, so a second file is appended instead of replacing the first one.
     *
     * Fields like "title", "alternative", "description" or "link" of the new reference are written in the same run,
     * so a client does not need a second call to describe the file in its context.
     *
     * @param array<string, mixed> $fields Fields of the new sys_file_reference
     * @return int Uid of the created file reference
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function addFileReference(
        int $fileUid,
        string $table,
        int $uid,
        string $fieldName,
        int $pid,
        array $fields = []
    ): int {
        $this->tableAccessService->assertWritable($table);
        $this->assertKnownFields($table, [$fieldName => '']);
        $relation = $this->getFileRelation($table, $fieldName);
        // The DataHandler drops a field the user may not write, and the reference would be created without parent
        $this->assertPermittedFields($table, [$fieldName => '']);
        $this->translationFieldService->assertWritable($table, $uid, [$fieldName => '']);
        if ($fields !== []) {
            $this->assertUnprotectedFileReferenceFields($fields);
            $this->assertKnownFields(self::FILE_REFERENCE_TABLE, $fields);
            $this->assertPermittedFields(self::FILE_REFERENCE_TABLE, $fields);
            $this->assertWritableValues(self::FILE_REFERENCE_TABLE, $fields, 0);
        }

        $references = $this->inlineRelationService->findChildUids($relation, $table, $uid);
        $references[] = self::NEW_RECORD_PLACEHOLDER;

        // Only the file itself is described here. Which record the reference belongs to, and in which order, is
        // derived by the DataHandler from the list in the field of the parent record. Setting tablenames,
        // uid_foreign or fieldname here as well makes the reference count of the parent run out of sync.
        $newIds = $this->process([
            $table => [
                $uid => [$fieldName => implode(',', $references)],
            ],
            self::FILE_REFERENCE_TABLE => [
                self::NEW_RECORD_PLACEHOLDER => array_replace($fields, [
                    'table_local' => 'sys_file',
                    'uid_local' => $fileUid,
                    'pid' => $pid,
                ]),
            ],
        ]);

        $referenceUid = $newIds[self::NEW_RECORD_PLACEHOLDER] ?? 0;
        if ($referenceUid === 0) {
            throw new DataHandlerException(
                'The file reference was not created and TYPO3 reported no reason',
                1756801016
            );
        }

        return $referenceUid;
    }

    /**
     * Creates the translation of a record in a language: connected is the "Translate" button of the backend, free
     * is its "Copy" button, which leaves the translation without a pointer to its original.
     *
     * @return int Uid of the translated record
     * @throws DataHandlerException
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function localizeRecord(
        string $table,
        int $uid,
        int $languageId,
        TranslationMode $mode = TranslationMode::Connected
    ): int {
        $command = $mode === TranslationMode::Free ? self::COPY_TO_LANGUAGE_COMMAND : self::LOCALIZE_COMMAND;
        $this->tableAccessService->assertWritable($table);
        $this->assertLanguageFieldWritable($table);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(
            [],
            [$table => [$uid => [$command => $languageId]]],
            $this->backendUserService->getBackendUser()
        );
        $dataHandler->process_cmdmap();

        if ($dataHandler->errorLog !== []) {
            throw new DataHandlerException(
                'TYPO3 refused to translate the record: ' . implode(' | ', $dataHandler->errorLog),
                1756801600
            );
        }

        $translatedUid = (int)($dataHandler->copyMappingArray[$table][$uid] ?? 0);
        if ($translatedUid === 0) {
            throw new DataHandlerException(
                'The record was not translated. It may already have a translation in this language, or the'
                . ' table has no language configuration.',
                1756801604
            );
        }

        return $translatedUid;
    }

    /**
     * Clears caches through the DataHandler, so the "clearCache" permissions of the backend user apply and the
     * action is logged exactly as it is when an editor uses the flush button of the backend.
     *
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function clearCache(string $command): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([], [], $this->backendUserService->getBackendUser());
        $dataHandler->clear_cacheCmd($command);
    }

    /**
     * An inline field carries the number of its children in the database and the list of their uids in the
     * DataHandler. Writing the number attaches foreign records, so the value is checked before it is handed on.
     *
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertWritableValues(string $table, array $fields, int $uid): void
    {
        foreach ($fields as $fieldName => $value) {
            $this->inlineRelationService->assertWritableValue($table, (string)$fieldName, $value, $uid);
        }
    }

    /**
     * Only a change of the type is checked. An element whose type was hidden from editors after it was created
     * stays editable, exactly as in the backend form, where the current value of the field is always kept.
     *
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertContentTypeChangeAvailable(int $uid, string $contentType): void
    {
        $contentElement = $this->contentRepository->findByUid($uid);
        if ($contentElement === null || (string)($contentElement[self::CONTENT_TYPE_FIELD] ?? '') === $contentType) {
            return;
        }
        $this->contentTypeService->assertAvailableContentType($contentType, (int)$contentElement['pid']);
    }

    /**
     * A negative pid means "behind the content element with this uid", so the page is the one of that element
     *
     * @throws Exception
     */
    private function getPageUidOfNewContent(int $pid): int
    {
        if ($pid >= 0) {
            return $pid;
        }
        return (int)($this->contentRepository->findByUid(abs($pid))['pid'] ?? 0);
    }

    /**
     * Without it the DataHandler creates the translation in the default language and still reports success
     *
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function assertLanguageFieldWritable(string $table): void
    {
        $languageField = $this->tcaService->getLanguageField($table);
        if ($languageField !== null && $this->tcaService->isFieldWritable($table, $languageField) === false) {
            throw new ToolExecutionException(
                'The backend user is not allowed to write the language field "' . $languageField . '" of "'
                . $table . '", so the record can not be translated. Nothing was written.',
                1756801606
            );
        }
    }

    /**
     * @return array{foreignTable: string, foreignField: string, foreignSortby: string, foreignTableField: string,
     *     foreignMatchFields: array<string, string>}
     * @throws ToolExecutionException
     */
    private function getFileRelation(string $table, string $fieldName): array
    {
        $relation = $this->tcaService->getInlineRelation($table, $fieldName);
        if ($relation === null || $relation['foreignTable'] !== self::FILE_REFERENCE_TABLE) {
            throw new ToolExecutionException(
                'The field "' . $fieldName . '" of "' . $table . '" is no file field. Call "get_schema" with the'
                . ' table to see its fields.',
                1756801014
            );
        }
        return $relation;
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertUnprotectedFileReferenceFields(array $fields): void
    {
        $protectedFields = array_intersect(
            array_map('strval', array_keys($fields)),
            self::FILE_REFERENCE_PROTECTED_FIELDS
        );

        if ($protectedFields !== []) {
            throw new ToolExecutionException(
                'The fields ' . implode(', ', $protectedFields) . ' of a file reference are set by TYPO3 from the'
                . ' file and the record it is added to, they can not be given. Nothing was written.',
                1756801018
            );
        }
    }

    /**
     * The DataHandler drops such fields silently and still reports success
     *
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function assertPermittedFields(string $table, array $fields): void
    {
        $deniedFields = array_filter(
            array_map('strval', array_keys($fields)),
            fn (string $fieldName): bool => $this->tcaService->isFieldWritable($table, $fieldName) === false
        );

        if ($deniedFields !== []) {
            throw new ToolExecutionException(
                'The backend user is not allowed to write the fields ' . implode(', ', $deniedFields) . ' of "'
                . $table . '". Nothing was written.',
                1756800820
            );
        }
    }

    /**
     * Unknown field names are reported instead of being dropped silently, so a client learns that it guessed
     * a field that does not exist in this installation.
     *
     * @throws ToolExecutionException
     */
    private function assertKnownFields(string $table, array $fields): void
    {
        $unknownFields = [];
        foreach (array_keys($fields) as $fieldName) {
            $fieldName = (string)$fieldName;
            if ($this->tcaService->isSortingField($table, $fieldName)) {
                throw new ToolExecutionException(
                    'The sorting of a record is not written directly, it is the result of its position. Use'
                    . ' "move_record" to put the record where it belongs.',
                    1756801508
                );
            }
            if ($this->tcaService->isFieldOfTable($table, $fieldName) === false) {
                $unknownFields[] = $fieldName;
            }
        }

        if ($unknownFields !== []) {
            throw new ToolExecutionException(
                'Unknown fields for "' . $table . '": ' . implode(', ', $unknownFields)
                . '. Call "get_schema" to see the fields of this installation.',
                1756800816
            );
        }
    }
}
