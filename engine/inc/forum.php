<?php
/*
=====================================================
 Forge Forum Engine — Modular Admin Router
-----------------------------------------------------
 File: engine/inc/forum.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/

if (!defined("DATALIFEENGINE") || !defined("LOGGED_IN")) {
    header("HTTP/1.1 403 Forbidden");
    header("Location: ../../");
    die("Hacking attempt!");
}

include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/permission_helpers.php");
forum_load_lang(true);

if ($member_id["user_group"] > 2) {
    msg("error", $lang['forum_access_denied'], $lang['forum_no_perm']);
    return;
}

// Forge Forum yönetim bölümü klasik (tam sayfa) bir eklenti bölümüdür.
// DLE 22 workspace kabuğu keşif isteği (X-DLE-Discover) gönderdiğinde alt modülü
// çalıştırmadan doğrudan klasik mod olarak yanıt ver.
if (isset($_SESSION) && is_array($_SESSION)) {
    $_SESSION['admin_modules']['forum'] = false;
}
$GLOBALS['admin_modules']['forum'] = false;

if (!empty($_SERVER['HTTP_X_DLE_DISCOVER']) && function_exists('admin_reply')) {
    admin_reply('unsupported', array('reason' => 'classic'), 409);
}

$action = isset($_REQUEST["action"]) ? totranslit($_REQUEST["action"]) : "main";
$sub_dir = ENGINE_DIR . "/inc/forum/";
$self_url = "?mod=forum";

// Yapılandırma ve güvenlik alt modülleri yalnızca Yönetici (Grup 1) içindir
$admin_only_actions = [
    "settings",
    "permissions",
    "promotions",
    "categories",
    "ranks",
    "prefixes",
    "wordfilter",
    "tools",
];
if (in_array($action, $admin_only_actions, true) && intval($member_id["user_group"]) !== 1) {
    msg("error", $lang['forum_access_denied'], $lang['forum_no_perm']);
    return;
}

include_once DLEPlugins::Check($sub_dir . "admin_ui_helper.php");

// -------------------------------------------------
// ÖNCE ALT MODÜLÜ ÇALIŞTIR (POST → msg → die)
// -------------------------------------------------
$module_file = $sub_dir . $action . ".php";

ob_start();
if (file_exists($module_file)) {
    include $module_file;
} else {
    include $sub_dir . "main.php";
}
$module_output = ob_get_clean();

// -------------------------------------------------
// DLE 22 VARLIKLARI
// -------------------------------------------------
$css_array[] = "public/adminpanel/stylesheets/forum-admin.css";

$forum_nav = [
    [
        "action" => "main",
        "href" => $self_url,
        "icon" => "home",
        "label" => $lang["forum_menu_main"],
    ],
    [
        "action" => "topics",
        "href" => $self_url . "&action=topics",
        "icon" => "list",
        "label" => $lang["forum_menu_topics"],
    ],
    [
        "action" => "permissions",
        "href" => $self_url . "&action=permissions",
        "icon" => "shield",
        "label" => $lang["forum_menu_permissions"],
    ],
    [
        "action" => "polls",
        "href" => $self_url . "&action=polls",
        "icon" => "poll",
        "label" => $lang["forum_menu_polls"],
    ],
    [
        "action" => "tags",
        "href" => $self_url . "&action=tags",
        "icon" => "tag",
        "label" => $lang["forum_menu_tags"],
    ],
    [
        "action" => "promotions",
        "href" => $self_url . "&action=promotions",
        "icon" => "up",
        "label" => $lang["forum_menu_promotions"],
    ],
    [
        "action" => "tools",
        "href" => $self_url . "&action=tools",
        "icon" => "wrench",
        "label" => $lang["forum_menu_tools"],
    ],
    [
        "action" => "trash",
        "href" => $self_url . "&action=trash",
        "icon" => "trash",
        "label" => $lang["forum_menu_trash"],
    ],
    [
        "action" => "reports",
        "href" => $self_url . "&action=reports",
        "icon" => "warn",
        "label" => $lang["forum_menu_reports"],
    ],
    [
        "action" => "approval",
        "href" => $self_url . "&action=approval",
        "icon" => "check",
        "label" => $lang["forum_menu_approval"],
    ],
    [
        "action" => "ranks",
        "href" => $self_url . "&action=ranks",
        "icon" => "chart",
        "label" => $lang["forum_menu_ranks"],
    ],
    [
        "action" => "wordfilter",
        "href" => $self_url . "&action=wordfilter",
        "icon" => "filter",
        "label" => $lang["forum_menu_wordfilter"],
    ],
    [
        "action" => "settings",
        "href" => $self_url . "&action=settings",
        "icon" => "gear",
        "label" => $lang["forum_menu_settings"],
    ],
];

$config_active = in_array($action, ["categories", "prefixes"], true);

// -------------------------------------------------
// SAYFA İSKELETİ
// -------------------------------------------------
echoheader($lang["forum_admin_title"], $lang["forum_admin_subtitle"]);
?>
<div class="forum-admin">
    <script src="public/js/jquery3.js?v=<?php echo $config["cache_id"]; ?>"></script>
    <script src="public/js/jqueryui.js?v=<?php echo $config["cache_id"]; ?>"></script>
    <script src="public/adminpanel/javascripts/forum-admin.js?v=<?php echo $config["cache_id"]; ?>"></script>

    <div class="forum-nav-wrap">
        <nav class="forum-topnav" aria-label="<?php echo htmlspecialchars(
            $lang["forum_admin_title"],
            ENT_QUOTES,
            "UTF-8",
        ); ?>">
            <?php foreach ($forum_nav as $item): ?>
            <a class="<?php echo $action == $item["action"] ? "is-active" : ""; ?>" href="<?php echo $item["href"]; ?>">
                <svg class="ic" aria-hidden="true"><use href="#wb-i-<?php echo $item["icon"]; ?>"/></svg>
                <span><?php echo $item["label"]; ?></span>
            </a>
            <?php endforeach; ?>

            <div class="forum-topnav__dd<?php echo $config_active ? " is-active" : ""; ?>">
                <button type="button" data-dle="dropdown" aria-controls="forum-nav-config" aria-expanded="false">
                    <svg class="ic" aria-hidden="true"><use href="#wb-i-folder"/></svg>
                    <span><?php echo $lang["forum_menu_config"]; ?></span>
                    <svg class="ic" aria-hidden="true"><use href="#wb-i-down"/></svg>
                </button>
                <div id="forum-nav-config" class="pop pop--compact" hidden>
                    <div class="pop__list">
                        <div class="pop__actions">
                            <a class="pop__action" href="<?php echo $self_url; ?>&action=categories">
                                <svg class="ic" aria-hidden="true"><use href="#wb-i-folder"/></svg>
                                <?php echo $lang["forum_menu_categories"]; ?>
                            </a>
                            <a class="pop__action" href="<?php echo $self_url; ?>&action=prefixes">
                                <svg class="ic" aria-hidden="true"><use href="#wb-i-tag"/></svg>
                                <?php echo $lang["forum_menu_prefixes"]; ?>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </nav>
    </div>

    <?php echo $module_output; ?>
</div>
<?php
echofooter();
