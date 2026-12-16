<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration;

use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Model\Source\Pool\PoolAbilitySource;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every ability of the module reaches the MCP server's catalog from the pool registration, with the access that
 * decides whether read-only mode blocks it and the editor permissions a caller needs
 */
#[AppArea('webapi_rest')]
class AbilityRegistrationTest extends TestCase
{
    use CallsAbilities;

    /**
     * @param list<string> $aclResources
     */
    #[DataProvider('abilities')]
    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testTheAbilityIsInTheCatalogWithItsAccessAndPermissions(
        string $name,
        AbilityAccess $access,
        array $aclResources
    ): void {
        $ability = $this->catalog()->get($name);

        self::assertSame(PoolAbilitySource::CODE, $ability->getSource());
        self::assertSame($access, $ability->getAccess());
        self::assertSame($aclResources, $ability->getAclResources());
    }

    /**
     * @return array<string, array{string, AbilityAccess, list<string>}>
     */
    public static function abilities(): array
    {
        return [
            'the template list' => [
                'email_template_editor.template.get_list',
                AbilityAccess::Read,
                ['Hryvinskyi_EmailTemplateEditor::editor'],
            ],
            'one template' => [
                'email_template_editor.template.get',
                AbilityAccess::Read,
                ['Hryvinskyi_EmailTemplateEditor::editor'],
            ],
            'the variables of a template' => [
                'email_template_editor.variable.get_list',
                AbilityAccess::Read,
                ['Hryvinskyi_EmailTemplateEditor::editor'],
            ],
            'the themes' => [
                'email_template_editor.theme.get_list',
                AbilityAccess::Read,
                ['Hryvinskyi_EmailTemplateEditor::editor', 'Hryvinskyi_EmailTemplateEditor::themes'],
            ],
            'the preview' => [
                'email_template_editor.template.render',
                AbilityAccess::Read,
                ['Hryvinskyi_EmailTemplateEditor::editor'],
            ],
            'the draft save' => [
                'email_template_editor.draft.save',
                AbilityAccess::Write,
                ['Hryvinskyi_EmailTemplateEditor::editor'],
            ],
        ];
    }
}
