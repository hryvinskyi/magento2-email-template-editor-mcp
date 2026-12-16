<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Model\Ability;

use Hryvinskyi\EmailTemplateEditor\Api\Data\TemplateOverrideInterface;
use Hryvinskyi\EmailTemplateEditor\Api\Data\ThemeInterface;
use Hryvinskyi\EmailTemplateEditor\Api\DraftInPlaceWriterInterface;
use Hryvinskyi\EmailTemplateEditor\Api\LegacyTemplateRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateDraftSaverInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateLoaderInterface;
use Hryvinskyi\EmailTemplateEditor\Api\TemplateOverrideRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Api\ThemeRepositoryInterface;
use Hryvinskyi\EmailTemplateEditor\Exception\DraftNotWritableException;
use Hryvinskyi\EmailTemplateEditor\Model\DraftLastEditor;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Ability\SaveDraftAbility;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Argument\ArgumentReader;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\AccountNamesInterface;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Author\CallerAuthor;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Draft\DraftTarget;
use Hryvinskyi\EmailTemplateEditorMcp\Model\Scope\TemplateVersions;
use Hryvinskyi\EmailTemplateEditorMcp\Test\Unit\Fixture\StubbedEditorScope;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Email\Model\BackendTemplate;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where a draft saved by an MCP client goes, and what reaches the editor's draft saver with it
 *
 * An administrator's open editor autosaves into the working draft of a template and store view, so a save through MCP
 * never goes there unless the client names that draft. It writes into the draft of the store view the client names;
 * else into a new draft of the name the client gives; else into the store view's own draft named "MCP draft", the
 * newest one, which is created when there is none. A draft created that way starts from the subject, custom CSS and
 * theme of the version the client read, for every one of those the call leaves out. A draft that exists is written
 * through the editor's in-place writer, which refuses rather than forks when the row stopped being a draft; only a new
 * draft goes through the draft saver. The MCP draft is written into only while the caller is still its last editor
 * when the editor writes it; a draft the client names is written into whoever edited it last. Nothing ever publishes,
 * and a refused call writes nothing.
 *
 * The caller is an administrator, recorded as "jane.doe (MCP)": the drafts this test stores as last edited under that
 * name are the client's own, and one last edited as plain "jane.doe" is the same administrator's edit in the editor.
 */
class SaveDraftAbilityTest extends TestCase
{
    use StubbedEditorScope;

    private const ORDER = 'sales_email_order_template';
    private const COMMENT = 'sales_email_order_comment_template';
    private const ACCOUNT = 'customer_create_account_email_template';
    private const SAVED_ID = 501;
    private const ADMIN_ID = 7;

    /**
     * The sentence the answer opens with when the save started a new MCP draft and left the existing one as it is
     */
    private const STARTED_NEW = 'The MCP draft was edited by someone else, published or deleted, so a new MCP draft '
        . 'was started and that one was left as it is.';

    /**
     * Stored versions by id, in the order the repository lists them: template, store view, status, subject, custom
     * CSS, theme id, draft name, and the admin id and name of whoever edited it last
     */
    private const VERSIONS = [
        50 => [self::ORDER, 1, 'draft', 'Working subject', '.working {}', 5, null, 8, 'john.roe'],
        51 => [self::ORDER, 1, 'draft', 'Oldest MCP subject', '.oldest-mcp {}', null, 'MCP draft', 7, 'jane.doe (MCP)'],
        53 => [self::ORDER, 1, 'draft', 'Newest MCP subject', '.newest-mcp {}', 6, 'MCP draft', 7, 'jane.doe (MCP)'],
        52 => [self::ORDER, 1, 'draft', 'Older MCP subject', '.older-mcp {}', null, 'MCP draft', 7, 'jane.doe (MCP)'],
        55 => [self::ORDER, 1, 'draft', 'Holiday subject', '.holiday {}', 9, 'Holiday', 8, 'john.roe'],
        60 => [self::ORDER, 0, 'published', 'Published subject', '.published {}', 7, null, 8, 'john.roe'],
        61 => [self::ORDER, 0, 'draft', 'All views MCP subject', null, null, 'MCP draft', 7, 'jane.doe (MCP)'],
        62 => [self::ORDER, 0, 'draft', 'All views working subject', null, null, null, 8, 'john.roe'],
        70 => [
            self::COMMENT, 0, 'draft', 'Comment draft subject', '.comment-draft {}', 6, 'MCP draft',
            7, 'jane.doe (MCP)',
        ],
        71 => [
            self::COMMENT, 0, 'published', 'Comment published subject', '.comment-published {}', 8, null, 8, 'john.roe',
        ],
    ];

    /**
     * The version the editor opens when the call names none, by template and store view
     */
    private const CURRENT = [
        self::ORDER => [1 => 55, 0 => 62],
        self::COMMENT => [1 => 70, 0 => 70],
    ];

    /**
     * Legacy customisations by id: template, subject, custom CSS
     */
    private const LEGACY_ROWS = [900 => [self::ACCOUNT, 'Legacy subject', '.legacy {}']];

    private const THEMES = [5, 6, 7, 8, 9];

    /**
     * Every call that reached the editor's draft saver or in-place writer, in order, its fields sorted by name
     *
     * @var list<array<string, mixed>>
     */
    private array $saved = [];

    /**
     * How many of the first writes into an existing draft the in-place writer refuses, as it refuses a row that is
     * no longer a draft of the store view or that someone else edited since it was read
     */
    private int $writerRefusals = 0;

    /**
     * The failure the in-place writer throws when the write itself fails, as the editor's storage does when the
     * database loses the connection or picks the write as a deadlock victim
     *
     * @var CouldNotSaveException|null
     */
    private ?CouldNotSaveException $writeFailure = null;

    /**
     * The stored versions that stop being drafts of their store view (published or deleted) while a refused write
     * waits for the editor's locks
     *
     * @var list<int>
     */
    private array $goneMeanwhile = [];

    /**
     * The stored versions that are no longer drafts of their store view
     *
     * @var list<int>
     */
    private array $gone = [];

    /**
     * Who edited a stored version last, by version id, where a test changes it: admin id and name
     *
     * @var array<int, array{int|null, string}>
     */
    private array $lastEditors = [];

    public function testAFirstSaveOfATemplateWithNoVersionCreatesItsMcpDraftAuthoredByTheCaller(): void
    {
        $answer = $this->ability()->execute([
            'template_id' => self::ACCOUNT,
            'store_id' => 0,
            'content' => '<p>Welcome</p>',
            'subject' => 'Welcome aboard',
        ]);

        self::assertSame(
            [[
                'call' => 'save',
                'template' => self::ACCOUNT,
                'store' => 0,
                'content' => '<p>Welcome</p>',
                'fields' => ['draft_name' => 'MCP draft', 'template_subject' => 'Welcome aboard'],
                'entity_id' => null,
                'force_new' => true,
                'publish_intent' => false,
                'author' => ['id' => self::ADMIN_ID, 'name' => 'jane.doe (MCP)'],
            ]],
            $this->saved
        );
        self::assertStringContainsString('administrator', $answer['message']);
        unset($answer['message']);
        self::assertSame(
            [
                'draft_id' => self::SAVED_ID,
                'draft_name' => 'MCP draft',
                'forked' => false,
                'started_new' => false,
                'template_id' => self::ACCOUNT,
                'store_id' => 0,
            ],
            $answer
        );
    }

    /**
     * @param array<string, mixed> $arguments
     * @param array{int, bool}|null $writtenInto The existing draft the save is written into, and whether the write
     *        requires the caller still to be its last editor; null when the save creates a new draft
     * @param array<string, string> $fields
     * @param bool $forked
     * @param string|null $draftName
     * @param bool $startedNew
     * @param array<int, array{int|null, string}> $lastEditors Who edited a stored version last, where the row
     *        changes it
     */
    #[DataProvider('targets')]
    public function testTheSaveGoesToTheDraftTheTargetRuleChooses(
        array $arguments,
        ?array $writtenInto,
        array $fields,
        bool $forked,
        ?string $draftName,
        bool $startedNew = false,
        array $lastEditors = []
    ): void {
        $this->lastEditors = $lastEditors;

        $answer = $this->ability()->execute($arguments + ['content' => '<p>New body</p>']);

        $reached = [
            'template' => $arguments['template_id'],
            'store' => $arguments['store_id'],
            'content' => '<p>New body</p>',
            'fields' => $fields,
        ];
        self::assertSame(
            [
                $writtenInto === null
                    ? ['call' => 'save'] + $reached + [
                        'entity_id' => null,
                        'force_new' => true,
                        'publish_intent' => false,
                        'author' => ['id' => self::ADMIN_ID, 'name' => 'jane.doe (MCP)'],
                    ]
                    : ['call' => 'writeInto'] + $reached + [
                        'entity_id' => $writtenInto[0],
                        'author' => ['id' => self::ADMIN_ID, 'name' => 'jane.doe (MCP)'],
                        'only_if_last_edited_by_author' => $writtenInto[1],
                    ],
            ],
            $this->saved
        );
        self::assertSame(
            [$forked, $draftName, $startedNew, $startedNew],
            [
                $answer['forked'],
                $answer['draft_name'],
                $answer['started_new'],
                str_contains($answer['message'], self::STARTED_NEW),
            ]
        );
    }

    /**
     * @return array<string, array{
     *     0: array<string, mixed>,
     *     1: array{int, bool}|null,
     *     2: array<string, string>,
     *     3: bool,
     *     4: string|null,
     *     5?: bool,
     *     6?: array<int, array{int|null, string}>
     * }>
     */
    public static function targets(): array
    {
        return [
            'a draft of the call\'s store view is written in place whoever edited it last, nothing copied into it' => [
                ['template_id' => self::ORDER, 'store_id' => 1, 'draft_id' => 50],
                [50, false],
                [],
                false,
                null,
            ],
            'a published version sends the body to the existing MCP draft of the store view' => [
                ['template_id' => self::ORDER, 'store_id' => 0, 'draft_id' => 60],
                [61, true],
                [],
                true,
                'MCP draft',
            ],
            'a published version with no MCP draft in the store view starts one from the published version' => [
                ['template_id' => self::COMMENT, 'store_id' => 1, 'draft_id' => 71],
                null,
                [
                    'custom_css' => '.comment-published {}',
                    'draft_name' => 'MCP draft',
                    'template_subject' => 'Comment published subject',
                    'theme_id' => '8',
                ],
                true,
                'MCP draft',
            ],
            'a draft of All Store Views on a store view call starts the store view\'s MCP draft from it' => [
                ['template_id' => self::COMMENT, 'store_id' => 1, 'draft_id' => 70],
                null,
                [
                    'custom_css' => '.comment-draft {}',
                    'draft_name' => 'MCP draft',
                    'template_subject' => 'Comment draft subject',
                    'theme_id' => '6',
                ],
                true,
                'MCP draft',
            ],
            'without draft_id the MCP draft takes the body, not a newer draft without that name' => [
                ['template_id' => self::ORDER, 'store_id' => 0],
                [61, true],
                [],
                false,
                'MCP draft',
            ],
            'of several MCP drafts the newest takes the body, not a newer draft of another name' => [
                ['template_id' => self::ORDER, 'store_id' => 1],
                [53, true],
                [],
                false,
                'MCP draft',
            ],
            'an MCP draft of All Store Views is not the store view\'s, which starts from the current version' => [
                ['template_id' => self::COMMENT, 'store_id' => 1],
                null,
                [
                    'custom_css' => '.comment-draft {}',
                    'draft_name' => 'MCP draft',
                    'template_subject' => 'Comment draft subject',
                    'theme_id' => '6',
                ],
                false,
                'MCP draft',
            ],
            'with no version at all the MCP draft starts from the default subject and no empty value' => [
                ['template_id' => self::ACCOUNT, 'store_id' => 1],
                null,
                ['draft_name' => 'MCP draft', 'template_subject' => 'Default subject of ' . self::ACCOUNT],
                false,
                'MCP draft',
            ],
            'a legacy customisation is what a new MCP draft starts from' => [
                ['template_id' => self::ACCOUNT, 'store_id' => 1, 'legacy_id' => 900],
                null,
                ['custom_css' => '.legacy {}', 'draft_name' => 'MCP draft', 'template_subject' => 'Legacy subject'],
                false,
                'MCP draft',
            ],
            'a new draft takes its own name and starts from the current version' => [
                ['template_id' => self::ORDER, 'store_id' => 1, 'new_draft' => true, 'draft_name' => 'Spring sale'],
                null,
                [
                    'custom_css' => '.holiday {}',
                    'draft_name' => 'Spring sale',
                    'template_subject' => 'Holiday subject',
                    'theme_id' => '9',
                ],
                false,
                'Spring sale',
            ],
            'what the call sends wins over what a new draft would copy, an empty subject included' => [
                [
                    'template_id' => self::COMMENT,
                    'store_id' => 1,
                    'subject' => '',
                    'custom_css' => '.mine {}',
                    'theme_id' => 5,
                ],
                null,
                ['custom_css' => '.mine {}', 'draft_name' => 'MCP draft', 'template_subject' => '', 'theme_id' => '5'],
                false,
                'MCP draft',
            ],
            'into an existing draft the fields sent reach the writer as sent, an empty subject to clear it' => [
                [
                    'template_id' => self::ORDER,
                    'store_id' => 1,
                    'draft_id' => 50,
                    'subject' => '',
                    'custom_css' => '.new {}',
                    'theme_id' => 7,
                ],
                [50, false],
                ['custom_css' => '.new {}', 'template_subject' => '', 'theme_id' => '7'],
                false,
                null,
            ],
            'a subject of 255 multibyte letters, the most the editor stores, reaches the writer whole' => [
                ['template_id' => self::ORDER, 'store_id' => 1, 'draft_id' => 50, 'subject' => str_repeat('é', 255)],
                [50, false],
                ['template_subject' => str_repeat('é', 255)],
                false,
                null,
            ],
            'an MCP draft the same administrator edited last in the editor, without the MCP mark, is left to them' => [
                ['template_id' => self::ORDER, 'store_id' => 0],
                null,
                ['draft_name' => 'MCP draft', 'template_subject' => 'All views working subject'],
                false,
                'MCP draft',
                true,
                [61 => [self::ADMIN_ID, 'jane.doe']],
            ],
            'an MCP draft edited last under the caller\'s name but another id is left as another editor\'s' => [
                ['template_id' => self::ORDER, 'store_id' => 0],
                null,
                ['draft_name' => 'MCP draft', 'template_subject' => 'All views working subject'],
                false,
                'MCP draft',
                true,
                [61 => [8, 'jane.doe (MCP)']],
            ],
        ];
    }

    /**
     * The MCP draft refused under the editor's lock is set aside: the save starts a new MCP draft from the version the
     * client read, and never chooses again among the drafts that remain
     *
     * @param array<string, mixed> $arguments
     * @param int $refused The MCP draft the first write is aimed at, which the editor refuses
     * @param list<int> $goneMeanwhile The drafts published or deleted while the write waited for the editor's locks
     * @param array<string, string> $fields The fields the new MCP draft starts from
     * @param bool $forked
     */
    #[DataProvider('mcpDraftsSetAside')]
    public function testARefusedWriteIntoTheMcpDraftStartsANewMcpDraftAndSaysSo(
        array $arguments,
        int $refused,
        array $goneMeanwhile,
        array $fields,
        bool $forked
    ): void {
        $this->writerRefusals = 1;
        $this->goneMeanwhile = $goneMeanwhile;

        $answer = $this->ability()->execute($arguments + ['content' => '<p>Body</p>']);

        $author = ['id' => self::ADMIN_ID, 'name' => 'jane.doe (MCP)'];
        $reached = [
            'template' => $arguments['template_id'],
            'store' => $arguments['store_id'],
            'content' => '<p>Body</p>',
        ];
        self::assertSame(
            [
                ['call' => 'writeInto'] + $reached + [
                    'fields' => [],
                    'entity_id' => $refused,
                    'author' => $author,
                    'only_if_last_edited_by_author' => true,
                ],
                ['call' => 'save'] + $reached + [
                    'fields' => $fields,
                    'entity_id' => null,
                    'force_new' => true,
                    'publish_intent' => false,
                    'author' => $author,
                ],
            ],
            $this->saved
        );
        self::assertStringStartsWith(self::STARTED_NEW, $answer['message']);
        unset($answer['message']);
        self::assertSame(
            [
                'draft_id' => self::SAVED_ID,
                'draft_name' => 'MCP draft',
                'forked' => $forked,
                'started_new' => true,
                'template_id' => $arguments['template_id'],
                'store_id' => $arguments['store_id'],
            ],
            $answer
        );
    }

    /**
     * @return array<string, array{array<string, mixed>, int, list<int>, array<string, string>, bool}>
     */
    public static function mcpDraftsSetAside(): array
    {
        return [
            'published meanwhile, and the store view has no other MCP draft' => [
                ['template_id' => self::ORDER, 'store_id' => 0],
                61,
                [61],
                ['draft_name' => 'MCP draft', 'template_subject' => 'All views working subject'],
                false,
            ],
            'deleted meanwhile, beside an older MCP draft the caller edited last, from a published version' => [
                ['template_id' => self::ORDER, 'store_id' => 1, 'draft_id' => 60],
                53,
                [53],
                [
                    'custom_css' => '.published {}',
                    'draft_name' => 'MCP draft',
                    'template_subject' => 'Published subject',
                    'theme_id' => '7',
                ],
                true,
            ],
        ];
    }

    /**
     * A write into the MCP draft that fails, rather than being refused, reaches the client as it failed
     *
     * The failure says nothing about the MCP draft: it is still the caller's. Starting a new MCP draft would leave the
     * client's draft behind and tell the client someone else took it, which is false, so nothing else is written.
     */
    public function testAWriteIntoTheMcpDraftThatFailsReachesTheClientAndNothingElseIsWritten(): void
    {
        $this->writeFailure = new CouldNotSaveException(__('Could not save template override: %1', 'Deadlock found'));

        try {
            $this->ability()->execute(['template_id' => self::ORDER, 'store_id' => 1, 'content' => '<p>Body</p>']);
            self::fail('The save whose write failed was reported as made.');
        } catch (LocalizedException $failure) {
            self::assertSame($this->writeFailure, $failure);
        }

        self::assertSame(['writeInto'], array_column($this->saved, 'call'));
        self::assertSame([53], array_column($this->saved, 'entity_id'));
        self::assertSame([true], array_column($this->saved, 'only_if_last_edited_by_author'));
    }

    /**
     * A refused write into a draft the client names reaches the client as the editor says it, and is not retried: the
     * client chose that row
     */
    public function testARefusedWriteIntoTheDraftTheClientNamesReachesTheClientAsTheEditorSaysIt(): void
    {
        $this->writerRefusals = 1;

        $message = $this->refusalOf(fn () => $this->ability()->execute(
            ['template_id' => self::ORDER, 'store_id' => 1, 'draft_id' => 50, 'content' => '<p>Body</p>']
        ));

        self::assertSame(
            'Draft 50 is no longer a draft of this template in this store view. Read the template again.',
            $message
        );
        self::assertSame([50], array_column($this->saved, 'entity_id'));
        self::assertSame(['writeInto'], array_column($this->saved, 'call'));
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string> $named
     */
    #[DataProvider('refusedCalls')]
    public function testACallTheAbilityCannotSaveIsRefusedNamingTheArgumentAndWritesNothing(
        array $arguments,
        array $named
    ): void {
        $message = $this->refusalOf(fn () => $this->ability()->execute($arguments));

        foreach ($named as $argument) {
            self::assertStringContainsString('"' . $argument . '"', $message);
        }
        self::assertSame([], $this->saved);
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function refusedCalls(): array
    {
        $call = ['template_id' => self::ORDER, 'store_id' => 1, 'content' => '<p>Body</p>'];

        return [
            'a blank body' => [['content' => "  \n"] + $call, ['content']],
            'a theme that does not exist' => [$call + ['theme_id' => 99], ['theme_id']],
            'a version of another template' => [$call + ['draft_id' => 70], ['draft_id']],
            'an argument the ability does not take' => [$call + ['draftid' => 50], ['draftid']],
            'a blank name for a new draft' => [$call + ['new_draft' => true, 'draft_name' => ' '], ['draft_name']],
            'a name without a new draft' => [$call + ['draft_name' => 'Renamed'], ['draft_name']],
            'a new draft without a name' => [$call + ['new_draft' => true], ['draft_name']],
            'a new draft together with a named draft' => [
                $call + ['new_draft' => true, 'draft_name' => 'Spring sale', 'draft_id' => 50],
                ['new_draft', 'draft_id'],
            ],
            'a legacy customisation together with a named draft' => [
                $call + ['legacy_id' => 900, 'draft_id' => 50],
                ['draft_id', 'legacy_id'],
            ],
            'a subject longer than the editor stores' => [$call + ['subject' => str_repeat('a', 256)], ['subject']],
            'a new draft\'s name longer than the editor stores' => [
                $call + ['new_draft' => true, 'draft_name' => str_repeat('a', 256)],
                ['draft_name'],
            ],
        ];
    }

    /**
     * The ability over the stored versions, legacy rows and themes above, an administrator caller, and a draft saver
     * and in-place writer that record what reaches them
     *
     * @return SaveDraftAbility
     */
    private function ability(): SaveDraftAbility
    {
        $templates = $this->createStub(TemplateLoaderInterface::class);
        $templates->method('loadTemplate')->willReturnCallback(
            static fn (
                string $templateId,
                int $storeId = 0,
                ?int $draftId = null,
                bool $defaultOnly = false,
                ?int $legacyId = null
            ): array => self::payload($templateId, $storeId, $draftId, $legacyId)
        );

        $overrides = $this->createStub(TemplateOverrideRepositoryInterface::class);
        $overrides->method('getById')->willReturnCallback(
            function (int $id): TemplateOverrideInterface {
                if (!isset(self::VERSIONS[$id])) {
                    throw new NoSuchEntityException(__('No such version.'));
                }

                return $this->version($id);
            }
        );
        $overrides->method('getDrafts')->willReturnCallback(
            function (string $templateId, int $storeId): array {
                $drafts = [];
                foreach (self::VERSIONS as $id => [$template, $store, $status]) {
                    if ($template === $templateId
                        && $store === $storeId
                        && $status === 'draft'
                        && !in_array($id, $this->gone, true)
                    ) {
                        $drafts[$id] = $this->version($id);
                    }
                }

                return $drafts;
            }
        );

        $legacy = $this->createStub(LegacyTemplateRepositoryInterface::class);
        $legacy->method('getById')->willReturnCallback(
            function (int $id): ?BackendTemplate {
                if (!isset(self::LEGACY_ROWS[$id])) {
                    return null;
                }
                $row = $this->getMockBuilder(BackendTemplate::class)
                    ->disableOriginalConstructor()
                    ->onlyMethods([])
                    ->getMock();
                $row->setData('template_id', $id);
                $row->setData('orig_template_code', self::LEGACY_ROWS[$id][0]);

                return $row;
            }
        );

        $themes = $this->createStub(ThemeRepositoryInterface::class);
        $themes->method('getById')->willReturnCallback(
            function (int $id): ThemeInterface {
                if (!in_array($id, self::THEMES, true)) {
                    throw new NoSuchEntityException(__('No such theme.'));
                }

                return $this->createStub(ThemeInterface::class);
            }
        );

        $saver = $this->recordingSaver();

        return new SaveDraftAbility(
            new ArgumentReader(),
            $this->templateScope(),
            new TemplateVersions($overrides, $legacy),
            $themes,
            new DraftTarget($overrides, $templates, new DraftLastEditor()),
            $saver,
            $saver,
            $this->administratorAuthor()
        );
    }

    /**
     * The editor's payload of the version it opens: the one named, else the legacy customisation when the store view
     * has no version, else the current version, else the template's default
     *
     * @param string $templateId
     * @param int $storeId
     * @param int|null $draftId
     * @param int|null $legacyId
     * @return array<string, mixed>
     */
    private static function payload(string $templateId, int $storeId, ?int $draftId, ?int $legacyId): array
    {
        $shown = $draftId ?? self::CURRENT[$templateId][$storeId] ?? null;
        if ($shown !== null) {
            [, , , $subject, $customCss] = self::VERSIONS[$shown];

            return ['entity_id' => $shown, 'subject' => $subject, 'custom_css' => $customCss ?? ''];
        }
        if ($legacyId !== null) {
            [, $subject, $customCss] = self::LEGACY_ROWS[$legacyId];

            return ['entity_id' => null, 'subject' => $subject, 'custom_css' => $customCss];
        }

        return ['entity_id' => null, 'subject' => 'Default subject of ' . $templateId, 'custom_css' => ''];
    }

    /**
     * The stored version of this id
     *
     * @param int $id
     * @return TemplateOverrideInterface
     */
    private function version(int $id): TemplateOverrideInterface
    {
        [$template, $storeId, $status, $subject, $customCss, $themeId, $draftName, $editorId, $editorName]
            = self::VERSIONS[$id];
        [$editorId, $editorName] = $this->lastEditors[$id] ?? [$editorId, $editorName];
        $version = $this->createStub(TemplateOverrideInterface::class);
        $version->method('getEntityId')->willReturn($id);
        $version->method('getTemplateIdentifier')->willReturn($template);
        $version->method('getStoreId')->willReturn($storeId);
        $version->method('getStatus')->willReturn($status);
        $version->method('getTemplateSubject')->willReturn($subject);
        $version->method('getCustomCss')->willReturn($customCss);
        $version->method('getThemeId')->willReturn($themeId);
        $version->method('getDraftName')->willReturn($draftName);
        $version->method('getLastEditedByUserId')->willReturn($editorId);
        $version->method('getLastEditedByUsername')->willReturn($editorName);

        return $version;
    }

    /**
     * The author of an administrator calling with id 7, whose username is jane.doe
     *
     * @return CallerAuthor
     */
    private function administratorAuthor(): CallerAuthor
    {
        $context = $this->createStub(UserContextInterface::class);
        $context->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_ADMIN);
        $context->method('getUserId')->willReturn(self::ADMIN_ID);

        return new CallerAuthor($context, new class implements AccountNamesInterface {
            public function adminUsername(int $userId): ?string
            {
                return $userId === 7 ? 'jane.doe' : null;
            }

            public function integrationName(int $integrationId): ?string
            {
                return null;
            }
        });
    }

    /**
     * A draft saver and in-place writer that records every call into this test, its fields sorted by name, and
     * answers a fixed id; the writer refuses, after the call is recorded, as many times as the test says, and the
     * versions the test says were published or deleted meanwhile are then no longer drafts of their store view; or it
     * fails with the failure the test gives it
     *
     * @return TemplateDraftSaverInterface&DraftInPlaceWriterInterface
     */
    private function recordingSaver(): TemplateDraftSaverInterface&DraftInPlaceWriterInterface
    {
        $record = function (array $call): int {
            /** @var array<string, mixed> $call */
            $fields = $call['fields'];
            self::assertIsArray($fields);
            ksort($fields);
            $call['fields'] = $fields;
            $this->saved[] = $call;
            if ($call['call'] === 'writeInto' && $this->writeFailure !== null) {
                throw $this->writeFailure;
            }
            if ($call['call'] === 'writeInto' && $this->writerRefusals > 0) {
                $this->writerRefusals--;
                $this->gone = [...$this->gone, ...$this->goneMeanwhile];
                throw new DraftNotWritableException(__(
                    'Draft %1 is no longer a draft of this template in this store view. Read the template again.',
                    $call['entity_id']
                ));
            }

            return self::SAVED_ID;
        };

        return new class ($record) implements TemplateDraftSaverInterface, DraftInPlaceWriterInterface {
            /**
             * @param \Closure(array<string, mixed>): int $record
             */
            public function __construct(private readonly \Closure $record)
            {
            }

            /**
             * @inheritDoc
             */
            public function save(
                string $templateIdentifier,
                int $storeId,
                string $templateContent,
                array $fields,
                ?int $entityId,
                bool $forceNew,
                bool $publishIntent,
                ?array $author
            ): array {
                return [
                    'entity_id' => ($this->record)([
                        'call' => 'save',
                        'template' => $templateIdentifier,
                        'store' => $storeId,
                        'content' => $templateContent,
                        'fields' => $fields,
                        'entity_id' => $entityId,
                        'force_new' => $forceNew,
                        'publish_intent' => $publishIntent,
                        'author' => $author,
                    ]),
                    'forked' => false,
                ];
            }

            /**
             * @inheritDoc
             */
            public function writeInto(
                string $templateIdentifier,
                int $storeId,
                int $draftId,
                string $templateContent,
                array $fields,
                ?array $author,
                bool $onlyIfLastEditedByAuthor = false
            ): int {
                return ($this->record)([
                    'call' => 'writeInto',
                    'template' => $templateIdentifier,
                    'store' => $storeId,
                    'content' => $templateContent,
                    'fields' => $fields,
                    'entity_id' => $draftId,
                    'author' => $author,
                    'only_if_last_edited_by_author' => $onlyIfLastEditedByAuthor,
                ]);
            }
        };
    }
}
