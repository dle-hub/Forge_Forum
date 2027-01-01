<?php
/*
=====================================================
 Forge Forum Engine — Onay Kuyruğu AJAX Controller
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_approval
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
forum_load_lang(true);

if (!$is_logged || forum_current_group_id() > 2) {
    echo json_encode(['success' => false, 'error' => $lang['forum_ajax_unauthorized']]);
    exit;
}

$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['success' => false, 'error' => $lang['forum_ajax_csrf']]);
    exit;
}

$action = isset($_POST['action']) ? totranslit($_POST['action']) : '';
$id     = isset($_POST['id']) ? intval($_POST['id']) : 0;
$type   = isset($_POST['type']) ? totranslit($_POST['type']) : 'topic';
$mod_id = intval($member_id['user_id'] ?? 0);
$_IP    = function_exists('get_ip') ? get_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');

function approvalLog($act,$target,$tid) {
    global $db,$mod_id,$_IP;
    $db->query("INSERT INTO ".PREFIX."_forum_logs (mod_id,action,target_type,topic_id,date,ip)
        VALUES ('{$mod_id}','{$act}','{$target}','{$tid}',NOW(),'".$db->safesql($_IP)."')");
}

function approval_approve_topic($id) {
    global $db;
    $id = intval($id);
    $topic = $db->super_query("SELECT * FROM ".PREFIX."_forum_topics WHERE id='{$id}'");
    if(!$topic['id']) return false;

    $db->query("UPDATE ".PREFIX."_forum_topics SET is_approved=1 WHERE id='{$id}'");
    $db->query("UPDATE ".PREFIX."_forum_posts SET is_approved=1 WHERE topic_id='{$id}' AND is_approved=0");

    $cid = intval($topic['cat_id']);
    $postCnt = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts p JOIN ".PREFIX."_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND p.is_deleted=0 AND p.is_approved=1 AND t.is_deleted=0 AND t.is_approved=1");
    $topicCnt= $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1");
    $db->query("UPDATE ".PREFIX."_forum_cats SET topic_count='".intval($topicCnt['cnt'] ?? 0)."', post_count='".intval($postCnt['cnt'] ?? 0)."' WHERE id='{$cid}'");

    $uid = intval($topic['user_id']);
    $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts WHERE user_id='{$uid}' AND is_deleted=0 AND is_approved=1");
    $db->query("UPDATE ".USERPREFIX."_users SET forum_post_count='".intval($pc['cnt'] ?? 0)."' WHERE user_id='{$uid}'");

    approvalLog('approve_topic','topic',$id);
    return true;
}

function approval_reject_topic($id) {
    global $db;
    $tid = intval($id);
    $t = $db->super_query("SELECT id, is_approved FROM ".PREFIX."_forum_topics WHERE id='{$tid}'");
    if (!$t || empty($t['id']) || intval($t['is_approved']) !== 0) return false;

    $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id IN (SELECT id FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}')");
    $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}'");
    $poll = $db->super_query("SELECT id FROM ".PREFIX."_forum_polls WHERE topic_id='{$tid}'");
    if (!empty($poll['id'])) {
        $pid = intval($poll['id']);
        $db->query("DELETE FROM ".PREFIX."_forum_poll_votes WHERE poll_id='{$pid}'");
        $db->query("DELETE FROM ".PREFIX."_forum_poll_options WHERE poll_id='{$pid}'");
    }
    $db->query("DELETE FROM ".PREFIX."_forum_polls WHERE topic_id='{$tid}'");
    $db->query("DELETE FROM ".PREFIX."_forum_topic_tags WHERE topic_id='{$tid}'");
    $db->query("DELETE FROM ".PREFIX."_forum_subs WHERE topic_id='{$tid}'");
    $db->query("DELETE FROM ".PREFIX."_forum_notifs WHERE topic_id='{$tid}'");
    $db->query("DELETE FROM ".PREFIX."_forum_topics WHERE id='{$tid}'");
    approvalLog('reject_topic','topic',$tid);
    return true;
}

switch($action) {

    // =========================================
    // ONAYLA (Approve)
    // =========================================
    case 'approve':
        if(!$id){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        if($type == 'topic') {
            if(!approval_approve_topic($id)) { echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_topic_not_found']]); exit; }
        } else {
            $post = $db->super_query("SELECT * FROM ".PREFIX."_forum_posts WHERE id='{$id}'");
            if(!$post['id']){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_post_not_found']]); exit; }

            $db->query("UPDATE ".PREFIX."_forum_posts SET is_approved=1 WHERE id='{$id}'");

            $tid = intval($post['topic_id']);
            $replies = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1");
            $lastPost= $db->super_query("SELECT id,user_id,date FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}' AND is_deleted=0 AND is_approved=1 ORDER BY date DESC LIMIT 1");
            $replies = max(0, intval($replies['cnt'] ?? 0) - 1);
            $lp_id = !empty($lastPost['id']) ? intval($lastPost['id']) : 0;
            $lp_uid = !empty($lastPost['user_id']) ? intval($lastPost['user_id']) : 0;
            $lp_date = !empty($lastPost['date']) ? "'" . $db->safesql($lastPost['date']) . "'" : "NULL";
            $db->query("UPDATE ".PREFIX."_forum_topics SET
                replies='{$replies}',
                last_post_id='{$lp_id}',
                last_user_id='{$lp_uid}',
                last_post_date={$lp_date}
                WHERE id='{$tid}'");

            // Kullanıcı sayacı
            $uid = intval($post['user_id']);
            $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts WHERE user_id='{$uid}' AND is_deleted=0 AND is_approved=1");
            $db->query("UPDATE ".USERPREFIX."_users SET forum_post_count='".intval($pc['cnt'] ?? 0)."' WHERE user_id='{$uid}'");

            approvalLog('approve_post','post',$id);
        }
        echo json_encode(['success'=>true,'message'=>$lang['forum_ajax_approval_approved']]);
        break;

    // =========================================
    // REDDET VE SİL (Hard Delete)
    // =========================================
    case 'reject':
        if(!$id){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        if($type == 'topic') {
            if (!approval_reject_topic($id)) {
                echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_topic_not_found']]);
                exit;
            }
        } else {
            $pid = $id;
            $pchk = $db->super_query("SELECT id, is_approved FROM ".PREFIX."_forum_posts WHERE id='{$pid}'");
            if (!$pchk || empty($pchk['id']) || intval($pchk['is_approved']) !== 0) {
                echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_post_not_found']]);
                exit;
            }
            $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id='{$pid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE id='{$pid}'");
            approvalLog('reject_post','post',$pid);
        }
        echo json_encode(['success'=>true,'message'=>$lang['forum_ajax_approval_rejected']]);
        break;

    // =========================================
    // IP BAN + SİL
    // =========================================
    case 'ipban':
        if(!$id){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        if($type == 'topic') {
            $item = $db->super_query("SELECT p.ip AS tip, p.user_id FROM ".PREFIX."_forum_posts p WHERE p.topic_id='{$id}' ORDER BY p.id ASC LIMIT 1");
        } else {
            $item = $db->super_query("SELECT p.ip AS tip, p.user_id FROM ".PREFIX."_forum_posts p WHERE p.id='{$id}'");
        }

        $banIP = ($item && !empty($item['tip'])) ? trim((string) $item['tip']) : '';
        $banUID = ($item && !empty($item['user_id'])) ? intval($item['user_id']) : 0;

        // Yöneticinin (grup 1) IP'si yasaklanamaz
        if ($banUID > 0) {
            $target_u = $db->super_query("SELECT user_group FROM " . USERPREFIX . "_users WHERE user_id='{$banUID}'");
            if ($target_u && intval($target_u['user_group'] ?? 5) === 1) {
                echo json_encode(['success' => false, 'error' => $lang['forum_ajax_unauthorized']]);
                exit;
            }
        }

        if ($banIP !== '' && filter_var($banIP, FILTER_VALIDATE_IP)) {
            $db->query("INSERT IGNORE INTO " . USERPREFIX . "_banned (descr, date, days, ip, users_id, banned_from) VALUES ('Forum: Onaylanmamis spam icerik', '0', '0', '" . $db->safesql($banIP) . "', '0', 'forum')");
            @unlink(ENGINE_DIR . '/cache/system/banned.json');
        }

        // İçeriği ilişkili kayıtlarla birlikte temizle
        if ($type == 'topic') {
            approval_reject_topic($id);
        } else {
            $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id='{$id}'");
            $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE id='{$id}' AND is_approved=0");
        }

        approvalLog('ipban_'.$type,$type,$id);
        echo json_encode(['success'=>true,'message'=>sprintf($lang['forum_ajax_approval_banned'], $banIP)]);
        break;

    // =========================================
    // TOPLU ONAYLA
    // =========================================
    case 'bulk_approve':
    case 'bulk_reject':
        $ids = isset($_POST['ids']) ? $_POST['ids'] : '';
        if (is_array($ids)) { $list = array_map('intval', $ids); }
        else { $list = array_map('intval', explode(',', (string) $ids)); }
        $list = array_values(array_unique(array_filter($list, function($v){ return $v > 0; })));
        if (empty($list)) { echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        $done = 0;
        foreach ($list as $tid) {
            if ($action === 'bulk_approve') {
                if (approval_approve_topic($tid)) { $done++; }
            } else {
                if (approval_reject_topic($tid)) { $done++; }
            }
        }
        $tmpl = $action === 'bulk_approve'
            ? ($lang['forum_ajax_bulk_approved'] ?? '%d konu onaylandı.')
            : ($lang['forum_ajax_bulk_rejected'] ?? '%d konu silindi.');
        echo json_encode(['success'=>true,'count'=>$done,'message'=>sprintf($tmpl, $done)]);
        break;

    default:
        echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_unknown_action']]);
}
exit;
