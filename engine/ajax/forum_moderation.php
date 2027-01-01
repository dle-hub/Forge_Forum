<?php
/*
=====================================================
 Forge Forum Engine — Moderatör Araçları AJAX
-----------------------------------------------------
 URL: index.php?controller=ajax&mod=forum_moderation
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/
if( !defined( 'DATALIFEENGINE' ) ) die( "Hacking attempt!" );

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/permission_helpers.php');
header('Content-Type: application/json; charset=utf-8');

if (!forum_is_plugin_active()) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'msg' => 'Plugin disabled']);
    exit;
}

if (!is_array($lang)) {
    $lang = [];
}
forum_load_lang(false);

if (!$is_logged) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_login']]);
    exit;
}
$req_hash = (string) ($_POST['user_hash'] ?? '');
if ($req_hash === '' || !hash_equals((string) $dle_login_hash, $req_hash)) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_csrf']]);
    exit;
}

$action   = isset($_POST['action']) ? totranslit($_POST['action']) : '';
$topic_id = isset($_POST['topic_id']) ? intval($_POST['topic_id']) : 0;
$mod_id   = intval($member_id['user_id'] ?? 0);
$grp      = forum_current_group_id();
$_IP      = function_exists('get_ip') ? get_ip() : ($_SERVER['REMOTE_ADDR'] ?? '');

if (!$topic_id) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_topic_not_found']]);
    exit;
}

$topic = $db->super_query("SELECT * FROM " . PREFIX . "_forum_topics WHERE id='{$topic_id}'");
if (!$topic || empty($topic['id'])) {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_topic_not_found']]);
    exit;
}

include_once DLEPlugins::Check(ENGINE_DIR . '/modules/forum/editor_helpers.php');
$is_global_mod = ($grp <= 2);
$is_cat_mod = !$is_global_mod && function_exists('forum_user_is_cat_mod')
    ? forum_user_is_cat_mod($mod_id, intval($topic['cat_id']))
    : false;

if (!$is_global_mod && !$is_cat_mod && $action !== 'bump') {
    echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_unauthorized']]);
    exit;
}

// Log
function modLog($act,$tid) {
    global $db,$mod_id,$_IP;
    $db->query("INSERT INTO ".PREFIX."_forum_logs (mod_id,action,target_type,topic_id,date,ip)
        VALUES ('{$mod_id}','{$act}','topic','{$tid}',NOW(),'".$db->safesql($_IP)."')");
}

switch($action) {

    case 'toggle_lock':
        $new = $topic['is_locked'] ? 0 : 1;
        $db->query( "UPDATE " . PREFIX . "_forum_topics SET is_locked='{$new}' WHERE id='{$topic_id}'" );
        modLog( $new ? 'lock_topic' : 'unlock_topic', $topic_id );
        echo json_encode(['status'=>'success','action'=>$new?'locked':'unlocked','msg'=> $new ? $lang['forum_ajax_mod_locked'] : $lang['forum_ajax_mod_unlocked']]);
        break;

    case 'toggle_pin':
        $new = $topic['is_pinned'] ? 0 : 1;
        $db->query( "UPDATE " . PREFIX . "_forum_topics SET is_pinned='{$new}' WHERE id='{$topic_id}'" );
        modLog( $new ? 'pin_topic' : 'unpin_topic', $topic_id );
        echo json_encode(['status'=>'success','action'=>$new?'pinned':'unpinned','msg'=> $new ? $lang['forum_ajax_mod_pinned'] : $lang['forum_ajax_mod_unpinned']]);
        break;

    case 'soft_delete':
        $db->query( "UPDATE " . PREFIX . "_forum_topics SET is_deleted=1 WHERE id='{$topic_id}'" );
        $db->query( "UPDATE " . PREFIX . "_forum_posts SET is_deleted=1 WHERE topic_id='{$topic_id}'" );
        modLog( 'soft_delete_topic', $topic_id );
        // Kategori istatistik güncelleme
        $cid = intval($topic['cat_id']);
        $tc = $db->super_query( "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1" );
        $pc = $db->super_query( "SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts p JOIN " . PREFIX . "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND t.is_deleted=0 AND t.is_approved=1 AND p.is_deleted=0 AND p.is_approved=1" );
        $db->query( "UPDATE " . PREFIX . "_forum_cats SET topic_count='".intval($tc['cnt'])."', post_count='".intval($pc['cnt'])."' WHERE id='{$cid}'" );
        echo json_encode(['status'=>'success','action'=>'deleted','msg'=>$lang['forum_ajax_mod_topic_trashed'],'redirect'=>$config['http_home_url'].'forum/']);
        break;

    case 'bump':
        if (!empty($topic['is_deleted']) || empty($topic['is_approved']) || !forum_category_access_allowed(intval($topic['cat_id'])) || !forum_topic_access_allowed($topic['access'] ?? '')) {
            echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_topic_not_found']]);
            exit;
        }
        $is_mod = ($is_global_mod || $is_cat_mod);
        $is_author = (intval($topic['user_id']) === $mod_id);

        if (!$is_mod && (!$is_author || !empty($topic['is_locked']))) {
            echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_mod_bump_self_only']]);
            exit;
        }

        $forum_cfg = forum_get_settings([
            'bump_cooldown_hours' => 24,
            'bump_max_per_day' => 3,
        ]);
        $cooldown_hours = intval($forum_cfg['bump_cooldown_hours']);
        $max_per_day = intval($forum_cfg['bump_max_per_day']);
        
        if( !$is_mod ) {
            // 1. Cooldown Kontrolü
            $last_log = $db->super_query("SELECT date FROM " . PREFIX . "_forum_logs 
                                          WHERE mod_id = '{$mod_id}' AND action = 'bump_topic' AND topic_id = '{$topic_id}' 
                                          ORDER BY date DESC LIMIT 1");
            if( $last_log && isset($last_log['date']) ) {
                $last_time = strtotime($last_log['date']);
                $diff_hours = (time() - $last_time) / 3600;
                if( $diff_hours < $cooldown_hours ) {
                    $wait = ceil($cooldown_hours - $diff_hours);
                    echo json_encode(['status'=>'error','msg'=>sprintf($lang['forum_ajax_mod_bump_cooldown'], $wait)]);
                    exit;
                }
            }
            
            // 2. Günlük Limit Kontrolü (Son 24 saatteki bump sayısı)
            $today_count = $db->super_query("SELECT COUNT(*) as cnt FROM " . PREFIX . "_forum_logs 
                                             WHERE mod_id = '{$mod_id}' AND action = 'bump_topic' 
                                             AND date >= DATE_SUB(NOW(), INTERVAL 1 DAY)");
            if( $today_count && intval($today_count['cnt']) >= $max_per_day ) {
                echo json_encode(['status'=>'error','msg'=>sprintf($lang['forum_ajax_mod_bump_limit_reached'], $max_per_day)]);
                exit;
            }
        }
        
        // Güncelle ve Logla
        $db->query("UPDATE " . PREFIX . "_forum_topics SET last_bump_date = NOW() WHERE id = '{$topic_id}'");
        modLog('bump_topic', $topic_id);
        
        echo json_encode(['status'=>'success','msg'=>$lang['forum_ajax_mod_bump_success']]);
        break;

    case 'bulk_delete_posts':
        $post_ids_raw = isset($_POST['post_ids']) ? $_POST['post_ids'] : '';
        if (empty($post_ids_raw)) {
            echo json_encode(['status'=>'error','msg'=>$lang['forum_ajax_mod_bulk_no_posts']]);
            exit;
        }

        $post_ids = array_map('intval', explode(',', $post_ids_raw));
        $post_ids = array_filter($post_ids, function($val) { return $val > 0; });

        if (empty($post_ids)) {
            echo json_encode(['status'=>'error','msg'=>$lang['forum_ajax_mod_bulk_invalid_ids']]);
            exit;
        }

        $post_list = implode(',', $post_ids);

        // Konunun ilk mesajını (konu başlangıç mesajı) bulalım
        $first_post = $db->super_query("SELECT id FROM " . PREFIX . "_forum_posts WHERE topic_id='{$topic_id}' ORDER BY id ASC LIMIT 1");
        if ($first_post && isset($first_post['id']) && in_array(intval($first_post['id']), $post_ids)) {
            echo json_encode(['status'=>'error','msg'=>$lang['forum_ajax_mod_bulk_delete_first_post']]);
            exit;
        }

        // Seçilen mesajları yumuşak sil
        $db->query("UPDATE " . PREFIX . "_forum_posts SET is_deleted=1 WHERE id IN ({$post_list}) AND topic_id='{$topic_id}'");

        // Konu istatistiklerini onar
        $rc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE topic_id='{$topic_id}' AND is_deleted=0 AND is_approved=1");
        $lp = $db->super_query("SELECT id, user_id, date FROM " . PREFIX . "_forum_posts WHERE topic_id='{$topic_id}' AND is_deleted=0 AND is_approved=1 ORDER BY date DESC LIMIT 1");
        
        $replies = max(0, intval($rc["cnt"]) - 1);
        $lastPostId = $lp["id"] ? intval($lp["id"]) : 0;
        $lastUserId = $lp["user_id"] ? intval($lp["user_id"]) : 0;
        $lastPostDate = $lp["date"] ? "'" . $db->safesql($lp["date"]) . "'" : "NULL";

        $db->query("UPDATE " . PREFIX . "_forum_topics SET 
            replies='{$replies}', 
            last_post_id='{$lastPostId}', 
            last_user_id='{$lastUserId}', 
            last_post_date={$lastPostDate} 
            WHERE id='{$topic_id}'");

        // Kategori istatistiklerini onar
        $cid = intval($topic['cat_id']);
        $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1");
        $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts p JOIN " . PREFIX . "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND p.is_deleted=0 AND p.is_approved=1");
        $db->query("UPDATE " . PREFIX . "_forum_cats SET topic_count='".intval($tc['cnt'])."', post_count='".intval($pc['cnt'])."' WHERE id='{$cid}'");

        modLog('bulk_delete_posts', $topic_id);

        echo json_encode(['status'=>'success','msg'=>$lang['forum_ajax_mod_bulk_delete_success']]);
        break;

    // =========================================
    // KONU TAŞI (Move topic to another category)
    // =========================================
    case 'move_topic':
        $target_cat = isset($_POST['cat_id']) ? intval($_POST['cat_id']) : 0;
        $cat = $db->super_query("SELECT id, name, permissions FROM " . PREFIX . "_forum_cats WHERE id='{$target_cat}'");
        if (!$target_cat || !$cat || empty($cat['id'])) {
            echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_invalid_msg']]);
            break;
        }
        if (!$is_global_mod && (!forum_cat_access_allowed($cat['permissions'] ?? '') || !forum_user_is_cat_mod($mod_id, $target_cat))) {
            echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_unauthorized']]);
            break;
        }
        $old_cat = intval($topic['cat_id']);
        if ($old_cat === $target_cat) {
            echo json_encode(['status'=>'error','msg'=>($lang['forum_mod_same_cat'] ?? 'Konu zaten bu kategoride.')]);
            break;
        }
        $db->query("UPDATE " . PREFIX . "_forum_topics SET cat_id='{$target_cat}' WHERE id='{$topic_id}'");
        foreach ([$old_cat, $target_cat] as $cid) {
            $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1");
            $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts p JOIN " . PREFIX . "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND t.is_deleted=0 AND p.is_deleted=0 AND p.is_approved=1");
            $db->query("UPDATE " . PREFIX . "_forum_cats SET topic_count='".intval($tc['cnt'])."', post_count='".intval($pc['cnt'])."' WHERE id='{$cid}'");
        }
        modLog('move_topic', $topic_id);
        echo json_encode(['status'=>'success','msg'=>($lang['forum_mod_moved'] ?? 'Konu taşındı.'), 'redirect'=>$config['http_home_url'].'forum/topic/'.$topic_id.'-'.$topic['alt_name'].'.html']);
        break;

    // =========================================
    // KONU BİRLEŞTİR (Merge into another topic)
    // =========================================
    case 'merge_topic':
        $target_id = isset($_POST['target_topic_id']) ? intval($_POST['target_topic_id']) : 0;
        $target = $db->super_query("SELECT * FROM " . PREFIX . "_forum_topics WHERE id='{$target_id}'");
        if (!$target_id || $target_id === $topic_id || !$target || empty($target['id']) || !empty($target['is_deleted'])) {
            echo json_encode(['status' => 'error', 'msg' => ($lang['forum_mod_merge_invalid'] ?? 'Geçersiz hedef konu.')]);
            break;
        }
        if (!$is_global_mod && !forum_user_is_cat_mod($mod_id, intval($target['cat_id']))) {
            echo json_encode(['status' => 'error', 'msg' => $lang['forum_ajax_unauthorized']]);
            break;
        }
        // Mesajları ve ilişkili kayıtları hedefe taşı
        $db->query("UPDATE " . PREFIX . "_forum_posts SET topic_id='{$target_id}' WHERE topic_id='{$topic_id}'");
        $db->query("UPDATE IGNORE " . PREFIX . "_forum_topic_tags SET topic_id='{$target_id}' WHERE topic_id='{$topic_id}'");
        $db->query("DELETE FROM " . PREFIX . "_forum_topic_tags WHERE topic_id='{$topic_id}'");
        $db->query("UPDATE IGNORE " . PREFIX . "_forum_subs SET topic_id='{$target_id}' WHERE topic_id='{$topic_id}'");
        $db->query("DELETE FROM " . PREFIX . "_forum_subs WHERE topic_id='{$topic_id}'");
        $db->query("UPDATE " . PREFIX . "_forum_topics SET is_deleted=1 WHERE id='{$topic_id}'");
        // Hedef konu sayaçlarını yenile
        $rc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE topic_id='{$target_id}' AND is_deleted=0 AND is_approved=1");
        $lp = $db->super_query("SELECT id, user_id, date FROM " . PREFIX . "_forum_posts WHERE topic_id='{$target_id}' AND is_deleted=0 AND is_approved=1 ORDER BY date DESC LIMIT 1");
        $replies = max(0, intval($rc['cnt']) - 1);
        $lpid = intval($lp['id']); $luid = intval($lp['user_id']);
        $ldate = (!empty($lp['date'])) ? "'" . $db->safesql($lp['date']) . "'" : "NULL";
        $db->query("UPDATE " . PREFIX . "_forum_topics SET replies='{$replies}', last_post_id='{$lpid}', last_user_id='{$luid}', last_post_date={$ldate} WHERE id='{$target_id}'");
        foreach ([intval($topic['cat_id']), intval($target['cat_id'])] as $cid) {
            $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1");
            $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts p JOIN " . PREFIX . "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND t.is_deleted=0 AND p.is_deleted=0 AND p.is_approved=1");
            $db->query("UPDATE " . PREFIX . "_forum_cats SET topic_count='".intval($tc['cnt'])."', post_count='".intval($pc['cnt'])."' WHERE id='{$cid}'");
        }
        modLog('merge_topic', $topic_id);
        echo json_encode(['status'=>'success','msg'=>($lang['forum_mod_merged'] ?? 'Konular birleştirildi.'), 'redirect'=>$config['http_home_url'].'forum/topic/'.$target_id.'-'.$target['alt_name'].'.html']);
        break;

    // =========================================
    // MESAJLARI BÖL (Split selected posts into a new topic)
    // =========================================
    case 'split_topic':
        $post_ids_raw = isset($_POST['post_ids']) ? (string)$_POST['post_ids'] : '';
        $new_title = isset($_POST['new_title']) ? trim((string)$_POST['new_title']) : '';
        $post_ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $post_ids_raw)))));
        if (!$post_ids || $new_title === '') {
            echo json_encode(['status' => 'error', 'msg' => ($lang['forum_mod_split_invalid'] ?? 'Geçersiz bölme isteği.')]);
            break;
        }
        $pid_list = implode(',', $post_ids);
        $cnt = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE id IN ({$pid_list}) AND topic_id='{$topic_id}'");
        if (intval($cnt['cnt']) !== count($post_ids)) {
            echo json_encode(['status' => 'error', 'msg' => ($lang['forum_mod_split_invalid'] ?? 'Geçersiz bölme isteği.')]);
            break;
        }
        $first = $db->super_query("SELECT id FROM " . PREFIX . "_forum_posts WHERE topic_id='{$topic_id}' ORDER BY id ASC LIMIT 1");
        if ($first && in_array(intval($first['id']), $post_ids, true)) {
            echo json_encode(['status' => 'error', 'msg' => ($lang['forum_mod_split_first'] ?? 'Konunun ilk mesajı bölünemez.')]);
            break;
        }
        $cat_id = intval($topic['cat_id']);
        $alt = $db->safesql(totranslit($new_title));
        $fp = $db->super_query("SELECT user_id, date FROM " . PREFIX . "_forum_posts WHERE id IN ({$pid_list}) ORDER BY id ASC LIMIT 1");
        $nauthor = $fp ? intval($fp['user_id']) : intval($topic['user_id']);
        $ndate = ($fp && !empty($fp['date'])) ? $db->safesql($fp['date']) : date('Y-m-d H:i:s');
        $db->query("INSERT INTO " . PREFIX . "_forum_topics (cat_id, prefix_id, title, alt_name, user_id, views, replies, is_pinned, is_locked, is_deleted, is_approved, access, last_bump_date, date) VALUES ('{$cat_id}', '0', '".$db->safesql($new_title)."', '{$alt}', '{$nauthor}', '0', '0', '0', '0', '0', '1', '', '{$ndate}', '{$ndate}')");
        $new_tid = intval($db->insert_id());
        $db->query("UPDATE " . PREFIX . "_forum_posts SET topic_id='{$new_tid}' WHERE id IN ({$pid_list})");
        foreach ([$topic_id, $new_tid] as $tid2) {
            $rc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts WHERE topic_id='{$tid2}' AND is_deleted=0 AND is_approved=1");
            $lp = $db->super_query("SELECT id, user_id, date FROM " . PREFIX . "_forum_posts WHERE topic_id='{$tid2}' AND is_deleted=0 AND is_approved=1 ORDER BY date DESC LIMIT 1");
            $replies = max(0, intval($rc['cnt']) - 1);
            $lpid = intval($lp['id']); $luid = intval($lp['user_id']);
            $ldate = (!empty($lp['date'])) ? "'" . $db->safesql($lp['date']) . "'" : "NULL";
            $db->query("UPDATE " . PREFIX . "_forum_topics SET replies='{$replies}', last_post_id='{$lpid}', last_user_id='{$luid}', last_post_date={$ldate} WHERE id='{$tid2}'");
        }
        $cid = $cat_id;
        $tc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_topics WHERE cat_id='{$cid}' AND is_deleted=0 AND is_approved=1");
        $pc = $db->super_query("SELECT COUNT(*) AS cnt FROM " . PREFIX . "_forum_posts p JOIN " . PREFIX . "_forum_topics t ON t.id=p.topic_id WHERE t.cat_id='{$cid}' AND t.is_deleted=0 AND p.is_deleted=0 AND p.is_approved=1");
        $db->query("UPDATE " . PREFIX . "_forum_cats SET topic_count='".intval($tc['cnt'])."', post_count='".intval($pc['cnt'])."' WHERE id='{$cid}'");
        modLog('split_topic', $topic_id);
        echo json_encode(['status'=>'success','msg'=>($lang['forum_mod_split_done'] ?? 'Konu bölündü.'), 'redirect'=>$config['http_home_url'].'forum/topic/'.$new_tid.'-'.$alt.'.html']);
        break;

    default:
        echo json_encode(['status'=>'error','msg'=>$lang['forum_ajax_unknown_action']]);
}
exit;
