# SPEC-005: Validation

| Field | Value |
|---|---|
| **Version** | 4.5.0 |
| **Introduced** | 4.1.0 |
| **ARFA 1.3** | P5 (Observability) |
| **Errata** | E-011 |
| **Date** | 2026-02-28 · revised 2026-09-29 (4.5.0) |

## 1. Overview

KaririCode\Dotenv provides two validation mechanisms:

1. **Fluent DSL** — Programmatic rule definition via `EnvironmentValidator`.
2. **Schema file** — Declarative rule definition via `.env.schema` (see SPEC-006).

Both mechanisms collect all failures before throwing a single `ValidationException`.

## 2. Entry Points

### 2.1 Simple Required Check

```php
// illustrative — $dotenv comes from your application or an earlier example
$dotenv->required('DB_HOST', 'DB_PORT', 'APP_ENV');
```

Throws `ValidationException` listing all missing variables.

### 2.2 Fluent Validator

```php
// illustrative — $dotenv comes from your application or an earlier example
$dotenv->validate()         // Returns EnvironmentValidator
    ->required(...)
    ->integer(...)
    ->assert();             // Executes all rules, throws on failure
```

### 2.3 Schema Validation

```php
// illustrative — $dotenv comes from your application or an earlier example
$dotenv->loadWithSchema(__DIR__ . '/.env.schema');
```

Parses the schema, loads `.env` if not already loaded, applies rules, and asserts.

## 3. EnvironmentValidator API

### 3.1 Targeting Methods

These methods set the current target variables for subsequent rule methods.

| Method | Behavior |
|---|---|
| `required(string ...$names): self` | Marks variables as required (must exist). Sets targets. |
| `ifPresent(string ...$names): self` | Sets targets without a presence check — the explicit way to mark optional variables. |

### 3.2 Rule Methods

Rule methods apply their rule to the **current targets** (set by the most recent targeting method or rule method that accepts names).

| Method | Rule Applied | Target Behavior |
|---|---|---|
| `notEmpty(string ...$names)` | `NotEmptyRule` | If `$names` given, sets new targets; otherwise uses current. |
| `integer(string ...$names)` | `IsIntegerRule` | Same; `isInteger()` is deprecated until 6.0.0. |
| `boolean(string ...$names)` | `IsBooleanRule` | Same; `isBoolean()` is deprecated until 6.0.0. |
| `numeric(string ...$names)` | `IsNumericRule` | Same; `isNumeric()` is deprecated until 6.0.0. |
| `between(int\|float $min, int\|float $max)` | `BetweenRule` | Always uses current targets (chainable). |
| `allowedValues(string $name, array $allowed)` | `AllowedValuesRule` | Sets target to `[$name]`. |
| `matchesRegex(string $name, string $pattern)` | `MatchesRegexRule` | Sets target to `[$name]`. |
| `url(string ...$names)` | `UrlRule` | If `$names` given, sets new targets. |
| `email(string ...$names)` | `EmailRule` | Same. |
| `custom(string $name, Closure $callback, string $message)` | `CustomRule` | Sets target to `[$name]`. |
| `rule(ValidationRule $rule, string ...$names)` | Arbitrary rule | If `$names` given, sets new targets. |

### 3.3 Chaining

Methods that inherit current targets enable natural chains:

```php
// illustrative — a fragment of a larger file
->integer('DB_PORT')->between(1, 65535)
// integer sets target to ['DB_PORT']
// between inherits target ['DB_PORT']
```

### 3.4 Execution

```php
// illustrative — a fragment of a larger file
public function assert(): void
```

1. Checks all `required` variables for presence.
2. Iterates all variables with registered rules.
3. Skips every absent variable: a required one was already reported in step 1, an optional one is not an error.
4. Collects all failure messages.
5. Throws `ValidationException::batchErrors($errors)` if any failures exist.

Rules never run against absent variables, with or without `ifPresent()`; `ifPresent()` only documents intent.

## 4. Built-in Rules

### 4.1 NotEmptyRule

```php
// illustrative — a fragment of a larger file
trim($value) !== ''
```

Message: `"{name} must not be empty."`

### 4.2 IsIntegerRule

```php
// illustrative — a fragment of a larger file
preg_match('/\A[+-]?\d+\z/', $value) === 1
```

Message: `"{name} must be an integer."`

### 4.3 IsBooleanRule

Accepted values (case-insensitive): `true`, `false`, `1`, `0`, `yes`, `no`, `on`, `off`. The type system reads `1` and `0` as integers, and also reads `(true)` and `(false)` as booleans, which the rule refuses (SPEC-003 §3.2).

Message: `"{name} must be a boolean (true/false, yes/no, on/off, 1/0)."`

### 4.4 IsNumericRule

```php
// illustrative — a fragment of a larger file
is_numeric($value)
```

Message: `"{name} must be numeric."`

### 4.5 BetweenRule

```php
// illustrative — a fragment of a larger file
is_numeric($value) && ($value + 0) >= $min && ($value + 0) <= $max
```

Message: `"{name} must be between {min} and {max}."`

### 4.6 AllowedValuesRule

```php
// illustrative — a fragment of a larger file
in_array($value, $allowed, strict: true)
```

Message: `"{name} must be one of: {comma-separated list}."`

### 4.7 MatchesRegexRule

```php
// illustrative — a fragment of a larger file
preg_match($pattern, $value) === 1
```

Message: `"{name} must match pattern {pattern}."`

The pattern is compiled when the rule is created. An invalid pattern throws `ConfigurationException::invalidRegex()` — "Invalid regular expression: it is empty or does not compile.", with the pattern in `$pattern` — instead of emitting a PHP warning and failing every value.

### 4.8 UrlRule

```php
// illustrative — a fragment of a larger file
filter_var($value, FILTER_VALIDATE_URL) !== false
```

Message: `"{name} must be a valid URL."`

### 4.9 EmailRule

```php
// illustrative — a fragment of a larger file
filter_var($value, FILTER_VALIDATE_EMAIL) !== false
```

Message: `"{name} must be a valid email address."`

### 4.10 CustomRule

User-provided `Closure(string): bool` with custom message.

Message: User-defined (default: `"{name} failed custom validation."`)

## 5. Custom ValidationRule Contract

```php
interface ValidationRule
{
    public function passes(string $value): bool;
    public function message(): string;
}
```

The `{name}` placeholder in `message()` is replaced with the variable name at assertion time.

```php
// illustrative — $dotenv comes from your application or an earlier example
use KaririCode\Dotenv\Contract\ValidationRule;

final readonly class MinLengthRule implements ValidationRule
{
    public function __construct(private int $minLength) {}

    public function passes(string $value): bool
    {
        return strlen($value) >= $this->minLength;
    }

    public function message(): string
    {
        return "{name} must be at least {$this->minLength} characters.";
    }
}

$dotenv->validate()
    ->rule(new MinLengthRule(32), 'API_KEY')
    ->assert();
```

## 6. ValidationException

```php
// illustrative — a fragment that needs the surrounding application
use KaririCode\Dotenv\Exception\DotenvException;

final class ValidationException extends DotenvException
{
    public static function missingRequired(array $missing): self;
    public static function batchErrors(array $errors): self;
    public static function unknownSchemaType(string $variable): self;

    /** @return list<string> All failure messages. */
    public function errors(): array;
}
```

The `errors()` method returns a flat list of failure messages, suitable for display in logs or CLI output.

## 7. Value Resolution

The `EnvironmentValidator` receives a `Closure(string): ?string` that resolves variable names to raw string values. This decouples validation from the storage mechanism:

```php
use KaririCode\Dotenv\Core\Validation\EnvironmentValidator;

new EnvironmentValidator(
    fn (string $name): ?string => $this->resolveRawValue($name),
);
```

Resolution order inside `resolveRawValue()`: `$this->variables[$name]->rawValue` → `$_ENV[$name]` → `$_SERVER[$name]` → `getenv($name)` → `null`. A request header does not count: a name that starts with `HTTP_` comes from `$_ENV` or from the process itself (ADR-006).

Validation operates on **raw string values**, not typed values. This ensures that `integer('DB_PORT')` validates the string `"5432"`, not the integer `5432`.
