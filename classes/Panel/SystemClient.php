<?php

/**
 * Panel_SystemClient
 *
 * The single class that communicates with the Executor's System Component
 * via the per-org Unix domain socket. Every Panel action that touches
 * governance, credentials, protocols, or allowlists goes through here.
 *
 * Authentication follows the Safebox HMAC-SHA-256 canonical envelope:
 *   canonical = "<timestamp>\n<nonce>\n<method>\n<path>\n<sha256(body)>"
 *   signature = HMAC-SHA-256(hmac_key, canonical)
 *
 * The HMAC key is read from /run/safebox/keys/system.hmac (bind-mounted
 * into this container, read-only, per-org derived via HKDF).
 */
class Panel_SystemClient
{
	/**
	 * @var string|null Cached HMAC key bytes
	 */
	protected static $hmacKey = null;

	/**
	 * @var string Path to the HMAC key file
	 */
	const HMAC_KEY_PATH = '/run/safebox/keys/system.hmac';

	/**
	 * @var int Clock window for timestamp validation (seconds)
	 */
	const CLOCK_WINDOW = 300;

	/**
	 * Send an HMAC-authenticated JSON request to the System Component.
	 *
	 * @param string $path    API path (e.g. "/governance/pending")
	 * @param string $method  HTTP method (GET, POST, DELETE)
	 * @param array  $params  Request body (ignored for GET)
	 * @return array Decoded JSON response
	 * @throws Q_Exception on socket or protocol errors
	 */
	static function request($path, $method = 'GET', $params = array())
	{
		$socketPath = self::socketPath();
		$hmacKey = self::hmacKey();

		$method = strtoupper($method);
		$body = ($method === 'GET') ? '' : json_encode($params, JSON_THROW_ON_ERROR);
        if (!preg_match('#^/[^\r\n ]*$#D', $path)) throw new Q_Exception('Invalid system request path');
		$bodyHash = hash('sha256', $body);
		$timestamp = (string)time();
		$nonce = bin2hex(random_bytes(16));

		// Canonical envelope
		$canonical = implode("\n", array(
			$timestamp, $nonce, $method, $path, $bodyHash
		));
		$signature = hash_hmac('sha256', $canonical, $hmacKey);

		// Build HTTP request over Unix socket
		$headers = array(
			"Host: safebox-system",
			"Authorization: SafeboxHMAC v1",
			"Connection: close",
			"Content-Type: application/json",
			"X-Safebox-Signature: $signature",
			"X-Safebox-Timestamp: $timestamp",
			"X-Safebox-Nonce: $nonce"
		);

		if ($method !== 'GET') {
			$headers[] = "Content-Length: " . strlen($body);
		}

		$headerBlock = implode("\r\n", $headers);
		$request = "$method $path HTTP/1.1\r\n$headerBlock\r\n\r\n";
		if ($method !== 'GET') {
			$request .= $body;
		}

		// Connect to Unix socket
		$errno = 0;
		$errstr = '';
		$socket = @stream_socket_client(
			"unix://$socketPath",
			$errno, $errstr, 10
		);
		if (!$socket) {
			throw new Q_Exception(
				"System Component unreachable: $errstr ($errno) at $socketPath"
			);
		}

		stream_set_timeout($socket, 30);
		$offset = 0;
        while ($offset < strlen($request)) {
            $written = fwrite($socket, substr($request, $offset));
            if (!$written) { fclose($socket); throw new Q_Exception('System socket write failed'); }
            $offset += $written;
        }

		// Read response
		$response = '';
		while (!feof($socket)) {
			$chunk = fread($socket, 8192);
			if ($chunk === false || $chunk === '') {
				break;
			}
			$response .= $chunk;
            if (strlen($response) > 8 * 1024 * 1024) { fclose($socket); throw new Q_Exception('System response too large'); }
		}
		$meta = stream_get_meta_data($socket);
		fclose($socket);
        if ($meta['timed_out']) throw new Q_Exception('System response timed out');

		// Parse HTTP response: split headers from body
		$parts = explode("\r\n\r\n", $response, 2);
		$responseBody = isset($parts[1]) ? $parts[1] : '';

		// Handle chunked transfer encoding
		if (stripos($parts[0], 'Transfer-Encoding: chunked') !== false) {
			$responseBody = self::decodeChunked($responseBody);
		}

		if (!preg_match('#^HTTP/1\.[01] ([0-9]{3}) #', $parts[0], $matches)) throw new Q_Exception('Invalid system HTTP response');
        $httpStatus = (int)$matches[1];
        $decoded = json_decode($responseBody, true);
		if ($decoded === null && strlen($responseBody) > 0) {
			throw new Q_Exception(
				"System Component returned invalid JSON: " . substr($responseBody, 0, 200)
			);
		}

		// Check for error responses
		if (!is_array($decoded) || $httpStatus < 200 || $httpStatus >= 300 || (isset($decoded['ok']) && $decoded['ok'] === false) || (isset($decoded['status']) && $decoded['status'] === 'error')) {
			$code = isset($decoded['code']) ? $decoded['code'] : 'UNKNOWN';
			$message = isset($decoded['message']) ? $decoded['message'] : 'Unknown error';
			throw new Q_Exception("System Component error [$code]: $message");
		}

		return $decoded ?: array();
	}

	/**
	 * Shorthand for GET requests.
	 *
	 * @param string $path API path
	 * @return array Decoded JSON response
	 */
	static function get($path)
	{
		return self::request($path, 'GET');
	}

	/**
	 * Shorthand for POST requests.
	 *
	 * @param string $path   API path
	 * @param array  $params Request body
	 * @return array Decoded JSON response
	 */
	static function post($path, $params = array())
	{
		return self::request($path, 'POST', $params);
	}

	/**
	 * Get the Unix socket path for this org's System Component connection.
	 *
	 * @return string Absolute path to the socket file
	 * @throws Q_Exception if not configured
	 */
	protected static function socketPath()
	{
		$template = Q_Config::get('Panel', 'systemSocket', null);
		if (!$template) {
			throw new Q_Exception("Panel systemSocket not configured in local/app.json");
		}
		$orgId = Q_Config::get('Panel', 'orgId', null);
		if (!$orgId) {
			throw new Q_Exception("Panel orgId not configured in local/app.json");
		}
		return str_replace('{{orgId}}', $orgId, $template);
	}

	/**
	 * Load the HMAC key from the bind-mounted key file.
	 *
	 * @return string Raw key bytes
	 * @throws Q_Exception if key file is unreadable
	 */
	protected static function hmacKey()
	{
		if (self::$hmacKey !== null) {
			return self::$hmacKey;
		}
		$path = self::HMAC_KEY_PATH;
		if (!is_readable($path)) {
			throw new Q_Exception(
				"HMAC key not readable at $path — is the socket key bind-mounted?"
			);
		}
		self::$hmacKey = file_get_contents($path);
		if (self::$hmacKey === false || strlen(self::$hmacKey) !== 32) {
			throw new Q_Exception("HMAC key at $path is too short (need exactly 32 raw bytes)");
		}
		return self::$hmacKey;
	}

	/**
	 * Decode HTTP chunked transfer encoding.
	 *
	 * @param string $data Raw chunked body
	 * @return string Decoded body
	 */
	protected static function decodeChunked($data)
	{
		$decoded = '';
		while (strlen($data) > 0) {
			$nl = strpos($data, "\r\n");
			if ($nl === false) {
				break;
			}
			$size = hexdec(substr($data, 0, $nl));
			if ($size === 0) {
				break;
			}
			$decoded .= substr($data, $nl + 2, $size);
			$data = substr($data, $nl + 2 + $size + 2);
		}
		return $decoded;
	}
}
