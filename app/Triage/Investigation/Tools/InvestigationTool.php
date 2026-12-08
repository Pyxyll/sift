<?php

namespace App\Triage\Investigation\Tools;

use App\Models\Ticket;

/** A read-only tool the investigator can call. Inputs are checked in code before anything runs. */
interface InvestigationTool
{
    public function name(): string;

    /** Tool definition in the SDK's shape (camelCase keys), with strict schemas. */
    public function definition(): array;

    /** @return list<string> problems with the input; empty means it can run */
    public function validate(array $input): array;

    /**
     * @return array{result: array<string, mixed>, refs: list<string>}
     *                                                                 refs are "source:ref" strings the findings may cite
     */
    public function run(array $input, Ticket $ticket): array;
}
