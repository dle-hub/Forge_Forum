<?php
/*
=====================================================
 Forge Forum Engine — Konu Gösterimi
-----------------------------------------------------
 File: engine/modules/forum/actions/topic.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

// -------------------------------------------------
// 1. KONUYU BUL
// -------------------------------------------------
$topic = null;
if ($f_topic_id > 0) {
    $topic = $db->super_query(
        "SELECT * FROM " . PREFIX . "_forum_topics WHERE id = '{$f_topic_id}'",
    );
} elseif (isset($_GET["alt_name"])) {
    $alt = $db->safesql(totranslit($_GET["alt_name"]));
    $topic = $db->super_query(
        "SELECT * FROM " . PREFIX . "_forum_topics WHERE alt_name = '{$alt}'",
    );
}

if (!$topic || !$topic["id"]) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_topic_not_found']);
    return;
}

// Erişim Yetki Kontrolü (Access Permission Check)
if (!forum_topic_access_allowed($topic["access"] ?? "")) {
    msgbox($lang['forum_access_denied'], $lang['forum_topic_no_view_perm']);
    return;
}
if ($topic["is_deleted"]) {
    msgbox($lang['forum_err_title'], $lang['forum_topic_deleted']);
    return;
}
if (!$topic["is_approved"] && forum_current_group_id() > 2) {
    msgbox($lang['forum_err_title'], $lang['forum_topic_unapproved']);
    return;
}

$tid = intval($topic["id"]);
$cid = intval($topic["cat_id"]);

// -------------------------------------------------
// 2. KATEGORİ BİLGİSİ
// -------------------------------------------------
$category = $db->super_query(
    "SELECT id, name, alt_name, permissions FROM " . PREFIX . "_forum_cats WHERE id = '{$cid}'",
);
if (!$category || empty($category["id"]) || !forum_cat_access_allowed($category["permissions"] ?? "")) {
    msgbox($lang['forum_access_denied'], $lang['forum_cat_no_perm']);
    return;
}
$cat_name = $category["name"] ? stripslashes($category["name"]) : "";
$cat_alt = $category["alt_name"] ?: "";

// -------------------------------------------------
// 3. GÖRÜNTÜLENME SAYACI (session bazlı)
// -------------------------------------------------
$view_key = "forum_viewed_" . $tid;
if (empty($_SESSION[$view_key])) {
    $db->query(
        "UPDATE " .
            PREFIX .
            "_forum_topics SET views = views + 1 WHERE id = '{$tid}'",
    );
    $_SESSION[$view_key] = 1;
    $topic["views"]++;
}
// Konuyu okundu olarak işaretle (son mesaj tarihini tutarlı datetime string olarak sakla)
$_SESSION["forum_read_" . $tid] = !empty($topic["last_post_date"])
    ? (string) $topic["last_post_date"]
    : date("Y-m-d H:i:s");

// -------------------------------------------------
// 4. SEO META & SPEEDBAR
// -------------------------------------------------
$prefix_html = "";
if (isset($topic["prefix_id"]) && $topic["prefix_id"] > 0) {
    $pfx = $db->super_query("SELECT name, color, icon FROM " . PREFIX . "_forum_prefixes WHERE id = '{$topic["prefix_id"]}'");
    if ($pfx && !empty($pfx['name'])) {
        $prefix_html = '<span class="forum-prefix-badge" style="background:' . htmlspecialchars($pfx["color"], ENT_QUOTES, "UTF-8") . '; color:#fff; padding: 2px 6px; border-radius: 3px; font-size: 11px; font-weight: bold; margin-right: 5px; display: inline-flex; align-items: center; gap: 4px;"><i class="fa ' . htmlspecialchars($pfx["icon"], ENT_QUOTES, "UTF-8") . '"></i>' . htmlspecialchars($pfx["name"], ENT_QUOTES, "UTF-8") . '</span>';
    }
}

$plain_title = forum_word_filter(stripslashes($topic["title"]));
$topic_title = $prefix_html . htmlspecialchars($plain_title, ENT_QUOTES, "UTF-8");
$metatags["title"] = $plain_title . " — " . $forum_title;
$metatags["description"] = mb_substr(strip_tags($plain_title), 0, 160);

// Open Graph / sosyal paylaşım (DLE $social_tags üzerinden og:* üretir)
if (!empty($forum_cfg["enable_opengraph"])) {
$og_url =
    $config["http_home_url"] .
    "forum/topic/" .
    $tid .
    "-" .
    $topic["alt_name"] .
    ".html";
$og_image = "";
$og_desc = $plain_title;
$first_p = $db->super_query(
    "SELECT text FROM " . PREFIX . "_forum_posts
     WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1 ORDER BY date ASC LIMIT 1",
);
if ($first_p && !empty($first_p["text"])) {
    if (
        preg_match(
            '/<img[^>]+src=["\']([^"\']+)["\']/i',
            stripslashes($first_p["text"]),
            $ogm,
        )
    ) {
        $og_image = $ogm[1];
        $ssl = function_exists("isSSL") && isSSL();
        if (strpos($og_image, "//") === 0) {
            $og_image = ($ssl ? "https:" : "http:") . $og_image;
        } elseif (strpos($og_image, "/") === 0) {
            $og_image = rtrim(forum_site_url(), "/") . $og_image;
        }
    }
    if (function_exists("forum_plain_text_snippet")) {
        $snippet = trim(forum_plain_text_snippet($first_p["text"], 200));
        if ($snippet !== "") {
            $og_desc = $snippet;
        }
    }
}
$GLOBALS["social_tags"]["description"] = $og_desc;
$GLOBALS["social_tags"]["url"] = $og_url;
if ($og_image !== "") {
    $GLOBALS["social_tags"]["image"] = $og_image;
}
$GLOBALS["canonical"] = $og_url;
}

$forum_speedbar[
    $config["http_home_url"] . "forum/" . $cat_alt . "/"
] = $cat_name;
$forum_speedbar[""] = $plain_title;

// Sabit / Kilitli blokları — HTML topic.tpl'de, PHP sadece göster/gizle
$topic_is_pinned = isset($topic["is_pinned"]) && $topic["is_pinned"] == 1;
$topic_is_locked = isset($topic["is_locked"]) && $topic["is_locked"] == 1;

// Kategori moderatörü mü? (global mod/yönetici değilse)
$is_cat_mod =
    $is_logged &&
    intval($member_id["user_group"]) > 2 &&
    function_exists("forum_user_is_cat_mod") &&
    forum_user_is_cat_mod(intval($member_id["user_id"]), intval($topic["cat_id"]));

// Konu düzenleme yetkileri (yönetimden açılıp kapatılabilir)
$is_group_mod = $is_logged && intval($member_id["user_group"]) <= 2;
$is_topic_owner =
    $is_logged &&
    intval($member_id["user_id"]) > 0 &&
    intval($topic["user_id"]) === intval($member_id["user_id"]);
$first_post_row = $db->super_query(
    "SELECT id FROM " . PREFIX . "_forum_posts
     WHERE topic_id='{$tid}' AND is_deleted=0 ORDER BY id ASC LIMIT 1",
);
$first_post_id = intval($first_post_row["id"] ?? 0);
$cat_mod_can_edit = $is_cat_mod && !empty($forum_cfg["enable_topic_edit_mods"]);
$owner_can_edit = $is_topic_owner && !empty($forum_cfg["enable_topic_edit_owner"]);
$can_edit_topic = $first_post_id > 0 && ($is_group_mod || $cat_mod_can_edit || $owner_can_edit);
$can_moderate_topic = $is_group_mod || $is_cat_mod;

// Custom Breadcrumb HTML (Tailwind'siz, tema bağımsız)
$breadcrumb_html = "";
if (is_array($forum_speedbar) && count($forum_speedbar) > 0) {
    $final_crumbs = [
        $config["http_home_url"] => $lang['forum_breadcrumb_home'],
        $config["http_home_url"] . "forum/" => $lang['forum_breadcrumb_forum'],
        $config["http_home_url"] . "forum/" . $cat_alt . "/" => $cat_name,
        "" => $plain_title,
    ];

    $counter = 0;
    $total = count($final_crumbs);

    $breadcrumb_html .= '<nav class="forum-breadcrumb" aria-label="Breadcrumb">';
    $breadcrumb_html .= '<ol class="forum-breadcrumb__list">';

    foreach ($final_crumbs as $url => $title) {
        $counter++;
        $title = htmlspecialchars(
            strip_tags(stripslashes($title)),
            ENT_QUOTES,
            "UTF-8",
        );

        $breadcrumb_html .= '<li class="forum-breadcrumb__item">';
        if ($counter > 1) {
            $breadcrumb_html .=
                '<span class="forum-breadcrumb__sep" aria-hidden="true">&rsaquo;</span>';
        }

        if ($url !== "" && $counter < $total) {
            $breadcrumb_html .= '<a href="' . $url . '">';
            if ($counter === 1) {
                $breadcrumb_html .=
                    '<i class="fa fa-home forum-breadcrumb__home" aria-hidden="true"></i>';
            }
            $breadcrumb_html .= $title . "</a>";
        } else {
            $breadcrumb_html .=
                '<span class="forum-breadcrumb__current" aria-current="page">' .
                $title .
                "</span>";
        }
        $breadcrumb_html .= "</li>";
    }

    $breadcrumb_html .= "</ol></nav>";
}

// -------------------------------------------------
// 5. KONU SAHİBİ
// -------------------------------------------------
$author = $db->super_query(
    "SELECT name, user_id, forum_points, forum_rank_id, forum_post_count
    FROM " .
        USERPREFIX .
        "_users WHERE user_id = '" . intval($topic["user_id"]) . "'",
);
$author_name = ($author && !empty($author["name"])) ? $author["name"] : $lang['forum_ajax_quote_guest'];

// -------------------------------------------------
// 6. SAYFALAMA AYARLARI
// -------------------------------------------------
$perpage = max(1, intval($forum_cfg["posts_per_page"]));

$total_posts = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_posts WHERE topic_id = '{$tid}' AND is_deleted = 0 AND is_approved = 1",
);
$total_posts = intval($total_posts["cnt"]);
$total_pages = max(1, (int) ceil($total_posts / $perpage));

if (!empty($f_page_is_last)) {
    $last_pid = intval($topic["last_post_id"] ?? 0);
    header(
        "Location: " . forum_topic_post_url($tid, $topic["alt_name"], $last_pid),
        true,
        301,
    );
    exit();
}

$offset = ($f_page - 1) * $perpage;

// -------------------------------------------------
// 7. MESAJLARI ÇEK
// -------------------------------------------------
$posts = [];
$db->query(
    "SELECT p.*, u.name AS user_name, u.user_id AS uid, u.foto, u.email,
            u.forum_points, u.forum_rank_id, u.forum_post_count, u.user_group, u.signature
     FROM " .
        PREFIX .
        "_forum_posts p
     LEFT JOIN " .
        USERPREFIX .
        "_users u ON u.user_id = p.user_id
     WHERE p.topic_id = '{$tid}' AND p.is_deleted = 0 AND p.is_approved = 1
     ORDER BY p.date ASC
     LIMIT {$offset}, {$perpage}",
);
while ($row = $db->get_row()) {
    $posts[] = $row;
}

// -------------------------------------------------
// 8. BEĞENİ SAYILARI
// -------------------------------------------------
$like_counts = [];
if ($forum_cfg["enable_likes"] && count($posts)) {
    $post_ids = [];
    foreach ($posts as $p) {
        $post_ids[] = intval($p["id"]);
    }
    $in = implode(",", $post_ids);
    if ($in) {
        $db->query(
            "SELECT post_id, type, COUNT(*) AS cnt FROM " .
                PREFIX .
                "_forum_likes WHERE post_id IN ({$in}) GROUP BY post_id, type",
        );
        while ($lr = $db->get_row()) {
            $like_counts[$lr["post_id"]][$lr["type"]] = intval($lr["cnt"]);
        }
    }
}

// Konu Etiketlerini Çek (Fetch Topic Tags)
$tags_html = "";
$db->query("SELECT t.name, t.alt_name FROM " . PREFIX . "_forum_tags t 
            INNER JOIN " . PREFIX . "_forum_topic_tags tt ON tt.tag_id = t.id 
            WHERE tt.topic_id = '{$tid}'");
$tag_links = [];
while ($trow = $db->get_row()) {
    $tag_links[] = '<a href="' . $config['http_home_url'] . 'forum/etiket/' . urlencode($trow['alt_name']) . '/" class="text-xs bg-gray-100 hover:bg-gray-200 text-gray-600 px-2.5 py-1 rounded border transition flex items-center gap-1"><i class="fa fa-tag text-gray-400"></i>' . htmlspecialchars($trow['name'], ENT_QUOTES, "UTF-8") . '</a>';
}
if (count($tag_links) > 0) {
    $tags_html = '<div class="mt-3 mb-5 p-4 border border-gray-200 bg-white rounded shadow-sm flex flex-wrap items-center gap-2">
        <span class="text-xs font-bold text-gray-500 uppercase tracking-wider mr-1"><i class="fa fa-tags text-blue-500 mr-1"></i> ' . $lang['forum_topic_tags_label'] . '</span>' . implode('', $tag_links) . '</div>';
}

// EN İYİ CEVAP (best answer)
$best_post_id = intval($topic["best_post_id"] ?? 0);
$uid_ba = $is_logged ? intval($member_id["user_id"]) : 0;
$can_best =
    $is_logged &&
    !empty($forum_cfg["enable_best_answer"]) &&
    ($uid_ba === intval($topic["user_id"]) || intval($member_id["user_group"]) <= 2 || $is_cat_mod) &&
    empty($topic["is_locked"]);

// -------------------------------------------------
// 9. MESAJ SATIRLARINI NATIVE TPL'DE DERLE
// -------------------------------------------------
$post_html = "";

if (!class_exists('ParseFilter')) {
    include_once (ENGINE_DIR . '/classes/parse.class.php');
}
$parse = new ParseFilter();

foreach ($posts as $idx => $p) {
    $tpl->load_template("forum/post.tpl");
    forum_set_ui_lang($tpl, $lang);

    $p_name = htmlspecialchars(
        $p["user_name"] ?: $lang['forum_ajax_quote_guest'],
        ENT_QUOTES,
        "UTF-8",
    );
    $p_posts = intval($p["forum_post_count"]);
    $p_pts = intval($p["forum_points"]);
    
    $p_text = forum_word_filter($p["text"]);
    
    // 1. BBCode + HTML birlikte isle
    // DLE'nin BB_Parse() surumu basit etiketleri ([b], [i], [url] ...) cevirmiyor;
    // bu yuzden hafif parser her modda once calisir. HTML icerik etkilenmez.
    $has_html_tags = (bool) preg_match('/<[a-z][^>]*>/i', $p_text);

    $p_text = preg_replace('/\[b\](.*?)\[\/b\]/is', '<strong>$1</strong>', $p_text);
    $p_text = preg_replace('/\[i\](.*?)\[\/i\]/is', '<em>$1</em>', $p_text);
    $p_text = preg_replace('/\[u\](.*?)\[\/u\]/is', '<span style="text-decoration:underline;">$1</span>', $p_text);
    $p_text = preg_replace('/\[s\](.*?)\[\/s\]/is', '<s>$1</s>', $p_text);
    $p_text = preg_replace('/\[quote=([^\]]+)\](.*?)\[\/quote\]/is', '<blockquote class="border-l-4 border-blue-500 pl-4 italic my-2 text-gray-600 bg-gray-50 p-3 rounded"><strong>$1:</strong> $2</blockquote>', $p_text);
    $p_text = preg_replace('/\[quote\](.*?)\[\/quote\]/is', '<blockquote class="border-l-4 border-blue-500 pl-4 italic my-2 text-gray-600 bg-gray-50 p-3 rounded">$1</blockquote>', $p_text);
    $p_text = preg_replace('/\[url=(.*?)\](.*?)\[\/url\]/is', '<a href="$1" target="_blank" rel="nofollow">$2</a>', $p_text);
    $p_text = preg_replace('/\[url\](.*?)\[\/url\]/is', '<a href="$1" target="_blank" rel="nofollow">$1</a>', $p_text);
    $p_text = preg_replace('/\[img\](.*?)\[\/img\]/is', '<img src="$1" class="max-w-full rounded my-2" alt="">', $p_text);
    $p_text = preg_replace('/\[thumb\](.*?)\[\/thumb\]/is', '<img src="$1" class="max-w-full rounded my-2" alt="">', $p_text);
    $p_text = preg_replace('/\[code\](.*?)\[\/code\]/is', '<pre class="bg-gray-50 border rounded p-3 text-xs overflow-x-auto my-2 font-mono">$1</pre>', $p_text);

    if (!$has_html_tags) {
        $p_text = nl2br($p_text);
    }

    // BB_Parse(true) = wysiwyg modu: HTML'i escape ETMEZ, kalan BBCode'u isler
    if (method_exists($parse, 'BB_Parse')) {
        $p_text = $parse->BB_Parse($p_text, true);
    }
    // 2. BB_Parse "slashed" cikti uretir (harici linklere addslashes uygular);
    //    gosterim icin bir kez stripslashes, ardindan whitelist tabanli XSS temizligi.
    $p_text = forum_sanitize_html(stripslashes($p_text));

    $p_date = $p["date"];
    $p_id = intval($p["id"]);
    $p_num = $offset + $idx + 1;

    global $user_group;

    // Düşen / Seçilen Grup Rozeti — SADECE VERİ (HTML post.tpl'de)
    $g_id = intval($p["user_group"]);
    $g_name = "";
    $g_style = "color: var(--forum-text-secondary); border: 1px solid var(--forum-border-color); background-color: var(--forum-bg-subheader);";
    if (isset($user_group[$g_id])) {
        $g_name = htmlspecialchars($user_group[$g_id]['group_name'], ENT_QUOTES, "UTF-8");
        if ($g_id == 1) {
            $g_style = 'color: #e11d48; border: 1px solid rgba(225,29,72,.35); background-color: rgba(225,29,72,.12);';
        } elseif ($g_id == 2) {
            $g_style = 'color: #2563eb; border: 1px solid rgba(37,99,235,.35); background-color: rgba(37,99,235,.12);';
        } elseif ($g_id == 3) {
            $g_style = 'color: #059669; border: 1px solid rgba(5,150,105,.35); background-color: rgba(5,150,105,.12);';
        }
    }

    // Forum rütbesi — admin panelindeki puana göre hesaplanır
    $rank = forum_get_user_rank(intval($p["uid"]), $p_pts);
    $r_name = "";
    $r_color = "#9ca3af";
    if ($rank && !empty($rank["title"])) {
        $r_name = htmlspecialchars($rank["title"], ENT_QUOTES, "UTF-8");
        $r_color = htmlspecialchars($rank["color"], ENT_QUOTES, "UTF-8");
    }

    // Yıldız — SADECE VERİ (sayı + renk, HTML post.tpl'de)
    $star_count = 1;
    $star_color = "#9ca3af";
    if ($p_pts >= 1000)     { $star_count = 5; $star_color = "#ec4899"; }
    elseif ($p_pts >= 500)  { $star_count = 5; $star_color = "#3b82f6"; }
    elseif ($p_pts >= 250)  { $star_count = 4; $star_color = "#10b981"; }
    elseif ($p_pts >= 100)  { $star_count = 3; $star_color = "#f59e0b"; }
    elseif ($p_pts >= 30)   { $star_count = 2; $star_color = "#8b5cf6"; }

    // Beğeni sayıları
    $likes    = intval($like_counts[$p_id]["like"]    ?? 0);
    $dislikes = intval($like_counts[$p_id]["dislike"] ?? 0);

    // Etiket Atamaları
    $tpl->set("{post_id}", $p_id);
    $tpl->set("{p_name}",  $p_name);
    $tpl->set("{p_posts}", $p_posts);
    $tpl->set("{p_pts}",   $p_pts);
    $tpl->set("{p_text}",  $p_text);
    $tpl->set("{p_date}",  $p_date);
    $tpl->set("{p_num}",   $p_num);
    $tpl->set("{likes}",    $likes);
    $tpl->set("{dislikes}", $dislikes);

    // En iyi cevap blokları (bu mesaj için)
    if ($best_post_id > 0 && $p_id === $best_post_id) {
        $tpl->set("[is-best-answer]", "");
        $tpl->set("[/is-best-answer]", "");
    } else {
        $tpl->set_block("'\\[is-best-answer\\](.*?)\\[/is-best-answer\\]'si", "");
    }
    if ($can_best) {
        $tpl->set("[can-best]", "");
        $tpl->set("[/can-best]", "");
    } else {
        $tpl->set_block("'\\[can-best\\](.*?)\\[/can-best\\]'si", "");
    }

    // Düzenleme geçmişi (edited indicator + history link)
    if (!empty($forum_cfg["enable_edit_history"]) && !empty($p["updated_at"])) {
        $tpl->set(
            "{p_edited}",
            ($lang["forum_edited_on"] ?? "Düzenlendi") .
                ": " .
                htmlspecialchars((string) $p["updated_at"], ENT_QUOTES, "UTF-8"),
        );
        $tpl->set("[p-edited]", "");
        $tpl->set("[/p-edited]", "");
    } else {
        $tpl->set_block("'\\[p-edited\\](.*?)\\[/p-edited\\]'si", "");
    }
    $tpl->set(
        "{p_history_url}",
        $config["http_home_url"] . "index.php?do=forum&action=history&post_id=" . $p_id,
    );
    $p_uid = intval($p["user_id"]);
    $can_hist =
        !empty($forum_cfg["enable_edit_history"]) &&
        $is_logged &&
        ($p_uid === intval($member_id["user_id"]) || intval($member_id["user_group"]) <= 2 || $is_cat_mod);
    if ($can_hist) {
        $tpl->set("[can-history]", "");
        $tpl->set("[/can-history]", "");
    } else {
        $tpl->set_block("'\\[can-history\\](.*?)\\[/can-history\\]'si", "");
    }
    if (!empty($forum_cfg["enable_quotes"])) {
        $tpl->set("[can-quote]", "");
        $tpl->set("[/can-quote]", "");
    } else {
        $tpl->set_block("'\\[can-quote\\](.*?)\\[/can-quote\\]'si", "");
    }

    // İMZA (Signature)
    $p_sig_html = "";
    $p_sig_raw = trim((string) ($p["signature"] ?? ""));
    if ($p_sig_raw !== "") {
        $p_sig_raw = forum_word_filter($p_sig_raw);
        if (method_exists($parse, 'BB_Parse')) {
            $p_sig_raw = $parse->BB_Parse($p_sig_raw, true);
        }
        // BBCode fallback (imzalar sıklıkla BBCode ile yazılır)
        if (strpos($p_sig_raw, '[') !== false) {
            $p_sig_raw = preg_replace('/\[b\](.*?)\[\/b\]/is', '<b>$1</b>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[i\](.*?)\[\/i\]/is', '<i>$1</i>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[u\](.*?)\[\/u\]/is', '<u>$1</u>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[s\](.*?)\[\/s\]/is', '<s>$1</s>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[url=(.*?)\](.*?)\[\/url\]/is', '<a href="$1" rel="nofollow">$2</a>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[url\](.*?)\[\/url\]/is', '<a href="$1" rel="nofollow">$1</a>', $p_sig_raw);
            $p_sig_raw = preg_replace('/\[img\](.*?)\[\/img\]/is', '<img src="$1" alt="">', $p_sig_raw);
        }
        $p_sig_html = forum_sanitize_html(stripslashes($p_sig_raw));
    }
    $tpl->set("{p_signature}", $p_sig_html);
    if ($p_sig_html !== "" && (trim(strip_tags($p_sig_html)) !== "" || strpos($p_sig_html, "<img") !== false)) {
        $tpl->set("[p-has-signature]", "");
        $tpl->set("[/p-has-signature]", "");
        $tpl->set_block("'\\[p-no-signature\\](.*?)\\[/p-no-signature\\]'si", "");
    } else {
        $tpl->set_block("'\\[p-has-signature\\](.*?)\\[/p-has-signature\\]'si", "");
        $tpl->set("[p-no-signature]", "");
        $tpl->set("[/p-no-signature]", "");
    }
    // IP and GeoIP lookup
    $p_ip_val = trim($p["ip"] ?? "");
    $p_ip_html = $lang['forum_topic_not_specified'];
    
    if ($p_ip_val) {
        $p_ip_html = htmlspecialchars($p_ip_val, ENT_QUOTES, "UTF-8");
        
        // GeoIP Country Lookup
        $country_code = 'UNKNOWN';
        if (class_exists('DLECountry')) {
            $country_code = DLECountry::Get($p_ip_val);
        } else {
            $geo_class = ENGINE_DIR . '/classes/geoip/geo.class.php';
            if (file_exists($geo_class)) {
                include_once DLEPlugins::Check($geo_class);
                if (class_exists('DLECountry')) {
                    $country_code = DLECountry::Get($p_ip_val);
                }
            }
        }
        
        $flag_html = '';
        if ($country_code && $country_code !== 'UNKNOWN' && $country_code !== '-') {
            $country_lower = strtolower($country_code);
            $flag_path = 'public/flags/' . $country_lower . '.png';
            if (file_exists(ROOT_DIR . '/' . $flag_path)) {
                $flag_html = '<img src="' . $config['http_home_url'] . $flag_path . '" alt="' . $country_code . '" title="' . $country_code . '" style="vertical-align: middle; margin-right: 5px; width: 16px; height: 11px; border: 1px solid #e5e7eb; border-radius: 1px; display: inline-block;" /> ';
            }
        }
        
        // Check if user is Admin or Moderator to see interactive DLE IP dropdown menu
        if ($is_logged && ($member_id['user_group'] == 1 || $member_id['user_group'] == 2)) {
            $ip_info_lang = $lang['ip_info'] ?? 'IP Adres Bilgisi';
            $ip_tools_lang = $lang['ip_tools'] ?? 'Kullanıcı Ara';
            $ip_ban_lang = $lang['ip_ban'] ?? 'IP Adresini Yasakla';

            $ip_safe_html = htmlspecialchars($p_ip_val, ENT_QUOTES, "UTF-8");
            $ip_safe_url = rawurlencode($p_ip_val);
            $js_ip = htmlspecialchars(json_encode($p_ip_val, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8");
            $js_info = htmlspecialchars(json_encode($ip_info_lang, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8");
            $js_tools = htmlspecialchars(json_encode($ip_tools_lang, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8");
            $js_ban = htmlspecialchars(json_encode($ip_ban_lang, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8");

            $p_ip_html = $flag_html . "<a onclick=\"return dropdownmenu(this, event, IPMenu({$js_ip}, {$js_info}, {$js_tools}, {$js_ban}), '190px')\" href=\"https://www.nic.ru/whois/?searchWord={$ip_safe_url}\" target=\"_blank\" rel=\"noopener\" class=\"forum-ip-link\">{$ip_safe_html}</a>";
        } else {
            $p_ip_html = $flag_html . htmlspecialchars($p_ip_val, ENT_QUOTES, "UTF-8");
        }
    }
    
    $tpl->set("{p_ip}", $p_ip_html);
    $tpl->set("{http_home_url}", $config["http_home_url"]);

    // Grup rozet verisi (HTML post.tpl'de)
    $tpl->set("{p_group_id}",    $g_id);
    $tpl->set("{p_group_name}",  $g_name);
    $tpl->set("{p_group_style}", $g_style);

    // Rütbe verisi (HTML post.tpl'de)
    $tpl->set("{p_rank_name}",  $r_name);
    $tpl->set("{p_rank_color}", $r_color);
    $tpl->set(
        "{p_rank_html}",
        $rank ? forum_rank_render_badge_html($rank, "post") : "",
    );

    // Yıldız verisi (HTML post.tpl'de)
    $tpl->set("{p_star_count}", $star_count);
    $tpl->set("{p_star_color}", $star_color);

    // -------------------------------------------------
    // Hızlı Bağlantılar — E-POSTA, ÖZEL MESAJ, BUL
    // -------------------------------------------------
    $p_uid_val      = intval($p["uid"]);
    $p_name_enc     = urlencode($p["user_name"] ?: "");
    $home           = $config["http_home_url"];

    // E-Posta: Yalnızca kayıtlı üye ve e-postası varsa göster
    $p_has_email = ($p_uid_val > 0 && !empty($p["email"]));
    $p_email_href = $p_has_email
        ? $home . "index.php?do=feedback&user=" . $p_uid_val
        : "#";

    // Özel Mesaj: Giriş yapılmış, hedef kayıtlı üye, kendine değil
    $p_can_pm = ($is_logged
                 && $p_uid_val > 0
                 && $p_uid_val !== intval($member_id["user_id"]));
    $p_pm_href = $p_can_pm
        ? $home . "index.php?do=pm&doaction=newpm&username=" . $p_name_enc
        : "#";
    $p_pm_onclick = $p_can_pm
        ? "DLESendPM(" . htmlspecialchars(json_encode((string) $p["user_name"], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8") . "); return false;"
        : "return false;";

    // BUL: Forumda bu kullanıcının gönderilerini bul (forum profil sayfası)
    $p_find_href = ($p_uid_val > 0)
        ? $home . "index.php?do=forum&action=profile&user=" . $p_name_enc
        : "#";

    $tpl->set("{topic_id}",     $tid);
    $tpl->set("{p_uid}",        $p_uid_val);
    $tpl->set("{p_email_href}", $p_email_href);
    $tpl->set("{p_pm_href}",    $p_pm_href);
    $tpl->set("{p_pm_onclick}", $p_pm_onclick);
    $tpl->set("{p_find_href}",  $p_find_href);

    // Blok etiketleri
    $tpl->set_block("'\\[has-email\\](.*?)\\[/has-email\\]'si",  $p_has_email ? "\\1" : "");
    $tpl->set_block("'\\[no-email\\](.*?)\\[/no-email\\]'si",    $p_has_email ? ""    : "\\1");
    $tpl->set_block("'\\[can-pm\\](.*?)\\[/can-pm\\]'si",        $p_can_pm    ? "\\1" : "");
    $tpl->set_block("'\\[no-pm\\](.*?)\\[/no-pm\\]'si",          $p_can_pm    ? ""    : "\\1");
    $tpl->set_block("'\\[has-profile\\](.*?)\\[/has-profile\\]'si", ($p_uid_val > 0) ? "\\1" : "");

    // Rütbe bloğu — [p-has-rank] yalnızca rütbe varsa açılır
    if ($r_name !== "") {
        $tpl->set("[p-has-rank]",  "");
        $tpl->set("[/p-has-rank]", "");
    } else {
        $tpl->set_block("'\\[p-has-rank\\](.*?)\\[/p-has-rank\\]'si", "");
    }

    // Avatar (HTML post.tpl'de — sadece URL gönder) — avatar kabı post.tpl'de

    $avatar_url = forum_user_avatar_url($p["foto"] ?? "", 100);
    if ($avatar_url !== "") {
        $tpl->set(
            "{avatar}",
            '<img class="w-full h-full object-cover rounded" src="' .
                htmlspecialchars($avatar_url, ENT_QUOTES, "UTF-8") .
                '" alt="' .
                $p_name .
                '">',
        );
    } else {
        // Pastel tonlarda harika bir varsayılan profil kutusu (Inline style ile her temada kusursuz)
        $tpl->set("{avatar}", '<div style="width:100%; height:100%; background:#f0f9ff; display:flex; align-items:center; justify-center:center; display:-webkit-flex; -webkit-align-items:center; -webkit-justify-content:center; justify-content:center; border-radius:4px;"><i class="fa fa-user" style="font-size:42px; color:#93c5fd;"></i></div>');
    }

    // "Konu Sahibi" rozeti sadece 1. sayfa ve 1. mesajda (#1) görünür.
    if ($f_page == 1 && $idx == 0) {
        $tpl->set_block("'\\[owner\\](.*?)\\[/owner\\]'si", "\\1");
    } else {
        $tpl->set_block("'\\[owner\\](.*?)\\[/owner\\]'si", "");
    }

    // Düzenleme yetki kontrolü (Edit permission check)
    $can_edit = false;
    $is_post_owner = ($is_logged && intval($p['user_id']) === intval($member_id['user_id']));
    $is_mod_user = ($is_logged && $member_id['user_group'] <= 2); // Admin (1), Moderatör (2)
    
    if ($is_logged) {
        if ($is_mod_user) {
            $can_edit = true;
        } elseif ($is_post_owner) {
            if ($f_page == 1 && $idx == 0) {
                // Konuyu açan kişi kendi ana konusunu her zaman düzenleyebilir!
                $can_edit = true;
            } else {
                // Cevaplarını sadece ilk 15 dakikada düzenleyebilir!
                $post_time = strtotime($p['date']);
                $elapsed = (time() - $post_time) / 60;
                if ($elapsed <= 15) {
                    $can_edit = true;
                }
            }
        }
    }
    
    if ($can_edit) {
        $tpl->set_block("'\\[edit\\](.*?)\\[/edit\\]'si", "\\1");
    } else {
        $tpl->set_block("'\\[edit\\](.*?)\\[/edit\\]'si", "");
    }

    // Şikayet Et yetki kontrolü (Complaint permission check)
    if ($is_logged && intval($member_id['user_id']) !== intval($p['user_id'])) {
        $tpl->set_block("'\\[complaint\\](.*?)\\[/complaint\\]'si", "\\1");
    } else {
        $tpl->set_block("'\\[complaint\\](.*?)\\[/complaint\\]'si", "");
    }

    $tpl->compile("forum_post_compiled");
    $post_html .= $tpl->result["forum_post_compiled"];
    $tpl->result["forum_post_compiled"] = "";
    $tpl->clear();
    
    // Eğer 1. sayfa ve 1. mesaj bittiyse etiketleri hemen ardından ekle
    if ($f_page == 1 && $idx == 0 && !empty($tags_html)) {
        $post_html .= $tags_html;
    }
}

// En iyi cevap özet kutusu
$best_box_html = "";
if ($best_post_id > 0 && !empty($forum_cfg["enable_best_answer"])) {
    $best_link = forum_topic_post_url($tid, $topic["alt_name"], $best_post_id);
    $best_box_html =
        '<div class="forum-best-box"><i class="fa fa-check-circle" aria-hidden="true"></i> <b>' .
        ($lang["forum_best_box"] ?? "En iyi cevap seçildi") .
        '</b> <a href="' .
        $best_link .
        '">#' .
        $best_post_id .
        "</a></div>";
}

// -------------------------------------------------
// 9.5 ANKET VE ETİKET SİSTEMİ (POLL & TAGS)
// -------------------------------------------------
$poll_html = "";
$poll = !empty($forum_cfg["enable_polls"])
    ? $db->super_query("SELECT * FROM " . PREFIX . "_forum_polls WHERE topic_id = '{$tid}'")
    : null;
if ($poll && isset($poll['id'])) {
    $pid = intval($poll['id']);
    
    // Kullanıcı oy kullandı mı kontrolü
    $uid = $is_logged ? intval($member_id['user_id'] ?? 0) : 0;
    $has_voted = 0;
    if ($uid > 0) {
        $vote_check = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_poll_votes WHERE poll_id = '{$pid}' AND user_id = '{$uid}'");
        $has_voted = intval($vote_check['cnt'] ?? 0) > 0 ? 1 : 0;
    } else {
        $has_voted = 1; // Misafirler varsayılan olarak oylayamaz
    }
    
    // Süre kontrolü
    $is_expired = 0;
    if ($poll['end_date'] && strtotime($poll['end_date']) < time()) {
        $is_expired = 1;
    }
    $is_closed = intval($poll['is_closed']) || $is_expired || !empty($topic['is_locked']) || !forum_topic_can_reply($topic['access'] ?? '');
    
    // Oy verme işlemi
    if (isset($_POST['submit_poll_vote']) && !$has_voted && !$is_closed && $uid > 0) {
        // CSRF korumasi
        if (!isset($_POST['user_hash']) || !hash_equals((string) $dle_login_hash, (string) $_POST['user_hash'])) {
            msgbox($lang['forum_csrf_title'], $lang['forum_csrf_desc']);
            return;
        }

        $raw_opts = $_POST['poll_options'] ?? [];
        if (!is_array($raw_opts)) {
            $raw_opts = [$raw_opts];
        }
        $selected_opts = array_values(array_unique(array_filter(array_map('intval', $raw_opts), function ($v) {
            return $v > 0;
        })));
        $max_allowed = intval($poll['multiple']) ? max(1, intval($poll['max_choices'] ?? 1)) : 1;
        if (count($selected_opts) > $max_allowed) {
            $selected_opts = array_slice($selected_opts, 0, $max_allowed);
        }
        
        $voted_cnt = 0;
        foreach ($selected_opts as $opt_id) {
            // Secenek gercekten bu ankete mi ait? (baska anketin oyunu sisirmeyi engelle)
            $opt_check = $db->super_query("SELECT id FROM " . PREFIX . "_forum_poll_options WHERE id = '{$opt_id}' AND poll_id = '{$pid}'");
            if (empty($opt_check['id'])) continue;

            // Mükerrer oy kontrolü: yalnızca gerçekten yeni oy eklendiyse sayacı artır
            $already = $db->super_query("SELECT id FROM " . PREFIX . "_forum_poll_votes WHERE poll_id = '{$pid}' AND option_id = '{$opt_id}' AND user_id = '{$uid}'");
            if (!empty($already['id'])) continue;

            $db->query("INSERT IGNORE INTO " . PREFIX . "_forum_poll_votes (poll_id, option_id, user_id, date) 
                        VALUES ('{$pid}', '{$opt_id}', '{$uid}', NOW())");
            $db->query("UPDATE " . PREFIX . "_forum_poll_options SET votes = votes + 1 WHERE id = '{$opt_id}'");
            $voted_cnt++;
        }
        if ($voted_cnt > 0) {
            $has_voted = 1;
            header("Location: " . forum_topic_post_url($tid, $topic['alt_name']));
            exit;
        }
    }
    
    // Seçenekleri çek
    $options = [];
    $total_votes = 0;
    $db->query("SELECT * FROM " . PREFIX . "_forum_poll_options WHERE poll_id = '{$pid}' ORDER BY posi ASC, id ASC");
    while ($opt_row = $db->get_row()) {
        $options[] = $opt_row;
        $total_votes += intval($opt_row['votes']);
    }
    
    // Anket Arayüzünü Oluştur (Premium Forum Tasarımı)
    $poll_html .= '<div class="forum-category-block forum-poll-block">';
    $poll_html .= '  <div class="forum-cat-bar forum-cat-header"><h2 class="forum-cat-title"><i class="fa fa-bar-chart" aria-hidden="true"></i> ' . $lang['forum_topic_poll_label'] . ' ' . htmlspecialchars($poll['question'], ENT_QUOTES, "UTF-8") . '</h2></div>';
    $poll_html .= '  <div class="forum-poll-body">';
    
    $view_results = isset($_GET['view_poll_results']) ? 1 : 0;
    if ($has_voted || $is_closed || $view_results) {
        // Sonuçları Göster
        $poll_html .= '    <div class="forum-poll-results">';
        $rank = 0;
        foreach ($options as $opt) {
            $rank++;
            $votes = intval($opt['votes']);
            $pct = $total_votes > 0 ? round(($votes / $total_votes) * 100) : 0;
            
            // En yüksek oy alan seçenek farklı renk alsın
            $bar_class = 'forum-poll-bar-fill';
            if ($pct >= 50) $bar_class .= ' forum-poll-bar-high';
            elseif ($pct >= 25) $bar_class .= ' forum-poll-bar-mid';
            
            $poll_html .= '      <div class="forum-poll-option">';
            $poll_html .= '        <div class="forum-poll-option-head"><span class="forum-poll-option-text">' . htmlspecialchars($opt['text'], ENT_QUOTES, "UTF-8") . '</span><span class="forum-poll-option-stat">' . sprintf($lang['forum_topic_votes_pct'], $votes, $pct) . '</span></div>';
            $poll_html .= '        <div class="forum-poll-bar"><div class="' . $bar_class . '" style="width:' . $pct . '%"></div></div>';
            $poll_html .= '      </div>';
        }
        $poll_html .= '      <div class="forum-poll-footer"><i class="fa fa-info-circle"></i> ' . $lang['forum_topic_total_votes'] . ' <strong>' . $total_votes . '</strong>';
        if ($is_closed) {
            $poll_html .= ' <span class="forum-poll-closed-badge">' . $lang['forum_topic_poll_closed'] . '</span>';
        }
        $poll_html .= '      </div>';
        $poll_html .= '    </div>';
    } else {
        // Oylama Formunu Göster
        $poll_html .= '    <form method="post" action="" class="forum-poll-form">';
        $poll_html .= '      <input type="hidden" name="user_hash" value="' . htmlspecialchars($dle_login_hash ?? "", ENT_QUOTES, "UTF-8") . '">';
        $input_type = $poll['multiple'] ? 'checkbox' : 'radio';
        $max_lbl = $poll['multiple'] && $poll['max_choices'] > 1 ? ' <span class="forum-poll-max-hint">(' . sprintf($lang['forum_topic_poll_max_choices'], intval($poll['max_choices'])) . ')</span>' : '';
        
        $poll_html .= '      <div class="forum-poll-vote-hint">' . $lang['forum_topic_poll_vote_hint'] . $max_lbl . '</div>';
        $poll_html .= '      <div class="forum-poll-options-list">';
        foreach ($options as $opt) {
            $poll_html .= '        <label class="forum-poll-vote-label">';
            $poll_html .= '          <input type="' . $input_type . '" name="poll_options[]" value="' . $opt['id'] . '" class="forum-poll-input">';
            $poll_html .= '          <span>' . htmlspecialchars($opt['text'], ENT_QUOTES, "UTF-8") . '</span>';
            $poll_html .= '        </label>';
        }
        $poll_html .= '      </div>';
        $poll_html .= '      <div class="forum-poll-actions">';
        $poll_html .= '        <button type="submit" name="submit_poll_vote" class="forum-btn-action forum-poll-submit-btn"><i class="fa fa-check"></i> ' . $lang['forum_topic_poll_submit'] . '</button>';
        if ($is_logged) {
            $poll_html .= '        <a href="?view_poll_results=1" class="forum-poll-results-link"><i class="fa fa-eye"></i> ' . $lang['forum_topic_poll_view_results'] . '</a>';
        } else {
            $poll_html .= '        <span class="forum-poll-guest-hint">' . $lang['forum_topic_poll_login_required'] . '</span>';
        }
        $poll_html .= '      </div>';
        $poll_html .= '    </form>';
    }
    $poll_html .= '  </div>';
    $poll_html .= '</div>';
}

// -------------------------------------------------
// 10. ANA ŞABLONA BASMA (TOPIC.TPL)
// -------------------------------------------------
// Forum editorunu yukle (yalnizca giris yapmis kullanicilar icin)
$allow_post_reply = forum_topic_can_reply($topic);

if (!$is_logged) {
    $wysiwyg = "";
} elseif (!$allow_post_reply) {
    $wysiwyg = '<div class="alert alert-warning text-sm p-4 rounded-lg" style="background:#fffbeb; border:1px solid #fef3c7; color:#b45309;"><i class="fa fa-exclamation-triangle mr-2"></i> ' . $lang['forum_topic_reply_limited'] . '</div>';
} elseif ($forum_cfg["editor_enabled"]) {
    include_once DLEPlugins::Check(ENGINE_DIR . "/modules/forum/editor_helpers.php");
    $editor_type = forum_get_editor_type($forum_cfg, "reply");
    forum_register_editor_assets($editor_type, $js_array, $css_array, $lang);
    $f_editor_id = "forum-reply-textarea";
    $f_editor_news_id = -intval($tid);
    $f_editor_height = 250;
    $f_editor_mode = "reply";
    $f_editor_context = "reply";
    include_once DLEPlugins::Check(ENGINE_DIR . "/editor/forum.php");
} else {
    $wysiwyg = '<textarea name="text" id="forum-reply-textarea" rows="4" class="w-full border border-gray-300 rounded-lg p-3 text-sm" placeholder="' . $lang['forum_topic_placeholder'] . '"></textarea>';
}

$tpl->load_template("forum/topic.tpl");
forum_set_ui_lang($tpl, $lang);
$tpl->set(
    "{reply_captcha}",
    function_exists("forum_captcha_active") && forum_captcha_active("reply")
        ? forum_captcha_html()
        : "",
);

// OKUNDU KAYDI (kalıcı okundu takibi)
if ($is_logged && intval($member_id["user_id"]) > 0) {
    $ruid = intval($member_id["user_id"]);
    $rlast = intval($topic["last_post_id"]);
    $db->query("INSERT INTO " . PREFIX . "_forum_readlog (user_id, topic_id, last_read_post, date)
                VALUES ('{$ruid}', '{$tid}', '{$rlast}', NOW())
                ON DUPLICATE KEY UPDATE last_read_post=VALUES(last_read_post), date=NOW()");
}

// -------------------------------------------------
// KİM GÖRÜNTÜLÜYOR (who's viewing)
// -------------------------------------------------
$viewing_count = 0;
$viewing_html = "";
if (!empty($forum_cfg["enable_viewers"])) {
if ($is_logged && intval($member_id["user_id"]) > 0) {
    $vuid = intval($member_id["user_id"]);
    $db->query(
        "INSERT INTO " . PREFIX . "_forum_viewing (topic_id, user_id, date) VALUES ('{$tid}','{$vuid}',NOW())
         ON DUPLICATE KEY UPDATE date=NOW()",
    );
}
$db->query(
    "DELETE FROM " . PREFIX . "_forum_viewing WHERE topic_id='{$tid}' AND date < NOW() - INTERVAL 10 MINUTE",
);
$vrow = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_viewing WHERE topic_id='{$tid}' AND date >= NOW() - INTERVAL 2 MINUTE",
);
$viewing_count = intval($vrow["cnt"]);
if ($viewing_count > 0) {
    $vnames = [];
    $db->query(
        "SELECT u.user_id, u.name FROM " . PREFIX . "_forum_viewing v
         INNER JOIN " . USERPREFIX . "_users u ON u.user_id = v.user_id
         WHERE v.topic_id='{$tid}' AND v.date >= NOW() - INTERVAL 2 MINUTE
         ORDER BY u.name ASC LIMIT 30",
    );
    while ($vr = $db->get_row()) {
        $vnm = htmlspecialchars(stripslashes($vr["name"]), ENT_QUOTES, "UTF-8");
        $vnames[] =
            '<a href="' .
            $config["http_home_url"] .
            "index.php?do=forum&action=profile&id=" .
            intval($vr["user_id"]) .
            '">' .
            $vnm .
            "</a>";
    }
    $viewing_html = implode(", ", $vnames);
}
}

// -------------------------------------------------
// BENZER KONULAR (similar topics)
// -------------------------------------------------
$similar_html = "";
if (!empty($forum_cfg["enable_similar"])) {
$similar_rows = [];
$similar_ids = [];
$tag_ids = [];
$db->query("SELECT tag_id FROM " . PREFIX . "_forum_topic_tags WHERE topic_id='{$tid}'");
while ($tg = $db->get_row()) {
    $tag_ids[] = intval($tg["tag_id"]);
}
if (!empty($tag_ids)) {
    $tag_in = implode(",", $tag_ids);
    $sim_cat_where = forum_cat_access_where("c");
    $sim_topic_where = forum_topic_access_where("t");
    $db->query(
        "SELECT t.id, t.title, t.alt_name, t.replies, t.views, COUNT(*) AS shared
         FROM " . PREFIX . "_forum_topic_tags tt
         INNER JOIN " . PREFIX . "_forum_topics t ON t.id = tt.topic_id
         INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
         WHERE tt.tag_id IN ({$tag_in}) AND tt.topic_id != '{$tid}'
               AND t.is_deleted=0 AND t.is_approved=1 AND {$sim_cat_where} AND {$sim_topic_where}
         GROUP BY t.id
         ORDER BY shared DESC, t.last_post_date DESC
         LIMIT 5",
    );
    while ($sr = $db->get_row()) {
        $similar_rows[] = $sr;
        $similar_ids[] = intval($sr["id"]);
    }
}
if (count($similar_rows) < 5) {
    $exclude = $similar_ids;
    $exclude[] = $tid;
    $excl_in = implode(",", array_map("intval", $exclude));
    $need = 5 - count($similar_rows);
    $sim_topic_where2 = forum_topic_access_where("t");
    $db->query(
        "SELECT t.id, t.title, t.alt_name, t.replies, t.views FROM " . PREFIX . "_forum_topics t
         WHERE t.cat_id='" . intval($topic["cat_id"]) . "' AND t.id NOT IN ({$excl_in})
               AND t.is_deleted=0 AND t.is_approved=1 AND {$sim_topic_where2}
         ORDER BY t.last_post_date DESC LIMIT {$need}",
    );
    while ($sr = $db->get_row()) {
        $similar_rows[] = $sr;
    }
}
$similar_html = "";
foreach ($similar_rows as $sr) {
    $s_id = intval($sr["id"]);
    $s_title = htmlspecialchars(stripslashes($sr["title"]), ENT_QUOTES, "UTF-8");
    $s_url = $config["http_home_url"] . "forum/topic/" . $s_id . "-" . $sr["alt_name"] . ".html";
    $s_meta =
        intval($sr["replies"]) . " " . ($lang["forum_rss_replies"] ?? "cevap") .
        " · " . intval($sr["views"]) . " " . ($lang["forum_rss_views"] ?? "görüntüleme");
    $similar_html .=
        '<a class="forum-similar__item" href="' . $s_url . '">' .
        '<span class="forum-similar__title"><i class="fa fa-comment-o" aria-hidden="true"></i> ' . $s_title . '</span>' .
        '<span class="forum-similar__meta">' . $s_meta . '</span>' .
        "</a>";
}
}

$tpl->set("{poll_block}", $poll_html);
$tpl->set("{tags_block}", "");

$tpl->set("{forum_breadcrumb}", $breadcrumb_html);
$tpl->set("{topic_title}",     $topic_title);
$tpl->set("{topic_id}",        $tid);
$tpl->set("{topic_views}",     intval($topic["views"]));
$tpl->set("{topic_replies}",   intval($topic["replies"]));
$tpl->set("{topic_date}",      $topic["date"]);
$tpl->set("{topic_is_locked}", $topic["is_locked"]);
$tpl->set("{topic_is_pinned}", $topic["is_pinned"]);
$tpl->set(
    "{pin_label}",
    $topic["is_pinned"] ? $lang['forum_topic_unpin'] : $lang['forum_topic_pin'],
);
$mod_visible = $can_moderate_topic || $can_edit_topic ? "block" : "none";
$tpl->set("{mod_display}", $mod_visible);
$tpl->set(
    "{mod_label}",
    $can_moderate_topic ? $lang["forum_topic_mod_label"] : $lang["forum_topic_actions_label"],
);
$tpl->set(
    "{topic_edit_url}",
    $can_edit_topic
        ? $config["http_home_url"] . "index.php?do=forum&action=edit&post_id=" . $first_post_id
        : "",
);
if ($can_edit_topic) {
    $tpl->set("[can-edit-topic]", "");
    $tpl->set("[/can-edit-topic]", "");
} else {
    $tpl->set_block("'\\[can-edit-topic\\](.*?)\\[/can-edit-topic\\]'si", "");
}
if ($can_moderate_topic) {
    $tpl->set("[can-moderate-topic]", "");
    $tpl->set("[/can-moderate-topic]", "");
} else {
    $tpl->set_block("'\\[can-moderate-topic\\](.*?)\\[/can-moderate-topic\\]'si", "");
}
$tpl->set("{lock_label}", $topic["is_locked"] ? $lang['forum_topic_unlock'] : $lang['forum_topic_lock']);

$allow_bump = $is_logged && (intval($member_id["user_group"]) <= 2 || $is_cat_mod || intval($topic["user_id"]) === intval($member_id["user_id"]));
if ($allow_bump) {
    $tpl->set("[allow-bump]", "");
    $tpl->set("[/allow-bump]", "");
} else {
    $tpl->set_block("'\\[allow-bump\\](.*?)\\[/allow-bump\\]'si", "");
}

// Sabit / Kilitli blokları — HTML tamamen topic.tpl'de
if ($topic_is_pinned) {
    $tpl->set("[topic-pinned]",  "");
    $tpl->set("[/topic-pinned]", "");
} else {
    $tpl->set_block("'\\[topic-pinned\\](.*?)\\[/topic-pinned\\]'si", "");
}
if ($topic_is_locked) {
    $tpl->set("[topic-locked]",  "");
    $tpl->set("[/topic-locked]", "");
} else {
    $tpl->set_block("'\\[topic-locked\\](.*?)\\[/topic-locked\\]'si", "");
}
$tpl->set("{author_name}", htmlspecialchars($author_name, ENT_QUOTES, "UTF-8"));
$tpl->set("{http_home_url}", $config["http_home_url"]);

// ABONELİK DURUMU (Subscription state)
$is_subscribed = false;
if (!empty($forum_cfg["enable_subscriptions"]) && $is_logged && intval($member_id["user_id"]) > 0) {
    $srow = $db->super_query("SELECT id FROM " . PREFIX . "_forum_subs WHERE topic_id='{$tid}' AND user_id='" . intval($member_id["user_id"]) . "'");
    $is_subscribed = !empty($srow["id"]);
}
if ($is_subscribed) {
    $tpl->set("[is-subscribed]", "");
    $tpl->set("[/is-subscribed]", "");
    $tpl->set_block("'\\[not-subscribed\\](.*?)\\[/not-subscribed\\]'si", "");
} else {
    $tpl->set_block("'\\[is-subscribed\\](.*?)\\[/is-subscribed\\]'si", "");
    $tpl->set("[not-subscribed]", "");
    $tpl->set("[/not-subscribed]", "");
}

// KONU PUANLAMA (5 yıldız)
$rating_html = "";
if (!empty($forum_cfg["enable_topic_rating"])) {
    $uid_cur = $is_logged ? intval($member_id["user_id"]) : 0;

    $rrow = $db->super_query(
        "SELECT COUNT(*) AS cnt, AVG(rating) AS avg FROM " . PREFIX . "_forum_topic_ratings WHERE topic_id='{$tid}'",
    );
    $rating_count = intval($rrow["cnt"]);
    $rating_avg = $rating_count > 0 ? round(floatval($rrow["avg"]), 1) : 0;

    $rating_user = 0;
    if ($uid_cur > 0) {
        $ur = $db->super_query(
            "SELECT rating FROM " . PREFIX . "_forum_topic_ratings WHERE topic_id='{$tid}' AND user_id='{$uid_cur}'",
        );
        $rating_user = intval($ur["rating"] ?? 0);
    }

    $can_rate =
        $uid_cur > 0 && $uid_cur !== intval($topic["user_id"]) && !$topic_is_locked;

    $meta_txt =
        $rating_count > 0
            ? "(" .
                $rating_count .
                " " .
                ($lang["forum_rating_votes"] ?? "oy") .
                " · " .
                ($lang["forum_rating_avg"] ?? "ort.") .
                " " .
                number_format($rating_avg, 1) .
                ")"
            : $lang["forum_rating_none"] ?? "Henüz puan yok";

    $rating_html =
        '<div class="forum-rating" id="forum-rating">' .
        '<span class="forum-rating__label"><i class="fa fa-star" aria-hidden="true"></i> ' .
        ($lang["forum_rating_label"] ?? "Konu Puanı") .
        ':</span>' .
        '<span class="forum-rating__avg" id="forum-rating-avg">' .
        forum_rating_stars_html($rating_avg) .
        "</span>" .
        '<span class="forum-rating__meta" id="forum-rating-meta">' .
        htmlspecialchars($meta_txt, ENT_QUOTES, "UTF-8") .
        "</span>";

    if ($can_rate) {
        $pick_label =
            $rating_user > 0
                ? $lang["forum_rating_your"] ?? "Puanınız"
                : $lang["forum_rating_rate"] ?? "Puanla";
        $rating_html .=
            '<span class="forum-rating__pick">' .
            htmlspecialchars($pick_label, ENT_QUOTES, "UTF-8") .
            ': <span id="forum-rating-pick-stars">' .
            forum_rating_stars_html($rating_avg, true, $rating_user, $tid) .
            "</span></span>";
    } elseif ($uid_cur > 0 && $uid_cur === intval($topic["user_id"])) {
        $rating_html .=
            '<span class="forum-rating__pick forum-rating__pick--dim">' .
            ($lang["forum_rating_self"] ?? "Kendi konunuzu puanlayamazsınız") .
            "</span>";
    } elseif (!$is_logged) {
        $rating_html .=
            '<span class="forum-rating__pick forum-rating__pick--dim">' .
            ($lang["forum_rating_login"] ?? "Puanlamak için giriş yapın") .
            "</span>";
    }

    $rating_html .= "</div>";
}
$tpl->set("{topic_rating}", $rating_html);

// KONU TAŞIMA — kategori seçenekleri (yalnızca moderasyon yetkisi olanlara ve erişebildiği kategoriler)
$move_cat_opts = "";
if ($can_moderate_topic) {
    $move_where = forum_cat_access_where("c");
    $db->query("SELECT c.id, c.name FROM " . PREFIX . "_forum_cats c WHERE {$move_where} ORDER BY c.posi ASC, c.name ASC");
    while ($mcr = $db->get_row()) {
        $mcid = intval($mcr["id"]);
        if (!$is_group_mod && !forum_user_is_cat_mod(intval($member_id["user_id"]), $mcid) && $mcid !== intval($topic["cat_id"])) {
            continue;
        }
        $msel = ($mcid === intval($topic["cat_id"])) ? " selected" : "";
        $move_cat_opts .= '<option value="' . $mcid . '"' . $msel . '>' . htmlspecialchars(stripslashes($mcr["name"]), ENT_QUOTES, "UTF-8") . '</option>';
    }
}
$tpl->set("{move_category_options}", $move_cat_opts);
$tpl->set("{dle_login_hash}", $dle_login_hash);
$tpl->set("{drafts_enabled}", !empty($forum_cfg["enable_drafts"]) ? "true" : "false");

// ÇÖZÜLDÜ İŞARETİ
$topic_is_solved = !empty($forum_cfg["enable_solved"]) && !empty($topic["is_solved"]);
$can_solve =
    $is_logged &&
    !empty($forum_cfg["enable_solved"]) &&
    (intval($member_id["user_id"]) === intval($topic["user_id"]) ||
        intval($member_id["user_group"]) <= 2 ||
        $is_cat_mod);
$tpl->set(
    "{solve_label}",
    $topic_is_solved
        ? $lang["forum_unsolve"] ?? "Çözüldü işaretini kaldır"
        : $lang["forum_solve"] ?? "Çözüldü olarak işaretle",
);
if ($can_solve) {
    $tpl->set("[can-solve]", "");
    $tpl->set("[/can-solve]", "");
} else {
    $tpl->set_block("'\\[can-solve\\](.*?)\\[/can-solve\\]'si", "");
}
if ($topic_is_solved) {
    $tpl->set("[topic-solved]", "");
    $tpl->set("[/topic-solved]", "");
} else {
    $tpl->set_block("'\\[topic-solved\\](.*?)\\[/topic-solved\\]'si", "");
}

// BENZER KONULAR + KİM GÖRÜNTÜLÜYOR
$tpl->set("{similar_topics}", $similar_html);
if ($similar_html !== "") {
    $tpl->set("[has-similar]", "");
    $tpl->set("[/has-similar]", "");
} else {
    $tpl->set_block("'\\[has-similar\\](.*?)\\[/has-similar\\]'si", "");
}
$tpl->set("{viewing_users}", $viewing_html);
$tpl->set("{viewing_count}", $viewing_count);
if ($viewing_count > 0) {
    $tpl->set("[has-viewers]", "");
    $tpl->set("[/has-viewers]", "");
} else {
    $tpl->set_block("'\\[has-viewers\\](.*?)\\[/has-viewers\\]'si", "");
}
$tpl->set("{lang_code}", $lang["language_code"]);
$tpl->set("{lang_dir}", $lang["direction"]);

$tpl->set("{reply_editor}", $wysiwyg);

$tpl->set("{post_rows}", $post_html);
$tpl->set("{best_answer_box}", $best_box_html);

// Sayfalama
$pagination = "";
if ($total_pages > 1) {
    $pagination .= '<div class="flex justify-center gap-1 py-4">';
    $base =
        $config["http_home_url"] .
        "forum/topic/" .
        $tid .
        "-" .
        $topic["alt_name"] .
        "/page/";
    for ($i = 1; $i <= $total_pages; $i++) {
        $active =
            $i == $f_page
                ? "bg-blue-500 text-white"
                : "bg-white text-gray-700 hover:bg-gray-100";
        $pagination .=
            '<a href="' .
            $base .
            $i .
            '/" class="px-3 py-1.5 text-sm rounded border ' .
            $active .
            '">' .
            $i .
            "</a>";
    }
    $pagination .= "</div>";
}
$tpl->set("{pagination}", $pagination);

$tpl->compile("content");
$tpl->clear();
?>
