<?php

namespace App\Triage\Code;

use Symfony\Component\Process\Process;

/**
 * Read-only access to Larkspur's repository for the investigator and the UI.
 *
 * Every git call passes its arguments as a list (no shell), paths must be
 * files git tracks, and searches are fixed strings, so tool input from a
 * model can't reach anything else on the server.
 */
final class CodeRepo
{
    public const MAX_LINES = 120;

    private const MAX_MATCHES = 30;

    private ?array $files = null;

    public function __construct(private readonly LarkspurRepo $repo) {}

    /** @return list<string> */
    public function files(): array
    {
        $this->repo->ensureBuilt();

        return $this->files ??= array_values(array_filter(explode("\n", $this->git(['ls-files']))));
    }

    public function exists(string $path): bool
    {
        return in_array($path, $this->files(), true);
    }

    /** @return array{path: string, start: int, end: int, total: int, lines: array<int, string>}|null */
    public function read(string $path, int $start = 1, ?int $end = null): ?array
    {
        if (! $this->exists($path)) {
            return null;
        }
        $all = explode("\n", rtrim(file_get_contents($this->repo->path().'/'.$path), "\n"));
        $total = count($all);
        $start = max(1, min($start, $total));
        $end = min($total, $end ?? $start + self::MAX_LINES - 1, $start + self::MAX_LINES - 1);
        $lines = [];
        for ($n = $start; $n <= $end; $n++) {
            $lines[$n] = $all[$n - 1];
        }

        return compact('path', 'start', 'end', 'total', 'lines');
    }

    /** @return list<array{path: string, line: int, text: string}> */
    public function search(string $query, ?string $under = null): array
    {
        $args = ['grep', '-n', '-I', '-F', '--full-name', '-e', $query, '--'];
        if ($under !== null && $under !== '') {
            $args[] = rtrim($under, '/');
        }
        $out = $this->git($args, allowFailure: true);

        $matches = [];
        foreach (array_filter(explode("\n", $out)) as $row) {
            if (preg_match('/^(.+?):(\d+):(.*)$/', $row, $m)) {
                $matches[] = ['path' => $m[1], 'line' => (int) $m[2], 'text' => mb_strimwidth(trim($m[3]), 0, 200, '…')];
            }
            if (count($matches) >= self::MAX_MATCHES) {
                break;
            }
        }

        return $matches;
    }

    /**
     * Who last changed each line, grouped into runs of lines from the same commit.
     *
     * @return list<array{start: int, end: int, ref: ?string, sha: string, author: string, date: string, summary: string}>
     */
    public function blame(string $path, int $start, int $end): array
    {
        $file = $this->read($path, $start, $end);
        if (! $file) {
            return [];
        }
        $out = $this->git(['blame', '--porcelain', '-L', "{$file['start']},{$file['end']}", '--', $path]);

        $commits = [];
        $lines = [];
        $current = null;
        foreach (explode("\n", $out) as $row) {
            if (preg_match('/^([0-9a-f]{40}) \d+ (\d+)/', $row, $m)) {
                $current = $m[1];
                $lines[(int) $m[2]] = $current;
                $commits[$current] ??= [];
            } elseif ($current && preg_match('/^(author|author-time|summary) (.*)$/', $row, $m)) {
                $commits[$current][$m[1]] = $m[2];
            }
        }

        $runs = [];
        ksort($lines);
        foreach ($lines as $n => $sha) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last]['sha'] === substr($sha, 0, 8) && $runs[$last]['end'] === $n - 1) {
                $runs[$last]['end'] = $n;

                continue;
            }
            $c = $commits[$sha];
            $runs[] = [
                'start' => $n,
                'end' => $n,
                'ref' => self::refFrom($c['summary'] ?? ''),
                'sha' => substr($sha, 0, 8),
                'author' => $c['author'] ?? '',
                'date' => isset($c['author-time']) ? date('Y-m-d', (int) $c['author-time']) : '',
                'summary' => $c['summary'] ?? '',
            ];
        }

        return $runs;
    }

    /** @return list<array{ref: ?string, sha: string, author: string, date: string, subject: string}> */
    public function log(?string $path = null, int $limit = 50): array
    {
        $args = ['log', "-n{$limit}", '--format=%H%x1f%an%x1f%aI%x1f%s'];
        if ($path !== null) {
            if (! $this->exists($path)) {
                return [];
            }
            array_push($args, '--', $path);
        }

        return array_map(function ($row) {
            [$sha, $author, $date, $subject] = explode("\x1f", $row);

            return ['ref' => self::refFrom($subject), 'sha' => substr($sha, 0, 8), 'author' => $author, 'date' => $date, 'subject' => $subject];
        }, array_values(array_filter(explode("\n", $this->git($args)))));
    }

    /**
     * A change's commit: message, files and the unified diff, parsed into hunks.
     *
     * @return array{ref: string, sha: string, author: string, date: string, message: string, files: list<array{path: string, status: string, hunks: list<array{header: string, new_start: int, new_end: int, lines: list<array{type: string, text: string, old: ?int, new: ?int}>}>}>}|null
     */
    public function change(string $ref): ?array
    {
        if (! preg_match('/^CHG-\d{4}$/', $ref)) {
            return null;
        }
        $sha = trim($this->git(['log', '-n1', '--format=%H', '--grep', "^{$ref} "], allowFailure: true));
        if ($sha === '') {
            return null;
        }
        [$author, $date, $message] = explode("\x1f", $this->git(['show', '-s', '--format=%an%x1f%aI%x1f%B', $sha]), 3);
        $diff = $this->git(['show', '--format=', '--no-color', '--unified=3', $sha]);

        return [
            'ref' => $ref,
            'sha' => substr($sha, 0, 8),
            'author' => $author,
            'date' => $date,
            'message' => trim(preg_replace('/^'.preg_quote($ref, '/').' /', '', trim($message))),
            'files' => $this->parseDiff($diff),
        ];
    }

    public static function refFrom(string $subject): ?string
    {
        return preg_match('/^(CHG-\d{4})\b/', $subject, $m) ? $m[1] : null;
    }

    private function parseDiff(string $diff): array
    {
        $files = [];
        $file = null;
        $hunk = null;
        $old = $new = 0;
        foreach (explode("\n", $diff) as $row) {
            if (str_starts_with($row, 'diff --git ')) {
                if ($file) {
                    $files[] = $file;
                }
                preg_match('#^diff --git a/(.+) b/(.+)$#', $row, $m);
                $file = ['path' => $m[2] ?? '', 'status' => 'modified', 'hunks' => []];
                $hunk = null;
            } elseif ($file && str_starts_with($row, 'new file')) {
                $file['status'] = 'added';
            } elseif ($file && str_starts_with($row, 'deleted file')) {
                $file['status'] = 'deleted';
            } elseif ($file && preg_match('/^@@ -(\d+)(?:,(\d+))? \+(\d+)(?:,(\d+))? @@(.*)$/', $row, $m)) {
                $old = (int) $m[1];
                $new = (int) $m[3];
                $file['hunks'][] = ['header' => trim($row), 'new_start' => $new, 'new_end' => $new + max(0, (int) ($m[4] === '' ? 1 : $m[4]) - 1), 'lines' => []];
                $hunk = array_key_last($file['hunks']);
            } elseif ($file && $hunk !== null && $row !== '' && in_array($row[0], [' ', '+', '-'], true)) {
                $type = ['+' => 'add', '-' => 'del', ' ' => 'ctx'][$row[0]];
                $file['hunks'][$hunk]['lines'][] = [
                    'type' => $type,
                    'text' => substr($row, 1),
                    'old' => $type === 'add' ? null : $old++,
                    'new' => $type === 'del' ? null : $new++,
                ];
            }
        }
        if ($file) {
            $files[] = $file;
        }

        return $files;
    }

    private function git(array $args, bool $allowFailure = false): string
    {
        $process = new Process(['git', '-c', 'safe.directory=*', ...$args], $this->repo->path(), ['GIT_CONFIG_NOSYSTEM' => '1', 'HOME' => sys_get_temp_dir()]);
        $process->setTimeout(10);
        $allowFailure ? $process->run() : $process->mustRun();

        return $process->getOutput();
    }
}
