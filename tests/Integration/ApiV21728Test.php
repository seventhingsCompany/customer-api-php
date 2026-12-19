<?php

declare(strict_types=1);

namespace Seventhings\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use Seventhings\Models\ApiException;
use Seventhings\Models\CreateRentalCaseRequest;
use Seventhings\Models\CreateTaskRequest;
use Seventhings\Models\Enums\AssetTrackingTemplate;
use Seventhings\Models\Enums\RentalCaseReferenceType;
use Seventhings\Models\Enums\RenterType;
use Seventhings\Models\Enums\SortDirection;
use Seventhings\Models\Enums\TaskReferenceType;
use Seventhings\Models\Enums\UserSortBy;
use Seventhings\Models\Enums\UserSortOrder;
use Seventhings\Models\FilterEntry;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\ListOptions;
use Seventhings\Models\ObjectCommentInput;
use Seventhings\Models\PageOptions;
use Seventhings\Models\PersonListOptions;
use Seventhings\Models\RentalCaseReferenceInput;
use Seventhings\Models\RentalCaseRenter;
use Seventhings\Models\TaskReferenceInput;
use Seventhings\Models\UpdateRentalCaseRequest;
use Seventhings\Models\UpdateTaskRequest;
use Seventhings\Models\UserListOptions;

/**
 * Exercises the customer API v0.21728 additions. Verified live against the
 * conformance instance (v0.21728). Tests for endpoints or request properties
 * an older instance does not serve (404, or 400 "additional properties") are
 * still skipped there.
 */
final class ApiV21728Test extends IntegrationTestCase
{
    /** @var string[] */
    private array $objectCleanup = [];
    /** @var string[] */
    private array $taskCleanup = [];
    /** @var string[] */
    private array $rentalCleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->rentalCleanup as $uuid) {
            try {
                self::$client->rentals->delete($uuid);
            } catch (\Throwable) {
            }
        }
        foreach ($this->taskCleanup as $uuid) {
            try {
                self::$client->tasks->delete($uuid);
            } catch (\Throwable) {
            }
        }
        foreach ($this->objectCleanup as $uuid) {
            try {
                self::$client->objects->delete($uuid);
            } catch (\Throwable) {
            }
        }
        $this->rentalCleanup = $this->taskCleanup = $this->objectCleanup = [];
    }

    private function skipIfNotDeployed(ApiException $e, string $what): never
    {
        if ($e->statusCode === 404 || ($e->statusCode === 400 && str_contains($e->body, 'additional properties'))) {
            $this->markTestSkipped("$what: not deployed on this instance ({$e->statusCode}): the instance predates API v0.21728");
        }
        throw $e;
    }

    private function tempObject(string $prefix): string
    {
        $uuid = self::$client->objects->create([
            'inventory_name' => 'PHP SDK ' . $prefix . ' ' . $this->uniqueSuffix(),
            'barcode' => 'PHP-' . strtoupper($prefix) . '-' . $this->uniqueSuffix(),
        ]);
        $this->objectCleanup[] = $uuid;
        return $uuid;
    }

    private function firstUserUuid(): string
    {
        // The deprecated endpoint is available on every server version.
        return self::$client->users->list(new UserListOptions(perPage: 1))->items[0]->uuid;
    }

    #[Test]
    public function categoriesList(): void
    {
        try {
            $result = self::$client->categories->list(new PageOptions(page: 1, perPage: 5));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'categories');
        }
        $this->assertSame(1, $result->page);
        $this->assertLessThanOrEqual(5, count($result->items));
        $this->assertGreaterThanOrEqual(count($result->items), $result->total);
    }

    #[Test]
    public function objectCommentLifecycle(): void
    {
        $object = $this->tempObject('comment');
        $text = 'PHP SDK comment ' . $this->uniqueSuffix();
        try {
            $uuid = self::$client->objects->createComment($object, new ObjectCommentInput($text));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'object comments');
        }
        $this->assertNotSame('', $uuid);

        $find = function () use ($object, $uuid) {
            foreach (self::$client->objects->listComments($object, new PageOptions(perPage: 50))->items as $comment) {
                if ($comment->uuid === $uuid) {
                    return $comment;
                }
            }
            $this->fail('Created comment not listed');
        };

        $comment = $find();
        $this->assertSame($text, $comment->text);
        $this->assertNull($comment->resolution);

        self::$client->objects->resolveComment($object, $uuid);
        $this->assertNotNull($find()->resolution);

        self::$client->objects->reopenComment($object, $uuid);
        $this->assertNull($find()->resolution);

        self::$client->objects->deleteComment($object, $uuid);
        foreach (self::$client->objects->listComments($object)->items as $c) {
            $this->assertNotSame($uuid, $c->uuid);
        }
    }

    #[Test]
    public function objectPagedHistory(): void
    {
        $object = $this->tempObject('history');
        self::$client->objects->patch($object, ['inventory_name' => 'PHP SDK history renamed ' . $this->uniqueSuffix()]);
        try {
            $page = self::$client->objects->pagedHistory($object, new HistoryListOptions(page: 1, perPage: 1));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'paged history');
        }
        $this->assertSame(1, $page->page);
        $this->assertSame(1, $page->perPage);
        $this->assertLessThanOrEqual(1, count($page->items));
    }

    #[Test]
    public function deprecatedEndpointsStillWork(): void
    {
        $object = $this->tempObject('deprecated');
        $this->assertGreaterThanOrEqual(0, self::$client->objects->history($object)->total);
        $this->assertNotEmpty(self::$client->users->list(new UserListOptions(perPage: 1))->items);
        $this->assertIsArray(self::$client->tasks->list());
    }

    #[Test]
    public function taskListPagedWithTags(): void
    {
        $object = $this->tempObject('task');
        $tag = 'php-sdk-' . $this->uniqueSuffix();
        try {
            $uuid = self::$client->tasks->create(new CreateTaskRequest(
                title: 'PHP SDK tagged task ' . $this->uniqueSuffix(),
                deadline: '2099-12-31',
                assignees: [$this->firstUserUuid()],
                references: [new TaskReferenceInput(TaskReferenceType::Asset, $object)],
                reminders: null,
                recurringSchedule: null,
                tags: [$tag],
            ));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'task tags');
        }
        $this->taskCleanup[] = $uuid;

        try {
            $page = self::$client->tasks->listPaged(new ListOptions(
                perPage: 10,
                sort: ['deadline' => SortDirection::Desc],
                filters: [FilterEntry::in('tags', $tag)],
            ));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'task list');
        }
        $this->assertSame(1, $page->total);
        $this->assertSame($uuid, $page->items[0]->uuid);
        $this->assertContains($tag, $page->items[0]->tags);
        // The server accepts lowercase directions but echoes them uppercase.
        $this->assertSame('desc', strtolower($page->sort['deadline'] ?? ''));

        $task = self::$client->tasks->get($uuid);
        $update = fn(?array $tags) => new UpdateTaskRequest(
            title: $task->title,
            deadline: $task->deadline,
            assignees: [$this->firstUserUuid()],
            references: [new TaskReferenceInput(TaskReferenceType::Asset, $object)],
            reminders: [],
            recurringSchedule: null,
            tags: $tags,
        );

        self::$client->tasks->update($uuid, $update(null));
        $this->assertSame([$tag], self::$client->tasks->get($uuid)->tags, 'omitted tags keep the stored tags');

        self::$client->tasks->update($uuid, $update([]));
        $this->assertSame([], self::$client->tasks->get($uuid)->tags, '[] clears the tags');
    }

    #[Test]
    public function userListPagedFiltersAndSorts(): void
    {
        $first = self::$client->users->list(new UserListOptions(perPage: 1))->items[0];
        try {
            $page = self::$client->users->listPaged(new UserListOptions(
                perPage: 5,
                sortBy: UserSortBy::Lastname,
                order: UserSortOrder::Asc,
                filters: [FilterEntry::eq('email', $first->email)],
            ));
        } catch (ApiException $e) {
            $this->skipIfNotDeployed($e, 'user list');
        }
        $this->assertGreaterThanOrEqual(1, $page->total);
        $this->assertContains($first->uuid, array_map(fn($u) => $u->uuid, $page->items));
    }

    #[Test]
    public function filesListPagedPaginatesAndFilters(): void
    {
        $page = self::$client->files->listPaged(new ListOptions(page: 1, perPage: 2));
        $this->assertSame(1, $page->page);
        $this->assertSame(2, $page->perPage);
        $this->assertLessThanOrEqual(2, count($page->items));
        if ($page->items === []) {
            $this->markTestSkipped('Instance has no files');
        }

        $name = $page->items[0]->name;
        $filtered = self::$client->files->listPaged(new ListOptions(
            perPage: 50,
            sort: ['name' => SortDirection::Asc], // stripped by the SDK
            filters: [FilterEntry::like('name', $name)],
        ));
        $this->assertGreaterThanOrEqual(1, $filtered->total);
        foreach ($filtered->items as $file) {
            $this->assertStringContainsStringIgnoringCase($name, $file->name);
        }
    }

    #[Test]
    public function personsFilterAndQuickSearch(): void
    {
        $people = self::$client->persons->list(new PersonListOptions(perPage: 5))->items;
        if ($people === []) {
            $this->markTestSkipped('Instance has no persons');
        }
        $person = $people[0];
        $all = self::$client->persons->count();

        $filtered = self::$client->persons->list(new PersonListOptions(
            perPage: 50,
            filters: [FilterEntry::like('email', $person->email)],
        ));
        $this->assertGreaterThanOrEqual(1, $filtered->total);
        $this->assertLessThanOrEqual($all, $filtered->total);
        $this->assertContains($person->uuid, array_map(fn($p) => $p->uuid, $filtered->items));

        $quick = self::$client->persons->list(new PersonListOptions(perPage: 50, quickSearch: 'a'));
        $this->assertLessThanOrEqual($all, $quick->total);
        $this->assertSame($quick->total, self::$client->persons->count(new PersonListOptions(quickSearch: 'a')));
    }

    #[Test]
    public function fieldDefinitionsDecodeWithNewFields(): void
    {
        $definitions = self::$client->fieldDefinitions->list(AssetTrackingTemplate::Asset);
        $this->assertNotEmpty($definitions);
        foreach ($definitions as $definition) {
            $this->assertIsBool($definition->isMetaField);
            $definition->defaultValueStrings();
        }
    }

    #[Test]
    public function rentalCreateWithResultAndTags(): void
    {
        $object = $this->tempObject('rental');
        $request = new CreateRentalCaseRequest(
            title: 'PHP SDK rental ' . $this->uniqueSuffix(),
            issueDate: '2099-01-01',
            dueDate: '2099-01-02',
            comment: '',
            responsibleUserUuid: $this->firstUserUuid(),
            renter: new RentalCaseRenter(RenterType::Plain, 'Integration Tester'),
            references: [new RentalCaseReferenceInput(RentalCaseReferenceType::Asset, $object)],
            attachments: [],
            tags: ['php-sdk'],
            notify: false,
        );
        try {
            $result = self::$client->rentals->createWithResult($request);
        } catch (ApiException $e) {
            if ($e->isFeatureInactive()) {
                $this->markTestSkipped('Rentals module is not active on this instance');
            }
            $this->skipIfNotDeployed($e, 'rental tags/notify');
        }
        $this->rentalCleanup[] = $result->uuid;
        $this->assertNotSame('', $result->uuid);
        $this->assertSame([], $result->skippedObjectUuids);

        $rental = self::$client->rentals->get($result->uuid);
        $this->assertSame(['php-sdk'], $rental->tags);
        $this->assertFalse($rental->notify);

        $update = fn(?array $tags, ?bool $notify) => new UpdateRentalCaseRequest(
            title: $request->title,
            issueDate: '2099-01-01',
            dueDate: '2099-01-02',
            comment: '',
            responsibleUserUuid: $request->responsibleUserUuid,
            renter: $request->renter,
            references: $request->references,
            attachments: [],
            tags: $tags,
            notify: $notify,
        );
        self::$client->rentals->update($result->uuid, $update(null, null));
        $this->assertSame(['php-sdk'], self::$client->rentals->get($result->uuid)->tags, 'omitted tags keep the stored tags');

        self::$client->rentals->update($result->uuid, $update([], false));
        $rental = self::$client->rentals->get($result->uuid);
        $this->assertSame([], $rental->tags, '[] clears the tags');
        $this->assertFalse($rental->notify);
    }
}
