<?php
/*
=====================================================
 Forge Forum Engine — AJAX Konu Puanlama (5 yıldız)
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_rate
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

$forum_cfg = forum_get_settings(["enable_topic_rating" => 1]);
if (empty($forum_cfg["enable_topic_rating"])) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_access_denied"]]);
    exit();
}

include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/editor_helpers.php");

$topic_id = isset($_POST["topic_id"]) ? intval($_POST["topic_id"]) : 0;
$rating = isset($_POST["rating"]) ? intval($_POST["rating"]) : 0;

if ($topic_id < 1 || $rating < 1 || $rating > 5) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_invalid_msg"]]);
    exit();
}

$topic = $db->super_query(
    "SELECT t.id, t.user_id, t.is_locked, t.is_deleted, t.is_approved, t.access, t.cat_id, c.permissions AS cat_permissions
     FROM " . PREFIX . "_forum_topics t
     INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
     WHERE t.id='{$topic_id}'",
);
if (
    !$topic ||
    empty($topic["id"]) ||
    !forum_can_access_topic($topic, $topic["cat_permissions"] ?? "", null, false)
) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_topic_not_found"]]);
    exit();
}
if (!empty($topic["is_locked"]) && forum_current_group_id() > 2) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_ajax_locked"] ?? ""]);
    exit();
}

$uid = intval($member_id["user_id"] ?? 0);

if (intval($topic["user_id"]) === $uid) {
    echo json_encode(["status" => "error", "msg" => $lang["forum_rating_self"]]);
    exit();
}

$db->query(
    "INSERT INTO " . PREFIX . "_forum_topic_ratings (topic_id, user_id, rating, date)
     VALUES ('{$topic_id}', '{$uid}', '{$rating}', NOW())
     ON DUPLICATE KEY UPDATE rating = VALUES(rating), date = NOW()",
);

$rrow = $db->super_query(
    "SELECT COUNT(*) AS cnt, AVG(rating) AS avg FROM " . PREFIX . "_forum_topic_ratings WHERE topic_id='{$topic_id}'",
);
$count = intval($rrow["cnt"] ?? 0);
$avg = $count > 0 ? round(floatval($rrow["avg"]), 1) : 0;

echo json_encode([
    "status" => "ok",
    "avg" => $avg,
    "count" => $count,
    "your" => $rating,
    "stars_html" => forum_rating_stars_html($avg),
    "msg" => $lang["forum_rating_saved"] ?? "",
]);
exit();
