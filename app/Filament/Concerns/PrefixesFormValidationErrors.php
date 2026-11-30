<?php

namespace App\Filament\Concerns;

use Illuminate\Validation\ValidationException;

/**
 * Error dari Action (key "lab_id") dipetakan ke state path form Filament ("data.lab_id")
 * supaya tampil di bawah field yang tepat. Error validasi form Filament sudah memakai state path,
 * jadi tidak diberi awalan lagi.
 */
trait PrefixesFormValidationErrors
{
    protected function prefixValidationErrors(ValidationException $exception, string $statePath = 'data'): ValidationException
    {
        return ValidationException::withMessages(
            collect($exception->errors())
                ->mapWithKeys(fn (array $messages, string $key): array => [
                    str_starts_with($key, "{$statePath}.") ? $key : "{$statePath}.{$key}" => $messages,
                ])
                ->all(),
        );
    }
}
