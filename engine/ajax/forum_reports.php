<?php
/*
=====================================================
 Forge Forum Engine — Şikayet AJAX Controller
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_reports
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if( !defined( 'DATALIFEENGINE' ) ) die( "Hacking attempt!" );

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/permission_helpers.php');
header('Content-Type: application/json; charset=utf-8');

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Plugin disabled']);
    exit;
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(!empty($selected_language));

$action   = isset($_POST['action']) ? totranslit($_POST['action']) : '';
$id       = isset($_POST['id']) ? intval($_POST['id']) : 0;
$mod_id   = $is_logged ? intval($member_id['user_id'] ?? 0) : 0;
$_IP      = function_exists('get_ip') ? get_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');

// CSRF korumasi (durum degistiren tum istekler: add + moderasyon)
$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['success' => false, 'error' => $lang['forum_ajax_csrf']]);
    exit;
}

// Sadece 'add' işlemine tüm giriş yapmış üyeler izinli, diğer işlemler admin/mod yetkisi (<=2) gerektirir!
if ($action !== 'add') {
    if (!$is_logged || forum_current_group_id() > 2) {
        echo json_encode(['success' => false, 'error' => $lang['forum_ajax_unauthorized']]);
        exit;
    }
}

function reportLog($act,$target,$tid) {
    global $db,$mod_id,$_IP;
    $db->query("INSERT INTO ".PREFIX."_forum_logs (mod_id,action,target_type,topic_id,date,ip)
        VALUES ('{$mod_id}','{$act}','{$target}','{$tid}',NOW(),'".$db->safesql($_IP)."')");
}

switch($action) {

    // =========================================
    // YENİ ŞİKAYET EKLE (Tüm Giriş Yapmış Üyeler)
    // =========================================
    case 'add':
        if (!$is_logged) {
            echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_login']]);
            exit;
        }
        $target_id   = isset($_POST['target_id']) ? intval($_POST['target_id']) : 0;
        $target_type = isset($_POST['target_type']) ? totranslit($_POST['target_type']) : 'post';
        if (!in_array($target_type, ['post', 'topic'], true)) {
            echo json_encode(['success' => false, 'error' => $lang['forum_ajax_invalid_id']]);
            exit;
        }
        $reason      = isset($_POST['reason']) ? trim(strip_tags($_POST['reason'])) : '';

        if (!$target_id) {
            echo json_encode(['success' => false, 'error' => $lang['forum_ajax_invalid_id']]);
            exit;
        }
        if (empty($reason)) {
            echo json_encode(['success' => false, 'error' => $lang['forum_ajax_report_empty_reason']]);
            exit;
        }
        if (mb_strlen($reason) > 500) {
            echo json_encode(['success' => false, 'error' => $lang['forum_ajax_report_reason_length']]);
            exit;
        }

        // Hedef içerik var mı ve kullanıcı erişebiliyor mu?
        if ($target_type === 'topic') {
            $tchk = $db->super_query(
                "SELECT t.id, t.is_deleted, t.is_approved, t.access, c.permissions AS cat_permissions
                 FROM " . PREFIX . "_forum_topics t
                 INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
                 WHERE t.id='{$target_id}'"
            );
            if (!$tchk || empty($tchk['id']) || !forum_can_access_topic($tchk, $tchk['cat_permissions'] ?? '', null, false)) {
                echo json_encode(['success' => false, 'error' => $lang['forum_ajax_topic_not_found']]);
                exit;
            }
        } else {
            $pchk = $db->super_query(
                "SELECT p.id, p.is_deleted, p.is_approved, t.is_deleted AS topic_deleted, t.is_approved AS topic_approved, t.access, c.permissions AS cat_permissions
                 FROM " . PREFIX . "_forum_posts p
                 INNER JOIN " . PREFIX . "_forum_topics t ON t.id = p.topic_id
                 INNER JOIN " . PREFIX . "_forum_cats c ON c.id = t.cat_id
                 WHERE p.id='{$target_id}'"
            );
            if (
                !$pchk || empty($pchk['id']) || !empty($pchk['is_deleted']) || empty($pchk['is_approved']) ||
                !empty($pchk['topic_deleted']) || empty($pchk['topic_approved']) ||
                !forum_cat_access_allowed($pchk['cat_permissions'] ?? '') ||
                !forum_topic_access_allowed($pchk['access'] ?? '')
            ) {
                echo json_encode(['success' => false, 'error' => $lang['forum_ajax_post_not_found']]);
                exit;
            }
        }

        // Aynı üye aynı içeriğe aktif şikayet açmış mı kontrolü
        $chk = $db->super_query("SELECT id FROM ".PREFIX."_forum_reports WHERE reporter_id='{$mod_id}' AND target_id='{$target_id}' AND target_type='{$target_type}' AND status=0");
        if (!empty($chk['id'])) {
            echo json_encode(['success' => false, 'error' => $lang['forum_ajax_report_duplicate']]);
            exit;
        }

        $reason_esc = $db->safesql($reason);
        $db->query("INSERT INTO ".PREFIX."_forum_reports (reporter_id, target_id, target_type, reason, date, status)
            VALUES ('{$mod_id}', '{$target_id}', '{$target_type}', '{$reason_esc}', NOW(), 0)");

        echo json_encode(['success' => true, 'message' => $lang['forum_ajax_report_sent']]);
        break;

    // =========================================
    // ÇÖZÜLDÜ / REDDEDİLDİ İŞARETLE
    // =========================================
    case 'resolve':
        if (!$id) { echo json_encode(['success' => false, 'error' => $lang['forum_ajax_invalid_id']]); exit; }
        $newStatus = isset($_POST['status']) ? intval($_POST['status']) : 1;
        if (!in_array($newStatus, [1, 2], true)) { $newStatus = 1; }
        $db->query("UPDATE ".PREFIX."_forum_reports SET status='{$newStatus}', mod_id='{$mod_id}', resolved_date=NOW() WHERE id='{$id}'");
        $log_label = $newStatus === 1 ? 'resolved' : 'rejected';
        reportLog('report_'.$log_label, 'report', $id);
        $msg = $newStatus === 1 ? $lang['forum_ajax_report_resolved'] : $lang['forum_ajax_report_rejected'];
        echo json_encode(['success' => true, 'message' => $msg]);
        break;

    // =========================================
    // İÇERİĞİ ÇÖPE AT (Soft Delete)
    // =========================================
    case 'trash_content':
        if (!$id) { echo json_encode(['success' => false, 'error' => $lang['forum_ajax_invalid_id']]); exit; }

        $report = $db->super_query("SELECT * FROM ".PREFIX."_forum_reports WHERE id='{$id}'");
        if (!$report || empty($report['id'])) { echo json_encode(['success' => false, 'error' => $lang['forum_ajax_report_not_found']]); exit; }

        $targetType = $report['target_type'];
        $targetId   = intval($report['target_id']);
        $affected_cat_id = 0;

        if ($targetType === 'topic') {
            $tinfo = $db->super_query("SELECT cat_id FROM ".PREFIX."_forum_topics WHERE id='{$targetId}'");
            $affected_cat_id = intval($tinfo['cat_id'] ?? 0);
            $db->query("UPDATE ".PREFIX."_forum_topics SET is_deleted=1 WHERE id='{$targetId}'");
            $db->query("UPDATE ".PREFIX."_forum_posts SET is_deleted=1 WHERE topic_id='{$targetId}'");
            reportLog('trash_topic_via_report', 'topic', $targetId);
        } else {
            $pinfo = $db->super_query("SELECT topic_id FROM ".PREFIX."_forum_posts WHERE id='{$targetId}'");
            $ptid = intval($pinfo['topic_id'] ?? 0);
            $first_p = $ptid ? $db->super_query("SELECT id FROM ".PREFIX."_forum_posts WHERE topic_id='{$ptid}' ORDER BY id ASC LIMIT 1") : null;
            if ($ptid && !empty($first_p['id']) && intval($first_p['id']) === $targetId) {
                $tinfo = $db->super_query("SELECT cat_id FROM ".PREFIX."_forum_topics WHERE id='{$ptid}'");
                $affected_cat_id = intval($tinfo['cat_id'] ?? 0);
                $db->query("UPDATE ".PREFIX."_forum_topics SET is_deleted=1 WHERE id='{$ptid}'");
                $db->query("UPDATE ".PREFIX."_forum_posts SET is_deleted=1 WHERE topic_id='{$ptid}'");
            } else {
                $db->query("UPDATE ".PREFIX."_forum_posts SET is_deleted=1 WHERE id='{$targetId}'");
                if ($ptid) {
                    $tinfo = $db->super_query("SELECT cat_id FROM ".PREFIX."_forum_topics WHERE id='{$ptid}'");
                    $affected_cat_id = intval($tinfo['cat_id'] ?? 0);
                    $rc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts WHERE topic_id='{$ptid}' AND is_deleted=0 AND is_approved=1");
                    $lp = $db->super_query("SELECT id, user_id, date FROM ".PREFIX."_forum_posts WHERE topic_id='{$ptid}' AND is_deleted=0 AND is_approved=1 ORDER BY id DESC LIMIT 1");
                    $replies = max(0, intval($rc['cnt'] ?? 0) - 1);
                    $lpid = intval($lp['id'] ?? 0);
                    $luid = intval($lp['user_id'] ?? 0);
                    $ldate = !empty($lp['date']) ? "'" . $db->safesql($lp['date']) . "'" : "NULL";
                    $db->query("UPDATE ".PREFIX."_forum_topics SET replies='{$replies}', last_post_id='{$lpid}', last_user_id='{$luid}', last_post_date={$ldate} WHERE id='{$ptid}'");
                }
            }
            reportLog('trash_post_via_report', 'post', $targetId);
        }

        if ($affected_cat_id > 0) {
            $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_topics WHERE cat_id='{$affected_cat_id}' AND is_deleted=0 AND is_approved=1");
            $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts p INNER JOIN ".PREFIX."_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$affected_cat_id}' AND t.is_deleted=0 AND t.is_approved=1 AND p.is_deleted=0 AND p.is_approved=1");
            $db->query("UPDATE ".PREFIX."_forum_cats SET topic_count='".intval($tc['cnt'] ?? 0)."', post_count='".intval($pc['cnt'] ?? 0)."' WHERE id='{$affected_cat_id}'");
        }

        $db->query("UPDATE ".PREFIX."_forum_reports SET status=1, mod_id='{$mod_id}', resolved_date=NOW() WHERE id='{$id}'");

        echo json_encode(['success' => true, 'message' => $lang['forum_ajax_report_trash_resolved']]);
        break;

    default:
        echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_unknown_action']]);
}
exit;
