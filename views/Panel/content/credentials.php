<h2>Credentials</h2>

<div class="Panel_card Panel_card_wide">
	<h3>Stored Credentials</h3>
	<table class="Panel_table">
		<thead>
			<tr>
				<th>Name</th>
				<th>Service</th>
				<th>Bearer Token</th>
				<th>Policy</th>
				<th>Usage</th>
				<th>Actions</th>
			</tr>
		</thead>
		<tbody>
			<?php if (empty($credentials)): ?>
			<tr><td colspan="6">No credentials stored.</td></tr>
			<?php else: ?>
			<?php foreach ($credentials as $c): ?>
			<tr>
				<td><?php echo Q_Html::text($c['name'] ?? '') ?></td>
				<td><?php echo Q_Html::text($c['service'] ?? '') ?></td>
				<td>
					<?php if (!empty($c['bearerTokenId'])): ?>
						<code><?php echo Q_Html::text(substr($c['bearerTokenId'], 0, 12)) ?>…</code>
					<?php else: ?>
						<span class="Panel_muted">none</span>
					<?php endif ?>
				</td>
				<td><?php echo Q_Html::text($c['policySummary'] ?? '—') ?></td>
				<td><?php echo (int)($c['usageCount'] ?? 0) ?> calls</td>
				<td>
					<form method="post" action="<?php echo Q_Uri::url('Panel/credentials/remove') ?>" class="Panel_inline_form">
						<input type="hidden" name="name" value="<?php echo Q_Html::text($c['name'] ?? '') ?>">
						<button type="submit" class="Panel_btn Panel_btn_small Panel_btn_danger">Remove</button>
					</form>
				</td>
			</tr>
			<?php endforeach ?>
			<?php endif ?>
		</tbody>
	</table>
</div>

<div class="Panel_cards">
	<div class="Panel_card">
		<h3>Register Credential</h3>
		<form method="post" action="<?php echo Q_Uri::url('Panel/credentials/store') ?>" class="Panel_form">
			<label>
				Credential Name
				<input type="text" name="name" placeholder="e.g. telegram-bot" required>
			</label>
			<label>
				Service
				<select name="service">
					<option value="telegram">Telegram Bot API</option>
					<option value="stripe">Stripe</option>
					<option value="facebook">Facebook Graph API</option>
					<option value="smtp">SMTP</option>
					<option value="aws">AWS</option>
					<option value="web3">Web3 / EVM</option>
					<option value="custom">Custom HTTPS API</option>
				</select>
			</label>
			<label>
				Secret Value
				<input type="password" name="value" required>
			</label>
			<p class="Panel_hint">The secret is encrypted immediately and never stored in plaintext.</p>
			<button type="submit" class="Panel_btn Panel_btn_primary">Store Credential</button>
		</form>
	</div>

	<div class="Panel_card">
		<h3>Generate Bearer Token</h3>
		<form method="post" action="<?php echo Q_Uri::url('Panel/credentials/register-bearer') ?>" class="Panel_form">
			<label>
				Credential
				<select name="credentialName">
					<?php foreach ($credentials as $c): ?>
					<option value="<?php echo Q_Html::text($c['name'] ?? '') ?>"><?php echo Q_Html::text($c['name'] ?? '') ?></option>
					<?php endforeach ?>
				</select>
			</label>
			<label>
				Allowed Actions (comma-separated)
				<input type="text" name="allowedActions" placeholder="e.g. sendMessage, sendPhoto">
			</label>
			<label>
				Rate Limit (calls/minute, 0 = unlimited)
				<input type="number" name="rateLimit" value="0" min="0">
			</label>
			<label>
				<input type="checkbox" name="requireMultisig" value="1">
				Require M-of-N for high-value operations
			</label>
			<button type="submit" class="Panel_btn Panel_btn_primary">Generate Bearer Token</button>
		</form>
	</div>
</div>

<div class="Panel_card Panel_card_wide">
	<h3>Token Delivery</h3>
	<p class="Panel_hint">Deliver bearer tokens to apps. <strong>Auto-inject</strong> writes the token directly into a container's app.json — the app developer never handles a secret. <strong>Reveal</strong> shows the token once for copy-paste (logged).</p>

	<div class="Panel_cards">
		<div class="Panel_card">
			<h4>Auto-Inject into Container</h4>
			<form method="post" action="<?php echo Q_Uri::url('Panel/credentials/inject') ?>" class="Panel_form">
				<label>
					Credential
					<select name="credentialName">
						<?php foreach ($credentials as $c): ?>
						<?php if (!empty($c['bearerTokenId'])): ?>
						<option value="<?php echo Q_Html::text($c['name'] ?? '') ?>"><?php echo Q_Html::text($c['name'] ?? '') ?></option>
						<?php endif ?>
						<?php endforeach ?>
					</select>
				</label>
				<label>
					Target Container
					<select name="containerId" id="Panel_inject_container">
						<option value="">Loading containers…</option>
					</select>
				</label>
				<label>
					Config Path in app.json
					<input type="text" name="configPath" placeholder="e.g. Telegram/bot/token" required>
				</label>
				<p class="Panel_hint">The bearer token will be written at this path in the container's app.json. The app uses it as if it were the real API key.</p>
				<button type="submit" class="Panel_btn Panel_btn_primary">Inject Token</button>
			</form>
		</div>

		<div class="Panel_card">
			<h4>Reveal for External App</h4>
			<form method="post" action="<?php echo Q_Uri::url('Panel/credentials/reveal') ?>" class="Panel_form">
				<label>
					Credential
					<select name="credentialName">
						<?php foreach ($credentials as $c): ?>
						<?php if (!empty($c['bearerTokenId'])): ?>
						<option value="<?php echo Q_Html::text($c['name'] ?? '') ?>"><?php echo Q_Html::text($c['name'] ?? '') ?></option>
						<?php endif ?>
						<?php endforeach ?>
					</select>
				</label>
				<p class="Panel_hint">The bearer token will be shown once and the reveal will be logged with your identity. Use this for apps running outside the Safebox.</p>
				<button type="submit" class="Panel_btn Panel_btn_primary">Reveal Token (One-Time)</button>
			</form>
		</div>
	</div>
</div>
