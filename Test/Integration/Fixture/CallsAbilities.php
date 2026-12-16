<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture;

use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\SaveDraftAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\CallerAuthor;
use Hryvinskyi\McpServer\Api\AbilityCatalogInterface;
use Hryvinskyi\McpServer\Api\AbilityInvokerInterface;
use Hryvinskyi\McpServer\Api\Data\CallerInterfaceFactory;
use Hryvinskyi\McpServer\Api\Data\ClientInterfaceFactory;
use Hryvinskyi\McpServer\Api\Data\InvocationInterfaceFactory;
use Hryvinskyi\McpServer\Api\Data\InvocationOutcome;
use Hryvinskyi\McpServer\Api\Data\InvocationResultInterface;
use Hryvinskyi\McpServer\Model\AbilityCatalog;
use Hryvinskyi\McpServer\Model\AbilityInvoker;
use Hryvinskyi\McpServer\Model\Source\Pool\PoolAbilitySource;
use Hryvinskyi\McpServer\Model\Source\Webapi\WebapiAbilitySource;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\Authorization as FrameworkAuthorization;
use Magento\Framework\Webapi\Authorization as WebapiAuthorization;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use Magento\Webapi\Model\WebapiRoleLocator;

/**
 * Calls the MCP server's own catalog and invoker, built by the container from di.xml, as a caller the test names
 *
 * The MCP server checks a caller's ACL through shared instances bound to the user context they were built with, so
 * every switch of caller drops them and the runtime ACL before the next call builds them again.
 */
trait CallsAbilities
{
    /**
     * Container names of the ACL instances every MCP check asks
     */
    private static string $mcpAuthorization = 'HryvinskyiMcpServerAuthorization';
    private static string $mcpWebapiAuthorization = 'HryvinskyiMcpServerWebapiAuthorization';

    /**
     * Shared instances that hold a user context, built again for each caller
     *
     * @return list<string>
     */
    private static function callerBoundInstances(): array
    {
        return [
            WebapiRoleLocator::class,
            FrameworkAuthorization::class,
            WebapiAuthorization::class,
            self::$mcpAuthorization,
            self::$mcpWebapiAuthorization,
            WebapiAbilitySource::class,
            PoolAbilitySource::class,
            AbilityCatalog::class,
            AbilityInvoker::class,
            CallerAuthor::class,
            SaveDraftAbility::class,
        ];
    }

    /**
     * Make this caller the one every check from now on asks about
     *
     * @param UserContextInterface $caller
     * @return void
     */
    private function actAs(UserContextInterface $caller): void
    {
        $objectManager = self::objectManager();
        $this->forgetCaller();
        $objectManager->addSharedInstance($caller, UserContextInterface::class, true);
        $aclBuilder = $objectManager->get(AclBuilder::class);
        self::assertInstanceOf(AclBuilder::class, $aclBuilder);
        $aclBuilder->resetRuntimeAcl();
    }

    /**
     * Drop the caller and every shared instance built for it
     *
     * @return void
     */
    private function forgetCaller(): void
    {
        $objectManager = self::objectManager();
        $objectManager->removeSharedInstance(UserContextInterface::class, true);
        foreach (self::callerBoundInstances() as $class) {
            $objectManager->removeSharedInstance($class);
        }
    }

    /**
     * Call the ability through the MCP server's invoker
     *
     * @param string $name
     * @param array<string, mixed> $arguments
     * @return InvocationResultInterface
     */
    private function call(string $name, array $arguments): InvocationResultInterface
    {
        $objectManager = self::objectManager();
        $callers = $objectManager->get(CallerInterfaceFactory::class);
        self::assertInstanceOf(CallerInterfaceFactory::class, $callers);
        $clients = $objectManager->get(ClientInterfaceFactory::class);
        self::assertInstanceOf(ClientInterfaceFactory::class, $clients);
        $invocations = $objectManager->get(InvocationInterfaceFactory::class);
        self::assertInstanceOf(InvocationInterfaceFactory::class, $invocations);
        $invoker = $objectManager->get(AbilityInvokerInterface::class);
        self::assertInstanceOf(AbilityInvokerInterface::class, $invoker);

        return $invoker->invoke($invocations->create([
            'abilityName' => $name,
            'caller' => $callers->create(['userType' => UserContextInterface::USER_TYPE_ADMIN, 'userId' => 1]),
            'client' => $clients->create(['name' => 'integration test', 'version' => '1.0']),
            'transport' => 'http',
            'confirmed' => false,
        ])->withArguments($arguments));
    }

    /**
     * The answer of a call that succeeded
     *
     * @param InvocationResultInterface $result
     * @return array<mixed>
     */
    private static function answerOf(InvocationResultInterface $result): array
    {
        self::assertSame(InvocationOutcome::Succeeded, $result->getOutcome(), $result->getMessage());
        $answer = $result->getValue();
        self::assertIsArray($answer);

        return $answer;
    }

    /**
     * The MCP server's catalog of abilities
     *
     * @return AbilityCatalogInterface
     */
    private function catalog(): AbilityCatalogInterface
    {
        $catalog = self::objectManager()->get(AbilityCatalogInterface::class);
        self::assertInstanceOf(AbilityCatalogInterface::class, $catalog);

        return $catalog;
    }

    /**
     * @return ObjectManager
     */
    private static function objectManager(): ObjectManager
    {
        $objectManager = Bootstrap::getObjectManager();
        self::assertInstanceOf(ObjectManager::class, $objectManager);

        return $objectManager;
    }
}
