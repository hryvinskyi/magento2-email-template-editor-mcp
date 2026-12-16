<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Preview\RecordFreePreview;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use Hryvinskyi\McpServer\Api\PersonalDataPolicyInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * While personal data is hidden from an ability, its preview reads no stored record: neither through its sample data
 * source nor through a directive of the body or subject that builds a block from the database
 */
class RecordFreePreviewTest extends TestCase
{
    use StubbedEditorScope;

    private const ABILITY = 'email_template_editor.template.render';
    private const PLAIN_BODY = '<p>{{var store.frontend_name}}</p>';

    /**
     * @param array{string, string, string} $preview Source, body and subject
     */
    #[DataProvider('acceptedPreviews')]
    public function testAPreviewThatReadsNoStoredRecordIsAccepted(bool $hidden, array $preview): void
    {
        $this->expectNotToPerformAssertions();

        $this->preview($hidden)->check(self::ABILITY, ...$preview);
    }

    /**
     * @return array<string, array{bool, array{string, string, string}}>
     */
    public static function acceptedPreviews(): array
    {
        return [
            // The record-free source that invents its records, with a body of plain variables.
            'mock with a body of variables, hidden' => [true, ['mock', self::PLAIN_BODY, 'Order {{var order_id}}']],
            // The list decides, not a hard-coded mock: the other record-free source passes too.
            'custom, hidden' => [true, ['custom', self::PLAIN_BODY, '']],
            // The editor shows a body's layout directive as a placeholder for the mock source.
            'a layout directive in the body with mock, hidden' => [
                true,
                ['mock', '{{layout handle="sales_email_order_items" order_id=$order_id}}', ''],
            ],
            // The store's email header, included in the exact form every sales template uses, reads no record.
            'the email header included in its exact form, hidden' => [
                true,
                ['mock', '{{template config_path="design/email/header_template"}}' . self::PLAIN_BODY, ''],
            ],
            // Single quotes and whitespace before the closing braces are the same exact form; the footer is the
            // other member of the list.
            'the email footer included with single quotes and a trailing space, hidden' => [
                true,
                ['custom', self::PLAIN_BODY . "{{template config_path='design/email/footer_template' }}", ''],
            ],
            // Not hidden: a source off the list is accepted, found by the code its provider answers, not by the
            // name it is registered under.
            'a source off the list, shown' => [false, ['stock_feed', self::PLAIN_BODY, '']],
            // Not hidden: no directive is refused.
            'a block directive, shown' => [false, ['last_order', '{{block id="footer"}}', '']],
        ];
    }

    public function testASourceNoProviderAnswersIsRefusedNamingTheCodesOfTheProvidersWhateverThePolicy(): void
    {
        $message = $this->refusalOf(
            fn () => $this->preview(false)->check(self::ABILITY, 'last_ordr', self::PLAIN_BODY, '')
        );

        self::assertStringContainsString('"sample_data.source"', $message);
        self::assertStringContainsString('stock_feed', $message);
        self::assertStringNotContainsString('external', $message);
    }

    public function testASourceOffTheRecordFreeListIsRefusedWhileHiddenNamingTheSourcesItAccepts(): void
    {
        $message = $this->refusalOf(
            fn () => $this->preview(true)->check(self::ABILITY, 'stock_feed', self::PLAIN_BODY, '')
        );

        self::assertStringContainsString('Personal data is hidden from this ability', $message);
        self::assertStringContainsString('mock, custom', $message);
    }

    /**
     * @param array{string, string, string} $preview Source, body and subject
     */
    #[DataProvider('recordReadingDirectives')]
    public function testADirectiveThatCanReadStoredRecordsIsRefusedWhileHidden(array $preview, string $named): void
    {
        $message = $this->refusalOf(fn () => $this->preview(true)->check(self::ABILITY, ...$preview));

        self::assertStringContainsString($named, $message);
        self::assertStringContainsString('can read stored records', $message);
    }

    /**
     * @return array<string, array{array{string, string, string}, string}>
     */
    public static function recordReadingDirectives(): array
    {
        return [
            // A block directive builds any block class, which can load a record by an id the template passes;
            // the mock source does not stop it.
            'a block directive in the body, mock' => [
                ['mock', '<p>{{block id="order_items" order_id="1"}}</p>', ''],
                '{{block}}',
            ],
            // The subject is rendered too, and a widget directive is the other member of the pair.
            'a widget directive in the subject' => [['mock', self::PLAIN_BODY, '{{widget type="x" id="1"}}'], '{{widget}}'],
            // Whitespace after the braces and upper case are the same directive.
            'a block directive with a space and in upper case' => [['custom', '{{ BLOCK id="footer"}}', ''], '{{block}}'],
            // Only the mock source turns a body's layout directive into a placeholder.
            'a layout directive with custom' => [
                ['custom', '{{layout handle="sales_email_order_items" order_id=$order_id}}', ''],
                '{{layout}}',
            ],
            // The subject is never turned into placeholders, whatever the source.
            'a layout directive in the subject with mock' => [
                ['mock', self::PLAIN_BODY, '{{layout handle="sales_email_order_items" order_id="1"}}'],
                '{{layout}}',
            ],
            // An included stored template runs its own layout directives for real, with the call's variables.
            'an include of the order email in the body, custom' => [
                ['custom', '{{template config_path="sales_email/order/template"}}', ''],
                '{{template}}',
            ],
            // The subject is rendered too, and the mock source does not stop an include.
            'an include of the order email in the subject, mock' => [
                ['mock', self::PLAIN_BODY, '{{template config_path="sales_email/order/template"}}'],
                '{{template}}',
            ],
            // A path on the list is accepted only in the exact form: another parameter reaches the included template.
            'an include of the email header with another parameter' => [
                ['custom', '{{template config_path="design/email/header_template" order_id=5}}', ''],
                '{{template}}',
            ],
            // A second, quoted config_path after a listed one: the template filter keeps the last value of a repeated
            // parameter, so this includes the order email.
            'an include of the email header followed by a second path' => [
                [
                    'custom',
                    '{{template config_path="design/email/header_template" config_path="sales_email/order/template"}}',
                    '',
                ],
                '{{template}}',
            ],
            // A layout directive nested in the handle of another holds braces, so it is refused.
            'a layout directive nested in the handle of another, mock' => [
                ['mock', '{{layout handle="{{layout handle=sales_email_order_items order_id=5 area=frontend "}}}}', ''],
                '{{layout}}',
            ],
            // A closing brace inside a parameter is a brace too.
            'a layout directive the placeholder does not replace, mock' => [
                ['mock', '{{layout handle="sales_email_order_items" order_id="1" note="}"}}', ''],
                '{{layout}}',
            ],
            // The email filter reads the letters after the braces as the name, so an underscore or a digit ends it.
            'a layout directive with an underscore after the name, mock' => [
                ['mock', '{{layout_x=1 handle="sales_email_order_items" order_id="1"}}', ''],
                '{{layout}}',
            ],
            'a template directive with an underscore after the name' => [
                ['mock', '{{template_x=1 config_path="sales_email/order/template"}}', ''],
                '{{template}}',
            ],
            'a block directive with a digit after the name' => [['custom', '{{block2 id="footer"}}', ''], '{{block}}'],
        ];
    }

    /**
     * The rule over an editor pool of four sources, one of them registered under a name that is not its code, a
     * record-free list of mock and custom, and the store's email header and footer as the includable templates
     *
     * @param bool $hidden Whether personal data is hidden from the ability
     * @return RecordFreePreview
     */
    private function preview(bool $hidden): RecordFreePreview
    {
        $providers = [];
        foreach (['mock' => 'mock', 'custom' => 'custom', 'last_order' => 'last_order', 'external' => 'stock_feed'] as $name => $code) {
            $provider = $this->createStub(SampleDataProviderInterface::class);
            $provider->method('getCode')->willReturn($code);
            $providers[$name] = $provider;
        }
        $pool = $this->createStub(SampleDataProviderPoolInterface::class);
        $pool->method('getAllProviders')->willReturn($providers);

        $policy = $this->createStub(PersonalDataPolicyInterface::class);
        $policy->method('hidesFor')->willReturnCallback(
            static fn (string $ability): bool => $hidden && $ability === self::ABILITY
        );

        return new RecordFreePreview(
            $pool,
            $policy,
            ['mock', 'custom'],
            ['design/email/header_template', 'design/email/footer_template']
        );
    }
}
