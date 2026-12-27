# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

**Primary: Monitoring (Luzon).** They run the shipments through the day: adding containers, keeping the dispatch plan, entering vessel dates, and uploading the replen, toller and SAP files. When a design choice has to favor one group, it favors them.

**Also:**

- **Branch users** in Cebu, Iloilo and Cagayan enter three dates for their own shipments: ATA Port, discharged and delivered.
- **Planners** add STOs with their DRs, items and CRITICAL-RDD.
- **Viewers** read the dashboard, the full table and the Excel exports.
- **Admins** manage users, roles and master data, and read the change history.

People open the system at work and at home, on whatever device they have.

## Product Purpose

STO VizMin tracks STO shipments from the plants in Luzon to Cebu, Iloilo and Cagayan de Oro, from the Planner's request to delivery at the destination warehouse. It replaces the monthly Excel file, the two dispatch sheets and the manual VLOOKUP.

Success means the monthly totals match the Excel report for a whole month, so the team can stop keeping the Excel file.

## Positioning

One record per container trip, shared by Luzon and the branches. A date saved by a branch appears on Luzon screens at once, and the overall status follows from the dates, so nobody chooses it.

## Operating Context

- Work arrives as Excel files: the Planner's replen file, the toller loading plans and the SAP export.
- Excel and the system run together for one parallel month, with totals compared every day at the cut-off time.
- The dispatch plan of a day can be printed.
- Reports are exported to Excel.

## Capabilities and Constraints

- **Responsive on any device.** Every screen must be usable on a phone, tablet, laptop and large monitor.
- **The dashboard layout stays the same:** the same tables, groups and order as the monthly report.
- The full table and its export have the 35 columns of the Excel file, with remarks last for users who may see them.
- Yellow marks a field the user can change. The user guide teaches this.
- Dispatch plan changes wait for **Save changes**, and all of them are saved or none. A container page saves each field right away.
- Screens show only what the user's permissions allow. A branch user sees only their own branch.
- A closed month keeps its trips and quantities. A delivered trip is locked.
- **Terminology:** STO, DR, CV Ref., SD Ref. (1st leg and 2nd leg), CRITICAL-RDD, ETD, ETA, ATD, ATA, ONSITE, co-load, toller, carry-over. Use these words as the team does.
- The full rules are in `docs/sto-vizmin-workflow.md`, and the steps for each role are in `docs/user-guide.md`.

## Brand Commitments

- Name: STO VizMin.
- Existing assets: the ship logo in `public/images/logo.svg`, with a theme that follows its colors in light and dark mode. The team has not said that these are fixed.

## Evidence on Hand

- Workflow, user guide and parallel month checklist in `docs/`.
- There are no testimonials, customer names or performance figures. Do not invent any.

## Product Principles

1. Monitoring's daily work comes first.
2. Every task can be finished on any device, not only viewed.
3. Numbers must be easy to compare with the Excel report.
4. Show what needs action before what is already done.
5. Keep the team's own words and the layouts they already know.

## Accessibility & Inclusion

No formal standard has been set.
