<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture;

use Hryvinskyi\EmailTemplateEditor\Api\DeclaredTemplatesInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;

/**
 * The template and store checks of an ability, over an editor that declares three templates and a store repository
 * that holds store view 1 only
 */
trait StubbedEditorScope
{
    /**
     * The editor's template list: two groups, three templates
     *
     * @param array<int, array<string, mixed>> $orderVersions Version summaries of the order template
     * @return array<string, array<int, array{
     *     id: string,
     *     label: string,
     *     module: string,
     *     area: string,
     *     overrides: array<int, array<string, mixed>>
     * }>>
     */
    private static function templateList(array $orderVersions = []): array
    {
        return [
            'Customer' => [
                [
                    'id' => 'customer_create_account_email_template',
                    'label' => 'New Account',
                    'module' => 'Magento_Customer',
                    'area' => 'frontend',
                    'overrides' => [],
                ],
            ],
            'Sales' => [
                [
                    'id' => 'sales_email_order_template',
                    'label' => 'New Order',
                    'module' => 'Magento_Sales',
                    'area' => 'frontend',
                    'overrides' => $orderVersions,
                ],
                [
                    'id' => 'sales_email_order_comment_template',
                    'label' => 'Order Update',
                    'module' => 'Magento_Sales',
                    'area' => 'frontend',
                    'overrides' => [],
                ],
            ],
        ];
    }

    /**
     * The scope checks over the templates of the list above, compared exactly, and a store repository that holds store
     * view 1 only
     *
     * @return TemplateScope
     */
    private function templateScope(): TemplateScope
    {
        $declared = [];
        foreach (self::templateList() as $group) {
            foreach ($group as $template) {
                $declared[] = $template['id'];
            }
        }

        $store = $this->createStub(StoreInterface::class);
        $stores = $this->createStub(StoreRepositoryInterface::class);
        $stores->method('getById')->willReturnCallback(
            static function (int $id) use ($store): StoreInterface {
                if ($id !== 1) {
                    throw new NoSuchEntityException(__('No such store.'));
                }

                return $store;
            }
        );

        $declaredTemplates = $this->createStub(DeclaredTemplatesInterface::class);
        $declaredTemplates->method('isDeclared')->willReturnCallback(
            static fn (string $identifier): bool => in_array($identifier, $declared, true)
        );

        return new TemplateScope(new ArgumentReader(), $declaredTemplates, $stores);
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
