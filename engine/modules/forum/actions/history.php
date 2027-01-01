<?php
/*
=====================================================
 Forge Forum Engine — Mesaj Düzenleme Geçmişi
-----------------------------------------------------
 File: engine/modules/forum/actions/history.php
 URL: index.php?do=forum&action=history&post_id={id}
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

if (empty($forum_cfg["enable_edit_history"])) {
    msgbox($lang['forum_access_denied'], $lang['forum_no_perm']);
    return;
}

$post_id = isset($_REQUEST["post_id"]) ? intval($_REQUEST["post_id"]) : 0;
if ($post_id < 1) {
    msgbox($lang['forum_err_title'], $lang['forum_ajax_post_not_found']);
    return;
}

$post = $db->super_query(
    "SELECT p.id, p.user_id, p.topic_id, p.text, p.updated_at, p.is_deleted, p.is_approved,
            t.title AS topic_title, t.alt_name AS topic_alt, t.cat_id, t.is_deleted AS topic_deleted,
            t.is_approved AS topic_approved, t.access AS topic_access, c.permissions AS cat_permissions
     FROM " . PREFIX . "_forum_posts p
     LEFT JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
     LEFT JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
     WHERE p.id = '{$post_id}'",
);
if (!$post || empty($post["id"])) {
    msgbox($lang['forum_err_title'], $lang['forum_ajax_post_not_found']);
    return;
}

$uid = $is_logged ? intval($member_id["user_id"]) : 0;
$grp = forum_current_group_id();
$is_cat_mod = $uid > 0 && function_exists("forum_user_is_cat_mod") && forum_user_is_cat_mod($uid, intval($post["cat_id"] ?? 0));
$is_mod_allowed = ($grp <= 2 || $is_cat_mod);

if (
    !forum_cat_access_allowed($post["cat_permissions"] ?? "", $grp) ||
    !forum_topic_access_allowed($post["topic_access"] ?? "", $grp) ||
    (!$is_mod_allowed && (
        $uid !== intval($post["user_id"]) ||
        !empty($post["is_deleted"]) ||
        !empty($post["topic_deleted"]) ||
        empty($post["is_approved"]) ||
        empty($post["topic_approved"])
    ))
) {
    msgbox($lang['forum_access_denied'], $lang['forum_no_perm']);
    return;
}

$metatags['title'] = ($lang['forum_history_title'] ?? "Düzenleme Geçmişi") . " - " . $forum_title;
$metatags['robots'] = 'noindex, nofollow';
$forum_speedbar[$config['http_home_url'] . 'forum/'] = $lang['forum_breadcrumb_forum'];
$forum_speedbar[''] = $lang['forum_history_title'] ?? "Düzenleme Geçmişi";

$rows_html = "";
$count = 0;
$db->query(
    "SELECT h.id, h.editor_id, h.old_text, h.date, u.name AS editor_name
     FROM " . PREFIX . "_forum_edit_history h
     LEFT JOIN " . USERPREFIX . "_users u ON u.user_id = h.editor_id
     WHERE h.post_id = '{$post_id}'
     ORDER BY h.date DESC, h.id DESC
     LIMIT 100",
);
while ($h = $db->get_row()) {
    $count++;
    $editor = htmlspecialchars(stripslashes($h["editor_name"] ?: ($lang['forum_guest'] ?? "Misafir")), ENT_QUOTES, "UTF-8");
    $hdate = htmlspecialchars((string) $h["date"], ENT_QUOTES, "UTF-8");
    $old = htmlspecialchars(strip_tags(stripslashes((string) $h["old_text"])), ENT_QUOTES, "UTF-8");
    $rows_html .=
        '<div class="forum-node forum-history__row">' .
        '<span class="icon-action forum-node__icon" aria-hidden="true"><i class="fa fa-history"></i></span>' .
        '<div class="forum-node__info">' .
        '<div class="forum-node__meta"><span class="meta-item"><i class="fa fa-user-o" aria-hidden="true"></i> ' . $editor . "</span>" .
        '<span class="meta-dot" aria-hidden="true"></span><span class="meta-item">' . $hdate . "</span></div>" .
        '<pre class="forum-history__text">' . $old . "</pre>" .
        "</div></div>";
}

$current_text = htmlspecialchars(strip_tags(stripslashes((string) $post["text"])), ENT_QUOTES, "UTF-8");
$topic_link = forum_topic_post_url(intval($post["topic_id"]), $post["topic_alt"] ?? "", $post_id);

$tpl->load_template("forum/history.tpl");
forum_set_ui_lang($tpl, $lang);
$tpl->set("{forum_breadcrumb}", "{forum_breadcrumb}");
$tpl->set("{history_title}", htmlspecialchars($lang['forum_history_title'] ?? "Düzenleme Geçmişi", ENT_QUOTES, "UTF-8"));
$tpl->set("{topic_title}", htmlspecialchars(stripslashes((string) $post["topic_title"]), ENT_QUOTES, "UTF-8"));
$tpl->set("{topic_link}", $topic_link);
$tpl->set("{history_count}", $count);
$tpl->set("{history_rows}", $rows_html ?: '<div class="forum-rows__empty">' . ($lang['forum_history_none'] ?? "Bu mesaj için düzenleme kaydı yok.") . "</div>");
$tpl->set("{current_text}", $current_text);
$tpl->set("{http_home_url}", $config["http_home_url"]);

$tpl->compile("content");
$tpl->clear();
