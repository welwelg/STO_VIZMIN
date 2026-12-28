# STO VizMin: user guide

Short steps for each role. Your account can have more than one role, and you only see what your roles allow.

- [For everyone](#for-everyone)
- [Planner](#planner)
- [Monitoring](#monitoring)
- [Branch](#branch)
- [Admin](#admin)
- [When something goes wrong](#when-something-goes-wrong)

## For everyone

**Log in**

1. Open the site and press **Log in**.
2. Enter your email and password. Use your own account only, because each change is saved with your name.
3. Forgot the password? Press the link on the login page, or ask an admin for a new one.

**Find a container**

1. Open **STO monitoring**.
2. Type an STO #, DR #, CV Ref. or item code. Spaces and hyphens in a CV do not matter. Choose a **Source plant** or **Destination** to see only its containers. Both stay when you open the **Full table**.
3. If it is not there, press **Search all months**.
4. Press the CV No. to open the container.

**See what others changed**

1. The number on the **bell** at the top right is how many containers others changed since you last opened it. It goes up by itself, without a refresh.
2. Press the bell to see each container, what changed, who did it and when. A red dot marks what is new to you.
3. Press a container to open it. Your own changes are not in the list. A branch sees only its own containers.

**Light or dark screen**

Press the **moon** or **sun** at the top right. This browser remembers your choice. To follow your computer or phone instead, choose **System** in **Settings**, **Appearance**.

**Change a value**

1. Press a yellow field. Only yellow fields can be changed by you.
2. Type the new value, then press Enter or leave the field. It is saved right away.
3. Press Escape to cancel.

**See and export the report**

1. Open **Dashboard** and choose the month.
2. Press a number to see the containers behind it.
3. Press **Export to Excel** for the monthly report. The file has the same layout as your monthly Excel file.
4. For all the columns of the Excel file, open **STO monitoring**, then **Full table**. Its **Export to Excel** uses the filters on the screen. A large file takes about a minute.

Without **STO monitoring** in your menu, open **Full table** from the menu instead.

## Planner

**Add an STO**

1. Open **STOs** and press **Add STO**.
2. Enter the STO #, source plant and destination.
3. Add the DR and its items. Leave the DR # blank if it is to follow.
4. Type the CRITICAL-RDD. It is saved exactly as you type it.
5. Press **Add STO** at the bottom.

**Change an STO**

1. Open **STOs**, search for it, open it and press **Edit**.
2. A quantity cannot go below what is already loaded in containers.
3. An STO that is in a container cannot be deleted.
4. The product of an item cannot change after its container is delivered. Ask an admin.

**Move an item to another DR**

1. Open the STO and press **Edit**.
2. On the line of the item, press **Move to DR**. Choose the DR, or **New DR**.
3. Type the DR # of the new DR, then press **Save changes**. An item that is already in a container stays in it.
4. When the last item leaves a DR, press **Remove DR**, or enter another item.

Planners do not add containers or upload the replen file. Monitoring does that.

## Monitoring

**Upload the replen file or a toller's loading plan**

1. Open **STO monitoring** and press **Upload replen**.
2. Choose the .xlsx file and press **Upload and check**.
3. Read the preview. If something is wrong, correct the Excel file and upload it again.
4. Choose the month and press **Import**. Uploading the same file again adds nothing twice.
5. The containers are now in **STO monitoring** and in the **Dispatch plan**. The day of the upload is their booking date and the transmittal date of the STOs. Both can still be changed. The STO date and Weeks Cover come from the file, and PLANNED DISPATCH SCHEDULE fills both the dispatch schedule and Plan to dispatch transmittal. What is blank in the file stays blank.

The loading plans of IPIC, TFAC, MAIN-INNO and PTC are uploaded the same way. Each 1 under **# of trips** is one container. The shipping line, trucker, plate #, booking date, shipment mode and call time also come from the file. Its remarks, such as URGENT or EARLIEST SAILING, are the **Dispatch remarks** of the container. They are only on the **Dispatch plan**, not in **STO monitoring**. These files have no STO date, so enter it later on the **Dispatch plan**. Items with 0 quantity and CV references written below the table are not added. Enter the **CV Ref.** on the **Dispatch plan**.

**Add a container by hand**

1. Open **STO monitoring** and press **Add container**.
2. Choose the month, then search for the STO.
3. Enter the quantity of each item inside. To split an item, enter only the part that is in this container.
4. Press **Add container**. To add another STO later, open the container and press **Load more**.

All STOs in one container must go to the same branch.

**Dispatch plan of the day**

1. Open **Dispatch plan**. The cards at the top show the containers and quantity at each status at warehouse: NEWLY BOOKED, ONSITE and DISPATCHED, with the quantity of each plant. Press **Tollers** to see Pet Plant, TFAC, Innopack and IPIC one by one. On a phone or tablet, press **Show quantity by plant** first. The cards follow the filters, but not the date.
2. **To dispatch** lists every container of the **Month** that did not leave yet. The page says when more are waiting in another month. For the plan of one day, choose the date.
3. Fill in the plate # and trucker on the line of the container. Each STO # is shown with its DR #. Press the arrow at the end of the line for the call time, dispatch remarks, remarks, vessel, booking and other details.
4. Set the status to **ONSITE** when the truck is at the warehouse.
5. When it leaves, click **Date dispatched** and choose the day in the calendar. The status at warehouse then changes to **DISPATCHED** by itself, and the container is **AT PORT OF ORIGIN** until it has an ATD. An ETD or ETA does not change the status.
6. Press **Save changes** at the bottom. Nothing is saved before that, and the container stays in the list. **Cancel changes** brings back the saved values.
7. After the save, a dispatched container moves from **To dispatch** to **Dispatched**.
8. Check **Late** and **No schedule yet** every day.
9. To find a container, type its STO #, DR #, CV Ref. or item code in the search beside the lists. If it is in another list, the page says which one. **Search all months** looks in the other months too.
10. Press **Print** for a paper copy.
11. Press **Export loading plan** for the Excel file of the list on the screen. Kalawaan and Marilao are in one file, and each toller has its own. Choose which one if the page asks. For a day that already left, open the day in **Dispatched** first. Save your changes before you export.

**Track what was dispatched**

1. In **Dispatch plan**, open **Dispatched**. It has one line for each day that containers left, the latest day first, with their source plants.
2. Click a day to see its containers under it, or choose the **Tracking date**. The other days stay in the list. Click the day again to close it.
3. Filter by plant or destination as usual. The plan ends when the container is dispatched. To see if it is in transit, at port or delivered, open **STO monitoring**.
4. If the date is wrong, correct it here and press **Save changes**. A container without a date goes back to **To dispatch**.

**Update several containers at once**

1. In **Dispatch plan**, choose the filters, then tick the containers, or tick the box at the top to select all on the page.
2. Change the trucker, status, schedule or date dispatched in one of them. All the ticked ones get the same. Press **Save changes**.
3. For other details, such as the vessel, press **Update selected** and fill in only what they have in common. Blank fields stay as they are.
4. Press **Update**. If one container cannot be saved, none are, and the message names it. **Update** saves at once, without **Save changes**.

The plate #, CV Ref., booking no. and remarks are changed one by one.

**Remarks of a container**

1. Open the container. **Remarks** is at the top of the box with its STOs.
2. Type what happened, such as late loading at Marilao, vessel down, truck breakdown or co-load. Leave the field to save it.
3. It is shown in the last column of the **Full table** and in its Excel file, on every row of the container.

Only users with the permission **See remarks** see them. The Planner does not have it. The admin can change this in **Roles**.

**Vessel dates**

1. Open the container, or **Vessel and booking** in the **Dispatch plan**, and enter the vessel, ETD and ETA port.
2. The first ETD and ETA cannot be changed. When the schedule moves, use **Latest ETD** and **Latest ETA port**.
3. Open the container and enter the **ATD** when the vessel leaves. The branch can then enter its dates.

**Upload the SAP file**

1. Open **SAP upload**, choose the .xlsx file and press **Upload and compare**.
2. If it asks, choose which column is which. It remembers this for the next file.
3. Look at **To confirm**. These are clear. Check how many replace a saved value, because SAP always wins.
4. Press **Confirm … clear matches**. All of them are saved.
5. Open **To decide** and answer the rest one by one. Nothing is chosen for you.

SAP fills in only the **CV Ref.** and the **SD Ref. (1st leg)**, which is the “Shipment Doc” of the warehouse. Enter your own **SD Ref. (2nd leg)** by hand in the container. SAP never changes it. Enter a **DR #** that is to follow by hand, in the container under **DR #**. When SAP has a DR for it, the row in the comparison shows the number.

**Same CV twice in one month**

1. Open **STO monitoring**, then **Needs action**.
2. Open a container marked **Same CV, to be reviewed**.
3. If it is correct, press **Reviewed, approve**. If not, correct the CV Ref.

**Close a month**

1. Open **STO monitoring** and choose the month.
2. Press **Close month**, then **Close month** again to confirm. No month closes by itself.
3. Its number of trips and quantity now stay the same. Containers cannot be added, loaded, moved or deleted in it.
4. **STO monitoring** and **Dispatch plan** now open with the next month. Upload the new replen there: its month is already chosen. Each month lists only its own containers.
5. The closed month is now a folder in **Closed months**. Open it for its STO monitoring, dispatch plan, full table and dashboard.
6. A month can be closed while containers are still at port or in transit. Their dates and details can still be saved. Until all are delivered, the month also stays in the **Month** filter, marked **(closed)**. In the next month, **Show carried over** in **STO monitoring** lists them.
7. To change something else, open the month in **Closed months** and press **Reopen month**, then close it again.

**After delivery**

When the branch confirms the delivery, the container is locked. You cannot change its load or details, or delete it. The CV Ref. and SD Ref. (1st leg) can still come in from SAP. For another correction, ask an admin.

## Branch

You see only the containers of your own branch.

**Enter a date**

1. Open **Branch arrivals**. It lists the containers that need a date from you.
2. Check the CV Ref. and STO #.
3. Enter the date it asks for: **ATA port**, then **Discharged date**, then **Delivered date**.
4. Press **Save**. Luzon sees it at once.

A date cannot be in the future, or earlier than the one before it. A container is finished only after you enter the delivered date.

**Correct a wrong date**

1. Press the CV No. to open the container, or find it in **STO monitoring**.
2. Press the yellow date and enter the right one.
3. Type the reason and press **Save**. The old date, the reason and your name stay in the history.

You can correct the three dates even after delivery. If the vessel, quantity or another detail is wrong, tell Monitoring. After delivery, tell an admin.

## Admin

**Add a user**

1. Open **Users** and press **Add user**.
2. Enter the name, email and first password. Give the password to the user in person or by phone.
3. Tick the roles. Anyone who enters arrival dates also needs a **Branch**.
4. Save. They can log in right away.

**When a user leaves**

1. Open **Users**, press **Edit** and untick **Active**. They are logged out at once.
2. Do not delete the account, so their name stays easy to find.

**When a user cannot log in**

- **Forgot the password:** press **Edit** and type a new one.
- **Asked to verify the email:** press **Edit**, check the email and save. This also verifies it.

**Change what a role can do**

1. Open **Roles**, press **Edit** and tick the permissions.
2. The change applies at once to everyone with that role.

Two permissions need care:

| Permission                 | What it allows                                                                                                           |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------ |
| Correct saved branch dates | Change a saved ATA port, discharged or delivered date, with a reason                                                     |
| Change delivered trips     | Change the load, month and details of a delivered container, or delete it. It also needs the normal permission for those |

**Master data**

1. Open **Master data** and choose a list, such as Truckers, Shipment modes or Destinations. It is then a choice on the containers.
2. Add, edit or deactivate a record. One that is in use cannot be deleted.
3. A destination that already has STOs cannot move to another branch. Add a new destination instead.

**See who changed something**

1. Open **History**.
2. Filter by user, date or type of record. Nobody can edit or delete it.

## When something goes wrong

| What you see                                                 | What to do                                                                            |
| ------------------------------------------------------------ | ------------------------------------------------------------------------------------- |
| “Someone else changed this container first”                  | Check the newest values on the page, then enter your change again                     |
| A field is not yellow                                        | Your role cannot change it, or the container is delivered. Ask Monitoring or an admin |
| A container cannot be loaded, moved or deleted               | Its month may be closed. Monitoring can reopen it in **Closed months**                |
| A container is missing                                       | Press **Search all months**. A branch sees only its own containers                    |
| A file stays on “Waiting” or “Reading” for over five minutes | Tell the admin. The background worker may be stopped                                  |
| A new date does not appear by itself                         | Refresh the page. If it keeps happening, tell the admin                               |
| “404 Not Found”                                              | It was deleted, or it belongs to another branch                                       |
| The site does not open                                       | Tell the admin. Keep a list of your changes, and enter them later                     |
