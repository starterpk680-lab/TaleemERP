# TaleemERP — School user guide

For school owners, administrators, accountants, teachers, parents and students. The Super Admin (platform owner) guide is [ADMIN_MANUAL.md](ADMIN_MANUAL.md).

Your school's address is `https://taleemerp.net/app/{your-school}`. What you see in the menu depends on your role and your plan; items you do not have permission for are hidden.

## 1. Signing in

- Use your **email, username, mobile number** (`0300-1234567`, `03001234567` or `+92 300 1234567`) **or CNIC** (students: B-form), with or without dashes.
- New logins get a one-time password and must choose their own at first sign-in.
- Forgot password: ask the school office to reset it (staff with email can use "Forgot password").
- **Branch switcher** (top bar): pick the campus you are working in. Owners can choose "All branches".

## 2. First-time setup (owner / admin)

Follow the checklist on the dashboard, in this order:

1. **Settings → School profile:** name, logo, address, phone (used on receipts, report cards and certificates).
2. **Sessions:** create the academic session (e.g. 2026–27) and mark it current.
3. **Classes & sections**, **Subjects**, **Class subjects** (which subjects each class studies and who teaches them).
4. **Periods** and **Timetable** (needed for period-wise attendance and teachers' schedules).
5. **Fee heads and fee structure** per class, then **Settings → Fees** (due day, late fee).
6. **Staff:** add employees; give a login to those who use the system and pick their **role** (Teacher, Accountant…). Owners can adjust roles under **Roles & permissions**.
7. **Students:** add one by one, or **Import students** from Excel. Link each student to a **guardian**; one guardian can have several children.
8. **Settings → Attendance:** once a day, in every period, or both.
9. **Settings → Communication:** connect your SMS gateway if you want SMS. Without one, SMS features show "not configured" and nothing is sent.

## 3. Everyday work

| Task | Where |
|---|---|
| Admit a student | Students → New admission |
| Mark attendance | Attendance → Mark (daily) or My periods (period mode). Late marks and absence SMS follow Settings. |
| Generate monthly fee invoices | Fees → Generate invoices |
| Collect a fee and print a receipt | Collect fee → search student → enter amount → print |
| Record an expense or other income | Accounts → Expenses / Income |
| Staff attendance, leave, salary | HR → Staff attendance / Leave / Payroll |
| Exams, marks entry, results, report cards | Exams → create exam → marks entry → calculate → publish → print report cards |
| Daily diary (classwork) | School life → Diary → Write diary: publish now, save a draft, or schedule for later. Parents of that section are notified. |
| Homework reminders | Settings → Notifications → Homework reminders: evening (homework due tomorrow) and morning (due today) times; parents can switch them off in My account → Reminders or in the app |
| Homework | Homework → add for a section; choose whether parents hand in (text, photos or PDF); open **Check** to see the work, then **Mark complete** or **Return for correction** with a note; mark done/late per student |
| Send a notice or SMS | Communication → Notices / Send message |
| Library, inventory, certificates, events | Their own menu items (depending on plan) |

**One student's fee is different?** Open the student → **Fees** tab to set their own amount or a discount, or grant a scholarship. Fee generation uses each student's own amounts. To make a voucher for just one student, choose **Students → One student** on Generate fees.

**Parent logins:** open the student → **Family** tab → **Create parent login** on the father/mother card. The parent signs in with that mobile number (or CNIC) and sees all their children.

**The same child twice?** Admission refuses a B-Form number that is already registered. If the name and father's name match an existing student, you must confirm "Admit anyway" (for twins or common names).

**Mistakes:** fee payments and salary payments are **reversed** (with a reason), not deleted, so the books stay correct. Submitted attendance can be locked; only users with "Edit locked attendance" can change it.

### The end of the year: who moves up?

No exam moves a student by itself. The **final exam** suggests it, and you confirm it for each class.

1. **Exams → New exam**, type **Final / annual exam**. Enter the marks and calculate the results. What counts as a pass is set in **Settings → Grading**. Class tests, monthly tests and term exams do not decide.
2. **Academics → Sessions → New session.** New classes can start right after the final exam: the new session may begin before the old one ends.
3. **Students → Promotion**, one class at a time. The final exam is chosen already: passed = Promote (Pass out in the highest class), failed = Repeat. Change anyone you like, then **Apply promotion**. If no results are used, the page says so.
4. When all classes are moved and the new classes start: **Sessions → Make current**. Attendance, fees and messages use the current session.

The results of the final exam stay, and can still be corrected, after the students have moved.

**Re-exam (supplementary), for schools that hold one.** Switch it on in **Settings → Grading → Re-exam after the final exam** and choose in how many failed subjects a student may sit again. Other schools leave it off and see nothing of it.

1. Calculate the final exam, open it and press **Create re-exam**. The students and their failed subjects are added for you.
2. Set the dates, print the date sheet, enter the marks and calculate, as for any exam.
3. The better marks count. The report card of the re-exam shows the whole final result with the new marks in it. Positions stay those of the final exam.
4. In **Promotion**, students who wait for the re-exam are set to **Decide later** and stay where they are. The others can move up already. After the re-exam, open the class again: passed = Promote, failed = Repeat.

## 4. Reports

**Reports** (left menu, under Overview) lists every report you are allowed to see, grouped by Students, Attendance, Fees, Accounts, Exams, HR, Communication and Library.

On each report you can:
- set the **date range** and filters (class, status, exam, threshold…);
- **search** within the results, **sort** by clicking a column title, page through 25 rows at a time;
- switch between **Table** and **Chart**;
- **Print**, or download **PDF**, **Excel** or **CSV** (if your role allows exports).

Many module pages (fees, attendance, accounts) also have their own detailed reports.

## 5. Parents and students (portal)

Parents sign in with their mobile number or CNIC and the password the school gives them.

- **Home:** all their children on one page, with attendance, today's mark, fee due and latest result. Tap a child to open their pages.
- **Timetable, Attendance** (month calendar and classes missed), **Homework, Results & report card, Fees** (invoices and receipts), **Notices**.
- On phones, use the tab bar at the bottom.

## 6. Subscription

The owner sees the plan and days remaining under **Subscription**. To renew: choose a plan and period, pay to one of the listed accounts, and upload the payment proof. Access continues once the payment is confirmed. If a subscription ends, the school can still sign in to renew; **no data is deleted**.

## 7. Privacy and good practice

- Each person should have their own login. Do not share passwords.
- Give staff only the role they need.
- Export files contain personal data — store and share them carefully.
- The owner can see the **Audit log** of important actions.
