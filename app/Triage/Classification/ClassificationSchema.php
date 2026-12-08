<?php

namespace App\Triage\Classification;

/**
 * The JSON schema Haiku must answer in, plus the checks structured output
 * can't express (ranges, and that a duplicate is one we actually offered).
 */
final class ClassificationSchema
{
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'category' => ['type' => 'string', 'enum' => array_keys(config('sift.categories'))],
                'component' => ['type' => 'string', 'enum' => array_keys(config('sift.components'))],
                'priority' => ['type' => 'string', 'enum' => array_keys(config('sift.priorities'))],
                'summary' => ['type' => 'string', 'description' => 'One plain sentence an engineer can scan, under 25 words. No personal data.'],
                'confidence' => ['type' => 'number', 'description' => 'How sure you are of category, component and priority together, from 0 to 1.'],
                'duplicate_of' => ['anyOf' => [['type' => 'string'], ['type' => 'null']], 'description' => 'Key of a candidate that reports the same underlying problem, or null.'],
                'duplicate_confidence' => ['type' => 'number', 'description' => 'From 0 to 1. Use 0 when duplicate_of is null.'],
                'needs_investigation' => ['type' => 'boolean', 'description' => 'True when the cause is unclear and an engineer would need to dig before acting.'],
                'reasons' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to three short reasons, each under 15 words.'],
            ],
            'required' => ['category', 'component', 'priority', 'summary', 'confidence', 'duplicate_of', 'duplicate_confidence', 'needs_investigation', 'reasons'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  list<string>  $candidateKeys
     * @return list<string> problems; empty means valid
     */
    public static function validate(mixed $data, array $candidateKeys): array
    {
        if (! is_array($data)) {
            return ['The answer was not a JSON object.'];
        }

        $errors = [];
        foreach (self::schema()['required'] as $field) {
            if (! array_key_exists($field, $data)) {
                $errors[] = "Missing field: {$field}.";
            }
        }
        if ($errors) {
            return $errors;
        }

        $enums = ['category' => 'sift.categories', 'component' => 'sift.components', 'priority' => 'sift.priorities'];
        foreach ($enums as $field => $configKey) {
            if (! is_string($data[$field]) || ! array_key_exists($data[$field], config($configKey))) {
                $errors[] = "{$field} must be one of: ".implode(', ', array_keys(config($configKey))).'.';
            }
        }

        foreach (['confidence', 'duplicate_confidence'] as $field) {
            if (! is_numeric($data[$field]) || $data[$field] < 0 || $data[$field] > 1) {
                $errors[] = "{$field} must be a number from 0 to 1.";
            }
        }

        if (! is_string($data['summary']) || trim($data['summary']) === '' || mb_strlen($data['summary']) > 300) {
            $errors[] = 'summary must be one short sentence.';
        }

        if ($data['duplicate_of'] !== null && ! in_array($data['duplicate_of'], $candidateKeys, true)) {
            $offered = $candidateKeys ? implode(', ', $candidateKeys) : 'none';
            $errors[] = "duplicate_of must be null or one of the candidates offered ({$offered}).";
        }

        if (! is_bool($data['needs_investigation'])) {
            $errors[] = 'needs_investigation must be true or false.';
        }

        if (! is_array($data['reasons']) || array_filter($data['reasons'], fn ($r) => ! is_string($r))) {
            $errors[] = 'reasons must be a list of strings.';
        }

        return $errors;
    }
}
