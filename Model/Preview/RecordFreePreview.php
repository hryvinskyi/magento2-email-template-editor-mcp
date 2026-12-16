<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Preview;

use Hryvinskyi\EmailTemplateEditor\Api\SampleDataProviderPoolInterface;
use Hryvinskyi\McpServer\Api\PersonalDataPolicyInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * While personal data is hidden from an ability, its preview reads no stored record
 *
 * A rendered preview is one string of HTML, and the MCP server hides personal data by the key it sits under: it
 * cannot see a customer's name or address inside that string. So while the server hides personal data from the
 * ability, a preview is accepted only when nothing in it can read a stored record:
 * - its sample data source is on the record-free list (a source another module adds to the editor's pool is refused
 *   until someone lists it);
 * - neither the body nor the subject holds a `{{block}}` or `{{widget}}` directive, which builds a block that can load
 *   a record by an id the template passes, whatever the source;
 * - neither holds a `{{template}}` directive, which renders a stored email template with the preview's variables and
 *   runs that template's own layout directives for real, whatever the source. The one exception is an include in
 *   the exact form `{{template config_path="<path>"}}`, with no other parameter, of a path on the includable list,
 *   which ships the store's email header and footer that every sales email includes in that form;
 * - neither holds a `{{layout}}` directive, except in the body with the mock source and in the form the editor shows
 *   as a placeholder there. The subject is never turned into placeholders, and a layout directive with a brace
 *   inside it is refused, whatever the editor would make of it.
 *
 * When personal data is not hidden from the ability, every source of the editor's pool and every directive is
 * accepted. A source is matched by the code its provider answers, never by the name it is registered under.
 */
class RecordFreePreview
{
    private const SOURCE = 'sample_data.source';
    private const MOCK = 'mock';

    /**
     * A directive the email filter runs under one of these names
     *
     * The filter reads the letters after the opening braces as the name, so the name ends at any other character,
     * an underscore or a digit included.
     */
    private const RECORD_READING_DIRECTIVE = '/\{\{\s*(block|widget|template)(?![a-z])/i';

    /**
     * An include of a stored email template in its exact form: the configuration path and no other parameter
     */
    private const EXACT_INCLUDE = '/\{\{template\s+config_path=(["\'])([^"\'{}]+)\1\s*\}\}/';
    private const LAYOUT_DIRECTIVE = '/\{\{\s*layout(?![a-z])/i';

    /**
     * A layout directive with no brace inside it, which the editor's renderer shows as a placeholder for the mock source
     *
     * Only a directive without braces is accepted, so the rule does not depend on how the renderer reads a brace
     * inside a parameter: a layout directive with a brace before its closing `}}` stays in the body and is refused.
     */
    private const LAYOUT_PLACEHOLDER = '/\{\{layout\s+[^{}]*\}\}/i';

    /**
     * @param SampleDataProviderPoolInterface $sources The editor's sample data sources
     * @param PersonalDataPolicyInterface $personalData
     * @param list<string> $recordFreeSources Codes of the sources that read no stored record
     * @param list<string> $includableConfigPaths Configuration paths of the stored email templates that read no
     *     stored record, and so may be included in the exact form while personal data is hidden
     */
    public function __construct(
        private readonly SampleDataProviderPoolInterface $sources,
        private readonly PersonalDataPolicyInterface $personalData,
        private readonly array $recordFreeSources = [],
        private readonly array $includableConfigPaths = []
    ) {
    }

    /**
     * Refuses a preview that could read a stored record while personal data is hidden from the ability
     *
     * @param string $abilityName The ability that renders the preview
     * @param string $source Code of the sample data source
     * @param string $body The body that will be rendered
     * @param string $subject The subject that will be rendered
     * @return void
     * @throws LocalizedException When no source has the code, or the preview could read a stored record
     */
    public function check(string $abilityName, string $source, string $body, string $subject): void
    {
        $codes = $this->codes();
        if (!in_array($source, $codes, true)) {
            throw new LocalizedException(__(
                'The argument "%1" names no sample data source. Use one of: %2.',
                self::SOURCE,
                implode(', ', $codes)
            ));
        }
        if (!$this->personalData->hidesFor($abilityName)) {
            return;
        }

        $accepted = array_values(array_intersect($this->recordFreeSources, $codes));
        if (!in_array($source, $accepted, true)) {
            throw new LocalizedException(__(
                'Personal data is hidden from this ability, so a preview may use only sample data that reads no '
                . 'stored record. The argument "%1" accepts: %2. An administrator can show personal data to this '
                . 'ability on the MCP Server page.',
                self::SOURCE,
                implode(', ', $accepted)
            ));
        }

        foreach ([$body, $subject] as $text) {
            $checked = $this->withoutIncludableTemplates($text);
            if (preg_match(self::RECORD_READING_DIRECTIVE, $checked, $directive) === 1) {
                throw new LocalizedException(__(
                    'The {{%1}} directive can read stored records, so it is refused while personal data is hidden '
                    . 'from this ability. An administrator can show personal data to this ability on the MCP Server '
                    . 'page.',
                    strtolower($directive[1])
                ));
            }
        }

        $shownAsPlaceholder = $source === self::MOCK
            ? preg_replace(self::LAYOUT_PLACEHOLDER, '', $body) ?? $body
            : $body;
        if (preg_match(self::LAYOUT_DIRECTIVE, $shownAsPlaceholder . "\n" . $subject) === 1) {
            throw new LocalizedException(__(
                'The {{layout}} directive can read stored records, so it is refused while personal data is hidden '
                . 'from this ability. With the mock sample data source, a {{layout handle="..."}} directive in the '
                . 'body is shown as a placeholder.'
            ));
        }
    }

    /**
     * The text with every exact include of a template on the includable list taken out
     *
     * @param string $text A body or subject
     * @return string
     */
    private function withoutIncludableTemplates(string $text): string
    {
        // A failed match run answers null; the text is then checked whole, so nothing is accepted by mistake.
        return preg_replace_callback(
            self::EXACT_INCLUDE,
            fn (array $include): string => in_array($include[2], $this->includableConfigPaths, true)
                ? ''
                : $include[0],
            $text
        ) ?? $text;
    }

    /**
     * The codes the editor's sample data sources answer
     *
     * @return list<string>
     */
    private function codes(): array
    {
        $codes = [];
        foreach ($this->sources->getAllProviders() as $provider) {
            $codes[] = $provider->getCode();
        }

        return $codes;
    }
}
