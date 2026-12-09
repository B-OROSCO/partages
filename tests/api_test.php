<?php
// Parcours de l'API Partages contre un serveur de test (voir tests/run.sh).
declare(strict_types=1);
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8765', '/');
$fails = 0; $n = 0;
function check(bool $ok, string $what): void { global $fails, $n; $n++; if (!$ok) { $fails++; echo "ÉCHEC  $what\n"; } else echo "ok     $what\n"; }

final class Client {
    private $jar; private $base;
    public function __construct(string $base) { $this->base = $base; $this->jar = tempnam(sys_get_temp_dir(), 'px'); }
    /** @return array{0:int,1:array} */
    public function call(string $a, ?array $body = null, array $params = [], bool $header = true): array {
        $ch = curl_init($this->base . '/api/index.php?' . http_build_query(['a' => $a] + $params));
        $h = ['Content-Type: application/json'];
        if ($header) $h[] = 'X-Partages: 1';
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_HTTPHEADER => $h]);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
        $out = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return [$code, json_decode($out, true) ?? ['_raw' => $out]];
    }
    public function raw(string $url): array {
        $ch = curl_init($this->base . '/' . $url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $this->jar]);
        $out = (string)curl_exec($ch);
        return [(int)curl_getinfo($ch, CURLINFO_HTTP_CODE), $out, (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE)];
    }
}
$anon = new Client($base); $lucie = new Client($base); $marc = new Client($base); $admin = new Client($base);

[$c, $d] = $anon->call('session');
check($c === 200 && $d['installed'] === true && $d['user'] === null, 'session anonyme');
check(in_array('Desserts', $d['cats']['recette'], true), 'catégories envoyées');

[$c] = $lucie->call('register', ['email' => 'lucie@example.org', 'name' => 'Lucie', 'password' => 'court', 'consent' => true]);
check($c === 400, 'mot de passe trop court refusé');
[$c] = $lucie->call('register', ['email' => 'lucie@example.org', 'name' => 'Lucie', 'password' => 'une longue phrase'], [], false);
check($c === 403, 'requête sans en-tête de l\'application refusée');
[$c, $d] = $lucie->call('register', ['email' => 'Lucie@Example.org', 'name' => 'Lucie', 'password' => 'une longue phrase', 'consent' => true]);
check($c === 200 && $d['user']['email'] === 'lucie@example.org', 'inscription de Lucie');
[$c] = $marc->call('register', ['email' => 'lucie@example.org', 'name' => 'Autre', 'password' => 'une longue phrase', 'consent' => true]);
check($c === 400, 'adresse déjà prise refusée');
[$c] = $marc->call('register', ['email' => 'marc@example.org', 'name' => 'Marc', 'password' => 'encore une phrase', 'consent' => true]);
check($c === 200, 'inscription de Marc');
[$c] = $admin->call('login', ['email' => 'admin@example.org', 'password' => 'faux mot de passe']);
check($c === 401, 'mauvais mot de passe refusé');
[$c, $d] = $admin->call('login', ['email' => 'admin@example.org', 'password' => 'motdepasse-admin']);
check($c === 200 && $d['user']['role'] === 'admin', 'connexion administrateur');

// Recette publique avec photo
$img = imagecreatetruecolor(40, 30); ob_start(); imagejpeg($img); $jpg = 'data:image/jpeg;base64,' . base64_encode((string)ob_get_clean());
[$c, $d] = $lucie->call('save_post', ['type' => 'recette', 'title' => 'Pot-au-feu du dimanche', 'by' => 'Mamie Jeanne', 'region' => 'Aveyron', 'cat' => 'Plats mijotés',
    'story' => "Lancé le samedi soir.", 'time' => '4 h', 'serves' => 6, 'ingredients' => [['q' => 1.5, 'u' => 'kg', 'l' => 'paleron'], ['q' => 6, 'u' => '', 'l' => 'carottes']],
    'steps' => ['Écumer.', 'Cuire 3 h.'], 'photo' => $jpg]);
check($c === 200 && $d['post']['ingredients'][0]['q'] == 1.5 && $d['post']['photo'] !== '', 'recette publique avec photo');
$pub = $d['post']['id'] ?? 0;
[$c] = $lucie->call('save_post', ['type' => 'recette', 'title' => 'Sans ingrédients', 'by' => 'X', 'cat' => 'Desserts', 'ingredients' => []]);
check($c === 400, 'recette sans ingrédients refusée');
[$c] = $lucie->call('save_post', ['type' => 'astuce', 'title' => 'Mauvaise catégorie', 'by' => 'X', 'cat' => 'Desserts', 'body' => 'Texte']);
check($c === 400, 'catégorie incohérente refusée');
[$c, $raw, $type] = $anon->raw('api/index.php?a=photo&id=' . $pub);
check($c === 200 && strpos($type, 'image/jpeg') === 0, 'photo publique servie');

// Cercle familial
[$c, $d] = $lucie->call('circle_create', ['name' => 'Famille Martin']);
check($c === 200 && count($d['circles']) === 1 && $d['circles'][0]['keeper'], 'création du cercle');
$circle = $d['circles'][0]['id']; $code = $d['circles'][0]['code'];
[$c, $d] = $lucie->call('save_post', ['type' => 'astuce', 'title' => 'Le vinaigre contre le calcaire', 'by' => 'Mamie Odette', 'cat' => 'Maison', 'body' => "Tremper une éponge\ndans le vinaigre chaud.", 'circle' => $circle]);
check($c === 200 && $d['post']['circle']['name'] === 'Famille Martin', 'astuce réservée au cercle');
$priv = $d['post']['id'] ?? 0;
[$c, $d] = $anon->call('posts');
check($c === 200 && count($d['posts']) === 1 && $d['posts'][0]['id'] === $pub, 'anonyme : seulement la fiche publique');
[$c] = $marc->call('post', null, ['id' => $priv]);
check($c === 404, 'fiche de cercle invisible hors du cercle');
[$c] = $marc->call('save_post', ['type' => 'astuce', 'title' => 'Intrus', 'by' => 'X', 'cat' => 'Maison', 'body' => 'x', 'circle' => $circle]);
check($c === 400, 'publier dans un cercle dont on n\'est pas membre refusé');
[$c, $d] = $marc->call('circle_join', ['code' => strtolower(str_replace('-', '', $code))]);
check($c === 200 && $d['circles'][0]['count'] === 2, 'Marc rejoint le cercle avec le code');
[$c, $d] = $marc->call('post', null, ['id' => $priv]);
check($c === 200 && strpos($d['post']['body'], "\n") !== false, 'fiche de cercle visible par un membre');
[$c, $d] = $marc->call('posts', null, ['circle' => $circle]);
check(count($d['posts']) === 1, 'filtre par cercle');

// Recherche et favoris
[$c, $d] = $anon->call('posts', null, ['q' => 'CAROTTES']);
check(count($d['posts']) === 1, 'recherche dans les ingrédients, sans tenir compte des majuscules');
[$c, $d] = $anon->call('posts', null, ['q' => 'chocolat']);
check(count($d['posts']) === 0, 'recherche sans résultat');
[$c] = $anon->call('fav', ['id' => $pub, 'on' => true]);
check($c === 401, 'favori sans compte refusé');
[$c] = $marc->call('fav', ['id' => $pub, 'on' => true]);
[$c, $d] = $marc->call('posts', null, ['fav' => 1]);
check(count($d['posts']) === 1 && $d['posts'][0]['fav'] === true, 'favori enregistré');

// Modification : seul l'auteur
[$c] = $marc->call('save_post', ['id' => $pub, 'type' => 'recette', 'title' => 'Piraté', 'by' => 'X', 'cat' => 'Plats', 'ingredients' => [['l' => 'x']]]);
check($c === 404, 'modifier la fiche d\'un autre refusé');
[$c, $d] = $lucie->call('save_post', ['id' => $pub, 'type' => 'recette', 'title' => 'Pot-au-feu de Mamie Jeanne', 'by' => 'Mamie Jeanne', 'cat' => 'Plats mijotés', 'ingredients' => [['q' => 2, 'u' => 'kg', 'l' => 'paleron']]]);
check($c === 200 && $d['post']['title'] === 'Pot-au-feu de Mamie Jeanne' && $d['post']['photo'] !== '', 'modification par l\'auteur, photo gardée');

// Signalements et modération
$others = [];
foreach (['a', 'b', 'c'] as $k) { $o = new Client($base); $o->call('register', ['email' => "$k@example.org", 'name' => $k, 'password' => 'phrase de passe ' . $k, 'consent' => true]); $others[] = $o; }
[$c] = $lucie->call('report', ['id' => $pub, 'reason' => 'Spam']);
check($c === 400, 'signaler sa propre fiche refusé');
foreach ($others as $o) $o->call('report', ['id' => $pub, 'reason' => 'Dangereux']);
[$c, $d] = $anon->call('posts');
check(count($d['posts']) === 0, 'fiche masquée après 3 signalements');
[$c, $d] = $lucie->call('post', null, ['id' => $pub]);
check($c === 200 && $d['post']['status'] === 'hidden', 'l\'auteur voit sa fiche masquée');
[$c] = $marc->call('reports');
check($c === 403, 'modération réservée');
[$c, $d] = $admin->call('reports');
check($c === 200 && count($d['items']) === 1 && count($d['items'][0]['reports']) === 3, 'file de modération');
[$c] = $admin->call('moderate', ['id' => $pub, 'decision' => 'keep']);
[$c, $d] = $anon->call('posts');
check(count($d['posts']) === 1, 'fiche remise en ligne par le modérateur');
[$c] = $admin->call('role', ['email' => 'marc@example.org', 'role' => 'moderator']);
[$c] = $marc->call('reports');
check($c === 200, 'Marc nommé modérateur');

// Quitter le cercle, supprimer un compte
[$c, $d] = $lucie->call('circle_leave', ['id' => $circle]);
check($c === 200 && $d['circles'] === [], 'Lucie quitte le cercle');
[$c, $d] = $marc->call('circles');
check($d['circles'][0]['keeper'] === true, 'Marc devient gardien');
[$c] = $lucie->call('delete_me', ['password' => 'faux']);
check($c === 400, 'suppression du compte : mot de passe exigé');
[$c] = $lucie->call('delete_me', ['password' => 'une longue phrase']);
check($c === 200, 'suppression du compte de Lucie');
[$c, $d] = $anon->call('posts');
check(count($d['posts']) === 0, 'ses fiches sont effacées');
[$c] = $anon->call('posts', null, [], true);
[$c] = $anon->call('logout');
check($c === 405, 'GET sur une action qui modifie refusé');

echo "\n" . ($n - $fails) . " / $n vérifications réussies\n";
exit($fails ? 1 : 0);
