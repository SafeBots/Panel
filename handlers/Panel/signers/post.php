<?php

/**
 * Panel/signers/post handler — processes invite and sign actions.
 *
 * invite: Uses Streams::invite() with addLabel to assign the governance
 * role when the invitee accepts. Same flow as Communities people page.
 *
 * sign: Submits an M-of-N signature for a pending governance proposal
 * through the System Component.
 */

$action = Q_Request::uri()->action;

if ($action === 'invite') {
	$identifier = Q_Request::requireField('identifier', true);
	$role = Q_Request::requireField('role', true);
	$publicKey = Q::ifset($_REQUEST, 'publicKey', null);

	// Validate role is one we allow
	$allowedRoles = array('Panel/signers', 'Panel/developers', 'Panel/auditors');
	if (!in_array($role, $allowedRoles)) {
		throw new Q_Exception_WrongValue(array(
			'field' => 'role',
			'range' => implode(', ', $allowedRoles)
		));
	}

	$communityId = Users::communityId();

	// Use Streams::invite() with addLabel — the standard Qbix invite flow.
	// When the invitee accepts, they get the label (role) automatically.
	// The invite is sent to a community-level governance stream.
	$result = Streams::invite(
		$communityId,
		'Panel/governance', // the governance stream for this org
		array('identifier' => $identifier),
		array(
			'addLabel' => $role,
			'readLevel' => 'content',
			'writeLevel' => 'join',
			'adminLevel' => 'own'
		)
	);

	// If a public key was provided, register it with the System Component
	// for this invited user (will take effect after they accept)
	if ($publicKey && !empty($result['userIds'])) {
		foreach ($result['userIds'] as $userId) {
			try {
				Panel_Signers::propose('add_key', array(
					'userId' => $userId,
					'publicKey' => $publicKey,
					'role' => $role
				));
			} catch (Exception $e) {
				// Key registration can happen later via the Panel UI
			}
		}
	}

	Q_Response::setSlot('content', 'Invite sent');
	return;
}

if ($action === 'sign') {
	$proposalId = Q_Request::requireField('proposalId', true);
	$signAction = Q_Request::requireField('action', true);

	if ($signAction === 'approve') {
		$result = Panel_Signers::sign($proposalId, 'approve');
	} else {
		$result = Panel_Signers::sign($proposalId, 'reject');
	}

	Q_Response::setSlot('content', 'Signature submitted');
	return;
}
