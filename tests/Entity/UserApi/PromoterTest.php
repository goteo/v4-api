<?php

namespace App\Tests\Entity\UserApi;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\User\Promoter;
use App\Entity\User\User;
use App\Factory\User\UserFactory;
use App\Tests\Fixtures\TestUser;
use App\Tests\Traits\RequestingTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PromoterTest extends ApiTestCase
{
    use Factories;
    use ResetDatabase;
    use RequestingTestTrait;

    private const IBAN = 'ES9121000418450200051332';

    private const CONTACTS = [
        ['type' => 'email', 'value' => 'promoter@example.com', 'preferred' => true],
        ['type' => 'phone', 'value' => '+34 600 000 000', 'preferred' => false],
    ];

    private const PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    public function setUp(): void
    {
        self::bootKernel();
    }

    public function testGetIsEmptyByDefault(): void
    {
        $user = TestUser::get();

        $response = $this->get($user, $user, Response::HTTP_OK);

        $this->assertArrayNotHasKey('iban', $response->toArray());
        $this->assertStringContainsString('no-store', $response->getHeaders()['cache-control'][0]);
        $this->assertStringContainsString('private', $response->getHeaders()['cache-control'][0]);
    }

    public function testUserNotFound(): void
    {
        $this->request('GET', '/v4/users/999/promoter', [
            'headers' => $this->withAuthHeader(TestUser::get()),
        ], Response::HTTP_NOT_FOUND);
    }

    public function testUpdate(): void
    {
        $user = TestUser::get();
        $data = ['iban' => self::IBAN, 'contacts' => self::CONTACTS, 'termsVersion' => '2026-01'];

        $this->patch($user, ['iban' => 'es91 2100 0418 4502 0005 1332'] + $data, Response::HTTP_OK);
        $this->assertJsonContains($data);

        $response = $this->get($user, $user, Response::HTTP_OK);
        $this->assertJsonContains($data);
        $this->assertArrayHasKey('termsAcceptedAt', $response->toArray());

        $row = $this->getEntityManager()->getConnection()->fetchAssociative('SELECT * FROM user_promoter');
        $this->assertStringNotContainsString(self::IBAN, $row['iban']);
        $this->assertStringNotContainsString('promoter@example.com', $row['contacts']);
    }

    public function testPartialUpdateKeepsOtherFields(): void
    {
        $user = TestUser::get();

        $this->patch($user, ['iban' => self::IBAN, 'contacts' => self::CONTACTS], Response::HTTP_OK);
        $this->patch($user, ['contacts' => [self::CONTACTS[0]]], Response::HTTP_OK);

        $data = $this->get($user, $user, Response::HTTP_OK)->toArray();
        $this->assertSame(self::IBAN, $data['iban']);
        $this->assertCount(1, $data['contacts']);
    }

    /**
     * @dataProvider provideInvalidData
     */
    public function testInvalidUpdate(array $data): void
    {
        $this->patch(TestUser::get(), $data, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function provideInvalidData(): array
    {
        [$email, $phone] = self::CONTACTS;

        return [
            'IBAN checksum' => [['iban' => 'ES9121000418450200051333']],
            'no contacts' => [['contacts' => []]],
            'no preferred contact' => [['contacts' => [$phone]]],
            'two preferred contacts' => [['contacts' => [$email, $email]]],
            'blank contact' => [['contacts' => [['value' => ' '] + $email]]],
            'contact without type' => [['contacts' => [['value' => 'someone', 'preferred' => true]]]],
            'invalid email' => [['contacts' => [['value' => 'not-an-email'] + $email]]],
        ];
    }

    public function testTermsDateOnlyChangesWithTheVersion(): void
    {
        $user = TestUser::get();
        $this->patch($user, ['termsVersion' => '1'], Response::HTTP_OK);

        $past = '2026-01-01 00:00:00';
        $this->getEntityManager()->getConnection()->executeStatement('UPDATE user_promoter SET terms_accepted_at = ?', [$past]);
        $this->getEntityManager()->clear();

        $data = $this->patch($user, ['termsVersion' => '1', 'iban' => self::IBAN], Response::HTTP_OK)->toArray();
        $this->assertStringStartsWith('2026-01-01', $data['termsAcceptedAt']);

        $data = $this->patch($user, ['termsVersion' => '2'], Response::HTTP_OK)->toArray();
        $this->assertStringStartsNotWith('2026-01-01', $data['termsAcceptedAt']);
    }

    public function testReadOnlyFieldsAreIgnored(): void
    {
        $user = TestUser::get();
        $other = $this->createOther();

        $this->patch($user, [
            'iban' => self::IBAN,
            'user' => \sprintf('/v4/users/%d', $other->getId()),
            'termsAcceptedAt' => '2000-01-01T00:00:00+00:00',
            'bankCertificateUploadedAt' => '2000-01-01T00:00:00+00:00',
            'bankCertificateKey' => 'certificates/1/stolen',
        ], Response::HTTP_OK);

        $promoter = $this->getPromoter($user);
        $this->assertNull($promoter->getTermsAcceptedAt());
        $this->assertNull($promoter->getBankCertificateUploadedAt());
        $this->assertNull($promoter->getBankCertificateKey());
        $this->assertNull($this->getPromoter($other));
    }

    public function testAccess(): void
    {
        $user = TestUser::get();
        $other = $this->createOther();
        $admin = $this->createOther('admin', ['ROLE_ADMIN']);

        $this->patch($user, ['iban' => self::IBAN], Response::HTTP_OK);
        $this->upload($user, $user, self::PDF, Response::HTTP_CREATED);

        foreach (['promoter', 'promoter/certificate'] as $path) {
            $uri = \sprintf('/v4/users/%d/%s', $user->getId(), $path);
            $accept = ['Accept' => '*/*'];

            $this->request('GET', $uri, ['headers' => $accept], Response::HTTP_UNAUTHORIZED);
            $this->request('GET', $uri, ['headers' => $accept + $this->withAuthHeader($other)], Response::HTTP_FORBIDDEN);
            $this->request('GET', $uri, ['headers' => $accept + $this->withAuthHeader($admin)], Response::HTTP_OK);
        }

        $this->request('PATCH', \sprintf('/v4/users/%d/promoter', $user->getId()), [
            'headers' => $this->withAuthHeader($other),
            'json' => ['iban' => 'DE89370400440532013000'],
        ], Response::HTTP_FORBIDDEN);

        $key = $this->getPromoter($user)->getBankCertificateKey();
        $this->upload($user, $other, self::PDF, Response::HTTP_FORBIDDEN);
        $this->upload($user, null, self::PDF, Response::HTTP_UNAUTHORIZED);

        $this->getEntityManager()->clear();
        $this->assertSame($key, $this->getPromoter($user)->getBankCertificateKey());
        $this->assertSame(self::IBAN, $this->getPromoter($user)->getIban());
    }

    public function testUploadCertificate(): void
    {
        $user = TestUser::get();

        $response = $this->upload($user, $user, self::PDF, Response::HTTP_CREATED);
        $this->assertArrayHasKey('bankCertificateUploadedAt', $response->toArray());

        $key = $this->getPromoter($user)->getBankCertificateKey();
        $this->assertStringStartsWith(\sprintf('certificates/%d/', $user->getId()), $key);
        $this->assertStringNotContainsString(\basename($key), $response->getContent());

        // Later updates keep the certificate
        $this->patch($user, ['iban' => self::IBAN], Response::HTTP_OK);
        $this->getEntityManager()->clear();
        $this->assertSame($key, $this->getPromoter($user)->getBankCertificateKey());

        $response = $this->get($user, $user, Response::HTTP_OK, '/certificate');
        $headers = $response->getHeaders();
        $this->assertStringContainsString('attachment', $headers['content-disposition'][0]);
        $this->assertStringContainsString('no-store', $headers['cache-control'][0]);
        $this->assertSame('nosniff', $headers['x-content-type-options'][0]);
    }

    public function testUploadInvalidCertificate(): void
    {
        $user = TestUser::get();

        // Says to be a PDF, but is not
        $this->upload($user, $user, '<script>alert(1)</script>', Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->upload($user, $user, self::PDF.\str_repeat('0', 10 * 1024 * 1024), Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->upload($user, $user, null, Response::HTTP_UNPROCESSABLE_ENTITY);

        $this->assertNull($this->getPromoter($user));
    }

    public function testCertificateNotFound(): void
    {
        $user = TestUser::get();

        $this->get($user, $user, Response::HTTP_NOT_FOUND, '/certificate');
    }

    public function testCertificateIsDeletedWithTheUser(): void
    {
        $user = TestUser::get();
        $this->upload($user, $user, self::PDF, Response::HTTP_CREATED);

        /** @var MockHttpClient */
        $storage = static::getContainer()->get('app.test.storage_http_client');
        $requests = $storage->getRequestsCount();

        $em = $this->getEntityManager();
        $em->remove($em->find(User::class, $user->getId()));
        $em->flush();

        $this->assertSame($requests + 1, $storage->getRequestsCount());
        $this->assertSame(0, $em->getRepository(Promoter::class)->count([]));
    }

    private function get(User $user, User $as, int $expectedCode, string $path = ''): ResponseInterface
    {
        return $this->request('GET', \sprintf('/v4/users/%d/promoter%s', $user->getId(), $path), [
            'headers' => ['Accept' => '*/*'] + $this->withAuthHeader($as),
        ], $expectedCode);
    }

    private function patch(User $user, array $data, int $expectedCode): ResponseInterface
    {
        return $this->request('PATCH', \sprintf('/v4/users/%d/promoter', $user->getId()), [
            'headers' => $this->withAuthHeader($user),
            'json' => $data,
        ], $expectedCode);
    }

    private function upload(User $user, ?User $as, ?string $content, int $expectedCode): ResponseInterface
    {
        $files = [];

        if ($content !== null) {
            $path = \tempnam(\sys_get_temp_dir(), 'certificate');
            \file_put_contents($path, $content);

            $files['file'] = new UploadedFile($path, 'certificate.pdf', 'application/pdf', null, true);
        }

        $response = static::createClient()->request('POST', \sprintf('/v4/users/%d/promoter/certificate', $user->getId()), [
            'headers' => [
                'Content-Type' => 'multipart/form-data',
                ...($as ? $this->withAuthHeader($as) : []),
            ],
            'extra' => ['files' => $files],
        ]);

        $this->assertResponseStatusCodeSame($expectedCode);

        return $response;
    }

    private function createOther(string $handle = 'other_user', array $roles = []): User
    {
        return UserFactory::new([
            'handle' => $handle,
            'email' => "$handle@example.com",
            'roles' => $roles,
        ])->create()->_real();
    }

    private function getPromoter(User $user): ?Promoter
    {
        return $this->getEntityManager()->find(Promoter::class, $user->getId());
    }

    private function getEntityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
