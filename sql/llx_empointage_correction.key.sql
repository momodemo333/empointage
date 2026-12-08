-- Copyright (C) 2026 E-dem SRL <support@e-dem.com>
-- GPL v3 or later.

ALTER TABLE llx_empointage_correction ADD UNIQUE INDEX uk_empointage_correction_old (fk_punch_old);
ALTER TABLE llx_empointage_correction ADD INDEX idx_empointage_correction_user (entity, fk_user);
