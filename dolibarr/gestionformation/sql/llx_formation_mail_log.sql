-- Journal minimal des emails envoyés par le module, pour respecter un
-- plafond d'envoi par minute (limite de l'hébergeur de messagerie).
-- Partagé par tous les processus (cron, écrans) : le compteur porte
-- sur l'instance entière, comme la limite du compte SMTP. Horodatage
-- en timestamp Unix (pas de question de fuseau). Purgé au fil de l'eau.
CREATE TABLE llx_formation_mail_log (
    rowid      INTEGER AUTO_INCREMENT PRIMARY KEY,
    date_envoi INTEGER     NOT NULL,
    contexte   VARCHAR(32) DEFAULT NULL
) ENGINE=innodb;
