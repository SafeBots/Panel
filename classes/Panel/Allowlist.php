<?php

/**
 * Panel_Allowlist
 *
 * Manages the egress domain allowlist on the Executor.
 * Changes to the allowlist require M-of-N governance with the
 * Software Signer as required co-signer. No bare IPs are permitted.
 */
class Panel_Allowlist
{
	/**
	 * Get the current egress domain allowlist.
	 *
	 * @return array List of allowed domains with metadata
	 */
	static function getAll()
	{
		return Panel_SystemClient::get('/allowlist/domains');
	}

	/**
	 * Propose an allowlist change (add or remove a domain).
	 * The proposal enters the M-of-N governance flow.
	 *
	 * @param string $action  "add" or "remove"
	 * @param string $domain  The domain to add or remove (no bare IPs)
	 * @return array Proposal details including proposalId
	 */
	static function propose($action, $domain)
	{
		return Panel_SystemClient::post('/governance/propose', array(
			'type' => 'allowlist',
			'action' => $action,
			'domain' => $domain
		));
	}
}
