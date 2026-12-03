<?php

/**
 * Panel_Credentials
 *
 * Manages encrypted credentials and bearer token mappings on the Executor.
 * Real credentials are stored encrypted on the host; this class never sees
 * plaintext credentials after they leave the store() call.
 */
class Panel_Credentials
{
	/**
	 * List stored credential names and their bearer token mappings (not values).
	 *
	 * @return array List of credentials with names, services, and bearer policies
	 */
	static function getAll()
	{
		return Panel_SystemClient::get('/credentials/list');
	}

	/**
	 * Store a new encrypted credential on the Executor.
	 * The plaintext arrives over the HMAC-authenticated socket, is encrypted
	 * with the org's HKDF-derived key, and stored as an .enc file.
	 * The plaintext is cleared from System Component memory immediately after.
	 *
	 * @param string $name     Logical credential name (e.g. "telegram-bot", "stripe")
	 * @param string $value    The plaintext credential value (API key, token, secret)
	 * @param string $service  Service identifier (e.g. "telegram", "stripe", "aws-ec2")
	 * @return array Result confirmation
	 */
	static function store($name, $value, $service)
	{
		return Panel_SystemClient::post('/credentials/store', array(
			'name' => $name,
			'value' => $value,
			'service' => $service
		));
	}

	/**
	 * Register a bearer token mapped to a stored credential, with a Capability policy.
	 * The bearer token is what goes in app.json on the inner Safebox.
	 * The Executor's auth-rewriting proxy swaps it for the real credential at call time.
	 *
	 * @param string $credentialName  Name of the stored credential to map
	 * @param array  $policy          Capability policy: allowed actions, rate limits, value limits
	 * @return array Result including the generated bearer token
	 */
	static function registerBearer($credentialName, $policy = array())
	{
		return Panel_SystemClient::post('/credentials/register-bearer', array(
			'credentialName' => $credentialName,
			'policy' => $policy
		));
	}

	/**
	 * Inject a bearer token directly into a container's app.json.
	 * The app never sees the real credential or even has to copy-paste the bearer token.
	 *
	 * @param string $credentialName  Name of the stored credential
	 * @param string $containerId     Target container ID
	 * @param string $configPath      Dot-separated config path in app.json (e.g. "Telegram/bot/token")
	 * @return array Result including confirmation and audit log entry
	 */
	static function inject($credentialName, $containerId, $configPath)
	{
		return Panel_SystemClient::post('/credentials/inject', array(
			'credentialName' => $credentialName,
			'containerId' => $containerId,
			'configPath' => $configPath
		));
	}

	/**
	 * Reveal a bearer token for copy-paste (for apps running outside the Safebox).
	 * The token is shown once and the reveal event is logged with the requesting
	 * user's identity and IP address.
	 *
	 * @param string $credentialName Name of the stored credential
	 * @return array Result including bearerToken (one-time view)
	 */
	static function reveal($credentialName)
	{
		return Panel_SystemClient::post('/credentials/reveal', array(
			'credentialName' => $credentialName
		));
	}

	/**
	 * Get the delivery log for a credential — who received the bearer token and how.
	 *
	 * @param string $name Credential name
	 * @return array Log entries with {method, userId, containerId, configPath, timestamp}
	 */
	static function deliveryLog($name)
	{
		return Panel_SystemClient::get('/credentials/' . urlencode($name) . '/delivery-log');
	}

	/**
	 * Delete a stored credential and its bearer mapping.
	 *
	 * @param string $name Logical credential name
	 * @return array Result confirmation
	 */
	static function remove($name)
	{
		return Panel_SystemClient::request('/credentials/remove', 'DELETE', array(
			'name' => $name
		));
	}
}
