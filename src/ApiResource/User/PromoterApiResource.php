<?php

namespace App\ApiResource\User;

use ApiPlatform\Doctrine\Orm\State\Options;
use ApiPlatform\Metadata as API;
use ApiPlatform\OpenApi\Model;
use App\Controller\PromoterCertificateController;
use App\Entity\User\Promoter;
use App\Entity\User\PromoterContactType;
use App\State\ApiResourceStateProcessor;
use App\State\User\PromoterCertificateProcessor;
use App\State\User\PromoterStateProvider;
use AutoMapper\Attribute\MapFrom;
use AutoMapper\Attribute\MapTo;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Promoters hold the private data of a User needed to fund the Projects they own:
 * how to reach them, the bank account receiving the funds and the acceptance of the terms.\
 * \
 * The name, legal form and tax ID of a Promoter are those in the User, Person and Organization resources.\
 * \
 * All Promoter records are only visible to their respective owners and platform admins.
 * Sensitive data is encrypted before being stored in the database.
 */
#[API\ApiResource(
    shortName: 'Promoter',
    security: 'is_granted("USER_EDIT", object.user)',
    stateOptions: new Options(entityClass: Promoter::class),
    provider: PromoterStateProvider::class,
    processor: ApiResourceStateProcessor::class,
    uriTemplate: '/users/{id}/promoter',
    uriVariables: [
        'id' => new API\Link(
            fromClass: UserApiResource::class,
            description: 'User identifier'
        ),
    ],
    cacheHeaders: ['public' => false, 'max_age' => 0, 'no_store' => true],
)]
#[API\Get()]
#[API\Patch()]
#[API\Post(
    uriTemplate: '/users/{id}/promoter/certificate',
    inputFormats: ['multipart' => ['multipart/form-data']],
    deserialize: false,
    validate: false,
    processor: PromoterCertificateProcessor::class,
    openapi: new Model\Operation(
        summary: 'Uploads the bank certificate of a Promoter.',
        requestBody: new Model\RequestBody(
            description: 'PDF, JPG or PNG document proving the ownership of the bank account. Up to 10 MiB. Replaces the previous one.',
            content: new \ArrayObject([
                'multipart/form-data' => [
                    'schema' => [
                        'type' => 'object',
                        'required' => [PromoterCertificateProcessor::FILE_FIELD],
                        'properties' => [
                            PromoterCertificateProcessor::FILE_FIELD => ['type' => 'string', 'format' => 'binary'],
                        ],
                    ],
                ],
            ]),
            required: true,
        ),
    ),
)]
#[API\Get(
    uriTemplate: '/users/{id}/promoter/certificate',
    controller: PromoterCertificateController::class,
    outputFormats: ['binary' => ['application/octet-stream']],
    openapi: new Model\Operation(
        summary: 'Downloads the bank certificate of a Promoter.',
        responses: [
            '200' => new Model\Response(
                description: 'The bank certificate file, as it was uploaded',
                content: new \ArrayObject([
                    'application/octet-stream' => [
                        'schema' => ['type' => 'string', 'format' => 'binary'],
                    ],
                ]),
            ),
        ],
    ),
)]
class PromoterApiResource
{
    #[API\ApiProperty(identifier: true, writable: false)]
    #[MapTo(Promoter::class, ignore: true)]
    public UserApiResource $user;

    /**
     * International Bank Account Number (IBAN) of the account where the funds are to be received.
     */
    #[Assert\Iban()]
    public ?string $iban = null;

    /**
     * Means to privately reach the Promoter, exactly one of them must be the preferred one.\
     * Never made public.
     *
     * @var PromoterContact[]|null
     */
    #[Assert\Valid()]
    #[Assert\Count(min: 1)]
    #[Assert\Callback([self::class, 'validateContacts'])]
    #[MapTo(Promoter::class, transformer: [self::class, 'contactsToArrays'])]
    #[MapFrom(Promoter::class, transformer: [self::class, 'contactsFromArrays'])]
    public ?array $contacts = null;

    /**
     * The version of the promoter terms accepted. Sending it counts as accepting that version.
     */
    #[Assert\Length(min: 1, max: 255)]
    public ?string $termsVersion = null;

    /**
     * When was the current `termsVersion` accepted.
     */
    #[API\ApiProperty(writable: false)]
    #[MapTo(Promoter::class, ignore: true)]
    public ?\DateTimeInterface $termsAcceptedAt = null;

    /**
     * When was the bank certificate uploaded, if there is one.
     */
    #[API\ApiProperty(writable: false)]
    #[MapTo(Promoter::class, ignore: true)]
    public ?\DateTimeInterface $bankCertificateUploadedAt = null;

    /**
     * @param PromoterContact[]|null $contacts
     */
    public static function validateContacts(?array $contacts, ExecutionContextInterface $context): void
    {
        if (empty($contacts)) {
            return;
        }

        if (\count(\array_filter($contacts, fn(PromoterContact $c) => $c->preferred)) !== 1) {
            $context->buildViolation('Exactly one contact must be the preferred one.')->addViolation();
        }
    }

    /**
     * @param PromoterContact[]|null $contacts
     */
    public static function contactsToArrays(?array $contacts): ?array
    {
        return $contacts === null ? null : \array_map(fn(PromoterContact $c) => [
            'type' => $c->type->value,
            'value' => \trim($c->value),
            'preferred' => $c->preferred,
        ], \array_values($contacts));
    }

    /**
     * @return PromoterContact[]|null
     */
    public static function contactsFromArrays(?array $contacts): ?array
    {
        return $contacts === null ? null : \array_map(function (array $data) {
            $contact = new PromoterContact();
            $contact->type = PromoterContactType::from($data['type']);
            $contact->value = $data['value'];
            $contact->preferred = $data['preferred'];

            return $contact;
        }, $contacts);
    }
}
