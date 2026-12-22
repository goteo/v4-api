<?php

namespace App\Tests\Entity\ProjectApi;

use App\Factory\CategoryFactory;
use App\Tests\Fixtures\TestUser;
use Symfony\Component\HttpFoundation\Response;

class CreateTest extends ProjectTestCase
{
    protected function getMethod(): string
    {
        return 'POST';
    }

    public function testPostWithoutMandatoryField(): void
    {
        $this->request($this->getMethod(), self::BASE_URI, [
            'headers' => $this->withAuthHeader(TestUser::get()),
            'json' => [
                'subtitle' => 'Education for the Future',
                'territory' => ['country' => 'ES'],
                'description' => 'Detailed project description',
                'deadline' => 'minimum',
                'video' => 'https://www.youtube.com/watch?v=bnrVQHEXmOk',
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testPostWithInvalidCategories(): void
    {
        $this->request($this->getMethod(), self::BASE_URI, [
            'headers' => $this->withAuthHeader(TestUser::get()),
            'json' => [
                'subtitle' => 'Education for the Future',
                'territory' => ['country' => 'ES'],
                'description' => 'Detailed project description',
                'deadline' => 'minimum',
                'video' => 'https://www.youtube.com/watch?v=bnrVQHEXmOk',
                'categories' => 'nonexistent-categories',
            ],
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    private function getValidPayload(array $overrides = []): array
    {
        return \array_merge([
            'title' => 'Education for the Future',
            'subtitle' => 'Learning together',
            'categories' => [\sprintf('/v4/categories/%s', CategoryFactory::first()->getId())],
            'territory' => ['country' => 'ES'],
            'calendar' => ['release' => '2030-01-01T00:00:00+00:00'],
        ], $overrides);
    }

    public function testPostWithMaxLengthSubtitle(): void
    {
        $this->request($this->getMethod(), self::BASE_URI, [
            'headers' => $this->withAuthHeader(TestUser::get()),
            'json' => $this->getValidPayload(['subtitle' => \str_repeat('a', 255)]),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testPostWithTooLongSubtitle(): void
    {
        $this->request($this->getMethod(), self::BASE_URI, [
            'headers' => $this->withAuthHeader(TestUser::get()),
            'json' => $this->getValidPayload(['subtitle' => \str_repeat('a', 256)]),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'subtitle']]]);
    }

    public function testPostWithTooLongTitle(): void
    {
        $this->request($this->getMethod(), self::BASE_URI, [
            'headers' => $this->withAuthHeader(TestUser::get()),
            'json' => $this->getValidPayload(['title' => \str_repeat('a', 256)]),
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertJsonContains(['violations' => [['propertyPath' => 'title']]]);
    }

    public function testPostUnauthorized()
    {
        $client = static::createClient();

        $client->request(
            'POST',
            self::BASE_URI,
            [
                'json' => [
                    'title' => 'ProjectApiTest Project',
                ],
            ]
        );

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
