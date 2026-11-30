# Offline-first profile changes

IQAMS keeps working for **supported** self-service changes when the internet connection drops, and
synchronizes them automatically when the connection returns.

## What works offline

| Form | Change type | Notes |
|---|---|---|
| Profile photo (admin, instructor, staff, student) | `profile.avatar` | JPG/PNG/WebP up to 2 MB, stored on the device until uploaded |
| Admin profile name/email, staff settings name/email, instructor email | `profile.update` | Only changed fields are sent |
| Student contact details (email, contact number) | `student.contact` | New form on the student profile |

Not offline (needs the server): password changes, attendance scanning, enrollment, administrative
records, reports. Supporting another form means adding a server-side handler in
`OfflineSyncProcessor` with the same validation as its online controller.

The profile and settings pages opt into a per-account offline page cache
(`X-IQAMS-Offline-Page`), so they can be reopened without a connection after being opened once online.

## How it works

1. **Save locally first.** A submission is encrypted (AES-GCM, per-account key derived on the server
   from `APP_KEY`, imported in the browser as non-extractable) and committed to IndexedDB
   (`iqams-offline`). "Saved on this device" is shown only after the IndexedDB write commits.
2. **Send.** `public/offline/iqams-offline-core.js` (shared by pages and the service worker) sends
   pending records in creation order to `POST /offline-sync/transactions`. Triggers: reconnection,
   page visibility, a 15–30 s server check, Background Sync (service worker) and **Sync Now**.
3. **Confirm.** A record is marked *synchronized* only after the server answers `applied`/`resolved`;
   unconfirmed records are never deleted. Transient failures keep the record pending and stop the run so
   later changes are never applied before earlier ones.

Connectivity is a real authenticated check (`GET /offline-sync/ping`), not `navigator.onLine` alone.
States: Online, Offline, Server unavailable, Sign in to synchronize, Synchronizing, Synced,
Pending Synchronization, Synchronization Error.

## Duplicates and conflicts

- Each record has a client UUID; `offline_sync_transactions.uuid` is unique and is written in the same
  database transaction as the change, under a lock on the user row. Re-sending a UUID returns the stored
  result (`duplicate: true`) without applying anything.
- Each record carries the server values it started from. A field is applied only if the server still has
  that value; otherwise both versions are kept (`status = conflict`), the server value stays, and the
  holder chooses **Keep server version** or **Use my version** in the sync panel. Administrators can review
  conflicts and rejections (field names only) at `/admin/offline-sync`.

## Security

- The endpoint keeps Laravel's request-forgery protection, which accepts same-origin browser requests
  (`Sec-Fetch-Site: same-origin`, sent by pages and the service worker) without a CSRF token. It also
  requires `X-IQAMS-Sync: 1`, a JSON body and a payload encrypted with the signed-in account's key.
  Browsers too old to send `Sec-Fetch-Site` (for example Safari before 16.4) receive 419; their changes
  stay safely pending on the device and the panel asks the user to sign in again.
- Records are owned by an account. The server refuses records of another account (`409 wrong_user`);
  they stay on the device until their owner signs in. Only the signed-in account's key is kept in the
  browser; logging out removes it and that account's cached pages. No passwords or session credentials
  are stored in IndexedDB.
- Audit entries (`offline_sync.*`) record the transaction UUID, type and field names, never values.

## Recovery

The sync panel's **Export** downloads this account's unsynchronized changes as JSON (decrypted with the
account's key) so nothing is lost if a device must be reset.
