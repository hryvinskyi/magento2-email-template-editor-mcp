<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Author;

use Magento\Authorization\Model\UserContextInterface;

/**
 * The author of a change made by the current MCP caller, in the shape the editor's draft saver takes
 *
 * The MCP server fills Magento's user context for both of its transports. An administrator is recorded with their id
 * and their username followed by " (MCP)". The editor records an administrator's own edit with the id and the username
 * alone, so a save a client makes under an administrator's account is told apart from that administrator's edit in the
 * editor. An integration is recorded by its name followed by " (integration)" and with no administrator id, so a
 * change it makes is never attributed to an administrator account. Every other caller, and an account whose name
 * cannot be read, is recorded as no author.
 *
 * A name is shortened by characters so that it fits, suffix included, the characters the editor stores. The suffix is
 * stored with the draft as part of the author's name, not shown as a sentence, so it is not translated.
 */
class CallerAuthor
{
    /**
     * The characters the editor stores for an author's name
     */
    private const NAME_LENGTH = 255;
    private const ADMINISTRATOR_SUFFIX = ' (MCP)';
    private const INTEGRATION_SUFFIX = ' (integration)';

    /**
     * @param UserContextInterface $userContext
     * @param AccountNamesInterface $accountNames
     */
    public function __construct(
        private readonly UserContextInterface $userContext,
        private readonly AccountNamesInterface $accountNames
    ) {
    }

    /**
     * The author of a change made now, or null when the caller is recorded as no author
     *
     * @return array{id: int|null, name: string}|null
     */
    public function author(): ?array
    {
        $userId = $this->userContext->getUserId();
        if ($userId === null) {
            return null;
        }

        $userType = $this->userContext->getUserType();
        if ($userType === UserContextInterface::USER_TYPE_ADMIN) {
            return $this->administrator($userId);
        }
        if ($userType === UserContextInterface::USER_TYPE_INTEGRATION) {
            return $this->integration($userId);
        }

        return null;
    }

    /**
     * An administrator, by id and username with the suffix that marks a save made through MCP
     *
     * @param int $userId
     * @return array{id: int, name: string}|null
     */
    private function administrator(int $userId): ?array
    {
        $username = $this->accountNames->adminUsername($userId);

        return $username === null
            ? null
            : ['id' => $userId, 'name' => $this->withSuffix($username, self::ADMINISTRATOR_SUFFIX)];
    }

    /**
     * An integration, by its name with the suffix, shortened so that both fit the stored name
     *
     * @param int $integrationId
     * @return array{id: null, name: string}|null
     */
    private function integration(int $integrationId): ?array
    {
        $name = $this->accountNames->integrationName($integrationId);
        if ($name === null || trim($name) === '') {
            return null;
        }

        return ['id' => null, 'name' => $this->withSuffix($name, self::INTEGRATION_SUFFIX)];
    }

    /**
     * The name followed by the suffix, the name shortened by characters so that both fit the stored name
     *
     * @param string $name
     * @param string $suffix
     * @return string
     */
    private function withSuffix(string $name, string $suffix): string
    {
        return mb_substr($name, 0, self::NAME_LENGTH - mb_strlen($suffix)) . $suffix;
    }
}
