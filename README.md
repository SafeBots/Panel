# Safebox Panel

Per-organization governance UI for the Safebox Executor. A full Qbix Platform app using the Users plugin for authentication and roles, running inside a gVisor container on the Executor.

## What it does

The Panel is the infrastructure control plane for the entire Safebox — both the Executor (outer) and the org containers (inner). It manages governance, credentials, containers, models, workflows, tools, the egress allowlist, Safenet presence, and the audit trail. It talks to the Executor's System Component through a single HMAC-authenticated Unix socket.

The Panel never sees real API keys. When a credential is registered, the System Component encrypts it immediately with the org's HKDF-derived key. The Panel sees names and policies, not values. Bearer tokens can be auto-injected into container app.json files — the app developer never handles a secret.

## Tabs

| Tab | What it manages | Who uses it |
|-----|----------------|-------------|
| **Overview** | Executor + container health, pending proposals, resource usage | Everyone |
| **Signers** | M-of-N quorum members, roles, keys, proposal approval | Owners, Signers |
| **Credentials** | API keys, bearer tokens, token delivery (auto-inject or reveal) | Owners, Signers, Developers |
| **Protocols** | Executor Protocol containers + Safebox plugin protocols | Owners, Developers |
| **Allowlist** | Egress domain allowlist (M-of-N governed) | Owners, Signers |
| **Containers** | Org Safebox gVisor containers — apps, domains, start/stop, resources | Owners, Developers |
| **Store** | Models (download from Safecloud, ZFS datasets), content volumes | Owners, Developers |
| **Safenet** | Peer status, capability advertisement, model availability across network | Owners, Developers |
| **Workflows** | Safebox plugin workflows — registered, approved, running workloads | Owners, Developers, Auditors |
| **Tools** | Safebox plugin tools and capabilities — audit status, invocations | Owners, Developers, Auditors |
| **Log** | Governance + execution + credential + container audit trail | Owners, Signers, Auditors |

## Roles

Built on the Users plugin's label/role system:

| Role | Label | Access |
|------|-------|--------|
| Owner | `Panel/owners` | All tabs, full control |
| Signer | `Panel/signers` | Overview, Signers, Credentials, Allowlist, Log |
| Developer | `Panel/developers` | Overview, Credentials, Protocols, Containers, Store, Safenet, Workflows, Tools |
| Auditor | `Panel/auditors` | Overview, Workflows, Tools, Log (read-only) |

## Setup

The Panel is deployed as part of the Executor image. Each org gets its own instance in a gVisor container.

```bash
# 1. Clone with Platform submodule
git clone --recursive https://github.com/Safebots/Panel.git
cd Panel

# 2. Configure (copies local.sample/ to local/, renames MyApp references)
php scripts/Q/configure.php

# 3. Edit local/app.json:
#    - Set the SQLite database path
#    - Set the org ID
#    - Set the System Component socket path

# 4. Install (creates SQLite tables, initial roles)
php scripts/Q/install.php
```

## Architecture

```
┌─────────────────────────────────────────────────────┐
│  Executor host                                       │
│                                                     │
│  ┌───────────────────────────────────────────────┐  │
│  │  gVisor container (org-alpha Console)          │  │
│  │                                               │  │
│  │  Panel (Qbix Platform app)                    │  │
│  │    ├── Users plugin (auth, roles, sessions)   │  │
│  │    ├── Streams plugin (real-time updates)     │  │
│  │    ├── SQLite database (sessions, state)      │  │
│  │    └── SystemClient.php → Unix socket ────────┼──┤
│  │                                               │  │
│  │  No network. No credentials. Read-only image. │  │
│  └───────────────────────────────────────────────┘  │
│                                                     │
│  System Component (host process)                    │
│    ├── Credential proxy (encrypted .enc files)      │
│    ├── Governance API                               │
│    ├── Protocol dispatch                            │
│    └── Auth-rewriting proxy                         │
│                                                     │
│  safebox-keyd (TPM-sealed master → per-org keys)    │
│  Software Signer (structural invariant enforcer)    │
└─────────────────────────────────────────────────────┘
```

The Panel's only external communication is through `Panel_SystemClient`, which connects to the per-org Unix socket bind-mounted into the container. The System Component on the host handles everything else: credential encryption, governance verification, Protocol dispatch, egress.

## Database

SQLite, stored in the org's ZFS dataset at `/var/lib/safebox/console/<orgId>/panel.db`. The database holds:

- Users plugin tables (accounts, sessions, labels, roles)
- Streams plugin tables (real-time state)
- No credentials — those are in encrypted `.enc` files on the host

The database is org-scoped. Each org's Panel container has its own SQLite file. The gVisor container's `ReadWritePaths` is scoped to the org's ZFS dataset.

## Security properties

The Panel is a regular Qbix app in a gVisor container. Its security comes from the layers below it:

- **gVisor** intercepts all syscalls — no host kernel access
- **`icc: false`** — no container-to-container communication
- **No network** — the container has no IP connectivity
- **Read-only image** — the PHP code is on the Nix store, immutable
- **Credential proxy** — the Panel never holds real API keys
- **HMAC auth** — every System Component request is signed with the org's key

The worst case for a compromised Panel: the attacker can make System Component requests as this org, limited to the operations the System Component allows for Console sockets. They cannot read credentials, reach other orgs, reach the host kernel, or persist.

## License

Safebots Source-Available License v1.1. See [LICENSE](LICENSE). Earlier grants and third-party terms remain in effect.
