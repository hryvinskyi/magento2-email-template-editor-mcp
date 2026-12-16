<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Answer;

/**
 * A version of a template as an MCP client reads it, from a summary the editor builds for its list or its payload
 *
 * The answer holds the facts a client needs to choose a version and nothing else. Every version says its `draft_id`
 * (null for a customisation stored in Magento's own email template table, which no draft id addresses), whether it is
 * such a legacy customisation and its `legacy_id`. The other facts are given when the editor's summary holds them.
 * The administrators who created and last edited a version are given by username as `created_by` and
 * `last_edited_by`. A version's body, stylesheets, sample source and typed sample values are never given: bodies are
 * read one version at a time, and the typed sample values are data a person entered, kept in one JSON string the MCP
 * server's personal-data filter cannot read.
 */
class VersionSummary
{
    /**
     * The facts given when the editor's summary holds them: its key => the key of the answer, in the answer's order
     */
    private const FACTS = [
        'store_id' => 'store_id',
        'store_ids' => 'store_ids',
        'status' => 'status',
        'label' => 'label',
        'draft_name' => 'draft_name',
        'theme_id' => 'theme_id',
        'is_active' => 'is_active',
        'scheduled_at' => 'scheduled_at',
        'active_from' => 'active_from',
        'active_to' => 'active_to',
        'created_by_username' => 'created_by',
        'last_edited_by' => 'last_edited_by',
        'created_at' => 'created_at',
        'updated_at' => 'updated_at',
    ];

    /**
     * The answer for one summary of the editor
     *
     * @param array<mixed> $summary
     * @return array<string, scalar|list<int>|null>
     */
    public function of(array $summary): array
    {
        $legacyId = $this->id($summary['legacy_id'] ?? null);
        $answer = [
            'draft_id' => $this->id($summary['entity_id'] ?? null),
            'legacy' => $legacyId !== null,
            'legacy_id' => $legacyId,
        ];
        foreach (self::FACTS as $from => $to) {
            if (array_key_exists($from, $summary)) {
                $answer[$to] = $this->fact($summary[$from]);
            }
        }

        return $answer;
    }

    /**
     * A row id, or null when there is none
     *
     * @param mixed $value
     * @return int|null
     */
    private function id(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * A scalar as it is, a list as the ids it holds, anything else as null
     *
     * @param mixed $value
     * @return scalar|list<int>|null
     */
    private function fact(mixed $value): string|int|float|bool|array|null
    {
        if (!is_array($value)) {
            return is_scalar($value) ? $value : null;
        }

        $ids = [];
        foreach ($value as $item) {
            if (is_numeric($item)) {
                $ids[] = (int) $item;
            }
        }

        return $ids;
    }
}
