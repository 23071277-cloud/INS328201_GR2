# Building-scope alert deployment runbook

This runbook covers the manual migration
`database/migrations/20261027_building_alert_scope.sql`.
It does not authorize or execute the migration. Obtain database-owner approval
before following the apply section.

## What was verified against `energy_dss`

The read-only preflight observed MariaDB 10.4.32, InnoDB for `alerts`,
`buildings`, and `apartments`; `buildings.id` and `alerts.apartment_id` are
`INT UNSIGNED`; and the existing `fk_alert_apartment` and
`uq_alert_dedupe(alert_rule_id, apartment_id, dedupe_meter_id,
billing_period_id)` are present. There are no triggers on `alerts` and no
orphan apartment, meter, or period references. `snapshot_json` is present.
All 38 base tables use InnoDB, so `mysqldump --single-transaction` can produce
a consistent transactional snapshot of the database.

Foreign-key dependents reference `alerts.id` (events, email notifications,
inspection cases, recommendations, and recommendation revisions). The
migration does not alter that primary key or those references. It does not
delete or rewrite existing alert, event, audit, recommendation, case, or
decision rows.

MariaDB DDL implicitly commits and the combined ALTER may rebuild/lock the
table. Treat the migration as non-transactional. Pause application writes and
coordinate maintenance; do not assume online DDL or rollback behavior.

## 1. Capture the read-only preflight baseline

Run from the project directory and retain the output outside the web root:

```powershell
Set-Location 'C:\xampp\htdocs\energy-dss5\energy-dss\energy-dss'
New-Item -ItemType Directory -Force -Path 'C:\EnergyDSS_Backups' | Out-Null
$preflight = 'C:\EnergyDSS_Backups\building_alert_preflight.json'
& 'C:\xampp\php\php.exe' 'tools\preflight_building_alert_scope.php' |
    Set-Content -LiteralPath $preflight -Encoding UTF8
if ($LASTEXITCODE -ne 0) { throw 'Preflight blocked deployment; do not continue.' }
Get-FileHash -LiteralPath $preflight -Algorithm SHA256
```

The preflight is SELECT/information-schema only. It must report
`READY_FOR_REVIEW`, target database `energy_dss`, no existing
`building_id`/new object names, intact legacy dedupe index, and zero orphan
references. If it reports any failure or unexpected object, stop and inspect
the database manually; do not rerun or partially adapt the migration.

Record and review the `baseline_row_counts` and
`dependent_alert_foreign_keys` from this report. Re-run immediately before
deployment after application writes have been paused.

## 2. Make and verify a backup

Use an authorized DBA account. The password prompt is interactive; do not put
passwords in command arguments, scripts, logs, `.env`, or this runbook.

```powershell
$stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$dump = "C:\EnergyDSS_Backups\energy_dss_before_building_alert_scope_$stamp.sql"
& 'C:\xampp\mysql\bin\mysqldump.exe' `
    --user=root --password `
    --single-transaction --quick --hex-blob `
    --routines --events --triggers `
    --default-character-set=utf8mb4 `
    --databases energy_dss `
    "--result-file=$dump"
if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed; do not deploy.' }
$file = Get-Item -LiteralPath $dump
if ($file.Length -lt 4096) { throw 'Backup is unexpectedly small; do not deploy.' }
if (-not (Select-String -LiteralPath $dump -SimpleMatch 'CREATE TABLE `alerts`' -Quiet)) {
    throw 'Backup does not contain the alerts table definition; do not deploy.'
}
Get-FileHash -LiteralPath $dump -Algorithm SHA256
```

Use the actual authorized account in place of `root` if required. Keep the
backup and hash in access-controlled storage outside the repository/web root.
The commands above verify a completed dump file and its contents, not
recoverability. Before calling the backup verified for production, rehearse a
restore on a separate, isolated MariaDB instance that cannot connect to or
overwrite `energy_dss`, then compare the restored table inventory and row
counts with the preflight manifest. No restore rehearsal was run as part of
this preparation.

## 3. Apply only after approval

Before applying, confirm all of the following:

- The DBA has approved the exact reviewed SQL and holds the verified backup.
- Application/background writers are paused using the project's approved
  maintenance procedure.
- The last preflight is clean and its JSON/hash are retained.
- No other operator is running DDL or writes against `energy_dss`.

Apply the SQL once, using the approved DBA method. Do not pipe it into a client
with automatic retry or `--force`. If any statement fails, stop immediately,
inspect `information_schema` and `SHOW CREATE TABLE alerts`, and prepare a
reviewed forward repair. Do not blindly rerun the file: MariaDB DDL may have
committed earlier portions already.

There is deliberately no automatic down migration. Once building alerts have
been written, dropping `building_id` would destroy their target scope. A
rollback after data generation requires a separately approved data-preserving
recovery plan, not `DROP COLUMN`.

## 4. Read-only post-migration checks

Before resuming application writes, run:

```powershell
& 'C:\xampp\php\php.exe' 'tests\building_alert_scope_post_migration_readonly_test.php'
if ($LASTEXITCODE -ne 0) { throw 'Post-migration check failed; keep writes paused.' }
& 'C:\xampp\php\php.exe' 'tests\building_anomaly_detection_readonly_test.php'
if ($LASTEXITCODE -ne 0) { throw 'Anomaly regression failed; keep writes paused.' }
```

The post-migration test is read-only. It verifies the FK, checks, unique index,
unambiguous alert scopes, and executes alert search, BQL dashboard summaries,
recommendation/decision queries, and Technician assignment/action worklists.
If actual building alerts exist, it also loads their details and recommendation
history. A clean run is required before application writes resume.

Compare the post-migration row counts for alerts, alert events/history,
`audit_logs`, cases, recommendations/revisions, decisions, and actions with the
saved preflight baseline. They must be unchanged before the application
resumes. Check the `energy_dss` target, the new foreign key/index/check
definitions, and application logs. Do not create a real alert as a smoke test.

## Current preparation status

The live preflight was run read-only and returned `READY_FOR_REVIEW`. No backup
was created, no migration was executed, and no existing business data was
modified. The post-migration test cannot pass until the approved migration is
applied.
