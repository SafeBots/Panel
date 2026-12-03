<?php

/**
 * Panel_Governance
 *
 * Governance transparency log and system health queries.
 * The log is append-only and Merkle-chained — every governance action
 * (proposals, signatures, rotations, revocations) is recorded.
 */
class Panel_Governance
{
	/**
	 * Query the governance transparency log.
	 *
	 * @param int $offset  Starting entry index
	 * @param int $limit   Maximum entries to return
	 * @return array Log entries with timestamps, actions, and signers
	 */
	static function log($offset = 0, $limit = 50)
	{
		return Panel_SystemClient::get(
			'/governance/log?offset=' . (int)$offset . '&limit=' . (int)$limit
		);
	}

	/**
	 * Get Executor health status.
	 *
	 * @return array Health data: containers running, keyd alive, signer alive
	 */
	static function health()
	{
		return Panel_SystemClient::get('/health');
	}

	/**
	 * Get the TPM attestation quote for this Executor.
	 *
	 * @return array Attestation quote with PCR values and image hash
	 */
	static function attestation()
	{
		return Panel_SystemClient::get('/attestation/quote');
	}

	// ── Unified governance pipeline ──────────────────────────────────────

	/**
	 * Create a governance proposal. The proposal enters pending state and
	 * requires M-of-N signatures (including the Software Signer's required
	 * co-signature) before execution.
	 *
	 * Requires: Panel/owners or Panel/signers role.
	 *
	 * @param string $type     Proposal type (allowlist_change, signer_change,
	 *                         image_blessing, succession, credential_rotate,
	 *                         trigger_resume, patch_deploy, monitoring_threshold_change,
	 *                         notification_config, log_retention_change,
	 *                         key_rotation, credential_rekey)
	 * @param array  $payload  Type-specific payload
	 * @return array Proposal record with id, type, payload, status, signatures
	 */
	static function propose($type, $payload)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers'));
		return Panel_SystemClient::post('/governance/propose', array(
			'type' => $type,
			'payload' => $payload,
			'proposedBy' => Users::loggedInUser(true)->id,
			'proposedAt' => date('c'),
		));
	}

	/**
	 * Add a signature to a pending proposal.
	 *
	 * Requires: Panel/owners or Panel/signers role.
	 *
	 * @param string $proposalId  The proposal to sign
	 * @param string $action      'approve' or 'reject'
	 * @param string $signature   The signer's cryptographic signature
	 * @return array Updated proposal with new signature count
	 */
	static function approve($proposalId, $action = 'approve', $signature = null)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers'));
		return Panel_SystemClient::post('/governance/approve', array(
			'proposalId' => $proposalId,
			'action' => $action,
			'signature' => $signature,
			'signedBy' => Users::loggedInUser(true)->id,
			'signedAt' => date('c'),
		));
	}

	/**
	 * Execute a proposal that has collected enough signatures.
	 * Called automatically when M signatures are collected, or manually
	 * by an owner.
	 *
	 * Requires: Panel/owners role.
	 *
	 * @param string $proposalId
	 * @return array Execution result
	 */
	static function execute($proposalId)
	{
		Panel_Authority::requireRole('Panel/owners');
		return Panel_SystemClient::post('/governance/execute', array(
			'proposalId' => $proposalId,
			'executedBy' => Users::loggedInUser(true)->id,
			'executedAt' => date('c'),
		));
	}

	/**
	 * List pending proposals awaiting signatures.
	 *
	 * Requires: Panel/owners, Panel/signers, or Panel/auditors role.
	 *
	 * @param string $type  Filter by proposal type (optional)
	 * @return array List of pending proposals
	 */
	static function pending($type = null)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		if ($type === 'patch_deploy') return Panel_SystemClient::get('/selfpatch/proposals');
		$params = array();
		if ($type) $params['type'] = $type;
		return Panel_SystemClient::get('/governance/pending?' . http_build_query($params));
	}

	/**
	 * Get a specific proposal by ID.
	 *
	 * @param string $proposalId
	 * @return array Proposal record
	 */
	static function proposal($proposalId)
	{
		Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/governance/proposal/' . urlencode($proposalId));
	}

    /** Approve a pending patch using the complete M-of-N OCP claim.
     * This records approval only; the deployment executor is not implemented.
     */
    static function approvePatch($proposalId, $ocpClaim)
    {
        Panel_Authority::requireRole(array('Panel/owners', 'Panel/signers'));
        if (!preg_match('/^[a-f0-9]{64}$/D', $proposalId) || !is_array($ocpClaim)) {
            throw new Q_Exception('Invalid patch proposal or claim');
        }
        return Panel_SystemClient::post('/selfpatch/proposals/approve', array(
            'proposalId' => $proposalId, 'ocpClaim' => $ocpClaim
        ));
    }
}
