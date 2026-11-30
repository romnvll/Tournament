<?php
/**
 * genererFeuilleResultatsPDF.php
 * ------------------------------------------------------------------
 * Génère au format PDF, EN UNE FEUILLE PAR CATÉGORIE, la "Feuille
 * Résultats des Rencontres" (modèle Comité Seine Maritime) : pour
 * chaque catégorie présente dans le tournoi, une page affiche les
 * terrains où cette catégorie joue, les rencontres planifiées, les
 * clubs participants de la catégorie, le lieu (via GymnaseDAO) et les
 * arbitres déjà enregistrés (seuls ceux ayant un nom renseigné).
 *
 * Le rendu visuel est dans templates/feuilleResultats.twig ; ce
 * fichier ne fait que charger les données, rendre le twig en HTML,
 * puis convertir ce HTML en PDF via TCPDF.
 *
 * Usage :
 *   genererFeuilleResultatsPDF.php?tournoi_id=123
 * ------------------------------------------------------------------
 */

require_once __DIR__ . '/vendor/autoload.php';    // Twig + TCPDF
require 'security.php';
require 'class/tournoiDao.class.php';
require 'class/terrainDao.class.php';
require 'class/rencontreDao.class.php';
require 'class/arbitreDao.class.php';
require 'class/gymnaseDao.class.php';
require 'class/databaseInformations.php';         // fournit $host, $dbname, $username, $password
$tournois = new tournoiDao();
$idTournoi = isset($_GET['idTournoi']) ? (int) $_GET['idTournoi'] : 0;
session_start();

if (
    $userData['role'] !== 'admin' &&
    $tournois->droitTournoiClub($_GET['tournoi_id'], $userData['id']) === null
) {
    exit;
}

const NB_MATCHS_MAX            = 12; // nombre de lignes du modèle papier, par terrain
const NB_LIGNES_ARBITRES_VIDES = 10;  // lignes vierges laissées pour compléter sur place

$tournoiId = isset($_GET['tournoi_id']) ? (int) $_GET['tournoi_id'] : 0;
if ($tournoiId <= 0) {
    http_response_code(400);
    die('Paramètre tournoi_id manquant ou invalide.');
}

// ------------------------------------------------------------------
// 1. Récupération des données via les DAO existants
// ------------------------------------------------------------------

$tournoiDao   = new tournoiDao();
$terrainDao   = new TerrainDao();
$rencontreDao = new RencontreDAO();
$arbitreDao   = new arbitreDao();
$gymnaseDao   = new GymnaseDAO();

$tournoi = $tournoiDao->getTournoiById($tournoiId);
if (empty($tournoi)) {
    http_response_code(404);
    die('Tournoi introuvable.');
}

$pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Lieu : repris du gymnase éventuellement rattaché au tournoi (GymnaseDAO).
$lieu    = '';
$gymnase = $gymnaseDao->getGymnaseByTournoiId($tournoiId);
if ($gymnase) {
    $adresseComplete = trim(
        ($gymnase['adresse'] ?? '') . ', ' . ($gymnase['code_postal'] ?? '') . ' ' . ($gymnase['ville'] ?? ''),
        ", \t\n\r\0\x0B"
    );
    $lieu = trim(($gymnase['nom'] ?? '') . ' - ' . $adresseComplete, " -\t\n\r\0\x0B");
}

// Jeunes arbitres (communs à toutes les feuilles) : on n'affiche que ceux
// ayant un nom réellement renseigné.
$arbitresExistants = $arbitreDao->afficherArbitres($tournoiId);
$jeunesArbitres = [];
foreach ($arbitresExistants as $a) {
    $nom = trim($a['nom'] ?? '');
    if ($nom === '') {
        continue;
    }
    $jeunesArbitres[] = [
        'nom'      => $nom,
        'club_nom' => $a['club_nom'] ?? '',
    ];
}

// ------------------------------------------------------------------
// 2. Catégories du tournoi
// ------------------------------------------------------------------

$stmtCategories = $pdo->prepare("
    SELECT DISTINCT cat.id_categorie, cat.Nom_categorie
    FROM Equipes e
    JOIN Categorie cat ON e.categorie = cat.id_categorie
    WHERE e.tournoi_id = :tournoiId
    ORDER BY cat.Nom_categorie
");
$stmtCategories->bindValue(':tournoiId', $tournoiId, PDO::PARAM_INT);
$stmtCategories->execute();
$categoriesBrutes = $stmtCategories->fetchAll(PDO::FETCH_ASSOC);

// ------------------------------------------------------------------
// 3. Terrains + rencontres (récupérés une seule fois, puis filtrés par catégorie)
// ------------------------------------------------------------------

$terrainsBruts = $terrainDao->AfficherTerrains($tournoiId);
usort($terrainsBruts, fn($a, $b) => $a['terrain_id'] <=> $b['terrain_id']);

// rencontresParTerrain[terrain_id] = toutes les rencontres planifiées sur ce terrain
$rencontresParTerrain = [];
foreach ($terrainsBruts as $terrainInfo) {
    $rencontresParTerrain[$terrainInfo['terrain_id']] = $rencontreDao->afficherRencontresParTerrainEtTournoi(
        (int) $terrainInfo['terrain_id'],
        $tournoiId
    );
}

/**
 * Construit les lignes affichables à partir d'une liste de rencontres déjà
 * filtrée pour une catégorie donnée. Seules les rencontres où les deux
 * équipes sont réellement définies sont affichées (pas de ligne vide).
 */
function construireLignesTerrain(array $rencontresFiltrees, int $maxLignes): array
{
    $lignes = [];
    foreach ($rencontresFiltrees as $r) {
        $equipe1 = trim($r['equipe1_nom'] ?? '');
        $equipe2 = trim($r['equipe2_nom'] ?? '');

        if ($equipe1 === '' || $equipe2 === '') {
            continue; // rencontre sans les deux équipes définies -> pas de ligne
        }

        $score = ($r['score1'] !== null && $r['score2'] !== null)
            ? $r['score1'] . ' - ' . $r['score2']
            : '';

        $lignes[] = [
            'equipe1' => $equipe1,
            'equipe2' => $equipe2,
            'score'   => $score,
        ];

        if (count($lignes) >= $maxLignes) {
            break;
        }
    }
    return $lignes;
}

// ------------------------------------------------------------------
// 4. Construction d'une feuille par catégorie
// ------------------------------------------------------------------

$stmtClubsCategorie = $pdo->prepare("
    SELECT DISTINCT c.nom
    FROM Equipes e
    JOIN Clubs c ON e.club_id = c.id
    WHERE e.tournoi_id = :tournoiId AND e.categorie = :categorieId
    ORDER BY c.nom
");

$categories = [];
foreach ($categoriesBrutes as $cat) {
    $categorieId = (int) $cat['id_categorie'];

    $stmtClubsCategorie->bindValue(':tournoiId', $tournoiId, PDO::PARAM_INT);
    $stmtClubsCategorie->bindValue(':categorieId', $categorieId, PDO::PARAM_INT);
    $stmtClubsCategorie->execute();
    $clubsCategorie = $stmtClubsCategorie->fetchAll(PDO::FETCH_COLUMN);

    $terrainsCategorie = [];
    foreach ($terrainsBruts as $terrainInfo) {
        $rencontresTerrain = $rencontresParTerrain[$terrainInfo['terrain_id']];

        // On ne garde que les rencontres de cette catégorie sur ce terrain.
        $rencontresFiltrees = array_values(array_filter(
            $rencontresTerrain,
            fn($r) => (int) ($r['equipe1_categorie_id'] ?? 0) === $categorieId
        ));

        $lignes = construireLignesTerrain($rencontresFiltrees, NB_MATCHS_MAX);

        if (empty($lignes)) {
            continue; // aucune rencontre avec les deux équipes définies sur ce terrain pour cette catégorie
        }

        $terrainsCategorie[] = [
            'nom'    => $terrainInfo['nom'] ?: ('Terrain ' . $terrainInfo['terrain_id']),
            'lignes' => $lignes,
        ];
    }

    $categories[] = [
        'nom'               => $cat['Nom_categorie'],
        'clubsParticipants' => $clubsCategorie,
        'terrains'          => $terrainsCategorie,
    ];
}

// ------------------------------------------------------------------
// 5. Rendu Twig -> HTML
// ------------------------------------------------------------------

$loader = new \Twig\Loader\FilesystemLoader(__DIR__ . '/templates');
$twig   = new \Twig\Environment($loader);

$html = $twig->render('feuilleResultats.twig', [
    'tournoi'             => $tournoi,
    'lieu'                => $lieu,
    'categories'          => $categories,
    'jeunesArbitres'      => $jeunesArbitres,
    'lignesArbitresVides' => NB_LIGNES_ARBITRES_VIDES,
]);

// ------------------------------------------------------------------
// 6. HTML -> PDF (TCPDF)
// ------------------------------------------------------------------

$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Brackito');
$pdf->SetAuthor('Brackito');
$pdf->SetTitle('Feuille Résultats des Rencontres - ' . ($tournoi['nom'] ?? ''));
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 10);
$pdf->writeHTML($html, true, false, true, false, '');

$nomFichier = 'feuille_resultats_' . $tournoiId . '.pdf';
$pdf->Output($nomFichier, 'I'); // 'I' = affichage navigateur ; 'D' pour forcer le téléchargement