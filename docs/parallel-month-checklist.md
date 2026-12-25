# STO VizMin: checklist for the parallel month

For one full month, Excel and the system run together. Go live only when the totals are the same for the whole month.

Month: ______________ Person in charge: ______________

**Excel stays the official record during this month.** Enter every change in both, on the same day.

## Who does what

| Role       | Task                                                               | Name |
| ---------- | ------------------------------------------------------------------ | ---- |
| Monitoring | Enters containers, trucks and vessel dates in both. Compares daily |      |
| Planner    | Enters new STOs in both                                            |      |
| Branch     | Enters its three dates in the system, and sends them as usual      |      |
| Admin      | Checks the system each morning, fixes accounts and Master data     |      |
| Manager    | Reads the weekly result, and decides on the go-live                |      |

## Before the first day

- [ ] The real SAP file was tried, and 10 rows were compared with the VLOOKUP
- [ ] Old data was imported, and the monthly totals in its report are “Same”
- [ ] Source plants, destinations, truckers and shipping lines are complete in Master data
- [ ] Each person has their own account, and each Branch user has the right branch
- [ ] Each branch tried to enter and correct one date
- [ ] A backup was restored once on the real server
- [ ] Everyone has the [user guide](user-guide.md)
- [ ] The cut-off time for the daily comparison is agreed, for example 4:00 PM

## Every day

**Morning, Admin (5 minutes)**

- [ ] The site opens and you can log in
- [ ] There is a new backup from the last 24 hours
- [ ] No SAP upload or export is stuck on “Waiting” or “Failed”

**Cut-off time, Monitoring (15 minutes)**

1. Stop entering changes in both until you finish.
2. Open **Dashboard** and choose the month. Open the report of the Excel file.
3. Compare the numbers below, and write them in the log.

| Compare                                                                 | In the system                                                     |
| ----------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Trips and quantity: dispatched, for dispatch, newly booked              | Dashboard, warehouse status, total of each group                  |
| Trips: at port of origin, in transit, at destination port, delivered    | Dashboard, vessel status, total of each group                     |
| Trips carried over from earlier months                                  | Dashboard. They are separate, so do not add them to the month     |
| Containers dispatched today, with plate #                               | Dispatch plan of today                                            |
| 5 containers of today: CV Ref., STO #, DR #, quantity, vessel and dates | STO monitoring. Choose different ones each day, from all branches |

**After each SAP upload, Monitoring**

- [ ] **To decide** is empty, or the reason is in the log
- [ ] 5 saved rows have the same CV Ref. in SAP, Excel and the system

## Every week

- [ ] Export the full table of the month. Compare its total quantity and the sum of “# of Trips” with Excel
- [ ] Each branch checks its delivered containers of the week
- [ ] No container is marked **Same CV, to be reviewed**
- [ ] The manager reads the open differences

## When the totals differ

1. **Do not change a number just to make it equal.** Find the container first.
2. In the system, press the number that differs. It opens the containers behind it.
3. Filter Excel the same way, and compare the CV Ref. of both lists.
4. Find the cause in this table.

| Usual cause                                           | How to check                                  | Who corrects it          |
| ----------------------------------------------------- | --------------------------------------------- | ------------------------ |
| Entered in one only, or after the cut-off             | The container is missing in one list          | Who entered it           |
| Excel counts an STO row as a trip                     | One CV has several rows with # of Trips = 1   | Monitoring, in Excel     |
| A carried-over trip is counted in this month          | The trip has an earlier month                 | Monitoring               |
| A mixed container counts under another plant          | The system uses the primary STO, loaded first | Manager decides the rule |
| A schedule without a truck is “for dispatch” in Excel | The system counts only ONSITE                 | Manager decides the rule |
| A date or status was not updated                      | Open the container and look at its timeline   | Monitoring or the branch |
| Wrong quantity or CV Ref.                             | Compare with SAP                              | Monitoring               |
| The container is delivered and locked                 | The page says so                              | Admin                    |

5. Correct the wrong side on the same day, and write it in the log.
6. If the system counts wrong while its data is right, do not work around it. Send the CV Ref., the month, both numbers and a screenshot to the developer.
7. A difference that is open for more than two days goes to the manager.

## Daily log

| Date | Trips in Excel | Trips in system | Quantity in Excel | Quantity in system | Cause of the difference | Corrected by | Closed |
| ---- | -------------- | --------------- | ----------------- | ------------------ | ----------------------- | ------------ | ------ |
|      |                |                 |                   |                    |                         |              |        |

## End of the month: may we go live?

- [ ] The monthly report of the system has the same totals as Excel, in every row
- [ ] The last 10 working days had no difference caused by the system
- [ ] The next month started, and unfinished trips were carried over correctly
- [ ] No open difference is left in the log
- [ ] All branches entered their own dates for the whole month
- [ ] A backup from this month was restored and checked
- [ ] The manager agrees, with name and date: ______________

If one item is not met, run another month in both.

**On the first day of go-live:** make the Excel file read-only and keep it. Do not delete it.
