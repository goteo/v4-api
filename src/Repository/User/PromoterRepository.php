<?php

namespace App\Repository\User;

use App\Entity\User\Promoter;
use App\Entity\User\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Promoter>
 */
class PromoterRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Promoter::class);
    }

    /**
     * @return Promoter|null The Promoter of the given User, new if they had none yet. `null` if the User does not exist.
     */
    public function findOrMake(int $userId): ?Promoter
    {
        $promoter = $this->find($userId);

        if ($promoter !== null) {
            return $promoter;
        }

        $user = $this->getEntityManager()->find(User::class, $userId);

        return $user === null ? null : Promoter::for($user);
    }
}
