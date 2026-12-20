<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use In2code\In2mcp\Domain\Mcp\Authentication\BackendUserAuthenticator;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\SysLog\Error as SystemLogErrorClassification;
use TYPO3\CMS\Core\SysLog\Type as SystemLogType;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Single point of access to the backend user that was authenticated for the current MCP request. All tools ask
 * this service instead of reading the global themselves, so the permission handling stays in one place.
 */
class BackendUserService
{
    public function __construct(private readonly ConfigurationService $configurationService)
    {
    }

    /**
     * @throws UserNotFoundException
     */
    public function getBackendUser(): BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;
        if (($backendUser instanceof BackendUserAuthentication) === false) {
            throw new UserNotFoundException('MCP: No authenticated backend user available', 1756800500);
        }

        return $backendUser;
    }

    /**
     * @throws UserNotFoundException
     */
    public function getUserId(): int
    {
        return (int)($this->getBackendUser()->user['uid'] ?? 0);
    }

    /**
     * @throws UserNotFoundException
     */
    public function isAdmin(): bool
    {
        return $this->getBackendUser()->isAdmin();
    }

    /**
     * Editors by the custom option of one of their groups, administrators only if the installation allows them -
     * check() alone would answer true for every administrator
     *
     * @throws UserNotFoundException
     */
    public function hasMcpAccess(): bool
    {
        $backendUser = $this->getBackendUser();
        $hasAccess = $backendUser->check(
            'custom_options',
            BackendUserAuthenticator::PERMISSION_OPTIONS . ':' . BackendUserAuthenticator::PERMISSION_ACCESS
        );
        if ($backendUser->isAdmin()) {
            $hasAccess = $this->configurationService->isAdministratorAccessAllowed();
        }
        return $hasAccess;
    }

    /**
     * SQL fragment that restricts a page query to the pages the backend user is allowed to see
     *
     * @throws UserNotFoundException
     */
    public function getPagePermissionClause(int $permission = Permission::PAGE_SHOW): string
    {
        return $this->getBackendUser()->getPagePermsClause($permission);
    }

    /**
     * The core calculates the permissions of a deleted page only when it is told to look at deleted pages
     *
     * @param array<string, mixed> $page
     * @throws UserNotFoundException
     */
    public function hasPermissionOnDeletedPage(array $page, int $permission): bool
    {
        return $this->getBackendUser()->doesUserHaveAccess($page, $permission, false);
    }

    /**
     * @return int[] Page uids of the web mounts, an empty list means the whole tree (admin)
     * @throws UserNotFoundException
     */
    public function getWebMounts(): array
    {
        return array_map('intval', $this->getBackendUser()->getWebmounts());
    }

    /**
     * Whether a page lies inside one of the page mounts of the backend user. This is a restriction on top of the
     * page permissions: a page may be readable for everybody and still be outside the tree of this user.
     * Returns true for administrators.
     *
     * @throws UserNotFoundException
     */
    public function isInWebMount(int $pageUid): bool
    {
        return $this->getBackendUser()->isInWebMount($pageUid) !== null;
    }

    /**
     * Uses the check of the core, which treats an empty list as "every language" and always allows -1
     *
     * @throws UserNotFoundException
     */
    public function isLanguageAllowed(int $languageId): bool
    {
        return $this->isAdmin() || $this->getBackendUser()->checkLanguageAccess($languageId);
    }

    /**
     * @throws UserNotFoundException
     */
    public function isRecordReachable(string $table, array $record): bool
    {
        return $this->hasFullTreeAccess() || $this->isInWebMount($this->getPageUidOfRecord($table, $record));
    }

    private function getPageUidOfRecord(string $table, array $record): int
    {
        $pageField = $table === PageRepository::TABLE_NAME ? 'uid' : 'pid';
        return (int)($record[$pageField] ?? 0);
    }

    /**
     * The file mounts of the backend user, as storage uid and path inside that storage.
     *
     * Access to files is governed by these mounts, not by the table permissions of "sys_file": an editor
     * browses files in the filelist module without "sys_file" ever appearing in "tables_select". A search over
     * the files therefore has to be restricted by them, otherwise it hands out the whole file inventory of the
     * installation - every path, every file name - to anybody with an api key.
     *
     * @return array<int, array{storage: int, path: string}> Empty for administrators, who see everything
     * @throws UserNotFoundException
     */
    public function getFileMounts(): array
    {
        if ($this->isAdmin()) {
            return [];
        }

        $fileMounts = [];
        foreach ($this->getBackendUser()->getFileMountRecords() as $fileMountRecord) {
            $identifier = (string)($fileMountRecord['identifier'] ?? '');
            if (str_contains($identifier, ':') === false) {
                continue;
            }

            [$storage, $path] = explode(':', $identifier, 2);
            $fileMounts[] = ['storage' => (int)$storage, 'path' => rtrim($path, '/') . '/'];
        }

        return $fileMounts;
    }

    /**
     * Whether the backend user may flush the whole page cache, following the same rule the backend follows
     *
     * @throws UserNotFoundException
     */
    public function mayClearPageCache(): bool
    {
        return $this->isAdmin()
            || (bool)($this->getBackendUser()->getTSConfig()['options.']['clearCache.']['pages'] ?? false);
    }

    /**
     * Whether the backend user may flush every cache. Administrators may unless it was taken away from them
     * explicitly, which is a common setting on large production sites.
     *
     * @throws UserNotFoundException
     */
    public function mayClearAllCaches(): bool
    {
        $option = $this->getBackendUser()->getTSConfig()['options.']['clearCache.']['all'] ?? null;
        if ($this->isAdmin()) {
            return (bool)($option ?? true);
        }
        return (bool)$option;
    }

    /**
     * Whether the backend user reaches every file, which is the case for administrators only
     *
     * @throws UserNotFoundException
     */
    public function hasFullFileAccess(): bool
    {
        return $this->isAdmin();
    }

    /**
     * Whether the backend user sees the whole page tree instead of dedicated mounts, which is the case for
     * administrators only.
     *
     * An empty list of page mounts must not be read as "no restriction". For an administrator it means the
     * whole tree, because administrators carry no mounts; for everybody else it means the opposite - no page at
     * all, which is exactly what isInWebMount() answers for such a user. TYPO3 has no setting that lifts this
     * any more, "lockBeUserToDBmounts" was removed.
     *
     * @throws UserNotFoundException
     */
    public function hasFullTreeAccess(): bool
    {
        return $this->isAdmin();
    }

    /**
     * Writes an entry into the file section of the TYPO3 log, the same way the backend does for a file
     * operation. Record writes land there through the DataHandler already; a file that is brought into the
     * storage has to be traceable for an administrator in exactly the same way.
     *
     * @param array<string, mixed> $context
     * @throws UserNotFoundException
     */
    public function logFileAction(int $action, int $severity, string $message, array $context = []): void
    {
        $this->getBackendUser()->writelog(SystemLogType::FILE, $action, $severity, null, $message, $context);
    }

    /**
     * Entry in the database section of the TYPO3 log, for a record that is written past the DataHandler
     *
     * @param array<string, mixed> $context
     * @throws UserNotFoundException
     */
    public function logDatabaseAction(
        int $action,
        string $message,
        array $context,
        string $table,
        int $pageUid
    ): void {
        $this->getBackendUser()->writelog(
            SystemLogType::DB,
            $action,
            SystemLogErrorClassification::MESSAGE,
            null,
            $message,
            $context,
            $table,
            '',
            null,
            $pageUid
        );
    }

    /**
     * @return list<int>|null null when every language is allowed, like the backend reads an empty list
     * @throws UserNotFoundException
     */
    public function getAllowedLanguageIds(): ?array
    {
        $backendUser = $this->getBackendUser();
        $allowedLanguages = trim((string)($backendUser->groupData['allowed_languages'] ?? ''));
        if ($backendUser->isAdmin() || $allowedLanguages === '') {
            return null;
        }
        return array_map('intval', explode(',', $allowedLanguages));
    }

    /**
     * @throws UserNotFoundException
     */
    public function isTableModifyAllowed(string $table): bool
    {
        return $this->getBackendUser()->check('tables_modify', $table);
    }

    /**
     * @throws UserNotFoundException
     */
    public function isExcludeFieldAllowed(string $table, string $fieldName): bool
    {
        return $this->getBackendUser()->check('non_exclude_fields', $table . ':' . $fieldName);
    }

    /**
     * @throws UserNotFoundException
     */
    public function isTableSelectAllowed(string $table): bool
    {
        return $this->getBackendUser()->check('tables_select', $table)
            || $this->getBackendUser()->check('tables_modify', $table);
    }
}
