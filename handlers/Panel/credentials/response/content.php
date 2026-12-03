<?php

/**
 * Panel/credentials — API keys and bearer token management.
 */

$credentials = Panel_Credentials::getAll();

Q_Response::setSlot('content', Q::view('Panel/content/credentials.php', array(
	'credentials' => $credentials
)));
