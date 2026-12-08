<?php

namespace App\Triage\Prompts;

/**
 * Loads the system prompts from resources/prompts and fills in the
 * organisation's details. The output is identical for every ticket, so the
 * API can cache it.
 */
final class Prompts
{
    private array $loaded = [];

    public function get(string $name): string
    {
        return $this->loaded[$name] ??= $this->render(file_get_contents(resource_path("prompts/{$name}.md")));
    }

    private function render(string $template): string
    {
        $components = collect(config('sift.components'))
            ->map(fn ($c, $key) => "- `{$key}` ({$c['name']}): {$c['description']}")->implode("\n");
        $categories = collect(config('sift.categories'))
            ->map(fn ($d, $key) => "- `{$key}`: {$d}")->implode("\n");
        $priorities = collect(config('sift.priorities'))
            ->map(fn ($p, $key) => "- `{$key}` ({$p['label']}): {$p['description']}")->implode("\n");

        return strtr($template, [
            '{{org_name}}' => config('sift.org.name'),
            '{{org_about}}' => config('sift.org.about'),
            '{{components}}' => $components,
            '{{categories}}' => $categories,
            '{{priorities}}' => $priorities,
        ]);
    }
}
