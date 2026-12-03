<?php

/**
 * Panel_Logs
 *
 * Unified audit trail for the Panel Log tab. Aggregates logs from every
 * Safebox subsystem into a single queryable timeline with role-based
 * visibility and drill-down on high-volume entries.
 *
 * Log categories:
 *   - query     — SQL queries through the query proxy
 *   - egress    — outbound HTTP/API calls through the egress proxy
 *   - file      — file operations through the file proxy
 *   - governance — proposals, approvals, executions
 *   - credential — credential access, rotation, two-party split events
 *   - trigger   — trigger fires, suspensions, resumes
 *   - sentinel  — host integrity alerts and heartbeat anomalies
 *   - incident  — incident response events
 *   - selfpatch — self-patching scan events
 *   - capture   — member data capture events
 *   - authority — key ceremony, rotation, attestation events
 *   - container — container lifecycle events
 *
 * Role-based visibility:
 *   - Panel/owners:   all categories
 *   - Panel/signers:  all except credential detail (hashes only)
 *   - Panel/auditors: governance, trigger, sentinel, incident, authority
 *   - Panel/members:  capture (own data only)
 */
class Panel_Logs
{
	/**
	 * Category visibility by role.
	 */
	static $roleVisibility = array(
		'Panel/owners' => array(
			'query', 'egress', 'file', 'governance', 'credential',
			'trigger', 'sentinel', 'incident', 'selfpatch', 'capture',
			'authority', 'container'
		),
		'Panel/signers' => array(
			'query', 'egress', 'file', 'governance', 'credential',
			'trigger', 'sentinel', 'incident', 'selfpatch', 'capture',
			'authority', 'container'
		),
		'Panel/auditors' => array(
			'governance', 'trigger', 'sentinel', 'incident', 'authority'
		),
		'Panel/members' => array(
			'capture'
		),
	);

	/**
	 * Categories where signers see redacted detail (hashes instead of values).
	 */
	static $redactedForSigners = array('credential');

	// ── Unified log query ───────────────────────────────────────────────

	/**
	 * Query the unified audit trail.
	 *
	 * @param array $options
	 *   - category (string|array): filter by log category
	 *   - since (int): Unix timestamp — entries after this time
	 *   - until (int): Unix timestamp — entries before this time
	 *   - severity (string): filter by severity (info, warning, alert, critical)
	 *   - search (string): full-text search in log messages
	 *   - orgId (string): filter by org
	 *   - offset (int): pagination offset
	 *   - limit (int): max entries (default 50, max 500)
	 * @return array Log entries with timestamps, categories, messages, details
	 */
	static function query($options = array())
	{
		$role = self::getUserRole();
		$allowed = self::getAllowedCategories($role);
		if (empty($allowed)) {
			return array('entries' => array(), 'total' => 0, 'note' => 'no visible categories');
		}

		// If categories requested, intersect with allowed
		$categories = $allowed;
		if (!empty($options['category'])) {
			$requested = is_array($options['category']) ? $options['category'] : array($options['category']);
			$categories = array_values(array_intersect($requested, $allowed));
			if (empty($categories)) {
				return array('entries' => array(), 'total' => 0, 'note' => 'requested categories not visible');
			}
		}

		$params = array(
			'categories' => implode(',', $categories),
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		if (!empty($options['severity'])) $params['severity'] = $options['severity'];
		if (!empty($options['search'])) $params['search'] = $options['search'];
		if (!empty($options['orgId'])) $params['orgId'] = $options['orgId'];

		$result = Panel_SystemClient::get('/governance/log?' . http_build_query($params));
        // Backend must return categorized entries; never forward unclassified records.
        if (!isset($result['entries']) || !is_array($result['entries'])) throw new Q_Exception('Categorized log API not available');
        $result['entries'] = array_values(array_filter($result['entries'], function($entry) use ($categories) {
            return isset($entry['category']) && in_array($entry['category'], $categories, true);
        }));
        $result['total'] = count($result['entries']);

		// Redact credential details for signers
		if ($role === 'Panel/signers' && is_array($result) && !empty($result['entries'])) {
			$result['entries'] = array_map(function($entry) {
				if (isset($entry['category']) && in_array($entry['category'], Panel_Logs::$redactedForSigners)) {
					if (isset($entry['detail'])) {
						$entry['detail'] = self::redactCredentialDetail($entry['detail']);
					}
				}
				return $entry;
			}, $result['entries']);
		}

		// For members, filter capture entries to their own data
		if ($role === 'Panel/members' && is_array($result) && !empty($result['entries'])) {
			$userId = Users::loggedInUser(true)->id;
			$result['entries'] = array_values(array_filter($result['entries'], function($entry) use ($userId) {
				return isset($entry['userId']) && $entry['userId'] === $userId;
			}));
			$result['total'] = count($result['entries']);
		}

		return $result;
	}

	// ── Category-specific queries ───────────────────────────────────────

	/**
	 * Query log — high-volume SQL query audit entries.
	 * Supports drill-down: by table, by call-site index, by org.
	 *
	 * @param array $options  { table, callSiteIndex, orgId, since, until, offset, limit }
	 * @return array Query log entries
	 */
	static function queryLog($options = array())
	{
		self::requireCategoryAccess('query');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['table'])) $params['table'] = $options['table'];
		if (!empty($options['callSiteIndex'])) $params['callSiteIndex'] = $options['callSiteIndex'];
		if (!empty($options['orgId'])) $params['orgId'] = $options['orgId'];
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		return Panel_SystemClient::get('/queryproxy/stats?' . http_build_query($params));
	}

	/**
	 * Egress log — outbound HTTP/API call audit entries.
	 *
	 * @param array $options  { domain, orgId, since, until, offset, limit }
	 * @return array Egress log entries
	 */
	static function egressLog($options = array())
	{
		self::requireCategoryAccess('egress');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['domain'])) $params['domain'] = $options['domain'];
		if (!empty($options['orgId'])) $params['orgId'] = $options['orgId'];
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		return Panel_SystemClient::get('/egress/stats?' . http_build_query($params));
	}

	/**
	 * Governance log — proposals, approvals, executions.
	 *
	 * @param array $options  { type, since, until, offset, limit }
	 * @return array Governance log entries
	 */
	static function governanceLog($options = array())
	{
		self::requireCategoryAccess('governance');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['type'])) $params['type'] = $options['type'];
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		return Panel_SystemClient::get('/governance/log?' . http_build_query($params));
	}

	/**
	 * Credential log — credential access and rotation events.
	 *
	 * @param array $options  { orgId, since, until, offset, limit }
	 * @return array Credential log entries (redacted for non-owners)
	 */
	static function credentialLog($options = array())
	{
		self::requireCategoryAccess('credential');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['orgId'])) $params['orgId'] = $options['orgId'];
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		$result = Panel_SystemClient::get('/governance/log?' . http_build_query(
			array_merge($params, array('categories' => 'credential'))
		));

		$role = self::getUserRole();
		if ($role === 'Panel/signers' && is_array($result) && !empty($result['entries'])) {
			$result['entries'] = array_map(function($entry) {
				return self::redactCredentialDetail($entry);
			}, $result['entries']);
		}

		return $result;
	}

	/**
	 * Trigger log — trigger fires, suspensions, resumes.
	 *
	 * @param array $options  { triggerId, since, until, offset, limit }
	 * @return array Trigger log entries
	 */
	static function triggerLog($options = array())
	{
		self::requireCategoryAccess('trigger');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['triggerId'])) $params['triggerId'] = $options['triggerId'];
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		return Panel_SystemClient::get('/governance/log?' . http_build_query(
			array_merge($params, array('categories' => 'trigger'))
		));
	}

	/**
	 * Authority log — key ceremony, rotation, attestation events.
	 *
	 * @param array $options  { since, until, offset, limit }
	 * @return array Authority log entries
	 */
	static function authorityLog($options = array())
	{
		self::requireCategoryAccess('authority');
		$params = array(
			'offset' => isset($options['offset']) ? (int)$options['offset'] : 0,
			'limit' => min(isset($options['limit']) ? (int)$options['limit'] : 50, 500),
		);
		if (!empty($options['since'])) $params['since'] = (int)$options['since'];
		if (!empty($options['until'])) $params['until'] = (int)$options['until'];
		return Panel_SystemClient::get('/governance/log?' . http_build_query(
			array_merge($params, array('categories' => 'authority'))
		));
	}

	// ── Log export ──────────────────────────────────────────────────────

	/**
	 * Export log entries as JSON for a time range.
	 * Requires Panel/owners role.
	 *
	 * @param int $since
	 * @param int $until
	 * @param array|null $categories
	 * @return array Export data with entries and metadata
	 */
	static function export($since, $until, $categories = null)
	{
		Panel_Authority::requireRole('Panel/owners');
		$options = array(
			'since' => $since,
			'until' => $until,
			'limit' => 500,
		);
		if ($categories) $options['category'] = $categories;
		$result = self::query($options);
		return array(
			'exportedAt' => date('c'),
			'exportedBy' => Users::loggedInUser(true)->id,
			'since' => date('c', $since),
			'until' => date('c', $until),
			'entryCount' => count($result['entries']),
			'entries' => $result['entries'],
		);
	}

	// ── Summary and analytics ───────────────────────────────────────────

	/**
	 * Get log summary — counts by category and severity for a time period.
	 *
	 * @param int $since
	 * @param int $until
	 * @return array Summary with counts by category and severity
	 */
	static function summary($since = null, $until = null)
	{
		$role = self::getUserRole();
		$allowed = self::getAllowedCategories($role);

		if (!$allowed || $role === 'Panel/members') return array('entries' => array(), 'total' => 0);
		$params = array('summary' => 'true', 'categories' => implode(',', $allowed));
		if ($since) $params['since'] = (int)$since;
		if ($until) $params['until'] = (int)$until;
		return Panel_SystemClient::get('/governance/log?' . http_build_query($params));
	}

	// ── Helpers ──────────────────────────────────────────────────────────

	/**
	 * Get the current user's highest Panel role.
	 *
	 * @return string|null Role name
	 */
	protected static function getUserRole()
	{
		$roles = array('Panel/owners', 'Panel/signers', 'Panel/auditors', 'Panel/members');
		$user = Users::loggedInUser(true);
		foreach ($roles as $role) {
			try {
				Panel_Authority::requireRole($role);
				return $role;
			} catch (Exception $e) {
				continue;
			}
		}
		return null;
	}

	/**
	 * Get allowed categories for a role.
	 *
	 * @param string|null $role
	 * @return array Category names
	 */
	protected static function getAllowedCategories($role)
	{
		if (!$role || !isset(self::$roleVisibility[$role])) return array();
		return self::$roleVisibility[$role];
	}

	/**
	 * Check if the user has access to a specific category.
	 *
	 * @param string $category
	 * @throws Exception if no access
	 */
	protected static function requireCategoryAccess($category)
	{
		$role = self::getUserRole();
		$allowed = self::getAllowedCategories($role);
		if (!in_array($category, $allowed)) {
			throw new Exception("Access denied: role $role cannot view $category logs");
		}
	}

	/**
	 * Redact credential details — replace values with hashes.
	 *
	 * @param array $detail
	 * @return array Redacted detail
	 */
	protected static function redactCredentialDetail($detail)
	{
		if (!is_array($detail)) return $detail;
		$sensitiveKeys = array('credentialValue', 'apiKey', 'secret', 'token', 'password', 'orgShare', 'executorShare');
		foreach ($sensitiveKeys as $key) {
			if (isset($detail[$key])) {
				$detail[$key] = '[sha256:' . substr(hash('sha256', $detail[$key]), 0, 12) . '...]';
			}
		}
		return $detail;
	}
}
