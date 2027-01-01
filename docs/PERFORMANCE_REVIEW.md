# Performance review

## Implemented

- Docker Apache enables deflate and headers. HTML, JSON, CSS, JavaScript, SVG and model manifests receive text compression when negotiated by the client. Versioned `/build/assets/` files receive one-year immutable cache headers. Authenticated HTML/API responses are outside that cache rule.
- Vite builds separate reusable TensorFlow, face recognition, ONNX and barcode chunks. The measured Camera B entry bundle is approximately 28 KB before gzip, excluding its shared engines. Heavy inference libraries still require substantial downloads and processing. Production minification is supplied by Vite.
- Administrator live metrics combine four attendance aggregate queries into one and two occupancy sum queries into one. This removes four aggregate round trips per snapshot while retaining current database values.
- Occupancy history loads a bounded number of rows per session through eager loading. Current occupancy uses the latest saved event ID, including delayed arrivals. Summary queries select evidence metadata without encrypted image payloads.

## Follow-up optimizations

- Enrollment defers its face-recognition import until the enrollment dialog opens. ONNX runtime is imported when obstruction detection starts. The Vite manifest confirms these dynamic imports.
- Unchanged administrator monitoring snapshots return HTTP 304 when the authenticated client supplies the matching ETag. Each request still validates role and room access and computes current records. The response version excludes only its generation timestamp and includes the actor and full request URL. Changed records return a new body. No cross-user response store is introduced.
- Polling exposes `aria-busy` while loading. Existing server-rendered content supplies the initial view, and existing model-loading messages supply camera loading feedback.
- Seven landing/login PNGs now have lossless WebP variants with verified identical RGBA pixels. Combined image payload decreases from 14,013,630 to 8,858,092 bytes, a saving of 5,155,538 bytes. Original sources remain available. Evidence snapshots already use bounded JPEG output at existing quality settings.
- Public model/image paths receive one-hour cache headers with revalidation. Model files use stable paths, so they are deliberately excluded from the one-year immutable rule.
- Removed the unused five-row recent-attendance query from the student dashboard.
- Removed the unused `@zxing/browser` dependency after repository reference checks. The directly used `@zxing/library` decoder and barcode fixture tooling remain installed. npm also reconciled the lockfile's root Axios range with the existing package manifest.

## Existing controls retained

Search input debounce is 450 milliseconds. Administrator polling skips hidden pages and overlapping requests, preserves previous results on failure, and avoids rebuilding unchanged event rows. Occupancy polling serializes requests. Existing report/directory pagination, eager relationships, lazy-loaded team portraits, OPcache and constrained Apache workers remain in use.

## Deployment-dependent work

Load balancing requires additional application instances and a hosting plan that supports them. Aiven connection pooling requires a compatible provider-side configuration and connection budget. These have not been enabled. PDO persistent connections are not a substitute for a managed pool.

A CDN requires a chosen provider and domain configuration. Versioned asset cache headers are ready for an approved CDN. Private account, biometric, evidence and attendance responses must retain their access protections.

Additional indexes require production query plans and an approved additive migration. Existing indexes include session/observation, enrollment schedule, notification read state and other foreign keys. No production schema change is part of this optimization.

Live operational responses remain uncached to avoid stale authorization, attendance and consent. Cross-request query caching requires explicit invalidation before introduction. No new loading skeleton is added to server-rendered pages that already arrive with records.

## Validation limits

Automated validation uses isolated SQLite and synthetic data. Production gzip/cache headers, real MySQL query plans, browser model execution, Lighthouse, and before/after network timings require live acceptance. No Lighthouse score or real-camera performance improvement is claimed by the build output. Existing large shared ML-chunk warnings remain.
