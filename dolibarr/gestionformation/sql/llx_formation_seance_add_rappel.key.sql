-- Trace si le rappel automatique a déjà été envoyé pour cette séance,
-- pour ne jamais renvoyer deux fois le même rappel.
ALTER TABLE llx_formation_seance ADD COLUMN rappel_envoye INTEGER DEFAULT 0;
