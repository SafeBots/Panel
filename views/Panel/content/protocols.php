<h2>Protocols</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Registered Protocols</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Name</th>
				<th>Capabilities</th>
				<th>Last Executed</th>
				<th>Status</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($protocols)): ?>
			<tr><td colspan="4">No Protocols registered.</td></tr>
			<?php else: ?>
			<?php foreach ($protocols as $p): ?>
			<tr>
				<td><?php echo Q_Html::text($p['name'] ?? '') ?></td>
				<td>
					<?php foreach (($p['capabilities'] ?? array()) as $cap): ?>
						<span class="Panel_badge Panel_badge_cap"><?php echo Q_Html::text($cap) ?></span>
					<?php endforeach ?>
				</td>
				<td><?php echo Q_Html::text($p['lastExecuted'] ?? 'never') ?></td>
				<td>
					<span class="Panel_status Panel_status_<?php echo Q_Html::text($p['status'] ?? 'idle') ?>">
						<?php echo Q_Html::text($p['status'] ?? 'idle') ?>
					</span>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<div class="Panel_card">
	<h3>Register Protocol</h3>
	<form method="post" action="<?php echo Q_Uri::url('Panel/protocols/register') ?>" class="Panel_form">
		<label>
			Protocol Name
			<input type="text" name="name" placeholder="e.g. chat-assistant" required>
		</label>
		<label>
			Definition (U source or JSON workflow)
			<textarea name="definition" rows="8" placeholder="Protocol definition..." required></textarea>
		</label>
		<label>
			Capabilities (comma-separated)
			<input type="text" name="capabilities" placeholder="e.g. protocol:chat, model:llm">
		</label>
		<p class="Panel_hint">Registering a Protocol requires M-of-N governance approval.</p>
		<button type="submit" class="Panel_btn Panel_btn_primary">Propose Registration</button>
	</form>
</div>
