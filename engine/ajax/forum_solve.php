<?php
/*
=====================================================
 Forge Forum Engine — AJAX Çözüldü İşareti (toggle)
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_solve
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/permission_helpers.php");
header("Content-Type: application/json; charset=utf-8");

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(["status" => "error", "msg" => "Plugin disabled"]);
    exit();
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(false);

if (!$is_logged) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_login"]]);
    exit();
}
$req_hash = (string) ($_POST["user_hash"] ?? "");
if ($req_hash === "" || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_csrf"]]);
    exit();
}

$topic_id = isset($_POST["topic_id"]) ? intval($_POST["topic_id"]) : 0;
if ($topic_id < 1) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_invalid_msg"]]);
    exit();
}

$forum_cfg = forum_get_settings(["enable_solved" => 1]);
if (empty($forum_cfg["enable_solved"])) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_access_denied"]]);
    exit();
}

$topic = $db->super_query(
    "SELECT t.id, t.user_id, t.cat_id, t.is_solved, t.is_locked, t.is_deleted, t.is_approved, t.access, c.permissions AS cat_permissions
     FROM " . PREFIX . "_forum_topics t
     INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
     WHERE t.id='{$topic_id}'",
);
if (!$topic || empty($topic["id"]) || !forum_can_access_topic($topic, $topic["cat_permissions"] ?? "")) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_topic_not_found"]]);
    exit();
}

$uid = intval($member_id["user_id"] ?? 0);
$grp = forum_current_group_id();

include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/editor_helpers.php");
$is_mod = ($grp <= 2) || (function_exists("forum_user_is_cat_mod") && forum_user_is_cat_mod($uid, intval($topic["cat_id"])));

if (!$is_mod) {
    if ($uid !== intval($topic["user_id"]) || !empty($topic["is_locked"])) {
        echo json_encode(["status" => "error", "msg" => $lang["forum_access_denied"]]);
        exit();
    }
}

$new = intval($topic["is_solved"]) ? 0 : 1;
if ($new === 0) {
    $db->query("UPDATE " . PREFIX . "_forum_topics SET is_solved='0', best_post_id='0' WHERE id='{$topic_id}'");
} else {
    $db->query("UPDATE " . PREFIX . "_forum_topics SET is_solved='1' WHERE id='{$topic_id}'");
}

echo json_encode([
    "status" => "ok",
    "solved" => $new,
    "label" => $new
        ? $lang["forum_unsolve"] ?? "Çözüldü işaretini kaldır"
        : $lang["forum_solve"] ?? "Çözüldü olarak işaretle",
]);
exit();
