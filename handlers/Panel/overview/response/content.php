<?php

/**
 * Panel/overview — Dashboard landing page.
 */

$health = Panel_Governance::health();
$pending = Panel_Signers::pending();
$protocols = array();
try {
	$protocols = Panel_Protocols::getAll();
} catch (Exception $e) {
	// Protocols may not be configured yet
}

Q_Response::setSlot('content', Q::view('Panel/content/overview.php', array(
	'health' => $health,
	'pending' => $pending,
	'protocols' => $protocols
)));
