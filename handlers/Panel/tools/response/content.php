<?php

function Panel_tools_response_content()
{
	$tools = Panel_Tools::getAll();
	$capabilities = Panel_Tools::capabilities();
	$invocations = Panel_Tools::recentInvocations(20);

	return Q::view("Panel/content/tools.php", @compact(
		'tools', 'capabilities', 'invocations'
	));
}
