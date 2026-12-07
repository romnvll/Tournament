<?php

class FeuilleMatchClubDao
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

    public function choix(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT DISTINCT c.id AS club_id, c.nom AS club
            FROM Equipes e JOIN Clubs c ON c.id = e.club_id
            WHERE e.tournoi_id = ? ORDER BY c.nom');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function equipes(int $tournoiId, int $clubId, bool $verrouiller = false): array
    {
        $sql = 'SELECT e.id, e.nom, e.categorie AS categorie_id, c.Nom_categorie AS categorie
            FROM Equipes e JOIN Categorie c ON c.id_categorie = e.categorie
            WHERE e.tournoi_id = ? AND e.club_id = ? ORDER BY e.id';
        $stmt = $this->db->prepare($sql . ($verrouiller ? ' FOR UPDATE' : ''));
        $stmt->execute([$tournoiId, $clubId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function feuilles(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club FROM FeuillesMatchClub f
            JOIN Clubs c ON c.id = f.club_id WHERE f.tournoi_id = ? ORDER BY c.nom');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function accesTournoi(int $tournoiId): array
    {
        $stmt = $this->db->prepare('SELECT a.id, a.feuille_id, a.nom, a.email, a.envoye_le, a.token_hash IS NOT NULL AS actif
            FROM AccesFeuilleMatchClub a JOIN FeuillesMatchClub f ON f.id = a.feuille_id
            WHERE f.tournoi_id = ? ORDER BY a.nom');
        $stmt->execute([$tournoiId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function ajouterCoach(int $tournoiId, int $clubId, string $nom, string $email): void
    {
        $stmt = $this->db->prepare('SELECT 1 FROM Equipes WHERE tournoi_id = ? AND club_id = ? LIMIT 1');
        $stmt->execute([$tournoiId, $clubId]);
        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException('Ce club ne participe pas au tournoi.');
        }
        $stmt = $this->db->prepare("INSERT INTO FeuillesMatchClub (tournoi_id, club_id, contenu)
            VALUES (?, ?, '{}') ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)");
        $stmt->execute([$tournoiId, $clubId]);
        $stmt = $this->db->prepare('INSERT INTO AccesFeuilleMatchClub (feuille_id, nom, email) VALUES (?, ?, ?)');
        $stmt->execute([(int) $this->db->lastInsertId(), $nom, $email]);
    }

    public function coach(int $tournoiId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT a.*, f.club_id, c.nom AS club, t.nom AS tournoi
            FROM AccesFeuilleMatchClub a JOIN FeuillesMatchClub f ON f.id = a.feuille_id
            JOIN Clubs c ON c.id = f.club_id JOIN Tournois t ON t.id = f.tournoi_id
            WHERE a.id = ? AND f.tournoi_id = ? AND t.gestionFeuillesMatch = 1');
        $stmt->execute([$id, $tournoiId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function definirToken(int $tournoiId, int $id, ?string $hash): void
    {
        $stmt = $this->db->prepare('UPDATE AccesFeuilleMatchClub a JOIN FeuillesMatchClub f ON f.id = a.feuille_id
            SET a.token_hash = ?, a.envoye_le = CASE WHEN ? IS NULL THEN NULL ELSE NOW() END
            WHERE a.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$hash, $hash, $id, $tournoiId]);
    }

    public function supprimerCoach(int $tournoiId, int $id): void
    {
        $stmt = $this->db->prepare('DELETE a FROM AccesFeuilleMatchClub a JOIN FeuillesMatchClub f ON f.id = a.feuille_id
            WHERE a.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$id, $tournoiId]);
    }

    public function feuille(int $tournoiId, int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club, t.nom AS tournoi, t.dateDebut
            FROM FeuillesMatchClub f JOIN Clubs c ON c.id = f.club_id JOIN Tournois t ON t.id = f.tournoi_id
            WHERE f.id = ? AND f.tournoi_id = ?');
        $stmt->execute([$id, $tournoiId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function feuilleParToken(string $hash): ?array
    {
        $stmt = $this->db->prepare('SELECT f.*, c.nom AS club, t.nom AS tournoi, t.dateDebut
            FROM AccesFeuilleMatchClub a JOIN FeuillesMatchClub f ON f.id = a.feuille_id
            JOIN Clubs c ON c.id = f.club_id JOIN Tournois t ON t.id = f.tournoi_id
            WHERE a.token_hash = ? AND t.gestionFeuillesMatch = 1');
        $stmt->execute([$hash]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function enregistrer(string $hash, int $revision, array $post): bool
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT f.* FROM AccesFeuilleMatchClub a
                JOIN FeuillesMatchClub f ON f.id = a.feuille_id JOIN Tournois t ON t.id = f.tournoi_id
                WHERE a.token_hash = ? AND t.gestionFeuillesMatch = 1 FOR UPDATE');
            $stmt->execute([$hash]);
            $feuille = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$feuille || (int) $feuille['revision'] !== $revision) {
                $this->db->rollBack();
                return false;
            }
            $equipes = $this->equipes((int) $feuille['tournoi_id'], (int) $feuille['club_id'], true);
            $ancien = json_decode($feuille['contenu'], true, 512, JSON_THROW_ON_ERROR);
            $contenu = contenuFeuilleClub($post, $equipes, $ancien);
            $stmt = $this->db->prepare('UPDATE FeuillesMatchClub SET contenu = ?, revision = revision + 1, modifie_le = NOW() WHERE id = ?');
            $stmt->execute([json_encode($contenu, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $feuille['id']]);
            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
