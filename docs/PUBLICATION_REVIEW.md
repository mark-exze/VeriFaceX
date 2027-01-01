# Public source publication review

This is a source-only export with a new Git history, not a copy of the private repository history.

## Excluded material

- Historical database dumps and all previous commits, branches, tags, issues and workflow artifacts.
- Local environment files, credentials, private certificates, backups, logs, sessions, uploaded faces, biometric records and runtime data.
- Internal operational handoff and historical audit reports.
- Researcher portraits and personal display names; logo placeholders are used instead.

## Review scope

The exported text files were checked for credential formats, private-key headers, embedded credentials, database dumps, personal contacts, local paths and runtime records. Matches in test fixtures, generic placeholders, third-party package attribution and model license notices were reviewed separately. Tests and seeders intentionally contain synthetic data and development-only credentials. These are not production records or credentials.

No automated scan can guarantee the absence of every possible secret. Do not add real data, credentials or private environment files. Configure production secrets outside Git and never deploy demo accounts.

## Validation before publication

- Gitleaks: no detected secrets in the sanitized source export.
- Additional checks: no embedded private keys, credential-bearing database URLs, personal workstation paths, phone numbers, or embedded biometric image payloads.
- Exact-export application checks: 13 tests, 989 assertions passed.
- JavaScript: 184 tests passed.
- Deployment startup checks: 12 tests passed.
- Edited PHP formatting and production frontend build passed. The build retains a large-chunk size warning.
