<?php

function Panel_workflows_response_content()
{
	$workflows = Panel_Workflows::getAll();
	$workloads = Panel_Workflows::activeWorkloads();

	return Q::view("Panel/content/workflows.php", @compact(
		'workflows', 'workloads'
	));
}
