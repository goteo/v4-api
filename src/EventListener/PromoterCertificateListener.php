<?php

namespace App\EventListener;

use App\Entity\User\User;
use App\Repository\User\PromoterRepository;
use App\Service\PrivateStorageService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/**
 * Deletes the bank certificate of the Users being deleted,
 * after the flush so that it is kept if the deletion of the User fails.
 */
#[AsEntityListener(event: Events::preRemove, method: 'preRemove', entity: User::class)]
#[AsDoctrineListener(event: Events::postFlush)]
class PromoterCertificateListener
{
    /** @var string[] */
    private array $keys = [];

    public function __construct(
        private PromoterRepository $promoterRepository,
        private PrivateStorageService $privateStorage,
    ) {}

    public function preRemove(User $user): void
    {
        $key = $this->promoterRepository->find($user->getId())?->getBankCertificateKey();

        if ($key !== null) {
            $this->keys[] = $key;
        }
    }

    public function postFlush(): void
    {
        $keys = $this->keys;
        $this->keys = [];

        foreach ($keys as $key) {
            $this->privateStorage->delete($key);
        }
    }
}
