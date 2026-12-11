-- Trace si l'attestation d'entrée/de fin a déjà été envoyée
-- automatiquement pour cette inscription, pour ne jamais la renvoyer
-- deux fois. N'empêche jamais la génération manuelle à la demande
-- (boutons sur la fiche session), qui reste toujours disponible.
ALTER TABLE llx_formation_inscription ADD COLUMN attestation_entree_envoyee INTEGER DEFAULT 0;
ALTER TABLE llx_formation_inscription ADD COLUMN attestation_fin_envoyee INTEGER DEFAULT 0;
