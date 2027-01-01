<?php
/*
=====================================================
 Forge Forum Engine — Rütbe Ayarları
-----------------------------------------------------
 File: engine/inc/forum/ranks.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/

if( !defined( 'DATALIFEENGINE' ) ) die( "Hacking attempt!" );

include_once DLEPlugins::Check(
    ENGINE_DIR . "/inc/forum/admin_ui_helper.php",
);

$forum_cfg = [];
$db->query("SELECT name, value FROM " . PREFIX . "_forum_settings");
while ($row = $db->get_row()) {
    $forum_cfg[$row["name"]] = stripslashes($row["value"]);
}
$forum_cfg = array_merge(["enable_ranks" => 1], $forum_cfg);

include_once DLEPlugins::Check(
    ENGINE_DIR . "/modules/forum/rank_helpers.php",
);

// -------------------------------------------------
// POST İŞLEMLERİ
// -------------------------------------------------
$rank_id = isset( $_REQUEST['rank_id'] ) ? intval( $_REQUEST['rank_id'] ) : 0;
$subaction = isset( $_REQUEST['subaction'] ) ? totranslit( $_REQUEST['subaction'] ) : '';

// --- KAYDET / GÜNCELLE ---
if ( isset( $_POST['save_rank'] ) ) {

    if ( $_POST['user_hash'] !== $dle_login_hash ) {
        msg( "error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc'] );
        return;
    }

    $rank_title    = $db->safesql( trim( (string) ($_POST['rank_title'] ?? '') ) );
    $rank_points   = intval( $_POST['rank_points'] ?? 0 );
    $raw_rcolor    = trim( (string) ($_POST['rank_color'] ?? '') );
    $rank_color    = preg_match('/^#[0-9a-fA-F]{3,6}$/', $raw_rcolor) ? $db->safesql($raw_rcolor) : '#001f3f';
    $rank_icon     = $db->safesql( preg_replace('/[^a-zA-Z0-9_\-\s]/', '', trim((string) ($_POST['rank_icon'] ?? ''))) ?: 'fa-user' );
    $rank_badge    = $db->safesql( trim( (string) ($_POST['rank_badge'] ?? '') ) );
    $rank_image    = $db->safesql( trim( (string) ($_POST['rank_image'] ?? '') ) );

    if ( empty( $rank_title ) ) {
        msg( "error", $lang['forum_error_title'], $lang['forum_rank_err_name'] );
        return;
    }

    if ( empty( $rank_color ) ) $rank_color = '#001f3f';
    if ( empty( $rank_icon ) )  $rank_icon  = 'fa-user';

    if ( $rank_id > 0 ) {
        $db->query( "UPDATE " . PREFIX . "_forum_ranks SET
            title      = '{$rank_title}',
            points     = '{$rank_points}',
            color      = '{$rank_color}',
            icon       = '{$rank_icon}',
            image      = '{$rank_image}',
            badge_text = '{$rank_badge}'
            WHERE id   = '{$rank_id}'
        " );
        forum_sync_all_user_ranks();
        msg( "success", $lang['forum_set_success_title'], $lang['forum_rank_updated'], "?mod=forum&action=ranks" );
    } else {
        $db->query( "INSERT INTO " . PREFIX . "_forum_ranks
            (title, points, color, icon, image, badge_text)
            VALUES
            ('{$rank_title}', '{$rank_points}', '{$rank_color}', '{$rank_icon}', '{$rank_image}', '{$rank_badge}')
        " );
        forum_sync_all_user_ranks();
        msg( "success", $lang['forum_set_success_title'], $lang['forum_rank_added'], "?mod=forum&action=ranks" );
    }
    return;
}

// --- SİL ---
if ( $subaction == 'delete' && $rank_id > 0 ) {

    if ( $_REQUEST['user_hash'] !== $dle_login_hash ) {
        msg( "error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc'] );
        return;
    }

    $db->query( "DELETE FROM " . PREFIX . "_forum_ranks WHERE id = '{$rank_id}'" );
    forum_sync_all_user_ranks();

    msg( "success", $lang['forum_set_success_title'], $lang['forum_rank_deleted'], "?mod=forum&action=ranks" );
    return;
}

// --- ÜYEYE MANUEL RÜTBE ATA ---
if ( isset( $_POST['assign_user_rank'] ) ) {
    if ( $_POST['user_hash'] !== $dle_login_hash ) {
        msg( "error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc'] );
        return;
    }

    $assign_username = trim( (string) $_POST['assign_username'] );
    $assign_rank_id  = intval( $_POST['assign_rank_id'] ?? 0 );
    if ( $assign_username === '' ) {
        msg( "error", $lang['forum_error_title'], $lang['forum_rank_assign_err_user'] );
        return;
    }

    $uname_sql = $db->safesql( $assign_username );
    $assign_user = $db->super_query(
        "SELECT user_id FROM " . USERPREFIX . "_users WHERE name='{$uname_sql}' LIMIT 1",
    );
    if ( empty( $assign_user['user_id'] ) ) {
        msg( "error", $lang['forum_error_title'], $lang['forum_rank_assign_err_notfound'] );
        return;
    }

    if ( ! forum_assign_manual_rank( intval( $assign_user['user_id'] ), $assign_rank_id ) ) {
        msg( "error", $lang['forum_error_title'], $lang['forum_rank_assign_err_rank'] );
        return;
    }

    $success_msg = $assign_rank_id > 0
        ? $lang['forum_rank_assign_ok']
        : $lang['forum_rank_assign_auto_ok'];
    msg( "success", $lang['forum_set_success_title'], $success_msg, "?mod=forum&action=ranks" );
    return;
}

// --- DÜZENLEME VERİSİ ---
$edit_rank = null;
if ( $rank_id > 0 && $subaction != 'delete' ) {
    $edit_rank = $db->super_query( "SELECT * FROM " . PREFIX . "_forum_ranks WHERE id = '{$rank_id}'" );
    if ( ! $edit_rank['id'] ) $rank_id = 0;
}

// --- TÜM RÜTBELER ---
$all_ranks = array();
$db->query( "SELECT * FROM " . PREFIX . "_forum_ranks ORDER BY points ASC" );
while ( $row = $db->get_row() ) {
    $all_ranks[] = $row;
}
?>

<!-- FORM -->
<div class="mb-20">
    <button type="button" class="btn btn--primary btn-sm" data-toggle="collapse" data-target="#rank-form-panel">
        <svg class="ic" aria-hidden="true"><use href="#wb-i-plus"/></svg>
        <?php echo $rank_id > 0 ? $lang['forum_rank_btn_edit'] : $lang['forum_rank_btn_add']; ?>
    </button>
</div>

<div id="rank-form-panel" class="collapse<?php echo ( $rank_id > 0 || isset($_POST['save_rank']) ) ? ' in' : ''; ?>">
    <div class="panel mb-20">
        <div class="panel__h">
            <h2><?php echo forum_admin_svg_icon($rank_id > 0 ? 'edit' : 'plus', 'position-left'); ?><?php echo $rank_id > 0 ? $lang['forum_rank_edit'] : $lang['forum_rank_new']; ?></h2>
        </div>
        <form method="post" action="?mod=forum&action=ranks<?php echo $rank_id > 0 ? '&rank_id=' . $rank_id : ''; ?>" class="article-form">
            <input type="hidden" name="user_hash" value="<?php echo $dle_login_hash; ?>">
            <div class="srows">
                <div class="srow">
                    <div class="srow__t"><label for="forum-rank-title"><?php echo $lang['forum_rank_name']; ?> <span class="text-danger">*</span></label></div>
                    <div class="srow__f">
                        <input id="forum-rank-title" type="text" name="rank_title" class="form-control" required
                               value="<?php echo $edit_rank ? htmlspecialchars( $edit_rank['title'], ENT_QUOTES, 'UTF-8' ) : ''; ?>"
                               placeholder="<?php echo $lang['forum_rank_name_ph']; ?>">
                    </div>
                </div>
                <div class="srow">
                    <div class="srow__t">
                        <label for="forum-rank-points"><?php echo $lang['forum_rank_pts']; ?></label>
                        <small><?php echo $lang['forum_rank_pts_help']; ?></small>
                    </div>
                    <div class="srow__f">
                        <input id="forum-rank-points" type="number" name="rank_points" class="form-control" style="max-width:10.42em;text-align:center;"
                               value="<?php echo $edit_rank ? intval( $edit_rank['points'] ) : '0'; ?>">
                    </div>
                </div>
                <div class="srow">
                    <div class="srow__t"><label for="forum-rank-color"><?php echo $lang['forum_prefix_color']; ?></label></div>
                    <div class="srow__f">
                        <input id="forum-rank-color" type="text" dir="ltr" name="rank_color" class="form-control" style="max-width:10.42em;text-align:center;"
                               value="<?php echo $edit_rank ? htmlspecialchars( $edit_rank['color'], ENT_QUOTES, 'UTF-8' ) : '#001f3f'; ?>">
                    </div>
                </div>
                <div class="srow">
                    <div class="srow__t"><label for="forum-rank-icon"><?php echo $lang['forum_prefix_icon']; ?></label></div>
                    <div class="srow__f">
                        <input id="forum-rank-icon" type="text" dir="ltr" name="rank_icon" class="form-control"
                               value="<?php echo $edit_rank ? htmlspecialchars( $edit_rank['icon'], ENT_QUOTES, 'UTF-8' ) : 'fa-user'; ?>"
                               placeholder="fa-user">
                    </div>
                </div>
                <div class="srow">
                    <div class="srow__t">
                        <label for="forum-rank-image"><?php echo $lang['forum_rank_image']; ?></label>
                        <small><?php echo $lang['forum_rank_image_help']; ?></small>
                    </div>
                    <div class="srow__f">
                        <input id="forum-rank-image" type="text" dir="auto" name="rank_image" class="form-control" style="max-width:22em;"
                               value="<?php echo $edit_rank ? htmlspecialchars( $edit_rank['image'] ?? '', ENT_QUOTES, 'UTF-8' ) : ''; ?>"
                               placeholder="<?php echo $lang['forum_rank_image_ph']; ?>">
                        <?php if ( $edit_rank && ! empty( $edit_rank['image'] ) && forum_rank_image_url( $edit_rank['image'] ) ): ?>
                        <img src="<?php echo htmlspecialchars( forum_rank_image_url( $edit_rank['image'] ), ENT_QUOTES, 'UTF-8' ); ?>" alt="" style="max-height:32px;border:1px solid var(--line);border-radius:var(--r-sm);padding:2px;background:var(--paper);">
                        <?php endif; ?>
                    </div>
                </div>
                <div class="srow">
                    <div class="srow__t"><label for="forum-rank-badge"><?php echo $lang['forum_rank_badge']; ?></label></div>
                    <div class="srow__f">
                        <input id="forum-rank-badge" type="text" dir="auto" name="rank_badge" class="form-control"
                               value="<?php echo $edit_rank ? htmlspecialchars( $edit_rank['badge_text'], ENT_QUOTES, 'UTF-8' ) : ''; ?>"
                               placeholder="<?php echo $lang['forum_rank_badge_ph']; ?>">
                    </div>
                </div>
            </div>
            <div class="panel__f article-actions">
                <button type="submit" name="save_rank" class="btn btn--primary">
                    <svg class="ic" aria-hidden="true"><use href="#wb-i-check"/></svg><?php echo $rank_id > 0 ? $lang['forum_btn_update'] : $lang['forum_btn_save']; ?>
                </button>
                <?php if ( $rank_id > 0 ): ?>
                <a href="?mod=forum&action=ranks" class="btn"><?php echo $lang['forum_btn_cancel']; ?></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- RÜTBE LİSTESİ -->
<div class="panel">
    <div class="panel__h">
        <h2><svg class="ic" aria-hidden="true"><use href="#wb-i-chart"/></svg> <?php echo $lang['forum_rank_list']; ?></h2>
        <div class="r"><span class="label label-primary"><?php echo count( $all_ranks ); ?> <?php echo $lang['forum_promo_count']; ?></span></div>
    </div>

    <?php if ( count( $all_ranks ) > 0 ): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover">
            <thead>
                <tr>
                    <th>#</th>
                    <th><?php echo $lang['forum_rank_th_rank']; ?></th>
                    <th><?php echo $lang['forum_rank_th_pts']; ?></th>
                    <th><?php echo $lang['forum_prefix_th_color']; ?></th>
                    <th><?php echo $lang['forum_prefix_th_icon']; ?></th>
                    <th><?php echo $lang['forum_rank_th_image']; ?></th>
                    <th><?php echo $lang['forum_rank_th_badge']; ?></th>
                    <th width="100"><?php echo $lang['forum_poll_th_action']; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $all_ranks as $r ): ?>
                <tr>
                    <td><?php echo $r['id']; ?></td>
                    <td>
                        <span style="color:<?php echo htmlspecialchars( $r['color'], ENT_QUOTES, 'UTF-8' ); ?>;">
                            <?php echo forum_admin_svg_icon($r['icon'], 'position-left'); ?>
                            <strong><?php echo htmlspecialchars( $r['title'], ENT_QUOTES, 'UTF-8' ); ?></strong>
                        </span>
                    </td>
                    <td><?php echo intval( $r['points'] ); ?></td>
                    <td>
                        <span style="display:inline-block;width:30px;height:18px;background:<?php echo htmlspecialchars( $r['color'], ENT_QUOTES, 'UTF-8' ); ?>;border-radius:3px;"></span>
                        <code><?php echo htmlspecialchars( $r['color'], ENT_QUOTES, 'UTF-8' ); ?></code>
                    </td>
                    <td><?php echo forum_admin_svg_icon($r['icon']); ?></td>
                    <td>
                        <?php if ( ! empty( $r['image'] ) && forum_rank_image_url( $r['image'] ) ): ?>
                        <img src="<?php echo htmlspecialchars( forum_rank_image_url( $r['image'] ), ENT_QUOTES, 'UTF-8' ); ?>" alt="" style="max-height:22px;max-width:60px;object-fit:contain;">
                        <code><?php echo htmlspecialchars( $r['image'], ENT_QUOTES, 'UTF-8' ); ?></code>
                        <?php else: ?>
                        <?php echo $lang['forum_promo_none']; ?>
                        <?php endif; ?>
                    </td>
                    <td><?php echo $r['badge_text'] ? '<span class="label label-default">' . htmlspecialchars( $r['badge_text'], ENT_QUOTES, 'UTF-8' ) . '</span>' : $lang['forum_promo_none']; ?></td>
                    <td>
                        <?php echo forum_admin_action_dropdown([
                            [
                                "href" =>
                                    "?mod=forum&action=ranks&rank_id=" .
                                    intval($r["id"]) .
                                    "#rank-form-panel",
                                "label" => $lang["forum_btn_edit"],
                                "icon" => "fa fa-pencil-square-o",
                            ],
                            [
                                "href" =>
                                    "?mod=forum&action=ranks&rank_id=" .
                                    intval($r["id"]) .
                                    "&subaction=delete&user_hash=" .
                                    $dle_login_hash,
                                "label" => $lang["forum_btn_delete"],
                                "icon" => "fa fa-trash-o",
                                "danger" => true,
                                "divider_before" => true,
                                "onclick" =>
                                    "return confirm('" .
                                    addslashes($lang["forum_rank_del_conf"]) .
                                    "');",
                            ],
                        ]); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="mempty">
        <svg class="ic" aria-hidden="true"><use href="#wb-i-info"/></svg><?php echo $lang['forum_rank_empty']; ?>
    </div>
    <?php endif; ?>
</div>

<div class="panel mt-20">
    <div class="panel__h">
        <h2><svg class="ic" aria-hidden="true"><use href="#wb-i-user"/></svg> <?php echo $lang['forum_rank_assign_title']; ?></h2>
    </div>
    <form method="post" action="?mod=forum&action=ranks" class="article-form">
        <input type="hidden" name="user_hash" value="<?php echo $dle_login_hash; ?>">
        <div class="srows">
            <div class="srow">
                <div class="srow__t"><label for="forum-rank-assign-user"><?php echo $lang['forum_rank_assign_user']; ?></label></div>
                <div class="srow__f">
                    <input id="forum-rank-assign-user" type="text" name="assign_username" class="form-control" style="max-width:18em;" placeholder="<?php echo $lang['forum_rank_assign_user_ph']; ?>" required>
                </div>
            </div>
            <div class="srow">
                <div class="srow__t">
                    <label for="forum-rank-assign-rank"><?php echo $lang['forum_rank_assign_rank']; ?></label>
                    <small><?php echo $lang['forum_rank_assign_help']; ?></small>
                </div>
                <div class="srow__f">
                    <select id="forum-rank-assign-rank" name="assign_rank_id" class="uniform" data-container="body">
                        <option value="0"><?php echo $lang['forum_rank_assign_auto']; ?></option>
                        <?php foreach ( $all_ranks as $r ): ?>
                        <option value="<?php echo intval( $r['id'] ); ?>"><?php echo htmlspecialchars( $r['title'], ENT_QUOTES, 'UTF-8' ); ?> (<?php echo intval( $r['points'] ); ?> <?php echo $lang['forum_rank_pts_short']; ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        <div class="panel__f article-actions">
            <button type="submit" name="assign_user_rank" class="btn btn--primary">
                <svg class="ic" aria-hidden="true"><use href="#wb-i-check"/></svg><?php echo $lang['forum_rank_assign_btn']; ?>
            </button>
        </div>
    </form>
</div>

<div class="alert alert-info mt-20">
    <svg class="ic" aria-hidden="true"><use href="#wb-i-info"/></svg>
    <strong><?php echo $lang['forum_rank_info_title']; ?></strong> <?php echo $lang['forum_rank_info_desc']; ?>
</div>
