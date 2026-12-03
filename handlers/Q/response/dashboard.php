<?php

/**
 * Q/response/dashboard handler for the Panel app.
 * Renders the standard Qbix dashboard with Q/tabs.
 * Desktop: vertical sidebar tabs. Mobile: compact hamburger.
 */
function Q_response_dashboard()
{
	$app = Q::app();
	$user = Users::loggedInUser(false, false);
	$text = Q_Text::get("Panel/content");
	$isMobile = Q_Request::isMobile();

	$tabs = array(
		'overview' => 'Overview'
	);

	if ($user) {
		$communityId = Users::communityId();
		$isOwner = Users::roles($communityId, 'Panel/owners', array(), $user->id);
		$isSigner = Users::roles($communityId, 'Panel/signers', array(), $user->id);
		$isDeveloper = Users::roles($communityId, 'Panel/developers', array(), $user->id);
		$isAuditor = Users::roles($communityId, 'Panel/auditors', array(), $user->id);

		if ($isOwner || $isSigner) {
			$tabs['signers'] = 'Signers';
		}
		if ($isOwner || $isSigner || $isDeveloper) {
			$tabs['credentials'] = 'Credentials';
		}
		if ($isOwner || $isDeveloper) {
			$tabs['protocols'] = 'Protocols';
		}
		if ($isOwner || $isSigner) {
			$tabs['allowlist'] = 'Allowlist';
		}
		if ($isOwner || $isDeveloper) {
			$tabs['containers'] = 'Containers';
			$tabs['store'] = 'Store';
			$tabs['safenet'] = 'Safenet';
		}
		if ($isOwner || $isDeveloper || $isAuditor) {
			$tabs['workflows'] = 'Workflows';
			$tabs['tools'] = 'Tools';
		}
		if ($isOwner || $isSigner || $isAuditor) {
			$tabs['log'] = 'Log';
		}
	}

	$urls = array();
	foreach ($tabs as $name => $title) {
		$urls[$name] = "Panel/$name";
	}

	return Q::view("Panel/dashboard.php", @compact(
		'user', 'tabs', 'urls', 'text', 'isMobile'
	));
}
