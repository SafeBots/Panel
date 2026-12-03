<?php

/**
 * Panel/allowlist — Egress domain allowlist management.
 */

$domains = Panel_Allowlist::getAll();
$allPending = Panel_Signers::pending();
$pending = array_filter($allPending, function ($p) {
	return isset($p['type']) && $p['type'] === 'allowlist';
});

Q_Response::setSlot('content', Q::view('Panel/content/allowlist.php', array(
	'domains' => $domains,
	'pending' => array_values($pending)
)));
