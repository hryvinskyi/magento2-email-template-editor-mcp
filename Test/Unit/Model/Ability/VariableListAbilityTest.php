<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\VariableChooserProviderInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\VariableListAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The variables an MCP client can insert into a template: the editor's groups for it, each variable with its label and
 * the directive the editor inserts for it
 */
class VariableListAbilityTest extends TestCase
{
    use StubbedEditorScope;

    public function testTheGroupsHoldEveryVariableWithItsLabelAndTheDirectiveItInserts(): void
    {
        $answer = $this->ability()->execute(['template_id' => 'sales_email_order_template', 'store_id' => 1]);

        self::assertSame(
            [
                'groups' => [
                    [
                        'code' => 'order',
                        'label' => 'Order',
                        'variables' => [
                            ['label' => 'Order Id', 'directive' => '{{var order.increment_id}}'],
                            ['label' => 'Customer Email', 'directive' => '{{var order.customer_email}}'],
                        ],
                    ],
                    [
                        'code' => 'store',
                        'label' => 'Store',
                        'variables' => [
                            ['label' => 'Store Name', 'directive' => '{{var store.frontend_name}}'],
                        ],
                    ],
                ],
            ],
            $answer
        );
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusedCalls')]
    public function testACallTheAbilityCannotAnswerIsRefusedNamingTheArgument(array $arguments, string $named): void
    {
        self::assertStringContainsString(
            '"' . $named . '"',
            $this->refusalOf(fn () => $this->ability()->execute($arguments))
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function refusedCalls(): array
    {
        return [
            'a template the editor does not list' => [['template_id' => 'sales_email_ordr_template'], 'template_id'],
            'an argument the ability does not take' => [
                ['template_id' => 'sales_email_order_template', 'search' => 'order'],
                'search',
            ],
        ];
    }

    /**
     * The ability over an editor that offers two groups for the order template in store view 1
     *
     * @return VariableListAbility
     */
    private function ability(): VariableListAbility
    {
        $variables = $this->createStub(VariableChooserProviderInterface::class);
        $variables->method('getVariableGroups')->willReturnCallback(
            static fn (string $templateId, int $storeId = 0): array => $templateId === 'sales_email_order_template'
                && $storeId === 1
                ? [
                    [
                        'code' => 'order',
                        'label' => 'Order',
                        'variables' => [
                            [
                                'label' => 'Order Id',
                                'value' => '{{var order.increment_id}}',
                                'reference' => 'var order.increment_id',
                            ],
                            [
                                'label' => 'Customer Email',
                                'value' => '{{var order.customer_email}}',
                                'reference' => 'var order.customer_email',
                            ],
                        ],
                    ],
                    [
                        'code' => 'store',
                        'label' => 'Store',
                        'variables' => [
                            [
                                'label' => 'Store Name',
                                'value' => '{{var store.frontend_name}}',
                                'reference' => 'var store.frontend_name',
                            ],
                        ],
                    ],
                ]
                : []
        );

        return new VariableListAbility(new ArgumentReader(), $this->templateScope(), $variables);
    }
}
