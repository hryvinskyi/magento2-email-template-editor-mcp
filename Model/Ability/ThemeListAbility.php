<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;
use Magento\Framework\Api\SearchCriteriaBuilder;

/**
 * The MCP ability `email_template_editor.theme.get_list`: the editor's themes, for every store view or for one
 *
 * A theme is given by its id, name, store view and default flag; its stylesheet is not given. For a store view, the
 * themes of that store view and of All Store Views are listed. A caller needs the editor's Themes permission as well
 * as the editor's own.
 */
class ThemeListAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.theme.get_list';
    private const STORE_ID = 'store_id';

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param ThemeRepositoryInterface $themes
     * @param SearchCriteriaBuilder $criteria
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly ThemeRepositoryInterface $themes,
        private readonly SearchCriteriaBuilder $criteria
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @inheritDoc
     */
    public function getTitle(): string
    {
        return 'List the themes of the Email Template Editor';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Lists the Email Template Editor\'s themes: each theme\'s theme_id, name, store view (store_id, 0 for '
            . 'All Store Views) and whether it is the default theme. With store_id, lists the themes of that store '
            . 'view and of All Store Views. A template version names its theme by theme_id, as '
            . 'email_template_editor.template.get gives it; email_template_editor.template.render takes a theme_id '
            . 'to preview a template with that theme.';
    }

    /**
     * @inheritDoc
     */
    public function getCategory(): string
    {
        return 'Hryvinskyi_EmailTemplateEditor';
    }

    /**
     * @inheritDoc
     */
    public function getAccess(): AbilityAccess
    {
        return AbilityAccess::Read;
    }

    /**
     * @inheritDoc
     */
    public function getAclResources(): array
    {
        return ['Hryvinskyi_EmailTemplateEditor::editor', 'Hryvinskyi_EmailTemplateEditor::themes'];
    }

    /**
     * @inheritDoc
     */
    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                self::STORE_ID => [
                    'type' => 'integer',
                    'minimum' => 0,
                    'description' => 'A store view: 0 for All Store Views or the id of a store view. Leave it out to '
                        . 'list every theme.',
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * @inheritDoc
     */
    public function execute(array $arguments): mixed
    {
        $this->arguments->onlyKnown($arguments, [self::STORE_ID]);
        if (($arguments[self::STORE_ID] ?? null) !== null) {
            $storeId = $this->scope->storeId($arguments);
            $this->criteria->addFilter(ThemeInterface::STORE_ID, [$storeId, 0], 'in');
        }

        $themes = [];
        foreach ($this->themes->getList($this->criteria->create())->getItems() as $theme) {
            $themes[] = [
                'theme_id' => $theme->getThemeId(),
                'name' => $theme->getName(),
                'store_id' => $theme->getStoreId(),
                'is_default' => $theme->getIsDefault(),
            ];
        }

        return ['themes' => $themes];
    }
}
