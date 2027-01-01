<?php
/*
=====================================================
 Forge Forum Engine — AJAX Alıntı Sistemi
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_quote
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

$forum_cfg = forum_get_settings(['enable_quotes' => 1]);
if (empty($forum_cfg['enable_quotes'])) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_access_denied']]);
    exit;
}

$post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;

$post_ids = [];
if (!empty($_POST['post_ids'])) {
    foreach (explode(',', (string) $_POST['post_ids']) as $pid) {
        $pid = intval($pid);
        if ($pid > 0) $post_ids[] = $pid;
    }
} elseif ($post_id > 0) {
    $post_ids[] = $post_id;
}
$post_ids = array_slice(array_values(array_unique($post_ids)), 0, 10);

if (empty($post_ids)) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_invalid_msg']]);
    exit;
}

$grp = forum_current_group_id();
$quotes = '';
foreach ($post_ids as $pid) {
    $post = $db->super_query(
        "SELECT p.*, u.name AS author_name, t.is_locked, t.is_deleted AS topic_deleted,
                t.is_approved AS topic_approved, t.access AS topic_access,
                c.permissions AS cat_permissions
         FROM " . PREFIX . "_forum_posts p
         LEFT JOIN " . USERPREFIX . "_users u ON u.user_id = p.user_id
         INNER JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
         INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
         WHERE p.id = '{$pid}'"
    );

    if (!$post || empty($post['id']) || !empty($post['is_deleted']) || !empty($post['topic_deleted'])) {
        continue;
    }
    if ((empty($post['is_approved']) || empty($post['topic_approved'])) && $grp > 2) {
        continue;
    }
    if (!forum_cat_access_allowed($post['cat_permissions'] ?? '', $grp)) {
        continue;
    }
    if (!forum_topic_access_allowed($post['topic_access'] ?? '', $grp)) {
        continue;
    }
    if ((!empty($post['is_locked']) || !forum_topic_can_reply($post['topic_access'] ?? '', $grp)) && $grp > 2) {
        continue;
    }

    // Gizli blokları ([hide]...[/hide] ve <dlehide>) alıntıdan çıkar
    $raw_text = stripslashes((string) $post['text']);
    $raw_text = preg_replace('/\[hide(?:=[^\]]*)?\].*?\[\/hide\]/isu', '', $raw_text);
    $raw_text = preg_replace('/<dlehide\b[^>]*>.*?<\/dlehide>/isu', '', $raw_text);
    $text = trim(strip_tags($raw_text));

    if (mb_strlen($text) > 2000) {
        $text = mb_substr($text, 0, 2000) . '...';
    }

    $author = $post['author_name'] ?: $lang['forum_ajax_quote_guest'];
    $quotes .= "[quote={$author}]{$text}[/quote]\n";
}

if ($quotes === '') {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_post_not_found']]);
    exit;
}

echo json_encode(['status' => 'success', 'text' => $quotes]);
exit;
