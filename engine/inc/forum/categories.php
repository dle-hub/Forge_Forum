<?php
/*
=====================================================
 Forge Forum Engine — Kategori Yönetimi
-----------------------------------------------------
 File: engine/inc/forum/categories.php
 Author: Dlehub & Elegance
 Github: https://github.com/dlehub
=====================================================
*/

if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

include_once DLEPlugins::Check(ENGINE_DIR . "/inc/forum/cat_icon_helper.php");

$cat_id = isset($_REQUEST["cat_id"]) ? intval($_REQUEST["cat_id"]) : 0;
$subaction = isset($_REQUEST["subaction"])
    ? totranslit($_REQUEST["subaction"])
    : "";

function forum_getCatTree($cats, $parent_id = 0)
{
    $result = [];
    foreach ($cats as $cat) {
        if (intval($cat["parent_id"]) == $parent_id) {
            $result[] = $cat;
            $children = forum_getCatTree($cats, $cat["id"]);
            $result = array_merge($result, $children);
        }
    }
    return $result;
}

function forum_parentDropdown($cats, $selected = 0, $exclude_id = 0)
{
    global $lang;
    $opts = '<option value="0">' . $lang['forum_cat_main_cat'] . '</option>';
    $tree = forum_getCatTree($cats);
    foreach ($tree as $c) {
        if ($c["id"] == $exclude_id) {
            continue;
        }
        $sel = $c["id"] == $selected ? " selected" : "";
        $indent = str_repeat(
            "&nbsp;&nbsp;",
            isset($c["depth"]) ? $c["depth"] : 0,
        );
        $opts .=
            '<option value="' .
            $c["id"] .
            '"' .
            $sel .
            ">" .
            $indent .
            htmlspecialchars($c["name"], ENT_QUOTES, "UTF-8") .
            "</option>";
    }
    return $opts;
}

// =================================================================
// KATEGORİ MODERATÖR YARDIMCILARI
// =================================================================
if (!function_exists("forum_admin_sync_cat_mods")) {
    /**
     * Kategori moderatörlerini kaydeder. Girdi: virgülle ayrılmış kullanıcı adı veya ID.
     */
    function forum_admin_sync_cat_mods($cat_id, $mods_raw)
    {
        global $db;
        $cat_id = intval($cat_id);
        if ($cat_id <= 0) {
            return;
        }
        $db->query("DELETE FROM " . PREFIX . "_forum_cat_mods WHERE cat_id='{$cat_id}'");
        $tokens = array_filter(array_map("trim", explode(",", (string) $mods_raw)));
        $added = [];
        foreach ($tokens as $tok) {
            $uid = 0;
            if (ctype_digit($tok)) {
                $uid = intval($tok);
            } else {
                $nm = $db->safesql($tok);
                $u = $db->super_query(
                    "SELECT user_id FROM " . USERPREFIX . "_users WHERE name='{$nm}'",
                );
                if ($u && !empty($u["user_id"])) {
                    $uid = intval($u["user_id"]);
                }
            }
            if ($uid > 0 && !isset($added[$uid])) {
                $db->query(
                    "INSERT IGNORE INTO " . PREFIX . "_forum_cat_mods (cat_id, user_id) VALUES ('{$cat_id}','{$uid}')",
                );
                $added[$uid] = 1;
            }
        }
    }
}

if (!function_exists("forum_admin_cat_mods_str")) {
    /**
     * Kategori moderatörlerini düzenleme formu için "ad1, ad2" biçiminde döndürür.
     */
    function forum_admin_cat_mods_str($cat_id)
    {
        global $db;
        $cat_id = intval($cat_id);
        if ($cat_id <= 0) {
            return "";
        }
        $names = [];
        $db->query(
            "SELECT u.name FROM " . PREFIX . "_forum_cat_mods m
             INNER JOIN " . USERPREFIX . "_users u ON u.user_id = m.user_id
             WHERE m.cat_id='{$cat_id}' ORDER BY u.name ASC",
        );
        while ($r = $db->get_row()) {
            $names[] = stripslashes($r["name"]);
        }
        return implode(", ", $names);
    }
}

// =================================================================
// POST: SİL
// ==================================================================
if ($subaction == "delete" && $cat_id > 0) {
    if (empty($_REQUEST["user_hash"]) || !hash_equals((string) $dle_login_hash, (string) $_REQUEST["user_hash"])) {
        msg("error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc']);
        return;
    }

    function forum_deleteCatRecursive($cat_id)
    {
        global $db;
        $cat_id = intval($cat_id);
        // Önce alt ID'leri topla; özyineleme $db->query_id'yi ezmesin
        $children = [];
        $q = $db->query(
            "SELECT id FROM " .
                PREFIX .
                "_forum_cats WHERE parent_id='{$cat_id}'",
        );
        while ($row = $db->get_row($q)) {
            $children[] = intval($row["id"]);
        }
        $db->free($q);

        foreach ($children as $child_id) {
            forum_deleteCatRecursive($child_id);
        }
        $db->query(
            "UPDATE " .
                PREFIX .
                "_forum_topics SET cat_id=0 WHERE cat_id='{$cat_id}'",
        );
        $db->query(
            "DELETE FROM " . PREFIX . "_forum_cat_mods WHERE cat_id='{$cat_id}'",
        );
        $db->query(
            "DELETE FROM " . PREFIX . "_forum_cat_subs WHERE cat_id='{$cat_id}'",
        );
        $db->query(
            "DELETE FROM " . PREFIX . "_forum_cats WHERE id='{$cat_id}'",
        );
    }
    forum_deleteCatRecursive($cat_id);
    msg(
        "success",
        $lang['forum_set_success_title'],
        $lang['forum_cat_deleted'],
        "?mod=forum&action=categories",
    );
    return;
}

// =================================================================
// POST: KAYDET / GÜNCELLE
// =================================================================
if (isset($_POST["save_cat"])) {
    if (empty($_POST["user_hash"]) || !hash_equals((string) $dle_login_hash, (string) $_POST["user_hash"])) {
        msg("error", $lang['forum_set_csrf_title'], $lang['forum_set_csrf_desc']);
        return;
    }

    $cat_parent = intval($_POST["cat_parent"] ?? 0);
    $cat_name_raw = trim((string) ($_POST["cat_name"] ?? ""));
    $cat_name = $db->safesql($cat_name_raw);
    $cat_alt_name = $db->safesql(trim((string) ($_POST["cat_alt_name"] ?? "")));
    $cat_description = $db->safesql(trim((string) ($_POST["cat_description"] ?? "")));
    $cat_icon_raw = trim((string) ($_POST["cat_icon"] ?? ""));
    $cat_icon = $db->safesql(
        $cat_icon_raw !== ""
            ? forum_normalize_cat_icon($cat_icon_raw)
            : forum_cat_icon_suggest($cat_name_raw, $cat_parent),
    );
    $cat_permissions = $db->safesql(trim((string) ($_POST["cat_permissions"] ?? "")));
    $cat_posi = intval($_POST["cat_posi"] ?? 0);
    $cat_mods_raw = trim((string) ($_POST["cat_mods"] ?? ""));

    // Döngüsel üst kategori (kendi veya alt kategorisi) engeli
    if ($cat_id > 0 && $cat_parent > 0) {
        if ($cat_parent === $cat_id) {
            $cat_parent = 0;
        } else {
            $check_pid = $cat_parent;
            $visited = [$cat_id => true];
            $guard = 0;
            while ($check_pid > 0 && $guard < 50) {
                $guard++;
                if (isset($visited[$check_pid])) {
                    $cat_parent = 0;
                    break;
                }
                $visited[$check_pid] = true;
                $prow = $db->super_query("SELECT parent_id FROM " . PREFIX . "_forum_cats WHERE id='{$check_pid}'");
                $check_pid = $prow ? intval($prow["parent_id"] ?? 0) : 0;
            }
        }
    }

    if (empty($cat_name)) {
        msg("error", $lang['forum_error_title'], $lang['forum_cat_empty_name']);
        return;
    }
    if (empty($cat_alt_name)) {
        $cat_alt_name = $db->safesql(totranslit($cat_name));
    }
    if (empty($cat_permissions)) {
        $cat_permissions = "all";
    }
    if ($cat_id > 0) {
        $db->query(
            "UPDATE " .
                PREFIX .
                "_forum_cats SET
            parent_id='{$cat_parent}', name='{$cat_name}', alt_name='{$cat_alt_name}',
            description='{$cat_description}', icon='{$cat_icon}', posi='{$cat_posi}',
            permissions='{$cat_permissions}' WHERE id='{$cat_id}'",
        );
        forum_admin_sync_cat_mods($cat_id, $cat_mods_raw);
        msg(
            "success",
            $lang['forum_set_success_title'],
            $lang['forum_cat_updated'],
            "?mod=forum&action=categories",
        );
    } else {
        $db->query(
            "INSERT INTO " .
                PREFIX .
                "_forum_cats
            (parent_id, name, alt_name, description, icon, posi, permissions)
            VALUES ('{$cat_parent}','{$cat_name}','{$cat_alt_name}','{$cat_description}','{$cat_icon}','{$cat_posi}','{$cat_permissions}')",
        );
        forum_admin_sync_cat_mods($db->insert_id(), $cat_mods_raw);
        msg(
            "success",
            $lang['forum_set_success_title'],
            $lang['forum_cat_added'],
            "?mod=forum&action=categories",
        );
    }
    return;
}

// =================================================================
// TÜM KATEGORİLERİ ÇEK
// =================================================================
$all_cats = [];
$db->query("SELECT * FROM " . PREFIX . "_forum_cats ORDER BY posi ASC, id ASC");
while ($row = $db->get_row()) {
    $all_cats[$row["id"]] = $row;
}
foreach ($all_cats as $id => $cat) {
    $depth = 0;
    $pid = intval($cat["parent_id"]);
    $seen = [$id => true];
    while ($pid > 0 && isset($all_cats[$pid]) && !isset($seen[$pid]) && $depth < 20) {
        $seen[$pid] = true;
        $depth++;
        $pid = intval($all_cats[$pid]["parent_id"]);
    }
    $all_cats[$id]["depth"] = $depth;
}

// =================================================================
// DÜZENLEME VERİSİ
// =================================================================
$edit_cat = null;
if ($cat_id > 0 && $subaction != "delete") {
    $edit_cat = $db->super_query(
        "SELECT * FROM " . PREFIX . "_forum_cats WHERE id='{$cat_id}'",
    );
    if (!$edit_cat["id"]) {
        $cat_id = 0;
    }
}
$cat_mods_val = $cat_id > 0 ? forum_admin_cat_mods_str($cat_id) : "";

// =================================================================
// DLE NATIVE: DisplayForumCategories
// =================================================================
function DisplayForumCategories($parentid = 0, $sublevelmarker = false)
{
    global $all_cats, $dle_login_hash, $lang;
    $out = "";
    $roots = [];
    foreach ($all_cats as $c) {
        if (intval($c["parent_id"]) == $parentid) {
            $roots[] = $c;
        }
    }
    if (count($roots)) {
        $topic_label = htmlspecialchars($lang['forum_stat_topics'], ENT_QUOTES, "UTF-8");
        $post_label = htmlspecialchars($lang['forum_stat_posts'], ENT_QUOTES, "UTF-8");
        $edit_label = htmlspecialchars($lang['forum_btn_edit'], ENT_QUOTES, "UTF-8");
        $del_label = htmlspecialchars($lang['forum_btn_delete'], ENT_QUOTES, "UTF-8");
        $toggle_label = htmlspecialchars($lang['forum_btn_collapse'] ?? "Aç / Kapat", ENT_QUOTES, "UTF-8");
        $del_confirm = htmlspecialchars(addslashes($lang['forum_cat_del_confirm']), ENT_QUOTES, "UTF-8");
        foreach ($roots as $cat) {
            $cid = intval($cat["id"]);
            $name = htmlspecialchars($cat["name"], ENT_QUOTES, "UTF-8");
            $icon_html = trim((string) $cat["icon"]) === ""
                ? ""
                : (forum_cat_icon_is_image($cat["icon"])
                    ? forum_cat_icon_render_html($cat["icon"])
                    : forum_admin_svg_icon($cat["icon"]));
            $tcount = intval($cat["topic_count"]);
            $pcount = intval($cat["post_count"]);
            $has_children = false;
            foreach ($all_cats as $c) {
                if (intval($c["parent_id"]) === $cid) {
                    $has_children = true;
                    break;
                }
            }
            $edit_url = "?mod=forum&action=categories&cat_id={$cid}";
            $del_url = "?mod=forum&action=categories&cat_id={$cid}&subaction=delete&user_hash={$dle_login_hash}";

            $out .= "<li class=\"category-item\" data-id=\"{$cid}\">";
            $out .= "<div class=\"category-row\">";
            $out .=
                "<button type=\"button\" class=\"rowbtn category-toggle\"" .
                ($has_children ? " aria-expanded=\"true\"" : " disabled") .
                " aria-label=\"{$toggle_label}\"><svg class=\"ic\" aria-hidden=\"true\"><use href=\"#wb-i-chev\"/></svg></button>";
            $out .= "<span class=\"category-id num\">ID:{$cid}</span>";
            if ($icon_html !== "") {
                $out .= "<span class=\"forum-cat-icon\">{$icon_html}</span>";
            }
            $out .= "<a class=\"category-name\" href=\"{$edit_url}\">{$name}</a>";
            $out .= "<span class=\"cat-badge category-count num\" data-color=\"" . (($cid % 9) + 1) . "\" data-dle=\"tooltip\" data-tooltip-tone=\"contrast\" data-placement=\"top\" data-tooltip=\"{$topic_label}\" tabindex=\"0\">{$tcount}</span>";
            $out .= "<span class=\"cat-badge category-count num\" data-color=\"" . ((($cid + 3) % 9) + 1) . "\" data-dle=\"tooltip\" data-tooltip-tone=\"contrast\" data-placement=\"top\" data-tooltip=\"{$post_label}\" tabindex=\"0\">{$pcount}</span>";
            $out .= "<div class=\"rowact\">";
            $out .= "<a class=\"rowbtn\" href=\"{$edit_url}\" data-dle=\"tooltip\" data-tooltip-tone=\"contrast\" data-placement=\"top\" data-tooltip=\"{$edit_label}\" aria-label=\"{$edit_label}\"><svg class=\"ic\" aria-hidden=\"true\"><use href=\"#wb-i-edit\"/></svg></a>";
            $out .= "<a class=\"rowbtn rowbtn--del\" href=\"{$del_url}\" onclick=\"return confirm('{$del_confirm}');\" data-dle=\"tooltip\" data-tooltip-tone=\"contrast\" data-placement=\"top\" data-tooltip=\"{$del_label}\" aria-label=\"{$del_label}\"><svg class=\"ic\" aria-hidden=\"true\"><use href=\"#wb-i-trash\"/></svg></a>";
            $out .= "</div></div>";
            $children = DisplayForumCategories($cid, true);
            $out .= $children;
            $out .= "</li>";
        }
        if ($sublevelmarker) {
            return "<ol class=\"category-children\">" . $out . "</ol>";
        }
        return $out;
    }
    return "";
}
?>

<!-- ============================================================ -->
<!-- YENİ KATEGORİ MODAL -->
<!-- ============================================================ -->
<div id="newForumCat" class="forum-modal" style="display:none">
  <form method="post" action="?mod=forum&action=categories" autocomplete="off">
    <input type="hidden" name="user_hash" value="<?php echo $dle_login_hash; ?>">
    <div class="forum-modal__body">
      <div class="srows forum-form-rows">
        <div class="srow">
          <div class="srow__t">
            <label for="forum-new-cat-name"><?php echo $lang['forum_cat_name']; ?> <span class="text-danger">*</span></label>
            <small><?php echo $lang['forum_cat_name_desc']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-new-cat-name" name="cat_name" type="text" dir="auto" class="form-control" maxlength="100" required>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t">
            <label for="forum-new-cat-alt"><?php echo $lang['forum_cat_alt_name']; ?></label>
            <small><?php echo $lang['forum_cat_alt_name_desc']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-new-cat-alt" name="cat_alt_name" type="text" dir="auto" class="form-control" maxlength="100">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-new-cat-desc"><?php echo $lang['forum_cat_desc']; ?></label></div>
          <div class="srow__f">
            <textarea id="forum-new-cat-desc" name="cat_description" dir="auto" class="classic" style="width:100%;max-width:100%;" rows="3"></textarea>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label><?php echo $lang['forum_cat_icon']; ?></label></div>
          <div class="srow__f"><?php echo forum_cat_icon_picker("fa-folder-open", "cat_icon_new"); ?></div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-new-cat-parent"><?php echo $lang['forum_cat_parent']; ?></label></div>
          <div class="srow__f">
            <select id="forum-new-cat-parent" class="uniform" name="cat_parent" data-width="100%" data-live-search="true" data-none-results-text="<?php echo $lang['forum_cat_not_found']; ?>">
              <?php echo forum_parentDropdown($all_cats, 0, 0); ?>
            </select>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-new-cat-posi"><?php echo $lang['forum_cat_posi']; ?></label></div>
          <div class="srow__f">
            <input id="forum-new-cat-posi" name="cat_posi" type="number" class="form-control" style="max-width:10.42em;text-align:center;" value="0">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t">
            <label for="forum-new-cat-perms"><?php echo $lang['forum_cat_perms']; ?></label>
            <small><?php echo $lang['forum_cat_perms_desc']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-new-cat-perms" name="cat_permissions" type="text" class="form-control" value="all" maxlength="100">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t">
            <label for="forum-new-cat-mods"><?php echo $lang['forum_cat_mods']; ?></label>
            <small><?php echo $lang['forum_cat_mods_desc']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-new-cat-mods" name="cat_mods" type="text" class="form-control" value="" maxlength="500" placeholder="admin, moderator2">
          </div>
        </div>
      </div>
    </div>
    <div class="forum-modal__actions">
      <button type="button" class="btn btn--ghost btn-sm" data-dle="close"><?php echo $lang['forum_btn_cancel']; ?></button>
      <button type="submit" name="save_cat" class="btn btn--primary btn-sm"><svg class="ic position-left" aria-hidden="true"><use href="#wb-i-save"/></svg><?php echo $lang['forum_btn_save']; ?></button>
    </div>
  </form>
</div>

<!-- ============================================================ -->
<!-- DÜZENLEME PANELİ -->
<!-- ============================================================ -->
<?php if ($cat_id > 0 && $edit_cat): ?>
<div class="news-list systemsettings category-page forum-cat-edit">
  <form method="post" action="?mod=forum&action=categories&cat_id=<?php echo $cat_id; ?>" class="article-form" autocomplete="off">
    <input type="hidden" name="user_hash" value="<?php echo $dle_login_hash; ?>">
    <div class="panel">
      <div class="panel__h">
        <h2><?php echo $lang['forum_cat_edit_title']; ?> <strong><?php echo htmlspecialchars(
            $edit_cat["name"],
            ENT_QUOTES,
            "UTF-8",
        ); ?></strong></h2>
        <div class="r">
          <a class="rowbtn" href="?mod=forum&action=categories" aria-label="<?php echo htmlspecialchars($lang['forum_btn_cancel'], ENT_QUOTES, "UTF-8"); ?>" data-dle="tooltip" data-tooltip-tone="contrast" data-placement="top" data-tooltip="<?php echo htmlspecialchars($lang['forum_btn_cancel'], ENT_QUOTES, "UTF-8"); ?>"><svg class="ic" aria-hidden="true"><use href="#wb-i-x"/></svg></a>
        </div>
      </div>
      <div class="srows">
        <div class="srow">
          <div class="srow__t"><label for="forum-edit-cat-name"><?php echo $lang['forum_cat_name']; ?> <span class="text-danger">*</span></label></div>
          <div class="srow__f">
            <input id="forum-edit-cat-name" class="form-control" value="<?php echo htmlspecialchars(
                $edit_cat["name"],
                ENT_QUOTES,
                "UTF-8",
            ); ?>" maxlength="100" type="text" dir="auto" name="cat_name" required>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-edit-cat-alt"><?php echo $lang['forum_cat_alt_name']; ?></label></div>
          <div class="srow__f">
            <input id="forum-edit-cat-alt" class="form-control" value="<?php echo htmlspecialchars(
                $edit_cat["alt_name"],
                ENT_QUOTES,
                "UTF-8",
            ); ?>" maxlength="100" type="text" dir="auto" name="cat_alt_name">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-edit-cat-desc"><?php echo $lang['forum_cat_desc']; ?></label></div>
          <div class="srow__f">
            <textarea id="forum-edit-cat-desc" name="cat_description" dir="auto" class="classic" style="width:100%;max-width:100%;" rows="3"><?php echo htmlspecialchars(
                $edit_cat["description"],
                ENT_QUOTES,
                "UTF-8",
            ); ?></textarea>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label><?php echo $lang['forum_cat_icon']; ?></label></div>
          <div class="srow__f">
            <?php echo forum_cat_icon_picker(
                $edit_cat["icon"] ?: "fa-folder-open",
                "cat_icon_edit",
            ); ?>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-edit-cat-parent"><?php echo $lang['forum_cat_parent']; ?></label></div>
          <div class="srow__f">
            <select id="forum-edit-cat-parent" class="uniform" name="cat_parent" data-width="100%" data-live-search="true" data-none-results-text="<?php echo $lang['forum_cat_not_found']; ?>">
              <?php echo forum_parentDropdown(
                  $all_cats,
                  intval($edit_cat["parent_id"]),
                  $cat_id,
              ); ?>
            </select>
          </div>
        </div>
        <div class="srow">
          <div class="srow__t"><label for="forum-edit-cat-posi"><?php echo $lang['forum_cat_posi']; ?></label></div>
          <div class="srow__f">
            <input id="forum-edit-cat-posi" class="form-control" style="max-width:10.42em;text-align:center;" value="<?php echo intval(
                $edit_cat["posi"],
            ); ?>" type="number" name="cat_posi">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t">
            <label for="forum-edit-cat-perms"><?php echo $lang['forum_cat_perms']; ?></label>
            <small><?php echo $lang['forum_cat_perms_desc2']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-edit-cat-perms" class="form-control" value="<?php echo htmlspecialchars(
                $edit_cat["permissions"],
                ENT_QUOTES,
                "UTF-8",
            ); ?>" maxlength="100" type="text" dir="auto" name="cat_permissions">
          </div>
        </div>
        <div class="srow">
          <div class="srow__t">
            <label for="forum-edit-cat-mods"><?php echo $lang['forum_cat_mods']; ?></label>
            <small><?php echo $lang['forum_cat_mods_desc']; ?></small>
          </div>
          <div class="srow__f">
            <input id="forum-edit-cat-mods" class="form-control" value="<?php echo htmlspecialchars($cat_mods_val, ENT_QUOTES, "UTF-8"); ?>" maxlength="500" type="text" dir="auto" name="cat_mods">
          </div>
        </div>
      </div>
    </div>
    <div class="article-save">
      <button type="submit" name="save_cat" class="btn btn--primary"><svg class="ic" aria-hidden="true"><use href="#wb-i-save"/></svg><?php echo $lang['forum_btn_update']; ?></button>
      <a href="?mod=forum&action=categories" class="btn"><?php echo $lang['forum_btn_cancel']; ?></a>
    </div>
  </form>
</div>
<?php endif; ?>

<!-- ============================================================ -->
<!-- KATEGORİ LİSTESİ -->
<!-- ============================================================ -->
<div class="panel">
  <div class="panel__h">
    <h2><?php echo $lang['forum_cat_list_title']; ?></h2>
    <div class="r">
      <button type="button" class="btn btn--primary btn-sm" onclick="<?php echo htmlspecialchars(forum_admin_open_dialog("newForumCat", $lang['forum_cat_new_title'], 820), ENT_QUOTES, "UTF-8"); ?>"><svg class="ic" aria-hidden="true"><use href="#wb-i-plus"/></svg><?php echo $lang['forum_cat_add_btn']; ?></button>
    </div>
  </div>
  <?php if (count($all_cats) > 0): ?>
  <div class="tablewrap category-tree" id="forum-nestable">
    <ol class="category-children" id="forum-cat-tree">
      <?php echo DisplayForumCategories(); ?>
    </ol>
  </div>
  <div class="panel__f article-actions">
    <button type="button" class="btn btn-sm nestable-action" data-action="expand-all"><svg class="ic" aria-hidden="true"><use href="#wb-i-down"/></svg><?php echo $lang['forum_btn_expand']; ?></button>
    <button type="button" class="btn btn-sm nestable-action" data-action="collapse-all"><svg class="ic" aria-hidden="true"><use href="#wb-i-up"/></svg><?php echo $lang['forum_btn_collapse']; ?></button>
  </div>
  <?php else: ?>
  <div class="mempty"><svg class="ic" aria-hidden="true"><use href="#wb-i-folder"/></svg><?php echo $lang['forum_cat_no_cats']; ?></div>
  <div class="panel__f article-actions">
    <button type="button" class="btn btn--primary btn-sm" onclick="<?php echo htmlspecialchars(forum_admin_open_dialog("newForumCat", $lang['forum_cat_new_title'], 820), ENT_QUOTES, "UTF-8"); ?>"><svg class="ic" aria-hidden="true"><use href="#wb-i-plus"/></svg><?php echo $lang['forum_cat_add_btn']; ?></button>
  </div>
  <?php endif; ?>
</div>

<?php echo forum_cat_icon_assets(); ?>
