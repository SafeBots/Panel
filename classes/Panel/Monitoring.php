<?php

/**
 * Panel_Monitoring
 *
 * Panel Monitoring tab — real-time view of Safebox security state.
 * Shows active triggers, baselines, heat maps, call-site maps,
 * incident history, and trigger-resume governance.
 *
 * All data comes from the Executor's System component via
 * Panel_SystemClient over the authenticated private link.
 */
class Panel_Monitoring
{
	// ── Active triggers ─────────────────────────────────────────────────

	/**
	 * Get all active (fired) triggers for the org.
	 *
	 * @return array Active triggers with fire time, type, severity, detail
	 */
	static function activeTriggers()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/queryproxy/stats');
	}

	/**
	 * Get detailed trigger history with pagination.
	 *
	 * @param int $offset
	 * @param int $limit
	 * @param string|null $type  Filter by trigger type
	 * @return array Trigger events
	 */
	static function triggerHistory($offset = 0, $limit = 50, $type = null)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		$params = array(
			'offset' => (int)$offset,
			'limit' => (int)$limit
		);
		if ($type) $params['type'] = $type;
		return Panel_SystemClient::get('/queryproxy/stats?' . http_build_query($params));
	}

	// ── Baselines ───────────────────────────────────────────────────────

	/**
	 * Get query proxy baseline stats (training status, baseline query shapes).
	 *
	 * @return array Baseline data
	 */
	static function queryBaseline()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/queryproxy/stats');
	}

	/**
	 * Get file proxy baseline stats.
	 *
	 * @return array File proxy baseline data
	 */
	static function fileBaseline()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/fileproxy/stats');
	}

	/**
	 * Get egress proxy baseline stats.
	 *
	 * @return array Egress proxy baseline data
	 */
	static function egressBaseline()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/egress/stats');
	}

	/**
	 * Get anomaly engine training status and threshold ranges.
	 *
	 * @return array Anomaly engine status (training mode, threshold ranges — not values)
	 */
	static function anomalyStatus()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		// Actual private thresholds are never exposed.
		return Panel_SystemClient::get('/queryproxy/anomaly-status');
	}

	// ── Heat maps ───────────────────────────────────────────────────────

	/**
	 * Get query heat map — which tables/row-ranges are being accessed.
	 *
	 * @param string $table  Table name to get heat map for
	 * @param string $period  Time period: 'hour', 'day', 'week'
	 * @return array Heat map data with row-range buckets and access counts
	 */
	static function queryHeatMap($table, $period = 'day')
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get(
			'/queryproxy/stats?heatmap=' . urlencode($table) . '&period=' . urlencode($period)
		);
	}

	/**
	 * Get file access heat map.
	 *
	 * @param string $period
	 * @return array File access patterns by directory
	 */
	static function fileHeatMap($period = 'day')
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/fileproxy/stats?heatmap=true&period=' . urlencode($period));
	}

	/**
	 * Get egress heat map — which domains are being called and how often.
	 *
	 * @param string $period
	 * @return array Egress patterns by domain
	 */
	static function egressHeatMap($period = 'day')
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/egress/stats?heatmap=true&period=' . urlencode($period));
	}

	// ── Call-site maps ──────────────────────────────────────────────────

	/**
	 * Get the current call-site map for the org's deployment.
	 *
	 * @return array Call-site map with index → { file, line, table, queryType }
	 */
	static function callSiteMap()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/queryproxy/stats');
	}

	/**
	 * Get call-site map diff between current and previous deployment.
	 *
	 * @return array Diff: added, removed, changed call sites
	 */
	static function callSiteMapDiff()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/queryproxy/stats?diff=true');
	}

	// ── Incidents ───────────────────────────────────────────────────────

	/**
	 * List incident history.
	 *
	 * @param int $offset
	 * @param int $limit
	 * @return array Incident records with status, verdict, timeline
	 */
	static function incidents($offset = 0, $limit = 20)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get(
			'/incident/list?offset=' . (int)$offset . '&limit=' . (int)$limit
		);
	}

	/**
	 * Get a specific incident's full record.
	 *
	 * @param string $incidentId
	 * @return array Full incident record with evidence, verdict, timeline
	 */
	static function incident($incidentId)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/incident/' . urlencode($incidentId));
	}

	// ── Sentinel ────────────────────────────────────────────────────────

	/**
	 * Get sentinel status — latest heartbeat, baseline status, alert history.
	 *
	 * @return array Sentinel state
	 */
	static function sentinelStatus()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/sentinel/status');
	}

	/**
	 * Get sentinel heartbeat history.
	 *
	 * @param int $count  Number of recent heartbeats
	 * @return array Heartbeat records
	 */
	static function sentinelHeartbeats($count = 60)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/sentinel/heartbeats?count=' . (int)$count);
	}

	// ── Inspector ───────────────────────────────────────────────────────

	/**
	 * Run an inspector check. Requires Panel/owners or Panel/signers role.
	 *
	 * @param string $checkName  One of the 10 pre-registered checks
	 * @return array Check result
	 */
	static function inspectorCheck($checkName)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers'));
		return Panel_SystemClient::post('/inspector/check', array(
			'checkId' => $checkName,
			'requestedBy' => Users::loggedInUser(true)->id,
			'requestedAt' => date('c'),
		));
	}

	/**
	 * List available inspector checks with their last-run status.
	 *
	 * @return array Check definitions and statuses
	 */
	static function inspectorChecks()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/inspector/checks');
	}

	// ── Trigger resume governance ────────────────────────────────────────

	/**
	 * Request resume of a suspended trigger. Creates a governance proposal.
	 * Requires Panel/owners role.
	 *
	 * @param string $triggerId  The trigger to resume
	 * @param string $reason     Justification for the resume
	 * @return array Proposal record
	 */
	static function requestTriggerResume($triggerId, $reason)
	{
		Panel_Authority::requireRole('Panel/owners');
		return Panel_Governance::propose('trigger_resume', array(
			'triggerId' => $triggerId,
			'reason' => $reason,
			'requestedBy' => Users::loggedInUser(true)->id,
		));
	}

	// ── Self-patching ───────────────────────────────────────────────────

	/**
	 * Get self-patching scan stats.
	 *
	 * @return array Scan statistics
	 */
	static function selfPatchStats()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/selfpatch/stats');
	}

	/**
	 * List self-patching scans for the org.
	 *
	 * @param string|null $orgId
	 * @return array Scan list
	 */
	static function selfPatchScans($orgId = null)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		$params = array();
		if ($orgId) $params['orgId'] = $orgId;
		return Panel_SystemClient::get('/selfpatch/scans?' . http_build_query($params));
	}

	/**
	 * Get a specific scan result.
	 *
	 * @param string $scanId
	 * @return array Scan result
	 */
	static function selfPatchScan($scanId)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/selfpatch/scan/' . urlencode($scanId));
	}

	/**
	 * Initiate a self-patching scan. Requires Panel/owners role.
	 *
	 * @param string $orgId
	 * @param array $options
	 * @return array Scan initiation result with scanId
	 */
	static function startSelfPatchScan($orgId, $options = array())
	{
		Panel_Authority::requireRole('Panel/owners');
		return Panel_SystemClient::post('/selfpatch/scan', array_merge(
			$options,
			array('orgId' => $orgId),
			array(
				'initiatedBy' => Users::loggedInUser(true)->id,
				'initiatedAt' => date('c'),
			)
		));
	}

	// ── Member data capture ─────────────────────────────────────────────

	/**
	 * Get member data capture stats for the org.
	 *
	 * @param string $orgId
	 * @return array Capture stats
	 */
	static function captureStats($orgId)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/capture/stats?orgId=' . urlencode($orgId));
	}

	/**
	 * Get ingress capture pipeline stats.
	 *
	 * @return array Pipeline stats (total, captured, skipped by reason)
	 */
	static function ingressStats()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/capture/ingress-stats');
	}

	// ── Unified dashboard data ──────────────────────────────────────────

	/**
	 * Get a unified monitoring dashboard snapshot.
	 * Aggregates key metrics from all subsystems.
	 *
	 * @return array Dashboard data
	 */
	static function dashboard()
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return array(
			'sentinel' => self::sentinelStatus(),
			'queryProxy' => self::queryBaseline(),
			'fileProxy' => self::fileBaseline(),
			'egressProxy' => self::egressBaseline(),
			'selfPatch' => self::selfPatchStats(),
		);
	}
}
