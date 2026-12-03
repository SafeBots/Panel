<h2>Signers</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Quorum Members</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Name</th>
				<th>Role</th>
				<th>Key Fingerprint</th>
				<th>Last Active</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($signers)): ?>
			<tr><td colspan="4">No signers configured.</td></tr>
			<?php else: ?>
			<?php foreach ($signers as $s): ?>
			<tr>
				<td><?php echo Q_Html::text($s['name'] ?? '') ?></td>
				<td><span class="Panel_badge"><?php echo Q_Html::text($s['role'] ?? '') ?></span></td>
				<td><code><?php echo Q_Html::text($s['keyFingerprint'] ?? '') ?></code></td>
				<td><?php echo Q_Html::text($s['lastActive'] ?? 'never') ?></td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<?php if (!empty($pending)): ?>
<div class="Panel_card Panel_card_wide">
	<h3>Pending Proposals</h3>
	<?php foreach ($pending as $p): ?>
	<div class="Panel_proposal">
		<div class="Panel_proposal_header">
			<strong><?php echo Q_Html::text($p['type'] ?? '') ?></strong>
			<span>by <?php echo Q_Html::text($p['proposer'] ?? '') ?></span>
			<span><?php echo (int)($p['signatures'] ?? 0) ?> / <?php echo (int)($p['threshold'] ?? 0) ?> signatures</span>
		</div>
		<div class="Panel_proposal_details">
			<pre><?php echo Q_Html::text(json_encode($p['details'] ?? new stdClass, JSON_PRETTY_PRINT)) ?></pre>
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
	<h3>Invite Signer</h3>
	<p>Invite someone to join this organization's governance quorum. They will be assigned the selected role when they accept the invite.</p>
	<div id="Panel_invite_signer">
		<?php
		// Uses Streams::invite() with addLabel to assign the governance role.
		// The invite flow handles email/SMS delivery, future user creation,
		// and role assignment on accept — same as Communities people page.
		//
		// Role mapping:
		//   co-signer  → Panel/signers label
		//   developer  → Panel/developers label
		//   auditor    → Panel/auditors label
		//   owner      → Panel/owners label (requires existing owner to invite)
		?>
		<form method="post" action="<?php echo Q_Uri::url('Panel/signers/invite') ?>" class="Panel_form">
			<label>
				Email or mobile
				<input type="text" name="identifier" placeholder="email@example.com or +1234567890" required>
			</label>
			<label>
				Role
				<select name="role">
					<option value="Panel/signers">Co-signer</option>
					<option value="Panel/developers">Developer</option>
					<option value="Panel/auditors">Auditor</option>
				</select>
			</label>
			<label>
				Public Key (ES256 PEM or hex, optional — can be added after they join)
				<textarea name="publicKey" rows="3"></textarea>
			</label>
			<button type="submit" class="Panel_btn Panel_btn_primary">Send Invite</button>
		</form>
	</div>
</div>
