<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\RuntimeException as RuntimeBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: CacheException ────────────────────────────────────────
// A cache that cannot be written or has nothing to hold (2760–2769).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a cache dump that cannot happen: the temporary file cannot be
 * written or renamed into place, or `dumpCache()` ran before anything was
 * loaded. A cache that cannot be read is not an error: `load()` parses the
 * files instead (ADR-005).
 *
 * Preconditions: built only through its named constructors.
 * The file is typed data, `$path` (Specification 4.8.1 §8.4; ADR-012).
 *
 * Thread-safety: immutable once built.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Dotenv;
 * use KaririCode\Dotenv\Exception\CacheException;
 * use KaririCode\Dotenv\Exception\EnvCode;
 *
 * try {
 *     new Dotenv(sys_get_temp_dir())->dumpCache(sys_get_temp_dir() . '/env.cache.php');
 * } catch (CacheException $e) {
 *     $refused = $e->errorCode;   // nothing was loaded yet
 * }
 *
 * assert(isset($refused));
 * assert($refused === EnvCode::CacheNotLoaded);
 * ```
 *
 * References: ADR-005, ADR-010, ADR-012; Spec V4.3.3 §8.4 (Runtime family).
 * ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class CacheException extends RuntimeBase implements DotenvException
{
    /** The cache file that could not be written. */
    public private(set) ?string $path = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function writeFailed(string $path): self
    {
        $failed = new self(EnvCode::CacheWriteFailed, 'Failed to write cache file: ' . self::quote($path));
        $failed->path = $path;

        return $failed;
    }

    public static function notLoaded(): self
    {
        return new self(EnvCode::CacheNotLoaded, 'Cannot dump the cache before load(), safeLoad() or bootEnv() has run.');
    }
}
