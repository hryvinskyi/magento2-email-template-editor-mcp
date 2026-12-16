<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Argument;

use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a client may send for each kind of argument, and that every refusal names the argument it is about
 *
 * The arguments are decoded JSON from the client: a value is taken only in the JSON type the argument declares, never
 * coerced, so a client learns about a wrong call instead of having it read as something it did not mean.
 */
class ArgumentReaderTest extends TestCase
{
    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('acceptedRequiredText')]
    public function testRequiredTextIsTakenAsSent(array $arguments, string $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->requiredText($arguments, 'content'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function acceptedRequiredText(): array
    {
        return [
            'text with spaces around it is kept as sent, untrimmed' => [['content' => '  <p>Hi</p> '], '  <p>Hi</p> '],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusedRequiredText')]
    public function testRequiredTextIsRefusedNamingTheArgument(array $arguments): void
    {
        $this->assertRefusedNaming('content', static fn () => (new ArgumentReader())->requiredText($arguments, 'content'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function refusedRequiredText(): array
    {
        return [
            'left out' => [[]],
            'a number where text is expected' => [['content' => 12]],
            'blank text' => [['content' => '   ']],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('acceptedOptionalText')]
    public function testOptionalTextIsTakenOrNull(array $arguments, ?string $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->optionalText($arguments, 'subject'));
    }

    /**
     * @return array<string, array{array<string, mixed>, string|null}>
     */
    public static function acceptedOptionalText(): array
    {
        return [
            'left out reads as not given' => [[], null],
            'JSON null reads as not given' => [['subject' => null], null],
            'empty text is a value of its own, not "not given"' => [['subject' => ''], ''],
        ];
    }

    public function testOptionalTextOfAnotherTypeIsRefusedNamingTheArgument(): void
    {
        $this->assertRefusedNaming(
            'subject',
            static fn () => (new ArgumentReader())->optionalText(['subject' => 5], 'subject')
        );
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('acceptedStoreId')]
    public function testStoreIdIsAWholeNumberFromZero(array $arguments, int $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->storeId($arguments, 'store_id'));
    }

    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function acceptedStoreId(): array
    {
        return [
            'left out means All Store Views' => [[], 0],
            'zero, All Store Views, is the lowest id taken' => [['store_id' => 0], 0],
            'a store view id is taken as sent' => [['store_id' => 1], 1],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusedStoreId')]
    public function testStoreIdIsRefusedNamingTheArgument(array $arguments): void
    {
        $this->assertRefusedNaming('store_id', static fn () => (new ArgumentReader())->storeId($arguments, 'store_id'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function refusedStoreId(): array
    {
        return [
            'one below zero' => [['store_id' => -1]],
            'a number sent as text is not coerced' => [['store_id' => '1']],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('acceptedOptionalId')]
    public function testOptionalIdIsAWholeNumberFromOneOrNull(array $arguments, ?int $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->optionalId($arguments, 'draft_id'));
    }

    /**
     * @return array<string, array{array<string, mixed>, int|null}>
     */
    public static function acceptedOptionalId(): array
    {
        return [
            'left out reads as not given' => [[], null],
            'JSON null reads as not given' => [['draft_id' => null], null],
            'one is the lowest id taken' => [['draft_id' => 1], 1],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusedOptionalId')]
    public function testOptionalIdIsRefusedNamingTheArgument(array $arguments): void
    {
        $this->assertRefusedNaming('draft_id', static fn () => (new ArgumentReader())->optionalId($arguments, 'draft_id'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function refusedOptionalId(): array
    {
        return [
            'zero names no stored row' => [['draft_id' => 0]],
            'a number sent as text is not coerced' => [['draft_id' => '5']],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('acceptedFlag')]
    public function testFlagIsABooleanOrTheDefault(array $arguments, bool $default, bool $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->flag($arguments, 'new_draft', $default));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, bool}>
     */
    public static function acceptedFlag(): array
    {
        return [
            'left out takes the default' => [[], true, true],
            'a sent boolean wins over the default' => [['new_draft' => false], true, false],
        ];
    }

    public function testFlagOfAnotherTypeIsRefusedNamingTheArgument(): void
    {
        $this->assertRefusedNaming(
            'new_draft',
            static fn () => (new ArgumentReader())->flag(['new_draft' => 'true'], 'new_draft', false)
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array<string, mixed>|null $expected
     */
    #[DataProvider('acceptedOptionalObject')]
    public function testOptionalObjectIsAJsonObjectOrNull(array $arguments, ?array $expected): void
    {
        self::assertSame($expected, (new ArgumentReader())->optionalObject($arguments, 'sample_data'));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>|null}>
     */
    public static function acceptedOptionalObject(): array
    {
        return [
            'left out reads as not given' => [[], null],
            'JSON null reads as not given' => [['sample_data' => null], null],
            'an object is taken' => [['sample_data' => ['source' => 'mock']], ['source' => 'mock']],
            'an empty object, which decodes like an empty list, is taken' => [['sample_data' => []], []],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('refusedOptionalObject')]
    public function testOptionalObjectIsRefusedNamingTheArgument(array $arguments): void
    {
        $this->assertRefusedNaming(
            'sample_data',
            static fn () => (new ArgumentReader())->optionalObject($arguments, 'sample_data')
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function refusedOptionalObject(): array
    {
        return [
            'a list where an object is expected' => [['sample_data' => ['mock', 'custom']]],
            'text where an object is expected' => [['sample_data' => 'mock']],
        ];
    }

    public function testOnlyKnownArgumentNamesPass(): void
    {
        (new ArgumentReader())->onlyKnown(['template_id' => 'a', 'store_id' => 1], ['template_id', 'store_id', 'draft_id']);

        $this->addToAssertionCount(1);
    }

    public function testAnArgumentNameTheAbilityDoesNotTakeIsRefusedNamingItAndTheNamesItTakes(): void
    {
        $message = $this->refusalOf(
            static fn () => (new ArgumentReader())->onlyKnown(
                ['template_id' => 'a', 'draftid' => 3],
                ['template_id', 'store_id', 'draft_id']
            )
        );

        self::assertStringContainsString('"draftid"', $message);
        self::assertStringContainsString('template_id, store_id, draft_id', $message);
    }

    public function testAnUnknownNameInsideAnObjectArgumentIsNamedWithItsPath(): void
    {
        $message = $this->refusalOf(
            static fn () => (new ArgumentReader())->onlyKnown(
                ['sourse' => 'mock'],
                ['source', 'entity_id', 'variables'],
                'sample_data'
            )
        );

        self::assertStringContainsString('"sample_data.sourse"', $message);
    }

    /**
     * Asserts that the call is refused with a message that names the argument in quotes
     *
     * @param string $argument
     * @param callable(): mixed $call
     * @return void
     */
    private function assertRefusedNaming(string $argument, callable $call): void
    {
        self::assertStringContainsString('"' . $argument . '"', $this->refusalOf($call));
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
