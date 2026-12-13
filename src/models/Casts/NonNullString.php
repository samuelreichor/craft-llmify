<?php

namespace SamuelReichor\Llmify\Models\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Text settings are optional, but the code compares them with `''`. Requests
 * turn empty strings into null and older rows hold null, so both map to `''`.
 *
 * @implements CastsAttributes<string, ?string>
 */
class NonNullString implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): string
    {
        return (string) $value;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        return (string) $value;
    }
}
