<?php
$default_displayed = 500;
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/auth.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/languages/" . HTML_LANG . ".php");
$default_sort='id';
$default_order='DESC';
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/sortfilter.php");

// the resurrection of a subscriber is the inverse of the removal: the removal is the
// right of the administrator, the resurrection is the same right, the operator has no
// field of user_list beyond the description and the login
if (getPOST("resurrect_user") !== null) {
    if (!acl_is_admin()) {
        acl_denied($db_link, WEB_title_users);
    }

    $ids = (array) getPOST('fid', null, []);
    foreach ($ids as $val) {
        $id = (int)$val;
        if ($id <= 0) { continue; }

        // a live account does not come back, there is nothing to do for him
        $user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE id = ?", [$id]);
        if (empty($user_info) || empty($user_info['deleted'])) { continue; }

        // the unit of the last deleted address of the account answers where he
        // belongs now: the parameters of the access are reset to the defaults of
        // that unit, the old rules of the account stay erased
        $ou_id = 0;
        $last_auth = get_record_sql($db_link,
            "SELECT ip, mac, dhcp_hostname FROM user_auth WHERE deleted = 1 AND user_id = ? AND ip IS NOT NULL ORDER BY id DESC LIMIT 1",
            [$id]
        );
        if (!empty($last_auth) && !empty($last_auth['ip'])) {
            $rule_info = get_new_user_id($db_link, $last_auth['ip'], $last_auth['mac'] ?? '', $last_auth['dhcp_hostname'] ?? '');
            $ou_id = (int)($rule_info['ou_id'] ?? 0);
        }
        resurrect_user($db_link, $id, $ou_id);
    }

    header("Location: " . $_SERVER["REQUEST_URI"]);
    exit;
}

$f_search_str = trim(getPOST('search_str', $page_url, ''));
$_SESSION[$page_url]['search_str'] = $f_search_str;
$f_search = replaceSpecialChars($f_search_str);

require_once ($_SERVER['DOCUMENT_ROOT']."/inc/header.php");
?>
<div id="cont">
<form name="def" action="deleted.php" method="post">
<br>
<div>
        <?php echo WEB_ips_search_full; ?>: &nbsp <input type=text name=search_str value="<?php print esc($f_search_str); ?>">
        <?php print WEB_rows_at_page."&nbsp"; print_row_at_pages('rows',$displayed); ?>
        <input id="btn_filter" name="btn_filter" type="submit" value="<?php echo WEB_btn_show; ?>">
</div>

<?php

$params = [];
$conditions = ["deleted = 1"];

if (isset($f_search_str) && strlen($f_search_str) > 0) {
    $search_pattern = '%' . $f_search . '%';
    $conditions[] = "(login LIKE ? OR description LIKE ?)";
    $params[] = $search_pattern;
    $params[] = $search_pattern;
}

$whereClause = ' WHERE ' . implode(' AND ', $conditions);

// the fields of the sort are on the white list: the request of the reader never
// writes its own sql
$allowed_sort_fields = ['id', 'login', 'description', 'ts'];
$allowed_order = ['ASC', 'DESC'];

$sort_field = in_array($sort_field, $allowed_sort_fields, true) ? $sort_field : 'id';
$order = in_array(strtoupper($order), $allowed_order, true) ? strtoupper($order) : 'DESC';
$sort_url = "<a href=/admin/users/deleted.php?";

$countSQL = "SELECT COUNT(*) FROM user_list $whereClause";
$count_records = (int)get_single_field($db_link, $countSQL, $params);

$total=ceil($count_records/$displayed);
if ($page>$total) { $page=$total; }
if ($page<1) { $page=1; }
$start = ($page * $displayed) - $displayed;
print_navigation($page_url,$page,$displayed,$count_records,$total);

$limit = (int)$displayed;
$offset = (int)$start;
$dataParams = array_merge($params, [$limit, $offset]);

$sSQL = "
    SELECT *
    FROM user_list U
    $whereClause
    ORDER BY $sort_field $order
    LIMIT ? OFFSET ?
";

$users = get_records_sql($db_link, $sSQL, $dataParams);

// the counters of the deleted address records and the names of the units are read
// by the batch helpers for the whole page at once, as the list of the live
// subscribers does
$user_ids = array_map('intval', array_column($users, 'id'));
$deleted_auth_counts_map = [];
if (!empty($user_ids)) {
    $ph = implode(',', array_fill(0, count($user_ids), '?'));
    $t_map = get_records_sql($db_link,
        "SELECT user_id, COUNT(*) AS cnt FROM user_auth WHERE deleted = 1 AND user_id IN ($ph) GROUP BY user_id",
        $user_ids
    );
    foreach ($t_map as $row) {
        $deleted_auth_counts_map[(int)$row['user_id']] = (int)$row['cnt'];
    }
}
$ou_names_map = get_ou_names_map($db_link, array_column($users, 'ou_id'));

?>

<br>
<?php if (acl_is_admin()): ?>
<input type="submit" onclick="return confirm('<?php echo WEB_msg_apply_selected; ?>?')" name="resurrect_user" value="<?php echo WEB_btn_recover; ?>">
<?php endif; ?>

<table class="data">
<tr align="center">
<td><?php if (acl_is_admin()): ?><input type="checkbox" onClick="checkAll(this.checked);"><?php endif; ?></td>
<td><b><?php print $sort_url . "sort=id&order=$new_order>id</a>"; ?></b></td>
<td><b><?php print $sort_url . "sort=login&order=$new_order>" . WEB_cell_login . "</a>"; ?></b></td>
<td><b><?php print $sort_url . "sort=description&order=$new_order>" . WEB_cell_description . "</a>"; ?></b></td>
<td><b><?php print WEB_cell_ou; ?></b></td>
<td><b><?php print WEB_submenu_deleted; ?></b></td>
<td><b><?php print $sort_url . "sort=ts&order=$new_order>" . WEB_cell_created . "</a>"; ?></b></td>
</tr>
<?php

foreach ($users as $row) {
    $cl = "data";
    print "<tr align=center>\n";
    print "<td class=\"$cl\" style='padding:0'>";
    if (acl_is_admin()) {
        print "<input type=checkbox name=fid[] value=" . (int)$row['id'] . ">";
    }
    print "</td>\n";
    print "<td class=\"$cl\">" . (int)$row['id'] . "</td>\n";
    if (empty($row['login'])) { $row['login'] = $row['id']; }
    print "<td class=\"$cl\" align=left>";
    print_url((string)$row['login'], 'edituser.php?id=' . (int)$row['id']);
    print "</td>\n";
    print "<td class=\"$cl\">" . esc($row['description']) . "</td>\n";
    print "<td class=\"$cl\">" . esc($ou_names_map[(int)$row['ou_id']] ?? '') . "</td>\n";
    // the deleted address records of the account: the page of the deleted addresses
    // reads the subscriber and carries the button of the resurrection of the records
    $auth_count = $deleted_auth_counts_map[(int)$row['id']] ?? 0;
    print "<td class=\"$cl\" align=center>";
    if ($auth_count > 0) {
        print_url((string)$auth_count, '/admin/iplist/deleted.php?user=' . (int)$row['id']);
    } else {
        print "0";
    }
    print "</td>\n";
    print "<td class=\"$cl\">" . $row['ts'] . "</td>\n";
    print "</tr>\n";
}
?>
</table>

<?php
print_navigation($page_url,$page,$displayed,$count_records,$total);
?>

</form>
<table class="data">
<tr>
<td colspan = 3><?php echo WEB_users_deleted_hint; ?></td>
</tr>
</table>

</div>
<?php
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/footer.php");
?>
