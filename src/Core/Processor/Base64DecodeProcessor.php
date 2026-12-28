<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Processor;

use KaririCode\Dotenv\Contract\VariableProcessor;
use KaririCode\Dotenv\Exception\ConversionException;

/**
 * Decodes a base64 value into its bytes, so binary secrets such as
 * certificates can live on one line of a .env file; invalid base64 is a
 * ConversionException, never a silent empty string.
 *
 * Preconditions: the raw value is standard base64 (strict alphabet).
 *
 * Thread-safety: stateless; one instance serves every caller.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Processor\Base64DecodeProcessor;
 * use KaririCode\Dotenv\Dotenv;
 *
 * $file = tempnam(sys_get_temp_dir(), 'env');
 * file_put_contents($file, 'SIGNING_SECRET_B64=' . base64_encode("\x00\x01secret") . "\n");
 *
 * $dotenv = new Dotenv(dirname($file), null, basename($file));
 * $dotenv->addProcessor('*_B64', new Base64DecodeProcessor());
 * $dotenv->load();
 * unlink($file);
 *
 * assert($dotenv->get('SIGNING_SECRET_B64') === "\x00\x01secret");
 * ```
 *
 * References: SPEC-007. ARFA 1.3 P1: values transform, the source stays.
 *
 * @api
 */
final readonly class Base64DecodeProcessor implements VariableProcessor
{
    #[\Override]
    public function process(#[\SensitiveParameter] string $rawValue, #[\SensitiveParameter] mixed $typedValue): string
    {
        $decoded = base64_decode($rawValue, true);

        if ($decoded === false) {
            throw ConversionException::invalidBase64();
        }

        return $decoded;
    }
}
