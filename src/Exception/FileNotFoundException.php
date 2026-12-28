<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Exception;

use KaririCode\Exception\NotFoundException as NotFoundBase;
use KaririCode\Exception\ErrorCode;

// ── Exception: FileNotFoundException ─────────────────────────────────
// A required .env or schema file that is not there (2710).
// ─────────────────────────────────────────────────────────────────────

/**
 * Reports a file the caller required that does not exist or cannot be
 * read: a .env file under `load()`, a schema under `loadWithSchema()`, or
 * a file the CLI was pointed at. `safeLoad()` and the optional files of
 * the environment cascade never raise it.
 *
 * Preconditions: built only through its named constructor.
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
 * use KaririCode\Dotenv\Exception\FileNotFoundException;
 *
 * $dotenv = new Dotenv(sys_get_temp_dir(), null, 'missing-shop.env');
 *
 * try {
 *     $dotenv->load();
 * } catch (FileNotFoundException $e) {
 *     $missing = (string) $e->path;
 * }
 *
 * assert(isset($missing));
 * assert(str_ends_with($missing, 'missing-shop.env'));
 * ```
 *
 * References: ADR-007, ADR-010, ADR-012; Spec V4.3.3 §8.4 (NotFound family).
 * ARFA 1.3 P5: coded failures.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/README.md
 *
 * @api
 */
final class FileNotFoundException extends NotFoundBase implements DotenvException
{
    /** The environment file that is missing or not readable. */
    public private(set) ?string $path = null;

    /**
     * @deprecated 5.1.0 Private in 6.0.0: build it through its named constructors (Specification 4.8.1 §8.4; ADR-012).
     */
    public function __construct(ErrorCode $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: $errorCode, message: $message, previous: $previous);
    }

    public static function forPath(string $path): self
    {
        $missing = new self(EnvCode::FileNotFound, 'Environment file not found or not readable: ' . self::quote($path));
        $missing->path = $path;

        return $missing;
    }
}
