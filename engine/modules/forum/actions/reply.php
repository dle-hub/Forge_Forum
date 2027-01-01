<?php
/*
=====================================================
 Forge Forum Engine — Cevap Yazma
-----------------------------------------------------
 File: engine/modules/forum/actions/reply.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

// -------------------------------------------------
// 1. YETKİ KONTROLÜ
// -------------------------------------------------
if (!$is_logged) {
    msgbox($lang['forum_access_denied'], $lang['forum_reply_login_required']);
    return;
}

// -------------------------------------------------
// 2. KONUYU BUL VE KONTROL ET
// -------------------------------------------------
$tid = $f_topic_id;
if (!$tid && isset($_POST["topic_id"])) {
    $tid = intval($_POST["topic_id"]);
}
if (!$tid) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_invalid_topic']);
    return;
}

$topic = $db->super_query(
    "SELECT * FROM " . PREFIX . "_forum_topics WHERE id = '{$tid}'",
);
if (!$topic || !$topic["id"]) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_topic_not_found']);
    return;
}

// Erişim Yetki Kontrolü (Access Permission Check)
if ($topic && !empty($topic['access'])) {
    $access = [];
    $rules = explode("||", $topic['access']);
    foreach ($rules as $rule) {
        $parts = explode(":", $rule);
        if (count($parts) == 2) {
            $access[intval($parts[0])] = intval($parts[1]);
        }
    }
    
    $user_group_id = intval($member_id['user_group']);
    if (isset($access[$user_group_id])) {
        if ($access[$user_group_id] == 1) {
            msgbox($lang['forum_access_denied'], $lang['forum_reply_no_perm_read']);
            return;
        } elseif ($access[$user_group_id] == 3) {
            msgbox($lang['forum_access_denied'], $lang['forum_reply_no_perm_view']);
            return;
        }
    }
}

if ($topic["is_deleted"]) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_topic_deleted']);
    return;
}
if ($topic["is_locked"] && $member_id["user_group"] > 2) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_topic_locked']);
    return;
}
if (!$topic["is_approved"] && $member_id["user_group"] > 2) {
    msgbox($lang['forum_err_title'], $lang['forum_reply_topic_unapproved']);
    return;
}

$cid = intval($topic["cat_id"]);

// Kategori izinleri konunun kendi access kurallarindan bagimsizdir.
if (!forum_category_access_allowed($cid)) {
    msgbox($lang['forum_access_denied'], $lang['forum_cat_no_perm']);
    return;
}

// -------------------------------------------------
// 3. POST İŞLEMİ
// -------------------------------------------------
if (isset($_POST["submit_reply"])) {
    if (!isset($_POST["user_hash"]) || $_POST["user_hash"] !== $dle_login_hash) {
        msgbox($lang['forum_err_title'], $lang['forum_edit_csrf']);
        return;
    }

    $post_text = trim($_POST["text"] ?? '');
    if (empty($post_text)) {
        msgbox($lang['forum_err_title'], $lang['forum_edit_empty_text']);
        return;
    }

    // CAPTCHA / Anti-Spam kontrolü
    if (function_exists("forum_captcha_active") && forum_captcha_active("reply")) {
        if (!forum_captcha_check()) {
            msgbox($lang['forum_err_title'], $lang['forum_captcha_fail'] ?? $lang['recaptcha_fail']);
            return;
        }
    }

    // Flood kontrolü
    $flood_sec = intval($forum_cfg["flood_control_sec"]);
    if ($flood_sec > 0) {
        $last = $db->super_query(
            "SELECT date FROM " .
                PREFIX .
                "_forum_posts
            WHERE user_id = '{$member_id["user_id"]}' ORDER BY date DESC LIMIT 1",
        );
        if ($last && !empty($last["date"])) {
            $elapsed = time() - strtotime($last["date"]);
            if ($elapsed < $flood_sec) {
                $wait = $flood_sec - $elapsed;
                msgbox(
                    $lang['forum_err_title'],
                    sprintf($lang['forum_flood_wait'], $wait),
                );
                return;
            }
        }
    }

    // Min/max uzunluk
    $min_len = intval($forum_cfg["min_post_length"]);
    $max_len = intval($forum_cfg["max_post_length"]);
    if ($min_len > 0 && mb_strlen($post_text) < $min_len) {
        msgbox($lang['forum_err_title'], sprintf($lang['forum_reply_min_len'], $min_len));
        return;
    }
    if ($max_len > 0 && mb_strlen($post_text) > $max_len) {
        msgbox($lang['forum_err_title'], sprintf($lang['forum_reply_max_len'], $max_len));
        return;
    }

    // HTMLPurifier ile guvenlik temizligi (editor aciksa)
    if ($forum_cfg["editor_enabled"]) {
        if (!class_exists("HTMLPurifier_Config")) {
            require_once ENGINE_DIR .
                "/classes/htmlpurifier/HTMLPurifier.standalone.php";
        }
        $post_text = forum_sanitize_html($post_text);
    } else {
        $post_text = strip_tags($post_text);
    }

    $safe_text = $db->safesql($post_text);
    $uid = intval($member_id["user_id"]);
    $ip = $db->safesql(function_exists("get_ip") ? get_ip() : ($_SERVER["REMOTE_ADDR"] ?? ""));
    $now = date("Y-m-d H:i:s");
    $approved = $forum_cfg["require_approval"] ? 0 : 1;

    // ZİNCİR: 1. Mesajı ekle
    $db->query(
        "INSERT INTO " .
            PREFIX .
            "_forum_posts
        (topic_id, user_id, text, is_approved, ip, date)
        VALUES ('{$tid}','{$uid}','{$safe_text}','{$approved}','{$ip}','{$now}')",
    );

    $new_post_id = $db->insert_id();
    if (!$new_post_id) {
        msgbox($lang['forum_err_title'], $lang['forum_reply_failed']);
        return;
    }

    // Otomatik abonelik (yanıt yazan kullanıcı)
    if (!empty($forum_cfg["enable_subscriptions"]) && $uid > 0) {
        $db->query("INSERT IGNORE INTO " . PREFIX . "_forum_subs (topic_id, user_id, date) VALUES ('{$tid}', '{$uid}', '{$now}')");
    }

    // Link uploads made during reply creation to the newly created post
    forum_link_pending_uploads($new_post_id, $uid);

    // Mention etiketlerini işle ve bildirim gönder (yalnızca onaylıysa)
    if ($approved) {
        forum_parse_mentions($post_text, $tid, $new_post_id, $uid);
    }

    // 2. Konu istatistiklerini güncelle (yalnızca onaylıysa son mesajı güncelle)
    if ($approved) {
        $replies = $db->super_query(
            "SELECT COUNT(*) AS cnt FROM " .
                PREFIX .
                "_forum_posts
            WHERE topic_id = '{$tid}' AND is_deleted = 0 AND is_approved = 1",
        );
        $replies = max(0, intval($replies["cnt"] ?? 0) - 1);

        $db->query(
            "UPDATE " .
                PREFIX .
                "_forum_topics SET
            replies = '{$replies}',
            last_post_id = '{$new_post_id}',
            last_user_id = '{$uid}',
            last_post_date = '{$now}',
            last_bump_date = '{$now}'
            WHERE id = '{$tid}'",
        );
    }

    // 3. Kullanıcı sayacı
    $post_cnt = $db->super_query(
        "SELECT COUNT(*) AS cnt FROM " .
            PREFIX .
            "_forum_posts
        WHERE user_id = '{$uid}' AND is_deleted = 0 AND is_approved = 1",
    );
    $topic_cnt = $db->super_query(
        "SELECT COUNT(*) AS cnt FROM " .
            PREFIX .
            "_forum_topics
        WHERE user_id = '{$uid}' AND is_deleted = 0 AND is_approved = 1",
    );
    $pts =
        intval($topic_cnt["cnt"] ?? 0) * intval($forum_cfg["points_per_topic"]) +
        intval($post_cnt["cnt"] ?? 0) * intval($forum_cfg["points_per_post"]);

    $db->query(
        "UPDATE " .
            USERPREFIX .
            "_users SET
        forum_post_count = '" .
            intval($post_cnt["cnt"] ?? 0) .
            "',
        forum_points = '{$pts}'
        WHERE user_id = '{$uid}'",
    );
    forum_sync_user_rank($uid, $pts);

    // 4. Kategori istatistikleri
    if ($approved) {
        $cat_post_cnt = $db->super_query(
            "SELECT COUNT(*) AS cnt FROM " .
                PREFIX .
                "_forum_posts p
            JOIN " .
                PREFIX .
                "_forum_topics t ON t.id = p.topic_id
            WHERE t.cat_id = '{$cid}' AND t.is_deleted = 0 AND t.is_approved = 1 AND p.is_deleted = 0 AND p.is_approved = 1",
        );
        $db->query(
            "UPDATE " .
                PREFIX .
                "_forum_cats SET
            post_count = '" .
                intval($cat_post_cnt["cnt"] ?? 0) .
                "',
            last_post_id = '{$new_post_id}'
            WHERE id = '{$cid}'",
        );
    }

    // 5. Abonelere bildirim (yalnızca onaylı mesajlar ve erişim yetkisi olan aboneler için)
    $cat_perm_row = $db->super_query("SELECT permissions FROM " . PREFIX . "_forum_cats WHERE id = '{$cid}'");
    $cat_perm_str = (string) ($cat_perm_row["permissions"] ?? "");
    if ($approved && $forum_cfg["enable_notifications"]) {
        $sub_rows = [];
        $author_uid = intval($topic["user_id"]);
        $db->query(
            "SELECT s.user_id, u.user_group, u.banned FROM " .
                PREFIX .
                "_forum_subs s
            INNER JOIN " . USERPREFIX . "_users u ON u.user_id = s.user_id
            WHERE s.topic_id = '{$tid}' AND s.user_id != '{$uid}' AND s.user_id != '{$author_uid}'",
        );
        while ($s = $db->get_row()) {
            $sug = intval($s["user_group"] ?? 5);
            if (($s["banned"] ?? "") === "yes") continue;
            if (!forum_cat_access_allowed($cat_perm_str, $sug) || !forum_topic_access_allowed($topic["access"] ?? "", $sug)) continue;
            $sub_rows[] = intval($s["user_id"]);
        }
        foreach ($sub_rows as $sub_uid) {
            $db->query(
                "INSERT INTO " .
                    PREFIX .
                    "_forum_notifs
                (user_id, from_user, type, topic_id, post_id, date)
                VALUES ('{$sub_uid}','{$uid}','reply','{$tid}','{$new_post_id}',NOW())",
            );
        }
    }

    // 6. Konuyu açana bildirim
    if ($approved && $forum_cfg["enable_notifications"] && intval($topic["user_id"]) !== $uid) {
        $author_row = $db->super_query("SELECT user_group, banned FROM " . USERPREFIX . "_users WHERE user_id = '" . intval($topic["user_id"]) . "'");
        $aug = intval($author_row["user_group"] ?? 5);
        if ($author_row && ($author_row["banned"] ?? "") !== "yes" && forum_cat_access_allowed($cat_perm_str, $aug) && forum_topic_access_allowed($topic["access"] ?? "", $aug)) {
            $db->query(
                "INSERT INTO " .
                    PREFIX .
                    "_forum_notifs
                (user_id, from_user, type, topic_id, post_id, date)
                VALUES ('" . intval($topic["user_id"]) . "','{$uid}','reply','{$tid}','{$new_post_id}',NOW())",
            );
        }
    }

    // 7. Abonelere e-posta bildirimi (yalnızca onaylı mesajlar için)
    if ($approved) {
        forum_notify_reply_email($topic, $new_post_id, $uid, $post_text);
    }

    // Taslağı temizle (başarıyla gönderildi)
    $db->query(
        "DELETE FROM " . PREFIX . "_forum_drafts WHERE user_id='{$uid}' AND type='reply' AND topic_id='{$tid}'",
    );

    if (!$approved && forum_current_group_id() > 2) {
        msgbox($lang['forum_topic_unapproved'] ?? $lang['forum_err_title'], $lang['forum_topic_unapproved']);
        return;
    }

    // Yönlendir: son sayfa + anchor
    $redirect = forum_topic_post_url($tid, $topic["alt_name"] ?? "", $new_post_id);

    header("Location: {$redirect}");
    exit();
}

// -------------------------------------------------
// 4. GET ise konu sayfasına yönlendir (form topic.tpl'de)
// -------------------------------------------------
if ($config["allow_alt_url"]) {
    $redirect =
        $config["http_home_url"] .
        "forum/topic/" .
        $tid .
        "-" .
        $topic["alt_name"] .
        ".html";
} else {
    $redirect =
        $config["http_home_url"] . "index.php?do=forum&action=topic&id=" . $tid;
}

header("Location: {$redirect}");
exit();
?>
