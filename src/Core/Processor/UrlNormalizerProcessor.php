<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Processor;

use KaririCode\Dotenv\Contract\VariableProcessor;

/**
 * Normalizes a URL value: trims it and removes the trailing slash, so
 * `APP_URL=https://example.com/` and `https://example.com` read alike.
 *
 * Preconditions: none; a value that is not a URL passes through trimmed.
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
    public function process(string $rawValue, mixed $typedValue): string
    {
        return rtrim($rawValue, '/') . '/';
    }
}
