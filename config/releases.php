<?php

/*
 * Version history (newest first). Versions are MAJOR.MINOR.PATCH:
 *   MAJOR - big milestones (1.0.0 = first live release)
 *   MINOR - new features
 *   PATCH - fixes and small improvements
 * Add an entry at the top for every change that is deployed, with its date and time (IST).
 */
return [
    'started' => '2026-11-01 16:01',   // first commit
    'timezone' => 'Asia/Kolkata',      // release times are Indian Standard Time

    'releases' => [
        ['version' => '2.130.5', 'date' => '2026-12-31 16:26', 'title' => 'Appointment letter: period till the end of the project', 'type' => 'fix', 'notes' => [
            'Appointment order (PDF and Word), point 1 Period: "for one year or … whichever is earlier" removed. It now reads: "The appointment is effective from <joining date> till the end of the project / contract period, subject to satisfactory performance." The rest of the letter is unchanged',
            'Letters are made fresh each time they are opened, so reopening an earlier letter shows the new wording with the same letter number. No database change, no amounts change',
        ]],
        ['version' => '2.130.4', 'date' => '2026-12-31 16:13', 'title' => 'Dates always dd/mm/yyyy in every date box; month choice fixed on the 31st', 'type' => 'fix', 'notes' => [
            'Every date box in the app (joining and exit dates, payment and credit dates, bill dates, leave, filters …) now shows and takes dates as dd/mm/yyyy, whatever the browser\'s language. Before, a browser set to English (US) showed 10/01/2026 for 1 October 2026',
            'Type the date (e.g. 30/09/2027) or pick it from the calendar (weeks start on Monday). The words under the box ("= Thu, 30 Sep 2027") stay. What is saved does not change: the app still sends the same date to the server',
            'Uses the small flatpickr date picker, kept inside the app (no outside website)',
            'Fixed: on the 31st (and on the 29th / 30th for shorter months) choosing a month such as November on the Attendance page or on Make tax invoice showed the next month (December). A chosen month is now always read from its 1st day. No database change, no amounts change',
        ]],
        ['version' => '2.130.3', 'date' => '2026-12-30 19:36', 'title' => 'Dashboard figure boxes open their records', 'type' => 'fix', 'notes' => [
            'Dashboard: every figure box is now a link, keeping the dashboard filters (company, client, work order, project). Clients → Clients; Active work orders → Work Orders (Active tab); Employees deployed → Employees; Posts vacant → Posts (Vacant tab); Billed this year → Sub-bills (all months); Awaiting payment → Sub-bills not paid',
            'The payments line under them too: "Received in <month>" → the approved payments of this month; "Still due from the client" → Payments received, Outstanding tab; "N payments waiting for approval" → the waiting payments',
            'Display only: no database change, no amounts change',
        ]],
        ['version' => '2.130.2', 'date' => '2026-12-30 19:31', 'title' => 'Figure boxes open their records', 'type' => 'fix', 'notes' => [
            'Sub-bills page: every figure box is now a link, keeping the month, client and work order chosen. Sub-bills listed → all of them; Staff billed → Employee Management (staff, attendance and pay for the month); Before GST and GST → Post-wise summary (GeM); Bill amount → the tax invoices they are combined into; Awaiting payment → only the sub-bills sent and not paid',
            'Tax Invoices page: Tax invoices listed → all of them; Before GST and GST → Post-wise summary (GeM); Invoice amount → the sub-bills that make them up; Awaiting payment → only the tax invoices sent and not fully paid. Under it, "Already received on these" opens the approved payments and "+ Draft (not sent)" the drafts',
            'The box whose list is showing is outlined in blue. Display only: no database change, no amounts change',
        ]],
        ['version' => '2.130.1', 'date' => '2026-12-30 13:48', 'title' => 'Payment status in the tax invoice e-mail', 'type' => 'fix', 'notes' => [
            'Tax invoice page → "E-mail to client": new tick box "Also attach the payment status statement" (off by default, shown once the tax invoice is sent). When ticked, the Payment status PDF goes with the tax invoice, forwarding letter and sub-bills',
            'The e-mailed statement shows only payments a Super Admin has approved, as in the client\'s own view. The e-mail history counts it as one more PDF. No database change, no amounts change',
        ]],
        ['version' => '2.130.0', 'date' => '2026-12-30 13:40', 'title' => 'One client login for both companies\' ICMR records; access check on every page', 'type' => 'feature', 'notes' => [
            'Client logins: a login can be linked to several client records, e.g. the SWACHHA and the Z Plus ICMR records. Each company ticks only its own clients; the other company\'s links are kept and shown as "Also linked by the other company". Adding a login with an e-mail that already has a client login links your clients to that login instead of refusing it',
            'The officer chooses which record to see from "Showing" at the top of the menu (company first, e.g. "SWH · SWACHHA – ICMR…"); every page then shows that client only. Switching is recorded in the Activity log',
            'Safety: a login shared by both companies can have its name, e-mail, password and Active switch changed only by a Super Admin working in "Both companies", so neither company can take it over and read the other\'s records. Merging clients keeps their logins',
            'New automatic check (test) opens every page of the app as a PI, a client viewer and an operator: none of them can open a page meant for another kind of login, and no page opens without signing in. New pages are checked automatically',
            'Database: one new table client_user (each existing client login linked to its own client). Nothing removed or changed; no amounts change',
        ]],
        ['version' => '2.129.0', 'date' => '2026-12-30 13:28', 'title' => 'Client view step 4: challans and papers', 'type' => 'feature', 'notes' => [
            'Client view (the officer\'s view-only login): new page "Challans and papers": month by month, the EPF challans (ECR), ESIC challans, logbooks and service feedback forms uploaded on the client\'s work orders (work order page → monthly papers), each with an Open button',
            'Never shown to the officer: the salary payment proof (it is a bank statement with staff bank accounts) and papers uploaded as "Other", nor any paper of another client or the other company. Downloads are recorded in the Activity log',
            'This completes the client view agreed on 30 Dec 2026: work orders, staff on post (UAN, ESIC IP), replacements, approved attendance, bills and payments, challans. No database change, no amounts change',
        ]],
        ['version' => '2.128.0', 'date' => '2026-12-30 13:23', 'title' => 'Client view step 3: bills and payments', 'type' => 'feature', 'notes' => [
            'Client view (the officer\'s view-only login): new page "Bills and payments". Figure boxes: bills sent, billed, received (with TDS) and still due. Month by month, each tax invoice sent with its amount, received and due, and its sub-bills coloured green (received in full) / amber (part) / red (not received), with NEFT / UTR, credit date and amount of every payment; direct bills (Z Plus clients) listed too',
            'PDF buttons: tax invoice and sub-bill (the DSC-signed copy when one was uploaded after the bill\'s last change, otherwise made now) and the Payment status statement',
            'The officer only ever sees bills that were sent (never drafts) and only payments a Super Admin has approved; payments still waiting for approval are not shown or counted. Downloads are recorded in the Activity log',
            'No database change, no amounts change. The agency\'s own pages are unchanged',
        ]],
        ['version' => '2.127.0', 'date' => '2026-12-30 13:18', 'title' => 'Client view step 2: staff on post and approved attendance', 'type' => 'feature', 'notes' => [
            'Client view (the officer\'s view-only login) gets three new pages. "Staff on post": per project and post the sanctioned places, filled and vacant (red), and the people with Emp ID, name, joining date, status, UAN and ESIC IP; relievers marked (R) do not fill a place; a "Left" tab lists staff who left with their last working day',
            '"Replacements": who left a post (last working day, reason) and who joined in their place. "Approved attendance": the approved (locked) months of each project, each opening a read-only day-by-day sheet, with the attendance certificate PDF (without bank details) and the copy signed by the Project In-charge when uploaded',
            'Never shown to the officer: bank account, IFSC, Aadhaar, PAN, mobile, address, pay rates, draft or unapproved attendance, other clients or the other company (only those fields are read from the database). Opening Staff on post and downloading certificates are recorded in the Activity log',
            'No database change, no amounts change',
        ]],
        ['version' => '2.126.0', 'date' => '2026-12-30 13:09', 'title' => 'Client logins: view-only access for a client\'s officer (step 1)', 'type' => 'feature', 'notes' => [
            'New Setup → "Client logins" page (Super Admins and the Accounts login of each company): add, change, switch off or reset the password of a view-only login for a client\'s officer, e.g. the ICMR Administrative Officer. Each login is tied to ONE client of your own company and must change its temporary password at first sign-in. Only this kind of login can be made here; all other logins stay with the developer',
            'The officer signs in to their own page (menu "Client view"): the client\'s work orders and projects with their Project In-charge. Every agency page sends them back to it and every change is refused: they never see another client, the other company, salaries or bank details. Sign-ins are listed on the Client logins page',
            'Coming in the next steps (agreed 30 Dec 2026: all projects of the client, view only, with UAN and ESIC IP): staff on post, approved attendance, sent sub-bills and tax invoices with PDFs, payment status, EPF / ESIC challans',
            'Database: one new empty column users.client_id (added, nothing removed or changed). No amounts change',
        ]],
        ['version' => '2.125.1', 'date' => '2026-12-30 13:02', 'title' => 'Reliever marked (R) in attendance', 'type' => 'fix', 'notes' => [
            'Attendance (agency page and PI portal) and the attendance certificate PDF / Word: a reliever\'s name now ends with "(R)" and the reliever is listed right after the main employee of the same post, so it is clear who is relieving. The certificate explains "(R) = reliever: works the others\' off days on the same post, not paid or billed"',
            'Relievers are still not billed and not paid, as before. Display only: no database change, no amounts change',
        ]],
        ['version' => '2.125.0', 'date' => '2026-12-30 12:51', 'title' => 'Payment status PDF for a tax invoice', 'type' => 'feature', 'notes' => [
            'Tax invoice page: new red "Payment status" PDF button (with Word) next to "Tax invoice PDF", once the tax invoice is sent. It is a separate statement: agency, client, work order, tax invoice no. and date, then one row per sub-bill with bill amount, NEFT / RTGS / cheque and UTR, credit date, received, TDS, GST TDS, other deduction, payment status and still due; totals at the bottom',
            'Rows coloured like the page: green = received in full, amber = entered and waiting for approval, red = not received or part received. Only approved payments count as received. It says "Statement of payments as on <date and time>. This is not a tax invoice."',
            'The official tax invoice PDF is not changed. The page and the new PDF use the same figures (new App\\Services\\Payments\\TaxPaymentStatus). The total row on the page now shows TDS separately ("Received ₹… + ₹… TDS · due ₹…"). Downloads are recorded in the Activity log. No database change, no amounts change',
        ]],
        ['version' => '2.124.3', 'date' => '2026-12-22 11:15', 'title' => 'Tax invoice page: payment shown against each sub-bill', 'type' => 'fix', 'notes' => [
            'Tax invoice page, "Sub-bills in this tax invoice": new column "Payment received" after Total. Each payment against the sub-bill shows NEFT / RTGS / cheque and UTR, credit date, amount received (+ TDS) and its status; click it to open the payment',
            'Rows are coloured: green = received in full, red = not received or part received (with what is still due), amber = payment entered and waiting for approval. A payment still waiting does not count as received. The total row shows received and due',
            'The "Payments received" list below stays as it was. Display only: no database change, no amounts change',
        ]],
        ['version' => '2.124.2', 'date' => '2026-12-22 11:03', 'title' => 'Enter payment: paid sub-bills locked; work order no longer carried to other pages', 'type' => 'fix', 'notes' => [
            'Enter payment received: sub-bills of the same months that are already paid in full are now listed too, locked (no tick box, grey) with "Payment received already" at the right, or "Already entered · waiting for approval" when the payment is still waiting. Under each one: every payment that settled it - NEFT / RTGS / cheque and UTR, its date, credit date, amount received and deductions, with its status (click to open)',
            'A sub-bill that is part paid shows "Already received on this sub-bill:" with the same details under its row, and can still be ticked for the rest',
            'Filters: only the chosen client is carried from page to page now. A work order chosen on one page (or opened from a payment) stays on that page only, so Sub-bills and Tax Invoices again show all work orders of the client. Old remembered work orders are dropped',
            'Display and filters only: no database change, no amounts change',
        ]],
        ['version' => '2.124.1', 'date' => '2026-12-22 10:54', 'title' => 'Register of wages: full designation shown', 'type' => 'fix', 'notes' => [
            'Register of wages: the Designation column is wider (230 px instead of 120 px) and a long designation wraps onto a second line instead of being cut off with "…" (e.g. "Project Technical Support-III", "Project Research Scientist-II (Non-Medical)"). The Name column takes the space that is left. Display only: PDFs, Excel, figures unchanged',
        ]],
        ['version' => '2.124.0', 'date' => '2026-12-22 10:47', 'title' => 'Enter payment: own NEFT / RTGS / cheque and dates per sub-bill', 'type' => 'feature', 'notes' => [
            'Enter payment received: every ticked sub-bill now has its own line for Mode (NEFT / RTGS / cheque / DD), UTR or cheque number, NEFT / RTGS / cheque date and credit date, so different NEFTs and RTGSs with different dates for one tax invoice go in one entry',
            'The boxes at the top are "Fill all ticked rows": what is typed there is copied into every ticked row; a row changed by hand turns yellow ("changed for this row") and keeps its own values',
            'On save the app makes one payment per UTR / cheque (spaces and capitals ignored), as the bank statement shows them; its amount = what its rows received. "Will be saved as N payments" under the table lists each one with its dates, sub-bills and total; the button says "Save N payments". The "Amount credited" box is no longer needed on a new entry',
            'All payments of one entry are saved together or not at all: one UTR with two different dates, a missing UTR / cheque number or more than due on any row stops the save and names the sub-bill',
            'Each payment still waits for a Super Admin\'s approval as before; account credited, payment advice and remarks are taken from the top for all of them. "Change payment" still edits one payment with one set of bank details. No database change, no amounts change',
        ]],
        ['version' => '2.123.4', 'date' => '2026-12-22 10:26', 'title' => 'Tax invoices: Awaiting payment = still due, Part paid label', 'type' => 'fix', 'notes' => [
            'Tax Invoices page: "Awaiting payment" now adds up what is still due on each sent, unpaid tax invoice - the same "Still due" as on the tax invoice page. Sub-bills already paid drop out at once; before, a tax invoice counted at its full amount until every sub-bill in it was paid (e.g. SW/001/26-27 counted ₹7,35,487 though only ₹5,75,132 was due). It now matches "Awaiting payment" on the Sub-bills page',
            'Under the box: "Already received on these: ₹…" (received with TDS and GST TDS on those tax invoices, approved payments only) and, when there are any, "+ Draft (not sent)"',
            'Status column: a tax invoice with some payment received but not fully paid shows an amber "Part paid" label (hover shows received and still due). Its stored status stays Submitted; the tabs are unchanged',
            'Display only: no database change, no bill, amount or status changes',
        ]],
        ['version' => '2.123.3', 'date' => '2026-12-22 10:09', 'title' => 'Sub-bills: GST box', 'type' => 'fix', 'notes' => [
            'Sub-bills page: new "GST" figure box between "Before GST" and "Bill amount" - CGST + SGST + IGST of the sub-bills listed (follows the filters), as on the Tax Invoices page. Display only: no database change, no amounts change',
        ]],
        ['version' => '2.123.2', 'date' => '2026-12-22 10:03', 'title' => 'Tax invoices: drafts shown apart from "Awaiting payment"', 'type' => 'fix', 'notes' => [
            'Tax Invoices page: the red box "Not yet paid" is now "Awaiting payment" and counts only tax invoices sent to the client and not paid - the same rule as "Awaiting payment" on the Sub-bills page. Draft tax invoices (not sent yet) are shown under it as "+ Draft (not sent): ₹… · N", which opens the Draft tab',
            'Display only: no database change, no bill or amount changes',
        ]],
        ['version' => '2.123.1', 'date' => '2026-12-21 21:55', 'title' => 'One SBI batch number for many salary entries', 'type' => 'fix', 'notes' => [
            'Bank Letter → Salary payment: the same SBI DCR batch number (or NEFT UTR / batch) can be entered on any number of "Mark salary paid" entries - different projects, work orders, clients and staff. Earlier numbers of the company are offered in a list as you type',
            'The Salary batch filter (Bank Letter and Month-wise payments) now lists each bank batch number once, with how many entries, projects and staff it covers; choosing it shows everyone paid in that batch (spaces and capitals ignored, e.g. " dcr-7788 " = "DCR-7788"). Each paid entry has a "Show this batch" link',
            'The "Mark salary paid" boxes (paid on, paid by, SBI and NEFT references, proof, remarks, button) now sit on one line, evenly spaced and lined up. No database change, no amounts change',
        ]],
        ['version' => '2.123.0', 'date' => '2026-12-21 21:44', 'title' => 'Same filters on every page: Client, Work order, Project, PI, Post, search, salary batch', 'type' => 'feature', 'notes' => [
            'Month, Client, Work order and Project are now on every list page that was missing one: Tax invoices (work order, project), Payments received (project), Month Tracker (project), Month-wise payments (client), Project In-charge (client, work order, project), Approvals (client, work order, project) and Replacements (all, with a month picker)',
            'New Project In-charge and Post filters: Sub-bills, Tax invoices, Attendance, Employees, Employee Management, Bank Letter (PI), Month Tracker, Payments received, Month-wise payments, Register of wages, Statutory deductions, Replacements, Approvals (PI). A PI with no projects shows nothing; Post matches the designation whatever its capitals',
            'Search boxes: bill number on Sub-bills and Tax invoices, UTR / cheque number on Payments received (every tab and the Excel / PDF)',
            'Bank Letter: new "Salary batch" filter - pick a batch marked paid (shows its SBI / DCR and NEFT references, staff and amount) to see only its projects and staff, or "Not yet paid"; the letter, NEFT file and DCR file follow the choice',
            'The chosen client / work order is also remembered on Project In-charge and Replacements; "Clear" now forgets it too. Display and filtering only: no database change, no amounts change',
        ]],
        ['version' => '2.122.2', 'date' => '2026-12-21 21:19', 'title' => 'No Agency filter when working in one company', 'type' => 'fix', 'notes' => [
            'Working in SWACHHA or Z Plus (the company shown at the top), the Agency filter card is no longer shown on any page; the page still works for that company and the other filters get the space. Bank Letter takes the company by itself. Super Admins who choose "Both companies" after signing in still see the Agency filter. Display only, no database change',
        ]],
        ['version' => '2.122.1', 'date' => '2026-12-21 21:11', 'title' => 'Smaller filter cards on one line', 'type' => 'fix', 'notes' => [
            'The colourful filter cards are smaller and sit side by side on one line, with Show, Clear and the Excel / PDF / Word buttons lined up at the bottom. Pages with many filters (e.g. Employees) wrap to a second line only when the screen is too narrow. Tablet two to a row, phone one. Display only, no database change',
        ]],
        ['version' => '2.122.0', 'date' => '2026-12-21 21:02', 'title' => 'Colourful filters and tabs in every module', 'type' => 'feature', 'notes' => [
            'Every list page (Sub-bills, Tax invoices, Payments received, Employees, Employee Management, Attendance, Work Orders, Bank Letter, Register of wages, Statutory deductions and the rest): each filter is a pastel card with a coloured label and icon, three to a row: month / dates violet, agency blue, client cyan, work order orange, project green, search pink, other filters indigo. Phone: two to a row, one on a small phone',
            'Tabs are colour-coded: All navy, Draft grey, Submitted blue, Paid green, Not paid / Outstanding red, Paid / pending amber; the chosen tab is solid with white text. Show is blue, Clear is light red',
            'Display only: the same filters, values and choices as before (only the ":" after each label is gone). No database change',
        ]],
        ['version' => '2.121.3', 'date' => '2026-12-21 20:56', 'title' => 'Tabs on one line, filters on the next', 'type' => 'fix', 'notes' => [
            'Sub-bills, Tax invoices and Payments received: the blue tabs (All / Draft / Submitted / Paid / Not paid …, or Client-wise / Work order-wise / Receipts …) are on their own line, and all the filters (month, agency, client, work order, project, dates) share the line below, so every field is easy to see. On a phone the filters stay one under another. Display only, no database change',
        ]],
        ['version' => '2.121.2', 'date' => '2026-12-21 20:21', 'title' => 'Payments received: "All clients" link works again', 'type' => 'fix', 'notes' => [
            'Payments received → Client-wise: on a work order or client page, "All clients" and the client name in the path line now go back up. Before, the remembered client / work order (v2.121.0) was put back and the page stayed on the work order. "Show all months and work orders" clears them too. No database change, figures unchanged',
        ]],
        ['version' => '2.121.1', 'date' => '2026-12-21 09:02', 'title' => 'Red Leave button in attendance', 'type' => 'fix', 'notes' => [
            'Attendance: the "Leave" button under each name is now red (outline) so it stands out. Display only',
        ]],
        ['version' => '2.121.0', 'date' => '2026-12-21 08:51', 'title' => 'Client and work order kept across all pages', 'type' => 'feature', 'notes' => [
            'The client or work order you choose in any filter is now remembered automatically and used on every other list page: Dashboard, Employees, Employee Management, Month-wise payments, Work Orders, Clients, Posts, Attendance, Sub-bills, Tax invoices, Payments received, Bank Letter, Register of wages, Statutory deductions, Post-wise summary, Month Tracker and Month Check. Choosing a work order also remembers its client; choosing another client forgets the old work order; choosing "All clients" / "All work orders" clears it everywhere. Kept for the company you are working in (changing company starts fresh); nothing to press',
            'Work Orders page: new "Client" drop-down. No database change',
        ]],
        ['version' => '2.120.1', 'date' => '2026-12-21 08:34', 'title' => 'Sundays in red; overtime only on days worked', 'type' => 'fix', 'notes' => [
            'Attendance: Sunday dates and weekdays are red and the Sunday column has a red outline; the SUN code is light red with red text',
            'Overtime: the OT box under a day is locked (greyed "–") unless the day is worked - P, 1, 2, 3 or HD. Changing a day to SUN, SAT, H, A, L, OFF, LV, CL, EL … empties and locks its OT box at once. If hours are still sent for such a day the save is refused with "Name, day 4 (SUN): overtime can be entered only on a day worked" and nothing is saved. A Sunday actually worked (marked P) can have OT. No database change',
        ]],
        ['version' => '2.120.0', 'date' => '2026-12-21 08:29', 'title' => 'On leave and Rejoined tabs, Leave button in attendance', 'type' => 'feature', 'notes' => [
            'Employees list and Employee Management: new tabs "On leave (n)" (on leave today) and "Rejoined (n)" (back from a leave, rejoining date entered) next to All / Active / On notice / Inactive; each person shows a purple "On leave till …" or blue "Rejoined …" badge under the Emp ID. Statutory deductions and Register of wages have a "Leave" filter too',
            'Attendance: each row has a "Leave" button opening a small box - On leave from / to / reason, or the "Rejoined on" date when a leave is open. Saved like on the employee page (leave days LV, not paid; locked months not changed) and you stay on the attendance page. No database change',
        ]],
        ['version' => '2.119.0', 'date' => '2026-12-21 08:20', 'title' => 'Same bank account: filter, badge and checks everywhere', 'type' => 'feature', 'notes' => [
            'Employees list, Employee Management, Statutory deductions and Register of wages: "Used in bills" filter has "Same bank account (multiple projects)" - everyone whose bank account is also on another employee of the company (one person on several projects with different Employee IDs). A yellow badge "Same bank as ZP-1166 (ASI-US-II)" shows under the name on the Employees list and Employee Management',
            'The same check as on the employee form now also on Fill vacancy and Replace (pop-ups): on security guard / sweeper / housekeeping posts a warning and a "Yes, same person" tick (the typed number is kept), on other posts refused; and on Data Upload, where a row with an account already used is refused unless the post is a guard / sweeper / housekeeping post. Display and checks only, no database change',
        ]],
        ['version' => '2.118.0', 'date' => '2026-12-21 08:12', 'title' => 'Accounts can change Pay rules, with Super Admin approval', 'type' => 'feature', 'notes' => [
            'Pay rules page: the Accounts login can now fill in every field (ready settings, days and EPF, extra hours, bonus, service charge switches, bill layout …) and press "Send for approval". Nothing changes until a Super Admin approves it on the Approvals page ("Pay rules change"), which lists each value now → changed to. Approve applies it; Return drops it; sending again replaces the waiting request. The page shows "Waiting for Super Admin approval" meanwhile. Super Admins still save at once; only Super Admins remove pay rules. No database change',
        ]],
        ['version' => '2.117.0', 'date' => '2026-12-21 07:42', 'title' => 'Employee filters on more pages', 'type' => 'feature', 'notes' => [
            'The Employees page filters now also on: Employee Management (status tabs with counts, Agency, Client, Work order, Project, Bank details, Used in bills, search; the month\'s pay table and figures follow), Statutory deductions and Register of wages (Status, Client, Bank details, Used in bills and search added to their own Month / Work order / Project bar; the rows, totals, PDF, Word, Excel and wage slips follow), Clients (Client, Work order and Project). Display only, no database change',
        ]],
        ['version' => '2.116.2', 'date' => '2026-12-21 07:32', 'title' => 'Admin charges in Employee Management', 'type' => 'fix', 'notes' => [
            'Employee Management: under EPF / ESIC / TDS each person has an "Admin ₹" box with ✓ (same value as the Employees list, Bank Letter and employee form; waits for owner approval like other pay changes), and the month\'s pay columns have a new "Admin" column (taken from the net) with its total. No database change',
        ]],
        ['version' => '2.116.1', 'date' => '2026-12-20 16:42', 'title' => 'Admin charges on the Employees list', 'type' => 'fix', 'notes' => [
            'Employees list: new "Admin charges" column after EPF / ESIC / TDS - each person\'s ₹ a month in a small box, changed right there and saved with ✓ (same as on the Bank Letter and the employee form; waits for owner approval like other pay changes, shown amber "waiting: ₹…"). No database change',
        ]],
        ['version' => '2.116.0', 'date' => '2026-12-20 16:29', 'title' => 'Admin charges on the Bank Letter', 'type' => 'feature', 'notes' => [
            'Bank Letter list: new "Admin charges" column before Net salary - each person\'s ₹ a month in a small box, changed right there and saved with ✓; under it "deducted ₹…" for the month. A change waits for owner approval like other pay changes (shown amber with "waiting: ₹…"); months already marked paid are not changed. No database change',
        ]],
        ['version' => '2.115.1', 'date' => '2026-12-20 16:17', 'title' => 'Admin charges only on months not yet paid', 'type' => 'fix', 'notes' => [
            'Admin charges are taken only in months whose salary is not yet marked paid (Bank Letter → Salary payment). Months already paid keep the net that was paid, so old wage slips, bank letters and payout sheets do not change when admin charges are set later',
        ]],
        ['version' => '2.115.0', 'date' => '2026-12-20 15:10', 'title' => 'Admin charges deduction; paid by bank or by hand shown everywhere', 'type' => 'feature', 'notes' => [
            'Employee form → EPF, ESIC and TDS box: new "Admin charges ₹ a month" (0 by default). When set, it is taken from the net salary each month (never more than the net) - on the salary payout sheet (own column), bank letter, NEFT / DCR files and wage slip ("Admin charges ₹…"). The bill is not changed. Held for owner approval like other pay changes. CHANGES NET PAY for staff where a value is entered',
            'Paid by: Employees list (new column), Employee Management and the employee page show "Bank · SBI" / "Bank · NEFT" (from the bank details) or "By hand"',
            'Bank Letter: each SBI / NEFT row has a "By hand" button; the "C. Paid by hand" list has a "Bank" button to move someone back (held for owner approval like bank changes)',
            'Database: employees.admin_charges (default 0) - additive',
        ]],
        ['version' => '2.114.0', 'date' => '2026-12-20 15:05', 'title' => 'Overtime on sub-bill work orders (BJB College)', 'type' => 'feature', 'notes' => [
            'Work orders billed as sub-bills (e.g. BJB College) can now pay and bill overtime: Edit work order → Billing rules → "Overtime ₹ an hour"; a post may have its own "OT ₹ an hour" on the work order page (the post\'s rate wins). Z Plus security guard / sweeper / labour staff only',
            'Each person\'s OT hours (typed under each day in attendance) × the rate are added to their wages: on the sub-bill (amount shows "incl. OT 10 h × 60"), with EPF, ESIC and service charge on it (owner, 21 Dec 2026: paid and billed, option A), on the tax invoice as a separate "Overtime" row, and on the salary sheet / bank letter. CHANGES AMOUNTS once a rate and hours are entered; bills already made keep their figures until recalculated',
            'Attendance OT header now shows the work order\'s ₹/h, "post rates", or a "Set ₹ per hour" link to Edit work order',
            'Database: gem_contracts.ot_rate, posts.ot_rate, invoice_lines.ot_hours / ot_rate - additive, empty for everything existing',
        ]],
        ['version' => '2.113.2', 'date' => '2026-12-20 14:51', 'title' => 'Code 1 without the drop-down arrow', 'type' => 'fix', 'notes' => [
            'Attendance: choosing code 1 (one duty) or T showed the drop-down arrow in the box; now 1 is green like P, T blue like holidays, and no code shows the arrow. Display only',
        ]],
        ['version' => '2.113.1', 'date' => '2026-12-20 14:46', 'title' => 'OT boxes without arrows', 'type' => 'fix', 'notes' => [
            'Attendance: the small OT boxes under each day no longer show the up / down arrows (Firefox and other browsers); just type the hours. Display only',
        ]],
        ['version' => '2.113.0', 'date' => '2026-12-20 14:32', 'title' => 'Overtime hours under each day in attendance', 'type' => 'feature', 'notes' => [
            'Attendance (Z Plus): a small "OT" box under each day\'s mark for security guard, sweeper / housekeeping and labourer (Unskilled) staff - type the overtime hours worked that day (0 to 24, halves allowed). The "OT hours" column at the end adds them up for the month as you type',
            'The month total is paid and billed as extra hours at the work order\'s overtime ₹ an hour (Pay rules), as before; the header says "Set ₹ per hour" while no rate is entered (hours kept, not paid until then), or "not paid" on work orders without Pay rules. Locked or paid months cannot be changed',
            'Database: attendance_entries.ot_hours (hours per day) - additive, empty for every existing month',
        ]],
        ['version' => '2.112.2', 'date' => '2026-12-20 14:28', 'title' => 'Duties column in attendance', 'type' => 'fix', 'notes' => [
            'Attendance (Z Plus): new "Duties" column after "Paid days / duties" - the duties worked in the month: P and 1 = one duty, 2 = two, 3 = three, HD = half; leave, holidays, Sundays, OFF and absence are not duties. Updates at once as codes are changed. Display only: pay and bills unchanged. No database change',
        ]],
        ['version' => '2.112.1', 'date' => '2026-12-20 14:09', 'title' => 'Duty codes 1 / 2 / 3 show in attendance', 'type' => 'fix', 'notes' => [
            'Attendance (Z Plus): the duty codes now show in the drop-down without setting each post first - taken from the designation while the post\'s "Most duties a day" is still 1: security guard, housekeeping, sweeper, labour and Unskilled (ASI) 1 / 2 / 3; DEO and MTS 1 / 2. A post\'s own setting still wins (work order page). New code 1 = one duty (counts like P)',
            'OT hours column: now shown for guard / sweeper / housekeeping staff on every Z Plus work order with Pay rules; when no overtime ₹ an hour is entered yet (e.g. BJB College), the column says "Set ₹ per hour" with a link to the Pay rules, and the boxes open once the rate is saved',
            'Khurda in a 31-day month checked: ₹12,000 a month a cook, days shown as people × 31 (owner, 20 Dec 2026) - already so, test added. No database change',
        ]],
        ['version' => '2.112.0', 'date' => '2026-12-20 13:57', 'title' => 'Bill layouts: ASI sheet, TBPM letter-head, Khurda hostel rows', 'type' => 'feature', 'notes' => [
            'Pay rules → "Bill layout" per work order: Standard (as before), ASI sheet, TBPM letter-head, Place-wise rows. Only the printed bill (PDF / Word, and the bill page) changes; amounts are the same - checked against the owner\'s ASI_BILL.xlsx (ZP/26-27/141, ₹17,788) and TBPM letter-head bill (ZP/26-27/134, ₹3,83,606)',
            'ASI sheet: HSN CODE 998514 / Sub-Divn / No of Manpower / Total no of Working Days / Basic Wages columns; numbered EPF, EDLI, admin, ESI rows; service charge in two lines (including GST, then ÷ 1.18 excluding GST); "Total", "GST @ 18%" with CGST / SGST; contract "Generated Date"; bank details under the category; "Bill for the period from 1st Nov 2026 to 30th Nov 2026". The ASI ready setting now picks it',
            'TBPM letter-head: heading BILL; Date · Month · SL No on one line; "To" address only; description paragraph typed on the Pay rules ({period} = the bill dates); rate per day and per month (rate × 30) columns; "Total Monthly Wages"; ESIC before EPF; "Add" rows with the owner\'s wording; line under the signature (mobile). TBPM ready settings pick it',
            'Place-wise rows (Khurda cooks): each post may have a "Place / hostel" and a "Note under the post" (work order page, Z Plus); the bill prints the hostel name in bold italics above COOK CUM ATTENDANT, with rate per day (monthly ÷ 30) and rate per month. Give Khurda one post per hostel to get one row per hostel',
            'Database: wage_rules.bill_layout (default standard) / bill_intro / bill_sign_note, posts.place / bill_note - additive; every bill prints as before until a layout is chosen. Once chosen, all bills of that work order print in it; bills made before today show the two service-charge lines, hostel names and post notes after Recalculate (not paid bills only)',
        ]],
        ['version' => '2.111.0', 'date' => '2026-12-20 13:42', 'title' => 'Z Plus: duties, Off, leave, reliever, pay by hand, overtime, delete always on', 'type' => 'feature', 'notes' => [
            'Attendance (Z Plus only, SWACHHA unchanged): new code OFF (not paid) and duty codes 2 and 3 - one person may do 2 or 3 duties a day and is paid AND billed per duty (26 days with 45 duties = 45). Each post has "Most duties a day" (1 / 2 DEO-MTS / 3 guard, housekeeping, labour) on the work order page; command zplus:set-duties [--apply] sets it on the Z Plus posts from their designations. Under a pay rule with the 26 / 27 day cap, the cap is on days and the extra duties are paid on top. CHANGES AMOUNTS once 2 / 3 duties are entered',
            'Employee leave: on the employee page, "On leave from - to" with a reason, and "Rejoined" with the date. Leave days show as LV in attendance (not paid, not editable); from the rejoining date the attendance shows again. Locked months are never changed (unlock first). Badge "On leave" on the employee page',
            'Salary payment per employee: Online (SBI or NEFT from the bank details, as before) or By hand (cash). By-hand staff are left out of the SBI / NEFT lists, DCR / NEFT files and the letter total, and listed apart on the Bank Letter page with their wage slips. Held for owner approval like bank changes',
            'Reliever (Z Plus, guard / housekeeping): tick on the employee. Works the others\' off days; attendance and pay are worked out and shown, but not paid (net 0 on the payout sheet, bank letter, files) and not billed; holds no place on the post',
            'Same bank account: when a new or changed account number is already on another employee of the company, security guard / sweeper / housekeeping posts get a warning "this person is working in … - add for this project too?" with a Yes tick (the typed number is kept); other posts are refused',
            'Overtime: "OT hours" column in the attendance grid for guard / housekeeping staff of Z Plus work orders whose Pay rules have an ₹ an hour (or double) rate; saved as the month\'s extra hours, paid and billed as before',
            'Pay rules → service charge: % typed by the user (as before) and switches for what it is worked out on - wages always, EPF on/off, ESI on/off, bonus / allowance on/off. Existing rules read the same; a new mix changes the bill when saved',
            'Month-wise payments: filters "Salary batch" (each batch marked paid on the Bank Letter page, with SBI / NEFT references) and "Paid by" (SBI DCR / NEFT / by hand / reliever / bank missing); each row shows how and in which batch the person was paid',
            'Delete: "Show delete options" is now ON by default for both companies (can still be switched off). When a delete is refused, the reason now comes with links that clear it ("To delete it: Payment entry #12 (pull back / delete)", "Open its tax invoice", "Set Inactive instead", "Work orders of this client" …). Paid and locked records stay protected',
            'Database: new table employee_leaves; new columns employees.pay_by_hand / is_reliever, posts.max_duties, wage_rules.bill_sc_on_epf / esi / bonus - all additive with safe defaults, nothing existing changes',
        ]],
        ['version' => '2.110.4', 'date' => '2026-12-15 21:51', 'title' => 'Client-wise shown once', 'type' => 'fix', 'notes' => [
            'Payments received → Client-wise: the figure boxes and the client table were shown twice (the second copy an old version). Now shown once on every level - all clients, a client\'s work orders, a work order\'s sub-bills. Display only',
        ]],
        ['version' => '2.110.3', 'date' => '2026-12-15 21:42', 'title' => 'Client-wise: click through to work orders and sub-bills', 'type' => 'feature', 'notes' => [
            'Payments received → Client-wise: clicking a client (or Open) now shows that client\'s work orders in the same simple style - one row per work order with its projects, sub-bills, billed (due), received, TDS + GST TDS + other, pending, settled bar and paid / not paid, oldest unpaid bill and a total row. Clicking a work order shows one row per sub-bill the same way (project, month, bill date, amounts, settled bar, status, Enter payment for the unpaid ones, Open for the sub-bill). A path line "All clients › client › work order" goes back up; the figure boxes follow the level shown. Excel / PDF / Word follow the level too. Display only',
        ]],
        ['version' => '2.110.2', 'date' => '2026-12-15 21:28', 'title' => 'Merge duplicate clients by choice', 'type' => 'fix', 'notes' => [
            'Clients → "Merge into one client" (developer login): choose the client to Keep and tick only the duplicate client(s) to Merge into it (the same client entered two or three times, e.g. "AO,. ICMR-NIHR (RMRCBB), Bhubaneswar", "The Administrative Officer", "AO, ICMR-NIHR (RMRCBB), Bhubaneswar"); write the name it should have. Clients not ticked (ASI, CPWD, CRPF …) stay as they are. Before, the page merged every client of the company into one',
            'Payments received now move with the work orders, employees and tax invoices (before, a client with payments could not be merged). Type MERGE to confirm; bill amounts and numbers do not change; every move is in the Activity log. No database change',
        ]],
        ['version' => '2.110.1', 'date' => '2026-12-15 21:20', 'title' => 'Coloured tabs', 'type' => 'fix', 'notes' => [
            'Tabs across the app (Payments received, Sub-bills, Employees, Attendance and the other lists): the chosen tab is solid navy with white text; every other tab is a light faded blue box with blue text, a little darker on hover, so the tabs stand out as buttons. Display only',
        ]],
        ['version' => '2.110.0', 'date' => '2026-12-15 21:07', 'title' => 'Client-wise payment dashboard', 'type' => 'feature', 'notes' => [
            'Payments received opens on a new first tab "Client-wise": five figure boxes (clients with their work orders and sub-bills, billed (due), received, pending with the sub-bills not paid and any amount waiting for approval, and % settled with a bar), then one row per client - work orders, sub-bills, billed (due), received, TDS + GST TDS + other (details on hover), pending (red), settled bar, paid / not paid counts, the oldest unpaid bill date and "Open" to see that client\'s work orders and sub-bills in the Work order-wise tab. Largest pending first; total row at the bottom',
            'Same figures as the Work order-wise tab (only approved payments count as received); bill month filter for one month, Excel / PDF / Word of the table. Display only, no database change',
        ]],
        ['version' => '2.109.3', 'date' => '2026-12-15 20:42', 'title' => 'GST TDS equal to TDS', 'type' => 'fix', 'notes' => [
            'Enter payment received: the GST TDS suggested for a sub-bill is now 2% of the value before GST rounded to the rupee once, the same as the income-tax TDS, and then split equally into CGST and SGST (e.g. TDS ₹991 → GST TDS ₹991 = ₹495.50 + ₹495.50; TDS ₹4,511 → GST TDS ₹4,511 = ₹2,255.50 + ₹2,255.50). Before, CGST and SGST were each rounded to the rupee, so the GST TDS could be ₹1 more or less than the TDS (₹992 / ₹4,510). IGST likewise rounded once',
            'Only the amounts suggested on new payment entries change (and so the net suggested by ₹1); payments already entered keep their figures, and any figure can still be typed as the client deducted it',
        ]],
        ['version' => '2.109.2', 'date' => '2026-12-15 20:35', 'title' => 'SWH / ZPS badges removed', 'type' => 'fix', 'notes' => [
            'The small SWH / ZPS badges are removed across the app: next to the company name in the group rows (Clients, Employees, Attendance, Sub-bills, Tax invoices, Dashboard, Bank Letter), in Payments received (work order rows, receipts, Paid / pending, Outstanding, TDS), on the client blocks, the dashboard reminders, Month Tracker and Replacements. The "Agency" column holding only the code is taken out of Approvals, Employee Management, the dashboard tables and Ready to bill. "Agency: M/S Z Plus Surakhya Seva (ZPS)" now reads "Agency: M/S Z Plus Surakhya Seva"',
            'Kept: the Agencies page (the short code is set there) and the Users list (which company a login belongs to). Display only',
        ]],
        ['version' => '2.109.1', 'date' => '2026-12-15 20:20', 'title' => 'No company code after the work order', 'type' => 'fix', 'notes' => [
            'The company code (SWH / ZPS) in brackets after the work order number is removed from the drop-downs and headings: Payments received (work order and client), Enter payment, Post-wise summary, Month Check, Make tax invoice and the Client desk client list. The app already works for the company chosen at sign-in, shown at the top of every page. Display only',
        ]],
        ['version' => '2.109.0', 'date' => '2026-12-15 17:14', 'title' => 'Wage slip shows Basic + HRA 20%', 'type' => 'feature', 'notes' => [
            'The wage rates of Z Plus and SWACHHA already include HRA at 20% of basic, so the wage slip now splits each wage: Basic = wage ÷ 1.20 and HRA = the rest (to the paisa, so Basic + HRA = the same gross). Row 7 shows a) Basic, b) D.A. 0 and c) Other allowances = HRA 20% of basic (plus any bonus / allowance), for the rate and the amount payable; e.g. ₹15,012 → Basic ₹12,510 + HRA ₹2,502',
            'Display only: gross, EPF, ESIC, TDS, net pay, the bank letter and the bills do not change. The percentage is set per company under Agencies → Edit ("HRA included in the wage rate", 20 for both; 0 = no split). Database: one new column agencies.hra_percent (default 20)',
        ]],
        ['version' => '2.108.2', 'date' => '2026-12-14 20:31', 'title' => 'Wage slip on each Bank Letter row', 'type' => 'fix', 'notes' => [
            'Bank Letter list: new column "Wage slip" after "Paid by" - a red "Slip" button on every employee (SBI and NEFT lists) opens that employee\'s wage slip of the month as a PDF, ready to print. Same slip as on the employee page and in the Register of wages. Admin / Accounts. No database change',
        ]],
        ['version' => '2.108.1', 'date' => '2026-12-14 20:08', 'title' => 'Salary payment form tidied', 'type' => 'fix', 'notes' => [
            'Bank Letter → Salary payment: the form is now in two even rows - Paid on, Paid by, SBI reference, NEFT reference; then Proof, Remarks and the "Mark salary paid and lock" button - with the same label height, so every box lines up. The projects to be marked are summed up in one line (projects · employees · amount) with "show projects" to see the codes; the date paid is written in words beside its label. Display only, no change to what is saved',
        ]],
        ['version' => '2.108.0', 'date' => '2026-12-14 20:02', 'title' => 'Wage slip for one employee', 'type' => 'feature', 'notes' => [
            'Wage slips can now be downloaded for one employee at a time: on the employee\'s page (column "Wage slip" in "Where this employee is used", one PDF / Word per approved month), in Employee Management (the employee\'s month-wise table and the slip icon next to Net paid in the list) and in the Register of wages (slip icon next to each name). File name wage-slip-EMPID-YYYY-MM',
            'All employees at once, work order-wise and project-wise slips stay as they were (Bank Letter card and Register of wages, following the work order / project chosen). Admin / Accounts logins. No database change',
        ]],
        ['version' => '2.107.0', 'date' => '2026-12-14 19:46', 'title' => 'Salary paid project-wise or work order-wise; wage slips before the lock', 'type' => 'feature', 'notes' => [
            'Bank Letter → Salary payment: the salary is now marked paid for the projects chosen on the page - one project, one work order (choose it in the Work order / Project filters or Choose projects) or everything at once. A project whose attendance is not approved yet (e.g. TOXI) no longer stops the others: it is left out and listed, and marked later in its own batch with its own date and SBI / NEFT reference',
            'Each batch is listed on the card (paid on, how, references, projects, employees, amount, proof, who marked it). Only the projects in a batch are locked (attendance, sub-bill or direct bill, and the tax invoice holding them); the submission date skips their bills. A Super Admin can reopen one batch with a reason; its projects open again and can be marked paid again',
            'Wage slips can be printed as soon as the bank letter data is ready (attendance approved), before the salary is locked: dated today with the line "Salary to be credited to the bank account above (not yet marked paid)". Once a project is marked paid its slips carry that batch\'s date paid and SBI / NEFT reference instead. Buttons on the Bank Letter card at all times and on the Register of wages page. Database: new table salary_payment_projects and a label column on salary_payments; the one-per-month rule on salary_payments is removed (an index, no data); a batch already marked company-wide keeps all the projects it covered',
        ]],
        ['version' => '2.106.0', 'date' => '2026-12-14 19:26', 'title' => 'Salary paid, month lock and wage slips (Form VIII-C)', 'type' => 'feature', 'notes' => [
            'Bank Letter page: new card "Salary payment". After the bank transfer, the Accounts login (or a Super Admin) enters the date paid, how it was paid (SBI DCR, NEFT, RTGS, cheque or SBI DCR + NEFT), the SBI and / or NEFT reference (UTR / batch / cheque no.), remarks and an optional proof, and presses "Mark salary paid and lock". Once per company and month, after every project\'s attendance of that month is approved; it records the employees and the total paid',
            'The month is then locked for that company: attendance (edit, approve, Unlock to correct, Reset, extra hours), sub-bills, tax invoices and direct bills (Recalculate, number, date, lines added, delete, Undo submit, submission date) are refused with the reason. Payments received, sending a bill to the client, e-mail and signed copies stay open. A Super Admin can "Reopen month" with a reason (Activity log); mark paid again when done',
            'Wage slips in the owner\'s Annexure II layout, Form VIII-C (Rule 156), issued under Section 50(3) of the Code on Wages 2019: one per employee, two to an A4 page with a cut line - date of issue (= date paid), establishment and address, period, name, father\'s name, designation, UAN, full bank account number, wage period, rate (basic, D.A. 0, other allowances), amount payable, attendance, overtime, gross, PF / ESI / others (TDS + recovery), net wages paid and the payment line "Paid on … by … (refs)". Same figures as the register of wages and bank letter. Buttons on the Bank Letter card (whole company, or the chosen work order / project) and on the Register of wages page; PDF and Word; only after the salary is marked paid',
            'Database: one new table (salary_payments); nothing existing changed',
        ]],
        ['version' => '2.105.1', 'date' => '2026-12-10 22:46', 'title' => 'Payments: menu keeps your choice, figure boxes say what they count', 'type' => 'fix', 'notes' => [
            'Left menu "Payments received" now opens the page as you last left it - same tab, client, bill month, work order and dates - instead of starting again from all (per company, until you sign out). "Show all months and work orders" above the figure boxes clears the choice',
            'Payments received: when a bill month, client or work order is chosen (Paid / pending opens on the working month), a line above the figure boxes now says so - e.g. "Figures below are only for Nov 2026 bills" - with a link to show all months and work orders. Received ₹0.00 on Paid / pending for Nov 2026 meant nothing has been received yet for the November bills, not that nothing was received at all. Display only, no figures changed',
        ]],
        ['version' => '2.105.0', 'date' => '2026-12-10 22:29', 'title' => 'Payments received: work order-wise in one tab', 'type' => 'feature', 'notes' => [
            'Payments received opens on a new first tab "Work order-wise", laid out like the Sub-bills page: every sub-bill sent to the client, grouped under its work order (agency, client, number of sub-bills, billed, paid / not paid, still due, Enter payment for the unpaid ones), and for each sub-bill the project and PI, month and bill date, bill amount, TDS, GST TDS, other deduction, received, still due, status (Paid / Part paid / Entered, waiting for approval / Pending) and every payment against it (credit date, UTR / cheque, amount; waiting ones in amber), each a link. Sub-total under each work order and a grand total',
            'Choosing a work order (or client, or bill month) now shows its paid and pending sub-bills together in this one tab, instead of Receipts and Outstanding separately. Excel, PDF and Word of the same list. The other tabs (Receipts, Paid / pending, Outstanding, TDS & GST TDS) are unchanged; the figure boxes still open them. Display only, no database change',
        ]],
        ['version' => '2.104.1', 'date' => '2026-12-10 22:27', 'title' => 'Month bar: Submitted / Paid, and what is still in draft', 'type' => 'fix', 'notes' => [
            'Month bar: a finished month now says "Submitted" (every attendance approved, every sub-bill and tax invoice submitted), or "Paid" once every bill is paid - before it said "Done". A month stays blue "Draft" while even one attendance, sub-bill or tax invoice of that month is still in draft; holding the mouse over the month says how many and of what',
            'Clicking the month opens its panel, which now lists by name the items still in draft (e.g. Sub-bill SW/024/26-27(HKP), Tax invoice SW/024/26-27), each a link to open and submit it. Display only, no database change',
        ]],
        ['version' => '2.104.0', 'date' => '2026-12-09 13:52', 'title' => 'Tax invoice and direct bill as Excel', 'type' => 'feature', 'notes' => [
            'Green "Tax invoice (Excel)" button on every tax invoice page (SWACHHA and Z Plus, regular bills made from sub-bills) and "Bill (Excel)" on the new direct bills of Z Plus work orders: the same invoice as the PDF in an Excel sheet - agency heading, invoice no / reference / date, contract, FROM / TO, posts (manpower, days, rate, amount), EPF / ESI / service charge / CPOH lines and lines added by hand, GST, grand total, rounding off, words, bank details and signature',
            'Amounts are numbers with 2 decimals in Indian grouping (1,46,561.43), each one the bill\'s own exact figure, so the sheet agrees with the PDF to the paisa. Admin / Accounts logins; downloads are recorded in the Activity log. No database change',
        ]],
        ['version' => '2.103.0', 'date' => '2026-12-09 13:05', 'title' => 'Direct bills for Z Plus clients: one bill = the tax invoice, live, with Add line', 'type' => 'feature', 'notes' => [
            'Work orders with pay rules (ASI, TBPM, CPWD BBSR, CPWD Berhampur, CRPF, OCC, BJB College, Khurda Cook) now get one direct bill a month: the bill is the tax invoice, no sub-bill and no separate tax invoice. Made when the month\'s attendance is approved, numbered from the agency\'s series (ZP/26-27/…, editable) with the client\'s reference (e.g. ZP/CPWD/BBSR/…)',
            'The bill page shows the bill live as it will print. "Add line": description, quantity, rate (or amount) like in Excel - added after the service charge and before GST, and the totals, GST and rounding are worked out again at once; Remove takes a line out. Bill date, period from / to (calendar dates, e.g. CRPF 28 Sep to 27 Oct) and reference can be changed. Paid bills cannot be changed. PDF and Word',
            'Work order → Pay rules has a new part "The bill (tax invoice)": service charge % and on what (wages / wages + EPF + ESI / sub-total), with or without GST inside, CPOH %, EPF lines (12 + 0.5 + 0.5, 12%, 13% or none), ESI (3.25%, fixed e.g. ₹1,200 for CPWD Berhampur, or none), bonus / allowance before or after the service charge, calendar days (TBPM), period start day (CRPF 28th) and reference pattern. Ready settings for each client reproduce the owner\'s October bills to the rupee',
            'Pay for these work orders is now to the paisa (owner): salary payout sheet, bank letter, NEFT and DCR files carry paise. TDS 2% is off for them. ASI overtime at double rate (day rate ÷ 4 an hour). CPWD employee EPF on a fixed ₹15,000 pro rata; CRPF on days × ₹500. Applies to past months when a month is recalculated. Other work orders (ICMR, SWACHHA) are unchanged',
            'Month Tracker, Client desk and the step bar show Attendance → Bill / Tax invoice → Payment for direct bills. Database: new columns on wage_rules and invoices and one new table invoice_extra_lines; nothing existing changed',
        ]],
        ['version' => '2.102.0', 'date' => '2026-12-09 12:01', 'title' => 'Z Plus pay rules, extra hours, bonus, allowance and recovery', 'type' => 'feature', 'notes' => [
            'Work order → Pay rules (owner / Super Admin only; others can look): how the staff of a Z Plus work order are paid - man-day working, no work no pay, everything pro rata. Ready settings from the owner\'s own sheets: Standard (ASI, TBPM: at most 26 days in a 30-day month, 27 in a 31-day month), CPWD BBSR (extra hours ₹114.75 an hour, at most 50 hours), CRPF (employee EPF 12% on days × ₹500, bonus ₹57.72 a day), OCC (no day limit for double duty; monthly bonus and allowance per post, e.g. ₹1,131 + ₹1,000 for 26 days, pro rata, paid on top of the net wages), Fixed monthly (BJB College, Khurda Cook). A work order without pay rules is paid exactly as before',
            'Attendance / Client desk → Extras & recovery (per project and month): extra hours for each employee (billing staff), and a Recovery with its reason (owner only) - taken from the employee\'s salary and kept by Z Plus; the bill to the client is not changed and stays at the tender value. Closed once the month\'s sub-bill is paid',
            'Salary payout sheet, bank letter, statutory report and Register of wages follow the pay rules: net paid = basic + extra hours + bonus + allowance − EPF − ESIC − TDS − recovery, whole rupees per person. The register shows Extra hours, Bonus, Allowance and Recovery columns only where used, with the reason in Remarks. ASI work orders made by zplus:setup-asi get the Standard rules',
            'Database: three new tables (wage_rules, wage_rule_posts, wage_extras); nothing existing changed. The bills (service charge, EPF/ESIC lines, bonus/allowance lines, TBPM / CPWD / CRPF formats) come next',
        ]],
        ['version' => '2.101.0', 'date' => '2026-12-09 11:43', 'title' => 'Client desk: one client, everything in order', 'type' => 'feature', 'notes' => [
            'New page Overview → Client desk: choose the client (ASI, BJB College, CPWD, CRPF, OCC …) from the drop-down and the month. Every work order of that client is shown with its five steps in order - 1 Work order, 2 Employees & attendance, 3 Register of wages, 4 Sub-bills, 5 Tax invoice & payment - each green (done), amber (in progress) or grey (not started), and one row per project: staff on the post (with Fill vacancy), attendance state (opens the sheet or starts it), register of wages PDF / Excel once attendance is approved, the sub-bill with its status and amount, and the tax invoice. Figure boxes for the client: work orders, staff, attendance approved, sub-bills made, billed in the month. Display only',
            'Register of wages can now be taken for a whole client (all its work orders, one page each): button on the Client desk. No database change',
        ]],
        ['version' => '2.100.0', 'date' => '2026-12-09 11:31', 'title' => 'ASI work orders and Register of wages (Form X)', 'type' => 'feature', 'notes' => [
            'New page Operations → Register of wages: agency + month + work order / project, one row per employee from approved (locked) attendance, in the owner\'s Form X layout (Rule 26(1), Central Minimum Wages Rules 1950): minimum rate, basic, D.A., days, overtime, gross, employee EPF, ESIC, other deduction (TDS), total deduction, net paid, A/c number, bank. PDF / Word (one page per work order, landscape, signed M/S Z PLUS SURAKHYA SEVA / Managing Partner) and Excel. Figures are the salary payout sheet\'s, so the register, payout sheet and bank letter agree. Full account numbers only for Admin / Accounts logins. Read only, no database change',
            'Set-up command for the 7 ASI (Archaeological Survey of India, Bhubaneswar) GeM orders of Z Plus: `php artisan zplus:setup-asi` shows what it would add, `--apply` saves it - client ASI, 7 work orders US-I to US-VII (daily billing, SAC 998514, service charge 3.85% incl. GST, GST 18%, EPF 13%, ESIC 3.25%), one project each (ASI-US-I …) with an Unskilled post (US-I 2 at ₹556/day; US-II to US-VII 1/1/2/3/3/2 at ₹483/day). Work orders already there are left as they are. Bid number left blank (GeM direct orders); staff to be added on the posts',
            'Not yet: the 26 / 27 day limit, overtime and bonus, and the new ASI tax invoice - coming next',
        ]],
        ['version' => '2.99.4', 'date' => '2026-12-08 11:59', 'title' => 'Paid / pending columns lined up', 'type' => 'fix', 'notes' => [
            'Payments → Paid / pending: every client block now uses the same fixed column widths, so Sub-bill no., Work order, Month, Bill date, Tax invoice, the three amounts, Status and Enter payment stand in one straight column down the whole page. Amounts right-aligned with even digits; long sub-bill or work order numbers show in full when you hold the mouse over them. Display only',
        ]],
        ['version' => '2.99.3', 'date' => '2026-12-08 11:42', 'title' => 'Sub-bill goes back into its tax invoice after Unlock to correct', 'type' => 'fix', 'notes' => [
            'After "Unlock to correct" a sub-bill is taken out of its tax invoice; when the month is approved again and the sub-bill is made again, it now goes back into the same tax invoice by itself (same tax invoice number, total worked out again, noted in the Activity log). Before, it was left outside (e.g. ZP/104/26-27(EMA))',
            'Sub-bill page: a sub-bill that is not in a tax invoice while its work order already has an unpaid tax invoice for that month shows "Add to tax invoice …" (in place of Make tax invoice). One click puts it back and opens the tax invoice. If that tax invoice was already submitted, send the client the corrected PDF. Never into a paid tax invoice. No database change',
        ]],
        ['version' => '2.99.2', 'date' => '2026-12-08 11:14', 'title' => 'Reason box on Delete draft sub-bill', 'type' => 'fix', 'notes' => [
            'Sub-bill page: "Delete draft" on a draft sub-bill that is already in a tax invoice now shows the box for the reason. Before, the box was missing and the delete stopped with "Write why the sub-bill is deleted". Super Admins may leave it empty. No database change',
        ]],
        ['version' => '2.99.1', 'date' => '2026-12-08 10:51', 'title' => 'Delete an employee who only has a letter', 'type' => 'fix', 'notes' => [
            'An employee with no attendance and no sub-bill can now be deleted even if an appointment letter was made for them (opening the letter once records a letter number, which kept many migration duplicates from being deleted). The letter entry goes with the employee and its number is written in the Activity log',
            'Employees list: such records show "Not used · 1 letter"; the "Not used (can be deleted)" filter now includes them. Employees with attendance or a bill are still kept (set Inactive). No database change',
        ]],
        ['version' => '2.99.0', 'date' => '2026-12-08 02:44', 'title' => 'Paid / pending client by client, month in a drop-down', 'type' => 'feature', 'notes' => [
            'Payments received: new tab "Paid / pending". Choose the Bill month (drop-down of months that have bills; opens on your working month) and a Client (or all): every sub-bill sent to the client for that month, one block per client, with bill amount, received + deducted, still due, tax invoice number and a status - Paid, Part paid, Entered (waiting for approval) or Pending - plus totals per client and overall, and Enter payment on unpaid rows. Excel / PDF / Word of the same list',
            'The Client and Bill month drop-downs also narrow the Receipts and Outstanding tabs',
            'Sub-bills and Tax invoices: new "Not paid" tab (sent to the client, not yet paid) next to Paid, and a "Paid / pending by client" link to the new tab with the same client and month. Fixed: Sub-bills page error when filtering by status together with a client',
            'Display only: no amount, bill or payment changes. No database change',
        ]],
        ['version' => '2.98.1', 'date' => '2026-12-08 02:38', 'title' => 'Replacement after lock: month before the pinned month too', 'type' => 'fix', 'notes' => [
            'Replace pop-up: a leaver whose month is already locked can now be entered for last month AND for the month before your pinned month (e.g. pinned November → October allowed). Same safety as before: the locked attendance must pay nothing after the last working day, the bill stays as it is, the leaver turns Inactive at once and the new person must join in a month that is not locked',
            'The message now names the allowed months. No database change',
        ]],
        ['version' => '2.98.0', 'date' => '2026-12-08 02:27', 'title' => 'See where an employee is used (find duplicates to delete)', 'type' => 'feature', 'notes' => [
            'Employees page: new filter "Used in bills" - Used (has attendance or a sub-bill line), Not used (can be deleted) and Same name twice (the same name more than once in an agency, e.g. two Employee IDs left over from the data migration). Under each Employee ID a small note says "3 mo attendance · 3 sub-bills" or a green "Not used"',
            'Employee page: new card "Where this employee is used" listing every month of attendance (project, paid days, link to the sheet) and every sub-bill line (bill number, month, days, amount), with a warning and links when another Employee ID has the same name. "Not used" means the Delete button works (same rule as before: no attendance, no sub-bill line, no letter)',
            'Display only: nothing is deleted or changed by this. No database change',
        ]],
        ['version' => '2.97.1', 'date' => '2026-12-08 02:10', 'title' => 'Month Check in four columns', 'type' => 'fix', 'notes' => [
            'Month Check: Attendance, Sub-bills, Tax invoice and Payments received now stand side by side, left to right (two by two on narrower screens, one under the other on a phone). Each project\'s checks are on one line (e.g. "DUMKA attendance locked · every employee on its posts is in the sheet"), coloured by the worst of them, with a small button to the page where it is fixed',
            'The detail tables (employee check, sub-bill of every project, UTR of every sub-bill) are full width below the columns. Fixed: the tax invoice table was not shown. Read only, no database change',
        ]],
        ['version' => '2.97.0', 'date' => '2026-12-08 01:50', 'title' => 'Quieter, cleaner design', 'type' => 'feature', 'notes' => [
            'Every page: flat white panels with a thin border instead of tinted boxes and soft shadows; smaller corners (panels, buttons, tags); figure boxes with a small grey icon instead of a coloured circle (red stays for problems); headings a little lighter; the active menu item marked with a line on the left; selected tabs in navy; no jumping on hover; a clear blue outline when moving with the keyboard; animations off for anyone who has turned motion off on their computer',
            'Sign-in page: plain navy panel naming what GuardSeva does and the month\'s order of work (Attendance → Sub-bills → Tax invoice → Payments) in place of the decorative shapes and the sample dashboard with made-up figures; solid Sign in button. The form, its checks, the lock after 5 wrong passwords and all wording on the form are unchanged',
            'Your colours stay: navy menu, blue actions, PDF red / Word blue / Excel green / ZIP yellow buttons. Only styles changed: no page, button, form, calculation or file is different. No database change',
        ]],
        ['version' => '2.96.0', 'date' => '2026-12-08 01:43', 'title' => 'Bank Letter filters and NEFT file total', 'type' => 'feature', 'notes' => [
            'Bank Letter page: Client, Work order and Project filters next to Month and Agency, as on the other pages (each list narrows the next). Only the chosen work order / project\'s staff are in the letter, the Excel, the NEFT file and the DCR file; "Choose projects" still works inside the filter; Clear brings everyone back',
            'NEFT file (Excel and PDF): a bold Total row under the amount column, as in the DCR file (a number, not a formula). Amounts themselves unchanged. No database change',
        ]],
        ['version' => '2.95.1', 'date' => '2026-12-08 01:37', 'title' => 'Replacement after last month is locked', 'type' => 'fix', 'notes' => [
            'Replace staff now also works when the last working day is in LAST month and that month\'s attendance is already locked (owner, 7 Dec 2026). Allowed only when the locked attendance pays the person leaving nothing after the last working day, so the sub-bill and tax invoice stay exactly as they are; the person leaving turns Inactive at once',
            'The new person must join in a month that is not locked (e.g. from 1st of this month); older locked months and attendance that does not agree still need "Unlock to correct" first, with a message saying so. Recorded in the Activity log. No database change',
        ]],
        ['version' => '2.95.0', 'date' => '2026-12-07 22:38', 'title' => 'Month Check', 'type' => 'feature', 'notes' => [
            'New Overview → Month Check (Admin / Accounts): one work order and month checked from employee to payment. 1 Attendance: every project has its sheet and every employee on a post that month is in it. 2 Sub-bills: every employee in the approved attendance is a line in the sub-bill with the same days (employee-by-employee table: Match / Not in sub-bill / Billed, not in attendance / Days differ / Missing from attendance). 3 Tax invoice: one tax invoice holding a sub-bill for every project, its total equal to its sub-bills, Draft while money is received flagged. 4 Payments: each sub-bill\'s UTR, credit date, received, TDS + GST TDS and still due; UTR entered twice and credit date before the bill month in red; waiting for approval in amber; one NEFT paying several sub-bills shown as a blue note (allowed)',
            'Left panel with the four steps and the number of problems; four figure boxes; "Problems only" hides the green lines; every line has a button to the page where it is fixed. Buttons "Check month" on each Month Tracker work order and "Month check" on the tax invoice page',
            'Read only: it changes nothing and works no amount out again (except comparing the tax invoice total with its sub-bills). No database change',
        ]],
        ['version' => '2.94.0', 'date' => '2026-12-07 22:11', 'title' => 'Maker can pull back, unlock, undo and delete (with remarks)', 'type' => 'feature', 'notes' => [
            'Pull back: anything sent for the owner\'s approval (attendance, new employee, change of post / rate / bank / EPF-ESIC-TDS, post rate) can be taken back by the maker before it is decided, with remarks. Attendance opens again as Draft; a new employee stays Inactive; a held change is dropped and the old details stay. Button on the Approvals page, the attendance page and the employee page',
            'Unlock to correct: Accounts (and Admin) can unlock an approved month with remarks. Its sub-bill is removed and taken out of the tax invoice (worked out again), and the owner\'s approval no longer counts: lock and send again; on approval the sub-bill is made again with the same number. Refused when the sub-bill or tax invoice is paid or a payment is entered',
            'Accounts can now also: Undo submit of a sub-bill / tax invoice (with reason, as before); delete any sub-bill or tax invoice that is not paid (with reason; refused while a payment is entered); reset a month (with reason); pull back or delete a payment received that is not yet approved (with remarks). Approved payments and anything paid stay untouchable; payments are still approved by a Super Admin (not the person who entered them) and attendance by the owner',
            'Every action needs remarks and is recorded in the Activity log. Only the agency\'s own records (cross-agency test covers the Accounts login too). No database change',
        ]],
        ['version' => '2.93.0', 'date' => '2026-12-07 21:10', 'title' => 'Take backup now', 'type' => 'feature', 'notes' => [
            'Developer login only: "Take backup now" button on the dashboard backup card and on Setup → Backups. A job on the server checks every minute, runs the same backup script as the nightly backup and reports back; the card shows Waiting for the server → Backup running → Backed up · Ends with "-- Dump completed": safe to go ahead (it reloads itself while waiting). Failed or not picked up within 10 minutes is shown too',
            'One-time server set-up needed: docs/guides/BACKUPS.md section 4 (a small script + one crontab line). Each manual backup is also kept as its own file (db-DATE-TIME-manual.sql.gz), 14 days like the rest',
            'New table backup_requests (additive only). Every request is recorded in the Activity log',
        ]],
        ['version' => '2.92.0', 'date' => '2026-12-07 20:57', 'title' => 'Month pay for all employees: Employee Management + Month-wise payments', 'type' => 'feature', 'notes' => [
            'Employee Management list redesigned: post, project code and Project In-charge one below the other, mobile under the name, bank with the EPF / ESIC / TDS switches below it; the space saved shows the chosen month\'s attendance and pay for every employee (attendance codes, paid days, earned, EPF, ESIC, TDS, net paid, sub-bill) with a total row. "Pay for" month box; opens on the pinned / last month',
            'New "Month-wise payments" button (top right) opens one page with every employee\'s month-wise attendance and pay, grouped by month with month totals: filters From / To month, Agency, Work order, Project, Locked / not locked and search; links to the employee, bank letter and sub-bill',
            'Same figures as the employee page, the salary payout sheet and the bank letter (net = earned − EPF 12% − ESIC 0.75% − TDS 2%, whole rupees). Display only; no database change',
        ]],
        ['version' => '2.91.1', 'date' => '2026-12-07 20:15', 'title' => 'Payments: Save and enter next NEFT', 'type' => 'fix', 'notes' => [
            'When the client pays the sub-bills of one work order by separate NEFTs (e.g. DBT and MSG, each with its own UTR, amount and dates), enter one payment per NEFT: the new "Save and enter next NEFT" button saves this one and opens the form again for the same work order with the sub-bills still due already ticked, ready for the next UTR, dates and amount',
            'One payment = one bank credit, as on the bank statement (owner\'s choice, 7 Dec 2026); TDS, ageing and reports unchanged. No database change',
        ]],
        ['version' => '2.91.0', 'date' => '2026-12-07 19:54', 'title' => 'Month Tracker, step bar, My tasks and system health', 'type' => 'feature', 'notes' => [
            'New Overview → Month Tracker: every project of every work order for one month, moving through Attendance → Sub-bill → Tax invoice → Payment as a progress row (green done, amber waiting, grey not reached, red stuck too long: attendance not locked by the 5th of next month, payment not received 30 days after the tax invoice). One "Next step" button per row opens the right page. Filters Agency / Month / Client / Work order; opens on the pinned month',
            'Clickable figure boxes: Attendance pending, Sub-bills to make/submit, Tax invoices to make/submit, Payment due, Fully paid work orders. Charts: where the projects are, billed vs received (last 6 months), outstanding by work order by age (0-30 / 31-60 / 61-90 / 90+), and the dates for the month (attendance by the 5th, wages by the 7th, EPF/ESIC by the 15th) ticked or red',
            'Step bar at the top of the Attendance, Sub-bill, Tax invoice and Payment pages: ① Attendance › ② Sub-bill › ③ Tax invoice › ④ Payment with "you are here" and a "Next:" button; it updates after every save',
            'Dashboard "My tasks" for each user: Super Admins see approvals and payments waiting for them; Accounts see sub-bills / tax invoices to submit, payments to enter and items returned to them',
            'Developer only: System health card (version live, errors today in the app log, sign-ins today, changes today, today\'s timeline) and data checks (staff without bank details, over-filled posts, months locked without a bill, bills without a tax invoice, payments waiting over 3 days), each red or green and clickable',
            'Display only: no figures, bills or records change; no database change',
        ]],
        ['version' => '2.90.0', 'date' => '2026-12-07 19:44', 'title' => 'Pin month: month bar on every page', 'type' => 'feature', 'notes' => [
            'A month bar at the top of every page shows the financial year April to March, each month coloured from real data: green Done (every sub-bill and tax invoice submitted or paid), amber Pending (attendance not started or waiting for approval, sub-bill or tax invoice not made yet), blue Draft (something still being entered), grey No work. No overdue colour. Arrows change the financial year; scroll, drag, swipe or use the arrow keys to move along the months',
            'Click a month to see its panel: 1 Prepare (attendance), 2 Check (sub-bills), 3 Submit (tax invoices with numbers and date), 4 Track (payments), each a link to that page for the month, plus the latest history from the Activity log',
            '"Pin month" (per user) makes every month page (Attendance, Sub-bills, Tax invoices, Bank Letter, Statutory, Post-wise summary, Month bill, Reports, Project In-charge, Work order papers) open on that month, also after signing out and in again. Pinning another month replaces it; Unpin goes back to last month. A month chosen on a page still works as before. Pins are recorded in the Activity log',
            'New column users.pinned_month (empty = not pinned); no bill figures change',
        ]],
        ['version' => '2.89.0', 'date' => '2026-12-07 19:28', 'title' => 'Work Orders: Work order and Project filters', 'type' => 'feature', 'notes' => [
            'Work Orders page: new "Work order" and "Project" drop-downs next to Agency, as on Attendance and Sub-bills. Choosing a work order shows only that card and the Project list offers only its projects; choosing a project shows its work order card with only that project. Changing the agency clears both. The Excel download follows the same filters',
            'Display only; nothing else changes',
        ]],
        ['version' => '2.88.0', 'date' => '2026-12-06 09:10', 'title' => 'Undo submit for sub-bills and tax invoices', 'type' => 'feature', 'notes' => [
            'Super Admins get a red outline "Undo submit" button on a submitted sub-bill and on a submitted tax invoice. It asks for the reason and to type UNDO, then moves the bill back to Draft with the same number and amounts; undoing a tax invoice moves its submitted sub-bills back too. The bill leaves Payments received → Outstanding until it is submitted again',
            'Refused when a payment is already entered against the bill (delete that payment first), when the bill is Paid, or for a sub-bill whose tax invoice is submitted (undo the tax invoice instead). Every undo is recorded in the Activity log with who, when and why. Nothing is deleted; amounts unchanged',
        ]],
        ['version' => '2.87.3', 'date' => '2026-12-06 08:47', 'title' => 'Payment credited before the bill date accepted again', 'type' => 'fix', 'notes' => [
            'Payments received: a payment credited before the sub-bill\'s bill date is accepted again (e.g. SW/002/26-27(DEB), October 2026, bill dated 01.12.2026, money credited 27.11.2026). Bills are often dated, or re-dated by the submission date, after the money comes in',
            'The check now only refuses a credit date before the start of the bill month (an October 2026 bill cannot be paid before 1 October 2026), which still catches a day/month mix-up such as 01/12/2026 read as 12 January 2026',
        ]],
        ['version' => '2.87.2', 'date' => '2026-12-04 17:53', 'title' => 'Enter payment opens the payment already entered', 'type' => 'fix', 'notes' => [
            'Payments received → Outstanding: for a sub-bill whose payment is already entered and waiting for approval, "Enter payment" is no longer greyed out: it opens that entered payment (UTR, dates, account, TDS, GST TDS, amount received) so the details can be checked; Change is there if something is wrong. No second payment can be entered for it',
        ]],
        ['version' => '2.87.1', 'date' => '2026-12-04 17:48', 'title' => 'Payment already entered shown in green; date mix-ups caught', 'type' => 'fix', 'notes' => [
            'Payments received → Outstanding: a sub-bill whose payment is already entered and waiting for a Super Admin shows a green "Already entered · waiting for approval" (click to open it) and its "Enter payment" button is greyed out. If only part was entered, it shows "Entered ₹… · waiting for approval" and the button stays on for the rest. Still counted as due until approved',
            'Dates: the date boxes follow the browser\'s own style (on an English (US) browser 01/12/2026 means 12 January). Every date box now writes the chosen date in words below it, e.g. "= Tue, 01 Dec 2026", so a mix-up is seen before saving. A payment whose credit date is before the bill date of a sub-bill is now refused with a message to check the day and month',
        ]],
        ['version' => '2.87.0', 'date' => '2026-12-04 17:43', 'title' => 'Payments received: click a figure box to see those records', 'type' => 'feature', 'notes' => [
            'Payments received: the figure boxes are now clickable. "Received (approved)" shows the approved payments only, "TDS (income tax)" and "GST TDS" open the TDS & GST TDS tab, "Outstanding now" opens the Outstanding tab, and "Waiting for approval" lists every payment waiting for a Super Admin (any credit date, so the list matches the count). The chosen box is outlined; "Show all payments" goes back',
            'When a work order is chosen, "Waiting for approval" now counts only that work order\'s payments (before: all). Amounts and approvals unchanged; Excel / PDF follow the list shown',
        ]],
        ['version' => '2.86.0', 'date' => '2026-12-04 17:19', 'title' => 'Bank Letter: click a figure box to see that list', 'type' => 'feature', 'notes' => [
            'Bank Letter: the figure boxes are now clickable. "SBI accounts" shows only the SBI list, "Other banks, NEFT" only the NEFT list, "Employees in the letter" and "Total to be debited" show the whole list again; "Bank details missing" (when not 0) jumps to the staff whose bank details are missing. The chosen box is outlined and a line "Showing … only – Show all" appears above the table',
            'Display only: the bank letter PDF/Word, Excel, NEFT and DCR files still have everyone. Amounts unchanged',
        ]],
        ['version' => '2.85.3', 'date' => '2026-12-04 17:12', 'title' => 'Bank Letter: projects chosen in a pop-up', 'type' => 'fix', 'notes' => [
            'Bank Letter: the long list of project names under the buttons is replaced by one short line, "Projects in the letter: all 27 included", with a "Choose projects" button. The tick boxes are in a pop-up (project code, full name below it and on pointing, Tick all / Untick all, Update)',
            'When projects are left out the line shows "25 of 27 projects included" and the codes left out. Letter, NEFT / DCR files and amounts unchanged',
        ]],
        ['version' => '2.85.2', 'date' => '2026-12-04 17:03', 'title' => 'Bank Letter buttons in one row', 'type' => 'fix', 'notes' => [
            'Bank Letter: the heading (agency, month, employees, total) is on the first line and all file buttons (Bank letter PDF / Word, Excel, DCR file, NEFT file Excel / PDF / Word) sit together in one row below it, slightly smaller, instead of wrapping onto two lines. On a narrow screen the row scrolls sideways',
            'Layout only; files, amounts and permissions unchanged',
        ]],
        ['version' => '2.85.1', 'date' => '2026-12-04 16:56', 'title' => 'File buttons in Adobe / Excel / Word colours', 'type' => 'fix', 'notes' => [
            'Every PDF button is now Adobe Acrobat red, every Excel button Microsoft Excel green, every Word button Microsoft Word blue, and ZIP buttons compressed-folder yellow, on all pages. The Bank Letter page\'s "Download all PDFs (ZIP)" is now a yellow ZIP button too',
            'Only the colours change; nothing else. Return / Delete / Reset stay red outline-style buttons with their confirm boxes',
        ]],
        ['version' => '2.85.0', 'date' => '2026-12-04 15:41', 'title' => 'DCR file for SBI accounts', 'type' => 'feature', 'notes' => [
            'Bank Letter: new purple "DCR file (Excel)" button. It makes the bank\'s bulk upload sheet for the SBI accounts in the layout of SWACHHA\'s own DCR sheet: sn, corp acct no (the agency\'s account), product code DCR, beneficiary name (as per bank), beneficiary account no. (kept exact as text), Amount (net pay in whole rupees, as in the bank letter) and remarks (SAL OCT 2026), with the total under Amount',
            'Only SBI accounts are in the DCR file; NEFT accounts are in the NEFT file. Works for both agencies; same rules as the NEFT file (owner\'s payout approval, Super Admin / Accounts only, every download in the Activity log). Amounts unchanged',
        ]],
        ['version' => '2.84.0', 'date' => '2026-12-04 14:16', 'title' => 'NEFT file with NEFT accounts only', 'type' => 'feature', 'notes' => [
            'Bank Letter: the NEFT file (Excel, PDF and Word) now lists only the staff paid by NEFT (other banks, Grameen SBIN0RR… and accounts marked "Pay by NEFT"), each with its IFSC. SBI accounts are no longer in the NEFT file as DCR rows: they are paid through the bank letter\'s SBI list',
            'The NEFT file buttons are greyed out when a month has no NEFT accounts. The bank letter itself and all amounts are unchanged',
        ]],
        ['version' => '2.83.0', 'date' => '2026-12-04 13:42', 'title' => 'Bank changes waiting for approval highlighted', 'type' => 'feature', 'notes' => [
            'When an employee\'s IFSC, account number, bank name, name as per bank or "Pay by NEFT" is added, removed or changed and is waiting for the owner\'s approval, it is highlighted in amber with a note such as "IFSC: CNRB0002957 → SBIN0000001" (or "→ (removed)")',
            'Shown on the Bank Letter page (the changed cells of that employee\'s row, plus a note under it; also in the "Bank details missing" list) and in the employee\'s Bank & payout section (edit form) and on the employee page',
            'Until approved, the old bank details are still used in the bank letter and NEFT file; once approved (or returned) the highlight goes and everything looks normal again. Account numbers in the note show only the last 4 digits',
        ]],
        ['version' => '2.82.0', 'date' => '2026-12-04 13:29', 'title' => 'Show the full bank account number on click', 'type' => 'feature', 'notes' => [
            'Employee edit form and employee page: a small "Show" button next to the saved account number (••••1234) shows the full number on click, and "Hide" masks it again. Only for logins allowed to see bank details (Super Admins / Accounts); other logins and the other agency cannot get it',
            'The number is fetched only when clicked (never left in the page or the form box), is not kept by the browser, and every click is recorded in the Activity log (without the number). Saving the form still keeps the stored number when the box is left blank',
        ]],
        ['version' => '2.81.0', 'date' => '2026-12-04 13:24', 'title' => 'Grameen / SBIN accounts by NEFT, bank details missing fixed', 'type' => 'feature', 'notes' => [
            'Bank Letter: an IFSC starting SBIN0RR (a Grameen bank sponsored by SBI, e.g. SBIN0RRVCGB) is no longer taken as SBI; it goes in the NEFT list and NEFT file with its IFSC, marked "Grameen"',
            'New "Pay by NEFT" button on the Bank Letter page for any account whose IFSC starts with SBIN but is with another bank (and an "SBI" button to move it back); also a "Pay by NEFT" tick on the employee form. Like other bank changes it waits for the owner\'s approval',
            'Bank Letter page now lists the SBI accounts first, then the other banks by NEFT, as in the letter',
            'Employees: "Bank details missing" now counts only staff with no account number, or no IFSC for a bank other than SBI (SBI accounts with account number only are complete); click the card to list exactly those staff',
        ]],
        ['version' => '2.80.3', 'date' => '2026-12-04 09:38', 'title' => 'Add post only for newly approved projects', 'type' => 'fix', 'notes' => [
            'Posts page: the blue Add post button still opens the window, but a post can now be added there only to a newly approved project: either a project entered in the same window ("New project") or an existing project that has no posts yet. Projects that already have their posts as per the work order are no longer listed, and the app refuses them with a clear message',
            'Vacant places are still filled with Fill on the post; a new designation after a contract amendment is still added on the work order page. The same rule applies to "Add new post" on the employee form. No data changed',
        ]],
        ['version' => '2.80.2', 'date' => '2026-12-04 09:02', 'title' => 'EPF deduction report in portrait', 'type' => 'fix', 'notes' => [
            'Statutory deductions: the EPF report PDF (and Word) is now portrait like the ESIC and TDS reports; its table uses a slightly smaller font so all 11 columns fit the page width. Figures unchanged',
        ]],
        ['version' => '2.80.1', 'date' => '2026-12-04 08:54', 'title' => 'Statutory deductions tables lined up', 'type' => 'fix', 'notes' => [
            'Statutory deductions page: every project table now has the same column widths, so Emp ID, Name, UAN / ESIC IP / PAN, Post, Days and all amount columns line up from one project to the next; amounts are right-aligned in even figures, and the grand total sits in the same columns. On narrower screens the table scrolls sideways instead of squeezing or cutting figures. PDFs and figures unchanged',
        ]],
        ['version' => '2.80.0', 'date' => '2026-12-04 08:43', 'title' => 'The app is now called GuardSeva', 'type' => 'feature', 'notes' => [
            'GuardSeva everywhere: browser-tab titles, the sidebar (GuardSeva / Admin console or PI portal), the choose-company page, error pages and the Data Upload Excel templates (file names now start with GuardSeva-)',
            'New blue shield logo in the sidebar and as the browser-tab / phone home-screen icon, in place of the red Z+',
            'Agency names, letterheads, bills and all PDFs are unchanged (they carry each agency\'s own name). No data or sign-in changes',
        ]],
        ['version' => '2.79.0', 'date' => '2026-12-04 08:32', 'title' => 'New sign-in page (GuardSeva)', 'type' => 'feature', 'notes' => [
            'The sign-in page is redesigned as a split screen: a dark navy panel with the GuardSeva name, "Make your work flow beautifully." and a sample dashboard preview on the left, and the sign-in box on the right ("Welcome back", Email, Password with a show / hide eye, Forgot password?, Sign in). On phones only the sign-in box shows, with a small logo above it',
            'The page now says GuardSeva instead of ZPlus Manpower (sign-in page only; the rest of the app is unchanged for now)',
            'Sign-in works exactly as before: same address, CSRF protection, per-account lock after 5 wrong passwords, sign-in log, PI and company-choice redirects. The Sign in button can be pressed once only. Still no "remember me" (office PCs are shared); Forgot password explains that the administrator resets passwords, as before',
        ]],
        ['version' => '2.78.0', 'date' => '2026-12-03 23:17', 'title' => 'Statutory deductions: EPF, ESIC and TDS reports', 'type' => 'feature', 'notes' => [
            'New menu Operations → Statutory deductions: choose the month (and agency for both-agency logins), all work orders or one work order, all projects or one project. Tabs EPF / ESIC / TDS list the staff whose deduction is switched on, by work order and project with sub-totals and a grand total',
            'Each report is its own PDF, Word and Excel on the agency letterhead (with the EPF code, ESIC code or PAN): EPF = Emp ID, name, UAN, post, days, gross earned, EPF wages (up to the ceiling), employee 12%, employer 13%, total; ESIC = ESIC IP no., gross, employee 0.75%, employer 3.25%, total; TDS = PAN, gross, TDS 2%, net paid',
            'Employee deductions are the same whole-rupee figures as on the salary payout sheet and bank letter; the employer share is per person to the paisa at the work order\'s rates. Staff without UAN / ESIC IP / PAN are marked "missing" in red. Only approved (locked) attendance months; nothing is stored or changed',
        ]],
        ['version' => '2.77.2', 'date' => '2026-12-03 23:00', 'title' => 'Same month picker on Project In-charge', 'type' => 'fix', 'notes' => [
            'Project In-charge page: the Month box is now the same picker as on Attendance, Sub-bills and Tax invoices (shows e.g. "November 2026"; one click opens the year with all 12 months, arrows for the previous / next year). Choosing a month shows its figures at once',
        ]],
        ['version' => '2.77.1', 'date' => '2026-12-03 22:55', 'title' => 'Project In-charge cards lined up', 'type' => 'fix', 'notes' => [
            'Project In-charge page: the project chips, sub-bills and attendance sit in fixed columns, so they line up on every card whatever the number of projects; the Edit / allot projects button stays on one line. On narrower screens (laptops) the figures move to a second line under the PI\'s name, still in the same columns',
        ]],
        ['version' => '2.77.0', 'date' => '2026-12-03 22:48', 'title' => 'Project In-charge cards with projects, sub-bills and attendance', 'type' => 'feature', 'notes' => [
            'Project In-charge page: each card now shows a chip per project with its short code and staff on post (green = every place filled, amber = vacancy; click to open the work order), and a filled bar (staff on post / sanctioned places) for all the PI\'s projects',
            'The chosen month\'s sub-bills: total amount and how many projects have their sub-bill (e.g. 3/4 made); pointing at it shows how many are Draft / Submitted / Paid',
            'The month\'s attendance: how many projects are approved, waiting for approval (submitted by the PI), being entered or not started; click for the list with a link to each attendance sheet',
            'New Month picker on the filter bar for these figures; it starts on the latest month that has a sub-bill (else last month). Display only: no amounts or records change',
        ]],
        ['version' => '2.76.3', 'date' => '2026-12-03 22:33', 'title' => 'Add Project greyed out once a work order has its projects', 'type' => 'fix', 'notes' => [
            'Work Orders page: the Add Project button on a work order card is grey once the work order already has its projects, full or with vacancies (e.g. 8/14 Filled). Pointing at it says how many places are vacant and to use Fill vacancy on the work order page. A new project after a contract amendment can still be added after Open (Add project on the work order page); a work order with no projects yet keeps the active button',
        ]],
        ['version' => '2.76.2', 'date' => '2026-12-03 22:12', 'title' => 'Add post greyed out once a project has its posts', 'type' => 'fix', 'notes' => [
            'Posts page: the Add post button on a project card is grey whenever the project already has its designations from the work order, also when some places are vacant (e.g. 6/7 Filled). Pointing at it says how many are vacant and to use Fill on the post row. A new designation after a contract amendment is still added on the work order page; the Add post button at the top of the Posts page (for a new project or work order) is unchanged',
        ]],
        ['version' => '2.76.1', 'date' => '2026-12-03 21:59', 'title' => 'Add post greyed out on full projects', 'type' => 'fix', 'notes' => [
            'Posts page: on a project where every sanctioned place is filled (e.g. 2/2 Filled), the Add post button is grey and cannot be clicked; pointing at it explains why. A new sanctioned post after a contract amendment can still be added on the work order page',
        ]],
        ['version' => '2.76.0', 'date' => '2026-12-03 21:49', 'title' => 'Fill a vacancy from the post row', 'type' => 'feature', 'notes' => [
            'Work order page: a "Fill vacancy" button next to "N due" on every post with a free place. Posts page: a "Fill" button on rows with a vacancy. Every project of every work order, both agencies',
            'The pop-up shows the post, project, work order and agency with sanctioned / on the post / waiting / vacant and the rate, and takes basic details: name, mobile, joining date, bank, account, IFSC, EPF / ESIC / TDS. The person is added on that post (agency and client from the work order), the Employee ID is given automatically and they wait for the owner\'s approval, as with Employees → Add',
            'Refused when the post is full, counting new staff already waiting for approval, or when someone of the same name is on the post. With more places free, the pop-up opens again for the next person',
            'New staff waiting for approval are shown on the post row ("waiting for approval" on the work order page, "N waiting" on the Posts page)',
            'No database change; no amounts change',
        ]],
        ['version' => '2.75.0', 'date' => '2026-12-03 21:31', 'title' => 'Replace staff on a post in one step', 'type' => 'feature', 'notes' => [
            'Posts page and post History: new Replace button. One pop-up takes the person leaving (last working day, reason: resigned / terminated / transferred / absconded / other, optional note) and the new person\'s basic details (name, mobile, joining date – the day after by default – bank, account, IFSC, EPF / ESIC / TDS). Saved together',
            'The person leaving is paid up to the last working day (later days on an open attendance sheet are cleared at once), stays Active until that month is locked, then turns Inactive by itself. The new person is added on the same post and sent to the owner for approval, marked "replacement for …". Refused if that month is already locked, if the joining date is not after the last working day, or if the person was already replaced',
            'Shown everywhere it belongs: post History (Replacements on this post, "Replaced by" / "Replacement for"), both employee pages, the attendance sheet, the sub-bill page and PDF ("replaced by B from 11.11.2026" / "Joined 11.11.2026 in place of A"), and the tax invoice PDF note ("Staff who left during …, replaced by B from …"). Recorded in the Activity log',
            'New Masters → Replacements list, by month of the last working day, with Excel',
            'New table post_replacements only (added; nothing removed or changed). No amounts change',
        ]],
        ['version' => '2.74.1', 'date' => '2026-12-03 21:19', 'title' => 'Posts page columns fit without scrolling', 'type' => 'fix', 'notes' => [
            'Posts page: Sanctioned, Filled, Vacant and Rate moved left and the Actions column made wide enough for Edit, History and the filter button, so no sideways scroll bar appears. Columns still line up from project to project',
        ]],
        ['version' => '2.74.0', 'date' => '2026-12-03 21:12', 'title' => 'Replacement on a post within the month, and post history', 'type' => 'feature', 'notes' => [
            'When the last working day of someone leaving is entered (e.g. A on 10.11.2026), a new person can be added on the same post with a joining date after it (B from 11.11.2026), without setting A Inactive. A stays Active for November and turns Inactive by itself when November is locked. A joining date on or before A\'s last day is still refused when the post is full',
            'Posts and Work Orders count only the staff still working: someone whose last working day has passed no longer fills the post, so a replacement does not show as over-filled',
            'Tax invoice: a leaver and their replacement on the same post in one month show as one place, "1 (2 persons, replacement)", with their days added up. Amounts do not change; only the manpower figure of such rows (and the column total) reads 1 instead of 2',
            'Posts page: new History button. Everyone who has held the post, now and earlier, with joining date, last working day, Inactive-from date, and each month billed (sub-bill, days paid, rate, wages, bill status)',
            'No database change',
        ]],
        ['version' => '2.73.0', 'date' => '2026-12-03 20:49', 'title' => 'Tender value on the Work Orders list', 'type' => 'feature', 'notes' => [
            'Each work order card now shows Tender value, Billed so far and Balance, with a small bar of how much of the tender value is used. Billed so far = all tax invoices of that work order (any status), the same figures as the box at the bottom of the tax invoice PDF',
            'A work order with no total contract value says "not entered", with a link to enter it',
            'Work orders Excel: two new columns at the end, Billed (tax invoices) and Balance',
            'Display only: no database change, no amounts or numbers change',
        ]],
        ['version' => '2.72.0', 'date' => '2026-12-03 20:11', 'title' => 'Submission date for the month', 'type' => 'feature', 'notes' => [
            'Sub-bills page, with a month and an agency chosen: "Submission date" box (Accounts and Super Admins). The date set (e.g. 08/12/2026, when the bills go to ICMR) is printed on every sub-bill, covering letter, tax invoice and forwarding letter of that agency and month, and on the consolidated tax invoice statement',
            'Saving it re-dates all the month\'s sub-bills and tax invoices that are not paid (draft, approved and submitted); paid bills keep their date. Bills made later that month are made with it. Recorded in the Activity log',
            'Not set: each bill keeps the day it was made, as before. The bank letter keeps the day it is downloaded',
            'New table submission_dates only (added; nothing removed). No amounts or numbers change',
        ]],
        ['version' => '2.71.2', 'date' => '2026-12-03 19:46', 'title' => 'Every per-day bill looks the same', 'type' => 'fix', 'notes' => [
            'Bills of a daily-rate work order (e.g. Model Rural Health Research Unit, Rs 565 per day) now look the same as posts ticked "Rate is per man-day": the sub-bill page shows the Days in month column, rates read "/man-day", and the page and PDF show the Man-days table (posts, man-days sanctioned and worked)',
            'Display only: no amounts or numbers change',
        ]],
        ['version' => '2.71.1', 'date' => '2026-12-03 19:33', 'title' => 'Sub-bill: days in month shown for per-day posts', 'type' => 'fix', 'notes' => [
            'On the sub-bill page the "Days in month" column was blank for posts paid per day (e.g. Data Entry Operator at Rs 794 per day); it now shows the month\'s days (31 for October) like the other rows. The amount stays rate x days worked',
        ]],
        ['version' => '2.71.0', 'date' => '2026-12-03 19:23', 'title' => 'Only attendance needs the owner; bills follow by themselves', 'type' => 'feature', 'notes' => [
            'CHANGE OF RULE (company owner, 3 Dec 2026): the owner (Super Admin) approves only the monthly attendance. Sub-bills, tax invoices and the salary payout / bank letter / NEFT file no longer need a separate approval: they follow from the approved attendance',
            'When attendance is approved its sub-bill is made (as before); when the last project of a work order has its sub-bill for the month, the work order\'s tax invoice is made automatically too. A tax invoice can still be made by hand',
            'Sub-bills and tax invoices can be marked submitted, e-mailed and put in the bill pack straight away; the bank letter, payout sheet and NEFT file open without a payout approval',
            'The "Send for approval" boxes for sub-bills, tax invoices and payouts are gone, and old requests of these kinds are no longer listed on the Approvals page (kept in the records, nothing deleted). New staff and pay / bank changes still need the owner',
            'No amounts or numbers change',
        ]],
        ['version' => '2.70.5', 'date' => '2026-12-03 19:02', 'title' => 'Bank letter: SBI accounts without IFSC are paid', 'type' => 'fix', 'notes' => [
            'Staff with an SBI account entered with the account number only (no IFSC) were listed in red as "Bank details missing" and left out of the bank letter and NEFT file. They are now in the SBI list and the NEFT file as direct credit (DCR)',
            'Rule: an account number is enough for State Bank of India (bank given as SBI / State Bank of India, or left blank); another bank still needs its IFSC; an SBIN… IFSC is SBI, any other IFSC goes by NEFT',
            'The same rule now decides "Complete / Incomplete" bank details on the Employees, employee and Employee Management pages. No amounts change',
        ]],
        ['version' => '2.70.4', 'date' => '2026-12-02 22:19', 'title' => 'Work order menus without the client code', 'type' => 'fix', 'notes' => [
            'The Work order drop-down on every page (Sub-bills, Attendance, Employees, Posts, Dashboard, Payments received, Post-wise summary …) shows only the GeM bid and contract number, without the client\'s code (e.g. "SW/004/26-27") after it',
        ]],
        ['version' => '2.70.3', 'date' => '2026-12-02 16:55', 'title' => 'Attendance list shows project short codes', 'type' => 'fix', 'notes' => [
            'The Attendance list has one Project column showing the short code (e.g. HTA, MPH) instead of a short-name column plus the full title, so each project is one line; hover over the code to see the full name',
        ]],
        ['version' => '2.70.2', 'date' => '2026-12-02 15:22', 'title' => 'Sub-bills list shows project short codes', 'type' => 'fix', 'notes' => [
            'The Project column of the Sub-bills list shows the project\'s short code (e.g. HTA, MPH) instead of the full title, so each bill is one line; hover over it to see the full name',
        ]],
        ['version' => '2.70.1', 'date' => '2026-12-02 15:11', 'title' => 'Approval in its own column', 'type' => 'fix', 'notes' => [
            'On the Sub-bills and Tax Invoices lists the owner approval now has its own "Approval" column next to Status, so Draft and Approved sit side by side on one line',
        ]],
        ['version' => '2.70.0', 'date' => '2026-12-02 15:01', 'title' => 'Approval badge in the Sub-bills and Tax Invoices lists', 'type' => 'feature', 'notes' => [
            'Under each bill\'s status (Draft / Submitted) the lists now show the owner approval: green "Approved" (ready to send), amber "Waiting approval", red "Returned", amber "Changed – send again" (changed after approval) or grey "Not sent for approval"',
            'Nothing is shown for paid bills or months before approvals began (October 2026). No amounts or numbers change',
        ]],
        ['version' => '2.69.0', 'date' => '2026-12-02 14:45', 'title' => 'Logbook and service feedback forms for the bill pack', 'type' => 'feature', 'notes' => [
            'Work order page → Monthly papers: "Make logbook" and "Make feedback form" buttons (PDF, and Word for editing) next to those papers',
            'Logbook: on the agency letterhead, for each project the staff deployed, Emp ID, post and days worked in the month (from the attendance; blank to fill in when the month is not entered yet), with a line for the Project In-charge to certify and sign',
            'Service feedback form: on the letterhead, addressed to the client, with each project and its PI, a tick box per rating (Excellent, Very good, Good, Satisfactory, Poor), overall questions, remarks and signature with office seal',
            'Print, get them signed, and upload the signed copies back under Logbook / Service feedback; the bill pack ZIP then includes them. No amounts change',
        ]],
        ['version' => '2.68.2', 'date' => '2026-12-02 13:49', 'title' => 'Tax invoice: one page with long post names', 'type' => 'fix', 'notes' => [
            'A tax invoice with long designations (e.g. "PROJECT RESEARCHSCIENTISIT-II", "PROJECT TECHNICAL SUPPORT - II") spilled its grand total and signature onto a second page: the wrapped lines are now counted when choosing the type size, so it stays on one page',
            'No amounts or numbers change',
        ]],
        ['version' => '2.68.1', 'date' => '2026-12-02 13:43', 'title' => 'Attendance: Holidays in their own column', 'type' => 'fix', 'notes' => [
            'The holidays box no longer hides behind the Start / Open sheet button: it has its own "Holidays" column; once the sheet is started the column shows the holidays given',
            'Long project titles in tables now wrap between words (they were split in the middle of a word)',
        ]],
        ['version' => '2.68.0', 'date' => '2026-12-02 10:26', 'title' => 'Attendance list in columns', 'type' => 'feature', 'notes' => [
            'The Attendance page now lists the projects in a table like Posts and Employees: #, short name, project, work order, Project In-charge, staff, status, sub-bill and action (Start with holidays, or Open sheet)',
            'Projects are grouped under a dark row per agency and client, in order of agency, client, work order and short name; the tabs and filters work as before',
            'No amounts or numbers change',
        ]],
        ['version' => '2.67.1', 'date' => '2026-12-02 10:18', 'title' => 'Report and "Make" buttons in colour too', 'type' => 'fix', 'notes' => [
            'Teal for report pages: Post-wise summary (GeM), Post-wise sub-bills, Show month bill. Indigo for making a bill: Make tax invoice, Make bill. With green PDF, blue Word, purple Excel and orange ZIP, every button on the Sub-bills, Tax Invoices, Attendance and Posts pages is now a solid colour',
        ]],
        ['version' => '2.67.0', 'date' => '2026-12-02 10:09', 'title' => 'File buttons in one colour scheme', 'type' => 'feature', 'notes' => [
            'The same colour for the same kind of button on every page: green = PDF (sub-bill, tax invoice, covering and forwarding letters, certificate, salary sheet, bank letter, NEFT, appointment letter, statements, reports), blue = Word, purple = Excel, orange = ZIP / bill pack',
            'Approve stays green and Return / Delete / Reset red, so red always means take care; links that only open another page are blue outline',
            'No amounts or numbers change',
        ]],
        ['version' => '2.66.0', 'date' => '2026-12-02 09:58', 'title' => 'Filters apply at once', 'type' => 'feature', 'notes' => [
            'On every list page (Sub-bills, Tax Invoices, Attendance, Employees, Employee Management, Work Orders, Project In-charge, Clients, Dashboard, Month bill, Bank Letter, Payments received, Approvals, Post-wise reports, Activity log …) the data shows as soon as a filter is changed: agency, client, work order, project, status, month, dates. The Show button still works',
            'A text search applies when you press Enter or leave the search box; "Any month" in the month picker applies at once too',
            'Not changed: the bank letter PDF / Excel / NEFT buttons and the project tick boxes on the Bank Letter page, which keep their Update button',
            'No amounts or numbers change',
        ]],
        ['version' => '2.65.0', 'date' => '2026-12-02 09:53', 'title' => 'Tax invoice number can be changed', 'type' => 'feature', 'notes' => [
            'New "Change the tax invoice number" box on the tax invoice page, like the sub-bill one: for the Accounts login of the agency and Super Admins, on any tax invoice including paid; letters, digits and / ( ) - . _ only, up to 40 characters, not used by another tax invoice of the same agency',
            'For a tax invoice already submitted or paid, a tick box confirms the client has the old number; the change (old → new) is recorded in the Activity log; an approved tax invoice needs approval again. Its sub-bills keep their own numbers',
            'Sub-bill and tax invoice numbers set by hand are now kept when a bill is recalculated, whatever their style',
            'New columns invoices.number_set_by_hand and tax_invoices.number_set_by_hand only (added; nothing removed). No amounts change',
        ]],
        ['version' => '2.64.0', 'date' => '2026-12-02 09:30', 'title' => 'Service charge on wages only', 'type' => 'feature', 'notes' => [
            'AMOUNTS CHANGE: service charge (3.85% incl. GST, i.e. x 3.85% / 1.18) is now worked out on the wages only, not on wages + EPF + ESIC, as on the agencies\' own bills (e.g. SW/009/26-27(TDT): Rs 15,911.85 on wages 4,87,688)',
            'Only bills with EPF / ESIC staff change; the sub-bill, tax invoice and consolidated statement now say "on wages"',
            'Every sub-bill stores which rule it used, so paid bills and their tax invoices never change',
            'One-time update of all unpaid sub-bills (draft, approved, submitted) on the server after a backup: php artisan bills:apply-service-charge-on-wages (preview), then with --apply. Numbers kept; bills whose amount changes need the owner\'s approval again',
            'New column invoices.service_charge_on_wages only (added; nothing removed)',
        ]],
        ['version' => '2.63.3', 'date' => '2026-12-02 09:11', 'title' => 'Approvals: the red number matches "Returned to you"', 'type' => 'fix', 'notes' => [
            'For Accounts / maker logins the red number next to Approvals counted every item returned in the last 14 days, including ones already corrected and sent again (e.g. 11 while "Returned to you" listed 2)',
            'It now counts exactly the items listed under "Returned to you" (returned and not sent again yet). The Super Admin\'s number is unchanged',
        ]],
        ['version' => '2.63.2', 'date' => '2026-12-02 08:57', 'title' => 'Month filters open on last month', 'type' => 'fix', 'notes' => [
            'The Sub-bills and Tax Invoices pages now open on the previous month (in December they show November, in January December) instead of "Any month"; choose "Any month" in the month picker to see every month, as before',
            'Post-wise summary (GeM) also opens on the previous month (it opened on the latest month with a sub-bill)',
            'Attendance, the work order page, Month bill, Bank Letter, Post-wise sub-bills and Make tax invoice already opened on the previous month; Payments received keeps its financial-year dates',
        ]],
        ['version' => '2.63.1', 'date' => '2026-12-02 08:32', 'title' => 'Send for approval works for projects with very long titles', 'type' => 'fix', 'notes' => [
            'Sending a month for approval failed with "Data too long for column \'label\'" when the project\'s name is a long research title (e.g. the PreVenTB project): the approval\'s description is now shortened to 255 characters with "…"',
            'Activity log descriptions are shortened the same way, so no entry is lost',
            'No amounts or numbers change',
        ]],
        ['version' => '2.63.0', 'date' => '2026-12-02 08:21', 'title' => 'Man-days for security guards, sweepers and other shift posts', 'type' => 'feature', 'notes' => [
            'Each post now has "Shifts per day" (1 to 4) and a "Rate is per man-day" tick box (work order page, Edit / Add post, and the Add new post window). Existing posts stay at 1 shift with their monthly rate: nothing changes for them',
            'Example: a 24-hour guard point = 1 post x 3 shifts (8 hours each) = 3 guards; at Rs 750 per man-day a 31-day month is 93 man-days = Rs 69,750',
            'The post then takes 3 people: the filled / sanctioned counts, the over-filled warnings and the post-full check count posts x shifts',
            'A post billed per man-day is billed and paid as rate x days worked for each person, even in a work order with monthly rates; the other posts keep their monthly rates',
            'Sub-bill page and PDF: rate shown "/man-day" and a Man-days table (posts x shifts, man-days sanctioned for the month, man-days worked, rate, amount), flagged red when worked is more than sanctioned. Tax invoice: the post row shows the people and total man-days',
            'New columns posts.shifts_per_day (default 1) and posts.man_day_rate (default off) only; nothing removed',
        ]],
        ['version' => '2.62.1', 'date' => '2026-12-02 07:55', 'title' => 'Approvals: "The record no longer exists" fixed', 'type' => 'fix', 'notes' => [
            'Approving or returning an item whose record had been deleted after it was sent (for example the month reset with "Reset this month") showed "The record no longer exists" and the item stayed on the list',
            'Such an item now shows a grey "Record deleted" tag and a "Remove from list" button (Approve or Return also clear it); it is closed as "Withdrawn (record deleted)" and recorded in the Activity log',
            'From now on, resetting a month or deleting a sub-bill or tax invoice closes its waiting approval at once, so none is left behind',
            'If the month was made again after a reset, send it for approval again',
        ]],
        ['version' => '2.62.0', 'date' => '2026-12-02 07:44', 'title' => 'EPF wage ceiling Rs 25,000 from 17.09.2026', 'type' => 'feature', 'notes' => [
            'AMOUNTS CHANGE: EPF (employer share on bills, employee 12% on salary sheets) is now worked out on wages up to Rs 25,000 from 17.09.2026 (was Rs 15,000)',
            'September 2026 is split by days: 16 days at Rs 15,000 and 14 days at Rs 25,000 = Rs 19,666.67 for the month; from October 2026 Rs 25,000; August 2026 and earlier stay at Rs 15,000. The bill and salary sheet say which ceiling was used',
            'Each sub-bill now stores the ceiling it was made with, so paid and older bills and their tax invoices keep their figures',
            'Salary payout sheets, bank letters and NEFT files from September 2026 show the new EPF deduction (lower net pay for staff earning over Rs 15,000 with EPF on); their payout approvals must be given again',
            'One-time update of unpaid bills, run on the server after a backup: php artisan bills:apply-epf-ceiling (preview), then with --apply. It keeps all bill and tax invoice numbers, never changes paid bills, and records each change in the Activity log; changed bills need the owner\'s approval again',
            'New column invoices.epf_ceiling only (added; nothing removed)',
        ]],
        ['version' => '2.61.1', 'date' => '2026-12-01 16:01', 'title' => 'Tax invoice forwarding letter always on one page', 'type' => 'fix', 'notes' => [
            'The forwarding letter spilled onto a second page from 4 sub-bills (from 2 on the SWACHHA banner letterhead), with only the signature on page 2',
            'Now one page up to 25 sub-bills on either letterhead: the more sub-bills, the smaller the type, row height and gaps; from 4 sub-bills the table shows the short project name; "Thanking you … signature" always stays together',
            'Layout only: no amounts, numbers or wording change',
        ]],
        ['version' => '2.61.0', 'date' => '2026-12-01 15:43', 'title' => 'Word file for every PDF', 'type' => 'feature', 'notes' => [
            'A blue "Word" button next to every PDF button: sub-bill, covering letter, tax invoice, forwarding letter, attendance certificate, salary payout sheet, bank letters, NEFT file, appointment letter, month bill, sub-bills and consolidated statements, post-wise reports and the payments register',
            'The Word file is made from the same page as the PDF, so it has the same figures and layout (tables, borders, bold, the agency logo); open it in Microsoft Word to edit, then save or print',
            'For the agency\'s staff only (Admin, Accounts, Super Admins); Supervisors and the PI portal keep PDF only, and the other agency\'s documents stay closed',
            'Nothing stored changes: the PDFs, ZIPs, bill pack and e-mails are as before',
        ]],
        ['version' => '2.60.0', 'date' => '2026-12-01 15:02', 'title' => 'Sub-bill PDF on one page; sub-bill number can be changed', 'type' => 'feature', 'notes' => [
            'The sub-bill PDF now fits on one page: the more staff on the bill, the smaller the font, padding and signature gap (name and post on one line from 15 staff); one page up to about 45 staff',
            'New "Change the sub-bill number" box on the sub-bill page, for the Accounts login of the agency and Super Admins, on any bill including paid: letters, digits and / ( ) - . _ only, up to 40 characters, and not used by another sub-bill of the same agency',
            'For a bill already submitted or paid, a tick box confirms the client has the old number. The change (old → new) is recorded in the Activity log; a bill approved by the owner needs approval again. The tax invoice keeps its own number and shows the new sub-bill number',
            'No amounts change',
        ]],
        ['version' => '2.59.0', 'date' => '2026-12-01 14:51', 'title' => 'Forwarding letter for each tax invoice', 'type' => 'feature', 'notes' => [
            'New "Forwarding letter" button on every tax invoice page (one per work order and month): on the agency\'s letterhead, Ref. No. = tax invoice number, "Submission of Tax Invoice for the Month of …", the GeM contract and bid numbers, the amount in figures and words, a table of the enclosed sub-bills with their projects and amounts, the enclosures and the signatory',
            'Added to each work order\'s ZIP and the month ZIP (tax-invoice/forwarding-letter-….pdf), to the GeM bill pack, and attached to the tax invoice e-mail',
            'If the tax invoice total differs from the sum of its sub-bills by a few paise (GST worked once on the combined amount), the letter says so',
            'No amounts or numbers change',
        ]],
        ['version' => '2.58.0', 'date' => '2026-11-26 22:43', 'title' => 'Database backup status on the dashboard (developer only)', 'type' => 'feature', 'notes' => [
            'New "Database backup" card on the dashboard, for the developer login only: Primary (backup on the server) and Secondary (copy kept off the server), each with the server name, date and time in IST, file and size',
            'Green = backed up in the last 26 hours, amber = older, red = failed or none (the reason of a failed run is shown); a coloured dot next to the new Setup → Backups menu, which lists every backup reported',
            'The backup scripts report each run with `php artisan backups:record`; docs/guides/BACKUPS.md has the ready-made nightly server script (keeps 14 days) with the secondary copy uploaded to Cloudflare R2 (laptop copy as an alternative)',
            'New table backup_runs only; no other data changes',
        ]],
        ['version' => '2.57.1', 'date' => '2026-11-26 22:19', 'title' => 'Security fixes from the audit (M1, M2, M3)', 'type' => 'fix', 'notes' => [
            'M1: security updates for the Symfony components the app is built on (7.4.24), including the two for e-mail sent through Gmail; no known advisories remain',
            'M2: an agency\'s bank details (bank, branch, account number, IFSC) and NEFT upload codes can be changed only by a Super Admin, because the account is printed on every tax invoice where the client pays; others see them read-only, and a changed value sent by anyone else is refused. Changes stay in the Activity log',
            'M3: "Mark paid" on a sub-bill or tax invoice is now for Super Admins only, because Paid locks the bill for good; Accounts enter the payment under Payments received, and the bill turns Paid when a Super Admin approves it',
            'No amounts, numbers or stored data change',
        ]],
        ['version' => '2.57.0', 'date' => '2026-11-26 21:52', 'title' => 'Add / edit forms in the Work Orders style (employee, work order, client, Project In-charge, agency, user)', 'type' => 'feature', 'notes' => [
            'Every form gets the Work Orders heading (what is being added or edited, its agency and client) with Cancel and Save at the top, and a Save bar that stays at the bottom of the screen on long forms',
            'Fields grouped in numbered cards with a short note: Employee (agency & client, 1 Personal, 2 Work, 3 Bank & payout, 4 Statutory & KYC; the four tabs are now all visible so no mistake hides on another tab), Work order (1 number, 2 contract details, 3 billing rules, 4 projects, posts and staff when adding), Client (1 client, 2 billing, 3 contact), Project In-charge, Agency (1 agency, 2 letterhead, 3 bank, 4 NEFT upload) and User',
            'Work order form: a live "How a bill will be worked out" line with the rates typed in (one person at ₹20,000 with EPF and ESIC on)',
            'After a save with a mistake, the page goes to the first wrong field and outlines its card in red',
            'Design only: every field, check, approval rule and saved value stays the same',
        ]],
        ['version' => '2.56.0', 'date' => '2026-11-26 21:38', 'title' => 'Setup and admin pages in the Work Orders style (Agencies, Users, Activity log, Data Upload, GeM import, What\'s new)', 'type' => 'feature', 'notes' => [
            'Agencies: figure boxes (agencies, work orders, employees, bank details complete, NEFT codes complete); each agency in three columns: contact & registration, billing & signatory, bank & NEFT upload codes (corporate ID, name, address code now shown), with a warning when NEFT codes are missing',
            'Users: figure boxes and tabs All / Super Admins / Accounts / PIs / Switched off; failed sign-ins counted in Recent sign-ins',
            'Activity log: figure boxes (today, this week, deleted, downloads, failed sign-ins) and one filter bar; green Download Excel',
            'Data Upload: figure boxes, the how-to as a folding note, template cards in the new style; the check page shows new / update / no change / errors / will be saved as boxes',
            'GeM Workbook Import and What\'s new: new heading; What\'s new gets figure boxes and a search box to find when something changed',
            'Design only: who can see each page, the data and the rules stay the same',
        ]],
        ['version' => '2.55.0', 'date' => '2026-11-26 21:24', 'title' => 'Detail pages in the Work Orders style (work order, sub-bill, tax invoice, employee, attendance sheet, make tax invoice)', 'type' => 'feature', 'notes' => [
            'Each detail page gets the Work Orders heading (number, status, agency and client, its own buttons on the right) and five figure boxes',
            'Work order: projects, posts filled / sanctioned, sub-bills of the month, billed to date (of the contract value), service period end',
            'Sub-bill: staff, wages, before GST, bill amount, still due (from Payments received). Tax invoice: sub-bills and staff, before GST, GST, invoice amount, still due; the sub-bills table gets a Staff column and a "Sub-bills total" row',
            'Employee: post, project, monthly rate, joined, bank details complete or missing; details in two columns (Work / Bank & personal) with an EPF / ESIC / TDS row',
            'Attendance sheet: staff, status, submitted by PI, changed after PI, sub-bill; the daily codes grid is unchanged. Make tax invoice: filter bar and a total row of the sub-bills to combine',
            'Design only: every figure, button, approval box and rule stays the same; no amounts change',
        ]],
        ['version' => '2.54.0', 'date' => '2026-11-26 21:07', 'title' => 'Sub-bills, Tax Invoices, Clients, Dashboard and Bank Letter in the Work Orders style', 'type' => 'feature', 'notes' => [
            'Sub-bills: heading with Post-wise buttons, five figure boxes (sub-bills, staff, before GST, bill amount, awaiting payment), status tabs with counts (All / Draft / Submitted / Paid), one filter bar (month, agency, client, work order, project); Ready to bill as a table; "How a bill is made" folds away once bills exist',
            'Tax Invoices: heading with Make tax invoice, figure boxes (count, before GST, GST, invoice amount, not yet paid), status tabs and filter bar',
            'Clients: heading with Add buttons, figure boxes (clients, work orders, active, employees deployed, posts sanctioned), agency tabs and search',
            'Dashboard: heading naming the agency you work for, the filter bar, six figure boxes in the new style; the rest of the dashboard as before',
            'Bank Letter: heading, figure boxes (employees, SBI, NEFT, total to be debited, bank details missing), filter bar; letter, NEFT file and approval as before',
            'Design only: every table, total, button and rule stays the same; no amounts change',
        ]],
        ['version' => '2.53.0', 'date' => '2026-11-26 20:52', 'title' => 'Approvals page in the Work Orders style, details in columns', 'type' => 'feature', 'notes' => [
            'Approvals page redesigned like Work Orders, Posts and Employees: heading, five figure boxes (waiting, new employees, attendance/bills/payouts, payments received, returned to you), tabs Waiting / Returned to you / Recent decisions, Agency and Type filters',
            'One table per kind with details in columns and Approve / Return at the row end: new employees (post, bank, EPF/ESIC/TDS), attendance / sub-bills / tax invoices / salary payouts (month, amount, PDF, sent by, sent on, days waiting), staff / pay / post rate changes (now → changed to), payments received (work order, UTR / cheque, credit date, sub-bills, amount)',
            'Returned items show the reason in a column; recent decisions show who decided, approved or returned, and why',
            'Same rules as before: only a Super Admin approves, never the one who sent it; nothing else changes',
        ]],
        ['version' => '2.52.0', 'date' => '2026-11-26 20:12', 'title' => 'NEFT file for the bank (Excel and PDF) on the Bank Letter page', 'type' => 'feature', 'notes' => [
            'Bank Letter page: green "NEFT file (Excel)" and red "NEFT file (PDF)" buttons for the chosen agency and month, next to the bank letter',
            'Exactly the owner\'s bulk upload sheet: sn, corp id, corp name, corp acct no, product code, benf name, benf acct no, amount, ifsc, remarks, CURRENCY, ADDRESS (same column widths, fonts and borders); one row per employee of the bank letter, net pay in whole rupees, remarks "SAL OCT 2026"',
            'Employee name (name as per bank), account number and IFSC from the employee record; SBI accounts as DCR with IFSC blank, other banks as NEFT with the IFSC; staff without bank details are left out, as in the letter',
            'New agency fields under Agencies → Edit → "Bank salary upload (NEFT file)": corporate ID, corporate name and address code (e.g. BBSR); the corp acct no is the agency\'s account number. The page warns when any is missing',
            'Same rules as the bank letter: Admin / Accounts only, own agency only, and only after the owner has approved the month\'s salary payout. Downloads are recorded in the Activity log. No amounts change',
        ]],
        ['version' => '2.51.0', 'date' => '2026-11-22 21:54', 'title' => 'Payments received from the client (UTR, cheque, TDS, GST TDS)', 'type' => 'feature', 'notes' => [
            'New menu Operations → Payments received: enter each bank credit or cheque once (mode, UTR, NEFT/RTGS date, cheque no., date and bank, credit date, our account credited, amount, payment advice PDF, remarks) and split it over the sub-bills it pays',
            'Per sub-bill the client\'s deductions are filled in as expected (TDS 2% and GST TDS 1% CGST + 1% SGST, or 2% IGST, of the value before GST, rounded to the rupee) and can be changed to what was actually deducted; other deductions need a reason. Received + deductions cannot be more than what is still due, and the amount credited must equal the total received',
            'Maker–checker: Accounts enters, a Super Admin (never the one who entered it) approves or returns it; waiting payments are listed on Approvals. Only approved payments count',
            'On approval a sub-bill paid in full (within ₹1) turns Paid with the credit date, and its tax invoice too when all its sub-bills are paid; a part payment leaves the rest due, and the next payment suggests only what is left',
            'Tabs Receipts, Outstanding (unpaid sub-bills with days and 0–30 / 31–60 / 61–90 / 90+ ageing) and TDS & GST TDS (ticks for Form 16A / 26AS seen and GSTR-7A accepted), each with Excel and PDF',
            '"Payments received" box with "Enter payment" on every sub-bill and tax invoice page; payments line on the dashboard',
            'Delete a wrong payment: Super Admin only; sub-bills it had paid go back to Submitted. A sub-bill with a payment cannot be deleted or its month reset until the payment is deleted',
            'New tables only (payment_receipts, payment_receipt_lines); existing bills, numbers and amounts do not change, and bills already marked Paid stay as they are',
        ]],
        ['version' => '2.50.0', 'date' => '2026-11-22 19:36', 'title' => 'Post-wise summary for GeM returns (Excel and PDF)', 'type' => 'feature', 'notes' => [
            'New page Sub-bills → "Post-wise summary": choose the month, the work order, then one sub-bill or all, and one post or all',
            'One row per post: staff, days paid, wages, EPF, ESIC, sub total, service charge, value before GST, CGST/SGST (or IGST) and total, with a total row and, below it, the same figures as stored on the sub-bills to compare',
            'Wages, EPF and ESIC are as billed for each person; the service charge and GST are worked out per post with each sub-bill\'s own rates, so the posts add up to the bills',
            'Download Excel and Download PDF (landscape, agency header) for filing GeM returns online; "Post-wise summary" button on each work order row of the Sub-bills list',
            'Read only: no amounts or numbers change. Each login sees only its own agency\'s work orders',
        ]],
        ['version' => '2.49.0', 'date' => '2026-11-22 18:46', 'title' => 'Attendance sheets in the month and work order ZIPs', 'type' => 'feature', 'notes' => [
            'The work order ZIP and the whole-month ZIP now also hold each project\'s attendance sheet for the month (attendance-sheets/attendance-SW-001-26-27-HTA.pdf, the same Monthly Attendance and Working Certificate as on the attendance page, without bank details)',
            'If the PI\'s signed certificate was uploaded on the attendance sheet, it is added next to it (…-signed-by-PI.pdf / .jpg)',
            'No amounts or numbers change',
        ]],
        ['version' => '2.48.0', 'date' => '2026-11-22 18:01', 'title' => 'Post-wise sub-bills: all posts in one PDF', 'type' => 'feature', 'notes' => [
            'Post-wise sub-bills page: green "All posts (PDF)" button gives every post of the month in one PDF, whatever post is chosen on the page; "This post (PDF)" when a post is chosen',
            'The PDF (landscape) starts with a summary line per post (projects, staff, days paid, wages), then each post\'s projects and sub-bills with a total per post, the grand total and the wages in words',
            'Fixed: the post name cell no longer spans rows, so the columns stay in place when the PDF runs onto the next page',
            'Internal report; nothing in the bills changes',
        ]],
        ['version' => '2.47.1', 'date' => '2026-11-22 17:32', 'title' => 'Green Sub-bills statement button', 'type' => 'fix', 'notes' => [
            'The "Sub-bills statement (PDF)" button is green on the Sub-bills page and the Month bill page',
        ]],
        ['version' => '2.47.0', 'date' => '2026-11-22 16:28', 'title' => 'Sub-bills statement PDF', 'type' => 'feature', 'notes' => [
            'New "Sub-bills statement (PDF)": every sub-bill of the agency\'s month in columns, as on the Sub-bills page: sub-bill no., project, staff, wages, EPF, ESIC, service charge, before GST, CGST, SGST, bill amount, tax invoice and status',
            'Grouped by GeM contract in serial order, a total row per work order and the month total with the amount in words; landscape A4, the heading repeats on each page',
            'Buttons next to "Show <month> month bill" on the Sub-bills page and at the top of the Month bill page',
            'Internal statement; figures as stored on the bills, nothing changes',
        ]],
        ['version' => '2.46.1', 'date' => '2026-11-22 14:14', 'title' => 'PDF tables keep their columns on the next page', 'type' => 'fix', 'notes' => [
            'Fixed: when the consolidated tax invoice statement (or a long tax invoice) ran onto a second page, every row there shifted one column left and the Amount column was empty; the HSN code cell no longer spans many rows, so the columns stay in place on every page',
            'The HSN code still shows once at the top and the GST rows still read as one block; no amounts or numbers change',
        ]],
        ['version' => '2.46.0', 'date' => '2026-11-22 13:27', 'title' => 'Consolidated tax invoice statement for the month', 'type' => 'feature', 'notes' => [
            'Month bill page: new "Consolidated tax invoice statement" (screen and PDF) in the regular tax invoice layout: agency header, FROM / TO, bank details, posts of all work orders, EPF 12% / EDLI 0.5% / admin 0.5%, ESI, sub total, service charge, CGST / SGST, grand total and amount in words',
            'The same post at the same rate across all work orders is one row (manpower and days added up), as on each tax invoice',
            'It lists the tax invoices it combines (number, GeM contract, amount); every figure is the sum of those tax invoices',
            'Titled "Consolidated tax invoice statement" with no new number: it is not a separate tax invoice, so the month is not billed twice under GST',
        ]],
        ['version' => '2.45.0', 'date' => '2026-11-22 13:08', 'title' => 'PDFs of a month split by work order', 'type' => 'feature', 'notes' => [
            'Sub-bills (with a month chosen): "Download PDFs (ZIP)" on each work order\'s row gives just that work order\'s sub-bills, covering letters and tax invoice (e.g. SW-GEMC-511687731718030-documents-2026-10.zip)',
            'The whole-month ZIP now has a folder per work order (GEMC-…/sub-bills, covering-letters, tax-invoice), with the bank letter at the top',
            'No amounts or numbers change',
        ]],
        ['version' => '2.44.2', 'date' => '2026-11-22 13:06', 'title' => 'Month ZIP: no time-out, faster letterhead', 'type' => 'fix', 'notes' => [
            'Fixed: the month ZIP stopped with "Maximum execution time of 30 seconds exceeded"; it may now take up to 10 minutes',
            'A large letterhead logo (e.g. a 7 MB scan) is shrunk to print size (at most 1200 px wide) once per download and reused for every PDF, instead of being read and decoded in full for each one: a 55-PDF month now takes about 14 seconds in the test; the uploaded logo file itself is not changed',
            'No amounts or numbers change',
        ]],
        ['version' => '2.44.1', 'date' => '2026-11-22 12:58', 'title' => 'Month ZIP no longer runs out of memory; smaller PDFs; button colours', 'type' => 'fix', 'notes' => [
            'Fixed: "Download all PDFs of this month (ZIP)" stopped with "Allowed memory size exhausted" for a full month (all PDFs were held in memory); now each PDF is written to a temporary file as it is made (tested with 88 PDFs)',
            'PDFs embed only the letters they use: a sub-bill or tax invoice PDF is now about 40–70 KB instead of about 1.5 MB, so the month ZIP went from about 133 MB to about 3 MB in the test; the look of every PDF is unchanged',
            'Fixed: the "Show <month> month bill" button (and the "Make tax invoice" buttons on the work order rows) on the Sub-bills page showed white until hovered; they are blue now',
            'No amounts or numbers change',
        ]],
        ['version' => '2.44.0', 'date' => '2026-11-22 12:45', 'title' => 'Month bill: all tax invoices of the month in one sheet', 'type' => 'feature', 'notes' => [
            'New Month bill (Billing): for one agency and month, one row per work order with its tax invoice no., sub-bills, staff, wages, EPF, ESIC, service charge, before GST, CGST, SGST, sub-bills total and tax invoice amount, and the month total',
            'Button "Show <month> month bill" at the end of the Sub-bills list (one per agency when both are listed)',
            'Download as PDF: landscape A4 on one page, agency text header, month total in words, signatory',
            'Internal summary only: not a GST invoice, no number; figures are read from the sub-bills and tax invoices already made, nothing is worked out again. Sub-bills not yet in a tax invoice are pointed out',
            'Each agency sees only its own month bill',
        ]],
        ['version' => '2.43.1', 'date' => '2026-11-22 11:54', 'title' => 'Staff column on the Sub-bills list', 'type' => 'fix', 'notes' => [
            'Sub-bills list: new Staff column after Month with the number of employees each sub-bill is worked out for; click it to see their names, posts and paid days',
            'The work order total rows and the total at the bottom add up the staff too',
            'Look only: no amounts or numbers change',
        ]],
        ['version' => '2.43.0', 'date' => '2026-11-22 11:42', 'title' => 'Sub-bills take a project\'s new short name', 'type' => 'feature', 'notes' => [
            'Changing a project\'s short name (Edit project) now renames its open sub-bills: SW/004/26-27(SW/007/26-27) becomes SW/004/26-27(SDOH); the serial (004) never changes',
            'Paid bills, and bills in a paid tax invoice, keep their number; the message lists what was renamed and what was kept',
            'A tax invoice holding a renamed sub-bill is worked out again (its own number stays); a renamed bill that was approved needs approving again; each rename is in the Activity log',
            'Short project names can no longer contain "/" (it goes inside the sub-bill number); client and agency codes are unchanged. A project that has "/" in its short name must get a new one the next time it is edited',
        ]],
        ['version' => '2.42.0', 'date' => '2026-11-22 11:29', 'title' => 'Bill components and totals on the Sub-bills and Tax Invoices lists', 'type' => 'feature', 'notes' => [
            'Sub-bills list: columns Wages, EPF, ESIC, Service charge, Before GST, CGST, SGST (IGST when any) and Bill amount for every sub-bill (Agency, Client and Work order columns dropped: they head their blocks)',
            'Each work order\'s group ends with a total row of every column and a dark line; "Make tax invoice" on the work order\'s heading row',
            'Dark total row at the bottom: all sub-bills listed (choose a month for the month total)',
            'Tax Invoices list: CGST and SGST (IGST when any) in their own columns, and a dark total row at the bottom (count of sub-bills, before GST, GST, invoice amount)',
            'Look only: no amounts or numbers change',
        ]],
        ['version' => '2.41.0', 'date' => '2026-11-22 11:06', 'title' => 'One-page tax invoice, bills listed in serial order', 'type' => 'feature', 'notes' => [
            'Tax invoice PDF always fits one page: with more post rows (and the contract balance) the type and spacing get smaller on their own; checked with 12 and 20 posts',
            'Sub-bills menu: inside each agency and client, a group per GeM contract (contract no., number of sub-bills, total), bills in serial order SW/001/26-27(HTA), SW/001/26-27(NTM), SW/002/26-27(…), …; groups follow the serial of their first bill',
            'Tax Invoices menu: in serial order SW/001/26-27, SW/002/26-27, …; new Sub-bills column right after the number: click the count to see the sub-bills it combines (each opens the sub-bill)',
            'Fixed: the Sub-bills list showed the contract number again as "Bid …" under each work order',
            'Look only: no amounts or numbers change',
        ]],
        ['version' => '2.40.0', 'date' => '2026-11-22 10:30', 'title' => 'No more staff on a post than sanctioned', 'type' => 'feature', 'notes' => [
            'A post with 4 sanctioned takes at most 4 staff: the 5th is refused with "Post already filled: <post> (<project>) has 4 sanctioned and 4 already placed or waiting for approval"',
            'Checked everywhere staff are placed: Add employee, Edit (moving to another post or setting someone Active again), the one-page work order entry, Data Upload (rows above in the same file count too) and the Super Admin\'s approval',
            'New staff waiting for approval, and staff waiting to be moved onto the post, already hold their place, so a post cannot be over-filled through the approval queue',
            'Employee form: full posts show "— POST FULL" and cannot be chosen (the employee\'s own post stays selectable)',
            'The sanctioned number of a post cannot be lowered below the staff already on it',
            'Posts already over-filled from before stay as they are (still red): their staff can be edited, set Inactive or deleted, but nobody new is added until there is room',
        ]],
        ['version' => '2.39.1', 'date' => '2026-11-22 09:43', 'title' => 'Sub-bill service charge label same as the tax invoice', 'type' => 'fix', 'notes' => [
            'Sub-bill PDF now says "Service charge @ 3.85% on sub total (Excluding GST)", exactly like the tax invoice (it said "@ 3.26% (excluding GST @ 18%)")',
            'Checked: both bills already used the same formula, sub total × 3.85% ÷ 1.18; the sub-bills\' service charges add up to the tax invoice\'s (e.g. 2363.35 + 2926.16 + 1693.35 = 6982.86)',
            'Wording only: no amount changes; old bills made before the 3.85%-includes-GST rule still say "@ 3.85% on sub total"',
        ]],
        ['version' => '2.39.0', 'date' => '2026-11-22 09:30', 'title' => 'Laptop demo: full month, sub-bills and tax invoices', 'type' => 'feature', 'notes' => [
            'New command for a laptop copy of the data: php artisan demo:full-month 2026-10 gives every active employee full attendance, locks the month, makes a sub-bill per project (SW/001/26-27(HTA) …) and one tax invoice per work order clubbing them, with demo approvals marked "(demo)"',
            'Refuses to run on the live site; asks to type DEMO first; months already locked or billed are left as they are',
            'Guide docs/guides/LAPTOP_DEMO.md: copy the live database to the laptop safely, run the demo, look at the bills',
            'Nothing changes on the live site',
        ]],
        ['version' => '2.38.0', 'date' => '2026-11-22 09:16', 'title' => 'Coloured post rows and click-to-see names', 'type' => 'feature', 'notes' => [
            'Post rows now carry a coloured strip: green = exactly filled, amber = vacant, red = more staff than sanctioned (Posts page, work order page, project rows on Work Orders)',
            'The Filled number is coloured the same way and can be clicked: a small list opens with the staff names (each opens the employee) and their Emp IDs; click anywhere else or press Esc to close',
            'Same click-to-see list on: the "x/y Filled" tag of each project card on Posts, Filled / Total on the Work Orders project rows, the staff tag on Attendance cards, and on Project In-charge the "N projects" tag (project names, open the work order) and "N staff" tag',
            'Look only: no data, amounts or numbers change',
        ]],
        ['version' => '2.37.0', 'date' => '2026-11-22 01:30', 'title' => 'Over-filled posts highlighted', 'type' => 'feature', 'notes' => [
            'A post with more staff placed than sanctioned is now highlighted in red: the row is shaded with a red edge, the Filled number is red and the Vacant column says "N over"',
            'Posts page: new tab Over-filled, a red "N over" tag on the project card, and "N more staff than sanctioned" in the Filled box',
            'Work Orders page: red "N over" tag on the contract and on each project row, and an Over-filled choice in the Status filter',
            'Work order page: over-filled post rows shaded red, and names that appear twice on the same post (capitals and Dr./Mr./Mrs./Ms. ignored) tagged "same name?" to help find staff entered twice',
            'Nothing is blocked or changed: it only shows where to check',
        ]],
        ['version' => '2.36.3', 'date' => '2026-11-22 01:15', 'title' => 'Employees list: Post, Project and Project In-charge columns', 'type' => 'fix', 'notes' => [
            'Employees list: Post, Project and Project In-charge are now three separate columns, in that order (the project and PI were small grey text under the post before)',
            'Project In-charge comes from the Project In-charge master, or the PI name typed on the project if none is linked',
            'Fixed column widths so every column lines up; on a small screen the table scrolls sideways',
            'No data changes',
        ]],
        ['version' => '2.36.2', 'date' => '2026-11-22 01:07', 'title' => 'Employee Management: Project in its own column', 'type' => 'fix', 'notes' => [
            'All employees list: Post and Project are now separate columns (Project right after Post), and both can be sorted by clicking the heading',
            'The employee details card shows Post and Project on separate lines',
            'Fixed column widths so every column lines up; EPF / ESIC / TDS shown as small green (on) or grey (off) tags on one line',
            'No data changes',
        ]],
        ['version' => '2.36.1', 'date' => '2026-11-22 01:01', 'title' => 'Correct times in the version history; Posts columns lined up', 'type' => 'fix', 'notes' => [
            'Version history and the sidebar now show the real Indian time (IST) of each release; versions 2.2.0 to 2.3.1 and 2.16.1 to 2.36.0 had wrong times, some even dated a day or two ahead',
            'A check now stops any version being dated in the future',
            'Posts page: Sanctioned, Filled, Vacant, Rate and Actions columns now line up exactly from one project card to the next',
            'No data changes',
        ]],
        ['version' => '2.36.0', 'date' => '2026-11-22 00:57', 'title' => 'Posts, Employees, Employee Management and Attendance in the Work Orders style', 'type' => 'feature', 'notes' => [
            'Same design, colours and fonts as Work Orders on four more pages: a heading with an icon, five figure boxes, tabs, filter dropdowns in one bar',
            'Posts: figures (posts, projects, sanctioned, filled, vacant), tabs All / Vacant / Fully filled, and one card per project with its posts, filled count, Add post and Open work order',
            'Employees: figures (total, active, placed on posts, on notice, bank details missing), status tabs, search, and the list in one table with a light agency › client row; EPF / ESIC / TDS switches, Edit and Delete as before',
            'Attendance: figures for the month (projects, staff, waiting, locked, billed), tabs Not started / In progress / Submitted by PI / Locked, and one card per project with Start sheet or Open sheet (and the sub-bill once billed)',
            'Employee Management: figures (total, active, EPF on, ESIC on, bank details missing) and the details, month-wise pay and all-employees tables in the new cards',
            'Look only: no amounts, numbers or data change',
        ]],
        ['version' => '2.35.0', 'date' => '2026-11-22 00:21', 'title' => 'Project In-charge page in the Work Orders style', 'type' => 'feature', 'notes' => [
            'Project In-charge page now has the same design, colours and fonts as Work Orders: a heading with an icon, five figure boxes (In-charges, projects allotted, staff under them, with PI portal login, projects without PI), tabs All / Active / Inactive, Agency and Project In-charge dropdowns, and a search box',
            'Each Project In-charge is a card that opens to show their projects, the staff under each and the latest sub-bills; Edit / allot projects and Delete stay on the card',
            'The Work Orders styles now live in the shared stylesheet so both pages stay alike; no data changes',
        ]],
        ['version' => '2.34.1', 'date' => '2026-11-21 23:52', 'title' => 'Contract number instead of bid number in post lists', 'type' => 'fix', 'notes' => [
            'Employee form (GeM post list and "Add new post"), attendance sheet heading, Make tax invoice, the Dashboard\'s recent bills and the Sub-bills waiting lists now show the GeM contract number (GEMC-…) instead of the bid number',
            'No data changes',
        ]],
        ['version' => '2.34.0', 'date' => '2026-11-21 23:39', 'title' => 'Move a project to another work order', 'type' => 'feature', 'notes' => [
            'Work order page (Super Admins): "Move to another work order" on each project, to bring projects out of the stand-in contract numbers made when one contract could hold only one project (e.g. …8031, …8032 into …8030)',
            'Posts, staff, attendance, PI and appointment letters move with the project; letter numbers do not change; the emptied work order can then be deleted',
            'Refused when the project already has sub-bills under the old work order, or the target already has a project with the same short name; recorded in the Activity log',
            'Changes which work order a project belongs to; take a database backup before moving',
        ]],
        ['version' => '2.33.1', 'date' => '2026-11-21 23:16', 'title' => 'Delete button on the employee edit page', 'type' => 'fix', 'notes' => [
            'Employees → Edit: a Delete button after "Save employee" (Super Admins and Accounts), for someone entered by mistake; greyed out with the reason once the person is on attendance, bills or letters (set them Inactive instead)',
            'A waiting approval of a deleted employee is closed; recorded in the Activity log',
        ]],
        ['version' => '2.33.0', 'date' => '2026-11-21 23:01', 'title' => 'Approvals: new employees in a clean table', 'type' => 'feature', 'notes' => [
            'Approvals page: new employees waiting are shown in a table per agency with columns Employee, Post (project, rate), Bank, Name as per bank, A/c no., IFSC, EPF, ESIC, TDS (On / Off badges)',
            'Actions at the end of each row: Approve, Return (asks for the reason) and Delete for an employee entered by mistake (only if not yet on attendance or bills; the request is then closed as withdrawn)',
            'Rows changed after sending are highlighted and say what changed',
            'No data changes',
        ]],
        ['version' => '2.32.2', 'date' => '2026-11-21 22:53', 'title' => 'New staff corrected while waiting: approval kept up to date', 'type' => 'fix', 'notes' => [
            'Correcting a new employee while the approval is waiting (EPF / ESIC / TDS switch on the list, bank, post, rate) now updates the waiting request, so the Super Admin approves the latest details instead of getting "changed after sending"',
            'A request that is already out of date says exactly what changed (on the Approvals page and the employee page), and the employee page now has "Send again for approval" for it',
            'No data changes',
        ]],
        ['version' => '2.32.1', 'date' => '2026-11-21 22:42', 'title' => 'Approving new staff: false "changed after sending" fixed', 'type' => 'fix', 'notes' => [
            'Approving a new employee could fail with "The employee\'s details were changed after sending" although nothing was changed: staff saved without the EPF / ESIC (or older imports without TDS) switch were recorded as blank, while the database stored "off"',
            'New requests now record the details exactly as saved; requests already waiting are accepted when the only difference is such a blank switch, and still refused if anything really changed',
            'No data changes',
        ]],
        ['version' => '2.32.0', 'date' => '2026-11-21 19:07', 'title' => 'Allot projects to a Project In-charge by work order', 'type' => 'feature', 'notes' => [
            'Add / Edit Project In-charge: choose a work order from a dropdown, then tick its projects; repeat for other work orders',
            'All allotted projects show as chips under "Allotted projects" (project code, name, work order), each with a remove button; projects already with another In-charge are marked',
            'Saving works as before; no data changes',
        ]],
        ['version' => '2.31.4', 'date' => '2026-11-21 19:03', 'title' => 'Delete button next to Status', 'type' => 'fix', 'notes' => [
            'Project In-charge edit page: the Delete button is now at the top, next to Status; pointing at it explains why it is greyed out when projects are still allotted',
            'Deleting removes only the Project In-charge card; projects are never deleted',
        ]],
        ['version' => '2.31.3', 'date' => '2026-11-21 18:55', 'title' => 'Delete a Project In-charge from its edit page', 'type' => 'fix', 'notes' => [
            '"Edit / allot projects" page of a Project In-charge now has a Delete button (Super Admins and Accounts); it works only when no project is allotted, otherwise it explains what to untick first',
            'Recorded in the Activity log; no other data changes',
        ]],
        ['version' => '2.31.2', 'date' => '2026-11-21 18:50', 'title' => 'Project In-charge filter', 'type' => 'fix', 'notes' => [
            'Project In-charge page: new "Project In-charge" dropdown; choose one to see only that PI with their projects, employees and sub-bills; "Clear" shows all again',
            'No data changes',
        ]],
        ['version' => '2.31.1', 'date' => '2026-11-21 18:34', 'title' => 'Work order shown by its contract number', 'type' => 'fix', 'notes' => [
            'Posts, Employees, Attendance, Sub-bills, Clients and the Dashboard now show the work order by its GeM contract number (GEMC-…) instead of the bid number; the bid number is shown underneath in small text',
            'No data changes',
        ]],
        ['version' => '2.31.0', 'date' => '2026-11-21 18:27', 'title' => 'New look on every page', 'type' => 'feature', 'notes' => [
            'The Work Orders design now runs through the whole app: navy side menu with the current page in blue, blue buttons and links, Inter font, light grey background, rounded cards with soft borders, cleaner table headings',
            'Figure cards on the dashboard and reports are tinted with an icon; agency and client headings on the lists are lighter and easier to read',
            'Sign-in, company choice and error pages in the same colours',
            'No change to any page\'s contents, buttons, data or permissions',
        ]],
        ['version' => '2.30.1', 'date' => '2026-11-21 18:18', 'title' => 'TDS off by default for new staff', 'type' => 'fix', 'notes' => [
            'New employees (employee form, one-page work order entry, Data Upload, GeM import) now start with TDS switched off; switch it on per person where TDS applies',
            'Existing employees keep their current TDS switch',
            'Changes salary payouts only for new staff whose TDS is left off (no 2% deduction)',
        ]],
        ['version' => '2.30.0', 'date' => '2026-11-21 18:14', 'title' => 'New look for Work Orders (Contracts)', 'type' => 'feature', 'notes' => [
            'Work Orders page redesigned: heading "Contracts – <agency>" with Add Contract and Export (Excel of the list), figure cards (contracts, projects, posts, filled and open posts with percentages)',
            'Tabs All / Active / Completed / Draft (no projects yet), Agency, Status (open posts, fully filled, ending within 30 days), Sort, search across contract, bid, project and PI, list or grid view, 10 work orders per page',
            'Each work order is a card, collapsed by default: contract no., GeM / offline, bid no., agency, filled posts and a progress bar, Add Project and Open; opening it shows the projects with In-Charge, posts filled and View / Edit / more (posts, employees, attendance, sub-bills)',
            'Nothing else changes: same pages behind the buttons, same data and permissions',
        ]],
        ['version' => '2.29.0', 'date' => '2026-11-21 18:02', 'title' => 'Bank letter in Excel, appointment no. 001, longer codes', 'type' => 'feature', 'notes' => [
            'Bank Letter: new "Excel" button next to "Bank letter PDF": one sheet for SBI accounts, one for NEFT and one for staff with missing bank details (only after the salary payout is approved, like the PDF)',
            'Appointment letter numbers now have three digits: SWH/NIHR/<short project name>/001/26 (new letters; letters already numbered keep their number)',
            'Short project name, client code and letter code: up to 20 characters, and may contain spaces and / - . _ ( ) & + # , ; the boxes are wider',
            'No bill amount or data changes',
        ]],
        ['version' => '2.28.0', 'date' => '2026-11-21 17:55', 'title' => 'Edit buttons everywhere; makers can delete unused records', 'type' => 'feature', 'notes' => [
            'Edit buttons: on each work order and each of its projects (Work orders list), on each post (Posts list, opens the post\'s edit form on its work order page) and on each employee (Employees list); clients and Project In-charge already had them',
            'Accounts logins (SWACHHA / Z Plus makers) can now switch on "Show delete options" and delete records that are not in use: work orders, projects, posts, clients, Project In-charge and employees of their own agency',
            'Deleting bills, tax invoices and agencies stays with the Super Admins; paid or used records can never be deleted; every delete is in the Activity log',
        ]],
        ['version' => '2.27.0', 'date' => '2026-11-21 17:50', 'title' => 'Post-wise filter and post-wise sub-bills', 'type' => 'feature', 'notes' => [
            'Posts: new "Post" filter; choosing a post (e.g. Project Technical Support-II) lists it in every project, with a summary of the projects, sanctioned and filled',
            'Sub-bills → "Post-wise sub-bills": for a month (and optionally one post and agency), each post with the projects, sub-bill numbers, rates, staff, days paid and wages billed, with totals; PDF for your own records (marked not for submission)',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.26.0', 'date' => '2026-11-21 17:32', 'title' => 'Acceptance letter with every appointment order', 'type' => 'feature', 'notes' => [
            'Every appointment order now has a second page: the appointee\'s "Acceptance of Appointment" letter to SWACHHA / Z Plus, set out like a government letter (From, Employee ID, Date, To, Sub, Ref to the order no. and date, numbered paragraphs, particulars table, enclosures, Yours faithfully, Copy to, office-use line)',
            'It states the post, project, place and joining date, the EPF / ESI / TDS that apply, and has boxes for bank, IFSC, UAN, ESI IP and nominee; the appointee signs it and returns it with the listed documents',
            'The order itself stays on one page; its last term now points to the acceptance letter',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.25.0', 'date' => '2026-11-21 17:29', 'title' => 'One-page entry made simpler', 'type' => 'feature', 'notes' => [
            'Add work order now goes step by step: 1. GeM contract / work order number, 2. contract details, 3. projects, each with its Project In-charge, posts and staff',
            'One PI for several projects: a new PI typed in one project can be chosen from the list in the others, and is saved once; typing the name of an already saved PI uses that PI',
            'The same one-page entry is on every work order\'s page, to add more projects, PIs, posts and staff later without switching menus',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.24.0', 'date' => '2026-11-21 17:23', 'title' => 'Government-style appointment order', 'type' => 'feature', 'notes' => [
            'Appointment letter is now an "APPOINTMENT ORDER" in a government office style: No. and Dated, Sub and Ref (GeM contract), numbered terms, signatory name and title, Copy to, and an Acceptance slip; still one page on the agency letterhead',
            'New term 3 "Statutory deductions": EPF 12% (on wages up to Rs. 15,000), ESI 0.75% and TDS 2%, each shown as Applicable or Not applicable from the employee\'s switches, with the amounts and the net monthly payment worked out exactly as on the salary payout sheet',
            'Reference number unchanged: SWH/NIHR/<short project name>/01/26, numbered per project',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.23.0', 'date' => '2026-11-21 17:15', 'title' => 'Contract balance on the tax invoice; same post in one row', 'type' => 'feature', 'notes' => [
            'Tax invoice PDF and page: "Contract value position": total tender value (incl. GST), less tax invoices billed before, opening balance, less this tax invoice, net balance; the net balance is next month\'s opening balance, through the contract period',
            'Shown once the total contract value is entered on the work order',
            'Tax invoice particulars: the same post at the same rate in different projects is now one row, with the manpower and days added up (also on earlier tax invoices\' PDFs)',
            'No amounts or totals change; only how the rows are grouped',
        ]],
        ['version' => '2.22.0', 'date' => '2026-11-21 17:05', 'title' => 'Resignation date on attendance', 'type' => 'feature', 'notes' => [
            'Attendance (PI portal and agency): a "Last working day" box for each person; enter it for anyone who resigned or left in that month',
            'Days after the last working day are not paid, whatever code is entered; they show in red on the attendance grid and the attendance certificate',
            'The sub-bill (page and PDF) shows "Resigned, last working day" in red under the person\'s name; the tax invoice PDF lists staff who resigned that month, with days paid',
            'When that month\'s attendance is locked the person becomes Inactive and is not on next month\'s sheet',
            'Amounts change only for the staff whose last working day is entered (paid up to that date)',
        ]],
        ['version' => '2.21.0', 'date' => '2026-11-21 16:57', 'title' => 'Work order, projects, posts and staff on one page', 'type' => 'feature', 'notes' => [
            'Add work order now has a "Projects, posts and staff" section: for each project the short name, project name and Project In-charge (choose one or type a new name and mobile), its posts (designation, sanctioned, rate) and its staff (name, post, joining date, mobile, EPF / ESI / TDS)',
            'Everything is saved together; if anything is wrong nothing is saved and the form keeps what was typed',
            'New staff get the next SW-/ZP- ID and stay Inactive until a Super Admin approves them, as before; bank, PAN and Aadhaar are completed later under Employees',
            'The client is chosen automatically when the agency has only one; Clients page has an "Add work order, projects and staff" button',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.20.0', 'date' => '2026-11-21 16:47', 'title' => 'Merge into one client', 'type' => 'feature', 'notes' => [
            'Clients → "Merge into one client" (developer only): per agency, choose the client to keep; work orders, employees and tax invoices of the other clients move to it, it is renamed "Administrative Officer NIHR - Regional Medical Research Centre, Bhubaneswar" and the emptied clients are removed',
            'Shows what each client has before anything moves; type MERGE to confirm; every move is in the Activity log',
            'Bill amounts and numbers are unchanged. Take a database backup before using it',
        ]],
        ['version' => '2.19.0', 'date' => '2026-11-21 16:39', 'title' => 'Agencies page, projects on work orders, short project name', 'type' => 'feature', 'notes' => [
            'Agencies page shows each agency\'s full details (address, contacts, GSTIN, PAN, registrations, signatory, bank, bill prefix) with an Edit button; client names and Add client removed',
            'Work orders list shows each work order\'s projects (short name, project name, Project In-charge, posts filled) instead of the client',
            '"Code" of a project is now called "Short project name" (used in sub-bill numbers and appointment letters)',
            'Clients no longer need a bill code; one is filled in automatically',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.18.1', 'date' => '2026-11-18 21:34', 'title' => 'Error pages, health check and icon', 'type' => 'fix', 'notes' => [
            'Error pages (not found, not allowed, page expired, too many attempts, something went wrong, maintenance) now match the app\'s design and never show technical details',
            'New /health address for Coolify and uptime monitors; it also checks that the database answers',
            'Real Z+ icon in the browser tab and on phones',
            'CHANGELOG.md and a rewritten README for developers',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.18.0', 'date' => '2026-11-18 21:21', 'title' => 'Choose company after signing in', 'type' => 'feature', 'notes' => [
            'Logins for both agencies (the Super Admins) now choose the company after signing in: SWACHHA, M/S Z Plus Surakhya Seva or Both agencies',
            'With one company chosen, every page, list, approval and dropdown shows only that company, exactly like the agency\'s own login; header shows the company with a "Change" link, and "Change company" is in the menu',
            'GeM import and adding an agency need "Both agencies"',
            'Agency logins (SWACHHA / Z Plus makers) are unchanged: they always see only their own agency',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.17.2', 'date' => '2026-11-18 21:13', 'title' => 'Own agency filled in; work orders told apart', 'type' => 'fix', 'notes' => [
            'Agency logins (SWACHHA / Z Plus): the Agency box on every list page (Employees, Attendance, Sub-bills, Tax invoices, Posts, Work orders, Clients, Project In-charge, Bank Letter) shows your own agency instead of "All agencies"',
            'Work order filters show bid no. · contract no. · client, so several contracts under the same GeM bid no longer look like duplicates',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.17.1', 'date' => '2026-11-18 21:07', 'title' => 'Add post: agency filled in', 'type' => 'fix', 'notes' => [
            'Add new post box: the Agency field now shows the login\'s own agency (SWACHHA or Z Plus) instead of a blank box',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.17.0', 'date' => '2026-11-18 20:57', 'title' => 'Makers see what is waiting for approval', 'type' => 'feature', 'notes' => [
            'Approvals page for makers (Accounts / Operator): new list "Sent – waiting for Super Admin approval" with each item, who sent it, when, and how many days it has waited (yellow after 3 days)',
            'Sidebar: grey count of items waiting for a Super Admin, red count of items returned to you',
            'Dashboard card for makers: "X waiting for Super Admin · Y returned to you", opens Approvals',
            'Each maker sees only their own agency\'s items. Super Admin pages unchanged. No bill amount, number or data changes',
        ]],
        ['version' => '2.16.1', 'date' => '2026-11-18 20:50', 'title' => 'Edit button for the second owner', 'type' => 'fix', 'notes' => [
            'Users list: the developer now sees the Edit button on the other Super Admin\'s row (to correct the name or reset the password); nobody else can open Users',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.16.0', 'date' => '2026-11-18 20:34', 'title' => 'Two levels: makers and Super Admins', 'type' => 'feature', 'notes' => [
            'Two levels only: the maker of each agency (an Accounts login) enters staff, attendance, bills and salaries and sends them; a Super Admin approves, returns or deletes',
            'Two Super Admins for both agencies (the owner and the second owner). Nobody approves what they sent themselves',
            'The app\'s developer (the owner) alone keeps Users, making Super Admins, the Activity log, Data Upload and GeM import; the developer can reset the second owner\'s login',
            'Sub-bills: the extra internal "Approve" step is removed: draft → (owner approval) → submitted → paid. Bills already marked approved continue to submitted',
            'No bill amount, number or data changes',
        ]],
        ['version' => '2.15.1', 'date' => '2026-11-17 20:46', 'title' => 'Security hardening', 'type' => 'fix', 'notes' => [
            'Security check of the whole app; no bill, amount, number or approval changes',
            'Closed a way to hide script in a project name (Delete project pop-ups); browser security policy (CSP) added on every page',
            'Activity log Excel export: names and notes can never become Excel formulas',
            'PAN shown in full only to Admin, Accounts and the owner (Operators see the last 4 characters) and masked in the Activity log',
            'Laravel and Symfony updated with their security fixes; the app answers only for its own domain; heavy downloads limited to 20 a minute; kept out of search engines; upper limit on rates',
        ]],
        ['version' => '2.15.0', 'date' => '2026-11-17 19:52', 'title' => 'Owner approval of staff and pay changes', 'type' => 'feature', 'notes' => [
            'New employees (added by hand, by Data Upload or by the GeM workbook import) stay Inactive – not on attendance or bills – until the owner approves; then they become Active',
            'Changes of an employee\'s post, own rate, bank name, account holder, account number, IFSC and the EPF / ESIC / TDS switches wait for the owner; the old details stay in use until approved. Name, mobile, address and other details are saved at once',
            'A change of a post\'s rate waits for the owner (designation and sanctioned number are saved at once)',
            'The Approvals page shows each change as "now → changed to"; returned changes are never applied and the reason is shown to whoever made them',
            'Strict four-eyes as for bills; changes made some other way meanwhile are never overwritten. Held bank account numbers are stored encrypted',
        ]],
        ['version' => '2.14.0', 'date' => '2026-11-17 19:42', 'title' => 'Owner approval (maker–checker)', 'type' => 'feature', 'notes' => [
            'From October 2026 the owner (Super Admin) approves before anything goes further; earlier months stay exactly as they were',
            'Attendance: locking a month sends it to the owner; the sub-bill is made when the owner approves. If returned (with a reason), the month opens again for correction',
            'Sub-bills and tax invoices: "Send for approval"; only approved ones can be marked submitted, e-mailed or put in the GeM bill pack. A tax invoice is approved after its sub-bills',
            'Salary payout sheets and bank letters: approved per agency and month on the Bank Letter page before they can be downloaded',
            'Anything changed after approval (figures, bank account, attendance) must be approved again',
            'Strict four-eyes: whoever sent it can never approve it. New "Approvals" menu: the owner\'s inbox with Approve / Return, and makers see what was returned to them',
            'Super Admin can make a second owner login a Super Admin (Users → Edit). Every step is in the Activity log. No bill amount or number changes',
        ]],
        ['version' => '2.13.0', 'date' => '2026-11-17 13:28', 'title' => 'GeM contract tools: import, papers, bill pack, reminders', 'type' => 'feature', 'notes' => [
            'Work orders: service start and end date and total contract value; "Ends in N days" warning from 30 days before the end date (work order list, work order page and dashboard)',
            'Import posts from the GeM contract PDF: upload it on the work order page, check the posts (designation, number, basic pay), service period and value, then add the ticked posts to a project. The app checks its reading against the contract\'s printed total',
            'Monthly papers on each work order: salary payment proof, EPF challan, ESIC challan, logbook, service feedback – checklist per month (EPF/ESIC only when someone has it switched on)',
            '"Download bill pack (ZIP)": tax invoice, sub-bills, covering letters (signed copies where uploaded), PI attendance certificates and the month\'s papers, for uploading on GeM',
            'Dashboard reminders: last month\'s wages due by the 7th and EPF/ESIC by the 15th per work order, work orders ending soon, posts with more staff than sanctioned',
            'Admin / Accounts only (removing a paper: Admin); salary proofs only for those who may see bank details; every upload, download and removal is in the Activity log. No bill amount or number changes',
        ]],
        ['version' => '2.12.1', 'date' => '2026-11-17 08:29', 'title' => 'Search box for employees', 'type' => 'fix', 'notes' => [
            'Employee Management: type part of the name, Emp ID, post, project or agency in the Employee box; matching employees drop down as you type',
            'Click one (or use the arrow keys and Enter) to open all their details, as before',
        ]],
        ['version' => '2.12.0', 'date' => '2026-11-17 08:21', 'title' => 'E-mail to client', 'type' => 'feature', 'notes' => [
            '"E-mail to client" box on every sub-bill (sends the sub-bill + covering letter) and tax invoice (sends the tax invoice + all its sub-bills), from the agency\'s own Gmail',
            'The DSC-signed copy is attached when it was uploaded after the last change; otherwise the PDF is made fresh and marked "not signed"',
            'To (client\'s e-mail from the Clients page), CC, subject and message are filled in and can be changed; every e-mail (sent or failed) is listed on the page and in the Activity log',
            'Switched off until each agency\'s Gmail address and Gmail app password are added on the server (Coolify → Environment Variables: AGENCY_MAIL_SWH_USERNAME / _PASSWORD, AGENCY_MAIL_ZPS_USERNAME / _PASSWORD); the password is never stored in the app or shown',
            'Admin / Accounts only; no change to any bill, amount or number',
        ]],
        ['version' => '2.11.0', 'date' => '2026-11-17 07:01', 'title' => 'Month ZIP and DSC-signed copies', 'type' => 'feature', 'notes' => [
            'Download all PDFs of a month as one ZIP per agency (sub-bills, covering letters, tax invoices and the bank letter) from the Sub-bills page (choose month and agency) or the Bank Letter page – to sign them together with the DSC token (Adobe Reader / JSignPdf)',
            '"Signed copy (DSC)" box on every sub-bill, tax invoice and monthly bank letter: upload the signed PDF; the app keeps it, shows "Signed ✓" and warns if the bill changed after signing',
            'Admin / Accounts only (bank letter: those who may see bank details); every upload and download is in the Activity log',
        ]],
        ['version' => '2.10.0', 'date' => '2026-11-17 05:59', 'title' => 'Super Admin delete options', 'type' => 'feature', 'notes' => [
            'Super Admin only: a "Show delete options" switch in the sidebar; Delete buttons appear only while it is on',
            'Delete agencies, clients, work orders, Project In-charges, projects and employees – only when nothing depends on them; otherwise the button is disabled and says what to remove or move first',
            'Employees with attendance, bills or letters are kept (set them Inactive); only records entered by mistake can be deleted',
            'Sub-bills and tax invoices: the Super Admin can delete any that is not paid (a sub-bill leaves its tax invoice, which is worked out again or deleted when empty)',
            'Every delete is recorded in the Activity log; other Admins, Accounts and Operators are unchanged',
        ]],
        ['version' => '2.9.4', 'date' => '2026-11-17 05:45', 'title' => 'Only the Super Admin can delete a project', 'type' => 'fix', 'notes' => [
            '"Delete project" and "Delete this empty project" are shown to and allowed for the Super Admin only; other Admins, Accounts and Operators no longer see them',
        ]],
        ['version' => '2.9.3', 'date' => '2026-11-17 05:33', 'title' => 'Delete an empty example project', 'type' => 'fix', 'notes' => [
            'Admin: "Delete project" on the work order page and "Delete this empty project" on the Attendance list, for projects entered by mistake or as an example',
            'Only when the project has no attendance, no sub-bills and no employees; its empty posts are removed with it; recorded in the Activity log',
        ]],
        ['version' => '2.9.2', 'date' => '2026-11-17 05:20', 'title' => 'TDS on/off per employee', 'type' => 'fix', 'notes' => [
            'TDS switch per employee, like EPF and ESIC: on the Employees list (EPF / ESIC / TDS switches) and in the employee form (KYC & statutory tab)',
            'On for everyone already in the app and for new employees, so nothing changes until a person is switched off; switched off = no TDS on the salary sheet, bank letter and Employee Management',
            'Data Upload: new "TDS" Yes/No column in the employee template (blank on new staff = Yes)',
        ]],
        ['version' => '2.9.0', 'date' => '2026-11-17 00:10', 'title' => 'TDS 2% on salaries', 'type' => 'feature', 'notes' => [
            'Salary payout sheet: TDS 2% of the earned amount (rounded to the rupee) is deducted from every employee; Net pay = earned − EPF 12% − ESIC 0.75% − TDS 2%',
            'The bank letters (per project and the Bank Letter module) and Employee Management use the same net pay, so the amounts sent to the bank are after TDS',
            'Bills to the client are not affected',
        ]],
        ['version' => '2.8.0', 'date' => '2026-11-17 00:03', 'title' => 'Bank Letter module: all employees of the month in one letter', 'type' => 'feature', 'notes' => [
            'New "Bank Letter" menu (Admin / Accounts): choose agency and month to see every employee of all its projects with net salary, bank, account no. and IFSC (other banks), with SBI / NEFT totals',
            'One salary transfer letter PDF on the agency\'s own letterhead (SWACHHA or Z Plus): SBI accounts by Emp ID, other banks by NEFT with account no. and IFSC; projects can be left out by unticking',
            'Projects whose month is not locked yet, and staff without bank details, are listed as not included',
            'The per-project bank letter on the attendance page still works',
        ]],
        ['version' => '2.7.0', 'date' => '2026-11-16 23:50', 'title' => 'Reset a project\'s month', 'type' => 'feature', 'notes' => [
            'Attendance month page → "Reset this month" (Admin only, type RESET to confirm): deletes that project\'s month – the attendance of all its employees, the corrections, the uploaded PDFs and its sub-bill – so the month can be started again',
            'Works for draft, approved and submitted sub-bills; never for paid ones. The sub-bill is taken out of its tax invoice: a tax invoice left empty is deleted, otherwise it is worked out again',
            'The work order\'s bill number for the month is kept, so the new sub-bill gets the same number',
            'Every reset is recorded in the Activity log',
        ]],
        ['version' => '2.6.3', 'date' => '2026-11-16 23:40', 'title' => 'Enter a work order once, add projects to it', 'type' => 'fix', 'notes' => [
            'Work Orders list: "Add project" on every work order, so projects using the same GeM bid and contract number go under it without typing them again',
            'Add work order: typing a bid or contract number that is already saved shows it, with a link to add your project there; saving a duplicate explains the same',
            'Work order page: "Add project" button at the top',
        ]],
        ['version' => '2.6.2', 'date' => '2026-11-16 23:32', 'title' => 'Project In-charge column on Employee Management', 'type' => 'fix', 'notes' => [
            'Employee Management list: new "Project In-charge" column after Agency (from the Project In-charge master), sortable A→Z / Z→A',
            'Staff without a Project In-charge or post stay at the bottom in either order',
        ]],
        ['version' => '2.6.1', 'date' => '2026-11-16 23:28', 'title' => 'Sort the Employee Management list', 'type' => 'fix', 'notes' => [
            'Employee Management: click Emp ID, Name or Post · project to sort A→Z; click again for Z→A (arrow shows the order)',
            'Employee IDs sort by number: SW-999, SW-1002, SW-1010',
        ]],
        ['version' => '2.6.0', 'date' => '2026-11-16 23:14', 'title' => 'Sub-bills in the agencies\' own format; Project In-charge module', 'type' => 'feature', 'notes' => [
            'Sub-bill PDF laid out like the SWACHHA sub-bills: text header (BILL, agency, address, mobile, EPF, ESIC, GST, PAN, CL&RA licence), SL No / Month / Date, one row per person with quantity, working days, rate per day and per month, Total Monthly Wages with total days, service charge @ 3.26% (excluding GST @ 18%), 18% GST, Grand Total, Round Up, amount in words, "Kindly Attention … (P.I)" and the signature box',
            'Tax invoice: the DES column shows the post only (e.g. PRS-II), as on the agencies\' tax invoice',
            'New "Project In-charge" module (was PI Allotment): every Project In-charge with their projects, the employees under each project and the sub-bills of those projects; a linked PI login sees the same sub-bills in the PI portal',
            'Add the CL&RA licence to an agency under Agencies → Edit → Registrations as a line "CL&RA No: K-438/2013"',
        ]],
        ['version' => '2.5.3', 'date' => '2026-11-16 22:58', 'title' => 'Old tax invoices get the SW/001/26-27 number', 'type' => 'fix', 'notes' => [
            'Tax invoices made before 16 Nov 2026 (e.g. SW26271/TI/01/2026) are renumbered to their work order\'s number for the month, SW/001/26-27 (the serial their sub-bills carry), linked to the work order and worked out again',
            '"Renumber and recalculate" button on such a tax invoice; "Recalculate all" on the Sub-bills page now also covers them; paid tax invoices are never changed',
        ]],
        ['version' => '2.5.2', 'date' => '2026-11-16 22:52', 'title' => 'Submitted bills can be recalculated too', 'type' => 'fix', 'notes' => [
            'Recalculate (one bill or "Recalculate all") now also corrects bills already submitted to the client, and their tax invoice if not paid; send the client the new PDF',
            'Paid bills and bills in a paid tax invoice are never changed',
        ]],
        ['version' => '2.5.1', 'date' => '2026-11-16 22:25', 'title' => 'Recalculate bills made before the new rules', 'type' => 'fix', 'notes' => [
            'Draft and approved bills made before 16 Nov 2026 can be worked out again with the current rules: service charge incl. GST (÷ 1.18), no rounding, new SW/001/26-27(CODE) number',
            'Sub-bills page lists those bills with a "Recalculate all" button; each bill also has "Recalculate with current rules"',
            'The bill keeps its status and attendance; a draft tax invoice holding it is updated too; submitted and paid bills are never changed',
            'Every recalculation is recorded in the Activity log (old and new total)',
        ]],
        ['version' => '2.5.0', 'date' => '2026-11-16 22:15', 'title' => 'Tax invoice in the agencies\' own format; no rounding of bill figures', 'type' => 'feature', 'notes' => [
            'Tax invoice PDF laid out like the SWACHHA tax invoice: agency header (GSTIN, PAN, EPF and ESIC numbers, mobile, e-mail), invoice no. SW/001/26-27, GeM contract no. and date, FROM / TO, bank details',
            'Particulars: every post of every project under the work order (project in brackets), number of manpower, total working days, per-day wage and amount; then EPF 12%, EDLI 0.5%, PF admin 0.5%, ESI 3.25%, sub total, service charge, total, CGST / SGST, grand total, rounding off and amount in words',
            'No figure on bills is rounded any more: everything is carried exactly, as in Excel, and only shown to 2 decimals; only the grand total is rounded ("Rounding off")',
            'The tax invoice works out service charge and GST once on the combined sub-total of its sub-bills (as on the agencies\' tax invoice), so it can differ from the sum of the sub-bills by a few paise',
            'The salary payout sheet and bank letter still pay each person in whole rupees',
        ]],
        ['version' => '2.4.0', 'date' => '2026-11-16 21:40', 'title' => 'Work orders, new bill numbers, PI Allotment, bank letter, Employee Management', 'type' => 'feature', 'notes' => [
            '"GeM Contracts" are now "Work Orders", Online (GeM) or Offline; their details are entered once and used for every project, sub-bill and tax invoice',
            'Work order page: projects, then the month\'s sub-bills (Add sub-bill), then the tax invoice (Add tax invoice) in one place',
            'New numbers: sub-bills SW/001/26-27(HTA), (CCRH), (MPH) and their tax invoice SW/001/26-27 (Z Plus: ZP/…); one tax invoice per work order per month; series restarts every April. Bills made earlier keep their numbers',
            'Service charge 3.85% now includes GST: charged as (amount × 3.85%) ÷ 1.18 = 3.26% on new bills; bills made earlier keep their amounts',
            'Employee IDs given automatically per agency: SW-1001, ZP-1001 …; existing IDs unchanged',
            'PI Allotment: each Project In-charge (name, designation, mobile, e-mail) entered once and mapped to projects under any work order; projects, certificates and PI logins use it',
            'Bank forwarding letter per project and month: SBI accounts (Emp ID, name, amount) and other banks by NEFT (account no., IFSC, amount)',
            'Employee Management: all employees in one list; pick one to see profile, KYC, month-wise attendance and month-wise bank payments',
            'Client form: all states and UTs with GST code, and their districts',
            'Bill, letter and project codes accept "/" and "-"; letter code up to 16 characters',
        ]],
        ['version' => '2.3.2', 'date' => '2026-11-04 07:10', 'title' => 'Security review fixes', 'type' => 'fix', 'notes' => [
            '5 wrong passwords for one account lock it for 15 minutes, from any computer (each IP was already limited)',
            'Change password is limited to 6 tries a minute',
            'Browser security headers on every page: HTTPS-only (HSTS), no framing by other sites, no content-type guessing',
            'Uploaded Excel files that were checked but never saved are deleted after a day',
        ]],
        ['version' => '2.3.1', 'date' => '2026-11-03 23:15', 'title' => 'Proof: no agency can enter the other\'s data', 'type' => 'fix', 'notes' => [
            'New test tries all 30 add / edit / delete / status actions of a Z Plus login on SWACHHA data and the other way round (60 attempts): every one is refused and no row changes',
            'An agency login\'s new records always get its own agency, even if a form does not send one',
        ]],
        ['version' => '2.3.0', 'date' => '2026-11-03 22:58', 'title' => 'Shared-computer safety and stricter agency isolation', 'type' => 'feature', 'notes' => [
            'Pages, PDFs and downloads shown to a signed-in user are never kept in the browser cache, so Back after signing out shows nothing',
            'Signing out tells the browser to clear this site\'s cache, cookies and storage',
            '"Keep me signed in" removed (office computers are shared); earlier remember-me cookies no longer work',
            'Changing a password (yourself, or an Admin resetting it) signs that user out on every other computer',
            'Form checks look records up through the agency filter, so another agency\'s records are rejected even before saving',
            'Database safety net: triggers refuse any contract, sub-bill, tax invoice or employee linked to a different agency\'s client or contract',
        ]],
        ['version' => '2.2.3', 'date' => '2026-11-03 22:27', 'title' => 'Month and year picker', 'type' => 'fix', 'notes' => [
            'Month fields on Attendance, Sub-bills and Tax invoices open a calendar: choose the year with the arrows, then click the month',
            'Works the same in every browser, including Firefox (which has no built-in month calendar)',
        ]],
        ['version' => '2.2.2', 'date' => '2026-11-03 22:20', 'title' => 'Agency filled in on forms', 'type' => 'fix', 'notes' => [
            'For a Z Plus or SWACHHA login, the Agency field on Add client, Add GeM contract, Add employee and Add new post is filled in and locked to their agency',
            'The Super Admin and both-agency logins still choose the agency',
        ]],
        ['version' => '2.2.1', 'date' => '2026-11-03 22:10', 'title' => 'Agency name on screen', 'type' => 'fix', 'notes' => [
            'Dashboard shows "You are working for" with the agency\'s name, logo and GSTIN (or "Both agencies")',
            'Every page shows the agency badge next to the page title',
            'Single-agency logins no longer see the Agency filter on the dashboard',
        ]],
        ['version' => '2.2.0', 'date' => '2026-11-03 21:52', 'title' => 'Separate logins for each agency', 'type' => 'feature', 'notes' => [
            'Each login works for one agency (Z Plus or SWACHHA) or, set by the Super Admin, for both',
            'A single-agency login sees and enters only its own agency\'s clients, contracts, projects, posts, staff, attendance, sub-bills and tax invoices; the other agency\'s records are "not found"',
            'Agency Admins create logins (operators, accounts, PIs) for their own agency only; only the Super Admin creates both-agency logins',
            'Data Upload rejects rows for the other agency, its contract numbers and its employee codes; employee codes stay unique across both agencies',
            'Adding agencies and the GeM workbook import are for both-agency logins only; the sidebar shows which agency a login works for',
        ]],
        ['version' => '2.1.0', 'date' => '2026-11-03 21:00', 'title' => 'Activity log for the Super Admin', 'type' => 'feature', 'notes' => [
            'Every add, edit, delete and status change is logged automatically: who, when, from which IP, and each field\'s old → new value',
            'Views of employee details and downloads of salary sheets, bills, letters, certificates, documents and data exports are logged',
            'Sign-ins, failed sign-ins, sign-outs, password changes and data uploads are logged; attendance saves list every code changed',
            'Bank account and Aadhaar numbers appear only as "••••" plus the last 4 digits',
            'Activity log page (Super Admin only) with filters by user, action, section, dates and search, and Excel download; entries cannot be changed or deleted',
            'Super Admin: the owner\'s account; other Admins cannot change it',
        ]],
        ['version' => '2.0.0', 'date' => '2026-11-02 22:15', 'title' => 'PI portal and user management', 'type' => 'major', 'notes' => [
            'PI (project in-charge) logins: a PI sees only their own projects and staff (no bank, Aadhaar, PAN, phone or salary)',
            'PI marks and saves attendance, then submits it: the certificate PDF is made automatically and the month is frozen for the PI',
            'PI downloads the PDF, signs it and uploads the signed copy in the app (or e-mails it), and can view and download the project\'s sub-bills',
            'Operator checks the submitted month, corrects any day the PI changed by hand (each change recorded and printed on the certificate), then approves',
            'Approving (locking) a month makes its sub-bill automatically as a draft; tax invoices stay one click',
            'Users screen (Admin): add staff and PI logins, temporary passwords that must be changed at first sign-in, switch accounts off, recent sign-ins',
            'Change password for every user; switched-off accounts are signed out',
        ]],
        ['version' => '1.2.0', 'date' => '2026-11-02 11:45', 'title' => 'Data upload from Excel templates', 'type' => 'feature', 'notes' => [
            'Excel templates for Agencies, Clients, GeM contracts, Projects, Posts and Employees, with instructions, help on every heading and dropdowns from the live data',
            'Download a blank template or one filled with the data already in the app',
            'Upload checks every row and shows New / Update / No change / Error before anything is saved; rows with errors are skipped',
            'Records are matched by code or number and updated; blank cells keep stored values; bank account and Aadhaar numbers are never downloaded',
        ]],
        ['version' => '1.1.1', 'date' => '2026-11-02 10:15', 'title' => 'Release times', 'type' => 'fix', 'notes' => [
            'Each release shows its date and time (IST) in the sidebar and on the Release notes page',
        ]],
        ['version' => '1.1.0', 'date' => '2026-11-02 09:56', 'title' => 'Version and release notes', 'type' => 'feature', 'notes' => [
            'Version number and release date shown in the sidebar',
            'Release notes page listing every version since the project started',
        ]],
        ['version' => '1.0.0', 'date' => '2026-11-02 09:46', 'title' => 'Live release', 'type' => 'major', 'notes' => [
            'Running at zplus.epf-dashboard.online on the Hostinger VPS (Coolify, Docker, MySQL 8, HTTPS)',
            'Database updates applied automatically on every deploy',
            'Deployment guides for Coolify and for a plain Ubuntu server',
        ]],
        ['version' => '0.10.0', 'date' => '2026-11-02 08:31', 'title' => 'EPF and ESIC switches', 'type' => 'feature', 'notes' => [
            'EPF and ESIC switched on or off per employee from the Employees list or form',
            'Employer EPF (13% of wages up to ₹15,000) and ESIC (3.25%) added on sub-bills, tax invoices and bill screens',
            'Employee EPF 12% and ESIC 0.75% deducted on the salary payout sheet',
        ]],
        ['version' => '0.9.0', 'date' => '2026-11-02 08:22', 'title' => 'Salary payout sheet', 'type' => 'feature', 'notes' => [
            'Bank transfer sheet per locked month on the agency letterhead: earned salary, deductions, net pay and bank details',
            'Available to Admin and Accounts only',
        ]],
        ['version' => '0.8.3', 'date' => '2026-11-02 08:16', 'title' => 'Appointment letter on one page', 'type' => 'fix', 'notes' => [
            'Appointment letter fits on one page under the letterhead',
        ]],
        ['version' => '0.8.2', 'date' => '2026-11-02 01:15', 'title' => 'Letterhead on attendance certificate', 'type' => 'fix', 'notes' => [
            'Attendance certificate printed on the agency letterhead',
        ]],
        ['version' => '0.8.1', 'date' => '2026-11-02 00:29', 'title' => 'SWACHHA tax invoices', 'type' => 'fix', 'notes' => [
            'SWACHHA tax invoices always use the SWACHHA letterhead',
        ]],
        ['version' => '0.8.0', 'date' => '2026-11-02 00:15', 'title' => 'SWACHHA letterhead', 'type' => 'feature', 'notes' => [
            'SWACHHA banner letterhead (logo, registrations, address box) on its sub-bills, covering letters, tax invoices and appointment letters',
            'Letterhead layout chosen per agency',
        ]],
        ['version' => '0.7.0', 'date' => '2026-11-02 00:07', 'title' => 'Sub-bills and tax invoices', 'type' => 'feature', 'notes' => [
            'Sub-bill per project per month',
            'Tax invoice combining a client\'s sub-bills, with HSN/SAC and bank details',
        ]],
        ['version' => '0.6.0', 'date' => '2026-11-01 23:54', 'title' => 'Z Plus letterhead', 'type' => 'feature', 'notes' => [
            'Z Plus letterhead with seal, registrations and footer on bills and letters',
            'Agency logo upload and letterhead details on the Agencies page',
        ]],
        ['version' => '0.5.0', 'date' => '2026-11-01 23:46', 'title' => 'Agency and client blocks', 'type' => 'feature', 'notes' => [
            'Every list grouped into agency blocks with client blocks inside',
        ]],
        ['version' => '0.4.0', 'date' => '2026-11-01 21:41', 'title' => 'Contracts and projects everywhere', 'type' => 'feature', 'notes' => [
            'GeM contract and project columns and filters on employees, attendance, bills, posts and the dashboard',
            'Agencies page lists clients; Clients page lists contracts and employees',
        ]],
        ['version' => '0.3.0', 'date' => '2026-11-01 21:01', 'title' => 'Posts', 'type' => 'feature', 'notes' => [
            'Posts page and an "Add new post" window on the employee form',
        ]],
        ['version' => '0.2.2', 'date' => '2026-11-01 20:35', 'title' => 'Agency and client on the dashboard and PDFs', 'type' => 'fix', 'notes' => [
            'Agency and client named on the dashboard, employees list, bill PDF, covering letter, appointment letter and attendance certificate',
            'Employee form explains why the GeM post list can be empty',
        ]],
        ['version' => '0.2.1', 'date' => '2026-11-01 19:33', 'title' => 'Attendance fix', 'type' => 'fix', 'notes' => [
            'Fixed an error when starting the same month\'s attendance again',
        ]],
        ['version' => '0.2.0', 'date' => '2026-11-01 19:30', 'title' => 'Agencies and clients', 'type' => 'feature', 'notes' => [
            'Each client belongs to one agency, chosen from a dropdown',
            'Agency and client shown on the employee and contract forms, attendance and bills',
        ]],
        ['version' => '0.1.1', 'date' => '2026-11-01 16:35', 'title' => 'Bills page help', 'type' => 'fix', 'notes' => [
            'Bills page explains how a bill is made and lists months not yet locked',
        ]],
        ['version' => '0.1.0', 'date' => '2026-11-01 16:18', 'title' => 'Project started', 'type' => 'major', 'notes' => [
            'Masters: agencies, clients, GeM contracts, projects, posts',
            'Employees with encrypted bank and Aadhaar numbers',
            'Attendance with PI certificate, GeM bill calculator (service charge 3.85% before GST)',
            'Covering letter, appointment letter and Excel import of the GeM workbook',
        ]],
    ],
];
