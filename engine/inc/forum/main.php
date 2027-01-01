<?php
/*
=====================================================
 Forge Forum Engine — Dashboard / Özet
-----------------------------------------------------
 File: engine/inc/forum/main.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/

if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

if (!function_exists("forum_plain_text_snippet")) {
    function forum_plain_text_snippet($text, $limit = 85)
    {
        $text = html_entity_decode(stripslashes((string) $text), ENT_QUOTES, "UTF-8");
        $text = strip_tags($text);

        for ($i = 0; $i < 5; $i++) {
            $next = preg_replace(
                '/\[quote(?:=[^\]]+)?\](.*?)\[\/quote\]/isu',
                '$1 ',
                $text,
            );
            if ($next === $text) {
                break;
            }
            $text = $next;
        }

        $paired = [
            "b",
            "i",
            "u",
            "s",
            "code",
            "hide",
            "spoiler",
            "left",
            "right",
            "center",
            "color",
            "size",
        ];
        foreach ($paired as $tag) {
            $text = preg_replace(
                '/\[' . $tag . '(?:=[^\]]+)?\](.*?)\[\/' . $tag . '\]/isu',
                '$1 ',
                $text,
            );
        }

        $text = preg_replace('/\[url=(.*?)\](.*?)\[\/url\]/isu', '$2 ', $text);
        $text = preg_replace('/\[url\](.*?)\[\/url\]/isu', '$1 ', $text);
        $text = preg_replace('/\[email=(.*?)\](.*?)\[\/email\]/isu', '$2 ', $text);
        $text = preg_replace('/\[email\](.*?)\[\/email\]/isu', '$1 ', $text);
        $text = preg_replace(
            '/\[(?:img|thumb|video|audio|media|attach|upload)[^\]]*\]/iu',
            '',
            $text,
        );
        $text = preg_replace('/\[\/[^\]]+\]/iu', '', $text);
        $text = preg_replace('/\[[^\]]+\]/iu', '', $text);
        $text = preg_replace('/\s+/u', ' ', trim($text));

        if ($limit > 0 && mb_strlen($text) > $limit) {
            $text = mb_substr($text, 0, $limit) . '...';
        }

        return $text;
    }
}

// SÜRÜM KONTROLÜ (Sistem Bilgisi)
// -------------------------------------------------
if (!function_exists("forum_normalize_upgrade_url")) {
    function forum_normalize_upgrade_url($url)
    {
        $url = trim(str_replace("&amp;", "&", (string) $url));
        if ($url === "") {
            return "";
        }

        // github.com/.../blob/branch/file.json → raw.githubusercontent.com
        if (preg_match(
            '#^https?://github\.com/([^/]+)/([^/]+)/blob/([^/]+)/(.+)$#i',
            $url,
            $m,
        )) {
            return "https://raw.githubusercontent.com/{$m[1]}/{$m[2]}/{$m[3]}/{$m[4]}";
        }

        return $url;
    }
}

if (!function_exists("forum_http_get")) {
    function forum_http_get($url)
    {
        if (function_exists("curl_init")) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt(
                $ch,
                CURLOPT_USERAGENT,
                "Forge-Forum-Update-Check/1.0",
            );
            $data = curl_exec($ch);
            curl_close($ch);

            if ($data !== false && $data !== "") {
                return $data;
            }
        }

        if (preg_match("/1|yes|on|true/i", ini_get("allow_url_fopen"))) {
            $ctx = stream_context_create([
                "http" => [
                    "timeout" => 6,
                    "header" => "User-Agent: Forge-Forum-Update-Check/1.0\r\n",
                ],
                "ssl" => [
                    "verify_peer" => true,
                    "verify_peer_name" => true,
                ],
            ]);
            $data = @file_get_contents($url, false, $ctx);
            if ($data !== false && $data !== "") {
                return $data;
            }
        }

        return false;
    }
}

if (!function_exists("forum_release_mirror_urls")) {
    function forum_release_mirror_urls($url)
    {
        $url = forum_normalize_upgrade_url($url);
        $urls = [];

        if ($url !== "") {
            $urls[] = $url;
        }

        if (
            preg_match(
                '#raw\.githubusercontent\.com/([^/]+)/([^/]+)/([^/]+)/(.+)$#i',
                $url,
                $m,
            )
        ) {
            $urls[] =
                "https://cdn.jsdelivr.net/gh/{$m[1]}/{$m[2]}@{$m[3]}/{$m[4]}";
        }

        return array_values(array_unique($urls));
    }
}

if (!function_exists("forum_fetch_release_json")) {
    function forum_fetch_release_json($url)
    {
        $cache_bust = "t=" . time();
        foreach (forum_release_mirror_urls($url) as $mirror) {
            $fetch_url =
                $mirror .
                (strpos($mirror, "?") === false ? "?" : "&") .
                $cache_bust;
            $data = forum_http_get($fetch_url);
            if ($data !== false && $data !== "") {
                return $data;
            }
        }

        return false;
    }
}

$forum_version = "1.0.0";
$forum_plugin_name = "";
$forum_upgrade_url =
    "https://raw.githubusercontent.com/dle-hub/Forge_Forum/main/release.json";
$forum_update = [
    "available" => false,
    "version" => "",
    "remote_version" => "",
    "url" => "",
    "checked" => false,
    "error" => "",
];

$plugin_info = $db->super_query(
    "SELECT name, version, upgradeurl FROM " .
        PREFIX .
        "_plugins WHERE name='Forge Forum' LIMIT 1",
);
if (!$plugin_info) {
    $plugin_info = $db->super_query(
        "SELECT name, version, upgradeurl FROM " .
            PREFIX .
            "_plugins WHERE upgradeurl LIKE '%Forge_Forum%release.json%' LIMIT 1",
    );
}
if ($plugin_info) {
    $forum_plugin_name = trim($plugin_info["name"] ?? "");
    if (!empty($plugin_info["version"])) {
        $forum_version = trim($plugin_info["version"]);
    }
    if (!empty($plugin_info["upgradeurl"])) {
        $forum_upgrade_url = forum_normalize_upgrade_url(
            $plugin_info["upgradeurl"],
        );
    }
}

$update_cache_file = ENGINE_DIR . "/cache/system/forum_update_check.json";
$force_recheck = !empty($_GET["recheck"]);
$remote_data = false;
if (!$force_recheck && is_file($update_cache_file) && (time() - filemtime($update_cache_file)) < 21600) {
    $remote_data = @file_get_contents($update_cache_file);
}
if ($remote_data === false || $remote_data === "") {
    $remote_data = forum_fetch_release_json($forum_upgrade_url);
    if ($remote_data) {
        @file_put_contents($update_cache_file, $remote_data);
    }
}
if ($remote_data) {
    $remote = json_decode(trim($remote_data), true);
    if (is_array($remote) && !empty($remote["version"])) {
        $forum_update["checked"] = true;
        $forum_update["remote_version"] = trim($remote["version"]);
        if (
            version_compare(
                $forum_update["remote_version"],
                $forum_version,
                ">",
            )
        ) {
            $forum_update["available"] = true;
            $forum_update["version"] = $forum_update["remote_version"];
            $raw_upd_url = trim((string) ($remote["url"] ?? ""));
            $forum_update["url"] = preg_match('#^https://#i', $raw_upd_url) ? $raw_upd_url : "";
        }
    } else {
        $forum_update["error"] = "invalid_json";
    }
} else {
    $forum_update["error"] = "fetch_failed";
}

// İSTATİSTİKLERİ ÇEK
// -------------------------------------------------
$stats = [];

// Toplam kategori
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_cats",
);
$stats["cats"] = intval($row["cnt"]);

$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_cats WHERE parent_id = 0",
);
$stats["root_cats"] = intval($row["cnt"]);

// Toplam konu
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_topics WHERE is_deleted = 0",
);
$stats["topics"] = intval($row["cnt"]);

// Toplam mesaj
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_posts WHERE is_deleted = 0",
);
$stats["posts"] = intval($row["cnt"]);

// Toplam kullanıcı (DLE users tablosundan)
$row = $db->super_query("SELECT COUNT(*) AS cnt FROM " . USERPREFIX . "_users");
$stats["users"] = intval($row["cnt"]);

// Son 24 saatte açılan konu
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_topics WHERE is_deleted = 0 AND date >= DATE_SUB(NOW(), INTERVAL 1 DAY)",
);
$stats["topics_24h"] = intval($row["cnt"]);

// Son 24 saatte atılan mesaj
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_posts WHERE is_deleted = 0 AND date >= DATE_SUB(NOW(), INTERVAL 1 DAY)",
);
$stats["posts_24h"] = intval($row["cnt"]);

// Onay bekleyen mesaj
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " .
        PREFIX .
        "_forum_posts WHERE is_approved = 0 AND is_deleted = 0",
);
$stats["pending"] = intval($row["cnt"]);

// Son kayıt olan üye
$row = $db->super_query(
    "SELECT name, user_id FROM " .
        PREFIX .
        "_users ORDER BY user_id DESC LIMIT 1",
);
$stats["last_user"] = $row;

// Son konu
$row = $db->super_query(
    "SELECT t.id, t.title, t.date, u.name FROM " .
        PREFIX .
        "_forum_topics t
    LEFT JOIN " .
        PREFIX .
        "_users u ON u.user_id = t.user_id
    WHERE t.is_deleted = 0
    ORDER BY t.date DESC LIMIT 1",
);
$stats["last_topic"] = $row;

$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_ranks",
);
$stats["ranks"] = intval($row["cnt"]);

// Bekleyen şikayet sayısı
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_reports WHERE status = 0",
);
$stats["pending_reports"] = intval($row["cnt"]);

// Onay bekleyen konular
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE is_approved = 0 AND is_deleted = 0",
);
$stats["pending_topics"] = intval($row["cnt"]);

// Onay bekleyen mesajlar
$row = $db->super_query(
    "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE is_approved = 0 AND is_deleted = 0",
);
$stats["pending_posts"] = intval($row["cnt"]);

// Son konuları çek (5 adet)
$last_topics = [];
$db->query("SELECT t.id, t.title, t.date, t.views, t.replies, t.alt_name, u.name as author 
            FROM " . PREFIX . "_forum_topics t
            LEFT JOIN " . USERPREFIX . "_users u ON u.user_id = t.user_id
            WHERE t.is_deleted = 0 AND t.is_approved = 1
            ORDER BY t.date DESC LIMIT 5");
while ($row = $db->get_row()) {
    $last_topics[] = $row;
}

// Son mesajları çek (5 adet)
$last_posts = [];
$db->query("SELECT p.id, p.topic_id, p.date, u.name as author, t.title as topic_title, t.alt_name as topic_alt_name, p.text 
            FROM " . PREFIX . "_forum_posts p
            LEFT JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
            LEFT JOIN " . USERPREFIX . "_users u ON u.user_id = p.user_id
            WHERE p.is_deleted = 0 AND p.is_approved = 1 AND t.is_deleted = 0 AND t.is_approved = 1
            ORDER BY p.date DESC LIMIT 5");
while ($row = $db->get_row()) {
    $last_posts[] = $row;
}
?>
<!-- İSTATİSTİK KARTLARI -->
<div class="row forum-stat-grid">
    <div class="col-sm-6 col-md-3">
        <div class="forum-stat forum-stat--blue">
            <div class="forum-stat__body">
                <b class="forum-stat__num"><?php echo $stats["cats"]; ?></b>
                <span class="forum-stat__label"><?php echo $lang['forum_stat_cats']; ?></span>
                <div class="forum-stat__sub"><svg class="ic" aria-hidden="true"><use href="#wb-i-folder"/></svg> <?php echo sprintf($lang['forum_stat_cats_sub'], $stats["root_cats"]); ?></div>
            </div>
            <svg class="ic forum-stat__icon" aria-hidden="true"><use href="#wb-i-folder"/></svg>
        </div>
    </div>

    <div class="col-sm-6 col-md-3">
        <div class="forum-stat forum-stat--green">
            <div class="forum-stat__body">
                <b class="forum-stat__num"><?php echo $stats["topics"]; ?></b>
                <span class="forum-stat__label"><?php echo $lang['forum_stat_topics']; ?></span>
                <div class="forum-stat__sub"><svg class="ic" aria-hidden="true"><use href="#wb-i-clock"/></svg> 24s: <?php echo $stats["topics_24h"]; ?> yeni</div>
            </div>
            <svg class="ic forum-stat__icon" aria-hidden="true"><use href="#wb-i-comment"/></svg>
        </div>
    </div>

    <div class="col-sm-6 col-md-3">
        <div class="forum-stat forum-stat--indigo">
            <div class="forum-stat__body">
                <b class="forum-stat__num"><?php echo $stats["posts"]; ?></b>
                <span class="forum-stat__label"><?php echo $lang['forum_stat_posts']; ?></span>
                <div class="forum-stat__sub"><svg class="ic" aria-hidden="true"><use href="#wb-i-clock"/></svg> 24s: <?php echo $stats["posts_24h"]; ?> yeni</div>
            </div>
            <svg class="ic forum-stat__icon" aria-hidden="true"><use href="#wb-i-comment"/></svg>
        </div>
    </div>

    <div class="col-sm-6 col-md-3">
        <div class="forum-stat forum-stat--amber">
            <div class="forum-stat__body">
                <b class="forum-stat__num"><?php echo $stats["users"]; ?></b>
                <span class="forum-stat__label"><?php echo $lang['forum_stat_users']; ?></span>
                <div class="forum-stat__sub"><svg class="ic" aria-hidden="true"><use href="#wb-i-user"/></svg> <?php echo htmlspecialchars($stats["last_user"]["name"] ?? "", ENT_QUOTES, "UTF-8"); ?></div>
            </div>
            <svg class="ic forum-stat__icon" aria-hidden="true"><use href="#wb-i-users"/></svg>
        </div>
    </div>
</div>

<div class="row mt-20">
    <!-- SOL SÜTUN -->
    <div class="col-lg-8">

        <?php if ($stats["pending_topics"] > 0 || $stats["pending_posts"] > 0): ?>
        <div class="alert alert-warning">
            <div><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-warn"/></svg> <?php echo sprintf($lang['forum_admin_pending_alert'], $stats["pending_topics"], $stats["pending_posts"]); ?></div>
            <a href="?mod=forum&action=approval" class="btn bg-warning btn-xs"><?php echo $lang['forum_menu_approval']; ?></a>
        </div>
        <?php endif; ?>

        <?php if ($stats["pending_reports"] > 0): ?>
        <div class="alert alert-danger">
            <div><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-warn"/></svg> <?php echo sprintf($lang['forum_admin_reports_alert'], $stats["pending_reports"]); ?></div>
            <a href="?mod=forum&action=reports" class="btn bg-danger btn-xs"><?php echo $lang['forum_menu_reports']; ?></a>
        </div>
        <?php endif; ?>

        <!-- SON HAREKETLER -->
        <div class="panel">
            <div class="panel-heading">
                <ul class="nav nav-tabs" role="tablist">
                    <li class="active"><a href="#tab-last-topics" data-dle="tab" role="tab" aria-controls="tab-last-topics" aria-selected="true" tabindex="0"><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-comment"/></svg> <?php echo $lang['forum_admin_latest_topics']; ?></a></li>
                    <li><a href="#tab-last-posts" data-dle="tab" role="tab" aria-controls="tab-last-posts" aria-selected="false" tabindex="-1"><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-edit"/></svg> <?php echo $lang['forum_admin_latest_posts']; ?></a></li>
                </ul>
            </div>
            <div class="tab-content">
                <div class="tab-pane active" id="tab-last-topics" role="tabpanel">
                    <?php if (count($last_topics) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th><?php echo $lang['forum_menu_topics']; ?></th>
                                    <th class="text-center"><?php echo $lang['forum_admin_views']; ?></th>
                                    <th class="text-center"><?php echo $lang['forum_admin_replies']; ?></th>
                                    <th class="text-right">Tarih</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($last_topics as $t): ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo htmlspecialchars(forum_admin_topic_url($t['id'], $t['alt_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="text-semibold text-primary">
                                            <?php echo htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <div class="text-muted text-size-small">
                                            Açan: <strong><?php echo htmlspecialchars($t['author'] ?: 'Misafir', ENT_QUOTES, 'UTF-8'); ?></strong>
                                        </div>
                                    </td>
                                    <td class="text-center"><span class="badge badge-default"><?php echo $t['views']; ?></span></td>
                                    <td class="text-center"><span class="badge bg-blue-600"><?php echo $t['replies']; ?></span></td>
                                    <td class="text-right text-muted text-size-small"><?php echo $t['date']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="panel-body text-center text-muted italic">
                        <svg class="ic position-left" aria-hidden="true"><use href="#wb-i-info"/></svg> <?php echo $lang['forum_admin_no_activity']; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="tab-pane" id="tab-last-posts" role="tabpanel" hidden>
                    <?php if (count($last_posts) > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Mesaj / Konu</th>
                                    <th class="text-right">Tarih</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($last_posts as $p):
                                    $snippet = forum_plain_text_snippet($p['text'], 85);
                                ?>
                                <tr>
                                    <td>
                                        <div>"<?php echo htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8'); ?>"</div>
                                        <div class="text-muted text-size-small">
                                            Yazan: <strong><?php echo htmlspecialchars($p['author'] ?: 'Misafir', ENT_QUOTES, 'UTF-8'); ?></strong> — Konu:
                                            <a href="<?php echo htmlspecialchars(forum_admin_topic_url($p['topic_id'], $p['topic_alt_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="text-primary">
                                                <?php echo htmlspecialchars($p['topic_title'], ENT_QUOTES, 'UTF-8'); ?>
                                            </a>
                                        </div>
                                    </td>
                                    <td class="text-right text-muted text-size-small"><?php echo $p['date']; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php else: ?>
                    <div class="panel-body text-center text-muted italic">
                        <svg class="ic position-left" aria-hidden="true"><use href="#wb-i-info"/></svg> <?php echo $lang['forum_admin_no_activity']; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- SAĞ SÜTUN -->
    <div class="col-lg-4">

        <!-- HIZLI İŞLEMLER -->
        <div class="panel">
            <div class="panel-heading"><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-refresh"/></svg> <?php echo $lang['forum_main_quick_actions']; ?></div>
            <div class="forum-quick">
                <a class="forum-quick__item" href="?mod=forum&action=topics">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-list"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_main_manage_topics']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_manage_topics_desc']; ?></span>
                    </span>
                </a>
                <a class="forum-quick__item" href="?mod=forum&action=categories">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-folder"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_main_manage_cats']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_manage_cats_desc']; ?></span>
                    </span>
                </a>
                <a class="forum-quick__item" href="?mod=forum&action=permissions">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-unlock"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_menu_permissions']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_permissions_desc']; ?></span>
                    </span>
                </a>
                <a class="forum-quick__item" href="?mod=forum&action=ranks">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-chart"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_menu_ranks']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_ranks_desc']; ?></span>
                    </span>
                </a>
                <a class="forum-quick__item" href="?mod=forum&action=wordfilter">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-filter"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_menu_wordfilter']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_wordfilter_desc']; ?></span>
                    </span>
                </a>
                <a class="forum-quick__item" href="?mod=forum&action=settings">
                    <span class="forum-quick__icon"><svg class="ic" aria-hidden="true"><use href="#wb-i-gear"/></svg></span>
                    <span class="forum-quick__body">
                        <span class="forum-quick__title"><?php echo $lang['forum_menu_settings']; ?></span>
                        <span class="forum-quick__desc"><?php echo $lang['forum_main_settings_desc']; ?></span>
                    </span>
                </a>
            </div>
        </div>

        <!-- SİSTEM BİLGİSİ -->
        <div class="panel mt-20">
            <div class="panel-heading"><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-info"/></svg> <?php echo $lang['forum_main_sys_info']; ?></div>
            <div class="table-responsive">
                <table class="table">
                    <tbody>
                        <tr>
                            <td><strong><?php echo $lang['forum_main_plugin_ver']; ?></strong></td>
                            <td class="text-right">
                                <span class="label label-info">v<?php echo htmlspecialchars($forum_version, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($forum_plugin_name): ?>
                                    <div class="text-muted text-size-small"><?php echo sprintf($lang['forum_main_update_db_note'], htmlspecialchars($forum_plugin_name, ENT_QUOTES, 'UTF-8')); ?></div>
                                <?php else: ?>
                                    <div class="text-danger text-size-small"><?php echo $lang['forum_main_update_db_missing']; ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td><strong><?php echo $lang['forum_main_update_remote_label']; ?></strong></td>
                            <td class="text-right">
                                <?php if ($forum_update['checked'] && !empty($forum_update['remote_version'])): ?>
                                    <span class="label label-default">v<?php echo htmlspecialchars($forum_update['remote_version'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td><strong><?php echo $lang['forum_main_update_status']; ?></strong></td>
                            <td class="text-right">
                                <?php if ($forum_update['available']): ?>
                                    <span class="label label-warning">v<?php echo htmlspecialchars($forum_update['version'], ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if (!empty($forum_update['url'])): ?>
                                        <a href="<?php echo htmlspecialchars($forum_update['url'], ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" class="text-primary"><?php echo $lang['forum_main_update_download']; ?></a>
                                    <?php endif; ?>
                                <?php elseif ($forum_update['checked']): ?>
                                    <span class="text-success"><svg class="ic" aria-hidden="true"><use href="#wb-i-check"/></svg> <?php echo $lang['forum_main_update_current']; ?></span>
                                <?php else: ?>
                                    <span class="text-muted"><?php echo $lang['forum_main_update_check_failed']; ?></span>
                                    <div class="text-muted text-size-small"><?php echo $lang['forum_main_update_check_hint']; ?></div>
                                <?php endif; ?>
                                <div><a href="?mod=forum&amp;action=main&amp;recheck=1" class="text-primary text-size-small"><?php echo $lang['forum_main_update_recheck']; ?></a></div>
                            </td>
                        </tr>
                        <tr>
                            <td><strong><?php echo $lang['forum_main_dle_ver']; ?></strong></td>
                            <td class="text-right text-muted"><?php echo $config['version_id']; ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php echo $lang['forum_main_table_prefix']; ?></strong></td>
                            <td class="text-right text-muted"><code><?php echo PREFIX; ?></code></td>
                        </tr>
                        <tr>
                            <td><strong>PHP Versiyonu</strong></td>
                            <td class="text-right text-muted"><?php echo phpversion(); ?></td>
                        </tr>
                        <tr>
                            <td><strong>MySQL Versiyonu</strong></td>
                            <td class="text-right text-muted"><?php echo $db->mysql_version; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
