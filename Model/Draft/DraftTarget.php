<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Draft;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface as Override;
use Hryvinskyi\EmailTemplateEditor\Api\DraftLastEditorInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Chooses the draft a save made through MCP writes into, and the fields a draft it creates starts from
 *
 * An administrator's open editor autosaves into the working draft of the template and store view. A client that wrote
 * into the same row would overwrite the administrator's edits and be overwritten by them, so a save never goes there
 * unless the client names that draft, and it is never aimed at a version the editor's saver would fork into the
 * working draft:
 * - a version the client names that is a draft of the call's own store view is written in place;
 * - a new draft the client asks for is created under the name it gives;
 * - otherwise the save goes to the store view's MCP draft: the newest draft of that store view (its own, not All Store
 *   Views) named exactly "MCP draft", created when there is none. A named version that is scheduled, published or of
 *   All Store Views on a store view call is then only where the MCP draft starts from, and the save is forked.
 *
 * The MCP draft is written into only while its last editor is the account the call is made as, as a save through MCP
 * records it: an administrator by admin id and "<username> (MCP)", an integration by its name and no admin id. Whether
 * that account is the last editor is the editor's own rule (DraftLastEditorInterface), the one the editor applies
 * again under its lock, so the choice made here and the write never disagree. Being the newest draft of the store
 * view, it is the draft the editor opens and edits: an administrator's edit of the publication lands in it, and so
 * does a restored history version. A save that wrote into it then would overwrite that
 * edit. So when the last editor is anyone else (an administrator's edit in the editor, the same administrator's
 * included, since the editor records the username without the "(MCP)" mark; another administrator account or an
 * integration saving through MCP; an account of the same id under another name; no author where the caller has one,
 * and the reverse), the save starts a new MCP draft as it would with none, and leaves that row as it is. The rule
 * tells accounts apart, not clients: clients that call as the same administrator account share that account's MCP
 * draft.
 *
 * The last editor read here can change before the save writes. So the answer says when the write into the MCP draft
 * must require the caller still to be its last editor: the editor checks that again under its lock, and refuses the
 * write when someone else edited the draft meanwhile, or it was published or deleted meanwhile. The MCP draft refused
 * that way, and only that way (a write that failed is not refused), is set aside for a new MCP draft (setAside()),
 * never for another of the drafts that remain: an older MCP draft may still name the caller as its last editor, and a
 * save written there would land where the client did not read. A draft the client names is written into whoever
 * edited it last: the client chose it.
 *
 * A draft this creates starts from the version the client read, for each of the subject, custom CSS and theme the call
 * leaves out: the version it names, else the legacy customisation it names, else the version the editor opens as
 * current for the store view, else the template's default subject. An empty stored value is not copied. A draft that
 * already exists keeps its own values for every field the call leaves out, so nothing is copied into it.
 *
 * The name is stored with the draft, not shown as a sentence, so it is not translated. An administrator who renames
 * the MCP draft in the editor makes the next save start a new one.
 */
class DraftTarget
{
    public const MCP_DRAFT_NAME = 'MCP draft';

    /**
     * @param TemplateOverrideRepositoryInterface $overrides
     * @param TemplateLoaderInterface $templates
     * @param DraftLastEditorInterface $lastEditor
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrides,
        private readonly TemplateLoaderInterface $templates,
        private readonly DraftLastEditorInterface $lastEditor
    ) {
    }

    /**
     * The draft the save writes into, and the fields that reach the editor's draft saver
     *
     * @param string $templateId
     * @param int $storeId
     * @param Override|null $version The version the call names, already checked to be one the call may name
     * @param int|null $legacyId The legacy customisation the call names, already checked to be of the template
     * @param string|null $newDraftName The name of the new draft the call asks for; null when it asks for none
     * @param array<string, string> $sent The fields the call sends, keyed by the editor's column names
     * @param array{id: int|null, name: string}|null $author The caller, as the save records it
     * @return array{entity_id: int|null, forked: bool, started_new: bool, draft_name: string|null,
     *     fields: array<string, string>, only_if_last_edited_by_author: bool} The existing draft written into (null
     *     when the save creates a new draft), whether the save leaves the version the call names for the MCP draft,
     *     whether it sets aside an MCP draft someone else edited last, the name of the draft written into, the fields,
     *     and whether the write must be refused unless the caller is still the draft's last editor when it is written
     * @throws LocalizedException When the version a new draft starts from cannot be read
     */
    public function choose(
        string $templateId,
        int $storeId,
        ?Override $version,
        ?int $legacyId,
        ?string $newDraftName,
        array $sent,
        ?array $author
    ): array {
        if ($version !== null
            && $version->getStatus() === Override::STATUS_DRAFT
            && $version->getStoreId() === $storeId
        ) {
            return [
                'entity_id' => $version->getEntityId(),
                'forked' => false,
                'started_new' => false,
                'draft_name' => $version->getDraftName(),
                'fields' => $sent,
                'only_if_last_edited_by_author' => false,
            ];
        }

        if ($newDraftName !== null) {
            return $this->created($templateId, $storeId, $version, $legacyId, $newDraftName, false, false, $sent);
        }

        $forked = $version !== null;
        $mcpDraft = $this->mcpDraft($templateId, $storeId);
        if ($mcpDraft === null) {
            return $this->created(
                $templateId,
                $storeId,
                $version,
                $legacyId,
                self::MCP_DRAFT_NAME,
                $forked,
                false,
                $sent
            );
        }
        if (!$this->lastEditor->isLastEditedBy($mcpDraft, $author)) {
            return $this->created(
                $templateId,
                $storeId,
                $version,
                $legacyId,
                self::MCP_DRAFT_NAME,
                $forked,
                true,
                $sent
            );
        }

        return [
            'entity_id' => $mcpDraft->getEntityId(),
            'forked' => $forked,
            'started_new' => false,
            'draft_name' => self::MCP_DRAFT_NAME,
            'fields' => $sent,
            'only_if_last_edited_by_author' => true,
        ];
    }

    /**
     * A new MCP draft, because the editor refused the write into the MCP draft the target rule chose
     *
     * Asked for only when the editor refused the write because the draft stopped being the caller's: under its lock,
     * the caller is no longer that draft's last editor, or the draft was published or deleted meanwhile. A write that
     * failed while it was stored is no such refusal: the draft is still the caller's, and no new one is started for
     * it. The draft is left as it is and a new MCP draft starts from the version the client read, as it would with
     * none; the answer says the MCP draft was set aside. The drafts that remain are not looked at again.
     *
     * @param string $templateId
     * @param int $storeId
     * @param Override|null $version The version the call names, as the target rule was given it
     * @param int|null $legacyId The legacy customisation the call names
     * @param array<string, string> $sent The fields the call sends, keyed by the editor's column names
     * @return array{entity_id: null, forked: bool, started_new: bool, draft_name: string,
     *     fields: array<string, string>, only_if_last_edited_by_author: false}
     * @throws LocalizedException When the version the new draft starts from cannot be read
     */
    public function setAside(string $templateId, int $storeId, ?Override $version, ?int $legacyId, array $sent): array
    {
        return $this->created(
            $templateId,
            $storeId,
            $version,
            $legacyId,
            self::MCP_DRAFT_NAME,
            $version !== null,
            true,
            $sent
        );
    }

    /**
     * A new draft of this name, starting from the version the client read for every field the call leaves out
     *
     * @param string $templateId
     * @param int $storeId
     * @param Override|null $version
     * @param int|null $legacyId
     * @param string $name
     * @param bool $forked
     * @param bool $startedNew Whether an existing MCP draft is set aside for this one
     * @param array<string, string> $sent
     * @return array{entity_id: null, forked: bool, started_new: bool, draft_name: string,
     *     fields: array<string, string>, only_if_last_edited_by_author: false}
     * @throws LocalizedException
     */
    private function created(
        string $templateId,
        int $storeId,
        ?Override $version,
        ?int $legacyId,
        string $name,
        bool $forked,
        bool $startedNew,
        array $sent
    ): array {
        return [
            'entity_id' => null,
            'forked' => $forked,
            'started_new' => $startedNew,
            'draft_name' => $name,
            'fields' => [Override::DRAFT_NAME => $name]
                + $sent
                + $this->readFields($templateId, $storeId, $version, $legacyId),
            'only_if_last_edited_by_author' => false,
        ];
    }

    /**
     * The subject, custom CSS and theme of the version the client read, leaving out the empty ones
     *
     * The editor's payload carries the subject (the default one when the version has none) and the custom CSS of the
     * version it opens, but the theme only for some statuses, so the theme is read from the stored row.
     *
     * @param string $templateId
     * @param int $storeId
     * @param Override|null $version
     * @param int|null $legacyId
     * @return array<string, string>
     * @throws LocalizedException
     */
    private function readFields(string $templateId, int $storeId, ?Override $version, ?int $legacyId): array
    {
        $payload = $this->templates->loadTemplate($templateId, $storeId, $version?->getEntityId(), false, $legacyId);
        $shownId = $payload['entity_id'] ?? null;
        $shown = $version ?? (is_numeric($shownId) ? $this->overrides->getById((int) $shownId) : null);
        $themeId = $shown?->getThemeId();

        return array_filter(
            [
                Override::TEMPLATE_SUBJECT => $this->text($payload['subject'] ?? null),
                Override::CUSTOM_CSS => $this->text($payload['custom_css'] ?? null),
                Override::THEME_ID => $themeId === null ? '' : (string) $themeId,
            ],
            static fn (string $value): bool => $value !== ''
        );
    }

    /**
     * The store view's MCP draft, the newest when there are several
     *
     * @param string $templateId
     * @param int $storeId
     * @return Override|null Null when the store view has none
     */
    private function mcpDraft(string $templateId, int $storeId): ?Override
    {
        $newest = null;
        foreach ($this->overrides->getDrafts($templateId, $storeId) as $draft) {
            $id = $draft->getEntityId();
            if ($id === null || $draft->getDraftName() !== self::MCP_DRAFT_NAME) {
                continue;
            }
            if ($newest === null || $id > $newest->getEntityId()) {
                $newest = $draft;
            }
        }

        return $newest;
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
