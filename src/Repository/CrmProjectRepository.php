<?php

namespace App\Repository;

use App\Entity\CrmProject;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CrmProject>
 */
class CrmProjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CrmProject::class);
    }

    /**
     * @return list<CrmProject>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('p')
            ->leftJoin('p.credentials', 'c')->addSelect('c')
            ->leftJoin('p.payments', 'pay')->addSelect('pay')
            ->orderBy('p.isActive', 'DESC')
            ->addOrderBy('p.title', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
