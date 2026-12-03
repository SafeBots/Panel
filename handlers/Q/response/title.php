<?php

/**
 * Q/response/title handler — sets page title based on current action.
 */

$titles = array(
	'overview' => 'Overview',
	'signers' => 'Signers',
	'credentials' => 'Credentials',
	'protocols' => 'Protocols',
	'allowlist' => 'Allowlist',
	'safeboxes' => 'Safeboxes',
	'safenet' => 'Safenet',
	'log' => 'Log'
);

$action = Q_Request::uri()->action;
$title = isset($titles[$action]) ? $titles[$action] : 'Safebox Panel';

Q_Response::setSlot('title', $title);
