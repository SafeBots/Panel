<?php

/**
 * Panel_Protocols
 *
 * Manages Protocol definitions for this organization on the Executor.
 * Protocols are step-by-step workflows executed by the U language runtime
 * in per-org gVisor containers.
 */
class Panel_Protocols
{
	/**
	 * List registered Protocols for this org.
	 *
	 * @return array List of Protocols with names, capabilities, and status
	 */
	static function getAll()
	{
		return Panel_SystemClient::get('/protocols/list');
	}

	/**
	 * Register or update a Protocol definition (M-of-N governed).
	 *
	 * @param string $name          Protocol name (e.g. "chat", "email-notify")
	 * @param array  $definition    Protocol step definitions (U language source or reference)
	 * @param array  $capabilities  Declared capabilities (e.g. ["protocol:chat", "model:llm"])
	 * @return array Result confirmation including whether governance approval is needed
	 */
	static function register($name, $definition, $capabilities = array())
	{
		return Panel_SystemClient::post('/protocols/register', array(
			'name' => $name,
			'definition' => $definition,
			'capabilities' => $capabilities
		));
	}

	/**
	 * Get execution status for a running or completed Protocol.
	 *
	 * @param string $executionId  The execution ID returned by /protocols/execute
	 * @return array Status including steps completed, current step, result
	 */
	static function status($executionId)
	{
		return Panel_SystemClient::get('/protocols/status/' . urlencode($executionId));
	}
}
