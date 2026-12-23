<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\File;

use In2code\In2mcp\Domain\Model\ImageResult;
use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class GetImageToolTest extends AbstractFunctionalTestCase
{
    private const IMAGE_FIXTURE = __DIR__ . '/../../../../Fixtures/Files/fileadmin/editor/image.png';
    private const FILE_IN_MOUNT = 1;
    private const FILE_OUTSIDE_OF_MOUNT = 2;
    private const TEXT_FILE_IN_MOUNT = 3;
    private const FILE_IN_FALLBACK_STORAGE = 4;
    private const FILE_NOT_FOUND = 1756802200;
    private const NOT_READABLE = 1798024200;
    private const WRONG_EXTENSION = 1798024204;
    private const NO_IMAGE = 1798024208;

    protected array $pathsToProvideInTestInstance = [
        'typo3conf/ext/in2mcp/Tests/Functional/Fixtures/Files/fileadmin/' => 'fileadmin/',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/Files.csv');
        // Files outlive a test, only the database is reset
        copy(self::IMAGE_FIXTURE, $this->getImagePath());
        GeneralUtility::rmdir($this->instancePath . '/fileadmin/_processed_', true);
    }

    public static function userDataProvider(): array
    {
        return [
            'administrator' => [self::ADMIN],
            'editor' => [self::EDITOR],
        ];
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function getImageReturnsASmallImageUnchanged(int $userUid): void
    {
        $this->loginAs($userUid);

        $result = $this->getImage(self::FILE_IN_MOUNT);

        self::assertStringEqualsFile($this->getImagePath(), $result->content);
        self::assertSame('image/png', $result->mimeType);
        self::assertSame('Image', $result->description['title']);
        self::assertSame(1, $result->description['width']);
    }

    #[Test]
    public function getImageScalesALargeImageDown(): void
    {
        $this->replaceImage(2000, 1000);
        $this->loginAs(self::EDITOR);

        $result = $this->getImage(self::FILE_IN_MOUNT);

        $size = getimagesizefromstring($result->content);
        self::assertIsArray($size);
        self::assertSame([1024, 512], [$size[0], $size[1]]);
        self::assertSame($size['mime'], $result->mimeType);
        self::assertSame(2000, $result->description['width']);
        self::assertSame(1024, $result->description['previewWidth']);
        self::assertTrue($this->get(Context::class)->getPropertyFromAspect('fileProcessing', 'deferProcessing'));
    }

    #[Test]
    public function getImageRefusesALargeImageWithoutImageProcessing(): void
    {
        $this->replaceImage(2000, 1000);
        $GLOBALS['TYPO3_CONF_VARS']['GFX']['processor_enabled'] = false;
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NO_IMAGE);
        $this->getImage(self::FILE_IN_MOUNT);
    }

    public static function refusedFileDataProvider(): array
    {
        return [
            'outside of the mount' => [self::EDITOR, self::FILE_OUTSIDE_OF_MOUNT, self::FILE_NOT_FOUND],
            'unknown file' => [self::ADMIN, 999, self::FILE_NOT_FOUND],
            'fallback storage' => [self::ADMIN, self::FILE_IN_FALLBACK_STORAGE, self::FILE_NOT_FOUND],
            'text file' => [self::EDITOR, self::TEXT_FILE_IN_MOUNT, self::WRONG_EXTENSION],
        ];
    }

    #[Test]
    #[DataProvider('refusedFileDataProvider')]
    public function getImageRefusesAFile(int $userUid, int $fileUid, int $exceptionCode): void
    {
        $this->loginAs($userUid);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode($exceptionCode);
        $this->getImage($fileUid);
    }

    #[Test]
    public function getImageRefusesAFileThatOnlyHasTheExtensionOfAnImage(): void
    {
        file_put_contents($this->getImagePath(), '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NO_IMAGE);
        $this->getImage(self::FILE_IN_MOUNT);
    }

    #[Test]
    public function getImageRefusesAnEditorWhoMayNotReadFiles(): void
    {
        foreach (['be_groups' => 1, 'be_users' => self::EDITOR] as $table => $uid) {
            $this->get(ConnectionPool::class)->getConnectionForTable($table)
                ->update($table, ['file_permissions' => 'readFolder'], ['uid' => $uid]);
        }
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NOT_READABLE);
        $this->getImage(self::FILE_IN_MOUNT);
    }

    private function getImage(int $fileUid): ImageResult
    {
        $result = $this->callTool('get_image', ['fileUid' => $fileUid]);
        self::assertInstanceOf(ImageResult::class, $result);
        return $result;
    }

    private function getImagePath(): string
    {
        return $this->instancePath . '/fileadmin/editor/image.png';
    }

    /**
     * @param int<1, max> $width
     * @param int<1, max> $height
     */
    private function replaceImage(int $width, int $height): void
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        imagepng($image, $this->getImagePath());
    }
}
