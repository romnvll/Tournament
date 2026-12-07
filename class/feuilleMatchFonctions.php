<?php

function estCategorieMiniHand(string $categorie): bool
{
    return (bool) preg_match('/^mini(?:[-_\s]|(?:hand|d[ée]butants?|confirm[ée]s?|d[ée]brouillards?)(?!\p{L}))/iu', trim($categorie));
}

function libelleCategorieFeuille(string $categorie): string
{
    return estCategorieMiniHand($categorie) ? 'MINI-HAND' : $categorie;
}

function niveauCategorieFeuille(string $categorie): string
{
    if (!preg_match('/^mini[-_\s]*(.*)$/iu', trim($categorie), $match)) {
        return '';
    }
    $debutants = preg_match('/(?<!\p{L})d[ée]butants?(?!\p{L})/iu', $match[1]);
    $confirmes = preg_match('/(?<!\p{L})confirm[ée]s?(?!\p{L})/iu', $match[1]);
    if ($debutants && !$confirmes) {
        return 'Débutants';
    }
    if ($confirmes && !$debutants) {
        return 'Confirmés';
    }
    return '';
}

function niveauAfficheMiniHand(string $categorie): string
{
    $niveau = niveauCategorieFeuille($categorie);
    return $niveau !== '' ? $niveau : trim($categorie);
}

function appliquerCategorieAuxEquipes(array $contenu, string $categorie): array
{
    if (!estCategorieMiniHand($categorie) || !isset($contenu['equipes']) || !is_array($contenu['equipes'])) {
        return $contenu;
    }
    $niveau = niveauAfficheMiniHand($categorie);
    foreach ($contenu['equipes'] as &$equipe) {
        if (is_array($equipe)) {
            $equipe['niveau'] = $niveau;
        }
    }
    unset($equipe);
    return $contenu;
}

function completerEquipesFeuille(array $contenu, int $nombreEquipes): array
{
    $contenu['equipes'] = $contenu['equipes'] ?? [];
    while (count($contenu['equipes']) < $nombreEquipes) {
        $contenu['equipes'][] = ['niveau' => '', 'joueurs' => []];
    }
    return $contenu;
}

function equipesActuellesFeuilleClub(array $contenu, array $equipes): array
{
    $saisies = [];
    foreach ($contenu['equipes'] ?? [] as $saisie) {
        $saisies[(int) $saisie['equipe_id'] . ':' . (int) $saisie['categorie_id']] = $saisie;
    }
    $resultat = [];
    foreach ($equipes as $equipe) {
        $cle = (int) $equipe['id'] . ':' . (int) $equipe['categorie_id'];
        $saisie = $saisies[$cle] ?? ['joueurs' => [], 'niveau' => ''];
        $saisie['equipe_id'] = (int) $equipe['id'];
        $saisie['categorie_id'] = (int) $equipe['categorie_id'];
        $saisie['nom'] = $equipe['nom'];
        $saisie['categorie'] = $equipe['categorie'];
        $saisie['categorie_mini'] = estCategorieMiniHand($equipe['categorie']);
        $saisie['categorie_libelle'] = libelleCategorieFeuille($equipe['categorie']);
        if (estCategorieMiniHand($equipe['categorie'])) {
            $saisie['niveau'] = niveauAfficheMiniHand($equipe['categorie']);
        }
        $resultat[] = $saisie;
    }
    return $resultat;
}

function equipesArchiveesFeuilleClub(array $contenu, array $equipes): array
{
    $actuelles = [];
    foreach ($equipes as $equipe) {
        $actuelles[(int) $equipe['id'] . ':' . (int) $equipe['categorie_id']] = true;
    }
    $archives = [];
    foreach ($contenu['equipes'] ?? [] as $saisie) {
        if (!isset($actuelles[(int) $saisie['equipe_id'] . ':' . (int) $saisie['categorie_id']])) {
            $saisie['categorie_libelle'] = libelleCategorieFeuille($saisie['categorie']);
            if (estCategorieMiniHand($saisie['categorie'])) {
                $saisie['niveau'] = niveauAfficheMiniHand($saisie['categorie']);
            }
            $archives[] = $saisie;
        }
    }
    return $archives;
}

function contenuFeuilleClub(array $post, array $equipes, array $ancien): array
{
    if (!is_string($post['equipes_json'] ?? null) || strlen($post['equipes_json']) > 4194304) {
        throw new InvalidArgumentException('La liste des équipes est invalide ou trop volumineuse.');
    }
    try {
        $saisies = json_decode($post['equipes_json'], true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new InvalidArgumentException('La liste des équipes est invalide.', 0, $e);
    }
    if (!is_array($saisies) || count($saisies) !== count($equipes)) {
        throw new InvalidArgumentException('Les équipes du club ont changé. Copiez vos modifications puis rechargez la page.');
    }
    $parId = [];
    foreach ($equipes as $equipe) {
        $parId[(int) $equipe['id']] = $equipe;
    }
    $vus = [];
    $valides = [];
    foreach ($saisies as $saisie) {
        $id = filter_var($saisie['equipe_id'] ?? null, FILTER_VALIDATE_INT);
        $categorieId = filter_var($saisie['categorie_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !$categorieId || !isset($parId[$id]) || isset($vus[$id]) || (int) $parId[$id]['categorie_id'] !== $categorieId) {
            throw new InvalidArgumentException('Les équipes du club ont changé. Copiez vos modifications puis rechargez la page.');
        }
        $vus[$id] = true;
        $valides[] = $saisie;
    }
    $post['equipes_json'] = json_encode($valides, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $contenu = contenuFeuille($post, '', count($equipes));
    foreach ($contenu['equipes'] as $index => &$saisie) {
        $id = (int) $valides[$index]['equipe_id'];
        $equipe = $parId[$id];
        $saisie['equipe_id'] = $id;
        $saisie['categorie_id'] = (int) $equipe['categorie_id'];
        $saisie['nom'] = $equipe['nom'];
        $saisie['categorie'] = $equipe['categorie'];
        if (estCategorieMiniHand($equipe['categorie'])) {
            $saisie['niveau'] = niveauCategorieFeuille($equipe['categorie']);
        }
    }
    unset($saisie);
    $clesActuelles = [];
    foreach ($contenu['equipes'] as $saisie) {
        $clesActuelles[$saisie['equipe_id'] . ':' . $saisie['categorie_id']] = true;
    }
    foreach ($ancien['equipes'] ?? [] as $saisie) {
        $cle = (int) $saisie['equipe_id'] . ':' . (int) $saisie['categorie_id'];
        if (!isset($clesActuelles[$cle])) {
            $contenu['equipes'][] = $saisie;
        }
    }
    return $contenu;
}

function preRemplirFeuille(array $contenu, array $tournoi, ?array $gymnase): array
{
    if (!empty($contenu['prefill_applique'])) {
        return $contenu;
    }

    $adresse = trim(implode(' ', array_filter([
        trim($gymnase['code_postal'] ?? ''),
        trim($gymnase['ville'] ?? ''),
    ], 'strlen')));
    $lieu = implode(', ', array_filter([
        trim($gymnase['nom'] ?? ''),
        trim($gymnase['adresse'] ?? ''),
        $adresse,
    ], 'strlen'));

    if (($contenu['lieu'] ?? '') === '') {
        $contenu['lieu'] = $lieu;
    }
    if (($contenu['organisateur'] ?? '') === '') {
        $contenu['organisateur'] = $tournoi['nom_club'] ?? '';
    }
    return $contenu;
}

function validerSignature($signature): string
{
    if ($signature === '') {
        return '';
    }
    if (!is_string($signature) || strlen($signature) > 200000 || strpos($signature, 'data:image/png;base64,') !== 0) {
        throw new InvalidArgumentException('Signature invalide.');
    }
    $png = base64_decode(substr($signature, strlen('data:image/png;base64,')), true);
    if ($png === false) {
        throw new InvalidArgumentException('Signature invalide.');
    }
    $dimensions = @getimagesizefromstring($png);
    if (!$dimensions || $dimensions[0] !== 800 || $dimensions[1] !== 240 || $dimensions[2] !== IMAGETYPE_PNG) {
        throw new InvalidArgumentException('Signature invalide.');
    }
    if (!extension_loaded('gd')) {
        throw new RuntimeException("L'extension PHP GD est nécessaire pour enregistrer une signature.");
    }
    $image = @imagecreatefromstring($png);
    if ($image === false) {
        throw new InvalidArgumentException('Signature invalide.');
    }
    $fond = imagecreatetruecolor(800, 240);
    if ($fond === false) {
        imagedestroy($image);
        throw new RuntimeException("Impossible de traiter la signature.");
    }
    imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
    imagecopy($fond, $image, 0, 0, 0, 0, 800, 240);
    ob_start();
    $ok = imagepng($fond);
    $resultat = ob_get_clean();
    imagedestroy($image);
    imagedestroy($fond);
    if (!$ok || $resultat === false) {
        throw new RuntimeException("Impossible de traiter la signature.");
    }
    $resultat = 'data:image/png;base64,' . base64_encode($resultat);
    if (strlen($resultat) > 200000) {
        throw new InvalidArgumentException('La signature est trop volumineuse.');
    }
    return $resultat;
}

function urlAccesFeuille(array $serveur): string
{
    $host = $serveur['HTTP_HOST'] ?? '';
    $origin = $serveur['HTTP_ORIGIN'] ?? '';
    $parts = parse_url('https://' . $host);
    if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) ||
        isset($parts['path']) || isset($parts['query']) || isset($parts['fragment']) ||
        (!filter_var(trim($parts['host'], '[]'), FILTER_VALIDATE_IP) &&
         !filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) ||
        strcasecmp($origin, 'https://' . $host) !== 0) {
        throw new InvalidArgumentException('Ouvrez cette page en HTTPS depuis l’adresse publique avant d’envoyer un lien.');
    }
    $script = $serveur['SCRIPT_NAME'] ?? '';
    if (!preg_match('#^/(?:[A-Za-z0-9._~!$&\'()*+,;=:@%-]+/)*gestionFeuillesMatch\.php$#D', $script)) {
        throw new InvalidArgumentException('Chemin de l’application invalide.');
    }
    $directory = substr($script, 0, strrpos($script, '/') + 1);
    return 'https://' . $host . $directory . 'accesFeuilleCoach.php';
}

function contenuFeuille(array $post, string $categorie = '', int $nombreEquipes = 0): array
{
    $texte = static function ($valeur, int $max): string {
        if (!is_string($valeur) || mb_strlen(trim($valeur), 'UTF-8') > $max) {
            throw new InvalidArgumentException('Un champ est invalide ou trop long.');
        }
        return trim($valeur);
    };
    $contenu = [
        'responsable' => $texte($post['responsable'] ?? '', 120),
        'numero_club' => $texte($post['numero_club'] ?? '', 50),
        'lieu' => $texte($post['lieu'] ?? '', 500),
        'organisateur' => $texte($post['organisateur'] ?? '', 500),
        'signature' => validerSignature($post['signature'] ?? ''),
        'prefill_applique' => true,
        'equipes' => [],
    ];
    if (isset($post['equipes_json'])) {
        if (!is_string($post['equipes_json']) || strlen($post['equipes_json']) > 4194304) {
            throw new InvalidArgumentException('La liste des équipes est invalide ou trop volumineuse.');
        }
        try {
            $equipes = json_decode($post['equipes_json'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidArgumentException('La liste des équipes est invalide.', 0, $e);
        }
    } else {
        $equipes = $post['equipes'] ?? [];
    }
    $maximumEquipes = max(10, $nombreEquipes);
    if (!is_array($equipes) || count($equipes) > $maximumEquipes) {
        throw new InvalidArgumentException("Nombre d’équipes invalide (maximum $maximumEquipes).");
    }
    foreach ($equipes as $equipe) {
        if (!is_array($equipe) || !is_array($equipe['joueurs'] ?? []) || count($equipe['joueurs'] ?? []) > 20) {
            throw new InvalidArgumentException('Liste de joueurs invalide (maximum 20 par équipe).');
        }
        if (estCategorieMiniHand($categorie)) {
            $niveau = niveauCategorieFeuille($categorie);
        } else {
            $niveau = $equipe['niveau'] ?? '';
            if (!in_array($niveau, ['', 'Débutants', 'Confirmés'], true)) {
                throw new InvalidArgumentException('Niveau invalide.');
            }
        }
        $joueurs = [];
        foreach ($equipe['joueurs'] ?? [] as $joueur) {
            if (!is_array($joueur)) {
                throw new InvalidArgumentException('Joueur invalide.');
            }
            $licence = $joueur['licence'] ?? '';
            if (!in_array($licence, ['', 'licencie', 'non_licencie'], true)) {
                throw new InvalidArgumentException('Statut de licence invalide.');
            }
            $date = $texte($joueur['naissance'] ?? '', 10);
            if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !DateTime::createFromFormat('!Y-m-d', $date) || DateTime::createFromFormat('!Y-m-d', $date)->format('Y-m-d') !== $date)) {
                throw new InvalidArgumentException('Date de naissance invalide.');
            }
            $joueurs[] = [
                'nom' => $texte($joueur['nom'] ?? '', 120),
                'prenom' => $texte($joueur['prenom'] ?? '', 120),
                'licence' => $licence,
                'naissance' => $date,
            ];
        }
        $contenu['equipes'][] = ['niveau' => $niveau, 'niveau_initialise' => true, 'joueurs' => $joueurs];
    }
    return $contenu;
}
