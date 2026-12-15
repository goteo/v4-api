<?php

namespace App\Mapping\Provider;

use App\ApiResource\User\PromoterApiResource;
use App\Repository\User\PromoterRepository;
use AutoMapper\Provider\ProviderInterface;

class PromoterMapProvider implements ProviderInterface
{
    public function __construct(
        private PromoterRepository $promoterRepository,
    ) {}

    /**
     * @param PromoterApiResource $source
     */
    public function provide(string $targetType, mixed $source, array $context): object|array|null
    {
        return $this->promoterRepository->findOrMake($source->user->id);
    }
}
