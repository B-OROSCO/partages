<?php
// API Partages. Appels : index.php?a=<action>
//   GET  session | posts | post | photo | circles | reports | users
//   POST register | login | logout | save_post | delete_post | fav | report | moderate
//        circle_create | circle_join | circle_leave | circle_code | password | profile | delete_me | role
// Tout ce qui modifie passe par POST avec l'en-tête X-Partages: 1.
declare(strict_types=1);
require __DIR__ . '/lib.php';

$a = $_GET['a'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($a === 'session') {
    if (!px_installed()) px_json(['installed' => false, 'user' => null]);
    try { $u = px_user(); } catch (Throwable $e) { error_log('partages: ' . $e->getMessage()); px_fail('Erreur du serveur.', 500); }
    $c = px_config();
    px_json(['installed' => true, 'user' => $u, 'cats' => PX_CATS, 'reasons' => PX_REASONS, 'editeur' => $c['editeur'] ?? '', 'contact' => $c['contact'] ?? '']);
}
if (!px_installed()) px_fail('Application non installée.', 503);
const PX_GET = ['posts', 'post', 'photo', 'circles', 'reports', 'users'];
if (!in_array($a, PX_GET, true) && $method !== 'POST') px_fail('Méthode non autorisée.', 405);
if ($method !== 'GET') px_require_app_header();

try {
    switch ($a) {
        case 'posts': posts(px_user()); break;
        case 'post': px_json(['post' => post_full(px_user(), (int)($_GET['id'] ?? 0))]);
        case 'photo': photo(px_user()); break;
        case 'register': register(); break;
        case 'login': login(); break;
        case 'logout': px_logout_session(); px_json(['ok' => true]);
        case 'save_post': save_post(px_require_user()); break;
        case 'delete_post': delete_post(px_require_user()); break;
        case 'fav': fav(px_require_user()); break;
        case 'report': report(px_require_user()); break;
        case 'reports': reports(px_require_mod()); break;
        case 'moderate': moderate(px_require_mod()); break;
        case 'circles': circles(px_require_user()); break;
        case 'circle_create': circle_create(px_require_user()); break;
        case 'circle_join': circle_join(px_require_user()); break;
        case 'circle_leave': circle_leave(px_require_user()); break;
        case 'circle_code': circle_code(px_require_user()); break;
        case 'profile': profile(px_require_user()); break;
        case 'password': password(px_require_user()); break;
        case 'delete_me': delete_me(px_require_user()); break;
        case 'users': users(px_require_admin()); break;
        case 'role': role(px_require_admin()); break;
        default: px_fail('Action inconnue.', 404);
    }
} catch (Throwable $e) {
    error_log('partages: ' . $e->getMessage());
    px_fail('Erreur du serveur.', 500);
}

/* ---------- Comptes ---------- */

/** 10 essais ratés par quart d'heure et par adresse IP. */
function too_many_attempts(): bool {
    $db = px_db();
    $db->prepare('DELETE FROM px_attempts WHERE tried < ?')->execute([px_time(-900)]);
    $st = $db->prepare('SELECT COUNT(*) FROM px_attempts WHERE ip = ?');
    $st->execute([px_ip()]);
    return (int)$st->fetchColumn() >= 10;
}
function note_attempt(): void { px_db()->prepare('INSERT INTO px_attempts (ip, tried) VALUES (?, ?)')->execute([px_ip(), px_time()]); }

function register(): void {
    $b = px_body();
    $email = px_lower(px_text($b['email'] ?? '', 190));
    $name = px_text($b['name'] ?? '', 60);
    $pass = (string)($b['password'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) px_fail('Adresse e-mail non valide.');
    if ($name === '') px_fail('Indiquez votre prénom ou un nom d\'affichage.');
    if (strlen($pass) < 10) px_fail('Le mot de passe doit faire au moins 10 caractères.');
    if (empty($b['consent'])) px_fail('Merci d\'accepter les conditions d\'utilisation.');
    if (too_many_attempts()) px_fail('Trop d\'essais. Réessayez dans un quart d\'heure.', 429);
    note_attempt();
    $db = px_db();
    $st = $db->prepare('SELECT id FROM px_users WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) px_fail('Un compte existe déjà avec cette adresse. Connectez-vous.');
    $db->prepare("INSERT INTO px_users (email, pass, name, role, created) VALUES (?, ?, ?, 'user', ?)")->execute([$email, password_hash($pass, PASSWORD_DEFAULT), $name, px_time()]);
    px_login_session((int)$db->lastInsertId());
    px_json(['user' => px_user()]);
}
function login(): void {
    $b = px_body();
    $email = px_lower(px_text($b['email'] ?? '', 190));
    $pass = (string)($b['password'] ?? '');
    if (too_many_attempts()) px_fail('Trop d\'essais. Réessayez dans un quart d\'heure.', 429);
    $st = px_db()->prepare('SELECT id, pass FROM px_users WHERE email = ?');
    $st->execute([$email]);
    $u = $st->fetch();
    // Même travail que le compte existe ou non : la réponse ne trahit pas les adresses inscrites.
    $ok = password_verify($pass, $u ? $u['pass'] : '$2y$10$ISkokMByCulj6KoTybLLqOGKFkU.pgSC6Jjtkp9ZaVVUj06duze1m');
    if (!$u || !$ok) { note_attempt(); px_fail('E-mail ou mot de passe incorrect.', 401); }
    if (password_needs_rehash($u['pass'], PASSWORD_DEFAULT)) px_db()->prepare('UPDATE px_users SET pass = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
    px_login_session((int)$u['id']);
    px_json(['user' => px_user()]);
}
function profile(array $u): void {
    $name = px_text(px_body()['name'] ?? '', 60);
    if ($name === '') px_fail('Le nom ne peut pas être vide.');
    px_db()->prepare('UPDATE px_users SET name = ? WHERE id = ?')->execute([$name, $u['id']]);
    px_json(['user' => px_user()]);
}
function password(array $u): void {
    $b = px_body();
    $st = px_db()->prepare('SELECT pass FROM px_users WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)($b['old'] ?? ''), (string)$st->fetchColumn())) px_fail('Mot de passe actuel incorrect.');
    $new = (string)($b['new'] ?? '');
    if (strlen($new) < 10) px_fail('Le nouveau mot de passe doit faire au moins 10 caractères.');
    px_db()->prepare('UPDATE px_users SET pass = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    px_json(['ok' => true]);
}
function delete_me(array $u): void {
    $st = px_db()->prepare('SELECT pass FROM px_users WHERE id = ?');
    $st->execute([$u['id']]);
    if (!password_verify((string)(px_body()['password'] ?? ''), (string)$st->fetchColumn())) px_fail('Mot de passe incorrect.');
    if ($u['role'] === 'admin') {
        $n = px_db()->query("SELECT COUNT(*) FROM px_users WHERE role = 'admin'")->fetchColumn();
        if ((int)$n < 2) px_fail('Vous êtes le seul administrateur : nommez-en un autre avant de supprimer votre compte.');
    }
    px_delete_account($u['id']);
    px_logout_session();
    px_json(['ok' => true]);
}
function users(array $u): void {
    $rows = px_db()->query("SELECT id, email, name, role, created FROM px_users ORDER BY created DESC")->fetchAll();
    px_json(['users' => $rows]);
}
function role(array $u): void {
    $b = px_body();
    $role = in_array($b['role'] ?? '', ['user', 'moderator', 'admin'], true) ? $b['role'] : '';
    $email = px_lower(px_text($b['email'] ?? '', 190));
    if ($role === '') px_fail('Rôle inconnu.');
    $st = px_db()->prepare('SELECT id FROM px_users WHERE email = ?');
    $st->execute([$email]);
    $id = $st->fetchColumn();
    if (!$id) px_fail('Aucun compte avec cette adresse.');
    if ((int)$id === $u['id'] && $role !== 'admin') px_fail('Vous ne pouvez pas retirer votre propre rôle d\'administrateur.');
    px_db()->prepare('UPDATE px_users SET role = ? WHERE id = ?')->execute([$role, $id]);
    px_json(['ok' => true]);
}

/* ---------- Fiches ---------- */

function post_out(array $r, ?array $u, array $favs, bool $full): array {
    $p = [
        'id' => (int)$r['id'], 'type' => $r['type'], 'title' => $r['title'], 'cat' => $r['cat'], 'region' => $r['region'],
        'by' => $r['by_name'], 'time' => $r['time_txt'], 'serves' => $r['serves'] === null ? null : (int)$r['serves'],
        'photo' => $r['photo'] ? 'api/index.php?a=photo&id=' . (int)$r['id'] . '&v=' . substr($r['photo'], 0, 8) : '',
        'circle' => $r['circle_id'] === null ? null : ['id' => (int)$r['circle_id'], 'name' => $r['circle_name'] ?? ''],
        'status' => $r['status'], 'author' => $r['author_name'] ?? '', 'mine' => $u && (int)$r['user_id'] === $u['id'],
        'fav' => isset($favs[(int)$r['id']]), 'created' => $r['created'],
    ];
    if ($full) {
        $p['story'] = $r['story'];
        $p['ingredients'] = json_decode((string)$r['ingredients'], true) ?: [];
        $p['steps'] = json_decode((string)$r['steps'], true) ?: [];
        $p['body'] = $r['body'];
    } else {
        $p['excerpt'] = mb_substr($r['type'] === 'astuce' ? $r['body'] : $r['story'], 0, 140);
    }
    return $p;
}
function my_favs(?array $u): array {
    if (!$u) return [];
    $st = px_db()->prepare('SELECT post_id FROM px_favorites WHERE user_id = ?');
    $st->execute([$u['id']]);
    return array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
}

function posts(?array $u): void {
    [$where, $args] = px_visible_sql($u);
    $w = [$where];
    $type = $_GET['type'] ?? '';
    if (in_array($type, PX_TYPES, true)) { $w[] = 'p.type = ?'; $args[] = $type; }
    $cat = px_text($_GET['cat'] ?? '', 30);
    if ($cat !== '') { $w[] = 'p.cat = ?'; $args[] = $cat; }
    $region = px_text($_GET['region'] ?? '', 40);
    if ($region !== '') { $w[] = 'p.region = ?'; $args[] = $region; }
    $circle = (int)($_GET['circle'] ?? 0);
    if ($circle > 0) { $w[] = 'p.circle_id = ?'; $args[] = $circle; }
    if (!empty($_GET['fav']) && $u) { $w[] = 'p.id IN (SELECT post_id FROM px_favorites WHERE user_id = ?)'; $args[] = $u['id']; }
    if (!empty($_GET['mine']) && $u) { $w[] = 'p.user_id = ?'; $args[] = $u['id']; }
    $q = px_lower(px_text($_GET['q'] ?? '', 80));
    foreach (array_slice(array_filter(preg_split('/\s+/u', $q) ?: []), 0, 5) as $word) {
        $word = str_replace(['%', '_', '\\'], '', $word);
        if ($word === '') continue;
        $like = '%' . $word . '%';
        $w[] = "(LOWER(p.title) LIKE ? OR LOWER(p.by_name) LIKE ? OR LOWER(p.region) LIKE ? OR LOWER(p.story) LIKE ? OR LOWER(p.body) LIKE ? OR LOWER(p.ingredients) LIKE ?)";
        array_push($args, $like, $like, $like, $like, $like, $like);
    }
    $limit = 48;
    $offset = max(0, (int)($_GET['offset'] ?? 0));
    $st = px_db()->prepare(POST_SELECT . ' WHERE ' . implode(' AND ', $w) . " ORDER BY p.created DESC, p.id DESC LIMIT " . ($limit + 1) . " OFFSET $offset");
    $st->execute($args);
    $rows = $st->fetchAll();
    $favs = my_favs($u);
    $out = array_map(fn($r) => post_out($r, $u, $favs, false), array_slice($rows, 0, $limit));
    // Régions déjà utilisées, pour le filtre.
    [$vw, $va] = px_visible_sql($u);
    $rs = px_db()->prepare("SELECT DISTINCT p.region FROM px_posts p WHERE $vw AND p.region <> '' ORDER BY p.region");
    $rs->execute($va);
    px_json(['posts' => $out, 'more' => count($rows) > $limit, 'regions' => $rs->fetchAll(PDO::FETCH_COLUMN)]);
}
function load_post(?array $u, int $id): ?array {
    [$where, $args] = px_visible_sql($u);
    $st = px_db()->prepare(POST_SELECT . " WHERE p.id = ? AND $where");
    $st->execute(array_merge([$id], $args));
    return $st->fetch() ?: null;
}
function post_full(?array $u, int $id): array {
    $r = load_post($u, $id);
    if (!$r) px_fail('Fiche introuvable ou réservée à un cercle.', 404);
    return post_out($r, $u, my_favs($u), true);
}
function photo(?array $u): void {
    $r = load_post($u, (int)($_GET['id'] ?? 0));
    $f = $r && $r['photo'] && preg_match('/^[a-f0-9]{32}\.jpg$/', $r['photo']) ? px_photo_dir() . '/' . $r['photo'] : '';
    if ($f === '' || !is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: ' . ($r['circle_id'] === null ? 'public' : 'private') . ', max-age=31536000, immutable');
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}
/** Photo envoyée en data:image/jpeg;base64 (réduite par le navigateur) : vérifiée, puis enregistrée sous un nom aléatoire. */
function save_photo(string $data): string {
    if (!preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $data, $m)) px_fail('Photo : format non reconnu (JPEG attendu).');
    $bin = base64_decode($m[1], true);
    if ($bin === false || strlen($bin) > PX_MAX_PHOTO) px_fail('Photo trop lourde.');
    $info = @getimagesizefromstring($bin);
    if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] > 2000 || $info[1] > 2000) px_fail('Photo non valide.');
    $name = bin2hex(random_bytes(16)) . '.jpg';
    if (!is_dir(px_photo_dir())) px_init_data_dir();
    if (file_put_contents(px_photo_dir() . "/$name", $bin, LOCK_EX) === false) px_fail('Impossible d\'enregistrer la photo sur le serveur.', 500);
    return $name;
}
function save_post(array $u): void {
    $b = px_body();
    $db = px_db();
    $id = (int)($b['id'] ?? 0);
    $old = null;
    if ($id) {
        $st = $db->prepare('SELECT * FROM px_posts WHERE id = ?');
        $st->execute([$id]);
        $old = $st->fetch();
        if (!$old || ((int)$old['user_id'] !== $u['id'] && !px_is_mod($u)) || $old['status'] === 'removed') px_fail('Fiche introuvable.', 404);
    }
    $type = in_array($b['type'] ?? '', PX_TYPES, true) ? $b['type'] : px_fail('Type inconnu.');
    $title = px_text($b['title'] ?? '', 90);
    $by = px_text($b['by'] ?? '', 60);
    $cat = px_text($b['cat'] ?? '', 30);
    if ($title === '') px_fail('Il manque le titre.');
    if ($by === '') px_fail('Indiquez qui l\'a transmise.');
    if (!in_array($cat, PX_CATS[$type], true)) px_fail('Catégorie inconnue.');
    $ing = []; $steps = []; $body = ''; $serves = null; $time = '';
    if ($type === 'recette') {
        foreach (array_slice((array)($b['ingredients'] ?? []), 0, 60) as $i) {
            if (!is_array($i)) continue;
            $l = px_text($i['l'] ?? '', 120);
            if ($l === '') continue;
            $q = is_numeric($i['q'] ?? null) ? round((float)$i['q'], 3) : 0;
            $ing[] = ['q' => $q > 0 && $q < 100000 ? $q : 0, 'u' => px_text($i['u'] ?? '', 20), 'l' => $l];
        }
        foreach (array_slice((array)($b['steps'] ?? []), 0, 40) as $s) { $s = px_text($s, 1000, true); if ($s !== '') $steps[] = $s; }
        if (!$ing) px_fail('Il manque les ingrédients.');
        $serves = max(1, min(50, (int)($b['serves'] ?? 4)));
        $time = px_text($b['time'] ?? '', 30);
    } else {
        $body = px_text($b['body'] ?? '', 2000, true);
        if ($body === '') px_fail('Il manque le texte de l\'astuce.');
    }
    $circle = null;
    if (!empty($b['circle'])) {
        $circle = (int)$b['circle'];
        if (!in_array($circle, px_my_circles($u), true) && !($old && (int)$old['circle_id'] === $circle)) px_fail('Vous ne faites pas partie de ce cercle.');
    }
    $photo = $old['photo'] ?? null;
    $drop = null;
    if (isset($b['photo']) && is_string($b['photo'])) {
        if ($b['photo'] === '') { $drop = $photo; $photo = null; }
        elseif (strpos($b['photo'], 'data:') === 0) { $drop = $photo; $photo = save_photo($b['photo']); }
    }
    $vals = [$type, $title, $cat, px_text($b['region'] ?? '', 40), $by, px_text($b['story'] ?? '', 800, true), $time, $serves,
        json_encode($ing, JSON_UNESCAPED_UNICODE), json_encode($steps, JSON_UNESCAPED_UNICODE), $body, $photo, $circle, px_time()];
    if ($old) {
        $db->prepare('UPDATE px_posts SET type = ?, title = ?, cat = ?, region = ?, by_name = ?, story = ?, time_txt = ?, serves = ?, ingredients = ?, steps = ?, body = ?, photo = ?, circle_id = ?, updated = ? WHERE id = ?')
            ->execute(array_merge($vals, [$id]));
    } else {
        $db->prepare('INSERT INTO px_posts (type, title, cat, region, by_name, story, time_txt, serves, ingredients, steps, body, photo, circle_id, updated, user_id, status, created) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute(array_merge($vals, [$u['id'], 'published', px_time()]));
        $id = (int)$db->lastInsertId();
    }
    if ($drop && preg_match('/^[a-f0-9]{32}\.jpg$/', $drop)) @unlink(px_photo_dir() . "/$drop");
    px_json(['post' => post_full($u, $id)]);
}
function delete_post(array $u): void {
    $id = (int)(px_body()['id'] ?? 0);
    $st = px_db()->prepare('SELECT user_id, photo FROM px_posts WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r || ((int)$r['user_id'] !== $u['id'] && !px_is_mod($u))) px_fail('Fiche introuvable.', 404);
    $db = px_db();
    $db->prepare('DELETE FROM px_favorites WHERE post_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM px_reports WHERE post_id = ?')->execute([$id]);
    $db->prepare('DELETE FROM px_posts WHERE id = ?')->execute([$id]);
    if ($r['photo'] && preg_match('/^[a-f0-9]{32}\.jpg$/', $r['photo'])) @unlink(px_photo_dir() . '/' . $r['photo']);
    px_json(['ok' => true]);
}
function fav(array $u): void {
    $b = px_body();
    $id = (int)($b['id'] ?? 0);
    if (!load_post($u, $id)) px_fail('Fiche introuvable.', 404);
    $db = px_db();
    $db->prepare('DELETE FROM px_favorites WHERE user_id = ? AND post_id = ?')->execute([$u['id'], $id]);
    if (!empty($b['on'])) $db->prepare('INSERT INTO px_favorites (user_id, post_id, created) VALUES (?, ?, ?)')->execute([$u['id'], $id, px_time()]);
    px_json(['fav' => !empty($b['on'])]);
}

/* ---------- Signalements et modération ---------- */

function report(array $u): void {
    $b = px_body();
    $id = (int)($b['id'] ?? 0);
    $reason = in_array($b['reason'] ?? '', PX_REASONS, true) ? $b['reason'] : 'Autre';
    $r = load_post($u, $id);
    if (!$r) px_fail('Fiche introuvable.', 404);
    if ((int)$r['user_id'] === $u['id']) px_fail('Vous ne pouvez pas signaler votre propre fiche.');
    $db = px_db();
    $st = $db->prepare('SELECT id FROM px_reports WHERE post_id = ? AND user_id = ?');
    $st->execute([$id, $u['id']]);
    if (!$st->fetch()) $db->prepare('INSERT INTO px_reports (post_id, user_id, reason, note, created) VALUES (?, ?, ?, ?, ?)')->execute([$id, $u['id'], $reason, px_text($b['note'] ?? '', 300), px_time()]);
    $n = $db->prepare("SELECT COUNT(*) FROM px_reports WHERE post_id = ? AND status = 'open'");
    $n->execute([$id]);
    if ((int)$n->fetchColumn() >= PX_HIDE_AT) $db->prepare("UPDATE px_posts SET status = 'hidden' WHERE id = ? AND status = 'published'")->execute([$id]);
    px_json(['ok' => true]);
}
function reports(array $u): void {
    $st = px_db()->query("SELECT r.post_id, r.reason, r.note, r.created, p.title, p.status, p.type FROM px_reports r JOIN px_posts p ON p.id = r.post_id WHERE r.status = 'open' ORDER BY r.created");
    $by = [];
    foreach ($st as $r) {
        $k = (int)$r['post_id'];
        $by[$k] ??= ['id' => $k, 'title' => $r['title'], 'type' => $r['type'], 'status' => $r['status'], 'reports' => []];
        $by[$k]['reports'][] = ['reason' => $r['reason'], 'note' => $r['note'], 'created' => $r['created']];
    }
    px_json(['items' => array_values($by)]);
}
function moderate(array $u): void {
    $b = px_body();
    $id = (int)($b['id'] ?? 0);
    $keep = ($b['decision'] ?? '') === 'keep';
    $db = px_db();
    $db->prepare("UPDATE px_reports SET status = ?, decided_by = ? WHERE post_id = ? AND status = 'open'")->execute([$keep ? 'kept' : 'removed', $u['id'], $id]);
    $db->prepare('UPDATE px_posts SET status = ? WHERE id = ?')->execute([$keep ? 'published' : 'removed', $id]);
    px_json(['ok' => true]);
}

/* ---------- Cercles familiaux ---------- */

function circles(array $u): void {
    $st = px_db()->prepare('SELECT c.id, c.name, c.code, m.role, (SELECT COUNT(*) FROM px_members x WHERE x.circle_id = c.id) AS members FROM px_circles c JOIN px_members m ON m.circle_id = c.id AND m.user_id = ? ORDER BY c.name');
    $st->execute([$u['id']]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $mem = px_db()->prepare('SELECT u.name, m.role FROM px_members m JOIN px_users u ON u.id = m.user_id WHERE m.circle_id = ? ORDER BY u.name');
        $mem->execute([$r['id']]);
        $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'code' => $r['code'], 'keeper' => $r['role'] === 'keeper', 'count' => (int)$r['members'], 'members' => $mem->fetchAll()];
    }
    px_json(['circles' => $out]);
}
function circle_create(array $u): void {
    $name = px_text(px_body()['name'] ?? '', 60);
    if ($name === '') px_fail('Donnez un nom au cercle, par exemple « Famille Martin ».');
    $db = px_db();
    $db->beginTransaction();
    $db->prepare('INSERT INTO px_circles (name, code, owner_id, created) VALUES (?, ?, ?, ?)')->execute([$name, px_new_code(), $u['id'], px_time()]);
    $id = (int)$db->lastInsertId();
    $db->prepare("INSERT INTO px_members (circle_id, user_id, role) VALUES (?, ?, 'keeper')")->execute([$id, $u['id']]);
    $db->commit();
    circles($u);
}
function circle_join(array $u): void {
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)(px_body()['code'] ?? '')));
    if (strlen($code) !== 8) px_fail('Le code d\'invitation compte 8 caractères, par exemple ABCD-2345.');
    if (too_many_attempts()) px_fail('Trop d\'essais. Réessayez dans un quart d\'heure.', 429);
    $st = px_db()->prepare('SELECT id FROM px_circles WHERE code = ?');
    $st->execute([substr($code, 0, 4) . '-' . substr($code, 4)]);
    $id = $st->fetchColumn();
    if (!$id) { note_attempt(); px_fail('Aucun cercle avec ce code.'); }
    if (!in_array((int)$id, px_my_circles($u), true)) px_db()->prepare("INSERT INTO px_members (circle_id, user_id, role) VALUES (?, ?, 'member')")->execute([$id, $u['id']]);
    circles($u);
}
function circle_leave(array $u): void {
    $id = (int)(px_body()['id'] ?? 0);
    $db = px_db();
    $db->prepare('DELETE FROM px_members WHERE circle_id = ? AND user_id = ?')->execute([$id, $u['id']]);
    $st = $db->prepare('SELECT COUNT(*) FROM px_members WHERE circle_id = ?');
    $st->execute([$id]);
    $left = (int)$st->fetchColumn();
    if ($left === 0) {
        // Plus personne : le cercle et ses fiches disparaissent.
        $ph = $db->prepare('SELECT photo FROM px_posts WHERE circle_id = ? AND photo IS NOT NULL');
        $ph->execute([$id]);
        foreach ($ph->fetchAll(PDO::FETCH_COLUMN) as $p) if (preg_match('/^[a-f0-9]{32}\.jpg$/', (string)$p)) @unlink(px_photo_dir() . "/$p");
        $db->prepare('DELETE FROM px_favorites WHERE post_id IN (SELECT id FROM px_posts WHERE circle_id = ?)')->execute([$id]);
        $db->prepare('DELETE FROM px_reports WHERE post_id IN (SELECT id FROM px_posts WHERE circle_id = ?)')->execute([$id]);
        $db->prepare('DELETE FROM px_posts WHERE circle_id = ?')->execute([$id]);
        $db->prepare('DELETE FROM px_circles WHERE id = ?')->execute([$id]);
    } else {
        // Le cercle garde toujours un gardien.
        $k = $db->prepare("SELECT COUNT(*) FROM px_members WHERE circle_id = ? AND role = 'keeper'");
        $k->execute([$id]);
        if ((int)$k->fetchColumn() === 0) {
            $f = $db->prepare('SELECT user_id FROM px_members WHERE circle_id = ? ORDER BY user_id LIMIT 1');
            $f->execute([$id]);
            $db->prepare("UPDATE px_members SET role = 'keeper' WHERE circle_id = ? AND user_id = ?")->execute([$id, $f->fetchColumn()]);
        }
    }
    circles($u);
}
function circle_code(array $u): void {
    $id = (int)(px_body()['id'] ?? 0);
    $st = px_db()->prepare("SELECT 1 FROM px_members WHERE circle_id = ? AND user_id = ? AND role = 'keeper'");
    $st->execute([$id, $u['id']]);
    if (!$st->fetch()) px_fail('Seul le gardien du cercle peut changer le code.', 403);
    px_db()->prepare('UPDATE px_circles SET code = ? WHERE id = ?')->execute([px_new_code(), $id]);
    circles($u);
}
