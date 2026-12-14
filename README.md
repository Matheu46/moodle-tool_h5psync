# tool_h5psync — H5P GitHub Sync for Moodle

Synchronize custom and third-party H5P libraries from GitHub Releases directly into Moodle's native H5P subsystem (`core_h5p`).

## Features

- **Dual package acquisition (`Auto`, `Asset only`, `Source zip`):**
  - **Release `.h5p` asset:** Downloads and installs `.h5p` assets attached to a GitHub Release (ideal for third-party libraries or libraries with a build step).
  - **Automatic source packaging:** If a release has no `.h5p` asset (e.g., pure JS/CSS libraries without build), downloads the release source zipball, reads `library.json`, filters out development files and non-whitelisted extensions, and packages a Moodle-valid `.h5p` archive automatically.
- **Multiple sync triggers:**
  - Scheduled task (`\tool_h5psync\task\sync_libraries_task`)
  - Admin UI dashboard (*Site administration → H5P → H5P GitHub Sync*)
  - CLI command (`php admin/tool/h5psync/cli/sync.php`)
  - Optional GitHub Webhook endpoint (`/admin/tool/h5psync/webhook.php`) with HMAC `X-Hub-Signature-256` verification and adhoc task queueing.
- **Extensible target architecture:** Built around `tool_h5psync\local\installer\installer_interface` and `installer_registry`, shipping with `core_h5p` support and ready to plug in `mod_hvp` in the future.
- **Private repositories:** Supports global and per-repository GitHub Personal Access Tokens (encrypted at rest via `\core\encryption`).

## CLI Usage

```bash
# List configured repositories
php admin/tool/h5psync/cli/sync.php --list

# Sync all enabled repositories
php admin/tool/h5psync/cli/sync.php

# Force re-install a specific repository
php admin/tool/h5psync/cli/sync.php --repo=owner/h5p-my-library --force
```

## Libraries with a Build Step (GitHub Action)

See [docs/github-action-release-h5p.yml](docs/github-action-release-h5p.yml) for a ready-to-use workflow that builds and attaches the `.h5p` asset automatically on every GitHub Release.
