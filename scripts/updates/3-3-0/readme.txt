the account of the subscriber became persistent: the removal of a subscriber does not
erase the row of user_list anymore, the row is marked deleted = 1 (the row of a permanent
subscriber is still not touched at all), and the rules of the automatic assignment of the
removed subscriber are erased at once, so the rules of the dead login never answer the
request of a live address

the removal itself keeps its shape: the address records of the subscriber are marked
deleted = 1 as before, the device of the subscriber is still removed for good, the dns
records are still freed. the resurrection of an address goes by its own old binding:
when no rule of a live login and no rule of the organizational units answers the request,
the writer looks at the last deleted record of the same ip (and mac, when the mac is
known), takes the account the record was bound to and brings the account back: deleted = 0,
the organizational unit is the one the address belongs to now, the parameters of the access
(enabled, filter group, queue, quotas, blocked) are reset to the defaults of that unit.
the rules of the account are not restored: they were erased at the removal on purpose

the resurrection works in the scripts (scripts/eyelib/common.pm: resurrection_auth and
new_auth) and in the web engine (html/inc/common.php: resurrection_auth), so an address
which comes back by dhcp, by arp, by netflow or by the api meets its old account again

the page of the deleted subscribers: html/admin/users/deleted.php, the list shows the
accounts marked deleted = 1, every row carries the button of the resurrection and the
number of the deleted addresses of the account. the page of the subscriber carries the
link to the deleted addresses of the account, the page of the deleted addresses
(html/admin/iplist/deleted.php) reads the subscriber filter (?user=) and carries the
button of the resurrection of the selected records, the page of a deleted address
(html/admin/users/editauth.php) carries the same button, the page of a deleted subscriber
(html/admin/users/edituser.php) carries the warning and the button of the resurrection.
the resurrection of an address works by the same chain as the automatic one: the rules of
the live logins, the rules of the organizational units, the old binding of the record

the mass operations of the subscribers page skip the accounts marked deleted = 1: only the
live subscribers take the changes

the log of the subscriber: html/admin/logs/user.php (the submenu of the logs carries the
link), the page reads the worklog of every address record of the account, live or deleted.
the dhcp log carries the column user_id now (scripts/eyelib/common.pm writes it), the page
html/admin/logs/dhcp.php reads the subscriber by his id or by his login and shows the
login of every row

the base: dhcp_log.user_id (the id of the account at the moment of the event) and its
index are added by this folder (001_dhcp_log_user_id.psql, 001_dhcp_log_user_id.msql),
docs/databases/{mysql,postgres}/{en,ru}/create_db.sql carry the column and the index as
well. both files are safe to repeat

note: the page of the deleted addresses (html/admin/iplist/deleted.php) lost the filter
of the subnet as soon as a search string came with it ($ip_list_filter was replaced by
the search condition instead of being extended by it, and the parameters of the subnet
stayed in the request). the page keeps both filters now, and it reads the subscriber of
the link (?user=) as well

note: the helpers of the batch counters of the subscribers page count the deleted rows of
their own queries, the queries of the address records always carry deleted = 0 already, so
no counter changes its number on a base where no row was deleted yet
