#!/usr/bin/perl

#
# Copyright (C) Roman Dmitriev, rnd@rajven.ru
#

# sync_zabbix.pl - export the eye network devices into zabbix.
#
# The script is the analog of docs/nagios/gen_nagios_config.pl. It does not write any
# config files, it changes zabbix through the json rpc api.
#
# The eye web interface exports a device to zabbix by itself while the device is saved,
# this script is the reserve way: it reconciles the whole installation at once, so it
# is still needed after the mass changes, the renames of the switches (the parent tag
# of the children) and the restoring of zabbix.
#
# zabbix is used when the eye config options are set:
#   74 - monitoring system = zabbix
#   75 - zabbix api url (api_jsonrpc.php of the zabbix installation)
#   76 - zabbix api key (api token of the zabbix user)
#
# The api library eyelib::zabbix is installed with the other eye libraries
# into /opt/Eye/scripts/eyelib.
#
# What the script does:
#   - a device with monitoring=1 is created in zabbix with the templates of its
#     device model, with the macros and the tags of the device, in the host groups
#     bound to the organizational unit of the device owner, in the default group when
#     the organizational unit has none. an ip record of a user is not a host: the
#     equipment of the user is exported as the device it is registered as
#   - the tag parent contains the name of the switch the device or the address is
#     connected to, the tag eye contains the eye record identifier, the tags of the
#     device are added to these two. a tag or a macro which eye does not assign
#     anymore is removed from the host, the objects of the other integrations stay
#   - a record already present in zabbix is checked by name, by the parent tag and
#     by the list of templates. a changed name or tag is updated, missing templates
#     and the missing host groups of the organizational unit are added, nothing which
#     the host has got by hand is removed: templates, groups, tags and macros of the
#     other integrations stay. a group which the web interface unbinds from an
#     organizational unit is taken away from the hosts there, as an explicit action
#   - a device with monitoring_old=1 and monitoring=0 is disabled in zabbix.
#     hosts are never deleted
#   - renamed templates are detected: the template is searched in zabbix by its
#     identifier and by its name, the eye database gets the actual name
#
# The link_check parameter of the device is ignored too, unlike the nagios
# configuration zabbix does not need the port dependency services.
#
# The value of a secret macro is not answered by the zabbix api at all (and the
# value of a vault macro never leaves the vault), while host.update replaces the
# whole macros list of the host. A full re-send would therefore write empty values
# over the secrets of the host, so the usual run does not touch the secret macros:
# they are pushed when the host is created, and they are neither compared nor
# re-sent nor removed afterwards. The key --sync-secrets orders the full run: the
# secrets of the eye devices are given to zabbix again, the macros which eye does
# not assign anymore are taken away.
#
# usage: sync_zabbix.pl [--dry-run] [--verbose] [--sync-secrets] [--help]

use utf8;
use warnings;
use Encode;
use open qw(:std :encoding(UTF-8));
no warnings 'utf8';

use English;
use FindBin '$Bin';
use lib "/opt/Eye/scripts";
use strict;
use Getopt::Long;
use Data::Dumper;
use eyelib::config;
use eyelib::main;
use eyelib::database;
use eyelib::common;
use eyelib::logconfig;
use eyelib::snmp;
use eyelib::zabbix;
use Fcntl qw(:flock);

#tag of the eye record, it allows to find the host even after it was renamed
my $tag_eye = 'eye';
#tag with the name of the switch the record is connected to
my $tag_parent = 'parent';
#tag of the down parent: the host is switched off by the dependency scheme of the
#zabbix-templates project, eye does not switch such a host back on, the tag is
#taken away by that scheme when the parent is back
my $tag_parent_down = 'parent_down';
#hosts are loaded from zabbix in batches
use constant ZABBIX_BATCH => 200;
#"Discovered hosts" ID 5
use constant ZABBIX_DEFAULT_GROUP_ID => 5;

open(SELF, "<", $0) or die "Cannot open $0 - $!";
flock(SELF, LOCK_EX | LOCK_NB) or exit 1;

my $opt_help = 0;
my $opt_dry = 0;
my $opt_verbose = 0;
my $opt_secrets = 0;

GetOptions(
    'dry-run' => \$opt_dry,
    'verbose' => \$opt_verbose,
    'sync-secrets' => \$opt_secrets,
    'help|h' => \$opt_help,
) or exit 1;

if ($opt_help) {
    print "usage: $0 [options]\n";
    print "  --dry-run        show the planned actions without changing zabbix\n";
    print "  --verbose        write the detailed log\n";
    print "  --sync-secrets   sync the secret macros of the devices too, the usual\n";
    print "                   run does not touch them\n";
    print "  --help           this help\n";
    exit 0;
    }

set_log_level(3) if ($opt_verbose);

#===============================================================
# zabbix must be selected as the monitoring system and configured

if (!zabbix_monitoring_enabled($dbh)) {
    log_error("Zabbix is not selected as the monitoring system, or the api url/key (options 74-76) are not set");
    do_exit(1);
    }

zabbix_api_init($config_ref{zabbix_api_url}, $config_ref{zabbix_api_key});

my $api_version = zabbix_api_version();
if (!$api_version) {
    log_error("Zabbix api is not available: " . $zabbix_error);
    do_exit(1);
    }

log_info("Zabbix api $api_version, dry run: " . ($opt_dry ? 'yes' : 'no')
    . ", secret macros sync: " . ($opt_secrets ? 'yes' : 'no'));

#===============================================================
# static data of eye

my %ou;
foreach my $row (get_records_sql($dbh, "SELECT * FROM ou")) {
    $ou{$row->{id}} = $row;
    }

my %models;
foreach my $row (get_records_sql($dbh, "SELECT * FROM device_models")) {
    $models{$row->{id}} = $row;
    }

#templates bound to the device models

my %model_templates;
foreach my $row (get_records_sql($dbh, "SELECT * FROM zabbix_templates ORDER BY template_name")) {
    push(@{ $model_templates{ $row->{device_model_id} } }, $row);
    }

#macros assigned to the eye network devices, with the names and the types of the
#global macros list

my %device_macros;
foreach my $row (get_records_sql($dbh,
    "SELECT m.id, m.macro_value, m.device_id, l.macro_name, l.macro_type
     FROM zabbix_macros m JOIN zabbix_macros_list l ON m.macros_list_id = l.id
     WHERE m.is_used = 1 ORDER BY l.macro_name")) {
    push(@{ $device_macros{ $row->{device_id} } }, $row);
    }

#the names of the global macros list, eye removes its own macros which are unassigned

my %macro_names;
foreach my $row (get_records_sql($dbh, "SELECT macro_name FROM zabbix_macros_list")) {
    my $name = zabbix_macro_name($row->{macro_name});
    $macro_names{ uc($name) } = 1 if ($name ne '');
    }

#tags assigned to the eye network devices, with the names of the global tags list

my %device_tags;
foreach my $row (get_records_sql($dbh,
    "SELECT t.tag_value, t.device_id, l.tag_name
     FROM zabbix_tags t JOIN zabbix_tags_list l ON t.tags_list_id = l.id
     WHERE t.is_used = 1 ORDER BY l.tag_name")) {
    push(@{ $device_tags{ $row->{device_id} } }, $row);
    }

#the names of the global tags list, eye removes its own tags which are unassigned

my %tag_names;
foreach my $row (get_records_sql($dbh, "SELECT tag_name FROM zabbix_tags_list")) {
    next if (!$row->{tag_name});
    $tag_names{ lc($row->{tag_name}) } = 1;
    }

#host groups of the organizational units, an ou is bound to several groups

my %ou_groups;
foreach my $row (get_records_sql($dbh, "SELECT * FROM ou_zabbix_groups ORDER BY id")) {
    push(@{ $ou_groups{ $row->{ou_id} } }, $row->{group_id})
        if ($row->{group_id});
    }

#===============================================================
# caches of the zabbix objects, the api is not asked twice for the same object

my %template_cache;
my %group_cache;

#===============================================================
# eye records to be monitored

my @hosts;
my %name_count;

##################################### Netdevices analyze ###########################

{
    my @netdev_list = get_records_sql($dbh,
        'SELECT * FROM devices WHERE deleted=0 and monitoring=1 ORDER BY id');

    foreach my $device (@netdev_list) {
        next if (!$device->{ip});

        my $name = host_base_name($device->{device_name}, 'netdev_' . $device->{id});

        my $host = {
            key => 'netdev_' . $device->{id},
            type => 'netdev',
            id => $device->{id},
            host => $name,
            description => $device->{description},
            ip => $device->{ip},
            model_id => $device->{device_model_id} // 0,
            device_id => $device->{id},
            parent => '',
            };

        #snmp parameters of the device are used by the zabbix host interface
        setCommunity($device);
        $host->{snmp} = $device->{snmp};

        #a network device belongs to the ou of its owner, otherwise to the default ou of its type
        my $ou_id = 0;
        if ($device->{user_id}) {
            my $login = get_record_sql($dbh, "SELECT * FROM user_list WHERE id= ?", $device->{user_id});
            $ou_id = $login->{ou_id} if ($login and $login->{ou_id});
            }
        if (!$ou_id) { $ou_id = ($device->{device_type} eq 2) ? 10 : 7; }
        $host->{ou_id} = $ou_id;

        # the switch in the uplink of the device becomes the parent tag,
        # the parent is used even when its own monitoring is switched off
        my $uplink_port = get_record_sql($dbh,
            "SELECT * FROM device_ports WHERE uplink=1 AND device_id= ? AND target_port_id>0 ORDER BY port DESC", $device->{id});
        if ($uplink_port and $uplink_port->{target_port_id}) {
            my $parent_port = get_record_sql($dbh, "SELECT * FROM device_ports WHERE id= ?", $uplink_port->{target_port_id});
            if ($parent_port and $parent_port->{device_id}) {
                my $parent_device = get_record_sql($dbh,
                    "SELECT * FROM devices WHERE id= ? AND deleted=0", $parent_port->{device_id});
                $host->{parent} = $parent_device->{device_name} if ($parent_device);
                }
            }

        # customer equipment usually has no port of its own, the port of an address of
        # its owner shows the switch the equipment hangs on
        if (!$host->{parent} and $device->{user_id}) {
            my $connection = get_record_sql($dbh,
                "SELECT * FROM connections WHERE auth_id IN (SELECT id FROM user_auth WHERE user_id= ? AND deleted=0) ORDER BY auth_id, port_id",
                $device->{user_id});
            if ($connection and $connection->{port_id}) {
                my $port = get_record_sql($dbh, "SELECT * FROM device_ports WHERE id= ?", $connection->{port_id});
                if ($port and $port->{device_id}) {
                    my $parent_device = get_record_sql($dbh,
                        "SELECT * FROM devices WHERE id= ? AND deleted=0", $port->{device_id});
                    $host->{parent} = $parent_device->{device_name} if ($parent_device);
                    }
                }
            }

        push(@hosts, $host);
        $name_count{ lc($host->{host}) }++;
        }
    }

##################################### Disabled records #############################

my @disable_list;

{
    foreach my $device (get_records_sql($dbh,
        'SELECT * FROM devices WHERE deleted=0 and monitoring=0 and monitoring_old=1')) {
        push(@disable_list, {
            key => 'netdev_' . $device->{id},
            type => 'netdev',
            id => $device->{id},
            ip => $device->{ip},
            host => host_base_name($device->{device_name}, 'netdev_' . $device->{id}),
            });
        }
    }

#===============================================================
# doubled host names are suffixed with the eye record identifier

foreach my $host (@hosts) {
    if (($name_count{ lc($host->{host}) } // 0) > 1) {
        my $unique = $host->{host} . '_' . $host->{id};
        log_warning("Zabbix: the name " . $host->{host} . " is used by several eye records, $unique is used for " . $host->{key});
        $host->{host} = $unique;
        }
    }

log_info("Zabbix: " . scalar(@hosts) . " eye records with monitoring on, "
    . scalar(@disable_list) . " records with monitoring off");

#===============================================================
# hosts already known to zabbix, they are loaded in batches by their names

my %known_hosts;
my @check_names = map { $_->{host} } @hosts;
push(@check_names, map { $_->{host} } @disable_list);
@check_names = uniq(@check_names);

while (my @batch = splice(@check_names, 0, ZABBIX_BATCH)) {
    my $found = zabbix_get_hosts_by_names(@batch);
    foreach my $key (keys %$found) {
        $known_hosts{$key} = $found->{$key};
        }
    }

#hosts created by eye are also found by the eye tag, a single call is done for all of them
my %tagged_hosts = %{ zabbix_get_tagged_hosts($tag_eye) };

my $tagged_count = scalar(keys %tagged_hosts);
log_info("Zabbix: " . scalar(keys %known_hosts) . " hosts found by name, $tagged_count hosts created by eye");

#===============================================================
# zabbix does not search a host by the address of its interface, so all the interfaces
# of the farm are passed once by a light call, and the addresses of the records which
# neither the name nor the eye tag found are read by the detailed call. It is the way
# to see a device which was put into zabbix by hand or under the name of another record:
# such a host is updated, while creating it again zabbix would only refuse the address
# which is occupied allready

my %hosts_by_ip;

{
my @wanted;
my %seen;

foreach my $item (@hosts, @disable_list) {
    my $ip = zabbix_host_ip($item->{ip});
    next if ($ip eq '');
    next if ($known_hosts{ zabbix_host_key($item->{host}) }
        || $tagged_hosts{ zabbix_host_tag_name($item->{type}, $item->{id}) });
    next if ($seen{$ip});
    $seen{$ip} = 1;
    push(@wanted, $ip);
    }

my $found = zabbix_get_hosts_by_addresses(\@wanted);
foreach my $ip (keys %$found) {
    $hosts_by_ip{$ip} = $found->{$ip};
    }

log_info("Zabbix: " . scalar(@wanted) . " eye records are looked for by their address, "
    . scalar(keys %hosts_by_ip) . " hosts are found");
}

#===============================================================
# export

my %stat = (created => 0, updated => 0, unchanged => 0, disabled => 0, failed => 0);

# the zabbix hosts which the run has already bound to an eye record, the address of one
# record must not become the address of the host of another record

my %host_claimed;

foreach my $host (@hosts) {
    my $k = sync_host($host);
    $stat{$k}++;
}

# records that stopped being monitored are switched off in zabbix

foreach my $item (@disable_list) {
    my $eye_tag = zabbix_host_tag_name($item->{type}, $item->{id});
    my $zbx_host = $tagged_hosts{$eye_tag};
    if (!$zbx_host) {
        # a host created before the eye tag appeared is searched by its name
        $zbx_host = $known_hosts{ zabbix_host_key($item->{host}) };
        next if ($zbx_host && zabbix_host_tag_value($zbx_host, $tag_eye) ne '');
        }

    if (!$zbx_host) {
        # the address is the last sign of the host of a record which is not monitored
        # anymore: a host with the eye tag of another record, and a host which this run
        # has just updated, keep their monitoring - the address of a silent record
        # belongs to a live device more often than to the host which must be disabled
        my $ip = zabbix_host_ip($item->{ip});
        $zbx_host = $hosts_by_ip{$ip};
        if ($zbx_host && ($host_claimed{ $zbx_host->{hostid} }
            || zabbix_host_tag_value($zbx_host, $tag_eye) ne '')) {
            $zbx_host = undef;
            }
        }

    next if (!$zbx_host);

    if ($zbx_host->{status} eq 1) {
        log_verbose("Zabbix: host " . $zbx_host->{host} . " is already disabled");
        next;
        }

    if ($opt_dry) {
        log_info("Zabbix dry run: host " . $zbx_host->{host} . " must be disabled");
        next;
        }

    $stat{disabled}++ if (zabbix_disable_host($zbx_host->{hostid}, $zbx_host->{host}));
    }

log_info("Zabbix sync summary: created $stat{created}, updated $stat{updated}, disabled $stat{disabled}, unchanged $stat{unchanged}, failed $stat{failed}");

do_exit(0);

#===============================================================
# One eye record

sub sync_host {
my $host = shift;

my $templates = host_templates($host);
my $macros = host_macros($host);
my $groups = host_groups($host);
my $eye_tag = zabbix_host_tag_name($host->{type}, $host->{id});

# the host of the record: the eye tag first, because the tag survives a renaming in
# zabbix, then the technical name of the record, then the address of the interface

my $zbx_host = $tagged_hosts{$eye_tag};

if (!$zbx_host) {
    $zbx_host = $known_hosts{ zabbix_host_key($host->{host}) };
    }

if (!$zbx_host) {
    # a host which zabbix polls at the address of the record allready: it was put into
    # zabbix by hand, or it was created under the name of another record. Such a host
    # gets the tag of the record and is updated, while the creation of the second host
    # with the same address is refused by zabbix
    my $ip = zabbix_host_ip($host->{ip});
    $zbx_host = $hosts_by_ip{$ip};

    if ($zbx_host) {
        # the host of the address can belong to another eye record: it is known by the
        # tag of the host itself, and the run remembers the hosts it has bound allready.
        # two records of one address must not pull one host between themselves
        my $owner = $host_claimed{ $zbx_host->{hostid} } || zabbix_host_tag_value($zbx_host, $tag_eye);
        if ($owner && $owner ne $host->{key}) {
            log_warning("Zabbix: address $ip belongs to host " . $zbx_host->{host}
                . " of the eye record $owner, the record $host->{key} is left alone");
            return 'unchanged';
            }
        log_info("Zabbix: host " . $zbx_host->{host} . " is found by its address $ip for the eye record $host->{key}");
        }
    }

if (!$zbx_host) {
    return create_host($host, $templates, $macros, $groups, $eye_tag);
    }

$host_claimed{ $zbx_host->{hostid} } = $host->{key};
return update_host($host, $zbx_host, $templates, $macros, $groups, $eye_tag);
}

#===============================================================
# The host is created with the templates, the macros and the group of the model

sub create_host {
my ($host, $templates, $macros, $groups, $eye_tag) = @_;

my $tags = host_tags($host, $eye_tag);

log_info("Zabbix: host $host->{host} - " . (scalar(@$templates) ? scalar(@$templates) . ' template(s)' : 'no templates')
    . ', ' . (scalar(@$macros) ? scalar(@$macros) . ' macro(s)' : 'no macros')
    . ', ' . (scalar(@$groups) ? 'group(s) ' . join(', ', @$groups) : 'without group')
    . ', ' . (scalar(keys %$tags)) . ' tag(s)');

if ($opt_dry) {
    log_info("Zabbix dry run: host $host->{host} must be created");
    return 'unchanged';
    }

my $hostid = zabbix_create_host({
    host => $host->{host},
    description => $host->{description} // '',
    ip => $host->{ip},
    snmp => $host->{snmp},
    groups => $groups,
    templates => $templates,
    macros => $macros,
    tags => $tags,
    });

if (!$hostid) {
    log_error("Zabbix: cannot create host $host->{host}. "
        . ($zabbix_error =~ /group/i
            ? "Bind a zabbix host group to the organizational unit (options 74-76 must be set and the group must exist in zabbix)."
            : $zabbix_error));
    return 'failed';
    }

# the newly created host is remembered, the next records do not ask zabbix about it
my @tag_list = map { { tag => $_, value => $tags->{$_} } } sort keys %$tags;
my @group_list = map { { groupid => $_ } } @$groups;
my $new_interface = zabbix_host_interface($host);

$tagged_hosts{$eye_tag} = {
    hostid => $hostid,
    host => $host->{host},
    name => $host->{host},
    description => $host->{description},
    status => 0,
    groups => [@group_list],
    templates => [],
    macros => $macros,
    tags => [@tag_list],
    interfaces => ($new_interface ? [$new_interface] : []),
    };

$known_hosts{ zabbix_host_key($host->{host}) } = {
    hostid => $hostid,
    host => $host->{host},
    description => $host->{description},
    status => 0,
    groups => [@group_list],
    templates => [ map { { templateid => $_ } } @$templates ],
    macros => $macros,
    tags => [@tag_list],
    interfaces => ($new_interface ? [$new_interface] : []),
    };

# the address of the new host is kept too: the record of another device with the same
# address must not ask zabbix for the second host at this address

my $new_ip = zabbix_host_ip($host->{ip});
if ($new_ip ne '' && !$hosts_by_ip{$new_ip}) {
    $hosts_by_ip{$new_ip} = $known_hosts{ zabbix_host_key($host->{host}) };
    }

$host_claimed{$hostid} = $host->{key};

return 'created';
}

#===============================================================
# name, parent tag and templates of the existing host are checked

sub update_host {
my ($host, $zbx_host, $templates, $macros, $groups, $eye_tag) = @_;

my %update;
my $change = 0;

# eye owns only the hosts it created itself
#my $old_eyetag = zabbix_host_tag_value($zbx_host, $tag_eye);
#if ($old_eyetag eq '') {
#    log_warning("Zabbix: host $host->{host} exists in zabbix but was not created by eye, it is left untouched");
#    return 'unchanged';
#    }

if (zabbix_host_key($zbx_host->{host}) ne zabbix_host_key($host->{host})) {
    log_info("Zabbix: host " . $zbx_host->{host} . " must be renamed to $host->{host}");
    $update{host} = $host->{host};
    $change = 1;
    }

my $old = $zbx_host->{description} // '';
my $new = $host->{description}      // '';
if ($old ne $new) {
    log_info("Zabbix: host $host->{host} visible description changed from '$old' to '$new'");
    $update{description} = $new;
    $change = 1;
}

if ($groups && scalar(@$groups)) {
    my %current_groups;
    foreach my $g (@{ $zbx_host->{groups} || [] }) {
        $current_groups{ $g->{groupid} } = 1;
    }

    my @merged_groups = @{ $zbx_host->{groups} || [] };
    my @added_groups;

    foreach my $wanted_id (@$groups) {
        if (!$current_groups{$wanted_id}) {
            push @merged_groups, { groupid => $wanted_id };
            push @added_groups, $wanted_id;
        }
    }

    if (scalar(@added_groups)) {
        log_info("Zabbix: host $host->{host} is missing group(s), adding group ID(s): " . join(', ', @added_groups));
        $update{groups} = \@merged_groups;
        $change = 1;
    }
}

my $wanted_tags = host_tags($host, $eye_tag);
if (host_tags_changed($zbx_host, $wanted_tags)) {
    log_info("Zabbix: host $host->{host} gets the tags of the eye record");
    $update{tags} = merge_host_tags($zbx_host, $wanted_tags);
    $change = 1;
    }

# only missing templates are added, existing templates of the host are ignored
my ($merged, $added) = zabbix_host_merge_templates($zbx_host, $templates);
if (scalar(@$added)) {
    log_info("Zabbix: host $host->{host} gets " . scalar(@$added) . " new template(s)");
    $update{templates} = $merged;
    $change = 1;
    }

# macros of the eye network device are applied to the host. the zabbix api does not
# answer the value of a secret macro, and host.update replaces the whole macros
# list: a host which holds secret macros would lose them, so while the secrets are
# not synced the macros of such a host stay as they stand
if (macros_changed($zbx_host, $macros, \%macro_names)) {
    if ($opt_secrets) {
    host_warn_foreign_secrets($zbx_host);
    log_info("Zabbix: host $host->{host} gets the macros of the device");
    $update{macros} = zabbix_host_merge_macros($zbx_host, $macros, \%macro_names);
    $change = 1;
    }
    elsif (!host_has_hidden_macros($zbx_host)) {
    # the values of all the macros of the host are known to eye, the text macros
    # are refreshed; a secret macro which eye assigns is added by --sync-secrets
    my @text = grep { !macro_is_hidden($_->{type} // 0) } @$macros;
    log_info("Zabbix: host $host->{host} gets the macros of the device");
    $update{macros} = zabbix_host_merge_macros($zbx_host, \@text, \%macro_names);
    $change = 1;
    }
    else {
    log_info("Zabbix: host $host->{host} keeps its macros this run, use --sync-secrets to refresh them");
    }
    }

if ($zbx_host->{status} eq 1) {
    # the mark of the down parent: the host was switched off by the dependency
    # scheme of the zabbix-templates project, the scheme itself takes the tag
    # away when the parent is back, eye does not switch such a host on
    if (zabbix_host_has_tag($zbx_host, $tag_parent_down)) {
        log_info("Zabbix: host $host->{host} carries the $tag_parent_down tag of the down parent, monitoring stays switched off");
        }
    else {
        log_info("Zabbix: host $host->{host} monitoring is switched back on");
        $update{status} = 0;
        $change = 1;
        }
    }

# the host must be polled at the address of the record: the device moved to another
# address, or the host was found by its address and carries the parameters of another
# poll. host.update does not touch the interfaces, so they are corrected apart

my $wanted_interface = zabbix_host_interface($host);
my $move_interface = zabbix_host_interface_changed($zbx_host, $wanted_interface);
if ($move_interface) {
    # the reason of the change is written, the address of the device is not the only
    # sign of it: the snmp parameters of the interface follow the device too
    my $current = zabbix_host_interface_of_type($zbx_host, $wanted_interface->{type});
    my $reason;
    if (!$current) {
        $reason = 'has no ' . ($wanted_interface->{type} == 2 ? 'snmp' : 'agent') . ' interface';
        }
    elsif (zabbix_host_ip($current->{ip}) ne $wanted_interface->{ip}) {
        $reason = 'is polled at ' . (($current->{ip} // '') ne '' ? $current->{ip} : 'no address');
        }
    else {
        $reason = 'is polled by the parameters of the other snmp';
        }
    log_info("Zabbix: host $host->{host} $reason, the interface $wanted_interface->{ip} port "
        . ($wanted_interface->{port} // '') . ' is needed');
    }

if (!$change && !$move_interface) {
    log_verbose("Zabbix: host $host->{host} is up to date");
    return 'unchanged';
    }

if ($opt_dry) {
    log_info("Zabbix dry run: host $host->{host} must be updated"
        . ($move_interface ? ", the interface must move to $wanted_interface->{ip}" : ''));
    return 'unchanged';
    }

my $result = 'updated';

if ($change) {
    $update{logname} = $zbx_host->{host};
    $result = zabbix_update_host($zbx_host->{hostid}, \%update) ? 'updated' : 'failed';
    }

# the interfaces live outside of host.update, they are corrected by the requests of
# their own group: the address of the record wins, the interfaces of the other poll
# types of this host are not touched

if ($result eq 'updated' && $move_interface) {
    $result = zabbix_sync_host_interface($zbx_host, $wanted_interface) ? 'updated' : 'failed';
    }

if ($result eq 'updated') {
    $known_hosts{ zabbix_host_key($host->{host}) } = $zbx_host;
    }

return $result;
}

#===============================================================
# zabbix does not answer the value of a secret macro (type 1), and the value of
# a vault macro (type 16) never leaves the vault: such a macro can neither be
# compared nor re-sent by eye without damage

sub macro_is_hidden {
my $type = int(shift() // 0);
return ($type == 1 || $type == 16) ? 1 : '';
}

#===============================================================
# 1 when the host holds macros the values of which the zabbix api does not answer

sub host_has_hidden_macros {
my $zbx_host = shift // {};

foreach my $macro (@{ $zbx_host->{macros} || [] }) {
    return 1 if ($macro->{macro} && macro_is_hidden($macro->{type} // 0));
    }

return 0;
}

#===============================================================
# The full run replaces the whole macros list of the host, and the value of a
# secret macro of another integration is not known to eye: zabbix is warned in
# the log before such a macro is cleared

sub host_warn_foreign_secrets {
my $zbx_host = shift // {};

foreach my $macro (@{ $zbx_host->{macros} || [] }) {
    next if (!$macro->{macro});
    next if (!macro_is_hidden($macro->{type} // 0));
    next if ($macro_names{ uc($macro->{macro}) });
    log_warning("Zabbix: host $zbx_host->{host} holds the secret macro $macro->{macro} of another integration,"
        . " zabbix does not answer its value and this run clears it");
    last;
    }
}

#===============================================================
# Only the macros of the global macros list are compared with the macros of the
# host, the macros of the other integrations do not matter. A macro which eye does
# not assign anymore has to disappear from the host. The secret macros are not
# compared by the usual run: their values are not answered by the zabbix api, so
# the comparison would order an update every time

sub macros_changed {
my ($zbx_host, $wanted, $owned) = @_;

my %current;
foreach my $macro (@{ $zbx_host->{macros} || [] }) {
    next if (!$macro->{macro});
    next if ($owned && !exists $owned->{ uc($macro->{macro}) });
    next if (!$opt_secrets && macro_is_hidden($macro->{type} // 0));
    $current{ uc($macro->{macro}) } = $macro->{value} // '';
    }

my %wanted_index;
foreach my $macro (@$wanted) {
    next if (!$opt_secrets && macro_is_hidden($macro->{type} // 0));
    my $key = uc($macro->{macro});
    my $value = $macro->{value} // '';
    $wanted_index{$key} = $value;
    return 1 if (!exists $current{$key});
    return 1 if ($current{$key} ne $value);
    }

foreach my $key (sort keys %current) {
    return 1 if (!exists $wanted_index{$key});
    }

return 0;
}

#===============================================================
# Templates of the device model, each of them is searched in zabbix

sub host_templates {
my $host = shift;
my $model_id = $host->{model_id} // 0;
return [] if (!$model_id or !$model_templates{$model_id});

my @list;
foreach my $row (@{ $model_templates{$model_id} }) {
    my $template = template_find($row);
    if (!$template) {
        log_warning("Zabbix: template " . $row->{template_name} . " of the model "
            . model_name($model_id) . " is not found in zabbix, the template is skipped");
        next;
        }
    if ($template->{host} ne ($row->{template_name} // '') or $template->{id} ne ($row->{template_id} // '')) {
        # the template was renamed or recreated in zabbix, eye stores the actual name
        log_info("Zabbix: template of the model " . model_name($model_id) . ' changed: "'
            . ($row->{template_name} // '') . '" => "' . $template->{host} . '"');
        do_sql($dbh, "UPDATE zabbix_templates SET template_name=?, template_id=? WHERE id=?",
            $template->{host}, $template->{id}, $row->{id});
        $row->{template_name} = $template->{host};
        $row->{template_id} = $template->{id};
        }
    push(@list, $template->{id});
    }

return \@list;
}

#===============================================================
# The template is searched by the stored identifier, then by its name

sub template_find {
my $row = shift;

my $cache_key = 'tpl_' . ($row->{id} // $row->{template_id} // 'new');
return $template_cache{$cache_key} if (exists $template_cache{$cache_key});

my $template;
$template = zabbix_get_template_by_id($row->{template_id}) if ($row->{template_id});
$template = zabbix_get_template_by_name($row->{template_name}) if (!$template and $row->{template_name});

$template_cache{$cache_key} = $template;
return $template;
}

#===============================================================
# Macros assigned to the eye network device of the record

sub host_macros {
my $host = shift;
my $device_id = $host->{device_id} // 0;
return [] if (!$device_id or !$device_macros{$device_id});

my @list;
foreach my $row (@{ $device_macros{$device_id} }) {
    my $name = zabbix_macro_name($row->{macro_name});
    next if ($name eq '');
    # the value of a secret macro lies in the base ciphered and is opened only for the
    # export: zabbix keeps its own copy of the secret, eye keeps none in the plain text
    my $secret = zabbix_macro_is_secret($row->{macro_type} // 0);
    push(@list, {
        macro => $name,
        value => zabbix_macro_open($row->{macro_value} // '', $secret),
        type => $row->{macro_type} // 0,
        });
    }

return \@list;
}

#===============================================================
# Tags which eye maintains on the host: the tag of the record, the parent tag
# and the tags assigned to the eye network device of the record

sub host_tags {
my ($host, $eye_tag) = @_;

my %tags = (
    $tag_eye => $eye_tag,
    $tag_parent => $host->{parent} // '',
    );

foreach my $row (@{ $device_tags{ $host->{device_id} // 0 } || [] }) {
    my $name = $row->{tag_name};
    next if (!$name);
    next if (lc($name) eq $tag_eye or lc($name) eq $tag_parent);
    $tags{$name} = $row->{tag_value} // '';
    }

return \%tags;
}

#===============================================================
# Does the tag of the host belong to eye: the tag of the record, the parent tag
# or a name of the global list of the zabbix tags

sub is_eye_tag {
my $name = shift // '';
return 1 if (lc($name) eq $tag_eye or lc($name) eq $tag_parent);
return 1 if ($tag_names{ lc($name) });
return 0;
}

#===============================================================
# The wanted tags are compared with the eye tags of the host, the tags of the
# other integrations do not matter

sub host_tags_changed {
my ($zbx_host, $wanted) = @_;

my %wanted_index;
foreach my $name (keys %$wanted) {
    $wanted_index{ lc($name) } = $wanted->{$name};
    }

my %current_index;
foreach my $tag (@{ $zbx_host->{tags} || [] }) {
    next if (!$tag->{tag});
    next if (!is_eye_tag($tag->{tag}));
    $current_index{ lc($tag->{tag}) } = $tag->{value} // '';
    }

foreach my $key (sort keys %wanted_index) {
    return 1 if (!exists $current_index{$key});
    return 1 if ($current_index{$key} ne $wanted_index{$key});
    }

foreach my $key (sort keys %current_index) {
    return 1 if (!exists $wanted_index{$key});
    }

return 0;
}

#===============================================================
# zabbix replaces the whole list of tags, so the tags of the other integrations
# are kept and the eye tags which are not assigned anymore are removed

sub merge_host_tags {
my ($zbx_host, $wanted) = @_;

my %keep_index;
foreach my $name (keys %$wanted) {
    $keep_index{ lc($name) } = 1;
    }

my %tags;
foreach my $tag (@{ $zbx_host->{tags} || [] }) {
    next if (!$tag->{tag});
    next if (is_eye_tag($tag->{tag}));
    $tags{ $tag->{tag} } = $tag->{value} // '';
    }

foreach my $name (keys %$wanted) {
    $tags{$name} = $wanted->{$name};
    }

return \%tags;
}

#===============================================================
# Host groups of the organizational unit.
# Falls back to ZABBIX_DEFAULT_GROUP_ID if the OU has no group assigned.
# A group which is absent in zabbix is skipped, the host stays in its groups.

sub host_groups {
my $host = shift;

my $ou_id = $host->{ou_id} // 0;
my $ou_name = ($ou_id and $ou{$ou_id}) ? $ou{$ou_id}->{ou_name} : $ou_id;

my @group_ids = grep { $_ } @{ $ou_groups{$ou_id} || [] };

if (!scalar(@group_ids)) {
    log_info("Zabbix: ou '$ou_name' has no zabbix host group, using default group ID " . ZABBIX_DEFAULT_GROUP_ID);
    @group_ids = (ZABBIX_DEFAULT_GROUP_ID);
    }

my @groups;
foreach my $group_id (@group_ids) {
    my $group = zabbix_get_group_cached($group_id);
    if (!$group) {
        log_error("Zabbix: the host group $group_id of the ou '$ou_name' is not found in zabbix!");
        next;
        }
    push(@groups, $group->{groupid});
    }

return \@groups;
}

#===============================================================

sub zabbix_get_group_cached {
my $group_id = shift;
return if (!$group_id);
return $group_cache{$group_id} if (exists $group_cache{$group_id});
my $group = zabbix_get_group($group_id);
$group_cache{$group_id} = $group;
return $group;
}

#===============================================================
# The name of the zabbix host for the eye record

sub host_base_name {
my ($name, $fallback) = @_;
$name = translit(defined $name ? $name : '');
$name =~ s/^\s+|\s+$//g;
return $name if ($name);
return $fallback;
}

#===============================================================
# Visible name of the zabbix host

sub host_display_name {
my ($description, $fallback) = @_;
$description = translit(defined $description ? $description : '');
$description =~ s/^\s+|\s+$//g;
return $description if ($description);
return $fallback;
}


#===============================================================
# Macro name in the zabbix notation

sub zabbix_macro_name {
my $name = shift // '';
$name =~ s/^\s+|\s+$//g;
return '' if ($name eq '');
$name = uc($name);
$name =~ s/[^A-Z0-9_.\$\{\}]//g;
$name =~ s/^[\{\$]+//;
$name =~ s/[\}]+$//;
return '' if ($name eq '');
return '{$' . $name . '}';
}

#===============================================================

sub model_name {
my $model_id = shift;
return $models{$model_id}->{model_name} // $model_id;
}
