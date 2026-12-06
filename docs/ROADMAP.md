# Synop — Roadmap

**Last updated:** 2026-12-06
**Sources:** [PRD.md](PRD.md), [DATABASE.md](DATABASE.md), [ARCHITECTURE.md](ARCHITECTURE.md). Build prompts: [BUILD-PROMPTS.md](BUILD-PROMPTS.md).

Tick items when they are finished **and tested**. Every phase that adds user-owned data ends with a passing cross-user isolation test for each new model.

---

## Phase 1 — Foundation (scaffold, auth, multi-user base)

**Planning docs**
- [x] PRD.md
- [x] DATABASE.md
- [x] ARCHITECTURE.md
- [x] ROADMAP.md and DECISIONS.md

**Scaffold**
- [x] Laravel app with the Livewire starter kit, MySQL and Pest
- [x] `APP_TIMEZONE=UTC`, Pint configured, `.env.example` complete, `.env` gitignored
- [x] Commands section of CLAUDE.md filled in
- [x] Register, log in and `php artisan test` all work

**Multi-user base**
- [x] `users` columns: `timezone` (Asia/Manila), `currency` (PHP), `safety_buffer_cents`, `payments_due_days` (7), `morning_summary_time`
- [x] Morph map registered with `Relation::enforceMorphMap()`
- [x] `BelongsToUser` trait: global scope (returns no rows when no one is logged in), auto-fills `user_id`
- [x] Reusable Pest isolation helper (user B can't list, view, edit, delete or link to A's records)
- [x] `Money` value object + `MoneyCast` + `money()` / `@money` helpers, with unit tests (parsing never uses floats)
- [x] User settings page (Settings → Preferences): timezone, currency, safety buffer, payments-due window

## Phase 2 — Tasks + Today view

- [x] `tasks` migration, model, factory, Policy (polymorphic `source`, unique per source)
- [x] Actions: create, update, complete, reopen, delete
- [x] Tasks page: quick-add, filters (today / upcoming / overdue / done), edit, complete checkbox
- [x] Today page as the home screen after login
- [x] Today sections as separate Livewire components: Tasks (live), Personal Care, Vitamins, Classes, Payments Due (empty states)
- [x] Isolation tests for tasks

## Phase 3 — Finance

- [x] `accounts` (cash / e-wallet / bank, opening balance, soft deletes)
- [x] `transaction_categories` + default set created on registration
- [x] `transactions` with types `income`, `expense`, `transfer`, `debt_in`, `debt_out` and the type rules from DATABASE §3.2
- [x] Account balance and total balance (transfers don't change the total), with tests
- [x] `contacts`
- [x] One-off `debts` in both directions; principal creates a `debt_in`/`debt_out` transaction when an account is set
- [x] `debt_payments`: each creates one transaction; overpayment rejected; settles at remaining = 0
- [x] A debt with a due date creates a linked task; settling the debt completes it; its task can't be deleted directly
- [x] Finance UI: overview (balance, owed to me, I owe, net), accounts, transactions with filters, debts grouped by contact
- [x] Today "Payments Due": due within `payments_due_days` plus overdue
- [x] Isolation tests for every Finance model

## Phase 4 — Schedule Engine

- [x] Design written to DECISIONS.md and approved (stop gate)
- [x] `schedule_rules` + `schedule_logs` migrations, models, Policies
- [x] `ScheduleEngine` (pure PHP), tests written first: daily, every N days, weekly, monthly (day 31 → last day), start/end dates, paused rules
- [x] `UpdateSchedule` Action: versioned rules (old rule ends yesterday, new one starts today)
- [x] Recurring tasks
- [x] Today view uses the engine; mark done / skip / un-tick writes `schedule_logs`
- [x] Installment debts: rule + `installment_cents`, next due date, the linked task's due date moves forward
- [x] Isolation tests for rules and logs

## Phase 5 — Personal Care

- [x] `products` (skincare / makeup / vitamin), status, `expires_on` = earlier of printed expiry and opened + PAO
- [x] "Expiring soon" list (≤ 14 days)
- [x] Ingredient list (pasted text)
- [x] `ingredient_tags` (+ starter tags on registration), pivot rebuilt when ingredients or keywords change
- [x] `conflict_rules` (same routine / same day)
- [x] One AM and one PM `routine` per user (created on registration), ordered `routine_steps`, each with a schedule
- [x] Conflict warnings in Today's routine
- [x] `vitamin_doses` with schedules; done decrements `units_left`
- [x] Low-stock task (a new one only after restock and a later drop)
- [x] Monthly spending per type; optional "record expense" transaction on purchase
- [x] Today: Personal Care and Vitamins sections live
- [x] Isolation tests for every Personal Care model

## Phase 6 — Education

- [x] `semesters` (one active per user, archive)
- [x] `courses`
- [x] `class_sessions`, each with a schedule rule (defaults to the semester dates)
- [x] `activities`; each creates and updates a linked task, which can't be deleted directly
- [x] Today: Classes section live; archived semesters hidden
- [x] Isolation tests for every Education model

## Phase 7 — Wants + AI

- [x] `wants`: link fetch (Open Graph, short timeout, SSRF-safe) with manual entry and pasted-description fallback
- [x] `SafeToSpend` service: balance − `i_owe` due before the chosen date (capped at remaining) − safety buffer, fully tested
- [x] Ingredient check: conflict-rule matches and duplicates of owned products
- [x] `AiClient` interface + Gemini implementation (API key in `.env` only)
- [x] `ai_requests`: 10 real calls per user per local day
- [x] Ingredient label scan (image sent once, never stored; the user reviews the text) for products and wants
- [x] Want verdict (buy now / wait / skip + 2–3 reasons), reply validated, cached in `want_analyses` by `inputs_hash`
- [x] Rules-based fallback when the AI fails or the limit is reached
- [x] In-app notice when AI is used
- [x] Marking a want bought can record an expense
- [x] AI mocked in tests; isolation tests for wants, analyses and AI requests

## Phase 8 — PWA + reminders

- [x] Web manifest, icons (192 / 512 / maskable), iOS meta tags
- [x] Service worker: static asset cache + offline fallback page
- [x] Install hint (Android prompt, iPhone Share → Add to Home Screen steps)
- [x] Bottom navigation on phones (Today, Tasks and later modules), tap targets of at least 44px (ARCHITECTURE §8). The sidebar stays on larger screens.
- [x] Web push package, VAPID keys, `push_subscriptions`, subscribe/unsubscribe in settings
- [x] Scheduled morning summary at each user's `morning_summary_time` in their own timezone
- [ ] Tested installing and receiving push on Android and iPhone (iOS 16.4+, installed app)

## Phase 9 — Security review

- [x] Audit (stop gate): cross-user access on every model, route and Livewire action; mass assignment; validation; XSS; CSRF; rate limits on auth and AI; secrets; SSRF in the link fetcher
- [x] Findings fixed after approval
- [x] Every user-owned model confirmed to have `BelongsToUser`, a Policy and an isolation test

## Phase 10 — Companion themes (UI redesign)

Done 2026-11-28 (D-058 to D-063).

- [x] Step 0: design preview approved (private preview page)
- [x] Step 1: theme foundation: `Companion` enum + palettes, new `users` columns, `data-companion` + CSS variables on `<html>`, dynamic `theme-color`, Nunito font, the Appearance setting works (no forced dark)
- [x] Step 2: `<x-companion>` (6 original SVG characters; moods idle / happy / cheer / sleepy; blink, breathe, bob, the ghost floats; all off under reduced motion; `companion-react` browser event) and `<x-ink-header>`
- [x] Step 3: companion setup after sign-up (meet → pick with a live preview → name; Skip = cat), `EnsureOnboarded` middleware on the app routes only, Settings → Companion
- [x] Step 4: ink shell (sidebar, phone bar, bottom nav with an accent pill), blob background on login/register, Today ink header "Good morning, {companion name}", reactions (happy on a tick, cheer when Today is done, sleepy 22:00–05:59 local), landing page and offline page restyled, starter-kit links removed
- [x] Step 5: every module (Tasks, Finance, Personal Care, School, Wants, Settings) in the card / chip / pill pattern with semantic colours; checked in light and dark at phone and desktop width
- [x] Review: code-reviewer + security-auditor run; fixes applied (D-057, D-060 to D-062)

Known leftovers: a few raw `zinc` classes remain in login, register and forgot-password, and two unused starter layouts are still in the code.

## Phase 11 — Tasks UX

Done 2026-11-28 (D-064 to D-066).

- [x] Lists: Upcoming and Done under headings; the Today tab keeps tasks ticked today, crossed out, until tomorrow
- [x] Faster adding: date chips (Today, Tomorrow, Date, No date) and a High priority toggle under quick-add; the default chip follows the tab
- [x] Editing: date shortcuts, Mon–Sun pills, a styled delete confirm, a link back to the debt / activity / product a task came from
- [x] Undo bar after ticking or skipping a task, on the Tasks page and Today
- [x] Checked in light and dark at phone and desktop width; code-reviewer run
- [x] One screen instead of tabs: Overdue, Today, Upcoming, No date, then Completed folded (D-068, 2026-11-29)
- [x] Adding in a pop-up from a round + button: When chips, time, priority chips and Repeat in one form shared with Edit (D-068)
- [x] Landing page simplified to one centered screen (D-067)

## Phase 12 — Finance UX + Fresh start

Done 2026-11-29 (D-069, D-070). Branch `feat/phase-12-finance-ux`.

- [x] Record window: round + button on every Finance page; Expense / Income / Transfer, big amount, category and account chips (with balances), Today / Yesterday / Date
- [x] Overview: This month (in, out, net, top 3 categories) and Recent 5
- [x] Transactions: grouped by day with each day's net, month switcher with in/out, filters behind one Filter button
- [x] Styled delete confirms for accounts, debts and payments; All / Owed to me / I owe chips on Debts
- [x] Fresh start: type real amounts, keep or archive each unpaid debt, Archive page, undo the latest
- [x] Polish (D-071): Start fresh + Archive at the top of every Finance page; Debts with progress bars, a due chip, an "All square" line and a folded Paid off card; accounts as cards; Overview balance hero
- [ ] Checked by the owner in a real browser (pop-ups, + button, fresh start steps)

## Phase 13 — Personal Care UX + dropdowns

Done 2026-11-29 (D-072, D-073). Branch `feat/phase-13-care-ux`.

- [x] Dropdowns: every select gets Synop's look (rounded, line border, card background, grey arrow, companion focus)
- [x] Products as cards (type icon, status and expiry chips, tablets left); type chips; folded Used up card; + button
- [x] Shorter product form: status chips; dates, details and Finance expense folded, opening when they hold data or an error
- [x] Routines as Morning / Night tabs with numbered step cards; vitamins tablets bar; styled confirms instead of browser popups
- [x] Spending: this month by type and the last 6 months as bars
- [x] Section cards instead of pill tabs in Personal Care, Finance and School (D-074)
- [ ] Checked by the owner in a real browser (especially the opened dropdown list on her phone)

## Phase 14 — Personal Care reminders

Done 2026-11-29 (D-075, D-076). Branch `feat/phase-14-care-reminders`.

- [x] Reminder pushes: vitamin doses at their time, Morning / Night routines at a set time, a daily running-low / expiring alert
- [x] Alarm style: stays on screen, vibrates; Done and Snooze 10 min buttons (Android) via signed links
- [x] Alarm-clock time picker for dose times, routine reminders and the morning summary time
- [x] Settings → Notifications: reminder and alert switches
- [ ] Checked by the owner on her phone. Needs `php artisan schedule:work` running locally (it already runs the morning summary)

## Phase 15 — One consistent look

Done 2026-11-29 (D-077). Branch `feat/phase-15-ui-consistency`.

- [x] Fonts: every weight loaded; heavy titles everywhere; one style per text role
- [x] Choosers: shared chips and segmented tracks; Flux segmented and weekday pills restyled to match
- [x] Fields: inputs and textareas match dropdowns; every time field is the clock picker
- [x] Cards: shared card, panel and tappable-card styles; no hover lift
- [x] Icons: one size per role: 16px in choosers, 20px in a 44px box on cards, fixed-size section tiles; companion picker uses the accent fill (D-078, 2026-12-06)
- [x] Page width: every module page is one width (`ink-page`), so headers and tiles don't jump between tabs on desktop (D-079, 2026-12-06)
- [ ] Checked by the owner in her browser (light and dark, phone and desktop)

## Phase 16 — Private: Journal + Passwords

Started 2026-12-06. Branch `feat/phase-16-private`. One master password opens both, end-to-end encrypted in the browser.

- [x] A. Phone bar: Today, Tasks, Money, School + a More sheet (Wants, Care, later Journal and Passwords) (D-080)
- [x] B. Vault core: master password, recovery code, Settings → Vault (set up, change, auto-lock, reset) (D-081)
- [x] C. Passwords page: items, search, copy with clipboard clear, password maker, auto-lock (D-082)
- [x] D. Journal: entries with title and mood, several per day, "Lock journal" switch (D-084)
- [ ] E. Code review + security audit
- [ ] Checked by the owner on her phone and computer (sync between devices, auto-lock, recovery code)

## Later (after MVP)

- [ ] Currency conversion when a user changes currency (exchange rate + convert every money column). Today changing currency only swaps the symbol (D-035).
- [ ] History / weekly summary: tasks done per day this week (other modules join as they are built). Requested 2026-11-18 (D-038).
- [ ] Restore screens for deleted transactions, debts, payments and contacts (the Restore Actions exist and are tested; D-041).
