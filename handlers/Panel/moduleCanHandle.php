<?php

/**
 * Returns whether the Panel module can handle the given action.
 */

$knownActions = array(
	'overview', 'signers', 'credentials', 'protocols',
	'allowlist', 'safeboxes', 'safenet', 'log'
);

$action = Q_Request::uri()->action;
return in_array($action, $knownActions);
