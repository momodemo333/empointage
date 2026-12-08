-- Copyright (C) 2026 E-dem SRL <support@e-dem.com>
-- GPL v3 or later.
--
-- One row per punch (arrival, start/end of break, departure). Append-only:
-- the module never updates nor deletes a row (except the purge of records
-- older than the retention period, done by an administrator). Dates in UTC.

CREATE TABLE llx_empointage_punch (
  rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity         integer DEFAULT 1 NOT NULL,
  fk_user        integer NOT NULL,
  type           varchar(16) NOT NULL,
  datep          datetime NOT NULL,
  note           varchar(255) NULL,
  source         varchar(16) NOT NULL,
  ip             varchar(64) NULL,
  fk_user_author integer NOT NULL,
  datec          datetime NOT NULL
) ENGINE=innodb;
