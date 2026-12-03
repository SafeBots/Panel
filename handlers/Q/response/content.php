<?php

/**
 * Q/response/content handler — dispatches to Panel/{action}/response/content.
 */

$action = Q_Request::uri()->action;
if (!$action) {
	$action = 'overview';
}

$handler = "Panel/$action/response/content";
Q::event($handler);
