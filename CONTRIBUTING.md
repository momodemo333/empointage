# Contributing to empointage

Thanks for your interest! Bug reports, translations and pull requests are
welcome. The module is meant to stay **simple**: a feature request should
explain which working time rule it helps to follow.

- **Bugs**: open an issue with your Dolibarr and PHP versions, the steps to
  reproduce, what you expected and what happened. Never paste real names or
  real time records of your workers.
- **Legal rules**: cite the official source (Belgian law, royal decree,
  CNT/NAR opinion, FPS Employment page, CJEU ruling) for any change linked to
  the working time recording obligation.
- **Pull requests**: one topic per PR; follow the Dolibarr coding style (tabs,
  `dol_include_once`, `$langs->trans()` with keys in the three language files
  `fr_FR`, `nl_NL`, `en_US`); add or update tests. The rules live in pure
  classes tested without Dolibarr: `class/empointagerules.class.php` (state
  machine, rights, retention, local time) and
  `class/empointagetimesheet.class.php` (durations, breaks, alerts, DST).
- **Append-only**: a punch row is never updated; a correction is a new row in
  `llx_empointage_correction`. Keep it that way.

Before submitting:

```bash
composer install
make lint
make test
# on a test Dolibarr instance with the module enabled (database left unchanged):
php tests/Integration/run_integration.php
```

Version bumps touch three places together: `$this->version` in
`core/modules/modEmpointage.class.php`, `EmpointageMigrations::MODULE_VERSION`
and `VERSION` (plus `CHANGELOG.md`). `make build-release` refuses to build when
they differ.

By contributing, you agree that your contribution is licensed under the
GPL-3.0-or-later.
