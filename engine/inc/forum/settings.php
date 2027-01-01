<?php
/*
=====================================================
 Forge Forum Engine — Genel Ayarlar (Tam)
-----------------------------------------------------
 File: engine/inc/forum/settings.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/

if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

$defaults = [
    "topics_per_page" => "20",
    "posts_per_page" => "15",
    "hot_topic_replies" => "30",
    "points_per_topic" => "10",
    "points_per_post" => "5",
    "points_per_like" => "2",
    "allow_guest_view" => "1",
    "allow_guest_post" => "0",
    "require_approval" => "0",
    "flood_control_sec" => "30",
    "min_post_length" => "10",
    "max_post_length" => "30000",
    "quote_max_depth" => "3",
    "enable_mentions" => "1",
    "enable_quotes" => "1",
    "bump_cooldown_hours" => "24",
    "bump_max_per_day" => "3",
    "link_min_posts" => "5",
    "link_min_points" => "50",
    "max_attachment_mb" => "5",
    "max_attachments" => "10",
    "allowed_filetypes" => "jpg,jpeg,png,gif,webp,pdf,zip,rar",
    "enable_likes" => "1",
    "enable_dislikes" => "1",
    "enable_notifications" => "1",
    "enable_subscriptions" => "1",
    "enable_email_notify" => "1",
    "enable_topic_rating" => "1",
    "enable_rss" => "1",
    "enable_sitemap" => "1",
    "enable_solved" => "1",
    "enable_best_answer" => "1",
    "enable_similar" => "1",
    "enable_viewers" => "1",
    "enable_online" => "1",
    "enable_follow" => "1",
    "enable_drafts" => "1",
    "enable_edit_history" => "1",
    "enable_opengraph" => "1",
    "enable_unread_badge" => "1",
    "enable_cat_subscribe" => "1",
    "enable_statistics" => "1",
    "enable_captcha_topic" => "1",
    "enable_captcha_reply" => "1",
    "enable_topic_edit_owner" => "1",
    "enable_topic_edit_mods" => "1",
    "enable_ranks" => "1",
    "enable_polls" => "1",
    "editor_enabled" => "1",
    "editor_type" => "froala",
    "editor_type_topic" => "",
    "editor_type_reply" => "",
    "editor_upload_groups" => "1,2,3",
    "upload_groups" => "1,2,3,4",
    "upload_min_posts" => "0",
    "upload_max_per_day" => "5",
    "poll_max_options" => "20",
    "poll_max_selections" => "5",
    "poll_default_days" => "30",
    "theme_header_color" => "#1d2d44",
    "theme_mode" => "theme",
];

$settings = [];
$db->query("SELECT name, value FROM " . PREFIX . "_forum_settings");
while ($row = $db->get_row()) {
    $settings[$row["name"]] = stripslashes($row["value"]);
}
$cfg = array_merge($defaults, $settings);

if (isset($_POST["save_settings"])) {
    if (empty($_POST["user_hash"]) || !hash_equals((string) $dle_login_hash, (string) $_POST["user_hash"])) {
        msg("error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc']);
        return;
    }
    if (!empty($_POST["editor_type_topic"])) {
        $_POST["editor_type"] = trim($_POST["editor_type_topic"]);
    }

    foreach (array_keys($defaults) as $key) {
        if (in_array($key, ["editor_type_topic", "editor_type_reply"], true)) {
            $value = isset($_POST[$key]) ? trim($_POST[$key]) : "";
        } elseif ($key === "theme_header_color") {
            $value = forum_settings_normalize_color($_POST[$key] ?? "#1d2d44");
        } elseif ($key === "theme_mode") {
            $value = in_array($_POST[$key] ?? "", ["theme", "light", "dark", "system"], true) ? $_POST[$key] : "theme";
        } else {
            $value = isset($_POST[$key]) ? trim($_POST[$key]) : "0";
        }
        $sk = $db->safesql($key);
        $sv = $db->safesql($value);
        $db->query(
            "INSERT INTO " .
                PREFIX .
                "_forum_settings (name, value)
            VALUES ('{$sk}', '{$sv}') ON DUPLICATE KEY UPDATE value = '{$sv}'",
        );
    }

    if (function_exists("forum_clear_settings_cache")) {
        forum_clear_settings_cache();
    }
    $forum_cfg = function_exists("forum_get_settings") ? forum_get_settings($defaults, true) : $defaults;
    include_once DLEPlugins::Check(
        ENGINE_DIR . "/modules/forum/rank_helpers.php",
    );
    forum_sync_all_user_ranks();

    msg(
        "success",
        $lang['forum_set_success_title'],
        $lang['forum_set_success_desc'],
        "?mod=forum&action=settings",
    );
    return;
}

function showRow($t, $d, $f, $class = "")
{
    static $row = 0;
    $row++;
    $class = $class ? "srow " . $class : "srow";
    echo "<div class=\"{$class}\">
        <div class=\"srow__t\"><b id=\"forum-set-title-{$row}\">{$t}</b><small id=\"forum-set-desc-{$row}\">{$d}</small></div>
        <div class=\"srow__f\">{$f}</div>
        </div>";
}
function forumSettingsPanelOpen($id, $title, $visible = false)
{
    $group = preg_replace('/^forum-set-/', '', $id);
    $hidden = ($visible || $group === "view") ? "" : " hidden";
    echo '<div id="' . htmlspecialchars($id, ENT_QUOTES, "UTF-8") . '" class="panel setgrp" data-group="' . htmlspecialchars($group, ENT_QUOTES, "UTF-8") . '"' . $hidden . '>';
    echo '<div class="panel__h"><h2>' . $title . '</h2></div>';
    echo '<div class="srows">';
}
function forumSettingsPanelClose()
{
    echo '</div></div>';
}
function yn($n, $s)
{
    $checked = $s == "1" ? " checked" : "";
    return "<input class=\"switch\" type=\"checkbox\" name=\"{$n}\" value=\"1\"{$checked}>";
}
function editorTypeSelect($n, $s)
{
    $froala = $s == "froala" ? " selected" : "";
    $tinymce = $s == "tinymce" ? " selected" : "";
    return "<select class=\"uniform\" data-container=\"body\" name=\"{$n}\"><option value=\"froala\"{$froala}>Froala Editor</option><option value=\"tinymce\"{$tinymce}>TinyMCE</option></select>";
}
function themeModeSelect($n, $s)
{
    global $lang;
    $s = in_array($s, ["theme", "light", "dark", "system"], true) ? $s : "theme";
    $theme = $s === "theme" ? " selected" : "";
    $light = $s === "light" ? " selected" : "";
    $dark = $s === "dark" ? " selected" : "";
    $system = $s === "system" ? " selected" : "";
    $theme_label = $lang["forum_set_theme_follow"] ?? "Tema ile aynı (Otomatik)";
    $light_label = $lang["forum_set_theme_light"] ?? "Açık (Light)";
    $dark_label = $lang["forum_set_theme_dark"] ?? "Koyu (Dark)";
    $system_label = $lang["forum_set_theme_system"] ?? "Sistem (Otomatik)";
    return "<select class=\"uniform\" data-container=\"body\" name=\"{$n}\"><option value=\"theme\"{$theme}>{$theme_label}</option><option value=\"light\"{$light}>{$light_label}</option><option value=\"dark\"{$dark}>{$dark_label}</option><option value=\"system\"{$system}>{$system_label}</option></select>";
}
function num($n, $v, $w = "100")
{
    return "<input type=\"number\" name=\"{$n}\" class=\"form-control\" style=\"max-width:10.42em;text-align:center;\" value=\"" .
        intval($v) .
        "\">";
}
function txt($n, $v, $w = "350")
{
    return "<input type=\"text\" dir=\"auto\" name=\"{$n}\" class=\"form-control\" value=\"" .
        htmlspecialchars($v, ENT_QUOTES, "UTF-8") .
        "\">";
}
function forum_settings_normalize_color($color)
{
    $color = strtolower(trim((string) $color));
    if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $color, $m)) {
        return "#1d2d44";
    }
    if (strlen($color) === 4) {
        return "#" .
            $m[1][0] .
            $m[1][0] .
            $m[1][1] .
            $m[1][1] .
            $m[1][2] .
            $m[1][2];
    }
    return $color;
}
function themeHeaderColorPicker($name, $value)
{
    global $lang;
    $value = forum_settings_normalize_color($value);
    $presets = [
        "#1d2d44",
        "#0f172a",
        "#1e3a5f",
        "#2563eb",
        "#1d4ed8",
        "#059669",
        "#0f766e",
        "#7c3aed",
        "#6d28d9",
        "#dc2626",
        "#b91c1c",
        "#d97706",
        "#374151",
        "#111827",
    ];
    $swatches = "";
    foreach ($presets as $preset) {
        $swatches .=
            '<button type="button" class="forum-theme-swatch" data-color="' .
            $preset .
            '" style="background:' .
            $preset .
            ';" title="' .
            $preset .
            '" aria-label="' .
            $preset .
            '"></button>';
    }
    return '<div class="forum-theme-color-field" data-default="#1d2d44">'
        . '<div class="forum-theme-color-row">'
        . '<input type="color" id="forum_theme_header_picker" value="' .
        htmlspecialchars($value, ENT_QUOTES, "UTF-8") .
        '" aria-label="' .
        htmlspecialchars($lang["forum_set_theme_header"] ?? "Tema Rengi", ENT_QUOTES, "UTF-8") .
        '">'
        . '<input type="text" dir="ltr" name="' .
        $name .
        '" id="forum_theme_header_hex" class="form-control" style="max-width:9em;text-align:center;" value="' .
        htmlspecialchars($value, ENT_QUOTES, "UTF-8") .
        '" maxlength="7" placeholder="#1d2d44">'
        . '<span id="forum_theme_header_preview" class="forum-theme-preview" style="background:' .
        htmlspecialchars($value, ENT_QUOTES, "UTF-8") .
        ';">' .
        htmlspecialchars($lang["forum_set_theme_header_preview"] ?? "Kategori Başlığı", ENT_QUOTES, "UTF-8") .
        ' <svg class="ic" aria-hidden="true"><use href="#wb-i-x"/></svg></span>'
        . "</div>"
        . '<div class="forum-theme-swatches">' .
        $swatches .
        "</div></div>";
}
$forum_set_search = $lang["forum_set_search"] ?? "Ayarlarda ara...";
$forum_set_not_found = $lang["forum_set_not_found"] ?? "Sonuç bulunamadı";
$editor_topic_label = $lang["forum_set_editor_topic"] ?? "Konu ekleme / düzenleme editörü";
$editor_topic_desc = $lang["forum_set_editor_topic_desc"] ?? "Yeni konu ve konu düzenleme için editör.";
$editor_reply_label = $lang["forum_set_editor_reply"] ?? "Yorum / cevap editörü";
$editor_reply_desc = $lang["forum_set_editor_reply_desc"] ?? "Hızlı cevap kutusu için editör.";
?>

<div class="news-list systemsettings">
    <div class="phead">
        <div class="sheet__find setfind">
            <svg class="ic" aria-hidden="true"><use href="#wb-i-search"/></svg>
            <input type="search" class="field" name="search_forum_settings" id="search_forum_settings" placeholder="<?php echo htmlspecialchars($forum_set_search, ENT_QUOTES, "UTF-8"); ?>" aria-label="<?php echo htmlspecialchars($forum_set_search, ENT_QUOTES, "UTF-8"); ?>">
        </div>
    </div>
    <div class="setwrap">
        <aside class="setnav panel">
            <nav class="sidenav" id="forum-settings-nav" aria-label="<?php echo htmlspecialchars($lang["forum_set_panel_title"] ?? $lang["forum_admin_title"], ENT_QUOTES, "UTF-8"); ?>">
                <a href="#forum-set-view" data-forum-settings-group="view" aria-current="page"><svg class="ic" aria-hidden="true"><use href="#wb-i-eye"/></svg><span><?php echo $lang['forum_set_section_view']; ?></span></a>
                <a href="#forum-set-theme" data-forum-settings-group="theme"><svg class="ic" aria-hidden="true"><use href="#wb-i-brush"/></svg><span><?php echo $lang['forum_set_section_theme']; ?></span></a>
                <a href="#forum-set-points" data-forum-settings-group="points"><svg class="ic" aria-hidden="true"><use href="#wb-i-chart"/></svg><span><?php echo $lang['forum_set_section_points']; ?></span></a>
                <a href="#forum-set-perms" data-forum-settings-group="perms"><svg class="ic" aria-hidden="true"><use href="#wb-i-shield"/></svg><span><?php echo $lang['forum_set_section_perms']; ?></span></a>
                <a href="#forum-set-editor" data-forum-settings-group="editor"><svg class="ic" aria-hidden="true"><use href="#wb-i-edit"/></svg><span><?php echo $lang['forum_set_section_editor']; ?></span></a>
                <a href="#forum-set-bump" data-forum-settings-group="bump"><svg class="ic" aria-hidden="true"><use href="#wb-i-up"/></svg><span><?php echo $lang['forum_set_section_bump']; ?></span></a>
                <a href="#forum-set-files" data-forum-settings-group="files"><svg class="ic" aria-hidden="true"><use href="#wb-i-link"/></svg><span><?php echo $lang['forum_set_section_attachments']; ?></span></a>
                <a href="#forum-set-polls" data-forum-settings-group="polls"><svg class="ic" aria-hidden="true"><use href="#wb-i-poll"/></svg><span><?php echo $lang['forum_set_section_polls']; ?></span></a>
                <a href="#forum-set-features" data-forum-settings-group="features"><svg class="ic" aria-hidden="true"><use href="#wb-i-check"/></svg><span><?php echo $lang['forum_set_section_features']; ?></span></a>
                <a href="#forum-set-modules" data-forum-settings-group="modules"><svg class="ic" aria-hidden="true"><use href="#wb-i-puzzle"/></svg><span><?php echo $lang['forum_set_section_modules']; ?></span></a>
            </nav>
        </aside>
        <form method="post" action="?mod=forum&action=settings" class="setbody article-form" id="forum-settings">
            <input type="hidden" name="user_hash" value="<?php echo $dle_login_hash; ?>">
            <div id="forum-foundresult" class="panel mempty" role="status" hidden><svg class="ic" aria-hidden="true"><use href="#wb-i-search"/></svg><?php echo htmlspecialchars($forum_set_not_found, ENT_QUOTES, "UTF-8"); ?></div>

<?php
forumSettingsPanelOpen("forum-set-view", $lang["forum_set_section_view"], true);
showRow($lang['forum_set_tpp'], $lang['forum_set_tpp_desc'], num("topics_per_page", $cfg["topics_per_page"]));
showRow($lang['forum_set_ppp'], $lang['forum_set_ppp_desc'], num("posts_per_page", $cfg["posts_per_page"]));
showRow($lang['forum_set_hot'], $lang['forum_set_hot_desc'], num("hot_topic_replies", $cfg["hot_topic_replies"]));
showRow($lang['forum_set_min_len'], $lang['forum_set_min_len_desc'], num("min_post_length", $cfg["min_post_length"]));
showRow($lang['forum_set_max_len'], $lang['forum_set_max_len_desc'], num("max_post_length", $cfg["max_post_length"], "150"));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-theme", $lang["forum_set_section_theme"]);
showRow(
    $lang['forum_set_theme_mode'] ?? 'Tema Modu',
    $lang['forum_set_theme_mode_desc'] ?? 'Forumun renk şeması (Açık / Koyu).',
    themeModeSelect("theme_mode", $cfg["theme_mode"]),
);
showRow(
    $lang['forum_set_theme_header'],
    $lang['forum_set_theme_header_desc'],
    themeHeaderColorPicker("theme_header_color", $cfg["theme_header_color"]),
);
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-points", $lang["forum_set_section_points"]);
showRow($lang['forum_set_pt'], $lang['forum_set_pt_desc'], num("points_per_topic", $cfg["points_per_topic"]));
showRow($lang['forum_set_pp'], $lang['forum_set_pp_desc'], num("points_per_post", $cfg["points_per_post"]));
showRow($lang['forum_set_pl'], $lang['forum_set_pl_desc'], num("points_per_like", $cfg["points_per_like"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-perms", $lang["forum_set_section_perms"]);
showRow($lang['forum_set_guest_view'], $lang['forum_set_guest_view_desc'], yn("allow_guest_view", $cfg["allow_guest_view"]));
showRow($lang['forum_set_guest_post'], $lang['forum_set_guest_post_desc'], yn("allow_guest_post", $cfg["allow_guest_post"]));
showRow($lang['forum_set_approval'], $lang['forum_set_approval_desc'], yn("require_approval", $cfg["require_approval"]));
showRow($lang['forum_set_flood'], $lang['forum_set_flood_desc'], num("flood_control_sec", $cfg["flood_control_sec"]));
showRow($lang['forum_set_link_min_posts'], $lang['forum_set_link_min_posts_desc'], num("link_min_posts", $cfg["link_min_posts"]));
showRow($lang['forum_set_link_min_points'], $lang['forum_set_link_min_points_desc'], num("link_min_points", $cfg["link_min_points"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-editor", $lang["forum_set_section_editor"]);
showRow($lang['forum_set_wysiwyg'], $lang['forum_set_wysiwyg_desc'], yn("editor_enabled", $cfg["editor_enabled"]));
showRow(
    $editor_topic_label,
    $editor_topic_desc,
    editorTypeSelect(
        "editor_type_topic",
        $cfg["editor_type_topic"] !== "" ? $cfg["editor_type_topic"] : $cfg["editor_type"],
    ),
);
showRow(
    $editor_reply_label,
    $editor_reply_desc,
    editorTypeSelect(
        "editor_type_reply",
        $cfg["editor_type_reply"] !== "" ? $cfg["editor_type_reply"] : $cfg["editor_type"],
    ),
);
showRow($lang['forum_set_upload_groups'], $lang['forum_set_upload_groups_desc'], txt("editor_upload_groups", $cfg["editor_upload_groups"], "150"));
showRow($lang['forum_set_quotes'], $lang['forum_set_quotes_desc'], yn("enable_quotes", $cfg["enable_quotes"]));
showRow($lang['forum_set_quote_depth'], $lang['forum_set_quote_depth_desc'], num("quote_max_depth", $cfg["quote_max_depth"], "80"));
showRow($lang['forum_set_mentions'], $lang['forum_set_mentions_desc'], yn("enable_mentions", $cfg["enable_mentions"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-bump", $lang["forum_set_section_bump"]);
showRow($lang['forum_set_bump_cooldown'], $lang['forum_set_bump_cooldown_desc'], num("bump_cooldown_hours", $cfg["bump_cooldown_hours"]));
showRow($lang['forum_set_bump_limit'], $lang['forum_set_bump_limit_desc'], num("bump_max_per_day", $cfg["bump_max_per_day"], "80"));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-files", $lang["forum_set_section_attachments"]);
showRow($lang['forum_set_att_mb'], $lang['forum_set_att_mb_desc'], num("max_attachment_mb", $cfg["max_attachment_mb"]));
showRow($lang['forum_set_att_count'], $lang['forum_set_att_count_desc'], num("max_attachments", $cfg["max_attachments"], "80"));
showRow($lang['forum_set_att_types'], $lang['forum_set_att_types_desc'], txt("allowed_filetypes", $cfg["allowed_filetypes"]));
showRow($lang['forum_set_att_groups'], $lang['forum_set_att_groups_desc'], txt("upload_groups", $cfg["upload_groups"], "150"));
showRow($lang['forum_set_att_min_posts'], $lang['forum_set_att_min_posts_desc'], num("upload_min_posts", $cfg["upload_min_posts"]));
showRow($lang['forum_set_att_limit'], $lang['forum_set_att_limit_desc'], num("upload_max_per_day", $cfg["upload_max_per_day"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-polls", $lang["forum_set_section_polls"]);
showRow($lang['forum_set_polls'], $lang['forum_set_polls_desc'], yn("enable_polls", $cfg["enable_polls"]));
showRow($lang['forum_set_poll_opts'], $lang['forum_set_poll_opts_desc'], num("poll_max_options", $cfg["poll_max_options"]));
showRow($lang['forum_set_poll_sels'], $lang['forum_set_poll_sels_desc'], num("poll_max_selections", $cfg["poll_max_selections"], "80"));
showRow($lang['forum_set_poll_days'], $lang['forum_set_poll_days_desc'], num("poll_default_days", $cfg["poll_default_days"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-features", $lang["forum_set_section_features"]);
showRow($lang['forum_set_likes'], $lang['forum_set_likes_desc'], yn("enable_likes", $cfg["enable_likes"]));
showRow($lang['forum_set_dislikes'], $lang['forum_set_dislikes_desc'], yn("enable_dislikes", $cfg["enable_dislikes"]));
showRow($lang['forum_set_notifications'], $lang['forum_set_notifications_desc'], yn("enable_notifications", $cfg["enable_notifications"]));
showRow($lang['forum_set_subscriptions'], $lang['forum_set_subscriptions_desc'], yn("enable_subscriptions", $cfg["enable_subscriptions"]));
showRow($lang['forum_set_email_notify'], $lang['forum_set_email_notify_desc'], yn("enable_email_notify", $cfg["enable_email_notify"]));
showRow($lang['forum_set_rating'], $lang['forum_set_rating_desc'], yn("enable_topic_rating", $cfg["enable_topic_rating"]));
showRow($lang['forum_set_ranks'], $lang['forum_set_ranks_desc'], yn("enable_ranks", $cfg["enable_ranks"]));
forumSettingsPanelClose();

forumSettingsPanelOpen("forum-set-modules", $lang["forum_set_section_modules"]);
showRow($lang['forum_set_rss'], $lang['forum_set_rss_desc'], yn("enable_rss", $cfg["enable_rss"]));
showRow($lang['forum_set_sitemap'], $lang['forum_set_sitemap_desc'], yn("enable_sitemap", $cfg["enable_sitemap"]));
showRow($lang['forum_set_solved'], $lang['forum_set_solved_desc'], yn("enable_solved", $cfg["enable_solved"]));
showRow($lang['forum_set_best'], $lang['forum_set_best_desc'], yn("enable_best_answer", $cfg["enable_best_answer"]));
showRow($lang['forum_set_similar'], $lang['forum_set_similar_desc'], yn("enable_similar", $cfg["enable_similar"]));
showRow($lang['forum_set_viewers'], $lang['forum_set_viewers_desc'], yn("enable_viewers", $cfg["enable_viewers"]));
showRow($lang['forum_set_online'], $lang['forum_set_online_desc'], yn("enable_online", $cfg["enable_online"]));
showRow($lang['forum_set_follow'], $lang['forum_set_follow_desc'], yn("enable_follow", $cfg["enable_follow"]));
showRow($lang['forum_set_drafts'], $lang['forum_set_drafts_desc'], yn("enable_drafts", $cfg["enable_drafts"]));
showRow($lang['forum_set_edithist'], $lang['forum_set_edithist_desc'], yn("enable_edit_history", $cfg["enable_edit_history"]));
showRow($lang['forum_set_og'], $lang['forum_set_og_desc'], yn("enable_opengraph", $cfg["enable_opengraph"]));
showRow($lang['forum_set_unread'], $lang['forum_set_unread_desc'], yn("enable_unread_badge", $cfg["enable_unread_badge"]));
showRow($lang['forum_set_cat_sub'], $lang['forum_set_cat_sub_desc'], yn("enable_cat_subscribe", $cfg["enable_cat_subscribe"]));
showRow($lang['forum_set_stats'], $lang['forum_set_stats_desc'], yn("enable_statistics", $cfg["enable_statistics"]));
showRow($lang['forum_set_captcha_topic'], $lang['forum_set_captcha_topic_desc'], yn("enable_captcha_topic", $cfg["enable_captcha_topic"]));
showRow($lang['forum_set_captcha_reply'], $lang['forum_set_captcha_reply_desc'], yn("enable_captcha_reply", $cfg["enable_captcha_reply"]));
showRow($lang['forum_set_edit_owner'], $lang['forum_set_edit_owner_desc'], yn("enable_topic_edit_owner", $cfg["enable_topic_edit_owner"]));
showRow($lang['forum_set_edit_mods'], $lang['forum_set_edit_mods_desc'], yn("enable_topic_edit_mods", $cfg["enable_topic_edit_mods"]));
forumSettingsPanelClose();
?>

            <div class="article-save">
                <button type="submit" name="save_settings" class="btn btn--primary"><svg class="ic" aria-hidden="true"><use href="#wb-i-save"/></svg><?php echo $lang['forum_set_save_btn']; ?></button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    'use strict';

    var root = document.querySelector('.forum-admin .news-list.systemsettings');
    if (!root) {
        return;
    }

    var nav = root.querySelector('#forum-settings-nav');
    var groups = Array.prototype.slice.call(root.querySelectorAll('.setgrp'));
    var search = root.querySelector('#search_forum_settings');
    var result = root.querySelector('#forum-foundresult');

    function highlightText(searchTerm, element) {
        element.querySelectorAll('.highlighted-text').forEach(function (mark) {
            mark.replaceWith(document.createTextNode(mark.textContent));
        });
        element.normalize();
        if (!searchTerm) {
            return;
        }
        var walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
        var nodes = [];
        while (walker.nextNode()) {
            nodes.push(walker.currentNode);
        }
        nodes.forEach(function (node) {
            var text = node.textContent;
            var lower = text.toLowerCase();
            var index = lower.indexOf(searchTerm);
            if (index === -1) {
                return;
            }
            var fragment = document.createDocumentFragment();
            var start = 0;
            while (index !== -1) {
                fragment.append(document.createTextNode(text.slice(start, index)));
                var mark = document.createElement('span');
                mark.className = 'highlighted-text';
                mark.textContent = text.slice(index, index + searchTerm.length);
                fragment.append(mark);
                start = index + searchTerm.length;
                index = lower.indexOf(searchTerm, start);
            }
            fragment.append(document.createTextNode(text.slice(start)));
            node.replaceWith(fragment);
        });
    }

    function changeGroup(group) {
        if (!groups.some(function (item) { return item.dataset.group === group; })) {
            return;
        }
        nav.querySelectorAll('a').forEach(function (link) {
            link.removeAttribute('aria-current');
        });
        var active = nav.querySelector('[data-forum-settings-group="' + group + '"]');
        if (active) {
            active.setAttribute('aria-current', 'page');
        }
        groups.forEach(function (item) {
            item.hidden = item.dataset.group !== group;
        });
    }

    nav.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-forum-settings-group]');
        if (!link || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        var changed = !link.hasAttribute('aria-current');
        changeGroup(link.getAttribute('data-forum-settings-group'));
        if (changed) {
            window.scrollTo({ left: 0, top: 0, behavior: 'instant' });
        }
    });

    if (search) {
        search.addEventListener('input', function () {
            var findText = search.value.toLowerCase();
            var totalcount = 0;
            groups.forEach(function (group) {
                var count = 0;
                group.querySelectorAll('.srow').forEach(function (row) {
                    var text = row.querySelector('.srow__t');
                    var found = !findText || (text && text.textContent.toLowerCase().indexOf(findText) !== -1);
                    row.hidden = !found;
                    if (found) {
                        count++;
                        totalcount++;
                    }
                    if (text) {
                        highlightText(found ? findText : '', text);
                    }
                });
                var link = nav.querySelector('[data-forum-settings-group="' + group.dataset.group + '"]');
                if (link) {
                    link.hidden = count === 0;
                }
            });
            if (!totalcount) {
                root.querySelectorAll('.srow').forEach(function (node) { node.hidden = false; });
                nav.querySelectorAll('a').forEach(function (link) { link.hidden = false; });
            }
            result.hidden = totalcount > 0;
            if (!nav.querySelector('a[aria-current]:not([hidden])')) {
                var first = nav.querySelector('a:not([hidden])');
                if (first) {
                    changeGroup(first.getAttribute('data-forum-settings-group'));
                }
            }
        });
    }

    root.querySelectorAll('.srow').forEach(function (row) {
        var title = row.querySelector('.srow__t > b');
        var desc = row.querySelector('.srow__t > small');
        if (!title || !desc) {
            return;
        }
        row.querySelectorAll('.srow__f input, .srow__f select, .srow__f textarea').forEach(function (field) {
            field.setAttribute('aria-labelledby', title.id);
            field.setAttribute('aria-describedby', desc.id);
        });
    });

    changeGroup('view');

    var picker = document.getElementById('forum_theme_header_picker');
    var hex = document.getElementById('forum_theme_header_hex');
    var preview = document.getElementById('forum_theme_header_preview');

    function syncColor(color) {
        color = (color || '').toLowerCase();
        if (!/^#([0-9a-f]{3}|[0-9a-f]{6})$/.test(color)) {
            return;
        }
        if (color.length === 4) {
            color = '#' + color[1] + color[1] + color[2] + color[2] + color[3] + color[3];
        }
        if (picker) {
            picker.value = color;
        }
        if (hex) {
            hex.value = color;
        }
        if (preview) {
            preview.style.background = color;
        }
    }

    if (picker) {
        picker.addEventListener('input', function () { syncColor(this.value); });
        picker.addEventListener('change', function () { syncColor(this.value); });
    }
    if (hex) {
        hex.addEventListener('input', function () { syncColor(this.value); });
        hex.addEventListener('change', function () { syncColor(this.value); });
    }
    root.addEventListener('click', function (event) {
        var swatch = event.target.closest('.forum-theme-swatch');
        if (swatch) {
            syncColor(swatch.getAttribute('data-color'));
        }
    });
})();
</script>

