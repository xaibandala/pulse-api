# XAMPP database startup recovery

## Observed failure

The current `C:\xampp82\mysql\data\mysql_error.log` reports MariaDB 10.4.32, `Cannot find checkpoint record`, `Aria recovery failed`, failed Aria registration, and `Failed to initialize plugins` followed by abort. This explains the Start/Stop behavior in XAMPP. XAMPP labels its module MySQL, but this installation's engine is MariaDB.

Older log entries also contain InnoDB tablespace/LSN errors. Resolving the Aria startup failure does not prove those older databases are healthy. Preserve the original files and export important databases once startup is restored.

## Prepared repair

[Repair-XamppAria.ps1](../scripts/Repair-XamppAria.ps1) targets only the observed `C:\xampp82\mysql\data` directory. It refuses to run while a MySQL/MariaDB process exists. Without `-Apply` it only prints the plan.

With `-Apply`, it:

1. Copies the entire data directory (about 2.04 GiB at diagnosis) plus `my.ini` into a timestamped `C:\xampp82\mysql\recovery-backups` folder.
2. Verifies each copied file using SHA-256 before repairing anything.
3. Runs `aria_chk --recover` on each Aria `.MAI` table, falling back to `--safe-recover` if needed.
4. Runs read-only checks on the repaired tables and stops on errors.
5. Moves only numbered `aria_log.*` files into the backup quarantine directory after the checks pass. It preserves `aria_log_control`, InnoDB files and all database directories.

The backup requires at least the full data size plus repair workspace on the same drive. A failed backup stops the script before repair. A later repair failure can leave some Aria tables repaired; it stops without restarting the server and retains the complete original backup and detailed log. Do not keep retrying startup or remove InnoDB files in that situation.

## Run locally

Leave MySQL stopped in XAMPP. Open PowerShell as Administrator and run from the PulseAPI repository root:

```powershell
.\scripts\Repair-XamppAria.ps1
.\scripts\Repair-XamppAria.ps1 -Apply
```

The first command previews the target and plan. The second performs the backed-up repair. When it reports successful offline checks, click **Start** beside MySQL in XAMPP. Startup must still be verified from a new log entry and database connection; a successful repair command alone is not a complete health check.

This agent session can write only in the PulseAPI workspace, so it cannot apply this script to `C:\xampp82` directly. Original database files were not modified during the copied-table rehearsal. The user subsequently ran the script, the backup/offline checks completed, and the user started the service in XAMPP. SQL connectivity and PulseAPI's new database were verified; see [MYSQL_RUNTIME.md](MYSQL_RUNTIME.md).

## References

- [MariaDB aria_chk documentation](https://mariadb.com/docs/server/clients-and-utilities/aria-clients-and-utilities/aria_chk): offline repair and safe-recover options.
- [MariaDB Aria storage engine](https://mariadb.com/docs/server/server-usage/storage-engines/aria/aria-storage-engine): damaged Aria logs and recovery behavior.
- [MariaDB Aria FAQ](https://mariadb.com/docs/server/server-usage/storage-engines/aria/aria-faq): control-file preservation and log handling.
