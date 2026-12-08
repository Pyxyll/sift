<?php

namespace App\Triage\Docs;

use RuntimeException;

/**
 * Reads Larkspur's docs from markdown files, so they can be read and
 * reviewed on GitHub as well as in the app.
 *
 * Each file starts with a front-matter block:
 *   title, summary, component (optional) and updated (days ago).
 */
final class DocFiles
{
    public static function directory(): string
    {
        return database_path('seeders/docs');
    }

    /** @return list<array{slug: string, section: string, component: ?string, title: string, summary: string, body: string, updated_days_ago: int}> */
    public static function all(): array
    {
        $docs = [];
        foreach (['engineering', 'help'] as $section) {
            foreach (glob(self::directory()."/{$section}/*.md") as $path) {
                $docs[] = self::parse($path, $section);
            }
        }

        return $docs;
    }

    private static function parse(string $path, string $section): array
    {
        $raw = file_get_contents($path);
        if (! preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $raw, $m)) {
            throw new RuntimeException("{$path} has no front matter.");
        }

        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            [$key, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
            $meta[$key] = $value;
        }

        foreach (['title', 'summary', 'updated'] as $required) {
            if (($meta[$required] ?? '') === '') {
                throw new RuntimeException("{$path} is missing {$required}.");
            }
        }

        $component = $meta['component'] ?? '';
        if ($component !== '' && ! array_key_exists($component, config('sift.components'))) {
            throw new RuntimeException("{$path} names an unknown component: {$component}.");
        }

        return [
            'slug' => basename($path, '.md'),
            'section' => $section,
            'component' => $component !== '' ? $component : null,
            'title' => $meta['title'],
            'summary' => $meta['summary'],
            'body' => trim($m[2])."\n",
            'updated_days_ago' => (int) $meta['updated'],
        ];
    }
}
