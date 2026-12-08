<?php

namespace App\Triage\Code;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Builds Larkspur's demo git repository from larkspur/code (the current
 * state) and larkspur/history (each file as it was before each commit).
 *
 * Commit dates are relative to when it's built, so "yesterday's" change
 * stays yesterday's after the nightly reset. The repository is rebuilt only
 * when the sources change or an hour has passed.
 */
final class LarkspurRepo
{
    public function __construct(private readonly ?string $path = null) {}

    public function path(): string
    {
        return $this->path ?? storage_path('app/larkspur-repo');
    }

    public static function sourceDir(): string
    {
        return base_path('larkspur');
    }

    public function ensureBuilt(bool $force = false): void
    {
        $fingerprint = $this->fingerprint();
        $marker = $this->path().'/.git/sift-fingerprint';
        if (! $force && is_file($marker) && trim(file_get_contents($marker)) === $fingerprint) {
            return;
        }

        $this->build();
        file_put_contents($marker, $fingerprint);
    }

    private function build(): void
    {
        $manifest = json_decode(file_get_contents(self::sourceDir().'/history.json'), true, flags: JSON_THROW_ON_ERROR);
        $commits = $manifest['commits'];
        $trees = $this->treesOldestFirst($commits);
        $people = $this->people();

        $dir = $this->path();
        $this->remove($dir);
        mkdir($dir, 0775, true);
        $this->git(['init', '-q', '-b', 'main']);

        foreach ($commits as $i => $commit) {
            $this->writeTree($trees[$i]);
            $this->git(['add', '-A']);

            $when = now()->subMinutes((int) round($commit['days_ago'] * 1440))->toIso8601String();
            [$name, $email] = $people[$commit['author']] ?? [ucfirst($commit['author']), "{$commit['author']}@larkspur.example"];
            $this->git(['commit', '-q', '--allow-empty', '-m', "{$commit['ref']} {$commit['message']}"], [
                'GIT_AUTHOR_NAME' => $name, 'GIT_AUTHOR_EMAIL' => $email, 'GIT_AUTHOR_DATE' => $when,
                'GIT_COMMITTER_NAME' => $name, 'GIT_COMMITTER_EMAIL' => $email, 'GIT_COMMITTER_DATE' => $when,
            ]);
        }
    }

    /**
     * Walks back from the current code: before commit i, the tree is the tree
     * after it, minus the files it added, plus the earlier versions it changed.
     *
     * @return list<array<string, string>>
     */
    private function treesOldestFirst(array $commits): array
    {
        $tree = $this->readDir(self::sourceDir().'/code');
        $after = [];
        for ($i = count($commits) - 1; $i >= 0; $i--) {
            $after[$i] = $tree;
            $commit = $commits[$i];
            foreach ($commit['added'] as $path) {
                unset($tree[$path]);
            }
            foreach ($commit['changed'] as $path) {
                $file = self::sourceDir()."/history/{$commit['ref']}/{$path}";
                if (! is_file($file)) {
                    throw new RuntimeException("History for {$commit['ref']} is missing {$path}.");
                }
                $tree[$path] = file_get_contents($file);
            }
        }
        ksort($after);

        return array_values($after);
    }

    /** @return array<string, string> path => contents */
    private function readDir(string $root): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $files[substr($file->getPathname(), strlen($root) + 1)] = file_get_contents($file->getPathname());
        }
        ksort($files);

        return $files;
    }

    private function writeTree(array $tree): void
    {
        $dir = $this->path();
        foreach (scandir($dir) as $entry) {
            if (! in_array($entry, ['.', '..', '.git'], true)) {
                $this->remove("{$dir}/{$entry}");
            }
        }
        foreach ($tree as $path => $contents) {
            $full = "{$dir}/{$path}";
            if (! is_dir(dirname($full))) {
                mkdir(dirname($full), 0775, true);
            }
            file_put_contents($full, $contents);
        }
    }

    /** @return array<string, array{0: string, 1: string}> handle => [name, email] */
    private function people(): array
    {
        $data = require database_path('seeders/data/larkspur.php');

        return collect($data['engineers'])->mapWithKeys(fn ($e) => [$e['handle'] => [$e['name'], "{$e['handle']}@larkspur.example"]])->all();
    }

    private function fingerprint(): string
    {
        $hash = hash_init('sha1');
        foreach ($this->readDir(self::sourceDir()) as $path => $contents) {
            hash_update($hash, $path."\0".$contents);
        }

        return hash_final($hash).':'.now()->format('Y-m-d-H');
    }

    private function git(array $args, array $env = []): string
    {
        $process = new Process(['git', '-c', 'safe.directory=*', '-c', 'commit.gpgsign=false', ...$args], $this->path(), $env + ['GIT_CONFIG_NOSYSTEM' => '1', 'HOME' => sys_get_temp_dir()]);
        $process->mustRun();

        return $process->getOutput();
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (! is_dir($path)) {
            return;
        }
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $this->remove("{$path}/{$entry}");
            }
        }
        rmdir($path);
    }
}
