-- Signature manuscrite du participant (dessinée sur smartphone ou sur
-- l'appareil du formateur) : image PNG en base64, empreinte SHA-256 de
-- l'image et navigateur utilisé, en complément de l'horodatage serveur
-- et de l'adresse IP déjà enregistrés. NULL pour un émargement coché
-- par le formateur sans signature, ou déduit des journaux Moodle.
ALTER TABLE llx_formation_emargement ADD COLUMN signature_png MEDIUMTEXT DEFAULT NULL;
ALTER TABLE llx_formation_emargement ADD COLUMN signature_sha256 VARCHAR(64) DEFAULT NULL;
ALTER TABLE llx_formation_emargement ADD COLUMN user_agent VARCHAR(255) DEFAULT NULL;
