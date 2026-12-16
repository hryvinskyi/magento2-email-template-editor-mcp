<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\TemplateAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Answer\VersionSummary;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use Magento\Email\Model\BackendTemplate;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * One template as an MCP client reads it: its default, the version the editor opens for the store view, a summary of
 * its drafts and of its publication, and the variables it declares
 */
class TemplateAbilityTest extends TestCase
{
    use StubbedEditorScope;

    private const TEMPLATE = 'sales_email_order_template';

    /**
     * Stored versions by id: template, store view, status, theme id, draft name
     */
    private const VERSIONS = [
        40 => [self::TEMPLATE, 1, 'draft', 5, 'Working'],
        41 => [self::TEMPLATE, 0, 'scheduled', 3, 'Autumn'],
        13 => ['customer_create_account_email_template', 1, 'draft', null, null],
    ];

    /**
     * Legacy rows by id: the template they customise
     */
    private const LEGACY_ROWS = [
        21 => self::TEMPLATE,
        22 => 'customer_create_account_email_template',
    ];

    public function testANamedVersionIsTheCurrentOneWithTheThemeAndNameOfItsStoredRow(): void
    {
        $answer = $this->ability()->execute(['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => 41]);

        self::assertIsArray($answer);
        self::assertSame(
            [self::TEMPLATE, 'New Order', 'Magento_Sales', 'frontend', 1],
            [$answer['id'], $answer['label'], $answer['module'], $answer['area'], $answer['store_id']]
        );
        self::assertSame(
            ['body' => 'Default body', 'subject' => 'Default subject', 'styles' => 'p { margin: 0; }'],
            $answer['default']
        );
        self::assertSame(
            [
                'draft_id' => 41,
                'legacy' => false,
                'legacy_id' => null,
                'store_id' => 0,
                'status' => 'scheduled',
                'body' => 'Scheduled body',
                'subject' => 'Scheduled subject',
                'custom_css' => '.scheduled { color: red; }',
                'theme_id' => 3,
                'draft_name' => 'Autumn',
            ],
            $answer['current']
        );
    }

    public function testTheVersionTheEditorOpensWithoutAnIdTakesItsThemeAndNameFromItsStoredRow(): void
    {
        $answer = $this->ability(self::payload([
            'entity_id' => 40,
            'store_id' => 1,
            'status' => 'draft',
            'content' => 'Working body',
        ]))->execute(['template_id' => self::TEMPLATE, 'store_id' => 1]);

        self::assertIsArray($answer);
        self::assertIsArray($answer['current']);
        self::assertSame(
            ['draft_id' => 40, 'theme_id' => 5, 'draft_name' => 'Working'],
            [
                'draft_id' => $answer['current']['draft_id'],
                'theme_id' => $answer['current']['theme_id'],
                'draft_name' => $answer['current']['draft_name'],
            ]
        );
    }

    public function testATemplateWithNoStoredVersionSaysNoDraftIsOpen(): void
    {
        $answer = $this->ability()->execute(['template_id' => self::TEMPLATE]);

        self::assertIsArray($answer);
        self::assertIsArray($answer['current']);
        self::assertNull($answer['current']['draft_id']);
        self::assertFalse($answer['current']['legacy']);
    }

    public function testDraftsAndThePublicationAreSummariesWithoutTheirBodiesOrSampleData(): void
    {
        $answer = $this->ability(self::payload([
            'drafts' => [self::versionData(40, 'draft', 'Working', 5)],
            'published' => self::versionData(50, 'published', null, null),
        ]))->execute(['template_id' => self::TEMPLATE, 'store_id' => 1]);

        self::assertIsArray($answer);
        self::assertSame([self::versionSummary(40, 'draft', 'Working', 5)], $answer['drafts']);
        self::assertSame(self::versionSummary(50, 'published', null, null), $answer['published']);
    }

    /**
     * @param list<array{directive: string, label: string}> $expected
     */
    #[DataProvider('declaredVariables')]
    public function testTheDeclaredVariablesAreAListOfDirectivesAndLabels(string $variables, array $expected): void
    {
        $answer = $this->ability(self::payload(['variables' => $variables]))
            ->execute(['template_id' => self::TEMPLATE]);

        self::assertIsArray($answer);
        self::assertSame($expected, $answer['declared_variables']);
    }

    /**
     * @return array<string, array{string, list<array{directive: string, label: string}>}>
     */
    public static function declaredVariables(): array
    {
        return [
            'an object of labels by directive' => [
                '{"var order.increment_id":"Order Id","var customer.email":"Customer Email"}',
                [
                    ['directive' => 'var order.increment_id', 'label' => 'Order Id'],
                    ['directive' => 'var customer.email', 'label' => 'Customer Email'],
                ],
            ],
            'a template that declares none' => ['', []],
            'a list in place of an object' => ['["var order.increment_id"]', []],
        ];
    }

    public function testALegacyCustomisationIsTheCurrentOneWhenNoManagedVersionExists(): void
    {
        $answer = $this->ability()->execute(['template_id' => self::TEMPLATE, 'store_id' => 1, 'legacy_id' => 21]);

        self::assertIsArray($answer);
        self::assertSame(
            [
                'draft_id' => null,
                'legacy' => true,
                'legacy_id' => 21,
                'store_id' => 0,
                'status' => null,
                'body' => 'Legacy body',
                'subject' => 'Legacy subject',
                'custom_css' => '.legacy { color: blue; }',
                'theme_id' => null,
                'draft_name' => null,
            ],
            $answer['current']
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string> $named
     */
    #[DataProvider('refusedCalls')]
    public function testACallTheAbilityCannotAnswerIsRefusedNamingTheArgument(array $arguments, array $named): void
    {
        $message = $this->refusalOf(fn () => $this->ability()->execute($arguments));

        foreach ($named as $argument) {
            self::assertStringContainsString('"' . $argument . '"', $message);
        }
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function refusedCalls(): array
    {
        return [
            'a template the editor does not list' => [['template_id' => 'sales_email_ordr_template'], ['template_id']],
            'a store view that does not exist' => [['template_id' => self::TEMPLATE, 'store_id' => 7], ['store_id']],
            'a version of another template' => [['template_id' => self::TEMPLATE, 'draft_id' => 13], ['draft_id']],
            'a legacy row of another template' => [['template_id' => self::TEMPLATE, 'legacy_id' => 22], ['legacy_id']],
            'a version and a legacy row together' => [
                ['template_id' => self::TEMPLATE, 'draft_id' => 41, 'legacy_id' => 21],
                ['draft_id', 'legacy_id'],
            ],
            'an argument the ability does not take' => [['template_id' => self::TEMPLATE, 'draftid' => 41], ['draftid']],
        ];
    }

    /**
     * The ability over an editor that opens the named version 41 and the legacy row 21 when asked for them, and this
     * payload otherwise
     *
     * @param array<string, mixed>|null $onScreen
     * @return TemplateAbility
     */
    private function ability(?array $onScreen = null): TemplateAbility
    {
        $onScreen ??= self::payload();
        $templates = $this->createStub(TemplateLoaderInterface::class);
        $templates->method('loadTemplate')->willReturnCallback(
            static function (
                string $identifier,
                int $storeId = 0,
                ?int $overrideEntityId = null,
                bool $defaultOnly = false,
                ?int $legacyId = null
            ) use ($onScreen): array {
                if ($overrideEntityId === 41) {
                    return self::payload([
                        'entity_id' => 41,
                        'store_id' => 0,
                        'status' => 'scheduled',
                        'content' => 'Scheduled body',
                        'subject' => 'Scheduled subject',
                        'custom_css' => '.scheduled { color: red; }',
                    ]);
                }
                if ($legacyId === 21) {
                    return self::payload([
                        'store_id' => 0,
                        'is_legacy_seed' => true,
                        'legacy_id' => 21,
                        'content' => 'Legacy body',
                        'subject' => 'Legacy subject',
                        'custom_css' => '.legacy { color: blue; }',
                    ]);
                }

                return $onScreen;
            }
        );

        $overrides = $this->createStub(TemplateOverrideRepositoryInterface::class);
        $overrides->method('getById')->willReturnCallback(
            function (int $id): TemplateOverrideInterface {
                if (!isset(self::VERSIONS[$id])) {
                    throw new NoSuchEntityException(__('No such version.'));
                }
                [$template, $storeId, $status, $themeId, $draftName] = self::VERSIONS[$id];
                $version = $this->createStub(TemplateOverrideInterface::class);
                $version->method('getEntityId')->willReturn($id);
                $version->method('getTemplateIdentifier')->willReturn($template);
                $version->method('getStoreId')->willReturn($storeId);
                $version->method('getStatus')->willReturn($status);
                $version->method('getThemeId')->willReturn($themeId);
                $version->method('getDraftName')->willReturn($draftName);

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

        $arguments = new ArgumentReader();

        return new TemplateAbility(
            $arguments,
            $this->templateScope(),
            new TemplateVersions($overrides, $legacy),
            $templates,
            $overrides,
            new VersionSummary(),
            new Json()
        );
    }

    /**
     * The editor's payload for the order template with no stored version, with these keys changed
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function payload(array $changes = []): array
    {
        return array_replace([
            'identifier' => self::TEMPLATE,
            'label' => 'New Order',
            'module' => 'Magento_Sales',
            'area' => 'frontend',
            'entity_id' => null,
            'store_id' => 1,
            'default_content' => 'Default body',
            'default_subject' => 'Default subject',
            'default_styles' => 'p { margin: 0; }',
            'content' => 'Default body',
            'subject' => 'Default subject',
            'custom_css' => '',
            'tailwind_css' => '',
            'variables' => '',
            'type' => 2,
            'is_override' => false,
            'is_legacy_seed' => false,
            'legacy_id' => null,
            'legacy_label' => '',
            'status' => '',
            'has_published' => false,
            'has_draft' => false,
            'published' => null,
            'draft' => null,
            'drafts' => [],
            'active_from' => '',
            'active_to' => '',
            'window' => null,
            'window_now' => null,
            'sample_provider_code' => '',
            'custom_variables' => '',
        ], $changes);
    }

    /**
     * A version as the editor's payload carries it in its drafts and its publication
     *
     * @param int $id
     * @param string $status
     * @param string|null $draftName
     * @param int|null $themeId
     * @return array<string, mixed>
     */
    private static function versionData(int $id, string $status, ?string $draftName, ?int $themeId): array
    {
        return [
            'entity_id' => $id,
            'template_identifier' => self::TEMPLATE,
            'template_content' => '<p>Hello {{var customer.name}}</p>',
            'template_subject' => 'Your order',
            'custom_css' => '.a { color: red; }',
            'tailwind_css' => '.b { color: blue; }',
            'theme_id' => $themeId,
            'store_id' => 1,
            'status' => $status,
            'draft_name' => $draftName,
            'active_from' => null,
            'active_to' => null,
            'created_at' => '2026-03-01 09:00:00',
            'updated_at' => '2026-03-02 09:00:00',
            'created_by_username' => 'jane',
            'last_edited_by' => 'john',
            'is_active' => true,
            'sample_provider_code' => 'custom',
            'custom_variables' => '{"customer_name":"Jane Doe"}',
        ];
    }

    /**
     * The summary an MCP client reads for a version the payload carries
     *
     * @param int $id
     * @param string $status
     * @param string|null $draftName
     * @param int|null $themeId
     * @return array<string, mixed>
     */
    private static function versionSummary(int $id, string $status, ?string $draftName, ?int $themeId): array
    {
        return [
            'draft_id' => $id,
            'legacy' => false,
            'legacy_id' => null,
            'store_id' => 1,
            'status' => $status,
            'draft_name' => $draftName,
            'theme_id' => $themeId,
            'is_active' => true,
            'active_from' => null,
            'active_to' => null,
            'created_by' => 'jane',
            'last_edited_by' => 'john',
            'created_at' => '2026-03-01 09:00:00',
            'updated_at' => '2026-03-02 09:00:00',
        ];
    }
}
