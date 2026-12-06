# Synop — Decision Log

Newest entries go at the bottom. Each entry gives the date, the decision, the reason and the alternatives rejected. To change a decision, add a new entry that points to the old one; don't edit old entries.

---

## Data and storage

### D-001 · Money as integer centavos
- **Date:** 2026-11-16 · **Source:** DATABASE §1.2
- **Decision:** Store money as signed `BIGINT` centavos in `*_cents` columns. The sign of a transaction comes from its `type`, never from a negative amount.
- **Reason:** Floats can't represent amounts like 0.10 exactly, so sums drift.
- **Rejected:** `FLOAT`; `DECIMAL(12,2)` (exact, but PHP still reads it as a string or float).

### D-002 · Two kinds of time
- **Date:** 2026-11-16 · **Source:** DATABASE §1.3
- **Decision:** Instants (`*_at`) are UTC `TIMESTAMP`s. Plans (`*_on` dates, `*_time` times) are stored as the user means them, in their timezone, with no conversion. "Today" = `now($user->timezone)`.
- **Reason:** A class at 08:00 or a due date of Nov 20 must not shift when converted to UTC.
- **Rejected:** Storing everything as UTC timestamps.

### D-003 · `user_id` on every user-owned table, including child tables
- **Date:** 2026-11-16 · **Source:** DATABASE §1.1
- **Decision:** Child rows (e.g. `routine_steps`, `schedule_logs`) also carry `user_id`, copied from the parent by the Action. The only exception is the `ingredient_tag_product` pivot.
- **Reason:** One global scope can then filter every query the same way.
- **Rejected:** Reaching ownership through the parent (easy to forget; needs joins).

### D-004 · Selective soft deletes
- **Date:** 2026-11-16 · **Source:** DATABASE §1.4
- **Decision:** Soft deletes only on `products`, `accounts`, `transactions`, `contacts`, `debts`, `debt_payments`, `routine_steps`, `vitamin_doses`. Archived or finished things use a status or `archived_at`.
- **Reason:** Protect money history and done/skipped history; keep everything else simple.
- **Rejected:** Soft deletes everywhere; no soft deletes.

### D-005 · Enums as VARCHAR + PHP backed enums
- **Date:** 2026-11-16 · **Source:** DATABASE §1.5
- **Decision:** `VARCHAR(20)` columns cast to enums in `app/Enums`.
- **Reason:** Adding a value needs no migration.
- **Rejected:** MySQL `ENUM`.

### D-006 · Morph map for polymorphic relations
- **Date:** 2026-11-16 · **Source:** DATABASE §1.5
- **Decision:** Short aliases (`task`, `debt`…) via `Relation::enforceMorphMap()`. Child rows are cleaned up in the parent's `deleting` event or Action, and tests cover it.
- **Reason:** Renaming a class won't break stored data; there are no FKs on morph columns.
- **Rejected:** Storing full class names.

## Finance

### D-007 · Debts use their own transaction types (Q1)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.2, §5
- **Decision:** Lending, borrowing and repayments use `debt_out` / `debt_in`. They change balances, but reports ignore them.
- **Reason:** The money is expected back, so it isn't spending or income.
- **Rejected:** Recording debts as `expense` / `income`; not recording them at all.

### D-008 · Safe-to-spend without scheduled expenses (Q2)
- **Date:** 2026-11-16 · **Source:** DATABASE §5 (changes PRD §2.5)
- **Decision:** Safe-to-spend = total balance − `i_owe` amounts due before the chosen date (one-off + installments, capped at remaining) − safety buffer.
- **Reason:** No recurring transactions exist in the MVP, so there are no scheduled expenses to subtract.
- **Rejected:** Asking users to enter scheduled expenses by hand.

### D-009 · "Payments Due" window per user (Q4)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.1
- **Decision:** Show debts due within `users.payments_due_days` (default 7) plus overdue.
- **Reason:** A sensible default that users can adjust.
- **Rejected:** A fixed window.

### D-010 · Installment debts in the MVP (Q5)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.4
- **Decision:** A debt is either one-off (`due_on`) or installment (`installment_cents` + a schedule rule). The next due date is computed from payments so far. One linked task per debt, and its due date moves forward.
- **Reason:** Installments are common; computing from payments handles partial, late and extra payments.
- **Rejected:** Storing one row per installment; leaving installments for later.

### D-011 · Debt "remaining" is computed, not stored
- **Date:** 2026-11-16 · **Source:** DATABASE §3.4
- **Decision:** Remaining = principal − sum of payments.
- **Reason:** A stored copy could drift from the payments.
- **Rejected:** A `remaining_cents` column.

## Tasks and schedules

### D-012 · One auto-task per source; deletion rules (Q6)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.3
- **Decision:** Unique (`source_type`, `source_id`). Tasks from activities and debts can't be deleted directly (delete the source instead). Low-stock tasks can be deleted.
- **Reason:** A deleted deadline task would silently drop a real obligation.
- **Rejected:** Allowing every deletion; blocking every deletion.

### D-013 · Versioned schedule rules (Q12)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.2
- **Decision:** Editing a rule that started before today ends it yesterday and creates a new rule from today. Changes go only through the `UpdateSchedule` Action.
- **Reason:** Old done/skipped logs keep pointing at the rule they were logged against.
- **Rejected:** Editing rules in place (rewrites history).

### D-014 · Monthly on day 29–31 falls on the last day (Q3)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.2
- **Decision:** Day 31 → Nov 30, Feb 28/29.
- **Reason:** Users expect "end of month", not a skipped month.
- **Rejected:** Skipping the month; rolling into the next month.

### D-015 · Schedule Engine is pure PHP
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE §5
- **Decision:** `ScheduleEngine` doesn't touch the database. It answers `occursOn` and `occurrencesBetween`. Callers pick the rule version and merge in logs. The Today view loads rules in a few queries and evaluates them in memory.
- **Reason:** Easy to unit-test; one engine for all modules (PRD §2.7).
- **Rejected:** SQL-based recurrence; storing generated occurrences.

## Personal Care

### D-016 · Expiry = earlier of printed date and opened + PAO (Q7)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.5
- **Decision:** Add `printed_expiry_on`; `expires_on` is recomputed on save. "Expiring soon" = within 14 days (PRD).
- **Reason:** Unopened products still expire.
- **Rejected:** PAO only.

### D-017 · Exactly one AM and one PM routine (Q8)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.5
- **Decision:** Both are created on registration. Per-step schedules handle "retinol nights".
- **Reason:** Simpler UI and Today view.
- **Rejected:** Several named routines per period.

### D-018 · User-defined ingredient tags; starter tags but no starter rules (Q9)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.1, §3.5
- **Decision:** Tags group keywords (AHA = glycolic, lactic…). Editable starter tags are created on registration. Users write all conflict rules themselves.
- **Reason:** Rules can say "AHA" instead of listing acids, and the app gives no skincare advice (PRD §6).
- **Rejected:** A built-in ingredient database; pre-made conflict rules.

### D-019 · Soft-delete routine steps and vitamin doses (Q10)
- **Date:** 2026-11-16 · **Source:** DATABASE §1.4
- **Decision:** Removed steps and doses keep their rules and logs.
- **Reason:** For future routine-consistency charts.
- **Rejected:** Hard delete.

### D-020 · Label images are never stored (Q11)
- **Date:** 2026-11-16 · **Source:** DATABASE §3.5
- **Decision:** Images are sent to the AI once and discarded; only the reviewed text is saved.
- **Reason:** Privacy and storage.
- **Rejected:** Keeping images for re-scanning.

## Architecture

### D-021 · Business logic in Actions and Services
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE §2–3
- **Decision:** Livewire components only validate, call, and render. Actions take plain inputs (a `User` + data) and wrap multi-row writes in `DB::transaction()`.
- **Reason:** A future mobile API can reuse the same logic.
- **Rejected:** Logic in Livewire components or models.

### D-022 · Livewire component style
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE (resolved points)
- **Decision:** Use whatever the starter kit generates (class-based or single-file), and keep components thin.
- **Reason:** Don't fight the framework's defaults.
- **Rejected:** Forcing one style before seeing the kit.

### D-023 · Four-layer data isolation
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE §4
- **Decision:** Global scope + route model binding (another user's record → 404) + Policies + validation scoped by `user_id`. Livewire ID properties are `#[Locked]`. Every module has isolation tests.
- **Reason:** One mistake shouldn't leak data, and users can't even tell other records exist (PRD §5).
- **Rejected:** Policies only; returning 403.

### D-024 · Global scope fails closed without a logged-in user
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE §4
- **Decision:** No logged-in user → queries return no rows. Jobs opt out explicitly and filter by user id.
- **Reason:** A forgotten filter in a job returns nothing instead of everyone's data.
- **Rejected:** No filter when logged out (fails open).

### D-025 · Money value object and string parsing
- **Date:** 2026-11-16 · **Source:** ARCHITECTURE §6
- **Decision:** `Money` (immutable int centavos) + `MoneyCast`. Input is parsed from strings with integer maths. Livewire form fields hold strings.
- **Reason:** Floats never appear anywhere in the money path.
- **Rejected:** Bare integers everywhere; `(float)` parsing.

## AI

### D-026 · Free-tier Gemini behind an interface
- **Date:** 2026-11-16 · **Source:** PRD (resolved), ARCHITECTURE §7
- **Decision:** `AiClient` interface with a `GeminiClient` implementation, called server-side only, key in `.env`.
- **Reason:** Free to start; changing providers later means changing one binding.
- **Rejected:** Paid provider now; calling the AI from the browser.

### D-027 · PHP computes money; AI only explains
- **Date:** 2026-11-16 · **Source:** PRD §2.5, ARCHITECTURE §7
- **Decision:** The AI gets finished figures and ingredient flags and returns a verdict + 2–3 reasons. The reply is validated; anything invalid falls back to the rules-based verdict.
- **Reason:** LLMs make arithmetic mistakes; money figures must be exact and testable.
- **Rejected:** Letting the AI calculate.

### D-028 · AI limit and cache
- **Date:** 2026-11-16 · **Source:** PRD (resolved), DATABASE §3.7
- **Decision:** 10 real calls per user per local day, counted in `ai_requests` (no content stored). Verdicts are cached in `want_analyses` by `inputs_hash`; cache hits are free.
- **Reason:** Protects the shared free quota.
- **Rejected:** No limit; a global limit only.

### D-029 · Minimal data to the AI
- **Date:** 2026-11-16 · **Source:** PRD §5
- **Decision:** Send only product info, ingredients and computed figures; never names, contacts or account details. Users see a notice when AI is used.
- **Reason:** Free tiers may use requests for training.
- **Rejected:** Sending full context.

## PWA

### D-030 · PWA with an offline fallback page only; web push reminders
- **Date:** 2026-11-16 · **Source:** PRD (resolved), ARCHITECTURE §8
- **Decision:** Manifest + service worker caching static assets + offline page. The morning summary is sent by web push at each user's local time.
- **Reason:** Installable with no app store; offline sync is out of scope.
- **Rejected:** Native apps; offline editing; email-only reminders.

### D-031 · Actions for every write, including tasks
- **Date:** 2026-11-16 · **Source:** Owner review of BUILD-PROMPTS Prompt 3.1 (confirms D-021)
- **Decision:** One rule for the whole app: anything that changes data is an Action (`CreateTask`, `CompleteTask`, `RecordDebtPayment`…); anything that answers a question or talks to an outside system is a Service (`ScheduleEngine`, `SafeToSpend`, `AiClient`). Tasks get Actions, not a `TaskService`. When the playbook names a `*Service` for writes (e.g. Prompt 3.1 `TaskService`, Prompt 4.1 `FinanceService`), build Actions instead. A Service is still used for read-only calculations such as balances.
- **Reason:** A single rule with no exceptions; small one-purpose classes that are easy to test; module services (e.g. `FinanceService`) would grow into very large files.
- **Rejected:** `TaskService` for tasks only (makes tasks a one-off exception); one Service per module (large files that mix reads and writes).

### D-032 · Extend starter-kit tables with new migrations; use the starter kit's tooling
- **Date:** 2026-11-18 · **Source:** Scaffold (Laravel 13, Livewire starter kit)
- **Decision:** Columns added to starter-kit tables (first: `users.timezone`, `users.currency`) go in new migrations; the starter kit's own migrations are never edited. `config/app.php` reads `APP_TIMEZONE` (default `UTC`). Formatting uses the kit's `composer lint` script and its `pint.json` (`laravel` preset) instead of a custom setup.
- **Reason:** Starter-kit files stay comparable with upstream, and each schema change is a separate, reversible step.
- **Rejected:** Editing `create_users_table`; a separate `composer format` script that duplicates `composer lint`.

### D-033 · BelongsToUser and Money details
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Phase 1 (BelongsToUser, Money cast, isolation helper)
- **Decision:** Creating a user-owned record with no one logged in and no `user_id` throws a `LogicException`. Jobs either set `user_id` themselves or read through `Model::forUser($user)`, the only opt-out of the owner scope. `MoneyCast` accepts only `Money`, integers or null and rejects strings and floats, so input must go through `Money::parse()`. The trait is tested with a test-only `Tests\Support\OwnedThing` model and table until real models exist; `tests/Support/OwnedThing.php` is in PHPStan's paths so the trait is analysed. `composer types:check` runs PHPStan with `--memory-limit=1G` (it ran out of memory at PHP's default 128M).
- **Reason:** Fail loudly instead of saving an orphan row; one obvious, searchable way to bypass the scope; floats can't slip into money columns.
- **Rejected:** Silently skipping the scope in console; a `withoutOwnerScope()` with no user filter; a real migration just for tests.

### D-034 · Review fixes before Phase 2
- **Date:** 2026-11-18 · **Source:** Owner review of Phase 1 work
- **Decision:**
  - `BelongsToUser` also blocks creating a record for another user while logged in, and blocks changing `user_id` at any time. Tests create user B's data while acting as B.
  - `Money` becomes its centavos integer in JSON (`{"amount_cents": 12345}`).
  - `Money::parse` allows spaces only around the amount and after `₱`; `"12 34"` is rejected.
  - Morph map is enforced from now on (`'user' => User::class`); every polymorphic model is added to it.
  - CI starts a MySQL service, so migrations are checked on MySQL; tests still run on SQLite.
  - `.gitignore` no longer ignores `CLAUDE.md` or `.claude/` (only `.claude/settings.local.json`), so project subagents are committed.
  - The rest of Phase 1 (3 user columns + settings page) is a separate step before Phase 2.
- **Reason:** Catch our own coding mistakes early (ownership, silent data loss, typos in amounts) and keep CI green on the first push.
- **Rejected:** Formatted text in JSON (needs parsing back); spaces as thousands separators; SQLite-only CI.

### D-035 · Per-user currency is a display symbol; Preferences tab
- **Date:** 2026-11-18 · **Source:** Owner choices while finishing Phase 1
- **Decision:** Users pick one currency from PHP, USD, EUR, GBP, SGD, AUD, CAD, HKD (`App\Enums\Currency`). It only changes the symbol `money()` / `@money` show; stored amounts are never converted (₱500 → $500), and the page says so. Only 2-decimal currencies, because `Money` stores hundredths. Timezone, currency, safety buffer and payments-due window (1–30 days) live on a new Settings → Preferences tab, saved by the `UpdatePreferences` Action. `User::$attributes` repeats the column defaults so new User objects have them before being reloaded.
- **Reason:** Real choice for users abroad without the risks of conversion (exchange rates, rounding, rewriting history). A separate tab keeps the starter kit's Profile page untouched (D-032).
- **Rejected:** PHP locked; conversion now (moved to the roadmap's Later list); every ISO currency; adding fields to the Profile page.

### D-036 · Task Actions check the Policy themselves; 404 for other users' tasks
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 3.1 (Tasks backend)
- **Decision:** Built as five Actions (`CreateTask`, `UpdateTask`, `CompleteTask`, `ReopenTask`, `DeleteTask`) per D-031, not a `TaskService`. Each Action (except create) first calls `Gate::forUser($user)->authorize(...)`, so a future screen or API that forgets `$this->authorize()` is still safe. `TaskPolicy` answers another user's task with `Response::denyAsNotFound()` (404, rule 11); a task whose source is an activity or debt gets a normal "not allowed" on delete (D-012). `CreateTask` takes the source as a model (passed by other modules' Actions, never chosen by the user) and refuses a source owned by another user or one that already has a task. `UpdateTask` never changes the source or completion; completing twice keeps the first time.
- **Reason:** Ownership and the delete rule live in one place and hold for every caller.
- **Rejected:** Checking only in Livewire components (easy to forget in a new caller); 403 for other users' tasks (reveals the record exists).

### D-037 · Tasks page: a 5th "No date" tab; quick-add follows the open tab (quick-add part replaced by D-064)
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 3.2 (Tasks UI)
- **Decision:** The Tasks page has five tabs: Today, Upcoming, Overdue, **No date**, Done (adds one to the four filters in PRD §2.1), so undated tasks have a home. Quick-add takes a title only; on the Today tab the task is due today, on every other tab it has no date, and the toast says which tab it went to. Tab contents and order come from the read-only `TaskList` Service (`app/Services/TaskList.php`), with "today" in the user's timezone; the page only calls it and the Task Actions (D-031, not `TaskService`). The open tab is kept in the URL (`?filter=`). Done shows the latest 100.
- **Reason:** Every task is always visible in exactly one tab; quick-add does the obvious thing on Today without surprising dates elsewhere.
- **Rejected:** Undated tasks at the bottom of Upcoming; an "All open" tab; a date picker in the quick-add row.

### D-038 · Today at /today; ticked tasks stay until tomorrow; history later
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 3.3 (Today view)
- **Decision:** Today lives at `/today` (route `today`) and is Fortify's `home`, so login lands there; `/dashboard` redirects to it and the starter kit's placeholder dashboard was removed. The page only lays out five sections, each its own Livewire component in `resources/views/components/today/` (`tasks`, `personal-care`, `vitamins`, `classes`, `payments-due`) sharing the `<x-today.section>` card; later modules fill in their own file. The Tasks section shows tasks due today or earlier that are open or were completed today (user's timezone), so ticked tasks stay crossed out until tomorrow, with "X of Y done". Undated tasks finished today don't appear. A history / weekly summary was requested and postponed to the roadmap's Later list.
- **Reason:** The address matches the name; visible progress during the day, and a mistaken tick can be undone in place.
- **Rejected:** Keeping `/dashboard`; ticked tasks disappearing at once; building a history card or page now.

### D-039 · Accounts and transactions: balances Service, delete only at zero, required categories
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 4.1 (accounts and transactions)
- **Decision:** Writes are Actions in `app/Actions/Finance` (D-031). Balances come from the read-only `AccountBalances` Service (two grouped SQL queries, deleted transactions excluded, total over active accounts), not a `FinanceService`. An account can be deleted (soft) only when its balance is zero: "Move the ₱1,200.00 to another account first." Opening balance is ₱0 or more. Income and expense need a category of the matching kind; starter set on registration (expense: Food, Transport, School, Bills, Personal Care, Health, Shopping, Entertainment, Other; income: Allowance, Salary, Gift, Other), backfilled for existing users by a migration with its own frozen copy of the list. Users record only income, expense and transfer; `debt_in`/`debt_out` come from the debt Actions. Transactions with a `source` can't be edited, deleted or restored directly.
- **Reason:** The total never drops silently; reports stay clean ("Other" when unsure); a debt and its transactions can't drift apart.
- **Rejected:** One `FinanceService` for reads and writes; deleting accounts that still hold money; optional categories.

### D-040 · Debts: one bookkeeping helper, force-delete contacts with name confirmation
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 4.2 (debts both ways); owner choices
- **Decision:** Debt Actions in `app/Actions/Finance` run in one `DB::transaction()`; `DebtBookkeeping` is the only code that keeps a debt's principal transaction, status and linked task in step. Principal: owed_to_me → `debt_out`, i_owe → `debt_in`; payments the opposite. A payment can't exceed what remains (debt row locked while checking); remaining 0 → `settled` and task completed; deleting a payment reopens it. Task title shows what remains ("Collect ₱700.00 from Ben" / "Pay Ana ₱500.00"); no due date → no task. With payments, a debt's direction is locked and its principal can't go below what's paid. Deleting a debt hides it with its payments and their transactions (same `deleted_at`), and restore brings back exactly that set. A contact with open debts can't be deleted unless the user types the contact's exact name; then the contact and all their debts are hidden as if they never existed, and `RestoreContact` brings them back. Without open debts, only the contact is hidden and settled history stays. Installments wait for Phase 4 (`installment_cents` column exists, unused).
- **Reason:** A debt and its money can never drift apart; a deliberate full delete is possible but never by accident, and never permanent.
- **Rejected:** Blocking contact deletion outright; permanently erasing a force-deleted contact; storing `remaining_cents`.

### D-041 · Finance pages; debt tasks pay through "Record payment"; Payments Due on Today
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 4.3 (Finance UI)
- **Decision:** One "Finance" sidebar link with four tabs, each its own URL: Overview (`/finance`), Accounts, Transactions, Debts. Overview shows total balance, owed to me, I owe, and **Net = balance + owed to me − I owe**. Transactions show one month at a time (default: this month in the user's timezone), filterable by account (incl. transfers in), type and category, 50 per page; debt transactions show "From debt" and open no edit window. Debts are grouped by contact with each contact's net; settled ones behind "Show settled". One shared `finance.record-payment` component (opened with `$dispatch('record-payment', { debtId })`) is used by the Debts tab, Overview, Today and the Tasks page. Ticking a debt's task opens it instead of completing the task; `TaskPolicy` refuses to complete or reopen a debt task by hand, so a task can't disagree with its debt. Debt tasks are left out of Today's Tasks section, because Today's Payments Due lists open debts due within `payments_due_days` or overdue. Read logic lives in the `DebtSummary` and `TransactionList` Services. Restore screens for deleted records are left for later.
- **Reason:** A short sidebar (and future bottom bar); one place to pay a debt; no duplicates on Today.
- **Rejected:** Four sidebar links; ticking a debt task without paying; showing debts twice on Today.

### D-042 · Schedule Engine design (Phase 4)
- **Date:** 2026-11-18 (approved by the owner the same day) · **Source:** BUILD-PROMPTS Prompt 5.1; ARCHITECTURE §5; DATABASE §3.2; D-010, D-013, D-014, D-015
- **Decision:**
  1. **Shape.** `ScheduleRule` model (`schedule_rules`, DATABASE §3.2 unchanged): `BelongsToUser`, Policy, `schedulable(): MorphTo`, `logs(): HasMany`; casts `frequency` → `Frequency` enum (`daily`, `every_n_days`, `weekly`, `monthly`), `weekdays` → array, `starts_on`/`ends_on` → date, `paused_at` → datetime. `ScheduleLog` model (`schedule_logs`): status → `ScheduleLogStatus` enum (`done`, `skipped`). Morph aliases for schedulables as each module arrives (`task` now; `debt`; later `routine_step`, `vitamin_dose`, `class_session`). The recurrence maths is **not** on the model: `App\Services\ScheduleEngine` (pure PHP, no queries) takes a rule and **local dates as `Y-m-d` strings**, and returns `Y-m-d` strings (D-015). The playbook's `occursOn(Carbon $date)` on the model becomes `ScheduleEngine::occursOn($rule, '2026-11-20')`.
  2. **`occursOn(rule, D)`**, in order: paused → no; D < `starts_on` or D > `ends_on` → no; then
     - `daily` → yes;
     - `every_n_days` → `daysBetween(starts_on, D) % interval === 0` (so `starts_on` is always an occurrence);
     - `weekly` → ISO weekday of D (Mon = 1 … Sun = 7) is in `weekdays`;
     - `monthly` → day of D = `min(day_of_month, days in D's month)` (31 → Nov 30, Feb 28/29; D-014).
  3. **Date maths without time zones.** Dates are parsed as calendar dates (`CarbonImmutable::createFromFormat('!Y-m-d', $d, 'UTC')`) and compared as strings; day counts use these UTC-midnight dates. So a daylight-saving change in a user's timezone can never make a day count 0.96 or skip a date. "Today" is always `now($user->timezone)->toDateString()` (rule 9); nothing is converted.
  4. **`occurrencesBetween(rule, from, to)`**: clamps to the rule's own range, then checks each day; refuses ranges over 366 days (callers use one day for Today, a few weeks for "upcoming"). **`nextOnOrAfter(rule, D)`**: first occurrence ≥ D, or null after `ends_on`; for weekly/daily/every-N this is at most `interval` or 7 days away, for monthly at most 31.
  5. **Everything due on a date, for one user** (Today): (a) one query for active rules covering D (`user_id`, `paused_at IS NULL`, `starts_on <= D`, `ends_on IS NULL OR ends_on >= D`), with their `schedulable` eager-loaded per type (one query per type); (b) one query for that user's `schedule_logs` on D, keyed by `schedule_rule_id`; (c) the engine filters in memory. About 2 + (number of item types) queries regardless of how many items, using the existing indexes `(user_id, paused_at)` and `(user_id, occurs_on)`. Items whose schedulable was deleted are skipped.
  6. **Missed occurrences don't carry over** (owner's choice): Today shows only today's occurrence; a past occurrence with no log simply counts as missed in history. Exception by design: installment debts, whose next due date comes from payments made (D-010), so an unpaid installment stays due until paid.
  7. **Logs.** One row per (rule, date) (unique index). Done/skip creates or updates it, un-tick deletes it. Refused when the rule doesn't occur on that date, or the date is in the future (the user's today or earlier only). `logged_at` is the UTC instant. `user_id` copied from the rule (rule 10).
  8. **Versioning (`UpdateSchedule`, D-013).** If the current rule started before today: set its `ends_on` = yesterday and create a new rule. The new rule starts today. Rules that start today or later are edited in place. Changes that can't alter any past occurrence are also done in place: pause/unpause, and moving `ends_on` to a date ≥ yesterday. A started rule's `starts_on` can't move. *(Refined while implementing, 2026-11-18: an `every_n_days` rule keeping the same interval can only change its end date, which is always done in place, so its cycle never shifts and no special "continue the cycle" step is needed. Changing the interval starts the new cycle today.)*
  9. **Pause.** `paused_at` set → no occurrences at all while paused (any date); past logs stay, so history is kept. Unpausing resumes the same rule (no new version).
  10. **Validation** (the Action, not the engine): exactly the field for the frequency is filled; `interval` 2–365 (1 would be daily); `weekdays` non-empty, unique, 1–7; `day_of_month` 1–31; `ends_on >= starts_on`; no overlap with the item's other rules; `schedulable` must belong to the same user.
  11. **Tests first (Prompt 5.2)**: each frequency; first/last day of the range; `ends_on` inclusive; paused; day 29/30/31 in Feb (leap and non-leap), Apr, Nov; every-N counted from `starts_on` across a month and a year boundary; weekly with Sunday (7); a date in a DST-switching timezone (e.g. America/New_York, 2026-03-08 and 2026-11-01); 366-day range limit; logs on non-occurring and future dates refused; versioning keeps the every-N cycle; isolation for rules and logs.
- **Reason:** Keeps the engine tiny, deterministic and testable without a database; Today stays a fixed handful of queries; editing a schedule never rewrites history or shifts a cycle unexpectedly.
- **Rejected:** Recurrence maths on the model or in SQL; storing generated occurrences; converting dates to UTC; carrying missed occurrences over to Today; resetting every-N cycles on every edit.

### D-043 · Recurring tasks; repeating items on Today with done/skip
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 5.3
- **Decision:** A task repeats when it has a schedule rule that hasn't ended; it then ignores `due_on` (cleared on save) but keeps `due_time`. It appears on the Tasks page's **Today** tab on its scheduled days and on **Upcoming** with its next date (paused ones listed last, marked "Paused"); never on Overdue, No date or Done. The edit window's Repeat section is saved with the task by `SaveTaskRepeat` in one transaction (create / version / pause / resume / stop); "Doesn't repeat" calls `StopSchedule` (ends yesterday if started, else deleted) and the task becomes a one-off again. Debt tasks can't repeat. Ticking a repeating task marks **today's occurrence** done (`MarkOccurrence`), un-ticking removes it, and a Skip button logs `skipped` with Undo; `TaskPolicy` refuses completing a repeating task for good. Today's "X of Y done" counts one-offs and today's repeats, leaving skipped ones out. The generic `ScheduledItems` Service returns any item type's occurrences on a date in a fixed number of queries, for later modules to reuse.
- **Reason:** Repeats behave like "today's chores" without piling up, while one-off tasks keep their simple done/overdue rules.
- **Rejected:** A separate "Repeating" tab; showing repeats only on Today; completing a repeating task for good.

### D-044 · Installment debts: worked-out end date, next due from payments
- **Date:** 2026-11-18 · **Source:** Owner choices for the Phase 4 "Installment debts" step; DATABASE §3.4; D-010
- **Decision:** A debt is paid back in **one payment** (optional `due_on`) or **installments** (`installment_cents` + a schedule rule on the debt; `due_on` empty). The user enters the amount per payment, how often (monthly on a day, certain weekdays, every N days) and the first due date. The **number of payments** (principal ÷ installment, rounded up; at most 120) **and the last date are worked out** and shown live before saving; the rule ends on that last date. The read-only `InstallmentPlan` Service gives the **next due date** — the first payment date whose running total (number × installment) is more than what's been paid, counted across all schedule versions — and the **amount due** on it: what's needed to catch up to that date, capped at what remains (if every date has passed, everything left is due on the last one). Missed installments stay due (unlike chores, D-042). The debt's task follows the next due date and amount and is completed when settled; Payments Due and Overview list installment debts by their next date ("payment 2 of 6"); Record payment is pre-filled with the amount due now. Changing a plan: not started yet → schedule edited in place; running with the same pattern → only its end date moves; a new pattern → old version ends yesterday and a new one starts today (D-013), with the end chosen so the total number of dates stays right. Switching back to one payment removes the debt's schedules (`RemoveSchedules`): a debt's history is its payments, not schedule logs. Simplification: past dates are always counted at the current installment amount.
- **Reason:** Users think in "₱500 a month", not end dates; computing from payments handles partial, extra and late payments without storing a row per installment.
- **Rejected:** The user choosing the end date; one stored row per installment; letting missed installments drop off.

### D-045 · Products: expense on purchase, "was it a mistake?" on delete, spending per type
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 6.1 (product inventory)
- **Decision:** Personal Care is one sidebar link with tabs (Products, Spending; Routines and Vitamins join later), like Finance. Products are saved by `CreateProduct` / `UpdateProduct`, which recompute `expires_on` (D-016; month ends don't overflow: Jan 31 + 1 month → Feb 28). "Record as an expense" creates an expense transaction with `source = product` (account chosen, category defaulting to "Personal Care") and keeps it in step on edit; unticking removes it; Finance shows it "From product" and it changes only through the product. **Deleting a product with an expense asks the user at that moment**: "Was this entry a mistake? Should the ₱650 go back to GCash?" — yes hides the expense with the product (restore brings both back); no keeps it as a normal, editable expense no longer tied to the product. "Expiring soon" = unopened or in-use products expiring within 14 days or already expired. Monthly spending is per **type** (skincare / makeup / vitamins) for the last 6 months, following DATABASE §3.5 and the roadmap where PRD §2.3 says "category"; a product counts in the month it was bought at the price entered, which is what was paid for that entry (2 × ₱650 = ₱1,300). Vitamin stock fields are stored now; the low-stock task comes with Prompt 6.3.
- **Reason:** Deleting usually means "wrong entry", but sometimes the money really was spent; asking at the moment avoids guessing.
- **Rejected:** Always refunding or always keeping the expense on delete; price × quantity; spending per free-text category.

### D-046 · Routines and conflict rules between ingredient groups
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 6.2; DATABASE §3.5; D-017, D-018, D-019; owner choice
- **Decision:** Conflict rules are between **ingredient groups (tags)**, as DATABASE §3.5 and D-018 define, not between single products as the playbook prompt says: "AHA — not with Retinoid in the same routine" covers every product whose ingredients match. A product joins a group when any of the group's keywords appears in its ingredient list (ignoring case); the links are rebuilt when a product's ingredients or a group's keywords change. Every user gets one AM ("Morning") and one PM ("Night") routine and six editable starter groups (AHA, BHA, Retinoid, Vitamin C, Niacinamide, Benzoyl peroxide) on registration, backfilled for existing users; no ready-made rules. Routine steps use the user's own **skincare or makeup** products (vitamins get their own doses in 6.3); each step has its own schedule (daily by default, changed through the schedule Actions with versioning); removing a step is a soft delete that keeps its schedule and history. The read-only `ConflictChecker` reports a rule broken when, among the steps scheduled that day, one step's product has the first group and a **different** step's product the second (same routine = same AM/PM routine; same day = anywhere that day); one product containing both groups doesn't count on its own. Warnings show on **Today** (Personal Care section, now live with tick/skip) and, by the owner's choice, **right after saving a step**: the next 4 weeks are checked and the clash is listed with its weekdays and the user's note, without blocking the save.
- **Reason:** One rule per pair of ingredient groups instead of one per pair of products; rules stay the user's own notes, never advice (PRD §6).
- **Rejected:** Rules between single products; blocking a clashing save; ready-made rules; counting a single product that contains both groups.

### D-047 · Vitamin doses, stock from doses, low-stock reminder on crossing the level
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 6.3; DATABASE §3.2, §3.3, §3.5; D-019
- **Decision:** `vitamin_doses` as in DATABASE §3.5 (one row per dose time, units, meal note, soft deletes), each with its own schedule (daily by default; changed through the schedule Actions with versioning). `TakeVitaminDose` marks today's dose done / skipped / clears it in one transaction and keeps `units_left` in step: becoming done takes the dose's units off (never below 0), stopping being done (untick, or done → skipped) puts them back, skipping alone changes nothing, and untracked stock (`units_left` empty) is left alone. `RestockVitamin` adds tablets. The **low-stock reminder** ("Restock …", due today, `source = product`) is created — or the product's one task reopened — only when stock **crosses** from above the "remind me at" number to at/below it (from a dose, an untick, a restock or an edit of tablets left or the level); staying low creates nothing new, and going back above the level ticks an open reminder off. A vitamin added already at its level gets the reminder at once. Deleting the reminder is allowed (DATABASE §3.3); a new one only comes after a restock and a later drop. Personal Care gets a Vitamins tab; Today's Vitamins section is live (time order, tick/skip, tablets left).
- **Reason:** "A new one only after restock and a later drop" (DATABASE §3.3) falls out naturally from reacting to crossings, with the existing one-task-per-source rule.
- **Rejected:** A reminder on every dose while low; storing a "reminded" flag on the product; letting stock go negative.

### D-048 · School: active = where School opens; Today shows every non-archived semester
- **Date:** 2026-11-18 · **Source:** Owner choices for BUILD-PROMPTS Prompt 7.1; DATABASE §3.6; D-012
- **Decision:** One "School" sidebar link with tabs (Courses, Activities, Semesters) and a semester picker. Exactly one semester is **active** (the user's first becomes active by itself; setting another turns the rest off in one transaction); "active" only decides which semester School opens on. **Today → Classes shows classes from every semester that isn't archived** (owner's choice), on the days their schedule falls on, in time order, with the current class marked "Now"; archiving hides a semester's classes and turns "active" off, and an archived semester can't be made active. A class time is one session with its own weekly schedule over the semester's dates; changing its days goes through UpdateSchedule (versioned), and changing the semester's dates moves its class schedules as far as the past allows (a schedule that hasn't started moves completely; a running one only gets its new end date, not before yesterday). Each activity creates one task titled "Quiz: Chapter 3 quiz (CS 101)", due with it; edits (and course renames) update the task, the done state lives on the task, and the task can't be deleted directly (D-012) — deleting the activity removes it. Deleting a course or semester removes its class times, their schedules, activities and their tasks (polymorphic cleanup, DATABASE §1.5). No attendance in the MVP.
- **Reason:** Short summer or bridging terms run alongside the main one; archiving is the one clear way to hide a term.
- **Rejected:** Only the active semester on Today; one page per course; soft-deleting school records.

### D-049 · Wants: safe link fetch, pasted-description fallback, bought → expense
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 8.1; DATABASE §3.7; PRD §2.5; D-045
- **Decision:** A "Wants" sidebar link with Wanted / Bought / Dropped tabs. Pasting a link runs the read-only `LinkPreview` Service right away (so `fetch_status` is `fetched`, `failed` or `manual`; `pending` stays unused): Open Graph title / price / image (`<title>` as fallback), the shop from the domain (Shopee, Lazada… or the domain). It **never throws**: blocked pages, timeouts, odd HTML give "failed" and a friendly message, and manual entry always works. Limits: 5-second timeout, 1 MB read, at most 3 redirects followed by hand. **SSRF-safe**: only http(s) on the default ports and no user:password; the host must resolve to public addresses only (no private, loopback, link-local or reserved ranges), checked again on every redirect, and the request is pinned to the checked IP (`CURLOPT_RESOLVE`) so DNS can't change in between; DNS sits behind a `HostResolver` interface so tests fake it. Only `https` images are kept, shown with `referrerpolicy="no-referrer"`. Pasting the product description fills an empty title (first line) and price (first "₱…"/"PHP …" amount). Marking bought can record the price as an expense from a chosen account (`source = want`, "From want" in Finance, changed only through the want, kept in step on edits); putting a bought want back on the list removes that expense (the money returns); a bought want can't be dropped directly. Deleting a bought want asks the same "was it a mistake?" question as products (D-045).
- **Reason:** Shops often block scrapers, so the fetch is a convenience, never a requirement; fetching user-supplied URLs from the server is a classic SSRF risk.
- **Rejected:** Fetching in a background job; trusting DNS between the check and the request; storing image files; following redirects automatically.

### D-050 · Safe-to-spend until the next payday
- **Date:** 2026-11-18 · **Source:** Owner choice for BUILD-PROMPTS Prompt 8.2; D-008; ARCHITECTURE §7
- **Decision:** The read-only `SafeToSpend` Service (not a `FinanceService`, D-031) computes in PHP: **total balance − what I owe that falls due before the chosen date − the safety buffer** (no scheduled expenses, D-008). "Before" is strict: a debt due on the date itself doesn't count. One-off `i_owe` debts count what remains if due (or overdue) before the date; installment debts count the installments falling before it minus what's paid, capped at what remains. Debts owed to me and debts with no due date aren't subtracted. The result can be negative (you'd be short). The date defaults to the user's **next payday** (owner's choice): new `users.paydays` (JSON days of the month, up to 4, set in Settings → Preferences, e.g. "15, 30"; 29–31 fall on the last day of shorter months; "next" = after the user's today); with no paydays it's the end of the month. The Wants page shows the figure with an expandable breakdown, a date picker, and a "Fits" / "₱… over" badge on each want.
- **Reason:** Most students and young professionals here budget payday to payday.
- **Rejected:** End of month or 30 days as the default; counting debts due on the payday itself; letting the AI do any of this maths.

### D-051 · The want advisor: PHP figures, AI words, rules fallback
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 8.3; ARCHITECTURE §7; D-020, D-026–D-029
- **Decision:** `AnalyzeWant` builds the inputs in PHP (`WantAdvisorInputs`: price, safe-to-spend and what's left after buying, each as centavos **and** display text; this month's spend in the want's category; the `IngredientCheck` for skincare/makeup). Debts appear only as one total; no names, contacts or account details are sent. The AI (`AiClient` interface, `GeminiClient` bound in `AppServiceProvider`, key only in `.env` as `GEMINI_API_KEY`, sent in a header) returns `{verdict, reasons}`; the reply is checked (known verdict, 2–3 non-empty reasons). An AI answer is cached in `want_analyses` by the SHA-256 of the inputs; the same inputs reuse it with no call. With no key, no calls left, or a failed/odd reply, `RulesVerdict` answers (fits → buy now; too dear or a conflict → wait; already own the group → skip). Every real call (verdict or label scan, success or failure) is one `ai_requests` row, no content stored; 10 per user per local day. `IngredientCheck` reports the user's own conflict rules against products still on the shelf, and groups they already own. Label scan (`ScanIngredientLabel`, shared `ScansIngredientLabels` trait + `<x-ingredient-label-scan />`) on both the product and want forms: JPG/PNG/WebP up to 5 MB, read into the box for review, the upload deleted right after. The want form shows the verdict, who explained it, and a notice of what Gemini sees and the checks left today.
- **Reason:** The AI only explains numbers PHP got right; the feature still works without the AI.
- **Rejected:** Letting the AI compute amounts; caching rules answers as if from the AI; storing label photos or AI replies in `ai_requests`.

### D-052 · Installable app: "Sy" icon, network-first service worker, bottom navigation
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 9.1; ARCHITECTURE §8; owner's choice of icon
- **Decision:** Icon = white "Sy" on near-black (owner's "Sy" word play), source `resources/icons/synop.svg`, PNGs in `public/icons` (192, 512, maskable 512 with a safe margin, favicon 32) plus `public/apple-touch-icon.png` and `public/favicon.svg`; the sidebar/auth logo is the same mark. `public/manifest.webmanifest`: standalone, start at `/today`, theme `#171717`; iOS meta tags in `partials/head`. `public/sw.js` (registered from `resources/js/app.js`): pages always from the network with `offline.html` as the fallback; hashed `/build/`, `/icons/`, `/fonts/` files cache-first; Livewire requests and data are never cached; old caches dropped by version. An install hint sits at the top of app pages: Android/Chrome gets an Install button (`beforeinstallprompt`), iPhone Safari the Share → Add to Home Screen steps; hidden when installed or dismissed (per-device `localStorage`). Phones get a 6-item bottom bar (Today, Tasks, Money, Wants, Care, School; 65×56 px targets); the sidebar stays on large screens.
- **Reason:** Installable with no app store (PRD §6), honest about being online-only, one-thumb navigation.
- **Rejected:** Caching pages or data offline (stale private data, no offline editing in the MVP); a "More" tab hiding Wants.
- **Testing on a phone:** install needs HTTPS (or localhost). Run the app behind an HTTPS tunnel or deploy it, open it in Chrome on Android → "Install app" (or the hint's button); on iPhone open it in Safari → Share → Add to Home Screen. It should open full screen on Today with the "Sy" icon; turning on airplane mode and opening a page shows "You're offline".
- **Note:** D-080 replaces the six-button bar with five buttons and a "More" sheet.

### D-053 · Morning summary by web push
- **Date:** 2026-11-18 · **Source:** BUILD-PROMPTS Prompt 9.2; PRD §8 (web push, not email); ARCHITECTURE §8
- **Decision:** `laravel-notification-channels/webpush` (its `push_subscriptions` table as shipped, `HasPushSubscriptions` on `User`; VAPID keys only in `.env`). `synop:morning-summaries` runs every five minutes (`routes/console.php`) and calls the `SendMorningSummaries` Action: a user gets one when their `morning_summary_time` has passed **in their own timezone**, at most 3 hours late, once per local day (`users.morning_summary_sent_on`, marked before sending so a failure isn't retried all morning), on every subscribed device. The text comes from the read-only `MorningSummary` Service: counts only (tasks, classes with the first start time, routine steps, vitamins, payments due soon), no names or amounts; tapping opens Today. The Today data is read with the user set on the auth guard for that moment (user-owned models fail closed) and cleared after. Settings → Notifications: turn on for this device (browser permission, then the subscription goes to `SavePushSubscription`), turn off here, send a test, morning summary on/off and time. **Endpoints are allow-listed** to the real push services (`fcm.googleapis.com`, `updates.push.services.mozilla.com`, `web.push.apple.com`, `*.push.apple.com`, `*.notify.windows.com`; https, no port or credentials) because the server sends requests to them. A browser's endpoint belongs to whoever subscribed last in it. Moving the time later today lets today's summary still come.
- **Reason:** Free, works on installed apps on Android and iPhone (iOS 16.4+), and the server never calls arbitrary addresses.
- **Rejected:** Email (PRD chose push); amounts or contact names in the push; sending a missed summary in the evening.
- **Setup:** run `php artisan webpush:vapid` once (it writes `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` to `.env`), set `VAPID_SUBJECT` to the site URL or a `mailto:`, and run the scheduler (`php artisan schedule:work` locally, a cron entry for `schedule:run` in production).

### D-054 · Security audit fixes
- **Date:** 2026-11-19 · **Source:** BUILD-PROMPTS Prompt 10.1 (stop gate); owner approved fixing findings 1–8 ("you decide for all")
- **Audit result:** no high-severity issues. Confirmed: every user-owned model has `BelongsToUser`, a Policy and isolation tests; every app route needs login and a verified email; all 15 foreign-id rules filter by `user_id`; every record-id Livewire property is `#[Locked]`; no unescaped user text and only integers inside JS attributes; no CSRF exemptions; `user_id` never fillable; `.env` never committed and API/VAPID secrets stay server-side; push endpoints allow-listed. `ingredient_tag_product` has no `user_id` by design and is only written from user-scoped lists.
- **Fixes:**
  1. `LinkPreview::isPublic` also blocks special-use ranges PHP doesn't flag: `100.64.0.0/10` (carrier NAT; cloud metadata at `100.100.100.200`), `192.0.0.0/24`, test nets, `198.18.0.0/15`, multicast, and IPv6 forms carrying IPv4 (`64:ff9b::/96`, `64:ff9b:1::/48`, `2002::/16`, `2001::/32`), `100::/64`, `ff00::/8`.
  2. Link reads on the Wants page: 20 a minute per user (`FetchWantLink`); past that the link is kept and the details typed.
  3. Sign-up: 10 new accounts an hour per network address (`CreateNewUser`); failed attempts don't count.
  4. Password confirmation: 5 wrong tries a minute per user (`ConfirmUserPassword` via `Fortify::confirmPasswordsUsing`).
  5. AI calls are reserved before they're made under a per-user cache lock (`ReserveAiCall`), so simultaneous calls can't pass 10 a day; a crashed call still counts.
  6. "Send a test" push: 3 every 10 minutes per user.
  7. `SecurityHeaders` middleware on the web group: `X-Frame-Options: DENY`, CSP `frame-ancestors 'none'; base-uri 'self'; object-src 'none'`, `nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, a Permissions-Policy, and HSTS on HTTPS requests. A full script CSP was left out: Livewire/Alpine need `unsafe-eval` without their CSP builds.
  8. The verdict prompt marks the product fields as untrusted page text; title and shop are cut to 120/60 characters.
- **Before going live (not code):** `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, HTTPS only. Want images load from shop servers (they see the viewer's IP; `no-referrer` is set).

### D-055 · Project subagents
- **Date:** 2026-11-19 · **Source:** BUILD-PROMPTS Prompt 11.1
- **Decision:** Four agents in `.claude/agents/`: `code-reviewer` (read-only; CLAUDE.md rules on a diff), `test-writer` (Pest tests incl. isolation; may run tests, never changes app code), `security-auditor` (read-only; the D-054 checklist on changed files), `docs-keeper` (ROADMAP, DECISIONS, DATABASE only). Each has only the tools it needs; Bash in the read-only agents is limited to reading git and routes by their instructions.
- **Reason:** Repeatable checks that follow this project's rules without re-explaining them.

### D-056 · Trust a local tunnel's forwarded headers
- **Date:** 2026-11-28 · **Source:** Owner, testing the PWA on a phone
- **Decision:** `bootstrap/app.php` trusts `X-Forwarded-*` headers only from `127.0.0.1` / `::1`. A tunnel on the same computer (`cloudflared tunnel --url http://localhost:8000` or ngrok) then gets https links and assets. Phone testing uses built assets (`npm run build` + `php artisan serve` + `php artisan queue:work`), not the Vite dev server, which the phone can't reach.
- **Reason:** Installing and push need https; without this, Laravel builds `http://` links that the phone blocks on an https page.
- **Rejected:** Trusting all proxies (`*`): anyone could fake the host and scheme.
- **Note:** D-057 narrows this: `X-Forwarded-Host` is no longer trusted.

### D-057 · Never trust X-Forwarded-Host from the tunnel
- **Date:** 2026-11-28 · **Source:** security-auditor (Phase 10 review); narrows D-056
- **Decision:** `trustProxies` from `127.0.0.1` / `::1` now trusts only `X-Forwarded-For` and `X-Forwarded-Proto`. The tunnel's real address arrives in the normal `Host` header (Cloudflare and ngrok route by it, so a visitor can't change it).
- **Reason:** A visitor could send their own `X-Forwarded-Host` through the tunnel and get a real password-reset email whose link points to their own site (account takeover).
- **Rejected:** An allow-list of the tunnel domain (anyone can get a free `*.trycloudflare.com` address, and Laravel's `TrustHosts` is off in the local environment anyway); always building links from `APP_URL` (reset and verify links in emails would then point at localhost during phone testing).
- **Note:** If links on the phone ever show localhost, the tunnel isn't passing the real `Host`. Then switch to an exact `TUNNEL_HOST` in `.env`.

### D-058 · Companion themes: six original companions set the palette
- **Date:** 2026-11-28 · **Source:** Owner choices for Phase 10 (UI redesign, approved design preview)
- **Decision:** Each user picks one of 6 **original** companions: black cat, floppy-ear dog, bunny, frog, forest spirit (an original seedling sprite) and little ghost. No Totoro or other copyrighted characters. The companion sets the app's palette (ink / paper / accent):

  | Companion | Ink | Paper | Accent |
  |---|---|---|---|
  | cat | `#1B1A33` | `#FFFFFF` | `#F9B98A` |
  | dog | `#3A2A22` | `#FFF8EE` | `#F2B84B` |
  | bunny | `#3B2340` | `#FFF4F7` | `#F4A6C0` |
  | frog | `#1F3A2B` | `#F7FBEF` | `#B6E07A` |
  | spirit | `#2E3436` | `#F5F7F2` | `#8FC79A` |
  | ghost | `#172447` | `#FFFFFF` | `#9CC7F4` |

  One source of truth: `App\Enums\Companion::palette()`. The layout writes `--c-ink`, `--c-paper` and `--c-accent` on `<html data-companion="…">`; `app.css` works out everything else from those three (surface, card, line, muted, accent-soft, the tinted zinc scale and Flux's accent). The accent is only used for fills, because it's too light for small text on white. Dark mode uses a background made from the ink colour and the same accent. The look is the same in a normal browser (desktop and phone) as in the installed PWA. Guests (login, landing page, offline page) see the cat.
- **Reason:** A friendly character makes the app feel personal, and one small palette per companion keeps every screen consistent.
- **Rejected:** Totoro or other well-known characters (copyright).

### D-059 · Nunito font and a working Appearance setting
- **Date:** 2026-11-28 · **Source:** Phase 10, step 1
- **Decision:** The starter kit's font is replaced by **Nunito** (rounder, matches the soft shapes). The hardcoded `dark` class on `<html>` is removed, so Settings → Appearance (Light / Dark / System) really works. The service worker cache is bumped to `synop-v3`, so installed phones get the new offline page.
- **Reason:** The app was always dark no matter what the user chose; the font should match the new look.
- **Rejected:** Keeping the app dark-only.

### D-060 · Companion setup after sign-up (`EnsureOnboarded`)
- **Date:** 2026-11-28 · **Source:** Phase 10, step 3; owner choice; Phase 10 review fix
- **Decision:** After sign-up, the `EnsureOnboarded` middleware (alias `onboarded`) sends anyone with `users.onboarded_at` = null to `/welcome/companion` (meet → pick with a live preview → name). It sits only on the app routes; setup, settings, logout, email verification and password confirmation are never blocked. **Skip** = cat with no name. Skip does nothing once setup is done, so an old open tab can't undo a pick. Existing accounts (null after the migration) see the setup once on their next visit; the owner chose this on purpose, so no backfill. The companion can be changed later in Settings → Companion.
- **Reason:** Picking a companion is the first thing that makes the app feel like yours; blocking settings or logout would trap people.
- **Rejected:** Backfilling `onboarded_at` for existing accounts; putting the middleware on every route (setup would loop).

### D-061 · Companion name and safe storage of the choice
- **Date:** 2026-11-28 · **Source:** Phase 10, step 3; Phase 10 review fixes; CLAUDE.md rule 14
- **Decision:** The companion name is optional, at most 30 characters, trimmed; blank is stored as null and the companion's suggested name shows instead (Mochi, Biscuit, Puff, Pickle, Moss, Boo). Control and invisible characters are refused (the zero-width joiner is allowed, for emoji). The name is only shown to its owner and always escaped. The companion is stored as `VARCHAR(20)` with the backed enum `App\Enums\Companion`, but read through a **model accessor** instead of a plain enum cast, so an unknown stored value falls back to the cat instead of crashing every page.
- **Reason:** The companion is read on every page (palette), so a bad value must never break the app; invisible characters could hide a misleading name.
- **Rejected:** A plain enum cast (an unknown value throws an error).

### D-062 · Companion moods and reactions
- **Date:** 2026-11-28 · **Source:** Phase 10, step 4; Phase 10 review fix; CLAUDE.md rules 4 and 9
- **Decision:** The companion is **sleepy** from 22:00 to 05:59 in the user's timezone (`App\Services\CompanionMood`). It's **happy** when any task is ticked, and **cheers** when that tick or skip finishes Today's list. Today's counts come from `TaskList::todayCounts()`, shared by the Today header and the cheer; a tick counts once and passes the numbers to the header. These are UI events only (`companion-react` in the browser); the Actions are unchanged. Small decorative companions (empty states) don't react.
- **Reason:** A small reward for finishing things, without mixing UI into business logic.
- **Rejected:** Counting Today twice per tick.

### D-063 · Shared card / chip / pill pattern
- **Date:** 2026-11-28 · **Source:** Phase 10, step 5
- **Decision:** `resources/css/companion.css` holds the shared pieces: `ink-card` (outlined rounded card), `ink-chip` (small pill for counts and tags) and `ink-tabs` (round pill tabs). `<x-empty-state>` shows the companion in a paper-coloured circle so it stays visible on dark cards. Flux buttons and badges are pills and dialogs are rounded. Flux styles that can't take classes are overridden with plain CSS: the sidebar's only inside the ink shell, and buttons, badges, dialogs and the settings menu everywhere. Every module uses this pattern with semantic colours.
- **Reason:** One set of building blocks keeps all six modules looking the same and makes later screens quicker to build.

### D-064 · Tasks page: quick-add chips, grouped lists, ticked tasks stay on the Today tab
- **Date:** 2026-11-28 · **Source:** Phase 11 (Tasks UX); owner choices
- **Decision:** Under the quick-add box, a row of chips sets the due date (**Today · Tomorrow · Date · No date**, `App\Enums\DuePreset`), plus a **High priority** toggle (on phones only the flag shows, so the row fits on one line). The chip picked when a tab opens is Today on Today, Tomorrow on Upcoming and No date elsewhere (`TaskFilter::quickAddDefault()`); the toast names the tab the task landed in (`TaskFilter::forDueOn()`). The edit window gets the same shortcuts (Today, Tomorrow, Next week, Clear), Mon–Sun pills for weekly repeats (Flux `pills` variant) and a link back to the debt, activity or product that made the task. Upcoming and Done are split under headings by `App\Support\TaskGroups` (Upcoming: Tomorrow / Next 7 days / Later / Paused; Done: Today / Yesterday / Earlier this week / Older, by when it was ticked in the user's timezone, weeks from Monday). The Today tab keeps one-off tasks ticked today, crossed out and listed last, until tomorrow, like the Today page (D-038); tab counts still count open tasks only.
- **Reason:** On Upcoming, a quick-added task used to go to No date and seemed to vanish; long flat lists were hard to scan; the Today tab and the Today page behaved differently.
- **Replaces:** the quick-add part of D-037 (title only, due date from the tab), including its rejection of a date picker in the quick-add row.
- **Rejected:** Typing dates into the title ("tomorrow 3pm"), which is harder to get right and to explain.

### D-065 · Undo for ticks and skips; delete keeps a confirm
- **Date:** 2026-11-28 · **Source:** Phase 11 (Tasks UX); owner choice
- **Decision:** After a task is ticked or a repeating task is skipped (on the Tasks page or Today), a bar shows "Done: *title* · Undo" for 5 seconds (`<x-undo-toast>`). Undo calls `TicksTasks::undoTick()`, which reopens a one-off task (`ReopenTask`) or clears today's done/skip log of a repeating task (`UnmarkOccurrence`). It does nothing when there's nothing to undo, ignores debt tasks (a payment is undone on the Debts page), and another user's id is a 404. Delete stays a hard delete (DATABASE §1.4), now behind a styled "Delete this task?" window instead of the browser's popup. The bar is our own Alpine component because Flux's toast action button isn't documented in our version.
- **Reason:** A wrong tap is easy to fix without changing the database.
- **Rejected:** Soft-deleting tasks so delete can be undone (needs a migration, a clean-up job and a DATABASE.md change); re-creating a deleted task on Undo (new id, and a repeating task's history would be lost).

### D-066 · Tests get 512 MB of memory
- **Date:** 2026-11-28 · **Source:** Phase 11; owner choice
- **Decision:** `phpunit.xml` sets `memory_limit` to 512M for test runs only. With about 1130 tests, the suite went just past PHP's default 128M and stopped at random places.
- **Reason:** Many tests render full pages, so memory builds up over the run; this leaves room for later phases.
- **Rejected:** Merging tests to squeeze under 128M (the next phase would hit the same limit).

### D-067 · Landing page is one calm centered screen
- **Date:** 2026-11-29 · **Source:** Phase 11; owner choice
- **Decision:** `welcome.blade.php` drops the ink-blob header and the four module cards. It now shows the app name and Log in (or Open Synop) at the top, then a small companion, the headline, one line ("Tasks, routines, money and school, in one calm place.") and Sign up / Log in, with a short privacy line at the bottom.
- **Reason:** The owner wanted the landing page simpler and minimalist.
- **Rejected:** Keeping the ink header with a slim module list; plain text with no companion.

### D-068 · Tasks on one screen; new tasks are added in a pop-up
- **Date:** 2026-11-29 · **Source:** Phase 11; owner choices
- **Decision:** The Tasks page drops its five tabs and the quick-add box. One screen shows Overdue, Today, Upcoming (with Tomorrow / Next 7 days / Later / Paused) and No date, and hides empty sections. Completed tasks are folded at the bottom and load only when opened. A round + button (above the phone's bottom nav) and an "Add task" button on desktop open the "New task" window. It's the same form as Edit: Title, Notes, When chips (Today, Tomorrow, Next week, Date, No date), Time, Priority chips (Low, Normal, High) and Repeat. Saving a new task goes through the new `AddTask` Action, which creates the task and its repeat in one transaction (rule 12), so a bad repeat adds nothing. On phones the Undo bar sits above the + button. Old `?filter=` links still open the page and are ignored.
- **Reason:** The owner wanted everything on one screen, and adding with every option in view instead of small chips under a text box.
- **Rejected:** Done always open (makes the screen long); Done on a separate screen; leaving Repeat for Edit only; keeping a title box that opens the pop-up.

### D-069 · Finance UX: Record window, This month, transactions by day, styled confirms
- **Date:** 2026-11-29 · **Source:** Phase 12; owner choices
- **Decision:** Recording money moves out of the Transactions tab into one shared window (`finance.record-transaction`), opened from a round + button on every Finance page (same spot as Tasks). Type is three big buttons; the amount is large; category (most used first), account (with its balance) and date (Today, Yesterday, Date) are chips. The account used last is remembered in the session and checked against the user's own accounts. Edit and delete go through the same window; delete uses a styled confirm. `MonthSummary` sums income and expense for the user's month and the top 3 expense categories in SQL; the Overview shows it as "This month" plus the last 5 transactions. The Transactions tab groups each page by day with that day's net (`TransactionGroups`; transfers count only when one account is picked), has a ‹ month › switcher with in/out totals, and puts Account / Type / Category in a Filter window with a count and Clear. Every `wire:confirm` in Finance became a styled window. Debts gets All / Owed to me / I owe chips (`?who=`), hiding contacts with no matching debts.
- **Reason:** The owner wanted recording to be quick, the Overview to answer "how's this month?", and a calmer list.
- **Rejected:** A separate Record page; keeping the four filter dropdowns on the page.

### D-070 · Fresh start: archive old records, start from the real amounts
- **Date:** 2026-11-29 · **Source:** Phase 12; owner choices
- **Decision:** "Start fresh" (Accounts tab and Overview footer) is a 3-step window: type what's really in each account (pre-filled with Synop's numbers), tick which unpaid debts carry on (all ticked by default), then confirm with an optional note. `StartFresh` creates a `finance_archives` row with a snapshot, stamps every current transaction (deleted ones too) and every settled or unticked debt with it, and sets each account's opening to the real amount. Archived rows are frozen (policies and bookkeeping skip them). Archived debts are hidden everywhere by a global scope (`Archivable`). Archived transactions leave balances and the Transactions tab, but still count as spending history. A kept debt carries on and can still be paid; it can also be corrected, but its archived principal and old payments stay as they were, so balances don't move. The Archive page (`/finance/archive`) lists fresh starts with balances before → after, the archived transactions by month (read-only) and the archived debts. Only the latest fresh start can be undone (`UndoFreshStart`). Openings go back as opening now − real + opening before, so anything recorded or adjusted since stays.
- **Reason:** After months of use, records drift from real life; the owner wanted a clean restart that keeps the old records for reference.
- **Rejected:** Keeping Synop's numbers or starting at zero (the owner chose typing real amounts); keeping or archiving all unpaid debts at once (the owner chose per-debt); no undo; locking a kept debt's amount and account (the plan's first idea). Correcting it is allowed because the archived money rows never change, so it's safe.
- **Update (2026-11-29, after review):** Owner choices: accounts never start below zero (Fresh start asks for ₱0 or more for an overspent account; Undo stops with a message if a hand-lowered opening would go negative), and archived debts lose their ticked tasks too (Undo brings them back). Fixes: a want bought again after a fresh start records a new current expense; Undo catches up on sources deleted, un-bought or edited while archived; debts of a contact deleted while archived stay hidden with that contact; the Overview's Recent list leaves archived rows out; same-day fresh starts order correctly; the archive links are "set null on delete" so deleting a user can't trip on them.

### D-071 · Finance polish: Start fresh at the top, Paid off card, clearer screens
- **Date:** 2026-11-29 · **Source:** Phase 12; owner choices
- **Decision:** The shared Finance header holds a **Start fresh** button and an **Archive** link on every Finance page, and renders the Start fresh window once (the Overview/Accounts footer links are gone). Debts: one row of All / Owed to me / I owe chips plus **Add debt**; "Add contact" moved into the debt form as "+ New person…", which opens the contact window and picks the new person. Open debts stay grouped by person, each row with a paid progress bar ("₱200.00 of ₱700.00 paid"), the amount left large beside Pay, and the due date as a chip (red when overdue). People with nothing open show in a small "All square" line, still tappable to edit. Paid-off debts get their own folded **Paid off** card at the bottom (`?paid=1`), following the direction chips and showing the date of the last payment; the "Show settled" switch is gone. Accounts show as cards with a type icon (`AccountType::icon()`). The Overview leads with a big Total balance, with Owed to me, I owe and Net under it.
- **Reason:** The owner wanted Start fresh easy to find, paid-off debts out of the way, and calmer, easier-to-read screens.
- **Rejected:** Start fresh only on the Overview; Paid off always open or as a separate tab.

### D-072 · Personal Care UX
- **Date:** 2026-11-29 · **Source:** Phase 13; owner choices
- **Decision:** Products show as cards with a type icon (`ProductType::icon()`), status chip, expiry chip (amber soon, red expired) and tablets left for vitamins. Type filters are chips; a round + button adds a product. Finished and discarded products move to a folded "Used up" card (`?used=1`), replacing the "Show finished & discarded" switch. The product form keeps type, brand, name, status (chips), price and quantity in view; dates, kind/ingredients/notes and the Finance expense are folded parts whose open state lives in the component (`$sections`), so a part with data opens on edit and a part with a validation error opens after a failed save. Routines show one routine at a time behind Morning / Night tabs (`?time=`, defaulting to Morning before 3 PM in the user's timezone) as numbered step cards. Vitamins get a tablets-left bar, full at 4× the reminder number and amber once low. Every `wire:confirm` in Care became a styled window: `askRemoveStep` / `askRemoveDose` / `askDeleteRule` set a `#[Locked]` id after a user-scoped lookup (404 for another user), and the existing remove/delete methods do the work. Spending shows this month big with a bar per type, and the last 6 months as bars with this month highlighted.
- **Reason:** The owner wanted Personal Care to feel as clear as Finance.
- **Rejected:** Morning and Night side by side (crowded on phones); a separate page for used-up products.

### D-073 · Dropdowns keep the native list, with Synop's field style
- **Date:** 2026-11-29 · **Source:** Phase 13; owner choice
- **Decision:** One CSS rule on `select[data-flux-select-native]` (app.css) styles every `<flux:select>`: rounded 1rem, 2px line border, card background, bold text, a grey chevron SVG, companion focus ring, red when invalid, muted placeholder, and option colours that stay readable on Windows and in dark mode. The opened list stays the phone's/browser's own, so it's accessible and works the same everywhere.
- **Reason:** The owner chose to restyle the field only.
- **Rejected:** Chips plus a custom pop-up list; a custom pop-up everywhere (more code, keyboard and screen-reader work for little gain).

### D-074 · Module sections as icon cards
- **Date:** 2026-11-29 · **Source:** Phase 13; owner choices
- **Decision:** Personal Care (5), Finance (4) and School (3) show their sections as one row of icon cards (`<x-section-cards>`) instead of a sideways-scrolling row of pills: every section is visible at once on a phone, and the open one is filled with the companion colour. Each tile is a link keeping `data-test="tab-{route}"` and `aria-current`; School links keep the semester shown. The Wants filter keeps its pills.
- **Reason:** The last pill ("Spending") was cut off on phones and easy to miss; the owner wanted cards.
- **Rejected:** Tiles with live counts (busier); Personal Care only.

### D-075 · Personal Care reminders by push, with Done and Snooze
- **Date:** 2026-11-29 · **Source:** Phase 14; owner choices
- **Decision:** `synop:care-reminders` runs every minute (`SendCareReminders`). It pushes a **vitamin dose** at its `dose_time` and a **routine** at its `remind_at` (when some of today's scheduled steps aren't done or skipped), each on days they're scheduled, from that time until an hour after, in the user's own timezone. Once a day, at the morning summary time or 09:00, a **running low / expiring** alert names the products. Each item is logged in `reminder_logs` before sending (once per item per local day). Pushes stay on screen (`requireInteraction`), vibrate, and replace themselves by tag. Doses and routines carry **Done** and **Snooze 10 min** buttons (Android; iPhone shows no buttons and tapping opens Today). The service worker POSTs their **relative, temporary signed links** (12 hours), so no login session is needed and the link works through the phone tunnel. Only `reminders/*` is CSRF-exempt; the signature protects it. `HandleReminder` marks today's dose taken (`TakeVitaminDose`, so tablets go down) or every undone step of today's routine (`MarkOccurrence`), or snoozes. It refuses another day's reminder or one already handled. Switches: per dose (`remind`), per routine (time or off), and per user (`care_reminders`, `care_alerts`) in Settings → Notifications. Unlike the morning summary's counts, reminders show **product names**, because a reminder without one is useless. Because they stay on the lock screen, they show no free text: no meal notes, and routines are always "Morning routine" / "Night routine", not the user's own names (owner's choice after the security audit). They never show money, contacts or accounts.
- **Reason:** The owner wanted to be reminded, like an alarm, when vitamins or routines are due.
- **Rejected:** A loud alarm sound (a web app can't ring one in the background; the phone's notification sound plays instead, and the UI says so); session-based action links (the service worker has no CSRF token, and the tunnel's host differs); reminders for every task (Personal Care only, as asked).
- **Setup:** VAPID keys as in D-053, and the scheduler running (`php artisan schedule:work` locally).

### D-076 · An alarm-clock time picker
- **Date:** 2026-11-29 · **Source:** Phase 14; owner choice
- **Decision:** `<x-time-picker wire:model="…">` (Alpine, `x-modelable`, value `HH:MM`). The field shows the time big; tapping opens a dialog with a large readout, hour, minute and AM/PM scroll-snap wheels (tap, scroll, or arrow keys on a focused wheel), quick picks, and Cancel / Set (plus Turn off when `clearable`). Used for vitamin dose times, routine reminders and the morning summary time.
- **Reason:** The owner wanted picking a time to feel like setting an alarm.
- **Rejected:** +/− steppers; the browser's own time input.

### D-077 · One design language for titles, choosers, fields and cards
- **Date:** 2026-11-29 · **Source:** Phase 15; owner choice (heavy titles everywhere)
- **Decision:**
  - **Fonts.** Nunito loads every weight the views use (400–900). Before this, 500 and 900 weren't loaded, so every Flux heading showed as regular and `font-black` looked like `font-extrabold`.
  - **Type roles.** Flux headings are 800 (page, card and pop-up titles, like Today), and Flux buttons and labels are 700. Card titles are `size="lg"`. List item titles are `font-bold`. Labels above lists are `ink-section` (a part of a page) or `ink-eyebrow` (a muted group label). Hero amounts are `text-4xl font-black`.
  - **Choosers** look one of two ways:
    - `ink-choice` chips for filters and multi-option picks
    - `ink-segmented` / `ink-segment` tracks for a choice of 2–3 options

    Flux segmented radios and pill checkboxes are restyled in CSS to match, every weekday picker is pills, and the Wants filter is chips. The chosen item is always the accent fill. Only colours fade, so nothing moves or resizes. The companion picker keeps its ring, because each tile shows its own colours.
  - **Fields.** Text inputs and textareas share the dropdown look (D-073), and every time field is the clock picker (D-076), styled like an input.
  - **Cards.**
    - Hand-copied card classes now use `ink-card` and `ink-chip`.
    - Panels inside forms are `ink-panel`.
    - Whole-card buttons use `ink-card-link`: an accent border on hover or focus, a small press on tap, and no lift.

  `tests/Feature/DesignConsistencyTest.php` guards against the old one-offs coming back. The Finance Overview's cards sit in two independent columns (summaries left, lists right) so none stretch to match a neighbour; "This month" uses the same section header as Recent / Accounts / Due soon; transaction source tags are a small neutral chip.
- **Reason:** The owner asked for cards, choosers and fonts to be consistent everywhere.
- **Rejected:** Regular-weight titles everywhere; Blade components for each chooser (the CSS utilities keep the existing markup, tests and `aria-*` state intact).
- **Note (2026-12-06, Phase 16):** In dark mode, typed text in inputs stayed ink-coloured: the light field rule's `:not()` chain outranked the dark rule. The dark rule now repeats that chain. Text areas were never affected. Found in the Passwords screenshots; the owner chose to fix it on the Phase 16 branch. Guarded in `DesignConsistencyTest`.

### D-078 · One icon size per role
- **Date:** 2026-12-06 · **Source:** Phase 15 follow-up; owner choices
- **Decision:**
  - **Choosers.** An icon inside `ink-choice`, `ink-segment` or a Flux segmented radio is always 16px and uses the `micro` variant, which is drawn for that size. `companion.css` pins the size, so a view can't drift. Before this they were mixed: 16px chips, 20px for the routine and appearance switches.
  - **Tappable cards.** The icon box at the start of a card is the new `ink-card-icon`: a 44px rounded accent-soft box with a 20px icon. It's used on product cards, account cards and passkey rows. Before this, account cards had a 48px box with a 24px icon.
  - **Section tiles** (Finance / Care / School tabs) keep a 20px icon on every screen width, instead of growing to 24px on desktop.
  - **Chosen look.** The companion picker now uses the accent fill like every other chooser, which replaces D-077's ring. The High priority chip stays red, because red means urgent.
  - **Product type picker** in the product form shows each type's icon, the same as the filter chips. The account type stays a dropdown.
  - **Left as they are:** larger illustration icons (the empty passkey state, the want image placeholder) aren't card icons.

  `tests/Feature/DesignConsistencyTest.php` checks that chooser icons are `micro`, that no view hand-copies a card icon box, and that section tiles have no breakpoint icon size.
- **Reason:** The owner saw icons of different sizes when picking options and opening cards from screen to screen.
- **Rejected:** 20px chooser icons (filter chips get chunky and wrap sooner on phones); a 48px card icon box (fewer cards fit on a phone); account type as icon chips (a bigger change, for later).

### D-079 · One page width for every module
- **Date:** 2026-12-06 · **Source:** Phase 15 follow-up; owner choice
- **Decision:** Today, Tasks, Finance, Care, School and Wants pages all use the new `ink-page` utility (centred, max 1024px, the width Today and the Finance Overview already had). Before this, Finance tabs were 768, 896 and 1024px wide and Tasks was 672px, so on a computer the title and section tiles jumped sideways when switching tabs. Settings keeps its own layout. `DesignConsistencyTest` fails if a page sets its own `mx-auto max-w-*xl` width.
- **Reason:** The owner saw the Finance header and tiles move between Overview and Accounts in the desktop web view.
- **Rejected:** One width per module (it still jumps between modules); keeping the widths and pinning only the header left (the content would still change width under it).

### D-080 · Phone bar: five buttons and a "More" sheet
- **Date:** 2026-12-06 · **Source:** Phase 16 part A; owner choice; replaces D-052's six-button bar
- **Decision:** The phone bottom bar has five buttons: Today, Tasks, Money, School and **More**. More opens a bottom sheet (Flux flyout modal `more-modules`) with tiles for Wants and Care, and later Journal and Passwords. Each tile shows once its route exists (`Route::has`). When one of those modules is open, More carries the accent pill, and the module's tile uses the accent fill. Tiles use `ink-card ink-card-link` and `ink-card-icon` (D-077, D-078). The desktop sidebar keeps a link for every module.
- **Reason:** Journal and Passwords would make eight buttons, too cramped for a thumb. The owner picked the four she uses most for the bar.
- **Rejected:** Eight buttons; one "Private" button only for the new modules. D-052 had rejected a "More" tab because it hid Wants; the owner now chooses it on purpose.

### D-081 · The vault: one master password, encrypted in the browser
- **Date:** 2026-12-06 · **Source:** Phase 16 part B; owner choices (master password, sync across devices, recovery code, 5-minute auto-lock)
- **Decision:**
  - **End-to-end.** The browser (`resources/js/vault/crypto.js`, WebCrypto, no new packages) makes a random 256-bit **vault key**. PBKDF2-SHA256 with 600,000 rounds and a random 16-byte salt turns the master password into a key that locks ("wraps") the vault key with AES-GCM. A 32-character **recovery code** (Crockford base32, 160 bits, shown once, with a download and copy button) wraps the same vault key separately. The server stores only the salts, the round count and the two wrapped keys (`vaults`, DATABASE §3.8). It never receives the password, the code or the key.
  - **Sync.** Any device signed in to the account downloads the wrapped key and opens it with the master password. Nothing is copied by hand.
  - **Items** (parts C and D) are one JSON object each, AES-256-GCM with a fresh 12-byte IV, stored as `v1.<iv>.<ciphertext>`. The kind (`vault-item`, `journal`) is bound as additional data, so one can't be passed off as the other. The `Ciphertext` and `Base64Bytes` rules check only the shape and size, since the server can't read inside.
  - **Unlocking.** A wrong password fails the AES-GCM check, so no password check is stored. Wrong tries slow down in the tab (1, 2, 4… up to 30 s). The 600,000 rounds are the real guard against guessing with a stolen database. The unlocked key is **non-extractable** (page code can use it but can't read it out) and lives only in a module variable in `resources/js/vault/store.js` (`$store.vault`), never in storage. It is forgotten on refresh, closing the tab or logout. It locks after 1, 5 (default) or 15 idle minutes, checked every 10 s and when the tab comes back. It survives `wire:navigate` page switches until then.
  - **Change password** re-wraps the same key after opening it with the current password or the recovery code; items and the recovery code are unchanged (5 changes a minute per user). **Delete vault** (lost both) needs the login password, with D-054's wrong-try limit.
  - **JS tests** run with Vitest (`npm test`, now part of `composer test`). `vp test` didn't load test files in this setup, so the script calls Vitest directly. Vitest comes with Vite+.
- **Reason:** The owner wants saved passwords and a locked journal that even someone with the server or a database backup can't read, opening on every device she uses.
- **Limit (honest):** like any web app's end-to-end encryption, this trusts the JavaScript the server sends. It protects against a stolen database, backups and anyone reading the server's data. It doesn't protect against a hacked server that sends changed code, or an XSS bug. So user text is only ever shown escaped (`x-text`, Blade `{{ }}`).
- **Rejected:** Encrypting with the app key on the server (anyone with the server and `.env` could read it); the login password as the vault password (a password reset would lose everything, and the server sees the login password); Argon2 (needs a WebAssembly package; PBKDF2 is built in); storing the key in `sessionStorage` (other code on the page could read it).

### D-082 · The Passwords page
- **Date:** 2026-12-06 · **Source:** Phase 16 part C; owner choices (link, notes, password maker, copy with clipboard clear)
- **Decision:**
  - **Where.** `/passwords` (`vault.index`): a sidebar link and a tile in the phone's More sheet (D-080). It always opens on the lock screen (`<x-vault-lock>`, shared with the Journal). Without a vault it points to Settings → Vault.
  - **What's stored.** One `vault_items` row per saved password: `{site, username, password, url, notes}` encrypted together in the browser (D-081). The server can't list names, so the page is drawn by Alpine (`resources/js/vault/passwords.js`). The Livewire methods (`items`, `saveNew`, `saveChanges`, `remove`) only move encrypted payloads and are `#[Renderless]`, so a server re-render never throws away the decrypted view. Validation problems come back as a message. Someone else's id gets a 404.
  - **Limits.** Name required. Limits: username 200, password 500, link 2,048, notes 5,000 characters; payload 20,000. At most 2,000 items per user, and 60 writes a minute (`VaultWriteLimit`, shared with the journal).
  - **Use.** Search and A–Z sort run in the browser on decrypted items. The link opens only if it's http(s) without a user name or password inside (`https://` is added when missing); `javascript:` and the like never open. The link field is a text field with a URL keyboard: the browser's own URL check refused "shopee.ph". **Password maker:** length 8–64; lower, upper, digits and symbols chips; without look-alike characters (l, I, O, 0, 1); one of each chosen group guaranteed. **Copy:** the clipboard is cleared after 30 s if it still holds that text. Where the browser won't let the page read the clipboard, it's cleared anyway. This is best effort: other apps or clipboard history can still keep it.
  - **Locking.** On lock (button, idle time, closing the tab) the decrypted list and the open form are wiped. Delete is a two-tap confirm, with no undo. Deleting the vault also deletes every saved password.
  - **"Passwords" text.** `lang/en.json` maps "Passwords" to itself. On Windows `__('Passwords')` otherwise loaded Laravel's `passwords.php` language file (an array) and crashed the page, because file names there aren't case-sensitive.
- **Checked end to end** in headless Chrome against a throwaway copy of the app on SQLite. The steps: log in, set up, refuse a wrong password, unlock, add with the maker, reload (locked), unlock, see the same password, search, auto-lock wipes, survive `wire:navigate`. The database held no site name, username, note, master password or generated password.
- **Rejected:** Searching on the server (it would need readable names); soft deletes or undo for secrets; letting the browser fill passwords into other sites (that needs a browser extension).

### D-083 · Hosting: an Oracle Cloud free server
- **Date:** 2026-12-06 · **Source:** Owner choice, to use Synop on her phone with the PC off
- **Decision:** Synop will run on an Oracle Cloud Always Free Arm server (1 core / 6 GB, Ubuntu 24.04). The stack is nginx + PHP-FPM 8.5 + MySQL; Let's Encrypt HTTPS on a free DuckDNS name; a cron line for the scheduler; a systemd queue worker; daily `mysqldump` backups. PHP-FPM runs as the `ubuntu` user so the owner, the site, the scheduler and the queue share one user (one person, one server, no permission juggling). The server deploys `main`. Step-by-step guide: [DEPLOY.md](DEPLOY.md).
- **Reason:** It's the only option that is free for good and still runs everything Synop needs (scheduler every minute, queue worker, MySQL, HTTPS for the vault and push).
- **Facts found:** the locked packages (Symfony 8) need **PHP 8.4.1+**, so Ubuntu's PHP 8.3 isn't enough; the guide installs 8.5 from the `ondrej/php` PPA, the same version as development. `php artisan route:cache` works with this app's routes.
- **Risks:** Oracle can reclaim idle free Arm servers (under 20% CPU, network and memory for 7 days on free accounts), and new free servers are sometimes "out of capacity". Mitigations: a 6 GB shape, an optional upgrade to Pay As You Go with a $1 budget alert, and backups.
- **Rejected:** Laravel Cloud (easiest, but $5/month after the first month); free PHP hosts like InfinityFree (no scheduler, queue or Composer); Render/Railway free tiers (apps sleep, no lasting free MySQL).

### D-084 · The Journal and its "Lock journal" switch
- **Date:** 2026-12-06 · **Source:** Phase 16 part D; owner choices (title, mood, several per day; Journal lockable, Passwords always locked)
- **Decision:**
  - **Where.** `/journal` (`journal.index`): a sidebar link and a tile in the phone's More sheet (D-080). One month at a time (arrows step back; no future months), entries grouped by day, newest first, several a day. An entry has a day (today or earlier), the text, an optional title and an optional mood (great, good, okay, low, bad: `App\Enums\Mood`, shown as a face).
  - **Switch off (default).** The journal opens like any page and works without a vault. Title and text are still scrambled at rest with Laravel's `encrypted` cast (the app key), so MySQL and backups never hold them as plain text. The server can read them; the AI never gets them (rule 16).
  - **Switch on** (Settings → Vault, needs a vault). Entries are encrypted in the browser with the vault key (D-081, kind `journal`); the server keeps only the day and the payload. The page opens behind the shared lock screen (`<x-vault-lock>`) and is drawn by Alpine (`resources/js/vault/journal.js`).
  - **Switching.** Each entry has its own `is_locked`. Flipping the switch first changes `vaults.journal_locked`; then the browser converts entries in batches (at most 100 entries and about 700 KB per request, because Livewire refuses requests over 1 MB). Each batch is one transaction and all or nothing: every id must be the user's and still on the other side. If the tab closes halfway, Settings shows how many are left and a **Continue** button. Until then the journal shows both kinds (old ones are opened with the vault key). Turning it off asks for a confirm first.
  - **Safety.** The server refuses plain text while the journal is locked and a payload while it's unlocked ("locked/unlocked on another device, reload"), so an old tab can't slip plain text in. Writes share the vault's 60-a-minute limit. Deleting the vault deletes locked entries and keeps unlocked ones.
- **Reason:** The owner wants a journal she can make as private as her passwords, without making it a chore to open when she doesn't need that.
- **Checked end to end** in headless Chrome on a throwaway SQLite copy: write two entries unlocked, set up the vault, lock the journal, reload (lock screen, nothing in the page), unlock, write one more, unlock the journal, read all three without a password. While locked the database rows held no readable title or text.
- **Rejected:** Converting everything in one request (breaks past ~1 MB, and a failure halfway would need an undo); a separate journal password (one master password, D-081); readable journal columns when unlocked (backups would hold diary text).
