<?php

namespace App\State\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\User\PromoterApiResource;
use App\Mapping\AutoMapper;
use App\Repository\User\PromoterRepository;

class PromoterStateProvider implements ProviderInterface
{
    public function __construct(
        private PromoterRepository $promoterRepository,
        private AutoMapper $autoMapper,
    ) {}

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $promoter = $this->promoterRepository->findOrMake((int) $uriVariables['id']);

        if ($promoter === null) {
            return null;
        }

        return $this->autoMapper->map($promoter, PromoterApiResource::class);
    }
}
