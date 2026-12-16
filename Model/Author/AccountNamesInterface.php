<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Author;

/**
 * The stored names of the accounts an MCP call can be made by
 *
 * Internal to this module: it keeps the two table reads out of the rule that turns a caller into an author.
 */
interface AccountNamesInterface
{
    /**
     * The username of an administrator account; null when no account has that id
     *
     * @param int $userId
     * @return string|null
     */
    public function adminUsername(int $userId): ?string;

    /**
     * The name of an integration as stored; null when no integration has that id
     *
     * @param int $integrationId
     * @return string|null
     */
    public function integrationName(int $integrationId): ?string;
}
