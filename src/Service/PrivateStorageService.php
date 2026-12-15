<?php

namespace App\Service;

use AsyncAws\Core\Exception\Exception as AwsException;
use AsyncAws\S3\Result\GetObjectOutput;
use AsyncAws\S3\S3Client;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Stores files that must never be publicly reachable, in a S3-compatible bucket.
 */
class PrivateStorageService
{
    public function __construct(
        private S3Client $client,
        private LoggerInterface $logger,
        private string $bucket,
    ) {}

    public function put(string $key, File $file): void
    {
        $this->client->putObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            'Body' => \fopen($file->getPathname(), 'r'),
            'ContentType' => $file->getMimeType(),
        ])->resolve();
    }

    public function get(string $key): GetObjectOutput
    {
        return $this->client->getObject(['Bucket' => $this->bucket, 'Key' => $key]);
    }

    /**
     * Failures are logged instead of thrown, the file is no longer referenced by the time it is deleted.
     */
    public function delete(string $key): void
    {
        try {
            $this->client->deleteObject(['Bucket' => $this->bucket, 'Key' => $key])->resolve();
        } catch (AwsException $e) {
            $this->logger->error('Could not delete file from private storage', ['key' => $key, 'exception' => $e]);
        }
    }
}
