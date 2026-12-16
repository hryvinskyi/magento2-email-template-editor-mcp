<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateEditPublisherInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fake\FixedUserContext;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CallsAbilities;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Integration\Fixture\CreatesIntegrations;
use Magento\Authorization\Model\UserContextInterface;
use Magento\TestFramework\Bootstrap as TestBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\TestCase;

/**
 * A draft saved through the MCP server lands in the database in a draft of its own, recorded under the caller, and
 * leaves the administrator's working draft and the publication as they were
 *
 * An administrator calling through MCP is recorded as "<username> (MCP)", which the editor's own saves under the same
 * account (the username alone) are told apart from.
 */
#[AppArea('webapi_rest')]
#[DbIsolation(true)]
class SaveDraftAbilityTest extends TestCase
{
    use CallsAbilities;
    use CreatesIntegrations;

    private const TEMPLATE = 'sales_email_order_template';
    private const SAVE = 'email_template_editor.draft.save';

    protected function tearDown(): void
    {
        $this->forgetCaller();
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '0')]
    public function testSavesWithoutADraftIdWriteIntoOneMcpDraftUnderTheAdministratorAndSpareTheWorkingDraft(): void
    {
        $working = $this->storeDraft(1, '<p>The administrator\'s body</p>', [
            'template_subject' => 'The administrator\'s subject',
            'custom_css' => '.admin { color: #123456; }',
        ]);
        [$adminId, $username] = $this->sandboxAdministrator();
        $this->actAs(new FixedUserContext($adminId));

        $first = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'content' => '<p>First body</p>']
        ));
        $second = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'content' => '<p>Second body</p>']
        ));
        $read = self::answerOf($this->call(
            'email_template_editor.template.get',
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'draft_id' => $first['draft_id']]
        ));

        self::assertSame(
            [$first['draft_id'], false, false],
            [$second['draft_id'], $first['forked'], $second['forked']]
        );
        self::assertNotSame($working, $first['draft_id']);
        self::assertIsInt($first['draft_id']);
        $draft = $this->row($first['draft_id']);
        self::assertSame(
            [
                'MCP draft',
                1,
                TemplateOverrideInterface::STATUS_DRAFT,
                '<p>Second body</p>',
                'The administrator\'s subject',
                '.admin { color: #123456; }',
                [$adminId, $username . ' (MCP)', $adminId, $username . ' (MCP)'],
            ],
            [
                $draft->getDraftName(),
                $draft->getStoreId(),
                $draft->getStatus(),
                $draft->getTemplateContent(),
                $draft->getTemplateSubject(),
                $draft->getCustomCss(),
                [
                    $draft->getCreatedByUserId(),
                    $draft->getCreatedByUsername(),
                    $draft->getLastEditedByUserId(),
                    $draft->getLastEditedByUsername(),
                ],
            ]
        );
        self::assertSame('<p>The administrator\'s body</p>', $this->row($working)->getTemplateContent());
        self::assertIsArray($read['current']);
        self::assertSame('<p>Second body</p>', $read['current']['body']);
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '0')]
    public function testASaveOverThePublishedVersionStartsTheMcpDraftFromItAndPublishesNothing(): void
    {
        $publisher = self::objectManager()->get(TemplateEditPublisherInterface::class);
        self::assertInstanceOf(TemplateEditPublisherInterface::class, $publisher);
        $published = $publisher->publishEdit(
            self::TEMPLATE,
            0,
            '<p>What customers receive</p>',
            ['template_subject' => 'P'],
            null,
            true,
            null,
            null
        )['entity_id'];
        $working = $this->storeDraft(0, '<p>The administrator\'s body</p>', ['template_subject' => 'Working']);
        [$adminId] = $this->sandboxAdministrator();
        $this->actAs(new FixedUserContext($adminId));

        $answer = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'draft_id' => $published, 'content' => '<p>The client\'s body</p>']
        ));

        self::assertTrue($answer['forked']);
        self::assertIsInt($answer['draft_id']);
        self::assertNotContains($answer['draft_id'], [$published, $working]);
        $draft = $this->row($answer['draft_id']);
        self::assertSame(
            ['MCP draft', TemplateOverrideInterface::STATUS_DRAFT, '<p>The client\'s body</p>', 'P'],
            [$draft->getDraftName(), $draft->getStatus(), $draft->getTemplateContent(), $draft->getTemplateSubject()]
        );
        $publication = $this->row($published);
        self::assertSame(
            [TemplateOverrideInterface::STATUS_PUBLISHED, '<p>What customers receive</p>'],
            [$publication->getStatus(), $publication->getTemplateContent()]
        );
        self::assertSame('<p>The administrator\'s body</p>', $this->row($working)->getTemplateContent());
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '0')]
    public function testAnIntegrationIsRecordedByItsNameAndNoAdministratorId(): void
    {
        $integrationId = $this->createIntegration('Store Copywriter', ['Hryvinskyi_EmailTemplateEditor::editor']);
        $this->actAs(new FixedUserContext($integrationId, UserContextInterface::USER_TYPE_INTEGRATION));

        $answer = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'content' => '<p>Written by the copywriter</p>']
        ));

        self::assertIsInt($answer['draft_id']);
        $draft = $this->row($answer['draft_id']);
        self::assertSame(
            [null, 'Store Copywriter (integration)', null, 'Store Copywriter (integration)'],
            [
                $draft->getCreatedByUserId(),
                $draft->getCreatedByUsername(),
                $draft->getLastEditedByUserId(),
                $draft->getLastEditedByUsername(),
            ]
        );
    }

    #[Config('hryvinskyi_mcp_server/graphql/enabled', '0')]
    #[Config('hryvinskyi_mcp_server/general/read_only_mode', '0')]
    public function testASaveAfterTheAdministratorEditedTheMcpDraftInTheEditorStartsANewOneAndLeavesTheirEdit(): void
    {
        [$adminId, $username] = $this->sandboxAdministrator();
        $this->actAs(new FixedUserContext($adminId));
        $first = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'content' => '<p>The client\'s first body</p>']
        ));
        self::assertIsInt($first['draft_id']);
        $this->draftSaver()->save(
            self::TEMPLATE,
            1,
            '<p>The administrator\'s own body</p>',
            [],
            $first['draft_id'],
            false,
            false,
            ['id' => $adminId, 'name' => $username]
        );

        $second = self::answerOf($this->call(
            self::SAVE,
            ['template_id' => self::TEMPLATE, 'store_id' => 1, 'content' => '<p>The client\'s second body</p>']
        ));

        self::assertSame(
            '<p>The administrator\'s own body</p>',
            $this->row($first['draft_id'])->getTemplateContent()
        );
        self::assertNotSame($first['draft_id'], $second['draft_id']);
        self::assertTrue($second['started_new'] ?? null);
    }

    /**
     * Store a new draft of the template through the editor's own saver, as an administrator's editor does
     *
     * @param int $storeId
     * @param string $body
     * @param array<string, string> $fields
     * @return int Its id
     */
    private function storeDraft(int $storeId, string $body, array $fields): int
    {
        return $this->draftSaver()
            ->save(self::TEMPLATE, $storeId, $body, $fields, null, true, false, null)['entity_id'];
    }

    /**
     * The editor's own draft saver, the one its screen saves through
     *
     * @return TemplateDraftSaverInterface
     */
    private function draftSaver(): TemplateDraftSaverInterface
    {
        $saver = self::objectManager()->get(TemplateDraftSaverInterface::class);
        self::assertInstanceOf(TemplateDraftSaverInterface::class, $saver);

        return $saver;
    }

    /**
     * The id and username of the administrator account the test sandbox is installed with
     *
     * @return array{int, string}
     */
    private function sandboxAdministrator(): array
    {
        $users = self::objectManager()->get(UserFactory::class);
        self::assertInstanceOf(UserFactory::class, $users);
        $user = $users->create()->loadByUsername(TestBootstrap::ADMIN_NAME);
        $id = $user->getId();
        self::assertIsNumeric($id);

        return [(int) $id, TestBootstrap::ADMIN_NAME];
    }

    /**
     * The stored row of this id, read from the database
     *
     * @param int $id
     * @return TemplateOverrideInterface
     */
    private function row(int $id): TemplateOverrideInterface
    {
        $overrides = self::objectManager()->get(TemplateOverrideRepositoryInterface::class);
        self::assertInstanceOf(TemplateOverrideRepositoryInterface::class, $overrides);

        return $overrides->getById($id);
    }
}
