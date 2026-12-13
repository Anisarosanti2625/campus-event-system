<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Small ordered validator for backend input validation.
 */
final class Validator
{
    /** @var array<string, string> */
    private array $errors = [];

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private array $data)
    {
    }

    public function required(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if ($value === null || (is_string($value) && trim($value) === '')) {
            $this->addError($field, $label . ' wajib diisi.');
        }

        return $this;
    }

    public function string(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if ($value !== null && $value !== '' && !is_string($value)) {
            $this->addError($field, $label . ' harus berupa teks.');
        }

        return $this;
    }

    public function email(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if (is_string($value) && trim($value) !== '' && filter_var(trim($value), FILTER_VALIDATE_EMAIL) === false) {
            $this->addError($field, $label . ' tidak valid.');
        }

        return $this;
    }

    public function min(string $field, int $min, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if (is_string($value) && $value !== '' && mb_strlen($value) < $min) {
            $this->addError($field, sprintf('%s minimal %d karakter.', $label, $min));
        }

        return $this;
    }

    public function max(string $field, int $max, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if (is_string($value) && mb_strlen($value) > $max) {
            $this->addError($field, sprintf('%s maksimal %d karakter.', $label, $max));
        }

        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    /**
     * @return array<string, string>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    private function addError(string $field, string $message): void
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }
}
