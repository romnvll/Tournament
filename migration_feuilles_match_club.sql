-- À exécuter après migration_feuilles_match.sql.
-- Les anciennes feuilles restent disponibles en archive pour l'organisateur.
CREATE TABLE IF NOT EXISTS FeuillesMatchClub (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tournoi_id INT NOT NULL,
    club_id INT NOT NULL,
    contenu LONGTEXT NOT NULL,
    revision INT NOT NULL DEFAULT 0,
    modifie_le DATETIME DEFAULT NULL,
    UNIQUE KEY feuille_club_unique (tournoi_id, club_id),
    FOREIGN KEY (tournoi_id) REFERENCES Tournois(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES Clubs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS AccesFeuilleMatchClub (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    feuille_id INT NOT NULL,
    nom VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    ancien_acces_id INT DEFAULT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    envoye_le DATETIME DEFAULT NULL,
    UNIQUE KEY acces_club_token (token_hash),
    UNIQUE KEY ancien_acces_unique (ancien_acces_id),
    FOREIGN KEY (feuille_id) REFERENCES FeuillesMatchClub(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

START TRANSACTION;
INSERT INTO FeuillesMatchClub (tournoi_id, club_id, contenu)
SELECT DISTINCT tournoi_id, club_id, '{}' FROM FeuillesMatch
ON DUPLICATE KEY UPDATE contenu = FeuillesMatchClub.contenu;
INSERT INTO AccesFeuilleMatchClub (feuille_id, nom, email, ancien_acces_id)
SELECT fc.id, a.nom, a.email, a.id
FROM AccesFeuilleMatch a
JOIN FeuillesMatch f ON f.id = a.feuille_id
JOIN FeuillesMatchClub fc ON fc.tournoi_id = f.tournoi_id AND fc.club_id = f.club_id
ON DUPLICATE KEY UPDATE ancien_acces_id = VALUES(ancien_acces_id);
UPDATE AccesFeuilleMatch SET token_hash = NULL, envoye_le = NULL;
COMMIT;
