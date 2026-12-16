<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Model\Ability;

use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\AdminRoles;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The template list read through the MCP server searches the templates the store's modules declare
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class TemplateListAbilityTest extends TestCase
{
    use CallsAbilities;

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testASearchForNewOrderListsTheNewOrderTemplate(): void
    {
        $this->actAs(AdminRoles::grant(['Hryvinskyi_EmailTemplateEditor::editor'], 990311));

        $answer = self::answerOf(
            $this->call('email_template_editor.template.get_list', ['search' => 'new order'])
        );

        self::assertIsArray($answer['templates']);
        self::assertContains('sales_email_order_template', array_column($answer['templates'], 'id'));
    }
}
