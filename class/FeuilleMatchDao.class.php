<?php

class FeuilleMatchDao
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        if ($db !== null) {
            $this->db = $db;
            return;
        }
        require __DIR__ . '/databaseInformations.php';
        $this->db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public function activer(int $tournoiId, bool $actif): void
    {
        $stmt = $this->db->prepare('UPDATE Tournois SET gestionFeuillesMatch = ? WHERE id = ?');
        $stmt->execute([(int) $actif, $tournoiId]);
    }

    public function choix(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT c.id AS club_id, c.nom AS club, cat.id_categorie, cat.Nom_categorie AS categorie
            FROM Equipes e JOIN Clubs c ON c.id = e.club_id JOIN Categorie cat ON cat.id_categorie = e.categorie
            WHERE e.tournoi_id = ? ORDER BY c.nom, cat.Nom_categorie');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function compterEquipes(int $tournoiId, int $clubId, int $categorieId): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM Equipes WHERE tournoi_id = ? AND club_id = ? AND categorie = ?');
        $stmt->execute([$tournoiId, $clubId, $categorieId]);
        return (int) $stmt->fetchColumn();
    }

    public function feuilles(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club, cat.Nom_categorie AS categorie
            FROM FeuillesMatch f JOIN Clubs c ON c.id = f.club_id JOIN Categorie cat ON cat.id_categorie = f.categorie_id
            WHERE f.tournoi_id = ? ORDER BY c.nom, cat.Nom_categorie');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function accesTournoi(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT a.id, a.feuille_id, a.nom, a.email, a.envoye_le, a.token_hash IS NOT NULL AS actif
            FROM AccesFeuilleMatch a JOIN FeuillesMatch f ON f.id = a.feuille_id WHERE f.tournoi_id = ? ORDER BY a.nom');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ajouterCoach(int $tournoiId, int $clubId, int $categorieId, string $nom, string $email): void
    {
        $stmt = $this->db->prepare('SELECT 1 FROM Equipes WHERE tournoi_id = ? AND club_id = ? AND categorie = ? LIMIT 1');
        $stmt->execute([$tournoiId, $clubId, $categorieId]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('Ce club et cette catégorie ne participent pas au tournoi.');
        }
        $stmt = $this->db->prepare("INSERT INTO FeuillesMatch (tournoi_id, club_id, categorie_id, contenu)
            VALUES (?, ?, ?, '{}') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
        $stmt->execute([$tournoiId, $clubId, $categorieId]);
        $stmt = $this->db->prepare('INSERT INTO AccesFeuilleMatch (feuille_id, nom, email) VALUES (?, ?, ?)');
        $stmt->execute([(int) $this->db->lastInsertId(), $nom, $email]);
    }

    public function coach(int $tournoiId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT a.*, f.club_id, f.categorie_id, c.nom AS club, cat.Nom_categorie AS categorie, t.nom AS tournoi
            FROM AccesFeuilleMatch a JOIN FeuillesMatch f ON f.id = a.feuille_id
            JOIN Clubs c ON c.id = f.club_id JOIN Categorie cat ON cat.id_categorie = f.categorie_id
            JOIN Tournois t ON t.id = f.tournoi_id WHERE a.id = ? AND f.tournoi_id = ? AND t.gestionFeuillesMatch = 1');
        $stmt->execute([$id, $tournoiId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function definirToken(int $tournoiId, int $id, ?string $hash): void
    {
        $stmt = $this->db->prepare('UPDATE AccesFeuilleMatch a JOIN FeuillesMatch f ON f.id = a.feuille_id
            SET a.token_hash = ?, a.envoye_le = CASE WHEN ? IS NULL THEN NULL ELSE NOW() END
            WHERE a.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$hash, $hash, $id, $tournoiId]);
    }

    public function supprimerCoach(int $tournoiId, int $id): void
    {
        $stmt = $this->db->prepare('DELETE a FROM AccesFeuilleMatch a JOIN FeuillesMatch f ON f.id = a.feuille_id
            WHERE a.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$id, $tournoiId]);
    }

    public function feuille(int $tournoiId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club, cat.Nom_categorie AS categorie, t.nom AS tournoi, t.dateDebut, t.gestionFeuillesMatch
            FROM FeuillesMatch f JOIN Clubs c ON c.id = f.club_id JOIN Categorie cat ON cat.id_categorie = f.categorie_id
            JOIN Tournois t ON t.id = f.tournoi_id WHERE f.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$id, $tournoiId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function feuilleParToken(string $hash): ?array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club, cat.Nom_categorie AS categorie, t.nom AS tournoi, t.dateDebut
            FROM AccesFeuilleMatch a JOIN FeuillesMatch f ON f.id = a.feuille_id
            JOIN Clubs c ON c.id = f.club_id JOIN Categorie cat ON cat.id_categorie = f.categorie_id
            JOIN Tournois t ON t.id = f.tournoi_id WHERE a.token_hash = ? AND t.gestionFeuillesMatch = 1');
        $stmt->execute([$hash]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function enregistrer(string $hash, int $revision, array $contenu): bool
    {
        $stmt = $this->db->prepare('UPDATE FeuillesMatch f JOIN AccesFeuilleMatch a ON a.feuille_id = f.id
            JOIN Tournois t ON t.id = f.tournoi_id SET f.contenu = ?, f.revision = f.revision + 1, f.modifie_le = NOW()
            WHERE a.token_hash = ? AND t.gestionFeuillesMatch = 1 AND f.revision = ?');
        $stmt->execute([json_encode($contenu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $hash, $revision]);
        return $stmt->rowCount() === 1;
    }
}
