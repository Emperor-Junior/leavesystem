# Leave Management System — PHP / MySQL (XAMPP)

A working MVP implementing the grade-based, multi-tier leave approval workflow:
Employee → (Supervisor/Director/Chief Director, depending on grade) → HR Schedule
Officer → Letter issued.

## 1. Install (XAMPP, local)

1. Copy the whole `leavesystem` folder into your XAMPP `htdocs` directory, so you have
   `C:\xampp\htdocs\leavesystem\...` (or `/opt/lampp/htdocs/leavesystem` on Linux).
2. Start Apache and MySQL from the XAMPP control panel.
3. Open `http://localhost/phpmyadmin`, click **Import**, and import `sql/leavemanagementsystem.sql`.
   This creates the `leavemanagementsystem` database, all tables, and seed/demo data.
   (The script starts with `DROP DATABASE IF EXISTS`, so if you ever need to reset and
   re-import — e.g. after getting a "Duplicate entry" error from importing twice — it's
   safe to just import the file again; it always starts from a clean database.)
4. Check `config/db.php` — default XAMPP credentials (`root` / no password) are already set.
   Edit if your MySQL setup differs.
5. Visit `http://localhost/leavesystem/` in your browser.

## 2. Demo Logins (change or delete before going live)

| Role | Email | Password |
|---|---|---|
| Admin | [email protected] | Admin@123 |
| HR | [email protected] | HR001 |
| Schedule Officer | [email protected] | SCH001 |
| Supervisor | [email protected] | SUP001 |
| Director | [email protected] | DIR001 |
| Chief Director | [email protected] | CD001 |
| Head of Civil Service | [email protected] | HOS001 |
| Sample Employee (Officer grade) | [email protected] | EMP001 |

The sample employee's approval chain is pre-wired to the sample Supervisor/Director/
Chief Director/Head of Service, so you can log in as EMP001, submit a leave request,
then log in as SUP001 to approve it (you'll be asked to nominate a Relief Officer),
then DIR001 for final approval, then SCH001 or HR001 to issue the letter.

All demo accounts (except Admin, which is pre-activated) go through the same first-
login flow as real staff: log in with the password above → you'll be forced to set
a new password → onboarding (only applies to plain employees, not the pre-onboarded
demo approvers).

## 3. How Real Staff Get Into the System

- **One at a time:** Admin → Manage Users → Create User. Default password = their staff number.
- **In bulk:** HR → Bulk Upload Staff → download the CSV template, fill it in, upload.
  Grades must already exist (Admin → Manage Grades) before uploading staff on those grades.
- Either way, new accounts start as `status = pending`. On first login they're forced to
  set a new password, then (if a plain employee) walked through onboarding, where they pick
  the specific people who are their Supervisor/Director/Chief Director/Head of Service —
  only the roles actually relevant to their grade are asked for.

## 4. How Approval Routing Works

Each **grade** (Admin → Manage Grades) has a configurable `Stage 1` and `Stage 2` approver
role. Seeded to match your hierarchy:

| Grade | Stage 1 | Stage 2 (final) |
|---|---|---|
| Officer / Senior Officer / Principal Officer / Assistant Director (below Deputy Director) | Supervisor | Director |
| Deputy Director | Director | Chief Director |
| Director | Chief Director | Head of Civil Service |
| Chief Director | Head of Civil Service | *(none — single stage)* |

You can add new grades or change any grade's chain at any time from **Admin → Manage Grades**
— nothing is hardcoded in the PHP.

When an employee applies for leave, the system snapshots their grade's chain onto the
request, then routes it to the *specific person* they named as their approver during
onboarding.

**Relief Officer:** the Stage-1 approver cannot approve without naming who will cover the
employee's duties. This name flows into the letter and onto both people's dashboards.

After the final stage decides (approve or reject), the request lands in **HR → Letter
Processing Queue**, where a Schedule Officer (or HR, or Admin) fills in and issues the
letter (approved or denied template, both editable under **HR → Letter Templates**).

## 5. What's Deliberately Simple in This MVP

- **Letters are issued as printable HTML, not auto-generated PDFs.** Click "Print / Save as
  PDF" on the letter page — every browser can save that to PDF. To generate PDFs server-side
  automatically, add the `dompdf/dompdf` library via Composer and swap the print button in
  `employee/viewletter.php` for a PDF-stream response — the letter HTML is already isolated
  in that one file to make this a small change later.
- **No real-time notification polling.** Notifications are computed fresh on each page load
  (unread badge in the top nav) rather than pushed via AJAX. Fine for an MVP; easy to upgrade.
- **Working-day calculation is Mon–Fri only** — public holidays are not excluded. Adjust
  `calculate_working_days()` in `includes/functions.php` if you maintain a holiday calendar.
- **No self-registration** — accounts are provisioned by Admin/HR only, matching a controlled
  civil-service-style onboarding process.

## 6. Folder Guide

```
config/db.php          - DB credentials
includes/               - bootstrap, shared functions, header/footer, styles
auth/                   - login, forced password change, logout
onboarding/              - first-login profile + approver selection
employee/                - apply, my requests, dashboard, view letter
approvals/                - shared queue + decision handler for all 4 approver roles
hr/                      - schedule officer queue, letter templates, entitlements,
                           carry-forward, bulk upload, employee list
admin/                   - users, grades, leave types, override approvals, audit log, reports
sql/leavemanagementsystem.sql - full schema + seed data (import this first)
templates/staffuploadtemplate.csv - bulk upload template
```

## 7. Security Notes Already Built In

- Passwords hashed with `password_hash()` / verified with `password_verify()`
- All SQL uses prepared statements
- CSRF token required on every POST form
- Role-guard checks (`require_role()`, `require_any_role()`) on every protected page
- Every approve/reject/edit/letter-issue/user-management action writes to `audit_log`

## 8. Before Going Live

- Change/delete the demo accounts in Section 2
- Update `config/db.php` with production database credentials
- Set your real organisation name/letterhead in `employee/viewletter.php`
- Review leave entitlements and grade approval chains for your actual structure
- Consider adding the dompdf upgrade mentioned in Section 5 for automatic PDF letters
