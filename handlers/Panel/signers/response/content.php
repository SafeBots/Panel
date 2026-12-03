<?php

/**
 * Panel/signers — M-of-N quorum management.
 */

$signers = Panel_Signers::getAll();
$pending = Panel_Signers::pending();

Q_Response::setSlot('content', Q::view('Panel/content/signers.php', array(
	'signers' => $signers,
	'pending' => $pending
)));
