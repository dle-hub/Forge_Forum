<?php
/*
=====================================================
 Forge Forum Engine — AJAX Okundu İşaretle
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_read
=====================================================
*/
if (!defined('DATALIFEENGINE')) die("Hacking attempt!");

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/permission_helpers.php');
header('Content-Type: application/json; charset=utf-8');

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Plugin disabled']);
    exit;
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(false);

if (!$is_logged) {
    echo json_encode(['success' => false, 'message' => $lang['forum_ajax_login']]);
    exit;
}
$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['success' => false, 'message' => $lang['forum_ajax_csrf']]);
    exit;
}

$uid = intval($member_id['user_id'] ?? 0);
$cat_id = isset($_POST['cat_id']) ? intval($_POST['cat_id']) : 0;
$cat_where = forum_cat_access_where('c');
$topic_where = forum_topic_access_where('t');

if ($cat_id > 0) {
    if (!forum_category_access_allowed($cat_id)) {
        echo json_encode(['success' => false, 'message' => $lang['forum_access_denied']]);
        exit;
    }
    $db->query(
        "INSERT INTO " . PREFIX . "_forum_readlog (user_id, topic_id, last_read_post, date)
         SELECT '{$uid}', t.id, t.last_post_id, NOW()
         FROM " . PREFIX . "_forum_topics t
         INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
         WHERE t.cat_id = '{$cat_id}' AND t.is_deleted = 0 AND t.is_approved = 1 AND {$cat_where} AND {$topic_where}
         ON DUPLICATE KEY UPDATE last_read_post = VALUES(last_read_post), date = NOW()"
    );
} else {
    $db->query(
        "INSERT INTO " . PREFIX . "_forum_readlog (user_id, topic_id, last_read_post, date)
         SELECT '{$uid}', t.id, t.last_post_id, NOW()
         FROM " . PREFIX . "_forum_topics t
         INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
         LEFT JOIN " . PREFIX . "_forum_readlog r ON r.topic_id = t.id AND r.user_id = '{$uid}'
         WHERE t.is_deleted = 0 AND t.is_approved = 1 AND {$cat_where} AND {$topic_where}
           AND (r.id IS NULL OR r.last_read_post < t.last_post_id)
         ORDER BY t.last_post_date DESC
         LIMIT 5000
         ON DUPLICATE KEY UPDATE last_read_post = VALUES(last_read_post), date = NOW()"
    );
}

echo json_encode(['success' => true]);
exit;
