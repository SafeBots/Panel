<h2>Containers</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Org Safebox Containers</h3>
	<p class="Panel_hint">Each container runs a Qbix PHP app on the webserver, serving one or more domains. Access the webserver's control panel at <code>/Q/panel</code> on any container's domain.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Name</th>
				<th>App</th>
				<th>Domains</th>
				<th>Status</th>
				<th>CPU / Mem</th>
				<th>Uptime</th>
				<th>Actions</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($containers)): ?>
			<tr><td colspan="7">No containers provisioned.</td></tr>
			<?php else: ?>
			<?php foreach ($containers as $c): ?>
			<tr>
				<td><?php echo Q_Html::text($c['name'] ?? '') ?></td>
				<td><code><?php echo Q_Html::text($c['app'] ?? '') ?></code></td>
				<td>
					<?php foreach (($c['domains'] ?? array()) as $d): ?>
						<span class="Panel_badge"><?php echo Q_Html::text($d) ?></span>
					<?php endforeach ?>
					<?php if (empty($c['domains'])): ?>
						<span class="Panel_muted">none</span>
					<?php endif ?>
				</td>
				<td>
					<span class="Panel_status Panel_status_<?php echo ($c['status'] ?? '') === 'running' ? 'ok' : 'error' ?>">
						<?php echo Q_Html::text($c['status'] ?? 'unknown') ?>
					</span>
				</td>
				<td><?php echo Q_Html::text(($c['cpu'] ?? '—') . ' / ' . ($c['memory'] ?? '—')) ?></td>
				<td><?php echo Q_Html::text($c['uptime'] ?? '—') ?></td>
				<td class="Panel_actions">
					<?php if (($c['status'] ?? '') === 'running'): ?>
					<form method="post" action="<?php echo Q_Uri::url('Panel/containers/stop') ?>" class="Panel_inline_form">
						<input type="hidden" name="containerId" value="<?php echo Q_Html::text($c['id'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small">Stop</button>
					</form>
					<form method="post" action="<?php echo Q_Uri::url('Panel/containers/restart') ?>" class="Panel_inline_form">
						<input type="hidden" name="containerId" value="<?php echo Q_Html::text($c['id'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small">Restart</button>
					</form>
					<?php else: ?>
					<form method="post" action="<?php echo Q_Uri::url('Panel/containers/start') ?>" class="Panel_inline_form">
						<input type="hidden" name="containerId" value="<?php echo Q_Html::text($c['id'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small Panel_btn_primary">Start</button>
					</form>
					<?php endif ?>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<div class="Panel_card">
	<h3>Create Container</h3>
	<form method="post" action="<?php echo Q_Uri::url('Panel/containers/create') ?>" class="Panel_form">
		<label>
			Container Name
			<input type="text" name="name" placeholder="e.g. safespace-prod" required>
		</label>
		<label>
			Qbix App
			<input type="text" name="app" placeholder="e.g. SafeSpace" required>
		</label>
		<label>
			Domains (comma-separated)
			<input type="text" name="domains" placeholder="e.g. space.example.com, app.example.com">
		</label>
		<label>
			Memory Limit (MB)
			<input type="number" name="memoryMB" value="512" min="128">
		</label>
		<button type="submit" class="Panel_btn Panel_btn_primary">Create Container</button>
	</form>
</div>
