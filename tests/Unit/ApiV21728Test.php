<?php

declare(strict_types=1);

namespace Seventhings\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as GuzzleResponse;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Seventhings\Categories\CategoriesService;
use Seventhings\Files\FilesService;
use Seventhings\HttpClient;
use Seventhings\Models\ApiException;
use Seventhings\Models\CreateRentalCaseRequest;
use Seventhings\Models\CreateTaskRequest;
use Seventhings\Models\Enums\FieldTypeName;
use Seventhings\Models\Enums\RentalCaseReferenceType;
use Seventhings\Models\Enums\RentalCaseStatus;
use Seventhings\Models\Enums\RenterType;
use Seventhings\Models\Enums\SortDirection;
use Seventhings\Models\Enums\TaskReferenceStatus;
use Seventhings\Models\Enums\TaskReferenceType;
use Seventhings\Models\Enums\UserSortBy;
use Seventhings\Models\Enums\UserSortOrder;
use Seventhings\Models\FieldDefinition;
use Seventhings\Models\FilterEntry;
use Seventhings\Models\HistoryListOptions;
use Seventhings\Models\ListOptions;
use Seventhings\Models\ObjectCommentInput;
use Seventhings\Models\PageOptions;
use Seventhings\Models\PersonListOptions;
use Seventhings\Models\RentalCaseReference;
use Seventhings\Models\RentalCaseReferenceInput;
use Seventhings\Models\RentalCaseRenter;
use Seventhings\Models\RentalCaseResponse;
use Seventhings\Models\TaskReference;
use Seventhings\Models\TaskReferenceInput;
use Seventhings\Models\TaskResponse;
use Seventhings\Models\UpdateRentalCaseRequest;
use Seventhings\Models\UpdateTaskRequest;
use Seventhings\Models\UserListOptions;
use Seventhings\Objects\ObjectsService;
use Seventhings\Persons\PersonsService;
use Seventhings\Rentals\RentalsService;
use Seventhings\Tasks\TasksService;
use Seventhings\Users\UsersService;

/** Unit tests for the customer API v0.21728 additions. */
final class ApiV21728Test extends TestCase
{
    private array $requests = [];

    private function createService(string $serviceClass, GuzzleResponse ...$responses): object
    {
        $this->requests = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->requests));
        $http = new HttpClient('https://example.com', new GuzzleClient(['handler' => $stack]));
        $http->setToken('tok');

        return new $serviceClass($http);
    }

    private function request(int $i = 0): \Psr\Http\Message\RequestInterface
    {
        return $this->requests[$i]['request'];
    }

    private function json(string|array $data): string
    {
        return is_string($data) ? $data : json_encode($data);
    }

    private function taskData(array $extra = []): array
    {
        return $extra + [
            'uuid' => 't1', 'title' => 'Fix', 'status' => 'open', 'deadline' => null,
            'assignees' => [], 'author' => 'a', 'references' => [], 'reminders' => [],
            'recurring_schedule' => null, 'comment' => '', 'references' => [], 'attachments' => [],
            'created_at' => '2026-12-01T10:00:00+00:00', 'updated_at' => null,
        ];
    }

    // --- Categories ---

    #[Test]
    public function categoriesListDecodesPageAndSendsPagination(): void
    {
        $service = $this->createService(CategoriesService::class, new GuzzleResponse(200, [], $this->json([
            'items' => [['uuid' => 'c1', 'id' => 7, 'name' => 'Laptops', 'position' => 2]],
            'page' => 2, 'per_page' => 1, 'total' => 5,
        ])));
        $result = $service->list(new PageOptions(page: 2, perPage: 1));

        $this->assertSame('/customer-api/v1/categories', $this->request()->getUri()->getPath());
        $this->assertSame('page=2&per_page=1', $this->request()->getUri()->getQuery());
        $this->assertSame('Bearer tok', $this->request()->getHeaderLine('Authorization'));
        $this->assertSame(5, $result->total);
        $this->assertSame(2, $result->page);
        $this->assertSame(1, $result->perPage);
        $this->assertSame('c1', $result->items[0]->uuid);
        $this->assertSame(7, $result->items[0]->id);
        $this->assertSame('Laptops', $result->items[0]->name);
        $this->assertSame(2, $result->items[0]->position);
    }

    #[Test]
    public function categoriesListWithoutOptionsSendsNoQuery(): void
    {
        $service = $this->createService(CategoriesService::class, new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"total":0}'));
        $result = $service->list();

        $this->assertSame('', $this->request()->getUri()->getQuery());
        $this->assertSame([], $result->items);
    }

    #[Test]
    public function pageOptionsQueryString(): void
    {
        $this->assertSame('', (new PageOptions())->toQueryString());
        $this->assertSame('per_page=3', (new PageOptions(perPage: 3))->toQueryString());
    }

    // --- Object comments ---

    #[Test]
    public function listCommentsDecodesCommentsWithAndWithoutResolution(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(200, [], $this->json([
            'items' => [
                [
                    'uuid' => 'c1', 'text' => 'Open', 'written_at' => '2026-12-01T10:00:00Z',
                    'author' => ['uuid' => 'u1', 'name' => 'Ann'], 'resolution' => null,
                ],
                [
                    'uuid' => 'c2', 'text' => 'Done', 'written_at' => '2026-12-01T11:00:00Z',
                    'author' => ['uuid' => 'u2', 'name' => null],
                    'resolution' => ['at' => '2026-12-02T09:00:00Z', 'by' => ['uuid' => 'u3', 'name' => 'Bob']],
                ],
            ],
            'page' => 1, 'per_page' => 50, 'total' => 2,
        ])));
        $result = $service->listComments('obj/1', new PageOptions(page: 1, perPage: 50));

        $this->assertSame('/customer-api/v1/object/obj%2F1/comments', $this->request()->getUri()->getPath());
        $this->assertSame('page=1&per_page=50', $this->request()->getUri()->getQuery());
        $this->assertSame(2, $result->total);
        $this->assertSame('Ann', $result->items[0]->author->name);
        $this->assertNull($result->items[0]->resolution);
        $this->assertNull($result->items[1]->author->name);
        $this->assertSame('2026-12-01T11:00:00Z', $result->items[1]->writtenAt);
        $this->assertSame('2026-12-02T09:00:00Z', $result->items[1]->resolution->at);
        $this->assertSame('Bob', $result->items[1]->resolution->by->name);
        $this->assertSame('u3', $result->items[1]->resolution->by->uuid);
    }

    #[Test]
    public function createCommentPostsTextAndReadsLocationUuid(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(201, [
            'Location-UUID' => 'new-comment',
            'Location' => '/customer-api/v1/object/o1/comments/other',
        ]));
        $uuid = $service->createComment('o1', new ObjectCommentInput('Hello'));

        $this->assertSame('new-comment', $uuid);
        $this->assertSame('POST', $this->request()->getMethod());
        $this->assertSame('/customer-api/v1/object/o1/comments', $this->request()->getUri()->getPath());
        $this->assertSame('{"text":"Hello"}', (string) $this->request()->getBody());
    }

    #[Test]
    public function createCommentFallsBackToLocationHeader(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(201, [
            'Location' => '/customer-api/v1/object/o1/comments/from-location',
        ]));

        $this->assertSame('from-location', $service->createComment('o1', new ObjectCommentInput('Hi')));
    }

    #[Test]
    public function createCommentWithoutHeadersThrows(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(201));
        $this->expectException(\RuntimeException::class);
        $service->createComment('o1', new ObjectCommentInput('Hi'));
    }

    #[Test]
    public function createCommentPreservesApiErrors(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(400, [], '{"message":"text empty"}'));
        try {
            $service->createComment('o1', new ObjectCommentInput(''));
            $this->fail('Expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(400, $e->statusCode);
        }
    }

    #[Test]
    public function deleteResolveAndReopenCommentUseExpectedRequests(): void
    {
        $service = $this->createService(
            ObjectsService::class,
            new GuzzleResponse(204),
            new GuzzleResponse(204),
            new GuzzleResponse(204),
        );
        $service->deleteComment('o 1', 'c/1');
        $service->resolveComment('o1', 'c1');
        $service->reopenComment('o1', 'c1');

        $this->assertSame('DELETE', $this->request(0)->getMethod());
        $this->assertSame('/customer-api/v1/object/o%201/comments/c%2F1', $this->request(0)->getUri()->getPath());
        $this->assertSame('PUT', $this->request(1)->getMethod());
        $this->assertSame('/customer-api/v1/object/o1/comments/c1/resolution', $this->request(1)->getUri()->getPath());
        $this->assertSame('', (string) $this->request(1)->getBody());
        $this->assertSame('DELETE', $this->request(2)->getMethod());
        $this->assertSame('/customer-api/v1/object/o1/comments/c1/resolution', $this->request(2)->getUri()->getPath());
    }

    // --- Paged history ---

    #[Test]
    public function pagedHistoryDecodesHasMore(): void
    {
        $entries = [['type' => 'asset', 'properties' => ['name' => 'Desk']]];
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(200, [], $this->json([
            'items' => $entries, 'page' => 2, 'per_page' => 1, 'has_more' => true,
        ])));
        $page = $service->pagedHistory('o/1', new HistoryListOptions(page: 2, perPage: 1));

        $this->assertSame('/customer-api/v1/object/o%2F1/paged-history', $this->request()->getUri()->getPath());
        $this->assertSame('page=2&per_page=1', $this->request()->getUri()->getQuery());
        $this->assertSame($entries, $page->items);
        $this->assertSame(2, $page->page);
        $this->assertSame(1, $page->perPage);
        $this->assertTrue($page->hasMore);
    }

    #[Test]
    public function pagedHistoryDefaultsHasMoreToFalse(): void
    {
        $service = $this->createService(ObjectsService::class, new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"has_more":false}'));
        $page = $service->pagedHistory('o1');

        $this->assertFalse($page->hasMore);
        $this->assertSame('', $this->request()->getUri()->getQuery());
    }

    // --- Tasks ---

    #[Test]
    public function taskListPagedLowercasesSortAndEncodesFilters(): void
    {
        $service = $this->createService(TasksService::class, new GuzzleResponse(200, [], $this->json([
            'items' => [$this->taskData(['tags' => ['Summer festival']])],
            'page' => 1, 'per_page' => 20, 'total' => 1, 'sort' => ['deadline' => 'desc'],
        ])));
        $result = $service->listPaged(new ListOptions(
            page: 1,
            perPage: 20,
            sort: ['title' => SortDirection::Asc, 'deadline' => SortDirection::Desc],
            filters: [FilterEntry::in('tags', 'Summer festival', 'Team north'), FilterEntry::eq('status', 'open')],
        ));

        $this->assertSame('/customer-api/v1/task-management/task-list', $this->request()->getUri()->getPath());
        $this->assertSame(
            'page=1&per_page=20&sort[deadline]=desc&sort[title]=asc'
            . '&filter[tags][in][]=Summer%20festival&filter[tags][in][]=Team%20north&filter[status][eq]=open',
            urldecode_brackets($this->request()->getUri()->getQuery()),
        );
        $this->assertSame(1, $result->total);
        $this->assertSame(['deadline' => 'desc'], $result->sort);
        $this->assertSame(['Summer festival'], $result->items[0]->tags);
        $this->assertInstanceOf(TaskResponse::class, $result->items[0]);
    }

    #[Test]
    public function taskListPagedAcceptsEmptyArraySortAndNoOptions(): void
    {
        $service = $this->createService(TasksService::class, new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"total":0,"sort":[]}'));
        $result = $service->listPaged();

        $this->assertSame('', $this->request()->getUri()->getQuery());
        $this->assertSame([], $result->sort);
    }

    #[Test]
    public function taskListPagedAcceptsEmptyObjectSortAndMissingSort(): void
    {
        $service = $this->createService(
            TasksService::class,
            new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"total":0,"sort":{}}'),
            new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"total":0}'),
        );
        $this->assertSame([], $service->listPaged()->sort);
        $this->assertSame([], $service->listPaged()->sort);
    }

    #[Test]
    public function taskListPagedRejectsNonEmptyListSort(): void
    {
        $service = $this->createService(TasksService::class, new GuzzleResponse(200, [], '{"items":[],"sort":["x"]}'));
        $this->expectException(\UnexpectedValueException::class);
        $service->listPaged();
    }

    #[Test]
    public function taskResponseDecodesTagsAndMayOpen(): void
    {
        $task = TaskResponse::fromArray($this->taskData([
            'tags' => ['a', 'b'],
            'references' => [['type' => 'asset', 'uuid' => 'x', 'name' => 'X', 'id' => 1, 'status' => 'open', 'may_open' => true]],
        ]));
        $this->assertSame(['a', 'b'], $task->tags);
        $this->assertTrue($task->references[0]->mayOpen);
        $this->assertSame('2026-12-01T10:00:00+00:00', $task->createdAt);

        $legacy = TaskResponse::fromArray($this->taskData([
            'references' => [['type' => 'asset', 'uuid' => 'x', 'name' => 'X', 'id' => 1, 'status' => 'open']],
        ]));
        $this->assertSame([], $legacy->tags);
        $this->assertFalse($legacy->references[0]->mayOpen);
        $this->assertInstanceOf(TaskReference::class, $legacy->references[0]);
    }

    #[Test]
    public function createTaskTagsAreOmittedWhenNull(): void
    {
        $base = ['title' => 't', 'deadline' => null, 'assignees' => [], 'references' => [], 'reminders' => null, 'recurringSchedule' => null];

        $this->assertArrayNotHasKey('tags', (new CreateTaskRequest(...$base))->toArray());
        $this->assertSame(['x', 'y'], (new CreateTaskRequest(...$base, tags: ['x', 'y']))->toArray()['tags']);
    }

    #[Test]
    public function updateTaskTagsOmittedWhenNullAndEmptyArrayClears(): void
    {
        $base = ['title' => 't', 'deadline' => null, 'assignees' => [], 'references' => [], 'reminders' => null, 'recurringSchedule' => null];

        $this->assertArrayNotHasKey('tags', (new UpdateTaskRequest(...$base))->toArray());
        $this->assertSame([], (new UpdateTaskRequest(...$base, tags: []))->toArray()['tags']);
        $this->assertStringContainsString('"tags":["x"]', json_encode((new UpdateTaskRequest(...$base, tags: ['x']))->toArray()));
    }

    #[Test]
    public function deprecatedTaskListStillWorks(): void
    {
        $service = $this->createService(TasksService::class, new GuzzleResponse(200, [], $this->json([$this->taskData()])));
        $tasks = $service->list();

        $this->assertSame('/customer-api/v1/task-management/tasks', $this->request()->getUri()->getPath());
        $this->assertCount(1, $tasks);
        $this->assertTrue($this->isDeprecated(TasksService::class, 'list'));
        $this->assertTrue($this->isDeprecated(UsersService::class, 'list'));
        $this->assertTrue($this->isDeprecated(ObjectsService::class, 'history'));
        $this->assertFalse($this->isDeprecated(TasksService::class, 'listPaged'));
    }

    private function isDeprecated(string $class, string $method): bool
    {
        $doc = (new \ReflectionMethod($class, $method))->getDocComment();

        return $doc !== false && str_contains($doc, '@deprecated');
    }

    // --- Users ---

    #[Test]
    public function userListPagedEncodesSortAndFilters(): void
    {
        $service = $this->createService(UsersService::class, new GuzzleResponse(200, [], $this->json([
            'items' => [[
                'uuid' => 'u1', 'id' => 1, 'email' => 'm@example.com', 'firstname' => 'Max', 'lastname' => 'Miller',
                'display_name' => 'Max Miller', 'is_active' => true,
            ]],
            'page' => 1, 'per_page' => 10, 'total' => 1, 'sort_by' => 'lastname', 'order' => 'asc',
        ])));
        $result = $service->listPaged(new UserListOptions(
            page: 1,
            perPage: 10,
            sortBy: UserSortBy::Lastname,
            order: UserSortOrder::Asc,
            filters: [FilterEntry::like('lastname', 'Mill')],
        ));

        $this->assertSame('/customer-api/v1/user-list', $this->request()->getUri()->getPath());
        $this->assertSame(
            'page=1&per_page=10&sort_by=lastname&order=asc&filter[lastname][like][]=Mill',
            urldecode_brackets($this->request()->getUri()->getQuery()),
        );
        $this->assertSame(1, $result->total);
        $this->assertSame('lastname', $result->sortBy);
        $this->assertCount(1, $result->items);
    }

    #[Test]
    public function userSortByHasFirstnameAndLastname(): void
    {
        $this->assertSame('firstname', UserSortBy::Firstname->value);
        $this->assertSame('lastname', UserSortBy::Lastname->value);
    }

    // --- Files ---

    #[Test]
    public function filesListPagedStripsSortAndSendsFilters(): void
    {
        $service = $this->createService(FilesService::class, new GuzzleResponse(200, [], $this->json([
            'items' => [[
                'uuid' => 'f1', 'name' => 'invoice.pdf', 'type' => 'application/pdf', 'size' => 10,
                'creator_id' => 1, 'created_at' => '2026-12-01T10:00:00+00:00',
                'data_uri' => '/file/f1/data', 'thumbnail_uri' => '/file/f1/thumbnail',
            ]],
            'page' => 3, 'per_page' => 5, 'total' => 11, 'sort' => [],
        ])));
        $result = $service->listPaged(new ListOptions(
            page: 3,
            perPage: 5,
            sort: ['name' => SortDirection::Asc],
            filters: [FilterEntry::eq('type', 'application/pdf')],
        ));

        $this->assertSame('/customer-api/v1/files', $this->request()->getUri()->getPath());
        $this->assertSame(
            'page=3&per_page=5&filter[type][eq]=application%2Fpdf',
            urldecode_brackets($this->request()->getUri()->getQuery()),
        );
        $this->assertSame(11, $result->total);
        $this->assertSame(3, $result->page);
        $this->assertSame('invoice.pdf', $result->items[0]->name);
    }

    #[Test]
    public function filesListPagedWithoutOptionsSendsNoQuery(): void
    {
        $service = $this->createService(FilesService::class, new GuzzleResponse(200, [], '{"items":[],"page":1,"per_page":50,"total":0}'));
        $service->listPaged();

        $this->assertSame('', $this->request()->getUri()->getQuery());
    }

    // --- Persons ---

    #[Test]
    public function personListOptionsEncodeFiltersAndQuickSearch(): void
    {
        $options = new PersonListOptions(
            page: 1,
            perPage: 5,
            sort: ['name' => SortDirection::Desc],
            filters: [FilterEntry::like('email', '@example.com')],
            quickSearch: 'Max Miller',
        );

        $this->assertSame(
            'page=1&per_page=5&sort[name]=DESC&filter[email][like][]=%40example.com&quick_search=Max%20Miller',
            urldecode_brackets($options->toQueryString()),
        );
        $this->assertSame('', (new PersonListOptions())->toQueryString());
    }

    #[Test]
    public function personsAllKeepsFiltersAndQuickSearch(): void
    {
        $page = '{"items":[],"page":1,"per_page":2,"total":0,"sort":[]}';
        $service = $this->createService(PersonsService::class, new GuzzleResponse(200, [], $page));
        iterator_to_array($service->all(new PersonListOptions(
            perPage: 2,
            filters: [FilterEntry::eq('lastname', 'X')],
            quickSearch: 'q',
        )));

        $this->assertStringContainsString('quick_search=q', $this->request()->getUri()->getQuery());
        $this->assertStringContainsString('filter%5Blastname%5D%5Beq%5D=X', $this->request()->getUri()->getQuery());
    }

    // --- ListOptions ---

    #[Test]
    public function listOptionsSortKeysAreSortedAndLowercaseVariantDoesNotAffectDefault(): void
    {
        $options = new ListOptions(sort: ['b' => SortDirection::Desc, 'a' => SortDirection::Asc]);

        $this->assertSame('sort[a]=ASC&sort[b]=DESC', $options->toQueryString());
        $this->assertSame('sort[a]=asc&sort[b]=desc', $options->toLowercaseSortQueryString());
    }

    // --- Rentals ---

    private function rentalRequest(array $extra = []): CreateRentalCaseRequest
    {
        return new CreateRentalCaseRequest(...$extra + [
            'title' => 'Event',
            'issueDate' => '2026-12-20',
            'dueDate' => '2026-12-21',
            'comment' => '',
            'responsibleUserUuid' => 'u1',
            'renter' => new RentalCaseRenter(RenterType::Plain, 'Ann'),
            'references' => [new RentalCaseReferenceInput(RentalCaseReferenceType::Asset, 'o1')],
            'attachments' => [],
        ]);
    }

    #[Test]
    public function createWithResultReturnsSkippedObjectUuids(): void
    {
        $service = $this->createService(RentalsService::class, new GuzzleResponse(
            201,
            ['Location-UUID' => 'r1'],
            '{"skipped_object_uuids":["o2","o3"]}',
        ));
        $result = $service->createWithResult($this->rentalRequest());

        $this->assertSame('r1', $result->uuid);
        $this->assertSame(['o2', 'o3'], $result->skippedObjectUuids);
        $this->assertSame('/customer-api/v1/rental-management/rental-case', $this->request()->getUri()->getPath());
    }

    #[Test]
    public function createWithResultNeverReturnsNullSkippedList(): void
    {
        $bodies = ['', '  ', '{}', '[]', '{"skipped_object_uuids":null}', 'not json', '{"skipped_object_uuids":"x"}', '{"skipped_object_uuids":[1]}', 'null'];
        $service = $this->createService(
            RentalsService::class,
            ...array_map(fn(string $b) => new GuzzleResponse(201, ['Location' => '/customer-api/v1/rental-management/rental-case/r9'], $b), $bodies),
        );

        foreach ($bodies as $body) {
            $result = $service->createWithResult($this->rentalRequest());
            $this->assertSame('r9', $result->uuid, "body: $body");
            $this->assertSame([], $result->skippedObjectUuids, "body: $body");
        }
    }

    #[Test]
    public function createKeepsSignatureAndReturnsUuid(): void
    {
        $service = $this->createService(RentalsService::class, new GuzzleResponse(
            201,
            ['Location-UUID' => 'r1'],
            '{"skipped_object_uuids":["o2"]}',
        ));

        $this->assertSame('r1', $service->create($this->rentalRequest()));
    }

    #[Test]
    public function createRentalRequestTagsAndNotifyOmittedWhenNull(): void
    {
        $this->assertArrayNotHasKey('tags', $this->rentalRequest()->toArray());
        $this->assertArrayNotHasKey('notify', $this->rentalRequest()->toArray());

        $data = $this->rentalRequest(['tags' => ['vip'], 'notify' => false])->toArray();
        $this->assertSame(['vip'], $data['tags']);
        $this->assertFalse($data['notify']);
    }

    #[Test]
    public function updateRentalRequestTagsAndNotifyOmittedWhenNull(): void
    {
        $args = [
            'title' => 'E', 'issueDate' => '2026-12-20', 'dueDate' => '2026-12-21', 'comment' => '',
            'responsibleUserUuid' => 'u1', 'renter' => new RentalCaseRenter(RenterType::Plain, 'Ann'),
            'references' => [], 'attachments' => [],
        ];

        $data = (new UpdateRentalCaseRequest(...$args))->toArray();
        $this->assertArrayNotHasKey('tags', $data);
        $this->assertArrayNotHasKey('notify', $data);

        $cleared = (new UpdateRentalCaseRequest(...$args, tags: [], notify: false))->toArray();
        $this->assertSame([], $cleared['tags']);
        $this->assertFalse($cleared['notify']);
        $this->assertStringContainsString('"tags":[]', json_encode($cleared));

        $this->assertSame(['vip'], (new UpdateRentalCaseRequest(...$args, tags: ['vip']))->toArray()['tags']);
    }

    #[Test]
    public function rentalCaseResponseDecodesTagsNotifyAndMayOpen(): void
    {
        $data = [
            'uuid' => 'r1', 'status' => 'requested', 'title' => 'T',
            'references' => [['type' => 'asset', 'uuid' => 'o1', 'name' => 'O', 'id' => 1, 'may_open' => true]],
            'tags' => ['vip'], 'notify' => true,
        ];
        $case = RentalCaseResponse::fromArray($data);

        $this->assertSame(['vip'], $case->tags);
        $this->assertTrue($case->notify);
        $this->assertTrue($case->references[0]->mayOpen);

        unset($data['tags'], $data['notify'], $data['references'][0]['may_open']);
        $legacy = RentalCaseResponse::fromArray($data);
        $this->assertSame([], $legacy->tags);
        $this->assertFalse($legacy->notify);
        $this->assertFalse($legacy->references[0]->mayOpen);
        $this->assertInstanceOf(RentalCaseReference::class, $legacy->references[0]);
    }

    // --- Field definitions ---

    #[Test]
    public function fieldDefinitionDecodesNewTypesMetaFlagAndListDefault(): void
    {
        $base = [
            'uuid' => 'd1', 'field_key' => 'tags', 'label' => 'Tags', 'attributes' => [], 'relations' => [],
            'comment' => null, 'possible_values' => ['a', 'b'],
        ];

        $multi = FieldDefinition::fromArray($base + [
            'field_type' => ['name' => 'MULTI_SELECT', 'constraints' => []],
            'default_value' => ['a', 'b'], 'is_meta_field' => true,
        ]);
        $this->assertSame(FieldTypeName::MultiSelect, $multi->fieldType->name);
        $this->assertTrue($multi->isMetaField);
        $this->assertSame(['a', 'b'], $multi->defaultValue);
        $this->assertSame(['a', 'b'], $multi->defaultValueStrings());

        $category = FieldDefinition::fromArray($base + [
            'field_type' => ['name' => 'CATEGORY'], 'default_value' => 'x',
        ]);
        $this->assertSame(FieldTypeName::Category, $category->fieldType->name);
        $this->assertFalse($category->isMetaField);
        $this->assertNull($category->defaultValueStrings());

        $mixed = FieldDefinition::fromArray($base + ['field_type' => ['name' => 'TEXT'], 'default_value' => ['a', 1]]);
        $this->assertNull($mixed->defaultValueStrings());
        $this->assertSame([], FieldDefinition::fromArray($base + ['field_type' => ['name' => 'TEXT'], 'default_value' => []])->defaultValueStrings());
    }

    #[Test]
    public function rentalUpdateSendsStatusOnlyWhenSet(): void
    {
        $args = [
            'title' => 'x', 'renter' => new RentalCaseRenter(RenterType::Plain, 'Bob'),
            'comment' => '', 'references' => [], 'attachments' => [],             'issueDate' => '2026-01-01', 'dueDate' => '2026-01-02', 'responsibleUserUuid' => 'u',
        ];

        $this->assertArrayNotHasKey('status', (new UpdateRentalCaseRequest(...$args))->toArray());
        $this->assertSame('borrowed', (new UpdateRentalCaseRequest(...$args, status: RentalCaseStatus::Borrowed))->toArray()['status']);
    }

    #[Test]
    public function taskReferenceStatusAndSlug(): void
    {
        $this->assertSame(['type' => 'asset', 'uuid' => 'o'], (new TaskReferenceInput(TaskReferenceType::Asset, 'o'))->toArray());
        $this->assertSame('done', (new TaskReferenceInput(TaskReferenceType::Asset, 'o', TaskReferenceStatus::Done))->toArray()['status']);

        $task = TaskResponse::fromArray(['uuid' => 't', 'title' => 'T', 'status' => 'open', 'author' => 'u', 'slug' => 'TASK-1']);
        $this->assertSame('TASK-1', $task->slug);
    }
}

/** Decodes percent-encoded brackets only so assertions stay readable. */
function urldecode_brackets(string $query): string
{
    return str_replace(['%5B', '%5D'], ['[', ']'], $query);
}
