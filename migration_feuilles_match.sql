-- À exécuter une seule fois sur une base existante.
ALTER TABLE Tournois ADD COLUMN gestionFeuillesMatch TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE FeuillesMatch (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tournoi_id INT NOT NULL,
    club_id INT NOT NULL,
    categorie_id INT NOT NULL,
    contenu LONGTEXT NOT NULL,
    revision INT NOT NULL DEFAULT 0,
    modifie_le DATETIME DEFAULT NULL,
    UNIQUE KEY feuille_unique (tournoi_id, club_id, categorie_id),
    FOREIGN KEY (tournoi_id) REFERENCES Tournois(id) ON DELETE CASCADE,
    FOREIGN KEY (club_id) REFERENCES Clubs(id) ON DELETE CASCADE,
    FOREIGN KEY (categorie_id) REFERENCES Categorie(id_categorie) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE AccesFeuilleMatch (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    feuille_id INT NOT NULL,
    nom VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    envoye_le DATETIME DEFAULT NULL,
    UNIQUE KEY acces_token (token_hash),
    FOREIGN KEY (feuille_id) REFERENCES FeuillesMatch(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
