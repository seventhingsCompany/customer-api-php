# Demo

An end-to-end example that exercises the core seventhings PHP SDK modules against a live instance. It is designed to verify that the SDK works correctly and to show new users how each API area is used.

## Prerequisites

- PHP 8.5+
- A running seventhings instance with valid credentials and the REST API Integration active
- Dependencies installed (`composer install` in the project root)

## Usage

Set the required environment variables and run:

```sh
export SEVENTHINGS_BASE_URL=https://example.seventhings.com
export SEVENTHINGS_USERNAME=user@example.com
export SEVENTHINGS_PASSWORD=secret
export SEVENTHINGS_CLIENT_ID=your-client-id

php examples/demo/demo.php
```

## What it does

The demo runs the following steps in order. Every resource it creates is cleaned up before the program exits.

### 1. Auth

Logs in with the provided credentials and prints the user ID and a truncated access token.

### 2. Objects — CRUD

- Lists the first page of objects (max 5)
- Creates a new object, then patches its name
- Looks up the object by barcode and reads its paginated history
- Writes, resolves, lists and deletes an object comment, reads paged history and categories (skipped when the instance does not serve them yet)
- Lists PDF templates and renders a report when a template is available (prints the byte count)
- Archives and unarchives the object
- Deletes the object and confirms a 404 response

### 3. Objects — Sorting & Filtering

- Fetches the **5 most recently changed** assets by sorting on `updated_at DESC`
- Filters assets whose `inventory_name` contains "SDK" using the `like` operator

These two calls demonstrate how to use `ListOptions` with `Sort` and `Filters`.

### 4. Files

- Uploads a small text file
- Reads back its metadata (name, type, size)
- Creates a temporary object, attaches the file, then detaches it
- Cleans up the temporary object

### 5. Tasks

- Looks up the current user's UUID
- Creates a temporary object to use as a task reference
- Creates a task with a deadline, assignee, reference, and reminder
- Reads a page of the paged task list (skipped when the instance does not serve it yet)
- Closes the task, reads its history, deletes it, and confirms a 404
- Cleans up the reference object

### 6. Persons

- Lists persons and retrieves a person by UUID and numeric ID
- Creates and patches a person, then reads its history
- Deletes the person and confirms a 404

### 7. Resource history

Reads a page of history for an existing room, location, and rental case when
available. History entries expose timestamps, event names, descriptions, and
JSON snapshot strings. Object history uses dynamic event maps instead.

If the API explicitly reports that the rentals feature is inactive, the demo
skips rental history and continues to authentication cleanup. Other API errors
still fail the demo.

### 8. Catalog items

Creates a temporary product catalog item, reads it, replaces its full state
with PUT, finds it via a filtered list, deletes it and confirms a 404. Skipped
when the product catalog feature or create permission is unavailable.

### 9. Timed rental

Creates a timed rental (`isFullDay: false` with `issueAt`/`dueAt` in a
non-UTC offset), reads back the UTC timestamps, replaces it with a later due
time, and deletes it together with its reference object. Skipped when the
rentals feature is inactive.

### 10. Auth cleanup

Revokes all tokens for the session.

## Expected output

```
── Auth ──────────────────────────────────────────
[Auth   ] Logging in…
[Auth   ] Logged in — user_id=1, token=eyJ0eXAiOiJKV1QiLCJh…

── Objects ──────────────────────────────────────────
[Objects] Listing objects…
[Objects] Listed 5 object(s) (first page, max 5)
[Objects] Created object <uuid>
[Objects] Patched object — inventory_name=SDK Demo Object (updated)
[Objects] Archived object <uuid>
[Objects] Unarchived object <uuid>
[Objects] Deleted object <uuid>
[Objects] Confirmed deletion (404)

── Objects ──────────────────────────────────────────
[Objects] Fetching last 5 changed assets (sorted + filtered)…
[Objects] Got 5 recently changed asset(s):
[Objects]   1. Some Asset (updated_at=2026-02-27 00:10:33)
[Objects]   ...

── Objects ──────────────────────────────────────────
[Objects] Filtering assets by name containing "SDK"…
[Objects] Got 2 asset(s) matching filter:
[Objects]   1. SDK Test
[Objects]   2. SDK Test 2

── Files ──────────────────────────────────────────
[Files  ] Uploading file…
[Files  ] Uploaded file <uuid> (demo.txt, 41 bytes)
...

── Tasks ──────────────────────────────────────────
[Tasks  ] Creating task…
...

── Auth ──────────────────────────────────────────
[Auth   ] Revoking tokens…
[Auth   ] Tokens revoked

Done — all steps completed successfully.
```
