# empointage — User guide

## 1. Setting up (administrator)

1. Enable the module **Time clock (working time)** (Setup → Modules, HR family).
2. Rights (Users & groups → user card → Permissions):
   | Right | For whom |
   |---|---|
   | Punch in and out, see my own records | every worker (default right of new users) |
   | See the records of my team | managers |
   | Correct the records of my team | managers |
   | Extend seeing and correcting to every worker | HR, management |
   | Export (CSV, PDF) | managers, HR |
   | Set up the time clock | administrator |
3. On the card of each worker, field **Supervisor**: the person who sees and
   corrects his records (the whole hierarchy under that person).
4. Module **Setup**: retention (5 years minimum), IP address (off by default;
   personal data), purge.
5. Inform the workers (work regulations, GDPR notice): which data is
   recorded, why, for how long, who can see it.

## 2. Punching (worker)

- Menu **Time clock → My time clock**, or the **Time clock** widget of the
  home page (add it with "Manage widgets" if it is not shown).
- Buttons follow the state: *Arrival* → *Break start* / *Departure* → *Break
  end* / *Departure*. A break also ends with a departure.
- The time is the server time at the click; it cannot be typed in.
- Optional note ("home working", "site X"…).
- Forgotten punch: tell your manager, who adds or corrects it with a reason.
  If you forgot your departure the day before, the *Arrival* button is
  offered again from the next day: the forgotten day shows a "No departure"
  alert to your manager.

## 3. My records

**Time clock → My records**: the month day by day with breaks, working time,
week totals (Monday to Sunday) and month total. Cancelled or replaced punches
stay shown struck through; hover them to see the reason, author and date of
the correction. The **Corrections** table lists them all.

A day that runs past midnight (night work) counts for the day of arrival. DST
changes are taken into account (an October night can last one hour more).

## 4. Team and corrections (manager)

- **Time clock → Team**: each worker of the month, current state, days worked,
  total and number of alerts.
- Open a worker:
  - **Add a forgotten punch**: type, date, time (Brussels time), reason;
  - pencil: **replace** a punch (new time or new type);
  - cross: **cancel** a punch.
  The reason is mandatory. The original is never erased. You cannot correct
  your own records.
- **Alerts**: *No departure*, *Break not ended*, *More than 11 h*, *Rest <
  11 h* (between two days), *Inconsistent sequence* (for instance a break end
  without start). They are signals to check, not a legal computation.

## 5. Exports

On the page of a worker (right Export):
- **PDF of the month**: days and totals, full journal (cancelled and replaced
  punches included, with origin, recording date and author), corrections;
- **CSV (journal)**: one line per punch with status and correction;
- **CSV (days)**: one line per day (working time, breaks, minutes, alerts).
Files are made on request and not stored on the server.

## 6. Retention and purge

Records are kept at least 5 years. Disabling the module or deleting a user
deletes no record. In the setup, the purge permanently deletes the records
older than the retention period (after confirmation); punches referred to by
a recent correction are kept.
