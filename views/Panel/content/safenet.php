<h2>Safenet</h2>

<div class="Panel_cards">
	<div class="Panel_card">
		<h3>Advertised Capabilities</h3>
		<?php
		$allCaps = array(
			'protocol:chat' => 'Chat / LLM',
			'protocol:speech' => 'Speech (TTS)',
			'protocol:transcription' => 'Transcription (ASR)',
			'protocol:image' => 'Image Generation',
			'protocol:video' => 'Video Generation',
			'protocol:3d' => '3D Generation',
			'protocol:code' => 'Code Generation',
			'model:llm' => 'LLM Inference',
			'model:vision' => 'Vision Inference',
			'model:audio' => 'Audio Inference',
			'model:embedding' => 'Embedding Inference'
		);
		$activeCaps = isset($status['capabilities']) ? $status['capabilities'] : array();
		?>
		<form method="post" action="<?php echo Q_Uri::url('Panel/safenet/capabilities') ?>" class="Panel_form">
			<?php foreach ($allCaps as $cap => $label): ?>
			<label class="Panel_toggle">
				<input type="checkbox" name="capabilities[]" value="<?php echo Q_Html::text($cap) ?>"
					<?php echo in_array($cap, $activeCaps) ? 'checked' : '' ?>>
				<span class="Panel_badge Panel_badge_cap"><?php echo Q_Html::text($cap) ?></span>
				<?php echo Q_Html::text($label) ?>
			</label>
			<?php endforeach ?>
			<button type="submit" class="Panel_btn Panel_btn_primary">Update Capabilities</button>
		</form>
	</div>

	<div class="Panel_card">
		<h3>Safebux</h3>
		<div class="Panel_stat">
			<span class="Panel_stat_value"><?php echo Q_Html::text($status['safebuxBalance'] ?? '0') ?></span>
			<span class="Panel_stat_label">Balance</span>
		</div>
		<div class="Panel_stat">
			<span class="Panel_stat_value"><?php echo Q_Html::text($status['safebuxEarned'] ?? '0') ?></span>
			<span class="Panel_stat_label">Earned (total)</span>
		</div>
	</div>
</div>

<div class="Panel_card Panel_card_wide">
	<h3>OCP .well-known</h3>
	<?php if (!empty($status['ocpWellKnown'])): ?>
		<p>Published at <code>/.well-known/ocp.json</code></p>
		<pre class="Panel_pre"><?php echo Q_Html::text(json_encode($status['ocpWellKnown'], JSON_PRETTY_PRINT)) ?></pre>
	<?php else: ?>
		<p>Not configured. Enable to publish your org's public signing keys and governance metadata.</p>
		<form method="post" action="<?php echo Q_Uri::url('Panel/safenet/ocp-enable') ?>">
			<button type="submit" class="Panel_btn">Enable OCP Discovery</button>
		</form>
	<?php endif ?>
</div>

<?php if (!empty($status['packages'])): ?>
<div class="Panel_card Panel_card_wide">
	<h3>Published Packages</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Package</th>
				<th>Version</th>
				<th>Downloads</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($status['packages'] as $pkg): ?>
			<tr>
				<td><?php echo Q_Html::text($pkg['name'] ?? '') ?></td>
				<td><?php echo Q_Html::text($pkg['version'] ?? '') ?></td>
				<td><?php echo (int)($pkg['downloads'] ?? 0) ?></td>
			</tr>
			<?php endforeach ?>
		</tbody>
	</table>
</div>
<?php endif ?>
