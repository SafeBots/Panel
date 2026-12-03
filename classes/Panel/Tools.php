<?php

/**
 * Panel_Tools
 *
 * Read-only view into the Safebox plugin's tool and capability streams.
 * Shows registered tools, their audit/approval status, and invocation history.
 */
class Panel_Tools
{
	/**
	 * List registered tools for this community.
	 *
	 * @return array Tools with name, title, codeHash, approved, signatureCount
	 */
	static function getAll()
	{
		$communityId = Users::communityId();
		$asUserId = Users::loggedInUser() ? Users::loggedInUser()->id : 'Safebox';

		list($relations, $streams) = Streams::related(
			$asUserId, $communityId, 'Safebox/tools',
			true,
			array('type' => 'Safebox/tool', 'limit' => 200)
		);

		$results = array();
		foreach ($streams ?: array() as $stream) {
			$results[] = array(
				'name' => $stream->name,
				'title' => $stream->title,
				'codeHash' => $stream->getAttribute('Safebox/sha256'),
				'approved' => $stream->getAttribute('Safebox/approved') === 'true',
				'approvals' => (int) $stream->getAttribute('Safebox/approvals', 0),
				'rejections' => (int) $stream->getAttribute('Safebox/rejections', 0),
			);
		}
		return $results;
	}

	/**
	 * List registered capabilities.
	 *
	 * @return array Capabilities with name, title, provider, approved
	 */
	static function capabilities()
	{
		$communityId = Users::communityId();
		$asUserId = Users::loggedInUser() ? Users::loggedInUser()->id : 'Safebox';

		list($relations, $streams) = Streams::related(
			$asUserId, $communityId, 'Safebox/capabilities',
			true,
			array('type' => 'Safebox/capability', 'limit' => 200)
		);

		$results = array();
		foreach ($streams ?: array() as $stream) {
			$results[] = array(
				'name' => $stream->name,
				'title' => $stream->title,
				'provider' => $stream->getAttribute('Safebox/provider'),
				'approved' => $stream->getAttribute('Safebox/approved') === 'true',
				'capabilityType' => $stream->getAttribute('Safebox/capabilityType'),
			);
		}
		return $results;
	}

	/**
	 * Recent tool invocations.
	 *
	 * @param int $limit
	 * @return array Invocations with tool, status, inputs, outputs, cost
	 */
	static function recentInvocations($limit = 50)
	{
		$communityId = Users::communityId();

		$streams = Streams_Stream::select()
			->where(array(
				'publisherId' => $communityId,
				'type' => 'Safebox/tool/invocation'
			))
			->orderBy('insertedTime', false)
			->limit($limit)
			->fetchDbRows();

		$results = array();
		foreach ($streams as $stream) {
			$results[] = array(
				'name' => $stream->name,
				'status' => $stream->getAttribute('Safebox/status'),
				'inputHash' => $stream->getAttribute('Safebox/inputHash'),
				'executionHash' => $stream->getAttribute('Safebox/executionHash'),
				'insertedTime' => $stream->insertedTime,
			);
		}
		return $results;
	}
}
