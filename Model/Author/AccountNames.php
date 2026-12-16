<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Author;

use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Model\Integration;
use Magento\Integration\Model\ResourceModel\Integration\CollectionFactory as IntegrationCollectionFactory;
use Magento\User\Model\ResourceModel\User as UserResource;

/**
 * Reads the names of administrator accounts and integrations from their own tables
 *
 * Magento publishes no service that reads an administrator's row by id, so the username is selected from the main
 * table of the user resource model, through that model's own connection.
 *
 * An integration is read through the integration collection, never through the integration service: that service's
 * get() makes Magento read the integration's ACL, which drops the runtime ACL of the request and builds it for the
 * integration's role, so every later permission check of the request would be answered for the wrong role.
 */
class AccountNames implements AccountNamesInterface
{
    /**
     * @param UserResource $users
     * @param IntegrationCollectionFactory $integrations
     */
    public function __construct(
        private readonly UserResource $users,
        private readonly IntegrationCollectionFactory $integrations
    ) {
    }

    /**
     * @inheritDoc
     *
     * @throws LocalizedException When the administrator table cannot be reached
     */
    public function adminUsername(int $userId): ?string
    {
        $connection = $this->users->getConnection();
        if ($connection === false) {
            throw new LocalizedException(__('The administrator accounts cannot be read.'));
        }

        $usernames = $connection->fetchCol(
            $connection->select()
                ->from($this->users->getMainTable(), ['username'])
                ->where('user_id = ?', $userId)
                ->limit(1)
        );
        $username = $usernames[0] ?? null;

        return is_string($username) ? $username : null;
    }

    /**
     * @inheritDoc
     */
    public function integrationName(int $integrationId): ?string
    {
        $collection = $this->integrations->create()
            ->addFieldToFilter(Integration::ID, ['eq' => $integrationId])
            ->addFieldToSelect(Integration::NAME)
            ->setPageSize(1);
        $name = $collection->getFirstItem()->getData(Integration::NAME);

        return is_string($name) ? $name : null;
    }
}
