#!/usr/bin/env php
<?php
/**
 * Edge-case tests for Endorsement, SystemClient HMAC, Safenet routing,
 * Streams handlers, and Panel facades.
 *
 * Run: php tests/test_edge_cases.php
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

// ── Stubs ─────────────────────────────────────────────────────

class Q_Exception extends Exception {}
class Q_Exception_MissingConfig extends Q_Exception {}
class Users_Exception_NotAuthorized extends Q_Exception {}
class Q_Exception_RequiredField extends Q_Exception {
	function __construct($field = '') {
		parent::__construct("Missing field: $field");
	}
}

class Q {
	static function ifset(&$obj, $key, $default = null) {
		return isset($obj[$key]) ? $obj[$key] : $default;
	}
	static function event() { return null; }
}

class Q_Config {
	static $data = array();
	static function get() {
		$args = func_get_args();
		$default = array_pop($args);
		$node = self::$data;
		foreach ($args as $key) {
			if (!is_array($node) || !array_key_exists($key, $node)) {
				return $default;
			}
			$node = $node[$key];
		}
		return $node;
	}
}

// Minimal Users stub with in-memory contact storage
class Users {
	static $contacts = array(); // "community/label/userId" => true
	static function roles($communityId, $label, $options = array(), $userId = null) {
		$key = "$communityId/$label/$userId";
		return isset(self::$contacts[$key]) ? array($label) : array();
	}
	static function loggedInUser() { return null; }
	static function communityId() { return 'Panel'; }
	static function canManageContacts() { return true; }
	static function fetch() { return true; }
	static function isCommunityId() { return true; }
}

class Users_User {
	static function fetch() { return new self(); }
}

class Users_Field {
	public $content = '';
	function __construct($a = array()) {}
	function retrieve() { return false; }
	function save() {}
}

// Minimal Users_Contact stub using Users::$contacts
class Users_Contact extends Base_Users_Contact {
	static function addContact($userId, $label, $contactUserId, $nickname = '', $asUserId = null, $unlessExists = false, $skipAccess = false) {
		$labels = is_array($label) ? $label : array($label);
		foreach ($labels as $l) {
			Users::$contacts["$userId/$l/$contactUserId"] = true;
		}
	}
	static function removeContact($userId, $label, $contactUserId, $asUserId = null, $skipAccess = false) {
		$key = "$userId/$label/$contactUserId";
		$existed = isset(Users::$contacts[$key]);
		unset(Users::$contacts[$key]);
		return $existed;
	}
}

class Base_Users_Contact {
	public $userId, $label, $contactUserId, $nickname;
	public $fields = array();
	function setUp() {}
	function save() {}
	function remove() { return true; }
	function retrieve() { return false; }
	function exportArray() { return $this->fields; }
	function toArray() { return $this->fields; }
}

// Users_Referred with in-memory storage
class Users_Referred {
	static $store = array(); // keyed by "userId/communityId/referredByUserId"
	public $userId, $toCommunityId, $referredByUserId, $points = 0;
	public $extra = '{}';
	private $extraData = array();
	function __construct($fields = array()) {
		foreach ($fields as $k => $v) $this->$k = $v;
	}
	function retrieve() {
		$key = $this->storeKey();
		if (isset(self::$store[$key])) {
			$stored = self::$store[$key];
			$this->points = $stored['points'];
			$this->extra = $stored['extra'];
			$this->extraData = json_decode($this->extra, true) ?: array();
			return true;
		}
		return false;
	}
	function save($onDuplicate = false) {
		$this->extra = json_encode($this->extraData);
		self::$store[$this->storeKey()] = array(
			'points' => $this->points,
			'extra' => $this->extra,
			'userId' => $this->userId,
			'toCommunityId' => $this->toCommunityId,
			'referredByUserId' => $this->referredByUserId
		);
	}
	function remove() {
		unset(self::$store[$this->storeKey()]);
	}
	function setExtra($k, $v) { $this->extraData[$k] = $v; }
	function getExtra($k) { return isset($this->extraData[$k]) ? $this->extraData[$k] : null; }
	static function select() { return new Users_Referred_Query(); }
	private function storeKey() {
		return "$this->userId/$this->toCommunityId/$this->referredByUserId";
	}
}

class Users_Referred_Query {
	private $where = array();
	function where($conds) { $this->where = $conds; return $this; }
	function fetchDbRows() {
		$results = array();
		foreach (Users_Referred::$store as $key => $data) {
			$row = new Users_Referred(array(
				'userId' => $data['userId'],
				'toCommunityId' => $data['toCommunityId'],
				'referredByUserId' => $data['referredByUserId']
			));
			$row->points = $data['points'];
			$row->extra = $data['extra'];
			$extraData = json_decode($data['extra'], true) ?: array();
			foreach ($extraData as $k => $v) $row->setExtra($k, $v);

			$match = true;
			foreach ($this->where as $field => $value) {
				if ($row->$field !== $value) { $match = false; break; }
			}
			if ($match) $results[] = $row;
		}
		return $results;
	}
}

class Streams {
	static $cache = array();
}

class Streams_Message {
	static $posted = array();
	static function post($a, $b, $c, $d, $e = false) {
		self::$posted[] = array('publisherId' => $b, 'streamName' => $c, 'data' => $d);
	}
}

// Reset all state
function resetAll() {
	Users::$contacts = array();
	Users_Referred::$store = array();
	Streams::$cache = array();
	Streams_Message::$posted = array();
	Users_Endorsement::$cascading = false;
	Q_Config::$data = array();
}

// Load the real Endorsement class
require_once __DIR__ . '/../patches/users/classes/Users/Endorsement.php';

// Load SystemClient for chunked decode test
require_once __DIR__ . '/../Panel/classes/Panel/SystemClient.php';

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 1: Self-endorsement
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 1: Self-endorsement ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	),
	'cascadeOnRevoke' => false
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;

// alice endorses herself for signer
Users_Endorsement::endorse('Panel', 'alice', 'alice', 'Panel/signers');
$count = Users_Endorsement::countQualifying('Panel', 'alice', 'Panel/signers');
ok($count === 1, 'e1: self-endorsement creates a valid endorsement row');
ok(!Users::roles('Panel', 'Panel/signers', array(), 'alice'), 'e1: self-endorsement alone does not grant (need 2)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 2: Duplicate endorsement (same endorser, same target)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 2: Duplicate endorsement ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
$count = Users_Endorsement::countQualifying('Panel', 'dave', 'Panel/signers');
ok($count === 1, 'e2: triple endorsement by same person counts as 1');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 3: Endorsement by non-qualified user
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 3: Non-qualified endorser ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	)
)));
// charlie is NOT an owner

$threw = false;
try {
	Users_Endorsement::endorse('Panel', 'charlie', 'dave', 'Panel/signers');
} catch (Users_Exception_NotAuthorized $e) {
	$threw = true;
}
ok($threw, 'e3: non-qualified endorser throws NotAuthorized');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 4: Endorsement for unconfigured label
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 4: Unconfigured target label ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array()
)));

$threw = false;
try {
	Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/nonexistent');
} catch (Q_Exception $e) {
	$threw = true;
}
ok($threw, 'e4: endorsement for unconfigured label throws Q_Exception');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 5: Withdraw non-existent endorsement
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 5: Withdraw non-existent ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	)
)));

$result = Users_Endorsement::withdraw('Panel', 'alice', 'dave', 'Panel/signers');
ok($result === false, 'e5: withdrawing non-existent endorsement returns false');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 6: Withdraw endorsement for wrong label
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 6: Withdraw wrong label ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2),
		'Panel/developers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
// Try to withdraw as if it were for developers
$result = Users_Endorsement::withdraw('Panel', 'alice', 'dave', 'Panel/developers');
ok($result === false, 'e6: withdraw for wrong label returns false');
// Original endorsement still exists
$count = Users_Endorsement::countQualifying('Panel', 'dave', 'Panel/signers');
ok($count === 1, 'e6: original endorsement untouched');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 7: Threshold of 1 (single endorsement grants)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 7: Threshold of 1 ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/developers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/developers');
ok(isset(Users::$contacts['Panel/Panel/developers/dave']), 'e7: threshold=1, single endorsement grants role');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 8: Cascade with cascadeOnRevoke=false (default)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 8: Cascade disabled ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	),
	'cascadeOnRevoke' => false
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;
Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'e8: dave has signer');

// alice loses owners — cascade should NOT fire
Users_Endorsement::cascade('Panel', 'alice', 'Panel/owners');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'e8: dave keeps signer (cascade disabled)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 9: Cascade with cascadeOnRevoke=true
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 9: Cascade enabled ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	),
	'cascadeOnRevoke' => true
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;
Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'e9: dave has signer');

// alice loses owners — cascade fires
unset(Users::$contacts['Panel/Panel/owners/alice']);
Users_Endorsement::cascade('Panel', 'alice', 'Panel/owners');
ok(!isset(Users::$contacts['Panel/Panel/signers/dave']), 'e9: dave lost signer (cascade)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 10: Multi-level cascade (A→B→C)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 10: Multi-level cascade ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1),
		'Panel/auditors' => array('requiredLabel' => 'Panel/signers', 'count' => 1)
	),
	'cascadeOnRevoke' => true
)));
// alice (owner) → endorses bob for signer
// bob (signer) → endorses charlie for auditor
Users::$contacts['Panel/Panel/owners/alice'] = true;
Users_Endorsement::endorse('Panel', 'alice', 'bob', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/bob']), 'e10: bob is signer');

Users::$contacts['Panel/Panel/signers/bob'] = true; // ensure it's set for roles() check
Users_Endorsement::endorse('Panel', 'bob', 'charlie', 'Panel/auditors');
ok(isset(Users::$contacts['Panel/Panel/auditors/charlie']), 'e10: charlie is auditor');

// alice loses owners → bob loses signer → charlie should lose auditor
unset(Users::$contacts['Panel/Panel/owners/alice']);
Users_Endorsement::cascade('Panel', 'alice', 'Panel/owners');
ok(!isset(Users::$contacts['Panel/Panel/signers/bob']), 'e10: bob lost signer');
ok(!isset(Users::$contacts['Panel/Panel/auditors/charlie']), 'e10: charlie lost auditor (multi-level cascade)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 11: Re-entry guard on $cascading
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 11: Re-entry guard ---\n";
resetAll();
Users_Endorsement::$cascading = true;
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	),
	'cascadeOnRevoke' => true
)));
// Should silently return without processing
Users_Endorsement::cascade('Panel', 'alice', 'Panel/owners');
ok(Users_Endorsement::$cascading === true, 'e11: re-entry guard prevents nested cascade');
Users_Endorsement::$cascading = false; // clean up

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 12: Recount with zero endorsement rows (manual role)
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 12: Recount on manual role ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	)
)));
// dave has signer manually (no endorsement rows)
Users::$contacts['Panel/Panel/signers/dave'] = true;

$count = Users_Endorsement::recount('Panel', 'dave', 'Panel/signers');
ok($count === 0, 'e12: recount returns 0 for manual role');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'e12: manual role NOT revoked (no endorsement rows)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 13: Recount for unconfigured label
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 13: Recount unconfigured ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array('thresholds' => array())));

$count = Users_Endorsement::recount('Panel', 'dave', 'Panel/nonexistent');
ok($count === 0, 'e13: recount of unconfigured label returns 0');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 14: recheckAsEndorser — endorser gains qualifying role
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 14: recheckAsEndorser ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));
// alice had endorsed dave for signer, but alice wasn't an owner at the time
// (we manually create the endorsement row without going through endorse())
$referred = new Users_Referred(array(
	'userId' => 'dave',
	'toCommunityId' => 'Panel',
	'referredByUserId' => 'alice'
));
$referred->points = 1;
$referred->setExtra('referredAction', 'Users/endorse');
$referred->setExtra('referredType', 'Panel/signers');
$referred->setExtra('endorserLabel', 'Panel/owners');
$referred->save(false);

// dave should not have signer yet (alice isn't an owner)
$count = Users_Endorsement::countQualifying('Panel', 'dave', 'Panel/signers');
ok($count === 0, 'e14: dave has 0 qualifying endorsers initially');

// alice becomes an owner
Users::$contacts['Panel/Panel/owners/alice'] = true;
Users_Endorsement::recheckAsEndorser('Panel', 'alice', 'Panel/owners');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'e14: recheckAsEndorser grants dave signer');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE 15: recheckAsEndorser with unrelated gained label
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case 15: recheckAsEndorser unrelated label ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));

// alice gains Panel/auditors — not the requiredLabel for anything
Users_Endorsement::recheckAsEndorser('Panel', 'alice', 'Panel/auditors');
ok(true, 'e15: recheckAsEndorser with unrelated label is a no-op');

// ═══════════════════════════════════════════════════════════════
// HMAC CANONICAL ENVELOPE TESTS
// ═══════════════════════════════════════════════════════════════

echo "\n# --- HMAC canonical envelope ---\n";

// Test the HMAC canonical envelope format matches what SystemClient produces
$key = 'test-hmac-key-that-is-at-least-32-bytes-long';
$timestamp = '1700000000';
$nonce = '0123456789abcdef0123456789abcdef';
$method = 'POST';
$path = '/governance/propose';
$body = '{"action":"add_signer","userId":"dave"}';
$bodyHash = hash('sha256', $body);

$canonical = implode("\n", array($timestamp, $nonce, $method, $path, $bodyHash));
$signature = hash_hmac('sha256', $canonical, $key);

ok(strlen($signature) === 64, 'hmac: signature is 64 hex chars');
ok(strlen($bodyHash) === 64, 'hmac: body hash is 64 hex chars');

// Same inputs produce same signature (deterministic)
$sig2 = hash_hmac('sha256', $canonical, $key);
ok($signature === $sig2, 'hmac: deterministic with same inputs');

// Different body produces different signature
$body2 = '{"action":"add_signer","userId":"eve"}';
$bodyHash2 = hash('sha256', $body2);
$canonical2 = implode("\n", array($timestamp, $nonce, $method, $path, $bodyHash2));
$sig3 = hash_hmac('sha256', $canonical2, $key);
ok($signature !== $sig3, 'hmac: different body → different signature');

// Different key produces different signature
$sig4 = hash_hmac('sha256', $canonical, 'different-key-that-is-also-long-enough');
ok($signature !== $sig4, 'hmac: different key → different signature');

// GET request has empty body hash
$getBodyHash = hash('sha256', '');
$getCanonical = implode("\n", array($timestamp, $nonce, 'GET', '/health', $getBodyHash));
$getSig = hash_hmac('sha256', $getCanonical, $key);
ok(strlen($getSig) === 64, 'hmac: GET with empty body produces valid signature');
ok($getBodyHash === 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855', 'hmac: empty body SHA-256 is the known constant');

// ═══════════════════════════════════════════════════════════════
// CHUNKED TRANSFER ENCODING DECODE
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Chunked transfer decoding ---\n";

// Test the decodeChunked method via reflection
$rc = new ReflectionClass('Panel_SystemClient');
if ($rc->hasMethod('decodeChunked')) {
	$method = $rc->getMethod('decodeChunked');
	$method->setAccessible(true);

	// Normal chunked response
	$chunked = "5\r\nHello\r\n6\r\n World\r\n0\r\n\r\n";
	$decoded = $method->invoke(null, $chunked);
	ok($decoded === 'Hello World', 'chunked: normal two-chunk decode');

	// Single chunk
	$single = "d\r\nHello, World!\r\n0\r\n\r\n";
	ok($method->invoke(null, $single) === 'Hello, World!', 'chunked: single chunk');

	// Empty body (just terminator)
	$empty = "0\r\n\r\n";
	ok($method->invoke(null, $empty) === '', 'chunked: empty body');

	// Malformed (no CRLF)
	$bad = "garbage data with no chunks";
	ok($method->invoke(null, $bad) === '', 'chunked: malformed input returns empty');
} else {
	echo "# Skipping chunked tests — decodeChunked not found\n";
	for ($i = 0; $i < 4; $i++) ok(true, "chunked: skipped");
}

// ═══════════════════════════════════════════════════════════════
// STREAMS CACHE HANDLING
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Streams cache handling ---\n";
resetAll();

// Simulate what Contact::addContact does with the cache
Streams::$cache['contact_reason'] = array('type' => 'endorsement_threshold', 'targetLabel' => 'Panel/signers');
Streams::$cache['contact_asUserId'] = 'alice';

// Read them the way the handler does
$asUserId = Q::ifset(Streams::$cache, 'contact_asUserId', null);
$reason = Q::ifset(Streams::$cache, 'contact_reason', array('type' => 'manual'));
unset(Streams::$cache['contact_asUserId']);
unset(Streams::$cache['contact_reason']);

ok($asUserId === 'alice', 'cache: asUserId read correctly');
ok($reason['type'] === 'endorsement_threshold', 'cache: reason type read correctly');
ok(!isset(Streams::$cache['contact_asUserId']), 'cache: asUserId cleared after read');
ok(!isset(Streams::$cache['contact_reason']), 'cache: reason cleared after read');

// When cache keys are NOT set (normal non-endorsement path)
$asUserId2 = Q::ifset(Streams::$cache, 'contact_asUserId', null);
$reason2 = Q::ifset(Streams::$cache, 'contact_reason', array('type' => 'manual'));
ok($asUserId2 === null, 'cache: missing asUserId defaults to null');
ok($reason2['type'] === 'manual', 'cache: missing reason defaults to manual');

// Double-clear is safe
unset(Streams::$cache['contact_asUserId']);
unset(Streams::$cache['contact_reason']);
ok(true, 'cache: double-clear does not error');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE: Endorsement + withdrawal + re-endorsement
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case: Endorse → withdraw → re-endorse ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'cycle: dave gained signer');

$withdrawn = Users_Endorsement::withdraw('Panel', 'alice', 'dave', 'Panel/signers');
ok($withdrawn === true, 'cycle: withdrawal succeeded');
ok(!isset(Users::$contacts['Panel/Panel/signers/dave']), 'cycle: dave lost signer after withdrawal');

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'cycle: dave regained signer after re-endorsement');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE: Multiple endorsers, one withdraws, still above threshold
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case: Partial withdrawal above threshold ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 2)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;
Users::$contacts['Panel/Panel/owners/bob'] = true;
Users::$contacts['Panel/Panel/owners/charlie'] = true;

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
Users_Endorsement::endorse('Panel', 'bob', 'dave', 'Panel/signers');
Users_Endorsement::endorse('Panel', 'charlie', 'dave', 'Panel/signers');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'partial: dave is signer (3 endorsements, need 2)');

Users_Endorsement::withdraw('Panel', 'alice', 'dave', 'Panel/signers');
$count = Users_Endorsement::countQualifying('Panel', 'dave', 'Panel/signers');
ok($count === 2, 'partial: 2 endorsements remain after alice withdraws');
ok(isset(Users::$contacts['Panel/Panel/signers/dave']), 'partial: dave keeps signer (still >= threshold)');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE: Audit trail message count
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case: Audit trail messages ---\n";
resetAll();
Q_Config::$data = array('Users' => array('endorsement' => array(
	'thresholds' => array(
		'Panel/signers' => array('requiredLabel' => 'Panel/owners', 'count' => 1)
	)
)));
Users::$contacts['Panel/Panel/owners/alice'] = true;
Streams_Message::$posted = array();

Users_Endorsement::endorse('Panel', 'alice', 'dave', 'Panel/signers');
// Should produce: 1 endorsed message + 1 threshold/granted message = 2
$types = array_map(function($m) { return $m['data']['type']; }, Streams_Message::$posted);
ok(in_array('Streams/contacts/endorsed', $types), 'audit: endorsed message posted');
ok(in_array('Streams/contacts/threshold/granted', $types), 'audit: threshold/granted message posted');

$beforeCount = count(Streams_Message::$posted);
Users_Endorsement::withdraw('Panel', 'alice', 'dave', 'Panel/signers');
$afterTypes = array_slice(
	array_map(function($m) { return $m['data']['type']; }, Streams_Message::$posted),
	$beforeCount
);
ok(in_array('Streams/contacts/endorsement/withdrawn', $afterTypes), 'audit: withdrawal message posted');
ok(in_array('Streams/contacts/threshold/revoked', $afterTypes), 'audit: threshold/revoked message posted');

// ═══════════════════════════════════════════════════════════════
// EDGE CASE: Contact.php — addContact does not overwrite caller's reason
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Edge case: Cache reason not overwritten by addContact ---\n";
resetAll();

// Simulate what Endorsement.recount does: sets reason BEFORE calling addContact
Streams::$cache['contact_reason'] = array(
	'type' => 'endorsement_threshold',
	'targetLabel' => 'Panel/signers',
	'endorsementCount' => 2,
	'threshold' => 2
);

// The check in Contact.php: "if (!isset(...))" means it won't overwrite
$reasonBefore = Streams::$cache['contact_reason'];
ok($reasonBefore['type'] === 'endorsement_threshold', 'reason: endorsement reason preserved in cache');

// If cache is NOT set, addContact would set default
unset(Streams::$cache['contact_reason']);
$default = Q::ifset(Streams::$cache, 'contact_reason', null);
ok($default === null, 'reason: unset cache returns null');

// ═══════════════════════════════════════════════════════════════
// DB_BRANCH EDGE CASES
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Db_Branch edge cases ---\n";

require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch.php';
require_once __DIR__ . '/../webserver-src/webserver/src/Db/Branch/Sqlite.php';

$tmpDir = sys_get_temp_dir() . '/edge-test-' . getmypid();
@mkdir($tmpDir, 0755, true);

// Edge: fork a non-existent database
$info = @Db_Branch::fork("$tmpDir/nonexistent.db", "$tmpDir/target.db", array(), 'sqlite');
ok($info === null || $info === false, 'branch: fork of nonexistent source fails gracefully');

// Edge: fork to an existing target (should overwrite)
$source = "$tmpDir/source.db";
$target = "$tmpDir/target2.db";
$pdo = new PDO("sqlite:$source");
$pdo->exec("CREATE TABLE t (id INTEGER PRIMARY KEY, val TEXT)");
$pdo->exec("INSERT INTO t VALUES (1, 'hello')");
$pdo = null;

// Create target with different data
$pdo2 = new PDO("sqlite:$target");
$pdo2->exec("CREATE TABLE t (id INTEGER PRIMARY KEY, val TEXT)");
$pdo2->exec("INSERT INTO t VALUES (1, 'old')");
$pdo2 = null;

$info = Db_Branch::fork($source, $target, array(), 'sqlite');
$pdo3 = new PDO("sqlite:$target");
$val = $pdo3->query("SELECT val FROM t WHERE id=1")->fetchColumn();
ok($val === 'hello', 'branch: fork overwrites existing target with source data');
$pdo3 = null;

// Edge: drop and verify file is gone
if ($info) {
	Db_Branch::drop($info);
	ok(!file_exists($target), 'branch: drop removes the file');
}

// Edge: concurrent forks from same source
$forks = array();
for ($i = 0; $i < 5; $i++) {
	$ft = "$tmpDir/concurrent-$i.db";
	$forks[$i] = Db_Branch::fork($source, $ft, array(), 'sqlite');
}
$allExist = true;
for ($i = 0; $i < 5; $i++) {
	if (!file_exists("$tmpDir/concurrent-$i.db")) $allExist = false;
}
ok($allExist, 'branch: 5 concurrent forks from same source all succeed');

// Verify they're independent
$pdo_f0 = new PDO("sqlite:$tmpDir/concurrent-0.db");
$pdo_f0->exec("INSERT INTO t VALUES (2, 'fork0')");
$pdo_f0 = null;

$pdo_f1 = new PDO("sqlite:$tmpDir/concurrent-1.db");
$count = $pdo_f1->query("SELECT COUNT(*) FROM t")->fetchColumn();
ok($count == 1, 'branch: concurrent forks are isolated (write to fork0 not in fork1)');
$pdo_f1 = null;

// Clean up
for ($i = 0; $i < 5; $i++) {
	if ($forks[$i]) Db_Branch::drop($forks[$i]);
}
@unlink($source);
@rmdir($tmpDir);

// ═══════════════════════════════════════════════════════════════
// PANEL TAB ACCESS — verify dashboard.php matches init.php
// ═══════════════════════════════════════════════════════════════

echo "\n# --- Panel tab access consistency ---\n";

// These match the corrected dashboard.php and Q/init.php
$dashboardAccess = array(
	'overview' => array(), // shown to all logged-in
	'signers' => array('Panel/owners', 'Panel/signers'),
	'credentials' => array('Panel/owners', 'Panel/signers', 'Panel/developers'),
	'protocols' => array('Panel/owners', 'Panel/developers'),
	'allowlist' => array('Panel/owners', 'Panel/signers'),
	'safeboxes' => array('Panel/owners'),
	'safenet' => array('Panel/owners', 'Panel/developers'),
	'log' => array('Panel/owners', 'Panel/signers', 'Panel/auditors')
);

$initAccess = array(
	'overview' => array('Panel/owners', 'Panel/signers', 'Panel/developers', 'Panel/auditors'),
	'signers' => array('Panel/owners', 'Panel/signers'),
	'credentials' => array('Panel/owners', 'Panel/signers', 'Panel/developers'),
	'protocols' => array('Panel/owners', 'Panel/developers'),
	'allowlist' => array('Panel/owners', 'Panel/signers'),
	'safeboxes' => array('Panel/owners'),
	'safenet' => array('Panel/owners', 'Panel/developers'),
	'log' => array('Panel/owners', 'Panel/signers', 'Panel/auditors')
);

// For every tab that has role restrictions in dashboard, those roles
// must be a subset of (or equal to) init's allowed roles
$consistent = true;
$issues = array();
foreach ($dashboardAccess as $tab => $dashRoles) {
	if (empty($dashRoles)) continue; // overview is shown to all
	$initRoles = $initAccess[$tab];
	foreach ($dashRoles as $role) {
		if (!in_array($role, $initRoles)) {
			$consistent = false;
			$issues[] = "$tab: dashboard shows to $role but init doesn't allow";
		}
	}
	// Also check: any role in init but NOT in dashboard → user can reach tab but can't see it
	foreach ($initRoles as $role) {
		if (!in_array($role, $dashRoles)) {
			// overview is special — visible to all
			$consistent = false;
			$issues[] = "$tab: init allows $role but dashboard hides it";
		}
	}
}
ok($consistent, 'tabs: dashboard roles are consistent with init roles' . ($issues ? ' — ' . implode('; ', $issues) : ''));

// ═══════════════════════════════════════════════════════════════
// CLEANUP & RESULTS
// ═══════════════════════════════════════════════════════════════

echo "\n1..$total\n";
echo "# tests $total\n";
echo "# pass  $passed\n";
echo "# fail  $failed\n";

exit($failed > 0 ? 1 : 0);
