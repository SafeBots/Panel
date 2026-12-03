<?php

/**
 * Panel/log — Governance transparency log.
 */

$offset = (int)Q_Request::special('offset', 0);
$limit = (int)Q_Request::special('limit', 50);

$result = Panel_Governance::log($offset, $limit);
$entries = isset($result['entries']) ? $result['entries'] : array();
$total = isset($result['total']) ? (int)$result['total'] : 0;

Q_Response::setSlot('content', Q::view('Panel/content/log.php', array(
	'entries' => $entries,
	'offset' => $offset,
	'limit' => $limit,
	'total' => $total
)));
