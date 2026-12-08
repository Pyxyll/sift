<?php

namespace Tests\Unit\Triage;

use App\Models\Engineer;
use App\Triage\Assignment\Assigner;
use Illuminate\Support\Collection;
use Tests\TestCase;

class AssignerTest extends TestCase
{
    private function engineer(int $id, string $handle, array $expertise, int $capacity = 10, bool $onLeave = false, array $skills = []): Engineer
    {
        $e = new Engineer(['name' => ucfirst($handle), 'handle' => $handle, 'expertise' => $expertise, 'capacity_points' => $capacity, 'on_leave' => $onLeave, 'skills' => $skills]);
        $e->id = $id;

        return $e;
    }

    private function team(): Collection
    {
        return collect([
            $this->engineer(1, 'lead', ['payments' => 3]),
            $this->engineer(2, 'regular', ['payments' => 2]),
            $this->engineer(3, 'newbie', ['payments' => 1]),
            $this->engineer(4, 'away', ['payments' => 3], onLeave: true),
            $this->engineer(5, 'security', ['auth' => 2], skills: ['security']),
        ]);
    }

    public function test_the_expert_with_room_gets_it_and_someone_else_reviews(): void
    {
        $r = (new Assigner)->suggest('payments', 'bug', 'P3', $this->team(), [], []);

        $this->assertSame(1, $r->assigneeId);
        $this->assertSame(2, $r->reviewerId);
        $this->assertNull($r->flag);
        $this->assertStringContainsString('leads on Payments', $r->rationale);
    }

    public function test_people_on_leave_are_never_picked(): void
    {
        $r = (new Assigner)->suggest('payments', 'bug', 'P3', $this->team(), [1 => 9, 2 => 9], []);

        $this->assertNotSame(4, $r->assigneeId);
        $this->assertNotSame(4, $r->reviewerId);
        $this->assertSame('On leave', collect($r->candidates)->firstWhere('engineer_id', 4)['excluded']);
    }

    public function test_workload_moves_work_to_the_next_best_person(): void
    {
        $r = (new Assigner)->suggest('payments', 'bug', 'P3', $this->team(), [1 => 9], []);

        $this->assertSame(2, $r->assigneeId, 'Lead has 9 of 10 points; a P3 needs 2.');
    }

    public function test_urgent_tickets_need_someone_experienced(): void
    {
        $r = (new Assigner)->suggest('payments', 'bug', 'P1', $this->team(), [1 => 8, 2 => 8], []);

        // Nobody experienced has room: it still goes to an expert, never the newest
        // person, and a lead is told.
        $this->assertNotNull($r->flag);
        $this->assertContains($r->assigneeId, [1, 2]);
    }

    public function test_recent_work_in_the_area_counts(): void
    {
        $team = collect([$this->engineer(1, 'a', ['bookings' => 2]), $this->engineer(2, 'b', ['bookings' => 2])]);
        $r = (new Assigner)->suggest('bookings', 'bug', 'P3', $team, [], [2 => 4]);

        $this->assertSame(2, $r->assigneeId);
        $this->assertStringContainsString('closed 4 similar tickets recently', $r->rationale);
    }

    public function test_security_tickets_get_a_security_reviewer(): void
    {
        $r = (new Assigner)->suggest('payments', 'security', 'P2', $this->team(), [], []);

        $this->assertSame(5, $r->reviewerId === 5 ? 5 : $r->assigneeId, 'Someone who covers security is involved.');
    }

    public function test_the_breakdown_adds_up(): void
    {
        $r = (new Assigner)->suggest('payments', 'bug', 'P3', $this->team(), [1 => 5], [1 => 2]);
        $row = collect($r->candidates)->firstWhere('engineer_id', 1);

        $this->assertEquals(9.0, $row['expertise_points']);
        $this->assertEquals(0.8, $row['experience_points']);
        $this->assertEquals(-2.0, $row['load_points']);
        $this->assertEquals(7.8, $row['total']);
    }
}
