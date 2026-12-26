# Tasks: lease-audit-pack-export

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 `GET /api/leases/audit-pack` (`LeaseAuditPackController`): signed-in, administration membership checked, lease outside it is "not found".
- [x] 1.3 `LeaseAuditPackExportRecorder` writes the export to the audit trail before the download is handed over.
- [x] 1.4 Unit tests for the three scenarios.
- [x] 2.1 "Export audit pack" action on the lease contract page (manifest header action, handler, nl and en strings).
