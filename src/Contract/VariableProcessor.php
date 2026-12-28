<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Contract;

/**
 * Post-load transformer applied to environment variable values.
 * Processors run after type casting and can further transform the typed value.
 *
 * Preconditions: process() receives the decrypted raw string and the value
 * after type casting; it returns the value the application reads.
 *
 * Thread-safety: implementations are stateless.
 *
 * Side effects: none in the built-in processors; an implementation must add
 * none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Contract\VariableProcessor;
 * use KaririCode\Dotenv\Dotenv;
 *
 * $toCents = new class implements VariableProcessor {
 *     public function process(string $rawValue, mixed $typedValue): int
 *     {
 *         return (int) round((float) $typedValue * 100);
 *     }
 * };
 *
 * $file = tempnam(sys_get_temp_dir(), 'env');
 * file_put_contents($file, "SHIPPING_FEE=12.50\n");
 *
 * $dotenv = new Dotenv(dirname($file), null, basename($file));
 * $dotenv->addProcessor('*_FEE', $toCents);
 * $dotenv->load();
 * unlink($file);
 *
 * assert($dotenv->get('SHIPPING_FEE') === 1250);
 * ```
 *
 * References: SPEC-007. ARFA 1.3 P1: values transform, the source stays.
 *
 * @since   4.4.0
 *
 * @api
 */
interface VariableProcessor
{
    public function process(string $rawValue, mixed $typedValue): mixed;
}
