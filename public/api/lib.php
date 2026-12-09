<?php
// Outils communs de l'API Partages : configuration, base de données, session, réponses JSON.
// Compatible PHP 7.4 et plus.

declare(strict_types=1);
error_reporting(E_ALL);
ini_set('display_errors', '0');

const PX_SCHEMA = 1;
const PX_IDLE = 30 * 86400;          // déconnexion après 30 jours sans activité
const PX_MAX_SESSION = 180 * 86400;  // et au plus tard 6 mois après la connexion
const PX_HIDE_AT = 3;                // fiche masquée en attendant un modérateur à partir de 3 signalements
const PX_MAX_PHOTO = 1500 * 1024;    // photo déjà réduite par le navigateur
const PX_TYPES = ['recette', 'astuce'];
const PX_CATS = [
    'recette' => ['Entrées', 'Soupes', 'Plats mijotés', 'Plats', 'Légumes', 'Desserts', 'Gâteaux', 'Conserves', 'Boissons'],
    'astuce' => ['Cuisine', 'Maison', 'Jardin', 'Couture', 'Bricolage', 'Santé douce'],
];
const PX_REASONS = ['Dangereux', 'Offensant', 'Copié sans accord', 'Spam', 'Autre'];
/** Fichier à déposer soi-même par FTP dans api/ pour autoriser install.php (jamais publié par GitHub). */
const PX_INSTALL_KEY = 'AUTORISER-INSTALLATION';

function px_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function px_fail(string $msg, int $code = 400): void { px_json(['erreur' => $msg], $code); }

function px_config_path(): string { return __DIR__ . '/config.php'; }
function px_installed(): bool { return is_file(px_config_path()); }
function px_config(): array { static $c = null; if ($c === null) $c = require px_config_path(); return $c; }

/** Chaîne de connexion PDO : MySQL / MariaDB, PostgreSQL, ou SQLite (essais en local et tests). */
function px_dsn(array $c): string {
    $drv = $c['driver'] ?? 'mysql';
    if ($drv === 'sqlite') return 'sqlite:' . $c['name'];
    $port = !empty($c['port']) ? ';port=' . (int)$c['port'] : '';
    return $drv === 'pgsql'
        ? "pgsql:host={$c['host']}{$port};dbname={$c['name']}"
        : "mysql:host={$c['host']}{$port};dbname={$c['name']};charset=utf8mb4";
}
/** Pilote PostgreSQL disponible : 'pdo' (pdo_pgsql), 'natif' (extension pgsql) ou ''. */
function px_pg_mode(): string {
    if (in_array('pgsql', PDO::getAvailableDrivers(), true)) return 'pdo';
    return function_exists('pg_connect') ? 'natif' : '';
}
/** @return PDO|PxPg */
function px_connect(array $c) {
    $drv = $c['driver'] ?? 'mysql';
    if ($drv === 'pgsql' && px_pg_mode() === 'natif') return new PxPg($c);
    $pdo = new PDO(px_dsn($c), $c['user'] ?? null, $c['pass'] ?? null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 8,
    ]);
    if ($drv === 'pgsql') $pdo->exec("SET client_encoding TO 'UTF8'");
    if ($drv === 'sqlite') $pdo->exec('PRAGMA foreign_keys = ON');
    return $pdo;
}

/**
 * PostgreSQL par l'extension pgsql classique, quand l'hébergeur ne fournit pas pdo_pgsql.
 * Imite la petite partie de PDO dont l'API a besoin (prepare, execute, fetch…).
 */
class PxPg {
    private $cx;
    public function __construct(array $c) {
        $q = fn($v) => "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string)$v) . "'";
        $dsn = 'host=' . $q($c['host']) . (!empty($c['port']) ? ' port=' . (int)$c['port'] : '') . ' dbname=' . $q($c['name']) . ' user=' . $q($c['user']) . ' password=' . $q($c['pass']) . " connect_timeout=8 options='--client_encoding=UTF8'";
        $this->cx = @pg_connect($dsn, PGSQL_CONNECT_FORCE_NEW);
        if (!$this->cx) throw new PDOException('Connexion PostgreSQL impossible.');
    }
    public function prepare(string $sql): PxPgStmt { return new PxPgStmt($this->cx, $sql); }
    public function query(string $sql): PxPgStmt { $st = $this->prepare($sql); $st->execute(); return $st; }
    public function exec(string $sql): int { return $this->query($sql)->rowCount(); }
    public function beginTransaction(): bool { $this->exec('BEGIN'); return true; }
    public function commit(): bool { $this->exec('COMMIT'); return true; }
    public function rollBack(): bool { $this->exec('ROLLBACK'); return true; }
    public function lastInsertId() { return $this->query('SELECT LASTVAL()')->fetchColumn(); }
}
class PxPgStmt implements IteratorAggregate {
    private $cx; private $sql; private $res = null;
    public function __construct($cx, string $sql) {
        $this->cx = $cx;
        // Les ? deviennent $1, $2… (hors des chaînes entre apostrophes).
        $n = 0; $out = ''; $in = false;
        for ($i = 0, $l = strlen($sql); $i < $l; $i++) {
            $ch = $sql[$i];
            if ($ch === "'") $in = !$in;
            $out .= (!$in && $ch === '?') ? '$' . (++$n) : $ch;
        }
        $this->sql = $out;
    }
    public function execute(array $params = []): bool {
        $params = array_map(fn($v) => is_bool($v) ? ($v ? 't' : 'f') : $v, array_values($params));
        $this->res = @pg_query_params($this->cx, $this->sql, $params);
        if ($this->res === false) throw new PDOException('PostgreSQL : ' . pg_last_error($this->cx));
        return true;
    }
    public function fetch() { $r = $this->res ? pg_fetch_assoc($this->res) : false; return $r === null ? false : $r; }
    public function fetchColumn() { $r = $this->res ? pg_fetch_row($this->res) : false; return $r ? $r[0] : false; }
    public function fetchAll($mode = null): array {
        if (!$this->res) return [];
        if ($mode === PDO::FETCH_COLUMN) return pg_fetch_all_columns($this->res, 0) ?: [];
        return pg_fetch_all($this->res) ?: [];
    }
    public function rowCount(): int { return $this->res ? pg_affected_rows($this->res) : 0; }
    public function getIterator(): Iterator { return new ArrayIterator($this->fetchAll()); }
}

/** @return PDO|PxPg */
function px_db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = px_connect(px_config());
    // Mise à jour des tables après une nouvelle version (une seule fois par version).
    $mark = px_data_dir() . '/.schema-' . PX_SCHEMA;
    if (!is_file($mark)) { foreach (px_schema(px_driver()) as $sql) $pdo->exec($sql); @touch($mark); }
    return $pdo;
}
function px_driver(): string { $d = px_config()['driver'] ?? 'mysql'; return in_array($d, ['pgsql', 'sqlite'], true) ? $d : 'mysql'; }
/** Heure au format SQL, calculée en PHP pour rester identique sur toutes les bases. */
function px_time(int $offset = 0): string { return date('Y-m-d H:i:s', time() + $offset); }
function px_data_dir(): string { return __DIR__ . '/data'; }
function px_photo_dir(): string { return px_data_dir() . '/photos'; }
/** Prépare le dossier de données, protégé du web. */
function px_init_data_dir(): void {
    $dir = px_data_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0750)) throw new RuntimeException('Impossible de créer le dossier api/data sur le serveur.');
    if (!is_dir(px_photo_dir()) && !@mkdir(px_photo_dir(), 0750)) throw new RuntimeException('Impossible de créer le dossier api/data/photos.');
    file_put_contents("$dir/.htaccess", "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    file_put_contents("$dir/index.html", '');
}

function px_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function px_cookie_params(): array {
    return ['lifetime' => PX_MAX_SESSION, 'path' => '/', 'secure' => px_https(), 'httponly' => true, 'samesite' => 'Lax'];
}
function px_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');   // refuse un identifiant de session inventé
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)PX_IDLE);
    // Sessions rangées dans api/data/sessions : sur un hébergement mutualisé, le dossier commun est vidé trop tôt.
    $sd = px_data_dir() . '/sessions';
    if (is_dir(px_data_dir()) && (is_dir($sd) || @mkdir($sd, 0700))) session_save_path($sd);
    session_name('partages_sid');
    session_set_cookie_params(px_cookie_params());
    session_start();
    $now = time();
    if (!empty($_SESSION['uid']) && ($now - (int)($_SESSION['seen'] ?? 0) > PX_IDLE || $now - (int)($_SESSION['since'] ?? 0) > PX_MAX_SESSION)) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    if (!empty($_SESSION['uid'])) $_SESSION['seen'] = $now;
}
/** Ouvre la session de l'utilisateur (nouvel identifiant, contre la fixation de session). */
function px_login_session(int $uid): void {
    px_session();
    session_regenerate_id(true);
    $_SESSION = ['uid' => $uid, 'since' => time(), 'seen' => time()];
}
function px_logout_session(): void {
    px_session();
    $_SESSION = [];
    session_destroy();
    $c = px_cookie_params();
    unset($c['lifetime']);
    setcookie('partages_sid', '', ['expires' => time() - 3600] + $c);
}
/** Les requêtes qui modifient doivent venir de l'application (en-tête impossible à poser depuis un autre site). */
function px_require_app_header(): void {
    if (($_SERVER['HTTP_X_PARTAGES'] ?? '') !== '1') px_fail('Requête refusée.', 403);
}
function px_user(): ?array {
    px_session();
    if (empty($_SESSION['uid'])) return null;
    $st = px_db()->prepare('SELECT id, email, name, role FROM px_users WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    $u = $st->fetch();
    if (!$u) return null;
    $u['id'] = (int)$u['id'];
    return $u;
}
function px_require_user(): array {
    $u = px_user();
    if (!$u) px_fail('Connexion requise.', 401);
    return $u;
}
function px_is_mod(?array $u): bool { return $u && in_array($u['role'], ['moderator', 'admin'], true); }
function px_require_mod(): array { $u = px_require_user(); if (!px_is_mod($u)) px_fail('Réservé aux modérateurs.', 403); return $u; }
function px_require_admin(): array { $u = px_require_user(); if ($u['role'] !== 'admin') px_fail('Réservé à l\'administrateur.', 403); return $u; }

function px_body(): array {
    $raw = file_get_contents('php://input') ?: '';
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
/** Texte saisi : sans caractères de contrôle (sauf retour à la ligne), espaces en trop retirés, longueur bornée. */
function px_text($s, int $max, bool $multi = false): string {
    $s = (string)$s;
    if (!mb_check_encoding($s, 'UTF-8')) $s = '';
    $s = preg_replace($multi ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', str_replace("\r\n", "\n", $s)) ?? '';
    $s = trim($s);
    return mb_strlen($s) > $max ? mb_substr($s, 0, $max) : $s;
}
function px_lower(string $s): string { return mb_strtolower($s, 'UTF-8'); }
function px_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }

/** Tables de l'application (préfixe px_ pour cohabiter avec d'autres sites dans la même base). */
function px_schema(string $drv): array {
    $pg = $drv === 'pgsql'; $lite = $drv === 'sqlite';
    $id = $pg ? 'SERIAL PRIMARY KEY' : ($lite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY');
    $text = $pg || $lite ? 'TEXT' : 'MEDIUMTEXT';
    $ts = $pg ? 'TIMESTAMP' : ($lite ? 'TEXT' : 'DATETIME');
    $end = $pg || $lite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $sql = [
        "CREATE TABLE IF NOT EXISTS px_users (
            id $id,
            email VARCHAR(190) NOT NULL UNIQUE,
            pass VARCHAR(255) NOT NULL,
            name VARCHAR(60) NOT NULL,
            role VARCHAR(10) NOT NULL DEFAULT 'user',
            created $ts NOT NULL
        )$end",
        "CREATE TABLE IF NOT EXISTS px_circles (
            id $id,
            name VARCHAR(60) NOT NULL,
            code VARCHAR(16) NOT NULL UNIQUE,
            owner_id INT NOT NULL,
            created $ts NOT NULL
        )$end",
        "CREATE TABLE IF NOT EXISTS px_members (
            circle_id INT NOT NULL,
            user_id INT NOT NULL,
            role VARCHAR(10) NOT NULL DEFAULT 'member',
            PRIMARY KEY (circle_id, user_id)
        )$end",
        "CREATE TABLE IF NOT EXISTS px_posts (
            id $id,
            user_id INT NOT NULL,
            type VARCHAR(10) NOT NULL,
            title VARCHAR(90) NOT NULL,
            cat VARCHAR(30) NOT NULL,
            region VARCHAR(40) NOT NULL DEFAULT '',
            by_name VARCHAR(60) NOT NULL,
            story $text NOT NULL,
            time_txt VARCHAR(30) NOT NULL DEFAULT '',
            serves INT NULL,
            ingredients $text NOT NULL,
            steps $text NOT NULL,
            body $text NOT NULL,
            photo VARCHAR(40) NULL,
            circle_id INT NULL,
            status VARCHAR(10) NOT NULL DEFAULT 'published',
            created $ts NOT NULL,
            updated $ts NOT NULL
        )$end",
        "CREATE TABLE IF NOT EXISTS px_favorites (
            user_id INT NOT NULL,
            post_id INT NOT NULL,
            created $ts NOT NULL,
            PRIMARY KEY (user_id, post_id)
        )$end",
        "CREATE TABLE IF NOT EXISTS px_reports (
            id $id,
            post_id INT NOT NULL,
            user_id INT NOT NULL,
            reason VARCHAR(30) NOT NULL,
            note VARCHAR(300) NOT NULL DEFAULT '',
            status VARCHAR(10) NOT NULL DEFAULT 'open',
            decided_by INT NULL,
            created $ts NOT NULL,
            UNIQUE (post_id, user_id)
        )$end",
        "CREATE TABLE IF NOT EXISTS px_attempts (
            ip VARCHAR(45) NOT NULL,
            tried $ts NOT NULL
        )$end",
    ];
    // Index à part ; MySQL 5.7/8 ne connaît pas CREATE INDEX IF NOT EXISTS : on s'en passe là-bas.
    if ($drv !== 'mysql') {
        $sql[] = 'CREATE INDEX IF NOT EXISTS px_posts_created ON px_posts (created)';
        $sql[] = 'CREATE INDEX IF NOT EXISTS px_posts_circle ON px_posts (circle_id)';
        $sql[] = 'CREATE INDEX IF NOT EXISTS px_members_user ON px_members (user_id)';
        $sql[] = 'CREATE INDEX IF NOT EXISTS px_attempts_ip ON px_attempts (ip, tried)';
    }
    return $sql;
}

/** Identifiants des cercles dont l'utilisateur est membre. */
function px_my_circles(?array $u): array {
    if (!$u) return [];
    $st = px_db()->prepare('SELECT circle_id FROM px_members WHERE user_id = ?');
    $st->execute([$u['id']]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}
/** Condition SQL « fiche visible par cet utilisateur » et ses paramètres. */
function px_visible_sql(?array $u): array {
    if (px_is_mod($u)) return ["p.status <> 'removed' AND (p.circle_id IS NULL OR p.user_id = ? OR p.circle_id IN (SELECT circle_id FROM px_members WHERE user_id = ?) OR p.status = 'hidden')", [$u['id'], $u['id']]];
    if ($u) return ["((p.status = 'published' AND (p.circle_id IS NULL OR p.circle_id IN (SELECT circle_id FROM px_members WHERE user_id = ?))) OR (p.user_id = ? AND p.status <> 'removed'))", [$u['id'], $u['id']]];
    return ["p.status = 'published' AND p.circle_id IS NULL", []];
}

/** Code d'invitation lisible (sans 0/O ni 1/I). */
function px_new_code(): string {
    $a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $s = '';
    for ($i = 0; $i < 8; $i++) $s .= $a[random_int(0, strlen($a) - 1)];
    return substr($s, 0, 4) . '-' . substr($s, 4);
}

/** Supprime un compte : ses fiches, photos, favoris, signalements et cercles dont il est le seul membre. */
function px_delete_account(int $id): void {
    $db = px_db();
    $st = $db->prepare('SELECT photo FROM px_posts WHERE user_id = ? AND photo IS NOT NULL');
    $st->execute([$id]);
    $photos = $st->fetchAll(PDO::FETCH_COLUMN);
    $db->beginTransaction();
    $db->prepare('DELETE FROM px_favorites WHERE user_id = ? OR post_id IN (SELECT id FROM px_posts WHERE user_id = ?)')->execute([$id, $id]);
    $db->prepare('DELETE FROM px_reports WHERE user_id = ? OR post_id IN (SELECT id FROM px_posts WHERE user_id = ?)')->execute([$id, $id]);
    $db->prepare('DELETE FROM px_posts WHERE user_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM px_members WHERE user_id = ?')->execute([$id]);
    $db->prepare('UPDATE px_posts SET circle_id = NULL, status = \'removed\' WHERE circle_id IN (SELECT id FROM px_circles WHERE id NOT IN (SELECT circle_id FROM px_members))')->execute();
    $db->prepare('DELETE FROM px_circles WHERE id NOT IN (SELECT circle_id FROM px_members)')->execute();
    $db->prepare('DELETE FROM px_users WHERE id = ?')->execute([$id]);
    $db->commit();
    foreach ($photos as $p) if (preg_match('/^[a-f0-9]{32}\.jpg$/', (string)$p)) @unlink(px_photo_dir() . "/$p");
}

/** Lecture d'une fiche avec le nom de son cercle et de son auteur. */
const POST_SELECT = 'SELECT p.*, c.name AS circle_name, u.name AS author_name FROM px_posts p LEFT JOIN px_circles c ON c.id = p.circle_id LEFT JOIN px_users u ON u.id = p.user_id';
