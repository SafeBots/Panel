<?php

/**
 * Panel_Authority
 *
 * Manages attested authority keys — the root-of-trust keypairs generated
 * inside the TEE with cryptographic proof that no human held the private keys.
 *
 * Access: Panel/owners can run the ceremony (once). Panel/owners and
 * Panel/signers can sign claims. All operations go through Panel_SystemClient
 * to the System Component's /authority/* endpoints on the control socket.
 */
class Panel_Authority
{
	/**
	 * Run the key generation ceremony. Generates N Ed25519 keypairs inside
	 * the TEE, seals private keys to TPM, writes public keys + attestation.
	 * Refuses if keys already exist (use rotation instead).
	 *
	 * Requires: Panel/owners role.
	 *
	 * @param int $count Number of keys to generate (default 3, max 10)
	 * @return array Ceremony record (publicKeys, hash, PCRs, imageHash)
	 */
	static function ceremony($count = 3)
	{
		self::requireRole('Panel/owners');
		return Panel_SystemClient::post('/authority/ceremony', array(
			'count' => $count
		));
	}

	/**
	 * Sign an OCP claim with an authority key. The private key is unsealed
	 * from the TPM, used for one signature, and wiped from memory.
	 *
	 * Requires: Panel/owners or Panel/signers role.
	 *
	 * @param array  $claim    The OCP claim object to sign
	 * @param int    $keyIndex Which authority key to use (1-based)
	 * @return array Result with signature, publicKey, keyUri, payloadHash
	 */
	static function sign($claim, $keyIndex = 1)
	{
		self::requireRole(array('Panel/owners', 'Panel/signers'));
		return Panel_SystemClient::post('/authority/sign', array(
			'claim' => $claim,
			'keyIndex' => $keyIndex
		));
	}

	/**
	 * List authority public keys and their data:key/ URIs.
	 *
	 * Requires: Panel/owners, Panel/signers, or Panel/auditors role.
	 *
	 * @return array List of keys with index, publicKey, keyUri
	 */
	static function keys()
	{
		self::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/authority/keys');
	}

	/**
	 * Get the ceremony record (ceremony.json) — public keys, hash, PCRs,
	 * image hash, attestation path.
	 *
	 * Requires: Panel/owners, Panel/signers, or Panel/auditors role.
	 *
	 * @return array Ceremony metadata
	 */
	static function ceremonyRecord()
	{
		self::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/authority/ceremony');
	}

	/**
	 * Rotate authority keys. Generates new keypairs, signs a key_rotation OCP
	 * claim with the old key (proving continuity), seals new keys, archives old.
	 * The rotation claim uses OCP with crypto agility — same algorithms as PQClaim.
	 *
	 * Requires: Panel/owners role.
	 *
	 * @param array $options {
	 *   @type string $reason    Why rotation is happening (default: 'manual')
	 *   @type int    $graceDays Days old keys remain valid (default: 30)
	 *   @type string $algorithm OCP claim signature algorithm (default: 'ed25519')
	 * }
	 * @return array Rotation result with ceremony, rotation record, and message
	 */
	static function rotate($options = array())
	{
		self::requireRole('Panel/owners');
		return Panel_SystemClient::post('/authority/rotate', array(
			'reason' => Q::ifset($options, 'reason', 'manual'),
			'graceDays' => Q::ifset($options, 'graceDays', 30),
			'algorithm' => Q::ifset($options, 'algorithm', 'ed25519')
		));
	}

	/**
	 * List rotation history — all previous key rotations with timestamps,
	 * reasons, old/new key hashes, and grace periods.
	 *
	 * Requires: Panel/owners, Panel/signers, or Panel/auditors role.
	 *
	 * @return array List of rotation records
	 */
	static function rotations()
	{
		self::requireRole(array('Panel/owners', 'Panel/signers', 'Panel/auditors'));
		return Panel_SystemClient::get('/authority/rotations');
	}

	/**
	 * Check whether automatic rotation should trigger based on the offline
	 * threshold policy. Called by the System Component on boot.
	 *
	 * @param array $policy {
	 *   @type int  $offlineThresholdHours Hours offline before auto-rotate (0 = disabled)
	 *   @type int  $graceDays             Grace period for rotated keys
	 *   @type string $algorithm           Algorithm for rotation claim
	 * }
	 * @return array|null Rotation result if triggered, null if not needed
	 */
	static function checkAutoRotate($policy)
	{
		$threshold = Q::ifset($policy, 'offlineThresholdHours', 0);
		if (!$threshold) {
			return null; // auto-rotation disabled
		}

		// Read the ceremony record to check last activity
		try {
			$ceremony = Panel_SystemClient::get('/authority/ceremony');
		} catch (Exception $e) {
			return null; // no ceremony yet
		}

		if (empty($ceremony['data']['timestamp'])) {
			return null;
		}

		$lastCeremony = strtotime($ceremony['data']['timestamp']);
		$hoursSince = (time() - $lastCeremony) / 3600;

		if ($hoursSince < $threshold) {
			return null; // not past threshold
		}

		// Auto-rotate
		return self::rotate(array(
			'reason' => "auto_rotate:offline_{$threshold}h",
			'graceDays' => Q::ifset($policy, 'graceDays', 30),
			'algorithm' => Q::ifset($policy, 'algorithm', 'ed25519')
		));
	}

	/**
	 * Check that the logged-in user has one of the required roles.
	 *
	 * @param string|array $labels One label or array of labels (any must match)
	 * @throws Users_Exception_NotAuthorized
	 */
	public static function requireRole($labels)
	{
		$user = Users::loggedInUser(true);
		$communityId = Users::communityId();

		if (!is_array($labels)) {
			$labels = array($labels);
		}

		foreach ($labels as $label) {
			if (Users::roles($communityId, $label, array(), $user->id)) {
				return; // has at least one qualifying role
			}
		}

		throw new Users_Exception_NotAuthorized();
	}
}
