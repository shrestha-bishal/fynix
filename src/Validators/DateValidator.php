<?php
declare(strict_types=1);

namespace Fynix\Validators;

use DateTimeInterface;
use Fynix\ValidationError;

class DateValidator extends DateTimeValidator
{
    protected function __construct(string $name, string $propertyName)
    {
        parent::__construct($name, $propertyName);
        $this->format = 'Y-m-d';
    }

    protected function validateValue(mixed $fieldValue): ?ValidationError
    {
        if ($fieldValue instanceof DateTimeInterface) {
            return $this->validateRange($fieldValue, 'date');
        }

        if (!is_string($fieldValue)) {
            return new ValidationError($this, "$this->name must be a valid date.", 'date.invalid');
        }

        $date = date_create_from_format($this->format ?? 'Y-m-d', $fieldValue);
        $errors = date_get_last_errors();

        if (
            $date === false
            || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $date->format($this->format ?? 'Y-m-d') !== $fieldValue
        ) {
            return new ValidationError($this, "$this->name must be a valid date.", 'date.invalid');
        }

        return $this->validateRange($fieldValue, 'date');
    }
}
