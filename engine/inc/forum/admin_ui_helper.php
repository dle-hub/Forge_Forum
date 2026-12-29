<?php
/*
=====================================================
 Forge Forum Engine — Admin arayüz yardımcıları
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

if (!function_exists("forum_admin_icon_slug")) {
    /**
     * FontAwesome ikon adını DLE 22 sprite sembol adına (wb-i-*) çevirir.
     *
     * @param string $name "fa fa-edit" / "fa-edit" / "edit" gibi değerler
     * @return string Örn. "edit"
     */
    function forum_admin_icon_slug($name)
    {
        static $map = [
            "trash" => "trash",
            "trash-o" => "trash",
            "pencil" => "edit",
            "pencil-square-o" => "edit",
            "edit" => "edit",
            "eye" => "eye",
            "eye-slash" => "eye-off",
            "eraser" => "brush",
            "brush" => "brush",
            "paint-brush" => "brush",
            "magic" => "brush",
            "check" => "check",
            "check-circle" => "check",
            "check-square-o" => "check",
            "toggle-on" => "check",
            "ban" => "ban",
            "users" => "users",
            "group" => "users",
            "user" => "user",
            "user-plus" => "user",
            "folder" => "folder",
            "folder-open" => "folder",
            "folder-o" => "folder",
            "folder-open-o" => "folder",
            "sitemap" => "folder",
            "briefcase" => "folder",
            "comments" => "comment",
            "comment" => "comment",
            "comment-o" => "comment",
            "comments-o" => "comment",
            "commenting" => "comment",
            "bolt" => "refresh",
            "refresh" => "refresh",
            "undo" => "refresh",
            "rotate-right" => "refresh",
            "gear" => "gear",
            "gears" => "gear",
            "cog" => "gear",
            "cogs" => "gear",
            "wrench" => "wrench",
            "lock" => "unlock",
            "unlock" => "unlock",
            "unlock-alt" => "unlock",
            "plus" => "plus",
            "plus-circle" => "plus",
            "plus-square" => "plus",
            "plus-square-o" => "plus",
            "minus" => "x",
            "minus-square" => "x",
            "minus-square-o" => "x",
            "minus-circle" => "x",
            "times" => "x",
            "x" => "x",
            "remove" => "x",
            "close" => "x",
            "search" => "search",
            "search-plus" => "search",
            "filter" => "filter",
            "tag" => "tag",
            "tags" => "tag",
            "bookmark" => "tag",
            "bookmark-o" => "tag",
            "heart" => "tag",
            "heart-o" => "tag",
            "flag" => "warn",
            "flag-o" => "warn",
            "exclamation-triangle" => "warn",
            "exclamation-circle" => "warn",
            "exclamation" => "warn",
            "fire" => "warn",
            "info-circle" => "info",
            "question-circle" => "info",
            "info" => "info",
            "question" => "info",
            "lightbulb-o" => "info",
            "list" => "list",
            "list-ul" => "list",
            "list-ol" => "list",
            "bars" => "list",
            "home" => "home",
            "building" => "home",
            "th" => "grid",
            "th-large" => "grid",
            "th-list" => "grid",
            "android" => "grid",
            "apple" => "grid",
            "windows" => "grid",
            "linux" => "grid",
            "files-o" => "doc",
            "file-text-o" => "doc",
            "file-o" => "doc",
            "file" => "doc",
            "file-text" => "doc",
            "newspaper-o" => "doc",
            "book" => "doc",
            "graduation-cap" => "doc",
            "trophy" => "chart",
            "star" => "chart",
            "star-o" => "chart",
            "bar-chart" => "chart",
            "bar-chart-o" => "chart",
            "arrow-left" => "arrow",
            "arrow-right" => "arrow",
            "arrow-up" => "up",
            "arrow-down" => "down",
            "level-up" => "up",
            "play" => "arrow",
            "forward" => "arrow",
            "backward" => "arrow",
            "pause" => "clock",
            "history" => "clock",
            "clock-o" => "clock",
            "clock" => "clock",
            "paperclip" => "link",
            "link" => "link",
            "chain" => "link",
            "globe" => "globe",
            "download" => "download",
            "upload" => "upload",
            "save" => "save",
            "floppy-o" => "save",
            "shield" => "shield",
            "life-ring" => "shield",
            "font" => "page",
            "bullhorn" => "megaphone",
            "bell" => "bell",
            "bell-o" => "bell",
            "gamepad" => "puzzle",
            "puzzle-piece" => "puzzle",
            "film" => "video",
            "video-camera" => "video",
            "music" => "video",
            "headphones" => "video",
            "camera" => "image",
            "picture-o" => "image",
            "photo" => "image",
            "image" => "image",
            "paw" => "image",
            "leaf" => "image",
            "tree" => "image",
            "desktop" => "screen",
            "laptop" => "screen",
            "mobile" => "screen",
            "mobile-phone" => "screen",
            "tablet" => "screen",
            "code" => "code",
            "terminal" => "code",
            "database" => "db",
            "server" => "db",
            "cloud" => "db",
            "shopping-cart" => "cart",
            "credit-card" => "cart",
            "money" => "cart",
            "cutlery" => "cart",
            "coffee" => "cart",
            "beer" => "cart",
            "map-marker" => "map",
            "car" => "map",
            "plane" => "map",
            "truck" => "map",
            "cubes" => "layers",
            "futbol-o" => "poll",
            "rss" => "rss",
            "envelope-o" => "mail",
            "envelope" => "mail",
            "paper-plane-o" => "send",
            "send" => "send",
        ];

        static $valid = [
            "arrow", "arrows", "ban", "bell", "brush", "cart", "chart", "check",
            "chev", "clock", "code", "comment", "cursor", "db", "doc", "down",
            "download", "edit", "ext", "eye", "eye-off", "fields", "filter", "folder",
            "gear", "globe", "grid", "grip", "home", "image", "info", "key",
            "layers", "link", "list", "logout", "mail", "map", "megaphone", "moon",
            "page", "pin", "plus", "poll", "puzzle", "refresh", "reply", "reset-clicks",
            "reset-views", "rss", "save", "screen", "search", "send", "share", "shield",
            "sliders", "sun", "tabs-clear", "tag", "translate", "trash", "unlock", "up",
            "upload", "user", "users", "video", "warn", "wrench", "x",
        ];

        $key = strtolower(trim((string) $name));
        $key = preg_replace('/\bfa\b/', " ", $key);
        $key = str_replace("fa-", "", $key);
        $key = trim(preg_replace('/\s+/', "-", trim($key)), "-");

        $icon = $map[$key] ?? "list";

        return in_array($icon, $valid, true) ? $icon : "list";
    }
}

if (!function_exists("forum_admin_svg_icon")) {
    /**
     * FontAwesome ikon adını DLE 22 SVG sprite ikonuna çevirir.
     *
     * @param string $name  "fa fa-edit" / "fa-edit" / "edit" gibi değerler
     * @param string $class Ek CSS sınıfları (örn. "position-left text-muted")
     * @return string
     */
    function forum_admin_svg_icon($name, $class = "")
    {
        $icon = forum_admin_icon_slug($name);
        $class = trim(preg_replace('/[^a-zA-Z0-9_\-\s]/', "", (string) $class));
        $classes = "ic" . ($class !== "" ? " " . $class : "");

        return '<svg class="' .
            htmlspecialchars($classes, ENT_QUOTES, "UTF-8") .
            '" aria-hidden="true"><use href="#wb-i-' .
            $icon .
            '"/></svg>';
    }
}

if (!function_exists("forum_admin_action_dropdown")) {
    /**
     * DLE 22 uyumlu (data-dle="dropdown" + .pop) satır işlem menüsü.
     *
     * @param array<int, array{href?: string, label: string, icon?: string, onclick?: string, danger?: bool, divider_before?: bool}> $items
     */
    function forum_admin_action_dropdown(array $items)
    {
        if (!$items) {
            return "";
        }

        static $seq = 0;
        $seq++;
        $menu_id = "forum-actions-" . $seq;

        $html =
            '<div class="forum-actions">' .
            '<button type="button" class="rowbtn" data-dle="dropdown" aria-controls="' .
            $menu_id .
            '" aria-expanded="false" aria-label="' .
            htmlspecialchars("İşlemler", ENT_QUOTES, "UTF-8") .
            '">' .
            '<svg class="ic" aria-hidden="true"><use href="#wb-i-list"/></svg>' .
            "</button>" .
            '<div id="' .
            $menu_id .
            '" class="pop pop--compact" hidden><div class="pop__list"><div class="pop__actions">';

        foreach ($items as $item) {
            if (!empty($item["divider_before"])) {
                $html .= "<hr>";
            }

            $href = htmlspecialchars($item["href"] ?? "#", ENT_QUOTES, "UTF-8");
            $label = htmlspecialchars($item["label"] ?? "", ENT_QUOTES, "UTF-8");
            $icon = forum_admin_svg_icon($item["icon"] ?? "fa-list");
            $onclick = "";

            if (!empty($item["onclick"])) {
                $onclick =
                    ' onclick="' .
                    htmlspecialchars($item["onclick"], ENT_QUOTES, "UTF-8") .
                    '"';
            }

            $class = "pop__action" . (!empty($item["danger"]) ? " pop__action--danger" : "");

            $html .= '<a class="' . $class . '" href="' . $href . '"' . $onclick . ">" . $icon . " " . $label . "</a>";
        }

        $html .= "</div></div></div></div>";

        return $html;
    }
}

if (!function_exists("forum_admin_open_dialog")) {
    /**
     * Modal tetikleyici onclick (Bootstrap modal yerine DLEdialog).
     */
    function forum_admin_open_dialog($id, $title = "", $width = 760)
    {
        $args = json_encode((string) $id, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $title_arg = json_encode((string) $title, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $width_arg = (int) $width;

        return "return forumOpenDialog(" . $args . ", " . $title_arg . ", " . $width_arg . ");";
    }
}

if (!function_exists("forum_admin_topic_url")) {
    /**
     * Ön yüzdeki kanonik konu URL'sini üretir:
     *   /forum/topic/{id}-{alt_name}.html
     *   /forum/topic/{id}-{alt_name}/page/{N}/#post-{pid}
     *
     * @param int    $topic_id
     * @param string $topic_alt  Boşsa veritabanından okunur
     * @param int    $post_id    Sayfa + çapa hesaplamak için mesaj ID'si (0 = konu başı)
     * @return string
     */
    function forum_admin_topic_url($topic_id, $topic_alt = "", $post_id = 0)
    {
        global $config, $db;

        $tid = intval($topic_id);
        $home = $config["http_home_url"] ?? "";

        if ($tid <= 0) {
            return $home . "forum/";
        }

        $alt = trim((string) $topic_alt);
        if ($alt === "") {
            $row = $db->super_query(
                "SELECT alt_name FROM " . PREFIX . "_forum_topics WHERE id='{$tid}'",
            );
            $alt = trim((string) ($row["alt_name"] ?? ""));
        }

        $base = $home . "forum/topic/" . $tid . "-" . $alt;

        $pid = intval($post_id);
        if ($pid <= 0) {
            return $base . ".html";
        }

        $perpage = 15;
        $setting = $db->super_query(
            "SELECT value FROM " . PREFIX . "_forum_settings WHERE name='posts_per_page'",
        );
        if ($setting && isset($setting["value"]) && intval($setting["value"]) > 0) {
            $perpage = intval($setting["value"]);
        }

        $count = $db->super_query(
            "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1 AND id <= '{$pid}'",
        );
        $position = max(1, intval($count["cnt"] ?? 1));
        $page = (int) ceil($position / $perpage);

        if ($page > 1) {
            return $base . "/page/" . $page . "/#post-" . $pid;
        }

        return $base . ".html#post-" . $pid;
    }
}
