<?php

namespace App\Http\Controllers;

use App\Models\Change;
use App\Triage\Code\CodeRepo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Larkspur's code, browsable, so anyone can open the lines the investigator cites. */
class CodeController extends Controller
{
    public function __construct(private readonly CodeRepo $code) {}

    public function index(): Response
    {
        $tree = collect($this->code->files())
            ->groupBy(fn ($path) => implode('/', array_slice(explode('/', $path), 0, str_starts_with($path, 'services/') || str_starts_with($path, 'apps/') ? 2 : 1)))
            ->map(fn ($files, $dir) => ['dir' => $dir, 'files' => $files->values()])
            ->sortKeys()->values();

        return Inertia::render('code', [
            'tree' => $tree,
            'history' => $this->withKinds($this->code->log()),
        ]);
    }

    public function file(Request $request, string $path): Response
    {
        $file = $this->code->read($path, 1, 2000);
        abort_unless($file, 404);

        $highlight = null;
        if (preg_match('/^(\d+)(?:-(\d+))?$/', (string) $request->query('lines'), $m)) {
            $highlight = [(int) $m[1], (int) ($m[2] ?? $m[1])];
        }

        return Inertia::render('code-file', [
            'path' => $path,
            'lines' => collect($file['lines'])->map(fn ($text, $n) => ['n' => $n, 'text' => $text])->values(),
            'blame' => $this->code->blame($path, 1, $file['total']),
            'history' => $this->withKinds($this->code->log($path, 20)),
            'highlight' => $highlight,
        ]);
    }

    public function change(string $ref): Response
    {
        $change = $this->code->change($ref);
        abort_unless($change, 404);
        $logged = Change::where('ref', $ref)->first();

        return Inertia::render('code-change', [
            'change' => $change,
            'logged' => $logged ? ['summary' => $logged->summary, 'details' => $logged->details, 'kind' => $logged->kind] : null,
        ]);
    }

    /** Marks which commits are in the change log the investigator can list. */
    private function withKinds(array $commits): array
    {
        $logged = Change::whereIn('ref', array_filter(array_column($commits, 'ref')))->pluck('ref')->all();

        return array_map(fn ($c) => [...$c, 'in_change_log' => in_array($c['ref'], $logged, true)], $commits);
    }
}
