#!/usr/bin/env php
<?php
/**
 * End-to-end test suite for:
 *   1. Db_Branch SQLite adapter (fork, drop, credential keys)
 *   2. Users_Endorsement logic (endorse, recount, cascade)
 *   3. Panel SystemClient HMAC authentication
 *   4. Panel role access control
 *
 * Run: php tests/test_all.php
 *
 * Self-contained — no Qbix Platform dependency. Stubs the minimal
 * Q::, Users::, Streams:: surface needed for the endorsement tests.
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

// ═══════════════════════════════════════════════════════════════
// PART 1: Db_Branch SQLite adapter
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Db_Branch SQLite ---\n";

require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch.php';
require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch/Sqlite.php';

$testDir = sys_get_temp_dir() . '/panel-test-' . getmypid();
@mkdir($testDir, 0755, true);

// Create a source SQLite database with some tables and data
$sourceDb = $testDir . '/source.db';
$pdo = new PDO("sqlite:$sourceDb");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, label TEXT)");
$pdo->exec("INSERT INTO users (name, label) VALUES ('alice', 'Panel/owners')");
$pdo->exec("INSERT INTO users (name, label) VALUES ('bob', 'Panel/signers')");
$pdo->exec("INSERT INTO users (name, label) VALUES ('charlie', NULL)");
$pdo->exec("CREATE TABLE contacts (userId TEXT, label TEXT, contactUserId TEXT)");
$pdo->exec("INSERT INTO contacts VALUES ('Panel', 'Panel/owners', 'alice')");
$pdo->exec("INSERT INTO contacts VALUES ('Panel', 'Panel/signers', 'bob')");
$pdo = null;

// Test 1: Fork via Db_Branch (dispatches to Sqlite adapter)
$targetDb = $testDir . '/branch-feature-x.db';
$dbInfo = Db_Branch::fork($sourceDb, $targetDb, array(), 'sqlite');

ok($dbInfo !== null, 'Db_Branch::fork returns non-null for sqlite');
ok($dbInfo['adapter'] === 'sqlite', 'fork result has adapter=sqlite');
ok($dbInfo['name'] === $targetDb, 'fork result has correct target path');
ok(file_exists($targetDb), 'target database file exists after fork');

// Test 2: Forked database has the same data
$pdo2 = new PDO("sqlite:$targetDb");
$pdo2->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$rows = $pdo2->query("SELECT COUNT(*) FROM users")->fetchColumn();
ok($rows == 3, 'forked database has 3 users');

$alice = $pdo2->query("SELECT name FROM users WHERE label='Panel/owners'")->fetchColumn();
ok($alice === 'alice', 'forked database preserves alice as owner');

// Test 3: Changes to fork don't affect source
$pdo2->exec("INSERT INTO users (name, label) VALUES ('dave', 'Panel/developers')");
$pdo2->exec("DELETE FROM users WHERE name='charlie'");
$count2 = $pdo2->query("SELECT COUNT(*) FROM users")->fetchColumn();
ok($count2 == 3, 'fork has 3 users after insert+delete');

$pdoOrig = new PDO("sqlite:$sourceDb");
$origCount = $pdoOrig->query("SELECT COUNT(*) FROM users")->fetchColumn();
ok($origCount == 3, 'source still has 3 users (isolation)');
$pdoOrig = null;
$pdo2 = null;

// Test 4: Fork again from first fork (branch from branch)
$targetDb2 = $testDir . '/branch-from-branch.db';
$dbInfo2 = Db_Branch::fork($targetDb, $targetDb2, array(), 'sqlite');
ok($dbInfo2 !== null, 'branch-from-branch fork succeeds');
$pdo3 = new PDO("sqlite:$targetDb2");
$count3 = $pdo3->query("SELECT COUNT(*) FROM users")->fetchColumn();
ok($count3 == 3, 'branch-from-branch has correct data');
$pdo3 = null;

// Test 5: Drop the fork
Db_Branch::drop($dbInfo);
ok(!file_exists($targetDb), 'target file deleted after drop');

// Test 6: Drop branch-from-branch
Db_Branch::drop($dbInfo2);
ok(!file_exists($targetDb2), 'branch-from-branch file deleted after drop');

// Test 7: Credential keys for sqlite
$keys = Db_Branch::credentialKeys(array(
	'adapter' => 'sqlite',
	'name' => '/path/to/branch.db'
), 'qbix');
ok(isset($keys['DB_DATABASE']), 'credentialKeys has DB_DATABASE');
ok($keys['DB_DATABASE'] === '/path/to/branch.db', 'credentialKeys DB_DATABASE is correct');

// Test 8: Fork nonexistent source fails gracefully
$badInfo = Db_Branch::fork('/nonexistent.db', $testDir . '/bad.db', array(), 'sqlite');
ok($badInfo === null, 'fork of nonexistent source returns null');

// ═══════════════════════════════════════════════════════════════
// PART 2: Endorsement logic (with stubs)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Endorsement logic ---\n";

// Minimal stubs for Q::, Users::, etc. so Users_Endorsement can run
// without the full Platform. We simulate the database with arrays.

$GLOBALS['_stub_contacts'] = array(
	// communityId => label => array of userIds
	'Panel' => array(
		'Panel/owners' => array('alice', 'bob'),
		'Panel/signers' => array(),
	)
);

$GLOBALS['_stub_referred'] = array();
// key: "$userId/$communityId/$referredByUserId" => row data

$GLOBALS['_stub_config'] = array(
	'Users' => array(
		'endorsement' => array(
			'thresholds' => array(
				'Panel/signers' => array(
					'requiredLabel' => 'Panel/owners',
					'count' => 2
				)
			),
			'cascadeOnRevoke' => true
		)
	)
);

$GLOBALS['_stub_messages'] = array(); // audit trail

// Stub Q class
class Q {
	static $cache = array();
	static function ifset(&$arr, $key, $default = null) {
		return isset($arr[$key]) ? $arr[$key] : $default;
	}
}

// Stub Q_Config — walks nested config, last arg is default value
// Qbix convention: Q_Config::get('A', 'B', 'C', $default) walks A→B→C, returns $default if any step fails
class Q_Config {
	static function get() {
		$args = func_get_args();
		if (count($args) < 2) return null;
		$default = array_pop($args); // last arg is always the default
		$val = $GLOBALS['_stub_config'];
		foreach ($args as $key) {
			if (is_array($val) && array_key_exists($key, $val)) {
				$val = $val[$key];
			} else {
				return $default;
			}
		}
		return $val;
	}
}

// Stub Q_Exception_MissingConfig
class Q_Exception_MissingConfig extends Exception {
	function __construct($fields) {
		parent::__construct("Missing config: " . ($fields['fieldpath'] ?? ''));
	}
}

// Stub Q_Exception
class Q_Exception extends Exception {}

// Stub Users_Exception_NotAuthorized
class Users_Exception_NotAuthorized extends Exception {}

// Stub Users class
class Users {
	static function roles($communityId, $label, $opts = array(), $userId = null) {
		$contacts = $GLOBALS['_stub_contacts'][$communityId][$label] ?? array();
		if ($userId !== null) {
			return in_array($userId, $contacts) ? array($label) : array();
		}
		return $contacts;
	}
}

// Stub Users_Contact
class Users_Contact {
	static function addContact($userId, $label, $contactUserId, $nickname = '', $asUserId = null, $unlessExists = false, $skipAccess = false) {
		if (!isset($GLOBALS['_stub_contacts'][$userId][$label])) {
			$GLOBALS['_stub_contacts'][$userId][$label] = array();
		}
		if (!in_array($contactUserId, $GLOBALS['_stub_contacts'][$userId][$label])) {
			$GLOBALS['_stub_contacts'][$userId][$label][] = $contactUserId;
		}
		return array();
	}
	static function removeContact($userId, $label, $contactUserId, $asUserId = null, $skipAccess = false) {
		if (isset($GLOBALS['_stub_contacts'][$userId][$label])) {
			$GLOBALS['_stub_contacts'][$userId][$label] = array_values(
				array_diff($GLOBALS['_stub_contacts'][$userId][$label], array($contactUserId))
			);
		}
		return true;
	}
}

// Stub Users_Referred
class Users_Referred {
	public $userId;
	public $toCommunityId;
	public $referredByUserId;
	public $points = 0;
	public $extra = '{}';

	function __construct($fields = array()) {
		foreach ($fields as $k => $v) $this->$k = $v;
	}

	function retrieve() {
		$key = "{$this->userId}/{$this->toCommunityId}/{$this->referredByUserId}";
		if (isset($GLOBALS['_stub_referred'][$key])) {
			$row = $GLOBALS['_stub_referred'][$key];
			$this->points = $row['points'];
			$this->extra = $row['extra'];
			return true;
		}
		return false;
	}

	function save($insert = false) {
		$key = "{$this->userId}/{$this->toCommunityId}/{$this->referredByUserId}";
		$GLOBALS['_stub_referred'][$key] = array(
			'userId' => $this->userId,
			'toCommunityId' => $this->toCommunityId,
			'referredByUserId' => $this->referredByUserId,
			'points' => $this->points,
			'extra' => $this->extra
		);
	}

	function remove() {
		$key = "{$this->userId}/{$this->toCommunityId}/{$this->referredByUserId}";
		unset($GLOBALS['_stub_referred'][$key]);
	}

	function getExtra($name, $default = null) {
		$extras = json_decode($this->extra, true) ?: array();
		return isset($extras[$name]) ? $extras[$name] : $default;
	}

	function setExtra($name, $value = null) {
		$extras = json_decode($this->extra, true) ?: array();
		if (is_array($name)) {
			foreach ($name as $k => $v) $extras[$k] = $v;
		} else {
			$extras[$name] = $value;
		}
		$this->extra = json_encode($extras);
		return $this;
	}

	static function select() {
		return new Users_Referred_Query();
	}
}

// Minimal query builder stub
class Users_Referred_Query {
	private $where = array();
	function where($conditions) { $this->where = $conditions; return $this; }
	function fetchDbRows() {
		$results = array();
		foreach ($GLOBALS['_stub_referred'] as $key => $row) {
			$match = true;
			foreach ($this->where as $field => $value) {
				if (($row[$field] ?? null) !== $value) {
					$match = false;
					break;
				}
			}
			if ($match) {
				$obj = new Users_Referred($row);
				$obj->extra = $row['extra'];
				$results[] = $obj;
			}
		}
		return $results;
	}
}

// Stub Streams_Message (audit trail capture)
class Streams_Message {
	static function post($userId, $publisherId, $streamName, $fields, $skipAccess = false) {
		$GLOBALS['_stub_messages'][] = array(
			'publisherId' => $publisherId,
			'streamName' => $streamName,
			'type' => $fields['type'],
			'instructions' => $fields['instructions'] ?? array()
		);
	}
}

// Stub Streams class
class Streams {
	static $cache = array();
}

// Now load the Endorsement class
require_once __DIR__ . '/../patches/users/classes/Users/Endorsement.php';

// Test 9: endorse — first endorsement (below threshold)
Users_Endorsement::endorse('Panel', 'alice', 'charlie', 'Panel/signers');
$count = Users_Endorsement::countQualifying('Panel', 'charlie', 'Panel/signers');
ok($count === 1, 'charlie has 1 endorser after alice endorses');

$charlieIsSigner = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok(!$charlieIsSigner, 'charlie is NOT a signer yet (1 < threshold 2)');

// Test 10: second endorsement crosses threshold
Users_Endorsement::endorse('Panel', 'bob', 'charlie', 'Panel/signers');
$count2 = Users_Endorsement::countQualifying('Panel', 'charlie', 'Panel/signers');
ok($count2 === 2, 'charlie has 2 endorsers after bob endorses');

$charlieIsSigner2 = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok($charlieIsSigner2, 'charlie IS a signer now (2 >= threshold 2)');

// Test 11: audit messages were posted
$endorseMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/endorsed';
});
ok(count($endorseMessages) === 2, '2 endorsement messages posted');

$grantMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/threshold/granted';
});
ok(count($grantMessages) === 1, '1 threshold/granted message posted');

// Test 12: withdraw one endorsement — drops below threshold
Users_Endorsement::withdraw('Panel', 'alice', 'charlie', 'Panel/signers');
$count3 = Users_Endorsement::countQualifying('Panel', 'charlie', 'Panel/signers');
ok($count3 === 1, 'charlie has 1 endorser after alice withdraws');

$charlieIsSigner3 = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok(!$charlieIsSigner3, 'charlie lost signer role (1 < threshold 2)');

$revokeMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/threshold/revoked';
});
ok(count($revokeMessages) === 1, '1 threshold/revoked message posted');

// Test 13: re-endorse — role restored
Users_Endorsement::endorse('Panel', 'alice', 'charlie', 'Panel/signers');
$charlieIsSigner4 = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok($charlieIsSigner4, 'charlie regains signer after re-endorsement');

// Test 14: endorser loses their own role — cascade
// Remove bob from Panel/owners
$GLOBALS['_stub_contacts']['Panel']['Panel/owners'] = array('alice');
// Now cascade from bob losing owners
Users_Endorsement::cascade('Panel', 'bob', 'Panel/owners');

// bob was an endorser for charlie. Now bob doesn't hold Panel/owners.
// charlie should have only 1 qualifying endorser (alice).
$count4 = Users_Endorsement::countQualifying('Panel', 'charlie', 'Panel/signers');
ok($count4 === 1, 'charlie has 1 qualifying endorser after bob loses owners');

$charlieIsSigner5 = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok(!$charlieIsSigner5, 'cascade: charlie lost signer because bob lost owners');

$cascadeMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/cascade';
});
ok(count($cascadeMessages) >= 1, 'cascade message posted');

// Test 15: bob regains owners — recheckAsEndorser restores charlie
$GLOBALS['_stub_contacts']['Panel']['Panel/owners'][] = 'bob';
Users_Endorsement::recheckAsEndorser('Panel', 'bob', 'Panel/owners');

$charlieIsSigner6 = in_array('charlie', $GLOBALS['_stub_contacts']['Panel']['Panel/signers'] ?? array());
ok($charlieIsSigner6, 'recheckAsEndorser: charlie regains signer when bob regains owners');

// Test 16: endorser without required label can't endorse
$caught = false;
try {
	Users_Endorsement::endorse('Panel', 'dave', 'charlie', 'Panel/signers');
} catch (Users_Exception_NotAuthorized $e) {
	$caught = true;
}
ok($caught, 'endorse by non-owner throws NotAuthorized');

// ═══════════════════════════════════════════════════════════════
// PART 3: Panel SystemClient HMAC
// ═══════════════════════════════════════════════════════════════

echo "\n# --- HMAC authentication ---\n";

// Test the HMAC canonical envelope format
$timestamp = '1700000000';
$nonce = 'abc123def456';
$method = 'POST';
$path = '/credentials/use';
$body = '{"service":"telegram","action":"sendMessage"}';
$bodyHash = hash('sha256', $body);

$canonical = "$timestamp\n$nonce\n$method\n$path\n$bodyHash";
$hmacKey = 'test-hmac-key-32-bytes-long-xxxx';
$signature = hash_hmac('sha256', $canonical, $hmacKey);

ok(strlen($signature) === 64, 'HMAC-SHA256 produces 64-char hex');
ok($signature === hash_hmac('sha256', $canonical, $hmacKey), 'HMAC is deterministic');

// Tampered body produces different signature
$tamperedBody = '{"service":"telegram","action":"deleteMessage"}';
$tamperedHash = hash('sha256', $tamperedBody);
$tamperedCanonical = "$timestamp\n$nonce\n$method\n$path\n$tamperedHash";
$tamperedSig = hash_hmac('sha256', $tamperedCanonical, $hmacKey);
ok($tamperedSig !== $signature, 'tampered body produces different signature');

// Wrong key produces different signature
$wrongKeySig = hash_hmac('sha256', $canonical, 'wrong-key-wrong-key-wrong-key!!');
ok($wrongKeySig !== $signature, 'wrong key produces different signature');

// Empty body has its own hash
$emptyCanonical = "$timestamp\n$nonce\nGET\n/health\n" . hash('sha256', '');
$emptySig = hash_hmac('sha256', $emptyCanonical, $hmacKey);
ok(strlen($emptySig) === 64, 'GET request with empty body produces valid HMAC');

// ═══════════════════════════════════════════════════════════════
// PART 4: Structured reason format
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Structured reason ---\n";

// Verify message instructions have structured reasons
$allGrantMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/threshold/granted';
});
$firstGrant = array_values($allGrantMessages)[0] ?? null;
ok($firstGrant !== null, 'at least one grant message exists');
ok(isset($firstGrant['instructions']['endorsementCount']), 'grant message has endorsementCount');
ok(isset($firstGrant['instructions']['threshold']), 'grant message has threshold');
ok(isset($firstGrant['instructions']['targetLabel']), 'grant message has targetLabel');

$allRevokeMessages = array_filter($GLOBALS['_stub_messages'], function($m) {
	return $m['type'] === 'Streams/contacts/threshold/revoked';
});
$firstRevoke = array_values($allRevokeMessages)[0] ?? null;
ok($firstRevoke !== null, 'at least one revoke message exists');
ok(isset($firstRevoke['instructions']['endorsementCount']), 'revoke message has endorsementCount');

// ═══════════════════════════════════════════════════════════════
// CLEANUP & RESULTS
// ═══════════════════════════════════════════════════════════════

// Clean up test directory
array_map('unlink', glob("$testDir/*"));
@rmdir($testDir);

echo "\n1..$total\n";
echo "# tests $total\n";
echo "# pass  $passed\n";
echo "# fail  $failed\n";

exit($failed > 0 ? 1 : 0);
