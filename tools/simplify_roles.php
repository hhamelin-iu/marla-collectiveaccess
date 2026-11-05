<?php
/**
 * 2026-11-05: two roles, Administrator and User.
 *
 * Runs inside marla-ca-web:   php simplify_roles.php            (dry run)
 *                             php simplify_roles.php --apply
 * Idempotent: safe to run again.
 *
 *  admin   Administrator. Left exactly as it is.
 *  user    Everyone who works in the catalog (student workers and staff). Full access to every kind of
 *          record, donor details included: create, edit, delete, search, browse, batch edit, import,
 *          export, sets, personal displays and search forms, and maintenance such as rebuilding the
 *          search indices. The one thing it cannot do is change how
 *          CollectiveAccess itself is set up (see EXCLUDED below).
 *
 * "No access" is not a role: an account with no role cannot do anything.
 *
 * The old roles are renamed or removed: cataloguer becomes user; researcher, moderator, marla_admin and
 * marla_volunteer are deleted (only if no account holds them). Role groups follow: the "cataloguer" group
 * becomes "user", and the "admin" group carries only the admin role.
 */
define('__CA_APP_MODE__', 'CLI');
require_once(file_exists(__DIR__ . '/setup.php') ? __DIR__ . '/setup.php' : '/var/www/html/setup.php');

$apply = in_array('--apply', $argv, true);
$db = new Db();
echo $apply ? "APPLY\n" : "DRY RUN (add --apply to change anything)\n";
function say($m) { echo "  - $m\n"; }

// ---- What "User" cannot do: changing how the system is set up -----------------------------------
$raw = (new ca_user_roles())->getRoleActionList(false);
$universe = array_keys((new ca_user_roles())->getRoleActionList(true));

$excluded_groups = [
	'ca_lists',                           // lists and vocabularies (platform, condition, classification terms, ...)
	'service_api', 'graphql_api',         // programmatic access, including raw table truncation
	'pawtucket_content_management_pref',  // editing the public site's pages
];
$excluded = [
	// system administration
	'is_administrator', 'can_set_access_control', 'can_configure_user_interfaces', 'can_configure_metadata_elements',
	'can_configure_relationship_types', 'can_configure_bundle_mappings', 'can_configure_locales',
	'can_view_configuration_check', 'can_manage_system_search_forms', 'can_manage_system_bundle_displays',
	'can_administrate_sets', 'can_configure_data_dictionary', 'can_export_configuration',
	'can_manage_user_sorts', 'can_use_plugin_tools', 'can_view_system_statistics', 'can_view_non_local_system_statistics',
	'can_view_logs', 'can_view_search_log',
	// users, groups and the media uploader's admin
	'can_create_user_groups', 'is_media_uploader_administrator',
	// the public site's configuration, and the one setting that blocks a login
	'can_not_login', 'can_edit_theme_page_content', 'can_edit_theme_global_values',
	// plugin, dashboard and export settings that are configuration
	'can_export_iDigBio', 'can_edit_message', 'can_use_last_logins_widget', 'can_use_recent_registrations_widget',
];
foreach ($excluded_groups as $g) { foreach (array_keys($raw[$g]['actions'] ?? []) as $a) { $excluded[] = $a; } }
foreach ($universe as $a) { if (strpos($a, 'can_change_acl_') === 0) { $excluded[] = $a; } }	// per-record access control lists
$excluded = array_values(array_unique($excluded));
$user_actions = array_values(array_diff($universe, $excluded));
sort($user_actions);
echo count($universe), " permissions exist; User gets ", count($user_actions), ", and not ", count($universe) - count($user_actions), " (system setup).\n";

// ---- Roles ------------------------------------------------------------------------------------
echo "Roles:\n";
$name = 'User';
$desc = 'Everyone who works in the catalog. Full access to all records and their details (donors included): create, edit, '
	. 'delete, search, browse, batch edit, import, export and sets. Cannot change how CollectiveAccess is set up '
	. '(users, roles, lists, metadata elements, relationship types, screens, mappings, system displays and search forms, '
	. 'public site pages, access control).';

$role = ca_user_roles::find(['code' => 'user'], ['returnAs' => 'firstModelInstance']);
$from = null;
if (!$role) {
	$role = ca_user_roles::find(['code' => 'cataloguer'], ['returnAs' => 'firstModelInstance']);
	$from = 'cataloguer';
}
if (!$role) { echo "  ERROR: neither a 'user' nor a 'cataloguer' role exists\n"; exit(1); }
$have = $role->getRoleActions();
$gain = array_diff($user_actions, $have);
$lose = array_diff($have, $user_actions);
say(($from ? "cataloguer renamed to user" : "user role found") . "; permissions " . count($have) . " -> " . count($user_actions)
	. " (+" . count($gain) . " -" . count($lose) . ")");
if ($lose) { say('  dropped: ' . join(', ', $lose)); }
if ($apply) {
	$role->setMode(ACCESS_WRITE);
	$role->set(['code' => 'user', 'name' => $name, 'description' => $desc]);
	$role->setRoleActions($user_actions);
	$role->update();
	if ($role->numErrors()) { echo "  ERROR: " . join('; ', $role->getErrors()) . "\n"; exit(1); }
}
$user_role_id = (int)$role->getPrimaryKey();

foreach (['researcher', 'moderator', 'marla_admin', 'marla_volunteer'] as $code) {
	$r = ca_user_roles::find(['code' => $code], ['returnAs' => 'firstModelInstance']);
	if (!$r) { say("{$code}: already gone"); continue; }
	$rid = (int)$r->getPrimaryKey();
	$qr = $db->query("SELECT count(*) n FROM ca_users_x_roles WHERE role_id = ?", [$rid]);
	$qr->nextRow();
	if ((int)$qr->get('n') > 0) { say("{$code}: KEPT, {$qr->get('n')} account(s) hold it; move them to User first"); continue; }
	say("{$code}: removed (no accounts hold it)");
	if ($apply) {
		foreach (['ca_groups_x_roles', 'ca_editor_uis_x_roles', 'ca_editor_ui_screens_x_roles'] as $tbl) {
			$db->query("DELETE FROM {$tbl} WHERE role_id = ?", [$rid]);
		}
		$r->setMode(ACCESS_WRITE);
		$r->delete(true, ['hard' => true]);
		if ($r->numErrors()) { echo "    ERROR: " . join('; ', $r->getErrors()) . "\n"; exit(1); }
	}
}

// ---- Groups (they carry roles) ----------------------------------------------------------------
echo "Groups:\n";
$admin_role = ca_user_roles::find(['code' => 'admin'], ['returnAs' => 'firstId']);
$admin_group = ca_user_groups::find(['code' => 'admin'], ['returnAs' => 'firstModelInstance']);
if ($admin_group) {
	$gid = (int)$admin_group->getPrimaryKey();
	$qr = $db->query("SELECT count(*) n FROM ca_groups_x_roles WHERE group_id = ? AND role_id <> ?", [$gid, $admin_role]);
	$qr->nextRow();
	say($qr->get('n') > 0 ? "admin group: now carries only the admin role (dropping {$qr->get('n')} other link(s))" : "admin group: already only the admin role");
	if ($apply) { $db->query("DELETE FROM ca_groups_x_roles WHERE group_id = ? AND role_id <> ?", [$gid, $admin_role]); }
}
$grp = ca_user_groups::find(['code' => 'user'], ['returnAs' => 'firstModelInstance']) ?: ca_user_groups::find(['code' => 'cataloguer'], ['returnAs' => 'firstModelInstance']);
if ($grp) {
	say("group \"" . $grp->get('name') . "\" ({$grp->get('code')}) -> \"Users\" (user), carrying the User role");
	if ($apply) {
		$grp->setMode(ACCESS_WRITE);
		$grp->set(['code' => 'user', 'name' => 'Users', 'description' => 'Everyone who works in the catalog']);
		$grp->update();
		if ($grp->numErrors()) { echo "  ERROR: " . join('; ', $grp->getErrors()) . "\n"; exit(1); }
		$gid = (int)$grp->getPrimaryKey();
		$qr = $db->query("SELECT count(*) n FROM ca_groups_x_roles WHERE group_id = ? AND role_id = ?", [$gid, $user_role_id]);
		$qr->nextRow();
		if (!(int)$qr->get('n')) { $db->query("INSERT INTO ca_groups_x_roles (group_id, role_id) VALUES (?, ?)", [$gid, $user_role_id]); }
	}
}

if ($apply) { CompositeCache::flush(); }
echo "Done.\n";
