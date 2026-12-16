<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\TemplateListAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Answer\VersionSummary;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The template list an MCP client reads: the editor's templates, kept to those whose identifier or label holds every
 * word of the search, each with the versions a client can open
 */
class TemplateListAbilityTest extends TestCase
{
    use StubbedEditorScope;

    /**
     * @param list<string> $expected
     */
    #[DataProvider('searches')]
    public function testTheListHoldsTheTemplatesWhoseIdentifierOrLabelHoldsEveryWordOfTheSearch(
        string $search,
        array $expected
    ): void {
        $answer = $this->ability()->execute(['search' => $search]);

        self::assertIsArray($answer);
        self::assertIsArray($answer['templates']);
        self::assertSame($expected, array_column($answer['templates'], 'id'));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searches(): array
    {
        return [
            'every word, each in the label or the identifier, in another case' => [
                'new order',
                ['sales_email_order_template'],
            ],
            'a word in capitals that only an identifier holds' => [
                'COMMENT',
                ['sales_email_order_comment_template'],
            ],
            'a blank search keeps every template' => [
                '  ',
                [
                    'customer_create_account_email_template',
                    'sales_email_order_template',
                    'sales_email_order_comment_template',
                ],
            ],
        ];
    }

    public function testATemplateIsListedWithItsGroupAndItsManagedAndLegacyVersions(): void
    {
        $answer = $this->ability([
            [
                'entity_id' => 40,
                'legacy_id' => null,
                'source' => 'managed',
                'store_id' => 0,
                'store_ids' => [0],
                'label' => 'Spring sale',
                'version_comment' => 'Spring campaign',
                'draft_name' => 'Spring sale',
                'status' => 'draft',
                'scheduled_at' => null,
                'active_from' => null,
                'active_to' => null,
                'created_by_username' => 'jane',
                'last_edited_by' => 'john',
                'created_at' => '2026-03-01 09:00:00',
                'updated_at' => '2026-03-02 09:00:00',
                'is_active' => true,
            ],
            [
                'entity_id' => null,
                'legacy_id' => 7,
                'source' => 'legacy',
                'store_id' => 1,
                'store_ids' => [1],
                'label' => 'Custom order',
                'version_comment' => null,
                'draft_name' => null,
                'status' => 'legacy',
                'scheduled_at' => null,
                'active_from' => null,
                'active_to' => null,
                'created_by_username' => null,
                'last_edited_by' => null,
                'created_at' => '2026-01-02 10:00:00',
                'updated_at' => '2026-01-03 10:00:00',
                'is_active' => true,
            ],
        ])->execute(['store_id' => 1]);

        self::assertIsArray($answer);
        self::assertSame(1, $answer['store_id']);
        self::assertIsArray($answer['templates']);
        self::assertSame(
            [
                'id' => 'sales_email_order_template',
                'label' => 'New Order',
                'module' => 'Magento_Sales',
                'group' => 'Sales',
                'area' => 'frontend',
                'versions' => [
                    [
                        'draft_id' => 40,
                        'legacy' => false,
                        'legacy_id' => null,
                        'store_id' => 0,
                        'store_ids' => [0],
                        'status' => 'draft',
                        'label' => 'Spring sale',
                        'draft_name' => 'Spring sale',
                        'is_active' => true,
                        'scheduled_at' => null,
                        'active_from' => null,
                        'active_to' => null,
                        'created_by' => 'jane',
                        'last_edited_by' => 'john',
                        'created_at' => '2026-03-01 09:00:00',
                        'updated_at' => '2026-03-02 09:00:00',
                    ],
                    [
                        'draft_id' => null,
                        'legacy' => true,
                        'legacy_id' => 7,
                        'store_id' => 1,
                        'store_ids' => [1],
                        'status' => 'legacy',
                        'label' => 'Custom order',
                        'draft_name' => null,
                        'is_active' => true,
                        'scheduled_at' => null,
                        'active_from' => null,
                        'active_to' => null,
                        'created_by' => null,
                        'last_edited_by' => null,
                        'created_at' => '2026-01-02 10:00:00',
                        'updated_at' => '2026-01-03 10:00:00',
                    ],
                ],
            ],
            $answer['templates'][1]
        );
    }

    public function testAnArgumentTheAbilityDoesNotTakeIsRefusedNamingIt(): void
    {
        self::assertStringContainsString(
            '"query"',
            $this->refusalOf(fn () => $this->ability()->execute(['query' => 'order']))
        );
    }

    /**
     * The ability over an editor that lists three templates, the order template with these versions in store view 1
     *
     * @param array<int, array<string, mixed>> $orderVersions
     * @return TemplateListAbility
     */
    private function ability(array $orderVersions = []): TemplateListAbility
    {
        $templates = $this->createStub(TemplateLoaderInterface::class);
        $templates->method('loadTemplateList')->willReturnCallback(
            static fn (int $storeId = 0): array => self::templateList($storeId === 1 ? $orderVersions : [])
        );

        return new TemplateListAbility(
            new ArgumentReader(),
            $this->templateScope(),
            $templates,
            new VersionSummary()
        );
    }
}
