<?php

/**
 * Panel_Workflows
 *
 * Read-only view into the Safebox plugin's workflow and workload streams.
 * The Panel doesn't create workflows — it monitors what's registered
 * and running in the org's Safebox plugin instance.
 */
class Panel_Workflows
{
	/**
	 * List registered workflows for this community.
	 * Reads Safebox/workflow streams from the shared database.
	 *
	 * @return array Workflows with name, title, status, approval status, step count
	 */
	static function getAll()
	{
		$communityId = Users::communityId();
		$asUserId = Users::loggedInUser() ? Users::loggedInUser()->id : 'Safebox';

		// Fetch the community's Safebox/workflow category stream and its relations
		list($relations, $streams) = Streams::related(
			$asUserId, $communityId, 'Safebox/workflows',
			true, // isCategory
			array('type' => 'Safebox/workflow', 'limit' => 200)
		);

		$results = array();
		foreach ($streams ?: array() as $stream) {
			$approved = $stream->getAttribute('Safebox/approved') === 'true';
			$results[] = array(
				'name' => $stream->name,
				'title' => $stream->title,
				'approved' => $approved,
				'stepCount' => (int) $stream->getAttribute('Safebox/stepCount', 0),
				'lastRunTime' => $stream->getAttribute('Safebox/lastRunTime'),
			);
		}
		return $results;
	}

	/**
	 * List active workloads (running workflow instances).
	 *
	 * @param array $options {limit, status}
	 * @return array Workloads with id, workflow, status, progress, requestingUserId
	 */
	static function activeWorkloads($options = array())
	{
		$communityId = Users::communityId();
		$asUserId = Users::loggedInUser() ? Users::loggedInUser()->id : 'Safebox';
		$limit = isset($options['limit']) ? (int)$options['limit'] : 50;

		$streams = Streams_Stream::select()
			->where(array(
				'publisherId' => $communityId,
				'type' => 'Safebox/workload'
			))
			->orderBy('insertedTime', false)
			->limit($limit)
			->fetchDbRows();

		$results = array();
		foreach ($streams as $stream) {
			$results[] = array(
				'name' => $stream->name,
				'title' => $stream->title,
				'status' => $stream->getAttribute('Safebox/status'),
				'workflowId' => $stream->getAttribute('Safebox/workflowId'),
				'requestingUserId' => $stream->getAttribute('Safebox/requestingUserId'),
				'insertedTime' => $stream->insertedTime,
			);
		}
		return $results;
	}

	/**
	 * Validate a workflow's step wiring.
	 * Delegates to Safebox_Workflow::validate() if the Safebox plugin is loaded.
	 *
	 * @param string $workflowId
	 * @return array Array of error strings (empty = valid)
	 */
	static function validate($workflowId)
	{
		if (!class_exists('Safebox_Workflow')) {
			return array('Safebox plugin not loaded');
		}
		return Safebox_Workflow::validate($workflowId);
	}
}
