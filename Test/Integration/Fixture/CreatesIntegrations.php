<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture;

use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Model\Integration;
use Magento\Integration\Model\ResourceModel\Integration as IntegrationResource;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Assert;

/**
 * Real integrations, made the way an admin makes them in System › Extensions › Integrations, for a test case
 *
 * An integration is created through Magento's integration service, which grants it the resources given, then switched
 * on (a created integration is inactive). Use it in a DB-isolated test so everything is rolled back.
 */
trait CreatesIntegrations
{
    /**
     * Create an active integration granted these resources and return its id
     *
     * @param string $name
     * @param list<string> $resources
     * @return int
     */
    private function createIntegration(string $name, array $resources): int
    {
        $objectManager = Bootstrap::getObjectManager();
        $service = $objectManager->get(IntegrationServiceInterface::class);
        Assert::assertInstanceOf(IntegrationServiceInterface::class, $service);
        $integration = $service->create([
            'name' => $name,
            'setup_type' => Integration::TYPE_MANUAL,
            'resource' => $resources,
        ]);
        Assert::assertInstanceOf(Integration::class, $integration);

        $integration->setData(Integration::STATUS, Integration::STATUS_ACTIVE);
        $integrationResource = $objectManager->get(IntegrationResource::class);
        Assert::assertInstanceOf(IntegrationResource::class, $integrationResource);
        $integrationResource->save($integration);
        AdminRoles::forgetAcl();

        $id = $integration->getId();
        Assert::assertIsNumeric($id);

        return (int) $id;
    }
}
