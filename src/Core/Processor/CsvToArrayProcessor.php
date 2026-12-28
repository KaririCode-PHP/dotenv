<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Processor;

use KaririCode\Dotenv\Contract\VariableProcessor;
use KaririCode\Dotenv\Exception\ConfigurationException;

/**
 * Splits a separated value into a list of trimmed strings, so `HOSTS=a, b,,c`
 * reads as `['a', 'b', '', 'c']`: an empty item is kept, and a blank value is an
 * empty list.
 *
 * Preconditions: the separator is a non-empty string.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Processor\CsvToArrayProcessor;
 *
 * $hosts = new CsvToArrayProcessor()->process('shop.example.com, admin.example.com,', null);
 *
 * // every item is kept, the empty one after the last comma too
 * assert($hosts === ['shop.example.com', 'admin.example.com', '']);
 * ```
 *
 * References: SPEC-007. ARFA 1.3 P1: values transform, the source stays.
 *
 * @api
 */
final readonly class CsvToArrayProcessor implements VariableProcessor
{
    /** @var non-empty-string */
    private string $separator;

    /**
     * @throws ConfigurationException When the separator is empty.
     */
    public function __construct(string $separator = ',')
    {
        if ($separator === '') {
            throw ConfigurationException::emptySeparator();
        }

        $this->separator = $separator;
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function process(#[\SensitiveParameter] string $rawValue, #[\SensitiveParameter] mixed $typedValue): array
    {
        if (trim($rawValue) === '') {
            return [];
        }

        return array_map(trim(...), explode($this->separator, $rawValue));
    }
}
