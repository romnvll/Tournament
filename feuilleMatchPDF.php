<?php
require 'security.php';
require_once 'vendor/autoload.php';
require_once 'class/tournoiDao.class.php';
require_once 'class/FeuilleMatchDao.class.php';
require_once 'class/feuilleMatchFonctions.php';
require_once 'class/gymnaseDao.class.php';

if (empty($userData['id']) || empty($userData['exp']) || $userData['exp'] <= time()) {
    http_response_code(403);
    exit('Accès refusé.');
}
$tournoiId = filter_var($_GET['idTournoi'] ?? null, FILTER_VALIDATE_INT);
$feuilleId = filter_var($_GET['feuille'] ?? null, FILTER_VALIDATE_INT);
$tournoiDao = new tournoiDao();
if (!$tournoiId || !$feuilleId || ($userData['role'] !== 'admin' && $tournoiDao->droitTournoiClub($tournoiId, (int) $userData['id']) === null)) {
    http_response_code(403);
    exit('Accès refusé.');
}
$dao = new FeuilleMatchDao();
$feuille = $dao->feuille($tournoiId, $feuilleId);
if (!$feuille) {
    http_response_code(404);
    exit('Feuille introuvable.');
}
$contenu = json_decode($feuille['contenu'], true, 512, JSON_THROW_ON_ERROR);
$gymnaseDao = new GymnaseDAO();
$contenu = preRemplirFeuille($contenu, $tournoiDao->getTournoiById($tournoiId), $gymnaseDao->getGymnaseByTournoiId($tournoiId));
$contenu = appliquerCategorieAuxEquipes($contenu, $feuille['categorie']);
$twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader('templates'));
$html = $twig->render('feuilleMatchPDF.twig', [
    'feuille' => $feuille,
    'categorie' => libelleCategorieFeuille($feuille['categorie']),
    'categorieMini' => estCategorieMiniHand($feuille['categorie']),
    'niveauMini' => niveauAfficheMiniHand($feuille['categorie']),
    'contenu' => $contenu,
]);

header('Cache-Control: no-store');
$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->SetCreator('Brackito');
$pdf->SetTitle('Feuille de match');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(10, 10, 10);
$pdf->SetAutoPageBreak(true, 10);
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 9);
$pdf->writeHTML($html, true, false, true, false, '');
$pdf->Output('feuille_match_' . $feuilleId . '.pdf', 'I');
