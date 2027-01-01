<?php
/*
=====================================================
 Forge Forum Engine — AJAX Abonelik Sistemi (Toggle)
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_subscribe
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

$forum_cfg = forum_get_settings(['enable_subscriptions' => 1]);
if (empty($forum_cfg['enable_subscriptions'])) {
    echo json_encode(['success' => false, 'message' => $lang['forum_sub_disabled']]);
    exit;
}

$topic_id = isset($_POST['topic_id']) ? intval($_POST['topic_id']) : 0;
if (!$topic_id) {
    echo json_encode(['success' => false, 'message' => $lang['forum_ajax_topic_not_found']]);
    exit;
}

$uid = intval($member_id['user_id'] ?? 0);
$exists = $db->super_query("SELECT id FROM " . PREFIX . "_forum_subs WHERE topic_id='{$topic_id}' AND user_id='{$uid}'");

if (!empty($exists['id'])) {
    $db->query("DELETE FROM " . PREFIX . "_forum_subs WHERE topic_id='{$topic_id}' AND user_id='{$uid}'");
    echo json_encode(['success' => true, 'subscribed' => false, 'message' => $lang['forum_sub_unsubscribed']]);
    exit;
}

$topic = $db->super_query(
    "SELECT t.id, t.is_deleted, t.is_approved, t.access, t.cat_id, c.permissions AS cat_permissions
     FROM " . PREFIX . "_forum_topics t
     INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
     WHERE t.id = '{$topic_id}'"
);
if (
    !$topic ||
    empty($topic['id']) ||
    !forum_can_access_topic($topic, $topic['cat_permissions'] ?? '', null, false)
) {
    echo json_encode(['success' => false, 'message' => $lang['forum_access_denied']]);
    exit;
}

$db->query("INSERT IGNORE INTO " . PREFIX . "_forum_subs (topic_id, user_id, date) VALUES ('{$topic_id}', '{$uid}', NOW())");
echo json_encode(['success' => true, 'subscribed' => true, 'message' => $lang['forum_sub_subscribed']]);
exit;
