# Brief: one login, and several schools or branches under one owner

Written 27 December 2026 from the owner's points. Each step is its own PR: failing tests first, then the change, then the docs. The next step starts when the one before is merged.

## The points, and what we do with each

| The owner's point | Today | Decision |
|---|---|---|
| Teacher or parent signs in with email, ID card or mobile number, and gets their own dashboard | App: yes. Website: only on the school's own page; `/login` takes email only | Step 1: the same on the website's `/login` |
| In several schools: ask which one; the password decides | App: yes. Website: no | Step 1 |
| In several branches: ask which one | The main branch opens every time | Better: open the branch used last, with its name at the top and one tap to switch. Asking at every login is slow for people who switch often. Step 1 |
| A better way to reset a password | Email link, or ask the school by phone | Step 2: the person asks in the app or on the website; the school gets the request and resets with one tap |
| Owner switches branches in one dashboard, sees numbers per branch and overall | Switching: yes. Overall: no | Step 5 |
| Each branch has its own SMS number, and SMS carry the branch's name | One phone and one name for all | Steps 3 and 4 |
| Principal manages only his branch; two branches if the owner gives him two | Mostly there (Users → branch access) | Step 6: check every page, close what is open, lock it with tests |
| Teacher teaches in the morning school and the evening academy | A teacher belongs to one branch | Step 7 |

## Rules for every step

- A school never learns that a person also has an account in another school. Only the person sees that, after the right password.
- The school of a request is decided on the server, never taken from the browser or the app.
- Schools with one branch notice nothing: no new questions, no new fields to fill in.
- The app version installed now keeps working.
- No prices on the public site.

## Step 1: one login for everybody

**Website `/login`**

- One field: mobile number, CNIC, email or username. One password.
- The password is checked in every school where this login exists.
  - Right in one school: that school opens.
  - Right in several: a page "Which school?" with logo, name, city and role. One tap, no second password. The list is kept on the server for 5 minutes.
  - Wrong everywhere: the same answer as for an unknown login.
- Super Admin signs in with email only, as now.

**Usernames are not personal.** "ahmed" or admission number "0001" can be different people in different schools, while a mobile number, CNIC or email belongs to one person. So, on the website and in the app:

- A username that exists in one school works as now.
- A username that exists in several schools is never tried in all of them. The person is asked to add the school's code: `0001@al-noor`. This closes two holes: someone else's wrong passwords locking your account, and two people with the same username and the same default password being offered each other's school.
- `login@school-code` works for every kind of login. A wrong password then counts only in that school.
- The card with a new login shows it ready to use, with the code when it is a username.

**New user form:** mobile number first. If an email is taken, the message says to use the mobile number.

**Branches:** the branch used last opens at the next login.

**Tests:** each kind of login; one school, several schools, same and different passwords; suspended and closed schools; the choice page cannot be opened, guessed or reused; username in two schools with the same password; locks count only where they should; the app gets the same safety without an update.

## Step 2: reset a password

- "Forgot password" takes the same logins as the login page.
- The account has an email: a link is sent there, one for each school.
- It has none: the request goes to the people of that school who may reset passwords (bell and app notification). Users shows "Asked for a new password" with one button. The new password is shown once, with a button for WhatsApp.
- The answer on the screen is always the same, so nobody can find out who has an account. At most 3 requests a day per account.
- The same email can be used in several schools. The reset link then belongs to one account, not to the email address.
- **Not now:** a code by SMS. It costs the school money, somebody else can trigger it, and it needs the school's phone to be on. Possible later as an option.

## Step 3: each branch has its own name

- Branch → Edit: name on papers, logo, phone and address. Empty means: the school's, as now.
- Used on receipts, fee vouchers, ID cards, report cards, date sheets, certificates, payslips and reports, in SMS (`{school}`, `{school_phone}`) and in the parents' app for the child of that branch.

## Step 4: each branch has its own SMS phone

- SMS settings: a phone (or gateway) is for all branches or for one.
- An SMS about a student goes out from the phone of the student's branch, else from the one for all branches. It never goes silently from another branch's phone.
- Speed, daily limit, sending hours and alerts stay per phone.
- An SMS to all branches is split by branch, each with its own name and phone.

## Step 5: the owner sees all branches

- A new page "All branches": students, attendance today, fees of today and this month, money still to come, expenses. One row per branch and the total. Tapping a branch opens it.
- For the owner, and for people with several branches: only the branches they have.
- In the app: the same page.

## Step 6: a principal has only his branches

- Check every page, download, search, report and app call: with branch A, nothing of branch B can be read or changed. Also what has no branch of its own today: sent SMS, users, chat, leave.
- A person with two branches gets exactly those two.
- One automatic test goes through all addresses, so a new page cannot forget the rule.

## Step 7: one teacher in several branches

- Staff → "Also teaches in": other branches of the same school. One login, one record.
- The timetable of each branch can choose the teacher. It warns when the times overlap, by the clock, because branches have different periods.
- The teacher sees one timetable with all lessons and the branch of each.
- Attendance per branch and day. Salary: one payslip in the main branch, with an extra amount for each other branch.

## Step 8: the app

- Several schools: the school's name and logo at the top of the home screen.
- A teacher's lessons of all their schools in one list, with a warning on their own phone when two overlap. The schools do not see it.
- One person who is teacher and parent in the same school with the same number: the app asks "Teacher or parent?".

## Not part of this

- Joining two separate schools into one account. If an owner needs it, we plan it separately, because it moves live data.
