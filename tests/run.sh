#!/bin/sh
# Tests de l'API : copie le site dans un dossier temporaire, l'installe sur SQLite,
# lance le serveur PHP intégré et joue les parcours principaux (tests/api_test.php).
# Autre base : PX_DB=mysql ou PX_DB=pgsql, avec PX_DB_HOST, PX_DB_PORT, PX_DB_NAME, PX_DB_USER, PX_DB_PASS (base vide).
set -e
cd "$(dirname "$0")/.."
for f in public/api/*.php tests/*.php; do php -l "$f" > /dev/null; done
TMP=$(mktemp -d)
cp -R public/. "$TMP/"
rm -f "$TMP/api/config.php"; rm -rf "$TMP/api/data"
php -r '
require $argv[1] . "/api/lib.php";
$drv = getenv("PX_DB") ?: "sqlite";
$conf = $drv === "sqlite" ? ["driver" => "sqlite", "name" => $argv[1] . "/api/data/test.sqlite"]
    : ["driver" => $drv, "host" => getenv("PX_DB_HOST") ?: "127.0.0.1", "port" => getenv("PX_DB_PORT") ?: "", "name" => getenv("PX_DB_NAME") ?: "partages", "user" => getenv("PX_DB_USER") ?: "root", "pass" => getenv("PX_DB_PASS") ?: ""];
$conf += ["editeur" => "Test", "contact" => "rgpd@example.org"];
px_init_data_dir();
$pdo = px_connect($conf);
if ($drv !== "sqlite") foreach (["px_users", "px_circles", "px_members", "px_posts", "px_favorites", "px_reports", "px_attempts"] as $t) $pdo->exec("DROP TABLE IF EXISTS $t");
foreach (px_schema($drv) as $sql) $pdo->exec($sql);
$pdo->prepare("INSERT INTO px_users (email, pass, name, role, created) VALUES (?, ?, ?, ?, ?)")->execute(["admin@example.org", password_hash("motdepasse-admin", PASSWORD_DEFAULT), "Admin", "admin", px_time()]);
touch(px_data_dir() . "/.schema-" . PX_SCHEMA);
echo "Base de test : $drv\n";
file_put_contents($argv[1] . "/api/config.php", "<?php\nreturn " . var_export($conf, true) . ";\n");
' "$TMP"
PORT=${PORT:-8765}
php -S 127.0.0.1:$PORT -t "$TMP" > "$TMP/server.log" 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1
php tests/api_test.php "http://127.0.0.1:$PORT" || { cat "$TMP/server.log"; ls "$TMP/api/data"; exit 1; }
