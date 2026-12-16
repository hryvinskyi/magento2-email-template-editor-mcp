<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\EditorContentRendererInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Preview\RecordFreePreview;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * The MCP ability `email_template_editor.template.render`: a preview of a template, rendered the way the editor's own
 * preview renders it
 *
 * - The call renders either a stored version (`draft_id`) as it is stored, with its subject, custom CSS, compiled
 *   utility CSS and theme, or the `content` it sends with its own `subject` and `custom_css`. Exactly one of the two
 *   is sent; a subject or custom CSS sent with a stored version is refused rather than silently dropped.
 * - Sent content has no utility CSS: the editor compiles it only in the administrator's browser.
 * - The theme is the one `theme_id` names; else the stored version's, when that theme still exists; else none, and
 *   the editor's renderer uses the store's default theme.
 * - The sample data is the source `sample_data.source` names (mock when left out), the record it is pointed at and
 *   the variables typed over it, sent to the renderer as a JSON object.
 * - The body and subject that will be rendered pass the preview rule of personal data before anything renders.
 * - The answer is the rendered subject and HTML body.
 */
class RenderAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.template.render';
    private const TEMPLATE_ID = 'template_id';
    private const STORE_ID = 'store_id';
    private const DRAFT_ID = 'draft_id';
    private const CONTENT = 'content';
    private const SUBJECT = 'subject';
    private const CUSTOM_CSS = 'custom_css';
    private const THEME_ID = 'theme_id';
    private const SAMPLE_DATA = 'sample_data';
    private const SOURCE = 'source';
    private const ENTITY_ID = 'entity_id';
    private const VARIABLES = 'variables';
    private const DEFAULT_SOURCE = 'mock';

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param TemplateVersions $versions
     * @param ThemeRepositoryInterface $themes
     * @param RecordFreePreview $preview
     * @param EditorContentRendererInterface $renderer
     * @param SerializerInterface $serializer
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly TemplateVersions $versions,
        private readonly ThemeRepositoryInterface $themes,
        private readonly RecordFreePreview $preview,
        private readonly EditorContentRendererInterface $renderer,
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
        return 'Render a preview of an email template of the Email Template Editor';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Renders an email template the way the Email Template Editor\'s preview does and answers the rendered '
            . 'subject and HTML body, with the custom CSS inlined. Send either draft_id, to render a stored version '
            . 'as it is stored, or content (with subject and custom_css), to render a body that is not saved; not '
            . 'both. A stored version keeps the utility CSS the editor last compiled for it, so a draft written '
            . 'through email_template_editor.draft.save is styled by the utility classes of its earlier body until '
            . 'it is opened in the editor. Utility classes do not style unsaved content at all: use inline styles '
            . 'and custom_css. The variables come from a sample data source (sample_data.source, mock by default). '
            . 'While the MCP server hides personal data from this ability, only sources that read no stored record '
            . 'are accepted (mock and custom), and a body or subject with a {{block}} or {{widget}} directive, or a '
            . '{{layout}} directive outside a mock preview\'s body, is refused. Find templates and versions with '
            . 'email_template_editor.template.get_list, read a template with email_template_editor.template.get, '
            . 'and find themes with email_template_editor.theme.get_list.';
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
                    'description' => 'The store view to render for: 0 for All Store Views (the default, rendered as '
                        . 'the default store view) or the id of a store view.',
                ],
                self::DRAFT_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'A stored version to render as it is stored: a draft, scheduled or published '
                        . 'version of the template in the store view or in All Store Views. Not together with '
                        . 'content, subject or custom_css.',
                ],
                self::CONTENT => [
                    'type' => 'string',
                    'description' => 'A template body to render, which need not be saved. Not together with draft_id.',
                ],
                self::SUBJECT => [
                    'type' => 'string',
                    'description' => 'The subject to render with content. Leave it out to render no subject.',
                ],
                self::CUSTOM_CSS => [
                    'type' => 'string',
                    'description' => 'CSS to inline into the body rendered from content.',
                ],
                self::THEME_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'The theme to render with, as email_template_editor.theme.get_list gives it. '
                        . 'Leave it out to use the stored version\'s theme, else the store\'s default theme.',
                ],
                self::SAMPLE_DATA => [
                    'type' => 'object',
                    'description' => 'Where the template\'s variables come from.',
                    'properties' => [
                        self::SOURCE => [
                            'type' => 'string',
                            'description' => 'The sample data source: mock (the default) invents its records, custom '
                                . 'takes only the variables sent; last_order, last_customer and specific_order read '
                                . 'stored records and are refused while personal data is hidden from this ability.',
                        ],
                        self::ENTITY_ID => [
                            'type' => 'string',
                            'description' => 'The record a source that reads one is pointed at, such as an order id.',
                        ],
                        self::VARIABLES => [
                            'type' => 'object',
                            'description' => 'Variable values typed over the sample, by variable name.',
                        ],
                    ],
                    'additionalProperties' => false,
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
        $this->arguments->onlyKnown($arguments, [
            self::TEMPLATE_ID,
            self::STORE_ID,
            self::DRAFT_ID,
            self::CONTENT,
            self::SUBJECT,
            self::CUSTOM_CSS,
            self::THEME_ID,
            self::SAMPLE_DATA,
        ]);
        $sampleData = $this->arguments->optionalObject($arguments, self::SAMPLE_DATA) ?? [];
        $this->arguments->onlyKnown($sampleData, [self::SOURCE, self::ENTITY_ID, self::VARIABLES], self::SAMPLE_DATA);

        $templateId = $this->scope->templateId($arguments);
        $storeId = $this->scope->storeId($arguments);
        $draftId = $this->arguments->optionalId($arguments, self::DRAFT_ID);
        $content = $this->arguments->optionalText($arguments, self::CONTENT);
        if (($draftId === null) === ($content === null)) {
            throw new LocalizedException(__(
                'Send exactly one of the arguments "%1" and "%2": a stored version to render, or a body to render.',
                self::DRAFT_ID,
                self::CONTENT
            ));
        }

        $version = $draftId === null ? null : $this->storedVersion($arguments, $templateId, $storeId, $draftId);
        $body = $version === null ? (string) $content : (string) $version->getTemplateContent();
        $subject = $version === null
            ? $this->arguments->optionalText($arguments, self::SUBJECT) ?? ''
            : (string) $version->getTemplateSubject();
        $themeCss = $this->themeCss($arguments, $version);

        $sampleArguments = $this->byPath($sampleData);
        $source = $this->arguments->optionalText($sampleArguments, $this->samplePath(self::SOURCE))
            ?? self::DEFAULT_SOURCE;
        $entityId = $this->arguments->optionalText($sampleArguments, $this->samplePath(self::ENTITY_ID));
        $variables = $this->arguments->optionalObject($sampleArguments, $this->samplePath(self::VARIABLES));

        $this->preview->check(self::NAME, $source, $body, $subject);

        $rendered = $this->renderer->render(
            $templateId,
            $storeId,
            $body,
            $subject,
            [
                'provider_code' => $source,
                'entity_id' => $entityId,
                'custom_variables' => $variables === null ? null : $this->json($variables),
            ],
            [
                'custom_css' => $version === null
                    ? $this->arguments->optionalText($arguments, self::CUSTOM_CSS)
                    : $version->getCustomCss(),
                'tailwind_css' => $version?->getTailwindCss(),
                'theme_css' => $themeCss,
            ]
        );

        return ['subject' => $rendered['subject'], 'body' => $rendered['body']];
    }

    /**
     * The stored version a `draft_id` names, for a call that sends nothing that would be rendered in its place
     *
     * @param array<string, mixed> $arguments
     * @param string $templateId
     * @param int $storeId
     * @param int $draftId
     * @return TemplateOverrideInterface
     * @throws LocalizedException When the call sends a subject or custom CSS, or the id names no version of it
     */
    private function storedVersion(
        array $arguments,
        string $templateId,
        int $storeId,
        int $draftId
    ): TemplateOverrideInterface {
        foreach ([self::SUBJECT, self::CUSTOM_CSS] as $name) {
            if (($arguments[$name] ?? null) !== null) {
                throw new LocalizedException(__(
                    'The argument "%1" cannot be sent with "%2": a stored version is rendered as it is stored. To '
                    . 'preview changes, send them with "%3" and without "%2".',
                    $name,
                    self::DRAFT_ID,
                    self::CONTENT
                ));
            }
        }

        return $this->versions->versionOf($templateId, $storeId, $draftId);
    }

    /**
     * The stylesheet of the theme the preview is shown with: the one the call names, else the stored version's
     *
     * @param array<string, mixed> $arguments
     * @param TemplateOverrideInterface|null $version
     * @return string|null Null when no theme is named, so the editor's renderer uses the store's default theme
     * @throws LocalizedException When `theme_id` names no theme
     */
    private function themeCss(array $arguments, ?TemplateOverrideInterface $version): ?string
    {
        $themeId = $this->arguments->optionalId($arguments, self::THEME_ID);
        if ($themeId !== null) {
            try {
                return $this->themes->getById($themeId)->getThemeCss();
            } catch (NoSuchEntityException) {
                throw new LocalizedException(__(
                    'The argument "%1" names no theme. Look the themes up with %2.',
                    self::THEME_ID,
                    'email_template_editor.theme.get_list'
                ));
            }
        }

        $storedThemeId = $version?->getThemeId();
        if ($storedThemeId === null) {
            return null;
        }

        try {
            return $this->themes->getById($storedThemeId)->getThemeCss();
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    /**
     * The members of `sample_data` keyed by their full argument path, so a refusal names `sample_data.source`
     *
     * @param array<string, mixed> $sampleData
     * @return array<string, mixed>
     */
    private function byPath(array $sampleData): array
    {
        $byPath = [];
        foreach ($sampleData as $name => $value) {
            $byPath[$this->samplePath($name)] = $value;
        }

        return $byPath;
    }

    /**
     * The full argument path of a member of `sample_data`
     *
     * @param string $name
     * @return string
     */
    private function samplePath(string $name): string
    {
        return self::SAMPLE_DATA . '.' . $name;
    }

    /**
     * The variables as the JSON object the editor's renderer merges over the sample
     *
     * @param array<string, mixed> $variables
     * @return string
     */
    private function json(array $variables): string
    {
        $encoded = $this->serializer->serialize($variables);

        return is_string($encoded) ? $encoded : '{}';
    }
}
