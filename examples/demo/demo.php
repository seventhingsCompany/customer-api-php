<?php

/**
 * Demo — exercises the core seventhings PHP SDK modules (Auth, Objects,
 * Files, Tasks, Persons, History, Reports, Catalog, Rentals) against a real instance. Configure via environment variables:
 *
 *   SEVENTHINGS_BASE_URL   — e.g. https://example.seventhings.com
 *   SEVENTHINGS_USERNAME   — login username
 *   SEVENTHINGS_PASSWORD   — login password
 *   SEVENTHINGS_CLIENT_ID  — OAuth client ID
 */

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

use Seventhings\Client;
use Seventhings\Models\ApiException;
use Seventhings\Models\CreateRentalCaseRequest;
use Seventhings\Models\CreateReportRequest;
use Seventhings\Models\CreateTaskRequest;
use Seventhings\Models\Enums\AssetTrackingTemplate;
use Seventhings\Models\Enums\FieldTypeName;
use Seventhings\Models\Enums\FilterOperator;
use Seventhings\Models\Enums\RentalCaseReferenceType;
use Seventhings\Models\Enums\RenterType;
use Seventhings\Models\Enums\SortDirection;
use Seventhings\Models\Enums\TaskStatus;
use Seventhings\Models\Enums\TimeIntervalUnit;
use Seventhings\Models\FileAttachment;
use Seventhings\Models\FilterEntry;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\ListOptions;
use Seventhings\Models\ObjectCommentInput;
use Seventhings\Models\PageOptions;
use Seventhings\Models\PersonListOptions;
use Seventhings\Models\RentalCaseReferenceInput;
use Seventhings\Models\RentalCaseRenter;
use Seventhings\Models\TaskReferenceInput;
use Seventhings\Models\Enums\TaskReferenceType;
use Seventhings\Models\TimeInterval;
use Seventhings\Models\UpdateRentalCaseRequest;
use Seventhings\Models\UpdateTaskRequest;
use Seventhings\Models\UserListOptions;
use Seventhings\Models\Enums\UserSortBy;
use Seventhings\Models\Enums\UserSortOrder;

// ── Helpers ──────────────────────────────────────────────────────────────────

function requireEnv(string $key): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        fprintf(STDERR, "Missing required environment variable: %s\n", $key);
        exit(1);
    }
    return $value;
}

function section(string $tag, string $msg): void
{
    printf("\n── %s ──────────────────────────────────────────\n", $tag);
    pf($tag, $msg);
}

function pf(string $tag, string $format, mixed ...$args): void
{
    printf("[%-7s] " . $format . "\n", $tag, ...$args);
}

function isNotFound(\Throwable $e): bool
{
    return $e instanceof ApiException && $e->statusCode === 404;
}

/**
 * True when an older server does not know a v0.21728 endpoint (404) or rejects
 * a v0.21728 request property (400 "additional properties").
 */
function isUnsupported(\Throwable $e): bool
{
    return $e instanceof ApiException
        && ($e->statusCode === 404
            || ($e->statusCode === 400 && stripos($e->body . $e->getMessage(), 'additional properties') !== false));
}

/**
 * Runs a v0.21728 step; logs a skip and returns false on older servers.
 */
function optionalStep(string $tag, string $what, callable $step): bool
{
    try {
        $step();
        return true;
    } catch (ApiException $e) {
        if (!isUnsupported($e)) {
            throw $e;
        }
        pf($tag, '%s is not served by this instance; skipping', $what);
        return false;
    }
}

// ── Configuration ────────────────────────────────────────────────────────────

$baseUrl  = requireEnv('SEVENTHINGS_BASE_URL');
$username = requireEnv('SEVENTHINGS_USERNAME');
$password = requireEnv('SEVENTHINGS_PASSWORD');
$clientId = requireEnv('SEVENTHINGS_CLIENT_ID');

// ── Auth ─────────────────────────────────────────────────────────────────────

section('Auth', 'Logging in…');

$client = Client::withToken($baseUrl, 'unused');
$tok = $client->auth->login($username, $password, $clientId);
$client->setToken($tok->accessToken);

$truncated = substr($tok->accessToken, 0, 20) . '…';
pf('Auth', 'Logged in — user_id=%d, token=%s', $tok->userId, $truncated);

// ── Objects ──────────────────────────────────────────────────────────────────

section('Objects', 'Listing objects…');

$objs = $client->objects->list(new ListOptions(page: 1, perPage: 5));
pf('Objects', 'Listed %d object(s) (first page, max 5)', count($objs));

// Create
$ts = intval(microtime(true) * 1000);
$objUuid = $client->objects->create([
    'inventory_name' => 'SDK Demo Object',
    'barcode'        => sprintf('SDK-DEMO-%d', $ts),
]);
pf('Objects', 'Created object %s', $objUuid);

$byBarcode = $client->objects->getByBarcode(sprintf('SDK-DEMO-%d', $ts));
pf('Objects', 'Barcode lookup → %s', $byBarcode['asset_uuid'] ?? $byBarcode['uuid'] ?? '');

// Patch
$client->objects->patch($objUuid, ['inventory_name' => 'SDK Demo Object (updated)']);
$updated = $client->objects->get($objUuid);
pf('Objects', 'Patched object — inventory_name=%s', $updated['inventory_name']);

$historyOptions = new HistoryListOptions(page: 1, perPage: 5);

// API v0.21728 endpoints are skipped on instances that do not serve them yet.
$hasPagedHistory = optionalStep('History', 'Paged object history', function () use ($client, $objUuid, $historyOptions) {
    $pagedHistory = $client->objects->pagedHistory($objUuid, $historyOptions);
    pf('History', 'Object (paged): %d on this page, more=%s', count($pagedHistory->items), $pagedHistory->hasMore ? 'yes' : 'no');
});
if (!$hasPagedHistory) {
    // Older-server fallback: the deprecated history endpoint with a total count.
    $objectHistory = $client->objects->history($objUuid, $historyOptions);
    pf('History', 'Object (deprecated): %d total change(s), %d on this page', $objectHistory->total, count($objectHistory->items));
}

optionalStep('Objects', 'Object comments', function () use ($client, $objUuid) {
    $commentUuid = $client->objects->createComment($objUuid, new ObjectCommentInput('SDK demo comment'));
    pf('Objects', 'Created comment %s', $commentUuid);
    try {
        $comments = $client->objects->listComments($objUuid, new PageOptions(page: 1, perPage: 10));
        pf('Objects', 'Listed %d comment(s) (total %d, page %d)', count($comments->items), $comments->total, $comments->page);

        $client->objects->resolveComment($objUuid, $commentUuid);
        pf('Objects', 'Resolved comment %s', $commentUuid);

        $client->objects->reopenComment($objUuid, $commentUuid);
        pf('Objects', 'Reopened comment %s', $commentUuid);
    } finally {
        $client->objects->deleteComment($objUuid, $commentUuid);
        pf('Objects', 'Deleted comment %s', $commentUuid);
    }
});

optionalStep('Objects', 'Categories', function () use ($client) {
    $categories = $client->categories->list(new PageOptions(page: 1, perPage: 5));
    $names = implode(', ', array_map(fn($c) => $c->name, array_slice($categories->items, 0, 3)));
    pf('Objects', '%d categor(ies) in total; first: %s', $categories->total, $names === '' ? '-' : $names);
});

// Render the object before deleting it. The API returns PDF bytes without
// storing a document; this demo only prints the size.
$templates = $client->reports->listTemplates();
pf('Reports', 'Found %d PDF template(s)', count($templates));
if ($templates !== []) {
    $pdf = $client->reports->create(new CreateReportRequest($templates[0]->uuid, [$objUuid]));
    pf('Reports', 'Rendered "%s": %d PDF bytes', $templates[0]->name, strlen($pdf));
}

// Archive / Unarchive
$client->objects->archive($objUuid);
pf('Objects', 'Archived object %s', $objUuid);

$client->objects->unarchive($objUuid);
pf('Objects', 'Unarchived object %s', $objUuid);

// Delete + confirm 404
$client->objects->delete($objUuid);
pf('Objects', 'Deleted object %s', $objUuid);

try {
    $client->objects->get($objUuid);
    fprintf(STDERR, "[Objects] Expected 404 after deletion\n");
    exit(1);
} catch (\Throwable $e) {
    if (isNotFound($e)) {
        pf('Objects', 'Confirmed deletion (404)');
    } else {
        fprintf(STDERR, "[Objects] Expected 404 after deletion, got: %s\n", $e->getMessage());
        exit(1);
    }
}

// ── Filtered listing ─────────────────────────────────────────────────────────

section('Objects', 'Fetching last 5 changed assets (sorted + filtered)…');

$recentObjs = $client->objects->list(new ListOptions(
    page: 1,
    perPage: 5,
    sort: ['updated_at' => SortDirection::Desc],
));
pf('Objects', 'Got %d recently changed asset(s):', count($recentObjs));
foreach (array_values($recentObjs) as $i => $obj) {
    $name = $obj['inventory_name'] ?? '';
    $updatedAt = $obj['updated_at'] ?? '';
    pf('Objects', '  %d. %s (updated_at=%s)', $i + 1, $name, $updatedAt);
}

// Filter by name — find objects whose inventory_name contains "SDK"
section('Objects', 'Filtering assets by name containing "SDK"…');

$filtered = $client->objects->list(new ListOptions(
    page: 1,
    perPage: 5,
    filters: [
        new FilterEntry('inventory_name', FilterOperator::Like, ['SDK']),
    ],
));
pf('Objects', 'Got %d asset(s) matching filter:', count($filtered));
foreach (array_values($filtered) as $i => $obj) {
    $name = $obj['inventory_name'] ?? '';
    pf('Objects', '  %d. %s', $i + 1, $name);
}

// ── Files ────────────────────────────────────────────────────────────────────

section('Files', 'Uploading file…');

$fileContent = "Hello from the seventhings PHP SDK demo!\n";
$fileUuid = $client->files->upload('demo.txt', $fileContent);
pf('Files', 'Uploaded file %s (demo.txt, %d bytes)', $fileUuid, strlen($fileContent));

$fileMeta = $client->files->get($fileUuid);
pf('Files', 'File metadata — name=%s, type=%s, size=%d', $fileMeta->name, $fileMeta->type, $fileMeta->size);

optionalStep('Files', 'Paged file list', function () use ($client) {
    $files = $client->files->listPaged(new ListOptions(
        page: 1,
        perPage: 5,
        filters: [FilterEntry::like('name', 'demo')],
    ));
    pf('Files', 'Paged file list (name like "demo"): %d of %d file(s), page %d', count($files->items), $files->total, $files->page);
});

// Create a temporary object to attach the file to
$tmpObjUuid = $client->objects->create([
    'inventory_name' => 'SDK Demo File Host',
    'barcode'        => sprintf('SDK-FILE-%d', $ts),
]);
pf('Files', 'Created temp object %s for file attachment', $tmpObjUuid);

$attachment = [new FileAttachment('documents', $fileUuid)];

$client->objects->addFiles($tmpObjUuid, $attachment);
pf('Files', 'Attached file %s to object %s', $fileUuid, $tmpObjUuid);

// Clean up: remove file from object, then delete the object
$client->objects->removeFiles($tmpObjUuid, $attachment);
pf('Files', 'Removed file from object %s', $tmpObjUuid);

$client->objects->delete($tmpObjUuid);
pf('Files', 'Deleted temp object %s', $tmpObjUuid);

// ── Tasks ────────────────────────────────────────────────────────────────────

section('Tasks', 'Creating task…');

// Look up current user UUID for task assignee
$currentUser = $client->users->getById($tok->userId);
pf('Tasks', 'Current user UUID: %s', $currentUser->uuid);

// Create a temporary object for the task reference
$taskObjUuid = $client->objects->create([
    'inventory_name' => 'SDK Demo Task Target',
    'barcode'        => sprintf('SDK-TASK-%d', $ts),
]);
pf('Tasks', 'Created reference object %s', $taskObjUuid);

$taskTags = ['sdk-demo', 'Summer festival'];
$taskBase = [
    'title' => 'SDK Demo Task',
    'deadline' => '2026-12-31',
    'assignees' => [$currentUser->uuid],
    'references' => [new TaskReferenceInput(TaskReferenceType::Asset, $taskObjUuid)],
    'reminders' => [new TimeInterval(TimeIntervalUnit::Days, 1)],
    'recurringSchedule' => null,
];
$tagsSupported = true;
try {
    $taskUuid = $client->tasks->create(new CreateTaskRequest(...$taskBase, tags: $taskTags));
} catch (ApiException $e) {
    if (!isUnsupported($e)) {
        throw $e;
    }
    pf('Tasks', 'Task tags are not served by this instance; skipping tags');
    $tagsSupported = false;
    $taskUuid = $client->tasks->create(new CreateTaskRequest(...$taskBase));
}
pf('Tasks', 'Created task %s referencing object %s', $taskUuid, $taskObjUuid);

$task = $client->tasks->get($taskUuid);
pf('Tasks', 'Task tags=[%s], created_at=%s', implode(', ', $task->tags), $task->createdAt ?? '');
foreach ($task->references as $ref) {
    pf('Tasks', '  reference %s (%s): mayOpen=%s', $ref->name, $ref->type->value, $ref->mayOpen ? 'yes' : 'no');
}

if ($tagsSupported) {
    optionalStep('Tasks', 'Paged task list with tag filter', function () use ($client, $taskUuid) {
        $tagged = $client->tasks->listPaged(new ListOptions(
            page: 1,
            perPage: 5,
            sort: ['deadline' => SortDirection::Desc],
            filters: [FilterEntry::in('tags', 'sdk-demo', 'Summer festival')],
        ));
        $found = count(array_filter($tagged->items, fn($t) => $t->uuid === $taskUuid)) > 0;
        pf('Tasks', 'Paged task list filtered by tags: %d total, demo task %s', $tagged->total, $found ? 'found' : 'not on first page');
    });

    // PUT replaces the full state. tags: null omits the field and keeps the
    // existing tags; tags: [] removes them all.
    $client->tasks->update($taskUuid, new UpdateTaskRequest(...$taskBase, tags: null));
    pf('Tasks', 'Updated with tags=null; tags kept: [%s]', implode(', ', $client->tasks->get($taskUuid)->tags));
    $client->tasks->update($taskUuid, new UpdateTaskRequest(...$taskBase, tags: []));
    pf('Tasks', 'Updated with tags=[]; tags now: [%s]', implode(', ', $client->tasks->get($taskUuid)->tags));
}

// Close the task
$client->tasks->updateStatus($taskUuid, TaskStatus::Closed);
pf('Tasks', 'Updated task status to closed');

try {
    $taskPage = $client->tasks->listPaged(new ListOptions(perPage: 5, sort: ['deadline' => SortDirection::Desc]));
    pf('Tasks', 'Paged task list: %d total', $taskPage->total);
} catch (ApiException $e) {
    if (!isUnsupported($e)) {
        throw $e;
    }
    pf('Tasks', 'Paged task list is not served by this instance; skipping');
}

$taskHistory = $client->tasks->history($taskUuid, $historyOptions);
pf('History', 'Task: %d total change(s)', $taskHistory->total);

// Delete the task + confirm 404
$client->tasks->delete($taskUuid);
pf('Tasks', 'Deleted task %s', $taskUuid);

try {
    $client->tasks->get($taskUuid);
    fprintf(STDERR, "[Tasks  ] Expected 404 after deletion\n");
    exit(1);
} catch (\Throwable $e) {
    if (isNotFound($e)) {
        pf('Tasks', 'Confirmed deletion (404)');
    } else {
        fprintf(STDERR, "[Tasks  ] Expected 404 after deletion, got: %s\n", $e->getMessage());
        exit(1);
    }
}

// Clean up reference object
$client->objects->delete($taskObjUuid);
pf('Tasks', 'Deleted reference object %s', $taskObjUuid);

// ── Users ────────────────────────────────────────────────────────────────────

section('Users', 'Listing users filtered and sorted…');

optionalStep('Users', 'Filtered user list', function () use ($client, $currentUser) {
    $needle = $currentUser->lastname !== null && $currentUser->lastname !== ''
        ? mb_substr($currentUser->lastname, 0, 3)
        : '@';
    $users = $client->users->listPaged(new UserListOptions(
        page: 1,
        perPage: 5,
        sortBy: UserSortBy::Lastname,
        order: UserSortOrder::Asc,
        filters: [$needle === '@' ? FilterEntry::like('email', '@') : FilterEntry::like('lastname', $needle)],
    ));
    pf('Users', 'Got %d of %d user(s) (sorted by lastname):', count($users->items), $users->total);
    foreach ($users->items as $i => $u) {
        pf('Users', '  %d. %s %s <%s>', $i + 1, $u->firstname ?? '', $u->lastname ?? '', $u->email);
    }
});

// ── Persons ──────────────────────────────────────────────────────────────────
// Field keys are template-defined; the default person template uses
// first_name / last_name. To turn a person into a platform user, use
// createUser() with a filter that matches exactly one person:
//
//   $client->persons->createUser(new FilterObject(
//       filter: ['email' => [FilterOperator::Eq->value => $email]],
//   ));

section('Persons', 'Listing persons…');

$personResp = $client->persons->list(new PersonListOptions(
    page: 1,
    perPage: 5,
    sort: ['id' => SortDirection::Asc],
));
pf('Persons', 'Got %d person(s) (page 1, max 5):', count($personResp->items));
foreach ($personResp->items as $i => $p) {
    pf(
        'Persons',
        '  %d. id=%d uuid=%s %s %s <%s>',
        $i + 1,
        $p->id,
        $p->uuid,
        $p->firstname ?? '',
        $p->lastname ?? '',
        $p->email,
    );
}

if (!empty($personResp->items)) {
    $first = $personResp->items[0];
    $byUuid = $client->persons->get($first->uuid);
    pf('Persons', 'persons->get(%s) → id=%d email=%s', $first->uuid, $byUuid->id, $byUuid->email);

    $byId = $client->persons->getById($first->id);
    pf('Persons', 'persons->getById(%d) → uuid=%s email=%s', $first->id, $byId->uuid, $byId->email);
}

pf('Persons', 'Total persons: %d', $client->persons->count());

optionalStep('Persons', 'Person filters and quick search', function () use ($client, $personResp) {
    $filtered = $client->persons->list(new PersonListOptions(
        page: 1,
        perPage: 5,
        filters: [FilterEntry::like('email', '@')],
    ));
    pf('Persons', 'Filter email like "@": %d of %d person(s)', count($filtered->items), $filtered->total);

    $term = ($personResp->items[0]->firstname ?? '') !== '' ? $personResp->items[0]->firstname : 'a';
    $quick = $client->persons->list(new PersonListOptions(page: 1, perPage: 5, quickSearch: $term));
    pf('Persons', 'Quick search "%s": %d of %d person(s)', $term, count($quick->items), $quick->total);
});

// Full lifecycle: create → patch → delete.
$personEmail = sprintf('demo.person+%d@example.com', (int) (microtime(true) * 1000));
$personUuid = $client->persons->create([
    'email' => $personEmail,
    'first_name' => 'Demo',
    'last_name' => 'Person',
]);
pf('Persons', 'Created person %s <%s>', $personUuid, $personEmail);

// PATCH returns an empty body, so re-fetch to read the updated values.
$client->persons->patch($personUuid, ['last_name' => 'Patched']);
$patched = $client->persons->get($personUuid);
pf('Persons', 'Patched last_name → %s', $patched->lastname ?? '');

$personHistory = $client->persons->history($personUuid, $historyOptions);
foreach ($personHistory->items as $event) {
    pf('History', 'Person: %s — %s', $event->occurredAt, $event->eventName);
}

$client->persons->delete($personUuid);
pf('Persons', 'Deleted person %s', $personUuid);

try {
    $client->persons->get($personUuid);
    fprintf(STDERR, "[Persons] Expected 404 after deletion, but get() succeeded\n");
    exit(1);
} catch (ApiException $e) {
    if ($e->statusCode !== 404) {
        fprintf(STDERR, "[Persons] Expected 404 after deletion, got: %s\n", $e->getMessage());
        exit(1);
    }
    pf('Persons', 'Confirmed 404 after deletion');
}

// ── History of existing resources ────────────────────────────────────────────

section('History', 'Reading room, location, and rental history…');
foreach (['rooms' => 'room_uuid', 'locations' => 'location_uuid', 'rentals' => null] as $module => $uuidKey) {
    $service = $client->$module;
    try {
        $items = $service->list(new ListOptions(perPage: 1));
    } catch (ApiException $e) {
        if ($module === 'rentals' && $e->isFeatureInactive()) {
            pf('History', 'Rentals module is not active; skipping');
            continue;
        }
        throw $e;
    }
    if ($items === []) {
        pf('History', 'No %s available; skipping', $module);
        continue;
    }
    $uuid = $uuidKey === null ? $items[0]->uuid : ($items[0][$uuidKey] ?? $items[0]['uuid']);
    $history = $service->history($uuid, $historyOptions);
    pf('History', '%s: %d total change(s)', $module, $history->total);
}

// ── Catalog items ────────────────────────────────────────────────────────────

section('Catalog', 'Creating a temporary catalog item…');
$catalogName = sprintf('SDK Demo Catalog %d', $ts);
$catalogUuid = null;
try {
    $catalogUuid = $client->catalogItems->create(['catalog_object_inventory_name' => $catalogName]);
} catch (ApiException $e) {
    if (!$e->isForbidden()) {
        throw $e;
    }
    pf('Catalog', 'Skipped: product catalog feature or create permission unavailable');
}
if ($catalogUuid !== null) {
    try {
        // PUT replaces the entire state: send the read field map back, not a patch.
        $item = $client->catalogItems->get($catalogUuid);
        $client->catalogItems->update($catalogUuid, ['catalog_object_inventory_name' => $catalogName . ' updated'] + $item->fields->data);
        $page = $client->catalogItems->list(new ListOptions(page: 1, perPage: 5, filters: [
            FilterEntry::eq('catalog_object_inventory_name', $catalogName . ' updated'),
        ]));
        if (count($page->items) !== 1 || $page->items[0]->uuid !== $catalogUuid) {
            throw new \RuntimeException('catalog filtered list did not return the temporary item');
        }
        pf('Catalog', 'Verified create, get, PUT and filtered list — total=%d', $page->total);
    } finally {
        $client->catalogItems->delete($catalogUuid);
    }
    try {
        $client->catalogItems->get($catalogUuid);
        fprintf(STDERR, "[Catalog] Expected 404 after deletion\n");
        exit(1);
    } catch (\Throwable $e) {
        if (!isNotFound($e)) {
            throw $e;
        }
        pf('Catalog', 'Deleted temporary item; confirmed 404');
    }
}

// ── Timed rental ─────────────────────────────────────────────────────────────

section('Rentals', 'Creating and updating a timed rental…');
$rentalObjUuid = $client->objects->create([
    'inventory_name' => 'SDK Demo Rental Target',
    'barcode'        => sprintf('SDK-RENTAL-%d', $ts),
]);
try {
    // A future date with a non-UTC offset demonstrates UTC normalization.
    $start = (new \DateTimeImmutable('+1 year', new \DateTimeZone('+02:00')))->setTime(10, 0);
    $date = $start->format('Y-m-d');
    $rentalArgs = [
        'issueDate' => $date,
        'dueDate' => $date,
        'comment' => '',
        'responsibleUserUuid' => $currentUser->uuid,
        'renter' => new RentalCaseRenter(RenterType::Plain, 'SDK Demo'),
        'references' => [new RentalCaseReferenceInput(RentalCaseReferenceType::Asset, $rentalObjUuid)],
        'attachments' => [],
        'isFullDay' => false,
        'issueAt' => $start->format(\DateTimeInterface::ATOM),
    ];
    $rentalUuid = null;
    $rentalExtras = ['tags' => ['sdk-demo', 'Summer festival'], 'notify' => true];
    try {
        try {
            $result = $client->rentals->createWithResult(new CreateRentalCaseRequest(
                ...$rentalArgs,
                ...$rentalExtras,
                title: 'SDK Demo Timed Rental',
                dueAt: $start->modify('+2 hours')->format(\DateTimeInterface::ATOM),
            ));
            $rentalUuid = $result->uuid;
            pf('Rentals', 'Created rental %s with tags + notify; skipped objects: [%s]', $rentalUuid, implode(', ', $result->skippedObjectUuids));
        } catch (ApiException $e) {
            if (!isUnsupported($e)) {
                throw $e;
            }
            pf('Rentals', 'Rental tags and notify are not served by this instance; skipping');
            $rentalExtras = [];
            $rentalUuid = $client->rentals->create(new CreateRentalCaseRequest(
                ...$rentalArgs,
                title: 'SDK Demo Timed Rental',
                dueAt: $start->modify('+2 hours')->format(\DateTimeInterface::ATOM),
            ));
        }
    } catch (ApiException $e) {
        if (!$e->isFeatureInactive()) {
            throw $e;
        }
        pf('Rentals', 'Rentals module is not active; skipping');
    }
    if ($rentalUuid !== null) {
        try {
            $rental = $client->rentals->get($rentalUuid);
            pf('Rentals', 'Created timed rental — issue_at=%s, due_at=%s, tags=[%s], notify=%s', $rental->issueAt, $rental->dueAt, implode(', ', $rental->tags), $rental->notify ? 'yes' : 'no');
            if ($rentalExtras !== []) {
                $rentalExtras = ['tags' => ['sdk-demo', 'updated'], 'notify' => false];
            }
            // PUT replaces the full state, so resend every field.
            $client->rentals->update($rentalUuid, new UpdateRentalCaseRequest(
                ...$rentalArgs,
                ...$rentalExtras,
                title: 'SDK Demo Timed Rental updated',
                dueAt: $start->modify('+3 hours')->format(\DateTimeInterface::ATOM),
            ));
            $rental = $client->rentals->get($rentalUuid);
            pf('Rentals', 'Updated timed rental — due_at=%s, tags=[%s], notify=%s', $rental->dueAt, implode(', ', $rental->tags), $rental->notify ? 'yes' : 'no');
        } finally {
            $client->rentals->delete($rentalUuid);
            pf('Rentals', 'Deleted rental %s', $rentalUuid);
        }
    }
} finally {
    $client->objects->delete($rentalObjUuid);
}

// ── Field definitions ────────────────────────────────────────────────────────

section('Fields', 'Reading object field definitions…');

$defs = $client->fieldDefinitions->list(AssetTrackingTemplate::Asset);
$meta = array_filter($defs, fn($d) => $d->isMetaField);
$category = array_filter($defs, fn($d) => $d->fieldType->name === FieldTypeName::Category);
$multi = array_filter($defs, fn($d) => $d->fieldType->name === FieldTypeName::MultiSelect);
pf('Fields', '%d field(s): %d meta, %d CATEGORY, %d MULTI_SELECT', count($defs), count($meta), count($category), count($multi));
foreach ($multi as $d) {
    $defaults = $d->defaultValueStrings();
    pf('Fields', '  %s defaults: [%s]', $d->fieldKey, $defaults === null ? '' : implode(', ', $defaults));
}

// ── Auth cleanup ─────────────────────────────────────────────────────────────

section('Auth', 'Revoking tokens…');

$client->auth->revokeTokens();
pf('Auth', 'Tokens revoked');

echo "\nDone — all steps completed successfully.\n";
