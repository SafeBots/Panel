<?php

/**
 * Panel_Containers
 *
 * Manages org Safebox containers — gVisor instances running Qbix PHP apps
 * on the webserver. Each container serves one or more domains.
 */
class Panel_Containers
{
	/**
	 * List all containers in this org's Safebox.
	 *
	 * @return array Containers with id, name, status, domains, resources, uptime
	 */
	static function getAll()
	{
		return Panel_SystemClient::get('/provision/instances');
	}

	/**
	 * Get details for a single container.
	 *
	 * @param string $containerId
	 * @return array Container details
	 */
	static function get($containerId)
	{
		return Panel_SystemClient::get('/provision/' . urlencode($containerId));
	}

	/**
	 * Create a new container.
	 *
	 * @param string $name      Human-readable container name
	 * @param string $app       Qbix app name (document root)
	 * @param array  $domains   Domains to serve
	 * @param array  $resources Resource limits {cpu, memory, disk}
	 * @return array Created container info
	 */
	static function create($name, $app, $domains = array(), $resources = array())
	{
		return Panel_SystemClient::post('/provision/create', array(
			'name' => $name,
			'app' => $app,
			'domains' => $domains,
			'resources' => $resources
		));
	}

	/**
	 * Start a stopped container.
	 *
	 * @param string $containerId
	 * @return array Result
	 */
	static function start($containerId)
	{
		return Panel_SystemClient::post('/provision/' . urlencode($containerId) . '/start');
	}

	/**
	 * Stop a running container.
	 *
	 * @param string $containerId
	 * @return array Result
	 */
	static function stop($containerId)
	{
		return Panel_SystemClient::post('/provision/' . urlencode($containerId) . '/stop');
	}

	/**
	 * Restart a container.
	 *
	 * @param string $containerId
	 * @return array Result
	 */
	static function restart($containerId)
	{
		return Panel_SystemClient::post('/provision/' . urlencode($containerId) . '/restart');
	}

	/**
	 * Get container logs.
	 *
	 * @param string $containerId
	 * @param int    $tail  Number of log lines
	 * @return array Log lines
	 */
	static function logs($containerId, $tail = 100)
	{
		return Panel_SystemClient::get('/provision/' . urlencode($containerId) . '/logs?tail=' . (int)$tail);
	}

	/**
	 * Update resource limits for a container.
	 *
	 * @param string $containerId
	 * @param array  $resources {cpu, memory, disk}
	 * @return array Result
	 */
	static function setResources($containerId, $resources)
	{
		return Panel_SystemClient::request('/provision/' . urlencode($containerId) . '/resources', 'PUT', $resources);
	}

	/**
	 * Update domain mappings for a container.
	 *
	 * @param string $containerId
	 * @param array  $domains List of domain strings
	 * @return array Result
	 */
	static function setDomains($containerId, $domains)
	{
		return Panel_SystemClient::request('/provision/' . urlencode($containerId) . '/domains', 'PUT', array(
			'domains' => $domains
		));
	}
}
