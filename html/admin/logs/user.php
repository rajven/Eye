<?php
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/auth.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/languages/" . HTML_LANG . ".php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/header.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/datetimefilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/loglevelfilter.php");
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/logfilter.php");

// the worklog of the events is bound to the address records: the log of the
// subscriber is the log of all his address records, the live ones and the deleted
// ones as well. the reader names the account by his id or by his login
$f_user = trim(getPOST('f_user', $page_url, ''));
$_SESSION[$page_url]['f_user'] = $f_user;

$user_info = null;
$user_err = '';
if ($f_user !== '') {
    if (preg_match('/^\d+$/', $f_user)) {
        $user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE id = ?", [(int)$f_user]);
    }
    if (empty($user_info)) {
        $user_info = get_record_sql($db_link, "SELECT * FROM user_list WHERE LOWER(login) = LOWER(?)", [$f_user]);
    }
    if (empty($user_info)) {
        $user_err = WEB_log_user_not_found;
    }
}

print_log_submenu($page_url);

?>
<div id="cont">
<br>
<form action="<?=$_SERVER['PHP_SELF']?>" method="post">
<?php print_date_fields($date1,$date2,$date_shift); ?>
<?php echo WEB_log_level_display; ?>:<?php print_loglevel_select('display_log_level',$display_log_level); ?>
<?php print WEB_rows_at_page."&nbsp"; print_row_at_pages('rows',$displayed); ?>
<input type="submit" value="<?php echo WEB_btn_show; ?>"><br><br>
<?php echo WEB_log_select_user; ?>:<input name="f_user" value="<?php echo esc($f_user); ?>" />
<?php echo WEB_log_filter_source; ?>:<input name="customer" value="<?php echo esc($fcustomer); ?>" />
<?php echo WEB_log_message; ?>:<input name="message" value="<?php echo esc($fmessage); ?>" />
</form>

<?php

if ($user_err !== '') {
    print "<div id='msg'><b>" . $user_err . ": " . esc($f_user) . "</b></div><br>\n";
}

if (!empty($user_info)) {
    print "<div><b>" . WEB_cell_login . ":</b> ";
    print_url((string)($user_info['login'] ?: ('id:' . (int)$user_info['id'])), '/admin/users/edituser.php?id=' . (int)$user_info['id']);
    if (!empty($user_info['description'])) { print " (" . esc($user_info['description']) . ")"; }
    if (!empty($user_info['deleted'])) { print " — " . WEB_msg_user_is_deleted; }
    print "</div><br>\n";

    $params = [$date1, $date2];
    $log_filter_parts = [];

    // Уровень логирования
    if ($display_log_level == L_ERROR) {
        $log_filter_parts[] = "level = ?";
        $params[] = L_ERROR;
    } elseif ($display_log_level == L_WARNING) {
        $log_filter_parts[] = "level <= ?";
        $params[] = L_WARNING;
    } elseif ($display_log_level == L_INFO) {
        $log_filter_parts[] = "level <= ?";
        $params[] = L_INFO;
    } elseif ($display_log_level == L_VERBOSE) {
        $log_filter_parts[] = "level <= ?";
        $params[] = L_VERBOSE;
    }
    // L_DEBUG — ничего не добавляем (все уровни)

    // the events of the subscriber: the worklog of every address record he owns,
    // the binding of a deleted record to the account is kept as well
    $log_filter_parts[] = "auth_id IN (SELECT id FROM user_auth WHERE user_id = ?)";
    $params[] = (int)$user_info['id'];

    if (!empty($fcustomer)) {
        $log_filter_parts[] = "customer LIKE ?";
        $params[] = '%' . $fcustomer . '%';
    }
    if (!empty($fmessage)) {
        $log_filter_parts[] = "message LIKE ?";
        $params[] = '%' . $fmessage . '%';
    }

    // Собираем фильтр
    $log_filter = ' AND ' . implode(' AND ', $log_filter_parts);

    $countSQL = "SELECT COUNT(*) FROM worklog WHERE ts >= ? AND ts < ?" . $log_filter;
    $count_records = get_single_field($db_link, $countSQL, $params);

    $total=ceil($count_records/$displayed);
    if ($page>$total) { $page=$total; }
    if ($page<1) { $page=1; }
    $start = ($page * $displayed) - $displayed;
    print_navigation($page_url,$page,$displayed,$count_records,$total);
    #speedup paging
    $sSQL = "SELECT ts,customer,message,level FROM worklog as S JOIN (SELECT id FROM worklog WHERE ts>=? AND ts<? $log_filter 
ORDER BY id DESC 
LIMIT ? OFFSET ?) AS I ON S.id = I.id";

    $params[]=$displayed;
    $params[]=$start;

    $userlog = get_records_sql($db_link, $sSQL, $params);

?>
<br>
<table class="data" width="90%">
	<tr align="center">
		<td class="data" width=150><b><?php echo WEB_log_time; ?></b></td>
		<td class="data"><b><?php echo WEB_log_manager; ?></b></td>
		<td class="data"><b><?php echo WEB_log_level; ?></b></td>
		<td class="data"><b><?php echo WEB_log_event; ?></b></td>
	</tr>
<?php
    foreach ($userlog as $row) {
        print "<tr align=center>\n";
        print "<td class=\"data\">" . get_datetime_display($row['ts']) . "</td>\n";
        print "<td class=\"data\">" . $row['customer'] . "</td>\n";
        $msg_level = 'INFO';
        if ($row['level'] == L_ERROR) { $msg_level='ERROR'; }
        if ($row['level'] == L_DEBUG) { $msg_level='DEBUG'; }
        if ($row['level'] == L_VERBOSE) { $msg_level='VERBOSE'; }
        print "<td class=\"data\">" . $msg_level . "</td>\n";
        $print_msg = expand_log_str($db_link, $row['message']);
        print "<td class=\"data\" align=left>" . $print_msg . "</td>\n";
        print "</tr>\n";
    }
    print "</table>\n";
    print_navigation($page_url,$page,$displayed,$count_records,$total);
}
require_once ($_SERVER['DOCUMENT_ROOT']."/inc/footer.php");
?>
