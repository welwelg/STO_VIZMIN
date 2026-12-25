# STO VizMin: implementation prompts

One prompt per step, in build order. Each one points to [sto-vizmin-workflow.md](sto-vizmin-workflow.md) for the business rules, so when a rule changes, edit the workflow and not this file.

## How to use

1. Start a new Claude Code session for each prompt.
2. Copy the text inside the box and paste it.
3. Try the result yourself using the "Check it yourself" line.
4. If it is right, use the [commit prompt](#commit). Then go to the next one.

Do not skip ahead. Each step uses tables and rules from the step before it.

| Step                                             | Builds                                                    | Needs from you first                 |
| ------------------------------------------------ | --------------------------------------------------------- | ------------------------------------ |
| [0](#step-0-prepare-the-project)                 | Clean starting point, Pest                                | Stop the dev server                  |
| [1A](#phase-1a-roles-permissions-and-branches)   | Roles page, permissions, branch on users                  |                                      |
| [1B](#phase-1b-change-history)                   | Change history                                            |                                      |
| [2](#phase-2-master-data)                        | Plants, destinations, lines, truckers, statuses, products | Your real lists, if ready            |
| [3](#phase-3-stos-drs-and-items)                 | STO encoding                                              |                                      |
| [4A](#phase-4a-trips-and-allocations-rules)      | Trip, co-load and split rules                             | Answer: what decides a trip's month? |
| [4B](#phase-4b-containers-screen)                | Containers screen                                         |                                      |
| [5](#phase-5-dispatch-plan)                      | Dispatch plan                                             |                                      |
| [6A](#phase-6a-vessel-dates-and-statuses)        | Dates and automatic statuses                              |                                      |
| [6B](#phase-6b-branch-arrivals-and-live-updates) | Branch screen, live updates                               |                                      |
| [7A](#phase-7a-sap-upload-and-matching)          | SAP file reading and matching                             | A real SAP Excel file                |
| [7B](#phase-7b-sap-preview-and-confirm)          | SAP preview and confirm                                   |                                      |
| [8A](#phase-8a-dashboard)                        | Monthly dashboard                                         | December 2026 Excel totals           |
| [8B](#phase-8b-full-table-and-export)            | 35-column table and export                                |                                      |
| [9A](#phase-9a-move-the-old-data)                | Import of old Excel data                                  | The old monthly Excel files          |
| [9B](#phase-9b-go-live-check)                    | Go-live check                                             | A server to install on               |

## Rules for every prompt

Every prompt below tells Claude to read this section, so you do not need to paste it.

**Before building**

- Read the workflow sections named in the prompt. The workflow wins over older code.
- Look at the existing code first and follow its patterns. User management is the example to copy: `app/Http/Controllers/Admin/UserController.php`, `resources/js/pages/admin/users/index.tsx` and `tests/Feature/Admin/UserManagementTest.php`.
- For anything in workflow section 11, use the assumption written there and mention it at the end. Ask only when a missing answer would change the database or a business rule.

**While building**

- Check permissions on the server with policies or middleware. Hiding a button is not protection.
- Form Requests for validation, Action classes for business rules, short controllers.
- Save related changes in one database transaction. From phase 1B on, every change is written to the change history.
- Plain working screens with the existing components. They must work on a phone and in dark mode.
- Build only this step. Do not start the next one.

**Project notes**

- Use npm, never pnpm. The shadcn command picks pnpm in this project: after using it, undo its changes to `package.json`, delete `pnpm-lock.yaml`, and make new components import `cn` from `@/lib/utils`.
- Set `LARAVEL_INSTALLER_DEFER_HOOKS=true` when running `composer require`. Otherwise a starter kit script can remove features and rebuild assets.
- Never run `migrate:fresh`, `migrate:refresh` or `db:wipe` on the MySQL database. Tests use in-memory SQLite.

**Before saying it is done**

- Write tests for the rules, including who is not allowed. Run the full test suite, PHPStan, Pint, `npm run check` and `npm run types:check`.
- Try the main flow in a browser, using a separate test database.
- Report what works, what was assumed and what was not checked. Do not commit until I ask.

## Step 0: prepare the project

Before pasting, stop the dev server with Ctrl + C.

```text
Read "Rules for every prompt" in docs/implementation-prompts.md, then prepare the project.

1. Show me what is not committed yet. Commit it to feature/user-management in separate commits: user management, Laravel Boost, and docs. Do not push.
2. The dev server is stopped. Run npm ci to reset node_modules, then confirm the build works.
3. Switch the tests from PHPUnit to Pest, as listed in workflow section 9. Check which Pest version supports our Laravel and PHP versions. Keep every existing test and show that the number of tests before and after is the same.
4. The app timezone is UTC. Change it to Asia/Manila now, before there is real data, so dates and history show Philippine time.
```

**Check it yourself:** run `composer dev`, log in, and open the Users page.

## Phase 1A: roles, permissions and branches

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 6 and 9, then build phase 1A.

1. Permissions: replace the placeholders "manage users" and "manage roles" with the full list in section 6, including the admin-only ones. Keep the list in one place in the code. Seed the Planner, Monitoring, Branch and Viewer roles from the table. Admin has every permission. Running the seeder again must not undo changes the admin made to roles on screen.
2. Roles page: list, add, edit and delete roles, and tick their permissions, grouped so they are easy to read. Users cannot add new permissions. The Admin role cannot be deleted, renamed or lose permissions. Do not delete a role that still has users; say how many have it.
3. Branches: create the branches table with Cebu, Iloilo and Cagayan. Only the table and data now; its admin page is phase 2.
4. Users: add branch_id and is_active, and show both on the Users page. A user whose role has arrivals.update must have a branch. An inactive user cannot log in by password or passkey, and is logged out if already inside.
5. Access: protect the Users page with users.manage and the Roles page with roles.manage. A user without roles.manage must not be able to assign roles, or edit, deactivate or delete an admin.
6. At least one active admin must always remain. Check this on delete, deactivate, role change, and when users delete their own account in Settings.
7. Turn off public registration and remove its links and tests.

Done when: an admin can create a Planner role on screen and give a user two roles, and tests prove the user gets the permissions of both.
```

**Check it yourself:** create a role, give it to a test user, and log in as that user in a private window. Also confirm that `/register` no longer opens.

## Phase 1B: change history

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and "Change history" in workflow section 6, then build phase 1B.

1. Install spatie/laravel-activitylog, version 5. Read its documentation for that version first.
2. Record the user, their branch at that time, the time, the field, the old value and the new value. Make this reusable, because every later phase needs it.
3. Record changes to users, roles, the permissions of a role, and the roles of a user. Role and permission changes are not normal field changes, so confirm they are really recorded.
4. Never record passwords, tokens or two-factor secrets. For a password change, record only that it changed.
5. Build a read-only history page for activity.view, with filters for user, date and type of record. No route or button may edit or delete history, and the automatic cleanup must not be scheduled.

Done when: changing a user's role shows who did it, when, the old roles and the new roles.
```

**Check it yourself:** edit a user, then find that change on the history page.

## Phase 2: master data

If you have the real lists, paste them at the end of the prompt.

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 3, 5, 7 and 8, then build phase 2.

1. Create source plants, destinations, shipping lines, truckers, products, and the warehouse, pier and overall statuses. Add admin pages for these and for branches, protected by master_data.manage. Share the page code where they are the same instead of copying it.
2. Each destination belongs to one branch: ADSIA CEBU and PFC CEBU to Cebu, MDC CDO to Cagayan.
3. Source plants need a group for the dashboard: Kalawaan and Marilao, or toller (Pet Plant, TFAC, Innopack, IPIC). DM01 is assumed to be Kalawaan and NL01 Marilao.
4. Seed the statuses in the order in section 3. Give each a fixed code that the program uses, and a label the admin can change. The admin can add and reorder statuses, but cannot delete the built-in ones, because the date rules depend on them.
5. Records already in use are deactivated, not deleted. Inactive ones disappear from new forms but still show on old records.
6. Products have a unique item code and a description. There may be many, so add search and pages.

Done when: every list can be added to on screen without changing code, and each change appears in the history.

My real lists:
```

**Check it yourself:** add a trucker, rename it, deactivate it, and find all three changes in the history.

## Phase 3: STOs, DRs and items

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 2, 6 and 8, then build phase 3.

1. Create stos, sto_drs and sto_items with every column the section 8 table assigns to them. Weeks Cover and STR Ref. are optional text.
2. STO # is unique. DR # is unique only when filled in. Do not make STO + DR + item code unique. Repeated items stay as separate lines with a line number.
3. A blank DR is TO_FOLLOW. Entering its number makes it AVAILABLE.
4. Build one form to add and edit an STO with its DRs and items, and a list with search by STO #, DR # and item code. Use a searchable product field, because the list is long.
5. CRITICAL-RDD is free text, saved exactly as typed, never computed, with a separate field for general notes. Changing it needs critical_rdd.edit. Other STO changes need stos.manage.
6. Quantities must be more than zero. Ask me if you find a reason to allow decimals.
7. Users without branches.view_all see only STOs going to their own branch, in lists, in search and by typing the URL. Put this rule in one place so later phases reuse it.

Done when: an STO can be saved with a to-follow DR and with the same item twice, and both lines are kept.
```

**Check it yourself:** encode one real STO from your Excel file and compare every field.

## Phase 4A: trips and allocations, rules

The workflow does not say what decides a trip's month. Write your answer in the prompt before pasting.

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 2, 3, 5 (Monthly periods) and 8, then build phase 4A: the database, rules and tests only, no screens.

1. Create monitoring_periods, shipments, shipment_allocations and shipment_events. Shipments hold every column the section 8 table assigns to them, plus call time from and to, remarks, notes, delivered date and a version number.
2. Trip numbers never reset. CV Ref. is indexed but not unique. Also store a cleaned copy without spaces and hyphens for searching.
3. An allocation links an item quantity to a trip. The total loaded for an item can never be more than its quantity, even when two people save at the same time.
4. The first STO on a trip is PRIMARY and later ones are CO_LOAD. Decide what happens when the PRIMARY one is removed, and tell me.
5. The branch of a trip comes from its destinations. Assume all STOs on one trip go to the same branch, and reject a mix with a clear message.
6. An item quantity cannot be reduced below what is already loaded, and loaded items cannot be deleted.
7. Carry-over is a view: an unfinished trip stays in its own month and also appears in later months until it is completed. Never copy the record.
8. Save the trip change, its event and its history in one transaction. If the version number is old, stop the save with a warning.

The month of a trip is decided by: [WRITE: booking date, dispatch date, or month chosen by the user]

Done when tests prove: one CV holds two STOs, one item is split 600 and 400 across two containers, and loading 1 more is rejected.
```

**Check it yourself:** nothing to click yet. Ask Claude to explain the tests in plain words and confirm that they match how you work.

## Phase 4B: Containers screen

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 2, 3 and 7, then build phase 4B using the rules from phase 4A.

1. Containers page: list trips by month, mark carry-over trips clearly, and search by STO, DR, CV or item. Searching CICU8073036, CICU 807303-6 or CICU-807303-6 finds the same container.
2. Opening a trip shows its details, STOs, DRs, items, quantities, PRIMARY or CO_LOAD, and its timeline of events.
3. Create a trip from items that still have quantity left. Add an STO to an existing trip. Split an item across trips. Always show the quantity, loaded and remaining.
4. The trucker is optional for EVERBEST. Do not limit the vessel by shipping line.
5. If someone else saved the trip first, show a clear warning and keep what the user typed.
6. Editing needs shipments.manage. Viewing needs shipments.view and follows the branch rule from phase 3.

Done when: I can do the co-load and the 600 and 400 split completely on screen.
```

**Check it yourself:** open the same trip in two tabs, save in both, and confirm that the second one is stopped.

## Phase 5: dispatch plan

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 3 and 5, then build phase 5.

1. Dispatch plan page: one row per trip, by dispatch date, with the per-trip fields in section 5. Opening a row shows its items. It uses the same trip records as the Containers page, not a second copy.
2. Edit the plate number, schedule, call time from and to, trucker, warehouse status and remarks. This needs dispatch.manage.
3. Warehouse status belongs to the trip, so it applies to every STO inside. ONSITE means the truck is at the warehouse but has not left. DISPATCHED needs a dispatched date.
4. Changing the warehouse status also moves the overall status forward. Put the status rules in one place, because phase 6 extends them.
5. A truck can have several trips on one day, even with the same call time, without a warning.
6. Add filters for date, source plant, destination and warehouse status, and a clean print layout.

Done when: changing the truck or status on a trip shows on every STO inside, with the event and history saved.
```

**Check it yourself:** compare one day of the plan with your current dispatch sheets.

## Phase 6A: vessel dates and statuses

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and "Statuses" and "Dates" in workflow section 3, then build phase 6A.

1. Luzon enters the vessel, ETD, ETA Port, latest ETD, latest ETA Port and ATD. This needs shipments.manage.
2. Original ETD and ETA never change after the first save. Later updates go to the latest dates, and each schedule change is added to the timeline.
3. Follow the order rules for ATD, ATA, discharged and delivered: each needs the one before it and cannot be earlier than it. The same day is allowed.
4. The system sets the pier and overall status from the dates. Users never type the pier status.
5. arrivals.correct is admin only. Correcting a branch date needs a reason, which is saved in the history. A correction must keep the dates in order and recompute the status, even when it moves backward.

Done when tests cover every date rule and every status change.
```

**Check it yourself:** enter an ATD on a trip and see it become IN TRANSIT.

## Phase 6B: branch arrivals and live updates

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow section 5 (Branch updates), then build phase 6B.

1. Branch arrivals page: list only the trips of the user's branch that need a date, with the next missing one (ATA Port, discharged or delivered) ready to fill in. Make it fast to use on a phone.
2. arrivals.update lets a branch save only those three dates, and only for its own trips. After saving, only an admin can correct a date.
3. Install Laravel Reverb and Echo. When a branch saves a date, Luzon screens showing that trip update without a refresh. Do not overwrite a form someone is typing in; tell them the trip changed.
4. Use private channels. A Cebu user must not receive Iloilo updates.
5. If the live connection is down, saving still works and the page shows the right data after a refresh.
6. Add Reverb to the dev command if it is not already there, and tell me what must run on the real server.

Done when: Cebu can save an arrival, cannot open or edit an Iloilo trip on screen or by URL, and Luzon sees the change without a refresh.
```

**Check it yourself:** use two browsers, one logged in as Cebu and one as Monitoring.

## Phase 7A: SAP upload and matching

Put a real SAP file in `storage/app/private/sap-sample/` before pasting. Do not put it in `docs`, because that folder is committed to Git.

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow section 4, then build phase 7A: upload, reading and matching, with no changes to shipments yet.

A real SAP file is in storage/app/private/sap-sample/. Look at its columns first, show me how they map to our fields, and wait for my answer before building. Confirm that Git ignores this file, and do not copy its real data into tests.

1. Install Laravel Excel, version 4. Accept .xlsx only, with a size limit. Save who uploaded it and when. This needs sap.import.
2. Read the file in a queued job and show its progress and any failure.
3. Reject the file if a required column is missing, and let the user map columns with different names. Remember the mapping for next time.
4. Clean the values as in step 3 of section 4. Keep STO and DR numbers as text, so zeros at the front are not lost.
5. Give every row one result using all eight cases in the matching table. Save the old value, the new value and the result in sap_import_rows.
6. If the CV is already on an open trip from an earlier month, mark the row so the user decides whether it is the same trip or a new one.
7. Uploading the same file twice must be safe.

Done when each of the eight cases has a test, and the real file gives results I agree with.
```

**Check it yourself:** choose 10 rows from the real file and compare their results with your VLOOKUP.

## Phase 7B: SAP preview and confirm

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow section 4, then build phase 7B using the matching from phase 7A.

1. Preview page: show the old and new values of each row, with counts and a filter for each result. Real files can be large, so use pages.
2. One button confirms all clear matches. Unclear rows are decided one by one: quantity per container, keep the current CV or use SAP, choose the DR, same trip or new trip. The system never picks for the user.
3. Saving fills in the CV Ref., SD Ref. and to-follow DR numbers, with events and history. Unresolved rows are skipped and stay visible.
4. If the shipment changed after the preview was made, check the row again instead of overwriting the newer value.
5. Reuse the phase 4 rules for quantities and splits. Do not write a second version.
6. Confirming twice, or two people confirming together, must not save anything twice.
7. Add a list of past uploads with the user, time and result counts.

Done when all eight matching results work from upload to saved shipment using the real SAP file.
```

**Check it yourself:** upload a real file, confirm the clear matches, and open three of those trips.

## Phase 8A: dashboard

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and "Dashboard report" in workflow section 7, then build phase 8A.

1. Replace the placeholder dashboard with the monthly report: warehouse status and vessel status, by source plant and destination, for the three groups in section 7, with a month selector.
2. Count trips, not STO rows. Discharged counts under at destination port until delivered. Quantity is the quantity loaded on the trip, so a split item is not counted twice.
3. "For dispatch" in the report is not one of our warehouse statuses. Tell me which status you think it means and wait for my answer.
4. Show carry-over trips separately, so I can see whether the Excel total includes them.
5. Clicking a number opens the Containers page with the trips behind it.
6. This needs reports.view and follows the branch rule. Do the counting in the database, and test with several thousand trips.

These are my December 2026 Excel totals to compare with:
[PASTE THE TOTALS]

Done when the numbers match, or you can explain each difference with the exact trips.
```

**Check it yourself:** choose one number, open its trips, and count them against the Excel file.

## Phase 8B: full table and export

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and "Where each Excel column goes" in workflow section 8, then build phase 8B.

1. Full table page: all 35 columns, with the same names and order as section 8, one row per item loaded on a trip. Also show STOs that have no trip yet.
2. Use TanStack Table, with pages, sorting and filters done on the server. Keep the header and the STO # visible while scrolling. This page may scroll sideways, because it copies the Excel layout. On a phone, show a simple list that opens the details.
3. It is read-only. Each row links to its trip or STO.
4. Export the filtered rows to .xlsx with the same 35 columns, real date cells, and STO, DR and CV numbers as text. Run it in the queue if it is large.
5. Also export the dashboard report.
6. Viewing needs reports.view and exporting needs reports.export. A branch user exports only their own branch.

Done when an exported month has the same rows and totals as the screen and the dashboard.
```

**Check it yourself:** export December and compare it side by side with your Excel file.

## Phase 9A: move the old data

Make a backup of the database first. Put the old Excel files in `storage/app/private/old-data/`.

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and workflow sections 2, 3 and 8, then build phase 9A: a command that imports the old monthly Excel files in storage/app/private/old-data/.

1. Study the files first. Show me the problems you find, such as missing plants, different spellings, dates saved as text, and rows where the same trip has different dates. Wait for my decisions before importing.
2. The first run is a dry run that saves nothing and gives a report of what would be created, skipped and rejected, with the file and row number.
3. Group rows into trips correctly. The same CV in another month can be a different trip, so list the unclear ones for me instead of guessing.
4. Use the same rules as the screens. Do not skip validation to make old rows fit.
5. Running it twice must not create duplicates. Mark imported records so they can be recognized in the history.
6. After importing, compare trips and quantities per month, plant and destination with the Excel files.

Test on a separate copy of the database. Do not import into the real database until I say so.
```

**Check it yourself:** read the comparison report and open five trips from different months.

## Phase 9B: go-live check

```text
Read "Rules for every prompt" in docs/implementation-prompts.md and the whole workflow, then check whether the system is ready to go live. Report first and change nothing until I agree.

1. Compare every rule in the workflow with the code and tests. List what is done, missing or different, with file names.
2. Test access for each role and branch: every page and action, on screen and by direct URL.
3. Check the production settings: debug off, HTTPS, strong admin password, mail for password resets, queue worker, Reverb, scheduler, file limits and logs.
4. Check the daily database backup, and prove that a backup can be restored.
5. Check speed with one year of data.
6. Write docs/user-guide.md with short steps for Planner, Monitoring, Branch and Admin.
7. Write a checklist for the month when Excel and the system run together: what to compare each day, who does it, and what to do when totals differ.
```

**Check it yourself:** run one full month in both. Go live only when the totals are the same.

## Prompts you can reuse

### Commit

```text
Show me what changed and check that no passwords, real SAP data or temporary files are included. Commit it in logical commits with clear messages. Tick the finished phase in docs/sto-vizmin-workflow.md if its "Done when" is met. Do not push.
```

### Review a finished phase

```text
Review phase [NUMBER] against docs/sto-vizmin-workflow.md and its prompt in docs/implementation-prompts.md. Look for missing rules, ways to bypass permissions or the branch rule, and wrong quantities or dates. List problems by importance with an example of each. Do not fix anything yet.
```

### Fix a problem

```text
Problem: [WHAT HAPPENED]
Expected: [WHAT SHOULD HAPPEN]
Steps: [PAGE, USER ROLE, WHAT I CLICKED OR TYPED]

Find the cause first and explain it in simple words. Add a test that fails because of it, make the smallest fix, then run all tests.
```

### Change a business rule

```text
The rule has changed: [NEW RULE]

Find what this affects in the workflow, database, screens, reports and existing data. Show me the plan and any risk to saved records. After I agree, update docs/sto-vizmin-workflow.md first, then the code and tests.
```
