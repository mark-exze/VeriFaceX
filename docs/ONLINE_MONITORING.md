# Direct online camera operation

Set `CLOUD_BROWSER_MONITORING_ENABLED=true` and `PHONE_FACE_ENROLLMENT_ENABLED=true` on the existing HTTPS Render service. Set `HYBRID_ENABLED=false` and `HYBRID_BIOMETRIC_SYNC_ENABLED=false` for online-only operation. Aiven remains the single authoritative database; no XAMPP or Windows synchronization task is required to use the online portal.

Before enabling capture, apply only the approved additive migration `2026_11_09_000002_add_encrypted_cloud_evidence.php` to Aiven. It adds nullable encrypted snapshot columns to both evidence tables. Existing local paths and historical rows remain supported. New cloud snapshots are encrypted using the existing stable APP_KEY and stored in Aiven, never Render's ephemeral filesystem. Keep APP_KEY unchanged. Templates are also encrypted for new cloud writes. Evidence retains its existing 30-day expiry and administrator-only image endpoints.

Render Free without Shell: for the specifically approved deployment set `RUN_APPROVED_CLOUD_EVIDENCE_MIGRATION=true`. Startup runs only this exact migration after production validation and config caching, fails closed with a credential-free error, and does not run unrelated migrations. Remove the flag after successful deployment. Laravel records completion so subsequent restarts do not reapply it.

Open the deployed Instructor portal → Live Monitoring on the classroom computer. Select separate USB/browser-accessible cameras for Camera A and Camera B and grant camera permission. The existing browser recognition/counting algorithms run on that computer; authenticated HTTPS requests save verification, attendance, occupancy and evidence directly to Aiven. Administrator monitoring uses existing authenticated polling. Students may enroll from their phones after consent. Existing ownership, consent, CSRF and role checks continue to apply.

Render cannot physically access classroom USB cameras. The monitoring browser must remain open, connected and awake. A closed/sleeping browser cannot count people. This mode does not queue offline events; connectivity failures must be shown and retried through the existing controls. No remote video-streaming service is introduced. Free Render cold starts and request latency still need pilot testing.

Run the existing Laravel scheduler against the cloud database for retention and background notifications. Render Free does not supply a persistent scheduler process; arrange an approved scheduler before relying on timely cleanup/notifications. Expired evidence is inaccessible even before scheduled cleanup, but stored bytes require retention cleanup. Monitor Aiven storage usage during the pilot, especially evidence images.

Rollback: disable `CLOUD_BROWSER_MONITORING_ENABLED`; do not drop evidence columns containing records. Hybrid flags remain a separate optional architecture and are not required by the online portal.
