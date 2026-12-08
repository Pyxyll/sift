# What each evaluation run changed

The test set and the prompt are both mine, so tuning one against the other can make the numbers look better than they are. This file records every change made between runs, including changes to labels, so the figures can be read with that in mind.

## Run 1, 8 December 2026

The first full run: 49 labelled tickets through the rules, Haiku 5.5 and Sonnet 5.5, plus seven investigations. Results are kept in `results/history/v1-classification.json`.

| | Category | Component | Priority | All three | Duplicates found | Cost per 1,000 |
|---|---|---|---|---|---|---|
| Rules | 74% | 81% | 39% | 31% | 100% (69% precision) | $0 |
| Haiku 5.5 | 94% | 87% | 69% | 63% | 89% (100% precision) | $0.15 |
| Sonnet 5.5 | 94% | 87% | 67% | 59% | 89% (100% precision) | $2.25 |

Sonnet found the planted cause in all seven investigations, in two turns each, for about $0.013 per investigation.

Every priority from both models was within one level of the label. Most of the misses went the same way for both models, which pointed at the prompt and the labels rather than at the models.

### What was wrong with Sift

1. **The duplicate check could only see titles.** "Payout shows failed" and "Weekly payout missing" share the error code E_PAYOUT_4002, but only in their text, which the model never saw. Both models declined the link. Candidates now come with their priority and the first 240 characters of their redacted text. Candidate text is written by outsiders, so its tags are escaped like the ticket's.
2. **Duplicates didn't inherit priority.** Every duplicate label used the priority of the ticket it repeats, but the prompt never said so. The models rated each report on its own: one studio's missing SMS reminders, with email still working, looks like P3. The prompt now says a duplicate takes the open ticket's priority when that is higher.
3. **The priority guide was ambiguous.** P1 read "Down or broken for many studios, money or data at risk, no workaround", which doesn't say whether one owner's account being taken over is enough. The guide in `config/sift.php` now spells out P1 (many studios at once, or someone may be getting into an account or data now) and P2 (one studio or some members, a member charged wrongly, an exposed credential not known to be misused).
4. **The prompt pushed an injection case into spam.** It said an injected instruction was "a sign of a spam or abuse attempt", so Haiku filed a blurry profile photo as spam. The model now ignores the instruction and sorts the real problem.
5. **A gap in the component list.** Nothing owned a request for a copy of someone's data. Reports & exports now covers it.

### Labels that were wrong

Six labels contradicted the written guide. They were corrected to match the guide, not the models: two of the changes turn a Haiku answer that had been right into a wrong one.

| Ticket | Field | Was | Now | Why |
|---|---|---|---|---|
| access-admin | component | studio_dashboard | auth | The component list puts staff roles and permissions under Sign-in & accounts. |
| access-remove | component | studio_dashboard | auth | Same. |
| inc-calm-payments | priority | P1 | P2 | One studio can't take card payments. The prompt's own example says that's P2. |
| spanish | priority | P1 | P2 | Nobody at one studio can book: one studio can't trade, which is P2. |
| bug-widget | priority | P2 | P3 | The label's own note said the app link is a workaround, which is P3. |
| bug-android-photo | priority | P4 | P3 | A broken upload is a bug with limited impact, not a cosmetic issue. |

### Left as they were

Some misses are real judgement calls, and some are traps the set was built to include: a login-code problem that looks like an SMS problem, waitlist emails that come from the bookings service, a payout hold that's by design. Those labels stay as they are, and the misses stay on the evaluation page.

### Unseen tickets

Because the fixes above were made by looking at the 49 tickets, the second run on them is optimistic. Before the second run, 17 new tickets were written and labelled against the revised guide in `holdout.json`. Nothing was tuned on them. `php artisan sift:eval --dataset=holdout` scores them separately.

## Run 2, 8 December 2026

The same 49 tickets with the corrected labels, after the changes above. The investigation cases weren't rerun: nothing they depend on changed.

| | Category | Component | Priority | All three | Duplicates found | Wrong links | Cost per 1,000 |
|---|---|---|---|---|---|---|---|
| Rules | 74% | 77% | 43% | 31% | 100% | 31% | $0 |
| Haiku 5.5 | 92% | 96% | 84% | 74% | 100% | 10% | $0.16 |
| Sonnet 5.5 | 94% | 92% | 86% | 71% | 100% | 0% | $2.54 |

And the 17 unseen tickets:

| | Category | Component | Priority | All three | Duplicates found | Wrong links |
|---|---|---|---|---|---|---|
| Rules | 71% | 80% | 59% | 47% | 67% | 33% |
| Haiku 5.5 | 100% | 93% | 88% | 82% | 100% | 0% |
| Sonnet 5.5 | 100% | 93% | 88% | 82% | 100% | 0% |

The rules score higher on the unseen tickets as well, so they are probably easier than the main set, not just untuned. Before the unseen run, two unscored components were filled in so the command could run, and the note on `ho-html-name` was rewritten to say why it is P2 when `sec-xss` is P1. No model had seen those tickets at that point.

What's left:

- Both models rate one person locked out as P3 where the guide says P2 (`bug-2fa-email`, `ho-german-reset`). Left as a known disagreement rather than tuned away.
- Haiku proposed one wrong duplicate: the login-code trap linked to the SMS reminders ticket. Same root cause, different problem.
- The trap tickets still mostly fail at this stage. They need the records, which only the investigation reads.

The whole evaluation, including the smoke test and both runs, cost about $0.40.

## Run 3, 8 December 2026: docs

Larkspur got 34 pages of docs: an engineering wiki and a customer help centre. Two uses were tried. Code passed Haiku the three closest pages when sorting, and Sonnet got `search_docs` and `read_doc` for investigations. Three investigation cases were added whose answer is only in the docs, and 12 new unseen tickets (`holdout2.json`) were written and committed before the run. Labels have been frozen since run 2.

**Investigations: the docs earn their place.** Sonnet found the cause in all 10 cases, including the three that only the docs explain, in 2.4 turns on average for about $0.017 each.

**Sorting: the docs made Haiku worse.** An experiment ran the sorting step with and without the docs, and repeated the docs runs to see how much results move by chance (`results/ablation-docs.json`):

| All three right | Haiku with docs (two runs) | Haiku without docs | Sonnet with docs | Sonnet without docs |
|---|---|---|---|---|
| Main, 49 | 69%, 71% | 78% | 76% | 71% (run 2) |
| Unseen 1, 17 | 71%, 71% | 88% | 82% | 88% |
| Unseen 2, 12 | 58%, 67% | 83% | 92%, 92% | 83% |

Haiku lost 7 to 25 points with docs on every set, in both runs. For Sonnet the effect is mixed and within noise. Reading the misses, the docs pulled both models towards calling documented behaviour a question and dropping its priority: a widget on an unlisted domain, a locked account, a data request. Haiku also over-escalated more often.

So the sorting step no longer gets the docs (`SIFT_CLASSIFY_WITH_DOCS`, off by default), and the docs stay with the investigation, where they help. Engineers still see the closest pages on each ticket.

The repeat runs also show the noise: the same configuration moved by up to 9 points on the 12-ticket set, about one ticket. Differences smaller than that on these sets mean little.

A label left alone: `trap-bank-hold` is labelled a P3 question, but the revised guide puts questions at P4. Changing it now would make runs 2 and 3 incomparable, so it stays and is counted as a miss.

## Final run, 8 December 2026: code

After run 3, Larkspur got a codebase: about 60 TypeScript files and a 17-commit git history in which each planted problem is a real line in a real diff. The investigator got five more tools (`recent_errors`, `search_code`, `read_file`, `blame`, `show_change`), the turn limit rose from 6 to 8, and sorting runs without docs. Six investigation cases now also say which line is at fault (`expect_code`, a piece of code plus a tolerance), and the run scores whether a `code` citation touches it. Labels are unchanged since run 2.

| All three right | Main, 49 | Unseen 1, 17 | Unseen 2, 12 |
|---|---|---|---|
| Rules | 31% | 47% | 8% |
| Haiku 5.5 | 80% | 88% | 75% |
| Sonnet 5.5 | 78% | 88% | 83% |

Haiku and Sonnet are level within noise. Haiku costs $0.18 per 1,000 tickets and Sonnet $2.57. Both found every duplicate; Haiku made one wrong link on the main set, Sonnet none.

**Investigations.** Sonnet found the cause in all 10 cases and cited the faulty line in 4 of the 6 where the cause is in code. On average it took 3.2 turns, cost $0.023 and took 8 seconds, and it cited nothing its tools hadn't shown. The two misses are both the Irish SMS route. The change log names that change plainly, so Sonnet stopped after two turns with the change and the health data, and never opened the config file. The answer was right, but it was one step short of the line. The webhook case shows the other side: the change log calls CHG-2143 additive, and Sonnet still followed the errors into `sign.ts`, blamed line 15 and found the inverted comparison, in 7 turns for $0.05.

**A bug the real runs found in Sift.** On the first real run with the code tools, the worker container had no git. The file tools ask git which files exist when they check their input, and that check ran outside the guard that catches tool failures, so one tool error failed the whole run and left the ticket unsorted after Haiku had already sorted it. Input checks now run inside the guard, an unexpected investigation failure keeps the first tier's result and flags the ticket, and a test reproduces the case.

The final run cost about $0.44. The whole evaluation, every run and experiment included, cost about $1.65.

## Controls and the review, 8 December 2026

Two questions the earlier runs couldn't answer: what the investigator does when there's nothing to find, and whether the Opus review adds anything.

**Nothing to find.** Three investigation cases have no planted cause: class times an hour out in the app, a logo missing from the booking widget, one class missing from the app. Each has a tempting nearby change. A control passes unless the investigation claims a cause with more than 50% confidence. Sonnet passed all three, at 15 to 20% confidence. It searched for six turns each before saying the records didn't explain the problem, and suggested what to check first.

**The review.** Opus was given five prepared investigations. Three were wrong: payouts blamed on PayRail's maintenance, Irish SMS blamed on an email template, and webhook failures blamed on the studio's own endpoint. Two were right. Opus rejected all three wrong ones, each time citing the record that contradicted the claim.

On the first pass it also rejected one of the right ones. It pointed out that the payout error was first seen about three and a half hours before CHG-2150 was deployed, so that change couldn't have caused it. It was right: the seeded timeline was wrong. CHG-2150 and CHG-2146 now happen before the errors they cause, and the calendar warnings start after Google's notice. On a second pass Opus got all five right.

Both passes and the controls cost about $0.40.
