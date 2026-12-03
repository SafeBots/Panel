<?php

/**
 * Panel/safenet — Safenet presence and capability advertising.
 */

$status = array();
try {
	$status = Panel_SystemClient::get('/safenet/status');
} catch (Exception $e) {
	$status = array('error' => $e->getMessage());
}

Q_Response::setSlot('content', Q::view('Panel/content/safenet.php', array(
	'status' => $status
)));
