<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterfaceFactory;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\AdminRoles;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Hryvinskyi\McpServer\Api\Data\InvocationOutcome;
use Hryvinskyi\McpServer\Api\Data\InvocationResultInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The editor's themes read through the MCP server: only by a caller the editor's Themes permission allows, and for a
 * store view the themes of that store view and of All Store Views
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class ThemeListAbilityTest extends TestCase
{
    use CallsAbilities;

    private const THEMES = 'email_template_editor.theme.get_list';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testACallerTheEditorAllowsButNotItsThemesIsRefused(): void
    {
        $this->actAs(AdminRoles::grant(['Hryvinskyi_EmailTemplateEditor::editor'], 990331));

        $result = $this->call(self::THEMES, []);

        self::assertSame(InvocationOutcome::Denied, $result->getOutcome());
        self::assertSame(InvocationResultInterface::DENIAL_ACL, $result->getDenialReason());
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testAStoreViewListsItsOwnThemesAndThoseOfAllStoreViews(): void
    {
        $this->storeTheme('MCP test theme of all store views', 0);
        $this->storeTheme('MCP test theme of store view 1', 1);
        $this->storeTheme('MCP test theme of store view 2', 2);
        $this->actAs(AdminRoles::grant(
            ['Hryvinskyi_EmailTemplateEditor::editor', 'Hryvinskyi_EmailTemplateEditor::themes'],
            990332
        ));

        $forStoreView = $this->namesOfTestThemes(self::answerOf($this->call(self::THEMES, ['store_id' => 1])));
        $everywhere = $this->namesOfTestThemes(self::answerOf($this->call(self::THEMES, [])));

        self::assertSame(
            ['MCP test theme of all store views', 'MCP test theme of store view 1'],
            $forStoreView
        );
        self::assertSame(
            [
                'MCP test theme of all store views',
                'MCP test theme of store view 1',
                'MCP test theme of store view 2',
            ],
            $everywhere
        );
    }

    /**
     * The names of this test's themes in an answer, sorted
     *
     * @param array<mixed> $answer
     * @return list<string>
     */
    private function namesOfTestThemes(array $answer): array
    {
        self::assertIsArray($answer['themes']);
        $names = [];
        foreach ($answer['themes'] as $theme) {
            self::assertIsArray($theme);
            $name = $theme['name'];
            if (is_string($name) && str_starts_with($name, 'MCP test theme')) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    /**
     * Store a theme of the store view
     *
     * @param string $name
     * @param int $storeId
     * @return void
     */
    private function storeTheme(string $name, int $storeId): void
    {
        $factory = self::objectManager()->get(ThemeInterfaceFactory::class);
        self::assertInstanceOf(ThemeInterfaceFactory::class, $factory);
        $repository = self::objectManager()->get(ThemeRepositoryInterface::class);
        self::assertInstanceOf(ThemeRepositoryInterface::class, $repository);

        $theme = $factory->create();
        $theme->setName($name);
        $theme->setStoreId($storeId);
        $theme->setThemeCss('@theme { --color-brand: #c00; }');
        $theme->setIsDefault(false);
        $repository->save($theme);
    }
}
