# Public source publication safeguards

This repository receives a reviewed source-only export from private development. Private Git history, credentials, databases, uploads, face records, logs, sessions, backups, internal handoff reports and personal portraits are excluded. Researcher portraits are replaced with the application logo.

Each update must pass a restricted source export, pinned binary checksums, contact/identifier fixture checks, Gitleaks credential scans, focused application tests, JavaScript tests, a production build, formatting and deployment checks before it is pushed here. Eligible new text source files publish automatically after the same checks. New images, binaries, datasets and files outside the eligible source directories require review. A failed check leaves the previous public version intact. Generated build files and installed dependencies are not published.

Tests and development seeders intentionally contain synthetic fixtures and development-only credentials. They are not production accounts; never use their passwords in production. Configure your own environment, sender and secrets outside Git.

Automated scanning is a safeguard, not a guarantee that every form of personal information can be recognized. Source changes and publication-policy changes still require review. Do not add real personal records or secrets.
