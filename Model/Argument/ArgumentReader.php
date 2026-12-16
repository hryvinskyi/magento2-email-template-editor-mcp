<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\EmailTemplateEditorMcp\Model\Argument;

use Magento\Framework\Exception\LocalizedException;

/**
 * Reads the arguments of an MCP call, one at a time, in the JSON type each one declares
 *
 * The arguments are the client's, decoded from JSON, and as untrusted as a request body. A value is taken only in its
 * declared type and never coerced: a number sent as text, or a list sent where an object is expected, is refused, so
 * a client learns about a wrong call instead of having it read as something it did not mean. Left out and JSON null
 * read the same way. Every refusal names the argument and says what it must be, so the client can correct the call.
 *
 * The MCP server does not check arguments against an ability's input schema, so an ability that promises
 * `additionalProperties: false` keeps that promise through onlyKnown(), once for its own arguments and once for each
 * object argument it reads.
 */
class ArgumentReader
{
    /**
     * Text that must be sent and must not be blank; returned as sent, untrimmed
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @return string
     * @throws LocalizedException When the argument is left out, is not text, or is blank
     */
    public function requiredText(array $arguments, string $name): string
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            throw new LocalizedException(__('The argument "%1" is required.', $name));
        }
        $text = $this->text($value, $name);
        if (trim($text) === '') {
            throw new LocalizedException(__('The argument "%1" must not be blank.', $name));
        }

        return $text;
    }

    /**
     * Text that may be left out; empty text is a value of its own
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @return string|null Null when the argument is left out or null
     * @throws LocalizedException When the argument is not text
     */
    public function optionalText(array $arguments, string $name): ?string
    {
        $value = $arguments[$name] ?? null;

        return $value === null ? null : $this->text($value, $name);
    }

    /**
     * A store id: 0 (All Store Views) when left out, else a whole number of 0 or more
     *
     * Whether a store view of that id exists is not checked here.
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @return int
     * @throws LocalizedException When the argument is not a whole number of 0 or more
     */
    public function storeId(array $arguments, string $name): int
    {
        $value = $arguments[$name] ?? null;

        return $value === null ? 0 : $this->wholeNumber($value, $name, 0);
    }

    /**
     * The id of a stored row, which may be left out: a whole number of 1 or more
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @return int|null Null when the argument is left out or null
     * @throws LocalizedException When the argument is not a whole number of 1 or more
     */
    public function optionalId(array $arguments, string $name): ?int
    {
        $value = $arguments[$name] ?? null;

        return $value === null ? null : $this->wholeNumber($value, $name, 1);
    }

    /**
     * A boolean, or the default when it is left out
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @param bool $default
     * @return bool
     * @throws LocalizedException When the argument is not a boolean
     */
    public function flag(array $arguments, string $name, bool $default): bool
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            return $default;
        }
        if (!is_bool($value)) {
            throw new LocalizedException(__('The argument "%1" must be true or false.', $name));
        }

        return $value;
    }

    /**
     * A JSON object, which may be left out
     *
     * An empty JSON object decodes like an empty list, so an empty array is taken as an empty object; a list with
     * items is refused.
     *
     * @param array<string, mixed> $arguments
     * @param string $name
     * @return array<string, mixed>|null Null when the argument is left out or null
     * @throws LocalizedException When the argument is not an object
     */
    public function optionalObject(array $arguments, string $name): ?array
    {
        $value = $arguments[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new LocalizedException(__('The argument "%1" must be an object.', $name));
        }

        $object = [];
        foreach ($value as $key => $item) {
            $object[(string) $key] = $item;
        }

        return $object;
    }

    /**
     * Refuses the first argument name that is not one of the names the ability takes
     *
     * @param array<string, mixed> $arguments The arguments of the call, or of one object argument
     * @param list<string> $known The names the ability takes at this level
     * @param string $prefix The path of the object argument these arguments sit in; empty at the top level
     * @return void
     * @throws LocalizedException When an argument name is not one the ability takes
     */
    public function onlyKnown(array $arguments, array $known, string $prefix = ''): void
    {
        foreach (array_keys($arguments) as $name) {
            if (in_array((string) $name, $known, true)) {
                continue;
            }

            throw new LocalizedException(__(
                'The argument "%1" is not taken by this ability. It takes: %2.',
                $prefix === '' ? (string) $name : $prefix . '.' . $name,
                implode(', ', $known)
            ));
        }
    }

    /**
     * The value as text
     *
     * @param mixed $value
     * @param string $name
     * @return string
     * @throws LocalizedException When the value is not text
     */
    private function text(mixed $value, string $name): string
    {
        if (!is_string($value)) {
            throw new LocalizedException(__('The argument "%1" must be text.', $name));
        }

        return $value;
    }

    /**
     * The value as a whole number of at least the minimum
     *
     * @param mixed $value
     * @param string $name
     * @param int $minimum
     * @return int
     * @throws LocalizedException When the value is not a whole number, or is below the minimum
     */
    private function wholeNumber(mixed $value, string $name, int $minimum): int
    {
        if (!is_int($value) || $value < $minimum) {
            throw new LocalizedException(
                __('The argument "%1" must be a whole number of %2 or more.', $name, $minimum)
            );
        }

        return $value;
    }
}
