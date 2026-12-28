<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Processor;

use KaririCode\Dotenv\Contract\VariableProcessor;

/**
 * Ends a URL value with exactly one slash, so `APP_URL=https://example.com` and
 * `https://example.com/` read alike and a path can be appended to either.
 *
 * Preconditions: none; the value is not checked, so one that is not a URL gets the
 * slash too, and an empty value becomes `/`.
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Processor\UrlNormalizerProcessor;
 *
 * $processor = new UrlNormalizerProcessor();
 *
 * // the result always ends with exactly one slash
 * assert($processor->process('https://shop.example.com', null) === 'https://shop.example.com/');
 * assert($processor->process('https://shop.example.com//', null) === 'https://shop.example.com/');
 * ```
 *
 * References: SPEC-007. ARFA 1.3 P1: values transform, the source stays.
 *
 * @api
 */
final readonly class UrlNormalizerProcessor implements VariableProcessor
{
    #[\Override]
    public function process(#[\SensitiveParameter] string $rawValue, #[\SensitiveParameter] mixed $typedValue): string
    {
        return rtrim($rawValue, '/') . '/';
    }
}
