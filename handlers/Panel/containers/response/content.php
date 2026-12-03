<?php

function Panel_containers_response_content()
{
	$containers = Panel_Containers::getAll();

	return Q::view("Panel/content/containers.php", @compact(
		'containers'
	));
}
