<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Scope;

use Hryvinskyi\EmailTemplateEditor\Api\DeclaredTemplatesInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateScope;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Api\StoreRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A call names a template the editor declares and a store view that exists, or it is refused with a message that names
 * the argument
 *
 * The editor's draft saver takes any identifier and any store id, so a client's typo would otherwise leave a draft of
 * a template or a store view that does not exist.
 */
class TemplateScopeTest extends TestCase
{
    private const EXISTING_STORE = 1;

    public function testATemplateTheEditorDeclaresIsTaken(): void
    {
        self::assertSame(
            'customer_create_account_email_template',
            $this->scope()->templateId(['template_id' => 'customer_create_account_email_template'])
        );
    }

    #[DataProvider('undeclaredTemplates')]
    public function testATemplateTheEditorDoesNotDeclareIsRefusedPointingToTheTemplateList(string $identifier): void
    {
        $message = $this->refusalOf(fn () => $this->scope()->templateId(['template_id' => $identifier]));

        self::assertStringContainsString('"template_id"', $message);
        self::assertStringContainsString('email_template_editor.template.get_list', $message);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function undeclaredTemplates(): array
    {
        return [
            // The identifier reaches the check as the client sent it: a declared one in other case is not declared.
            'a declared identifier in other case' => ['Sales_Email_Order_Template'],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('existingStores')]
    public function testAStoreThatExistsIsTaken(array $arguments, int $expected): void
    {
        self::assertSame($expected, $this->scope()->storeId($arguments));
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function existingStores(): array
    {
        return [
            'All Store Views, which the store repository does not hold' => [['store_id' => 0], 0],
            'a store view the store repository holds' => [['store_id' => self::EXISTING_STORE], self::EXISTING_STORE],
        ];
    }

    public function testAStoreIdThatNamesNoStoreViewIsRefusedNamingTheArgument(): void
    {
        self::assertStringContainsString(
            '"store_id"',
            $this->refusalOf(fn () => $this->scope()->storeId(['store_id' => 7]))
        );
    }

    /**
     * The scope over an editor that declares two templates, compared exactly, and a store repository that holds store
     * view 1 only
     *
     * @return TemplateScope
     */
    private function scope(): TemplateScope
    {
        $templates = new class implements DeclaredTemplatesInterface {
            public function isDeclared(string $identifier): bool
            {
                return in_array(
                    $identifier,
                    ['sales_email_order_template', 'customer_create_account_email_template'],
                    true
                );
            }
        };

        $store = $this->createStub(StoreInterface::class);
        $stores = $this->createStub(StoreRepositoryInterface::class);
        $stores->method('getById')->willReturnCallback(
            static function (int $id) use ($store): StoreInterface {
                if ($id !== self::EXISTING_STORE) {
                    throw new NoSuchEntityException(__('No such store.'));
                }

                return $store;
            }
        );

        return new TemplateScope(new ArgumentReader(), $templates, $stores);
    }

    /**
     * The message of the refusal the call ends in
     *
     * @param callable(): mixed $call
     * @return string
     */
    private function refusalOf(callable $call): string
    {
        try {
            $call();
        } catch (LocalizedException $refusal) {
            return $refusal->getMessage();
        }

        self::fail('The call was expected to be refused.');
    }
}
