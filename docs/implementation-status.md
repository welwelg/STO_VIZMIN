# STO VizMin: implementation status

What is already built, what is missing, and what to fix. The rules are in [sto-vizmin-workflow.md](sto-vizmin-workflow.md) and the steps are in [implementation-prompts.md](implementation-prompts.md).

Last audit: December 26, 2026. The workflow was compared with the code again.

## How to update

1. When a step is finished, tick its items here and change its status in the summary.
2. Tick an item only after its test passes or you tried it on screen.
3. Add one line to the [change log](#change-log).

Status words: **Done** means its "Done when" is met. **Partial** means it can be used but something is missing. **Not started** means there is no code yet.

## Summary

| Step | Builds                           | Status  | In Git |
| ---- | -------------------------------- | ------- | ------ |
| 0    | Project preparation              | Partial | Yes    |
| 1A   | Roles, permissions and branches  | Done    | Yes    |
| 1B   | Change history                   | Done    | Yes    |
| 2    | Master data                      | Done    | Yes    |
| 3    | STOs, DRs and items              | Done    | Yes    |
| 4A   | Trip and allocation rules        | Done    | Yes    |
| 4B   | Containers screen                | Done    | Yes    |
| 5    | Dispatch plan                    | Done    | Yes    |
| 6A   | Vessel dates and statuses        | Done    | Yes    |
| 6B   | Branch arrivals and live updates | Done    | Yes    |
| 7A   | SAP upload and matching          | Partial | Yes    |
| 7B   | SAP preview and confirm          | Partial | Yes    |
| 8A   | Dashboard                        | Partial | Yes    |
| 8B   | Full table and export            | Partial | Yes    |
| 9A   | Move the old data                | Partial | Yes    |
| 9B   | Go-live check                    | Partial | Yes    |
| -    | Replen upload                    | Done    | Yes    |

## Fix first

All three were fixed in phase 9B.

- [x] **Protect finished trips.** A delivered trip is locked. Deleting it, or changing its load or details, needs the new permission `delivered.manage`. Only Admin has it at the start. See [ShipmentPolicy.php](../app/Policies/ShipmentPolicy.php).
- [x] **Stop a destination in use from moving to another branch.** A destination with STOs keeps its branch. See [SaveMasterRecord.php](../app/Actions/MasterData/SaveMasterRecord.php).
- [x] **Do not seed the test user on the real server.** It is added only on a development computer. The first admin needs a strong password on the real server. See [DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php).

## Implemented

### Step 0: project preparation (partial)

- [x] App renamed to STO VizMin
- [x] Philippine time (Asia/Manila)
- [x] Public registration turned off
- [x] Tests use PHPUnit, and section 9 of the workflow now says so

### Phase 1A: roles, permissions and branches (done)

- [x] Fixed list of 17 permissions, and the Admin, Planner, Monitoring, Branch and Viewer roles
- [x] Roles page: add, edit and delete roles, and tick their permissions
- [x] Users page with several roles, a branch and an active switch
- [x] Admin role is locked, and one active admin always remains
- [x] Inactive users cannot log in, and are logged out if already inside

### Phase 1B: change history (done)

- [x] Records the user, branch, time, field, old value and new value
- [x] Role and permission changes are recorded. Passwords and secrets are not
- [x] Read-only History page with filters for user, date and type

### Phase 2: master data (done)

- [x] Branches, source plants, destinations, shipping lines, truckers, products and the three status lists
- [x] Shipment modes: Door to Door, Door to Pier, Pier to Door and Pier to Pier. An existing database needs `php artisan migrate`
- [x] Records in use cannot be deleted, only deactivated
- [x] Built-in statuses can be renamed and moved, but not deleted
- [ ] Encode the real truckers. The development database has 7. Check that the list is complete, and add them on the real server too, because a new system starts without truckers

### Phase 3: STOs, DRs and items (done)

- [x] Add, edit, delete and search STOs by STO #, DR # or item code
- [x] DR to follow, and the same item twice under one DR
- [x] CRITICAL-RDD is saved exactly as typed and has its own permission
- [x] A branch user reaches only STOs of their own branch, also by URL

### Phase 4: trips, allocations and containers screen (done)

- [x] One trip holds many STOs, marked PRIMARY or CO_LOAD
- [x] An item can be split across trips, never above its quantity
- [x] When the PRIMARY STO is taken off, the next STO becomes PRIMARY
- [x] All STOs on a trip must go to the same branch
- [x] The user chooses the month of a trip. Unfinished trips are in a separate carry-over list of the next month
- [x] Search by CV with or without spaces and hyphens, and by STO, DR or item
- [x] Timeline and change history on each trip
- [x] The container page has its progress across the top, its STOs with their dates on the left, and the truck and vessel on the right
- [x] If two people edit the same trip, the second save is stopped
- [x] Months are upcoming, active or closed. Monitoring closes and reopens a month by choice, and a closed one keeps its trips and quantities
- [x] Warning on containers with the same CV Ref. in one month, until someone reviews and approves it
- [x] A ship in the list that moves from the port of origin to the destination, by status
- [x] The DR beside each STO in the list, "to follow" when it has none yet
- [x] The destination above its STOs in the list, and a filter by destination
- [x] The vessel below the CV No. in the list, blank when there is none
- [x] A tab for each stop of the ship: at port of origin, in transit, at destination port and delivered

### Phase 5: dispatch plan (done)

- [x] One row per trip by dispatch date, with its items
- [x] Edit truck, plate, schedule, call time, status and remarks
- [x] One line per trip that opens for the vessel, booking and STO details, up to 100 on a page
- [x] Changes wait for Save changes, which saves all of them or none
- [x] Changing the trucker, status, schedule or date dispatched of a selected trip changes all the selected ones
- [x] Select several trips, or all on the page, and update them in one save
- [x] The same month as STO monitoring. After closing a month, both open with the next one, and a new replen goes there
- [x] Lists of trips to dispatch, late trips and trips without a schedule
- [x] Dispatched trips by the day they left, with a tracking date
- [x] Cards with the trips and quantity at each status at warehouse, by source plant
- [x] Filters for date, plant, destination and status, and a print layout

### Phase 6A: vessel dates and statuses (done)

- [x] Original ETD and ETA never change after the first save
- [x] Each date needs the one before it, and cannot be earlier than it
- [x] Pier and overall status follow the dates
- [x] A saved branch date is corrected with a reason, by its own branch or an admin

A trip starts at BOOKED, even without a shipping line or vessel. It is AT PORT OF ORIGIN from the date dispatched until the ATD, whatever its ETD and ETA are. An STO that is not in a container yet is NEW on the STOs page. FOR BOOKING and DISPATCHED are in the list, but they are never set. DISPATCHED is shown as the status at warehouse. An existing database needs `php artisan migrate`.

### Phase 6B: branch arrivals and live updates (done)

- [x] A branch saves only ATA Port, discharged and delivered, and only on its own trips
- [x] A tab that lists trips needing action. Trips in transit, which need an ATA, are not in it
- [x] Branch arrivals page with the next missing date ready to fill in, easy to use on a phone. One low row per container, 25 on a page, with a filter by destination
- [x] The vessel below the CV No. and the ship that moves by status, as in STO monitoring
- [x] Live updates with Reverb and Echo on the dashboard, containers, full table, dispatch plan and arrivals pages
- [x] Date dispatched, ATD, ATA Port, discharged and delivered cannot be in the future. Only planned dates can
- [x] Private channels per branch. A message carries only the trip number
- [x] A page where someone is typing is not reloaded. It says that the trip changed
- [x] Saving still works when Reverb is down, and pages catch up when it is back
- [x] Adding a container, changing its load and deleting it are sent too. A replen import sends one message for each branch
- [ ] Try the message on an open container that someone else deletes, in a browser

On the real server, `php artisan reverb:start` must always run, next to the web server and the queue worker. It needs its own `REVERB_` settings, and the assets must be built after these are set.

### Phase 7A: SAP upload and matching (partial)

Everything was built without a real SAP file. On December 26, 2026, two SAP exports were uploaded, the larger one with 183 rows. It becomes done when their results are compared with the VLOOKUP.

- [x] Upload an .xlsx file of up to 10 MB. It records who uploaded it and when, and needs `sap.import` and `branches.view_all`
- [x] The queue reads the file. The page shows the progress and any failure
- [x] Unknown column titles are chosen by the user and remembered for the next file
- [x] STO and DR numbers stay as text, with the zeros at the front
- [x] Every row gets one result, with the old and new values. Each of the eight cases has a test
- [x] A CV that is already on another open trip is marked, so the user decides
- [x] The same file twice is compared again, not added twice
- [x] Comparing changes nothing in the STOs and containers. Only phase 7B saves
- [x] A SAP export is read. Its CV column, “Cont. Van/ Plate No.”, was chosen once and is remembered
- [ ] Compare 10 rows of it with the VLOOKUP
- [x] “Shipment Doc” is read as the SD Ref. of the first leg. The one of the second leg is only entered by hand
- [ ] Upload a new export to fill in the first leg SD Ref. of the containers. An upload that already saved rows cannot change its columns

The queue worker must run. `composer dev` starts it. On the real server, `php artisan queue:work` must always run.

### Phase 7B: SAP preview and confirm (partial)

It becomes done together with phase 7A.

- [x] The preview filters the rows by result, and by what is left to do, 50 on a page
- [x] One button saves all clear matches in the queue, with the progress on the page
- [x] Unclear rows are decided one by one: the quantity per container, and same trip or new trip. Nothing is chosen beforehand
- [x] The CV Ref. and first leg SD Ref. are saved with the timeline of the container and the change history
- [x] A DR # is never filled in from SAP. A DR to follow is entered by hand, and does not stop the CV Ref.
- [x] SAP always wins over a different saved CV Ref. or first leg SD Ref. The page says how many values are replaced, and the timeline keeps the old one
- [x] A row is compared again right before saving. If something changed after the preview, it is shown again first
- [x] Confirming or deciding twice saves once
- [x] Quantities and splits use the actions of phase 4
- [x] Past uploads are listed with the user, the time and the counts
- [x] Needs `shipments.manage` and `stos.manage` too, because it changes trips and STOs
- [x] A SAP export was tried from upload to saved containers: 21 rows of the two files were saved. All were clear matches
- [ ] Decide an unclear row of a real file. The two files had none
- [ ] Two people confirming at the same time on MySQL. The tests use SQLite and one request after the other

### Phase 8A: dashboard (partial)

- [x] Warehouse and vessel status by source plant and destination, for the three groups
- [x] Month selector, and carry-over trips shown separately
- [x] Counts trips, not STO rows. Discharged stays under at destination port until delivered
- [x] Click a number to open the trips behind it, on the Containers page. The dashboard and the list use the same conditions, in [TripFigure.php](../app/Enums/TripFigure.php)
- [x] Tried with 6,132 made-up trips, 3,000 of them in one month
- [ ] Compare the real December 2026 trips with the Excel totals. The system only has a few newly booked trips now. Made-up trips with the same totals gave the same numbers in every row
- [x] "For dispatch" counts the trips at ONSITE: at the warehouse to be dispatched, but not left yet

### Phase 8B: full table and export (partial)

- [x] All 35 columns, one row per loaded item, with items that have no trip yet
- [x] The remarks as the last column, for users with the permission **See remarks**
- [x] Search, filters, pages, and links to the trip or STO
- [x] Sorting by any column, done on the server. The titles and the STO # stay in view while scrolling
- [x] On a phone, a simple list that opens the container or STO
- [x] Export the filtered rows to Excel, with real dates, and STO #, DR # and CV Ref. as text
- [x] Export the monthly report from the dashboard
- [x] More than 1,000 rows are written in the background. This needs a running queue worker
- [x] Open the table with `reports.view`, and export with `reports.export`. A branch user gets only their own branch
- [x] Tried with 12,264 made-up rows. The month on the screen, in the file and on the dashboard had the same trips and quantity
- [ ] Compare one exported month with the real December 2026 Excel file

### Phase 9A: move the old data (partial)

The command is `php artisan old-data:import`. The rules are in section 13 of the workflow.

- [x] Dry run first, with an Excel report of every row: added, skipped, unclear or rejected
- [x] Rows grouped into trips, with trips carried over to the next month added once
- [x] Unclear rows are listed and not guessed
- [x] Same rules as the screens
- [x] Running it twice adds nothing twice. Imported records are marked in the change history
- [x] Totals compared by month, source plant and destination
- [x] Tried on a separate copy of the MySQL database, with made-up files
- [ ] Study the real old files, and decide what is unclear in them
- [ ] Import into the real database

### Replen upload (done)

This reads the Planner's replenishment Excel file. It is not the SAP upload of phase 7. The rules are in section 12 of the workflow.

- [x] Upload an .xlsx file, check the preview, then import
- [x] Adds products, STOs, DRs, items, and one container for each "# of CV"
- [x] The booking date and transmittal date are the day of the upload, and the containers are on the dispatch plan at once
- [x] PLANNED DISPATCH SCHEDULE also fills Plan to dispatch transmittal, and Weeks Cover shows on the items and the STO
- [x] The loading plans of the tollers are uploaded on the same page, with one container for each "# of trips" and its trucker, plate, booking date, mode and call time. Tried with the real IPIC file of Dec 27, 2026
- [ ] Check a real file of TFAC, MAIN-INNO and PTC
- [x] The same file twice adds nothing
- [x] One wrong row stops the whole file, with its Excel row number
- [x] Described in the workflow, including who may use it

## Go-live check, phase 9B (partial)

- [x] The workflow was compared with the code and the tests. The differences left are listed below
- [x] Every page and action was tried as each role and branch, on open and delivered trips: 1,480 requests, no wrong access
- [x] A production copy without development packages was built and seeded, with debug off
- [x] A backup was made and restored into another MySQL database, with the same content in every table
- [x] Speed tried with one year of data: 6,000 trips. Searching all months went from 5.8 to 0.5 seconds
- [x] Uploaded and exported files work on any storage disk, not only on the server itself
- [x] The start page and the menu no longer show Laravel text and links
- [x] [User guide](user-guide.md) and [checklist for the parallel month](parallel-month-checklist.md)
- [x] Production settings and backups for Laravel Cloud, in section 9 of the workflow
- [ ] Create the environment on Laravel Cloud, with a bucket, a queue worker, Reverb and email
- [ ] Restore a backup on Laravel Cloud
- [ ] Run one full month in both Excel and the system, with the same totals

An existing database needs `php artisan migrate`. It adds the new permission to Admin, and lets the Branch role correct its dates.

Still different from the workflow:

- Nothing known now.

## To confirm

These are new questions from the audit. The older ones are in section 11 of the workflow.

- [ ] Is a container with a dispatch schedule, but not yet ONSITE, still newly booked in the monthly report? The dashboard assumes yes. The replen file gives most containers a schedule.
- [x] Should a trip without a shipping line and vessel be FOR BOOKING instead of BOOKED? No, it stays BOOKED.
- [x] Are NEW and AT PORT OF ORIGIN still needed? Yes. A container must be dispatched first, and the ETD and ETA do not matter.
- [ ] Should Planners upload the replen file themselves? They cannot now, because it needs `shipments.manage`.
- [ ] Do Weeks Cover and STR Ref. belong to the item? The replen file gives them per item. The system keeps both, and the item wins over the STO in the full table.

## Checks on December 26, 2026

| Check                              | Result     |
| ---------------------------------- | ---------- |
| Tests                              | 500 passed |
| PHPStan                            | No errors  |
| TypeScript (`npm run types:check`) | No errors  |
| `npm run check`                    | No errors  |

Phase 6B was also tried in Chrome with a Cebu, an Iloilo and a Monitoring user, on a phone size and in dark mode.

Phase 7A was tried in Chrome with a real queue worker, on a phone size and in dark mode. A made-up file of 20,000 rows took about 27 seconds.

Phase 7B was tried the same way: confirm, replace a different CV, split 600 and 400, load on a returning container, and save from an old page. Saving takes about 0.08 seconds for each container, so 3,000 containers would take about 4 minutes.

Phase 8A was tried in Chrome with made-up trips: all 109 numbers of one month were equal to the list they open. Also tried: a Cebu user on a phone size in dark mode, and a user who may see reports but not containers. With 3,000 trips in the month, the count itself took under 0.1 seconds.

Phase 8B was tried in Chrome with 12,264 made-up rows and a real queue worker: sorting, pages, scrolling, both exports, a phone size in dark mode, and a user who may only see reports. A page took 0.1 to 0.2 seconds. A file of 12,264 rows took about 30 seconds and 270 MB of memory, so allow the queue worker 512 MB. One file holds up to 20,000 rows.

Phase 9A was tried on a separate copy of the MySQL database with 132 made-up containers, and on SQLite with 732. The totals were the same as in the files, and a second run added nothing. Saving takes about 0.1 seconds for each container.

Phase 9B was tried in Chrome with the production build as Monitoring, Admin and Cebu, on a phone size and in dark mode. Two people saving the same container at the same time was tried on MySQL: the second one is stopped.

Closing a month, NEW and the two SD Refs. were tried in Chrome as Monitoring on a separate database, also on a phone size.

PHPStan must run from a folder path with a capital drive letter, `C:\`. With `c:\` it reports `env()` errors in `config/` that are not real.

Not checked: the SAP results against the VLOOKUP; the real old Excel files; two people confirming the same SAP file at the same time; and anything on Laravel Cloud, such as HTTPS, email, the bucket, the queue and Reverb.

## Change log

| Date         | Change                                                                                                                    |
| ------------ | ------------------------------------------------------------------------------------------------------------------------- |
| Dec 25, 2026 | First audit. Phases 1 to 6A done; 6B, 8A and 8B partial                                                                   |
| Dec 25, 2026 | Phase 6B done: branch arrivals page and live updates                                                                      |
| Dec 25, 2026 | Phases 2 to 8B committed. Replen upload and other built rules added to the workflow                                       |
| Dec 25, 2026 | Phase 7A built: SAP upload and matching. Still needs a check with a real SAP file                                         |
| Dec 25, 2026 | Phase 7B built: SAP preview and confirm. Still needs a check with a real SAP file                                         |
| Dec 25, 2026 | Phase 8A: the dashboard numbers open the trips behind them                                                                |
| Dec 25, 2026 | Warning to review and approve the same CV on two containers of one month                                                  |
| Dec 25, 2026 | Phase 8B: sorting, Excel export, and the full table opens with `reports.view`                                             |
| Dec 25, 2026 | Phase 9A built: import of the old Excel files. Still needs the real files                                                 |
| Dec 25, 2026 | Phase 9B: go-live check. Delivered trips locked, branches correct their own dates, guide and checklist                    |
| Dec 26, 2026 | Dispatch plan: Save changes, updates of several trips, dispatched days and cards by status. Shipment modes in Master data |
| Dec 26, 2026 | Loading plans of the tollers. Destination, DR and vessel in the lists, and the ship that moves by status                  |
| Dec 26, 2026 | SAP no longer fills in a DR #. A DR to follow is entered by hand                                                          |
| Dec 26, 2026 | Second audit. Adding, loading and deleting a container update the other screens. SAP exports tried                        |
| Dec 26, 2026 | Months can be closed and reopened. NEW and AT PORT OF ORIGIN are set. SAP fills in the SD Ref. of the first leg only      |
| Dec 26, 2026 | The dispatch plan has a month filter and goes to the next month together with STO monitoring when a month is closed       |
| Dec 26, 2026 | An item moves to another DR of its STO. Branch arrivals shows only the destination, without the branch                    |
| Dec 26, 2026 | The dispatch plan shows the source plant of each container, and the containers of each dispatched day by source plant     |
| Dec 26, 2026 | STO monitoring shows the source plant of each container. The list, the full table and its export have a filter by plant   |
| Dec 26, 2026 | The full table and its export have the remarks. A new permission hides the remarks from the Planner                       |
| Dec 26, 2026 | The remarks of a toller’s loading plan, such as URGENT, are only on the dispatch plan as dispatch remarks                 |
| Dec 28, 2026 | Closed months: a folder for each closed month. The month filter shows only its own month, carry-over is separate          |
| Dec 28, 2026 | The dispatch plan ends at dispatched. In transit, at port and delivered are only in STO monitoring                        |
| Dec 28, 2026 | A bell with what others changed, and a button for the light or dark screen                                                |
| Dec 28, 2026 | The dispatch plan has a search. A dispatched day opens in the list, with the other days still there                       |
| Dec 28, 2026 | Searches, the full table, dashboard and history made faster, tried with 24,800 containers of ten years                    |
| Dec 28, 2026 | A page that takes long to open shows grey shapes of it while it loads. So does a dispatched day                           |
| Dec 28, 2026 | The Excel file of the dashboard has the layout and colors of the monthly Excel file of the team                           |
| Dec 28, 2026 | The dispatch plan is exported as the loading plan file: one for Kalawaan and Marilao, one for each toller                 |
