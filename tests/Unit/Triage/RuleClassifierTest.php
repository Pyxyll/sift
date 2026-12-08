<?php

namespace Tests\Unit\Triage;

use App\Triage\Baseline\RuleClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RuleClassifierTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_the_rules(string $title, string $body, string $category, string $component, string $priority): void
    {
        $c = (new RuleClassifier)->classify($title, $body);

        $this->assertSame([$category, $component, $priority], [$c->category, $c->component, $c->priority]);
    }

    public static function cases(): array
    {
        return [
            ['Charged twice', 'My card was charged twice for one class.', 'bug', 'payments', 'P1'],
            ['Site is down', 'Nothing loads for anyone, 502 errors.', 'incident', 'infrastructure', 'P1'],
            ['Could you add Apple Pay?', 'Would be great for members.', 'feature_request', 'payments', 'P4'],
            ['How do I change our logo?', 'Where in the dashboard settings is the logo?', 'question', 'studio_dashboard', 'P4'],
            ['Typo in email', 'Small typo in the reminder email.', 'bug', 'notifications', 'P4'],
            ['SEO', 'We sell backlinks and guest post packages.', 'spam', 'studio_dashboard', 'P4'],
        ];
    }

    public function test_a_close_candidate_is_called_a_duplicate(): void
    {
        $c = (new RuleClassifier)->classify('SMS reminders', 'Not arriving', [['key' => 'LRK-1001', 'similarity' => 0.5]]);

        $this->assertSame('LRK-1001', $c->duplicateOf);
    }
}
