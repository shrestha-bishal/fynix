<?php
declare(strict_types=1);

namespace Fynix\Validators;

use DateTimeInterface;
use Fynix\ValidationError;

class TimeValidator extends DateTimeValidator
{
    protected function __construct(string $name, string $propertyName)
    {
        parent::__construct($name, $propertyName);
    }

    protected function validateValue(mixed $fieldValue): ?ValidationError
    {
        if ($fieldValue instanceof DateTimeInterface) {
            return $this->validateRange($fieldValue, 'time');
        }

        if (!is_string($fieldValue)) {
            return new ValidationError($this, "$this->name must be a valid time.", 'time.invalid');
        }

        $formats = $this->format !== null ? [$this->format] : ['H:i', 'H:i:s'];

        foreach ($formats as $format) {
            $time = date_create_from_format($format, $fieldValue);
            $errors = date_get_last_errors();

            if (
                $time !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $time->format($format) === $fieldValue
            ) {
                return $this->validateRange($fieldValue, 'time');
            }
        }

        return new ValidationError($this, "$this->name must be a valid time.", 'time.invalid');
    }
}
