# Payroll

Payroll in RivetMSP works out what you owe your own technicians and staff for a pay period: hourly pay, overtime, a flat salary, one-off job rates and standing deductions such as health insurance. It is a calculator and a permanent record, not a payroll service.

> **Gross pay only.** RivetMSP does not calculate or withhold income tax, social security, Medicare or any other tax or benefit rule. It adds up hours × rate and subtracts the fixed dollar amounts you enter. Pay your staff and file taxes with your accountant or payroll service, using the numbers from here if you wish.

| | |
|---|---|
| **Where to find it** | Sidebar → **Finance** → **Payroll**, or user menu → **Administration** → **Payroll** (**Employees**, **Deductions**, **Periods**, **Runs**, **Settings**). |
| **Who can use it** | Administrators only. There is no permission level to grant to other roles. |
| **Turn it on** | Administration → **Settings** → **Modules** → **Show Payroll**. The **Payroll** group then appears in the Administration sidebar and under **Finance**. |

> The screenshots use an invented staff of four and invented pay rates. Nothing here is real payroll data.

## What it's for

- Enrol each staff member as **hourly** or **salaried**.
- Enter the hours worked each week of a pay period.
- Have overtime worked out per week with the multiplier you choose.
- Pay a different rate for particular jobs (for example after-hours work on a ticket).
- Subtract standing deductions (insurance, retirement contribution).
- Lock each finished run so its numbers can never change.

## A quick tour

### Switch it on

![Settings, Modules with the Show Payroll switch marked 1](images/money/19-01-modules-show-payroll.png)

*Figure 1 — Administration → **Settings** → **Modules**. **Show Payroll** (1) turns the feature on. Its help text repeats that there is no tax withholding.*

Save the page. **Payroll** now shows in the Administration sidebar with five pages: **Employees**, **Deductions**, **Periods**, **Runs** and **Settings**.

### The pieces

1. **Settings**: overtime rule, workweek and default pay frequency.
2. **Employees**: who is paid, how, and their standing deductions.
3. **Periods**: the date ranges you pay for. You enter hours on a period.
4. **Runs**: the calculated result for a period, first as a **Draft**, then **Finalized**.

## Common tasks

### Set the overtime rule

Administration → **Payroll** → **Settings** (also reached from Administration → **Settings** → **Workflows** → **Payroll**).

![Payroll Settings with the gross-pay note, overtime threshold, multiplier, default pay frequency and workweek marked 1 to 5](images/money/19-02-payroll-settings.png)

*Figure 2 — Payroll Settings.*

1. The blue note repeats that only gross pay is calculated.
2. **Overtime threshold (hours per workweek)**: hours above this in one week are overtime. The default is 40; rules vary by state, so check yours.
3. **Overtime multiplier**: 1.50 means time and a half.
4. **Default pay frequency**: **Weekly**, **Biweekly**, **Semimonthly** or **Monthly**. It only pre-fills the end date when you create a new period.
5. **Workweek**: which seven days count as one week for overtime. The default is **Restart at every pay period start (legacy)**. The other choices are **Fixed company workweek starting** a day of your choice, **Sunday** to **Saturday** (Sunday to Saturday is the usual US week; Monday to Sunday is also on the list). See [How the workweek works](#how-the-workweek-works).

Click **Save**. The rule in force when a run is calculated is copied into that run, so changing it later never alters old runs.

#### How the workweek works

- **Legacy (restart at every period start).** Each period is cut into seven-day weeks that begin on the period's own first day. A period that is not a multiple of seven days ends with a shorter last week, and every piece gets its own full overtime threshold. A 50-hour week split by the 15th/16th of a semimonthly period can therefore lose its overtime.
- **Fixed company workweek.** The weeks are your real calendar weeks (for example Sunday to Saturday), always whole. A week belongs to the one period that contains the week's **start** day, so a week that crosses two periods is paid whole in the period it starts in, and its overtime is worked out once on the full week. The days of a period before its first week-start day belong to the week that began in the previous period. Hours you type are saved against the week's start date, so two periods never read the same entry.
- **Switch between periods, not in the middle of one.** Hours already typed are keyed by week start date, so changing the setting with a period half filled can leave the boxes showing different weeks. Change it when no draft period is in progress.

> **Not verified live.** The demo uses the legacy setting; the fixed-week behaviour is described from the code.

### Enrol an employee

Open **Payroll** → **Employees**. Every active staff user is listed.

![The Payroll Employees page with the Payroll menu, Status column and Edit buttons marked 1 to 3](images/money/19-03-payroll-employees.png)

*Figure 3 — The **Payroll** menu (1) is open on **Employees**. **Status** (2) shows **Hourly** with the rate, **Salary** with the per-period amount, or **Not enrolled**. **Edit** or **Enroll** (3) opens the person.*

People with no rate are never included in a run.

1. Click **Enroll** (or **Edit**) beside the person.
2. Choose **Pay Type**: **Hourly**, or **Salary (flat amount per pay period)**.
3. Enter the **Hourly rate** or **Amount per pay period**.
4. Click **Save**.

![The pay rate page of an employee with the pay type, amount, Remove from Payroll and Standing Deductions marked 1 to 4](images/money/19-04-employee-pay-rate.png)

*Figure 4 — **Pay Type** (1), rate (2), **Remove from Payroll** (3) and the **Standing Deductions** card (4).*

A salaried person is paid the flat amount for every period, with no proration for part periods, and enters no hours. **Remove from Payroll** stops future runs including the person; old runs keep their figures.

### Add deductions

First create the categories: **Payroll** → **Deductions** → **New Deduction Category** (a name such as *Health Insurance* and an optional description).

![The Deduction Categories page with the New Deduction Category button and a row marked 1 and 2](images/money/19-06-deduction-categories.png)

*Figure 5 — Deduction Categories. **Edit** and **Delete** are on each row.*

Deleting a category also removes it from every employee's standing deductions; later runs no longer take it.

Then give each person their amounts. On the employee's page click **Add Deduction** under **Standing Deductions**.

![The Add Deduction pop-up with category and amount marked 1 and 2](images/money/19-05-add-standing-deduction.png)

*Figure 6 — Choose the **Category** (1) and the **Amount (per pay period)** (2). It is taken from every future run until you click **Remove**.*

The amount is a fixed dollar figure per pay period. RivetMSP does not work out percentages or limits.

### Create a pay period

**Payroll** → **Periods** → **New Period**.

![The Pay Periods list with New Period, Status, Payroll Run and Open marked 1 to 4](images/money/19-07-pay-periods.png)

*Figure 7 — Pay Periods. **Status** (2) is **Open** or **Locked**; **Payroll Run** (3) is empty, **Draft** or **Finalized**; **Open** (4) goes to the period.*

![The New Pay Period pop-up with start and end dates](images/money/19-08-new-pay-period.png)

*Figure 8 — The start date is the day after the previous period ended and the end date follows your default pay frequency. Change either if you need to.*

How a period is split into weeks depends on the **Workweek** setting. With the legacy setting each period is split into seven-day weeks starting on the period's first day (not necessarily Monday), and a period that is not a multiple of seven days ends with a shorter last week. With a fixed company workweek the weeks are whole calendar weeks starting on the day you chose, and the week columns are labelled by that start day. See [How the workweek works](#how-the-workweek-works).

### Enter hours

Open a period. Hourly employees get one row of boxes per week.

![A pay period page with the week columns, hours boxes, salaried row, Save Hours and View Payroll Run marked 1 to 5, and the job-specific hours table below](images/money/19-09-period-hours.png)

*Figure 9 — Hours for the period. Week columns (1), the hours and minutes boxes (2), the **Salaried - no hours needed** row (3), **Save Hours** (4) and **View Payroll Run** (5).*

Type whole **h**ours and **m**inutes for each week (a week may exceed 24 hours, because it is a weekly total). Click **Save Hours**.

Hours are typed in by hand: RivetMSP does not copy them from ticket time.

### Pay a job at a different rate

Under **Job-Specific Hours** click **Add Job Hours**.

![The Add Job-Specific Hours pop-up with ticket, hours and rate marked 1 to 3](images/money/19-10-job-hours-modal.png)

*Figure 10 — Pick the **Ticket** (1), the **Hours Worked** (2) and the one-off **Rate for this job** (3). A note is optional.*

These hours are paid flat at that rate, on top of normal pay. They do not count towards the weekly overtime threshold, and they apply to salaried staff too. The table lists each entry with its pay; the red button removes it.

### Run payroll

When the hours are in, open the period and click **Run Payroll**.

![A period with no run yet, with Save Hours and the Run Payroll button marked 1 and 2](images/money/19-11-period-run-payroll.png)

*Figure 11 — **Run Payroll** (1) creates a draft run; **Save Hours** (2) saves the boxes above first.*

The run is a **Draft**. Open **Payroll** → **Runs** to see all of them.

![The Payroll Runs list with Gross, Net and Draft marked 1 to 3](images/money/19-12-payroll-runs.png)

*Figure 12 — Payroll Runs: **Gross** (1), **Net** (2) and the status badge (3).*

Open a run to check it.

![A draft payroll run with the overtime, job pay, gross and net columns and the Edit Hours, Recalculate and Finalize buttons marked 1 to 7](images/money/19-13-payroll-run-draft.png)

*Figure 13 — A draft run.*

1. **OT Hours** are hours above the weekly threshold, summed over the period; **Reg. Hours** are the rest.
2. **Job Pay** lists each job entry as hours at its rate.
3. **Gross** = regular pay + overtime pay (or the salary) + job pay.
4. **Net** = gross minus the **Deductions** column.
5. **Edit Hours** (hourly staff only) changes one person's weekly hours.
6. **Recalculate** redoes the sums from the current hours, rates and deductions.
7. **Finalize** locks the run.

![The Edit Hours pop-up for one employee showing a box per week](images/money/19-14-run-edit-hours.png)

*Figure 14 — **Edit Hours** shows the person's weeks. Saving only updates the hours: click **Recalculate** afterwards to see the new totals.*

Overtime is worked out one workweek at a time (see [How the workweek works](#how-the-workweek-works)): in a week of 45 hours with a 40-hour threshold, 40 hours are regular and 5 are overtime at rate × multiplier. Hours are never averaged across weeks.

### Finalize

Click **Finalize** and confirm. The run becomes **Finalized** and its period becomes **Locked**: hours can no longer be edited and the run cannot be recalculated.

![A finalized payroll run with the green notice and the Totals row marked 1 and 2](images/money/19-15-payroll-run-finalized.png)

*Figure 15 — A finalized run. The notice (1) says who finalized it and when; the totals row (2) is the run total. Every figure is a snapshot of that moment.*

> **Note.** Finalizing cannot be undone. Check the numbers, preferably with the person who does your payroll, before you click.

### Archive a duplicate period or run

This is a clean-up tool for older data. Current versions allow only one live period per set of dates and one live run per period, so you will normally never see it. It appears only when a database from before update 2.6.139 holds duplicates (the same pay period created twice, or a period with two runs). When the extra copies are finalized runs, or two same-dates periods that each hold a run, **Administration** → **Updates** refuses the database update, names the problem, and stays at 2.6.138 until you have archived the extra copy here (empty duplicate periods and draft duplicate runs the update archives by itself). An administrator can then archive it. Nothing is ever deleted: the archived row is kept, hidden from the **Periods** and **Runs** lists, and your reason is written to the audit log (and to the tamper-evident audit trail).

A yellow **Duplicate** box appears at the bottom of the page only when the copy can safely go. There are three variants:

| Where | Box title | Button | Shown when |
|---|---|---|---|
| Period page | **Duplicate pay period** | **Archive this duplicate period** | Another period has the same dates and this one has no run. |
| Period page | **Duplicate pay period with a payroll run** | **Archive this period and its run** (or **runs**) | Another period with the same dates also has a run. The run or runs go with the period. |
| Run page | **Duplicate run** | **Archive this duplicate** | Another run exists for the same period. |

1. Open the period or run and scroll to the yellow box.
2. Type a **Reason** (required, 5 to 500 characters).
3. If the box says the period or run is **FINALIZED**, also type **Your password**. Draft copies need only the reason.
4. Click the button and confirm.

Safeguards: the only run of a period (or the only finalized run) is never archived this way, and a period holding a finalized run can be archived only while another same-dates period still holds a finalized run, so a finalized pay record is never the one that disappears. The password step is the administrator re-entry described in [Users, roles and security](34-users-roles-security.md); a wrong password stops the archive and nothing changes.

![A payroll run with the yellow Duplicate run box: Reason, Your password and the Archive this duplicate button marked 1 to 3](images/money/19-16-duplicate-run-archive.png)

*Figure 16: the **Duplicate run** box on a finalized run. **Reason** (1), **Your password** (2, only for a finalized run) and **Archive this duplicate** (3).*

## Reference

### Pay types

| Type | How pay is worked out |
|---|---|
| **Hourly** | Hours in each workweek up to the threshold × rate, plus hours above it × rate × multiplier. |
| **Salary** | The flat per-period amount. No hours, no overtime, no proration. |
| Job-specific hours | Hours × the job's own rate, added to either type. |

### Statuses

| Item | Status | Meaning |
|---|---|---|
| Period | **Open** | Hours can be changed. |
| Period | **Locked** | Its run is finalized. |
| Run | **Draft** | Can be recalculated and edited. |
| Run | **Finalized** | Permanent. |

### Run columns

**Employee** (with **Hourly** or **Salary**), **Reg. Hours**, **OT Hours**, **Reg. Pay**, **OT Pay**, **Job Pay**, **Gross**, **Deductions**, **Net**, and a totals row.

## Tips and good practice

- Create the period, enter all hours, then run: it is quicker than recalculating many times.
- Use job-specific hours for premium work, not a change to the person's rate, so the standard rate stays untouched.
- Keep payroll in an administrator-only account. Everything here is confidential.
- Run payroll for the period only after hours are approved; there is no way to reopen a finalized period.
- Pick the **Workweek** before the first period and keep it. A fixed workweek is the safer choice when your periods are semimonthly or monthly, because a week split by a period boundary keeps its overtime.

## Related guides

- [Expenses, revenues and accounts](18-expenses-revenues-accounts.md): record the actual wage payments as expenses.
- [Getting started](01-getting-started.md): roles and administrator access.
- [Billing and worksheets for tickets](06-ticket-billing-and-worksheets.md): the time clients are billed for, which is separate from payroll hours.
