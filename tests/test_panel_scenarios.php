#!/usr/bin/env php
<?php
/**
 * Panel scenario tests using Db_Branch SQLite forking.
 *
 * Each scenario forks a base database, runs against the fork,
 * and drops it. No shared state between scenarios.
 *
 * Run: php tests/test_panel_scenarios.php
 */

$passed = 0;
$failed = 0;
$total = 0;

function ok($condition, $name) {
	global $passed, $failed, $total;
	$total++;
	if ($condition) {
		$passed++;
		echo "ok $total - $name\n";
	} else {
		$failed++;
		echo "not ok $total - $name\n";
	}
}

echo "TAP version 13\n";

// ── Load dependencies ────────────────────────────────────────

require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch.php';
require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch/Sqlite.php';

$testDir = sys_get_temp_dir() . '/panel-scenarios-' . getmypid();
@mkdir($testDir, 0755, true);

// ═══════════════════════════════════════════════════════════════
// BASE DATABASE SETUP
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Base database setup ---\n";

$baseDb = $testDir . '/base.db';
$pdo = new PDO("sqlite:$baseDb");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Create the minimal schema the Panel needs
$pdo->exec("
	CREATE TABLE users_user (
		id TEXT PRIMARY KEY,
		username TEXT,
		sessionCount INTEGER DEFAULT 0,
		icon TEXT DEFAULT 'default',
		insertedTime DATETIME DEFAULT CURRENT_TIMESTAMP
	)
");

$pdo->exec("
	CREATE TABLE users_contact (
		userId TEXT NOT NULL,
		label TEXT NOT NULL,
		contactUserId TEXT NOT NULL,
		nickname TEXT DEFAULT '',
		insertedTime DATETIME DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (userId, label, contactUserId)
	)
");

$pdo->exec("
	CREATE TABLE users_label (
		userId TEXT NOT NULL,
		label TEXT NOT NULL,
		title TEXT DEFAULT '',
		icon TEXT DEFAULT '',
		PRIMARY KEY (userId, label)
	)
");

$pdo->exec("
	CREATE TABLE users_referred (
		userId TEXT NOT NULL,
		toCommunityId TEXT NOT NULL,
		referredByUserId TEXT NOT NULL,
		insertedTime DATETIME DEFAULT CURRENT_TIMESTAMP,
		updatedTime DATETIME,
		points REAL DEFAULT 0,
		qualifiedTime DATETIME,
		extra TEXT DEFAULT '{}',
		PRIMARY KEY (userId, toCommunityId, referredByUserId)
	)
");

$pdo->exec("
	CREATE TABLE streams_message (
		publisherId TEXT NOT NULL,
		streamName TEXT NOT NULL,
		type TEXT NOT NULL,
		content TEXT DEFAULT '',
		instructions TEXT DEFAULT '{}',
		insertedTime DATETIME DEFAULT CURRENT_TIMESTAMP
	)
");

// Seed: community + 5 users + initial roles
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('Panel', 'Panel Community')");
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('alice', 'alice')");
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('bob', 'bob')");
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('charlie', 'charlie')");
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('dave', 'dave')");
$pdo->exec("INSERT INTO users_user (id, username) VALUES ('eve', 'eve')");

// Labels (role definitions)
$labels = array('Panel/owners', 'Panel/signers', 'Panel/developers', 'Panel/auditors');
foreach ($labels as $label) {
	$pdo->exec("INSERT INTO users_label (userId, label, title) VALUES ('Panel', '$label', '$label')");
}

// alice and bob are owners
$pdo->exec("INSERT INTO users_contact (userId, label, contactUserId) VALUES ('Panel', 'Panel/owners', 'alice')");
$pdo->exec("INSERT INTO users_contact (userId, label, contactUserId) VALUES ('Panel', 'Panel/owners', 'bob')");

// charlie is a signer
$pdo->exec("INSERT INTO users_contact (userId, label, contactUserId) VALUES ('Panel', 'Panel/signers', 'charlie')");

$pdo = null; // close the base

ok(file_exists($baseDb), 'base database created');

// ═══════════════════════════════════════════════════════════════
// Helper: open a scenario fork
// ═══════════════════════════════════════════════════════════════

function forkScenario($name) {
	global $baseDb, $testDir;
	$target = $testDir . "/scenario-$name.db";
	$info = Db_Branch::fork($baseDb, $target, array(), 'sqlite');
	if (!$info) throw new Exception("Failed to fork scenario: $name");
	$pdo = new PDO("sqlite:$target");
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	return array('pdo' => $pdo, 'info' => $info);
}

function dropScenario($scenario) {
	$scenario['pdo'] = null;
	Db_Branch::drop($scenario['info']);
}

// Helper: check if user has a role
function hasRole($pdo, $userId, $label) {
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM users_contact WHERE userId='Panel' AND label=? AND contactUserId=?");
	$stmt->execute(array($label, $userId));
	return $stmt->fetchColumn() > 0;
}

// Helper: add a role
function addRole($pdo, $userId, $label) {
	$pdo->exec("INSERT OR IGNORE INTO users_contact (userId, label, contactUserId) VALUES ('Panel', '$label', '$userId')");
}

// Helper: remove a role
function removeRole($pdo, $userId, $label) {
	$pdo->exec("DELETE FROM users_contact WHERE userId='Panel' AND label='$label' AND contactUserId='$userId'");
}

// Helper: count roles
function countUsersWithRole($pdo, $label) {
	$stmt = $pdo->prepare("SELECT COUNT(*) FROM users_contact WHERE userId='Panel' AND label=?");
	$stmt->execute(array($label));
	return (int) $stmt->fetchColumn();
}

// Helper: add endorsement row
function addEndorsement($pdo, $endorserId, $endorseeId, $targetLabel) {
	$extra = json_encode(array(
		'referredAction' => 'Users/endorse',
		'referredType' => $targetLabel,
		'endorserLabel' => 'Panel/owners',
		'endorsedAt' => date('c')
	));
	$pdo->prepare("INSERT OR REPLACE INTO users_referred (userId, toCommunityId, referredByUserId, points, extra) VALUES (?, 'Panel', ?, 1, ?)")
		->execute(array($endorseeId, $endorserId, $extra));
}

// Helper: count qualifying endorsements
function countEndorsements($pdo, $endorseeId, $targetLabel) {
	$stmt = $pdo->prepare("SELECT * FROM users_referred WHERE userId=? AND toCommunityId='Panel'");
	$stmt->execute(array($endorseeId));
	$count = 0;
	while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
		$extra = json_decode($row['extra'], true);
		if (($extra['referredAction'] ?? '') === 'Users/endorse'
			&& ($extra['referredType'] ?? '') === $targetLabel) {
			// Check if endorser still has the required role
			if (hasRole($pdo, $row['referredByUserId'], 'Panel/owners')) {
				$count++;
			}
		}
	}
	return $count;
}

// Helper: log a governance action
function logAction($pdo, $type, $instructions) {
	$pdo->prepare("INSERT INTO streams_message (publisherId, streamName, type, instructions) VALUES ('Panel', 'Streams/contacts', ?, ?)")
		->execute(array($type, json_encode($instructions)));
}

// ═══════════════════════════════════════════════════════════════
// SCENARIO 1: Role management basics
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 1: Role management basics ---\n";
$s1 = forkScenario('roles-basic');
$db = $s1['pdo'];

ok(hasRole($db, 'alice', 'Panel/owners'), 's1: alice is owner');
ok(hasRole($db, 'bob', 'Panel/owners'), 's1: bob is owner');
ok(hasRole($db, 'charlie', 'Panel/signers'), 's1: charlie is signer');
ok(!hasRole($db, 'dave', 'Panel/signers'), 's1: dave is not a signer');
ok(!hasRole($db, 'eve', 'Panel/auditors'), 's1: eve is not an auditor');

// Add dave as developer
addRole($db, 'dave', 'Panel/developers');
ok(hasRole($db, 'dave', 'Panel/developers'), 's1: dave added as developer');
ok(countUsersWithRole($db, 'Panel/developers') === 1, 's1: exactly 1 developer');

// Remove charlie's signer role
removeRole($db, 'charlie', 'Panel/signers');
ok(!hasRole($db, 'charlie', 'Panel/signers'), 's1: charlie removed as signer');

dropScenario($s1);

// ═══════════════════════════════════════════════════════════════
// SCENARIO 2: Endorsement threshold (simulated in DB)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 2: Endorsement threshold ---\n";
$s2 = forkScenario('endorsement');
$db = $s2['pdo'];

// dave has no roles. Alice endorses dave for signer.
addEndorsement($db, 'alice', 'dave', 'Panel/signers');
$count = countEndorsements($db, 'dave', 'Panel/signers');
ok($count === 1, 's2: dave has 1 qualifying endorsement');
ok(!hasRole($db, 'dave', 'Panel/signers'), 's2: dave not yet signer (1 < 2)');

// bob also endorses dave for signer
addEndorsement($db, 'bob', 'dave', 'Panel/signers');
$count2 = countEndorsements($db, 'dave', 'Panel/signers');
ok($count2 === 2, 's2: dave has 2 qualifying endorsements');

// Simulate threshold grant
if ($count2 >= 2) {
	addRole($db, 'dave', 'Panel/signers');
	logAction($db, 'Streams/contacts/threshold/granted', array(
		'type' => 'endorsement_threshold',
		'endorseeId' => 'dave',
		'targetLabel' => 'Panel/signers',
		'endorsementCount' => $count2,
		'threshold' => 2
	));
}
ok(hasRole($db, 'dave', 'Panel/signers'), 's2: dave IS signer (threshold met)');

dropScenario($s2);

// ═══════════════════════════════════════════════════════════════
// SCENARIO 3: Cascade revocation (simulated in DB)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 3: Cascade revocation ---\n";
$s3 = forkScenario('cascade');
$db = $s3['pdo'];

// Setup: alice + bob endorse dave for signer (threshold=2)
addEndorsement($db, 'alice', 'dave', 'Panel/signers');
addEndorsement($db, 'bob', 'dave', 'Panel/signers');
addRole($db, 'dave', 'Panel/signers');
ok(hasRole($db, 'dave', 'Panel/signers'), 's3: dave is signer (setup)');

// bob loses owners role
removeRole($db, 'bob', 'Panel/owners');
ok(!hasRole($db, 'bob', 'Panel/owners'), 's3: bob lost owners');

// Recount dave's endorsements
$count = countEndorsements($db, 'dave', 'Panel/signers');
ok($count === 1, 's3: dave now has only 1 qualifying endorser (alice)');

// Simulate cascade: dave loses signer (count < threshold)
if ($count < 2) {
	removeRole($db, 'dave', 'Panel/signers');
	logAction($db, 'Streams/contacts/threshold/revoked', array(
		'type' => 'endorsement_lost',
		'endorseeId' => 'dave',
		'targetLabel' => 'Panel/signers',
		'endorsementCount' => $count,
		'threshold' => 2
	));
}
ok(!hasRole($db, 'dave', 'Panel/signers'), 's3: cascade: dave lost signer');

// bob regains owners
addRole($db, 'bob', 'Panel/owners');
$count2 = countEndorsements($db, 'dave', 'Panel/signers');
ok($count2 === 2, 's3: dave back to 2 endorsers after bob regains owners');

// Simulate re-grant
if ($count2 >= 2) {
	addRole($db, 'dave', 'Panel/signers');
}
ok(hasRole($db, 'dave', 'Panel/signers'), 's3: dave regains signer');

dropScenario($s3);

// ═══════════════════════════════════════════════════════════════
// SCENARIO 4: Manual grant immune to cascade
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 4: Manual grant immune to cascade ---\n";
$s4 = forkScenario('manual-immune');
$db = $s4['pdo'];

// dave is manually granted signer (no endorsement rows)
addRole($db, 'dave', 'Panel/signers');
logAction($db, 'Streams/contacts/inserted', array(
	'type' => 'manual',
	'byUserId' => 'alice',
	'contact' => array('label' => 'Panel/signers', 'contactUserId' => 'dave')
));
ok(hasRole($db, 'dave', 'Panel/signers'), 's4: dave manually granted signer');

// Check: no endorsement rows for dave
$stmt = $db->prepare("SELECT COUNT(*) FROM users_referred WHERE userId='dave' AND toCommunityId='Panel'");
$stmt->execute();
$endorsementRows = $stmt->fetchColumn();
ok($endorsementRows == 0, 's4: dave has no endorsement rows');

// Even if bob loses owners, dave's manual grant is untouched
// (the endorsement system only manages roles it tracks)
removeRole($db, 'bob', 'Panel/owners');
// Cascade check: no endorsement rows → skip dave
ok(hasRole($db, 'dave', 'Panel/signers'), 's4: manual grant survives cascade trigger');

dropScenario($s4);

// ═══════════════════════════════════════════════════════════════
// SCENARIO 5: Branch from branch (nested scenarios)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 5: Branch from branch ---\n";
$s5 = forkScenario('nested-base');
$db5 = $s5['pdo'];

// Set up a complex state in the first fork
addRole($db5, 'dave', 'Panel/developers');
addRole($db5, 'eve', 'Panel/auditors');
addEndorsement($db5, 'alice', 'dave', 'Panel/signers');
addEndorsement($db5, 'bob', 'dave', 'Panel/signers');
addRole($db5, 'dave', 'Panel/signers');
$db5 = null; // close to flush

// Fork from the first fork
$s5target = $testDir . '/scenario-nested-variant.db';
$s5info = Db_Branch::fork($s5['info']['name'], $s5target, array(), 'sqlite');
ok($s5info !== null, 's5: branch-from-branch succeeds');

$db5v = new PDO("sqlite:$s5target");
$db5v->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

ok(hasRole($db5v, 'dave', 'Panel/signers'), 's5: variant inherits dave as signer');
ok(hasRole($db5v, 'dave', 'Panel/developers'), 's5: variant inherits dave as developer');
ok(hasRole($db5v, 'eve', 'Panel/auditors'), 's5: variant inherits eve as auditor');

// Modify variant without affecting parent
removeRole($db5v, 'eve', 'Panel/auditors');
ok(!hasRole($db5v, 'eve', 'Panel/auditors'), 's5: variant: eve removed from auditors');

$db5v = null;

// Reopen parent fork — eve should still be auditor there
$db5p = new PDO("sqlite:" . $s5['info']['name']);
ok(hasRole($db5p, 'eve', 'Panel/auditors'), 's5: parent: eve still auditor (isolation)');
$db5p = null;

// Cleanup both
Db_Branch::drop($s5info);
dropScenario($s5);
ok(!file_exists($s5target), 's5: variant dropped');

// ═══════════════════════════════════════════════════════════════
// SCENARIO 6: Audit trail (governance log)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 6: Audit trail ---\n";
$s6 = forkScenario('audit');
$db = $s6['pdo'];

// Simulate a series of governance actions
logAction($db, 'Streams/contacts/inserted', array(
	'type' => 'manual', 'byUserId' => 'alice',
	'contact' => array('label' => 'Panel/developers', 'contactUserId' => 'dave')
));
logAction($db, 'Streams/contacts/endorsed', array(
	'type' => 'endorsement', 'byUserId' => 'alice',
	'endorseeId' => 'eve', 'targetLabel' => 'Panel/signers',
	'endorsementCount' => 1, 'threshold' => 2
));
logAction($db, 'Streams/contacts/endorsed', array(
	'type' => 'endorsement', 'byUserId' => 'bob',
	'endorseeId' => 'eve', 'targetLabel' => 'Panel/signers',
	'endorsementCount' => 2, 'threshold' => 2
));
logAction($db, 'Streams/contacts/threshold/granted', array(
	'type' => 'endorsement_threshold',
	'endorseeId' => 'eve', 'targetLabel' => 'Panel/signers',
	'endorsementCount' => 2, 'threshold' => 2
));

// Query the audit log
$msgs = $db->query("SELECT type, instructions FROM streams_message WHERE streamName='Streams/contacts' ORDER BY rowid")->fetchAll(PDO::FETCH_ASSOC);
ok(count($msgs) === 4, 's6: 4 audit messages in the log');
ok($msgs[0]['type'] === 'Streams/contacts/inserted', 's6: first message is manual insert');
ok($msgs[3]['type'] === 'Streams/contacts/threshold/granted', 's6: last message is threshold grant');

// Verify structured reason
$reason = json_decode($msgs[3]['instructions'], true);
ok($reason['type'] === 'endorsement_threshold', 's6: grant reason type is endorsement_threshold');
ok($reason['endorseeId'] === 'eve', 's6: grant reason has endorseeId');
ok($reason['threshold'] === 2, 's6: grant reason has threshold');

// Verify the log can be filtered by type
$endorseCount = $db->query("SELECT COUNT(*) FROM streams_message WHERE type='Streams/contacts/endorsed'")->fetchColumn();
ok($endorseCount == 2, 's6: 2 endorsement messages in log');

dropScenario($s6);

// ═══════════════════════════════════════════════════════════════
// SCENARIO 7: Tab access control
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Scenario 7: Tab access control ---\n";
$s7 = forkScenario('tab-access');
$db = $s7['pdo'];

// Define role → tab access mapping (from Q/init.php — 11 tabs)
$roleAccess = array(
	'overview' => array('Panel/owners', 'Panel/signers', 'Panel/developers', 'Panel/auditors'),
	'signers' => array('Panel/owners', 'Panel/signers'),
	'credentials' => array('Panel/owners', 'Panel/signers', 'Panel/developers'),
	'protocols' => array('Panel/owners', 'Panel/developers'),
	'allowlist' => array('Panel/owners', 'Panel/signers'),
	'containers' => array('Panel/owners', 'Panel/developers'),
	'store' => array('Panel/owners', 'Panel/developers'),
	'safenet' => array('Panel/owners', 'Panel/developers'),
	'workflows' => array('Panel/owners', 'Panel/developers', 'Panel/auditors'),
	'tools' => array('Panel/owners', 'Panel/developers', 'Panel/auditors'),
	'log' => array('Panel/owners', 'Panel/signers', 'Panel/auditors')
);

// Helper: check if user can access tab
$canAccess = function($userId, $tab) use ($db, $roleAccess) {
	$allowedRoles = $roleAccess[$tab] ?? array();
	foreach ($allowedRoles as $label) {
		if (hasRole($db, $userId, $label)) return true;
	}
	return false;
};

// alice (owner) can access everything
foreach (array_keys($roleAccess) as $tab) {
	ok($canAccess('alice', $tab), "s7: owner alice can access $tab");
}

// charlie (signer) can access overview, signers, credentials, allowlist, log
ok($canAccess('charlie', 'overview'), 's7: signer can access overview');
ok($canAccess('charlie', 'signers'), 's7: signer can access signers');
ok($canAccess('charlie', 'credentials'), 's7: signer can access credentials');
ok($canAccess('charlie', 'allowlist'), 's7: signer can access allowlist');
ok($canAccess('charlie', 'log'), 's7: signer can access log');
ok(!$canAccess('charlie', 'protocols'), 's7: signer CANNOT access protocols');
ok(!$canAccess('charlie', 'containers'), 's7: signer CANNOT access containers');
ok(!$canAccess('charlie', 'store'), 's7: signer CANNOT access store');
ok(!$canAccess('charlie', 'safenet'), 's7: signer CANNOT access safenet');
ok(!$canAccess('charlie', 'workflows'), 's7: signer CANNOT access workflows');
ok(!$canAccess('charlie', 'tools'), 's7: signer CANNOT access tools');

// eve (no roles) can't access anything
foreach (array_keys($roleAccess) as $tab) {
	ok(!$canAccess('eve', $tab), "s7: eve (no role) cannot access $tab");
}

// Add eve as auditor — can access overview, workflows, tools, log
addRole($db, 'eve', 'Panel/auditors');
ok($canAccess('eve', 'overview'), 's7: auditor can access overview');
ok($canAccess('eve', 'workflows'), 's7: auditor can access workflows');
ok($canAccess('eve', 'tools'), 's7: auditor can access tools');
ok($canAccess('eve', 'log'), 's7: auditor can access log');
ok(!$canAccess('eve', 'signers'), 's7: auditor CANNOT access signers');
ok(!$canAccess('eve', 'credentials'), 's7: auditor CANNOT access credentials');
ok(!$canAccess('eve', 'containers'), 's7: auditor CANNOT access containers');
ok(!$canAccess('eve', 'store'), 's7: auditor CANNOT access store');

// Add dave as developer — can access overview, credentials, protocols, containers, store, safenet, workflows, tools
addRole($db, 'dave', 'Panel/developers');
ok($canAccess('dave', 'overview'), 's7: developer can access overview');
ok($canAccess('dave', 'credentials'), 's7: developer can access credentials');
ok($canAccess('dave', 'protocols'), 's7: developer can access protocols');
ok($canAccess('dave', 'containers'), 's7: developer can access containers');
ok($canAccess('dave', 'store'), 's7: developer can access store');
ok($canAccess('dave', 'safenet'), 's7: developer can access safenet');
ok($canAccess('dave', 'workflows'), 's7: developer can access workflows');
ok($canAccess('dave', 'tools'), 's7: developer can access tools');
ok(!$canAccess('dave', 'signers'), 's7: developer CANNOT access signers');
ok(!$canAccess('dave', 'allowlist'), 's7: developer CANNOT access allowlist');
ok(!$canAccess('dave', 'log'), 's7: developer CANNOT access log');

dropScenario($s7);

// ═══════════════════════════════════════════════════════════════
// CLEANUP & RESULTS
// ═══════════════════════════════════════════════════════════════

@unlink($baseDb);
@rmdir($testDir);

echo "\n1..$total\n";
echo "# tests $total\n";
echo "# pass  $passed\n";
echo "# fail  $failed\n";

exit($failed > 0 ? 1 : 0);
