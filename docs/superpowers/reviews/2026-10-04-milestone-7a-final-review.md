# Milestone 7a — Final Review Record (2026-10-04)

Branch: `milestone-7a-checklist-degrees` (from `main` @ 8f7ff15). Spec:
`docs/superpowers/specs/2026-10-04-milestone-7a-checklist-degrees-design.md`.
Plan: `docs/superpowers/plans/2026-10-04-milestone-7a-checklist-degrees.md`.

Process: five tasks (Tasks 3 and 4 in one dispatch), each with a fresh
implementer and a task review (Tasks 1 and 2 on the most capable model);
Tasks 1 and 2 took one fix round each; one whole-branch review on the most
capable model, which rehearsed the five migrations end to end on
legacy-shaped data; one fix wave; one scoped re-review. Suite: 410 passed,
1 skipped (pre-existing) at the end.

## Whole-branch review verdict

"With fixes." No Critical and no Important finding. The reviewer's
migration rehearsal (old schema + old seeder + legacy rows → the five new
migrations → the new seeder → rollback) confirmed: legacy degree fields
copied into one row per instructor at the highest level; `degree` and
`equivalency` uploads, exemptions and renewals re-pointed per instructor
with counts unchanged; fallback item rows fully overwritten by the seeder;
attestation totals backfilled; every foreign key to `checklist_items` is
`restrictOnDelete`, so a missed row aborts rather than cascades; no stored
file touched.

Fixed in the fix wave (commit 49660e2): the degree checkbox came back ticked
after a validation error; the timetable (an item that depends on assignment)
was listed as "not applicable" and printed "لا ينطبق" on the Check List
before assignment (now absent from the list and printed ☐); per-level items
for degrees not held cluttered the "not applicable" list; defensive casts
and a clear exception in the re-point helper; an emptied student total now
resets to the generated value; docs (three data migrations, 21 items,
mysqldump step); tests for rule 4b per level, regenerate resetting an edited
total, the admin degree edit; the profile test payload's civil ID expiry is
now relative to today.

## Rulings made during execution (ledger)

- Task 1: the plan's migration test exercised a helper the migration never
  called; the copy was moved into `LegacyDegrees::copy()` (query builder
  only) which the migration calls, and the test exercises it against
  restored legacy columns. Hidden master/phd blocks use `exclude_unless`;
  save and row sync in one transaction.
- Task 2: retired items must be absent from the renewal mail; the bundle
  summary prints transcript lines for held levels only; the re-point
  helper inserts per-level items only when missing.
- Task 5: existing attestations are backfilled with `MAX(weekly count)`
  (an approximation accepted for the two test attestations in production).
- Fix wave: `assigned` items are "pending", never "not applicable" (spec §5
  amended).

## Declined to judge (whole-branch reviewer), with the executor's rulings

- A doctorate without a master's, and date ordering between degrees: the
  spec is silent; not enforced.
- Documents left on retired items are no longer visible on any page (by
  design; production has none).
- An old `equivalency` upload re-pointed to `equivalency_bachelor` for a
  Kuwaiti bachelor holder does not apply: edge case of the "highest level"
  mapping; harmless.
- Rule 4b audit rows written before the migration carry the old field
  names: no on-file sources exist in production.
- The re-point is irreversible; a backup restore is the real rollback.
- The form route uses `auth` without `verified`: blank form.

## Deferred minors (carry forward)

- The renewals page shows only the highest-degree label.
- Instructors migrated from a master's or doctorate have no bachelor row
  until they next edit their profile, which then requires it; a
  "profile incomplete" hint could help (7b).
- `highest_degree` is written twice per save; one `assignments()->exists()`
  query per resolver call for the `assigned` condition.
- The create-degrees migration's DDL and data copy are not atomic on MySQL;
  a pre-deploy count of `highest_degree` values and a dump cover it.
- The MAX-of-weekly-counts backfill can undercount when no single week
  covers every section (regenerate fixes it).
- **The college's undertaking form** that applicants now sign lists
  "موافقة جهة العمل الأصلية للانتداب", which the system no longer requires.
  The owner has been told; replacing the file is the only change needed.

## Deploy notes

- `./deploy/deploy.sh` runs five migrations (`2026_10_05_100000`–`100004`),
  three of which move data, then re-runs the seeder (21 items). Take a
  mysqldump first; the re-point cannot be reversed.
- Before deploying, a read-only `SELECT highest_degree, COUNT(*) FROM
  instructors GROUP BY 1` should show only bachelor/master/phd.
- Production effect: two instructors get one degree row each; their degree
  and equivalency uploads move to the highest level's items; the two
  attestations get a backfilled total; the two drafts keep working.
