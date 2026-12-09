<?php
// Installation de Partages : à ouvrir une seule fois après la première publication.
// Teste la base (MySQL ou PostgreSQL), écrit config.php (jamais publié sur GitHub), crée les tables et le compte administrateur.
// Sécurité : la page ne fait rien tant que le fichier api/AUTORISER-INSTALLATION n'a pas été déposé à la main par FTP.
// Ce fichier n'est jamais publié par GitHub ; il est effacé dès que l'installation a réussi.
declare(strict_types=1);
require __DIR__ . '/lib.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$err = '';
$done = false;
$locked = false;
$v = ['driver' => 'mysql', 'host' => 'localhost', 'port' => '', 'name' => '', 'user' => '', 'email' => '', 'admin' => '', 'editeur' => '', 'contact' => ''];

$key = __DIR__ . '/' . PX_INSTALL_KEY;
if (px_installed()) {
    $done = null; // déjà installé
} elseif (!is_file($key)) {
    $locked = true;
} elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    foreach (array_keys($v) as $k) $v[$k] = trim((string)($_POST[$k] ?? ''));
    $dbpass = (string)($_POST['pass'] ?? '');
    $v['driver'] = $v['driver'] === 'pgsql' ? 'pgsql' : 'mysql';
    $v['port'] = preg_replace('/\D/', '', $v['port']);
    $diag = 'PHP ' . PHP_VERSION . ', pilotes disponibles : ' . (implode(', ', array_merge(PDO::getAvailableDrivers(), function_exists('pg_connect') ? ['pgsql (classique)'] : [])) ?: 'aucun') . '.';
    $email = strtolower($v['email']);
    $p1 = (string)($_POST['p1'] ?? '');
    $p2 = (string)($_POST['p2'] ?? '');
    if ($v['host'] === '' || $v['name'] === '' || $v['user'] === '') $err = 'Renseignez le serveur, le nom de la base et l\'utilisateur de la base.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'L\'adresse e-mail de l\'administrateur n\'est pas valide.';
    elseif ($v['admin'] === '') $err = 'Indiquez votre nom d\'affichage.';
    elseif (strlen($p1) < 10) $err = 'Le mot de passe de l\'administrateur doit faire au moins 10 caractères.';
    elseif ($p1 !== $p2) $err = 'Les deux mots de passe de l\'administrateur ne sont pas identiques.';
    elseif ($v['contact'] !== '' && !filter_var($v['contact'], FILTER_VALIDATE_EMAIL)) $err = 'L\'adresse de contact RGPD n\'est pas valide.';
    elseif ($v['driver'] === 'pgsql' && px_pg_mode() === '') $err = 'PHP ne dispose d\'aucun pilote PostgreSQL sur ce serveur. ' . $diag;
    elseif ($v['driver'] === 'mysql' && !in_array('mysql', PDO::getAvailableDrivers(), true)) $err = 'PHP ne dispose pas du pilote MySQL (pdo_mysql) sur ce serveur. ' . $diag;
    else {
        try {
            $conf = ['driver' => $v['driver'], 'host' => $v['host'], 'port' => $v['port'], 'name' => $v['name'], 'user' => $v['user'], 'pass' => $dbpass,
                'editeur' => mb_substr($v['editeur'], 0, 120), 'contact' => $v['contact']];
            $pdo = px_connect($conf);
            foreach (px_schema($v['driver']) as $sql) $pdo->exec($sql);
            px_init_data_dir();
            $st = $pdo->prepare('SELECT COUNT(*) FROM px_users');
            $st->execute();
            if ((int)$st->fetchColumn() === 0) {
                $pdo->prepare("INSERT INTO px_users (email, pass, name, role, created) VALUES (?, ?, ?, 'admin', ?)")->execute([$email, password_hash($p1, PASSWORD_DEFAULT), mb_substr($v['admin'], 0, 60), px_time()]);
            }
            @touch(px_data_dir() . '/.schema-' . PX_SCHEMA);
            $php = "<?php\n// Créé par install.php le " . date('Y-m-d H:i') . ". Ne pas publier.\nreturn " . var_export($conf, true) . ";\n";
            if (file_put_contents(px_config_path(), $php, LOCK_EX) === false) throw new RuntimeException('Impossible d\'écrire api/config.php sur le serveur.');
            @chmod(px_config_path(), 0640);
            @unlink($key);
            $done = true;
        } catch (PDOException $e) {
            $err = 'Connexion à la base impossible : vérifiez le type de base, le serveur, le port, le nom de la base, l\'utilisateur et le mot de passe. (' . $e->getCode() . ')';
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
    }
}
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installer Partages</title>
<style>
body{font:16px/1.5 system-ui,sans-serif;background:#fbe7e8;color:#1d1715;margin:0;padding:32px 16px}
main{max-width:520px;margin:auto;background:#fff;border-radius:14px;padding:28px;box-shadow:0 2px 12px #0001}
h1{font-size:24px;margin:0 0 8px;color:#c3242f}fieldset{border:1px solid #eadfdb;border-radius:10px;margin:18px 0;padding:12px 16px}
label{display:block;margin:10px 0 4px;font-weight:600;font-size:14px}input,select{width:100%;box-sizing:border-box;padding:10px;border:1px solid #bbb;border-radius:8px;font:inherit}
button,.btn{display:inline-block;background:#c3242f;color:#fff;border:0;border-radius:8px;padding:12px 18px;font:600 16px system-ui;text-decoration:none;cursor:pointer}
.err{background:#fde8e4;color:#8a2412;padding:10px 12px;border-radius:8px}.note{color:#6b5f5a;font-size:14px}
</style></head><body><main>
<?php if ($done === null): ?>
  <h1>Partages est déjà installé</h1>
  <p>Cette page ne sert plus. Pour recommencer l'installation, il faut d'abord supprimer le fichier <code>api/config.php</code> sur le serveur.</p>
  <p><a class="btn" href="../">Ouvrir Partages</a></p>
<?php elseif ($done): ?>
  <h1>Installation terminée</h1>
  <p>La base est prête et le compte administrateur <b><?= $h(strtolower($v['email'])) ?></b> est créé.</p>
  <p><a class="btn" href="../">Se connecter à Partages</a></p>
<?php elseif ($locked): ?>
  <h1>Installation verrouillée</h1>
  <p>Pour que personne d'autre que vous ne puisse installer Partages, cette page ne fonctionne qu'après un geste sur le serveur :</p>
  <ol>
    <li>Avec votre logiciel FTP (ou le gestionnaire de fichiers LWS), créez dans le dossier <code>api</code> un fichier vide nommé <code><?= $h(PX_INSTALL_KEY) ?></code> (sans extension).</li>
    <li>Rechargez cette page et remplissez le formulaire.</li>
  </ol>
  <p class="note">Le fichier est effacé automatiquement une fois l'installation réussie.</p>
<?php else: ?>
  <h1>Installer Partages</h1>
  <p class="note">Les informations de connexion se trouvent dans votre espace LWS, rubrique des bases de données. Elles restent sur votre serveur, dans <code>api/config.php</code>.</p>
  <?php if ($err): ?><p class="err"><?= $h($err) ?></p><?php endif; ?>
  <form method="post" autocomplete="off">
    <fieldset><legend>Base de données</legend>
      <label for="driver">Type</label><select id="driver" name="driver"><option value="mysql" <?= $v['driver'] === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB</option><option value="pgsql" <?= $v['driver'] === 'pgsql' ? 'selected' : '' ?>>PostgreSQL</option></select>
      <label for="host">Serveur</label><input id="host" name="host" value="<?= $h($v['host']) ?>" required>
      <label for="port">Port (laisser vide pour le port habituel)</label><input id="port" name="port" inputmode="numeric" value="<?= $h($v['port']) ?>">
      <label for="name">Nom de la base</label><input id="name" name="name" value="<?= $h($v['name']) ?>" required>
      <label for="user">Utilisateur</label><input id="user" name="user" value="<?= $h($v['user']) ?>" required>
      <label for="pass">Mot de passe de la base</label><input id="pass" name="pass" type="password" autocomplete="new-password">
    </fieldset>
    <fieldset><legend>Compte administrateur</legend>
      <label for="admin">Votre nom d'affichage</label><input id="admin" name="admin" value="<?= $h($v['admin']) ?>" maxlength="60" required>
      <label for="email">Votre e-mail (identifiant de connexion)</label><input id="email" name="email" type="email" value="<?= $h($v['email']) ?>" required>
      <label for="p1">Mot de passe (10 caractères minimum)</label><input id="p1" name="p1" type="password" minlength="10" autocomplete="new-password" required>
      <label for="p2">Mot de passe, à nouveau</label><input id="p2" name="p2" type="password" minlength="10" autocomplete="new-password" required>
    </fieldset>
    <fieldset><legend>Mentions légales (facultatif, modifiable ensuite dans config.php)</legend>
      <label for="editeur">Éditeur du site (votre nom ou celui de l'association)</label><input id="editeur" name="editeur" value="<?= $h($v['editeur']) ?>" maxlength="120">
      <label for="contact">E-mail pour les demandes RGPD</label><input id="contact" name="contact" type="email" value="<?= $h($v['contact']) ?>">
    </fieldset>
    <button>Installer</button>
  </form>
<?php endif; ?>
</main></body></html>
