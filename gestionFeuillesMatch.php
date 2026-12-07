<?php
require 'security.php';
require_once 'vendor/autoload.php';
require_once 'class/tournoiDao.class.php';
require_once 'class/FeuilleMatchDao.class.php';
require_once 'class/FeuilleMatchClubDao.class.php';
require_once 'class/feuilleMatchFonctions.php';

if (empty($userData['id']) || empty($userData['exp']) || $userData['exp'] <= time()) {
    http_response_code(403);
    exit('Accès refusé.');
}
session_start();
header('Cache-Control: no-store');
$tournoiId = filter_var($_POST['idTournoi'] ?? $_GET['idTournoi'] ?? null, FILTER_VALIDATE_INT);
$tournoiDao = new tournoiDao();
if (!$tournoiId || ($userData['role'] !== 'admin' && $tournoiDao->droitTournoiClub($tournoiId, (int) $userData['id']) === null)) {
    http_response_code(403);
    exit('Accès refusé.');
}
$tournoi = $tournoiDao->getTournoiById($tournoiId);
if (!$tournoi) {
    http_response_code(404);
    exit('Tournoi introuvable.');
}
$dao = new FeuilleMatchClubDao();
if (empty($_SESSION['feuille_admin_csrf'])) {
    $_SESSION['feuille_admin_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['feuille_admin_csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Requête invalide.');
    }
    $action = $_POST['action'] ?? '';
    $message = 'ok';
    try {
        if ($action === 'option') {
            if (!in_array($_POST['actif'] ?? '', ['0', '1'], true)) {
                throw new InvalidArgumentException('Option invalide.');
            }
            (new FeuilleMatchDao())->activer($tournoiId, $_POST['actif'] === '1');
            header('Location: modifierTournoi.php?idTournoi=' . $tournoiId);
            exit;
        }
        if (empty($tournoi['gestionFeuillesMatch'])) {
            throw new InvalidArgumentException('La gestion des feuilles est désactivée.');
        }
        if ($action === 'ajouter') {
            $nom = trim((string) ($_POST['nom'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $club = filter_var($_POST['club'] ?? null, FILTER_VALIDATE_INT);
            if (!$club || $nom === '' || mb_strlen($nom) > 120 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Veuillez renseigner un nom, une adresse email et un club valides.');
            }
            $dao->ajouterCoach($tournoiId, $club, $nom, $email);
        } elseif (in_array($action, ['revoquer', 'envoyer', 'supprimer'], true)) {
            $id = filter_var($_POST['coach'] ?? null, FILTER_VALIDATE_INT);
            $coach = $id ? $dao->coach($tournoiId, $id) : null;
            if (!$coach) {
                throw new InvalidArgumentException('Coach introuvable.');
            }
            if ($action === 'supprimer') {
                $dao->supprimerCoach($tournoiId, $id);
            } elseif ($action === 'revoquer') {
                $dao->definirToken($tournoiId, $id, null);
            } else {
                $base = urlAccesFeuille($_SERVER);
                $token = bin2hex(random_bytes(32));
                $lien = $base . '#' . $token;
                require 'config.php';
                $mail->setFrom('romain@brackito.net', 'BRACKITO');
                $mail->addAddress($coach['email'], $coach['nom']);
                $mail->CharSet = 'UTF-8';
                $mail->Subject = 'Feuille de match - ' . $coach['tournoi'];
                $mail->isHTML(false);
                $mail->Body = "Bonjour {$coach['nom']},\n\nComplétez la feuille de toutes les équipes de {$coach['club']} pour le tournoi {$coach['tournoi']} :\n{$lien}\n\nCe lien personnel reste valide jusqu'à sa révocation. Ne le partagez pas.";
                $mail->send();
                $dao->definirToken($tournoiId, $id, hash('sha256', $token));
                $message = 'envoye';
            }
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    } catch (InvalidArgumentException $e) {
        $_SESSION['feuille_admin_erreur'] = $e->getMessage();
        $message = 'erreur';
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('Envoi feuille de match impossible : ' . $e->getMessage());
        $_SESSION['feuille_admin_erreur'] = "L'email n'a pas pu être envoyé. Vérifiez la configuration de messagerie.";
        $message = 'erreur';
    }
    header('Location: gestionFeuillesMatch.php?idTournoi=' . $tournoiId . '&status=' . $message);
    exit;
}

if (empty($tournoi['gestionFeuillesMatch'])) {
    http_response_code(403);
    exit('La gestion des feuilles est désactivée.');
}
$erreur = $_SESSION['feuille_admin_erreur'] ?? null;
unset($_SESSION['feuille_admin_erreur']);
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader('templates'));
echo $twig->render('gestionFeuillesMatch.twig', [
    'tournoi' => $tournoi,
    'choix' => $dao->choix($tournoiId),
    'feuilles' => $dao->feuilles($tournoiId),
    'anciennesFeuilles' => (new FeuilleMatchDao())->feuilles($tournoiId),
    'coachs' => $dao->accesTournoi($tournoiId),
    'csrf' => $_SESSION['feuille_admin_csrf'],
    'erreur' => $erreur,
    'status' => $_GET['status'] ?? '',
]);
