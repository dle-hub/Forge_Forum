<?php
/*
=====================================================
 Forge Forum Engine — AJAX Kategori Aboneliği (Toggle)
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_cat_subscribe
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

$forum_cfg = forum_get_settings(['enable_cat_subscribe' => 1]);
if (empty($forum_cfg['enable_cat_subscribe'])) {
    echo json_encode(['success' => false, 'message' => $lang['forum_cat_sub_disabled']]);
    exit;
}

$cat_id = isset($_POST['cat_id']) ? intval($_POST['cat_id']) : 0;
if (!$cat_id) {
    echo json_encode(['success' => false, 'message' => $lang['forum_cat_not_found']]);
    exit;
}

$uid = intval($member_id['user_id'] ?? 0);
$exists = $db->super_query("SELECT id FROM " . PREFIX . "_forum_cat_subs WHERE cat_id='{$cat_id}' AND user_id='{$uid}'");

if (!empty($exists['id'])) {
    $db->query("DELETE FROM " . PREFIX . "_forum_cat_subs WHERE cat_id='{$cat_id}' AND user_id='{$uid}'");
    echo json_encode(['success' => true, 'subscribed' => false, 'message' => $lang['forum_cat_sub_unsubscribed']]);
    exit;
}

$cat = $db->super_query("SELECT id, permissions FROM " . PREFIX . "_forum_cats WHERE id='{$cat_id}'");
if (!$cat || empty($cat['id']) || !forum_cat_access_allowed($cat['permissions'] ?? '')) {
    echo json_encode(['success' => false, 'message' => $lang['forum_access_denied']]);
    exit;
}

$db->query("INSERT IGNORE INTO " . PREFIX . "_forum_cat_subs (cat_id, user_id, date) VALUES ('{$cat_id}', '{$uid}', NOW())");
echo json_encode(['success' => true, 'subscribed' => true, 'message' => $lang['forum_cat_sub_subscribed']]);
exit;
