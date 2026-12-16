<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration;

use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\AdminRoles;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Hryvinskyi\McpServer\Api\Data\InvocationOutcome;
use Hryvinskyi\McpServer\Api\Data\InvocationResultInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Which of the module's abilities the MCP server lets a caller run: read-only mode, on after install, leaves the
 * reading abilities and blocks the draft save; a caller whose role lacks the editor's permission runs none of them
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class AbilityAccessTest extends TestCase
{
    use CallsAbilities;

    private const TEMPLATE = 'sales_email_order_template';
    private const SAVE = 'email_template_editor.draft.save';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '1')]
    public function testReadOnlyModeRunsTheReadingAbilitiesAndBlocksTheDraftSave(): void
    {
        $this->actAs(AdminRoles::grant(
            ['Hryvinskyi_EmailTemplateEditor::editor', 'Hryvinskyi_EmailTemplateEditor::themes'],
            990341
        ));

        $outcomes = [];
        foreach (self::calls() as $name => $arguments) {
            $result = $this->call($name, $arguments);
            $outcomes[$name] = [$result->getOutcome(), $result->getDenialReason()];
        }

        $expected = array_fill_keys(array_keys(self::calls()), [InvocationOutcome::Succeeded, '']);
        $expected[self::SAVE] = [InvocationOutcome::Denied, InvocationResultInterface::DENIAL_READ_ONLY_MODE];
        self::assertSame($expected, $outcomes);
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '0')]
    public function testACallerWithoutTheEditorPermissionIsRefusedEveryAbility(): void
    {
        $this->actAs(AdminRoles::grant(['Magento_Backend::dashboard'], 990342));

        $outcomes = [];
        foreach (self::calls() as $name => $arguments) {
            $result = $this->call($name, $arguments);
            $outcomes[$name] = [$result->getOutcome(), $result->getDenialReason()];
        }

        self::assertSame(
            array_fill_keys(
                array_keys(self::calls()),
                [InvocationOutcome::Denied, InvocationResultInterface::DENIAL_ACL]
            ),
            $outcomes
        );
    }

    /**
     * A call of every ability of the module that runs for a caller with the editor's permissions
     *
     * @return array<string, array<string, mixed>>
     */
    private static function calls(): array
    {
        return [
            'email_template_editor.template.get_list' => [],
            'email_template_editor.template.get' => ['template_id' => self::TEMPLATE],
            'email_template_editor.variable.get_list' => ['template_id' => self::TEMPLATE],
            'email_template_editor.theme.get_list' => [],
            'email_template_editor.template.render' => ['template_id' => self::TEMPLATE, 'content' => '<p>Hello</p>'],
            self::SAVE => ['template_id' => self::TEMPLATE, 'content' => '<p>Hello</p>'],
        ];
    }
}
