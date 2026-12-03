<?php

/**
 * Panel_Store
 *
 * Manages the Safe Store: models and content volumes on this Safebox.
 * Models are stored on ZFS datasets and served via the Executor's model runners.
 * Content volumes are ZFS datasets mountable into org containers.
 */
class Panel_Store
{
	// ── Models ──────────────────────────────────────────────────

	/**
	 * Get the model catalog — models available for download from Safecloud,
	 * filtered to those compatible with this Safebox's hardware.
	 *
	 * @param array $options {compatible: true} to filter by hardware
	 * @return array Catalog entries
	 */
	static function catalog($options = array())
	{
		$qs = !empty($options['skipIncompatible']) ? '' : '?compatible=true';
		return Panel_SystemClient::get('/models/catalog' . $qs);
	}

	/**
	 * List models currently available on this Safebox.
	 *
	 * @return array Local models with name, size, hash, dataset, runners, attestation
	 */
	static function localModels()
	{
		return Panel_SystemClient::get('/models/local');
	}

	/**
	 * Start downloading a model from Safecloud.
	 * Allocates a ZFS dataset, pulls chunks (Merkle-verified), assembles the model.
	 *
	 * @param string $modelId Model identifier in the Safecloud catalog
	 * @return array Download job info including jobId for status polling
	 */
	static function downloadModel($modelId)
	{
		return Panel_SystemClient::post('/models/download', array(
			'modelId' => $modelId,
			'source' => 'safecloud'
		));
	}

	/**
	 * Check download progress.
	 *
	 * @param string $jobId Download job ID
	 * @return array Progress: {status, bytesDownloaded, bytesTotal, chunksVerified}
	 */
	static function downloadStatus($jobId)
	{
		return Panel_SystemClient::get('/models/download/' . urlencode($jobId) . '/status');
	}

	/**
	 * Remove a model from this Safebox.
	 * Deletes the ZFS dataset and unregisters from the model runner.
	 *
	 * @param string $modelId
	 * @return array Result
	 */
	static function removeModel($modelId)
	{
		return Panel_SystemClient::request('/models/local/' . urlencode($modelId), 'DELETE');
	}

	/**
	 * Assign a model to specific containers (make it available for inference).
	 *
	 * @param string $modelId
	 * @param array  $containerIds Container IDs that should have access
	 * @return array Result
	 */
	static function assignModel($modelId, $containerIds)
	{
		return Panel_SystemClient::post('/models/local/' . urlencode($modelId) . '/assign', array(
			'containers' => $containerIds
		));
	}

	/**
	 * Get the latest verification status for a model.
	 * Shows attestation quote timestamp and any transparency log entries.
	 *
	 * @param string $modelId
	 * @return array {attestation, lastVerified, misbehaviorProofs}
	 */
	static function verifyStatus($modelId)
	{
		return Panel_SystemClient::get('/models/local/' . urlencode($modelId) . '/verify');
	}

	// ── Volumes ────────────────────────────────────────────────

	/**
	 * List ZFS content volumes.
	 *
	 * @return array Volumes with name, quota, used, snapshots, mountPoints
	 */
	static function volumes()
	{
		return Panel_SystemClient::get('/volumes/list');
	}

	/**
	 * Create a new ZFS content volume.
	 *
	 * @param string $name  Volume name
	 * @param int    $quota Quota in bytes
	 * @return array Created volume info
	 */
	static function createVolume($name, $quota)
	{
		return Panel_SystemClient::post('/volumes/create', array(
			'name' => $name,
			'quota' => $quota
		));
	}

	/**
	 * Set quota on a volume.
	 *
	 * @param string $volumeId
	 * @param int    $quota New quota in bytes
	 * @return array Result
	 */
	static function setQuota($volumeId, $quota)
	{
		return Panel_SystemClient::request('/volumes/' . urlencode($volumeId) . '/quota', 'PUT', array(
			'quota' => $quota
		));
	}

	/**
	 * Take a snapshot of a volume.
	 *
	 * @param string $volumeId
	 * @return array Snapshot info
	 */
	static function snapshot($volumeId)
	{
		return Panel_SystemClient::post('/volumes/' . urlencode($volumeId) . '/snapshot');
	}

	/**
	 * List snapshots for a volume.
	 *
	 * @param string $volumeId
	 * @return array Snapshots
	 */
	static function snapshots($volumeId)
	{
		return Panel_SystemClient::get('/volumes/' . urlencode($volumeId) . '/snapshots');
	}

	/**
	 * Mount a volume into containers.
	 *
	 * @param string $volumeId
	 * @param array  $containerIds
	 * @return array Result
	 */
	static function assignVolume($volumeId, $containerIds)
	{
		return Panel_SystemClient::post('/volumes/' . urlencode($volumeId) . '/assign', array(
			'containers' => $containerIds
		));
	}
}
