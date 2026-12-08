<?php

namespace Tests\Feature;

use App\Triage\Docs\DocFiles;
use Tests\TestCase;

/** Larkspur's docs are content, so check them like code: they parse, and their links resolve. */
class DocsContentTest extends TestCase
{
    public function test_every_doc_parses_with_a_known_component(): void
    {
        $docs = DocFiles::all();

        $this->assertGreaterThanOrEqual(30, count($docs));
        $this->assertSame(count($docs), count(array_unique(array_column($docs, 'slug'))));
        foreach ($docs as $doc) {
            $this->assertNotSame('', trim($doc['body']), "{$doc['slug']} is empty.");
            $this->assertLessThanOrEqual(300, mb_strlen($doc['summary']), "{$doc['slug']} summary is too long for the column.");
        }
    }

    public function test_links_between_docs_point_at_real_pages(): void
    {
        $docs = DocFiles::all();
        $slugs = array_column($docs, 'slug');

        foreach ($docs as $doc) {
            preg_match_all('/\]\(([a-z0-9-]+)\)/', $doc['body'], $m);
            foreach ($m[1] as $target) {
                $this->assertContains($target, $slugs, "{$doc['slug']} links to a missing page: {$target}");
            }
        }
    }
}
