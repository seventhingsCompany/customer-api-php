<?php

declare(strict_types=1);

namespace Seventhings\Files;

use Seventhings\Helpers;
use Seventhings\HttpClient;
use Seventhings\Models\FileListResponse;
use Seventhings\Models\FileResponse;
use Seventhings\Models\ListOptions;

final class FilesService
{
    public function __construct(private readonly HttpClient $httpClient) {}

    /**
     * Returns the first page of files (server default page size) without
     * filtering. Use {@see listPaged()} for pagination and filtering.
     *
     * @return FileResponse[]
     */
    public function list(): array
    {
        $response = $this->httpClient->get('files');

        return array_map(
            fn(array $item) => FileResponse::fromArray($item),
            $response->json()['items'],
        );
    }

    /**
     * Returns one page of files. Supports page, perPage and filters on the
     * fields uuid, name, type, size and created_at (e.g.
     * FilterEntry::like('name', 'invoice')); an unknown filter field is
     * refused by the API with 400. Sort is not supported by this endpoint and
     * is not sent.
     */
    public function listPaged(?ListOptions $options = null): FileListResponse
    {
        if ($options !== null && $options->sort !== []) {
            $options = new ListOptions($options->page, $options->perPage, [], $options->filters);
        }

        return FileListResponse::fromArray($this->httpClient->get('files', $options)->json());
    }

    public function get(string $uuid): FileResponse
    {
        $response = $this->httpClient->get('file/' . $uuid);

        return FileResponse::fromArray($response->json());
    }

    /**
     * @param resource|string $stream
     */
    public function upload(string $filename, mixed $stream): string
    {
        $response = $this->httpClient->postMultipart('file', [
            [
                'name' => 'data',
                'contents' => $stream,
                'filename' => $filename,
            ],
        ]);

        return Helpers::uuidFromFileUpload($response);
    }

    public function getData(string $uuid): string
    {
        return $this->httpClient->getRaw('file/' . $uuid . '/data')->body;
    }

    /**
     * Downloads the default thumbnail, or one fitted within $width x $height
     * (aspect ratio preserved) when both are given. Dimensions must be between
     * 1 and 2000 pixels. The API creates and caches new sizes and may reject
     * excess sizes with 422.
     */
    public function getThumbnail(string $uuid, ?int $width = null, ?int $height = null): string
    {
        $path = 'file/' . $uuid . '/thumbnail';
        if ($width !== null || $height !== null) {
            if ($width === null || $height === null || $width < 1 || $width > 2000 || $height < 1 || $height > 2000) {
                throw new \InvalidArgumentException('thumbnail width and height must both be between 1 and 2000');
            }
            $path .= '?width=' . $width . '&height=' . $height;
        }

        return $this->httpClient->getRaw($path)->body;
    }
}
