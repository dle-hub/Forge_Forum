<?php
/*
=====================================================
 Forge Forum Engine — AJAX @Mention Kullanıcı Arama
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_mention_search
 Kullanım: editörde "@" yazılınca öneri listesi için
=====================================================
*/
if( !defined( 'DATALIFEENGINE' ) ) die( "Hacking attempt!" );

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/permission_helpers.php');
header('Content-Type: application/json; charset=utf-8');

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'users' => []]);
    exit;
}

if (!$is_logged) {
    echo json_encode(['success' => false, 'users' => []]);
    exit;
}
$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['success' => false, 'users' => []]);
    exit;
}

$forum_cfg = forum_get_settings(['enable_mentions' => 1]);
if (empty($forum_cfg['enable_mentions'])) {
    echo json_encode(['success' => false, 'users' => []]);
    exit;
}

$q = isset($_POST['q']) ? trim((string) $_POST['q']) : '';
if ($q !== '' && $q[0] === '@') {
    $q = substr($q, 1);
}
// Mention deseniyle uyumlu karakterler dışındakileri temizle
$q = preg_replace('/[^a-zA-Z0-9_\-\.ğüşöçİĞÜŞÖÇ]/u', '', $q);
if ($q === '') {
    echo json_encode(['success' => true, 'users' => []]);
    exit;
}

$like = $db->safesql(str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q));

$users = [];
$db->query(
    "SELECT user_id, name, foto FROM " .
        USERPREFIX .
        "_users WHERE name LIKE '{$like}%' AND banned != 'yes' ORDER BY name ASC LIMIT 8",
);
while ($r = $db->get_row()) {
    $name = stripslashes((string) $r['name']);
    $foto = stripslashes((string) ($r['foto'] ?? ''));
    $avatar = '';
    if ($foto !== '') {
        if (filter_var($foto, FILTER_VALIDATE_EMAIL)) {
            $avatar = 'https://www.gravatar.com/avatar/' . md5(strtolower(trim($foto))) . '?s=40';
        } elseif (strpos($foto, '//') === 0 || strpos($foto, 'http') === 0) {
            $avatar = $foto;
        } else {
            $avatar = $config['http_home_url'] . 'uploads/fotos/' . $foto;
        }
    }
    $users[] = [
        'id'     => intval($r['user_id']),
        'name'   => $name,
        'avatar' => $avatar,
    ];
}

echo json_encode(['success' => true, 'users' => $users]);
exit;
