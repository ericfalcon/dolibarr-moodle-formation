-- Signature du formateur pour la séance (attestation de la feuille
-- d'émargement) : image PNG en base64, empreinte SHA-256, horodatage
-- serveur et utilisateur Dolibarr qui a signé.
ALTER TABLE llx_formation_seance ADD COLUMN formateur_signature_png MEDIUMTEXT DEFAULT NULL;
ALTER TABLE llx_formation_seance ADD COLUMN formateur_signature_sha256 VARCHAR(64) DEFAULT NULL;
ALTER TABLE llx_formation_seance ADD COLUMN formateur_signature_date DATETIME DEFAULT NULL;
ALTER TABLE llx_formation_seance ADD COLUMN fk_user_signature_formateur INTEGER DEFAULT NULL;
