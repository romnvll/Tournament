<?php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../class/feuilleMatchFonctions.php';

function verifier(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function traduireTest(string $valeur): string
{
    return $valeur;
}

verifier(libelleCategorieFeuille('mini-9') === 'MINI-HAND', 'Catégorie mini');
verifier(libelleCategorieFeuille('MiniDebutants') === 'MINI-HAND', 'Catégorie MiniDebutants');
verifier(libelleCategorieFeuille('MiniConfirmés') === 'MINI-HAND', 'Catégorie MiniConfirmés');
verifier(libelleCategorieFeuille('MiniDebrouillards') === 'MINI-HAND', 'Catégorie MiniDebrouillards');
verifier(libelleCategorieFeuille(' -11 ') === ' -11 ', 'Autre catégorie');
foreach ([
    'MiniDebutants' => 'Débutants',
    'mini-débutant' => 'Débutants',
    'MiniConfirmés' => 'Confirmés',
    'MINI-CONFIRMES' => 'Confirmés',
    'Mini-Hand Confirmés' => 'Confirmés',
    'MiniDebrouillards' => '',
    'mini-9' => '',
    '-11 Débutants' => '',
    'Mini-Débutants et Confirmés' => '',
] as $categorie => $niveau) {
    verifier(niveauCategorieFeuille($categorie) === $niveau, 'Niveau de ' . $categorie);
}
$anciensNiveaux = ['equipes' => [
    ['niveau' => '', 'joueurs' => []],
    ['niveau' => 'Confirmés', 'joueurs' => []],
    ['niveau' => '', 'niveau_initialise' => true, 'joueurs' => []],
]];
$niveaux = appliquerCategorieAuxEquipes($anciensNiveaux, 'MiniDebutants');
foreach ($niveaux['equipes'] as $equipe) {
    verifier($equipe['niveau'] === 'Débutants', 'Catégorie prioritaire sur les anciens choix');
}
$debrouillards = appliquerCategorieAuxEquipes($anciensNiveaux, 'MiniDebrouillards');
verifier($debrouillards['equipes'][0]['niveau'] === 'MiniDebrouillards', 'Catégorie sans niveau connu affichée telle quelle');
verifier(appliquerCategorieAuxEquipes($anciensNiveaux, '-11') === $anciensNiveaux, 'Autres catégories inchangées');
$saisie = ['responsable' => 'Coach', 'signature' => 'signature-existante', 'equipes' => [
    ['niveau' => 'Débutants', 'joueurs' => [['nom' => 'Joueur']]],
]];
$complete = completerEquipesFeuille($saisie, 3);
verifier(count($complete['equipes']) === 3 && $complete['equipes'][0] === $saisie['equipes'][0], 'Ajout des équipes engagées sans perte des joueurs');
verifier($complete['signature'] === 'signature-existante' && $complete['responsable'] === 'Coach', 'Conservation des autres données');
verifier(completerEquipesFeuille($complete, 2) === $complete && completerEquipesFeuille($complete, 3) === $complete, 'Pas de suppression ni de duplication');
verifier(count(completerEquipesFeuille([], 12)['equipes']) === 12, 'Affichage de plus de dix équipes engagées');
$enregistre = contenuFeuille(['equipes' => [['niveau' => 'Débutants', 'joueurs' => []]]], 'MiniConfirmés');
verifier($enregistre['equipes'][0]['niveau'] === 'Confirmés', 'Choix envoyé ignoré pour Mini-Hand');
$enregistre = contenuFeuille(['equipes' => [['niveau' => 'Confirmés', 'joueurs' => []]]], 'MiniDebrouillards');
verifier($enregistre['equipes'][0]['niveau'] === '' && appliquerCategorieAuxEquipes($enregistre, 'MiniDebrouillards')['equipes'][0]['niveau'] === 'MiniDebrouillards', 'Catégorie sans niveau déduit affichée après enregistrement');
$tournoi = ['nom_club' => 'Club organisateur'];
$gymnase = ['nom' => 'Gymnase', 'adresse' => '1 rue du Sport', 'code_postal' => '76000', 'ville' => 'Rouen'];
$prefill = preRemplirFeuille(['lieu' => '', 'organisateur' => 'Autre club'], $tournoi, $gymnase);
verifier($prefill['lieu'] === 'Gymnase, 1 rue du Sport, 76000 Rouen' && $prefill['organisateur'] === 'Autre club', 'Préremplissage sans écraser les valeurs existantes');
$vide = preRemplirFeuille(['lieu' => '', 'organisateur' => '', 'prefill_applique' => true], $tournoi, $gymnase);
verifier($vide['lieu'] === '' && $vide['organisateur'] === '', 'Conservation des champs volontairement effacés');
verifier(preRemplirFeuille([], $tournoi, null)['lieu'] === '', 'Absence de gymnase');
$serveur = ['HTTP_HOST' => 'example.test:8443', 'HTTP_ORIGIN' => 'https://example.test:8443', 'SCRIPT_NAME' => '/Tournament/gestionFeuillesMatch.php'];
verifier(urlAccesFeuille($serveur) === 'https://example.test:8443/Tournament/accesFeuilleCoach.php', 'Adresse HTTPS courante');
foreach ([
    array_merge($serveur, ['HTTP_ORIGIN' => 'http://example.test:8443']),
    array_merge($serveur, ['HTTP_ORIGIN' => 'https://autre.test']),
    array_merge($serveur, ['HTTP_HOST' => 'exemple.test@autre.test', 'HTTP_ORIGIN' => 'https://exemple.test@autre.test']),
] as $invalide) {
    try {
        urlAccesFeuille($invalide);
        throw new RuntimeException('Origine invalide acceptée.');
    } catch (InvalidArgumentException $attendu) {
    }
}

$post = [
    'responsable' => ' Responsable ',
    'equipes' => [[
        'niveau' => 'Débutants',
        'joueurs' => [['nom' => ' Nom ', 'prenom' => 'Prénom', 'licence' => 'licencie', 'naissance' => '2018-02-28']],
    ]],
];
$contenu = contenuFeuille($post);
verifier($contenu['responsable'] === 'Responsable' && $contenu['equipes'][0]['joueurs'][0]['nom'] === 'Nom', 'Conservation et nettoyage des champs');
$nombreusesEquipes = array_fill(0, 15, ['joueurs' => array_fill(0, 20, ['nom' => 'Joueur'])]);
$sauvegardeNombreuse = contenuFeuille(['equipes_json' => json_encode($nombreusesEquipes)], 'MiniConfirmés', 15);
verifier(count($sauvegardeNombreuse['equipes']) === 15 && count($sauvegardeNombreuse['equipes'][14]['joueurs']) === 20, 'Enregistrement des équipes au-delà de la limite PHP de champs');
$indicesDiscontinus = contenuFeuille(['equipes_json' => '{"2":{"joueurs":{"4":{"nom":"Joueur"}}},"5":{"joueurs":{}}}'], 'MiniConfirmés', 2);
verifier(count($indicesDiscontinus['equipes']) === 2 && $indicesDiscontinus['equipes'][0]['joueurs'][0]['nom'] === 'Joueur' && $indicesDiscontinus['equipes'][1]['joueurs'] === [], 'Équipes vides et indices après suppression');
foreach ([
    ['equipes' => [['joueurs' => [['naissance' => '2018-02-30']]]]],
    ['equipes' => [['joueurs' => [['licence' => 'inconnu']]]]],
    ['equipes' => array_fill(0, 11, ['joueurs' => []])],
    ['equipes' => [['joueurs' => array_fill(0, 21, [])]]],
    ['equipes_json' => '{incorrect'],
    ['equipes_json' => 'null'],
] as $invalide) {
    try {
        contenuFeuille($invalide);
        throw new RuntimeException('Les données invalides doivent être rejetées.');
    } catch (InvalidArgumentException $attendu) {
    }
}

$image = imagecreatetruecolor(800, 240);
imagealphablending($image, false);
imagesavealpha($image, true);
imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
imageline($image, 15, 20, 180, 90, imagecolorallocate($image, 0, 0, 0));
ob_start();
imagepng($image);
$signature = 'data:image/png;base64,' . base64_encode(ob_get_clean());
imagedestroy($image);
$post['signature'] = $signature;
$signe = contenuFeuille($post);
verifier(strpos($signe['signature'], 'data:image/png;base64,') === 0, 'Signature enregistrée');
$imageNormalisee = imagecreatefromstring(base64_decode(substr($signe['signature'], strlen('data:image/png;base64,'))));
verifier((imagecolorat($imageNormalisee, 0, 0) & 0xFFFFFF) === 0xFFFFFF, 'Fond transparent converti en blanc');
verifier((imagecolorat($imageNormalisee, 15, 20) & 0xFFFFFF) === 0, 'Tracé de la signature conservé');
imagedestroy($imageNormalisee);
$modifie = contenuFeuille(['lieu' => 'Autre lieu', 'signature' => $signe['signature']]);
verifier($modifie['signature'] === $signe['signature'], 'Signature conservée lors de la modification');
verifier(contenuFeuille(['signature' => ''])['signature'] === '', 'Effacement de la signature');
foreach (['data:image/png;base64,AAAA', str_repeat('x', 200001), ['invalide']] as $invalide) {
    try {
        contenuFeuille(['signature' => $invalide]);
        throw new RuntimeException('Signature invalide acceptée.');
    } catch (InvalidArgumentException $attendu) {
    }
}

$twig = new Twig\Environment(new Twig\Loader\FilesystemLoader(__DIR__ . '/../templates'));
$twig->addFunction(new Twig\TwigFunction('t', 'traduireTest'));
foreach (['modifierTournoi.twig', 'gestionFeuillesMatch.twig', 'feuilleCoach.twig', 'feuilleMatchPDF.twig'] as $template) {
    echo "Vérification de $template\n";
    $twig->load($template);
}
$feuille = ['id' => 1, 'tournoi' => 'Test', 'club' => 'Club', 'dateDebut' => '2026-01-01', 'revision' => 2];
$contenu['equipes'][0]['joueurs'][0]['nom'] = '</script><script>alert(1)</script>';
$html = $twig->render('feuilleCoach.twig', [
    'feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $contenu,
    'csrf' => 'test', 'revision' => 2, 'erreur' => null, 'enregistre' => false,
]);
verifier(strpos($html, '</script><script>alert(1)</script>') === false, 'Échappement des données dans le script');
$htmlPdf = $twig->render('feuilleMatchPDF.twig', ['feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $contenu]);
verifier(strpos($htmlPdf, 'MINI-HAND') !== false && strpos($htmlPdf, '2018') !== false, 'Contenu de la feuille PDF');
$htmlPdfNiveau = $twig->render('feuilleMatchPDF.twig', ['feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $niveaux]);
verifier(strpos($htmlPdfNiveau, 'Équipe 1 — Débutants') !== false && strpos($htmlPdfNiveau, 'Équipe 2 — Débutants') !== false, 'Catégorie appliquée à toutes les équipes dans le PDF');
$htmlPdfDebrouillards = $twig->render('feuilleMatchPDF.twig', ['feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $debrouillards]);
verifier(strpos($htmlPdfDebrouillards, 'Équipe 1 — MiniDebrouillards') !== false, 'Catégorie sans niveau déduit dans le PDF');
$contenuComplet = appliquerCategorieAuxEquipes(completerEquipesFeuille(['equipes' => [$contenu['equipes'][0]]], 3), 'MiniConfirmés');
$htmlPdfComplet = $twig->render('feuilleMatchPDF.twig', ['feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $contenuComplet]);
verifier(strpos($htmlPdfComplet, 'Équipe 3 — Confirmés') !== false && substr_count($htmlPdfComplet, '<tr><td>&nbsp;</td>') === 14, 'Toutes les équipes et leurs lignes vierges dans le PDF');
$htmlPdfVide = $twig->render('feuilleMatchPDF.twig', [
    'feuille' => $feuille, 'categorie' => 'MINI-HAND', 'categorieMini' => true,
    'niveauMini' => 'Confirmés', 'contenu' => [],
]);
verifier(strpos($htmlPdfVide, 'Confirmés') !== false, 'Catégorie visible même sans équipe remplie');
$htmlPdfSigne = $twig->render('feuilleMatchPDF.twig', ['feuille' => $feuille, 'categorie' => 'MINI-HAND', 'contenu' => $signe]);
$pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->AddPage();
$pdf->writeHTML($htmlPdfSigne, true, false, true, false, '');
$pdfData = $pdf->Output('', 'S');
verifier(strncmp($pdfData, '%PDF-', 5) === 0, 'Production du PDF');
verifier((bool) preg_match('#/Subtype\s*/Image\b#', $pdfData), 'Signature intégrée au PDF');

$equipesClub = [
    ['id' => 10, 'nom' => 'Équipe A', 'categorie_id' => 1, 'categorie' => 'MiniConfirmés'],
    ['id' => 11, 'nom' => 'Équipe B', 'categorie_id' => 2, 'categorie' => 'MiniDebutants'],
];
$postClub = ['signature' => $signe['signature'], 'equipes_json' => json_encode([
    ['equipe_id' => 10, 'categorie_id' => 1, 'joueurs' => [['nom' => 'Alice']]],
    ['equipe_id' => 11, 'categorie_id' => 2, 'joueurs' => [['nom' => 'Bob']]],
])];
$club = contenuFeuilleClub($postClub, $equipesClub, []);
verifier($club['signature'] === $signe['signature'] && $club['equipes'][0]['joueurs'][0]['nom'] === 'Alice', 'Composition et signature du club conservées');
$equipesClub[0]['categorie_id'] = 2;
$equipesClub[0]['categorie'] = 'MiniDebutants';
$actuelles = equipesActuellesFeuilleClub($club, $equipesClub);
verifier($actuelles[0]['joueurs'] === [] && $actuelles[0]['niveau'] === 'Débutants', 'Équipe déplacée vierge dans sa nouvelle catégorie');
verifier($actuelles[1]['joueurs'][0]['nom'] === 'Bob', 'Autre équipe inchangée');
$archives = equipesArchiveesFeuilleClub($club, $equipesClub);
verifier(count($archives) === 1 && $archives[0]['joueurs'][0]['nom'] === 'Alice' && $archives[0]['niveau'] === 'Confirmés', 'Ancienne composition archivée');
try {
    contenuFeuilleClub($postClub, $equipesClub, $club);
    throw new RuntimeException('Modification concurrente de catégorie acceptée.');
} catch (InvalidArgumentException $attendu) {
}
$postClub['equipes_json'] = json_encode([
    ['equipe_id' => 10, 'categorie_id' => 2, 'joueurs' => []],
    ['equipe_id' => 11, 'categorie_id' => 2, 'joueurs' => [['nom' => 'Bob']]],
]);
$club = contenuFeuilleClub($postClub, $equipesClub, $club);
verifier(count(equipesArchiveesFeuilleClub($club, $equipesClub)) === 1, 'Archive conservée après enregistrement');
foreach ([
    [['equipe_id' => 10, 'categorie_id' => 2], ['equipe_id' => 10, 'categorie_id' => 2]],
    [['equipe_id' => 10, 'categorie_id' => 2]],
    [['equipe_id' => 10, 'categorie_id' => 2], ['equipe_id' => 12, 'categorie_id' => 2]],
] as $saisiesInvalides) {
    try {
        contenuFeuilleClub(['equipes_json' => json_encode($saisiesInvalides)], $equipesClub, $club);
        throw new RuntimeException('Équipes invalides acceptées.');
    } catch (InvalidArgumentException $attendu) {
    }
}
$htmlClub = $twig->render('feuilleClubPDF.twig', ['feuille' => $feuille, 'contenu' => ['equipes' => $actuelles], 'archives' => false]);
verifier(strpos($htmlClub, 'Équipe A — MINI-HAND — Débutants') !== false && strpos($htmlClub, 'Confirmés') === false, 'PDF du club à jour');
$htmlArchives = $twig->render('feuilleClubPDF.twig', ['feuille' => $feuille, 'contenu' => ['equipes' => $archives, 'signature' => $signe['signature']], 'archives' => true]);
verifier(strpos($htmlArchives, 'Alice') !== false && strpos($htmlArchives, '<img') === false, 'Archives visibles sans attribuer une signature actuelle');
$htmlClubSigne = $twig->render('feuilleClubPDF.twig', ['feuille' => $feuille, 'contenu' => ['equipes' => $actuelles, 'signature' => $signe['signature']], 'archives' => false]);
$pdfClub = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
$pdfClub->setPrintHeader(false);
$pdfClub->setPrintFooter(false);
$pdfClub->AddPage();
$pdfClub->writeHTML($htmlClubSigne, true, false, true, false, '');
$pdfClubData = $pdfClub->Output('', 'S');
verifier(strncmp($pdfClubData, '%PDF-', 5) === 0 && (bool) preg_match('#/Subtype\s*/Image\b#', $pdfClubData), 'PDF club avec signature');
echo "Tests feuille de match réussis.\n";
