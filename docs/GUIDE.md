# JDOSS CMMS · The workshop guide

**Version 1.0.6** · [Overview](../README.md) · [Install](INSTALL.md) · [Manage accounts and settings](ADMIN.md)

**New to the system?** Start with the first three rows. You do not need to learn every screen before doing your first job. The pictures use a fictional factory. Your equipment and the buttons you are allowed to use will be different.

| I want to… | Open this section |
|---|---|
| Get in and find my way around | [Start here](#start-here) |
| Tell maintenance something is wrong | [Report a fault](#report-a-fault) |
| Find my next job and start it | [My work](#my-work) |
| Tick checks, enter time, use a part or add a photo | [Record the work](#record-the-work) |
| Pause, finish or sign off | [Finish a job](#finish-a-job) |
| Work somewhere with poor signal | [Offline work](#offline-work) |
| Issue work to someone or show the shift board | [Work orders](#work-orders) · [Workshop display](#workshop-display) |
| Find a machine, part list, warranty or QR label | [Assets](#assets) · [Import and bulk changes](#import-and-bulk-changes) |
| Add an inspection, reading, manual or breakdown | [Equipment records](#equipment-records) · [Downtime](#downtime) |
| Set up a service or book a team | [Preventative maintenance](#preventative-maintenance) · [Planner](#planner) |
| Check stock, order parts or book a delivery | [Stores](#stores) |
| Check a permit, qualification, contractor or project cost | [Management](#management) |
| Review performance or export figures | [Reports](#reports) |
| Get help with a missing button or a mistake | [Help](#help) |

> **Danger now?** Follow your site emergency procedure and contact the responsible person directly. Do not wait for an alert or email. A green status or an issued permit on a screen cannot confirm that a machine is safe. Follow your authorised isolation, lockout and handback procedures.

## Start here

### Sign in

1. Ask your supervisor for the site’s web address and your own account. Open the address in your phone or computer’s web browser. Save it as a bookmark.
2. Type your email and password. Select **Sign in →** once. If given a temporary password, choose a private replacement when asked.
3. If asked for a code, open the authenticator app on your phone and enter the six digits for this account. If the code just changed, use the new one. For first-time pairing see [the illustrated instructions](INSTALL.md#first-sign-in).
4. Check the **site name** at the top. If you work at more than one site, select the right one before entering anything. On a phone open the menu to see the screen names.

![Dashboard showing the selected site, Report fault button and alerts above the work list](screenshots/view-dashboard.png)

**Dashboard** is the handover screen. Select an alert such as **Assigned to me** or **Overdue jobs** to see the records behind the number. Check **New faults** before allocating work. The chart shows work created and completed. Change the date range to compare activity. Counts depend on your site and access. Alerts refresh roughly every 30 seconds while connected.

### How to use the controls

- **Select** means tap once on a phone or click once with a mouse. **Assets → New asset** means open Assets first, then select New asset.
- An **asset** is a machine or item you maintain. **AST** is its reference. **WO** is a work order, the numbered job you actually carry out. A **service request** tells someone help is needed. It may still be waiting for a job number.
- A star **\*** means you must fill in that box. Select a date with the calendar. Check the day and month. Use the time zone printed beside a time box.
- To find a machine or job, type part of its name into the selection box. Pick the matching line. If names repeat, compare the number and location. Never pick a similar machine just to get past the screen.
- Choose **Save** once. Wait for the form to close or a confirmation. If it stays open, scroll back and read the message next to the field. **Cancel** on an entry form leaves the record unchanged. **Cancel order** is a separate manager action.
- To get back to the list, close the detail panel. If asked about unsaved changes, stay on the form to finish or discard only if you are sure. On a computer Esc closes a panel. A browser refresh can lose unsaved text.
- The sun or moon changes the colour theme on this device. Use your profile settings to change your password. **Sign out** when leaving a shared computer.

## Report a fault

**Example** · The cooling pump is making a scraping noise. You want the right engineer to find the right machine.

![New service request with title, asset, priority, notes and optional photo](screenshots/view-service-requests.png)

1. Select **Report fault** at the top of the workspace. If your account only shows requests, use **Service requests → New service request**.
2. In **Name / title** type something short and specific, such as “Cooling pump CP-07 scraping on start”. Choose **Asset**. If you cannot identify it, explain exactly where it is in Notes.
3. Choose **Priority** using your site rules. The choices are Low, Normal, High and Emergency. For an emergency also follow the site call-out procedure immediately.
4. In **Notes** give the location, when it started, what you saw or heard and whether production has stopped. Avoid guesses about the cause. Add a photograph only if safe and allowed.
5. Select **Save**. Open **Service requests** and find the title. If the application says the photo failed, check the list before reporting again. While a request is still **Submitted** without a picture, open it and use **Add a photo**.
6. Note the reference. Look under **Updates** for changes. Open the request and check the reason if it was rejected or cancelled.

| Status | What it means |
|---|---|
| Submitted | Waiting for review |
| Accepted | A manager has made a work order |
| Completed | Repair recorded, waiting for closure |
| Resolved | The manager has closed the linked work |
| Rejected or Cancelled | No further work under this request. Read the reason and speak to the supervisor if the fault remains. |

**Managers** · Open **Service requests**, filter to **Submitted** and check for duplicate reports. Select the request and choose **Create work order**. Open the resulting order, choose **Edit**, set an eligible person and due date, and save. If the request is a duplicate, choose **Reject request**, enter the existing reference as the reason and **Confirm**. A rejected report stays in history.

## My work

![My work with two assigned orders and the Field updates area underneath](screenshots/view-my-work.png)

1. Open **My work**. It includes jobs where you are the lead or an additional team member. Check urgent jobs and due dates first. Select **Active** to hide finished work.
2. Select the job name or card. On a phone scroll down inside the job if a button is outside the screen. Tap the tab name to change what you see.
3. Compare the asset number, location and instructions with the equipment in front of you. If they disagree, stop and contact your supervisor.
4. Read any permit details on **Job sheet**. Check the hazards, controls, isolation, protective equipment and validity with the responsible person. If permission is missing, expired or suspended, do not start.
5. When authorised and ready, select **Start**. The job should now say **In progress**. If it says **On hold**, check why before choosing **Resume**.

![Open job WO-0015 for the cooling pump with Start at the bottom](screenshots/view-job.png)

**Starting the job does not start your labour timer.** If you are timing your work, open **Labour** next.

## Record the work

### Job sheet and Checklist

Open **Job sheet** to reread instructions. **Print sheet** opens the print window. **Job link** gives a link for someone who already has access. A printed copy may be out of date. Verify current controls before acting.

1. Select **Checklist** while the job is in progress.
2. Read one task. Do the work under your site procedure, then tick that task. Wait for it to save.
3. Repeat for each completed check. If a required check cannot be carried out, leave it unticked, explain why in Notes and contact the lead. Never tick it just to finish.
4. Managers can enter a required task and use **Add task**. Procedure-generated tasks belong to this job’s saved revision.

### Labour

![In-progress job with total logged minutes, Start timer and Log time](screenshots/labour.png)

1. Select **Labour → Start timer**. Check for **Running** beside your name. You may have one running timer across all sites.
2. At a break or when finished, return to this job and choose **Stop timer**. Check the minutes. Each person stops their own timer. A partial minute rounds up.
3. If you worked without a timer, enter the missing **minutes** and choose **Log time**. For an hour and a half enter **90**. Do not enter time already recorded by a timer.
4. For a wrong entry, tell a manager the job, person, correct minutes and reason. On an unfinished job the manager asks the worker to stop any running timer, opens **Labour → Correct time**, enters the corrected total minutes for that entry and reason, then **Save correction**. Check the new total.

### Team

The lead is the person in **Assigned to**. For a helper, a manager opens **Team**, picks **Choose team member → Assign** and checks their name appears. Use **Remove** to take an additional member off. Stop timers and unschedule a booking before changing crew. Edit the main order to change the lead. Rebook after a change.

### Materials

![Materials showing a part selector and Issue stock button](screenshots/materials.png)

1. Check you have the correct WO number. Select **Materials** and choose the exact part. Compare its code, available balance and reservations.
2. Enter the quantity used as a **positive number** here. For two bearings enter **2**. Select **Issue stock** once.
3. Check the job’s materials and stock movement before issuing more. If you picked the wrong part, ask stores to reconcile it. Do not issue it a second time or alter a count to hide an error.

### Notes and Files

- **Notes** · Type the progress update and choose **Add note**. For example, “Guard inspected. Waiting for SP-100 from stores. Handed over to evening shift.” Check the note appears.
- **Files** · Choose the file, give it a clear caption and select **Upload file**. Open the picture or download the file afterwards to check it. Use PDF, text, JPEG, PNG or WebP up to 24 MB for a job. Photos must be within 64 megapixels. Large images can take time. Let the browser retry.
- Before sharing a photo, check what is visible behind the equipment. Removing image metadata cannot hide faces, names or screens in the picture. Ask a manager to remove an accidental upload.

## Finish a job

### Pause and resume

1. Explain the reason in **Notes**. Ask every crew member to stop their timer.
2. Select **Pause**. Check for **On hold**. If equipment is still unavailable, keep its downtime record open.
3. When allowed to continue, recheck instructions and any permit. Choose **Resume**, then start a new labour timer if needed.

### Complete the work

![Complete work order with Labour hours and Work performed marked as required](screenshots/complete.png)

1. Confirm the work and site handback steps are finished. Stop all timers. Check tasks, parts, files and notes. If the machine has returned to service, [end its downtime](#downtime) separately.
2. Select **Complete**. Enter total **Labour hours** for the whole crew. Two people working 45 minutes each have 90 minutes in total. Enter **1.5** hours. The total must cover all logged time.
3. In **Work performed** state what you found, what you changed, the checks made and what remains. For example, “Changed the damaged seal. Checked for leaks during the agreed test. No leak seen. Recheck next shift.”
4. Add **Failure mode** (what failed) and **Root cause** (why it happened) if known. A manager may see other costs. Leave out stock and charges already entered.
5. Select **Save**. Look for **Completed**. This tells the reporter the work is complete. It may still need verification.

### Verify, correct or cancel

- **Close** · A manager opens **Waiting for sign-off**, reviews the job sheet, evidence, labour and materials, then selects **Close** after verification. With independent sign-off enabled, a different manager or administrator must close it. The linked request becomes Resolved. This records the accounts involved.
- **Reopen work** · For a mistake before closure a manager opens the Completed job, selects **Reopen work**, enters a reason and confirms. Check the new status and any permit before further work. Correct the record and complete it again. The reporter receives an update.
- **+ Follow-up work order** · For separate work, open the original job, select this button, check the linked asset and enter the new scope, priority, assignee and due date. Save and note both numbers. Preserve a closed job’s history.
- **Cancel order** · For an unfinished job created in error, a manager selects **Cancel order**, enters the reason and confirms. It stops timers, suspends outstanding permits, releases bookings and reservations, and updates the request. Notify people directly. Posted costs and stock movements remain. Reconcile actual parts with stores.

## Offline work

Use a private device and a secure connection. Offline mode supports limited updates. You need a live connection to verify permits, start or finish work and confirm server changes.

![Phone work list with priority, status and deadline on the cards](screenshots/phone.png)

![Field updates with the offline save and sync controls](screenshots/field.png)

1. **Before losing signal**, open **My work**. Find the page containing the assigned job. Scroll down to **Field updates**. Choose **Save assignments for offline notes**. Wait for confirmation. This saves the current page’s job numbers with your user and site identifiers.
2. **If you reopen offline**, open the saved home address and choose the correct job number. Enter a note. A saved number does not contain a complete job sheet.
3. **If the tab is still open**, choose **Assigned work**, enter a **Field note** and select **Save field note**. The open tab can also queue checklist updates and field photos. Supported phone images up to 32 MB are resized into JPEGs below 2 MB. Keep one tab open.
4. **Back in range**, return as the same employee at the same site. Wait for automatic retry or choose **Sync now**. Check the live job and pending list. An update that is still queued has not been confirmed by the server.
5. If a conflict appears, reread the live job. Check assignment, completion, permit and checklist changes. Re-enter valid information only after checking it is missing. Use **Discard** only for an update you no longer need.
6. Sync before signing out or clearing browser data. Pending notes and photos can remain after logout. Use **Forget job numbers** before handing over a device. Check separately that the queue is empty.

## Work orders

![New work order with required title, kind, priority and due date](screenshots/view-work-orders.png)

1. Search **Work orders** for the equipment and symptom first. Check the site and status filter. Select a column heading to sort, or **Sort by** on a phone. **Next page** continues the results. **CSV** exports the matching list in the chosen order.
2. Select **New work order**. Give the action a clear name, choose the asset and choose a kind. Use **Reactive** for a fault, **Preventative** for servicing, **Inspection** for a check, **Installation** for new equipment or **Improvement** for a change.
3. Set priority and due date. Choose an active person at the site who can receive work. An engineer creating an order is assigned to it. Managers can leave work unassigned while planning.
4. If appropriate, select the project, estimated hours and instructions. Select **Save**, reopen it and check the details. Add the team and tasks. The due date is the deadline. A booking is a separate decision in Planner.

### Workshop display

![Workshop display cards grouped by status with priority and due date](screenshots/view-workshop-display.png)

Select **Workshop display** for the handover board. Check today’s bookings first, then the priority, number, due date and person on each card. Use search and page controls to find other work. Open the job to agree the next action. Refresh or return to the board to check changes. Use an authorised screen and sign out when unattended.

## Assets

### Add a location and machine

![Locations with a separate row for each area of Bristol Works](screenshots/view-locations.png)

1. Managers open **Locations → New location**. Enter an area such as “Packing line”, add directions in Notes and **Save**. Check for an existing location first.
2. Open **Assets → New asset**. Enter the equipment name and location. For a component, choose its **Parent asset**. For a whole machine leave Parent blank.
3. Record category, serial number, manufacturer and model from the plate. Set **Criticality** for the impact of failure, **Condition** for its present state and **Status** for whether it is in service.
4. Scroll down. Add commissioning, warranty and replacement dates, purchase and replacement costs if authorised, specifications and notes. Choose **Save**, open the record and check its new AST number.

![Asset creation form showing location, parent, identification and condition fields](screenshots/view-asset-form.png)

### Find it again

Scan the QR label with the phone camera and open the trusted site address. Sign in if asked. Alternatively go to **Assets** and type the name, serial or printed reference such as **AST-0021**. Select a category or status to narrow the list. Clear old filters if a machine is missing. Check the location and serial before acting.

![Asset detail for a boiler with its equipment reference, QR code and tabs](screenshots/view-detail.png)

Choose **Hierarchy → Expand all** to see which components belong to each machine. Choose **Collapse all** to go back to the top level, then **List** to use filters again. For warranty checks select **Expired or due within 30 days**. Use **Clear warranty filter** afterwards.

Under **Edit → Technical specifications**, choose **Add field**. Put “Power” in the field name and “15 kW” in its value, for example. Keep the units with the number. Save and reopen Specifications to check.

On a phone use **Section** for the same choices as the tabs.

| Section | What to do |
|---|---|
| Overview and Specifications | Compare the nameplate with the record. Managers use **Edit** for corrections. Use **Duplicate** for a similar machine, then change all identifying details before saving. |
| Components | Open the parent or a child. Choose **Add component** from the parent to record a new child. |
| Work orders, PPM and History | Check earlier repairs and future servicing. Use **More orders** for older jobs. Use **Report fault** or **New work order** to carry the equipment into a new record. |
| Parts | Managers choose **Compatible part**, set **Quantity required**, then **Save part**. This is a parts list only. Reserve in Inventory or issue on a job. |
| Readings, Downtime and Documents | Open a linked record or use **Add record** where offered. Search the dedicated register for older entries beyond the recent history. |
| Costs | Review purchase, replacement and site maintenance amounts including job costs and materials. Check project and part postings before drawing conclusions. |
| Photographs | Select a JPEG, PNG or WebP, enter a caption and choose **Upload photograph**. Check it appears on the correct asset. |
| Warranty | Check provider and expiry before agreeing to a paid repair. Record the claim reference and details with **Record claim**. |
| Activity | Check the history of changes when something looks wrong. |

**Print a label** · Select **Print label**, choose the correct printer and test one print. Scan it from a second authorised device. The QR code opens the signed-in record at the printed host. The Code 128 barcode contains the AST reference. Agree a permanent HTTPS address before printing a batch.

**Move or retire** · Use Edit for a location change within the same site. For a different site, check unfinished work and component links, review photos and get approval. Choose **Transfer**, select the destination and enter a reason. Read the warning before **Confirm transfer**. Photographs move, old history remains at the original site, and parent, location and compatible part links clear. Check paused plans and triggers and rebuild the required links at the destination. For retirement, review open commitments first, set the status and actual retirement date, then verify recurring work has stopped.

### Import and bulk changes

![Assets with search, category, status, import, export and selection controls](screenshots/view-assets.png)

1. Managers select **Assets → Import → Download template**. Work in a copy. Keep the headings. Enter one machine per row and include its name. Use text for serial numbers with leading zeroes. A blank criticality defaults to Normal and status to Operational.
2. Use CSV or the first worksheet of an XLSX file. Keep to 5,000 rows and 5 MB. Use dates such as 2027-04-03. If using 03/04/2027, choose the correct day-first or month-first interpretation. Check amounts containing currency signs or thousands separators.
3. Select **Source file**. Check the row count and preview, including parent references and locations. Missing location names can create new locations. Parent references link rows in the same file.
4. Choose the import button showing the number of assets. Review existing matches by serial or name and location. **Skip assets already here** avoids duplicates. Use **Add them again** only for genuinely separate equipment. A serial must remain unique. An invalid row stops the batch.
5. Check a sample of the new AST references and links. Exported rows can be imported at another site and receive new IDs. Engineer exports omit costs.
6. To change several records, filter first. Tick the intended rows. Selecting the page and then **Select all … matching assets** can include other pages. Check the count. Choose criticality, condition, category, location or status, choose the value and **Apply changes**. If the selection changed, review it again. Select **Clear** when finished.

## Equipment records

### Inspections

![Inspection form with a blank result to choose](screenshots/view-inspections.png)

1. Select **Inspections → New inspection**. Name the check and choose the exact machine.
2. Record the actual result, **Pass** or **Fail**. Say what you checked, what you measured and what was outside limits. Select **Save**.
3. A failed inspection creates a high-priority corrective work order due today. Tell the responsible manager. Search for **Corrective work** before raising another order. The manager must assign it. Follow the site rules for unsafe equipment immediately.

### Meter readings

![New meter reading with separate reading and unit fields](screenshots/view-meter-readings.png)

1. Read the meter at the machine. Check whether it shows a total or a change. Use the measure your maintenance plan expects.
2. Select **Meter readings → New meter reading**. Choose the correct asset. For a run-hours meter, for example, enter **Run hours** in Name / title, **1150** in Reading and **h** in Unit. Follow the exact name and unit used by your site.
3. Check the decimal point before **Save**. A reading can create a job immediately. If it is wrong, tell the planner before entering another one.
4. For a trend open the asset’s **Readings** section. Choose the meter on the chart. Points follow entry order. The spacing between points does not tell you how much time elapsed. Use the register’s **CSV** for a longer review.

### Documents

![New document form with file and optional equipment link](screenshots/view-documents.png)

Select **Documents → New document**. Give the file a recognisable name and revision, such as “CP-07 service manual rev 3”. Link the asset, choose the file, add notes and **Save**. Use PDF, JPG, PNG or plain text up to 10 MB here. Open the record and use **Download file** to check it. For a machine-specific manual you can also start at **Assets → machine → Documents**. Check the revision before use. Managers can **Delete document** after checking your retention rules.

## Downtime

**Record when production lost the machine, even if nobody has started the repair yet.** This is separate from your labour timer.

![New downtime event with a local start and an optional end time](screenshots/view-downtime.png)

1. Choose **Downtime → New downtime event**. Give the stop a clear name and select the affected asset.
2. Choose **Unplanned** for unexpected stops, **Planned** for agreed outages or **Unclassified** if still under review. Choose the best cause, such as Electrical or Mechanical. Use Unspecified if it is unknown.
3. Enter the actual **Start** in the time zone printed beside it. If the machine is still down, **leave End empty**. Add a useful note and **Save**. Never guess a future finish.
4. When service resumes, find the original row. The reporting engineer can finish their open event. Select **Edit**, enter the actual end and save. A manager can correct other entries. Do not create another event to stop the first one.
5. Check the duration. For example, a stop at 09:10 restored at 10:40 is **1.5 hours**, even if you worked only the last 20 minutes. If clocks changed during the stop, check the recorded instants with a supervisor before changing the times.

**Review losses** · Set the date range, equipment, classification and cause in Downtime analysis. Use **Last 30 days** or **Reset** to return to a wider view. Select a bar for a high-loss asset. Overlapping time on one machine counts once. Two machines stopped for an hour count as two asset hours. Table search narrows the rows and CSV without changing the analysis totals. Exported events keep their original start and end.

## Preventative maintenance

**PPM** means planned preventative maintenance. Use these screens if you organise recurring work. A procedure says *what to do*. A schedule or meter trigger says *when to raise a job*. Planner says *who will do it and when they are booked*.

### Procedures

![Procedure form with one mandatory task per line](screenshots/view-procedures.png)

1. Select **Procedures → New procedure**. Use a name the team will recognise, for example “Monthly pump check”.
2. Enter one required task on each line. For example, put “Record running hours” on one line and “Record inspection result” on the next. Use the site-approved work instruction for the actual method.
3. Add estimated hours and notes. **Save**. Select this procedure when you create a plan or trigger.
4. To revise it, open it, choose **Edit**, update the text and save. Only future orders get the new revision. Review already issued jobs separately if an instruction changed.

### PPM schedules

![Maintenance plan form with cadence, interval, lead time and due date](screenshots/view-plan.png)

1. Choose **PPM schedules → New maintenance plan**. Enter a title, select the asset and the procedure.
2. Choose **Fixed** to keep the original timetable, even if a service is late. Choose **Floating** to count the interval from the completed service. A floating plan waits for completion before issuing the next job.
3. Enter an interval and its unit. For quarterly work enter **3** and **Months**. For annual work enter **12** and **Months**. A fixed schedule anchored to 31 January uses February’s last day and returns to 31 March.
4. **Generate ahead (days)** means how early to put the order in the list. For work due 20 June with 7 days’ notice, expect the job from 13 June. The due date remains 20 June. A floating lead must be shorter than the interval. Allow 28 days per month when checking the limit.
5. Enter the next genuine **Due date**. Check the year carefully. Select the assignee and **Active** or **Paused**. Add notes and select **Save**.
6. In **PPM schedules** choose **Show 12-month forecast**. Check the coming months for workload. Only the next known floating occurrence is included. Meter work and past dates are excluded.
7. The scheduler checks hourly. **Generate due work** runs it now for the selected site and can create real orders. Check the plan and the work list first.

![PPM register with next due dates, forecast and Generate due work](screenshots/view-ppm-schedules.png)

![Twelve-month forecast showing expected jobs and estimated hours](screenshots/forecast.png)

**If a plan pauses unexpectedly** · A fixed plan more than 31 occurrences behind is held for review. Open it and check the due year, interval and lead time. In **Edit**, tick **Reviewed · keep this plan paused** if it should remain paused. Otherwise correct the plan, select Active and save. Check that only the intended work appears.

**If jobs were created by mistake** · Pause the plan first. Open **Review unused jobs**. Compare every listed ID and due date. The cancellation can affect up to 1,000 unused jobs. Supply a reason and confirm only when the list is right. Review booked jobs and those with activity or commitments individually. Cancelling preserves the occurrence date to prevent duplicate generation.

### Meter triggers

![Meter trigger with matching meter name, unit, threshold and repeat increment](screenshots/view-meter-triggers.png)

1. Choose **Meter triggers → New meter trigger**. Name the rule, select the asset and copy the reading name and unit exactly. For the earlier example use **Run hours** and **h**.
2. Enter the next threshold. Set a **Repeat increment** for continuing service or leave it blank to pause after one job.
3. Choose a procedure, assignee and Active status, then save. A matching **new** reading at or above the threshold generates an order. Earlier readings are not replayed.
4. A threshold of 500 and increment of 500 followed by a reading of 1,150 creates one job. The next threshold becomes 1,500. Check both the work order and the new threshold.

Calendar plans and meter triggers work independently. If you set up both, each can create work. Review them together after an asset transfer, meter replacement or retirement.

## Planner

![Weekly planning grid with team capacity, available hours and bookings](screenshots/view-planner.png)

If you see a simple week view, use **Previous**, **This week** and **Next** to move between weeks. Select a card to read the order. Booked work uses the appointment day. Unbooked work uses the due day. The booking and shift controls below are for managers and administrators.

### Set hours and leave

1. A manager opens **Planner → Availability** or selects a team member’s name. Check the person, site and zone.
2. Under **Change** choose **Weekly shift pattern**. Set working days, start and end. New patterns start with Monday to Friday, 08:00–16:00. Use rest days for people who are not available for maintenance.
3. For holidays or a changed shift choose **Leave or shift override**. Enter **From** and **Through**, the reason and hours if working. **Save availability**. Repeat at each affected site.
4. If bookings conflict, move them before shortening the shift. To undo an exception use **Restore regular shifts** for the affected dates and save.

### Book or move a job

1. Use the week arrows or **This week**. Find the job in **Unscheduled work**. Search or go to the next page if necessary.
2. Drag the job to a person’s day, or select **Schedule**. On a phone use Schedule. Check the lead, additional crew, date, start and duration in **minutes**.
3. Check **Available this week** for gaps. Suggestions favour the deadline and lower utilisation. Verify that today’s proposed start is still in the future. The default duration uses estimated hours or one hour.
4. Choose **Save booking**. Check the job appears against the intended day. Amber means after the deadline. Moving a booking leaves the due date unchanged.
5. Use **All bookings** to find a different week or an old assignment. Select the booking or **Reschedule**, change it and save. To remove only the appointment choose **Unschedule**. The order stays open.

![Booking a job with a lead engineer and suggested time slots](screenshots/booking.png)

A booking reserves its full duration for the lead and each crew member. Other sites may appear as **Busy** without a title. Do not book over them. Completed orders release capacity. Booked hours are planned time. Actuals come from labour records.

## Stores

### Set up suppliers and parts

![Supplier form for name, contact and notes](screenshots/view-suppliers.png)

1. A manager opens **Suppliers → New supplier**. Enter the name, ordering contact and notes, then **Save**.
2. Open **Inventory → New part**. Enter a name, unique stock code (**SKU**), bin, minimum, unit cost, unit of measure, reorder quantity and supplier as applicable. Check whether the unit is a single item or a pack. Save.
3. Check the physical opening quantity. Use an authorised stocktake or opening movement once. Creating a part and receiving it are separate actions.

![New part form with stock code, bin, minimum and unit cost](screenshots/part.png)

### Check, reserve, issue or count

![Stock control showing the part, action, work order and units](screenshots/view-inventory.png)

**Example** · Ten bearings are on the shelf. Four are held for another job. Six are available. Check the available figure before promising parts.

| I need to… | Under Inventory → Stock control |
|---|---|
| Hold three for a job | Pick the part, **Set reservation**, the open work order and **3** units. Select **Apply**. Check the held quantity. |
| Change or remove the hold | Set the new total for the same job. Enter **0** to release it. Apply and check the figure. |
| Issue two | Select **Issue to order**, choose the job, enter **2**, then **Apply**. The job’s own hold is used first. Alternatively use the job’s Materials tab once. |
| Count the shelf | A manager selects **Stocktake** and enters the actual total physically counted, including held items. Apply once. Investigate shortages before changing reservations. |
| Reorder | Check **Replenishment** and **Show all low stock** when offered. Review outstanding deliveries. Select **Reorder** and confirm the supplier and quantity. |

Unused reservations are released at completion. Never book the same issue in both Materials and Stock movements.

### Stock movements

![Stock movements register with opening balances and signed quantities](screenshots/view-stock-movements.png)

1. Look for the transaction first. For a normal purchase delivery use the purchase order below. For another authorised adjustment choose **Stock movements → New stock movement**.
2. Choose the part. In **Change**, use a plus quantity to receive and a **minus** quantity to issue. A change of **-2** takes two out. This sign convention applies to the movement form. **Issue stock** on a job takes a positive quantity.
3. Choose the correct open job for job costs. Enter a clear reason or reference. Check and **Save**. Verify the balance and the movement. Use **CSV** for reconciliation. Ask a manager to reconcile incorrect postings.

### Purchase orders

![Purchase form with quoted unit price, extra lines and approval option](screenshots/view-purchase-orders.png)

1. Open **Purchase orders → New purchase order**. Enter the title, supplier, part, units, due date and notes. Check the quoted unit price. Leaving it blank uses the catalogue value.
2. Choose **Add purchase line** for another part. Check each line and save. Lines share a group, supplier and due date but have separate approvals, receipts and cancellation status.
3. A manager’s request needs another manager or administrator. The reviewer opens **Open purchases**, selects the order and line, checks the details and selects **Approve request**. Administrators can place direct orders or request another manager’s approval.
4. On delivery, match the paperwork to the line. Enter only the quantity delivered today and the **Actual unit price**. Leave price blank to use the quote. Choose **Record delivery**. Check the stock movement and remaining quantity.
5. If 6 of 10 arrive, record **6**. Record **4** when the balance arrives. Use **Receive stock** from order details only when taking the outstanding balance. Select **Cancel outstanding** only if the remaining quantity will not arrive.

The amount paid accumulates deliveries. Review actual delivery prices separately from the catalogue value used for stock. Do not enter the same delivery as a second positive movement.

## Management

### Projects and charges

![Project budgets and the form for charging work against a job](screenshots/view-projects.png)

1. Choose **Projects → New project**. Give it a clear name, deadline, budget and status of Planned, Active or Completed. Add notes and save.
2. Select this project when creating or editing a work order. Check that the order is linked before posting costs.
3. In **Projects → Record work order costs** select the **Open job**. Choose Labour, Overtime, Contractor, Hire, Travel, Consumables or Other. Choose the contractor where relevant.
4. Enter the description, hours or units and rate. Check the amount on the **Post** button before selecting it. For three hours at 40 per hour expect 120.
5. Check charges, net materials and additional costs against the remaining budget. A timer alone does not bill labour. Avoid entering posted costs again when completing the order.

### Compliance and permits

**For authorised people only.** A permit is a record of permission under your site process. Always verify physical controls and communicate changes directly.

1. Open **Compliance → Permit to work**. Choose the correct **Open job**. Use the work order search if missing. Prepare the permit while the order is open or on hold.
2. Enter **Hazards**, **Method and controls**, **Isolation and lockout**, **PPE** (personal protective equipment) and **Valid through**. Check the date in the organisation time zone. Choose **Prepare permit**.
3. A different authorised manager reviews the job, documentation and on-site controls. Only after the required checks may they select **Issue permit**. Verify the status on the job sheet.
4. To withdraw permission on live work, communicate the stop directly and implement site safeguards immediately. The manager selects the issued permit and **Suspend**. This puts the job on hold and stops all timers. Check the team received the instruction.
5. Reassess before restarting. Use **Replace permit** where needed and obtain independent issue again. Verify the current permission on the job before resuming.

![Permit to work panel showing the selected job and authorisation fields](screenshots/permit.png)

Pending, expired and suspended permits block starts, resumes, new timers, checklist changes and completion. Validity runs through the last local day shown. Expiry alone does not physically stop equipment or automatically stop running timers.

### Certificates, contractors and competencies

![Certificate form showing an optional asset and required due date](screenshots/view-compliance.png)

- **Compliance → New certificate** · Name the certificate, link equipment if applicable and enter the renewal date and reference in Notes. Save. Check **Expired or due within 30 days**. The summary shows up to 30 certificates. Use the full register for earlier or later records.
- **Contractors → New contractor** · Record name, contact, due date, approval, induction and insurance evidence. Keep approval Pending until checked. Select Approved only after verification. Use Suspended if approval is withdrawn. Contractor charges require current approval, induction, insurance reference and valid date.
- **Competencies → New competency** · Name the skill or authorisation, choose the employee, enter the renewal due date and evidence reference, and save. Review upcoming expiries with the supervisor. Verify the person’s actual authorisation before assigning specialist tasks.

| Contractor checks | Employee training |
|---|---|
| ![Contractor approval and evidence fields](screenshots/view-contractors.png) | ![Competency record with employee and due date](screenshots/view-competencies.png) |

### Calibrations

![New calibration with asset, due date and unselected Pass or Fail status](screenshots/view-calibrations.png)

Select **Calibrations → New calibration**. Enter the instrument name, exact asset, applicable due date and result. Put the test reference and findings in Notes. Save. If it failed, follow the site’s out-of-tolerance process immediately. Check for the automatic high-priority corrective job and arrange assignment. Store any supporting certificate in Documents and cross-reference it.

## Reports

![Maintenance performance with period, equipment, saved view and print controls](screenshots/view-reports.png)

1. Choose the site and select **Reports**. Enter **From** and **Through**. Both dates are included. Choose **All equipment** or one asset.
2. Wait for the report. Confirm the equipment, dates and time zone printed above the figures. Engineers see their assigned work and site outages. Managers see site figures and costs.
3. Enter **View name** and select **Save view**. Select the saved name to use it again. Reuse its name to update it. The adjacent × removes that personal view.
4. Review completions by month. Select an equipment bar under **Highest downtime** to focus on that asset. Open a completed order to see the underlying job.
5. Choose **Export period** for period figures, **Completed orders CSV** for the job list or **Print report** for the meeting. Check the separate **Site totals · all time** section before comparing numbers. Its figures are independent of the period above.

| Figure | How to read it |
|---|---|
| Jobs completed and labour | Completed work in the period and recorded effort. Several people may contribute to one job. |
| PPM on time | Generated preventive orders due in the period completed by the local due date. A forecast is not a completed order. |
| Schedule adherence | Performance against bookings in the period. Moving a booking and changing a maintenance deadline are different decisions. |
| Preventative hours | Share of reported labour spent on preventive work. |
| Availability | Time in service minus merged stops, as a share of assumed continuous service between commissioning and retirement. Check dates before comparing lines. |
| MTBF estimate | Mean time between failures. Available asset hours divided by merged unplanned stops. A dash means there is insufficient data. |
| Average reactive labour | Average staff effort per completed reactive job. Use downtime records for elapsed loss of service. |
| Open now and Backlog now | Current open work and estimated hours. Orders with no estimate cannot add hours. |
| Completed job costs | Costs associated with jobs completed in the selected period. Check stock, charges and additional costs when reconciling. |

**Export safely** · CSV is a file that opens in a spreadsheet. Check the site, filter and date range before downloading. Keep serial numbers as text to retain leading zeroes. Store exports in an approved location. They can include sensitive information.

## Help

| What happened? | Try this |
|---|---|
| The job is missing | Check the site and spelling. Clear status filters. Check **My work** and **Work orders**. Ask the manager to confirm the lead or crew assignment. |
| I cannot see a button | Scroll inside the panel, check the job status and your role. Some controls appear only after Start. Ask a manager rather than borrowing a login. |
| A timer is already running | Read the job reference in the message. Go to that job, changing site if needed. Check and stop the old timer before starting another. |
| I cannot finish | Check outstanding tasks, all crew timers, permit validity and whether total hours cover logged minutes. Read the first message before retrying. |
| The screen says someone else changed the record | Keep a safe copy of your own changes, reopen the record and compare. Re-enter only what is still needed. |
| The phone lost signal | Check **Field updates**. Reconnect with the same device, account and site. Do not clear browser storage while changes are waiting. |
| A photo will not upload | Check the file type and size. Wait for automatic retries. For a failed fault photo, check that the request already exists before resubmitting. |
| A sign-out warning appears | If you are still working, choose the option to continue and save promptly. If your session has expired, preserve permitted draft text and sign in again. Check the record before repeating an action. |
| I forgot my password | Ask an administrator for a private reset code. Choose **Forgot password?**, enter the email, code and new password within 30 minutes. Your authenticator is still required if enabled. |
| I need proof of a change | Give your manager the site, WO or AST number and time. Authorised users can open **Activity log**, find the action and check its record and actor. |

![Activity log columns for entity, record, action, actor and date](screenshots/view-activity-log.png)

For **Users**, **Sites**, access changes and the **Security log**, follow [the administrator guide](ADMIN.md#people-and-sites). For a problem you cannot fix, send the responsible person the exact message, site, record number and time. Never include your password, authenticator, private reset code or unrelated personal details.
