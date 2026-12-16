<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\AdminRoles;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Hryvinskyi\McpServer\Api\Data\InvocationOutcome;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A preview rendered through the MCP server by the editor's own renderer, under the store's personal-data policy
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class RenderAbilityTest extends TestCase
{
    use CallsAbilities;

    private const ABILITY = 'email_template_editor.template.render';
    private const TEMPLATE = 'sales_email_order_template';
    private const EDITOR = 'Hryvinskyi_EmailTemplateEditor::editor';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testSentContentRendersWithTheStoreNameAndItsCustomCssInline(): void
    {
        $this->actAs(AdminRoles::grant([self::EDITOR], 990341));

        $answer = self::answerOf($this->call(self::ABILITY, [
            'template_id' => self::TEMPLATE,
            'store_id' => 1,
            'content' => '<p class="greet">Welcome to {{var store.frontend_name}}</p>',
            'subject' => 'Your order from {{var store.frontend_name}}',
            'custom_css' => '.greet { letter-spacing: 3px; }',
            'sample_data' => ['source' => 'mock'],
        ]));

        $storeName = $this->frontendNameOfStoreView(1);
        self::assertSame('Your order from ' . $storeName, $answer['subject']);
        self::assertIsString($answer['body']);
        self::assertStringContainsString('Welcome to ' . $storeName, $answer['body']);
        self::assertStringNotContainsString('{{var', $answer['body']);
        self::assertMatchesRegularExpression('/style="[^"]*letter-spacing:\s*3px/', $answer['body']);
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testASourceThatReadsStoredRecordsIsRefusedWhilePersonalDataIsHidden(): void
    {
        $this->actAs(AdminRoles::grant([self::EDITOR], 990342));

        $result = $this->call(self::ABILITY, [
            'template_id' => self::TEMPLATE,
            'content' => '<p>{{var order_id}}</p>',
            'sample_data' => ['source' => 'last_order'],
        ]);

        self::assertSame(InvocationOutcome::Failed, $result->getOutcome());
        self::assertStringContainsString('Personal data is hidden from this ability', $result->getMessage());
        self::assertStringContainsString('mock', $result->getMessage());
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/personal_data/hide', '0')]
    #[DataFixture('Magento/Sales/_files/order.php')]
    public function testWithPersonalDataShownTheLastOrderSourceRendersThatOrder(): void
    {
        $incrementId = $this->renameFixtureOrder('MCP-PREVIEW-7001');
        $this->actAs(AdminRoles::grant([self::EDITOR], 990343));

        $answer = self::answerOf($this->call(self::ABILITY, [
            'template_id' => self::TEMPLATE,
            'store_id' => 1,
            'content' => '<p>Order {{var order.increment_id}}</p>',
            'sample_data' => ['source' => 'last_order'],
        ]));

        self::assertIsString($answer['body']);
        self::assertStringContainsString('Order ' . $incrementId, $answer['body']);
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testAStoredDraftRendersWithItsOwnBodyAndSubject(): void
    {
        $saver = self::objectManager()->get(TemplateDraftSaverInterface::class);
        self::assertInstanceOf(TemplateDraftSaverInterface::class, $saver);
        $saved = $saver->save(
            self::TEMPLATE,
            1,
            '<p>Stored for the preview</p>',
            ['template_subject' => 'Stored subject of {{var store.frontend_name}}'],
            null,
            false,
            false,
            null
        );
        $this->actAs(AdminRoles::grant([self::EDITOR], 990344));

        $answer = self::answerOf($this->call(
            self::ABILITY,
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => $saved['entity_id']]
        ));

        self::assertSame('Stored subject of ' . $this->frontendNameOfStoreView(1), $answer['subject']);
        self::assertIsString($answer['body']);
        self::assertStringContainsString('Stored for the preview', $answer['body']);
    }

    /**
     * The name a store view shows its customers
     *
     * @param int $storeId
     * @return string
     */
    private function frontendNameOfStoreView(int $storeId): string
    {
        $stores = self::objectManager()->get(StoreManagerInterface::class);
        self::assertInstanceOf(StoreManagerInterface::class, $stores);
        $store = $stores->getStore($storeId);
        self::assertInstanceOf(Store::class, $store);

        return (string) $store->getFrontendName();
    }

    /**
     * Give the fixture's order an increment id no sample order of the editor carries
     *
     * @param string $incrementId
     * @return string
     */
    private function renameFixtureOrder(string $incrementId): string
    {
        $order = self::objectManager()->create(Order::class);
        self::assertInstanceOf(Order::class, $order);
        $order->loadByIncrementId('100000001');
        self::assertNotNull($order->getId());
        $order->setIncrementId($incrementId);
        $orders = self::objectManager()->get(OrderRepositoryInterface::class);
        self::assertInstanceOf(OrderRepositoryInterface::class, $orders);
        $orders->save($order);

        return $incrementId;
    }
}
