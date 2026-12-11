-- Sous-traitance au niveau de la session (BPF) :
--  propre               : action réalisée par l'organisme pour ses clients
--  soustraitance_recue  : réalisée pour le compte d'un autre organisme de
--                         formation (fk_soc_donneur_ordre) -> cadre G
--  soustraitance_donnee : confiée à un sous-traitant (fk_soc_soustraitant)
--                         -> cadres F-2, E (externes) et D (achats)
ALTER TABLE llx_formation_session ADD COLUMN bpf_activite VARCHAR(24) DEFAULT 'propre' NOT NULL;
ALTER TABLE llx_formation_session ADD COLUMN fk_soc_donneur_ordre INTEGER DEFAULT NULL;
ALTER TABLE llx_formation_session ADD COLUMN fk_soc_soustraitant INTEGER DEFAULT NULL;
ALTER TABLE llx_formation_session ADD COLUMN montant_soustraitance_ht DOUBLE(24,8) DEFAULT NULL;
