<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\RenderAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Preview\RecordFreePreview;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use Hryvinskyi\McpServer\Api\PersonalDataPolicyInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A preview as an MCP client asks for it: the content it sends or a stored version, styled with the custom CSS and the
 * theme the call or the version names, over the sample data it names, reaching the editor's renderer only once the
 * preview rule has read the body and subject that will be rendered
 */
class RenderAbilityTest extends TestCase
{
    use StubbedEditorScope;

    private const TEMPLATE = 'sales_email_order_template';

    /**
     * Stored versions by id: template, store view, body, subject, custom CSS, utility CSS, theme id
     */
    private const VERSIONS = [
        40 => [self::TEMPLATE, 1, '<p>Stored body</p>', 'Stored subject', '.stored { margin: 0; }', '.p-2 { padding: 8px; }', 5],
        41 => [self::TEMPLATE, 0, '<p>{{block id="order_items" order_id="1"}}</p>', 'Stored subject', null, null, null],
        42 => [self::TEMPLATE, 0, '<p>Stored body</p>', '{{widget type="x" id="1"}}', null, null, null],
        43 => [self::TEMPLATE, 1, '<p>Stored body</p>', 'Stored subject', null, null, 77],
        13 => ['customer_create_account_email_template', 1, '<p>Account</p>', 'Welcome', null, null, null],
    ];

    /**
     * Theme stylesheets by theme id
     */
    private const THEMES = [5 => ':root { --brand: #005; }', 6 => ':root { --brand: #006; }'];

    /**
     * @var list<array{string, int, string, string, array<string, mixed>, array<string, mixed>}>
     */
    private array $rendered = [];

    public function testSentContentIsRenderedWithItsSubjectAndCustomCssWithoutUtilityCssOverMockData(): void
    {
        $answer = $this->ability()->execute([
            'template_id' => self::TEMPLATE,
            'store_id' => 1,
            'content' => '<p class="greet">Hello</p>',
            'subject' => 'Your order {{var order_id}}',
            'custom_css' => '.greet { color: #123456; }',
        ]);

        self::assertSame(
            [[
                self::TEMPLATE,
                1,
                '<p class="greet">Hello</p>',
                'Your order {{var order_id}}',
                ['provider_code' => 'mock', 'entity_id' => null, 'custom_variables' => null],
                ['custom_css' => '.greet { color: #123456; }', 'tailwind_css' => null, 'theme_css' => null],
            ]],
            $this->rendered
        );
        self::assertSame(['subject' => 'rendered subject', 'body' => 'rendered body'], $answer);
    }

    public function testAStoredVersionIsRenderedAsStoredWithTheThemeItNames(): void
    {
        $this->ability()->execute(['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => 40]);

        self::assertSame(
            [[
                self::TEMPLATE,
                1,
                '<p>Stored body</p>',
                'Stored subject',
                ['provider_code' => 'mock', 'entity_id' => null, 'custom_variables' => null],
                [
                    'custom_css' => '.stored { margin: 0; }',
                    'tailwind_css' => '.p-2 { padding: 8px; }',
                    'theme_css' => self::THEMES[5],
                ],
            ]],
            $this->rendered
        );
    }

    public function testTheThemeTheCallNamesTakesThePlaceOfTheThemeOfTheVersion(): void
    {
        $this->ability()->execute(['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => 40, 'theme_id' => 6]);

        self::assertCount(1, $this->rendered);
        self::assertSame(self::THEMES[6], $this->rendered[0][5]['theme_css']);
    }

    public function testAStoredVersionWhoseThemeIsGoneRendersWithTheStoreDefaultTheme(): void
    {
        $this->ability()->execute(['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => 43]);

        self::assertCount(1, $this->rendered);
        self::assertNull($this->rendered[0][5]['theme_css']);
    }

    public function testTheSampleDataReachesTheRendererWithItsVariablesAsAJsonObject(): void
    {
        $this->ability()->execute([
            'template_id' => self::TEMPLATE,
            'content' => '<p>{{var customer_name}}</p>',
            'sample_data' => [
                'source' => 'custom',
                'entity_id' => '100000001',
                'variables' => ['customer_name' => 'Jane Doe', 'order_data' => ['is_not_virtual' => true]],
            ],
        ]);

        self::assertCount(1, $this->rendered);
        self::assertSame(
            [
                'provider_code' => 'custom',
                'entity_id' => '100000001',
                'custom_variables' => '{"customer_name":"Jane Doe","order_data":{"is_not_virtual":true}}',
            ],
            $this->rendered[0][4]
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string> $named
     */
    #[DataProvider('refusedCalls')]
    public function testACallTheAbilityCannotRenderIsRefusedNamingTheArgumentAndRendersNothing(
        array $arguments,
        array $named
    ): void {
        $message = $this->refusalOf(fn () => $this->ability()->execute($arguments));

        foreach ($named as $argument) {
            self::assertStringContainsString('"' . $argument . '"', $message);
        }
        self::assertSame([], $this->rendered);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function refusedCalls(): array
    {
        $content = ['template_id' => self::TEMPLATE, 'content' => '<p>Hello</p>'];
        $stored = ['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => 40];

        return [
            'a template the editor does not list' => [
                ['template_id' => 'sales_email_ordr_template', 'content' => '<p>Hello</p>'],
                ['template_id'],
            ],
            'an argument the ability does not take' => [$content + ['draftid' => 40], ['draftid']],
            'an argument the sample data does not take' => [
                $content + ['sample_data' => ['sorce' => 'mock']],
                ['sample_data.sorce'],
            ],
            'both a stored version and content' => [$stored + ['content' => '<p>Hello</p>'], ['draft_id', 'content']],
            'neither a stored version nor content' => [['template_id' => self::TEMPLATE], ['draft_id', 'content']],
            'a subject with a stored version' => [$stored + ['subject' => 'Changed'], ['subject', 'draft_id']],
            'custom CSS with a stored version' => [$stored + ['custom_css' => '.a {}'], ['custom_css', 'draft_id']],
            'a version of another template' => [['template_id' => self::TEMPLATE, 'draft_id' => 13], ['draft_id']],
            'a theme that does not exist' => [$content + ['theme_id' => 99], ['theme_id']],
            'variables sent as a list' => [
                $content + ['sample_data' => ['variables' => ['Jane Doe']]],
                ['sample_data.variables'],
            ],
        ];
    }

    #[DataProvider('storedVersionsThatReadRecords')]
    public function testThePreviewRuleReadsTheBodyAndSubjectOfTheStoredVersion(int $draftId, string $named): void
    {
        $message = $this->refusalOf(
            fn () => $this->ability()->execute(['template_id' => self::TEMPLATE, 'draft_id' => $draftId])
        );

        self::assertStringContainsString($named, $message);
        self::assertSame([], $this->rendered);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function storedVersionsThatReadRecords(): array
    {
        return [
            'a block directive in the stored body' => [41, '{{block}}'],
            'a widget directive in the stored subject' => [42, '{{widget}}'],
        ];
    }

    /**
     * The ability over the stored versions and themes above, an editor pool of mock, custom and last_order, a record-
     * free list of mock and custom, personal data hidden from it, and a renderer that records what reaches it
     *
     * @return RenderAbility
     */
    private function ability(): RenderAbility
    {
        $overrides = $this->createStub(TemplateOverrideRepositoryInterface::class);
        $overrides->method('getById')->willReturnCallback(
            function (int $id): TemplateOverrideInterface {
                if (!isset(self::VERSIONS[$id])) {
                    throw new NoSuchEntityException(__('No such version.'));
                }
                [$template, $storeId, $body, $subject, $customCss, $utilityCss, $themeId] = self::VERSIONS[$id];
                $version = $this->createStub(TemplateOverrideInterface::class);
                $version->method('getEntityId')->willReturn($id);
                $version->method('getTemplateIdentifier')->willReturn($template);
                $version->method('getStoreId')->willReturn($storeId);
                $version->method('getTemplateContent')->willReturn($body);
                $version->method('getTemplateSubject')->willReturn($subject);
                $version->method('getCustomCss')->willReturn($customCss);
                $version->method('getTailwindCss')->willReturn($utilityCss);
                $version->method('getThemeId')->willReturn($themeId);

                return $version;
            }
        );

        $themes = $this->createStub(ThemeRepositoryInterface::class);
        $themes->method('getById')->willReturnCallback(
            function (int $id): ThemeInterface {
                if (!isset(self::THEMES[$id])) {
                    throw new NoSuchEntityException(__('No such theme.'));
                }
                $theme = $this->createStub(ThemeInterface::class);
                $theme->method('getThemeId')->willReturn($id);
                $theme->method('getThemeCss')->willReturn(self::THEMES[$id]);

                return $theme;
            }
        );

        $providers = [];
        foreach (['mock', 'custom', 'last_order'] as $code) {
            $provider = $this->createStub(SampleDataProviderInterface::class);
            $provider->method('getCode')->willReturn($code);
            $providers[$code] = $provider;
        }
        $pool = $this->createStub(SampleDataProviderPoolInterface::class);
        $pool->method('getAllProviders')->willReturn($providers);
        $policy = $this->createStub(PersonalDataPolicyInterface::class);
        $policy->method('hidesFor')->willReturn(true);

        return new RenderAbility(
            new ArgumentReader(),
            $this->templateScope(),
            new TemplateVersions($overrides, $this->createStub(LegacyTemplateRepositoryInterface::class)),
            $themes,
            new RecordFreePreview($pool, $policy, ['mock', 'custom']),
            $this->recordingRenderer(),
            new Json()
        );
    }

    /**
     * A renderer that records every call into this test and answers a fixed preview
     *
     * @return EditorContentRendererInterface
     */
    private function recordingRenderer(): EditorContentRendererInterface
    {
        $record = function (array $call): void {
            /** @var array{string, int, string, string, array<string, mixed>, array<string, mixed>} $call */
            $this->rendered[] = $call;
        };

        return new class ($record) implements EditorContentRendererInterface {
            /**
             * @param \Closure(array<int, mixed>): void $record
             */
            public function __construct(private readonly \Closure $record)
            {
            }

            /**
             * @inheritDoc
             */
            public function render(
                string $templateIdentifier,
                int $storeId,
                string $content,
                string $subject,
                array $sampleData,
                array $styles
            ): array {
                ($this->record)([$templateIdentifier, $storeId, $content, $subject, $sampleData, $styles]);

                return ['body' => 'rendered body', 'subject' => 'rendered subject'];
            }
        };
    }
}
