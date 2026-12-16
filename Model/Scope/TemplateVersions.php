<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Scope;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Checks that a version id or a legacy id of a call names something the call's template and store view can open
 *
 * A version is any stored version of the template (a draft, a scheduled or a published one) whose store view is the
 * call's or All Store Views (0): the editor lists and opens the versions of All Store Views for every store view, and
 * its draft saver starts a store view's draft from one of them. A version of another template or of another store
 * view is refused, as is an id no version has.
 *
 * A legacy id names a customisation of the template stored in Magento's own email template table, the row whose
 * original template code is the call's template identifier.
 */
class TemplateVersions
{
    private const DRAFT_ID = 'draft_id';
    private const LEGACY_ID = 'legacy_id';
    private const TEMPLATE_LIST_ABILITY = 'email_template_editor.template.get_list';

    /**
     * @param TemplateOverrideRepositoryInterface $overrides
     * @param LegacyTemplateRepositoryInterface $legacyTemplates
     */
    public function __construct(
        private readonly TemplateOverrideRepositoryInterface $overrides,
        private readonly LegacyTemplateRepositoryInterface $legacyTemplates
    ) {
    }

    /**
     * The stored version a `draft_id` names, when the call's template and store view can open it
     *
     * @param string $templateId
     * @param int $storeId
     * @param int $draftId
     * @return TemplateOverrideInterface
     * @throws LocalizedException When no version has the id, or it is a version of another template or store view
     */
    public function versionOf(string $templateId, int $storeId, int $draftId): TemplateOverrideInterface
    {
        try {
            $version = $this->overrides->getById($draftId);
        } catch (NoSuchEntityException) {
            $version = null;
        }

        if ($version === null
            || $version->getTemplateIdentifier() !== $templateId
            || !in_array($version->getStoreId(), [$storeId, 0], true)
        ) {
            throw new LocalizedException(__(
                'The argument "%1" names no version of this template in this store view or in All Store Views. '
                . 'Look the versions up with %2.',
                self::DRAFT_ID,
                self::TEMPLATE_LIST_ABILITY
            ));
        }

        return $version;
    }

    /**
     * Checks that a `legacy_id` names a customisation of the call's template
     *
     * @param string $templateId
     * @param int $legacyId
     * @return void
     * @throws LocalizedException When no row has the id, or the row customises another template
     */
    public function legacyOf(string $templateId, int $legacyId): void
    {
        $row = $this->legacyTemplates->getById($legacyId);
        if ($row === null || $row->getOrigTemplateCode() !== $templateId) {
            throw new LocalizedException(__(
                'The argument "%1" names no legacy customisation of this template. Look the versions up with %2.',
                self::LEGACY_ID,
                self::TEMPLATE_LIST_ABILITY
            ));
        }
    }
}
