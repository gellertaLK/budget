# Owner wishes (2026-12-30) – close-out

Plan: `docs/superpowers/plans/2026-12-30-penz-owner-wishes.md`. Deployed 2026-12-30 as `64bccbf` (pre-deploy dump `20261230T090245Z`).

Execution: subagent-driven; three tasks, each reviewed clean; final whole-branch review (opus) „with fixes” → one fix wave (F1 arrow clears page-bottom controls, F2 error toasts 5 s, F3 „Mindig így” on a textless item prefills „üres”), re-review: all addressed. Checks before deploy: 280 php tests, 48 js tests, types, lint green.

## Rulings made during execution

- T2 Step 7 browser check — the implementer may seed the local dev DB with an invented admin (throwaway password) and ~150 factory transactions; dev data only, never production — cost if wrong: a few junk rows in the local dev DB.
- work stays in the main checkout on branch owner-wishes, not a worktree — the docker compose app container mounts F:/myProjects/Penz only, as in plan 2 — cost if wrong: none beyond plan 2's practice.
- User model $attributes default notify_new_transactions=true, mirroring the DB default — an unrefreshed new model would otherwise read null in the settings prop — cost if wrong: none, value equals the column default.
- the nothing-new test uses Http::sequence() (empty, item, same item) instead of re-faking — a second Http::fake does not override the first stub — cost if wrong: none, same three-run scenario.
- the controller wrote the README lines itself (two sentences, docs only) instead of dispatching an implementer — the final whole-branch review covers them — cost if wrong: a wording fix.
- re-graded Minor 2 (error toasts also vanish after 1.5 s) to Important F2 — on a phone nothing pauses the toast, so „A bankkapcsolat indítása nem sikerült…” can be missed; success toasts keep 1.5 s, error toasts get 5 s, a deviation from the short design's flat 1.5 s since the owner only asked to shorten „Mentve” — cost if wrong: errors linger 3.5 s longer than the owner might like.
- re-graded the declined „Mindig így on a textless item prefills contains with an empty pattern” to Important F3 — the owner's CIB loan is exactly that item and the prefilled form cannot be saved as is; prefill operator „üres” (field any when the description is also empty, else partner) and pattern '' — cost if wrong: one prefill branch to revert.
- declined „hash-dedup re-inserts an item whose text the bank changed, so it is pushed again” stands — existing ingest behaviour outside this plan — cost if wrong: a rare duplicate item and push.
- declined „a manual budget:sync during the scheduled run can double-count” stands — operator action, rare — cost if wrong: one push with an inflated count.
- declined „a future file import committed mid-sync would be counted” stands for now — not built; the file-import plan must exclude imports from the notifier window or serialize with the sync — cost if wrong: a miscounted push once file import exists.
- declined „no TTL/urgency/tag, pushes stack” stands — matches the existing notifications, at most two a day — cost if wrong: two stacked pushes on an unread phone.
- declined „the admin's count includes the member's items and auto-hidden items” stands — the design counts what the recipient can see, and the admin sees those — cost if wrong: a slightly larger number for the admin.
- declined „if TransferDetector or Categorizer throws, no push for that run” stands — items stay in the list; a failing run is visible in the scheduler log — cost if wrong: one missed push.
- declined „possible flicker on Értesítések after the PATCH” — the fix wave's browser check looks at it; stands if cosmetic — cost if wrong: a cosmetic flicker.
- declined „visible_to_member_at timezone storage” stands — existing code outside the plan — cost if wrong: none new.

## Deferred minors

- [Task 1] form.tsx — trigger shows „mindkettő” via SelectValue; no defect, noted only.
- [Task 1] RuleAdminTest does not assert the stored amount band on an „üres” rule (categorizer test covers the band).
- [Task 1] admin/rules/index.tsx rule sentence built from nested template literals; a ruleSentence(rule) helper would be tidier.
- [Task 2] BackToTop sets state on every scroll event (React bails out on equal values; no throttle needed).
- [Task 2] the arrow mounts/unmounts without a fade.
- [Task 2] BackToTop has no render/click test (brief asked only for the pure helper test).
- [Task 3] the count query runs once per user (fine for two users).
- [Task 3] inactive-user exclusion is asserted only inside the combined off/inactive test.
- [Task 3] test_new_items_push_text_and_link builds the notification twice.
- [Task 3] if the command throws before the notifier, no push goes out (unspecified, acceptable).
- [Final] the „N értesítés az új tételekről” line also counts users without any push device (README says it counts pushes).
- [Final] no test where a sync brings only admin items and the member gets no push at all (covered indirectly by count 2 not 3 plus the ≥1 threshold).
- [Final] keyboard focus falls to <body> when the arrow unmounts after use.
- [Final] RuleController::prefill — a counterparty_key of '' with a non-empty name would prefill contains with '' (`??` does not catch ''); keys are null or non-empty in practice.

Resolved in the fix wave: the `app-sidebar-layout.tsx` import order.
