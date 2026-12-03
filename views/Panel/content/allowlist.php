<h2>Allowlist</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Allowed Egress Domains</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Domain</th>
				<th>Added by</th>
				<th>Added</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($domains)): ?>
			<tr><td colspan="3">No domains on the allowlist.</td></tr>
			<?php else: ?>
			<?php foreach ($domains as $d): ?>
			<tr>
				<td><code><?php echo Q_Html::text($d['domain'] ?? '') ?></code></td>
				<td><?php echo Q_Html::text($d['addedBy'] ?? '') ?></td>
				<td><?php echo Q_Html::text($d['addedAt'] ?? '') ?></td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<?php if (!empty($pending)): ?>
<div class="Panel_card Panel_card_wide">
	<h3>Pending Allowlist Proposals</h3>
	<?php foreach ($pending as $p): ?>
	<div class="Panel_proposal">
		<div class="Panel_proposal_header">
			<strong><?php echo Q_Html::text($p['details']['action'] ?? '') ?></strong>
			<code><?php echo Q_Html::text($p['details']['domain'] ?? '') ?></code>
			<span><?php echo (int)($p['signatures'] ?? 0) ?> / <?php echo (int)($p['threshold'] ?? 0) ?> signatures</span>
		</div>
		<form method="post" action="<?php echo Q_Uri::url('Panel/signers/sign') ?>" class="Panel_proposal_actions">
			<input type="hidden" name="proposalId" value="<?php echo Q_Html::text($p['id'] ?? '') ?>">
			<button type="submit" name="action" value="approve" class="Panel_btn Panel_btn_primary">Approve</button>
			<button type="submit" name="action" value="reject" class="Panel_btn Panel_btn_danger">Reject</button>
		</form>
	</div>
	<?php endforeach ?>
</div>
<?php endif ?>

<div class="Panel_card">
	<h3>Propose Domain Change</h3>
	<form method="post" action="<?php echo Q_Uri::url('Panel/allowlist/propose') ?>" class="Panel_form">
		<label>
			Action
			<select name="action">
				<option value="add">Add domain</option>
				<option value="remove">Remove domain</option>
			</select>
		</label>
		<label>
			Domain
			<input type="text" name="domain" placeholder="e.g. api.stripe.com" required>
		</label>
		<p class="Panel_hint">Bare IP addresses are not allowed. The Software Signer enforces this.</p>
		<button type="submit" class="Panel_btn Panel_btn_primary">Propose Change</button>
	</form>
</div>
