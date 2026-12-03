<?php

/**
 * Panel/protocols — Protocol definitions and execution history.
 */

$protocols = Panel_Protocols::getAll();

Q_Response::setSlot('content', Q::view('Panel/content/protocols.php', array(
	'protocols' => $protocols
)));
