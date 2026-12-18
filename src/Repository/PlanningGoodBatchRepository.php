<?php

namespace App\Repository;

use App\Entity\PlanningGoodBatch;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlanningGoodBatch>
 */
class PlanningGoodBatchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PlanningGoodBatch::class);
    }

    /**
     * @return list<PlanningGoodBatch>
     */
    public function findAllOrdered(): array
    {
        return $this->createQueryBuilder('b')
            ->leftJoin('b.goods', 'g')
            ->addSelect('g')
            ->leftJoin('g.warehouse', 'w')
            ->addSelect('w')
            ->orderBy('b.recordedDate', 'DESC')
            ->addOrderBy('b.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByDateAndName(string $recordedDateYmd, ?string $name): ?PlanningGoodBatch
    {
        $qb = $this->createQueryBuilder('b')
            ->andWhere('b.recordedDate = :date')
            ->setParameter('date', $recordedDateYmd)
            ->orderBy('b.id', 'DESC')
            ->setMaxResults(1);

        if ($name === null || $name === '') {
            $qb->andWhere('b.name IS NULL OR b.name = :empty')->setParameter('empty', '');
        } else {
            $qb->andWhere('b.name = :name')->setParameter('name', $name);
        }

        /** @var PlanningGoodBatch|null $batch */
        $batch = $qb->getQuery()->getOneOrNullResult();

        return $batch;
    }
}
