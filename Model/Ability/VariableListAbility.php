<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\VariableChooserProviderInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;

/**
 * The MCP ability `email_template_editor.variable.get_list`: the variables the editor offers for a template
 *
 * Each group keeps its code and label, and each variable its label and the directive the editor inserts for it.
 */
class VariableListAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.variable.get_list';
    private const TEMPLATE_ID = 'template_id';
    private const STORE_ID = 'store_id';

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param VariableChooserProviderInterface $variables
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly VariableChooserProviderInterface $variables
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
        return 'List the variables an email template can insert';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Lists the variables the Email Template Editor offers for one template, in groups: each group\'s code '
            . 'and label, and each variable\'s label and the directive to put into the body or subject, such as '
            . '{{var order.increment_id}}. Read the template\'s body with email_template_editor.template.get.';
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
        return ['Hryvinskyi_EmailTemplateEditor::editor'];
    }

    /**
     * @inheritDoc
     */
    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                self::TEMPLATE_ID => [
                    'type' => 'string',
                    'description' => 'The template\'s identifier, as email_template_editor.template.get_list gives it.',
                ],
                self::STORE_ID => [
                    'type' => 'integer',
                    'minimum' => 0,
                    'description' => 'The store view: 0 for All Store Views (the default) or the id of a store view.',
                ],
            ],
            'required' => [self::TEMPLATE_ID],
            'additionalProperties' => false,
        ];
    }

    /**
     * @inheritDoc
     */
    public function execute(array $arguments): mixed
    {
        $this->arguments->onlyKnown($arguments, [self::TEMPLATE_ID, self::STORE_ID]);
        $templateId = $this->scope->templateId($arguments);
        $storeId = $this->scope->storeId($arguments);

        $groups = [];
        foreach ($this->variables->getVariableGroups($templateId, $storeId) as $group) {
            $variables = [];
            foreach ($group['variables'] as $variable) {
                $variables[] = ['label' => $variable['label'], 'directive' => $variable['value']];
            }
            $groups[] = ['code' => $group['code'], 'label' => $group['label'], 'variables' => $variables];
        }

        return ['groups' => $groups];
    }
}
