<h2>Governance Log</h2>

<div class="Panel_card Panel_card_wide">
	<p class="Panel_muted"><?php echo $total ?> total entries. Showing <?php echo $offset + 1 ?>–<?php echo min($offset + $limit, $total) ?>.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Timestamp</th>
				<th>Action</th>
				<th>Actor</th>
				<th>Details</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($entries)): ?>
			<tr><td colspan="4">No log entries.</td></tr>
			<?php else: ?>
			<?php foreach ($entries as $e): ?>
			<tr>
				<td class="Panel_nowrap"><?php echo Q_Html::text($e['timestamp'] ?? '') ?></td>
				<td><span class="Panel_badge"><?php echo Q_Html::text($e['action'] ?? '') ?></span></td>
				<td><?php echo Q_Html::text($e['actor'] ?? '') ?></td>
				<td><code><?php echo Q_Html::text(is_string($e['details'] ?? '') ? $e['details'] : json_encode($e['details'] ?? '')) ?></code></td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>

	<div class="Panel_pagination">
		<?php if ($offset > 0): ?>
			<a href="<?php echo Q_Uri::url('Panel/log') ?>?offset=<?php echo max(0, $offset - $limit) ?>&limit=<?php echo $limit ?>" class="Panel_btn Panel_btn_small">← Newer</a>
		<?php endif ?>
		<?php if ($offset + $limit < $total): ?>
			<a href="<?php echo Q_Uri::url('Panel/log') ?>?offset=<?php echo $offset + $limit ?>&limit=<?php echo $limit ?>" class="Panel_btn Panel_btn_small">Older →</a>
		<?php endif ?>
	</div>
</div>
