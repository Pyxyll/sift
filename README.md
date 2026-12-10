# Sift

**Live demo: [sift.dylancollins.me](https://sift.dylancollins.me)**. The demo resets every night.

An AI triage layer for an engineering team's ticket queue. It's meant to sit on top of the tracker a team already uses, such as Jira or Linear, not to replace it; the board in this demo stands in for that tracker. Three Claude models each have one job they have to earn, and code makes every change.

A ticket comes in. Code strips personal data and finds similar open tickets. Haiku sorts it. If it's urgent, security-related or unclear, Sonnet investigates with eleven read-only tools, following the evidence from errors and the change log down to the line of code at fault, and Opus checks that investigation against the records it cited. Code then picks an engineer, sets a due time and tells them. The engineer can accept, correct or override any of it, and every correction is counted.

The company in the demo, Larkspur, is made up: a booking and payments platform for fitness studios, with a seven-person team and a backlog. Visitors report problems as one of its customers, and Sift is the tool its engineers would use.

Larkspur doesn't run, but it has code: about 60 files of TypeScript with a 17-commit git history, rebuilt on every demo reset with dates relative to now. The investigator reads Larkspur's records (past tickets, runbooks, recent changes, service health, errors with stack traces, and 34 pages of docs) and its code, with search, blame and diffs. All of it was written for the demo, and some of them explain the example tickets, so the investigation is staged: the model isn't told which record is the cause and has to find it among the rest, but the cause was put there to be found. Every record, doc and file can be browsed in the app, and each citation on a ticket links to what it cites, down to the highlighted line. In a real team the same tools would read the issue tracker, the wiki, the deploy log, the error tracker and the repository, and nothing else in the pipeline would change.

Redaction, sorting, duplicate detection, assignment, the budgets, the evaluation and the cost figures work the same on any text.

**Status:** built, tested and evaluated with the real models (see [Evaluation](#evaluation)).

## Why build this when Jira and Linear have AI triage

They do. Linear's Triage Intelligence suggests assignees, labels and duplicates. Jira Service Management has AI triage and similar-request detection. Sentry's Seer goes from an error to a root cause in the code. For a real team I'd switch those on before building anything.

Sift is for understanding the moving parts, and for showing how to check whether a feature like that works on a team's own tickets. Vendors publish a single accuracy figure. Sift publishes every run, every miss, what each fix changed, and what each model costs.

## Plugging into Jira

The pipeline only needs tickets in and decisions out. Against Jira:

1. A Jira webhook (issue created) sends the issue to Sift.
2. Sift runs the same pipeline: redaction, sorting, and the investigation and review when the ticket needs them.
3. Code writes the result back through Jira's REST API: the fields, assignee and due date, a comment with the findings and their citations, and a link for duplicates.
4. Corrections engineers make in Jira come back through the same webhook (issue updated) and are counted the way the board's are.

The investigator's tools would read the team's own systems instead of Larkspur's: Jira search for past tickets, Confluence for docs and runbooks, the deploy log, the error tracker, and the repository through git or the GitHub API.

## Phone calls

Tickets don't only arrive typed. The [phone calls](https://sift.dylancollins.me/calls) page has six support calls to Larkspur, each written by hand with the answer triage should reach.

1. ElevenLabs Text to Dialogue (`eleven_v4`) voices each script as a two-person call. The three voices were made with ElevenLabs Voice Design, so none of them belongs to a real person.
2. Start a call and listen in. When it ends, Scribe (`scribe_v2`) transcribes the recording and labels the support agent and the customer (`detect_speaker_roles`). If it ever doesn't, code falls back to a rule: whoever speaks first is Larkspur, because every call opens with the greeting.
3. Code turns the transcript into a ticket. The caller's first real sentence, after the greeting, becomes the title, and the whole call, turn by turn, becomes the body.
4. The ticket goes through the same pipeline as the web form, redaction included.

What the six calls showed:

- Scribe gave every turn to the right speaker in all six calls. Its word error rate against the scripts was 0.8 to 13.2%, mostly names and numbers: "Ciara" came back as "Kira", and an error code as "E_payout four oh oh two".
- Scribe writes a phone number read out loud as words. The redactor only knew digits, so the first transcript showed a gap; it now catches spoken numbers too, and the redaction evaluation is unchanged.
- Triage got 2 of the 6 calls fully right. Three of the four misses rated the call as more urgent or more serious than the label (an incident where the label says bug, P1 for P2, security for access), and one filed an accounting export under reports, not integrations. Two of those labels are arguable: a former instructor who can still see members' phone numbers may well be a security issue.
- Three calls describe the faults planted in Larkspur's code. Sonnet found the cause in all three and cited the faulty lines in two. For the instructor who left, it found no fault and said so. Opus agreed with all four investigations.

The calls are generated once on a developer's machine and committed (`public/call-audio`, `database/seeders/calls/generated`), and `sift:calls:import` makes their tickets on deploy and after the nightly reset. With `ELEVENLABS_API_KEY` set, Start call transcribes the recording live; without one, or if Scribe can't be reached, it uses the stored transcript, and the ticket says which. The callers, studios and phone numbers are made up.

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

Final run, measured 8 December 2026:

| All three fields right | Main set, 49 | Unseen set 1, 17 | Unseen set 2, 12 | Per 1,000 tickets | Median |
|---|---|---|---|---|---|
| Rules | 31% | 47% | 8% | $0 | under 1 ms |
| Haiku 5.5 | 80% | 88% | 75% | $0.18 | 1.7 s |
| Sonnet 5.5 | 78% | 88% | 83% | $2.57 | 1.9 s |

Both models found every duplicate on all three sets. Haiku made one wrong link on the main set (a login-code ticket linked to the SMS reminders ticket, which shares a cause but not the problem); Sonnet made none. Every priority from both models was within one level of the label.

**Investigations.** Sonnet found the cause in all 10 investigation cases and cited the exact faulty line in 4 of the 6 where the cause is in the code. It averaged 3.2 turns, $0.023 and 8 seconds, and cited nothing its tools hadn't shown it. Both misses were the Irish SMS route: the change log names that change plainly, so Sonnet stopped with the right answer before opening the config file.

**When there's nothing to find.** Three more investigation cases have no planted cause, each with a tempting nearby change. Sonnet said the records didn't explain all three, at 15 to 20% confidence, and suggested what to check first.

**Whether the review earns its place.** Opus was given five prepared investigations, three of them wrong. It rejected all three wrong ones and agreed with both right ones. On its first pass it also rejected a right one, because the payout error in the seeded data started before the change blamed for it. It was right: the demo's timeline was wrong, and has been fixed.

**This is why Haiku sorts every ticket.** It matches Sonnet on every set at about a fourteenth of the cost. Sonnet's extra judgement goes where it shows: following evidence into the code.

**How the numbers got here.** Haiku went from 63% on the first run to 80% now. In between:

- the first run showed the duplicate check could only see titles and the priority guide was ambiguous;
- six of the labels contradicted the guide and were corrected, then frozen;
- an experiment showed that giving Haiku the team's docs made its sorting worse on every set, so it sorts without them;
- Larkspur got a codebase and the investigator got the tools to read it.

[`evals/ITERATIONS.md`](evals/ITERATIONS.md) records every change and every relabelled ticket, and each unseen set was written and committed before the run it was first scored in.

**How far to trust the numbers.** The labels, the prompts, the rules, the records and the planted bugs were all written by one person. The main set was used to find what to fix, so its later scores are optimistic. The unseen sets are fairer, but small: on 12 tickets one ticket moves a score by 8 points, and repeat runs of the same setup moved by up to 9. The investigation cases have causes that were put there to be found, so they show the investigator can find a cause among noise and follow it into code, not that it can debug a system nobody prepared.

### Where it still goes wrong

- **One person locked out.** When a single member can't sign in and has no other way in, the guide says P2. Both models say P3, on both sets.
- **Scope from one report.** A studio that has no email at all can't tell whether everyone else has lost email too. The models rate what the reporter can see. Duplicate inheritance fixes this only once someone else has reported it.
- **Symptom in one part, cause in another.** Waitlist emails that never arrive get filed under Email & SMS, but they're sent by the bookings service. The classifier only sees the ticket; the investigation, which reads the runbooks, is what catches these.
- **By design, read as a bug.** A payout held for 72 hours after a bank change is working as intended, but it reads as a fault.
- **One wrong duplicate.** Haiku linked "members can't get their login code" to the SMS reminders ticket. The cause is shared, but the problems are different. A link is only made automatically when the model is very sure and the texts are similar; otherwise it's a suggestion for an engineer.
- **Documented behaviour as a question.** Given the docs, both models tended to call documented behaviour a question and lower its priority, which is part of why the docs were taken out of sorting.
- **Stopping one step short.** When the change log names a cause plainly, the investigator can stop with the right answer without opening the code. That's cheaper, but the engineer gets the change, not the line.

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
bin/dev php artisan test                        # 98 tests, Postgres, scripted model
bin/dev php artisan sift:eval --runner=rules    # free
bin/dev php artisan sift:eval --investigate     # shows an estimate and asks before spending
bin/dev php artisan sift:eval --dataset=holdout # the unseen tickets
bin/dev php artisan sift:eval-redaction
bin/dev php artisan sift:calls:generate --dry-run  # characters per call; drop --dry-run to spend ElevenLabs credits
bin/dev php artisan sift:calls:import            # turn generated calls into tickets
```

The tests use a scripted stand-in for Claude, so every failure path (invalid answers, retries, refusals, timeouts, turn and budget limits, invented evidence) runs without a key.

## Deploy

`compose.yaml` runs one image as `web`, `worker` and `scheduler` next to Postgres, and works as a Coolify Docker Compose resource. Give the `app` service a domain with its port (`https://sift.example.com:8080`) and Coolify's proxy routes to it; no host port is published. Set `APP_KEY`, `APP_URL` and `DB_PASSWORD`. To turn the models on, set `ANTHROPIC_API_KEY`. To have Start call transcribe live, set `ELEVENLABS_API_KEY` to a key limited to Speech to Text, with a credit cap. In plain Docker Compose only the worker receives it, and `SIFT_AI_ON_WORKER=true` lets the web container's status line show it. Coolify, though, passes every variable to every service, so there the key also reaches the web container; what limits the damage of a leak is a dedicated key in its own Anthropic workspace with a monthly spend limit, on top of Sift's own daily budget. The web container migrates on start and seeds a fresh install; the scheduler resets the demo every night at 03:00 UTC.

To run the production stack locally: `docker compose -f compose.yaml -f compose.local.yaml up --build`.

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

Laravel 12, Inertia, React, TypeScript, Postgres, Docker. Claude through Anthropic's PHP SDK. ElevenLabs Text to Dialogue, Voice Design and Scribe for the phone calls, over their REST API.
