-- Copyright (C) 2026 E-dem SRL <support@e-dem.com>
-- GPL v3 or later.
--
-- Corrections by a manager, append-only. add: fk_punch_new is a forgotten
-- punch; cancel: fk_punch_old no longer counts; replace: fk_punch_old is
-- replaced by fk_punch_new. A punch is corrected at most once (unique key).

CREATE TABLE llx_empointage_correction (
  rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity         integer DEFAULT 1 NOT NULL,
  fk_user        integer NOT NULL,
  action         varchar(16) NOT NULL,
  fk_punch_old   integer NULL,
  fk_punch_new   integer NULL,
  reason         text NOT NULL,
  fk_user_author integer NOT NULL,
  datec          datetime NOT NULL
) ENGINE=innodb;
