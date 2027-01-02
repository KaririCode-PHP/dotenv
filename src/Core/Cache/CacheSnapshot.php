<?php

declare(strict_types=1);

namespace KaririCode\Dotenv\Core\Cache;

/**
 * The contents of a validated cache file: the strategy and environment
 * request that wrote it, the source files it fingerprints, and the raw
 * values in load order.
 *
 * Preconditions: `$sources` lists the files in load order; `$variables`
 * holds the raw strings as loaded, encrypted when `$encrypted` is true.
 *
 * Thread-safety: immutable; safe to share between fibers and requests.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Dotenv\Core\Cache\CacheSnapshot;
 *
 * $snapshot = new CacheSnapshot(
 *     strategy: CacheSnapshot::STRATEGY_LOAD,
 *     environment: null,
 *     requestedEnvironment: null,
 *     sources: ['/srv/shop/.env'],
 *     variables: ['SHOP_CURRENCY' => 'BRL'],
 * );
 *
 * assert($snapshot->variables['SHOP_CURRENCY'] === 'BRL');
 * assert($snapshot->encrypted === false);
 * ```
 *
 * References: ADR-005. ARFA 1.3 P1: an immutable value.
 *
 * @since   4.5.0
 *
 * @api
 */
final readonly class CacheSnapshot
{
    public const string STRATEGY_LOAD = 'load';
    public const string STRATEGY_BOOT_ENV = 'bootEnv';

    /**
     * @param string $strategy Loader that produced the values: `load` or `bootEnv`.
     * @param string|null $environment Environment resolved by bootEnv(); null for `load`.
     * @param string|null $requestedEnvironment Environment known before reading files (argument,
     *                                          configuration or process APP_ENV). The cache is reused
     *                                          only when the caller requests the same value again.
     * @param list<string> $sources Every file the loader considered, present or absent.
     * @param array<string, string> $variables Name → raw value (`encrypted:` form when $encrypted).
     * @param bool $encrypted True when every value was stored encrypted.
     * @param string $filters Hash of the name filters that the values passed; a load with other filters parses the files.
     * @param string|null $keyId Identifier of the key that encrypted the values, as KeyPair::$publicId gives it; null without a key.
     */
    public function __construct(
        public string $strategy,
        public ?string $environment,
        public ?string $requestedEnvironment,
        public array $sources,
        public array $variables,
        public bool $encrypted = false,
        public string $filters = '',
        public ?string $keyId = null,
    ) {}

    /** Whether the same kind of load wrote it: the strategy, the environment that was asked for and the name filters. */
    public function answers(string $strategy, ?string $requestedEnvironment, string $filters): bool
    {
        return $this->strategy === $strategy && $this->requestedEnvironment === $requestedEnvironment && $this->filters === $filters;
    }

    /** Whether a load with this key, or with none, can read the values. */
    public function opensWith(?string $keyId): bool
    {
        return !$this->encrypted || ($keyId !== null && $this->keyId === $keyId);
    }
}
