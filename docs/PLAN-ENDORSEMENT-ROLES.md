# Plan: Endorsement-Based Roles with Cascade Revocation

Patches to the Users and Streams plugins that add endorsement-threshold role management, cascade revocation, and a full audit trail. All role changes — manual, endorsement-triggered, and cascade — post to the existing `Streams/contacts` stream with the actor and reason recorded.

## What exists today

**Users plugin:**
- `Users_Contact::addContact($userId, $label, $contactUserId, ...)` — grants a role. Fires `Users/Contact/addContact` before/after events. The "after" event exists but doesn't pass `$asUserId`.
- `Users_Contact::removeContact($userId, $label, $contactUserId, ...)` — revokes a role. Fires `Users/Contact/removeContact` "before" event. No "after" event.
- `Users_Label::canGrantLabel()`, `canRevokeLabel()` — config-driven role hierarchy.
- `Users_Referred` — tracks who referred whom, with points and qualification threshold. Keyed on `(userId, toCommunityId, referredByUserId)`. Supports multiple referrers per user per community.

**Streams plugin:**
- `Streams/after/Users_Contact_saveExecute` — posts `Streams/contacts/inserted` message to `Streams/contacts` stream (published by community). Instructions include the contact data but not who did it or why.
- `Streams/after/Users_Contact_removeExecute` — posts `Streams/contacts/removed` message. Same gap: no actor, no reason.
- `Streams/before/Users_Contact_saveExecute` and `removeExecute` — exist, used for access control and caching.

## What's missing

1. **No `$asUserId` in audit messages.** The Db-layer hooks (`saveExecute`, `removeExecute`) fire below the application layer where `$asUserId` is known. The messages record what changed but not who changed it.

2. **No "after" event on `removeContact`.** `addContact` fires `Users/Contact/addContact` "after" with full context. `removeContact` fires only "before." The cascade system needs to react after a role is removed.

3. **No endorsement threshold logic.** Nothing counts endorsers for a role or auto-grants when count reaches N.

4. **No cascade revocation.** Nothing checks downstream endorsements when someone loses a role.

5. **No reason field.** Messages don't distinguish manual grants from endorsement-triggered grants from cascade revocations.

## The patch (three parts)

### Part 1: Users plugin — plumbing

**1a. Add "after" event to `removeContact`.**

In `Users_Contact::removeContact()`, after `$contact->remove()` succeeds, fire:

```php
Q::event('Users/Contact/removeContact',
    @compact('userId', 'label', 'contactUserId', 'asUserId'),
    'after'
);
```

This is the missing hook that the cascade system and the audit trail both need. The "before" event already exists; this mirrors `addContact`'s pattern.

**1b. Pass `$asUserId` through `Streams::$cache` for the Db-layer hooks.**

The `saveExecute` and `removeExecute` hooks fire at the Db layer where `$asUserId` isn't available. Two approaches:

- **Option A (cleaner):** In `addContact` and `removeContact`, before the save/remove call, set `Streams::$cache['contact_asUserId'] = $asUserId`. The Streams hooks read it.
- **Option B:** Post the audit message from the `Users/Contact/addContact` "after" and `Users/Contact/removeContact` "after" events instead of from the Db hooks. This means the message is posted from the application layer where `$asUserId` is known.

Option A is less disruptive — the existing Db hooks keep working, they just read one more cache key. Option B requires the Streams plugin to register handlers for the Users-level events, which is a new cross-plugin dependency.

Recommendation: **Option A.** Set `Streams::$cache['contact_asUserId']` and `Streams::$cache['contact_reason']` in `addContact`/`removeContact` before the database operation. The existing Streams Db hooks read them and include them in the message instructions.

**1c. Add `Users/endorsement` config section.**

New config keys in `Users/roles`:

```json
{
    "Users": {
        "endorsement": {
            "thresholds": {
                "Panel/signers": {
                    "requiredLabel": "Panel/owners",
                    "count": 2
                },
                "Panel/developers": {
                    "requiredLabel": "Panel/signers",
                    "count": 1
                },
                "Panel/auditors": {
                    "requiredLabel": "Panel/signers",
                    "count": 1
                }
            },
            "cascadeOnRevoke": true
        }
    }
}
```

Read as: "to get `Panel/signers`, you need at least 2 endorsements from people who hold `Panel/owners`." The config lives in the app's `config/app.json`, not in the Users plugin itself — the plugin provides the mechanism, the app sets the thresholds.

**1d. Add `Users_Endorsement` class.**

New class: `Users_Endorsement`. Not a new database table — it uses `Users_Referred` rows with a convention:

- `referredAction` = `'Users/endorse'`
- `referredType` = the target label (e.g. `'Panel/signers'`)
- `extra.endorserLabel` = the label the endorser held when endorsing (e.g. `'Panel/owners'`)

Static methods:

- `endorse($communityId, $endorserId, $endorseeId, $targetLabel)` — creates a `Users_Referred` row. Calls `recount()` after.
- `withdraw($communityId, $endorserId, $endorseeId, $targetLabel)` — removes the row. Calls `recount()` after.
- `recount($communityId, $endorseeId, $targetLabel)` — counts qualifying endorsers (those who still hold `requiredLabel`). If count >= threshold and user doesn't have the role, grants it via `Users_Contact::addContact` with reason `'endorsement_threshold'`. If count < threshold and user has the role, revokes it via `Users_Contact::removeContact` with reason `'endorsement_lost'`.
- `cascade($communityId, $userId, $lostLabel)` — called when `$userId` loses `$lostLabel`. Finds all `Users_Referred` rows where `referredByUserId = $userId` and `referredAction = 'Users/endorse'`. For each, calls `recount()` on the endorsee. If the recount causes a revocation, that revocation triggers this method again (recursion). Bounded because: roles are finite, each user can lose a role only once per cascade, and `removeContact` on an already-removed contact is a no-op.

### Part 2: Streams plugin — audit trail

**2a. Enrich existing `Streams/contacts` messages.**

Modify the two existing Db hooks to include `$asUserId` and `$reason` in the message instructions:

`Streams/after/Users_Contact_saveExecute.php`:
```php
$instructions = array('contact' => $contact->exportArray());
$asUserId = Q::ifset(Streams::$cache, 'contact_asUserId', null);
$reason = Q::ifset(Streams::$cache, 'contact_reason', 'manual');
if ($asUserId) {
    $instructions['byUserId'] = $asUserId;
}
$instructions['reason'] = $reason;
```

`Streams/after/Users_Contact_removeExecute.php` — same pattern.

This means every existing `Streams/contacts/inserted` and `Streams/contacts/removed` message now carries who did it and why. Existing consumers (avatar updates, etc.) ignore the new fields — no breaking change.

**2b. Add endorsement message types.**

New message types posted to `Streams/contacts` by the `Users_Endorsement` methods:

| Message type | When | Instructions |
|-------------|------|-------------|
| `Streams/contacts/endorsed` | `endorse()` called | `{ byUserId, endorseeId, targetLabel, endorserLabel, endorsementCount, threshold }` |
| `Streams/contacts/endorsement/withdrawn` | `withdraw()` called | `{ byUserId, endorseeId, targetLabel, endorsementCount, threshold }` |
| `Streams/contacts/threshold/granted` | `recount()` grants role | `{ endorseeId, targetLabel, endorsementCount, threshold, endorserIds }` |
| `Streams/contacts/threshold/revoked` | `recount()` revokes role | `{ endorseeId, targetLabel, endorsementCount, threshold, reason: 'endorsement_lost' }` |
| `Streams/contacts/cascade` | `cascade()` fires | `{ triggerUserId, lostLabel, affectedUserId, affectedLabel }` |

These post to the community's `Streams/contacts` stream, same as the existing contact messages. The full history is one stream: manual grants, endorsement events, threshold crossings, and cascades, all in chronological order.

**2c. Register message type config.**

In `Streams/types` config (or the app's config), register the new message types so they get proper descriptions and notification handling:

```json
{
    "Streams": {
        "types": {
            "Streams/contacts": {
                "messages": {
                    "Streams/contacts/endorsed": {
                        "description": "Someone endorsed a user for a role"
                    },
                    "Streams/contacts/endorsement/withdrawn": {
                        "description": "An endorsement was withdrawn"
                    },
                    "Streams/contacts/threshold/granted": {
                        "description": "A role was granted by endorsement threshold"
                    },
                    "Streams/contacts/threshold/revoked": {
                        "description": "A role was revoked — endorsement count dropped below threshold"
                    },
                    "Streams/contacts/cascade": {
                        "description": "A cascade revocation was triggered"
                    }
                }
            }
        }
    }
}
```

### Part 3: Hook wiring

**3a. `Users/Contact/removeContact` "after" → trigger cascade.**

Register a handler for the new "after" event on `removeContact`. When a contact is removed (someone loses a role), check if `Users/endorsement/cascadeOnRevoke` is configured and the removed label is a `requiredLabel` for any threshold. If so, call `Users_Endorsement::cascade()`.

This handler lives in the app (Panel) or could live in Users itself if endorsement is a core feature. For now, Panel registers it:

```php
// handlers/Panel/after/Users_Contact_removeContact.php
function Panel_after_Users_Contact_removeContact($params) {
    $communityId = $params['userId'];
    $label = $params['label'];
    $contactUserId = $params['contactUserId'];

    if (!Q_Config::get('Users', 'endorsement', 'cascadeOnRevoke', false)) {
        return;
    }

    Users_Endorsement::cascade($communityId, $contactUserId, $label);
}
```

**3b. `Users/Contact/addContact` "after" → recheck endorsements.**

When someone gains a role, they might now be a qualifying endorser for someone else. Recheck:

```php
// handlers/Panel/after/Users_Contact_addContact.php
function Panel_after_Users_Contact_addContact($params) {
    $contacts = $params['contacts'];
    foreach ($contacts as $contact) {
        Users_Endorsement::recheckAsEndorser(
            $contact->userId,      // communityId
            $contact->contactUserId, // the person who just gained a role
            $contact->label          // the role they gained
        );
    }
}
```

`recheckAsEndorser()` finds all `Users_Referred` rows where `referredByUserId = $userId` and the endorsement's `requiredLabel` matches the newly gained label. For each, calls `recount()`. If the endorsee now meets threshold, they get the role.

**3c. Re-entry guard.**

The cascade can trigger `addContact`/`removeContact` which trigger these hooks which can trigger more cascade. Guard with a static flag:

```php
class Users_Endorsement {
    static $cascading = false;

    static function cascade(...) {
        if (self::$cascading) return; // already in a cascade
        self::$cascading = true;
        try {
            // ... do the cascade
        } finally {
            self::$cascading = false;
        }
    }
}
```

This prevents infinite recursion while allowing the full cascade to complete. The cascade processes all affected users in one pass; if a recount triggers another removal, it's handled within the same cascade call via a queue, not via re-entrant hook firing.

## What the patch does NOT change

- `Users_Contact` table schema — no new columns. The contact row remains pure current state.
- `Users_Referred` table schema — no new columns. Endorsements use existing fields (`referredAction`, `referredType`, `extra`).
- `Streams/contacts` stream type — no schema change. New message types are added alongside existing ones.
- Existing `addContact`/`removeContact` behavior — the methods work exactly as before. The new functionality is in hooks that fire after.
- Existing Streams Db hooks — they keep working, they just include two more fields in the message instructions (`byUserId`, `reason`), which existing consumers ignore.

## Files changed

**Users plugin:**
- `classes/Users/Contact.php` — add "after" event to `removeContact()`, set `Streams::$cache` keys in both `addContact` and `removeContact`
- `classes/Users/Endorsement.php` — NEW: `endorse()`, `withdraw()`, `recount()`, `recheckAsEndorser()`, `cascade()`
- `config/plugin.json` — add `Users/endorsement` config section (empty defaults, app fills thresholds)

**Streams plugin:**
- `handlers/Streams/after/Users_Contact_saveExecute.php` — read `Streams::$cache['contact_asUserId']` and `contact_reason`, include in message instructions
- `handlers/Streams/after/Users_Contact_removeExecute.php` — same
- `config/plugin.json` — register new message types under `Streams/contacts`

**Panel app:**
- `config/app.json` — set endorsement thresholds for Panel roles
- `handlers/Panel/after/Users_Contact_removeContact.php` — NEW: trigger cascade on role removal
- `handlers/Panel/after/Users_Contact_addContact.php` — NEW: recheck endorsements when role is gained

## Test scenarios

1. **Manual grant:** Owner adds user as signer via Panel → `Streams/contacts/inserted` message with `byUserId` = owner, `reason` = 'manual'
2. **Endorsement grant:** Two owners endorse user for signer role → second endorsement crosses threshold → user auto-granted signer → `Streams/contacts/threshold/granted` message
3. **Endorsement withdraw:** One owner withdraws endorsement → count drops to 1 (below threshold of 2) → signer role revoked → `Streams/contacts/threshold/revoked` message
4. **Re-endorsement:** A different owner endorses → count back to 2 → signer role restored → `Streams/contacts/threshold/granted` message
5. **Cascade:** Owner A loses owner role → Owner A had endorsed user B for signer → recount B's endorsers → only 1 remaining → B loses signer → B had endorsed user C for developer → recount C → 0 endorsers → C loses developer. Three messages: cascade trigger for A, threshold/revoked for B, threshold/revoked for C.
6. **Cascade recovery:** Owner A regains owner role → A's endorsement of B is still in Users_Referred → recheck fires → B now has 2 endorsers again → B gets signer back → B's endorsement of C rechecked → C gets developer back.
7. **Manual override:** Admin manually grants a role that endorsement threshold would deny → the manual grant sticks. Endorsement recount only revokes roles it granted (roles with `reason` = `'endorsement_threshold'`), not manually granted ones.

Test 7 raises a design question: should the cascade system revoke a manually granted role if the endorser count drops? Or should manual grants be immune to cascade? I'd say manual grants should be immune — the `reason` field on the `Streams/contacts/inserted` message distinguishes them, and the recount logic skips contacts that were added with `reason` = `'manual'`.
