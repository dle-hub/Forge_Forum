<?php
/*
=====================================================
 Forge Forum Engine — Bakım AJAX Controller
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_tools
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/permission_helpers.php");
header("Content-Type: application/json; charset=utf-8");

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(["success" => false, "error" => "Plugin disabled"]);
    exit();
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(true);

if (!$is_logged || forum_current_group_id() !== 1) {
    echo json_encode(["success" => false, "error" => $lang['forum_ajax_unauthorized']]);
    exit();
}

$req_hash = (string) ($_POST["user_hash"] ?? "");
if ($req_hash === "" || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(["success" => false, "error" => $lang['forum_ajax_csrf']]);
    exit();
}

$forum_cfg = forum_get_settings([
    "enable_ranks" => 1,
    "points_per_topic" => 10,
    "points_per_post" => 5,
    "points_per_like" => 2,
]);

include_once DLEPlugins::Check(
    ENGINE_DIR . "/modules/forum/rank_helpers.php",
);

/**
 * Eksik _users kolonlarını otomatik oluşturur
 */
function ensureForumUserColumns($db)
{
    $table = USERPREFIX . "_users";
    $needed = ["forum_post_count", "forum_points", "forum_rank_id", "forum_manual_rank_id"];
    $existing = [];
    $db->query("SHOW COLUMNS FROM `{$table}`");
    while ($row = $db->get_row()) {
        if (in_array($row["Field"], $needed, true)) {
            $existing[] = $row["Field"];
        }
    }
    foreach ($needed as $col) {
        if (!in_array($col, $existing, true)) {
            @$db->query(
                "ALTER TABLE `{$table}` ADD COLUMN `{$col}` INT(11) DEFAULT '0'",
            );
        }
    }
}

$action = isset($_POST["action"]) ? totranslit($_POST["action"]) : "";
$step = max(0, isset($_POST["step"]) ? intval($_POST["step"]) : 0);
$limit = 500;

$response = [
    "success" => false,
    "step" => $step,
    "total" => 0,
    "processed" => 0,
    "done" => false,
    "message" => "",
];

try {
    switch ($action) {
        // =========================================
        // KULLANICI İSTATİSTİKLERİNİ ONAR
        // =========================================
        case "repair_users":
            ensureForumUserColumns($db);

            $total = $db->super_query(
                "SELECT COUNT(*) AS cnt FROM " . USERPREFIX . "_users",
            );
            $total = intval($total["cnt"] ?? 0);
            $offset = $step * $limit;

            if ($offset >= $total) {
                $response = [
                    "success" => true,
                    "step" => $step,
                    "total" => $total,
                    "processed" => $total,
                    "done" => true,
                    "message" => $lang['forum_ajax_tools_users_rebuilt'],
                ];
                break;
            }

            $ids = [];
            $db->query(
                "SELECT user_id FROM " .
                    USERPREFIX .
                    "_users ORDER BY user_id ASC LIMIT {$offset},{$limit}",
            );
            while ($u = $db->get_row()) {
                $ids[] = intval($u["user_id"]);
            }

            $pts_topic = intval($forum_cfg["points_per_topic"] ?? 10);
            $pts_post = intval($forum_cfg["points_per_post"] ?? 5);
            $pts_like = intval($forum_cfg["points_per_like"] ?? 2);

            $processed = 0;
            foreach ($ids as $uid) {
                $pc = $db->super_query(
                    "SELECT COUNT(*) AS cnt FROM " .
                        PREFIX .
                        "_forum_posts p INNER JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
                         WHERE p.user_id='{$uid}' AND p.is_deleted=0 AND p.is_approved=1 AND t.is_deleted=0 AND t.is_approved=1",
                );
                $tc = $db->super_query(
                    "SELECT COUNT(*) AS cnt FROM " .
                        PREFIX .
                        "_forum_topics WHERE user_id='{$uid}' AND is_deleted=0 AND is_approved=1",
                );
                $pts = $db->super_query(
                    "SELECT SUM(p.likes) AS total FROM " .
                        PREFIX .
                        "_forum_posts p INNER JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
                         WHERE p.user_id='{$uid}' AND p.is_deleted=0 AND p.is_approved=1 AND t.is_deleted=0 AND t.is_approved=1",
                );
                $postCount = intval($pc["cnt"] ?? 0);
                $topicCount = intval($tc["cnt"] ?? 0);
                $likePoints = intval($pts["total"] ?? 0) * $pts_like;
                $points = $topicCount * $pts_topic + $postCount * $pts_post + $likePoints;
                $db->query(
                    "UPDATE " .
                        USERPREFIX .
                        "_users SET forum_post_count='{$postCount}', forum_points='{$points}' WHERE user_id='{$uid}'",
                );
                forum_sync_user_rank($uid, $points);
                $processed++;
            }

            $response = [
                "success" => true,
                "step" => $step + 1,
                "total" => $total,
                "processed" => $offset + $processed,
                "done" => false,
                "message" =>
                    $lang['forum_ajax_tools_users_processing'] .
                    ($offset + $processed) .
                    " / {$total}",
            ];
            break;

        // =========================================
        // KATEGORİ İSTATİSTİKLERİNİ ONAR
        // =========================================
        case "repair_cats":
            $cats = $db->super_query(
                "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_cats",
            );
            $total = intval($cats["cnt"]);
            $offset = $step * $limit;

            if ($offset >= $total) {
                $response = [
                    "success" => true,
                    "step" => $step,
                    "total" => $total,
                    "processed" => $total,
                    "done" => true,
                    "message" => $lang['forum_ajax_tools_cats_rebuilt'],
                ];
                break;
            }

            // Önce ID'leri diziye çek
            $catIds = [];
            $db->query(
                "SELECT id FROM " .
                    PREFIX .
                    "_forum_cats ORDER BY id ASC LIMIT {$offset},{$limit}",
            );
            while ($c = $db->get_row()) {
                $catIds[] = intval($c["id"]);
            }

            // Alt kategorileri de topla (recursive, önceden çek)
            $allSubs = [];
            $db->query(
                "SELECT id, parent_id FROM " .
                    PREFIX .
                    "_forum_cats ORDER BY parent_id ASC",
            );
            $parentMap = [];
            while ($sc = $db->get_row()) {
                $pid = intval($sc["parent_id"]);
                if (!isset($parentMap[$pid])) {
                    $parentMap[$pid] = [];
                }
                $parentMap[$pid][] = intval($sc["id"]);
            }

            $processed = 0;
            foreach ($catIds as $cid) {
                // Alt kategorileri recursive bul
                $allCatIds = [$cid];
                $stack = [$cid];
                while ($pid = array_shift($stack)) {
                    if (isset($parentMap[$pid])) {
                        foreach ($parentMap[$pid] as $sid) {
                            $allCatIds[] = $sid;
                            $stack[] = $sid;
                        }
                    }
                }
                $catList = implode(",", $allCatIds);

                $tc = $db->super_query(
                    "SELECT COUNT(*) AS cnt FROM " .
                        PREFIX .
                        "_forum_topics WHERE cat_id IN ({$catList}) AND is_deleted=0 AND is_approved=1",
                );
                $pc = $db->super_query(
                    "SELECT COUNT(*) AS cnt FROM " .
                        PREFIX .
                        "_forum_posts p JOIN " .
                        PREFIX .
                        "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id IN ({$catList}) AND p.is_deleted=0 AND p.is_approved=1 AND t.is_deleted=0 AND t.is_approved=1",
                );
                $lp = $db->super_query(
                    "SELECT p.id, p.user_id, p.date FROM " .
                        PREFIX .
                        "_forum_posts p JOIN " .
                        PREFIX .
                        "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id IN ({$catList}) AND p.is_deleted=0 AND p.is_approved=1 AND t.is_deleted=0 AND t.is_approved=1 ORDER BY p.date DESC LIMIT 1",
                );

                $db->query(
                    "UPDATE " .
                        PREFIX .
                        "_forum_cats SET
                topic_count='" .
                        intval($tc["cnt"] ?? 0) .
                        "',
                post_count='" .
                        intval($pc["cnt"] ?? 0) .
                        "',
                last_post_id='" .
                        (!empty($lp["id"]) ? intval($lp["id"]) : "0") .
                        "'
                WHERE id='{$cid}'",
                );
                $processed++;
            }

            $response = [
                "success" => true,
                "step" => $step + 1,
                "total" => $total,
                "processed" => $offset + $processed,
                "done" => false,
                "message" =>
                    $lang['forum_ajax_tools_cats_processing'] .
                    ($offset + $processed) .
                    " / {$total}",
            ];
            break;

        // =========================================
        // KONU İSTATİSTİKLERİNİ ONAR
        // =========================================
        case "repair_topics":
            $topics = $db->super_query(
                "SELECT COUNT(*) AS cnt FROM " .
                    PREFIX .
                    "_forum_topics WHERE is_deleted=0",
            );
            $total = intval($topics["cnt"]);
            $offset = $step * $limit;

            if ($offset >= $total) {
                $response = [
                    "success" => true,
                    "step" => $step,
                    "total" => $total,
                    "processed" => $total,
                    "done" => true,
                    "message" => $lang['forum_ajax_tools_topics_rebuilt'],
                ];
                break;
            }

            // Önce ID'leri diziye çek
            $topicIds = [];
            $db->query(
                "SELECT id FROM " .
                    PREFIX .
                    "_forum_topics WHERE is_deleted=0 ORDER BY id ASC LIMIT {$offset},{$limit}",
            );
            while ($t = $db->get_row()) {
                $topicIds[] = intval($t["id"]);
            }

            // Sonra işle
            $processed = 0;
            foreach ($topicIds as $tid) {
                $rc = $db->super_query(
                    "SELECT COUNT(*) AS cnt FROM " .
                        PREFIX .
                        "_forum_posts WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1",
                );
                $lp = $db->super_query(
                    "SELECT id, user_id, date FROM " .
                        PREFIX .
                        "_forum_posts WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1 ORDER BY date DESC LIMIT 1",
                );

                $replies = max(0, intval($rc["cnt"] ?? 0) - 1);
                $lastPostId = !empty($lp["id"]) ? intval($lp["id"]) : "0";
                $lastUserId = !empty($lp["user_id"]) ? intval($lp["user_id"]) : "0";
                $lastPostDate = !empty($lp["date"])
                    ? "'" . $db->safesql($lp["date"]) . "'"
                    : "NULL";

                $db->query(
                    "UPDATE " .
                        PREFIX .
                        "_forum_topics SET
                replies='{$replies}',
                last_post_id='{$lastPostId}',
                last_user_id='{$lastUserId}',
                last_post_date={$lastPostDate}
                WHERE id='{$tid}'",
                );
                $processed++;
            }

            $response = [
                "success" => true,
                "step" => $step + 1,
                "total" => $total,
                "processed" => $offset + $processed,
                "done" => false,
                "message" =>
                    $lang['forum_ajax_tools_topics_processing'] .
                    ($offset + $processed) .
                    " / {$total}",
            ];
            break;

        // =========================================
        // ÖNBELLEK TEMİZLE
        // =========================================
        case "clear_cache":
            forum_clear_settings_cache();
            if (function_exists("clear_cache")) {
                clear_cache(["forum"]);
            }
            $response = [
                "success" => true,
                "done" => true,
                "message" => $lang['forum_ajax_tools_cache_cleared'],
            ];
            break;

        default:
            $response["error"] = $lang['forum_ajax_unknown_action'];
    }
} catch (Exception $e) {
    $response = [
        "success" => false,
        "step" => $step,
        "total" => 0,
        "processed" => 0,
        "done" => false,
        "message" => "",
        "error" => $lang['forum_ajax_tools_error'] . $e->getMessage(),
    ];
} catch (Throwable $e) {
    $response = [
        "success" => false,
        "step" => $step,
        "total" => 0,
        "processed" => 0,
        "done" => false,
        "message" => "",
        "error" => $lang['forum_ajax_tools_sys_error'] . $e->getMessage(),
    ];
}

echo json_encode($response, JSON_UNESCAPED_UNICODE);
exit();
