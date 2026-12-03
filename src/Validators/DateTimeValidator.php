<?php
declare(strict_types=1);

namespace Fynix\Validators;

use DateTimeInterface;
use Fynix\ValidationError;

class DateTimeValidator extends ValidatorBase
{
    protected ?string $format = null;
    protected DateTimeInterface|string|null $minDateTime = null;
    protected DateTimeInterface|string|null $maxDateTime = null;

    protected function __construct(string $name, string $propertyName)
    {
        parent::__construct($name, $propertyName);
    }

    public function format(string $format): static
    {
        return $this->with('format', $format);
    }

    public function min(DateTimeInterface|string $value): static
    {
        return $this->with('minDateTime', $value);
    }

    public function max(DateTimeInterface|string $value): static
    {
        return $this->with('maxDateTime', $value);
    }

    protected function validateValue(mixed $fieldValue): ?ValidationError
    {
        if ($fieldValue instanceof DateTimeInterface) {
            return $this->validateRange($fieldValue, 'datetime');
        }

        if (!is_string($fieldValue)) {
            return new ValidationError($this, "$this->name must be a valid date or date-time.", 'datetime.invalid');
        }

        $date = $this->format === null
            ? date_create($fieldValue)
            : DateTimeValidator::createFromFormat($this->format, $fieldValue);

        if ($date === false || ($this->format !== null && $date->format($this->format) !== $fieldValue)) {
            return new ValidationError($this, "$this->name must be a valid date or date-time.", 'datetime.invalid');
        }

        return $this->validateRange($fieldValue, 'datetime');
    }

    protected function validateRange(mixed $fieldValue, string $kind): ?ValidationError
    {
        $value = $this->comparableValue($fieldValue, $kind);

        if ($this->minDateTime !== null) {
            $minimum = $this->comparableValue($this->minDateTime, $kind);
            if ($minimum !== null && $value !== null && $value < $minimum) {
                return new ValidationError(
                    $this,
                    "$this->name must be at least " . $this->constraintLabel($this->minDateTime) . ".",
                    "$kind.min"
                );
            }
        }

        if ($this->maxDateTime !== null) {
            $maximum = $this->comparableValue($this->maxDateTime, $kind);
            if ($maximum !== null && $value !== null && $value > $maximum) {
                return new ValidationError(
                    $this,
                    "$this->name must be at most " . $this->constraintLabel($this->maxDateTime) . ".",
                    "$kind.max"
                );
            }
        }

        return null;
    }

    protected function comparableValue(mixed $value, string $kind): ?int
    {
        if ($value instanceof DateTimeInterface) {
            if ($kind === 'time') {
                return ((int) $value->format('H') * 3600)
                    + ((int) $value->format('i') * 60)
                    + (int) $value->format('s');
            }

            if ($kind === 'date') {
                $format = $this->format ?? 'Y-m-d';
                $date = date_create_from_format($format, $value->format($format));
                return $date instanceof DateTimeInterface ? $date->getTimestamp() : null;
            }

            return $value->getTimestamp();
        }

        if (!is_string($value)) {
            return null;
        }

        if ($kind === 'time') {
            $formats = $this->format !== null ? [$this->format] : ['H:i', 'H:i:s'];

            foreach ($formats as $format) {
                $time = date_create_from_format($format, $value);
                $errors = date_get_last_errors();
                if (
                    $time !== false
                    && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                    && $time->format($format) === $value
                ) {
                    return ((int) $time->format('H') * 3600)
                        + ((int) $time->format('i') * 60)
                        + (int) $time->format('s');
                }
            }

            return null;
        }

        $date = $this->format === null
            ? date_create($value)
            : self::createFromFormat($this->format, $value);

        if ($date === false) {
            return null;
        }

        if ($this->format !== null && $date->format($this->format) !== $value) {
            return null;
        }

        return $date->getTimestamp();
    }

    private function constraintLabel(DateTimeInterface|string $value): string
    {
        return $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
    }

    private static function createFromFormat(string $format, string $value): DateTimeInterface|false
    {
        $date = date_create_from_format($format, $value);
        $errors = date_get_last_errors();

        if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            return false;
        }

        return $date;
    }
}