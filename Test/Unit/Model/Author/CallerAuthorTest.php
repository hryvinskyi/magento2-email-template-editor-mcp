<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Author;

use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\AccountNamesInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\CallerAuthor;
use Magento\Authorization\Model\UserContextInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Who a change made by the current MCP caller is recorded as
 *
 * An administrator is recorded with their id and their username followed by " (MCP)", so a save a client makes
 * under their account is told apart from the same administrator's own edit in the editor, which records the username
 * alone. An integration is recorded by its name with an "(integration)" suffix and no administrator id, so its changes
 * are never attributed to an administrator account. Every other caller, and an account that cannot be read, is
 * recorded as no author.
 */
class CallerAuthorTest extends TestCase
{
    private const ADMIN_WITH_ROW = 7;
    private const ADMIN_WITHOUT_ROW = 8;
    private const INTEGRATION = 3;
    private const INTEGRATION_WITHOUT_ROW = 4;
    private const INTEGRATION_WITH_BLANK_NAME = 5;
    private const INTEGRATION_WITH_LONG_NAME = 6;

    /**
     * @param array{id: int|null, name: string}|null $expected
     */
    #[DataProvider('callers')]
    public function testTheCallerIsRecordedAsTheAuthor(?int $userType, ?int $userId, ?array $expected): void
    {
        $context = $this->createStub(UserContextInterface::class);
        $context->method('getUserType')->willReturn($userType);
        $context->method('getUserId')->willReturn($userId);

        self::assertSame($expected, (new CallerAuthor($context, $this->accountNames()))->author());
    }

    /**
     * @return array<string, array{int|null, int|null, array{id: int|null, name: string}|null}>
     */
    public static function callers(): array
    {
        return [
            'an administrator is recorded with their id and username marked as a save through MCP' => [
                UserContextInterface::USER_TYPE_ADMIN,
                self::ADMIN_WITH_ROW,
                ['id' => self::ADMIN_WITH_ROW, 'name' => 'jane.doe (MCP)'],
            ],
            'an administrator account that no longer exists is no author' => [
                UserContextInterface::USER_TYPE_ADMIN,
                self::ADMIN_WITHOUT_ROW,
                null,
            ],
            'an integration is recorded by name with no administrator id' => [
                UserContextInterface::USER_TYPE_INTEGRATION,
                self::INTEGRATION,
                ['id' => null, 'name' => 'Store Copywriter (integration)'],
            ],
            'an integration that no longer exists is no author' => [
                UserContextInterface::USER_TYPE_INTEGRATION,
                self::INTEGRATION_WITHOUT_ROW,
                null,
            ],
            'an integration with a blank name is no author' => [
                UserContextInterface::USER_TYPE_INTEGRATION,
                self::INTEGRATION_WITH_BLANK_NAME,
                null,
            ],
            'a long integration name is shortened by characters so that name and suffix fit the stored 255' => [
                UserContextInterface::USER_TYPE_INTEGRATION,
                self::INTEGRATION_WITH_LONG_NAME,
                ['id' => null, 'name' => str_repeat('ü', 241) . ' (integration)'],
            ],
            'a customer is no author, even with the id of an administrator' => [
                UserContextInterface::USER_TYPE_CUSTOMER,
                self::ADMIN_WITH_ROW,
                null,
            ],
            'a guest is no author' => [
                UserContextInterface::USER_TYPE_GUEST,
                null,
                null,
            ],
        ];
    }

    /**
     * Stored names: one administrator and the integrations of the rows above; every other id has no row
     *
     * @return AccountNamesInterface
     */
    private function accountNames(): AccountNamesInterface
    {
        return new class (
            [self::ADMIN_WITH_ROW => 'jane.doe'],
            [
                self::INTEGRATION => 'Store Copywriter',
                self::INTEGRATION_WITH_BLANK_NAME => '   ',
                self::INTEGRATION_WITH_LONG_NAME => str_repeat('ü', 300),
            ]
        ) implements AccountNamesInterface {
            /**
             * @param array<int, string> $admins
             * @param array<int, string> $integrations
             */
            public function __construct(private readonly array $admins, private readonly array $integrations)
            {
            }

            public function adminUsername(int $userId): ?string
            {
                return $this->admins[$userId] ?? null;
            }

            public function integrationName(int $integrationId): ?string
            {
                return $this->integrations[$integrationId] ?? null;
            }
        };
    }
}
