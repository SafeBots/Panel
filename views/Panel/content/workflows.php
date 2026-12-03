<h2>Workflows</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Registered Workflows</h3>
	<p class="Panel_hint">Safebox plugin workflows registered for this community. Create and edit workflows in the Safe Space app; this view is read-only.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Workflow</th>
				<th>Steps</th>
				<th>Approved</th>
				<th>Last Run</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($workflows)): ?>
			<tr><td colspan="4">No workflows registered.</td></tr>
			<?php else: ?>
			<?php foreach ($workflows as $w): ?>
			<tr>
				<td><?php echo Q_Html::text($w['title'] ?? $w['name'] ?? '') ?></td>
				<td><?php echo (int)($w['stepCount'] ?? 0) ?></td>
				<td>
					<span class="Panel_status Panel_status_<?php echo ($w['approved'] ?? false) ? 'ok' : 'warning' ?>">
						<?php echo ($w['approved'] ?? false) ? 'Approved' : 'Pending' ?>
					</span>
				</td>
				<td><?php echo Q_Html::text($w['lastRunTime'] ?? '—') ?></td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<div class="Panel_card Panel_card_wide">
	<h3>Active Workloads</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Workload</th>
				<th>Workflow</th>
				<th>Status</th>
				<th>Requested By</th>
				<th>Started</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($workloads)): ?>
			<tr><td colspan="5">No active workloads.</td></tr>
			<?php else: ?>
			<?php foreach ($workloads as $wl): ?>
			<tr>
				<td><code><?php echo Q_Html::text($wl['name'] ?? '') ?></code></td>
				<td><?php echo Q_Html::text($wl['workflowId'] ?? '—') ?></td>
				<td>
					<?php
						$st = $wl['status'] ?? 'unknown';
						$stClass = 'warning';
						if ($st === 'completed') $stClass = 'ok';
						elseif ($st === 'failed') $stClass = 'error';
						elseif ($st === 'running' || $st === 'compiling') $stClass = 'active';
					?>
					<span class="Panel_status Panel_status_<?php echo $stClass ?>">
						<?php echo Q_Html::text($st) ?>
					</span>
				</td>
				<td><?php echo Q_Html::text($wl['requestingUserId'] ?? '—') ?></td>
				<td><?php echo Q_Html::text($wl['insertedTime'] ?? '—') ?></td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>
