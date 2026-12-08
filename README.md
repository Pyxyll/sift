# Sift

AI triage for an engineering team's ticket queue. Three Claude models each have one job they have to earn, and code makes every change.

A ticket comes in. Code strips personal data and finds similar open tickets. Haiku sorts it. If it's urgent, security-related or unclear, Sonnet investigates with eleven read-only tools, following the evidence from errors and the change log down to the line of code at fault, and Opus checks that investigation against the records it cited. Code then picks an engineer, sets a due time and tells them. The engineer can accept, correct or override any of it, and every correction is counted.

The company in the demo, Larkspur, is made up: a booking and payments platform for fitness studios, with a seven-person team and a backlog. Visitors report problems as one of its customers, and Sift is the tool its engineers would use.

Larkspur doesn't run, but it has code: about 60 files of TypeScript with a 17-commit git history, rebuilt on every demo reset with dates relative to now. The investigator reads Larkspur's records (past tickets, runbooks, recent changes, service health, errors with stack traces, and 34 pages of docs) and its code, with search, blame and diffs. All of it was written for the demo, and some of them explain the example tickets, so the investigation is staged: the model isn't told which record is the cause and has to find it among the rest, but the cause was put there to be found. Every record, doc and file can be browsed in the app, and each citation on a ticket links to what it cites, down to the highlighted line. In a real team the same tools would read the issue tracker, the wiki, the deploy log, the error tracker and the repository, and nothing else in the pipeline would change.

Redaction, sorting, duplicate detection, assignment, the budgets, the evaluation and the cost figures work the same on any text.

**Status:** built, tested and evaluated with the real models (see [Evaluation](#evaluation)).

## How a ticket moves

```
ticket ──► redact (code) ──► similar open tickets (Postgres) ────────────► Haiku: sort it
                                                                           │
                                           urgent, security or unsure ─────┤
                                                                           ▼
                                           Sonnet: investigate (11 read-only tools, ≤ 8 turns)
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
| Search the docs | Postgres full-text search | 34 short pages don't need embeddings. Giving the closest pages to Haiku made its sorting worse, so only Sonnet reads them |
| Read the code | git (grep, blame, show) | The real tools an engineer would use, run with argument lists and fixed-string searches |
| Sort every ticket | `claude-haiku-5-5` | Runs on everything, so it has to be fast and cheap; a closed choice from fixed lists |
| Investigate | `claude-sonnet-5-5` | Choosing what to look at and what matters needs judgement; only runs when needed |
| Review | `claude-opus-5-5` | A stronger second opinion before an engineer acts on a confident but wrong finding |
| Assign | Code | Choosing a person is the most sensitive decision, so it uses stated expertise, recent work and load, never performance, and shows its scores |

## Engineering choices

- **Models propose, code acts.** Every model answer is a JSON schema (structured outputs). Code checks what the schema can't, like ranges and that a duplicate is one it was offered. A bad answer gets one retry with the problems listed; a second bad answer, a refusal or an API error falls back to keyword rules and flags the ticket for a person.
- **A bounded agent loop with typed tools.** The investigator has eleven read-only tools with strict input schemas, validated again in code before they run. The loop stops at 8 turns, 120,000 input tokens, 180 seconds, or the ticket's budget, whichever comes first, and records which. A tool that breaks returns an error the model can work around, and if the investigation itself fails the ticket keeps its first-tier result.
- **Tools that touch the server are locked down.** The code tools call git with argument lists, never a shell. Paths must be files git tracks, searches are fixed strings, and line ranges are capped. Tests try path traversal and option injection.
- **Evidence has to be real.** Every item the investigation cites must match something its tools returned in that run. A code citation counts only if every cited line was shown by a tool. Anything else is dropped and counted; a finding with no real evidence has its confidence capped.
- **Step-level logging.** Every stage, model call and tool call is a row with its model, tokens (new, cached, cache writes), latency, cost and status. The ticket page draws it as a timeline; the metrics page aggregates it.
- **Spend limits.** A daily budget and a per-ticket budget are checked before every call. When either is reached, the rules take over and the page says so.
- **Untrusted input stays data.** Ticket text is wrapped and labelled as untrusted, closing tags are neutralised, tools only read, and outputs are limited to fixed lists. The test set includes an injection attempt.
- **Refusals are handled.** Security tickets describe attacks, so Sonnet and Opus calls use server-side refusal fallbacks, and a refusal that still gets through is logged and flagged.
- **Privacy in the demo.** Anyone can act as an engineer, so a ticket's original text is only shown back to the browser session that wrote it. Everyone else sees the redacted version, which is also what the models saw.

## Evaluation

`php artisan sift:eval` runs 49 hand-labelled tickets through the same classification code, with the rules, Haiku and Sonnet, in a separate database that is reset for each run. It records accuracy, duplicate precision and recall, whether the escalation decision matches the labels, failed checks, cost and latency, and lists every mistake. `--investigate` adds seven cases where the cause is planted among recent changes, and checks whether the investigation cites it.

The test set includes deliberate traps: problems with the same root cause but a different symptom (not duplicates), calm wording on an outage, shouting about a font, a prompt injection, and a ticket in Spanish.

Second run, 49 tickets, measured 8 December 2026:

| | Category | Component | Priority | Within one | All three | Duplicates found | Wrong links | Per 1,000 tickets | Median |
|---|---|---|---|---|---|---|---|---|---|
| Rules | 74% | 77% | 43% | 88% | 31% | 100% | 31% | $0 | under 1 ms |
| Haiku 5.5 | 92% | 96% | 84% | 100% | 74% | 100% | 10% | $0.16 | 1.3 s |
| Sonnet 5.5 | 94% | 92% | 86% | 100% | 71% | 100% | 0% | $2.54 | 2.1 s |

17 unseen tickets, written after the first run and never tuned on:

| | Category | Component | Priority | All three | Duplicates found | Wrong links |
|---|---|---|---|---|---|---|
| Rules | 71% | 80% | 59% | 47% | 67% | 33% |
| Haiku 5.5 | 100% | 93% | 88% | 82% | 100% | 0% |
| Sonnet 5.5 | 100% | 93% | 88% | 82% | 100% | 0% |

Sonnet found the planted cause in all seven investigation cases, in two turns each, for about $0.013 per investigation and a median of 6.9 seconds. It cited nothing its tools hadn't returned.

**This is why Haiku sorts every ticket.** It matches Sonnet on both sets at about a fifteenth of the cost and is faster. Sonnet's extra judgement goes where it shows: the investigation.

**The first run changed things.** On the first run Haiku got all three fields right on 63% of tickets and Sonnet on 59%. The misses showed that the duplicate check only saw titles, that the prompt never said a duplicate takes the priority of the ticket it repeats, that the priority guide was ambiguous, and that six of my labels contradicted it. [`evals/ITERATIONS.md`](evals/ITERATIONS.md) lists every change, including each label, so the second run's numbers can be read with that in mind.

**How far to trust the numbers.** The labels, the prompt and the rules were all written by one person, and the fixes were made by looking at the 49 tickets, so their second-run scores are optimistic. The unseen tickets are the fairer check, but they look easier: the rules score higher on them too. 17 tickets is a small set; one ticket moves a score by six points.

### Where it still goes wrong

- **One person locked out.** When a single member can't sign in and has no other way in, the guide says P2. Both models say P3, on both sets.
- **Scope from one report.** A studio that has no email at all can't tell whether everyone else has lost email too. The models rate what the reporter can see. Duplicate inheritance fixes this only once someone else has reported it.
- **Symptom in one part, cause in another.** Waitlist emails that never arrive get filed under Email & SMS, but they're sent by the bookings service. The classifier only sees the ticket; the investigation, which reads the runbooks, is what catches these.
- **By design, read as a bug.** A payout held for 72 hours after a bank change is working as intended, but it reads as a fault.
- **One wrong duplicate.** Haiku linked "members can't get their login code" to the SMS reminders ticket. The cause is shared, but the problems are different. A link is only made automatically when the model is very sure and the texts are similar; otherwise it's a suggestion for an engineer.
- **The investigation evaluation is staged.** Its causes were planted among Larkspur's recent changes, so it shows the investigator can find a cause among noise, not that it can debug a real system.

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
bin/dev php artisan test                        # 79 tests, Postgres, scripted model
bin/dev php artisan sift:eval --runner=rules    # free
bin/dev php artisan sift:eval --investigate     # shows an estimate and asks before spending
bin/dev php artisan sift:eval --dataset=holdout # the unseen tickets
bin/dev php artisan sift:eval-redaction
```

The tests use a scripted stand-in for Claude, so every failure path (invalid answers, retries, refusals, timeouts, turn and budget limits, invented evidence) runs without a key.

## Deploy

`compose.yaml` runs one image as `web`, `worker` and `scheduler` next to Postgres, and works as a Coolify Docker Compose resource. Set `APP_KEY`, `APP_URL`, `DB_PASSWORD` and, to turn the models on, `ANTHROPIC_API_KEY`. The web container migrates on start and seeds a fresh install; the scheduler resets the demo every night at 03:00 UTC.

## Type

Set in [Allo](https://github.com/joshpuckett/allo) by Josh Puckett, under the SIL Open Font License 1.1, using its Friendly variable build. Code is set in Geist Mono.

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
