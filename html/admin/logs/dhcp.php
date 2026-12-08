<?php
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/auth.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/languages/" . HTML_LANG . ".php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/header.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/datetimefilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/cidrfilter.php");

$f_dhcp = getPOST('dhcp_show', $page_url, 'all');
$f_ip   = getPOST('ip',        $page_url, '');
$f_user = trim(getPOST('f_user', $page_url, ''));

$_SESSION[$page_url]['f_dhcp'] = $f_dhcp;
$_SESSION[$page_url]['ip']     = $f_ip;
$_SESSION[$page_url]['f_user'] = $f_user;

// the log of the subscriber: the reader names the account by his id or by his login,
// the rows keep the binding to the account at the moment of the event, the rows
// written before the update are read by the binding of their address record
$f_user_info = null;
$f_user_err = '';
if ($f_user !== '') {
    if (preg_match('/^\d+$/', $f_user)) {
        $f_user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE id = ?", [(int)$f_user]);
    }
    if (empty($f_user_info)) {
        $f_user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE LOWER(login) = LOWER(?)", [$f_user]);
    }
    if (empty($f_user_info)) {
        $f_user_err = WEB_log_user_not_found;
    }
}

$dhcp_where = '';
$params=[ $date1, $date2 ];
if ($f_dhcp != 'all') { $dhcp_where = " and action=?"; $params[]=$f_dhcp; }

if (empty($rcidr)) { $cidr_filter = ''; } else {
    $cidr_range = cidrToRange($rcidr);
    if (!empty($cidr_range)) { $cidr_filter = " and (ip_int>=? and ip_int<=?)"; }
    $params[]=ip2long($cidr_range[0]);
    $params[]=ip2long($cidr_range[1]);
    }

if (!empty($f_ip)) {
    if (checkValidIp($f_ip)) { 
        $dhcp_where = " and ip_int=?"; 
        $params[]=ip2long($f_ip);
        } else {
        if (checkValidMac($f_ip)) { 
            $dhcp_where = " and mac=?";
            $params[]= mac_dotted($f_ip);
            } else { 
    	    $dhcp_where = " and dhcp_hostname like ?";
    	    $params[]=$f_ip.'%';
    	    }
        }
    }

if (!empty($f_user_info)) {
    $dhcp_where .= " and (user_id = ? or auth_id in (SELECT id FROM user_auth WHERE user_id = ?))";
    $params[] = (int)$f_user_info['id'];
    $params[] = (int)$f_user_info['id'];
    }

$dhcp_where .= $cidr_filter;

print_log_submenu($page_url);

?>

<div id="cont">
<br>
<form action="<?=$_SERVER['PHP_SELF']?>" method="post">
<?php print_date_fields($date1,$date2,$date_shift); ?>
<?php print WEB_rows_at_page."&nbsp"; print_row_at_pages('rows',$displayed); ?>
<div><br>
  <?php echo WEB_network_subnet; ?>:&nbsp<?php print_subnet_select_office_splitted($db_link, 'cidr', $rcidr); ?>
  <?php echo WEB_log_event_type; ?>:&nbsp<?php print_dhcp_select('dhcp_show', $f_dhcp); ?>
  <input type="submit" value="<?php echo WEB_btn_show; ?>">
<div><br>
  <?php echo WEB_log_select_ip_mac; ?>:&nbsp<input type="text" name="ip" value="<?php echo $f_ip; ?>" />
  <?php echo WEB_log_select_user; ?>:&nbsp<input type="text" name="f_user" value="<?php echo esc($f_user); ?>" />
</form>

<?php
if ($f_user_err !== '') {
    print "<div id='msg'><b>" . $f_user_err . ": " . esc($f_user) . "</b></div><br>\n";
}

$countSQL="SELECT Count(*) FROM dhcp_log WHERE ts>=? AND ts<? $dhcp_where";
$count_records = get_single_field($db_link,$countSQL, $params);
$total=ceil($count_records/$displayed);
if ($page>$total) { $page=$total; }
if ($page<1) { $page=1; }
$start = ($page * $displayed) - $displayed; 
print_navigation($page_url,$page,$displayed,$count_records,$total);
?>
<br>
<table class="data" width="900">
<tr align="center">
	<td class="data" width=150><b><?php echo WEB_log_time; ?></b></td>
	<td class="data"><b><?php echo WEB_cell_type; ?></b></td>
	<td class="data"><b><?php echo WEB_cell_mac; ?></b></td>
	<td class="data"><b><?php echo WEB_cell_ip; ?></b></td>
	<td class="data"><b><?php echo WEB_cell_login; ?></b></td>
	<td class="data"><b><?php echo WEB_cell_dhcp_hostname; ?></b></td>
</tr>

<?php

#speedup dhcp log paging
$sSQL = "SELECT * FROM dhcp_log as D JOIN (SELECT id FROM dhcp_log WHERE ts>=? and ts<? $dhcp_where ORDER BY id DESC LIMIT ? OFFSET ?) AS I ON D.id = I.id";
$params[]=$displayed;
$params[]=$start;

$userlog = get_records_sql($db_link, $sSQL, $params);

// the login of the owner of every row of the page is read by the batch helpers:
// the new rows carry the account id themselves, the old ones are read by the
// binding of their address record
$row_user_ids = [];
$t_auth_ids = [];
foreach ($userlog as $row) {
    if (!empty($row['user_id'])) {
        $row_user_ids[] = (int)$row['user_id'];
    } elseif (!empty($row['auth_id'])) {
        $t_auth_ids[] = (int)$row['auth_id'];
    }
}
$auth_user_map = [];
if (!empty($t_auth_ids)) {
    $t_auth_ids = array_values(array_unique($t_auth_ids));
    $ph = implode(',', array_fill(0, count($t_auth_ids), '?'));
    $t_map = get_records_sql($db_link, "SELECT id, user_id FROM user_auth WHERE id IN ($ph)", $t_auth_ids);
    foreach ($t_map as $t_row) {
        $auth_user_map[(int)$t_row['id']] = (int)$t_row['user_id'];
        if (!empty($t_row['user_id'])) { $row_user_ids[] = (int)$t_row['user_id']; }
    }
}
$t_user_ids = array_values(array_unique($row_user_ids));
$user_logins_map = [];
if (!empty($t_user_ids)) {
    $ph = implode(',', array_fill(0, count($t_user_ids), '?'));
    $t_logins = get_records_sql($db_link, "SELECT id, login FROM user_list WHERE id IN ($ph)", $t_user_ids);
    foreach ($t_logins as $t_row) {
        $user_logins_map[(int)$t_row['id']] = $t_row['login'];
    }
}

foreach ($userlog as $row) {
    if ($row['action'] == "old") { $row['action'] = WEB_log_dhcp_old.": "; }
    if ($row['action'] == "add") { $row['action'] = WEB_log_dhcp_add.": "; }
    if ($row['action'] == "del") { $row['action'] = WEB_log_dhcp_del.": "; }
    $l_msg = $row['action'] . " " . $row['mac'] . " " . $row['ip'];
    // the account of the row: his own column, or the binding of his address record
    $row_login = '';
    if (!empty($row['user_id'])) {
        $row_login = $user_logins_map[(int)$row['user_id']] ?? '';
    } elseif (!empty($row['auth_id'])) {
        $owner_id = $auth_user_map[(int)$row['auth_id']] ?? 0;
        if ($owner_id > 0) { $row_login = $user_logins_map[$owner_id] ?? ''; }
    }
    print "<tr align=center>\n";
    print "<td class=\"data\">" . get_datetime_display($row['ts']) . "</td>\n";
    print "<td class=\"data\">" . $row['action'] . "</td>\n";
    print "<td class=\"data\">" . $row['mac'] . "</td>\n";
    if (isset($row['auth_id']) and $row['auth_id'] > 0) {
	print "<td class=\"data\">";
        print_url((string)$row['ip'], '/admin/users/editauth.php?id=' . (int)$row['auth_id']);
        print "</td>\n";
	} else {
	print "<td class=\"data\">" . esc($row['ip']) . "</td>\n"; 
	}
    if ($row_login !== '') {
        $owner_id = !empty($row['user_id']) ? (int)$row['user_id'] : ($auth_user_map[(int)$row['auth_id']] ?? 0);
        print "<td class=\"data\">";
        print_url((string)$row_login, '/admin/users/edituser.php?id=' . (int)$owner_id);
        print "</td>\n";
	} else {
        print "<td class=\"data\">&nbsp;</td>\n";
	}
    print "<td class=\"data\">" . esc($row['dhcp_hostname']) . "</td>\n"; 
    print "</tr>\n";
    }

print "</table>\n";
print_navigation($page_url,$page,$displayed,$count_records,$total);
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/footer.php");
?>
