<?php
/** User manual — Payroll edition: for HR, the Owner / CEO, the internal accountant and the external accountant.   GAS-CP-R97-382
 *  Everything of Accounting › Payroll is described here; the external accountant reads this handbook only. */
return [
  'title' => 'Customer Portal — Payroll Handbook',
  'lede'  => 'How Accounting › Payroll is used in its first stage: who does what, the payroll record of each employee, the lists the record is chosen from, and the period with its sheet of changes — locked by HR, checked by the internal accountant and taken over by the external accountant. In this stage the portal calculates nothing and sends nothing to any State system; the payroll of record stays in the program of the external accountant.',
  'sections' => [
    ['id' => 'who', 'title' => 'Who does what', 'body' => [
      'Four kinds of people work in Payroll. HR prepares: it completes the payroll record, opens a period and locks its sheet. The Owner / CEO does what HR does and also names the internal accountant. The internal accountant checks a locked sheet and passes it on, or returns it with a reason. The external accountant sees a period only after it has been checked, takes it over or returns it, and confirms the entries of the lists.',
      ['ul' => [
        'Nobody checks a sheet he locked himself.',
        'The internal and the external accountant work only with an authenticator on their account, and type its code again for every check, take-over, return and confirmation.',
        'The external accountant sees Payroll, this handbook, his notifications and his own account — nothing else of the portal, and he cannot use the mobile apps.',
        'An administrator of the portal who is not HR or Owner does not see Payroll.',
      ]],
      ['tip' => 'The internal accountant is named in Payroll › Roles by the Owner / CEO. The external accountant is an account with the staff role «External Accountant», created in Settings › Users like every other account.'],
    ]],
    ['id' => 'record', 'title' => 'The payroll record of the employee', 'body' => [
      'Payroll › Payroll record lists the people of the Greek payroll. For each person it shows what is still missing on the employee card — social security number, tax number, bank account, gross salary, hiring date — as labels only, never the values, and six fields that are kept here: kind of pay (salary or daily wage), speciality code, insurance package, collective agreement, grade, and whether the person is part of the run.',
      'HR fills in the six fields; the missing card data are completed on the employee card (click the name). The internal accountant reads the page and cannot change it. Every change is written on the change log of the card.',
      'Once a list has entries, the field is a pick list and only its codes are accepted. The insurance package must be one that the code guide links to the speciality of the person.',
    ]],
    ['id' => 'lists', 'title' => 'Lists', 'body' => [
      'Payroll › Lists holds what the record is chosen from, each in its own tab: collective agreements, grades, speciality codes, insurance packages, the official types of earnings of the declaration to the social security fund (ΑΠΔ), the official kinds of earnings of the withholding-tax declaration (ΦΜΥ), the kinds of earnings of the company, and the activity codes of employers.',
      'Every entry has a code, a description, a source, optional dates of validity and a state: «to confirm» until the external accountant confirms it, «confirmed» afterwards with his name and the date. A changed entry goes back to «to confirm». Only the external accountant can confirm.',
      ['ul' => [
        'Speciality codes and insurance packages come from the code guide of the social security fund (Ο.ΣΥ.Κ.): upload the official archive OSYK.zip, choose the activity code (ΚΑΔ) under which the company is registered at the fund, and press Import. The specialities of that activity and the packages linked to each of them are added as entries to confirm.',
        'The activity code of the fund has four digits and is not the tax activity code. It is printed on every declaration to the fund; the external accountant knows it.',
        'The archive on the site of the fund found on 10/12/2026 carries contribution rates up to 06/2022. The portal takes only codes and descriptions from it — never rates.',
        'Collective agreements and grades are typed, or pasted from a spreadsheet (one line per entry: code, description, and for a grade the code of its agreement). Which agreement binds the company is a judgment of the external accountant, not a choice from a list.',
        'For the kinds of earnings of the company the columns «contributions» and «tax» stay «not decided» until the external accountant sets and confirms them.',
      ]],
    ]],
    ['id' => 'period', 'title' => 'A period and its sheet of changes', 'body' => [
      'HR opens a period in Payroll › Periods: the month, the kind (month, Christmas bonus, Easter bonus, leave allowance, corrective run) and, if needed, other dates than the ones proposed. A month can have one period of each kind, and any number of corrective runs.',
      'While the period is open, its sheet is read from the live data: for every person of the run the working days of his calendar, the days and hours of presence from In / Out, the leaves of every type with their days or hours — paid and unpaid apart — the accepted overtime to be paid on working days and on rest days, the overtime given back as time off, hirings and leavers inside the dates, and what is missing on his card.',
      'The card «Still open» counts what would change the sheet later: leave requests awaiting approval, punches awaiting a decision, overtime awaiting a decision, leaves whose document is missing, people with an incomplete record. Each line links to the page where it is settled. HR can lock with open points only after ticking that it knows.',
      ['ol' => [
        'HR locks. The sheet is stored as it is at that moment, encrypted, with its SHA-256; from then on it no longer follows the live data. The internal accountant is notified.',
        'The internal accountant checks — with the code of his authenticator — or returns the period with a reason. The external accountant is notified of a checked period.',
        'The external accountant downloads the Excel, takes the period over with the code of his authenticator, or returns it with a reason.',
        'A returned period is open again: the stored sheet is dropped, HR corrects and locks again. The return, its reason and who made it stay on the period and in the log.',
      ]],
      ['tip' => 'The Excel has five sheets: one line per person, the leaves, the overtime, what is missing on the cards, and the particulars of the period with its SHA-256. The SHA-256 on the page and in the file proves that the file is the sheet that was locked and checked.'],
      'A period that was never locked can be deleted by HR. A period that was locked once stays, with its history.',
    ]],
    ['id' => 'log', 'title' => 'Log and data protection', 'body' => [
      'Payroll › Log shows every opening, lock, check, return, take-over, view and download by the accountants, change of the record, change of a list and change of a role, with the person, the time and the network address.',
      'The stored lines of a sheet are encrypted in the database. The gross salary appears in the Excel only, not in the table on the page. Payslips, calculations and files for the State systems are not part of this stage.',
      'Before the staff is paid from the portal, the record of processing activities and the data protection impact assessment are to be updated by the company; this stage does not change who is paid or how.',
    ]],
    ['id' => 'news', 'title' => 'Changes by version', 'body' => [
      'v1.318.0 — first issue of Payroll (stage 1 of the specification GAS-CP-PAY-SPEC-001): roles, payroll record, lists with the import of the code guide of the social security fund, periods with the locked sheet of changes, log.',
    ]],
  ],
];
