<?php

namespace SamuelReichor\Llmify\Models\Casts;

use CraftCms\Cms\Support\Json;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A JSON list column where an empty list is stored as null.
 *
 * @implements CastsAttributes<array, ?array>
 */
class JsonList implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        return is_string($value) && $value !== '' ? (array) Json::decode($value) : [];
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value ? Json::encode(array_values($value)) : null;
    }
}
