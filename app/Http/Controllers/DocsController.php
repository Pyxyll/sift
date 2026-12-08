<?php

namespace App\Http\Controllers;

use App\Models\Doc;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use League\CommonMark\Extension\Table\TableExtension;

/** Larkspur's docs, browsable, so anyone can read the pages the models read. */
class DocsController extends Controller
{
    public function index(): Response
    {
        $docs = Doc::orderBy('title')->get(['slug', 'section', 'component', 'title', 'summary', 'updated_at']);

        return Inertia::render('docs', [
            'sections' => collect(Doc::SECTIONS)->map(fn ($name, $key) => [
                'key' => $key,
                'name' => $name,
                'docs' => $docs->where('section', $key)->values()->map(fn (Doc $d) => $this->row($d)),
            ])->values(),
        ]);
    }

    public function show(Doc $doc): Response
    {
        $related = Doc::where('id', '<>', $doc->id)
            ->when($doc->component, fn ($q) => $q->where('component', $doc->component), fn ($q) => $q->where('section', $doc->section))
            ->orderBy('title')->limit(6)->get();

        return Inertia::render('doc', [
            'doc' => [
                ...$this->row($doc),
                // Trusted, seeded content; raw HTML is still stripped.
                'html' => Str::markdown($doc->body, ['html_input' => 'strip', 'allow_unsafe_links' => false], [new TableExtension]),
            ],
            'related' => $related->map(fn (Doc $d) => $this->row($d)),
        ]);
    }

    private function row(Doc $d): array
    {
        return [
            'slug' => $d->slug,
            'section' => $d->section,
            'section_name' => Doc::SECTIONS[$d->section],
            'component' => $d->component,
            'component_name' => $d->component ? config("sift.components.{$d->component}.name") : null,
            'title' => $d->title,
            'summary' => $d->summary,
            'updated_at' => $d->updated_at->toIso8601String(),
        ];
    }
}
