<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Model\Ability;

use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\AdminRoles;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Magento\Email\Model\ResourceModel\Template as TemplateResource;
use Magento\Email\Model\Template;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A store's own customisation of a template, stored in Magento's email template table, is listed by its legacy id and
 * read as the current version when no managed version of the template exists
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class LegacyTemplateTest extends TestCase
{
    use CallsAbilities;

    private const TEMPLATE = 'sales_email_order_template';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    public function testALegacyCustomisationIsListedAndReadByItsLegacyId(): void
    {
        $legacyId = $this->storeLegacyCustomisation();
        $this->actAs(AdminRoles::grant(['Hryvinskyi_EmailTemplateEditor::editor'], 990321));

        $list = self::answerOf($this->call('email_template_editor.template.get_list', ['search' => 'new order']));
        $template = self::answerOf($this->call(
            'email_template_editor.template.get',
            ['template_id' => self::TEMPLATE, 'legacy_id' => $legacyId]
        ));

        self::assertIsArray($list['templates']);
        $listed = array_values(array_filter(
            $list['templates'],
            static fn (mixed $entry): bool => is_array($entry) && $entry['id'] === self::TEMPLATE
        ));
        self::assertCount(1, $listed);
        self::assertIsArray($listed[0]['versions']);
        self::assertContains($legacyId, array_column($listed[0]['versions'], 'legacy_id'));
        self::assertIsArray($template['current']);
        self::assertSame(
            [true, $legacyId, null, '<p>Our own order email.</p>', 'Your order with us'],
            [
                $template['current']['legacy'],
                $template['current']['legacy_id'],
                $template['current']['draft_id'],
                $template['current']['body'],
                $template['current']['subject'],
            ]
        );
    }

    /**
     * Store a customisation of the order template in Magento's email template table
     *
     * @return int Its id
     */
    private function storeLegacyCustomisation(): int
    {
        $row = self::objectManager()->create(Template::class);
        self::assertInstanceOf(Template::class, $row);
        $row->setData([
            'template_code' => 'Our own new order email',
            'template_text' => '<p>Our own order email.</p>',
            'template_subject' => 'Your order with us',
            'template_type' => Template::TYPE_HTML,
            'orig_template_code' => self::TEMPLATE,
        ]);
        $resource = self::objectManager()->get(TemplateResource::class);
        self::assertInstanceOf(TemplateResource::class, $resource);
        $resource->save($row);
        $id = $row->getId();
        self::assertIsNumeric($id);

        return (int) $id;
    }
}
