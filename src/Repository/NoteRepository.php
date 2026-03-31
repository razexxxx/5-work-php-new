<?php

namespace App\Repository;

use App\Entity\Note;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Note>
 */
class NoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Note::class);
    }

    /**
     * @return Note[]
     */
    public function findBySearchAndSort(?string $search, ?string $sort, ?string $order): array
    {
        $qb = $this->createQueryBuilder('n');

        if ($search !== null && $search !== '') {
            $qb
                ->andWhere('n.title LIKE :search OR n.content LIKE :search')
                ->setParameter('search', '%' . $search . '%');
        }

        $allowedSorts = ['createdAt'];
        $allowedOrders = ['asc', 'desc'];

        $sort = \in_array($sort, $allowedSorts, true) ? $sort : 'createdAt';
        $order = \in_array(strtolower((string) $order), $allowedOrders, true) ? strtoupper((string) $order) : 'DESC';

        $qb->orderBy('n.' . $sort, $order);

        return $qb->getQuery()->getResult();
    }
}
