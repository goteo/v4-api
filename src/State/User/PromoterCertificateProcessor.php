<?php

namespace App\State\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\User\PromoterApiResource;
use App\Mapping\AutoMapper;
use App\Repository\User\PromoterRepository;
use App\Service\PrivateStorageService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PromoterCertificateProcessor implements ProcessorInterface
{
    public const FILE_FIELD = 'file';

    public function __construct(
        private PromoterRepository $promoterRepository,
        private PrivateStorageService $privateStorage,
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private AutoMapper $autoMapper,
    ) {}

    /**
     * @param PromoterApiResource $data
     *
     * @return PromoterApiResource
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = [])
    {
        $file = $this->getFile($context['request']->files->get(self::FILE_FIELD));

        $promoter = $this->promoterRepository->findOrMake($data->user->id);
        $previousKey = $promoter->getBankCertificateKey();
        $key = \sprintf('certificates/%d/%s', $data->user->id, \bin2hex(\random_bytes(16)));

        $this->privateStorage->put($key, $file);

        $promoter->setBankCertificateKey($key);
        $this->entityManager->persist($promoter);
        $this->entityManager->flush();

        // Only once the new one is safely stored
        if ($previousKey !== null) {
            $this->privateStorage->delete($previousKey);
        }

        return $this->autoMapper->map($promoter, PromoterApiResource::class);
    }

    private function getFile(mixed $file): UploadedFile
    {
        $file = $file instanceof UploadedFile ? $file : null;

        // The MIME type is guessed from the file contents, not from what the client says
        $violations = $this->validator->startContext()->atPath(self::FILE_FIELD)->validate($file, [
            new Assert\NotNull(),
            new Assert\File(maxSize: '10Mi', mimeTypes: ['application/pdf', 'image/jpeg', 'image/png']),
        ])->getViolations();

        if (\count($violations) > 0) {
            throw new ValidationException($violations);
        }

        return $file;
    }
}
