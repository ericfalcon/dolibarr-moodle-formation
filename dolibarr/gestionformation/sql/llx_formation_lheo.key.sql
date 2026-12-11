ALTER TABLE llx_formation_lheo ADD UNIQUE INDEX uk_formation_lheo_fiche (entity, fiche_id);
ALTER TABLE llx_formation_lheo ADD INDEX idx_formation_lheo_formation (fk_formation);
