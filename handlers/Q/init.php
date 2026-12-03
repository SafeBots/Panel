<?php

/**
 * Q/init handler for the Panel app.
 * Requires login and checks role-based access per tab.
 */

$user = Users::requireLogin();

$action = Q_Request::uri()->action;

// Tabs that require specific roles
$roleAccess = array(
	'overview' => array('Panel/owners', 'Panel/signers', 'Panel/developers', 'Panel/auditors'),
	'signers' => array('Panel/owners', 'Panel/signers'),
	'credentials' => array('Panel/owners', 'Panel/signers', 'Panel/developers'),
	'protocols' => array('Panel/owners', 'Panel/developers'),
	'allowlist' => array('Panel/owners', 'Panel/signers'),
	'containers' => array('Panel/owners', 'Panel/developers'),
	'store' => array('Panel/owners', 'Panel/developers'),
	'safenet' => array('Panel/owners', 'Panel/developers'),
	'workflows' => array('Panel/owners', 'Panel/developers', 'Panel/auditors'),
	'tools' => array('Panel/owners', 'Panel/developers', 'Panel/auditors'),
	'log' => array('Panel/owners', 'Panel/signers', 'Panel/auditors')
);

if (isset($roleAccess[$action])) {
	$allowed = false;
	$communityId = Users::communityId();
	foreach ($roleAccess[$action] as $label) {
		if (Users::roles($communityId, $label, array(), $user->id)) {
			$allowed = true;
			break;
		}
	}
	if (!$allowed) {
		throw new Users_Exception_NotAuthorized();
	}
}
