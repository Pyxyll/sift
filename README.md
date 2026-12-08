# Sift

AI triage for an engineering team's ticket queue. Three Claude models each have one job they have to earn, and code makes every change.

A ticket comes in. Code strips personal data and finds similar open tickets. Haiku sorts it. If it's urgent, security-related or unclear, Sonnet investigates with four read-only tools, and Opus checks that investigation against the records it cited. Code then picks an engineer, sets a due time and tells them. The engineer can accept, correct or override any of it, and every correction is counted.

The company in the demo, Larkspur, is made up: a booking and payments platform for fitness studios, with a seven-person team and a backlog. Visitors report problems as one of its customers, and Sift is the tool its engineers would use.

The investigator reads Larkspur's records: past tickets, runbooks, recent changes and service health. They were written for the demo, and some of them explain the example tickets, so the investigation is staged: the model isn't told which record is the cause and has to find it among the rest, but the cause was put there to be found. Every record is listed on the Records page, and each citation on a ticket links to the row it cites. In a real team the same four tools would read the issue tracker, the wiki, the deploy log and monitoring, and nothing else in the pipeline would change.

Redaction, sorting, duplicate detection, assignment, the budgets, the evaluation and the cost figures work the same on any text.

**Status:** built and tested. The rules baseline and redaction results are measured. The model results fill in on the first run with an API key (see [Evaluation](#evaluation)).

## How a ticket moves

```
ticket ──► redact (code) ──► similar open tickets (Postgres) ──► Haiku: sort it
                                                                    │
                                    urgent, security or unsure ─────┤
                                                                    ▼
                                    Sonnet: investigate (4 read-only tools, ≤ 6 turns)
                                                                    │
                                    urgent, security or unsure ─────┤
                                                                    ▼
                                    Opus: review against the cited records
                                                                    │
                                                                    ▼
                    assign, set due time, link duplicates, notify (code) ──► engineer
```

| Step | Who | Why this one |
|---|---|---|
| Remove personal data | Code | The check that keeps data away from the API can't be an API call |
| Find duplicate candidates | Postgres full-text and trigram search | So the model can only pick from real tickets |
| Sort every ticket | `claude-haiku-5-5` | Runs on everything, so it has to be fast and cheap; a closed choice from fixed lists |
| Investigate | `claude-sonnet-5-5` | Choosing what to look at and what matters needs judgement; only runs when needed |
| Review | `claude-opus-5-5` | A stronger second opinion before an engineer acts on a confident but wrong finding |
| Assign | Code | Choosing a person is the most sensitive decision, so it uses stated expertise, recent work and load, never performance, and shows its scores |

## Engineering choices

- **Models propose, code acts.** Every model answer is a JSON schema (structured outputs). Code checks what the schema can't, like ranges and that a duplicate is one it was offered. A bad answer gets one retry with the problems listed; a second bad answer, a refusal or an API error falls back to keyword rules and flags the ticket for a person.
- **A bounded agent loop with typed tools.** The investigator has four read-only tools with strict input schemas, validated again in code before they run. The loop stops at 6 turns, 60,000 input tokens, 120 seconds, or the ticket's budget, whichever comes first, and records which.
- **Evidence has to be real.** Every item the investigation cites must match something its tools returned in that run. Anything else is dropped and counted; a finding with no real evidence has its confidence capped.
- **Step-level logging.** Every stage, model call and tool call is a row with its model, tokens (new, cached, cache writes), latency, cost and status. The ticket page draws it as a timeline; the metrics page aggregates it.
- **Spend limits.** A daily budget and a per-ticket budget are checked before every call. When either is reached, the rules take over and the page says so.
- **Untrusted input stays data.** Ticket text is wrapped and labelled as untrusted, closing tags are neutralised, tools only read, and outputs are limited to fixed lists. The test set includes an injection attempt.
- **Refusals are handled.** Security tickets describe attacks, so Sonnet and Opus calls use server-side refusal fallbacks, and a refusal that still gets through is logged and flagged.
- **Privacy in the demo.** Anyone can act as an engineer, so a ticket's original text is only shown back to the browser session that wrote it. Everyone else sees the redacted version, which is also what the models saw.

## Evaluation

`php artisan sift:eval` runs 49 hand-labelled tickets through the same classification code, with the rules, Haiku and Sonnet, in a separate database that is reset for each run. It records accuracy, duplicate precision and recall, whether the escalation decision matches the labels, failed checks, cost and latency, and lists every mistake. `--investigate` adds seven cases where the cause is planted among recent changes, and checks whether the investigation cites it.

The test set includes deliberate traps: problems with the same root cause but a different symptom (not duplicates), calm wording on an outage, shouting about a font, a prompt injection, and a ticket in Spanish.

Rules baseline, measured:

| | Category | Component | Priority | Priority within one | All three | Duplicates found | Wrong links |
|---|---|---|---|---|---|---|---|
| Rules | 74% | 81% | 39% | 84% | 31% | 100% | 31% |
| Haiku 5.5 | pending | | | | | | |
| Sonnet 5.5 | pending | | | | | | |

The rules and the test set were written by the same person, so the rules' scores flatter them a little. Their typical failure is in the table above: they can't tell impact from wording. "Not urgent at all" scores P1 because it contains the word "urgent".

`php artisan sift:eval-redaction` measures personal-data removal: 20 of 25 details caught, 15 of 15 ordinary texts left alone. The five misses are known gaps, kept in the test set on purpose: a lower-case name, a name with no cue, an Irish PPS number, a street address and a date of birth.

## Run it

You need Docker and Node 22.

```bash
cp .env.example .env
docker compose -f compose.dev.yaml up -d db
bin/dev composer install
bin/dev php artisan key:generate
bin/dev php artisan migrate --seed
npm install && npm run build
docker compose -f compose.dev.yaml up -d app worker
```

Open http://localhost:8000. Without an API key everything works on the rules; add `ANTHROPIC_API_KEY` to `.env` and restart the worker to turn the models on.

```bash
bin/dev php artisan test                        # 77 tests, Postgres, scripted model
bin/dev php artisan sift:eval --runner=rules    # free
bin/dev php artisan sift:eval --investigate     # shows an estimate and asks before spending
bin/dev php artisan sift:eval-redaction
```

The tests use a scripted stand-in for Claude, so every failure path (invalid answers, retries, refusals, timeouts, turn and budget limits, invented evidence) runs without a key.

## Deploy

`compose.yaml` runs one image as `web`, `worker` and `scheduler` next to Postgres, and works as a Coolify Docker Compose resource. Set `APP_KEY`, `APP_URL`, `DB_PASSWORD` and, to turn the models on, `ANTHROPIC_API_KEY`. The web container migrates on start and seeds a fresh install; the scheduler resets the demo every night at 03:00 UTC.

## Where things are

```
app/Triage/
  Redaction/      personal-data removal
  Baseline/       keyword rules: the baseline and the fallback
  Duplicates/     candidate search
  Classification/ Haiku: prompt, schema and checks
  Investigation/  Sonnet: bounded loop, tools, evidence checks
  Review/         Opus: review against the cited records
  Assignment/     who should take it, with a score breakdown
  Pipeline/       orchestration, budgets, escalation rules, actions, step log
  Llm/            Claude client, scripted fake, pricing
resources/prompts/   the three system prompts
evals/               test sets and results
config/sift.php      components, priorities, models, prices, limits
```

Laravel 12, Inertia, React, TypeScript, Postgres, Docker. Claude through Anthropic's PHP SDK.
