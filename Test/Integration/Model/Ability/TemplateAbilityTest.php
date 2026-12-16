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
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A template read through the MCP server answers the draft the editor stored in the database for the store view
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class TemplateAbilityTest extends TestCase
{
    use CallsAbilities;

    private const TEMPLATE = 'sales_email_order_template';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testTheWorkingDraftOfTheStoreViewIsTheCurrentVersion(): void
    {
        $saver = self::objectManager()->get(TemplateDraftSaverInterface::class);
        self::assertInstanceOf(TemplateDraftSaverInterface::class, $saver);
        $saved = $saver->save(
            self::TEMPLATE,
            1,
            '<p>Thank you for your order, from the integration test.</p>',
            ['template_subject' => 'Your order is in'],
            null,
            false,
            false,
            null
        );
        $this->actAs(AdminRoles::grant(['Hryvinskyi_EmailTemplateEditor::editor'], 990301));

        $answer = self::answerOf(
            $this->call('email_template_editor.template.get', ['template_id' => self::TEMPLATE, 'store_id' => 1])
        );

        self::assertIsArray($answer['current']);
        self::assertSame($saved['entity_id'], $answer['current']['draft_id']);
        self::assertSame('<p>Thank you for your order, from the integration test.</p>', $answer['current']['body']);
        self::assertSame('Your order is in', $answer['current']['subject']);
    }
}
