<?php

/**
 * Panel_Signers
 *
 * Manages the M-of-N governance quorum for this organization.
 * All operations go through Panel_SystemClient to the System Component.
 */
class Panel_Signers
{
	/**
	 * Get all signers in this org's governance quorum.
	 *
	 * @return array List of signers with their roles, keys, and status
	 */
	static function getAll()
	{
		return Panel_SystemClient::get('/governance/signers');
	}

	/**
	 * Propose a governance change (add/remove signer, change threshold, etc.).
	 *
	 * @param string $action  The proposed action (e.g. "add_signer", "remove_signer", "set_threshold")
	 * @param array  $params  Action-specific parameters
	 * @return array Proposal details including proposalId
	 */
	static function propose($action, $params = array())
	{
		return Panel_SystemClient::post('/governance/propose', array(
			'type' => 'signers',
			'action' => $action,
			'params' => $params
		));
	}

	/**
	 * Submit an M-of-N signature for a pending governance proposal.
	 *
	 * @param string $proposalId  The proposal to sign
	 * @param string $signature   The signer's cryptographic signature
	 * @return array Result including current signature count and whether threshold is met
	 */
	static function sign($proposalId, $signature)
	{
		return Panel_SystemClient::post('/governance/sign', array(
			'proposalId' => $proposalId,
			'signature' => $signature
		));
	}

	/**
	 * List pending governance proposals awaiting signatures.
	 *
	 * @return array List of pending proposals
	 */
	static function pending()
	{
		return Panel_SystemClient::get('/governance/pending');
	}
}
