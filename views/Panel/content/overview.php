<h2>Overview</h2>

<div class="Panel_cards">
	<div class="Panel_card">
		<h3>System Health</h3>
		<?php if (!empty($health['ok'])): ?>
			<span class="Panel_status Panel_status_ok">Healthy</span>
		<?php else: ?>
			<span class="Panel_status Panel_status_error">Degraded</span>
		<?php endif ?>
		<?php if (!empty($health['containers'])): ?>
			<p><?php echo (int)$health['containers'] ?> containers running</p>
		<?php endif ?>
		<?php if (!empty($health['keyd'])): ?>
			<p>keyd: active</p>
		<?php endif ?>
		<?php if (!empty($health['signer'])): ?>
			<p>Software Signer: active</p>
		<?php endif ?>
	</div>

	<div class="Panel_card">
		<h3>Pending Proposals</h3>
		<span class="Panel_count"><?php echo count($pending) ?></span>
		<?php if (count($pending) > 0): ?>
			<p><a href="<?php echo Q_Uri::url('Panel/signers') ?>">Review proposals →</a></p>
		<?php else: ?>
			<p>No proposals awaiting signatures.</p>
		<?php endif ?>
	</div>

	<div class="Panel_card">
		<h3>Active Protocols</h3>
		<span class="Panel_count"><?php echo count($protocols) ?></span>
		<?php if (count($protocols) > 0): ?>
			<p><a href="<?php echo Q_Uri::url('Panel/protocols') ?>">View protocols →</a></p>
		<?php endif ?>
	</div>
</div>

<?php if (count($pending) > 0): ?>
<div class="Panel_card Panel_card_wide">
	<h3>Proposals Awaiting Signature</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>ID</th>
				<th>Type</th>
				<th>Proposed by</th>
				<th>Signatures</th>
				<th>Created</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($pending as $p): ?>
			<tr>
				<td><?php echo Q_Html::text($p['id'] ?? '') ?></td>
				<td><?php echo Q_Html::text($p['type'] ?? '') ?></td>
				<td><?php echo Q_Html::text($p['proposer'] ?? '') ?></td>
				<td><?php echo (int)($p['signatures'] ?? 0) ?> / <?php echo (int)($p['threshold'] ?? 0) ?></td>
				<td><?php echo Q_Html::text($p['createdAt'] ?? '') ?></td>
			</tr>
			<?php endforeach ?>
		</tbody>
	</table>
</div>
<?php endif ?>
