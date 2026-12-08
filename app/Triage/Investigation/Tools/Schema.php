<?php

namespace App\Triage\Investigation\Tools;

final class Schema
{
    public static function component(bool $nullable = false): array
    {
        $enum = ['type' => 'string', 'enum' => array_keys(config('sift.components'))];

        return $nullable ? ['anyOf' => [$enum, ['type' => 'null']]] : $enum;
    }

    public static function validComponent(mixed $value, bool $nullable = false): bool
    {
        return ($nullable && $value === null) || (is_string($value) && array_key_exists($value, config('sift.components')));
    }
}
