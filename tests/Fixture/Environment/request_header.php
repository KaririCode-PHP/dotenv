<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core;

/**
 * Stands in for getenv() under PHP-FPM during a request with the headers
 * "KC-Port: header", "KC.Dot: header" and "KC-Cut", whose text goes on after a
 * NUL byte. The call without a name lists all under the names that $_ENV uses,
 * the call with a name knows only the first, and the local one answers with
 * what the process itself holds.
 *
 * @return ($name is null ? array<string, string> : string|false)
 */
function getenv(?string $name = null, bool $local_only = false): array|string|false
{
    if ($name === null) {
        return ['HTTP_KC_PORT' => 'header', 'HTTP_KC_DOT' => 'header', 'HTTP_KC_CUT' => "header\0tail"] + \getenv();
    }

    return $name === 'HTTP_KC_PORT' && !$local_only ? 'header' : \getenv($name, true);
}
