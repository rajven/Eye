<?php
$default_displayed = 500;
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/auth.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/languages/" . HTML_LANG . ".php");

// the resurrection of an address record is the inverse of the removal: the removal is
// the right of the administrator, the resurrection is the same right
if (getPOST("resurrect_auth") !== null) {
    if (!acl_is_admin()) {
        acl_denied($db_link, WEB_title_users_ips);
    }

    $ids = (array) getPOST('fid', null, []);
    foreach ($ids as $val) {
        $id = (int)$val;
        if ($id > 0) {
            // the full chain of the resurrection: the rules of the live logins, the
            // rules of the organizational units, the old binding of the record
            resurrect_auth_record($db_link, $id);
        }
    }

    header("Location: " . $_SERVER["REQUEST_URI"]);
    exit;
}

require_once ($_SERVER['DOCUMENT_ROOT']."/inc/header.php");
$default_sort='ip_int';
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/oufilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/subnetfilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/sortfilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/gatefilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/enabledfilter.php");

// Получаем параметр с использованием сессии (page_url задан)
$f_description = getParam('searchDescription', $page_url, '');

// Сохраняем в сессию
$_SESSION[$page_url]['description'] = $f_description;

// the page reads the deleted address records of one subscriber as well: the page of
// the subscriber and the page of the deleted subscribers carry the link with the id
// of the account, the filter is read from the address of the link only
$f_user = 0;
if (isset($_GET['user'])) { $f_user = (int)$_GET['user']; }

$f_user_info = null;
if ($f_user > 0) {
    $f_user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE id = ?", [$f_user]);
    if (empty($f_user_info)) { $f_user = 0; }
}
$user_filter_sql = '';
if (!empty($f_user_info)) {
    $user_filter_sql = " AND user_auth.user_id = ?";
}

$sort_table = 'user_auth';
$sort_url = "<a href=deleted.php?";

$params = [];
if ($rsubnet == 0) {
    $subnet_filter = '';
} else {
    $subnet_range = get_subnet_range($db_link, $rsubnet);
    $subnet_filter = " AND user_auth.ip_int >= ? AND user_auth.ip_int <= ?";
    $params[] = $subnet_range['start'];
    $params[] = $subnet_range['stop'];
}

$ip_list_filter = $subnet_filter;
$ip_where = '';

if (!empty($f_description)) {
    if (checkValidIp($f_description)) {
        $ip_where = " AND ip = ?";
        $params[] = $f_description;
    } elseif (checkValidMac($f_description)) {
        $ip_where = " AND mac = ?";
        $params[] = mac_dotted($f_description);
    } else {
        $ip_where = " AND (user_auth.description LIKE ? OR user_auth.dhcp_hostname LIKE ?)";
        $params[] = "%$f_description%";
        $params[] = "%$f_description%";
    }
    $ip_list_filter = $subnet_filter . $ip_where;
    }

// the parameter of the subscriber stands in the request after the filters of the
// subnet and of the search: the order of the parameters follows the sql
if (!empty($user_filter_sql)) {
    $params[] = (int)$f_user_info['id'];
}

print_ip_submenu($page_url);

?>
<div id="cont">
<form name="def" action="deleted.php" method="post">
<br>
<div>
        <b><?php print WEB_network_subnet; ?> - </b><?php print_subnet_select_office($db_link, 'subnet', $rsubnet); ?>
        <?php echo WEB_ips_search_full; ?>: &nbsp <input type=text name=searchDescription value="<?php print esc($f_description); ?>">
        <?php print WEB_rows_at_page."&nbsp"; print_row_at_pages('rows',$displayed); ?>
        <input type="submit" value="<?php echo WEB_btn_show; ?>">
</div>

<?php
if (!empty($f_user_info)) {
    print "<div id='msg'><b>" . WEB_cell_login . ":</b> ";
    print_url((string)($f_user_info['login'] ?? $f_user_info['id']), '/admin/users/edituser.php?id=' . (int)$f_user_info['id']);
    print " &nbsp<a href='deleted.php'>(x)</a></div><br>\n";
}

$countSQL="SELECT Count(*) FROM user_auth WHERE user_auth.deleted = 1 $ip_list_filter $user_filter_sql";
$count_records = get_single_field($db_link,$countSQL, $params);
$total=ceil($count_records/$displayed);
if ($page>$total) { $page=$total; }
if ($page<1) { $page=1; }
$start = ($page * $displayed) - $displayed; 
print_navigation($page_url,$page,$displayed,$count_records,$total);
?>
<br>

<table class="data">
	<tr>
		<td align=Center><?php if (acl_is_admin()): ?><input type="checkbox" onClick="checkAll(this.checked);"><?php endif; ?></td>
		<td align=Center><?php print WEB_cell_login; ?></td>
		<td align=Center><?php print $sort_url . "sort=ip_int&order=$new_order>" . WEB_cell_ip . "</a>"; ?></td>
		<td align=Center><?php print $sort_url . "sort=mac&order=$new_order>" . WEB_cell_mac . "</a>"; ?></td>
		<td align=Center><?php print WEB_cell_description; ?></td>
		<td align=Center><?php print WEB_cell_dns_name; ?></td>
		<td align=Center><?php print $sort_url . "sort=ts&order=$new_order>".WEB_cell_created."</a>"; ?></td>
		<td align=Center><?php print $sort_url . "sort=changed_time&order=$new_order>".WEB_cell_deleted."</a>"; ?></td>
		<td align=Center><?php print $sort_url . "sort=last_found&order=$new_order>".WEB_cell_last_found."</a>"; ?></td>
	</tr>
<?php

$sSQL = "SELECT 
user_auth.id, user_auth.user_id, user_auth.ip, user_auth.mac, user_auth.description, user_auth.dns_name, user_auth.dhcp_hostname, 
user_auth.dhcp_time, user_auth.last_found, user_auth.ts, user_auth.changed_time
FROM user_auth WHERE user_auth.deleted = 1 $ip_list_filter $user_filter_sql
ORDER BY $sort_table.$sort_field $order LIMIT ? OFFSET ?";

$params[]=$displayed;
$params[]=$start;

$users = get_records_sql($db_link,$sSQL, $params);
$vendor_names_map = get_mac_vendor_names_map($db_link, array_column($users, 'mac'));

// the login of the owner of every record of the page is read by the batch helpers:
// the record keeps the binding to the account even when the record itself is deleted
$user_auth_map = [];
$t_user_ids = [];
if (!empty($users)) {
    $row_ids = array_map('intval', array_column($users, 'id'));
    $ph = implode(',', array_fill(0, count($row_ids), '?'));
    $t_map = get_records_sql($db_link, "SELECT id, user_id FROM user_auth WHERE id IN ($ph)", $row_ids);
    foreach ($t_map as $row) {
        $user_auth_map[(int)$row['id']] = (int)$row['user_id'];
        if ((int)$row['user_id'] > 0) { $t_user_ids[] = (int)$row['user_id']; }
    }
    $t_user_ids = array_values(array_unique($t_user_ids));
}
$user_logins_map = [];
if (!empty($t_user_ids)) {
    $ph = implode(',', array_fill(0, count($t_user_ids), '?'));
    $t_logins = get_records_sql($db_link, "SELECT id, login FROM user_list WHERE id IN ($ph)", $t_user_ids);
    foreach ($t_logins as $row) {
        $user_logins_map[(int)$row['id']] = $row['login'];
    }
}

foreach ($users as $user) {
    if (empty($user['last_found']) || is_empty_datetime($user['last_found'])) { $user['last_found'] = ''; }
    if (empty($user['ts']) || is_empty_datetime($user['ts'])) { $user['ts'] = ''; }
    if (empty($user['changed_time']) || is_empty_datetime($user['changed_time'])) { $user['changed_time'] = ''; }
    print "<tr align=center>\n";
    $cl = "data";
    print "<td class=\"$cl\" style='padding:0'>";
    if (acl_is_admin()) {
        print "<input type=checkbox name=fid[] value=" . (int)$user['id'] . ">";
    }
    print "</td>\n";
    // the binding of the deleted record: the login of the account he belonged to
    $owner_id = $user_auth_map[(int)$user['id']] ?? 0;
    $owner_login = $user_logins_map[$owner_id] ?? '';
    if ($owner_login !== '' || $owner_id > 0) {
        print "<td class=\"$cl\">" . esc($owner_login ?: ('id:' . $owner_id)) . "</td>\n";
    } else {
        print "<td class=\"$cl\">&nbsp;</td>\n";
    }
    $auth_display = empty($user['ip']) ? 'auth_id: ' . (int)$user['id'] : $user['ip'];
    print "<td class=\"$cl\" >" . create_url($auth_display, '/admin/users/editauth.php?id=' . (int)$user['id']) . "</td>\n";
    print "<td class=\"$cl\" >" . expand_mac($db_link, $user['mac'], $vendor_names_map) . "</td>\n";
    if (isset($user['dhcp_hostname']) and strlen($user['dhcp_hostname']) > 0) {
        print "<td class=\"$cl\">" . esc($user['description']) . " [" . esc($user['dhcp_hostname']) . "]</td>\n";
    } else {
        print "<td class=\"$cl\">" . esc($user['description']) . "</td>\n";
    }
    print "<td class=\"$cl\">" . esc($user['dns_name']) . "</td>\n";
    print "<td class=\"$cl\" >".$user['ts']."</td>\n";
    print "<td class=\"$cl\" >".$user['changed_time']."</td>\n";
    print "<td class=\"$cl\" >".$user['last_found']."</td>\n";
    print "</tr>\n";
}
print "</table>\n";

// the resurrection of the selected records: the chain of the assignment works the
// same way the automatic writers keep it, the old binding is the last resort
if (acl_is_admin() && $count_records > 0) {
    print "<br><input type=\"submit\" onclick=\"return confirm('" . WEB_msg_apply_selected . "?')\" name=\"resurrect_auth\" value=\"" . WEB_btn_recover . "\">\n";
}
print_navigation($page_url,$page,$displayed,$count_records,$total);
?>
</form>
<?php
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/footer.php");
?>
