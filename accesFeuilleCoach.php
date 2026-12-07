<?php
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Accès à la feuille</title></head>
<body>
<p id="message">Lien invalide. Utilisez le lien reçu par email.</p>
<form method="post" action="feuilleCoach.php" id="acces"><input type="hidden" name="token" id="token"></form>
<script>
const token = location.hash.slice(1);
history.replaceState(null, '', location.pathname);
if (/^[a-f0-9]{64}$/.test(token)) {
    document.getElementById('token').value = token;
    document.getElementById('message').textContent = 'Ouverture de la feuille…';
    document.getElementById('acces').submit();
}
</script>
</body></html>
