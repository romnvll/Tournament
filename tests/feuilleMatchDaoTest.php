<?php
require __DIR__ . '/../class/databaseInformations.php';
require __DIR__ . '/../class/FeuilleMatchDao.class.php';
require __DIR__ . '/../class/FeuilleMatchClubDao.class.php';
require __DIR__ . '/../class/feuilleMatchFonctions.php';

$db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);

// Les tables temporaires sont isolées de la base réelle et supprimées à la déconnexion.
foreach ([
    'CREATE TEMPORARY TABLE Tournois (id INT PRIMARY KEY, nom VARCHAR(100), dateDebut DATE, gestionFeuillesMatch TINYINT)',
    'CREATE TEMPORARY TABLE Clubs (id INT PRIMARY KEY, nom VARCHAR(100))',
    'CREATE TEMPORARY TABLE Categorie (id_categorie INT PRIMARY KEY, Nom_categorie VARCHAR(100))',
    "CREATE TEMPORARY TABLE Equipes (id INT PRIMARY KEY, tournoi_id INT, club_id INT, categorie INT, nom VARCHAR(100) NOT NULL DEFAULT 'Équipe')",
    'CREATE TEMPORARY TABLE FeuillesMatch (id INT AUTO_INCREMENT PRIMARY KEY, tournoi_id INT, club_id INT, categorie_id INT, contenu LONGTEXT, revision INT NOT NULL DEFAULT 0, modifie_le DATETIME, UNIQUE KEY (tournoi_id, club_id, categorie_id))',
    'CREATE TEMPORARY TABLE AccesFeuilleMatch (id INT AUTO_INCREMENT PRIMARY KEY, feuille_id INT, nom VARCHAR(120), email VARCHAR(254), token_hash CHAR(64), envoye_le DATETIME)',
    "INSERT INTO Tournois VALUES (1, 'Tournoi', '2026-01-01', 1), (2, 'Autre', '2026-01-01', 1)",
    "INSERT INTO Clubs VALUES (1, 'Club')",
    "INSERT INTO Categorie VALUES (1, 'MiniConfirmés'), (2, 'MiniDebutants')",
    'INSERT INTO Equipes (id, tournoi_id, club_id, categorie) VALUES (1, 1, 1, 1), (2, 1, 1, 1), (3, 1, 1, 2), (4, 1, 2, 1), (5, 2, 1, 1)',
] as $sql) {
    $db->exec($sql);
}
function verifierDao(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$dao = new FeuilleMatchDao($db);
verifierDao($dao->compterEquipes(1, 1, 1) === 2, 'Nombre limité au tournoi, au club et à la catégorie');
verifierDao($dao->compterEquipes(1, 1, 2) === 1 && $dao->compterEquipes(2, 2, 1) === 0, 'Isolation des équipes');
$dao->ajouterCoach(1, 1, 1, 'Un', 'un@example.test');
$dao->ajouterCoach(1, 1, 1, 'Deux', 'deux@example.test');
$feuilles = $dao->feuilles(1);
$coachs = $dao->accesTournoi(1);
verifierDao(count($feuilles) === 1 && count($coachs) === 2, 'Feuille partagée entre les coachs');
verifierDao($dao->coach(2, (int) $coachs[0]['id']) === null && $dao->feuille(2, (int) $feuilles[0]['id']) === null, 'Isolation des tournois');
$hash1 = hash('sha256', 'token1');
$hash2 = hash('sha256', 'token2');
$dao->definirToken(1, (int) $coachs[0]['id'], $hash1);
$dao->definirToken(1, (int) $coachs[1]['id'], $hash2);
verifierDao($dao->feuilleParToken($hash1) !== null, 'Accès par lien');
verifierDao($dao->enregistrer($hash1, 0, ['responsable' => 'Premier', 'signature' => 'signature-test']), 'Enregistrement initial');
$sauvegarde = json_decode($dao->feuilleParToken($hash2)['contenu'], true, 512, JSON_THROW_ON_ERROR);
verifierDao($sauvegarde['signature'] === 'signature-test', 'Signature persistante et partagée');
verifierDao(!$dao->enregistrer($hash2, 0, ['responsable' => 'Ancien']), 'Protection contre les modifications concurrentes');
verifierDao($dao->enregistrer($hash2, 1, ['responsable' => 'Second']), 'Enregistrement de la version courante');
$dao->definirToken(1, (int) $coachs[0]['id'], null);
verifierDao($dao->feuilleParToken($hash1) === null && $dao->feuilleParToken($hash2) !== null, 'Révocation individuelle');
$dao->activer(1, false);
verifierDao($dao->feuilleParToken($hash2) === null && !$dao->enregistrer($hash2, 2, []), 'Suspension des accès');
$dao->activer(1, true);
verifierDao($dao->feuilleParToken($hash2) !== null, 'Réactivation des accès');
$dao->supprimerCoach(2, (int) $coachs[1]['id']);
verifierDao($dao->feuilleParToken($hash2) !== null, 'Suppression limitée au tournoi');
$dao->supprimerCoach(1, (int) $coachs[1]['id']);
verifierDao($dao->feuilleParToken($hash2) === null && count($dao->feuilles(1)) === 1, 'Suppression du coach sans supprimer la feuille');
try {
    $dao->ajouterCoach(2, 2, 1, 'Test', 'test@example.test');
    throw new RuntimeException('Couple club/catégorie invalide accepté.');
} catch (InvalidArgumentException $attendu) {
}

$dao->definirToken(1, (int) $coachs[0]['id'], $hash1);
$db->exec("UPDATE FeuillesMatch SET contenu = '{\"responsable\":\"Ancien\"}'");
$migration = file_get_contents(__DIR__ . '/../migration_feuilles_match_club.sql');
$migration = preg_replace('/^\s*FOREIGN KEY.*$/m', '', $migration);
$migration = str_replace("UNIQUE KEY feuille_club_unique (tournoi_id, club_id),", "UNIQUE KEY feuille_club_unique (tournoi_id, club_id)", $migration);
$migration = str_replace("UNIQUE KEY ancien_acces_unique (ancien_acces_id),", "UNIQUE KEY ancien_acces_unique (ancien_acces_id)", $migration);
$migration = str_replace('CREATE TABLE IF NOT EXISTS ', 'CREATE TEMPORARY TABLE IF NOT EXISTS ', $migration);
foreach (explode(';', $migration) as $instruction) {
    if (trim($instruction) !== '') {
        $db->exec($instruction);
    }
}
verifierDao($dao->feuilleParToken($hash1) === null, 'Ancien lien révoqué à la migration');
verifierDao(json_decode($dao->feuilles(1)[0]['contenu'], true)['responsable'] === 'Ancien', 'Ancienne feuille conservée');
$clubDao = new FeuilleMatchClubDao($db);
$feuillesClub = $clubDao->feuilles(1);
$coachsClub = $clubDao->accesTournoi(1);
verifierDao(count($feuillesClub) === 1 && count($coachsClub) === 1 && !$coachsClub[0]['actif'], 'Coach transféré sans lien actif');
verifierDao(count($clubDao->equipes(1, 1)) === 3, 'Toutes les catégories du club et seulement ce tournoi');
$clubDao->ajouterCoach(1, 1, 'Autre', 'autre@example.test');
$coachsClub = $clubDao->accesTournoi(1);
verifierDao(count($clubDao->feuilles(1)) === 1 && count($coachsClub) === 2, 'Une feuille commune pour le club');
$clubDao->definirToken(1, (int) $coachsClub[0]['id'], $hash1);
$clubDao->definirToken(1, (int) $coachsClub[1]['id'], $hash2);
$postClub = ['equipes_json' => json_encode([
    ['equipe_id' => 1, 'categorie_id' => 1, 'joueurs' => [['nom' => 'Alice']]],
    ['equipe_id' => 2, 'categorie_id' => 1, 'joueurs' => []],
    ['equipe_id' => 3, 'categorie_id' => 2, 'joueurs' => []],
])];
verifierDao($clubDao->enregistrer($hash1, 0, $postClub), 'Enregistrement feuille club');
verifierDao(!$clubDao->enregistrer($hash2, 0, $postClub), 'Protection contre modifications concurrentes');
foreach (explode(';', $migration) as $instruction) {
    if (trim($instruction) !== '') {
        $db->exec($instruction);
    }
}
verifierDao(count($clubDao->feuilles(1)) === 1 && count($clubDao->accesTournoi(1)) === 2, 'Migration rejouable sans doublons');
verifierDao($clubDao->feuilleParToken($hash1) !== null && (int) $clubDao->feuilleParToken($hash1)['revision'] === 1, 'Migration rejouée sans effacer les nouveaux liens ou compositions');
$db->exec('UPDATE Equipes SET categorie = 2 WHERE id = 1');
try {
    $clubDao->enregistrer($hash2, 1, $postClub);
    throw new RuntimeException('Catégorie périmée acceptée.');
} catch (InvalidArgumentException $attendu) {
}
$contenuClub = json_decode($clubDao->feuilleParToken($hash2)['contenu'], true);
$courantes = equipesActuellesFeuilleClub($contenuClub, $clubDao->equipes(1, 1));
verifierDao($courantes[0]['niveau'] === 'Débutants' && $courantes[0]['joueurs'] === [], 'Nouvelle catégorie et composition vierge');
verifierDao(equipesArchiveesFeuilleClub($contenuClub, $clubDao->equipes(1, 1))[0]['joueurs'][0]['nom'] === 'Alice', 'Ancienne composition préservée');
$clubDao->definirToken(1, (int) $coachsClub[0]['id'], null);
verifierDao($clubDao->feuilleParToken($hash1) === null && $clubDao->feuilleParToken($hash2) !== null, 'Révocation du lien club individuelle');
$dao->activer(1, false);
verifierDao($clubDao->feuilleParToken($hash2) === null && !$clubDao->enregistrer($hash2, 1, $postClub), 'Désactivation suspend les liens club');
echo "Tests DAO feuille de match réussis.\n";
