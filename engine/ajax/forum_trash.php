<?php
/*
=====================================================
 Forge Forum Engine — Çöp Kutusu AJAX Controller
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_trash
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

// Log helper
function trashLog($target, $targetId, $act) {
    global $db, $mod_id, $_IP;
    $db->query("INSERT INTO ".PREFIX."_forum_logs (mod_id, action, target_type, topic_id, date, ip)
        VALUES ('{$mod_id}','{$act}','{$target}','{$targetId}',NOW(),'".$db->safesql($_IP)."')");
}

switch($action) {

    // =========================================
    // GERİ YÜKLE (Restore)
    // =========================================
    case 'restore':
        if(!$id){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        $affected_cat = 0;
        $affected_tid = 0;
        if($type == 'topic') {
            $tinfo = $db->super_query("SELECT cat_id FROM ".PREFIX."_forum_topics WHERE id='{$id}'");
            $affected_cat = intval($tinfo['cat_id'] ?? 0);
            $affected_tid = $id;
            $db->query("UPDATE ".PREFIX."_forum_topics SET is_deleted=0 WHERE id='{$id}'");
            $db->query("UPDATE ".PREFIX."_forum_posts SET is_deleted=0 WHERE topic_id='{$id}'");
            trashLog('topic', $id, 'restore_topic');
        } else {
            $db->query("UPDATE ".PREFIX."_forum_posts SET is_deleted=0 WHERE id='{$id}'");
            $post = $db->super_query("SELECT topic_id FROM ".PREFIX."_forum_posts WHERE id='{$id}'");
            if (!empty($post['topic_id'])) {
                $affected_tid = intval($post['topic_id']);
                $db->query("UPDATE ".PREFIX."_forum_topics SET is_deleted=0 WHERE id='{$affected_tid}'");
                $tinfo = $db->super_query("SELECT cat_id FROM ".PREFIX."_forum_topics WHERE id='{$affected_tid}'");
                $affected_cat = intval($tinfo['cat_id'] ?? 0);
            }
            trashLog('post', $id, 'restore_post');
        }
        if ($affected_tid > 0) {
            $rc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts WHERE topic_id='{$affected_tid}' AND is_deleted=0 AND is_approved=1");
            $lp = $db->super_query("SELECT id, user_id, date FROM ".PREFIX."_forum_posts WHERE topic_id='{$affected_tid}' AND is_deleted=0 AND is_approved=1 ORDER BY id DESC LIMIT 1");
            $replies = max(0, intval($rc['cnt'] ?? 0) - 1);
            $lpid = intval($lp['id'] ?? 0);
            $luid = intval($lp['user_id'] ?? 0);
            $ldate = !empty($lp['date']) ? "'" . $db->safesql($lp['date']) . "'" : "NULL";
            $db->query("UPDATE ".PREFIX."_forum_topics SET replies='{$replies}', last_post_id='{$lpid}', last_user_id='{$luid}', last_post_date={$ldate} WHERE id='{$affected_tid}'");
        }
        if ($affected_cat > 0) {
            $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_topics WHERE cat_id='{$affected_cat}' AND is_deleted=0 AND is_approved=1");
            $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM ".PREFIX."_forum_posts p INNER JOIN ".PREFIX."_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$affected_cat}' AND t.is_deleted=0 AND t.is_approved=1 AND p.is_deleted=0 AND p.is_approved=1");
            $db->query("UPDATE ".PREFIX."_forum_cats SET topic_count='".intval($tc['cnt'] ?? 0)."', post_count='".intval($pc['cnt'] ?? 0)."' WHERE id='{$affected_cat}'");
        }
        echo json_encode(['success'=>true,'message'=>$lang['forum_ajax_trash_restored']]);
        break;

    // =========================================
    // KALICI SİL (Hard Delete — yalnızca çöpteki kayıtlar)
    // =========================================
    case 'hard_delete':
        if(!$id){ echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_invalid_id']]); exit; }

        if($type == 'topic') {
            $tid = $id;
            $tchk = $db->super_query("SELECT id FROM ".PREFIX."_forum_topics WHERE id='{$tid}' AND is_deleted=1");
            if (!$tchk || empty($tchk['id'])) {
                echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_topic_not_found']]);
                exit;
            }
            $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id IN (SELECT id FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}')");
            $db->query("DELETE FROM ".PREFIX."_forum_edit_history WHERE post_id IN (SELECT id FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}')");
            $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}'");
            $poll = $db->super_query("SELECT id FROM ".PREFIX."_forum_polls WHERE topic_id='{$tid}'");
            if (!empty($poll['id'])) {
                $db->query("DELETE FROM ".PREFIX."_forum_poll_votes WHERE poll_id='".intval($poll['id'])."'");
                $db->query("DELETE FROM ".PREFIX."_forum_poll_options WHERE poll_id='".intval($poll['id'])."'");
                $db->query("DELETE FROM ".PREFIX."_forum_polls WHERE id='".intval($poll['id'])."'");
            }
            $db->query("DELETE FROM ".PREFIX."_forum_topic_tags WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_subs WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_notifs WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_readlog WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_viewing WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_topic_ratings WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_drafts WHERE topic_id='{$tid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_topics WHERE id='{$tid}' AND is_deleted=1");
            trashLog('topic', $tid, 'hard_delete_topic');
        } else {
            $pid = $id;
            $pchk = $db->super_query("SELECT id FROM ".PREFIX."_forum_posts WHERE id='{$pid}' AND is_deleted=1");
            if (!$pchk || empty($pchk['id'])) {
                echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_post_not_found']]);
                exit;
            }
            $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id='{$pid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_edit_history WHERE post_id='{$pid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_notifs WHERE post_id='{$pid}'");
            $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE id='{$pid}' AND is_deleted=1");
            trashLog('post', $pid, 'hard_delete_post');
        }
        echo json_encode(['success'=>true,'message'=>$lang['forum_ajax_trash_deleted_perm']]);
        break;

    // =========================================
    // ÇÖPÜ BOŞALT (Tümünü Hard Delete)
    // =========================================
    case 'empty_trash':
        $subtype = isset($_POST['subtype']) ? totranslit($_POST['subtype']) : 'all';

        if($subtype == 'topics' || $subtype == 'all') {
            // Once ID'leri topla: dongu icindeki query() cagrilari query_id'yi ezdigi icin
            // get_row() ilk turdan sonra yanlis sonuca bakardi (yalnizca 1 konu silinirdi).
            $trash_topic_ids = array();
            $db->query("SELECT id FROM ".PREFIX."_forum_topics WHERE is_deleted=1");
            while($t = $db->get_row()) { $trash_topic_ids[] = intval($t['id']); }

            foreach($trash_topic_ids as $tid) {
                // Beğeniler → mesajlar → anket(votes/options/poll) → etiket/abonelik → konu
                $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id IN (SELECT id FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}')");
                $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE topic_id='{$tid}'");

                $trash_poll = $db->super_query("SELECT id FROM ".PREFIX."_forum_polls WHERE topic_id='{$tid}'");
                if (!empty($trash_poll['id'])) {
                    $tp = intval($trash_poll['id']);
                    $db->query("DELETE FROM ".PREFIX."_forum_poll_votes WHERE poll_id='{$tp}'");
                    $db->query("DELETE FROM ".PREFIX."_forum_poll_options WHERE poll_id='{$tp}'");
                }
                $db->query("DELETE FROM ".PREFIX."_forum_polls WHERE topic_id='{$tid}'");
                $db->query("DELETE FROM ".PREFIX."_forum_topic_tags WHERE topic_id='{$tid}'");
                $db->query("DELETE FROM ".PREFIX."_forum_subs WHERE topic_id='{$tid}'");
                $db->query("DELETE FROM ".PREFIX."_forum_topics WHERE id='{$tid}'");
            }
        }
        if($subtype == 'posts' || $subtype == 'all') {
            $db->query("DELETE FROM ".PREFIX."_forum_likes WHERE post_id IN (SELECT id FROM ".PREFIX."_forum_posts WHERE is_deleted=1)");
            $db->query("DELETE FROM ".PREFIX."_forum_posts WHERE is_deleted=1");
        }
        trashLog('system', 0, 'empty_trash_'.$subtype);
        echo json_encode(['success'=>true,'message'=>$lang['forum_ajax_trash_cleared']]);
        break;

    default:
        echo json_encode(['success'=>false,'error'=>$lang['forum_ajax_unknown_action']]);
}
exit;
