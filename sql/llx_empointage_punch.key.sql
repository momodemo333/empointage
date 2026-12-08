-- Copyright (C) 2026 E-dem SRL <support@e-dem.com>
-- GPL v3 or later.

ALTER TABLE llx_empointage_punch ADD INDEX idx_empointage_punch_user_date (entity, fk_user, datep);
