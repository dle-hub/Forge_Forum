<?php
/*
=====================================================
 Forge Forum Engine — İzin yardımcıları
-----------------------------------------------------
 File: engine/modules/forum/permission_helpers.php

 Kategori erişim kuralları tek bir yerden yönetilir.
 `permissions` alanı:
   - "all"  : herkese açık
   - ""     : boş kayıtlar eski kurulumlardan gelebilir, herkese açık kabul edilir
   - "1,2"  : yalnızca listelenen kullanıcı grupları

 Yönetici (grup 1) her zaman erişebilir. Diğer gruplar listede olmak zorundadır.
=====================================================
*/
if (!defined("DATALIFEENGINE")) {
    die("Hacking attempt!");
}

if (!function_exists("forum_current_group_id")) {
    /**
     * Geçerli kullanıcının grup kimliği. Misafir varsayılan olarak 5'tir.
     */
    function forum_current_group_id()
    {
        global $member_id, $is_logged;

        if (empty($is_logged) || empty($member_id["user_group"])) {
            return 5;
        }

        return intval($member_id["user_group"]);
    }
}

if (!function_exists("forum_cat_access_allowed")) {
    /**
     * Verilen `permissions` değerine göre grup erişimini döndürür.
     *
     * @param string   $permissions Kategori `permissions` alanı
     * @param int|null $group_id    Kontrol edilecek grup (null: geçerli kullanıcı)
     * @return bool
     */
    function forum_cat_access_allowed($permissions, $group_id = null)
    {
        $group_id = $group_id === null ? forum_current_group_id() : intval($group_id);

        // Yönetici hiçbir zaman kilitlenmez.
        if ($group_id === 1) {
            return true;
        }

        $permissions = strtolower(trim((string) $permissions));
        if ($permissions === "" || $permissions === "all") {
            return true;
        }

        $allowed = array_filter(array_map("trim", explode(",", $permissions)), "strlen");

        return in_array((string) $group_id, $allowed, true);
    }
}

if (!function_exists("forum_cat_access_where")) {
    /**
     * SQL WHERE parçası üretir. Sorguda `_forum_cats` tablosunun
     * verilen alias ile JOIN edilmiş olması gerekir.
     *
     * @param string   $cat_alias Kategori tablosunun alias'ı
     * @param int|null $group_id  Kontrol edilecek grup (null: geçerli kullanıcı)
     * @return string
     */
    function forum_cat_access_where($cat_alias = "c", $group_id = null)
    {
        $group_id = $group_id === null ? forum_current_group_id() : intval($group_id);

        if ($group_id === 1) {
            return "1=1";
        }

        $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $cat_alias);
        if ($alias === "") {
            $alias = "c";
        }

        return "(" .
            "LOWER(TRIM({$alias}.permissions)) IN ('', 'all')" .
            " OR FIND_IN_SET('{$group_id}', REPLACE({$alias}.permissions, ' ', ''))" .
            ")";
    }
}

if (!function_exists("forum_category_access_allowed")) {
    /**
     * Kategori kimliğine göre erişim kontrolü. Kategori yoksa erişim yoktur.
     *
     * @param int      $cat_id
     * @param int|null $group_id
     * @return bool
     */
    function forum_category_access_allowed($cat_id, $group_id = null)
    {
        global $db;

        $cat_id = intval($cat_id);
        if ($cat_id <= 0) {
            return false;
        }

        $row = $db->super_query(
            "SELECT permissions FROM " . PREFIX . "_forum_cats WHERE id = '{$cat_id}'",
        );

        if (!$row || !isset($row["permissions"])) {
            return false;
        }

        return forum_cat_access_allowed($row["permissions"], $group_id);
    }
}

if (!function_exists("forum_topic_access_level")) {
    /**
     * Konu `access` alanından (`gid:level||...`) verilen grubun erişim seviyesini döndürür.
     * 0 = kural yok (varsayılan), 1 = salt okunur, 2 = tam erişim, 3 = görüntüleme yasak.
     */
    function forum_topic_access_level($access_str, $group_id = null)
    {
        $group_id = $group_id === null ? forum_current_group_id() : intval($group_id);

        if ($group_id === 1) {
            return 0;
        }

        $access_str = trim((string) $access_str);
        if ($access_str === "") {
            return 0;
        }

        foreach (explode("||", $access_str) as $rule) {
            $parts = explode(":", trim($rule));
            if (count($parts) === 2 && intval($parts[0]) === $group_id) {
                return intval($parts[1]);
            }
        }

        return 0;
    }
}

if (!function_exists("forum_topic_access_allowed")) {
    /**
     * Konu bazlı `access` alanına göre grubun konuyu görüntüleme izni var mı?
     */
    function forum_topic_access_allowed($access_str, $group_id = null)
    {
        return forum_topic_access_level($access_str, $group_id) !== 3;
    }
}

if (!function_exists("forum_topic_can_reply")) {
    /**
     * Konu bazlı `access` alanına göre grubun cevap yazma izni var mı?
     */
    function forum_topic_can_reply($access_str, $group_id = null)
    {
        $level = forum_topic_access_level($access_str, $group_id);
        return $level !== 1 && $level !== 3;
    }
}

if (!function_exists("forum_topic_access_where")) {
    /**
     * SQL WHERE parçası: konuya özel `group_id:3` erişim yasağını uygular.
     */
    function forum_topic_access_where($topic_alias = "t", $group_id = null)
    {
        $group_id = $group_id === null ? forum_current_group_id() : intval($group_id);

        if ($group_id === 1) {
            return "1=1";
        }

        $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $topic_alias);
        if ($alias === "") {
            $alias = "t";
        }

        return "CONCAT('||', IFNULL({$alias}.access, ''), '||') NOT LIKE '%||{$group_id}:3||%'";
    }
}

if (!function_exists("forum_can_access_topic")) {
    /**
     * Ortak konu erişim kontrolü: silinme, onay, kategori izni ve konu `access` alanı.
     */
    function forum_can_access_topic(array $topic, $cat_permissions = null, $group_id = null, $allow_mod_unapproved = true)
    {
        $group_id = $group_id === null ? forum_current_group_id() : intval($group_id);

        if (!empty($topic["is_deleted"])) {
            return false;
        }

        if (isset($topic["is_approved"]) && intval($topic["is_approved"]) !== 1) {
            if (!$allow_mod_unapproved || $group_id > 2) {
                return false;
            }
        }

        if ($cat_permissions !== null) {
            if (!forum_cat_access_allowed($cat_permissions, $group_id)) {
                return false;
            }
        } elseif (!empty($topic["cat_id"])) {
            if (!forum_category_access_allowed(intval($topic["cat_id"]), $group_id)) {
                return false;
            }
        }

        if (!forum_topic_access_allowed($topic["access"] ?? "", $group_id)) {
            return false;
        }

        return true;
    }
}

if (!function_exists("forum_is_plugin_active")) {
    /**
     * DLE 22 yerleşik önbelleği üzerinden Forge Forum eklentisinin aktif olup olmadığını kontrol eder.
     */
    function forum_is_plugin_active()
    {
        if (class_exists("DLEPlugins") && method_exists("DLEPlugins", "CheckIFActive")) {
            return (bool) DLEPlugins::CheckIFActive("Forge Forum");
        }
        return true;
    }
}

if (!function_exists("forum_resolve_lang_dir")) {
    /**
     * DLE 22 DLELanguage mimarisine uyumlu aktif dil klasörünü çözer.
     */
    function forum_resolve_lang_dir($is_admin = false)
    {
        global $config, $selected_language;

        if ($is_admin && !empty($selected_language)) {
            $dir = totranslit((string) $selected_language, false, false);
            if ($dir !== "" && is_file(ROOT_DIR . "/language/" . $dir . "/forum.lng")) {
                return $dir;
            }
        }

        if (class_exists("DLELanguage") && !empty(DLELanguage::$folder)) {
            $dir = totranslit((string) DLELanguage::$folder, false, false);
            if ($dir !== "" && is_file(ROOT_DIR . "/language/" . $dir . "/forum.lng")) {
                return $dir;
            }
        }

        if (!$is_admin && !empty($config["skin"])) {
            $skin_lang_key = "lang_" . $config["skin"];
            if (!empty($config[$skin_lang_key])) {
                $dir = totranslit((string) $config[$skin_lang_key], false, false);
                if ($dir !== "" && is_file(ROOT_DIR . "/language/" . $dir . "/forum.lng")) {
                    return $dir;
                }
            }
        }

        if (!empty($config["langs"])) {
            $dir = totranslit((string) $config["langs"], false, false);
            if ($dir !== "" && is_file(ROOT_DIR . "/language/" . $dir . "/forum.lng")) {
                return $dir;
            }
        }

        return "Turkish";
    }
}

if (!function_exists("forum_load_lang")) {
    /**
     * Aktif dile ait forum.lng dosyasını $lang dizisine yükler.
     */
    function forum_load_lang($is_admin = false)
    {
        global $lang;

        $dir = forum_resolve_lang_dir($is_admin);
        $path = ROOT_DIR . "/language/" . $dir . "/forum.lng";
        if (file_exists(DLEPlugins::Check($path))) {
            include_once DLEPlugins::Check($path);
            return;
        }

        $fallback = ROOT_DIR . "/language/Turkish/forum.lng";
        if (file_exists(DLEPlugins::Check($fallback))) {
            include_once DLEPlugins::Check($fallback);
        }
    }
}

if (!function_exists("forum_get_settings")) {
    /**
     * Forum ayarlarını DLE yerleşik sistem önbelleği (get_vars/set_vars) ile okur.
     */
    function forum_get_settings(array $defaults = [], $force = false)
    {
        global $db;

        $cached = (!$force && function_exists("get_vars")) ? get_vars("forum_settings") : false;
        if (!is_array($cached)) {
            $cached = [];
            $q = $db->query("SELECT name, value FROM " . PREFIX . "_forum_settings");
            while ($row = $db->get_row($q)) {
                $cached[$row["name"]] = stripslashes((string) $row["value"]);
            }
            $db->free($q);
            if (function_exists("set_vars")) {
                set_vars("forum_settings", $cached);
            }
        }

        return array_merge($defaults, $cached);
    }
}

if (!function_exists("forum_clear_settings_cache")) {
    /**
     * Forum ayar önbelleğini temizler (DLE 22 .json + eski .php uyumu).
     */
    function forum_clear_settings_cache()
    {
        foreach ([
            ENGINE_DIR . "/cache/system/forum_settings.json",
            ENGINE_DIR . "/cache/system/forum_settings.php",
        ] as $cache_file) {
            if (is_file($cache_file)) {
                @unlink($cache_file);
            }
            if (substr($cache_file, -4) === ".php" && function_exists("opcache_invalidate")) {
                @opcache_invalidate($cache_file, true);
            }
        }
    }
}
