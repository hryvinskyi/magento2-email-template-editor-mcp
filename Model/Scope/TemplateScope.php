<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Scope;

use Hryvinskyi\EmailTemplateEditor\Api\DeclaredTemplatesInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\StoreRepositoryInterface;

/**
 * Checks that a call names a template the editor lists and a store view that exists
 *
 * The editor's draft saver takes any identifier and any store id, so without this check a client's typo would leave a
 * draft of a template or a store view that does not exist. A template identifier, as the client sent it, must be one
 * the editor declares, compared exactly; the check asks the editor's declared templates and builds no template list.
 * A store id is 0 (All Store Views) or the id of a store view.
 */
class TemplateScope
{
    private const TEMPLATE_ID = 'template_id';
    private const STORE_ID = 'store_id';
    private const TEMPLATE_LIST_ABILITY = 'email_template_editor.template.get_list';

    /**
     * @param ArgumentReader $arguments
     * @param DeclaredTemplatesInterface $declaredTemplates
     * @param StoreRepositoryInterface $stores
     */
    public function __construct(
        private readonly ArgumentReader $arguments,
        private readonly DeclaredTemplatesInterface $declaredTemplates,
        private readonly StoreRepositoryInterface $stores
    ) {
    }

    /**
     * The `template_id` of the call, which must name a template of the editor's list
     *
     * @param array<string, mixed> $arguments
     * @return string
     * @throws LocalizedException When the argument is left out, is not text, or names no template of the list
     */
    public function templateId(array $arguments): string
    {
        $identifier = $this->arguments->requiredText($arguments, self::TEMPLATE_ID);
        if ($this->declaredTemplates->isDeclared($identifier)) {
            return $identifier;
        }

        throw new LocalizedException(__(
            'The argument "%1" names no email template. Look the template up with %2.',
            self::TEMPLATE_ID,
            self::TEMPLATE_LIST_ABILITY
        ));
    }

    /**
     * The `store_id` of the call: 0 (All Store Views) when left out, else the id of a store view
     *
     * @param array<string, mixed> $arguments
     * @return int
     * @throws LocalizedException When the argument is not a whole number of 0 or more, or names no store view
     */
    public function storeId(array $arguments): int
    {
        $storeId = $this->arguments->storeId($arguments, self::STORE_ID);
        if ($storeId === 0) {
            return 0;
        }

        try {
            $this->stores->getById($storeId);
        } catch (NoSuchEntityException) {
            throw new LocalizedException(__(
                'The argument "%1" names no store view. Use 0 for All Store Views or the id of a store view.',
                self::STORE_ID
            ));
        }

        return $storeId;
    }
}
