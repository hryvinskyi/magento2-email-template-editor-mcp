<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\ThemeListAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SearchCriteriaInterface;
use Magento\Framework\Api\SearchResultsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The editor's themes as an MCP client reads them: which themes there are and where they apply, never their stylesheet
 */
class ThemeListAbilityTest extends TestCase
{
    use StubbedEditorScope;

    public function testEachThemeIsGivenWithItsIdNameStoreViewAndDefaultFlagButNotItsStylesheet(): void
    {
        self::assertSame(
            [
                'themes' => [
                    ['theme_id' => 1, 'name' => 'Brand', 'store_id' => 0, 'is_default' => true],
                    ['theme_id' => 2, 'name' => 'Winter', 'store_id' => 1, 'is_default' => false],
                ],
            ],
            $this->ability()->execute([])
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
            'a store view that does not exist' => [['store_id' => 7], 'store_id'],
            'an argument the ability does not take' => [['theme_id' => 1], 'theme_id'],
        ];
    }

    /**
     * The ability over a repository that holds two themes, each with a stylesheet
     *
     * @return ThemeListAbility
     */
    private function ability(): ThemeListAbility
    {
        $themes = $this->createStub(ThemeRepositoryInterface::class);
        $results = $this->createStub(SearchResultsInterface::class);
        $results->method('getItems')->willReturn([
            $this->theme(1, 'Brand', 0, true),
            $this->theme(2, 'Winter', 1, false),
        ]);
        $themes->method('getList')->willReturn($results);

        $criteria = $this->createStub(SearchCriteriaBuilder::class);
        $criteria->method('addFilter')->willReturnSelf();
        $criteria->method('create')->willReturn($this->createStub(SearchCriteriaInterface::class));

        return new ThemeListAbility(
            new ArgumentReader(),
            $this->templateScope(),
            $themes,
            $criteria
        );
    }

    /**
     * A theme with a stylesheet
     *
     * @param int $id
     * @param string $name
     * @param int $storeId
     * @param bool $isDefault
     * @return ThemeInterface
     */
    private function theme(int $id, string $name, int $storeId, bool $isDefault): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getThemeId')->willReturn($id);
        $theme->method('getName')->willReturn($name);
        $theme->method('getStoreId')->willReturn($storeId);
        $theme->method('getIsDefault')->willReturn($isDefault);
        $theme->method('getThemeCss')->willReturn('@theme { --color-brand: #c00; }');

        return $theme;
    }
}
