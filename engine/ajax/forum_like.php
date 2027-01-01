<?php
/*
=====================================================
 Forge Forum Engine — AJAX Beğeni Sistemi (Toggle)
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_like
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if (!defined('DATALIFEENGINE')) die("Hacking attempt!");

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/permission_helpers.php');
header('Content-Type: application/json; charset=utf-8');

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'msg' => 'Plugin disabled']);
    exit;
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(false);

if (!$is_logged) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_login']]);
    exit;
}
$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_csrf']]);
    exit;
}

$forum_cfg = forum_get_settings([
    'enable_likes' => 1,
    'enable_dislikes' => 1,
    'enable_notifications' => 1,
    'enable_ranks' => 1,
    'points_per_like' => 2,
]);

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/rank_helpers.php');

$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
$type    = isset($_POST['type']) ? totranslit($_POST['type']) : 'like';
if (!in_array($type, ['like', 'dislike'], true)) $type = 'like';
if (!$post_id) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_invalid_msg']]);
    exit;
}

if ($type === 'like' && empty($forum_cfg['enable_likes'])) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_access_denied']]);
    exit;
}
if ($type === 'dislike' && empty($forum_cfg['enable_dislikes'])) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_access_denied']]);
    exit;
}

$uid = intval($member_id['user_id'] ?? 0);

$post = $db->super_query(
    "SELECT p.id, p.user_id, p.topic_id, p.likes, p.dislikes, p.is_deleted, p.is_approved,
            t.is_deleted AS topic_deleted, t.is_approved AS topic_approved, t.is_locked, t.access, t.cat_id,
            c.permissions AS cat_permissions
     FROM " . PREFIX . "_forum_posts p
     INNER JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
     INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
     WHERE p.id = '{$post_id}'"
);
if (
    !$post ||
    empty($post['id']) ||
    !empty($post['is_deleted']) ||
    empty($post['is_approved']) ||
    !empty($post['topic_deleted']) ||
    empty($post['topic_approved']) ||
    !forum_cat_access_allowed($post['cat_permissions'] ?? '') ||
    !forum_topic_access_allowed($post['access'] ?? '')
) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_post_not_found']]);
    exit;
}

if (intval($post['user_id']) === $uid) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_like_self']]);
    exit;
}

$likes     = intval($post['likes']);
$dislikes  = intval($post['dislikes']);
$author_id = intval($post['user_id']);
$tid       = intval($post['topic_id']);
$pts       = intval($forum_cfg['points_per_like']) ?: 2;

$existing = $db->super_query(
    "SELECT id FROM " . PREFIX . "_forum_likes
     WHERE post_id='{$post_id}' AND user_id='{$uid}' AND type='{$type}'"
);

if (!empty($existing['id'])) {
    $db->query("DELETE FROM " . PREFIX . "_forum_likes WHERE id='" . intval($existing['id']) . "'");

    if ($type === 'like') {
        $newLikes = max(0, $likes - 1);
        $db->query("UPDATE " . PREFIX . "_forum_posts SET likes='{$newLikes}' WHERE id='{$post_id}'");
        $db->query("UPDATE " . USERPREFIX . "_users SET forum_points = GREATEST(0, forum_points - {$pts}) WHERE user_id='{$author_id}'");
        forum_sync_user_rank($author_id);
        echo json_encode(['status' => 'unliked', 'type' => 'like', 'new_count' => $newLikes, 'new_dislikes' => $dislikes]);
    } else {
        $newDislikes = max(0, $dislikes - 1);
        $db->query("UPDATE " . PREFIX . "_forum_posts SET dislikes='{$newDislikes}' WHERE id='{$post_id}'");
        echo json_encode(['status' => 'unliked', 'type' => 'dislike', 'new_count' => $likes, 'new_dislikes' => $newDislikes]);
    }
    exit;
} else {
    $opposite_type = ($type === 'like') ? 'dislike' : 'like';
    $opposite = $db->super_query(
        "SELECT id FROM " . PREFIX . "_forum_likes WHERE post_id='{$post_id}' AND user_id='{$uid}' AND type='{$opposite_type}'"
    );

    if (!empty($opposite['id'])) {
        $db->query("DELETE FROM " . PREFIX . "_forum_likes WHERE id='" . intval($opposite['id']) . "'");
        if ($type === 'like') {
            $dislikes = max(0, $dislikes - 1);
        } else {
            $likes = max(0, $likes - 1);
            // Beğeniden beğenmemeye geçerken daha önce verilen beğeni puanını geri al
            $db->query("UPDATE " . USERPREFIX . "_users SET forum_points = GREATEST(0, forum_points - {$pts}) WHERE user_id='{$author_id}'");
            forum_sync_user_rank($author_id);
        }
    }

    $db->query(
        "INSERT INTO " . PREFIX . "_forum_likes (post_id, user_id, type, date)
         VALUES ('{$post_id}','{$uid}','{$type}',NOW())"
    );

    if ($type === 'like') {
        $newLikes = $likes + 1;
        $db->query("UPDATE " . PREFIX . "_forum_posts SET likes='{$newLikes}', dislikes='{$dislikes}' WHERE id='{$post_id}'");
        $db->query("UPDATE " . USERPREFIX . "_users SET forum_points = forum_points + {$pts} WHERE user_id='{$author_id}'");
        forum_sync_user_rank($author_id);
        if (!empty($forum_cfg['enable_notifications'])) {
            $exists_notif = $db->super_query(
                "SELECT id FROM " . PREFIX . "_forum_notifs WHERE user_id='{$author_id}' AND from_user='{$uid}' AND type='like' AND post_id='{$post_id}'"
            );
            if (empty($exists_notif['id'])) {
                $db->query(
                    "INSERT INTO " . PREFIX . "_forum_notifs (user_id, from_user, type, topic_id, post_id, date)
                     VALUES ('{$author_id}','{$uid}','like','{$tid}','{$post_id}',NOW())"
                );
            }
        }
        echo json_encode(['status' => 'liked', 'type' => 'like', 'new_count' => $newLikes, 'new_dislikes' => $dislikes]);
    } else {
        $newDislikes = $dislikes + 1;
        $db->query("UPDATE " . PREFIX . "_forum_posts SET dislikes='{$newDislikes}', likes='{$likes}' WHERE id='{$post_id}'");
        echo json_encode(['status' => 'liked', 'type' => 'dislike', 'new_count' => $likes, 'new_dislikes' => $newDislikes]);
    }
    exit;
}
