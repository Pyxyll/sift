<?php

namespace Tests\Unit\Triage;

use App\Triage\Classification\Classification;
use App\Triage\Classification\ClassificationSchema;
use App\Triage\Llm\Pricing;
use App\Triage\Llm\Usage;
use App\Triage\Pipeline\EscalationPolicy;
use Tests\TestCase;

class ClassificationSchemaTest extends TestCase
{
    public function test_a_valid_answer_passes(): void
    {
        $this->assertSame([], ClassificationSchema::validate($this->classification(['duplicate_of' => 'LRK-1001']), ['LRK-1001']));
    }

    public function test_it_catches_what_the_schema_cannot(): void
    {
        $errors = ClassificationSchema::validate($this->classification([
            'priority' => 'P0', 'confidence' => -0.2, 'summary' => '', 'duplicate_of' => 'LRK-1002', 'needs_investigation' => 'yes',
        ]), ['LRK-1001']);

        $this->assertCount(5, $errors);
    }

    public function test_missing_fields_are_named(): void
    {
        $this->assertSame(['Missing field: reasons.'], ClassificationSchema::validate(collect($this->classification())->except('reasons')->all(), []));
    }

    public function test_the_schema_lists_every_field_as_required_for_strict_output(): void
    {
        $schema = ClassificationSchema::schema();

        $this->assertSame(array_keys($schema['properties']), $schema['required']);
        $this->assertFalse($schema['additionalProperties']);
    }

    public function test_cost_uses_the_published_rates(): void
    {
        $usage = new Usage(inputTokens: 1_000_000, outputTokens: 100_000, cacheReadTokens: 1_000_000, cacheWriteTokens: 0);

        $this->assertEqualsWithDelta(0.10 + 0.05 + 0.01, Pricing::cost('claude-haiku-5-5', $usage), 0.000001);
        $this->assertEqualsWithDelta(4.00 + 2.00 + 0.20, Pricing::cost('claude-opus-5-5', $usage), 0.000001);
        $this->assertGreaterThanOrEqual(Pricing::cost('claude-opus-5-5', $usage), Pricing::cost('unknown-model', $usage), 'Unknown models are costed at the highest rate.');
    }

    public function test_escalation_rules(): void
    {
        $policy = new EscalationPolicy;
        $make = fn (array $o) => Classification::fromModel($this->classification($o), 'claude-haiku-5-5');

        $this->assertNull($policy->investigateReason($make([])));
        $this->assertNotNull($policy->investigateReason($make(['priority' => 'P2'])));
        $this->assertNotNull($policy->investigateReason($make(['category' => 'security'])));
        $this->assertNotNull($policy->investigateReason($make(['confidence' => 0.4])));
        $this->assertNotNull($policy->investigateReason($make(['needs_investigation' => true])));
    }
}
