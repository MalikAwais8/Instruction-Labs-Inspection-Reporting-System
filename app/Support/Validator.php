<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Server-side validation.
 *
 * Rules are pipe separated: "required|email|domain:allowed|max:190".
 * Supported: required, string, email, domain, min, max, integer, numeric,
 * boolean, in, date, regex, confirmed, same, different, url, slug.
 */
final class Validator
{
    /** @var callable|null */
    private static $domainResolver = null;

    /** @var array<string,string> */
    private array $errors = [];

    /** @var array<string,mixed> */
    private array $validated = [];

    private array $data;

    /** @var array<string,string> */
    private array $labels;

    public function __construct(array $data, array $rules, array $labels = [])
    {
        $this->data = $data;
        $this->labels = $labels;
        $this->run($rules);
    }

    /**
     * @param array<string,string> $rules
     */
    public static function make(array $data, array $rules, array $labels = []): self
    {
        return new self($data, $rules, $labels);
    }

    private function run(array $rules): void
    {
        foreach ($rules as $field => $ruleString) {
            $value = $this->data[$field] ?? null;
            $ruleList = array_filter(explode('|', $ruleString));
            $failed = false;

            foreach ($ruleList as $rule) {
                [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

                if ($this->validate($name, $value, $parameter, $field)) {
                    continue;
                }

                $failed = true;
                break;
            }

            if ($failed) {
                $this->errors[$field] = $this->message($field, $ruleList);
                continue;
            }

            $this->validated[$field] = $value;
        }
    }

    /**
     * @return bool true when the value satisfies the rule
     */
    private function validate(string $rule, $value, ?string $parameter, string $field): bool
    {
        switch ($rule) {
            case 'required':
                return $value !== null && $value !== '' && $value !== [];

            case 'string':
                return $value === null || is_string($value);

            case 'email':
                return $value === null || $value === '' || filter_var($value, FILTER_VALIDATE_EMAIL) !== false;

            case 'domain':
                if ($value === null || $value === '') {
                    return true;
                }
                $allowed = $parameter !== null
                    ? array_map('trim', explode(',', $parameter))
                    : self::allowedDomains();
                $domain = strtolower((string) substr(strrchr((string) $value, '@') ?: '', 1));

                return in_array($domain, array_map('strtolower', $allowed), true);

            case 'min':
                $length = is_numeric($value) ? (float) $value : mb_strlen((string) $value);

                return $value !== null && $value !== '' && $length >= (float) $parameter;

            case 'max':
                $length = is_numeric($value) ? (float) $value : mb_strlen((string) $value);

                return $value === null || $length <= (float) $parameter;

            case 'integer':
                return $value === null || $value === '' || filter_var($value, FILTER_VALIDATE_INT) !== false;

            case 'numeric':
                return $value === null || $value === '' || is_numeric($value);

            case 'boolean':
                return $value === null || in_array($value, [0, 1, '0', '1', true, false, 'true', 'false', 'on', 'off'], true);

            case 'in':
                $options = $parameter !== null ? explode(',', $parameter) : [];

                return $value === null || in_array((string) $value, $options, true);

            case 'date':
                return $value === null || $value === '' || strtotime((string) $value) !== false;

            case 'regex':
                return $value === null || $value === '' || @preg_match((string) $parameter, (string) $value) === 1;

            case 'confirmed':
                return $value !== null && $value === ($this->data[$field . '_confirmation'] ?? null);

            case 'same':
                return $value === ($this->data[(string) $parameter] ?? null);

            case 'different':
                return $value !== ($this->data[(string) $parameter] ?? null);

            case 'url':
                return $value === null || $value === '' || filter_var($value, FILTER_VALIDATE_URL) !== false;

            case 'slug':
                return $value === null || $value === '' || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', (string) $value) === 1;

            default:
                return true;
        }
    }

    /**
     * @param array<int,string> $rules
     */
    private function message(string $field, array $rules): string
    {
        $label = $this->labels[$field] ?? ucwords(str_replace('_', ' ', $field));

        foreach ($rules as $rule) {
            [$name, $parameter] = array_pad(explode(':', $rule, 2), 2, null);

            switch ($name) {
                case 'required':
                    return $label . ' is required.';
                case 'email':
                    return $label . ' must be a valid e-mail address.';
                case 'domain':
                    return $label . ' must use an approved university domain (' . (string) $parameter . ').';
                case 'min':
                    return is_numeric($parameter)
                        ? $label . ' must be at least ' . $parameter . '.'
                        : $label . ' must be at least ' . $parameter . ' characters.';
                case 'max':
                    return is_numeric($parameter)
                        ? $label . ' may not be greater than ' . $parameter . '.'
                        : $label . ' may not be longer than ' . $parameter . ' characters.';
                case 'integer':
                    return $label . ' must be a whole number.';
                case 'numeric':
                    return $label . ' must be a number.';
                case 'boolean':
                    return $label . ' must be true or false.';
                case 'in':
                    return $label . ' is not one of the allowed values.';
                case 'date':
                    return $label . ' must be a valid date.';
                case 'regex':
                    return $label . ' has an invalid format.';
                case 'confirmed':
                    return $label . ' confirmation does not match.';
                case 'same':
                    return $label . ' must match ' . str_replace('_', ' ', (string) $parameter) . '.';
                case 'different':
                    return $label . ' must differ from ' . str_replace('_', ' ', (string) $parameter) . '.';
                case 'url':
                    return $label . ' must be a valid URL.';
                case 'slug':
                    return $label . ' may only contain lowercase letters, numbers and hyphens.';
            }
        }

        return $label . ' is invalid.';
    }

    /**
     * Register the resolver that supplies the approved e-mail domains.
     *
     * The resolver is installed by the bootstrap so the database setting
     * general.allowed_email_domains can override the environment default.
     */
    public static function setDomainResolver(callable $resolver): void
    {
        self::$domainResolver = $resolver;
    }

    /**
     * @return array<int,string>
     */
    private static function allowedDomains(): array
    {
        if (self::$domainResolver !== null) {
            $domains = (array) call_user_func(self::$domainResolver);

            if ($domains !== []) {
                return array_map('strval', $domains);
            }
        }

        return (array) Config::get('security.allowed_email_domains', []);
    }

    /**
     * @return array<string,string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function passes(): bool
    {
        return $this->errors === [];
    }

    /**
     * @return array<string,mixed>
     */
    public function validated(): array
    {
        return $this->validated;
    }
}
