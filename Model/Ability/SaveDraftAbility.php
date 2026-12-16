<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\DraftInPlaceWriterInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\DraftNotWritableException;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\CallerAuthor;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Draft\DraftTarget;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\McpServer\Api\Data\AbilityAccess;
use Hryvinskyi\McpServer\Api\PoolAbilityInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * The MCP ability `email_template_editor.draft.save`: stores a body as a draft of a template, never published
 *
 * - The draft written into is the target rule's: the draft of the store view the call names, a new draft of the name
 *   it gives, or the store view's MCP draft while its last editor is the account the call is made as, as recorded
 *   through MCP, else a new MCP draft. The working draft an administrator may have open, and an MCP draft an
 *   administrator edited in the editor or another account or integration saved into, are never reached unless the
 *   call names them. Clients that call as the same administrator account share that account's MCP draft.
 * - A draft that exists is written into that row only, and never redirected into the working draft. A draft the call
 *   names that stopped being a draft of the template in the store view (an administrator published or deleted it
 *   meanwhile) is refused with the editor's message and nothing is written.
 * - The MCP draft is written only while, under the editor's lock, its last editor is still the caller. When it is not
 *   (someone edited it since the target rule read it), or it is no longer a draft of the store view (published or
 *   deleted meanwhile), nothing is written into it and a new MCP draft is started instead, which the answer says
 *   (started_new). Only the editor's refusal does that, the refusal that says the draft stopped being the caller's.
 *   The save never moves to another of the drafts that remain, an older MCP draft the caller edited last included:
 *   the client did not read it. A refused write into a draft the client named reaches the client.
 * - A write the editor could not store (the database failed it) is no refusal: the draft is still the caller's. It
 *   reaches the client as it failed, and nothing else is written; no new MCP draft is started for it.
 * - A subject or a draft's name longer than the editor stores is refused rather than cut short when it is stored.
 * - A client writes only the body, subject, custom CSS, theme and the name of a new draft. Every other column of the
 *   draft (the compiled utility CSS, the schedule dates, the sample data settings) is the editor screen's and is never
 *   sent. A field left out keeps its stored value; a subject or custom CSS sent empty clears it.
 * - A draft's name is the editor's to change, and the editor's saver never removes one and ignores the named version
 *   when a new draft is forced, so a name is taken only for a new draft and a new draft never together with a named
 *   version.
 * - The save is recorded under the caller: an administrator by id and "<username> (MCP)", so that it is told apart from
 *   the same administrator's own edit in the editor; an integration by its name.
 * - Every argument is checked before the save, so a refused call writes nothing.
 */
class SaveDraftAbility implements PoolAbilityInterface
{
    private const NAME = 'email_template_editor.draft.save';
    private const TEMPLATE_ID = 'template_id';
    private const STORE_ID = 'store_id';
    private const CONTENT = 'content';
    private const SUBJECT = 'subject';
    private const CUSTOM_CSS = 'custom_css';
    private const THEME_ID = 'theme_id';
    private const DRAFT_ID = 'draft_id';
    private const LEGACY_ID = 'legacy_id';
    private const NEW_DRAFT = 'new_draft';
    private const DRAFT_NAME = 'draft_name';

    /**
     * The characters the editor stores for a subject and for a draft's name
     */
    private const TEXT_LENGTH = 255;

    /**
     * @param ArgumentReader $arguments
     * @param TemplateScope $scope
     * @param TemplateVersions $versions
     * @param ThemeRepositoryInterface $themes
     * @param DraftTarget $targets
     * @param TemplateDraftSaverInterface $saver
     * @param DraftInPlaceWriterInterface $writer
     * @param CallerAuthor $author
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly TemplateScope $scope,
        private readonly TemplateVersions $versions,
        private readonly ThemeRepositoryInterface $themes,
        private readonly DraftTarget $targets,
        private readonly TemplateDraftSaverInterface $saver,
        private readonly DraftInPlaceWriterInterface $writer,
        private readonly CallerAuthor $author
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
        return 'Save a draft of an email template of the Email Template Editor';
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return 'Stores an email template body as a draft for a store view. It never publishes: an administrator '
            . 'reviews the draft and publishes it in Marketing > Communications > Email Template Editor. Without '
            . 'draft_id the body goes to the template\'s draft named "' . DraftTarget::MCP_DRAFT_NAME . '" in that '
            . 'store view: the first save creates it as a copy of the version email_template_editor.template.get '
            . 'showed (send that version\'s draft_id, or legacy_id for a legacy customisation), and later saves '
            . 'write into it, so a save never overwrites the working draft an administrator may have open. The MCP '
            . 'draft is written into only while its last editor is the administrator account or integration this '
            . 'call is made as, through MCP: once an administrator has edited it in the editor, or another account '
            . 'or integration has saved into it, or it was published or deleted while the save waited, the save '
            . 'starts a new MCP draft and leaves that one as it is (started_new: true). Clients that call as the '
            . 'same administrator account share its MCP draft. An administrator who renames that draft also makes '
            . 'the next save start a new one. A draft_id of a draft of the same store view writes into that draft, '
            . 'whoever edited it last; when that draft is no longer a draft of the store view (an administrator '
            . 'published or deleted it meanwhile) the save is refused and writes nothing: read the template again. '
            . 'A draft_id of a scheduled or published version, or of All Store Views on a store view, is where the '
            . 'MCP draft starts from (forked: true). new_draft with draft_name starts a draft of its own. The body '
            . 'is sent whole every time: read it with email_template_editor.template.get, change it, and send it '
            . 'back. Fields left out keep their stored values; a subject or custom_css sent empty clears it. The '
            . 'subject and draft_name are at most 255 characters. Utility classes are compiled when the draft is '
            . 'opened in the editor.';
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
        return AbilityAccess::Write;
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
                self::CONTENT => [
                    'type' => 'string',
                    'description' => 'The whole template body. Not blank.',
                ],
                self::SUBJECT => [
                    'type' => 'string',
                    'maxLength' => self::TEXT_LENGTH,
                    'description' => 'The subject, at most 255 characters. Leave it out to keep the stored one; send '
                        . 'it empty to clear it.',
                ],
                self::CUSTOM_CSS => [
                    'type' => 'string',
                    'description' => 'CSS inlined into the email. Leave it out to keep the stored CSS; send it empty '
                        . 'to clear it.',
                ],
                self::THEME_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'The theme of the draft, as email_template_editor.theme.get_list gives it. Leave '
                        . 'it out to keep the stored theme.',
                ],
                self::DRAFT_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'The version read with email_template_editor.template.get (current.draft_id). A '
                        . 'draft of this store view is written into; any other version is where the MCP draft '
                        . 'starts from. Not together with new_draft or legacy_id.',
                ],
                self::LEGACY_ID => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'description' => 'The legacy customisation read with email_template_editor.template.get '
                        . '(current.legacy_id), which a new draft starts from. Not together with draft_id.',
                ],
                self::NEW_DRAFT => [
                    'type' => 'boolean',
                    'description' => 'Start a new draft named draft_name instead of writing into the MCP draft. Not '
                        . 'together with draft_id.',
                ],
                self::DRAFT_NAME => [
                    'type' => 'string',
                    'maxLength' => self::TEXT_LENGTH,
                    'description' => 'The name of the new draft, at most 255 characters; required with new_draft true '
                        . 'and taken only then.',
                ],
            ],
            'required' => [self::TEMPLATE_ID, self::CONTENT],
            'additionalProperties' => false,
        ];
    }

    /**
     * @inheritDoc
     *
     * @return array{draft_id: int, draft_name: string|null, forked: bool, started_new: bool, template_id: string,
     *     store_id: int, message: string} The draft written into, whether the save left the named version for the MCP
     *     draft, and whether it set an existing MCP draft aside for a new one
     */
    public function execute(array $arguments): array
    {
        $this->arguments->onlyKnown($arguments, [
            self::TEMPLATE_ID,
            self::STORE_ID,
            self::CONTENT,
            self::SUBJECT,
            self::CUSTOM_CSS,
            self::THEME_ID,
            self::DRAFT_ID,
            self::LEGACY_ID,
            self::NEW_DRAFT,
            self::DRAFT_NAME,
        ]);
        $templateId = $this->scope->templateId($arguments);
        $storeId = $this->scope->storeId($arguments);
        $content = $this->arguments->requiredText($arguments, self::CONTENT);
        $sent = $this->sentFields($arguments);

        $draftId = $this->arguments->optionalId($arguments, self::DRAFT_ID);
        $legacyId = $this->arguments->optionalId($arguments, self::LEGACY_ID);
        if ($draftId !== null && $legacyId !== null) {
            throw new LocalizedException(__(
                'The arguments "%1" and "%2" cannot be sent together. Send one of them.',
                self::DRAFT_ID,
                self::LEGACY_ID
            ));
        }
        $newDraftName = $this->newDraftName($arguments, $draftId);

        $version = $draftId === null ? null : $this->versions->versionOf($templateId, $storeId, $draftId);
        if ($legacyId !== null) {
            $this->versions->legacyOf($templateId, $legacyId);
        }

        $author = $this->author->author();
        $target = $this->targets->choose($templateId, $storeId, $version, $legacyId, $newDraftName, $sent, $author);
        try {
            $draftId = $this->write($templateId, $storeId, $content, $target, $author);
        } catch (DraftNotWritableException $refusal) {
            if (!$target['only_if_last_edited_by_author']) {
                throw $refusal;
            }
            $target = $this->targets->setAside($templateId, $storeId, $version, $legacyId, $sent);
            $draftId = $this->write($templateId, $storeId, $content, $target, $author);
        }

        return [
            'draft_id' => $draftId,
            'draft_name' => $target['draft_name'],
            'forked' => $target['forked'],
            'started_new' => $target['started_new'],
            'template_id' => $templateId,
            'store_id' => $storeId,
            'message' => $this->message($target['started_new']),
        ];
    }

    /**
     * Writes the body into the draft the target rule chose, or creates the new draft it asks for
     *
     * A draft that exists is written in place, through the editor's writer, which refuses when the row stopped being a
     * draft of the template in the store view (an administrator published or deleted it meanwhile) and, where the
     * target rule asks for it, when the caller is no longer the draft's last editor: nothing is written then, so the
     * save never lands in the working draft or over someone else's edit. Only a new draft goes through the draft saver,
     * which forks nothing when it starts a draft. A write that fails while it is stored is not a refusal and leaves
     * this method as the editor reported it.
     *
     * @param string $templateId
     * @param int $storeId
     * @param string $content
     * @param array{entity_id: int|null, fields: array<string, string>, only_if_last_edited_by_author: bool} $target
     *        The draft to write into (null to create a new draft), the fields, and whether the caller must still be
     *        the draft's last editor
     * @param array{id: int|null, name: string}|null $author
     * @return int The id of the draft written into or created
     * @throws DraftNotWritableException When the editor refuses the write into the draft: it stopped being the
     *         caller's to write
     * @throws LocalizedException When the write fails
     */
    private function write(string $templateId, int $storeId, string $content, array $target, ?array $author): int
    {
        if ($target['entity_id'] !== null) {
            return $this->writer->writeInto(
                $templateId,
                $storeId,
                $target['entity_id'],
                $content,
                $target['fields'],
                $author,
                $target['only_if_last_edited_by_author']
            );
        }

        $created = $this->saver->save($templateId, $storeId, $content, $target['fields'], null, true, false, $author);

        return $created['entity_id'];
    }

    /**
     * The sentence the answer tells the client, saying so when an existing MCP draft was set aside for a new one
     *
     * @param bool $startedNew
     * @return string
     */
    private function message(bool $startedNew): string
    {
        $saved = (string) __(
            'The draft is saved and not published. An administrator reviews it and publishes it in the Email '
            . 'Template Editor.'
        );
        if (!$startedNew) {
            return $saved;
        }

        return (string) __(
            'The MCP draft was edited by someone else, published or deleted, so a new MCP draft was started and that '
            . 'one was left as it is.'
        ) . ' ' . $saved;
    }

    /**
     * The subject, custom CSS and theme the call sends, keyed by the editor's column names; an empty text is sent
     *
     * @param array<string, mixed> $arguments
     * @return array<string, string>
     * @throws LocalizedException When one of them is of the wrong type or too long, or the theme does not exist
     */
    private function sentFields(array $arguments): array
    {
        $fields = [];
        $subject = $this->arguments->optionalText($arguments, self::SUBJECT);
        if ($subject !== null) {
            $fields[Override::TEMPLATE_SUBJECT] = $this->stored($subject, self::SUBJECT);
        }
        $customCss = $this->arguments->optionalText($arguments, self::CUSTOM_CSS);
        if ($customCss !== null) {
            $fields[Override::CUSTOM_CSS] = $customCss;
        }
        $themeId = $this->arguments->optionalId($arguments, self::THEME_ID);
        if ($themeId !== null) {
            $this->checkTheme($themeId);
            $fields[Override::THEME_ID] = (string) $themeId;
        }

        return $fields;
    }

    /**
     * The text, refused when it is longer than the editor stores, so that it is never cut short in silence
     *
     * @param string $value
     * @param string $argument
     * @return string
     * @throws LocalizedException When the text is longer than the editor stores
     */
    private function stored(string $value, string $argument): string
    {
        if (mb_strlen($value) > self::TEXT_LENGTH) {
            throw new LocalizedException(__(
                'The argument "%1" is longer than the %2 characters the editor stores. Shorten it.',
                $argument,
                self::TEXT_LENGTH
            ));
        }

        return $value;
    }

    /**
     * Checks that a theme of this id exists
     *
     * @param int $themeId
     * @return void
     * @throws LocalizedException When no theme has the id
     */
    private function checkTheme(int $themeId): void
    {
        try {
            $this->themes->getById($themeId);
        } catch (NoSuchEntityException) {
            throw new LocalizedException(__(
                'The argument "%1" names no theme. Look the themes up with %2.',
                self::THEME_ID,
                'email_template_editor.theme.get_list'
            ));
        }
    }

    /**
     * The name of the new draft the call asks for, or null when it asks for none
     *
     * @param array<string, mixed> $arguments
     * @param int|null $draftId
     * @return string|null
     * @throws LocalizedException When a name comes without a new draft, a new draft without a name, with a blank one
     *         or with one longer than the editor stores, or a new draft together with a named version
     */
    private function newDraftName(array $arguments, ?int $draftId): ?string
    {
        if (!$this->arguments->flag($arguments, self::NEW_DRAFT, false)) {
            if (($arguments[self::DRAFT_NAME] ?? null) !== null) {
                throw new LocalizedException(__(
                    'The argument "%1" is taken only with "%2" set to true: a draft\'s name is changed in the editor.',
                    self::DRAFT_NAME,
                    self::NEW_DRAFT
                ));
            }

            return null;
        }
        if ($draftId !== null) {
            throw new LocalizedException(__(
                'The arguments "%1" and "%2" cannot be sent together. Send one of them.',
                self::NEW_DRAFT,
                self::DRAFT_ID
            ));
        }

        return $this->stored($this->arguments->requiredText($arguments, self::DRAFT_NAME), self::DRAFT_NAME);
    }
}
