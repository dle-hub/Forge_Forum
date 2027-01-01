<?php
/*
=====================================================
 Forge Forum Engine — Bildirim Yönetim Eylemi
-----------------------------------------------------
 File: engine/modules/forum/actions/notifications.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

// 1. Yetki Kontrolü
if (!$is_logged) {
    msgbox($lang['forum_access_denied'], $lang['forum_notif_login_required']);
    return;
}

$uid = intval($member_id['user_id']);

// 2. AJAX Alt Eylemler (POST + CSRF korumalı)
$subaction = isset($_REQUEST['subaction']) ? totranslit($_REQUEST['subaction']) : '';

if ($subaction === 'delete' || $subaction === 'mark_all_read') {
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit;
    }
    $req_hash = (string) ($_POST['user_hash'] ?? '');
    if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => $lang['forum_csrf_title'] ?? 'CSRF']);
        exit;
    }

    if ($subaction === 'delete') {
        $notif_id = intval($_POST['id'] ?? 0);
        if ($notif_id > 0) {
            $db->query("DELETE FROM " . PREFIX . "_forum_notifs WHERE id = '{$notif_id}' AND user_id = '{$uid}'");
        }
        echo json_encode(['success' => true]);
        exit;
    }

    $db->query("UPDATE " . PREFIX . "_forum_notifs SET is_read = 1 WHERE user_id = '{$uid}'");
    echo json_encode(['success' => true]);
    exit;
}

// 3. Bildirimleri Listele ve Okundu Yap
$metatags['title'] = sprintf($lang['forum_notif_title'], $forum_title);
$forum_speedbar[$config['http_home_url'] . 'forum/'] = $lang['forum_breadcrumb_forum'];
$forum_speedbar[''] = $lang['forum_notif_breadcrumb'];



// Son 50 bildirimi çek (yalnızca erişilebilir, silinmemiş ve onaylı konular)
$notif_cat_where = forum_cat_access_where("c");
$notif_topic_where = forum_topic_access_where("t");
$db->query("
    SELECT n.*, u.name as sender_name, t.title as topic_title, t.alt_name as topic_alt
    FROM " . PREFIX . "_forum_notifs n
    LEFT JOIN " . USERPREFIX . "_users u ON u.user_id = n.from_user
    INNER JOIN " . PREFIX . "_forum_topics t ON t.id = n.topic_id
    INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
    WHERE n.user_id = '{$uid}' AND t.is_deleted = 0 AND t.is_approved = 1
          AND {$notif_cat_where} AND {$notif_topic_where}
    ORDER BY n.date DESC LIMIT 50
");

$notif_rows = [];
while ($row = $db->get_row()) {
    $notif_rows[] = $row;
}

// Tümünü okundu olarak işaretle (sayfa yüklendiğinde)
$db->query("UPDATE " . PREFIX . "_forum_notifs SET is_read = 1 WHERE user_id = '{$uid}' AND is_read = 0");

$rows_html = "";
foreach ($notif_rows as $n) {
    $tpl2 = new dle_template();
    $tpl2->dir = $tpl->dir;
    $tpl2->load_template("forum/notification_row.tpl");
    forum_set_ui_lang($tpl2, $lang);

    $tpl2->set("{id}", intval($n['id']));
    $tpl2->set("{sender}", htmlspecialchars($n['sender_name'] ?: $lang['forum_ajax_quote_guest'], ENT_QUOTES, 'UTF-8'));
    $tpl2->set("{topic_title}", htmlspecialchars(stripslashes($n['topic_title']), ENT_QUOTES, 'UTF-8'));
    $tpl2->set("{date}", $n['date']);
    
    $notif_url = forum_topic_post_url(intval($n['topic_id']), $n['topic_alt'] ?? '', intval($n['post_id']));
    $tpl2->set("{notif_url}", $notif_url);

    // Tip blokları
    $notif_type   = (string) $n['type'];
    $notif_sender_html = '<strong>' . htmlspecialchars($n['sender_name'] ?: $lang['forum_ajax_quote_guest'], ENT_QUOTES, 'UTF-8') . '</strong>';
    $notif_topic_html  = '<a href="' . htmlspecialchars($notif_url, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars(stripslashes((string) $n['topic_title']), ENT_QUOTES, 'UTF-8') . '</a>';
    $notif_text_key    = 'forum_notif_text_' . $notif_type;
    $tpl2->set("{notif_text}", isset($lang[$notif_text_key]) ? sprintf($lang[$notif_text_key], $notif_sender_html, $notif_topic_html) : '');
    $known_types  = ['reply', 'like', 'mention', 'follow_topic', 'cat_topic'];
    foreach ($known_types as $kt) {
        if ($kt === $notif_type) {
            $tpl2->set("[type-{$kt}]", "");
            $tpl2->set("[/type-{$kt}]", "");
        } else {
            $tpl2->set_block("'\\[type-" . $kt . "\\](.*?)\\[/type-" . $kt . "\\]'si", "");
        }
    }

    // Okunmuş/Okunmamış durumu (yüklenirkenki durum)
    if (intval($n['is_read']) === 0) {
        $tpl2->set("[notif-unread]", "");
        $tpl2->set("[/notif-unread]", "");
        $tpl2->set_block("'\\[notif-read\\](.*?)\\[/notif-read\\]'si", "");
    } else {
        $tpl2->set_block("'\\[notif-unread\\](.*?)\\[/notif-unread\\]'si", "");
        $tpl2->set("[notif-read]", "");
        $tpl2->set("[/notif-read]", "");
    }

    $tpl2->compile("notif_row");
    $rows_html .= $tpl2->result["notif_row"];
    unset($tpl2);
}

$tpl->load_template("forum/notifications.tpl");
forum_set_ui_lang($tpl, $lang);
$tpl->set("{forum_breadcrumb}", "{forum_breadcrumb}");
$tpl->set("{notification_rows}", $rows_html ?: '<div class="p-8 text-center text-gray-400 text-sm">' . $lang['forum_notif_empty'] . '</div>');
$tpl->set("{http_home_url}", $config["http_home_url"]);
$tpl->set("{dle_login_hash}", $dle_login_hash);

$tpl->compile("content");
$tpl->clear();
