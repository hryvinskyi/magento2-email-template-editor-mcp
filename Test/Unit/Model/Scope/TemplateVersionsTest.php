<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Scope;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Magento\Email\Model\BackendTemplate;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A version id names a stored version of the call's template, of the call's store view or of All Store Views, and a
 * legacy id names a customisation of the call's template; anything else is refused naming the argument
 */
class TemplateVersionsTest extends TestCase
{
    private const TEMPLATE = 'sales_email_order_template';
    private const OTHER_TEMPLATE = 'customer_create_account_email_template';

    /**
     * Stored versions by id: template and store view
     */
    private const VERSIONS = [
        11 => [self::TEMPLATE, 1],
        12 => [self::TEMPLATE, 0],
        13 => [self::OTHER_TEMPLATE, 1],
        14 => [self::TEMPLATE, 2],
    ];

    /**
     * Legacy rows by id: the template they customise
     */
    private const LEGACY_ROWS = [
        21 => self::TEMPLATE,
        22 => self::OTHER_TEMPLATE,
    ];

    #[DataProvider('versionsOfTheCall')]
    public function testAVersionOfTheTemplateInTheStoreViewOrInAllStoreViewsIsReturned(int $draftId): void
    {
        self::assertSame($draftId, $this->versions()->versionOf(self::TEMPLATE, 1, $draftId)->getEntityId());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function versionsOfTheCall(): array
    {
        return [
            'a version of the store view the call names' => [11],
            'a version of All Store Views, valid for every store view' => [12],
        ];
    }

    #[DataProvider('versionsNotOfTheCall')]
    public function testAnIdThatNamesNoVersionOfTheTemplateInTheStoreViewIsRefusedNamingTheArgument(int $draftId): void
    {
        self::assertStringContainsString(
            '"draft_id"',
            $this->refusalOf(fn () => $this->versions()->versionOf(self::TEMPLATE, 1, $draftId))
        );
    }

    /**
     * @return array<string, array{int}>
     */
    public static function versionsNotOfTheCall(): array
    {
        return [
            'a version of another template' => [13],
            'a version of another store view' => [14],
            'an id no version has' => [99],
        ];
    }

    public function testALegacyRowThatCustomisesTheTemplateIsTaken(): void
    {
        $this->versions()->legacyOf(self::TEMPLATE, 21);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('legacyRowsNotOfTheTemplate')]
    public function testALegacyIdThatNamesNoCustomisationOfTheTemplateIsRefusedNamingTheArgument(int $legacyId): void
    {
        self::assertStringContainsString(
            '"legacy_id"',
            $this->refusalOf(fn () => $this->versions()->legacyOf(self::TEMPLATE, $legacyId))
        );
    }

    /**
     * @return array<string, array{int}>
     */
    public static function legacyRowsNotOfTheTemplate(): array
    {
        return [
            'a row that customises another template' => [22],
            'an id no row has' => [99],
        ];
    }

    /**
     * The checks over the stored versions and legacy rows above
     *
     * @return TemplateVersions
     */
    private function versions(): TemplateVersions
    {
        $overrides = $this->createStub(TemplateOverrideRepositoryInterface::class);
        $overrides->method('getById')->willReturnCallback(
            function (int $id): TemplateOverrideInterface {
                if (!isset(self::VERSIONS[$id])) {
                    throw new NoSuchEntityException(__('No such version.'));
                }
                [$template, $storeId] = self::VERSIONS[$id];
                $version = $this->createStub(TemplateOverrideInterface::class);
                $version->method('getEntityId')->willReturn($id);
                $version->method('getTemplateIdentifier')->willReturn($template);
                $version->method('getStoreId')->willReturn($storeId);

                return $version;
            }
        );

        $legacy = $this->createStub(LegacyTemplateRepositoryInterface::class);
        $legacy->method('getById')->willReturnCallback(
            function (int $id): ?BackendTemplate {
                if (!isset(self::LEGACY_ROWS[$id])) {
                    return null;
                }
                $row = $this->getMockBuilder(BackendTemplate::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods([])
                    ->getMock();
                $row->setData('template_id', $id);
                $row->setData('orig_template_code', self::LEGACY_ROWS[$id]);

                return $row;
            }
        );

        return new TemplateVersions($overrides, $legacy);
    }

    /**
     * The message of the refusal the call ends in
     *
     * @param callable(): mixed $call
     * @return string
     */
    private function refusalOf(callable $call): string
    {
        try {
            $call();
        } catch (LocalizedException $refusal) {
            return $refusal->getMessage();
        }

        self::fail('The call was expected to be refused.');
    }
}
