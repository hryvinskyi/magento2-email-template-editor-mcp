<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Answer\VersionSummary;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;

/**
 * The MCP ability `email_template_editor.template.get_list`: the editor's templates with the versions of a store view
 *
 * A search keeps the templates whose identifier or label holds every word of it, compared without regard to case;
 * each word may sit in either. A blank or absent search keeps every template.
 */
class TemplateListAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.template.get_list';
    private const STORE_ID = 'store_id';
    private const SEARCH = 'search';

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param TemplateLoaderInterface $templates
     * @param VersionSummary $versions
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly TemplateLoaderInterface $templates,
        private readonly VersionSummary $versions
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
        return 'List the email templates of the Email Template Editor';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Lists the email templates the Email Template Editor can edit: each template\'s identifier (the '
            . 'template_id the other email_template_editor abilities take), label, module, group and area, with the '
            . 'versions it has for the store view. A version is a draft, a scheduled or a published version, '
            . 'addressed by its draft_id; a store view also lists the versions of All Store Views (store_id 0). A '
            . 'version with legacy: true and a legacy_id is a customisation the store keeps in Magento\'s own email '
            . 'templates; read it with email_template_editor.template.get and that legacy_id before editing the '
            . 'template. Read one template, its body and subject, with email_template_editor.template.get.';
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
                self::STORE_ID => [
                    'type' => 'integer',
                    'minimum' => 0,
                    'description' => 'The store view whose versions are listed: 0 for All Store Views (the default) '
                        . 'or the id of a store view.',
                ],
                self::SEARCH => [
                    'type' => 'string',
                    'description' => 'Words the identifier or the label of a template must all hold, in any case. '
                        . 'Leave it out to list every template.',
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
        $this->arguments->onlyKnown($arguments, [self::STORE_ID, self::SEARCH]);
        $storeId = $this->scope->storeId($arguments);
        $words = $this->words($this->arguments->optionalText($arguments, self::SEARCH) ?? '');

        $listed = [];
        foreach ($this->templates->loadTemplateList($storeId) as $group => $templates) {
            foreach ($templates as $template) {
                if (!$this->holdsEveryWord($template['id'] . ' ' . $template['label'], $words)) {
                    continue;
                }

                $versions = [];
                foreach ($template['overrides'] as $summary) {
                    $versions[] = $this->versions->of($summary);
                }

                $listed[] = [
                    'id' => $template['id'],
                    'label' => $template['label'],
                    'module' => $template['module'],
                    'group' => (string) $group,
                    'area' => $template['area'],
                    'versions' => $versions,
                ];
            }
        }

        return ['store_id' => $storeId, 'templates' => $listed];
    }

    /**
     * The words of a search, lowercased
     *
     * @param string $search
     * @return list<string>
     */
    private function words(string $search): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
    }

    /**
     * Whether the text holds every word, without regard to case
     *
     * @param string $text
     * @param list<string> $words
     * @return bool
     */
    private function holdsEveryWord(string $text, array $words): bool
    {
        $text = mb_strtolower($text);
        foreach ($words as $word) {
            if (!str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
