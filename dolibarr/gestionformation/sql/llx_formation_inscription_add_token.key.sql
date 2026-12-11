-- Token unique par inscription, pour l'émargement self-service (lien
-- personnel, pas de compte à créer côté participant). Long et aléatoire,
-- jamais deviné, mais reste un secret partagé par lien — pas un
-- mécanisme d'authentification fort, adapté à un usage ponctuel type
-- émargement de séance, pas à un accès de longue durée.
ALTER TABLE llx_formation_inscription ADD COLUMN token VARCHAR(64) DEFAULT NULL;
ALTER TABLE llx_formation_inscription ADD UNIQUE INDEX uk_formationinscription_token (token);
