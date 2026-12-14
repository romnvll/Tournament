<?php
require 'security.php';
require 'class/tournoiDao.class.php';
require 'class/terrainDao.class.php';
require 'class/labelsDao.class.php';
require 'class/creneauxDao.class.php';
require 'class/licenceDao.class.php';

error_reporting(E_ALL);
ini_set("display_errors", 1);



$terrainDao=new TerrainDao();
$tournoiDao = new tournoiDao();
$creneauxDao = new CreneauxDao();


$ajoutTournoi = $tournoiDao->ajouterTournoi($_POST['nomTournoi'],$_POST['dateTournoi'],1,$_POST['heuredebut'],0,$userData['id'],$_POST['typeDeSport'],$_POST['pasHoraire']);




require_once __DIR__ . '/config.php';

$mail->setFrom('romain@brackito.net', 'BRACKITO');
$mail->addAddress('vallee.romain@gmail.com', 'Romain Vallée');

$mail->isHTML(true);
$mail->CharSet = 'UTF-8';

$mail->Subject = "[Brackito] - Nouveau tournoi créé";

// Corps HTML
$mail->Body = "
<!DOCTYPE html>
<html lang='fr'>
<head>
    <meta charset='UTF-8'>
</head>
<body style='font-family: Arial, sans-serif; color: #333;'>
    <div style='max-width: 600px; margin: auto; padding: 20px;'>
        <h2 style='color: #2c3e50;'>Nouveau tournoi créé sur Brackito !</h2>

        <p>Un nouvel utilisateur vient de créer un tournoi sur la plateforme.</p>

        <table style='width: 100%; border-collapse: collapse; margin-top: 20px;'>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Nom du tournoi</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars($_POST['nomTournoi'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Date</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars($_POST['dateTournoi'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Heure de début</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars($_POST['heuredebut'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Type de sport</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars($_POST['typeDeSport'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Pas horaire</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars($_POST['pasHoraire'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>Créé par (ID utilisateur)</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars((string)$userData['id'])."</td>
            </tr>
            <tr>
                <td style='padding: 10px; background: #f5f5f5;'><strong>ID du tournoi</strong></td>
                <td style='padding: 10px;'>".htmlspecialchars((string)$ajoutTournoi)."</td>
            </tr>
        </table>

        <p style='margin-top: 25px;'>
            <a href='https://brackito.net/index.php?id_tournoi=".urlencode((string)$ajoutTournoi)."'
               style='display: inline-block; padding: 12px 20px; background: #2c3e50;
                      color: #fff; text-decoration: none; border-radius: 5px;'>
                Voir le tournoi
            </a>
        </p>

        <p style='margin-top: 30px; font-size: 12px; color: #888;'>
            Notification automatique envoyée par Brackito.
        </p>
    </div>
</body>
</html>
";

// Corps alternatif (texte brut)
$mail->AltBody = "
Nouveau tournoi créé sur Brackito !

Nom : {$_POST['nomTournoi']}
Date : {$_POST['dateTournoi']}
Heure de début : {$_POST['heuredebut']}
Type de sport : {$_POST['typeDeSport']}
Pas horaire : {$_POST['pasHoraire']}
ID utilisateur : {$userData['id']}
ID tournoi : {$ajoutTournoi}

Voir le tournoi :
https://brackito.net/index.php?id_tournoi={$ajoutTournoi}
";

$mail->send();




$tournoiDao = new tournoiDao();
$tousLesTournois = $tournoiDao->afficherLesTournois($userData['id']);

$dernierId = null;

foreach ($tousLesTournois as $tournoi) {
    if (isset($tournoi['isArchived']) && $tournoi['isArchived'] == 0) {
        $dernierId = $tournoi['id'];
    }
}


for ($i=1; $i<=$_POST['nbrterrain'];$i++){

$terrainDao->ajoutTerrain($ajoutTournoi,$i);

}

//création des creneaux
$heureDebut = DateTime::createFromFormat('H:i', $_POST['heuredebut']);
$pasHoraire = (int) $_POST['pasHoraire']; // Assure-toi que c'est bien un entier

$creneauxDao->ajouterCreneau($heureDebut->format('H:i'), $dernierId);

for ($i = 1; $i <= 20; $i++) {
    // Ajouter l'intervalle de temps
    $heureDebut->add(new DateInterval("PT{$pasHoraire}M"));
    
    // Insérer le nouveau créneau
    $creneauxDao->ajouterCreneau($heureDebut->format('H:i'), $dernierId);
}


$labelsDao = new LabelDao();
$labelsDao->ajouterLabel("Pause","#000000",$dernierId);




header("location: ajoutEquipe.php?idTournoi=".$dernierId);








?>