<?php

function Panel_store_response_content()
{
	$models = Panel_Store::localModels();
	$volumes = Panel_Store::volumes();

	return Q::view("Panel/content/store.php", @compact(
		'models', 'volumes'
	));
}
