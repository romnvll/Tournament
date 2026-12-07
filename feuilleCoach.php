<?php
require_once 'vendor/autoload.php';
require_once 'class/FeuilleMatchClubDao.class.php';
require_once 'class/feuilleMatchFonctions.php';
require_once 'class/tournoiDao.class.php';
require_once 'class/gymnaseDao.class.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
session_name('feuille_coach');
session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
session_start();
$dao = new FeuilleMatchClubDao();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['token'])) {
    $token = $_POST['token'];
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
        http_response_code(403);
        exit('Lien invalide ou révoqué.');
    }
    $hash = hash('sha256', $token);
    if (!$dao->feuilleParToken($hash)) {
        http_response_code(403);
        exit('Lien invalide ou révoqué.');
    }
    session_regenerate_id(true);
    $_SESSION['hash'] = $hash;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    header('Location: feuilleCoach.php', true, 303);
    exit;
}

$hash = $_SESSION['hash'] ?? '';
$feuille = $hash ? $dao->feuilleParToken($hash) : null;
if (!$feuille) {
    if ($hash) {
        unset($_SESSION['hash']);
    }
    http_response_code(403);
    exit('Lien invalide ou révoqué. Utilisez le lien reçu par email.');
}

$contenu = json_decode($feuille['contenu'], true, 512, JSON_THROW_ON_ERROR);
$tournoiDao = new tournoiDao();
$gymnaseDao = new GymnaseDAO();
$contenu = preRemplirFeuille(
    $contenu,
    $tournoiDao->getTournoiById((int) $feuille['tournoi_id']),
    $gymnaseDao->getGymnaseByTournoiId((int) $feuille['tournoi_id'])
);
$equipes = $dao->equipes((int) $feuille['tournoi_id'], (int) $feuille['club_id']);
$contenu['equipes'] = equipesActuellesFeuilleClub($contenu, $equipes);
$erreur = null;
$revisionFormulaire = $feuille['revision'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Requête invalide.');
    }
    try {
        if (($_POST['formulaire_complet'] ?? '') !== '1') {
            throw new InvalidArgumentException('Le formulaire est incomplet. Vos modifications ne sont pas enregistrées ; contactez l’organisateur.');
        }
        $revision = filter_var($_POST['revision'] ?? null, FILTER_VALIDATE_INT);
        if ($revision === false || $revision < 0) {
            throw new InvalidArgumentException('Version invalide.');
        }
        $revisionFormulaire = $revision;
        if (!$dao->enregistrer($hash, $revision, $_POST)) {
            $erreur = 'La feuille a été modifiée par un autre coach ou votre accès a été révoqué. Copiez vos modifications avant de recharger la page.';
            http_response_code(409);
        } else {
            header('Location: feuilleCoach.php?enregistre=1', true, 303);
            exit;
        }
    } catch (InvalidArgumentException $e) {
        $erreur = $e->getMessage();
        http_response_code(400);
    }
    if ($erreur !== null) {
        foreach (['lieu', 'organisateur', 'numero_club', 'responsable', 'signature'] as $champ) {
            if (is_string($_POST[$champ] ?? null)) {
                $contenu[$champ] = $_POST[$champ];
            }
        }
        if (is_string($_POST['equipes_json'] ?? null) && strlen($_POST['equipes_json']) <= 4194304) {
            $saisies = json_decode($_POST['equipes_json'], true);
            if (is_array($saisies)) {
                $restaurees = [];
                foreach ($saisies as $saisie) {
                    if (!is_array($saisie) || !is_string($saisie['nom_equipe'] ?? null) || !is_string($saisie['nom_categorie'] ?? null) ||
                        !is_array($saisie['joueurs'] ?? null)) {
                        continue;
                    }
                    $saisie['nom'] = $saisie['nom_equipe'];
                    $saisie['categorie'] = $saisie['nom_categorie'];
                    $saisie['categorie_mini'] = estCategorieMiniHand($saisie['categorie']);
                    $saisie['categorie_libelle'] = libelleCategorieFeuille($saisie['categorie']);
                    if ($saisie['categorie_mini']) {
                        $saisie['niveau'] = niveauAfficheMiniHand($saisie['categorie']);
                    }
                    $saisie['joueurs'] = array_values($saisie['joueurs']);
                    $restaurees[] = $saisie;
                }
                $contenu['equipes'] = $restaurees;
            }
        }
    }
}

$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader('templates'));
echo $twig->render('feuilleCoach.twig', [
    'feuille' => $feuille,
    'contenu' => $contenu,
    'csrf' => $_SESSION['csrf'],
    'revision' => $revisionFormulaire,
    'erreur' => $erreur,
    'enregistre' => isset($_GET['enregistre']),
]);
