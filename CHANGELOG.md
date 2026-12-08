# Changelog

## 1.0.0 — 2026-12-08

First release.

- Time clock: arrival, break start, break end, departure, at the server time (cannot be typed in), with an optional note; page "My time clock" and home page widget; buttons follow the current state (no departure without arrival, etc.).
- Append-only journal: one row per punch (user, type, UTC date-time, entity, source, optional IP address); no punch is ever updated or deleted by a correction.
- Workers see all their punches, corrections included (who, when, why), and their totals per day, ISO week and month.
- Traced corrections by the manager (Dolibarr hierarchy, or right "all workers"): add a forgotten punch, cancel or replace a punch, mandatory reason; the original stays visible as cancelled or replaced. Nobody corrects his own records.
- Manager view per worker and per month with alerts: no departure, break not ended, more than 11 h a day, less than 11 h rest between two days, inconsistent sequence (simple signals, not a legal computation).
- Exports: monthly PDF per worker (days, full journal, corrections) and CSV (journal or days), generated on the fly.
- Retention at least 5 years (setting, minimum 5); optional purge of records older than the retention period; deleting a Dolibarr user keeps his records.
- Rights: punch, see my team, correct, all workers, export, set up. Multi-company. French, Dutch, English. No dependency on Projects or Expense reports.
- Days in Europe/Brussels time: DST changes and days running past midnight are computed correctly.
- Dolibarr 21 or later, PHP 8.1 or later.
