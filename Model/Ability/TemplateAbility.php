<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Answer\VersionSummary;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * The MCP ability `email_template_editor.template.get`: one template as the editor opens it for a store view
 *
 * - `current` is the version the editor opens: the one `draft_id` names, else the store view's working draft, else
 *   its publication, each possibly of All Store Views. With none, its body and subject are the template's default
 *   ones and its `draft_id` is null. Its theme and draft name are read from the stored row, since the editor's payload
 *   gives them only for some statuses.
 * - With `legacy_id`, and no managed version for the store view, `current` is that customisation stored in Magento's
 *   own email template table, with `legacy` true and no `draft_id`.
 * - `declared_variables` is the template's declared variables as a list of directive and label. A map keyed by the
 *   directive would put a variable's name where the MCP server's personal-data filter reads keys, and a label under
 *   a key such as `var customer.email` would be hidden.
 * - `drafts` and `published` are summaries without bodies or sample data.
 */
class TemplateAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.template.get';
    private const TEMPLATE_ID = 'template_id';
    private const STORE_ID = 'store_id';
    private const DRAFT_ID = 'draft_id';
    private const LEGACY_ID = 'legacy_id';

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param TemplateVersions $versions
     * @param TemplateLoaderInterface $templates
     * @param TemplateOverrideRepositoryInterface $overrides
     * @param VersionSummary $summaries
     * @param SerializerInterface $serializer
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly TemplateVersions $versions,
        private readonly TemplateLoaderInterface $templates,
        private readonly TemplateOverrideRepositoryInterface $overrides,
        private readonly VersionSummary $summaries,
        private readonly SerializerInterface $serializer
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
        return 'Read one email template of the Email Template Editor';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Reads one email template for a store view: its default body, subject and styles; the version the '
            . 'editor opens as current, with its draft_id, store_id, status, body, subject, custom CSS, theme_id and '
            . 'draft name; summaries of its drafts and of its publication; and the variables it declares. Without '
            . 'draft_id the current version is the store view\'s working draft, else its publication, else the '
            . 'default (current.draft_id null). A store view can show a version of All Store Views (current.store_id '
            . '0). Send current.draft_id, or current.legacy_id for a legacy customisation, to '
            . 'email_template_editor.draft.save so that a new MCP draft starts from this version. A template that '
            . 'email_template_editor.template.get_list lists with a legacy_id holds a customisation of the store: '
            . 'read it with that legacy_id before editing the template. Find templates and versions with '
            . 'email_template_editor.template.get_list and the variables to insert with '
            . 'email_template_editor.variable.get_list.';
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
                self::DRAFT_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'A version to read as current: a draft, scheduled or published version of the '
                        . 'template in the store view or in All Store Views. Leave it out to read the version the '
                        . 'editor opens.',
                ],
                self::LEGACY_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'A legacy customisation of the template to read as current when the store view '
                        . 'has no managed version. Not together with draft_id.',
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
        $this->arguments->onlyKnown(
            $arguments,
            [self::TEMPLATE_ID, self::STORE_ID, self::DRAFT_ID, self::LEGACY_ID]
        );
        $templateId = $this->scope->templateId($arguments);
        $storeId = $this->scope->storeId($arguments);
        $draftId = $this->arguments->optionalId($arguments, self::DRAFT_ID);
        $legacyId = $this->arguments->optionalId($arguments, self::LEGACY_ID);
        if ($draftId !== null && $legacyId !== null) {
            throw new LocalizedException(__(
                'The arguments "%1" and "%2" cannot be sent together. Send one of them.',
                self::DRAFT_ID,
                self::LEGACY_ID
            ));
        }

        $version = $draftId === null ? null : $this->versions->versionOf($templateId, $storeId, $draftId);
        if ($legacyId !== null) {
            $this->versions->legacyOf($templateId, $legacyId);
        }

        $payload = $this->templates->loadTemplate($templateId, $storeId, $draftId, false, $legacyId);
        $entityId = $this->id($payload['entity_id'] ?? null);
        if ($version === null && $entityId !== null) {
            $version = $this->overrides->getById($entityId);
        }
        $status = $this->text($payload['status'] ?? null);

        return [
            'id' => $templateId,
            'label' => $this->text($payload['label'] ?? null),
            'module' => $this->text($payload['module'] ?? null),
            'area' => $this->text($payload['area'] ?? null),
            'store_id' => $storeId,
            'default' => [
                'body' => $this->text($payload['default_content'] ?? null),
                'subject' => $this->text($payload['default_subject'] ?? null),
                'styles' => $this->text($payload['default_styles'] ?? null),
            ],
            'current' => [
                'draft_id' => $entityId,
                'legacy' => ($payload['is_legacy_seed'] ?? false) === true,
                'legacy_id' => $this->id($payload['legacy_id'] ?? null),
                'store_id' => $this->id($payload['store_id'] ?? null) ?? $storeId,
                'status' => $status === '' ? null : $status,
                'body' => $this->text($payload['content'] ?? null),
                'subject' => $this->text($payload['subject'] ?? null),
                'custom_css' => $this->text($payload['custom_css'] ?? null),
                'theme_id' => $version?->getThemeId(),
                'draft_name' => $version?->getDraftName(),
            ],
            'declared_variables' => $this->declaredVariables($this->text($payload['variables'] ?? null)),
            'drafts' => $this->summariesOf($payload['drafts'] ?? []),
            'published' => is_array($payload['published'] ?? null) ? $this->summaries->of($payload['published']) : null,
        ];
    }

    /**
     * The variables a template declares, as a list of directive and label
     *
     * @param string $declared The template's declared variables: a JSON object of labels keyed by directive
     * @return list<array{directive: string, label: string}> Empty when the text is no JSON object
     */
    private function declaredVariables(string $declared): array
    {
        try {
            $labels = $this->serializer->unserialize($declared);
        } catch (\InvalidArgumentException) {
            return [];
        }
        if (!is_array($labels) || array_is_list($labels)) {
            return [];
        }

        $variables = [];
        foreach ($labels as $directive => $label) {
            if (is_string($label)) {
                $variables[] = ['directive' => (string) $directive, 'label' => $label];
            }
        }

        return $variables;
    }

    /**
     * The summaries of the versions of a payload's list
     *
     * @param mixed $versions
     * @return list<array<string, scalar|list<int>|null>>
     */
    private function summariesOf(mixed $versions): array
    {
        $summaries = [];
        foreach (is_array($versions) ? $versions : [] as $version) {
            if (is_array($version)) {
                $summaries[] = $this->summaries->of($version);
            }
        }

        return $summaries;
    }

    /**
     * A row id of the payload, or null when there is none
     *
     * @param mixed $value
     * @return int|null
     */
    private function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * A text of the payload, or empty text when there is none
     *
     * @param mixed $value
     * @return string
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
