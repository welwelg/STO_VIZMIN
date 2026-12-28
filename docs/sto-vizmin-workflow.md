# STO VizMin Monitoring: revised workflow

Dec 23, 2026 · @Wel Wel

For the people who use the system: [user guide](user-guide.md) and [checklist for the parallel month](parallel-month-checklist.md).

## Contents

1. [Scope](#1-scope)
2. [Core rules](#2-core-rules)
3. [Shipment workflow](#3-shipment-workflow)
4. [SAP Excel upload](#4-sap-excel-upload)
5. [Dispatch, branches and months](#5-dispatch-branches-and-months)
6. [Roles and history](#6-roles-and-history)
7. [Screens and dashboard](#7-screens-and-dashboard)
8. [Database](#8-database)
9. [Tech stack and project setup](#9-tech-stack-and-project-setup)
10. [Build order](#10-build-order)
11. [To confirm](#11-to-confirm)
12. [Replen upload](#12-replen-upload)
13. [Old data import](#13-old-data-import)

## 1. Scope

The system tracks STO shipments from Luzon to Cebu, Iloilo and Cagayan de Oro, from the Planner’s request to delivery at the destination warehouse. It replaces the monthly Excel file, the two dispatch sheets and the manual VLOOKUP.

This version replaces the first workflow plan. These are the changes:

| Area                | First plan                        | This version                                                |
| ------------------- | --------------------------------- | ----------------------------------------------------------- |
| SAP                 | Excel import                      | Excel upload only, with no direct SAP connection            |
| CV matching         | STO # + DR #                      | STO # first, then STO # + DR # when one STO has several CVs |
| Discharge           | Not tracked                       | Discharged date after ATA Port, before delivery             |
| Destination updates | Encoded by Luzon                  | Encoded by Cebu, Iloilo and Cagayan accounts, visible live  |
| Dispatch            | Fields in the monitoring sheet    | Its own module, with trucks, call time and item details     |
| Roles               | Three fixed roles                 | Roles the admin creates on screen; a user can have several  |
| Completion          | Verified in SAP or branch records | Confirmed in the system by the branch                       |

## 2. Core rules

One trip is one container load, and it can carry many STOs and DRs.

- **One CV, many STOs.** Vessel, dates and plate number belong to the trip, so they are entered once for every STO inside.
- **One STO, many DRs.** Each DR keeps its own items and quantities.
- **One STO or DR, many containers.** A split records the quantity loaded into each container. The loaded total cannot exceed the item quantity.
- **New trip.** A new trip starts when the container is full and the rest goes into another one.
- **Co-load.** An STO added to an existing trip is marked CO_LOAD. The first is PRIMARY. When the PRIMARY STO is taken off, the next one becomes PRIMARY.
- **One trip, one branch.** All STOs on a trip must go to destinations of the same branch.
- **Repeated items.** The same item code can appear twice under one DR. Keep both lines.
- **CV Ref. is not unique.** The same container can return in another month, so each trip has its own ID.
- **Same CV Ref. twice in one month.** It is saved, with a “to be reviewed” warning on both containers. Someone with `shipments.manage` checks it, then approves it or changes the CV Ref. The warning comes back when another container gets that CV.
- **Trip numbers do not reset** when a new month starts.
- **DR to follow.** An STO can enter the system without a DR. Its DR status is TO_FOLLOW until someone enters the number by hand.
- **An item can move to another DR of its STO.** When the DRs are entered by hand and an item is under the wrong one, it moves to another DR or a new one. What is loaded in containers goes with it, and the change history shows both DR numbers.
- **CRITICAL-RDD is free text.** Store the Planner’s exact words. The system never computes it, and general notes stay in a separate field.
- **EVERBEST trucker can be blank.** EVERBEST often uses its own trucks.
- **Vessel is not tied to a shipping line.** An EVERBEST shipment can sail on an MCC vessel.

## 3. Shipment workflow

A shipment is complete only when the destination branch confirms delivery to its warehouse. Arrival at the port is not completion.

Luzon runs steps 1 to 6, and the branch finishes steps 7 to 9.

| Step | Name        | What happens                 | Who    |
| ---- | ----------- | ---------------------------- | ------ |
| 1    | Received    | STO and items; DR may follow | Luzon  |
| 2    | Booked      | Shipping line and vessel     | Luzon  |
| 3    | Assigned    | Trip, co-load or split       | Luzon  |
| 4    | Dispatched  | Truck onsite, then leaves    | Luzon  |
| 5    | Origin port | Update latest ETD and ETA    | Luzon  |
| 6    | In transit  | Luzon records the ATD        | Luzon  |
| 7    | Arrived     | Branch records the ATA       | Branch |
| 8    | Discharged  | Container is off the vessel  | Branch |
| 9    | Completed   | Delivered to the warehouse   | Branch |

### Statuses

Three statuses are tracked separately. Store the values in tables so the admin can add more later.

| Status    | Values, in order                                                                                                              |
| --------- | ----------------------------------------------------------------------------------------------------------------------------- |
| Warehouse | NEWLY BOOKED, ONSITE, DISPATCHED                                                                                              |
| Pier      | AT PORT OF ORIGIN, IN TRANSIT, AT DESTINATION PORT, DISCHARGED, DELIVERED                                                     |
| Overall   | NEW, FOR BOOKING, BOOKED, FOR DISPATCH, DISPATCHED, AT PORT OF ORIGIN, IN TRANSIT, AT DESTINATION PORT, DISCHARGED, COMPLETED |

The overall status follows from the dates, so nobody chooses it:

- **NEW** is for an STO that is not in a container yet. The STOs page shows it. After that, the STO shows the status of each container it is in.
- **BOOKED** is the starting status of every container, also without a shipping line or vessel (decided Dec 26, 2026). FOR BOOKING stays in the list, but nothing sets it.
- **AT PORT OF ORIGIN** starts when the container is dispatched, and ends with its ATD. The ETD, ETA and latest dates do not matter: without a date dispatched, a container is never at the port of origin (decided Dec 26, 2026). DISPATCHED is therefore shown as the status at warehouse, and nothing sets it as the overall status.

### Dates

| Movement        | Original | Latest          | Actual                    |
| --------------- | -------- | --------------- | ------------------------- |
| Departure       | ETD      | Latest ETD      | ATD                       |
| Arrival at port | ETA Port | Latest ETA Port | ATA Port                  |
| Discharge       | None     | None            | Discharged date           |
| Delivery        | None     | None            | Delivered date (proposed) |

- Original ETD and ETA never change after the first save. Updates go to the latest dates.
- ATA needs an ATD and cannot be earlier than it.
- Discharged date needs an ATA and cannot be earlier than it.
- Delivered date needs a discharged date and cannot be earlier than it.
- Date dispatched, ATD, ATA, discharged and delivered dates cannot be in the future. Planned dates, such as the latest ETA, can.
- Saving ATD, ATA, discharged or delivered moves the pier and overall status forward.

## 4. SAP Excel upload

The user downloads the Excel file from SAP and uploads it. The system fills in the CV Ref. and the SD Ref. of the first leg after the user confirms. It never fills in a DR #: for now, a DR to follow is entered by hand (decided Dec 26, 2026).

1. Upload the .xlsx file. The system records who uploaded it and when.
2. Check the columns. Reject the file if a required column is missing, and let the user map columns with different names.
3. Clean the values. Trim spaces, and ignore spaces and hyphens when comparing CV numbers. CICU 807303-6 and CICU-807303-6 are the same container.
4. Match each row using the table below.
5. Show a preview with the old and new values.
6. Let the user confirm all clear matches at once, and decide the unclear ones one by one.
7. Save the confirmed rows and write the change history. Unresolved rows are skipped.

### Two SD Refs.

A container has two shipment documents. They are different numbers, so each has its own field (decided Dec 26, 2026).

| Field             | Whose         | Entered by                                       |
| ----------------- | ------------- | ------------------------------------------------ |
| SD Ref. (1st leg) | The warehouse | SAP. It is the “Shipment Doc” column of the file |
| SD Ref. (2nd leg) | Monitoring    | Always by hand. SAP never compares or changes it |

### Matching rules

| Found in the SAP file               | Result         | Action                                               |
| ----------------------------------- | -------------- | ---------------------------------------------------- |
| One CV for the STO                  | MATCHED        | Ready to confirm                                     |
| Several CVs, different DRs          | MATCHED        | Match by STO # + DR #                                |
| Several CVs for the same STO and DR | MULTIPLE_MATCH | User enters the quantity per container               |
| CV differs from the saved CV        | CONFLICT       | Ready to confirm. SAP replaces the saved CV          |
| Same value as saved                 | NO_CHANGE      | Nothing to do                                        |
| STO not in the system or no CV yet  | UNMATCHED      | Left as it is; try the next upload                   |
| DR to follow, one CV for the STO    | MATCHED        | Ready to confirm. The row shows the DR # in SAP      |
| DRs to follow, several CVs          | MULTIPLE_MATCH | User enters the DR # first, or chooses the container |

If the CV is already on an open trip from an earlier month, ask whether it is the same trip or a new one. The system never picks for the user.

These cases are also left to the user:

- The CV is on another open trip of any month, or SAP gives it to two trips in the same file.
- The STO is in the system but not loaded on a trip yet.
- One CV was found, but the STO or DR is loaded on several trips. The result is MULTIPLE_MATCH.
- SAP has several CVs or first leg SD Refs. for one trip. The result is MULTIPLE_MATCH.
- A container has a saved CV, and SAP gives its STOs different ones. The result is CONFLICT.

SAP always wins over a different saved CV Ref. or first leg SD Ref. The user can still change them afterwards on the container page.

A delivered container still takes its CV Ref. and first leg SD Ref. from SAP, but its load stays as it is.

### Reading the file

- **Required columns:** STO #, DR # and CV Ref. SD Ref. (1st leg), item code and quantity are optional.
- **Unknown titles** are chosen once by the user, then remembered. Two columns that fit the same field are also asked.
- **One sheet is read:** the visible one with the most known titles. The page names the sheets that were left out.
- **Hidden and filtered rows are read too**, because a missing row can make a split container look like a clear match.
- **Limits:** 10 MB and 50,000 rows.
- **The same file again** is not added twice. It is compared with the system as it is now.

The user needs `sap.import` and `branches.view_all`, because the file holds every branch.

### Saving

- **Confirm all** saves the clear matches, and the page says how many replace a saved value. A field that is blank in SAP keeps its saved value.
- **A value changed by hand** is replaced again by the next confirm, if SAP still has another one.
- **Each row is compared again just before it is saved.** If the STO or container changed after the preview, the row is updated and left for the user.
- **SAP has a row for each item**, so the rows with the same STO #, DR #, CV Ref. and SD Ref. are decided together.
- **Choosing a container** also sets the quantities. What is not loaded yet is used first, then what is in the container without a CV. A container that already has another CV of the same split gives nothing up.
- **A container with nothing left is deleted**, but not when it already left the warehouse.
- **After the first saved row**, the upload cannot be removed and its columns cannot be changed. It shows where the values came from.

Saving needs `shipments.manage` and `stos.manage` too.

## 5. Dispatch, branches and months

### Dispatch plan

The dispatch plan shows one line per trip, and opening it shows its details and items. It combines the trip summary sheet and the item detail sheet, so each value is entered once.

- **Per trip:** plate number, dispatch schedule, call time, booking date, shipment mode, warehouse status, trucker, vessel, dispatch remarks, remarks.
- **Dispatch remarks**, such as URGENT or EARLIEST SAILING of a toller, are only on the dispatch plan. **Remarks** are also in STO monitoring.
- **Per item:** item code, STO #, DR #, quantity.
- Changing the warehouse status on a trip changes it for every STO inside.
- A truck can have more than one trip on the same day.
- Changes on this page wait for **Save changes**, and all of them are saved or none. A trip leaves the list only after that.
- **The same month as STO monitoring.** Both pages open with the current month, or with the next one after the current month is closed. Each month lists only its own trips.
- The page opens with every trip of the month that did not leave yet, so the containers of a replen upload are there at once. It also says how many are waiting in another month.
- The vessel, booking and STO details can also be changed here. The ATD and the branch dates are entered elsewhere.
- Selected trips can get the same truck, status, dates and vessel in one save. All of them are saved, or none.
- Late trips and trips without a schedule have their own lists, so they are not forgotten.
- Dispatched trips have their own list of the days they left. Each day opens to show its trips.
- The dispatch plan ends at dispatched. In transit, at port and delivered are only in STO monitoring.
- Every trip shows its source plant, and every dispatched day its number of trips by source plant. A trip with STOs of two plants counts for both.
- The search finds trips by STO #, DR #, CV Ref. or item, in the list that is open. It says when the trip is in another list.
- The plan of a day can be printed.

### Branch updates

Cebu, Iloilo and Cagayan each see and update only their own shipments.

- A branch can enter three dates: ATA Port, discharged and delivered.
- ADSIA CEBU and PFC CEBU belong to the Cebu branch. MDC CDO belongs to Cagayan.
- A saved date appears on Luzon screens at once, without a refresh. So does a container that is added, loaded or deleted.
- If two people edit the same trip, the second save is stopped with a warning instead of overwriting the first.
- A saved branch date is corrected with a reason, and the old date stays in the history. This needs `arrivals.correct`. A branch corrects only its own trips.
- **A delivered trip is locked.** Only the three branch dates can still be corrected. Changing its load, month or details, or deleting it, also needs `delivered.manage`. So does replacing the product of an STO item that is on it.

### Monthly periods

Each month is its own period, and past months stay open for viewing.

- The user chooses the month of a trip.
- **Upcoming, active or closed.** A month that did not start yet is upcoming, and the others are active. A month is closed only when someone closes it. Nothing closes or reopens by itself.
- **After closing, work goes on in the next month.** STO monitoring, the dispatch plan, a new container and a replen upload of the closed month then start with the next month.
- **Who closes it:** a user with `shipments.manage` and `branches.view_all`, such as Monitoring. The same user can reopen it at any time. Both are in the change history. An upcoming month cannot be closed.
- **A closed month keeps its trips and quantities.** Containers cannot be added, loaded, moved to or from it, or deleted. This is also for the replen upload, SAP decisions and the old data import.
- **Dates and details of a closed month can still be saved**, such as the ATD, the branch dates and the CV Ref., because an unfinished trip goes on. So its vessel status can still change.
- **A closed month is a folder in Closed months**, with its STO monitoring, dispatch plan, full table and dashboard. It is reopened there.
- **The month filter shows only the trips of that month.** A closed month stays in the filter until all its trips are delivered.
- An unfinished trip stays in its original month. The next month says how many are carried over, and opens them as a separate list.
- Carry-over is a view. The record is never copied.

## 6. Roles and history

The admin creates roles and sets their permissions on screen. A user can have several roles, and their permissions add up.

| Permission                          | Planner | Monitoring | Branch | Viewer |
| ----------------------------------- | ------- | ---------- | ------ | ------ |
| `shipments.view`                    | Yes     | Yes        | Yes    | Yes    |
| `stos.manage`                       | Yes     | Yes        | No     | No     |
| `critical_rdd.edit`                 | Yes     | Yes        | No     | No     |
| `shipments.manage`                  | No      | Yes        | No     | No     |
| `dispatch.manage`                   | No      | Yes        | No     | No     |
| `sap.import`                        | No      | Yes        | No     | No     |
| `arrivals.update`                   | No      | No         | Yes    | No     |
| `arrivals.correct`                  | No      | No         | Yes    | No     |
| `reports.view` and `reports.export` | Yes     | Yes        | Yes    | Yes    |
| `branches.view_all`                 | Yes     | Yes        | No     | Yes    |
| `remarks.view`                      | No      | Yes        | Yes    | Yes    |

The Planner column is a proposal. The Admin has every permission, including `delivered.manage`, `users.manage`, `roles.manage`, `master_data.manage` and `activity.view`.

- **Remarks need `remarks.view`.** Without it, the remarks and dispatch remarks are left out of the container, its changes, the dispatch plan, the full table and the Excel file. Changing them also needs `dispatch.manage`.
- **Permissions are fixed in the code**, because each one protects a feature. Roles are data.
- **The branch is set on the user, not the role.** One Branch role serves all three branches. A policy checks that the shipment belongs to the user’s branch.
- **A destination with STOs cannot move to another branch**, because the other branch would then see them.
- **One login per person.** A shared branch account would hide who made a change.
- **An email is verified** by its link, or when an admin saves the user.
- **The Admin role cannot be deleted**, and at least one active admin must remain.

### Change history

Every change records the user, their branch, the time, the field, the old value and the new value. This includes SAP uploads and changes to roles and permissions. Nobody can edit or delete the history in the system, and the clean-up command of the history package is turned off.

## 7. Screens and dashboard

Screen design is on hold, so build plain working screens first. The rules, data and permissions stay the same whichever design is chosen.

| Screen          | Must do                                                                                                                                                                                                                                                                                                                                             |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Dashboard       | Show the monthly report below                                                                                                                                                                                                                                                                                                                       |
| Containers      | List trips, search by STO, DR, CV or item, and open one trip with its STOs. Each trip shows its source plant, destination, STOs and DRs, with a filter by plant and by destination. Named STO monitoring in the menu, with a tab for trips that need action and one for each stop: at port of origin, in transit, at destination port and delivered |
| STOs            | List, search, add and edit STOs with their DRs and items                                                                                                                                                                                                                                                                                            |
| Replen upload   | Upload the Planner’s file, check it and import it. See section 12                                                                                                                                                                                                                                                                                   |
| Full table      | Show the 35 columns and the remarks, for users who want the Excel layout                                                                                                                                                                                                                                                                            |
| Dispatch plan   | Show trips by dispatch date, with their items                                                                                                                                                                                                                                                                                                       |
| Closed months   | A folder for each closed month, with its pages. See section 5                                                                                                                                                                                                                                                                                       |
| SAP upload      | Upload, preview, decide and confirm                                                                                                                                                                                                                                                                                                                 |
| Branch arrivals | List what needs a date, and save it                                                                                                                                                                                                                                                                                                                 |
| Admin           | Manage users, roles, branches, plants, destinations, products, shipping lines, truckers, shipment modes and statuses                                                                                                                                                                                                                                |
| History         | Read-only list of changes, with filters for user, date and type                                                                                                                                                                                                                                                                                     |

### Notifications

The bell at the top of every page lists what other people changed in trips, for users with `shipments.view`.

- One line for each trip, with its latest save, up to 15 trips. Own changes are not in it.
- A branch user gets only the trips of their own branch.
- The number counts the trips with changes since the user last opened the bell. It updates live, and also when another page is opened.
- It reads the change log of the trips, so nothing is stored twice.

### Dashboard report

The dashboard repeats the current monthly report, by source plant and destination:

- **Warehouse status:** number of trips and STO quantity for dispatched, for dispatch and newly booked. For dispatch is ONSITE: at the warehouse to be dispatched, but not left yet. A dispatch schedule alone is still newly booked.
- **Vessel status:** number of trips at port of origin, in transit, at destination port and delivered.
- **Groups:** Kalawaan and Marilao, tollers (Pet Plant, TFAC, Innopack, IPIC), and all shipments to VisMin.

Discharged trips count under at destination port until they are delivered. Count trips, not STO rows, so a container with three STOs counts once.

A trip counts under the plant and destination of its primary STO, in its own month. Trips carried over from earlier months are shown separately. Clicking a number opens the Containers page with exactly the trips behind it, for users who may view containers.

### Full table and Excel export

The full table is read-only. It has one row for each item loaded on a trip, plus the items that have no trip yet. Each row links to its trip or STO.

- **Access:** `reports.view` opens the table, and `reports.export` allows the export. A branch user sees and exports only their own branch.
- **Rows filter:** all rows, trips of the chosen month, trips carried over, or items without a trip. Trips of the month has the same trips as the dashboard.
- **# of Trips:** shows 1 on only one row of each trip, so the sum of the column is the number of trips.
- **Remarks:** the last column, after the 35. It has the remarks of the container on each of its rows, such as late loading, vessel down, truck breakdown and co-load. Only users with `remarks.view` have it.
- **Export:** writes the filtered and sorted rows with all the columns the user may see, even when the screen shows fewer. Dates are real Excel dates. STO #, DR # and CV Ref. are text.
- **Large files:** up to 1,000 rows download at once. More rows are prepared in the background, up to 20,000 in one file. Each user has one prepared file, which only they can download, for one day.
- **Monthly report:** the dashboard has its own export with the same tables and totals. It is one sheet in the layout and colors of the monthly Excel file: warehouse status on the left, vessel status on the right.

## 8. Database

The 35 Excel columns are split across a few tables, so vessel and dates are stored once per trip instead of once per item.

### Core tables

An allocation links each item quantity to its trip.

| Table                  | What it holds                                                                       | Has many                                  |
| ---------------------- | ----------------------------------------------------------------------------------- | ----------------------------------------- |
| `stos`                 | STO number, source plant, destination, CRITICAL-RDD                                 | `sto_drs`                                 |
| `sto_drs`              | DR number, can be blank; TO_FOLLOW or AVAILABLE                                     | `sto_items`                               |
| `sto_items`            | Product and quantity; line number for repeats; Weeks Cover and STR Ref. of the item | `shipment_allocations`                    |
| `shipment_allocations` | Quantity loaded; PRIMARY or CO_LOAD                                                 |                                           |
| `shipments`            | One row per trip: CV, vessel, truck, dates, statuses                                | `shipment_allocations`, `shipment_events` |
| `monitoring_periods`   | One row per month; when it was closed                                               | `shipments`                               |
| `branches`             | Cebu, Iloilo, Cagayan; decides who can edit                                         | `shipments`                               |
| `shipment_events`      | Timeline of each movement and schedule change                                       |                                           |
| `sap_imports`          | One row per uploaded file; user, time and result                                    | `sap_import_rows`                         |
| `sap_import_rows`      | Match result, old and new value, user decision                                      |                                           |
| `sap_column_titles`    | Column titles the users chose, for the next SAP file                                |                                           |
| `replen_imports`       | One row per replen file; user, time, and number of STOs and containers added        |                                           |
| `report_exports`       | One row per Excel file prepared in the background; user, filters and status         |                                           |

Supporting tables are `products`, `source_plants`, `destinations`, `shipping_lines`, `truckers`, `shipment_modes`, `warehouse_statuses`, `pier_statuses`, `overall_statuses`, `users`, the role and permission tables, and `activity_log`. Each destination belongs to one branch.

### Where each Excel column goes

| #   | Excel column                 | Table                    | Entered by             |
| --- | ---------------------------- | ------------------------ | ---------------------- |
| 1   | Item Code                    | `products`               | Admin                  |
| 2   | Product Description          | `products`               | Admin                  |
| 3   | STO #                        | `stos`                   | Luzon or Planner       |
| 4   | DR #                         | `sto_drs`                | Luzon                  |
| 5   | STO Qty                      | `sto_items`              | Luzon or Planner       |
| 6   | Source Plant                 | `stos`                   | Luzon or Planner       |
| 7   | Destination                  | `stos`                   | Luzon or Planner       |
| 8   | Shipping Line                | `shipments`              | Luzon                  |
| 9   | CV Ref.                      | `shipments`              | SAP Excel              |
| 10  | # of Trips                   | Counted from `shipments` | System                 |
| 11  | Vessel                       | `shipments`              | Luzon                  |
| 12  | ETD                          | `shipments`              | Luzon                  |
| 13  | ETA Port                     | `shipments`              | Luzon                  |
| 14  | Latest ETD                   | `shipments`              | Luzon                  |
| 15  | Latest ETA Port              | `shipments`              | Luzon                  |
| 16  | ATD                          | `shipments`              | Luzon                  |
| 17  | ATA Port                     | `shipments`              | Branch                 |
| 18  | Discharged Date              | `shipments`              | Branch                 |
| 19  | Status at Pier               | `shipments`              | System, from the dates |
| 20  | Trucker                      | `shipments`              | Luzon                  |
| 21  | Plate #                      | `shipments`              | Luzon                  |
| 22  | Status at Warehouse          | `shipments`              | Luzon                  |
| 23  | CRITICAL-RDD                 | `stos`                   | Luzon or Planner       |
| 24  | SD Ref. (2nd Leg)            | `shipments`              | Luzon                  |
| 25  | Dispatch Schedule            | `shipments`              | Luzon                  |
| 26  | Transmittal Date             | `stos`                   | Luzon or Planner       |
| 27  | STO Date                     | `stos`                   | Luzon or Planner       |
| 28  | Booking Date                 | `shipments`              | Luzon                  |
| 29  | Date Dispatched              | `shipments`              | Luzon                  |
| 30  | Shipment Mode                | `shipments`              | Luzon                  |
| 31  | Source Area                  | `stos`                   | Luzon or Planner       |
| 32  | Plan to Dispatch Transmittal | `stos`                   | Luzon or Planner       |
| 33  | Weeks Cover                  | `sto_items`, or `stos`   | To confirm             |
| 34  | STR Ref.                     | `sto_items`, or `stos`   | To confirm             |
| 35  | Booking No.                  | `shipments`              | Luzon, for MCC         |

New fields outside the 35 columns are the SD Ref. of the first leg, call time from and to, remarks, dispatch remarks, delivered date, and notes on shipments.

### Database rules

- STO # is unique. DR # is unique when it is filled in.
- CV Ref. is indexed but not unique. Store a second, cleaned copy for searching.
- Do not make STO + DR + item code unique, because items can repeat.
- Save a trip change, its event and its history in one transaction.
- Add a version number to shipments to catch two people saving at once.

## 9. Tech stack and project setup

The system is one Laravel application with React screens. Versions were checked on December 23, 2026.

| Part                    | Use                        | Version                     |
| ----------------------- | -------------------------- | --------------------------- |
| Language                | PHP                        | 8.4 or later                |
| Backend                 | Laravel                    | 13                          |
| Database                | MySQL                      | 8.4 LTS                     |
| Bridge                  | Inertia.js                 | 3                           |
| Frontend                | React and TypeScript       | React 19                    |
| Design                  | Tailwind CSS and shadcn/ui | Tailwind 4                  |
| Login                   | Laravel Fortify            | Included in the starter kit |
| Roles and permissions   | Spatie Laravel Permission  | 8                           |
| Change history          | Spatie Laravel Activitylog | 5                           |
| Excel upload and export | Laravel Excel              | 4                           |
| Live updates            | Laravel Reverb and Echo    | Reverb 1                    |
| Large table             | TanStack Table             | 9                           |
| Background jobs         | Laravel queue on MySQL     | Included                    |
| Tests                   | PHPUnit                    | 12                          |

### Create the project

Install PHP, Composer, the Laravel installer, Node.js and MySQL first. Then create the app, and choose the React starter kit, MySQL and PHPUnit when asked.

```bash
laravel new sto-vizmin
cd sto-vizmin
composer require spatie/laravel-permission spatie/laravel-activitylog maatwebsite/excel
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan vendor:publish --provider="Spatie\Activitylog\ActivitylogServiceProvider" --tag="activitylog-migrations"
php artisan install:broadcasting --reverb
php artisan migrate

npm install @tanstack/react-table
npx shadcn@latest add table tabs badge accordion
npm run build
composer run dev
```

### After installing

- Add the HasRoles trait to the User model.
- Do not add a role or roles column to users, because it conflicts with Spatie. Add `branch_id` and `is_active` instead.
- Turn off public registration in `config/fortify.php` and remove its links from the React pages. The admin creates the accounts.
- Check permissions in policies on the server. Hiding a button in React is not protection.
- Use Form Requests for validation and Action classes for the business rules, so controllers stay short.
- Read SAP files in a queued job, so a large upload does not block the screen.

### Production on Laravel Cloud

Settings were checked in the Laravel Cloud documentation on December 25, 2026, but not yet on a real server.

| Part         | Setting                                                                                                                    |
| ------------ | -------------------------------------------------------------------------------------------------------------------------- |
| Environment  | `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` with https, `LOG_LEVEL=warning`. Keep a safe copy of `APP_KEY`          |
| Build        | `composer install --no-dev`, `npm ci --audit false`, `npm run build`, `php artisan optimize`                               |
| Deploy       | `php artisan migrate --force`                                                                                              |
| Database     | MySQL in the same region as the app. `SESSION_DRIVER`, `CACHE_STORE` and `QUEUE_CONNECTION` are `database`                 |
| Files        | A private bucket as the default disk. Do not set `FILESYSTEM_DISK=local`, because files on the server are lost on a deploy |
| Queue        | `php artisan queue:work` always running, with 512 MB of memory. Do not let it scale to zero                                |
| Live updates | A Reverb WebSocket application. Deploy again after attaching it, so the assets get its settings                            |
| Email        | Resend, or an SMTP account in the `MAIL_` settings. Without it, forgotten passwords are changed by an admin                |
| HTTP timeout | 60 seconds, for the replen upload and the smaller exports                                                                  |

The package for the bucket, `league/flysystem-aws-s3-v3`, is installed. Resend also needs `resend/resend-laravel`, which is not installed yet.

**First deploy**

1. Set `ADMIN_NAME`, `ADMIN_EMAIL` and a strong `ADMIN_PASSWORD`.
2. Run `php artisan db:seed --force` once. It adds the roles, the master data and one admin.
3. Log in, then remove `ADMIN_PASSWORD` from the settings.
4. Import the old data as in section 13, from an office computer that is connected to the new database. Turn on the public endpoint of the database only while it runs.

Start with an empty database. Do not copy a development one, because it has test accounts.

**Backup and restore**

- **Daily:** turn on automated backups for the database, and keep them for 30 days. Make one by hand before an import or a big update.
- **Restore:** a backup is restored into a new database cluster. Check it, connect the app to it and deploy again. Delete the old cluster only after everything is checked.
- **Test:** restore one backup before go-live, then once every three months. Compare the number of STOs, containers and history lines.
- **Files in the bucket** are not in the database backup. Keep the SAP, replen and old Excel files in the office too.

Sources: Laravel Cloud documentation, Laravel starter kits, Laravel broadcasting, Spatie Permission, Spatie Activitylog

## 10. Build order

Build the data and rules first, and finish each phase with passing tests before starting the next.

- [x] **Phase 1: Login and roles.** Done when an admin can create a Planner role on screen and give a user two roles.
- [x] **Phase 2: Master data.** Done when plants, destinations, branches, shipping lines, truckers, shipment modes and statuses can be added without code.
- [x] **Phase 3: STOs, DRs and items.** Done when an STO can be saved with a to-follow DR and with repeated items.
- [x] **Phase 4: Trips and allocations.** Done when one CV holds two STOs, and one item is split 600 and 400 across two containers.
- [x] **Phase 5: Dispatch plan.** Done when changing a truck or status on a trip updates every STO inside.
- [x] **Phase 6: Vessel dates and branch updates.** Done when Cebu can save an arrival, cannot edit an Iloilo trip, and Luzon sees the change without a refresh.
- [ ] **Phase 7: SAP Excel upload.** Done when all eight matching results pass using a real SAP file.
- [ ] **Phase 8: Dashboard and export.** Done when the December 2026 report matches the current Excel totals.
- [ ] **Phase 9: Move old data and go live.** Done when one full month runs in both Excel and the system with the same totals.

Change history is part of every phase, not a separate one.

## 11. To confirm

These do not block phases 1 to 4. Until they are answered, build with the assumption shown.

- [ ] Is DM01 the Kalawaan plant? Assumed yes, because NL01 matches the Marilao trips.
- [ ] What are Weeks Cover and STR Ref., and who enters them? Assumed optional text fields.
- [ ] Is a delivered date needed? Assumed yes.
- [ ] Does the Planner encode STOs, or only view them? Assumed they encode.
- [ ] Does ONSITE mean the truck is at the warehouse but has not left? Assumed yes.
- [ ] Can one truck have two trips with the same call time? Assumed yes, without a warning.
- [ ] Are repeated items under one DR correct, or double entries? Assumed correct.
- [x] What are the exact SAP Excel columns? The export of Dec 26, 2026 has “STO No”, “DR #” and “Cont. Van/ Plate No.” for the CV Ref. It has about one row per DR and no item code. The quantity is “Qty. in CAS”.
- [x] Which SAP column is the SD Ref.? “Shipment Doc” is the SD Ref. of the first leg, from the warehouse. The one of the second leg is entered by hand. See section 4.
- [x] Is the SD Ref. of the first leg one per container? Yes, in the export of Dec 26, 2026: 135 containers have 135 different numbers.
- [x] Does SAP write STO and DR numbers with zeros at the front? No, not in the export of Dec 26, 2026. 0080000001 and 80000001 are treated as different.

## 12. Replen upload

The Planner’s replenishment Excel file adds new STOs, so nobody types them again. This is not the SAP upload in section 4, which fills in the CV Ref. and first leg SD Ref. later.

1. Upload the .xlsx file, up to 10 MB. The system records who uploaded it and when.
2. Check the preview. Nothing is saved yet.
3. Choose the month and import. Everything is saved together, or nothing is.

### What the file adds

- New products, STOs, DRs and items, with Weeks Cover and STR Ref. per item.
- One container without a CV Ref. for each “# of CV” cell with a 1. Items beside one merged cell go in the same container.
- The day of the upload is the booking date of each container and the Transmittal Date of each STO. Both can still be changed. The STO date comes from the file.
- PLANNED DISPATCH SCHEDULE becomes the dispatch schedule of the container and the Plan to Dispatch Transmittal of the STO.
- Weeks Cover is saved per item. An STO without its own shows the lowest and highest of its items. A blank stays blank, and text that is not a number is not saved.
- The Planner’s remarks become the CRITICAL-RDD. Notes beside the table become the remarks of the container.

### Loading plan of a toller

The files of IPIC, TFAC, Innopack (MAIN-INNO) and Pet Plant (PTC), such as “STO LOADING PLAN DECEMBER 27, 2026 - IPIC”, are uploaded on the same page. The system knows them by the “# of trips” column, not by the file name.

- **“# of trips”** is used like “# of CV”: each cell with a 1 is one container without a CV Ref.
- **The container also gets** its shipping line, trucker, plate #, dispatch schedule, booking date, shipment mode, call time, status at warehouse and dispatch remarks from the file. “2GO/RNE” is the shipping line 2GO and the trucker RNE.
- **The remarks** in the file, such as URGENT or EARLIEST SAILING, become the dispatch remarks. They are only on the dispatch plan, not in STO monitoring. The notes of a replen file are in both.
- **The booking date** comes from the file. The Transmittal Date is still the day of the upload.
- **There is no STO date** in the file, so it stays blank. The month comes from the booking date, and can be changed before the import.
- **Items with 0 quantity** are not added. The preview shows their rows.
- **Rows with only an item code**, such as the CV references below the table, are not added. The preview shows their rows. Enter the CV Ref. on the Dispatch plan.
- **An unclear detail**, such as an unknown trucker, does not stop the import. The preview shows a warning.
- **DISPATCHED** needs a date the file does not have, so the container starts as NEWLY BOOKED.

### Export of a loading plan

**Export loading plan** on the dispatch plan makes the same file from the list on the screen, with its tab, search and filters.

- **One file for Kalawaan and Marilao**, such as “STO LOADING PLAN DECEMBER 26, 2026.xlsx”, and one for each toller, such as “STO LOADING PLAN DECEMBER 26, 2026 - IPIC.xlsx”. A co-load is in the file of the plant of its primary STO.
- **The date in the name** is the date of the plan, or the open day in **Dispatched**. In the other tabs it is the dispatch schedules of the containers, such as “DECEMBER 27&28”.
- **The columns and colors** are those of the team's file, with one merged “# of trips” cell for each container. The product description is hidden. A DR to follow is “TF”.
- **Up to 200 containers** are in one file.
- It needs `reports.view` and `reports.export`. A branch user gets only their own branch, and the remarks need `remarks.view`.

### Rules

- **Required columns:** Material, Product Description, STO Qty, STO #, DR, # of CV or # of trips, Source Plant and Destination. They can be in any order.
- **Plants and destinations** are found by code or name in Master data. PTC is also found as Pet Plant, and MAIN-INNO as Innopack. An unknown one stops the import.
- **One wrong row stops the whole file.** The preview shows its Excel row number.
- **STOs already in the system** are not added again or changed, so the same file is safe to upload twice.
- **An unclear “# of CV”**, such as blank or 2, adds the items without a container. The user loads them by hand.
- **Hidden sheets and hidden rows** are not included. The preview says how many rows were hidden.
- **“TO FOLLOW”** or “TF” in the DR column is saved as a DR to follow.
- **An upload can be removed** until it is imported.

The user needs `stos.manage`, `shipments.manage` and `branches.view_all`. Of the starting roles, only Monitoring and Admin have all three.

## 13. Old data import

The old monthly Excel files are imported once, with a command. It uses the same rules as the screens. Nothing is guessed: what is not clear is listed for a decision.

1. Make a backup of the database.
2. Put all months together in `storage/app/private/old-data/`, as .xlsx. The month must be in the name of the sheet or file, such as “December 2026”.
3. Run `php artisan old-data:import --user=email`. This is a dry run and saves nothing.
4. Read the report in `old-data/reports/`. Correct the Excel files or Master data, and run it again until it is right.
5. Run it again with `--save`, and answer yes.

### How rows become trips

- **Same month, same CV Ref.:** one trip. The vessel, dates and plate may be on one row only, but different ones are unclear.
- **A later month, same items and CV Ref.:** the same trip, carried over. It stays in its first month and takes the newer latest ETD, latest ETA, schedule and dates that were blank.
- **A later month, same CV Ref. with other STOs:** a new trip.
- **No CV Ref., vessel or other container details:** an item without a trip.
- **Anything else is unclear**, such as container details without a CV Ref., or an item with another CV Ref. in the next month. Add a “Container Group” column and write the same number on the rows of one container.
- **Each Excel row is one item line.** An STO on two containers becomes two lines, so the quantities stay as in Excel.

### Rules

- **An STO and all its containers are added together, or not at all.** One wrong row holds back only the group it belongs to.
- **STOs already in the system are skipped**, so running it again adds only what was corrected.
- **Plants, destinations, shipping lines, truckers, shipment modes and statuses** must be active in Master data. New products are added.
- **Dates saved as text** are read only when they can mean one date. 12/05/2026 is unclear.
- **Status at Pier comes from the dates.** DELIVERED needs a date, so add a “Delivered Date” column. Without it, an old trip stays open and is carried over every month.
- **Hidden rows are included**, and hidden sheets are not. The report says so.
- **Imported records** are marked in the change history, and the timeline of the trip shows the file and row.
- **The totals** of the files and the system are compared by month, source plant and destination.

The user in `--user` needs `stos.manage`, `critical_rdd.edit`, `shipments.manage`, `dispatch.manage`, `arrivals.update` and `branches.view_all`. Of the starting roles, only Admin has all of them.
