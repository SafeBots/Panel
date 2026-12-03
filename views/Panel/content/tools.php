<h2>Tools &amp; Capabilities</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Registered Tools</h3>
	<p class="Panel_hint">Safebox plugin tools with M-of-N audit signatures. A tool must be approved before it can run in workflows.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Tool</th>
				<th>Code Hash</th>
				<th>Approvals</th>
				<th>Rejections</th>
				<th>Status</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($tools)): ?>
			<tr><td colspan="5">No tools registered.</td></tr>
			<?php else: ?>
			<?php foreach ($tools as $t): ?>
			<tr>
				<td><?php echo Q_Html::text($t['title'] ?? $t['name'] ?? '') ?></td>
				<td><code><?php echo Q_Html::text(substr($t['codeHash'] ?? '', 0, 16)) ?>…</code></td>
				<td><?php echo (int)($t['approvals'] ?? 0) ?></td>
				<td><?php echo (int)($t['rejections'] ?? 0) ?></td>
				<td>
					<span class="Panel_status Panel_status_<?php echo ($t['approved'] ?? false) ? 'ok' : 'warning' ?>">
						<?php echo ($t['approved'] ?? false) ? 'Approved' : 'Pending audit' ?>
					</span>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<div class="Panel_card Panel_card_wide">
	<h3>Capabilities</h3>
	<p class="Panel_hint">External service integrations — each capability maps a stream type to an API provider.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Capability</th>
				<th>Provider</th>
				<th>Type</th>
				<th>Status</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($capabilities)): ?>
			<tr><td colspan="4">No capabilities registered.</td></tr>
			<?php else: ?>
			<?php foreach ($capabilities as $cap): ?>
			<tr>
				<td><?php echo Q_Html::text($cap['title'] ?? $cap['name'] ?? '') ?></td>
				<td><?php echo Q_Html::text($cap['provider'] ?? '—') ?></td>
				<td><span class="Panel_badge"><?php echo Q_Html::text($cap['capabilityType'] ?? '—') ?></span></td>
				<td>
					<span class="Panel_status Panel_status_<?php echo ($cap['approved'] ?? false) ? 'ok' : 'warning' ?>">
						<?php echo ($cap['approved'] ?? false) ? 'Approved' : 'Pending' ?>
					</span>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<?php if (!empty($invocations)): ?>
<div class="Panel_card Panel_card_wide">
	<h3>Recent Invocations</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Invocation</th>
				<th>Status</th>
				<th>Input Hash</th>
				<th>Execution Hash</th>
				<th>Time</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($invocations as $inv): ?>
			<tr>
				<td><code><?php echo Q_Html::text($inv['name'] ?? '') ?></code></td>
				<td>
					<?php
						$st = $inv['status'] ?? 'unknown';
						$stClass = ($st === 'ready') ? 'ok' : (($st === 'failed') ? 'error' : 'warning');
					?>
					<span class="Panel_status Panel_status_<?php echo $stClass ?>"><?php echo Q_Html::text($st) ?></span>
				</td>
				<td><code><?php echo Q_Html::text(substr($inv['inputHash'] ?? '', 0, 12)) ?></code></td>
				<td><code><?php echo Q_Html::text(substr($inv['executionHash'] ?? '', 0, 12)) ?></code></td>
				<td><?php echo Q_Html::text($inv['insertedTime'] ?? '') ?></td>
			</tr>
			<?php endforeach ?>
		</tbody>
	</table>
</div>
<?php endif ?>
