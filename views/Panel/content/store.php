<h2>Store</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Models</h3>
	<p class="Panel_hint">Models on this Safebox, stored on ZFS datasets. Inference requests arrive via Safenet routing. Verification uses the Intercloud chilling-effect model: every request could be a challenge, responses are signed and non-repudiable.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Model</th>
				<th>Size</th>
				<th>Quantization</th>
				<th>Weights Hash</th>
				<th>Attestation</th>
				<th>Inferences</th>
				<th>Actions</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($models)): ?>
			<tr><td colspan="7">No models installed.</td></tr>
			<?php else: ?>
			<?php foreach ($models as $m): ?>
			<tr>
				<td><?php echo Q_Html::text($m['name'] ?? '') ?></td>
				<td><?php echo Q_Html::text($m['sizeHuman'] ?? '—') ?></td>
				<td><?php echo Q_Html::text($m['quantization'] ?? '—') ?></td>
				<td><code><?php echo Q_Html::text(substr($m['weightsHash'] ?? '', 0, 16)) ?>…</code></td>
				<td>
					<span class="Panel_status Panel_status_<?php echo ($m['attested'] ?? false) ? 'ok' : 'warning' ?>">
						<?php echo ($m['attested'] ?? false) ? 'Valid' : 'Pending' ?>
					</span>
					<?php if (!empty($m['misbehaviorCount'])): ?>
						<span class="Panel_badge Panel_badge_danger"><?php echo (int)$m['misbehaviorCount'] ?> flags</span>
					<?php endif ?>
				</td>
				<td><?php echo number_format((int)($m['inferenceCount'] ?? 0)) ?></td>
				<td>
					<form method="post" action="<?php echo Q_Uri::url('Panel/store/removeModel') ?>" class="Panel_inline_form">
						<input type="hidden" name="modelId" value="<?php echo Q_Html::text($m['id'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small Panel_btn_danger">Remove</button>
					</form>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>

	<form method="post" action="<?php echo Q_Uri::url('Panel/store/downloadModel') ?>" class="Panel_form_inline">
		<label>
			Model ID from Safecloud
			<input type="text" name="modelId" placeholder="e.g. llama-3.1-70b-q4" required>
		</label>
		<button type="submit" class="Panel_btn Panel_btn_primary">Download from Safecloud</button>
	</form>
</div>

<div class="Panel_card Panel_card_wide">
	<h3>Content Volumes</h3>
	<p class="Panel_hint">ZFS datasets mountable into org containers. Each volume has its own quota and snapshot policy.</p>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Name</th>
				<th>Used / Quota</th>
				<th>Snapshots</th>
				<th>Mounted In</th>
				<th>Actions</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($volumes)): ?>
			<tr><td colspan="5">No volumes created.</td></tr>
			<?php else: ?>
			<?php foreach ($volumes as $v): ?>
			<tr>
				<td><?php echo Q_Html::text($v['name'] ?? '') ?></td>
				<td>
					<?php echo Q_Html::text($v['usedHuman'] ?? '—') ?> / <?php echo Q_Html::text($v['quotaHuman'] ?? '—') ?>
					<?php
						$pct = ($v['quota'] ?? 0) > 0
							? round(($v['used'] ?? 0) / $v['quota'] * 100)
							: 0;
					?>
					<div class="Panel_progress">
						<div class="Panel_progress_bar<?php echo $pct > 80 ? ' Panel_progress_warn' : '' ?>" style="width:<?php echo $pct ?>%"></div>
					</div>
				</td>
				<td><?php echo (int)($v['snapshotCount'] ?? 0) ?></td>
				<td>
					<?php foreach (($v['containers'] ?? array()) as $cn): ?>
						<span class="Panel_badge"><?php echo Q_Html::text($cn) ?></span>
					<?php endforeach ?>
				</td>
				<td>
					<form method="post" action="<?php echo Q_Uri::url('Panel/store/snapshot') ?>" class="Panel_inline_form">
						<input type="hidden" name="volumeId" value="<?php echo Q_Html::text($v['id'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small">Snapshot</button>
					</form>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>

	<form method="post" action="<?php echo Q_Uri::url('Panel/store/createVolume') ?>" class="Panel_form_inline">
		<label>
			Volume Name
			<input type="text" name="name" placeholder="e.g. user-uploads" required>
		</label>
		<label>
			Quota (GB)
			<input type="number" name="quotaGB" value="1" min="1" max="100">
		</label>
		<button type="submit" class="Panel_btn Panel_btn_primary">Create Volume</button>
	</form>
</div>
