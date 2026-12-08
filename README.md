# empointage — Time clock (working time recording) for Dolibarr

[![License: GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue.svg)](LICENSE)
[![Dolibarr](https://img.shields.io/badge/Dolibarr-%E2%89%A5%2021-263c5c.svg)](https://www.dolibarr.org)
[![PHP](https://img.shields.io/badge/PHP-%E2%89%A5%208.1-777bb4.svg)](https://www.php.net)
[![Latest release](https://img.shields.io/github/v/release/momodemo333/empointage)](https://github.com/momodemo333/empointage/releases/latest)

**empointage** lets every worker punch **arrival, breaks and departure** in
Dolibarr ERP/CRM, at the **server time**. Each worker sees his records and
totals; the manager **corrects with a mandatory reason** and the original
stays visible; a **monthly PDF and CSV** per worker is ready for an
inspection. Built for the coming **Belgian working time recording
obligation**, useful anywhere.

Free and open source (GPL v3). Deliberately simple. 🇫🇷 [Lire en français](README.fr.md)

> **Disclaimer.** empointage helps you record working time. The employer
> remains responsible for compliance with labour law, for informing the
> workers and for the GDPR. This project is not affiliated with or endorsed by
> the Belgian FPS Employment, Labour and Social Dialogue.

**Nederlands.** empointage is een gratis tijdsregistratiemodule (prikklok)
voor Dolibarr: elke werknemer registreert aankomst, pauzes en vertrek op het
uur van de server en ziet zijn registraties en totalen per dag, week en maand.
De verantwoordelijke corrigeert met een verplichte reden; de oorspronkelijke
registratie blijft zichtbaar. Maandelijkse PDF- en CSV-export per werknemer,
bewaring van minstens 5 jaar, volledig in het Nederlands, Frans en Engels.
Voorbereid op de Belgische verplichting tot registratie van de arbeidstijd
(nog niet gestemd op 8 december 2026).

## Screenshots

| My time clock | Month of a worker (manager view) |
|---|---|
| ![My time clock](docs/screenshots/punch.png) | ![Month](docs/screenshots/month.png) |
| **Team** | **Home page widget** |
| ![Team](docs/screenshots/team.png) | ![Widget](docs/screenshots/widget.png) |

## Features

- **Punch in one click**: Arrival, Break start, Break end, Departure, on the
  page "My time clock" or the home page widget. Only the buttons allowed in
  the current state are shown (no departure without arrival…). The time is
  set by the server and cannot be typed in. Optional note.
- **Append-only journal**: one row per punch (worker, type, UTC date-time,
  entity, source, optional IP address). A punch is never updated or deleted
  by a correction.
- **Workers see everything about them**: all their punches, corrections
  included (who, when, why), with totals per day, ISO week and month.
- **Traced corrections** by the manager (Dolibarr hierarchy, field
  "Supervisor" of the user card) or by a user with the right "all workers":
  add a forgotten punch, cancel or replace a punch, **mandatory reason**. The
  original stays visible as cancelled or replaced. Nobody corrects his own
  records.
- **Team view** per month, with **alerts**: no departure, break not ended,
  more than 11 h in a day, less than 11 h rest between two days, inconsistent
  sequence. These are simple signals, not a legal computation.
- **Exports**: monthly **PDF** per worker (days and totals, full journal
  including cancelled and replaced punches, corrections) and **CSV** (journal
  or days). Generated on the fly, nothing stored on the server.
- **Retention**: at least **5 years** (setting, minimum 5); an optional purge
  deletes only what is older. Deleting a Dolibarr user keeps his records.
- **Belgian time**: days in Europe/Brussels time, DST changes and days that
  run past midnight are computed correctly (a night counts for the day of
  arrival).
- **Rights**: punch / see my team / correct / all workers / export / set up.
  Multi-company. French, Dutch, English. **No dependency** on Projects,
  Timesheets or Expense reports.

## Legal context (Belgium, as of 8 December 2026)

- A general obligation to record working time is **being prepared** in
  Belgium: a preliminary draft law of the Minister of Employment would insert
  an article 38quinquies in the Labour Act of 16 March 1971 (opinion of the
  National Labour Council no. 2.499 of 30 September 2026). **It is not voted.**
  The date of 1 January 2027 was abandoned on 17 November 2026; no new date is
  known.
- It follows the rulings of the Court of Justice of the EU **C-55/18** (CCOO,
  2019) and **C-531/23** (Loredas, 2024): employers must have an
  **objective, reliable and accessible** system recording the daily working
  time. The draft leaves the choice of the system free, keeps records **5
  years**, and an automatic recording based only on the work schedule would
  not be enough.
- Already mandatory today (unchanged): following the working time of workers
  on **flexible hours** and recording the deviations from the schedule of
  **part-time workers**.

What empointage covers now: daily arrival, breaks and departure recorded by
the worker at the server time, accessible to the worker, corrections traced
with author, date and reason, monthly export, retention of at least 5 years.
Out of scope of 1.0: the computation of overtime or pay, theoretical
schedules and "deviations only" recording, badges/NFC/QR codes,
geolocation. **The module will be updated when the final Belgian rules are
known.**

Informing the workers (work regulations, GDPR notice) is up to the employer.
Keeping the IP address is off by default.

## Installation

Requirements: Dolibarr **21 or later**, PHP **8.1 or later**, MySQL or
MariaDB (not PostgreSQL).

1. Download `module_empointage-x.y.z.zip` from the
   [latest release](https://github.com/momodemo333/empointage/releases/latest)
   (keep the file name: Dolibarr only accepts `module_<name>-<version>.zip`).
2. In Dolibarr: **Setup → Modules → Deploy/install an external module**,
   upload the zip. Or unzip it in `htdocs/custom/` (folder
   `htdocs/custom/empointage`).
3. Enable **Time clock (working time)** in Setup → Modules (family HR).
4. Give the rights (Users & groups → Permissions): "Punch in and out" to the
   workers (given by default to new users), "See my team", "Correct my team"
   and "Export" to the managers, "All workers" to HR if needed.
5. Fill in the "Supervisor" of each worker on his user card: that is the
   team of the manager.

From Git: `git clone https://github.com/momodemo333/empointage.git
htdocs/custom/empointage` (the zip is preferred for production).

Updating: deploy the new zip over the old one; the database is updated
automatically at the next page load. Disabling the module never deletes any
record.

## Use

- **Worker**: top menu *Time clock* → *My time clock*, or the widget on the
  home page. *My records* shows the month with totals and corrections.
- **Manager**: *Team* lists the workers of the month with total and alerts;
  open a worker to correct (pencil = replace, cross = cancel, *Add a
  forgotten punch*) and to export the PDF or the CSV.
- **Administrator**: *Setup* (IP address, retention, purge).

Full guide: [docs/USER-GUIDE-EN.md](docs/USER-GUIDE-EN.md) ·
[docs/USER-GUIDE.md](docs/USER-GUIDE.md) (FR).

## Known limits

- The time zone of the days is Europe/Brussels (constant
  `EMPOINTAGE_TIMEZONE` to change it).
- Forgotten departure: from the next day on, the worker can punch a new
  arrival (the open day is then closed at its last punch); a day left open
  for more than 16 hours shows a "No departure" alert to the manager.
- A day still open counts up to its last punch (the page "My time clock"
  shows a live counter): the figures of a day do not depend on when they are
  printed.
- At the autumn DST change, a correction typed at 02:00–02:59 is taken as
  the second (winter time) occurrence.
- The team of a manager is the Dolibarr hierarchy ("Supervisor" field): if
  your users may edit their own card, they can change their supervisor;
  remove that right if needed. The right "Punch" is given by default to new
  users.
- MySQL and MariaDB only (PostgreSQL is refused at activation).
- A punch is corrected once; to change a replacement, correct the new punch.
- The alerts (11 h, rest) are signals, not a check of the legal working time
  limits of your joint committee.
- The punch time comes from the Dolibarr server: keep its clock synchronised
  (NTP).

## Development

```bash
composer install
make lint
make test                 # unit tests (pure rules, DST, midnight, sequences)
php tests/Integration/run_integration.php   # on a test instance, rolled back
make build-release        # dist/module_empointage-x.y.z.zip + .sha256
```

See [CONTRIBUTING.md](CONTRIBUTING.md). Security reports:
[SECURITY.md](SECURITY.md).

## License and author

GPL v3 or later — see [LICENSE](LICENSE).

Made by **Morgan Demoulin — [E-dem](https://www.e-dem.com/en/produits/empointage)**,
Dolibarr integrator in Belgium. Issues and pull requests are welcome;
commercial support and custom developments are available through E-dem.
