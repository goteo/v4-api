<?php

namespace App\Controller;

use App\ApiResource\User\PromoterApiResource;
use App\Repository\User\PromoterRepository;
use App\Service\PrivateStorageService;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypes;

/**
 * Downloads the bank certificate of a Promoter. Access is checked by the API operation.
 */
#[AsController]
class PromoterCertificateController
{
    public function __construct(
        private PromoterRepository $promoterRepository,
        private PrivateStorageService $privateStorage,
    ) {}

    public function __invoke(PromoterApiResource $data): Response
    {
        $key = $this->promoterRepository->find($data->user->id)?->getBankCertificateKey();

        if ($key === null) {
            throw new NotFoundHttpException('This User has no bank certificate.');
        }

        $object = $this->privateStorage->get($key);
        $type = $object->getContentType() ?? 'application/octet-stream';
        $extension = MimeTypes::getDefault()->getExtensions($type)[0] ?? 'bin';

        return new Response($object->getBody()->getContentAsString(), Response::HTTP_OK, [
            'Content-Type' => $type,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                \sprintf('bank-certificate-%d.%s', $data->user->id, $extension)
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
