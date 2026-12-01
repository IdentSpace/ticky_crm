# Time entry transfers between Ticky CRM instances

Ticky CRM supports manual, one-way time entry transfers between two Nextcloud installations. Instance A sends completed local entries. Instance B imports them immediately when it can resolve the project and customer, or stores them in its pending imports queue.

## Set up the connection

1. In B, open **CRM settings → Time transfers → Import sources**. Add a source for A and copy the token shown after creation.
2. In A, open **CRM settings → Time transfers → Export targets**. Add B with its HTTPS Nextcloud base URL and the token from step 1. Include the Nextcloud installation subdirectory in the base URL when applicable.
3. Use **Test connection** in A. A successful response displays the Ticky CRM version running on B.
4. In A, create an export rule for a local customer, one of that customer's projects, and the saved export target. A rule selects entries using both the local customer ID and the local project ID.

Nextcloud administrators manage sources, targets, rules, and pending imports. B stores a SHA-256 hash of each randomly generated token. A stores the token encrypted with Nextcloud's crypto service and sends it from the server in an `Authorization: Bearer` header. B derives the source instance ID from that token. Renewing or revoking a token keeps the source ID and its mappings. After renewal, put the new token in A's existing export target.

For private test networks, A can explicitly allow one exact base URL through the Nextcloud local-address check. For example, run the following in A's Nextcloud installation for the local Docker setup. A still checks the TLS certificate, and the address and certificate must be usable from A's container.

```sh
php occ config:system:set ticky_crm_local_transfer_target --value=https://ticky-crm-dev-b-https
```

## Preview and send from A

In **Time tracking**, **Transfer data** appears when at least one export target is configured. Select a saved export rule to open its preview. The preview shows the target and the entries in the next batch. Each entry can be expanded to inspect its payload.

- A selects up to 100 eligible entries per batch, ordered by work date and then local entry ID. It includes completed local intervals and older entries that store a work date and a duration. Running timers, stopped timers awaiting completion, and imported entries are excluded.
- Entries with a payload already confirmed for the same target are skipped. Entries with new or changed payloads remain eligible. The preview indicates when another batch is available.
- On confirmation, A rebuilds the batch and checks the preview fingerprint. If the selection, payload, or target configuration has changed, it requires a fresh preview.
- A stores a confirmation only when B acknowledges every submitted ID. The success message reports how many entries were handed over and how many still need an assignment in B. Select **Done** to close the export.

## Import and assign entries in B

B uses the source instance ID and A's local entry ID as the external identity. A repeat updates the same booking or queued item. The external project ID is likewise scoped to the source instance. The project name provides context in the preview and queue.

When B has a project mapping, it first uses the preferred customer if that customer is linked to the local project. If the project has exactly one linked customer, B uses that customer. A project with multiple linked customers requires a preferred customer for automatic assignment. B queues entries when the mapping cannot resolve a customer. One batch can contain both imported and queued entries.

In **Pending imports**, entries are grouped by source and external project. The queue is available from **CRM settings** or directly from **Time tracking** while entries are pending.

- **Assign** applies a local project and customer to the whole group and saves the mapping for future imports.
- **Assign individually** resolves only the selected entry. A project, a customer, or both may be left blank after explicit confirmation. This choice applies only to that entry.
- After import, an administrator can use **Change project and customer** in the booking details. The local action changes the assignment only. A later source correction can update the booking data while preserving a manual assignment in B.

A forwards the Nextcloud display name when one is available on A. B stores that name with the booking and displays the source user ID when the name is missing. The person filter distinguishes source instances, so identical user IDs from different sources identify separate people.

## HTTP contract

The paths below are relative to the Nextcloud base URL. A uses the first two routes for server-to-server requests. These routes authenticate with the source bearer token. The settings and rule routes use the administrator's Nextcloud session and the normal request-token checks.

| Method and path | Used by | Result |
|---|---|---|
| `GET /index.php/apps/ticky_crm/api/v1/transfers/health` | Connection test | Returns `app` and `version` |
| `POST /index.php/apps/ticky_crm/api/v1/transfers/time-entries` | A → B | Receives a batch and returns `accepted` and `pending` IDs |
| `GET /index.php/apps/ticky_crm/api/v1/settings/transfers/rules/{id}/preview` | A's UI | Returns `entries`, `target`, `fingerprint`, and `more` |
| `POST /index.php/apps/ticky_crm/api/v1/settings/transfers/rules/{id}/transfer` | A's UI | Takes the preview `fingerprint` and returns `sent` and `pending` counts |

The receiving endpoint takes a JSON object with an `entries` array containing 1 to 100 entries. A sends its own numeric `id` and `project_id`. An interval includes UTC start and end timestamps and its IANA time zone. Older entries can send null interval fields.

```json
{
  "entries": [
    {
      "id": 125,
      "user_id": "employee-17",
      "person_name": "Alex Rivera",
      "work_date": "2026-12-01",
      "minutes": 45,
      "description": "Project review",
      "project_id": 17,
      "project_name": "Customer portal",
      "kind": "activity",
      "started_at": "2026-12-01T09:00:00Z",
      "ended_at": "2026-12-01T09:45:00Z",
      "time_zone": "Europe/Berlin"
    }
  ]
}
```

If B stores that entry in its queue, it returns HTTP 200 with the following body.

```json
{
  "accepted": [125],
  "pending": [125]
}
```

`accepted` contains every ID durably stored by B, including queued entries. `pending` is the subset waiting for an assignment. The receiver validates the batch before writing and commits imports and queue updates in one transaction. It returns HTTP 401 for a missing or invalid token and HTTP 422 for an invalid payload. A's confirmation endpoint returns HTTP 409 for a stale preview.

## Storage and current limits

| Table | Purpose |
|---|---|
| `ticky_import_sources` and `ticky_export_targets` | Connection credentials and stable instance identifiers |
| `ticky_time_export_rules` | Local customer and project pairs assigned to export targets |
| `ticky_time_entry_exports` | Per-entry and per-target payload confirmations and last attempt results |
| `ticky_project_mappings` | External-to-local project IDs and the preferred local customer |
| `ticky_time_import_queue` | Valid received payloads waiting for an assignment |
| `ticky_time_entries` | Local entries and resolved imports, including source identity, display name, and assignment override |

Transfers run on manual confirmation. There is no scheduled transfer or deletion propagation. If A deletes an entry or moves it outside the original export rule, the previous copy in B remains until handled separately. Payload hashes identify changes in A, and the current protocol has no per-entry revision to order corrections arriving out of sequence.

The consolidated migration defines the transfer tables and fields. Version 0.6.0 uses projects for assignment and drops the former `cost_center` column, including any stored values. [Migration 0019](../lib/Migration/Version0019Date20261201.php) · [Routes](../appinfo/routes.php) · [Export service](../lib/Service/TimeExportService.php) · [Import service](../lib/Service/TimeImportService.php)
