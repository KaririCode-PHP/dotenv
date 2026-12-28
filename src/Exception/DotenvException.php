<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;
use KaririCode\Exception\ErrorCode;

// ── Exception: DotenvException ───────────────────────────────────────
// Marker of every exception the package throws.
// ─────────────────────────────────────────────────────────────────────

/**
 * The marker every exception of kariricode/dotenv implements, so one
 * `catch` covers the package, as the class of the same name did up to
 * 4.5.0; each concrete exception also extends the kariricode/exception
 * base of exactly one kariricode/contract family and carries an EnvCode
 * case in `$errorCode`.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface; no state.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\DotenvParser;
 * use KaririCode\Dotenv\Exception\DotenvException;
 * use KaririCode\Dotenv\Exception\EnvCode;
 *
 * try {
 *     new DotenvParser()->parse('SHOP_NAME="Corner Bakery');
 * } catch (DotenvException $e) {
 *     $refused = $e->errorCode;   // one catch covers every exception of the package
 * }
 *
 * assert(isset($refused));
 * assert($refused === EnvCode::UnterminatedQuote);
 * ```
 *
 * References: ADR-010; Spec V4.3.3 §8.4. ARFA 1.3 P5: one catch point,
 * coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
interface DotenvException extends ExceptionInterface
{
    /** The EnvCode case of the failure; `getCode()` is its integer. */
    public ErrorCode $errorCode { get; }
}
